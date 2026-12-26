<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

final class SendSitePush implements ShouldQueue
{
    use Queueable;

    private const ENDPOINT = 'https://exp.host/--/api/v2/push/send';

    public int $tries = 3;
    public array $backoff = [10, 60];

    public function __construct(private readonly string $noticeId)
    {
        $this->onQueue('default');
    }

    public function handle(): void
    {
        $tokens = $this->currentRecipients();
        if (! $tokens) {
            return;
        }

        $client = Http::acceptJson()->connectTimeout(2)->timeout(4);
        if ($token = config('services.expo.token')) {
            $client = $client->withToken($token);
        }

        $response = $client->post(self::ENDPOINT, [
            'to' => $tokens, 'title' => 'ARSIDEN', 'body' => 'Tienes novedades en tus obras. Revisa Avisos.',
            'channelId' => 'site', 'sound' => 'default',
        ]);
        if ($response->status() === 429 || $response->serverError()) {
            throw new RuntimeException('Expo push service temporarily unavailable.');
        }
        if (! $response->successful() || ! is_array($response->json('data'))) {
            $this->fail(new RuntimeException('Expo push rejected the request: HTTP '.$response->status()));
            return;
        }
        $this->checkTickets($tokens, $response->json('data'));
    }

    private function currentRecipients(): array
    {
        return DB::table('site_notices as n')
            ->join('projects as p', 'n.projectId', '=', 'p.id')
            ->join('users as u', 'u.id', '=', 'p.ownerId')
            ->join('push_devices as d', 'd.ownerId', '=', 'u.id')
            ->where('n.id', $this->noticeId)->where('p.status', '!=', 'archived')
            ->where('u.isActive', true)->whereJsonContains('u.roles', 'architect')
            ->limit(25)->pluck('d.token')->all();
    }

    private function checkTickets(array $tokens, array $tickets): void
    {
        foreach (array_is_list($tickets) ? $tickets : [$tickets] as $index => $ticket) {
            if (($ticket['status'] ?? '') !== 'error') {
                continue;
            }
            $reason = $ticket['details']['error'] ?? 'unknown';
            if ($reason === 'DeviceNotRegistered' && isset($tokens[$index])) {
                DB::table('push_devices')->where('token', $tokens[$index])->delete();
                continue;
            }
            Log::warning('Expo push ticket rejected', ['reason' => $reason]);
        }
    }
}
