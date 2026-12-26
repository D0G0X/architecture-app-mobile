<?php

namespace App\Jobs;

use App\Models\Project;
use App\Services\ForecastService;
use App\Services\SiteNoticeService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class RefreshSiteRisks implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public array $backoff = [10, 60];

    public function __construct(private readonly string $projectId)
    {
        $this->onQueue('default');
    }

    public function handle(ForecastService $forecast, SiteNoticeService $notices): void
    {
        $project = Project::where('status', '!=', 'archived')->find($this->projectId);
        if ($project) {
            $notices->risks($project, $forecast->calculate($project)['alerts']);
        }
    }
}
