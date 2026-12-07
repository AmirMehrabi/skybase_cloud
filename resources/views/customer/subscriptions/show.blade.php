@extends('layouts.customer')

@section('title', $subscription->subscription_code)
@section('page_title', 'Subscription details')

@section('content')
<div class="space-y-6">
    <header class="rounded-2xl bg-[#0d2f35] p-5 text-white sm:p-6">
        <a href="{{ route('customer.subscriptions.index') }}" class="text-sm font-semibold text-teal-100 hover:underline">← Your subscriptions</a>
        <div class="mt-4 flex flex-wrap items-end justify-between gap-4">
            <div class="min-w-0">
                <p class="text-sm text-teal-100">{{ $subscription->subscription_code }}</p>
                <h2 class="mt-1 break-words text-3xl font-bold tracking-tight">{{ $subscription->name ?: ($subscription->plan?->name ?? 'Your subscription') }}</h2>
            </div>
            <span class="rounded-full bg-white/10 px-3 py-1 text-sm font-medium capitalize">{{ $subscription->status }}</span>
        </div>
    </header>

    @if($canResetPppoePassword)
        <section id="connection-password" class="scroll-mt-24 rounded-2xl border border-teal-200 bg-white p-5 shadow-sm sm:p-6" aria-labelledby="connection-password-heading">
            @if(session('connection_password_changed'))
                <div class="mb-5" role="status">
                    <x-ui.alert type="success" message="Your connection password was changed. Use it the next time you connect." />
                </div>
            @endif
            <div class="space-y-5">
                <div>
                    <h3 id="connection-password-heading" class="text-xl font-bold text-slate-950">
                        {{ $subscription->service_type === 'hotspot' ? 'Change Hotspot password' : 'Change connection password' }}
                    </h3>
                    <p class="mt-2 text-sm leading-6 text-slate-600">
                        {{ $subscription->service_type === 'hotspot'
                            ? 'Use the new password the next time you sign in to the Hotspot.'
                            : 'Update the connection password saved on your router before it reconnects.' }}
                    </p>
                    <p class="mt-3 break-words text-sm text-slate-700">
                        <strong>{{ $subscription->name ?: $subscription->subscription_code }}</strong> · {{ $subscription->pppoe_username }}
                    </p>
                </div>
                <form method="POST" action="{{ route('customer.subscriptions.pppoe-password.reset', $subscription) }}" class="max-w-xl space-y-4">
                    @csrf
                    <x-ui.input.password name="password" label="New password" hint="Use 8 to 64 characters." :error="$errors->first('password')" autocomplete="new-password" minlength="8" maxlength="64" required />
                    <x-ui.input.password name="password_confirmation" label="Confirm new password" autocomplete="new-password" minlength="8" maxlength="64" required />
                    <x-ui.button type="submit" variant="brand" class="w-full sm:w-auto">Save new password</x-ui.button>
                </form>
            </div>
        </section>
    @endif

    <section class="rounded-2xl border border-slate-900/10 bg-white p-5 shadow-sm sm:p-6">
        <h3 class="text-lg font-semibold text-slate-950">Service information</h3>
        <dl class="mt-5 grid grid-cols-1 gap-x-8 gap-y-5 sm:grid-cols-2">
            <div>
                <dt class="text-sm text-slate-500">Plan</dt>
                <dd class="mt-1 font-semibold text-slate-900">{{ $subscription->plan?->name ?? 'No plan assigned' }}</dd>
            </div>
            <div>
                <dt class="text-sm text-slate-500">Service type</dt>
                <dd class="mt-1 font-semibold capitalize text-slate-900">{{ str_replace('_', ' ', $subscription->service_type) }}</dd>
            </div>
            <div>
                <dt class="text-sm text-slate-500">Connection</dt>
                <dd class="mt-1 font-semibold uppercase text-slate-900">{{ $subscription->connection_type }}</dd>
            </div>
            <div>
                <dt class="text-sm text-slate-500">Site</dt>
                <dd class="mt-1 font-semibold text-slate-900">{{ $subscription->site ?: 'Not assigned' }}</dd>
            </div>
            <div>
                <dt class="text-sm text-slate-500">Plan speed</dt>
                <dd class="mt-1 font-semibold text-slate-900">
                    @if($subscription->plan && filled($subscription->plan->download_speed) && filled($subscription->plan->upload_speed) && filled($subscription->plan->bandwidth_unit))
                        {{ $subscription->plan->download_speed }} {{ $subscription->plan->bandwidth_unit }} download / {{ $subscription->plan->upload_speed }} {{ $subscription->plan->bandwidth_unit }} upload
                    @else
                        Not specified
                    @endif
                </dd>
            </div>
            @if($subscription->isPppoe())
                <div>
                    <dt class="text-sm text-slate-500">PPPoE username</dt>
                    <dd class="mt-1 font-mono text-sm font-semibold text-slate-900">{{ $subscription->pppoe_username ?: 'Not assigned' }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-slate-500">Connection status</dt>
                    <dd class="mt-1 font-semibold capitalize text-slate-900">{{ $subscription->connection_status ?: 'Unknown' }}</dd>
                </div>
            @endif
            @if($subscription->accessPoint)
                <div>
                    <dt class="text-sm text-slate-500">Access point</dt>
                    <dd class="mt-1 font-semibold text-slate-900">{{ $subscription->accessPoint->name }}</dd>
                </div>
            @endif
            <div>
                <dt class="text-sm text-slate-500">Last status check</dt>
                <dd class="mt-1 font-semibold text-slate-900">{{ $subscription->connection_status_checked_at?->format('M d, Y H:i') ?? 'Not checked yet' }}</dd>
            </div>
        </dl>
    </section>

    @if($showBilling)
    <section class="rounded-2xl border border-slate-900/10 bg-white p-5 shadow-sm sm:p-6">
        <h3 class="text-lg font-semibold text-slate-950">Billing</h3>
        <dl class="mt-5 grid gap-5 sm:grid-cols-2">
            <div>
                <dt class="text-sm text-slate-500">Recurring price</dt>
                <dd class="mt-1 text-xl font-bold text-slate-950">{{ \App\Support\Currency::label(null, '$') }}{{ number_format((float) $subscription->total_price, 2) }}</dd>
            </div>
            <div>
                <dt class="text-sm text-slate-500">Billing cycle</dt>
                <dd class="mt-1 font-semibold capitalize text-slate-900">{{ $subscription->billing_cycle }}</dd>
            </div>
            <div>
                <dt class="text-sm text-slate-500">Next billing</dt>
                <dd class="mt-1 font-semibold text-slate-900">{{ $subscription->next_billing_date?->format('M d, Y') ?? 'Not scheduled' }}</dd>
            </div>
            <div>
                <dt class="text-sm text-slate-500">Service started</dt>
                <dd class="mt-1 font-semibold text-slate-900">{{ $subscription->start_date?->format('M d, Y') ?? 'Not recorded' }}</dd>
            </div>
            <div>
                <dt class="text-sm text-slate-500">Activated</dt>
                <dd class="mt-1 font-semibold text-slate-900">{{ $subscription->activation_date?->format('M d, Y') ?? 'Not recorded' }}</dd>
            </div>
            @if($subscription->end_date)
                <div>
                    <dt class="text-sm text-slate-500">Ends</dt>
                    <dd class="mt-1 font-semibold text-slate-900">{{ $subscription->end_date->format('M d, Y') }}</dd>
                </div>
            @endif
        </dl>
    </section>
    @endif

    @include('customer.partials.bandwidth-chart', [
        'endpoint' => route('customer.subscriptions.bandwidth.history', $subscription),
        'title' => 'Subscription usage',
        'description' => 'Download and upload throughput for this subscription.',
    ])

    @if($showBilling)
    <section class="rounded-2xl border border-slate-900/10 bg-white p-5 shadow-sm sm:p-6">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h3 class="text-lg font-semibold text-slate-950">Recent invoices</h3>
                <p class="mt-1 text-sm text-slate-500">Latest billing activity for this subscription.</p>
            </div>
            <a href="{{ route('customer.invoices.index') }}" class="text-sm font-semibold text-teal-700 hover:underline">All invoices</a>
        </div>
        <div class="mt-4 overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-900/10">
                <thead>
                    <tr>
                        <th class="py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Invoice</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Issued</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Amount</th>
                        <th class="py-3 text-right text-xs font-semibold uppercase tracking-wide text-slate-500">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-900/10">
                    @forelse($subscription->invoices as $invoice)
                        <tr>
                            <td class="py-3 text-sm font-medium text-slate-900">{{ $invoice->invoice_number }}</td>
                            <td class="px-4 py-3 text-sm text-slate-600">{{ $invoice->issue_date?->format('M d, Y') }}</td>
                            <td class="px-4 py-3 text-sm text-slate-600">{{ \App\Support\Currency::label($invoice->currency, '$') }}{{ number_format((float) $invoice->total, 2) }}</td>
                            <td class="py-3 text-right text-sm capitalize text-slate-600">{{ $invoice->status }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-8 text-center text-sm text-slate-500">No invoices for this subscription.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    @endif
</div>
@endsection
