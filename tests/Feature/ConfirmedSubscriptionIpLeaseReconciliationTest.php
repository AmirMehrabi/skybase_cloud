<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\IpAddress;
use App\Models\IpPool;
use App\Models\Plan;
use App\Models\Router;
use App\Models\Subscription;
use App\Models\SubscriptionIpLease;
use App\Models\Tenant;
use App\Services\Monitoring\RouterLeaseRecovery;
use App\Services\RouterOs\RouterOsClient;
use App\Services\SubscriptionIpAllocationService;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class ConfirmedSubscriptionIpLeaseReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private int $network = 0;

    private const COMMAND = 'subscriptions:reconcile-confirmed-ip-leases';

    public function test_two_snapshots_release_dynamic_and_reserved_leases_and_keep_live_sessions(): void
    {
        [$dynamic, $dynamicIp] = $this->lease();
        [$reserved, $reservedIp] = $this->lease($dynamic, reserved: true);
        [$ppp] = $this->lease($dynamic);
        [$hotspot] = $this->lease($dynamic);

        $this->routerResponses([[$ppp], [$hotspot], [$ppp], [$hotspot]]);
        $this->artisan(self::COMMAND)->assertSuccessful();
        $this->assertDatabaseHas('subscription_ip_leases', ['id' => $dynamic->id, 'released_at' => null]);
        $this->travel(5)->minutes();
        $this->artisan(self::COMMAND)->expectsOutputToContain("Released lease {$dynamic->id}")->assertSuccessful();

        $this->assertDatabaseHas('ip_addresses', ['id' => $dynamicIp->id, 'status' => 'available']);
        $this->assertDatabaseHas('ip_addresses', ['id' => $reservedIp->id, 'status' => 'reserved']);
        $this->assertDatabaseMissing('subscription_ip_leases', ['id' => $reserved->id, 'released_at' => null]);
        foreach ([$ppp, $hotspot] as $lease) {
            $this->assertDatabaseHas('subscription_ip_leases', ['id' => $lease->id, 'released_at' => null]);
        }
    }

    public function test_partial_snapshot_failure_discards_prior_absence(): void
    {
        [$lease] = $this->lease();
        $this->routerResponses([[], [], [], new RuntimeException('timeout'), [], []]);
        $this->artisan(self::COMMAND)->assertSuccessful();
        $this->travel(5)->minutes();
        $this->artisan(self::COMMAND)->expectsOutputToContain('live session snapshot failed')->assertSuccessful();
        $this->travel(5)->minutes();
        $this->artisan(self::COMMAND)->expectsOutputToContain('Observed absent lease')->assertSuccessful();

        $this->assertDatabaseHas('subscription_ip_leases', ['id' => $lease->id, 'released_at' => null]);
    }

    public function test_dry_run_reports_releases_without_giving_the_live_job_credit_for_its_observations(): void
    {
        [$lease] = $this->lease();
        $this->routerResponses([[], [], [], [], [], []]);
        $this->artisan(self::COMMAND, ['--dry-run' => true])->assertSuccessful();
        $this->travel(5)->minutes();
        $this->artisan(self::COMMAND, ['--dry-run' => true])->expectsOutputToContain("Would release lease {$lease->id}")->assertSuccessful();
        $this->artisan(self::COMMAND)->expectsOutputToContain('Observed absent lease')->assertSuccessful();

        $this->assertDatabaseHas('subscription_ip_leases', ['id' => $lease->id, 'released_at' => null]);
    }

    public function test_a_lease_refreshed_after_the_snapshot_is_not_released(): void
    {
        [$lease] = $this->lease();
        $allocator = app(SubscriptionIpAllocationService::class);
        app(TenantContext::class)->run($lease->tenant_id, function () use ($lease, $allocator): void {
            $subscription = Subscription::query()->where('tenant_id', $lease->tenant_id)->findOrFail($lease->subscription_id);
            $allocator->confirm($subscription, $lease->token);
            $this->assertFalse($allocator->release($subscription, $lease->token, observedLease: $lease));
        });

        $this->assertDatabaseHas('subscription_ip_leases', ['id' => $lease->id, 'released_at' => null]);
    }

    public function test_a_router_in_another_tenant_is_not_queried(): void
    {
        [$lease] = $this->lease();
        $foreignTenant = Tenant::factory()->create();
        $foreignRouter = Router::factory()->online()->create(['tenant_id' => $foreignTenant->id]);
        app(TenantContext::class)->run($lease->tenant_id, fn () => $lease->update(['router_id' => $foreignRouter->id]));
        $this->mock(RouterOsClient::class, fn (MockInterface $client) => $client->shouldNotReceive('execute'));

        $this->artisan(self::COMMAND)->expectsOutputToContain('live session snapshot failed')->assertSuccessful();
        $this->assertDatabaseHas('subscription_ip_leases', ['id' => $lease->id, 'released_at' => null]);
    }

    public function test_outage_recovery_survives_a_worker_restart_and_restores_a_device_slot(): void
    {
        config(['cache.default' => 'database', 'radius_allocation.reconcile_confirmed' => true]);
        [$abandoned] = $this->lease();
        [$connected] = $this->lease($abandoned);
        $router = $this->monitoredRouter($abandoned);
        $recovery = app(RouterLeaseRecovery::class);
        $recovery->observe($router, true, '1w2d3h4m5s');
        $recovery->observe($router, false, null);
        $this->assertNull($recovery->state($router));

        $recovery->observe($router, true, '30s');
        $this->routerResponses([[], [$connected], [], [$connected]]);
        $this->artisan(self::COMMAND, ['--recovering' => true])->expectsOutputToContain('Observed absent lease')->assertSuccessful();

        Cache::forgetDriver('database');
        $this->travel(4)->minutes();
        $this->artisan(self::COMMAND, ['--recovering' => true])->assertSuccessful();
        $this->assertDatabaseHas('subscription_ip_leases', ['id' => $abandoned->id, 'released_at' => null]);
        $this->travel(1)->minute();
        $this->artisan(self::COMMAND, ['--recovering' => true])->expectsOutputToContain("Released lease {$abandoned->id}")->assertSuccessful();
        $this->assertDatabaseHas('subscription_ip_leases', ['id' => $connected->id, 'released_at' => null]);
        $this->assertNull($recovery->state($router)['due_at']);

        app(TenantContext::class)->run($abandoned->tenant_id, function () use ($abandoned): void {
            $subscription = Subscription::query()->where('tenant_id', $abandoned->tenant_id)->findOrFail($abandoned->subscription_id);
            $this->assertSame(
                $abandoned->ip_address,
                app(SubscriptionIpAllocationService::class)->allocate($subscription, $subscription->router_id, 'after-outage')->ip_address,
            );
        });
    }

    public function test_uptime_reset_queues_recovery_even_without_an_offline_sample(): void
    {
        config(['radius_allocation.reconcile_confirmed' => true]);
        [$lease] = $this->lease();
        $router = $this->monitoredRouter($lease);
        $recovery = app(RouterLeaseRecovery::class);
        $recovery->observe($router, true, '2d01:10:00');
        $recovery->observe($router, true, '2d01:11:00');
        $this->assertNull($recovery->state($router));
        $recovery->observe($router, true, '1m');
        $recoveryKey = $recovery->state($router)['key'];
        $recovery->observe($router, true, '2m');
        $this->assertSame($recoveryKey, $recovery->state($router)['key']);
    }

    private function monitoredRouter(SubscriptionIpLease $lease): Router
    {
        return app(TenantContext::class)->run($lease->tenant_id, function () use ($lease): Router {
            $router = Router::query()->where('tenant_id', $lease->tenant_id)->findOrFail($lease->router_id);
            $router->update(['enable_monitoring' => true]);

            return $router;
        });
    }

    private function routerResponses(array $responses): void
    {
        $this->mock(RouterOsClient::class, function (MockInterface $client) use ($responses): void {
            $client->shouldReceive('execute')->andReturnUsing(fn ($router, $callback) => $callback(null, $client));
            $client->shouldReceive('writeSentence');
            $client->shouldReceive('readResponse')->times(count($responses))->andReturnUsing(function () use (&$responses): array {
                $response = array_shift($responses);
                if ($response instanceof RuntimeException) {
                    throw $response;
                }

                return array_map(fn ($lease): array => ['address' => $lease->ip_address], $response);
            });
        });
    }

    /** @return array{SubscriptionIpLease, IpAddress} */
    private function lease(?SubscriptionIpLease $sameRouter = null, bool $reserved = false): array
    {
        Queue::fake();
        $tenantId = $sameRouter?->tenant_id ?? Tenant::factory()->create()->id;

        return app(TenantContext::class)->run($tenantId, function () use ($tenantId, $sameRouter, $reserved): array {
            $routerId = $sameRouter?->router_id ?? Router::factory()->online()->create(['tenant_id' => $tenantId, 'vendor' => 'mikrotik'])->id;
            $network = '10.44.'.++$this->network;
            $pool = IpPool::factory()->create(['tenant_id' => $tenantId, 'router_id' => $routerId, 'status' => 'active', 'network_address' => $network.'.0', 'cidr' => 24]);
            $customer = Customer::factory()->active()->create(['tenant_id' => $tenantId]);
            $plan = Plan::factory()->create(['tenant_id' => $tenantId]);
            $subscription = Subscription::factory()->create([
                'tenant_id' => $tenantId, 'router_id' => $routerId, 'customer_id' => $customer->id, 'plan_id' => $plan->id,
                'ip_pool_id' => $pool->id, 'concurrent_devices' => 2, 'service_type' => 'hotspot', 'ip_management' => 'system', 'ip_allocation' => $reserved ? 'reserved_set' : 'dynamic_pool',
            ]);
            $ip = IpAddress::factory()->create([
                'tenant_id' => $tenantId, 'ip_pool_id' => $pool->id, 'subscription_code' => $subscription->subscription_code,
                'status' => $reserved ? 'reserved' : 'assigned', 'customer_id' => $customer->id, 'ip_address' => $network.'.10',
            ]);
            if ($reserved) {
                $subscription->update(['reserved_ip_addresses' => [$ip->ip_address]]);
            }
            $lease = $subscription->ipLeases()->create([
                'tenant_id' => $tenantId, 'router_id' => $routerId, 'ip_address_id' => $ip->id, 'ip_address' => $ip->ip_address,
                'token' => fake()->uuid(), 'confirmed_at' => now()->subHour(), 'last_seen_at' => now()->subHour(),
            ]);

            return [$lease, $ip];
        });
    }
}
