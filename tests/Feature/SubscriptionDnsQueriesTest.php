<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Plan;
use App\Models\Router;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class SubscriptionDnsQueriesTest extends TestCase
{
    use RefreshDatabase;

    private function subscription(): Subscription
    {
        $tenant = Tenant::create(['id' => (string) Str::uuid(), 'name' => 'Traffic ISP', 'slug' => 'traffic-isp', 'company_name' => 'Traffic ISP', 'email' => 'traffic@example.com', 'timezone' => 'UTC', 'status' => 'active']);
        $subscription = app(TenantContext::class)->run((string) $tenant->id, function () use ($tenant): Subscription {
            $customer = Customer::factory()->create(['tenant_id' => $tenant->id]);
            $plan = Plan::factory()->create(['tenant_id' => $tenant->id]);
            $router = Router::factory()->create(['tenant_id' => $tenant->id]);

            return Subscription::withoutEvents(fn () => Subscription::create(['tenant_id' => $tenant->id, 'customer_id' => $customer->id, 'plan_id' => $plan->id, 'router_id' => $router->id, 'subscription_code' => 'SUB-IPDR-TAB', 'name' => 'Traffic subscriber', 'connection_type' => 'pppoe', 'pppoe_username' => 'traffic', 'base_price' => 0, 'total_price' => 0, 'billing_cycle' => 'monthly', 'status' => 'active']));
        });
        $this->actingAs(User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'owner']));
        Http::preventStrayRequests();

        return $subscription;
    }

    public function test_dns_tab_is_lazy_and_can_run_without_flow_reporting(): void
    {
        $subscription = $this->subscription();
        config(['ipdr.enabled' => false, 'ipdr.dns_queries_enabled' => false]);
        $this->get(route('subscriptions.show', $subscription))->assertOk()->assertDontSee('Domains queried');
        $this->getJson(route('subscriptions.dns-queries', $subscription))->assertNotFound();

        config(['ipdr.dns_queries_enabled' => true, 'ipdr.dns_pilot_tenant' => 'another-tenant']);
        $this->get(route('subscriptions.show', $subscription))->assertOk()->assertDontSee('Domains queried');
        $this->getJson(route('subscriptions.dns-queries', $subscription))->assertNotFound();

        config(['ipdr.dns_pilot_tenant' => $subscription->tenant_id]);
        $this->get(route('subscriptions.show', ['subscription' => $subscription, 'tab' => 'dns-queries']))
            ->assertOk()->assertSee('Domains queried')->assertSee('subscription-dns-queries-panel')->assertDontSee('IPDR Traffic');
        Http::assertNothingSent();
    }

    public function test_dns_report_forwards_only_authorized_filters_and_audits_access(): void
    {
        $subscription = $this->subscription();
        config(['ipdr.dns_queries_enabled' => true, 'ipdr.url' => 'https://ipdr.example', 'ipdr.integration_token' => str_repeat('s', 48)]);
        Http::fake(['ipdr.example/*' => Http::response(['domains' => [['hostname' => 'example.test']]])]);
        $this->getJson(route('subscriptions.dns-queries', $subscription).'?page=2&subscription_id=999&tenant_id=spoofed')
            ->assertOk()->assertJsonPath('domains.0.hostname', 'example.test');
        Http::assertSent(fn ($request) => $request->hasHeader('X-Skybase-Tenant', (string) $subscription->tenant_id)
            && $request['subscription_id'] === (string) $subscription->id && $request['page'] === '2' && ! isset($request['tenant_id']));
        $this->assertDatabaseHas('activity_logs', [
            'tenant_id' => $subscription->tenant_id,
            'user_id' => auth()->id(),
            'model_id' => $subscription->id,
            'action' => 'subscription.dns_queries_viewed',
        ]);
        $this->getJson(route('subscriptions.dns-queries', $subscription).'?from=2026-01-01')
            ->assertUnprocessable()->assertJsonValidationErrors('to');
    }

    public function test_dns_report_fails_safely_when_collector_is_offline_and_blocks_other_tenants(): void
    {
        $subscription = $this->subscription();
        config(['ipdr.dns_queries_enabled' => true, 'ipdr.url' => 'https://ipdr.example', 'ipdr.integration_token' => str_repeat('s', 48)]);
        Http::fake(['ipdr.example/*' => Http::response([], 503)]);
        $this->getJson(route('subscriptions.dns-queries', $subscription))->assertServiceUnavailable();

        $other = Tenant::create(['id' => (string) Str::uuid(), 'name' => 'Other ISP', 'slug' => 'other-isp', 'company_name' => 'Other ISP', 'email' => 'other@example.com', 'timezone' => 'UTC', 'status' => 'active']);
        $this->actingAs(User::factory()->create(['tenant_id' => $other->id, 'role' => 'owner']));
        $this->getJson(route('subscriptions.dns-queries', $subscription))->assertNotFound();
    }
}
