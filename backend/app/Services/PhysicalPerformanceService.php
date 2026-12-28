<?php

namespace App\Services;

use App\Models\Project;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PhysicalPerformanceService
{
    public function forActiveProjects(Collection $projects): array
    {
        $active = $projects->where('status', 'in_progress');
        if ($active->isEmpty()) return [];

        $ids = $active->pluck('id')->all();
        $extensions = ProjectSchedule::extensions($ids);
        $approved = $this->approvedByItem($ids);
        $items = DB::table('budget_items as i')->join('budget_categories as c', 'c.id', '=', 'i.categoryId')
            ->join('budgets as b', 'b.id', '=', 'c.budgetId')->whereIn('b.projectId', $ids)
            ->get(['b.projectId', 'i.id', 'i.quantity', 'i.unitPrice', 'i.plan'])->groupBy('projectId');

        $result = [];
        foreach ($active as $project) {
            $rows = $items->get($project->id, []);
            $result[$project->id] = $this->measure($project, $rows, $approved, $extensions)['performance'];
        }
        return $result;
    }

    public function detail(Project $project, Collection $categories, array $approved, array $groups): array
    {
        $items = $categories->flatMap(fn ($category) => $category->items);
        $result = $this->measure($project, $items, $approved, ProjectSchedule::extensions([$project->id]));
        foreach ($groups as $i => $category) {
            foreach ($category['items'] as $j => $item) {
                $groups[$i]['items'][$j]['schedule'] = $result['targets'][$item['budgetItemId']] ?? null;
            }
        }
        return ['performance' => $result['performance'], 'categories' => $groups];
    }

    private function approvedByItem(array $ids): array
    {
        // Una rectificación pendiente deja vigente la última versión aprobada de cada informe.
        $approved = DB::table('progress_reports as r')
            ->join('progress_report_versions as v', 'v.reportId', '=', 'r.id')
            ->whereIn('r.projectId', $ids)->where('v.status', 'approved')
            ->select('r.budgetItemId', 'v.quantity')->distinct('r.id')
            ->orderBy('r.id')->orderByDesc('v.versionNumber');

        return DB::query()->fromSub($approved, 'latest')->select('budgetItemId')
            ->selectRaw('SUM(quantity) AS amount')->groupBy('budgetItemId')
            ->pluck('amount', 'budgetItemId')->all();
    }

    private function measure(Project $project, iterable $items, array $approved, array $extensions): array
    {
        [$start, $today, $deadline] = ProjectSchedule::dates($project, (int) ($extensions[$project->id] ?? 0));
        $position = $today >= $deadline ? null : ProjectSchedule::planPosition($start, $today);
        $targets = [];
        $actual = $planned = $missing = $behind = 0;
        foreach ($items as $item) {
            $done = (float) ($approved[$item->id] ?? 0);
            $actual += $item->quantity > 0 ? min(100, 100 * $done / $item->quantity) : 0;
            $target = $this->target($item, $position, $done);
            $targets[$item->id] = $target;
            if ($target === null) {
                $missing++;
                continue;
            }
            $planned += $target['percent'];
            if ($target['gapQuantity'] < 0) $behind++;
        }
        $count = count($targets);
        $actualPercent = $count ? round($actual / $count, 2) : null;
        $plannedPercent = $count && ! $missing ? round($planned / $count, 2) : null;
        $gapPoints = $plannedPercent === null ? null : round($actualPercent - $plannedPercent, 2);
        $performance = compact('count', 'missing', 'behind', 'actualPercent', 'plannedPercent', 'gapPoints')
            + ['asOf' => $today->toDateString(), 'deadline' => $deadline->toDateString()];
        return compact('performance', 'targets');
    }

    private function target(object $item, ?array $position, float $done): ?array
    {
        $total = round($item->quantity * $item->unitPrice, 2);
        $plan = ProjectSchedule::monthly($item->plan, $total);
        if ($item->quantity <= 0 || $total <= 0 || ! $plan || array_sum($plan) <= 0) return null;

        $fraction = $position === null ? 1 : min(1, ProjectSchedule::plannedToDate($position, $plan) / array_sum($plan));
        $quantity = round($item->quantity * $fraction, 4);
        $percent = round(100 * $fraction, 2);
        $gapQuantity = round($done - $quantity, 4);
        return compact('quantity', 'percent', 'gapQuantity');
    }
}
