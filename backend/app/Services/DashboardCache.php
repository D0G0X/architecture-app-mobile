<?php

namespace App\Services;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class DashboardCache
{
    private const TTL_SECONDS = 45;

    public function remember(User $owner, string $section, Closure $load): array
    {
        if (config('cache.default') !== 'redis' || DB::transactionLevel() > 0) {
            return $load();
        }

        try {
            $scope = $this->scope($owner->id);
            $revision = Cache::remember($scope, 2 * self::TTL_SECONDS, fn () => (string) Str::uuid());
            $key = "$scope:$revision:$section";
            $cached = Cache::get($key);
            if (is_array($cached)) {
                return $cached;
            }
        } catch (Throwable $error) {
            $this->warn($error);
            return $load();
        }

        $data = $load();
        try {
            Cache::put($key, $data, self::TTL_SECONDS);
        } catch (Throwable $error) {
            $this->warn($error);
        }

        return $data;
    }

    public function invalidateAfterCommit(Closure $resolveOwner): void
    {
        if (config('cache.default') !== 'redis') {
            return;
        }

        DB::afterCommit(function () use ($resolveOwner): void {
            try {
                // An in-flight read can only repopulate its own, now obsolete, revision.
                if ($ownerId = $resolveOwner()) {
                    Cache::forget($this->scope($ownerId));
                }
            } catch (Throwable $error) {
                $this->warn($error);
            }
        });
    }

    private function scope(string $ownerId): string
    {
        return "dashboard:v1:$ownerId";
    }

    private function warn(Throwable $error): void
    {
        Log::warning('Dashboard cache unavailable', ['exception' => $error::class]);
    }
}
