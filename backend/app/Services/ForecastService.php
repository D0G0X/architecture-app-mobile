<?php

namespace App\Services;

use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ForecastService
{
    private const ZONE = 'America/Guayaquil';

    public function calculate(Project $project, ?array $approved = null): array
    {
        $start = CarbonImmutable::parse($project->startDate->format('Y-m-d'), self::ZONE);
        $today = CarbonImmutable::today(self::ZONE);
        $extra = (int) DB::table('project_incidents')->where('projectId', $project->id)
            ->where('status', 'budgeted')->sum('approvedAdditionalDays');
        $duration = max(1, $project->durationDays + $extra);
        $deadline = $start->addDays($duration - 1);
        $elapsed = max(0, (int) $start->diffInDays($today, false) + 1);
        [$budget, $plan, $missing, $items] = $this->schedule($project->id);
        $daily = $this->earned($project->id)->filter(fn ($value, $day) => $day <= $today->toDateString());
        $actual = round($daily->sum(), 2);
        $costs = $this->costs($project->id, $budget, $actual);
        $series = $this->series($start, $today, $plan, $daily);
        $planned = round($this->plannedToDate($this->planPosition($start, $today), $plan), 2);
        if ($plan && ! $missing && $today >= $deadline) $planned = $budget;
        $gap = $plan && ! $missing ? round($actual - $planned, 2) : null;
        $speed = $this->speed($daily, $today, $elapsed, $budget, $actual);
        $estimate = $speed['daysLeft'] === null ? null : $today->addDays($speed['daysLeft'])->toDateString();
        $alerts = $this->risks($elapsed, $duration, $budget, $actual, $costs, $gap, $speed);
        return compact('series', 'estimate', 'alerts', 'missing', 'planned', 'actual', 'gap') + $costs + [
            'recovery' => $approved !== null && $gap !== null && $gap < 0 && $today <= $deadline
                ? $this->recovery($items, $approved, $start, $today, $deadline) : null,
            'asOf' => $today->toDateString(), 'deadline' => $deadline->toDateString(),
            'rateChange' => $speed['change'], 'weeks' => $speed['weeks'],
        ];
    }

    private function costs(string $id, float $budget, float $actual): array
    {
        $totals = DB::table('expenses')->where('projectId', $id)->whereIn('status', ['approved', 'pending'])
            ->selectRaw('status, SUM(amount) as total')->groupBy('status')->pluck('total', 'status');
        $spent = (float) $totals->get('approved', 0);
        $pending = (float) $totals->get('pending', 0);
        $balance = round($budget - $spent, 2);
        $projectedCost = $actual > 0 && $spent > 0 ? round($spent * max(1, $budget / $actual), 2) : null;
        $projectedOverrun = $projectedCost === null ? null : max(0, round($projectedCost - $budget, 2));
        return compact('spent', 'pending', 'balance', 'projectedCost', 'projectedOverrun');
    }

    private function schedule(string $id): array
    {
        $items = DB::table('budget_items as i')->join('budget_categories as c', 'i.categoryId', '=', 'c.id')
            ->join('budgets as b', 'b.id', '=', 'c.budgetId')->where('b.projectId', $id)
            ->get(['i.id', 'i.description', 'i.unit', 'i.plan', 'i.unitPrice', 'i.quantity']);
        $monthly = [];
        $budget = $missing = 0;
        foreach ($items as $item) {
            $total = round($item->quantity * $item->unitPrice, 2);
            $budget += $total;
            $plan = json_decode($item->plan ?? '[]', true);
            if (! is_array($plan) || ! array_is_list($plan) || ! $plan || abs(array_sum($plan) - $total) > 0.011) {
                $missing++;
                continue;
            }
            $item->plan = $plan;
            foreach ($plan as $index => $value) {
                $monthly[$index] = ($monthly[$index] ?? 0) + $value;
            }
        }
        while ($monthly && end($monthly) == 0) {
            array_pop($monthly);
        }
        return [round($budget, 2), $monthly, $missing, $items];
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

    private function planPosition($start, $today): array
    {
        $month = max(0, 12 * ($today->year - $start->year) + $today->month - $start->month);
        if ($month > 0 && $today < $start->addMonthsNoOverflow($month)) $month--;
        $from = $start->addMonthsNoOverflow($month);
        $until = $start->addMonthsNoOverflow($month + 1);
        $fraction = $from->diffInDays($today->addDay(), false) / $from->diffInDays($until);
        return [$month, min(1, max(0, $fraction))];
    }

    private function plannedToDate(array $position, array $plan): float
    {
        [$month, $fraction] = $position;
        return array_sum(array_slice($plan, 0, $month)) + ($plan[$month] ?? 0) * $fraction;
    }

    private function recovery($items, array $approved, $start, $today, $deadline): array
    {
        $targets = [];
        $days = min(7, 1 + (int) $today->diffInDays($deadline));
        $positions = [];
        for ($offset = 0; $offset < $days; $offset++) {
            $date = $today->addDays($offset);
            $positions[] = $date->equalTo($deadline) ? null : $this->planPosition($start, $date);
        }
        foreach ($items as $item) {
            $price = (float) $item->unitPrice;
            if ($price <= 0) continue;
            $remaining = max(0, $item->quantity - ($approved[$item->id] ?? 0));
            if ($remaining <= 0) continue;
            $due = [];
            $total = array_sum($item->plan);
            foreach ($positions as $position) {
                $unplanned = $position === null ? 0 : max(0, $total - $this->plannedToDate($position, $item->plan));
                $due[] = round(max(0, $remaining - $unplanned / $price), 4);
            }
            if (max($due) > 0) {
                $targets[] = ['id' => $item->id, 'label' => $item->description, 'unit' => $item->unit,
                    'price' => $price, 'due' => $due];
            }
        }
        return $targets;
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
        $weeks = $elapsed >= 14 ? ['previous' => round($previous, 2), 'recent' => round($recent, 2)] : null;
        return ['weeks' => $weeks, 'change' => $change, 'daysLeft' => $daysLeft > 36500 ? null : $daysLeft];
    }

    private function risks($elapsed, $duration, $budget, $actual, $costs, $gap, $speed): array
    {
        $alerts = [];
        if ($budget <= 0) return $alerts;
        if ($costs['balance'] < 0) {
            $alerts['over'] = 'Las compras aprobadas superan el presupuesto.';
        } elseif ($costs['projectedOverrun'] > 0) {
            $alerts['cost'] = 'Si se mantiene el gasto por avance, se superará el presupuesto.';
        }
        if (round($actual, 2) < $budget && $elapsed > 0) {
            if ($elapsed >= $duration || ($speed['daysLeft'] !== null && $elapsed + $speed['daysLeft'] > $duration)) {
                $alerts['late'] = 'El ritmo medio de avance pone en riesgo el plazo.';
            }
            if ($gap !== null && $gap < 0) $alerts['plan'] = 'El avance aprobado está por debajo del cronograma.';
            if ($speed['change'] !== null && $speed['change'] < 0) $alerts['slow'] = 'El ritmo bajó frente a los siete días anteriores.';
        }
        return $alerts;
    }
}
