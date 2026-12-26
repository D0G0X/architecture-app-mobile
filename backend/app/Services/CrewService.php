<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CrewService
{
    public const LABELS = ['leave' => 'Permiso', 'suspend' => 'Suspensión', 'dismiss' => 'Desvinculación'];

    public function __construct(private ProjectService $projects, private SiteNoticeService $notices, private CrewPayments $payments)
    {
    }

    public function apply(User $user, array $data): void
    {
        $action = $data['action'];
        abort_unless($user->isArchitect() || ($user->isResident() && in_array($action, ['entry', 'request', 'deliver'], true)), 403);
        DB::transaction(function () use ($user, $data, $action) {
            $project = isset($data['projectId']) ? $this->projects->findForUser($user, $data['projectId']) : null;
            if ($action === 'member') {
                $this->register($user, $project, $data);
                return;
            }
            $member = DB::table('crew_members')->where('ownerId', $project->ownerId)->where('id', $data['memberId'])->lockForUpdate()->first();
            abort_unless($member, 404, 'Trabajador no disponible.');
            if ($action === 'assign') {
                $this->assign($member->id, $project->id);
                return;
            }
            $assignment = DB::table('crew_assignments')->where('memberId', $member->id)->where('projectId', $project->id)->first();
            abort_unless($assignment, 404, 'Esta persona no pertenece a la obra.');
            $this->record($user, $project, $assignment->id, $member->name, $data);
        });
    }

    private function register(User $user, ?Project $project, array $data): void
    {
        $row = ['id' => $data['id'], 'name' => $data['name'], 'trade' => $data['trade'], 'ownerId' => $user->id];
        if (! DB::table('crew_members')->insertOrIgnore($row)) {
            abort_unless(DB::table('crew_members')->where($row)->exists(), 409, 'Revisa la ficha del trabajador.');
        }
        if ($project) $this->assign($data['id'], $project->id);
    }

    private function assign(string $memberId, string $projectId): void
    {
        DB::table('crew_assignments')->insertOrIgnore([
            'id' => (string) Str::uuid(), 'memberId' => $memberId, 'projectId' => $projectId,
        ]);
    }

    private function record(User $user, Project $project, string $id, string $name, array $data): void
    {
        $today = now('America/Guayaquil')->toDateString();
        $action = $data['action'];
        abort_if($action === 'entry' && $today < $project->startDate->toDateString(), 422, 'La obra todavía no ha comenzado.');
        if (in_array($action, ['task', 'entry', 'request'], true)) {
            $active = DB::table('crew_requests')->where('assignmentId', $id)->where('status', 'approved')
                ->where('startsOn', '<=', $today)->where(fn ($q) => $q->whereNull('endsOn')->orWhere('endsOn', '>=', $today))->first();
            abort_if($active && ($active->kind === 'dismiss' || $action !== 'request'), 409, 'La persona no está activa hoy en esta obra.');
        }
        match ($action) {
            'task' => $this->task($project, $id, $today, $data),
            'entry' => $this->entry($user, $id, $data),
            'request' => $this->request($user, $project, $id, $name, $today, $data),
            'review' => $this->review($user, $id, $data),
            default => $this->payments->apply($user, $project, $id, $name, $today, $data),
        };
    }

    private function task(Project $project, string $id, string $today, array $data): void
    {
        $item = DB::table('budget_items as i')->join('budget_categories as c', 'c.id', '=', 'i.categoryId')
            ->join('budgets as b', 'b.id', '=', 'c.budgetId')->where('b.projectId', $project->id)
            ->where('i.id', $data['itemId'])->lockForUpdate()->first(['i.id', 'i.quantity']);
        abort_unless($item, 422, 'Elige un rubro de esta obra.');
        abort_if($data['dueOn'] < max($today, $project->startDate->toDateString()), 422, 'Revisa el plazo acordado.');
        abort_if($data['target'] > $item->quantity, 422, 'La meta supera la cantidad del rubro.');
        $this->insert('crew_tasks', ['id' => $data['id'], 'assignmentId' => $id,
            'itemId' => $item->id, 'label' => $data['label'], 'target' => $data['target'], 'dueOn' => $data['dueOn']]);
    }

    private function entry(User $user, string $id, array $data): void
    {
        $task = DB::table('crew_tasks')->where('assignmentId', $id)->where('id', $data['taskId'])->first();
        abort_unless($task, 404, 'Tarea no disponible.');
        abort_if($data['quantity'] == 0 && empty($data['note']), 422, 'Indica la cantidad o explica el impedimento.');
        $total = DB::table('crew_entries')->where('taskId', $task->id)->where('id', '!=', $data['id'])->sum('quantity');
        abort_if(round($total + $data['quantity'], 4) > $task->target, 422, 'El avance supera lo pendiente de la tarea.');
        $this->insert('crew_entries', ['id' => $data['id'], 'taskId' => $task->id, 'actorId' => $user->id,
            'quantity' => $data['quantity'], 'note' => $data['note'] ?? null], ['createdAt' => now()]);
    }

    private function request(User $user, Project $project, string $id, string $name, string $today, array $data): void
    {
        abort_if($data['startsOn'] < $today, 422, 'Elige hoy o una fecha futura.');
        $this->insert('crew_requests', ['id' => $data['id'], 'assignmentId' => $id, 'actorId' => $user->id,
            'kind' => $data['kind'], 'startsOn' => $data['startsOn'], 'endsOn' => $data['endsOn'] ?? null,
            'reason' => $data['reason']], ['createdAt' => now()]);
        $this->notices->add($project, 'crew-'.$data['id'], 'crew', self::LABELS[$data['kind']].' pendiente · '.$name);
    }

    private function review(User $user, string $id, array $data): void
    {
        $query = DB::table('crew_requests')->where('assignmentId', $id)->where('id', $data['requestId'])->where('status', 'pending');
        $row = $query->first();
        abort_unless($row, 409, 'La solicitud ya fue atendida o no está disponible.');
        if ($data['decision'] === 'approved') {
            $overlap = DB::table('crew_requests')->where('assignmentId', $id)->where('status', 'approved')
                ->where('startsOn', '<=', $row->endsOn ?? '9999-12-31')
                ->where(fn ($q) => $q->whereNull('endsOn')->orWhere('endsOn', '>=', $row->startsOn))->exists();
            abort_if($overlap, 409, 'Ya hay otra novedad aprobada para esas fechas.');
        }
        $query->update(['status' => $data['decision'], 'reviewerId' => $user->id, 'reviewedAt' => now()]);
    }

    private function insert(string $table, array $row, array $timestamps = []): void
    {
        if (! DB::table($table)->insertOrIgnore($row + $timestamps)) {
            abort_unless(DB::table($table)->where($row)->exists(), 409, 'Este registro ya existe con otros datos.');
        }
    }
}
