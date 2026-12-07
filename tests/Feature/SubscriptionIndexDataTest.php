<?php

namespace Tests\Feature;

use App\Jobs\BulkDeleteModelsJob;
use App\Models\BulkDeletionRun;
use App\Models\Customer;
use App\Models\ImportExportRun;
use App\Models\Plan;
use App\Models\Router;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class SubscriptionIndexDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_contact_search_is_shared_by_the_indexes_export_and_bulk_deletion(): void
    {
        Storage::fake('local');
        $tenant = $this->createTenant('search-net');
        $otherTenant = $this->createTenant('other-search-net');
        $admin = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'owner', 'status' => 'active']);
        $customer = Customer::factory()->individual()->active()->create([
            'tenant_id' => $tenant->id,
            'customer_code' => 'CUS-SEARCH-PRIMARY',
            'first_name' => 'Ali',
            'last_name' => 'Rezaei',
            'name' => 'Legacy Index Name',
            'email' => 'Ali.Contact@example.test',
            'phone' => '072 971 1208',
            'mobile' => '+۹۸ (۹۱۲) ۳۴۵-۶۷۸۹',
        ]);
        $subscription = Subscription::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'plan_id' => Plan::factory()->create(['tenant_id' => $tenant->id])->id,
            'subscription_code' => 'SUB-SEARCH-PRIMARY',
            'connection_type' => 'pppoe',
            'pppoe_username' => 'primary.contact',
            'pppoe_password' => 'test-password',
            'base_price' => 50,
            'total_price' => 50,
            'billing_cycle' => 'monthly',
            'status' => 'active',
            'ip_address' => '192.0.2.15',
        ]);
        $otherCustomer = Customer::factory()->individual()->active()->create([
            'tenant_id' => $otherTenant->id,
            'customer_code' => 'CUS-SEARCH-OTHER',
            'first_name' => 'Ali',
            'last_name' => 'Rezaei',
            'name' => 'Other Tenant',
            'email' => 'Ali.Contact@other.test',
            'phone' => '0729711208',
            'mobile' => '09123456789',
        ]);
        Subscription::create([
            'tenant_id' => $otherTenant->id,
            'customer_id' => $otherCustomer->id,
            'plan_id' => Plan::factory()->create(['tenant_id' => $otherTenant->id])->id,
            'subscription_code' => 'SUB-SEARCH-OTHER',
            'connection_type' => 'pppoe',
            'pppoe_username' => 'other.contact',
            'pppoe_password' => 'test-password',
            'base_price' => 50,
            'total_price' => 50,
            'billing_cycle' => 'monthly',
            'status' => 'active',
            'ip_address' => '192.0.2.15',
        ]);
        $this->actingAs($admin);

        foreach (['ALI   rez', 'Reza', 'ALI.CONTACT@', '09123456789', '+98 912 345 6789', '۰۹۱۲', '3456789', '0729711208', '9711208', '192.0.2.15'] as $term) {
            $filters = ['search' => $term, 'status' => 'active', 'per_page' => 1];
            $this->getJson(route('customers.data', $filters))->assertOk()
                ->assertJsonPath('pagination.total', 1)->assertJsonPath('customers.0.id', $customer->id);
            $this->getJson(route('subscriptions.data', $filters))->assertOk()
                ->assertJsonPath('pagination.total', 1)->assertJsonPath('subscriptions.0.id', $subscription->id);
        }

        $this->getJson(route('customers.data', ['search' => 'CUS-SEARCH-PRIMARY']))->assertOk()
            ->assertJsonPath('customers.0.id', $customer->id);
        $this->getJson(route('subscriptions.data', ['search' => 'SUB-SEARCH-PRIMARY']))->assertOk()
            ->assertJsonPath('subscriptions.0.id', $subscription->id);
        $this->getJson(route('subscriptions.data', ['search' => '09123456789', 'status' => 'pending']))
            ->assertOk()->assertJsonPath('pagination.total', 0);
        $this->getJson(route('subscriptions.data', ['search' => '192.0.2.1']))
            ->assertOk()->assertJsonPath('pagination.total', 0);

        $business = Customer::factory()->business()->active()->create([
            'tenant_id' => $tenant->id,
            'company_name' => 'Northern Fiber Cooperative',
            'name' => 'Legacy Business Name',
        ]);
        $this->getJson(route('customers.data', ['search' => 'North Coop']))->assertOk()
            ->assertJsonPath('customers.0.id', $business->id);

        $this->post(route('subscriptions.export'), ['search' => '192.0.2.15'])->assertRedirect(route('subscriptions.index'));
        $export = ImportExportRun::query()->where('tenant_id', $tenant->id)->latest('id')->firstOrFail();
        $this->assertSame(1, $export->total_rows);
        Storage::disk($export->disk)->assertExists($export->file_path);

        $legacyRun = BulkDeletionRun::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $admin->id,
            'module' => BulkDeletionRun::MODULE_SUBSCRIPTIONS,
            'action' => BulkDeletionRun::ACTION_DELETE,
            'selection_mode' => BulkDeletionRun::SELECTION_ALL,
            'filters' => ['search' => '0729711208', 'customer_search' => true],
            'status' => BulkDeletionRun::STATUS_QUEUED,
        ]);
        BulkDeleteModelsJob::dispatchSync($legacyRun->id);
        $this->assertSame(0, $legacyRun->refresh()->deleted_count);
        $this->assertNotSoftDeleted($subscription);

        $this->postJson(route('subscriptions.bulk-destroy'), ['search' => '0729711208', 'selection_mode' => 'all'])
            ->assertSuccessful();
        $this->assertSoftDeleted($subscription);
        $this->postJson(route('customers.bulk-destroy'), ['search' => '0729711208', 'selection_mode' => 'all'])
            ->assertSuccessful();
        $this->assertSoftDeleted($customer);
        $this->assertNotSoftDeleted($otherCustomer);
    }

    public function test_subscriptions_index_data_excludes_passwords_and_includes_connection_status(): void
    {
        config(['security.redact_credentials' => true]);
        $tenant = $this->createTenant('alpha-net');
        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'admin',
            'status' => 'active',
        ]);

        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'customer_code' => 'CUS-SEARCH-0001',
            'customer_type' => 'individual',
            'first_name' => 'Alpha',
            'last_name' => 'User',
            'name' => 'Alpha User',
            'email' => 'alpha.search@example.com',
            'mobile' => '555-0001',
            'address_line1' => '123 Network Street',
            'city' => 'Springfield',
            'country' => 'United States',
            'status' => 'active',
            'billing_type' => 'postpaid',
            'billing_enabled' => true,
            'balance' => 0,
            'credit_limit' => 100,
            'tax_exempt' => false,
        ]);

        $plan = Plan::factory()->create(['tenant_id' => $tenant->id,
            'status' => 'active',
        ]);

        $router = Router::factory()->create([
            'tenant_id' => $tenant->id,
            'status' => 'online',
        ]);

        Subscription::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'subscription_code' => 'SUB-0001',
            'plan_id' => $plan->id,
            'router_id' => $router->id,
            'connection_type' => 'pppoe',
            'pppoe_username' => 'alpha.user',
            'pppoe_password' => 'secret-pass',
            'base_price' => 50,
            'total_price' => 50,
            'billing_cycle' => 'monthly',
            'billing_enabled' => true,
            'status' => 'active',
        ]);

        $response = $this->actingAs($admin)->getJson(route('subscriptions.data'));

        $response->assertOk();
        $response->assertJsonPath('subscriptions.0.pppoe_username', 'alpha.user');
        $response->assertJsonMissingPath('subscriptions.0.pppoe_password');
        $response->assertJsonPath('subscriptions.0.connection_status', 'offline');
        $response->assertJsonPath('subscriptions.0.connection_type', 'pppoe');
    }

    public function test_subscriptions_index_search_matches_partial_pppoe_username(): void
    {
        $tenant = $this->createTenant('alpha-net');
        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'admin',
            'status' => 'active',
        ]);

        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'customer_code' => 'CUS-SEARCH-0002',
            'customer_type' => 'individual',
            'first_name' => 'Beta',
            'last_name' => 'User',
            'name' => 'Beta User',
            'email' => 'beta.search@example.com',
            'mobile' => '555-0002',
            'address_line1' => '456 Network Street',
            'city' => 'Springfield',
            'country' => 'United States',
            'status' => 'active',
            'billing_type' => 'postpaid',
            'billing_enabled' => true,
            'balance' => 0,
            'credit_limit' => 100,
            'tax_exempt' => false,
        ]);

        $plan = Plan::factory()->create(['tenant_id' => $tenant->id, 'status' => 'active']);

        $router = Router::factory()->create([
            'tenant_id' => $tenant->id,
            'status' => 'online',
        ]);

        Subscription::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'subscription_code' => 'SUB-0001',
            'plan_id' => $plan->id,
            'router_id' => $router->id,
            'connection_type' => 'pppoe',
            'pppoe_username' => 'alpha.user',
            'pppoe_password' => 'secret-pass',
            'base_price' => 50,
            'total_price' => 50,
            'billing_cycle' => 'monthly',
            'billing_enabled' => true,
            'status' => 'active',
        ]);

        Subscription::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'subscription_code' => 'SUB-0002',
            'plan_id' => $plan->id,
            'router_id' => $router->id,
            'connection_type' => 'pppoe',
            'pppoe_username' => 'beta.user',
            'pppoe_password' => 'secret-pass-2',
            'base_price' => 60,
            'total_price' => 60,
            'billing_cycle' => 'monthly',
            'billing_enabled' => true,
            'status' => 'active',
        ]);

        $response = $this->actingAs($admin)->getJson(route('subscriptions.data', ['search' => 'alpha']));

        $response->assertOk();
        $this->assertSame(1, $response->json('pagination.total'));
        $response->assertJsonPath('subscriptions.0.pppoe_username', 'alpha.user');
    }

    public function test_subscription_stats_include_online_user_count(): void
    {
        $tenant = $this->createTenant('alpha-net');
        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'admin',
            'status' => 'active',
        ]);

        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'customer_code' => 'CUS-STATS-0001',
            'customer_type' => 'individual',
            'first_name' => 'Gamma',
            'last_name' => 'User',
            'name' => 'Gamma User',
            'email' => 'gamma.stats@example.com',
            'mobile' => '555-0003',
            'address_line1' => '789 Network Street',
            'city' => 'Springfield',
            'country' => 'United States',
            'status' => 'active',
            'billing_type' => 'postpaid',
            'billing_enabled' => true,
            'balance' => 0,
            'credit_limit' => 100,
            'tax_exempt' => false,
        ]);

        $plan = Plan::factory()->create(['tenant_id' => $tenant->id, 'status' => 'active']);

        $router = Router::factory()->create([
            'tenant_id' => $tenant->id,
            'status' => 'online',
        ]);

        Subscription::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'subscription_code' => 'SUB-0003',
            'plan_id' => $plan->id,
            'router_id' => $router->id,
            'connection_type' => 'pppoe',
            'pppoe_username' => 'gamma.user',
            'pppoe_password' => 'secret-pass-3',
            'base_price' => 60,
            'total_price' => 60,
            'billing_cycle' => 'monthly',
            'billing_enabled' => true,
            'status' => 'active',
            'connection_status' => 'online',
        ]);

        Subscription::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'subscription_code' => 'SUB-0004',
            'plan_id' => $plan->id,
            'router_id' => $router->id,
            'connection_type' => 'pppoe',
            'pppoe_username' => 'delta.user',
            'pppoe_password' => 'secret-pass-4',
            'base_price' => 60,
            'total_price' => 60,
            'billing_cycle' => 'monthly',
            'billing_enabled' => true,
            'status' => 'active',
            'connection_status' => 'offline',
        ]);

        $response = $this->actingAs($admin)->getJson(route('subscriptions.stats'));

        $response->assertOk();
        $response->assertJsonPath('online', 1);
        $response->assertJsonPath('active', 2);
        $response->assertJsonPath('total', 2);
    }

    private function createTenant(string $slug): Tenant
    {
        return Tenant::create([
            'id' => (string) Str::uuid(),
            'name' => Str::headline($slug),
            'slug' => $slug,
            'company_name' => Str::headline($slug),
            'email' => $slug.'@example.com',
            'timezone' => 'UTC',
            'status' => 'active',
        ]);
    }
}
