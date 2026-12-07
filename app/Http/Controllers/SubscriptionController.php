<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSubscriptionRequest;
use App\Http\Requests\Subscription\BulkDeleteSubscriptionsRequest;
use App\Http\Requests\Subscription\RenewSubscriptionRequest;
use App\Http\Requests\Subscription\RevealCredentialsRequest;
use App\Http\Requests\Subscription\ShowSubscriptionRequest;
use App\Http\Requests\Subscription\UpdateSubscriptionBillingRequest;
use App\Http\Requests\Subscription\UpdateSubscriptionRequest;
use App\Jobs\BulkDeleteModelsJob;
use App\Jobs\Subscriptions\ActivateSubscriptionJob;
use App\Jobs\Subscriptions\SuspendSubscriptionJob;
use App\Models\ActivityLog;
use App\Models\BulkDeletionRun;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\IpAddress;
use App\Models\IpPool;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\RadiusPostAuthRecord;
use App\Models\Router;
use App\Models\Subscription;
use App\Models\SubscriptionIpRoute;
use App\Models\SubscriptionItem;
use App\Models\SubscriptionUsageCycle;
use App\Services\ActivityLogFormatter;
use App\Services\BillingService;
use App\Services\CommunicationDeliveryService;
use App\Services\CredentialVisibility;
use App\Services\MessageTemplateService;
use App\Services\Monitoring\RrdToolService;
use App\Services\Monitoring\SubscriptionBandwidthCollector;
use App\Services\OrganizationBillingService;
use App\Services\RadiusAccountingUsageService;
use App\Services\RadiusProvisioningService;
use App\Services\SecurityEventLogger;
use App\Services\SmsGatewayService;
use App\Services\SubscriptionDeletionService;
use App\Services\SubscriptionIpAllocationService;
use App\Services\SubscriptionIpRouteSyncService;
use App\Services\SubscriptionRenewalService;
use App\Services\SubscriptionSessionDisconnectService;
use App\Services\SubscriptionUsageService;
use App\Services\SuspendedPppoeEnforcement;
use App\Services\TaxResolverService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function __construct(
        protected BillingService $billing,
        protected OrganizationBillingService $organizationBilling,
        protected RadiusAccountingUsageService $radiusAccountingUsage,
        protected SubscriptionSessionDisconnectService $disconnectService,
        protected SubscriptionUsageService $subscriptionUsage,
        protected TaxResolverService $taxResolver,
        protected SubscriptionIpAllocationService $ipAllocator,
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function credentials(RevealCredentialsRequest $request, Subscription $subscription): JsonResponse
    {
        abort_unless((string) $subscription->tenant_id === (string) $request->user()->tenant_id, 403);
        app(SecurityEventLogger::class)->record('credentials.revealed', [
            'user_id' => $request->user()->id, 'tenant_id' => $subscription->tenant_id, 'resource_id' => $subscription->id, 'ip' => $request->ip(),
        ]);

        return response()->json(['password' => $subscription->pppoe_password])->header('Cache-Control', 'no-store');
    }

    public function sendCredentialsSms(RevealCredentialsRequest $request, Subscription $subscription): RedirectResponse
    {
        abort_unless((string) $subscription->tenant_id === (string) tenant()->id, 403);
        $subscription->loadMissing('customer');
        $customer = $subscription->customer;
        $phone = $customer?->mobile ?: $customer?->phone;
        $password = (string) $subscription->pppoe_password;
        if (! $phone || ! $password || ! $subscription->pppoe_username) {
            throw ValidationException::withMessages(['sms' => 'A customer phone, PPP username and recoverable password are required.']);
        }
        $settings = app(SmsGatewayService::class)->settings($subscription->tenant_id);
        $content = ['sms_body' => 'Username: '.$subscription->pppoe_username."\nPassword: ".$password];
        if ($settings['provider'] === 'kavenegar') {
            if (blank($settings['kavenegar']['credentials_template'])) {
                throw ValidationException::withMessages(['sms' => 'Configure the credentials Lookup template in SMS gateway settings.']);
            }
            $content = app(MessageTemplateService::class)->render(['sms_mode' => 'lookup', 'lookup_template' => $settings['kavenegar']['credentials_template'], 'lookup_tokens' => ['token' => 'first_name', 'token2' => 'username', 'token3' => 'reset_code']], ['first_name' => $customer->first_name ?: 'Customer', 'username' => $subscription->pppoe_username, 'reset_code' => $password]);
        }
        app(CommunicationDeliveryService::class)->create($subscription->tenant_id, 'credentials:'.$subscription->id.':'.intdiv(now()->timestamp, 60), [
            'channel' => 'sms', 'destination' => $phone, 'content' => $content, 'context' => ['sensitive' => true], 'expires_at' => now()->addMinutes(15),
        ]);
        app(SecurityEventLogger::class)->record('credentials.sms_requested', ['user_id' => $request->user()->id, 'tenant_id' => $subscription->tenant_id, 'resource_id' => $subscription->id]);

        return back()->with('success', 'Credentials SMS queued. Track the result in Delivery activity.');
    }

    public function index(): View
    {
        return view('subscriptions.index');
    }

    /**
     * Get paginated subscriptions data for AJAX requests.
     */
    public function data(Request $request): JsonResponse
    {
        $filters = $request->only(['search', 'status', 'plan', 'customer']);
        $filters['customer_search'] = Customer::INDEX_SEARCH_VERSION;

        $subscriptions = Subscription::filter($filters)
            ->with(['customer', 'plan', 'router', 'activatedBy', 'suspendedBy'])
            ->orderBy('created_at', 'desc')
            ->paginate(max(1, config('security.enforce_resource_limits') ? min(100, $request->integer('per_page', 100)) : $request->integer('per_page', 100)))
            ->through(
                fn ($subscription) => [
                    'id' => $subscription->id,
                    'subscription_code' => $subscription->subscription_code,
                    'name' => $subscription->name,
                    'service_type' => $subscription->service_type,
                    'connection_type' => $subscription->connection_type,
                    'customer_id' => $subscription->customer_id,
                    'customer_name' => $subscription->customer->full_name ?? 'N/A',
                    'customer_email' => $subscription->customer->email ?? 'N/A',
                    'plan' => $subscription->plan?->name ?? 'N/A',
                    'bandwidth' => $subscription->plan ? $subscription->plan->download_speed.'↓/'.$subscription->plan->upload_speed.'↑ '.$subscription->plan->bandwidth_unit : 'N/A',
                    'router' => $subscription->router?->name ?? 'N/A',
                    'pppoe_username' => $subscription->pppoe_username,
                    ...(! CredentialVisibility::passwordsRedacted() ? ['pppoe_password' => $subscription->pppoe_password] : []),

                    'status' => $subscription->status,
                    'connection_status' => $subscription->connection_status,
                    'connection_status_checked_at' => $subscription->connection_status_checked_at?->format('M d, Y H:i'),
                    'total_price' => (float) $subscription->total_price,
                    'billing_cycle' => $subscription->billing_cycle,
                    'activation_date' => $subscription->activation_date?->format('M d, Y'),
                    'suspended_at' => $subscription->suspended_at?->format('M d, Y'),
                    'activated_by_name' => $subscription->activatedBy?->name ?? 'N/A',
                    'suspended_by_name' => $subscription->suspendedBy?->name ?? 'N/A',
                    'next_billing_date' => $subscription->next_billing_date?->format('M d, Y') ?? 'N/A',
                    'created_at' => $subscription->created_at?->format('M d, Y'),
                ],
            );

        return response()->json([
            'subscriptions' => $subscriptions->items(),
            'pagination' => [
                'current_page' => $subscriptions->currentPage(),
                'last_page' => $subscriptions->lastPage(),
                'per_page' => $subscriptions->perPage(),
                'total' => $subscriptions->total(),
                'from' => $subscriptions->firstItem(),
                'to' => $subscriptions->lastItem(),
            ],
        ]);
    }

    /**
     * Get subscription statistics.
     */
    public function stats(): JsonResponse
    {
        return response()->json(Subscription::getStats());
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request): View
    {
        $customerId = $request->query('customer_id');
        $customer = $customerId ? Customer::with(['organization.defaultPlan', 'organizations'])->findOrFail($customerId) : null;
        $customers = Customer::with(['organization.defaultPlan', 'organizations'])->orderBy('name')->get();
        $organizations = Organization::query()
            ->where(function ($query) use ($customer): void {
                $query->where('status', 'active');

                if ($customer?->organizations->isNotEmpty()) {
                    $query->orWhereIn('id', $customer->organizations->modelKeys());
                }
            })
            ->orderBy('name')
            ->get(['id', 'name', 'code']);
        $plans = Plan::active()
            ->ordered()
            ->get(['id', 'name', 'price', 'billing_cycle']);
        $routers = Router::query()
            ->orderBy('name')
            ->get(['id', 'name', 'site', 'vendor', 'model', 'status']);
        $ipPools = IpPool::active()->with(['router', 'availableAddresses'])->get();

        return view('subscriptions.create', compact('customer', 'customers', 'organizations', 'plans', 'routers', 'ipPools'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreSubscriptionRequest $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validated();
        $customer = Customer::query()->findOrFail($validated['customer_id']);
        $organizationIds = collect($validated['organization_ids'] ?? [])
            ->filter()
            ->map(fn (mixed $organizationId): int => (int) $organizationId)
            ->unique()
            ->values();
        unset($validated['organization_ids']);
        $validated['organization_id'] = $customer->organization_id;
        $ipRoutes = $this->normalizedIpRouteRows($validated['ip_routes'] ?? []);
        unset($validated['ip_routes']);

        $validated = $this->organizationBilling->applyDefaultsToSubscriptionAttributes($validated);
        $validated['tenant_id'] = auth()->user()->tenant_id ?? null;
        $validated['subscription_code'] = Subscription::generateSubscriptionCode();
        $validated['service_type'] = $validated['service_type'] ?? 'hotspot';

        // Set base price from plan
        $plan = Plan::query()->findOrFail($validated['plan_id']);
        if (! $customer->organization?->billing_enabled) {
            $validated['billing_cycle'] = $plan->billing_cycle;
            $validated['grace_period_days'] = $plan->grace_period_days;
        }
        $validated['base_price'] = $plan->price;

        // Handle activation
        if ($validated['status'] === 'active') {
            $validated['activation_date'] = now();
            $validated['start_date'] = $validated['start_date'] ?? now();
        }

        $validated['next_billing_date'] = $validated['start_date'] ?? now()->toDateString();
        $validated['billing_disabled_at'] = $validated['billing_enabled'] ? null : now();

        $reservedIpAddresses = $validated['reserved_ip_addresses'] ?? [];
        unset($validated['reserved_ip_addresses']);

        $items = $validated['items'];
        unset($validated['items']);

        $primaryIpAddress = null;
        if (($validated['ip_management'] ?? null) === 'system') {
            $primaryIpAddress = $validated['ip_address'] ?? null;
            unset($validated['ip_address']);
        }

        [$subscription, $invoice] = DB::transaction(function () use ($validated, $organizationIds, $items, $primaryIpAddress, $ipRoutes, $plan, $reservedIpAddresses): array {
            $subscription = Subscription::create($validated);
            if ($subscription->usesSessionIpAllocation()) {
                $this->ipAllocator->configure($subscription, ['reserved_ip_addresses' => $reservedIpAddresses]);
            }
            $subscription->organizations()->syncWithPivotValues($organizationIds, [
                'tenant_id' => $subscription->tenant_id,
            ]);

            if ($subscription->isSystemManagedIp() && ! $subscription->usesSessionIpAllocation()) {
                $assignedPrimaryIp = $subscription->assignIpAddress($primaryIpAddress);

                if (filled($primaryIpAddress) && ! $assignedPrimaryIp) {
                    throw ValidationException::withMessages([
                        'ip_address' => 'The selected primary IP address is not available in the current pool.',
                    ]);
                }

                if ($ipRoutes !== [] && blank($subscription->fresh()->ip_address)) {
                    throw ValidationException::withMessages([
                        'ip_address' => 'A primary IP address is required before IP routes can be configured.',
                    ]);
                }

                $this->replaceSubscriptionIpRoutes($subscription->fresh(['customer']), $ipRoutes);
            }

            $totalPrice = 0;
            foreach ($items as $itemData) {
                $item = new SubscriptionItem([
                    'subscription_id' => $subscription->id,
                    'item_type' => $itemData['item_type'],
                    'description' => $itemData['description'],
                    'plan_id' => $itemData['item_type'] === 'plan' ? $validated['plan_id'] : null,
                    'router_id' => $itemData['item_type'] === 'plan' ? $validated['router_id'] : null,
                    'quantity' => $itemData['quantity'],
                    'unit_price' => $itemData['unit_price'],
                    'discount_amount' => $itemData['discount_amount'] ?? 0,
                    'discount_type' => $itemData['discount_type'] ?? 'none',
                    'recurring' => $itemData['recurring'],
                    'billing_cycle' => $itemData['recurring'] ? $validated['billing_cycle'] : 'onetime',
                ]);

                if ($item->item_type === 'plan' && $subscription->customer?->organization?->billing_enabled) {
                    $this->organizationBilling->applyDefaultsToPlanItem($item, $subscription->customer->organization);
                    $totalPrice += $item->total;

                    continue;
                }

                $tax = $this->taxResolver->resolve(
                    $subscription->customer,
                    $plan,
                    (string) $item->item_type,
                    isset($itemData['tax_percentage']) ? (float) $itemData['tax_percentage'] : null,
                );
                $item->tax_percentage = $tax['percentage'];
                $item->calculateTotals();
                $totalPrice += $item->total;
            }

            $subscription->update(['total_price' => $totalPrice]);
            $invoice = $this->billing->createInvoiceForSubscription($subscription->fresh(['customer', 'plan', 'items']), includeOneTimeItems: true);

            return [$subscription->fresh(['ipRoutes', 'router']), $invoice];
        });

        app(SubscriptionIpRouteSyncService::class)->syncRoutes($subscription);

        if ($request->expectsJson()) {
            return response()->json(
                [
                    'message' => $invoice
                        ? 'Subscription created successfully and invoice generated.'
                        : 'Subscription created successfully.',
                    'subscription' => $subscription->load('customer', 'organizations', 'plan', 'router'),
                    'invoice' => $invoice,
                ],
                201,
            );
        }

        return redirect()
            ->route('subscriptions.show', $subscription)
            ->with('success', $invoice
                ? 'Subscription created successfully and invoice generated.'
                : 'Subscription created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(ShowSubscriptionRequest $request, Subscription $subscription): View
    {
        $filters = $request->validated();
        $subscription->load(['customer.organization', 'plan', 'router', 'ipPool.router', 'ipRoutes.ipPool', 'items', 'invoices.payments', 'restrictions', 'ipLeases' => fn ($query) => $query->whereNull('released_at')]);
        $currentUsageCycle = $subscription->usageCycles()->whereNull('closed_at')->with('adjustments')->first();
        $allowanceSummary = $this->allowanceSummary($subscription, $currentUsageCycle);
        $plans = Plan::query()
            ->where(function ($query) use ($subscription): void {
                $query->where('status', 'active');

                if ($subscription->plan_id) {
                    $query->orWhere('id', $subscription->plan_id);
                }
            })
            ->ordered()
            ->get(['id', 'name', 'price', 'billing_cycle', 'grace_period_days', 'download_speed', 'upload_speed', 'bandwidth_unit', 'router_profile', 'ip_pool', 'description', 'status']);
        $activityLogFormatter = app(ActivityLogFormatter::class);
        $activityLog = $activityLogFormatter->paginateForSubject(
            $subscription,
            $subscription->tenant_id,
            $filters['activity_action'] ?? null,
        )->appends([
            ...$request->except('activity_page'),
            'tab' => 'activity',
        ]);
        $activityActions = $activityLogFormatter->eventsForSubject($subscription, $subscription->tenant_id);
        $billingInvoices = $this->billingInvoicesForSubscription($subscription);
        $usageSummary = $this->usageSummaryForSubscription($subscription, $currentUsageCycle);
        $usageSessions = $this->radiusAccountingUsage->paginatedSessionsForSubscription(
            $subscription,
            $filters,
            (int) ($filters['usage_per_page'] ?? 25),
        );
        $usageSessions->appends([
            ...$request->except('usage_page'),
            'tab' => 'usage',
            'usage_view' => 'table',
        ]);
        $usageChartRange = (string) ($filters['usage_chart_range'] ?? 'weekly');
        $usageChart = $this->radiusAccountingUsage->usageChartForSubscription(
            $subscription,
            $usageChartRange,
            filled($filters['usage_chart_from'] ?? null) ? Carbon::parse($filters['usage_chart_from']) : null,
            filled($filters['usage_chart_to'] ?? null) ? Carbon::parse($filters['usage_chart_to']) : null,
        );
        $authAttempts = $this->recentRadiusPostAuthAttemptsForSubscription($subscription, $request);

        return view('subscriptions.show', compact(
            'subscription',
            'plans',
            'activityLog',
            'activityActions',
            'billingInvoices',
            'usageSummary',
            'usageSessions',
            'usageChart',
            'usageChartRange',
            'allowanceSummary',
            'authAttempts',
        ));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Subscription $subscription): View
    {
        $subscription->load(['items', 'customer.organization.defaultPlan', 'ipPool.router', 'ipAddress.ipPool.router', 'ipRoutes.ipPool']);
        $plans = Plan::active()
            ->ordered()
            ->get(['id', 'name', 'price', 'billing_cycle']);
        $currentRouterId = $subscription->router_id;
        $currentPoolIds = collect([
            $subscription->ip_pool_id,
            $subscription->ipAddress?->ip_pool_id,
            ...$subscription->ipRoutes->pluck('ip_pool_id')->all(),
        ])
            ->filter()
            ->map(fn ($poolId): int => (int) $poolId)
            ->unique()
            ->values();

        $routers = Router::query()
            ->where(function ($query) use ($currentRouterId): void {
                $query->where('status', 'online');

                if ($currentRouterId) {
                    $query->orWhere('id', $currentRouterId);
                }
            })
            ->orderBy('name')
            ->get(['id', 'name', 'site', 'vendor', 'model', 'status']);

        $ipPools = IpPool::query()
            ->where(function ($query) use ($currentPoolIds): void {
                $query->active();

                if ($currentPoolIds->isNotEmpty()) {
                    $query->orWhereIn('id', $currentPoolIds);
                }
            })
            ->with(['router', 'availableAddresses'])
            ->orderBy('name')
            ->get();
        $currentIpPoolId = old('ip_pool_id', $subscription->ip_pool_id ?: $subscription->ipAddress?->ip_pool_id);
        $currentIpAddress = old('ip_address', $subscription->ip_address ?: $subscription->ipAddress?->ip_address);

        $currentIpManagement = old('ip_management', $subscription->ip_management ?: (($subscription->ip_pool_id || $subscription->ipAddress?->ip_pool_id) ? 'system' : 'router'));

        return view('subscriptions.edit', compact('subscription', 'plans', 'routers', 'ipPools', 'currentIpPoolId', 'currentIpAddress', 'currentIpManagement'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateSubscriptionRequest $request, Subscription $subscription): JsonResponse|RedirectResponse
    {
        $effectiveRouterId = $request->input('router_id', $subscription->router_id);
        $originalPlanId = (string) $subscription->plan_id;
        $originalBillingCycle = (string) $subscription->billing_cycle;
        $originalGracePeriodDays = (string) $subscription->grace_period_days;
        $originalBillingEnabled = (bool) $subscription->billing_enabled;

        $validated = $request->validated();
        if ($subscription->concurrent_devices === null && (int) ($validated['concurrent_devices'] ?? 1) === 1 && ($validated['ip_allocation'] ?? 'fixed') === 'fixed') {
            unset($validated['concurrent_devices'], $validated['ip_allocation']);
        }
        if (! $request->filled('pppoe_password')) {
            unset($validated['pppoe_password']);
        }
        $ipRoutesProvided = $request->boolean('sync_ip_routes') || array_key_exists('ip_routes', $validated);
        $ipRoutes = $this->normalizedIpRouteRows($validated['ip_routes'] ?? []);
        unset($validated['sync_ip_routes'], $validated['ip_routes']);
        $ipAddress = array_key_exists('ip_address', $validated) ? $validated['ip_address'] : null;
        $ipAddressProvided = array_key_exists('ip_address', $validated);
        unset($validated['ip_address']);
        $originalPppoeUsername = (string) $subscription->pppoe_username;
        $originalPppoePassword = (string) $subscription->pppoe_password;
        $disconnectUsername = null;
        $disconnectResult = null;
        $planOrBillingChanged = false;

        DB::transaction(function () use ($subscription, $validated, $ipAddress, $ipAddressProvided, $ipRoutesProvided, $ipRoutes): void {
            if (array_key_exists('plan_id', $validated)) {
                $this->organizationBilling->assertPlanAllowedForCustomer($subscription->customer_id, (int) $validated['plan_id']);
            }

            if (isset($validated['status']) && $validated['status'] === 'active' && ! $subscription->activation_date) {
                $validated['activation_date'] = now();
            }

            if (array_key_exists('billing_enabled', $validated)) {
                $validated['billing_disabled_at'] = $validated['billing_enabled'] ? null : ($subscription->billing_disabled_at ?? now());
            }

            $this->ipAllocator->configure($subscription, $validated);

            $ipManagementChanged = isset($validated['ip_management']) && $validated['ip_management'] !== $subscription->ip_management;

            if (($validated['ip_management'] ?? $subscription->ip_management) === 'router') {
                $validated['ip_pool_id'] = null;
            }

            $poolChanged = array_key_exists('ip_pool_id', $validated) && (string) $validated['ip_pool_id'] !== (string) $subscription->ip_pool_id;
            $routerChanged = array_key_exists('router_id', $validated) && (string) $validated['router_id'] !== (string) $subscription->router_id;

            if (($poolChanged || $routerChanged || $ipManagementChanged) && $subscription->isSystemManagedIp() && filled($subscription->ip_address)) {
                $subscription->releaseIpAddress();
            }

            $validated = $this->organizationBilling->applyDefaultsToSubscriptionAttributes([
                ...$subscription->only(['customer_id', 'plan_id', 'billing_cycle', 'billing_enabled']),
                ...$validated,
            ]);

            $authoritativePlan = Plan::query()->findOrFail($validated['plan_id']);
            $validated['billing_cycle'] = $authoritativePlan->billing_cycle;
            $validated['grace_period_days'] = $authoritativePlan->grace_period_days;

            if ($ipManagementChanged && $validated['ip_management'] === 'router') {
                $this->replaceSubscriptionIpRoutes($subscription, []);
            }

            $subscription->update($validated);
            $subscription->refresh();

            if ($ipAddressProvided && ! $subscription->usesSessionIpAllocation()) {
                $updatedIp = $subscription->updateIpAddress($ipAddress);

                if ($subscription->isSystemManagedIp() && filled($ipAddress) && ! $updatedIp) {
                    throw ValidationException::withMessages([
                        'ip_address' => 'The selected IP address is not available in the selected pool.',
                    ]);
                }
            }

            if ($ipRoutesProvided) {
                $subscription->refresh();

                if (! $subscription->isSystemManagedIp()) {
                    throw ValidationException::withMessages([
                        'ip_routes' => 'IP routes are only available when IP Management is set to System Managed.',
                    ]);
                }

                if ($ipRoutes !== [] && blank($subscription->ip_address)) {
                    throw ValidationException::withMessages([
                        'ip_address' => 'A primary IP address is required before IP routes can be configured.',
                    ]);
                }

                $this->replaceSubscriptionIpRoutes($subscription->fresh(['customer', 'ipRoutes']), $ipRoutes);
            }

            if ($subscription->customer?->organization?->billing_enabled) {
                $this->organizationBilling->applyDefaultsToExistingSubscription($subscription->fresh(['items']), $subscription->customer->organization);
            }
        });

        $planOrBillingChanged = (string) $subscription->plan_id !== $originalPlanId
            || (string) $subscription->billing_cycle !== $originalBillingCycle
            || (string) $subscription->grace_period_days !== $originalGracePeriodDays
            || (bool) $subscription->billing_enabled !== $originalBillingEnabled;

        if ((string) $subscription->plan_id !== $originalPlanId) {
            $currentCycle = $subscription->usageCycles()->whereNull('closed_at')->first();
            if ($currentCycle) {
                $currentCycle->update([
                    'plan_id' => $subscription->plan_id,
                    'allowance_bytes' => $subscription->plan?->dataLimitBytes(),
                ]);
                $this->subscriptionUsage->reconcile($subscription->fresh(['plan']));
            }
        }

        if ($planOrBillingChanged && $subscription->isPppoe() && $subscription->router && filled($subscription->pppoe_username)) {
            $disconnectResult = $this->disconnectService->disconnect($subscription->fresh(['router']));
            $this->disconnectService->recordActivity($subscription, $disconnectResult, $request->user());

            if ($disconnectResult->wasSuccessful()) {
                $subscription->forceFill([
                    'connection_status' => 'offline',
                    'connection_status_checked_at' => now(),
                ])->saveQuietly();
            }
        }

        app(SubscriptionIpRouteSyncService::class)->syncRoutes($subscription->fresh(['router', 'ipRoutes']));

        $freshSubscription = $subscription->fresh(['router']);
        $submittedPppoeUsername = array_key_exists('pppoe_username', $validated) ? (string) $validated['pppoe_username'] : $originalPppoeUsername;
        $submittedPppoePassword = array_key_exists('pppoe_password', $validated) ? (string) $validated['pppoe_password'] : $originalPppoePassword;
        $credentialsChanged = $submittedPppoeUsername !== $originalPppoeUsername || $submittedPppoePassword !== $originalPppoePassword;

        if ($credentialsChanged && $freshSubscription->isPppoe() && $freshSubscription->router) {
            $disconnectUsername = $submittedPppoeUsername !== $originalPppoeUsername ? $originalPppoeUsername : $submittedPppoeUsername;

            if ($disconnectUsername !== '') {
                $disconnectResult = $this->disconnectService->disconnectForUsername($freshSubscription, $disconnectUsername);
                $this->disconnectService->recordActivity($freshSubscription, $disconnectResult, $request->user());

                if ($disconnectResult->wasSuccessful()) {
                    $freshSubscription->forceFill([
                        'connection_status' => 'offline',
                        'connection_status_checked_at' => now(),
                    ])->saveQuietly();
                }
            }
        }

        $message = 'Subscription updated successfully.';
        $flashKey = 'success';

        if ($disconnectResult) {
            if ($disconnectResult->wasSuccessful()) {
                $message = 'Subscription credentials updated successfully. '.$disconnectResult->message;
            } else {
                $message = 'Subscription credentials updated successfully, but the router disconnect failed: '.$disconnectResult->message;
                $flashKey = 'error';
            }
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'subscription' => $subscription->fresh()->load('customer', 'plan', 'router'),
                'disconnect_result' => $disconnectResult?->context(),
            ]);
        }

        return redirect()
            ->route('subscriptions.show', $subscription)
            ->with($flashKey, $message);
    }

    public function suggestIp(Subscription $subscription): JsonResponse
    {
        $subscription->loadMissing('ipPool');

        if (! $subscription->isSystemManagedIp() || ! $subscription->ipPool) {
            return response()->json([
                'message' => 'This subscription does not use a system-managed IP pool.',
            ], 422);
        }

        $suggestedIp = $subscription->suggestIpAddress();

        if (! $suggestedIp) {
            return response()->json([
                'message' => 'No free IP address is available in the current pool.',
            ], 422);
        }

        return response()->json([
            'ip_address' => $suggestedIp->ip_address,
            'pool_name' => $subscription->ipPool->name,
            'available_ips' => $subscription->ipPool->available_ips,
        ]);
    }

    public function syncIpRoutes(Subscription $subscription): RedirectResponse
    {
        $subscription->load('ipRoutes');

        if ($subscription->ipRoutes->isEmpty()) {
            return redirect()
                ->route('subscriptions.show', $subscription)
                ->with('info', 'This subscription does not have IP routes to sync.');
        }

        app(SubscriptionIpRouteSyncService::class)->syncRoutes($subscription);

        $statuses = $subscription->ipRoutes()->pluck('routeros_sync_status');
        $failedCount = $statuses->filter(fn (?string $status): bool => $status === 'failed')->count();
        $skippedCount = $statuses->filter(fn (?string $status): bool => $status === 'skipped')->count();

        if ($failedCount > 0) {
            return redirect()
                ->route('subscriptions.show', $subscription)
                ->with('error', "RADIUS route sync failed for {$failedCount} route(s).");
        }

        if ($skippedCount > 0) {
            return redirect()
                ->route('subscriptions.show', $subscription)
                ->with('warning', "RADIUS route sync skipped for {$skippedCount} route(s).");
        }

        return redirect()
            ->route('subscriptions.show', $subscription)
            ->with('success', 'RADIUS IP route attributes synced successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Subscription $subscription): JsonResponse|RedirectResponse
    {
        app(SubscriptionDeletionService::class)->delete($subscription, suppressActivityLogs: true);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Subscription deleted successfully.',
            ]);
        }

        return redirect()
            ->route('subscriptions.index')
            ->with('success', 'Subscription deleted successfully.');
    }

    public function bulkDestroy(BulkDeleteSubscriptionsRequest $request): JsonResponse|RedirectResponse
    {
        $tenantId = (string) $request->user()->tenant_id;
        $validated = $request->validated();
        $filters = array_filter(
            $request->only(['search', 'status', 'plan', 'customer']),
            fn (mixed $value): bool => filled($value),
        );
        $filters['customer_search'] = Customer::INDEX_SEARCH_VERSION;

        $run = BulkDeletionRun::query()->create([
            'tenant_id' => $tenantId,
            'user_id' => $request->user()->id,
            'module' => BulkDeletionRun::MODULE_SUBSCRIPTIONS,
            'action' => BulkDeletionRun::ACTION_DELETE,
            'selection_mode' => $validated['selection_mode'],
            'filters' => $filters,
            'selected_ids' => $validated['ids'] ?? [],
            'excluded_ids' => $validated['excluded_ids'] ?? [],
            'status' => BulkDeletionRun::STATUS_QUEUED,
        ]);

        ActivityLog::create([
            'tenant_id' => $tenantId,
            'user_id' => $request->user()->id,
            'action' => 'subscription.bulk_delete_queued',
            'model_type' => BulkDeletionRun::class,
            'model_id' => $run->id,
            'new_values' => [
                'selection_mode' => $validated['selection_mode'],
                'filters' => $filters,
                'selected_ids_count' => count($validated['ids'] ?? []),
                'excluded_ids_count' => count($validated['excluded_ids'] ?? []),
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        BulkDeleteModelsJob::dispatch($run->id);

        $message = 'Subscription bulk delete queued. The cleanup will run in the background.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'run_id' => $run->id,
            ], 202);
        }

        return back()->with('success', $message);
    }

    /**
     * Suspend a subscription.
     */
    public function suspend(Request $request, Subscription $subscription): JsonResponse|RedirectResponse
    {
        $this->authorizeTenantAccess($subscription);

        $subscription->getConnection()->transaction(function () use ($subscription): void {
            $provisioning = app(RadiusProvisioningService::class);
            if ($provisioning->sharesPppoeUsernameWithActiveSubscription($subscription)) {
                throw ValidationException::withMessages([
                    'pppoe_username' => 'Assign a distinct PPPoE username before suspending this subscription.',
                ]);
            }

            $subscription->forceFill([
                'status' => 'suspended',
                'suspended_at' => now(),
                'suspended_by' => auth()->id(),
            ])->saveQuietly();

            $provisioning->syncSubscription($subscription);
        });

        $this->recordSubscriptionActivity($request, $subscription, 'suspended');

        SuspendSubscriptionJob::dispatch(
            $subscription->id,
            (string) $subscription->tenant_id,
            auth()->id(),
        )->onQueue('subscriptions')->afterCommit();

        $message = 'Subscription suspended. Background processing will verify that any active session is disconnected.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
            ], 202);
        }

        return redirect()
            ->route('subscriptions.show', $subscription)
            ->with('success', $message);
    }

    /**
     * Kill the active session for a subscription.
     */
    public function killSession(Request $request, Subscription $subscription): JsonResponse|RedirectResponse
    {
        $this->authorizeTenantAccess($subscription);

        $isSuspendedPppoe = $subscription->status === 'suspended' && $subscription->isPppoe();
        if ($isSuspendedPppoe) {
            $result = app(SuspendedPppoeEnforcement::class)->enforce($subscription, causer: $request->user());
        } else {
            $result = $this->disconnectService->disconnect($subscription->fresh(['router']));
            $this->disconnectService->recordActivity($subscription, $result, $request->user());
        }
        $this->recordSubscriptionActivity($request, $subscription, 'session_kill', $result->context());

        if (! $isSuspendedPppoe && $result->wasSuccessful()) {
            $subscription->forceFill([
                'connection_status' => 'offline',
                'connection_status_checked_at' => now(),
            ])->saveQuietly();
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $result->message,
                'result' => $result->context(),
            ], $result->wasSuccessful() ? 200 : 422);
        }

        return redirect()
            ->route('subscriptions.show', $subscription)
            ->with($result->wasSuccessful() ? 'success' : 'error', $result->message);
    }

    /**
     * Activate a subscription.
     */
    public function activate(Request $request, Subscription $subscription): JsonResponse|RedirectResponse
    {
        $subscription->forceFill([
            'status' => 'active',
            'activation_date' => $subscription->activation_date ?? now(),
            'suspended_at' => null,
            'activated_by' => auth()->id(),
        ])->saveQuietly();

        $this->recordSubscriptionActivity($request, $subscription, 'activated');

        ActivateSubscriptionJob::dispatch(
            $subscription->id,
            (string) $subscription->tenant_id,
        )->onQueue('subscriptions');

        $message = 'Subscription activation queued. Background processing will finish provisioning RADIUS and notifications.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
            ], 202);
        }

        return redirect()
            ->route('subscriptions.show', $subscription)
            ->with('success', $message);
    }

    public function renewalPreview(Request $request, Subscription $subscription, SubscriptionRenewalService $renewals): JsonResponse
    {
        abort_unless($request->user()->tenant_id === $subscription->tenant_id, 403);

        return response()->json($renewals->preview($subscription))->header('Cache-Control', 'no-store');
    }

    public function renew(RenewSubscriptionRequest $request, Subscription $subscription, SubscriptionRenewalService $renewals): JsonResponse|RedirectResponse
    {
        $invoice = $renewals->renew($request, $subscription);
        $message = $invoice ? 'Subscription renewed and renewal invoice generated.' : 'Subscription renewed. Billing is disabled; no invoice was generated.';
        $request->session()->flash('success', $message);
        if ($invoice) {
            $request->session()->flash('renewal_invoice_id', $invoice->id);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'redirect' => route('subscriptions.show', $subscription)]);
        }

        return redirect()->route('subscriptions.show', $subscription);
    }

    /**
     * Cancel a subscription.
     */
    public function cancel(Request $request, Subscription $subscription): JsonResponse|RedirectResponse
    {
        $subscription->cancel();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Subscription cancelled successfully.',
            ]);
        }

        return redirect()
            ->route('subscriptions.show', $subscription)
            ->with('success', 'Subscription cancelled successfully.');
    }

    public function updateBilling(UpdateSubscriptionBillingRequest $request, Subscription $subscription): JsonResponse|RedirectResponse
    {
        $validated = $request->validated();

        $subscription->update([
            'billing_enabled' => $validated['billing_enabled'],
            'auto_suspension_enabled' => $validated['billing_enabled'] && $validated['auto_suspension_enabled'],
            'billing_disabled_at' => $validated['billing_enabled'] ? null : ($subscription->billing_disabled_at ?? now()),
            'grace_period_days' => $validated['grace_period_days'] ?? null,
            'next_billing_date' => $validated['next_billing_date'] ?? $subscription->next_billing_date,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Subscription billing settings updated successfully.',
                'subscription' => $subscription->fresh(),
            ]);
        }

        return back()->with('success', 'Subscription billing settings updated successfully.');
    }

    public function generateInvoice(Subscription $subscription): JsonResponse|RedirectResponse
    {
        $invoice = $this->billing->createInvoiceForSubscription($subscription->load(['customer', 'plan', 'items']), includeOneTimeItems: true);

        if (request()->expectsJson()) {
            return response()->json([
                'message' => $invoice ? 'Invoice generated successfully.' : 'Billing is disabled or no billable items were found.',
                'invoice' => $invoice,
            ], $invoice ? 201 : 422);
        }

        return back()->with(
            $invoice ? 'success' : 'error',
            $invoice ? 'Invoice generated successfully.' : 'Billing is disabled or no billable items were found.',
        );
    }

    /**
     * Check if a PPPoE username is already taken.
     */
    public function checkPppoeUsername(Request $request): JsonResponse
    {
        $request->validate([
            'username' => 'required|string|max:255',
        ]);

        $username = $request->query('username');
        $tenantId = auth()->user()?->tenant_id;
        $subscriptionId = $request->query('exclude_subscription_id');

        // Check if username exists in current tenant's subscriptions
        $query = Subscription::where('pppoe_username', $username)
            ->where('status', '!=', 'cancelled')
            ->when($tenantId, function ($query) use ($tenantId) {
                return $query->where('tenant_id', $tenantId);
            })
            ->when($subscriptionId, function ($query) use ($subscriptionId) {
                return $query->where('id', '!=', $subscriptionId);
            });

        $existingSubscription = $query->first();

        if (! $existingSubscription) {
            return response()->json([
                'available' => true,
                'username' => $username,
                'message' => 'Username is available',
            ]);
        }

        return response()->json([
            'available' => false,
            'username' => $username,
            'subscription_code' => $existingSubscription->subscription_code,
            'customer' => $existingSubscription->customer->full_name ?? null,
            'message' => 'Username is already taken by '.($existingSubscription->customer->full_name ?? 'another customer'),
        ]);
    }

    public function liveBandwidth(Subscription $subscription, SubscriptionBandwidthCollector $collector, RrdToolService $rrdTool): JsonResponse
    {
        $this->authorizeTenantAccess($subscription);

        $cacheTtl = (int) config('monitoring.subscription_live_ttl_seconds', 10);
        $cacheKey = 'bandwidth:live:'.$subscription->tenant_id.':'.$subscription->id;
        $lockKey = 'bandwidth:collect:'.$subscription->tenant_id.':'.$subscription->id;

        $cached = Cache::get($cacheKey);

        if ($cached !== null) {
            return response()->json($cached);
        }

        $state = $subscription->bandwidthState;
        $stale = ! $state?->sampled_at || $state->sampled_at->lte(now()->subSeconds($cacheTtl));

        if ($stale) {
            $lock = Cache::lock($lockKey, 15);

            if ($lock->get()) {
                try {
                    $collector->collect($subscription->fresh(['router']), 5);
                    $state = $subscription->fresh('bandwidthState')->bandwidthState;
                } finally {
                    $lock->release();
                }
            }
        }

        $payload = [
            'rx_bps' => (int) ($state?->rx_bps ?? 0),
            'tx_bps' => (int) ($state?->tx_bps ?? 0),
            'interface_name' => $state?->interface_name,
            'source' => $state?->source ?? 'routeros',
            'sampled_at' => $state?->sampled_at?->diffForHumans(),
            'status' => $state?->error ? 'unavailable' : 'available',
            'rrd_available' => $rrdTool->subscriptionBandwidthFileExists($subscription),
            'last_sampled_at' => $state?->sampled_at?->toIso8601String(),
            'stale' => ! $state?->last_success_at || $state->last_success_at->lte(now()->subMinutes(3)),
        ];

        Cache::put($cacheKey, $payload, $cacheTtl);

        return response()->json($payload);
    }

    public function bandwidthHistory(Request $request, Subscription $subscription, RrdToolService $rrdTool): JsonResponse
    {
        $this->authorizeTenantAccess($subscription);

        $range = in_array($request->query('range'), ['1h', '6h', '24h', '7d', '30d'], true)
            ? (string) $request->query('range')
            : '1h';

        try {
            $result = $rrdTool->subscriptionBandwidthChartData($subscription, $range);
        } catch (\Throwable $exception) {
            Log::warning('Subscription bandwidth history could not be read.', [
                'tenant_id' => $subscription->tenant_id,
                'subscription_id' => $subscription->id,
                'range' => $range,
                'error' => $exception->getMessage(),
            ]);
            $result = ['chartData' => [], 'hasData' => false];
        }

        $state = $subscription->bandwidthState;

        return response()->json([
            'chartData' => $result['chartData'],
            'hasData' => $result['hasData'],
            'range' => $range,
            'sampled_at' => $state?->last_success_at?->toIso8601String(),
            'stale' => ! $state?->last_success_at || $state->last_success_at->lte(now()->subMinutes(3)),
            'status' => $state?->error ? 'unavailable' : 'available',
        ]);
    }

    /**
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    private function recentRadiusPostAuthAttemptsForSubscription(Subscription $subscription, Request $request): LengthAwarePaginator
    {
        $pageName = 'radpostauth_page';
        $perPage = 10;

        $query = RadiusPostAuthRecord::query()
            ->when(filled($subscription->pppoe_username), function ($query) use ($subscription): void {
                $query->where('username', $subscription->pppoe_username);
            }, function ($query): void {
                $query->whereRaw('1 = 0');
            })
            ->orderByDesc('authdate');

        $paginator = $query->paginate($perPage, ['*'], $pageName);
        $paginator->setCollection(
            $paginator->getCollection()->map(
                fn (RadiusPostAuthRecord $attempt): array => $this->formatRadiusPostAuthAttempt($attempt),
            ),
        );

        return $paginator->appends([
            ...$request->except($pageName),
            'tab' => 'auth',
        ]);
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function recordSubscriptionActivity(
        Request $request,
        Subscription $subscription,
        string $event,
        array $properties = [],
    ): void {
        activity()
            ->useLog('subscription')
            ->event($event)
            ->performedOn($subscription)
            ->causedBy($request->user())
            ->withProperties($properties)
            ->log(Str::headline($event));
    }

    /**
     * @return array<string, mixed>
     */
    private function formatRadiusPostAuthAttempt(RadiusPostAuthRecord $attempt): array
    {
        $reply = trim((string) ($attempt->reply ?? ''));
        $replyLines = collect(preg_split('/\r\n|\r|\n/', $reply) ?: [])
            ->map(fn (string $line): string => trim($line))
            ->filter()
            ->values();
        $outcome = $this->radiusPostAuthOutcome($reply);

        return [
            'id' => $attempt->id,
            'username' => $attempt->username ?: 'Unknown username',
            'authdate' => $attempt->authdate?->format('M d, Y H:i:s'),
            'authdate_human' => $attempt->authdate?->diffForHumans() ?? 'Unknown time',
            'outcome' => $outcome,
            'outcome_label' => Str::headline(str_replace('_', ' ', $outcome)),
            'outcome_class' => $this->radiusPostAuthOutcomeClass($outcome),
            'reply_summary' => $replyLines->first() ?? 'No reply text stored',
            'reply_details' => $replyLines->skip(1)->implode(' • ') ?: ($reply !== '' ? Str::limit($reply, 160) : 'No reply text stored'),
            'password_state' => filled($attempt->pass) ? 'Provided' : 'Not provided',
        ];
    }

    private function radiusPostAuthOutcome(?string $reply): string
    {
        $normalized = strtolower((string) $reply);

        if (str_contains($normalized, 'access-accept')) {
            return 'accepted';
        }

        if (str_contains($normalized, 'access-reject')) {
            return 'rejected';
        }

        if ($normalized === '') {
            return 'unknown';
        }

        return 'informational';
    }

    private function radiusPostAuthOutcomeClass(string $outcome): string
    {
        return match ($outcome) {
            'accepted' => 'bg-green-100 text-green-800 border-green-200',
            'rejected' => 'bg-red-100 text-red-800 border-red-200',
            'informational' => 'bg-blue-100 text-blue-800 border-blue-200',
            default => 'bg-gray-100 text-gray-800 border-gray-200',
        };
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function billingInvoicesForSubscription(Subscription $subscription): array
    {
        return $subscription->invoices
            ->sortByDesc(fn (Invoice $invoice): int => optional($invoice->issue_date ?? $invoice->created_at)->timestamp ?? 0)
            ->values()
            ->map(function (Invoice $invoice): array {
                $latestPayment = $invoice->payments
                    ->sortByDesc(fn ($payment): int => optional($payment->paid_at ?? $payment->created_at)->timestamp ?? 0)
                    ->first();

                return [
                    'id' => $invoice->id,
                    'invoice_number' => $invoice->invoice_number,
                    'amount' => (float) $invoice->total,
                    'balance_due' => (float) $invoice->balance_due,
                    'due_date' => $invoice->due_date?->toDateString(),
                    'status' => $invoice->status,
                    'paid_date' => ($latestPayment?->paid_at ?? $latestPayment?->created_at)?->toDateString(),
                    'url' => route('billing.invoices.show', $invoice),
                ];
            })
            ->all();
    }

    private function authorizeTenantAccess(Subscription $subscription): void
    {
        if (auth()->check() && auth()->user()->tenant_id && $subscription->tenant_id !== auth()->user()->tenant_id) {
            abort(403, 'You do not have access to this subscription.');
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $routes
     * @return array<int, array{ip_pool_id: int, ip_address: string, cidr: int}>
     */
    private function normalizedIpRouteRows(array $routes): array
    {
        return collect($routes)
            ->filter(fn (mixed $route): bool => is_array($route) && (filled($route['ip_pool_id'] ?? null) || filled($route['ip_address'] ?? null)))
            ->map(fn (array $route): array => [
                'ip_pool_id' => (int) ($route['ip_pool_id'] ?? 0),
                'ip_address' => (string) ($route['ip_address'] ?? ''),
                'cidr' => (int) ($route['cidr'] ?? 32),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array{ip_pool_id: int, ip_address: string, cidr: int}>  $routeRows
     */
    private function replaceSubscriptionIpRoutes(Subscription $subscription, array $routeRows): void
    {
        $subscription->loadMissing(['customer', 'ipRoutes']);

        $destinations = [];
        foreach ($routeRows as $index => $routeRow) {
            $destination = $routeRow['ip_address'].'/'.$routeRow['cidr'];
            if (in_array($destination, $destinations, true)) {
                throw ValidationException::withMessages([
                    "ip_routes.{$index}.ip_address" => 'Duplicate IP route destinations are not allowed.',
                ]);
            }
            $destinations[] = $destination;
        }

        $existingRoutes = $subscription->ipRoutes->keyBy(fn (SubscriptionIpRoute $route): string => $route->destinationAddress());
        $submittedDestinations = collect($routeRows)
            ->map(fn (array $routeRow): string => $routeRow['ip_address'].'/'.$routeRow['cidr'])
            ->all();

        foreach ($subscription->ipRoutes as $existingRoute) {
            if (in_array($existingRoute->destinationAddress(), $submittedDestinations, true)) {
                continue;
            }

            app(SubscriptionIpRouteSyncService::class)->removeRoute($existingRoute, $subscription);
            $this->releaseRouteIpAddress($existingRoute);
            $existingRoute->delete();
        }

        foreach ($routeRows as $index => $routeRow) {
            $destination = $routeRow['ip_address'].'/'.$routeRow['cidr'];
            $route = $existingRoutes->get($destination);
            $ipAddress = $this->availableRouteIpAddress($subscription, $routeRow, $route, $index);

            if (! $route) {
                $route = SubscriptionIpRoute::create([
                    'tenant_id' => $subscription->tenant_id,
                    'subscription_id' => $subscription->id,
                    'ip_pool_id' => $routeRow['ip_pool_id'],
                    'ip_address' => $routeRow['ip_address'],
                    'cidr' => $routeRow['cidr'],
                ]);

                $route->forceFill([
                    'routeros_comment' => $route->routerOsComment(),
                ])->save();
            }

            if ($route->ip_address_id && (int) $route->ip_address_id !== (int) $ipAddress->id) {
                $this->releaseRouteIpAddress($route);
            }

            $route->forceFill([
                'tenant_id' => $subscription->tenant_id,
                'subscription_id' => $subscription->id,
                'ip_pool_id' => $routeRow['ip_pool_id'],
                'ip_address_id' => $ipAddress->id,
                'ip_address' => $routeRow['ip_address'],
                'cidr' => $routeRow['cidr'],
                'routeros_sync_status' => 'pending',
                'routeros_sync_error' => null,
            ])->save();

            $this->assignRouteIpAddress($ipAddress, $subscription, $route);
        }
    }

    /**
     * @param  array{ip_pool_id: int, ip_address: string, cidr: int}  $routeRow
     */
    private function availableRouteIpAddress(Subscription $subscription, array $routeRow, ?SubscriptionIpRoute $route, int $index): IpAddress
    {
        $ipAddress = IpAddress::query()
            ->where('tenant_id', $subscription->tenant_id)
            ->where('ip_pool_id', $routeRow['ip_pool_id'])
            ->where('ip_address', $routeRow['ip_address'])
            ->first();

        if (! $ipAddress) {
            throw ValidationException::withMessages([
                "ip_routes.{$index}.ip_address" => 'The selected IP route address does not belong to the selected IPAM pool.',
            ]);
        }

        if (! $ipAddress->isAvailable() && (! $route || (int) $route->ip_address_id !== (int) $ipAddress->id)) {
            throw ValidationException::withMessages([
                "ip_routes.{$index}.ip_address" => 'The selected IP route address is not available.',
            ]);
        }

        return $ipAddress;
    }

    private function assignRouteIpAddress(IpAddress $ipAddress, Subscription $subscription, SubscriptionIpRoute $route): void
    {
        $ipAddress->forceFill([
            'status' => 'assigned',
            'customer_id' => $subscription->customer_id,
            'mac_address' => null,
            'subscription_code' => null,
            'assigned_at' => now(),
            'released_at' => null,
            'notes' => 'Subscription IP route '.$subscription->subscription_code,
            'metadata' => [
                'purpose' => 'subscription_ip_route',
                'subscription_id' => $subscription->id,
                'subscription_ip_route_id' => $route->id,
            ],
        ])->save();
    }

    private function releaseSubscriptionIpRoutes(Subscription $subscription): void
    {
        $subscription->loadMissing('ipRoutes');

        foreach ($subscription->ipRoutes as $route) {
            $this->releaseRouteIpAddress($route);
        }
    }

    private function releaseRouteIpAddress(SubscriptionIpRoute $route): void
    {
        if (! $route->ip_address_id) {
            return;
        }

        $ipAddress = IpAddress::query()->find($route->ip_address_id);

        if (! $ipAddress) {
            return;
        }

        $ipAddress->release();
        $ipAddress->forceFill([
            'notes' => null,
            'metadata' => null,
        ])->save();
    }

    /**
     * @return array<string, mixed>
     */
    private function usageSummaryForSubscription(Subscription $subscription, ?SubscriptionUsageCycle $cycle = null): array
    {
        $sessions = $this->radiusAccountingUsage->sessionsForSubscription(
            $subscription,
            $cycle?->starts_at ?? $this->usageWindowStartForSubscription($subscription),
            now(),
            500,
        );
        $downloadBytes = (int) $sessions->sum('download');
        $uploadBytes = (int) $sessions->sum('upload');
        if ($cycle?->accounting_baselines !== null) {
            $downloadBytes = $cycle->used_download_bytes;
            $uploadBytes = $cycle->used_upload_bytes;
        }
        $totalBytes = $downloadBytes + $uploadBytes;
        $quotaBytes = $this->quotaBytesForPlan($subscription->plan);
        $peakSession = $sessions->sortByDesc('total')->first();
        $latestSession = $sessions->sortByDesc('last_activity_sort')->first();

        return [
            'window' => $cycle ? $cycle->starts_at->format('M d, Y H:i').' - '.now()->format('M d, Y H:i') : $this->usageWindowLabelForSubscription($subscription),
            'download_gb' => round($downloadBytes / 1073741824, 2),
            'upload_gb' => round($uploadBytes / 1073741824, 2),
            'total_gb' => round($totalBytes / 1073741824, 2),
            'quota_gb' => $quotaBytes > 0 ? round($quotaBytes / 1073741824, 2) : 0,
            'quota_label' => $quotaBytes > 0 ? number_format($quotaBytes / 1073741824, 2).' GB' : 'Unlimited',
            'usage_percent' => $quotaBytes > 0 ? round(min(($totalBytes / $quotaBytes) * 100, 100), 1) : 0,
            'sessions' => $sessions->count(),
            'peak_gb' => round((int) ($peakSession['total'] ?? 0) / 1073741824, 2),
            'peak_time' => $peakSession['last_activity_date_label'] ?? 'No usage yet',
            'last_activity' => $latestSession['last_activity'] ?? 'No usage yet',
        ];
    }

    private function usageWindowStartForSubscription(Subscription $subscription): CarbonInterface
    {
        return $subscription->last_billed_at?->copy()->startOfDay()
            ?? $subscription->start_date?->copy()->startOfDay()
            ?? now()->subDays(30)->startOfDay();
    }

    private function usageWindowLabelForSubscription(Subscription $subscription): string
    {
        $start = $subscription->last_billed_at?->copy()->startOfDay()
            ?? $subscription->start_date?->copy()->startOfDay()
            ?? now()->subDays(30)->startOfDay();

        return $start->format('M d, Y').' - '.now()->format('M d, Y');
    }

    private function quotaBytesForPlan(?Plan $plan): int
    {
        if (! $plan || $plan->unlimited || ! $plan->data_limit) {
            return 0;
        }

        return match ($plan->data_unit) {
            'MB' => (int) round((float) $plan->data_limit * 1048576),
            'TB' => (int) round((float) $plan->data_limit * 1099511627776),
            default => (int) round((float) $plan->data_limit * 1073741824),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function allowanceSummary(Subscription $subscription, ?SubscriptionUsageCycle $currentUsageCycle): array
    {
        $plan = $subscription->plan;
        $state = match (true) {
            ! $plan => 'no_plan',
            $plan->unlimited => 'unlimited',
            $plan->hasFiniteDataAllowance() => 'capped',
            default => 'unconfigured',
        };
        $baseAllowanceBytes = $currentUsageCycle?->allowance_bytes ?? $plan?->dataLimitBytes();
        $effectiveAllowanceBytes = $currentUsageCycle?->effectiveAllowanceBytes() ?? $baseAllowanceBytes;
        $usedBytes = $currentUsageCycle?->usedBytes() ?? 0;
        $bonusBytes = $baseAllowanceBytes === null || $effectiveAllowanceBytes === null
            ? 0
            : max(0, $effectiveAllowanceBytes - $baseAllowanceBytes);
        $usagePercent = $effectiveAllowanceBytes
            ? min(100, round(($usedBytes / $effectiveAllowanceBytes) * 100, 1))
            : 0;

        return [
            'state' => $state,
            'can_manage' => $state === 'capped',
            'can_reset' => $state === 'capped' && $usedBytes > 0,
            'used_bytes' => $usedBytes,
            'base_allowance_bytes' => $baseAllowanceBytes,
            'bonus_bytes' => $bonusBytes,
            'effective_allowance_bytes' => $effectiveAllowanceBytes,
            'remaining_bytes' => $effectiveAllowanceBytes === null ? null : max(0, $effectiveAllowanceBytes - $usedBytes),
            'usage_percent' => $usagePercent,
            'starts_at' => $currentUsageCycle?->starts_at,
            'ends_at' => $currentUsageCycle?->ends_at,
            'is_exempt' => $currentUsageCycle?->isExempt() ?? false,
            'exempt_until' => $currentUsageCycle?->exempt_until,
            'is_quota_restricted' => $subscription->restrictions
                ->whereNull('cleared_at')
                ->where('type', 'quota')
                ->isNotEmpty(),
        ];
    }
}
