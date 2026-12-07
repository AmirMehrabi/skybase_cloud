<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Subscription;
use App\Support\CustomerPortalSettings;
use Illuminate\Database\Eloquent\Collection;

class CustomerPortalSubscriptionPasswords
{
    public function __construct(private RadiusProvisioningService $radiusProvisioning) {}

    /** @return Collection<int, Subscription> */
    public function eligibleSubscriptions(Customer $customer, ?int $subscriptionId = null): Collection
    {
        if (! CustomerPortalSettings::allowsPppoePasswordReset($customer->tenant_id)
            || $this->radiusProvisioning->usesLdapRadiusAuthentication($customer->tenant_id)) {
            return new Collection;
        }

        $sharedUsername = Subscription::withoutGlobalScopes()->from('subscriptions as other_subscription')
            ->where('other_subscription.tenant_id', $customer->tenant_id)
            ->whereNull('other_subscription.deleted_at')
            ->where('other_subscription.status', 'active')
            ->where('other_subscription.connection_type', 'pppoe')
            ->whereColumn('other_subscription.pppoe_username', 'subscriptions.pppoe_username')
            ->whereColumn('other_subscription.id', '!=', 'subscriptions.id');

        $candidates = $customer->subscriptions()
            ->where('subscriptions.tenant_id', $customer->tenant_id)
            ->where('subscriptions.status', 'active')
            ->where('subscriptions.connection_type', 'pppoe')
            ->whereNotNull('subscriptions.pppoe_username')
            ->whereNotNull('subscriptions.pppoe_password')
            ->whereNotExists($sharedUsername->toBase())
            ->when($subscriptionId !== null, fn ($query) => $query->whereKey($subscriptionId))
            ->with('plan')
            ->orderBy('subscriptions.name')
            ->orderBy('subscriptions.id')
            ->get();

        if ($candidates->isEmpty()) {
            return $candidates;
        }

        $customer->loadMissing('organization');

        return $candidates->filter(function (Subscription $subscription) use ($customer): bool {
            $subscription->setRelation('customer', $customer);

            return $this->radiusProvisioning->provisioningSkipReason($subscription) === null;
        })->values();
    }
}
