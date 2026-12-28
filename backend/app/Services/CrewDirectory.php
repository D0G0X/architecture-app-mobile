<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CrewDirectory
{
    public function __construct(private readonly CrewContributions $contributions)
    {
    }

    private function assignments(User $user)
    {
        abort_unless($user->isArchitect() || $user->isResident(), 403);
        return DB::table('crew_assignments as a')->join('projects as p', 'p.id', '=', 'a.projectId')
            ->where($user->isArchitect() ? 'p.ownerId' : 'p.residentId', $user->id)
            ->when(! $user->isArchitect(), fn ($q) => $q->where('p.status', '!=', 'archived'));
    }

    public function members(User $user, ?string $projectId)
    {
        $members = $this->visible($user, $projectId)->orderBy('name')->get(['id', 'name', 'trade']);
        if (! $projectId || $members->isEmpty()) return $members;

        $tasks = $this->assignments($user)->join('crew_tasks as t', 't.assignmentId', '=', 'a.id')
            ->where('a.projectId', $projectId)->orderBy('t.dueOn')
            ->get(['a.memberId', 't.id', 't.itemId', 't.label'])->groupBy('memberId');
        foreach ($members as $member) {
            $member->tasks = $tasks->get($member->id, collect())->values();
        }
        return $members;
    }

    private function visible(User $user, ?string $projectId)
    {
        $query = DB::table('crew_members');
        if ($user->isArchitect()) $query->where('ownerId', $user->id);
        if ($projectId || ! $user->isArchitect()) {
            $ids = $this->assignments($user)->when($projectId, fn ($q) => $q->where('p.id', $projectId))->select('a.memberId');
            $query->whereIn('id', $ids);
        }
        return $query;
    }

    public function detail(User $user, string $memberId): array
    {
        $member = $this->visible($user, null)->where('id', $memberId)->first(['id', 'name', 'trade']);
        abort_unless($member, 404, 'Trabajador no disponible.');
        $sites = $this->assignments($user)->where('a.memberId', $memberId)->orderBy('p.name')
            ->get(['a.id', 'a.projectId', 'p.name', 'p.status']);
        $ids = $sites->pluck('id');
        $approved = $this->contributions->approved($ids);
        $tasks = $this->tasks($ids, $approved->whereNotNull('taskId')->groupBy('taskId'));
        $bySite = $approved->groupBy('assignmentId');
        $requests = DB::table('crew_requests')->whereIn('assignmentId', $ids)->latest('createdAt')
            ->get(['assignmentId', 'id', 'kind', 'startsOn', 'endsOn', 'reason', 'status'])->groupBy('assignmentId');
        $payments = $this->payments($ids, $user->isArchitect());
        $today = now('America/Guayaquil')->toDateString();
        foreach ($sites as $site) {
            $site->tasks = $tasks->get($site->id, collect())->values();
            $site->contributions = $this->contributions->byItem($bySite->get($site->id, collect()));
            $site->requests = $requests->get($site->id, collect())->values();
            $site->payments = $payments->get($site->id, collect())->values();
            $active = $site->requests->first(fn ($r) => $r->status === 'approved' && $r->startsOn <= $today
                && (! $r->endsOn || $r->endsOn >= $today));
            $site->availability = $active?->kind ?? 'active';
        }
        return compact('member', 'sites', 'today');
    }

    private function tasks(Collection $ids, Collection $approved): Collection
    {
        $tasks = DB::table('crew_tasks as t')->join('budget_items as i', 'i.id', '=', 't.itemId')
            ->whereIn('t.assignmentId', $ids)->orderBy('t.dueOn')
            ->get(['t.id', 't.assignmentId', 't.itemId', 't.label', 't.target', 't.dueOn', 'i.description', 'i.unit']);
        $entries = DB::table('crew_entries as e')->join('users as u', 'u.id', '=', 'e.actorId')
            ->whereIn('e.taskId', $tasks->pluck('id'))->latest('e.createdAt')
            ->select(['e.id', 'e.taskId', 'e.quantity', 'e.note', 'u.fullName as actor'])
            ->selectRaw('DATE(e."createdAt" AT TIME ZONE \'America/Guayaquil\') AS day')->get()->groupBy('taskId');
        foreach ($tasks as $task) {
            $this->contributions->applyToTask($task, $entries->get($task->id, collect()), $approved->get($task->id, collect()));
        }
        return $tasks->groupBy('assignmentId');
    }

    private function payments($ids, bool $architect)
    {
        $fields = ['assignmentId', 'id', 'status', 'deliveredOn'];
        if ($architect) $fields[] = 'amount';
        return DB::table('crew_payments')->whereIn('assignmentId', $ids)
            ->latest('createdAt')->get($fields)->groupBy('assignmentId');
    }
}
