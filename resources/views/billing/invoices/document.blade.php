<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ isset($invoice) ? $invoice->invoice_number : 'Invoice register' }}</title>
<style>
    @page { size: A4 {{ isset($invoice) ? 'portrait' : 'landscape' }}; margin: 15mm; @bottom-center { content: "Page " counter(page) " of " counter(pages); } }
    body { font: 10pt "Noto Sans", sans-serif; color: #172033; }
    table { width: 100%; border-collapse: collapse; margin: 12px 0; }
    th, td { padding: 5px; border-bottom: 1px solid #d5dae2; text-align: start; overflow-wrap: anywhere; }
    thead { display: table-header-group; }
    tr { break-inside: avoid; }
    .totals { text-align: end; }
    .notes { white-space: pre-wrap; overflow-wrap: anywhere; }
</style>
</head>
<body>
@if(isset($invoice))
    @php($money = fn ($value) => ($invoice->tenant?->currency ?? 'USD').' '.number_format((float) $value, 2))
    <h1>Invoice <bdi>{{ $invoice->invoice_number }}</bdi></h1>
    <p dir="auto">{{ $invoice->tenant?->company_name ?: $invoice->tenant?->name }}</p>
    @if($tax['show_tax_id_on_invoice'] && $invoice->tenant?->tax_id)
        <p>Tax ID {{ $invoice->tenant->tax_id }}</p>
    @endif
    <p>Bill to <bdi>{{ $invoice->customer?->full_name }}</bdi></p>
    <p>Issued {{ $invoice->issue_date?->toDateString() }} · Due {{ $invoice->due_date?->toDateString() }} · {{ str($invoice->status)->replace('_', ' ')->headline() }}</p>
    <p>{{ $invoice->billingDescription() }} {{ ($invoice->subscription ?? $invoice->referenceSubscription)?->subscription_code }}</p>
    <table>
        <thead><tr><th>Description</th><th>Quantity</th><th>Unit price</th><th>{{ $tax['name'] }}</th><th>Total</th></tr></thead>
        <tbody>
        @foreach($invoice->items as $item)
            <tr><td dir="auto">{{ $item->description }}</td><td>{{ $item->quantity }}</td><td>{{ $money($item->unit_price) }}</td><td>{{ $money($item->tax_amount) }}</td><td>{{ $money($item->total) }}</td></tr>
        @endforeach
        </tbody>
    </table>
    <div class="totals">
        <p>Subtotal {{ $money($invoice->subtotal) }}</p>
        @if($invoice->discount_total > 0)<p>Discount {{ $money($invoice->discount_total) }}</p>@endif
        <p>{{ $tax['name'] }} {{ $money($invoice->tax_total) }}</p>
        <p>Total {{ $money($invoice->total) }}</p>
        <p>Paid {{ $money($invoice->paid_amount) }}</p>
        <p><strong>Balance {{ $money($invoice->balance_due) }}</strong></p>
    </div>
    @foreach($invoice->payments->where('status', 'completed') as $payment)
        <p>Payment {{ $payment->paid_at?->toDateString() }} · {{ $payment->payment_reference }} · {{ $money($payment->amount) }}</p>
    @endforeach
    @if($invoice->notes)<p class="notes" dir="auto">{{ $invoice->notes }}</p>@endif
    @if($tax['invoice_note'])<p class="notes" dir="auto">{{ $tax['invoice_note'] }}</p>@endif
@else
    <h1>Invoice register</h1>
    <table>
        <thead><tr>@foreach($headings as $heading)<th>{{ $heading }}</th>@endforeach</tr></thead>
        <tbody>
        @foreach($rows as $row)
            <tr>@foreach($row as $value)<td dir="auto">{{ is_float($value) ? number_format($value, 2) : $value }}</td>@endforeach</tr>
        @endforeach
        </tbody>
    </table>
@endif
</body>
</html>
