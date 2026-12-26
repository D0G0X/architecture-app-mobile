<?php

use App\Services\DocumentImportService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('sites:check', function () {
    $notices = app(\App\Services\SiteNoticeService::class);
    \App\Models\Project::where('status', '!=', 'archived')->eachById(fn ($p) => $notices->refresh($p));
    \Illuminate\Support\Facades\DB::table('budget_sources')->whereNull('budgetId')->where('createdAt', '<', now()->subDay())->delete();
});
Schedule::command('sites:check')->dailyAt('08:00')->timezone('America/Guayaquil')->withoutOverlapping(60);
Schedule::command('files:prune')->dailyAt('09:00')->timezone('America/Guayaquil')->withoutOverlapping(60);
Schedule::call(fn () => app(DocumentImportService::class)->prune())
    ->name('imports:prune')->hourly()->withoutOverlapping(60);
Schedule::command('queue:prune-failed --hours=168')->daily()->withoutOverlapping(60);
