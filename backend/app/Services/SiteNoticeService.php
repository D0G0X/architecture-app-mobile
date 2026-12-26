<?php

namespace App\Services;

use App\Jobs\RefreshSiteRisks;
use App\Jobs\SendSitePush;
use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SiteNoticeService
{
    public function inbox(User $user): array
    {
        return DB::table('site_notices as n')->join('projects as p', 'p.id', '=', 'n.projectId')
            ->where('p.ownerId', $user->id)->where('p.status', '!=', 'archived')
            ->latest('n.createdAt')->limit(100)->get(['n.id', 'n.projectId', 'n.message', 'n.tab', 'n.createdAt', 'p.name'])
            ->map(function ($notice) {
                $notice->createdAt = \Carbon\CarbonImmutable::parse($notice->createdAt)->toISOString();
                return $notice;
            })->all();
    }

    public function register(User $user, string $token): void
    {
        DB::table('push_devices')->upsert([['token' => $token, 'ownerId' => $user->id,
            'sessionId' => (string) $user->currentAccessToken()->id]], ['token'], ['ownerId', 'sessionId']);
    }

    public function add(Project $project, string $event, string $tab, string $message): void
    {
        $noticeId = (string) Str::uuid();
        $inserted = DB::table('site_notices')->insertOrIgnore([
            'id' => $noticeId, 'projectId' => $project->id, 'event' => $event,
            'tab' => $tab, 'message' => $message, 'createdAt' => now(),
        ]);
        if ($inserted) {
            $this->enqueue(new SendSitePush($noticeId));
        }
    }

    public function refresh(Project $project): void
    {
        $this->enqueue(new RefreshSiteRisks($project->id));
    }

    public function risks(Project $project, array $alerts): void
    {
        foreach ($alerts as $type => $message) {
            $this->add($project, $type.'-'.now('America/Guayaquil')->toDateString(), 'summary', $message);
        }
    }

    private function enqueue(ShouldQueue $job): void
    {
        DB::afterCommit(function () use ($job): void {
            try {
                Bus::dispatch($job);
            } catch (\Throwable $error) {
                // The site's changes and inbox are durable even if Redis or Expo is unavailable.
                Log::error('Site job dispatch failed', ['job' => $job::class, 'exception' => $error::class]);
            }
        });
    }
}
