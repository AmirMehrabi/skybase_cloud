@props(['subscription', 'showBilling' => false, 'allowPasswordChanges' => false])

@php
    $detailsUrl = route('customer.subscriptions.show', $subscription);
    $active = $subscription->status === 'active';
@endphp

<article class="flex h-full flex-col rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
    <div class="flex items-start justify-between gap-3">
        <p class="text-sm font-semibold text-teal-700">{{ $subscription->service_type === 'hotspot' ? 'Hotspot' : ($subscription->isPppoe() ? 'Home internet' : 'Internet service') }}</p>
        <span @class(['rounded-full px-2.5 py-1 text-xs font-semibold capitalize', 'bg-emerald-50 text-emerald-800' => $active, 'bg-slate-100 text-slate-700' => ! $active])>{{ $subscription->status }}</span>
    </div>
    <h3 class="mt-3 break-words text-xl font-bold text-slate-950">{{ $subscription->name ?: $subscription->subscription_code }}</h3>
    <p class="mt-1 break-words text-sm text-slate-600">{{ $subscription->plan?->name ?? $subscription->subscription_code }}</p>
    @if($subscription->name && $subscription->name !== $subscription->subscription_code && $subscription->plan)
        <p class="mt-1 text-xs text-slate-500">{{ $subscription->subscription_code }}</p>
    @endif
    @if($showBilling && $subscription->next_billing_date)
        <p class="mt-3 text-sm text-slate-600">Next bill {{ $subscription->next_billing_date->format('M d, Y') }}</p>
    @endif
    <div class="mt-auto flex flex-wrap items-center gap-x-5 gap-y-3 pt-5">
        @if($allowPasswordChanges)
            <a href="{{ $detailsUrl }}#connection-password" class="rounded-lg bg-teal-900 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800">Change password</a>
        @endif
        <a href="{{ $detailsUrl }}" aria-label="View subscription {{ $subscription->subscription_code }}" class="text-sm font-semibold text-teal-800 hover:underline">View details</a>
    </div>
</article>
