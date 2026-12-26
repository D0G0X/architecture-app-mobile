<?php

namespace App\Services;

use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ForecastService
{
    private const ZONE = 'America/Guayaquil';

    public function calculate(Project $project): array
    {
        $start = CarbonImmutable::parse($project->startDate->format('Y-m-d'), self::ZONE);
        $today = CarbonImmutable::today(self::ZONE);
        $extra = (int) DB::table('project_incidents')->where('projectId', $project->id)
            ->where('status', 'budgeted')->sum('approvedAdditionalDays');
        $duration = max(1, $project->durationDays + $extra);
        $deadline = $start->addDays($duration - 1);
        $elapsed = max(0, (int) $start->diffInDays($today, false) + 1);
        [$budget, $plan, $missing] = $this->schedule($project->id);
        $daily = $this->earned($project->id);
        $actual = (float) $daily->sum();
        $spent = (float) DB::table('expenses')->where('projectId', $project->id)->where('status', 'approved')->sum('amount');
        $series = $this->series($start, $today, $plan, $daily);
        $planned = $this->plannedToDate($start, $today, $plan);
        $speed = $this->speed($daily, $today, $elapsed, $budget, $actual);
        $estimate = $speed['daysLeft'] === null ? null : $today->addDays($speed['daysLeft'])->toDateString();
        $alerts = $this->risks($elapsed, $duration, $budget, $actual, $spent, $planned, $speed);
        return compact('series', 'estimate', 'alerts', 'missing') + [
            'deadline' => $deadline->toDateString(), 'planned' => round($planned, 2), 'spent' => round($spent, 2),
            'balance' => round($budget - $spent, 2), 'rateChange' => $speed['change'],
            'projectedCost' => $actual > 0 && $spent > 0 ? round($spent * max(1, $budget / $actual), 2) : null,
        ];
    }

    private function schedule(string $id): array
    {
        $items = DB::table('budget_items as i')->join('budget_categories as c', 'i.categoryId', '=', 'c.id')
            ->join('budgets as b', 'b.id', '=', 'c.budgetId')->where('b.projectId', $id)
            ->get(['i.plan', 'i.unitPrice', 'i.quantity']);
        $monthly = [];
        $budget = $missing = 0;
        foreach ($items as $item) {
            $total = round($item->quantity * $item->unitPrice, 2);
            $budget += $total;
            $plan = json_decode($item->plan ?? '[]', true);
            if (! $plan || abs(array_sum($plan) - $total) > 0.011) {
                $missing++;
                continue;
            }
            foreach ($plan as $index => $value) {
                $monthly[$index] = ($monthly[$index] ?? 0) + $value;
            }
        }
        while ($monthly && end($monthly) == 0) {
            array_pop($monthly);
        }
        return [round($budget, 2), $monthly, $missing];
    }

    private function earned(string $id)
    {
        return DB::table('progress_reports as r')->join('progress_report_versions as v', 'v.reportId', '=', 'r.id')
            ->join('budget_items as i', 'i.id', '=', 'r.budgetItemId')
            ->where('r.projectId', $id)->where('v.status', 'approved')
            ->whereRaw('v."versionNumber" = (SELECT MAX(x."versionNumber") FROM progress_report_versions x WHERE x."reportId" = r.id AND x.status = \'approved\')')
            ->selectRaw('DATE(v."recordedAt" AT TIME ZONE \'America/Guayaquil\') AS day, SUM(v.quantity * i."unitPrice") AS earned')
            ->groupByRaw('1')->orderBy('day')->pluck('earned', 'day');
    }

    private function plannedToDate($start, $today, array $plan): float
    {
        $sum = 0;
        foreach ($plan as $i => $amount) {
            $from = $start->addMonthsNoOverflow($i);
            $until = $start->addMonthsNoOverflow($i + 1);
            $fraction = $from->diffInDays($today->addDay(), false) / $from->diffInDays($until);
            $sum += $amount * min(1, max(0, $fraction));
        }
        return $sum;
    }

    private function series($start, $today, array $plan, $daily): array
    {
        $points = [];
        $sum = 0;
        foreach ($plan as $i => $amount) {
            $sum += $amount;
            $from = $start->addMonthsNoOverflow($i);
            $until = $start->addMonthsNoOverflow($i + 1)->toDateString();
            $points[] = ['month' => $i + 1, 'plan' => round($sum, 2),
                'actual' => $from > $today ? null : round($daily->filter(fn ($v, $day) => $day < $until)->sum(), 2)];
        }
        if ($points && $today >= $start->addMonthsNoOverflow(count($plan))) {
            $points[] = ['month' => null, 'plan' => round($sum, 2), 'actual' => round($daily->sum(), 2)];
        }
        return $points;
    }

    private function speed($daily, $today, int $elapsed, float $budget, float $actual): array
    {
        $last = $today->subDays(6)->toDateString();
        $before = $today->subDays(13)->toDateString();
        $recent = $daily->filter(fn ($v, $day) => $day >= $last)->sum();
        $previous = $daily->filter(fn ($v, $day) => $day >= $before && $day < $last)->sum();
        $change = $elapsed >= 14 && $previous > 0 ? round(100 * ($recent / $previous - 1), 1) : null;
        $rate = $actual / max(1, $elapsed);
        $remaining = max(0, $budget - round($actual, 2));
        $daysLeft = $rate > 0 ? ceil($remaining / $rate) : null;
        return ['change' => $change, 'daysLeft' => $daysLeft > 36500 ? null : $daysLeft];
    }

    private function risks($elapsed, $duration, $budget, $actual, $spent, $planned, $speed): array
    {
        $alerts = [];
        if ($budget <= 0) return $alerts;
        if ($spent > $budget) {
            $alerts['over'] = 'Las compras aprobadas superan el presupuesto.';
        } elseif ($actual > 0 && $spent > $actual + 0.01) {
            $alerts['cost'] = 'Si se mantiene el gasto por avance, se superará el presupuesto.';
        }
        if (round($actual, 2) < $budget && $elapsed > 0) {
            if ($elapsed >= $duration || ($speed['daysLeft'] !== null && $elapsed + $speed['daysLeft'] > $duration)) {
                $alerts['late'] = 'El ritmo medio de avance pone en riesgo el plazo.';
            }
            if ($planned > $actual + .01) $alerts['plan'] = 'El avance aprobado está por debajo del cronograma.';
            if ($speed['change'] !== null && $speed['change'] < 0) $alerts['slow'] = 'El ritmo bajó frente a los siete días anteriores.';
        }
        return $alerts;
    }
}
