<?php

namespace App\Providers;

use App\Models\ProgressReportVersion;
use App\Models\Project;
use App\Models\ProjectIncident;
use App\Services\DashboardCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(DashboardCache $cache): void
    {
        Project::saved(fn (Project $project) => $cache->invalidateAfterCommit(fn () => $project->ownerId));

        ProjectIncident::saved(function (ProjectIncident $incident) use ($cache): void {
            if ($incident->status === 'budgeted') {
                $cache->invalidateAfterCommit(fn () => $incident->project()->value('ownerId'));
            }
        });

        ProgressReportVersion::saved(function (ProgressReportVersion $version) use ($cache): void {
            $cache->invalidateAfterCommit(fn () => DB::table('progress_reports as r')
                ->join('projects as p', 'p.id', '=', 'r.projectId')
                ->where('r.id', $version->reportId)->value('p.ownerId'));
        });
    }
}
