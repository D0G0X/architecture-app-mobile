<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class CrewContributions
{
    public function approved(Collection $assignmentIds): Collection
    {
        // Filter the latest approved version before attributing work, even if it changed hands.
        return DB::table('progress_worker_allocations as w')
            ->join('progress_report_versions as v', 'v.id', '=', 'w.versionId')
            ->join('progress_reports as r', 'r.id', '=', 'v.reportId')
            ->join('budget_items as i', 'i.id', '=', 'r.budgetItemId')
            ->join('users as u', 'u.id', '=', 'v.createdById')
            ->whereIn('w.assignmentId', $assignmentIds)->where('v.status', 'approved')
            ->whereRaw('v."versionNumber" = (SELECT MAX(x."versionNumber") FROM progress_report_versions x
                WHERE x."reportId" = r.id AND x.status = \'approved\')')
            ->select(['w.id', 'w.assignmentId', 'w.taskId', 'w.quantity', 'i.id as itemId',
                'i.description', 'i.unit', 'v.notes as note', 'u.fullName as actor', 'r.id as reportId'])
            ->selectRaw('DATE(v."recordedAt" AT TIME ZONE \'America/Guayaquil\') AS day')
            ->latest('v.recordedAt')->get();
    }

    public function byItem(Collection $entries): Collection
    {
        return $entries->groupBy('itemId')->map(function (Collection $rows): array {
            $item = $rows->first();
            return [
                'itemId' => $item->itemId, 'description' => $item->description, 'unit' => $item->unit,
                'quantity' => round($rows->sum('quantity'), 4),
            ];
        })->values();
    }

    public function applyToTask(object $task, Collection $manual, Collection $approved): void
    {
        foreach ($manual as $entry) $entry->source = 'manual';
        foreach ($approved as $entry) $entry->source = 'progress';
        $task->target = (float) $task->target;
        $task->entries = $approved->concat($manual)->sortByDesc('day')->values();
        $task->manualQuantity = round($manual->sum('quantity'), 4);
        $task->approvedQuantity = round($approved->sum('quantity'), 4);
        // Manual notes have no report identifier. Adding both sources could count one job twice.
        $task->done = $approved->isEmpty() ? $task->manualQuantity : $task->approvedQuantity;
        $task->percent = round(100 * $task->done / $task->target, 1);
    }
}
