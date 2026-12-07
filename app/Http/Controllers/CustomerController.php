<?php

namespace App\Http\Controllers;

use App\Http\Requests\Customer\BulkDeleteCustomersRequest;
use App\Http\Requests\Customer\StoreCustomerNoteRequest;
use App\Http\Requests\Customer\StoreCustomerRequest;
use App\Http\Requests\Customer\UpdateCustomerRequest;
use App\Http\Requests\NotificationPreferenceRequest;
use App\Jobs\BulkDeleteModelsJob;
use App\Models\Activity;
use App\Models\ActivityLog;
use App\Models\BulkDeletionRun;
use App\Models\Customer;
use App\Models\Organization;
use App\Services\ActivityLogFormatter;
use App\Services\NotificationPreferenceService;
use App\Services\UserGroupAssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CustomerController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): View
    {
        return view('customers.index');
    }

    /**
     * Get paginated customers data for AJAX requests.
     */
    public function data(Request $request): JsonResponse
    {
        $filters = $request->only(['search', 'status', 'plan', 'site', 'router', 'organization']);
        $filters['customer_search'] = Customer::INDEX_SEARCH_VERSION;

        $customers = Customer::filter($filters)
            ->with([
                'organization:id,name',
                'organizations:id,name',
                'subscriptions' => function ($query): void {
                    $query->select([
                        'id',
                        'customer_id',
                        'plan_id',
                        'router_id',
                        'site',
                        'ip_address',
                        'created_at',
                    ])
                        ->with([
                            'plan:id,name',
                            'router:id,name',
                        ])
                        ->orderByDesc('created_at');
                },
            ])
            ->orderBy('created_at', 'desc')
            ->paginate(max(1, config('security.enforce_resource_limits') ? min(100, $request->integer('per_page', 100)) : $request->integer('per_page', 100)))
            ->through(fn (Customer $customer) => $this->customerIndexPayload($customer));

        return response()->json([
            'customers' => $customers->items(),
            'pagination' => [
                'current_page' => $customers->currentPage(),
                'last_page' => $customers->lastPage(),
                'per_page' => $customers->perPage(),
                'total' => $customers->total(),
                'from' => $customers->firstItem(),
                'to' => $customers->lastItem(),
            ],
        ]);
    }

    /**
     * Transform a customer into the customers index payload.
     *
     * @return array<string, mixed>
     */
    private function customerIndexPayload(Customer $customer): array
    {
        $subscriptions = $customer->subscriptions->sortByDesc(fn ($subscription): int => $subscription->created_at?->getTimestamp() ?? 0);

        $planNames = $subscriptions
            ->map(fn ($subscription): ?string => $subscription->plan?->name)
            ->filter()
            ->unique()
            ->values();

        $routerNames = $subscriptions
            ->map(fn ($subscription): ?string => $subscription->router?->name)
            ->filter()
            ->unique()
            ->values();

        $siteRouterValues = $subscriptions
            ->map(function ($subscription): ?string {
                $site = filled($subscription->site) ? $subscription->site : null;
                $router = $subscription->router?->name;

                if (blank($site) && blank($router)) {
                    return null;
                }

                return trim(implode(' / ', array_filter([$site, $router], fn ($value): bool => filled($value))));
            })
            ->filter()
            ->unique()
            ->values();

        $ipAddresses = $subscriptions
            ->map(fn ($subscription): ?string => $subscription->ip_address)
            ->filter()
            ->unique()
            ->values();

        return [
            'id' => $customer->id,
            'name' => $customer->full_name,
            'customer_code' => $customer->customer_code,
            'email' => $customer->email,
            'organization' => $customer->organizations->pluck('name')->join(', ') ?: 'Unassigned',
            'organization_id' => $customer->organization_id,
            'organization_ids' => $customer->organizations->modelKeys(),
            'plan' => $planNames->first() ?? 'N/A',
            'plans' => $planNames->all(),
            'site' => $siteRouterValues->first() ?? 'N/A',
            'site_router' => $siteRouterValues->all(),
            'router' => $routerNames->first() ?? 'N/A',
            'routers' => $routerNames->all(),
            'ip_address' => $ipAddresses->first() ?? 'N/A',
            'ip_addresses' => $ipAddresses->all(),
            'balance' => (float) $customer->balance,
            'status' => $customer->status,
            'created_at' => $customer->created_at?->format('M d, Y'),
        ];
    }

    /**
     * Get filter options for the customers index page.
     */
    public function filterOptions(): JsonResponse
    {
        return response()->json(Customer::getFilterOptions());
    }

    /**
     * Get customer statistics.
     */
    public function stats(): JsonResponse
    {
        return response()->json(Customer::getStats());
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): View
    {
        return view('customers.create', [
            'organizations' => Organization::query()->active()->orderBy('name')->get(['id', 'name', 'code']),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreCustomerRequest $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validated();
        $organizationIds = collect($validated['organization_ids'] ?? [])
            ->map(fn (mixed $organizationId): int => (int) $organizationId)
            ->unique()
            ->values();
        unset($validated['organization_ids']);
        $validated['organization_id'] = $organizationIds->first();

        // Generate name from first/last name or company name
        if ($validated['customer_type'] === 'individual') {
            $validated['name'] = trim($validated['first_name'].' '.$validated['last_name']);
            $validated['company_name'] = null;
        } else {
            $validated['name'] = $validated['company_name'];
            $validated['first_name'] = null;
            $validated['last_name'] = null;
            $validated['national_id'] = null;
        }

        // Set tenant if not provided
        if (auth()->check() && empty($validated['tenant_id'])) {
            $validated['tenant_id'] = auth()->user()->tenant_id;
        }

        $validated['billing_disabled_at'] = $validated['billing_enabled'] ? null : now();

        if (blank($validated['password'] ?? null)) {
            unset($validated['password']);
        }

        $validated['user_group_id'] = $this->customerGroupId($validated['organization_id'] ?? null);

        $customer = DB::transaction(function () use ($validated, $organizationIds): Customer {
            $customer = Customer::create($validated);
            $customer->organizations()->syncWithPivotValues($organizationIds, [
                'tenant_id' => $customer->tenant_id,
            ]);

            return $customer;
        });

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Customer created successfully.',
                'redirect_to' => route('subscriptions.create', ['customer_id' => $customer->id]),
                'customer' => $customer->load('organizations'),
            ], 201);
        }

        return redirect()
            ->route('customers.index')
            ->with('success', 'Customer created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Customer $customer): View
    {
        $this->authorizeTenantAccess($customer);

        $customer->load([
            'payments.invoice',
            'invoices.payments',
            'invoices.subscription',
            'subscriptions.plan',
            'subscriptions.router',
            'tickets.team',
            'tickets.assignedUser',
            'tickets.subscription',
            'notes.author',
            'organization',
            'organizations',
        ]);

        $activitySubjects = collect([$customer])
            ->merge($customer->subscriptions)
            ->merge($customer->invoices)
            ->merge($customer->payments);

        $activities = Activity::query()
            ->forTenant($customer->tenant_id)
            ->where(function ($query) use ($activitySubjects): void {
                foreach ($activitySubjects as $subject) {
                    $query->orWhere(function ($query) use ($subject): void {
                        $query->where('subject_type', $subject->getMorphClass())
                            ->where('subject_id', $subject->getKey());
                    });
                }
            })
            ->with('causer')
            ->latest()
            ->limit(30)
            ->get();

        $activityLog = app(ActivityLogFormatter::class)->formatCollection($activities);

        return view('customers.show', [
            'customer' => $customer,
            'activityLog' => $activityLog,
            'notificationPreference' => app(NotificationPreferenceService::class)->settingsFor($customer),
            'unreadNotificationsCount' => $customer->notifications()
                ->where('tenant_id', $customer->tenant_id)
                ->whereNull('read_at')
                ->whereNull('archived_at')
                ->count(),
        ]);
    }

    public function storeNote(StoreCustomerNoteRequest $request, Customer $customer): RedirectResponse
    {
        $this->authorizeTenantAccess($customer);

        $customer->notes()->create([
            'tenant_id' => $customer->tenant_id,
            'user_id' => $request->user()?->id,
            'body' => $request->validated('body'),
        ]);

        return back()->with('success', 'Customer note added.');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Customer $customer): View
    {
        $this->authorizeTenantAccess($customer);
        $customer->load('organizations');

        return view('customers.edit', [
            'customer' => $customer,
            'organizations' => Organization::query()
                ->where(function ($query) use ($customer): void {
                    $query->where('status', 'active')
                        ->orWhereIn('id', $customer->organizations->modelKeys());
                })
                ->orderBy('name')
                ->get(['id', 'name', 'code']),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateCustomerRequest $request, Customer $customer, UserGroupAssignmentService $groups): JsonResponse|RedirectResponse
    {
        $this->authorizeTenantAccess($customer);

        $validated = $request->validated();
        $organizationIds = collect($validated['organization_ids'] ?? [])
            ->map(fn (mixed $organizationId): int => (int) $organizationId)
            ->unique()
            ->values();
        unset($validated['organization_ids']);
        $validated['organization_id'] = $organizationIds->first();

        // Update name based on customer type
        if ($validated['customer_type'] === 'individual') {
            $validated['name'] = trim($validated['first_name'].' '.$validated['last_name']);
            $validated['company_name'] = null;
        } else {
            $validated['name'] = $validated['company_name'];
            $validated['first_name'] = null;
            $validated['last_name'] = null;
            $validated['national_id'] = null;
        }

        $validated['billing_disabled_at'] = $validated['billing_enabled'] ? null : ($customer->billing_disabled_at ?? now());

        if (blank($validated['password'] ?? null)) {
            unset($validated['password']);
        }

        $validated['user_group_id'] = $this->customerGroupId($validated['organization_id'] ?? null, $customer);

        DB::transaction(function () use ($customer, $validated, $organizationIds): void {
            $customer->update($validated);
            $customer->organizations()->syncWithPivotValues($organizationIds, [
                'tenant_id' => $customer->tenant_id,
            ]);
        });

        if ($customer->wasChanged('user_group_id')) {
            $groups->cascadeCustomer($customer->id, (string) $customer->tenant_id, $customer->user_group_id);
        }

        if (! $request->expectsJson()) {
            return redirect()
                ->route('customers.show', $customer)
                ->with('success', 'Customer updated successfully.');
        }

        return response()->json([
            'message' => 'Customer updated successfully.',
            'customer' => $customer->fresh('organizations'),
        ]);
    }

    private function customerGroupId(mixed $organizationId, ?Customer $customer = null): ?int
    {
        if (! auth()->user()?->isOwner()) {
            return $customer?->user_group_id ?? auth()->user()?->user_group_id;
        }

        if (blank($organizationId)) {
            return null;
        }

        return Organization::query()->findOrFail($organizationId)->user_group_id;
    }

    public function updateNotifications(NotificationPreferenceRequest $request, Customer $customer, NotificationPreferenceService $preferences): RedirectResponse
    {
        $this->authorizeTenantAccess($customer);
        $preferences->updateFor($customer, $request->validated());

        return back()->with('success', "Notification preferences updated for {$customer->full_name}.");
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Customer $customer): JsonResponse
    {
        $this->authorizeTenantAccess($customer);

        activity()->withoutLogging(function () use ($customer): void {
            $customer->delete();
        });

        return response()->json([
            'message' => 'Customer deleted successfully.',
        ]);
    }

    public function bulkDestroy(BulkDeleteCustomersRequest $request): JsonResponse|RedirectResponse
    {
        $tenantId = (string) $request->user()->tenant_id;
        $validated = $request->validated();
        $filters = array_filter(
            $request->only(['search', 'status', 'plan', 'site', 'router', 'organization']),
            fn (mixed $value): bool => filled($value),
        );
        $filters['customer_search'] = Customer::INDEX_SEARCH_VERSION;

        $run = BulkDeletionRun::query()->create([
            'tenant_id' => $tenantId,
            'user_id' => $request->user()->id,
            'module' => BulkDeletionRun::MODULE_CUSTOMERS,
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
            'action' => 'customer.bulk_delete_queued',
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

        $message = 'Customer bulk delete queued. The cleanup will run in the background.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'run_id' => $run->id,
            ], 202);
        }

        return back()->with('success', $message);
    }

    /**
     * Suspend a customer.
     */
    public function suspend(Customer $customer): JsonResponse
    {
        $this->authorizeTenantAccess($customer);

        $customer->update(['status' => 'suspended']);

        return response()->json([
            'message' => 'Customer suspended successfully.',
        ]);
    }

    /**
     * Activate a customer.
     */
    public function activate(Customer $customer): JsonResponse
    {
        $this->authorizeTenantAccess($customer);

        $customer->update([
            'status' => 'active',
            'activation_date' => $customer->activation_date ?? now(),
        ]);

        return response()->json([
            'message' => 'Customer activated successfully.',
        ]);
    }

    public function updateBilling(Request $request, Customer $customer): JsonResponse|RedirectResponse
    {
        $this->authorizeTenantAccess($customer);

        $validated = $request->validate([
            'billing_enabled' => 'required|boolean',
        ]);

        $customer->update([
            'billing_enabled' => $validated['billing_enabled'],
            'billing_disabled_at' => $validated['billing_enabled'] ? null : ($customer->billing_disabled_at ?? now()),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Customer billing settings updated successfully.',
                'customer' => $customer->fresh(),
            ]);
        }

        return back()->with('success', 'Customer billing settings updated successfully.');
    }

    /**
     * Ensure the user has access to the customer's tenant.
     */
    protected function authorizeTenantAccess(Customer $customer): void
    {
        if (auth()->check() && auth()->user()->tenant_id && $customer->tenant_id !== auth()->user()->tenant_id) {
            abort(403, 'You do not have access to this customer.');
        }
    }
}
