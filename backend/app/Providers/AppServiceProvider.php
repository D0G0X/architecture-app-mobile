<?php

namespace App\Providers;

use App\Models\ProgressReportVersion;
use App\Models\Project;
use App\Models\ProjectIncident;
use App\Services\DashboardCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function boot(DashboardCache $cache): void
    {
        Sanctum::authenticateAccessTokensUsing(function (PersonalAccessToken $token, bool $valid): bool {
            if (! $valid || ! $token->tokenable?->isActive) return false;
            if ($token->name !== 'mobile' || ! $token->expires_at) {
                return $token->created_at->gt(now()->subMinutes((int) config('security.token_ttl_minutes')));
            }

            // Sanctum actualiza last_used_at solo después de autenticar la petición.
            $lastUse = $token->last_used_at ?? $token->created_at;
            return $lastUse->gt(now()->subMinutes((int) config('security.mobile_idle_minutes')));
        });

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
