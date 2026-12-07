@extends('layouts.customer')

@section('title', 'Dashboard')
@section('page_title', 'Dashboard')

@section('content')
<div class="space-y-6">
    <section class="rounded-2xl bg-[#0d2f35] p-5 text-white sm:p-6">
        <div class="flex flex-wrap items-end justify-between gap-5">
            <div>
                <h2 class="text-3xl font-bold tracking-tight">Welcome back, {{ $customer->full_name }}</h2>
                <p class="mt-2 text-sm text-teal-50/85">{{ $stats['active_subscriptions'] }} active · {{ $stats['total_subscriptions'] }} total</p>
            </div>
            <a href="{{ route('customer.profile.show') }}" class="text-sm font-semibold text-teal-100 hover:underline">Manage profile</a>
        </div>
    </section>

    @if($passwordSubscriptions->isNotEmpty())
        <section class="rounded-2xl border border-teal-200 bg-teal-50 p-5 sm:p-6" aria-labelledby="password-heading">
            <h3 id="password-heading" class="text-xl font-bold text-teal-950">Connection password</h3>

            @if($passwordSubscriptions->count() === 1)
                @php($subscription = $passwordSubscriptions->first())
                <p class="mt-2 break-words text-sm text-teal-950">
                    {{ $subscription->name ?: $subscription->subscription_code }} · {{ $subscription->pppoe_username }}
                </p>
                <a href="{{ route('customer.subscriptions.show', $subscription) }}#connection-password" class="mt-4 inline-flex rounded-lg bg-teal-900 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800">
                    {{ $subscription->service_type === 'hotspot' ? 'Change Hotspot password' : 'Change connection password' }}
                </a>
            @else
                <details class="mt-4">
                    <summary class="w-fit cursor-pointer rounded-lg bg-teal-900 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800">Choose a subscription</summary>
                    <ul class="mt-3 divide-y divide-teal-100 rounded-xl border border-teal-200 bg-white">
                        @foreach($passwordSubscriptions as $subscription)
                            <li>
                                <a href="{{ route('customer.subscriptions.show', $subscription) }}#connection-password"
                                    class="flex flex-wrap items-center justify-between gap-2 rounded-lg px-4 py-3 hover:bg-teal-50">
                                    <span class="min-w-0 break-words">
                                        <span class="block font-semibold text-slate-950">{{ $subscription->name ?: $subscription->subscription_code }}</span>
                                        <span class="block text-sm text-slate-600">{{ $subscription->service_type === 'hotspot' ? 'Hotspot' : 'PPPoE' }} · {{ $subscription->pppoe_username }} · <span class="capitalize">{{ $subscription->status }}</span></span>
                                    </span>
                                    <span class="text-sm font-semibold text-teal-800">Change password <span aria-hidden="true">→</span></span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </section>
    @endif

    <section class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-xl font-bold text-slate-950">Your subscriptions</h3>
            <a href="{{ route('customer.subscriptions.index') }}" class="text-sm font-semibold text-teal-800 hover:underline">View all subscriptions</a>
        </div>
        <div class="space-y-4">
            @forelse($subscriptions->take(4) as $subscription)
                <x-customer-subscription-card :$subscription :$showBilling :allow-password-changes="in_array($subscription->id, $passwordSubscriptionIds, true)" />
            @empty
                <p class="rounded-2xl border border-slate-200 bg-white p-6 text-sm text-slate-600">No subscriptions yet.</p>
            @endforelse
        </div>
    </section>

    @include('customer.partials.bandwidth-chart', [
        'endpoint' => route('customer.dashboard.usage'),
        'title' => 'Total subscription usage',
        'description' => 'Combined download and upload throughput across all your subscriptions.',
    ])

    @if($showBilling)
    <section class="rounded-2xl border border-slate-900/10 bg-white p-5 shadow-sm sm:p-6">
        <div class="flex items-center justify-between">
            <h3 class="text-lg font-semibold text-slate-950">Recent invoices</h3>
            <a href="{{ route('customer.invoices.index') }}" class="text-xs font-semibold text-teal-700 hover:underline">View all</a>
        </div>
        <p class="mt-2 text-sm text-slate-600">{{ $stats['unpaid_invoices'] }} unpaid · Balance {{ \App\Support\Currency::label(null, '') }}{{ number_format((float) $stats['current_balance'], 2) }}</p>
        @if($nextBillingDate)
            <p class="mt-1 text-sm text-slate-600">Next bill {{ \Illuminate\Support\Carbon::parse($nextBillingDate)->format('M d, Y') }}</p>
        @endif
        <div class="mt-3 divide-y divide-slate-900/10">
            @forelse($invoices->take(3) as $invoice)
                <div class="flex items-center justify-between gap-3 py-3 text-sm">
                    <span class="font-medium text-slate-800">{{ $invoice->invoice_number }}</span>
                    <span class="capitalize text-slate-500">{{ $invoice->status }}</span>
                </div>
            @empty
                <p class="py-5 text-sm text-slate-500">No invoices yet.</p>
            @endforelse
        </div>
    </section>
    @endif

    <section class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 sm:p-6">
        <h3 class="text-lg font-semibold text-slate-950">Support</h3>
        <a href="{{ route('customer.support.index') }}" class="text-sm font-semibold text-teal-800 hover:underline">
            Get support
            @if($stats['open_tickets'])
                <span class="font-normal text-slate-600">· {{ $stats['open_tickets'] }} open {{ \Illuminate\Support\Str::plural('ticket', $stats['open_tickets']) }}</span>
            @endif
        </a>
    </section>
</div>
@endsection
