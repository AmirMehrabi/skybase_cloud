<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Support\Notifications\NotificationEventRegistry;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BillingService
{
    public function reviewOneTimeInvoice(array $input): array
    {
        $customer = Customer::query()->whereKey($input['customer_id'])->first();
        if (! $customer) {
            throw ValidationException::withMessages(['customer_id' => 'Select an available customer.']);
        }

        $referenceId = $input['reference_subscription_id'] ?? null;
        if ($referenceId !== null && ! $customer->subscriptions()->whereKey($referenceId)->exists()) {
            throw ValidationException::withMessages(['reference_subscription_id' => 'Select a subscription belonging to this customer.']);
        }

        $today = Invoice::billingToday()->toDateString();
        if ($input['due_date'] < $today) {
            throw ValidationException::withMessages(['due_date' => 'The due date must be today or later.']);
        }

        $taxResolver = app(TaxResolverService::class);
        $tax = $taxResolver->resolve($customer);
        $rows = [];
        foreach ($input['items'] as $item) {
            $subtotal = round((float) $item['unit_price'] * 100) * (int) $item['quantity'] / 100;
            $taxAmount = $taxResolver->calculate($subtotal, $tax['percentage']);
            $rows[] = [
                'description' => $item['description'],
                'quantity' => (int) $item['quantity'],
                'unit_price' => (float) $item['unit_price'],
                'subtotal' => $subtotal,
                'tax_percentage' => $tax['percentage'],
                'tax_amount' => $taxAmount,
                'total' => round($subtotal + $taxAmount, 2),
            ];
        }

        $total = round(array_sum(array_column($rows, 'total')), 2);
        if ($total <= 0 || $total > 9999999999.99) {
            throw ValidationException::withMessages(['items' => 'The invoice total must be positive and within the supported amount.']);
        }

        $review = [
            'issue_date' => $today,
            'due_date' => $input['due_date'],
            'currency' => tenant()->currency,
            'tax_label' => $tax['label'],
            'items' => $rows,
            'subtotal' => round(array_sum(array_column($rows, 'subtotal')), 2),
            'tax_total' => round(array_sum(array_column($rows, 'tax_amount')), 2),
            'total' => $total,
        ];
        $review['review_token'] = hash_hmac('sha256', json_encode([
            tenant_id(), (int) $customer->id, (int) $referenceId, $input['notes'] ?? null, $input['submission_key'], $review,
        ], JSON_THROW_ON_ERROR), config('app.key'));

        return $review;
    }

    public function issueOneTimeInvoice(array $input): Invoice
    {
        $matchingInvoice = Invoice::query()->where('submission_key', $input['submission_key']);
        if ($existing = (clone $matchingInvoice)->first()) {
            return $existing;
        }

        try {
            return (new Invoice)->getConnection()->transaction(function () use ($input): Invoice {
                $review = $this->reviewOneTimeInvoice($input);
                if (! hash_equals($review['review_token'], $input['review_token'] ?? '')) {
                    throw ValidationException::withMessages(['review_token' => 'Review the current invoice totals before issuing.']);
                }

                $invoice = Invoice::create([
                    'tenant_id' => tenant_id(),
                    'customer_id' => $input['customer_id'],
                    'reference_subscription_id' => $input['reference_subscription_id'] ?? null,
                    'type' => 'one_time',
                    'submission_key' => $input['submission_key'],
                    'invoice_number' => $this->generateInvoiceNumber(tenant_id()),
                    'issue_date' => $review['issue_date'],
                    'due_date' => $review['due_date'],
                    'subtotal' => $review['subtotal'],
                    'tax_total' => $review['tax_total'],
                    'total' => $review['total'],
                    'balance_due' => $review['total'],
                    'notes' => $input['notes'] ?? null,
                    'status' => 'issued',
                ]);

                foreach ($review['items'] as $item) {
                    $invoice->items()->create(['tenant_id' => $invoice->tenant_id] + $item);
                }

                $invoice->getConnection()->afterCommit(function () use ($invoice): void {
                    try {
                        app(TenantNotificationService::class)->notifyCustomer($invoice->customer, NotificationEventRegistry::INVOICE_CREATED, [
                            'title' => 'Your invoice is ready',
                            'body' => "Invoice {$invoice->invoice_number} is ready for review.",
                            'category' => 'billing',
                            'action_url' => route('customer.invoices.index'),
                            'event_identity' => 'invoice-created:'.$invoice->id,
                        ], $invoice);
                    } catch (\Throwable $exception) {
                        report($exception);
                    }
                });

                return $invoice;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if ($existing = $matchingInvoice->first()) {
                return $existing;
            }

            throw $exception;
        }
    }

    public function createInvoiceForSubscription(Subscription $subscription, ?CarbonInterface $periodStart = null, bool $includeOneTimeItems = false): ?Invoice
    {
        if (app(TenantContext::class)->id() === null) {
            return app(TenantContext::class)->run($subscription->tenant_id, fn (): ?Invoice => $this->createInvoiceForSubscription($subscription, $periodStart, $includeOneTimeItems));
        }
        abort_unless(app(TenantContext::class)->id() === (string) $subscription->tenant_id, 403);

        $subscription->loadMissing(['customer.organization', 'plan', 'items']);

        if (! $subscription->isBillable()) {
            return null;
        }

        return DB::transaction(function () use ($subscription, $periodStart, $includeOneTimeItems) {
            $lockedSubscription = Subscription::withoutGlobalScopes()->where('tenant_id', tenant_id())
                ->withoutTrashed()
                ->where('tenant_id', $subscription->tenant_id)
                ->with(['customer.organization', 'plan', 'items'])
                ->lockForUpdate()
                ->findOrFail($subscription->id);

            if (! $lockedSubscription->isBillable()) {
                return null;
            }

            $periodStart = $periodStart
                ? Carbon::parse($periodStart)->startOfDay()
                : Carbon::parse(
                    $lockedSubscription->next_billing_date
                        ?? $lockedSubscription->start_date
                        ?? $lockedSubscription->activation_date
                        ?? now(),
                )->startOfDay();

            $periodEnd = $lockedSubscription->billingPeriodEndFor($periodStart)->startOfDay();

            $existingInvoice = Invoice::withoutGlobalScopes()->where('tenant_id', tenant_id())
                ->where('tenant_id', $lockedSubscription->tenant_id)
                ->where('subscription_id', $lockedSubscription->id)
                ->whereDate('billing_period_start', $periodStart)
                ->whereDate('billing_period_end', $periodEnd)
                ->first();

            if ($existingInvoice) {
                return $existingInvoice;
            }

            $items = $lockedSubscription->items
                ->filter(fn ($item) => $item->recurring || $includeOneTimeItems)
                ->values();

            if ($items->isEmpty()) {
                return null;
            }

            $issueDate = Invoice::billingToday();
            $dueDate = $issueDate->copy()->addDays(max(1, $lockedSubscription->effectiveGracePeriodDays()));

            try {
                $invoice = Invoice::withoutGlobalScopes()->create([
                    'tenant_id' => $lockedSubscription->tenant_id,
                    'customer_id' => $lockedSubscription->customer_id,
                    'subscription_id' => $lockedSubscription->id,
                    'invoice_number' => $this->generateInvoiceNumber($lockedSubscription->tenant_id),
                    'billing_period_start' => $periodStart->toDateString(),
                    'billing_period_end' => $periodEnd->toDateString(),
                    'issue_date' => $issueDate->toDateString(),
                    'due_date' => $dueDate->toDateString(),
                    'status' => 'issued',
                ]);
            } catch (QueryException $exception) {
                $duplicate = Invoice::withoutGlobalScopes()->where('tenant_id', tenant_id())
                    ->where('tenant_id', $lockedSubscription->tenant_id)
                    ->where('subscription_id', $lockedSubscription->id)
                    ->whereDate('billing_period_start', $periodStart)
                    ->whereDate('billing_period_end', $periodEnd)
                    ->first();

                if ($duplicate) {
                    return $duplicate;
                }

                throw $exception;
            }

            foreach ($items as $item) {
                $invoice->items()->create([
                    'subscription_item_id' => $item->id,
                    'description' => $item->description,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'discount_amount' => $item->discount_amount,
                    'discount_type' => $item->discount_type,
                    'tax_percentage' => $item->tax_percentage,
                    'tax_amount' => $item->tax_amount,
                    'subtotal' => $item->subtotal,
                    'total' => $item->total,
                ]);
            }

            $invoice->recalculateTotals();
            $invoice = $invoice->fresh(['items', 'customer', 'subscription']);

            if ($invoice->customer) {
                app(TenantNotificationService::class)->notifyCustomer($invoice->customer, NotificationEventRegistry::INVOICE_CREATED, [
                    'title' => 'Your invoice is ready',
                    'body' => "Invoice {$invoice->invoice_number} is ready for review.",
                    'category' => 'billing',
                    'action_url' => route('customer.invoices.index'),
                ], $invoice);
            }

            $lockedSubscription->update([
                'next_billing_date' => $periodEnd->copy()->addDay()->toDateString(),
                'last_billed_at' => now(),
            ]);

            return $invoice;
        });
    }

    public function generateDueInvoices(?CarbonInterface $asOf = null): int
    {
        if (app(TenantContext::class)->id() === null) {
            $total = 0;
            foreach (Tenant::query()->where('status', 'active')->cursor() as $tenant) {
                $total += app(TenantContext::class)->run($tenant->id, fn (): int => $this->generateDueInvoices($asOf));
            }

            return $total;
        }

        $asOf = $asOf ? Carbon::parse($asOf)->startOfDay() : Invoice::billingToday();
        $created = 0;

        Subscription::withoutGlobalScopes()->where('tenant_id', tenant_id())
            ->withoutTrashed()
            ->with(['customer.organization', 'plan', 'items'])
            ->where('billing_enabled', true)
            ->whereIn('status', ['pending', 'active'])
            ->whereHas('customer', function ($query) {
                $query->withoutGlobalScopes()->where('billing_enabled', true);
            })
            ->where(function ($query) {
                $query->whereDoesntHave('customer.organization', function ($query) {
                    $query->withoutGlobalScopes()->where('billing_enabled', true);
                })->orWhereHas('customer.organization', function ($query) {
                    $query->withoutGlobalScopes()
                        ->where('billing_enabled', true)
                        ->whereColumn('organizations.default_plan_id', 'subscriptions.plan_id');
                });
            })
            ->where(function ($query) use ($asOf) {
                $query->whereNull('next_billing_date')
                    ->orWhereDate('next_billing_date', '<=', $asOf->toDateString());
            })
            ->chunkById(100, function ($subscriptions) use (&$created) {
                foreach ($subscriptions as $subscription) {
                    if ($this->createInvoiceForSubscription($subscription)) {
                        $created++;
                    }
                }
            });

        return $created;
    }

    public function markOverdueInvoices(?CarbonInterface $asOf = null): int
    {
        if (app(TenantContext::class)->id() === null) {
            $total = 0;
            foreach (Tenant::query()->where('status', 'active')->cursor() as $tenant) {
                $total += app(TenantContext::class)->run($tenant->id, fn (): int => $this->markOverdueInvoices($asOf));
            }

            return $total;
        }

        $asOf = $asOf ? Carbon::parse($asOf)->startOfDay() : Invoice::billingToday();

        return Invoice::withoutGlobalScopes()->where('tenant_id', tenant_id())
            ->withoutTrashed()
            ->outstanding()
            ->where('status', '!=', 'overdue')
            ->whereDate('due_date', '<', $asOf->toDateString())
            ->update(['status' => 'overdue']);
    }

    public function suspendOverdueSubscriptions(?CarbonInterface $asOf = null): int
    {
        if (app(TenantContext::class)->id() === null) {
            $total = 0;
            foreach (Tenant::query()->where('status', 'active')->cursor() as $tenant) {
                $total += app(TenantContext::class)->run($tenant->id, fn (): int => $this->suspendOverdueSubscriptions($asOf));
            }

            return $total;
        }

        $asOf = $asOf ? Carbon::parse($asOf)->startOfDay() : Invoice::billingToday();
        $suspended = 0;

        $eligibleSubscriptions = Subscription::withoutGlobalScopes()->where('tenant_id', tenant_id())
            ->withoutTrashed()
            ->where('status', 'active')
            ->where('billing_enabled', true)
            ->where('auto_suspension_enabled', true)
            ->whereHas('customer', function ($query) {
                $query->withoutGlobalScopes()->where('customers.tenant_id', tenant_id())->where('billing_enabled', true);
            })
            ->where(function ($query) {
                $query->whereDoesntHave('customer.organization', function ($query) {
                    $query->withoutGlobalScopes()->where('organizations.tenant_id', tenant_id())->where('billing_enabled', true);
                })->orWhereHas('customer.organization', function ($query) {
                    $query->withoutGlobalScopes()
                        ->where('billing_enabled', true)
                        ->where('organizations.tenant_id', tenant_id())
                        ->whereColumn('organizations.default_plan_id', 'subscriptions.plan_id');
                });
            })
            ->whereHas('invoices', function ($query) use ($asOf) {
                $query->withoutGlobalScopes()
                    ->where('invoices.tenant_id', tenant_id())
                    ->withoutTrashed()
                    ->outstanding()
                    ->pastPaymentDeadline($asOf->toDateString());
            });

        $eligibleSubscriptions->chunkById(100, function ($subscriptions) use ($eligibleSubscriptions, &$suspended): void {
            foreach ($subscriptions as $subscription) {
                $restricted = $subscription->getConnection()->transaction(function () use ($eligibleSubscriptions, $subscription): bool {
                    $eligibleSubscription = (clone $eligibleSubscriptions)->whereKey($subscription->id)->lockForUpdate()->first();

                    return $eligibleSubscription && app(SubscriptionRestrictionService::class)->restrict(
                        $eligibleSubscription,
                        'billing',
                        'Automatic enforcement for invoices beyond the payment deadline.',
                    );
                });

                $suspended += (int) $restricted;
            }
        });

        return $suspended;
    }

    public function reconcileSubscriptionAfterPayment(Subscription $subscription, ?CarbonInterface $asOf = null): void
    {
        if (app(TenantContext::class)->id() === null) {
            app(TenantContext::class)->run($subscription->tenant_id, fn () => $this->reconcileSubscriptionAfterPayment($subscription, $asOf));

            return;
        }

        abort_unless(app(TenantContext::class)->id() === (string) $subscription->tenant_id, 403);

        $subscription->getConnection()->transaction(function () use ($subscription, $asOf): void {
            $subscription = Subscription::withoutGlobalScopes()->withoutTrashed()
                ->where('tenant_id', $subscription->tenant_id)->whereKey($subscription->id)->lockForUpdate()->first();

            if (! $subscription) {
                return;
            }

            $asOf = $asOf ? Carbon::parse($asOf)->startOfDay() : Invoice::billingToday();
            $hasDelinquentInvoice = $subscription->invoices()->withoutGlobalScopes()->where('tenant_id', $subscription->tenant_id)->withoutTrashed()->outstanding()
                ->pastPaymentDeadline($asOf->toDateString())->exists();

            if (! $hasDelinquentInvoice) {
                app(SubscriptionRestrictionService::class)->clear($subscription, 'billing', 'No delinquent invoices remain.');
            }
        });
    }

    public function run(?CarbonInterface $asOf = null): array
    {
        return [
            'created_invoices' => $this->generateDueInvoices($asOf),
            'marked_overdue' => $this->markOverdueInvoices($asOf),
            'suspended_subscriptions' => $this->suspendOverdueSubscriptions($asOf),
        ];
    }

    protected function generateInvoiceNumber(string $tenantId): string
    {
        do {
            $number = 'INV-'.now()->format('ymd').'-'.strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        } while (
            Invoice::withoutGlobalScopes()->where('tenant_id', tenant_id())
                ->where('tenant_id', $tenantId)
                ->where('invoice_number', $number)
                ->exists()
        );

        return $number;
    }
}
