<?php

namespace App\Services\Monitoring;

use App\Models\Router;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class RouterLeaseRecovery
{
    public const SNAPSHOT_INTERVAL = 300;

    public function observe(Router $router, bool $reachable, ?string $uptime): void
    {
        if (! config('radius_allocation.reconcile_confirmed')) {
            return;
        }

        $key = $this->key($router);
        Cache::lock($key.':health-lock', 15)->get(function () use ($key, $router, $reachable, $uptime): void {
            $previous = Cache::get($key.':health');
            $seconds = $this->uptimeSeconds($uptime);
            $bootAt = $reachable && $seconds !== null ? now()->timestamp - $seconds : null;
            $restarted = $bootAt !== null && isset($previous['boot_at'])
                && $bootAt > $previous['boot_at'] + 10;
            $recovered = $reachable && ($previous['reachable'] ?? true) === false;

            if ($restarted || $recovered) {
                Cache::put($key.':recovery', (string) Str::uuid(), now()->addDays(7));
                Log::channel('syslog')->info('SkyBase router lease recovery queued', [
                    'tenant_id' => $router->tenant_id,
                    'router_id' => $router->id,
                    'reason' => $restarted ? 'uptime_reset' : 'management_recovered',
                ]);
            }

            Cache::forever($key.':health', [
                'reachable' => $reachable,
                'boot_at' => $bootAt ?? ($previous['boot_at'] ?? null),
            ]);
        });
    }

    /** @return array{key: string, due_at: int|null, initial: bool}|null */
    public function state(Router $router): ?array
    {
        $key = $this->key($router);
        $generation = Cache::get($key.':recovery');
        if ($generation === null) {
            return null;
        }

        $key .= ':'.$generation;
        $progress = Cache::get($key.':progress');

        return ['key' => $key, 'due_at' => $progress === null ? 0 : $progress['due_at'], 'initial' => $progress['initial'] ?? true];
    }

    public function advance(string $key, ?int $dueAt, bool $initial = false): void
    {
        Cache::put($key.':progress', ['due_at' => $dueAt, 'initial' => $initial], now()->addDays(7));
    }

    private function key(Router $router): string
    {
        return "radius-router-recovery:{$router->tenant_id}:{$router->id}";
    }

    private function uptimeSeconds(?string $uptime): ?int
    {
        if (! $uptime || ! preg_match('/^(?:(\d+)w)?(?:(\d+)d)?(?:(\d+)h)?(?:(\d+)m)?(?:(\d+)s)?(?:(\d+):(\d{2}):(\d{2}))?$/D', $uptime, $parts)) {
            return null;
        }

        return (int) ($parts[1] ?? 0) * 604800 + (int) ($parts[2] ?? 0) * 86400
            + ((int) ($parts[3] ?? 0) + (int) ($parts[6] ?? 0)) * 3600
            + ((int) ($parts[4] ?? 0) + (int) ($parts[7] ?? 0)) * 60
            + (int) ($parts[5] ?? 0) + (int) ($parts[8] ?? 0);
    }
}
