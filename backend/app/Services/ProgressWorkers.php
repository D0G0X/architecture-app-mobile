<?php

namespace App\Services;

use App\Models\ProgressReport;
use App\Models\ProgressReportVersion;
use App\Support\Messages;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ProgressWorkers
{
    private const SCALE = 10000;

    public function normalize(array $workers): array
    {
        $rows = [];
        foreach ($workers as $worker) {
            $memberId = strtolower($worker['memberId']);
            $rows[$memberId] = ['memberId' => $memberId, 'quantity' => (float) $worker['quantity']];
            if (array_key_exists('taskId', $worker)) {
                $rows[$memberId]['taskId'] = $worker['taskId'] ? strtolower($worker['taskId']) : null;
            }
        }
        ksort($rows);
        return array_values($rows);
    }

    public function save(ProgressReport $report, ProgressReportVersion $version, ?array $workers, ?ProgressReportVersion $previous): void
    {
        // A correction from a legacy client must never erase a previously recorded split.
        $workers ??= $previous?->workers->toArray() ?? [];
        if (! $workers) return;
        $this->assertTotal($workers, $version->quantity);
        $day = $version->recordedAt->setTimezone('America/Guayaquil')->toDateString();
        $assignments = $this->available($report->projectId, array_column($workers, 'memberId'), $day);
        $tasks = DB::table('crew_tasks')->whereIn('assignmentId', $assignments->values())
            ->where('itemId', $report->budgetItemId)->get(['id', 'assignmentId'])->groupBy('assignmentId');
        $rows = [];
        foreach ($workers as $worker) {
            $assignmentId = $assignments->get($worker['memberId']);
            $rows[] = [
                'id' => (string) Str::uuid(), 'versionId' => $version->id, 'assignmentId' => $assignmentId,
                'taskId' => $this->resolveTask($tasks->get($assignmentId, collect()), $worker),
                'quantity' => $worker['quantity'],
            ];
        }
        DB::table('progress_worker_allocations')->insert($rows);
    }

    private function assertTotal(array $workers, string $quantity): void
    {
        $sum = 0;
        foreach ($workers as $worker) {
            $sum += (int) round($worker['quantity'] * self::SCALE);
        }
        if ($sum !== (int) round((float) $quantity * self::SCALE)) {
            throw ValidationException::withMessages(['workers' => [Messages::WORKER_ALLOCATION_TOTAL]]);
        }
    }

    private function available(string $projectId, array $ids, string $day): Collection
    {
        $assignments = DB::table('crew_assignments')->where('projectId', $projectId)
            ->whereIn('memberId', $ids)->orderBy('id')->lockForUpdate()->pluck('id', 'memberId');
        $unavailable = DB::table('crew_requests')->whereIn('assignmentId', $assignments->values())
            ->where('status', 'approved')->where('startsOn', '<=', $day)
            ->where(fn ($query) => $query->whereNull('endsOn')->orWhere('endsOn', '>=', $day))->exists();
        if ($assignments->count() !== count($ids) || $unavailable) {
            throw ValidationException::withMessages(['workers' => [Messages::WORKER_ALLOCATION_UNAVAILABLE]]);
        }
        return $assignments;
    }

    private function resolveTask(Collection $tasks, array $worker): ?string
    {
        if (! array_key_exists('taskId', $worker)) return $tasks->count() === 1 ? $tasks->first()->id : null;
        if ($worker['taskId'] !== null && ! $tasks->containsStrict('id', $worker['taskId'])) {
            throw ValidationException::withMessages(['workers' => [Messages::WORKER_ALLOCATION_TASK]]);
        }
        return $worker['taskId'];
    }
}
