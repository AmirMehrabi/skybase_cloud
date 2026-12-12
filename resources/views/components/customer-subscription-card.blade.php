@props(['subscription', 'showBilling' => false, 'allowPasswordChanges' => false])

@php
    $detailsUrl = route('customer.subscriptions.show', $subscription);
@endphp

<article class="flex h-full flex-col rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
    <x-subscription-summary
        :service="$subscription->service_type === 'hotspot' ? 'Hotspot' : ($subscription->isPppoe() ? 'Home internet' : 'Internet service')"
        :status="$subscription->status"
        :name="$subscription->name"
        :code="$subscription->subscription_code"
        :plan-name="$subscription->plan?->name"
        :has-plan="(bool) $subscription->plan"
        :next-bill="$showBilling ? $subscription->next_billing_date?->format('M d, Y') : null"
    />
    <div class="mt-auto flex flex-wrap items-center gap-x-5 gap-y-3 pt-5">
        @if($allowPasswordChanges)
            <a href="{{ $detailsUrl }}#connection-password" class="rounded-lg bg-teal-900 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800">Change password</a>
        @endif
        <a href="{{ $detailsUrl }}" aria-label="View subscription {{ $subscription->subscription_code }}" class="text-sm font-semibold text-teal-800 hover:underline">View details</a>
    </div>
</article>
