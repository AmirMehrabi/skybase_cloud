<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\SubscriptionRestriction;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserGroup;
use App\Services\BillingService;
use App\Services\TenantContext;
use App\Services\TenantNotificationService;
use App\Support\Notifications\NotificationEventRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class OneTimeInvoiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_billing_staff_can_issue_and_collect_an_itemized_invoice_without_a_subscription(): void
    {
        [$tenant, $staff, $customer] = $this->account();
        Setting::set('billing.tax', ['enabled' => true, 'percentage' => 7.5], 'json', $tenant->id);
        $this->partialMock(TenantNotificationService::class)
            ->shouldReceive('notifyCustomer')
            ->once()
            ->with(
                Mockery::on(fn (Customer $recipient): bool => $recipient->is($customer)),
                NotificationEventRegistry::INVOICE_CREATED,
                Mockery::type('array'),
                Mockery::type(Invoice::class),
            );

        $input = $this->payload($customer);

        $this->actingAs($staff)->get(route('billing.invoices.create'))->assertOk()->assertSee('Create One-time Invoice');
        $this->getJson(route('billing.invoices.customer-options'))->assertJsonFragment(['id' => $customer->id]);
        $this->postJson(route('billing.invoices.store'), $input)->assertJsonValidationErrors('review_token');
        $review = $this->postJson(route('billing.invoices.review'), $input)
            ->assertOk()->assertJsonPath('tax_total', 4.13)->assertJsonPath('total', 59.14);

        $input['review_token'] = $review->json('review_token');
        $stale = array_replace($input, ['items' => [['description' => 'Router', 'quantity' => 1, 'unit_price' => '20.00']]]);
        $this->postJson(route('billing.invoices.store'), $stale)->assertJsonValidationErrors('review_token');

        $this->postJson(route('billing.invoices.store'), $input)->assertRedirect();
        $invoice = Invoice::query()->where('tenant_id', $tenant->id)->firstOrFail();
        $this->postJson(route('billing.invoices.store'), $input)->assertRedirect(route('billing.invoices.show', $invoice));
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('invoice_items', 2);
        $this->assertNull($invoice->billing_period_start);
        $this->assertNull($invoice->subscription_id);

        $this->app->forgetInstance(TenantNotificationService::class);
        $this->postJson(route('billing.invoices.payments.store', $invoice), [
            'amount' => 10, 'payment_method' => 'cash', 'paid_at' => today()->toDateString(),
        ])->assertCreated()->assertJsonPath('invoice.balance_due', '49.14');
        $this->patchJson(route('billing.invoices.cancel', $invoice))->assertUnprocessable();
        Setting::set('payment.payfast', [
            'enabled' => true, 'environment' => 'sandbox', 'label' => 'Pay now', 'methods' => ['cc'],
            'sandbox' => ['merchant_id' => '10000100', 'merchant_key' => 'test-key', 'passphrase' => 'test-pass'],
        ], 'json', $tenant->id);
        $this->actingAs($customer, 'customer')->get(route('customer.invoices.index'))
            ->assertOk()->assertSee('One-time')->assertSee('Installation')->assertSee('Router');
        $this->post(route('customer.invoices.pay', $invoice), ['method' => 'cc'])
            ->assertOk()->assertSee('Continue to PayFast');
        $this->assertDatabaseHas('gateway_payment_attempts', ['invoice_id' => $invoice->id, 'amount_minor' => 4914]);
    }

    public function test_reference_is_independent_of_subscription_enforcement(): void
    {
        [$tenant, $staff, $customer] = $this->account();
        $subscription = Subscription::factory()->create(['tenant_id' => $tenant->id, 'customer_id' => $customer->id, 'plan_id' => Plan::factory()->create(['tenant_id' => $tenant->id])->id, 'billing_enabled' => true, 'auto_suspension_enabled' => true]);
        $input = $this->payload($customer) + ['reference_subscription_id' => $subscription->id];
        $this->actingAs($staff);
        $input['review_token'] = $this->postJson(route('billing.invoices.review'), $input)->assertOk()->json('review_token');
        $this->postJson(route('billing.invoices.store'), $input)->assertRedirect();
        $invoice = Invoice::query()->where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame($subscription->id, $invoice->reference_subscription_id);
        $this->assertNull($invoice->subscription_id);
        app(TenantContext::class)->run($tenant->id, function () use ($invoice, $subscription): void {
            $invoice->update(['due_date' => today()->subDay()]);
            $this->assertSame(1, app(BillingService::class)->markOverdueInvoices());
            $this->assertSame(0, app(BillingService::class)->suspendOverdueSubscriptions());
            SubscriptionRestriction::create([
                'tenant_id' => $invoice->tenant_id, 'subscription_id' => $subscription->id,
                'type' => 'billing', 'effective_at' => now(),
            ]);
        });
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'overdue']);
        $this->postJson(route('billing.invoices.payments.store', $invoice), [
            'amount' => $invoice->total, 'payment_method' => 'cash', 'paid_at' => today()->toDateString(),
        ])->assertCreated();
        $this->assertDatabaseHas('subscription_restrictions', ['subscription_id' => $subscription->id, 'type' => 'billing', 'cleared_at' => null]);

        $input['submission_key'] = (string) Str::uuid();
        $input['review_token'] = $this->postJson(route('billing.invoices.review'), $input)->assertOk()->json('review_token');
        $this->postJson(route('billing.invoices.store'), $input)->assertRedirect();
        $replacement = Invoice::query()->where('tenant_id', $tenant->id)->where('submission_key', $input['submission_key'])->firstOrFail();
        $this->patchJson(route('billing.invoices.cancel', $replacement))->assertOk()->assertJsonPath('invoice.status', 'void');
    }

    public function test_validation_rejects_foreign_customers_unrelated_subscriptions_and_invalid_items(): void
    {
        [$tenant, $staff, $customer] = $this->account();
        [, , $foreignCustomer] = $this->account();
        $otherCustomer = Customer::factory()->create(['tenant_id' => $tenant->id]);
        $otherSubscription = Subscription::factory()->create(['tenant_id' => $tenant->id, 'customer_id' => $otherCustomer->id]);
        $this->actingAs($staff);
        $this->getJson(route('billing.invoices.customer-options', ['customer_id' => $foreignCustomer->id]))->assertNotFound();
        $this->postJson(route('billing.invoices.review'), $this->payload($foreignCustomer))->assertJsonValidationErrors('customer_id');
        $this->postJson(route('billing.invoices.review'), $this->payload($customer) + ['reference_subscription_id' => $otherSubscription->id])
            ->assertJsonValidationErrors('reference_subscription_id');
        $this->postJson(route('billing.invoices.review'), array_replace($this->payload($customer), [
            'due_date' => today()->subDay()->toDateString(),
        ]))->assertJsonValidationErrors('due_date');
        $this->postJson(route('billing.invoices.review'), array_replace($this->payload($customer), [
            'items' => [['description' => '', 'quantity' => 0, 'unit_price' => '0.001']],
        ]))->assertJsonValidationErrors(['items.0.description', 'items.0.quantity', 'items.0.unit_price']);
    }

    public function test_searchable_picker_seeds_scoped_options_and_finds_customer_codes_and_subscriptions(): void
    {
        [$tenant, $staff, $customer] = $this->account();
        [, , $foreignCustomer] = $this->account();
        $subscription = Subscription::factory()->create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'plan_id' => Plan::factory()->create(['tenant_id' => $tenant->id])->id,
        ]);

        $this->actingAs($staff)->get(route('billing.invoices.create'))->assertOk()
            ->assertViewHas('customerOptions', fn ($options): bool => $options->pluck('id')->all() === [$customer->id])
            ->assertSee('Search customers')->assertSee('Search subscriptions')
            ->assertSee('data-options="/billing/invoices/customer-options"', false);
        $this->getJson(route('billing.invoices.customer-options', ['search' => $customer->customer_code]))
            ->assertJsonCount(1)->assertJsonPath('0.id', $customer->id);
        $this->getJson(route('billing.invoices.customer-options', ['search' => $foreignCustomer->customer_code]))
            ->assertExactJson([]);
        $this->getJson(route('billing.invoices.customer-options', ['customer_id' => $customer->id]))
            ->assertJsonCount(1)->assertJsonPath('0.subscription_code', $subscription->subscription_code);
    }

    public function test_billing_access_is_limited_to_the_staff_user_group(): void
    {
        [$tenant, , $customer] = $this->account();
        $staffGroup = UserGroup::factory()->create(['tenant_id' => $tenant->id]);
        $customerGroup = UserGroup::factory()->create(['tenant_id' => $tenant->id]);
        $customer->forceFill(['user_group_id' => $customerGroup->id])->save();
        $staff = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'admin', 'user_group_id' => $staffGroup->id]);

        $this->actingAs($staff)->getJson(route('billing.invoices.customer-options'))->assertOk()->assertJsonMissing(['id' => $customer->id]);
        $this->postJson(route('billing.invoices.review'), $this->payload($customer))->assertJsonValidationErrors('customer_id');
        $this->postJson(route('billing.invoices.store'), $this->payload($customer))->assertJsonValidationErrors('customer_id');
    }

    private function account(): array
    {
        $tenant = Tenant::create([
            'id' => (string) Str::uuid(), 'name' => 'Test ISP', 'company_name' => 'Test ISP',
            'slug' => Str::random(10), 'email' => 'isp@example.com', 'status' => 'active', 'currency' => 'ZAR', 'timezone' => 'UTC',
        ]);

        return [
            $tenant,
            User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'owner']),
            Customer::factory()->create(['tenant_id' => $tenant->id, 'status' => 'active', 'tax_exempt' => false, 'billing_enabled' => true]),
        ];
    }

    private function payload(Customer $customer): array
    {
        return [
            'customer_id' => $customer->id,
            'submission_key' => (string) Str::uuid(),
            'due_date' => today('UTC')->addWeek()->toDateString(),
            'items' => [
                ['description' => 'Installation', 'quantity' => 1, 'unit_price' => '25.01'],
                ['description' => 'Router', 'quantity' => 2, 'unit_price' => '15.00'],
            ],
        ];
    }
}
