<?php

namespace App\Services;

use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class ProjectSchedule
{
    private const ZONE = 'America/Guayaquil';

    public static function extensions(array $ids): array
    {
        return DB::table('project_incidents')->whereIn('projectId', $ids)
            ->where('status', 'budgeted')->groupBy('projectId')
            ->select('projectId')->selectRaw('SUM("approvedAdditionalDays") AS days')
            ->pluck('days', 'projectId')->all();
    }

    public static function dates(Project $project, int $extra): array
    {
        $start = CarbonImmutable::parse($project->startDate->format('Y-m-d'), self::ZONE);
        $today = CarbonImmutable::today(self::ZONE);
        $duration = max(1, $project->durationDays + $extra);
        $deadline = $start->addDays($duration - 1);
        return [$start, $today, $deadline, $duration];
    }

    public static function monthly(?string $encoded, float $total): ?array
    {
        $plan = json_decode($encoded ?? '[]', true);
        if (! is_array($plan) || ! array_is_list($plan) || ! $plan) return null;
        foreach ($plan as $value) {
            if (! is_numeric($value) || $value < 0) return null;
        }
        return abs(array_sum($plan) - $total) <= 0.011 ? $plan : null;
    }

    public static function planPosition(CarbonImmutable $start, CarbonImmutable $today): array
    {
        $month = max(0, 12 * ($today->year - $start->year) + $today->month - $start->month);
        if ($month > 0 && $today < $start->addMonthsNoOverflow($month)) $month--;
        $from = $start->addMonthsNoOverflow($month);
        $until = $start->addMonthsNoOverflow($month + 1);
        $fraction = $from->diffInDays($today->addDay(), false) / $from->diffInDays($until);
        return [$month, min(1, max(0, $fraction))];
    }

    public static function plannedToDate(array $position, array $plan): float
    {
        [$month, $fraction] = $position;
        return array_sum(array_slice($plan, 0, $month)) + ($plan[$month] ?? 0) * $fraction;
    }
}
