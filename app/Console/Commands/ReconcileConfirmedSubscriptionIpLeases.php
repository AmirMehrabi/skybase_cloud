<?php

namespace App\Console\Commands;

use App\Models\Router;
use App\Models\SubscriptionIpLease;
use App\Models\Tenant;
use App\Services\Monitoring\RouterLeaseRecovery;
use App\Services\RouterOs\RouterOsClient;
use App\Services\SubscriptionIpAllocationService;
use App\Services\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class ReconcileConfirmedSubscriptionIpLeases extends Command
{
    protected $signature = 'subscriptions:reconcile-confirmed-ip-leases {--dry-run : Report eligible releases without modifying leases} {--recovering : Check only routers with recovery work due}';

    protected $description = 'Reconcile stale confirmed IP leases against live RouterOS sessions';

    public function handle(TenantContext $context, RouterOsClient $client, SubscriptionIpAllocationService $allocator, RouterLeaseRecovery $recovery): int
    {
        if ($this->option('dry-run') && $this->option('recovering')) {
            $this->error('Use --dry-run without --recovering to preview releases.');

            return self::INVALID;
        }

        $lock = Cache::lock('subscriptions:reconcile-confirmed-ip-leases', 180);
        if (! $lock->get()) {
            $this->info('Another lease reconciliation is running.');

            return self::SUCCESS;
        }

        try {
            Tenant::query()->where('status', 'active')->each(function (Tenant $tenant) use ($context, $client, $allocator, $recovery): void {
                $context->run((string) $tenant->id, function () use ($tenant, $client, $allocator, $recovery): void {
                    $this->reconcileTenant((string) $tenant->id, $client, $allocator, $recovery);
                });
            });
        } finally {
            $lock->release();
        }

        return self::SUCCESS;
    }

    private function reconcileTenant(string $tenantId, RouterOsClient $client, SubscriptionIpAllocationService $allocator, RouterLeaseRecovery $recovery): void
    {
        $dryRun = (bool) $this->option('dry-run');
        $recovering = (bool) $this->option('recovering');
        $mode = $dryRun ? 'preview' : 'release';
        $candidates = SubscriptionIpLease::query()->where('tenant_id', $tenantId)
            ->whereNull('released_at')->whereNotNull('confirmed_at')
            ->where('last_seen_at', '<=', now()->subMinutes(10))
            ->with(['subscription' => fn ($query) => $query->withTrashed()->where('tenant_id', $tenantId)])
            ->get()->groupBy('router_id');

        $candidateCount = $candidates->sum(fn ($leases): int => $leases->count());
        $this->line("Tenant {$tenantId}: {$candidateCount} stale confirmed lease candidates.");

        $routers = Router::query()->where('tenant_id', $tenantId)
            ->when($recovering, fn ($query) => $query->where('enable_monitoring', true),
                fn ($query) => $query->whereIn('id', $candidates->keys()))
            ->get()->keyBy('id');
        $routerIds = $recovering ? $routers->keys() : $candidates->keys();
        foreach ($routerIds as $routerId) {
            $router = $routers->get($routerId);
            $recoveryState = ! $dryRun && $router ? $recovery->state($router) : null;
            $pending = isset($recoveryState['due_at']) ? $recoveryState : null;
            if (($recovering && $pending === null) || ($pending && $pending['due_at'] > now()->timestamp)) {
                continue;
            }

            $leases = $candidates->get($routerId, collect());
            $cacheKey = $recoveryState ? $recoveryState['key'].':observations' : "radius-lease-observations:{$mode}:{$tenantId}:{$routerId}";
            try {
                if (! $router?->isMikrotik()) {
                    throw new RuntimeException('Router is missing or unsupported.');
                }
                $active = $this->activeAddresses($router, $client);
                if (! $dryRun && ($recovery->state($router)['key'] ?? null) !== ($recoveryState['key'] ?? null)) {
                    continue;
                }
            } catch (Throwable $exception) {
                Cache::forget($cacheKey);
                Log::channel('syslog')->warning('SkyBase lease reconciliation snapshot failed', [
                    'tenant_id' => $tenantId,
                    'router_id' => $routerId,
                    'reason' => $this->snapshotFailureReason($exception),
                    'recovery' => $pending !== null,
                ]);
                if ($pending) {
                    $recovery->advance($pending['key'], now()->addMinute()->timestamp, initial: true);
                }
                $this->warn("Router {$routerId}: live session snapshot failed.");

                continue;
            }

            $observedAt = now()->timestamp;
            $previous = Cache::get($cacheKey, []);
            $observations = [];
            $released = 0;
            foreach ($leases as $lease) {
                $address = inet_pton($lease->ip_address);
                $subscription = $lease->subscription;
                if ($address === false || isset($active[$address]) || (int) $subscription?->router_id !== (int) $routerId) {
                    continue;
                }

                $identity = hash('sha256', $lease->ip_address.'|'.$lease->last_seen_at->timestamp.'|'.$lease->confirmed_at->timestamp);
                $observation = $previous[$lease->id] ?? [];
                $firstSeen = ($observation['identity'] ?? null) === $identity ? $observation['first_seen'] : $observedAt;
                $observations[$lease->id] = ['identity' => $identity, 'first_seen' => $firstSeen];
                if ($observedAt - $firstSeen < RouterLeaseRecovery::SNAPSHOT_INTERVAL) {
                    $this->line("Observed absent lease {$lease->id} on router {$routerId}.");

                    continue;
                }

                if ($dryRun) {
                    $this->line("Would release lease {$lease->id} for subscription {$lease->subscription_id} on router {$routerId}.");

                    continue;
                }

                $full = $subscription->status === 'active' && $subscription->concurrent_devices > 0
                    && $subscription->ipLeases()->where('tenant_id', $tenantId)->whereNull('released_at')->count() >= $subscription->concurrent_devices;
                if ($allocator->release($subscription, $lease->token, observedLease: $lease)) {
                    unset($observations[$lease->id]);
                    $released++;
                    $this->line("Released lease {$lease->id} for subscription {$lease->subscription_id} on router {$routerId}.");
                    if ($full) {
                        $event = ['operation' => 'reconciliation', 'reason' => 'device_slots_full', 'tenant_id' => $tenantId,
                            'router_id' => (int) $routerId, 'subscription_id' => $subscription->id];
                        Log::channel('syslog')->warning('SKYBASE_RADIUS_EVENT '.json_encode($event, JSON_THROW_ON_ERROR));
                    }
                }
            }

            Cache::put($cacheKey, $observations, now()->addMinutes(16));
            if ($pending) {
                $dueAt = $pending['initial'] || $observations !== []
                    ? $observedAt + RouterLeaseRecovery::SNAPSHOT_INTERVAL
                    : null;
                $recovery->advance($pending['key'], $dueAt);
                Log::channel('syslog')->info('SkyBase router lease recovery snapshot completed', [
                    'tenant_id' => $tenantId,
                    'router_id' => $routerId,
                    'released' => $released,
                    'retained' => $leases->count() - $released,
                    'follow_up' => $dueAt !== null,
                ]);
            }
        }
    }

    private function snapshotFailureReason(Throwable $exception): string
    {
        return match ($exception->getMessage()) {
            'Router is missing or unsupported.' => 'unsupported_router',
            'RouterOS session is missing a valid address.' => 'invalid_session_address',
            'Unable to establish a RouterOS connection.' => 'router_unreachable',
            'RouterOS API connection closed unexpectedly.', 'RouterOS API response was incomplete.' => 'incomplete_router_response',
            default => 'router_api_failed',
        };
    }

    /** @return array<string, true> */
    private function activeAddresses(Router $router, RouterOsClient $client): array
    {
        return $client->execute($router, function ($connection, RouterOsClient $client): array {
            $active = [];
            foreach (['/ppp/active/print', '/ip/hotspot/active/print'] as $command) {
                $client->writeSentence($connection, [$command, '=.proplist=address']);
                foreach ($client->readResponse($connection, preserveEmptyRows: true) as $row) {
                    $address = inet_pton($row['address'] ?? '');
                    if ($address === false) {
                        throw new RuntimeException('RouterOS session is missing a valid address.');
                    }
                    $active[$address] = true;
                }
            }

            return $active;
        }, 5);
    }
}
