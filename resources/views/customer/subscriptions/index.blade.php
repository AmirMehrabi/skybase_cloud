@extends('layouts.customer')

@section('title', 'Subscriptions')
@section('page_title', 'Subscriptions')

@section('content')
<div class="space-y-6">
    <section class="rounded-2xl bg-[#0d2f35] p-5 text-white sm:p-6">
        <h2 class="text-3xl font-bold tracking-tight">Your subscriptions</h2>
        <p class="mt-2 text-sm text-teal-50/85">
            {{ $passwordSubscriptionIds !== [] ? 'Choose a subscription to change its connection password or view its details.' : 'Choose a subscription to see your plan, connection, and usage.' }}
        </p>
    </section>

    @if($subscriptions->isEmpty())
        <section class="rounded-2xl border border-slate-200 bg-white p-8 text-center">
            <h3 class="text-lg font-semibold text-slate-950">No subscriptions yet</h3>
            <a href="{{ route('customer.support.index') }}" class="mt-3 inline-block text-sm font-semibold text-teal-800 hover:underline">Get help</a>
        </section>
    @else
        <div class="space-y-4">
            @foreach($subscriptions as $subscription)
                <x-customer-subscription-card :$subscription :$showBilling :allow-password-changes="in_array($subscription->id, $passwordSubscriptionIds, true)" />
            @endforeach
        </div>
    @endif
</div>
@endsection
