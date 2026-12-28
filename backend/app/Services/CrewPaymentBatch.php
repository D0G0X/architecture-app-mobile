<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use App\Support\Messages;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CrewPaymentBatch
{
    public function __construct(private readonly ProjectService $projects, private readonly CrewPayments $payments)
    {
    }

    public function calendar(User $user, string $projectId): array
    {
        $project = $this->projects->findForUser($user, $projectId);
        $members = $this->assignments($project)->orderBy('m.name')->orderBy('m.id')
            ->get(['a.id', 'a.memberId', 'm.name', 'm.trade']);
        $columns = ['assignmentId', 'id', 'status', 'scheduledOn', 'deliveredOn'];
        if ($user->isArchitect()) $columns[] = 'amount';

        $payments = DB::table('crew_payments')->whereIn('assignmentId', $members->pluck('id'))
            ->latest('scheduledOn')->latest('createdAt')->get($columns)->groupBy('assignmentId');
        foreach ($members as $member) {
            $member->payments = $payments->get($member->id, collect())->map(function ($row) {
                unset($row->assignmentId);
                if (isset($row->amount)) $row->amount = (float) $row->amount;
                return $row;
            })->values();
            unset($member->id);
        }

        return ['rows' => $members, 'today' => now('America/Guayaquil')->toDateString()];
    }

    public function save(User $user, string $projectId, array $batch): void
    {
        abort_unless($user->isArchitect() || ($user->isResident() && $batch['action'] === 'deliver'),
            403, Messages::CREW_PAY_FORBIDDEN);
        DB::transaction(function () use ($user, $projectId, $batch) {
            $locked = Project::whereKey($projectId)->sharedLock()->first(['id']);
            abort_unless($locked, 404, Messages::PROJECT_UNAVAILABLE);
            $project = $this->projects->findForUser($user, $projectId);
            if (! $this->register($user, $project, $batch)) return;

            $rows = $this->selectWorkers($project, $batch['rows']);
            $this->payments->process($user, $project, $rows, $batch);
        }, 3);
    }

    private function assignments(Project $project): Builder
    {
        return DB::table('crew_assignments as a')->join('crew_members as m', 'm.id', '=', 'a.memberId')
            ->where('a.projectId', $project->id)->where('m.ownerId', $project->ownerId);
    }

    private function selectWorkers(Project $project, array $rows): array
    {
        $input = collect($rows)->keyBy(fn ($row) => strtolower($row['memberId']));
        $members = $this->assignments($project)->whereIn('m.id', $input->keys())
            ->orderBy('m.id')->lockForUpdate()->get(['a.id', 'a.memberId', 'm.name']);
        abort_unless($members->count() === count($rows), 422, Messages::CREW_PAY_MEMBERS);

        return $members->map(fn ($member) => [
            'assignmentId' => $member->id,
            'name' => $member->name,
            'id' => (string) Str::uuid(),
        ] + $input[$member->memberId])->all();
    }

    private function register(User $user, Project $project, array $batch): bool
    {
        ksort($batch);
        $batch['rows'] = collect($batch['rows'])->sortBy('memberId')->values()->map(function (array $row) {
            ksort($row);
            return $row;
        })->all();
        $record = [
            'id' => $batch['id'], 'projectId' => $project->id, 'actorId' => $user->id,
            'action' => $batch['action'], 'payloadHash' => hash('sha256', json_encode($batch, JSON_THROW_ON_ERROR)),
        ];
        if (DB::table('crew_payment_batches')->insertOrIgnore($record + ['createdAt' => now()])) return true;
        abort_unless(DB::table('crew_payment_batches')->where($record)->exists(), 409, Messages::CREW_PAY_CONFLICT);

        return false;
    }
}
