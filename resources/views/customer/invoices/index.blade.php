@extends('layouts.customer')

@section('title', 'Invoices')
@section('page_title', 'Invoices')

@section('content')
<div class="rounded-xl border border-slate-900/10 bg-white shadow-sm">
    <div class="border-b border-slate-900/10 px-5 py-4">
        <h2 class="text-lg font-semibold text-slate-950">Your invoices</h2>
    </div>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-900/10">
            <thead class="bg-[#fbf7ed]">
                <tr>
                    <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Invoice</th>
                    <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Subscription</th>
                    <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Issue date</th>
                    <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Due date</th>
                    <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Total</th>
                    <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Status</th><th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Payment</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-900/10">
                @php($gatewaySettings = app(\App\Services\PayfastGateway::class)->settings(auth('customer')->user()->tenant_id))
                @forelse($invoices as $invoice)
                    <tr>
                        <td class="px-5 py-4 text-sm font-medium text-slate-950">{{ $invoice->invoice_number }}
                            @if($invoice->isOneTime())
                                <details class="mt-1 text-slate-600">
                                    <summary class="cursor-pointer">One-time · View charges</summary>
                                    <ul class="mt-2 space-y-1">
                                        @foreach($invoice->items as $item)
                                            <li>{{ $item->quantity }} × {{ $item->description }} · {{ \App\Support\Currency::label(tenant()->currency, '') }}{{ number_format((float) $item->total, 2) }}</li>
                                        @endforeach
                                    </ul>
                                    @if($invoice->notes)
                                        <p class="mt-2 whitespace-pre-wrap">{{ $invoice->notes }}</p>
                                    @endif
                                </details>
                            @endif
                        </td>
                        <td class="px-5 py-4 text-sm text-slate-600">{{ ($invoice->subscription ?? $invoice->referenceSubscription)?->subscription_code ?? 'N/A' }}</td>
                        <td class="px-5 py-4 text-sm text-slate-600">{{ $invoice->issue_date?->format('M d, Y') }}</td>
                        <td class="px-5 py-4 text-sm text-slate-600">{{ $invoice->due_date?->format('M d, Y') }}</td>
                        <td class="px-5 py-4 text-sm font-semibold text-slate-950">{{ \App\Support\Currency::label(tenant()->currency, '') }}{{ number_format((float) $invoice->total, 2) }}</td>
                        <td class="px-5 py-4 text-sm"><span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold capitalize text-slate-700">{{ str_replace('_', ' ', $invoice->status) }}</span></td>
                        <td class="px-5 py-4 text-sm">
                            @if(app(\App\Services\PayfastGateway::class)->ready($gatewaySettings) && tenant()->currency === 'ZAR' && in_array($invoice->status, ['issued', 'partially_paid', 'overdue']) && (float) $invoice->balance_due >= 5)
                                <form action="{{ route('customer.invoices.pay', $invoice) }}" method="POST" class="space-y-3">
                                    @csrf
                                    @if($gatewaySettings['methods'])
                                        <x-ui.input.select name="method" label="Payment method" :options="array_intersect_key(\App\Services\PayfastGateway::METHODS, array_flip($gatewaySettings['methods']))" required />
                                    @endif
                                    <p class="text-xs text-slate-500">Balance: R{{ number_format((float) $invoice->balance_due, 2) }}</p>
                                    <x-ui.button type="submit" variant="brand">{{ $gatewaySettings['label'] }}</x-ui.button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-5 py-10 text-center text-sm text-slate-500">No invoices found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
