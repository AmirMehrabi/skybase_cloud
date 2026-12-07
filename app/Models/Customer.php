<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\BelongsToUserGroup;
use App\Models\Concerns\LogsTenantActivity;
use App\Models\Scopes\TenantScope;
use App\Services\RadiusProvisioningService;
use App\Services\SubscriptionDeletionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use LdapRecord\Laravel\ImportableFromLdap;
use LdapRecord\Laravel\LdapImportable;

class Customer extends Authenticatable implements LdapImportable
{
    use BelongsToTenant;
    use BelongsToUserGroup;
    use HasFactory, ImportableFromLdap, LogsTenantActivity, Notifiable, SoftDeletes;

    public const int INDEX_SEARCH_VERSION = 2;

    protected $fillable = [
        'tenant_id',
        'user_group_id',
        'organization_id',
        'customer_code',
        'customer_type',
        'first_name',
        'last_name',
        'company_name',
        'name',
        'national_id',
        'email',
        'phone',
        'mobile',
        'whatsapp',
        'address_line1',
        'address_line2',
        'city',
        'state',
        'postal_code',
        'country',
        'status',
        'billing_type',
        'billing_enabled',
        'billing_disabled_at',
        'balance',
        'credit_limit',
        'tax_exempt',
        'password',
        'last_login_at',
        'ldap_guid',
        'ldap_domain',
        'ldap_dn',
        'ldap_synced_at',
    ];

    protected $hidden = [
        'government_identity_hash',
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'balance' => 'decimal:2',
            'credit_limit' => 'decimal:2',
            'billing_enabled' => 'boolean',
            'billing_disabled_at' => 'datetime',
            'tax_exempt' => 'boolean',
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'ldap_synced_at' => 'datetime',
        ];
    }

    protected function activityLogExcept(): array
    {
        return ['password', 'remember_token', 'first_name', 'last_name', 'name', 'company_name', 'email', 'national_id', 'phone', 'mobile', 'whatsapp', 'updated_at', 'deleted_at'];
    }

    public function getLdapGuidColumn(): string
    {
        return 'ldap_guid';
    }

    public function getLdapDomainColumn(): string
    {
        return 'ldap_domain';
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class)
            ->wherePivot('tenant_id', $this->tenant_id ?? tenant_id() ?? auth()->user()?->tenant_id)
            ->withPivot('tenant_id')
            ->withTimestamps();
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function credits(): HasMany
    {
        return $this->hasMany(CustomerCredit::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(CustomerNote::class);
    }

    public function networkUsageRecords(): HasMany
    {
        return $this->hasMany(NetworkUsageRecord::class);
    }

    public function activeSubscription(): ?Subscription
    {
        return $this->subscriptions()->active()->latest()->first();
    }

    public function scopeFilter($query, array $filters)
    {
        $advanced = $filters['customer_search'] ?? false;
        $search = $filters['search'] ?? null;
        if ($advanced) {
            $search = is_string($search) ? trim($search) : '';
        }
        $extended = $advanced === self::INDEX_SEARCH_VERSION;
        $ipAddress = $extended && filter_var($search, FILTER_VALIDATE_IP) !== false ? $search : null;

        $query->when($advanced ? filled($search) : $search, function ($query) use ($advanced, $extended, $ipAddress, $search) {
            $query->where(function ($query) use ($advanced, $extended, $ipAddress, $search) {
                if ($advanced) {
                    $query->where(fn (Builder $customer): Builder => $customer->matchingContact($search, $extended));
                } else {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('mobile', 'like', "%{$search}%");
                }

                $query->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('customer_code', 'like', "%{$search}%")
                    ->orWhereHas('subscriptions', function (Builder $subscription) use ($ipAddress, $search): void {
                        $subscription->where(function (Builder $match) use ($ipAddress, $search): void {
                            $match->where('pppoe_username', 'like', "%{$search}%")
                                ->when($ipAddress, fn (Builder $query): Builder => $query->orWhere('ip_address', $ipAddress));
                        });
                    });
            });
        })->when($filters['status'] ?? null, function ($query, $status) {
            $query->where('status', $status);
        })->when($filters['organization'] ?? null, function ($query, $organization) {
            $query->whereHas('organizations', fn ($query) => $query->whereKey($organization));
        });
    }

    public function scopeMatchingContact(Builder $query, string $search, bool $includePhone = false): Builder
    {
        $search = trim($search);
        $nameFragments = preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [$search];

        return $query->where(function (Builder $contact) use ($search, $nameFragments, $includePhone): void {
            $contact->whereLike('email', "%{$search}%")
                ->orWhere(function (Builder $name) use ($nameFragments): void {
                    foreach ($nameFragments as $fragment) {
                        $name->where(function (Builder $fields) use ($fragment): void {
                            foreach (['name', 'first_name', 'last_name', 'company_name'] as $column) {
                                $fields->orWhereLike($column, "%{$fragment}%");
                            }
                        });
                    }
                });

            if ($includePhone) {
                $contact->orWhereLike('phone', "%{$search}%");
            }

            if ((! $includePhone || filter_var($search, FILTER_VALIDATE_IP) === false) && preg_match('/\A[0-9۰-۹٠-٩+().\s-]+\z/u', $search) === 1) {
                $digits = str_replace(array_keys(self::NUMBER_SEARCH_REPLACEMENTS), array_values(self::NUMBER_SEARCH_REPLACEMENTS), $search);
                $digits = preg_replace('/\A(?:0098|98|0)(?=9)/', '', $digits);

                if (filled($digits)) {
                    $this->orWhereNormalizedNumber($contact, 'mobile', $digits);
                    if ($includePhone) {
                        $this->orWhereNormalizedNumber($contact, 'phone', $digits);
                    }
                }
            }
        });
    }

    private function orWhereNormalizedNumber(Builder $query, string $column, string $digits): void
    {
        $number = $query->getQuery()->getGrammar()->wrap($query->qualifyColumn($column));
        $bindings = [];
        foreach (self::NUMBER_SEARCH_REPLACEMENTS as $character => $replacement) {
            $number = "replace({$number}, ?, ?)";
            array_push($bindings, $character, $replacement);
        }

        $query->orWhereRaw("{$number} like ?", [...$bindings, "%{$digits}%"]);
    }

    private const array NUMBER_SEARCH_REPLACEMENTS = [
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '+' => '', ' ' => '', '-' => '', '(' => '', ')' => '', '.' => '',
    ];

    public function scopeActive($query)
    {
        $query->where('status', 'active');
    }

    public function scopeSuspended($query)
    {
        $query->where('status', 'suspended');
    }

    public function scopeInactive($query)
    {
        $query->where('status', 'inactive');
    }

    public function getFullNameAttribute(): string
    {
        if ($this->customer_type === 'business') {
            return $this->company_name ?? $this->name;
        }

        return trim(($this->first_name ?? '').' '.($this->last_name ?? '')) ?: $this->name;
    }

    public function getIsOverdueAttribute(): bool
    {
        return $this->balance > $this->credit_limit;
    }

    public function getGravatarAttribute(): string
    {
        return sprintf('https://www.gravatar.com/avatar/%s?s=80&d=mp', md5(strtolower(trim($this->email ?? ''))));
    }

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', TenantScope::apply(...));

        static::deleting(function (Customer $customer): void {
            DB::transaction(function () use ($customer): void {
                $invoices = $customer->invoices()->withTrashed()->get();
                $subscriptions = $customer->subscriptions()->withTrashed()->get();

                foreach ($invoices as $invoice) {
                    $invoice->items()->delete();
                }

                foreach ($subscriptions as $subscription) {
                    app(SubscriptionDeletionService::class)->delete(
                        $subscription,
                        suppressActivityLogs: true,
                        forceDelete: $customer->isForceDeleting(),
                    );
                }

                if ($customer->isForceDeleting()) {
                    $customer->payments()->withTrashed()->forceDelete();
                    $customer->credits()->withTrashed()->forceDelete();
                    $customer->invoices()->withTrashed()->forceDelete();
                } else {
                    $customer->payments()->delete();
                    $customer->credits()->delete();
                    $customer->invoices()->delete();
                }

                $customer->networkUsageRecords()->delete();
            });
        });

        static::creating(function ($customer) {
            if (empty($customer->customer_code)) {
                $customer->customer_code = self::generateCustomerCode();
            }

            if (empty($customer->tenant_id)) {
                $customer->tenant_id = tenant_id() ?? auth()->user()?->tenant_id;
            }
        });

        static::saved(function (Customer $customer): void {
            if (filled($customer->organization_id)) {
                $customer->organizations()->syncWithoutDetaching([
                    $customer->organization_id => ['tenant_id' => $customer->tenant_id],
                ]);
            }

            if (! $customer->wasChanged('billing_enabled') && ! $customer->wasChanged('organization_id')) {
                return;
            }

            app(RadiusProvisioningService::class)->syncSubscriptionsForCustomer($customer);
        });
    }

    public static function generateCustomerCode(): string
    {
        $prefix = 'CUS';
        $timestamp = now()->format('ymd');
        $random = strtoupper(substr(md5(uniqid(mt_rand(), true)), 0, 4));

        return "{$prefix}-{$timestamp}-{$random}";
    }

    public static function getFilterOptions(): array
    {
        return [
            'statuses' => [
                ['value' => 'active', 'label' => 'Active'],
                ['value' => 'inactive', 'label' => 'Inactive'],
                ['value' => 'suspended', 'label' => 'Suspended'],
            ],
            'organizations' => Organization::query()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Organization $organization) => [
                    'value' => (string) $organization->id,
                    'label' => $organization->name,
                ])
                ->values()
                ->all(),
        ];
    }

    public static function getStats(): array
    {
        $query = self::query();

        return [
            'total' => (clone $query)->count(),
            'active' => (clone $query)->active()->count(),
            'inactive' => (clone $query)->inactive()->count(),
            'suspended' => (clone $query)->suspended()->count(),
            'overdue' => (clone $query)->whereColumn('balance', '>', 'credit_limit')->count(),
        ];
    }
}
