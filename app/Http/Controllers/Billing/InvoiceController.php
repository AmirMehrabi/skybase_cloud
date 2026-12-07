<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\IssueOneTimeInvoiceRequest;
use App\Models\Customer;
use App\Models\Invoice;
use App\Services\ActivityLogFormatter;
use App\Services\BillingService;
use App\Services\TaxResolverService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function create(): View
    {
        return view('billing.invoices.create', [
            'dueDate' => Invoice::billingToday()->addDays(7)->toDateString(),
            'submissionKey' => (string) Str::uuid(),
        ]);
    }

    public function edit(Invoice $invoice): View
    {
        abort_if($invoice->isOneTime(), 404);

        return view('billing.invoices.edit', ['invoice' => $invoice->id]);
    }

    public function customerOptions(Request $request): JsonResponse
    {
        if ($request->filled('customer_id')) {
            $customer = Customer::query()->findOrFail($request->integer('customer_id'));

            return response()->json($customer->subscriptions()
                ->orderBy('subscription_code')->get(['id', 'subscription_code']));
        }

        return response()->json(Customer::filter(['search' => $request->string('search')->substr(0, 100)->toString()])
            ->orderBy('name')->limit(30)->get(['id', 'name', 'customer_code']));
    }

    public function review(IssueOneTimeInvoiceRequest $request, BillingService $billing): JsonResponse
    {
        return response()->json($billing->reviewOneTimeInvoice($request->validated()));
    }

    public function store(IssueOneTimeInvoiceRequest $request, BillingService $billing): RedirectResponse
    {
        $invoice = $billing->issueOneTimeInvoice($request->validated());

        return redirect()->route('billing.invoices.show', $invoice)->with('success', 'Invoice issued.');
    }

    public function index(): View
    {
        $invoices = Invoice::query()
            ->with(['tenant', 'customer', 'subscription', 'referenceSubscription'])
            ->latest()
            ->get()
            ->map(fn (Invoice $invoice): array => $this->transformInvoice($invoice));

        return view('billing.invoices.index', compact('invoices'));
    }

    public function show(Invoice $invoice): View
    {
        $invoice->load(['tenant', 'customer', 'subscription', 'referenceSubscription', 'items', 'payments']);

        return view('billing.invoices.show', [
            'invoice' => $this->transformInvoice($invoice, true),
        ]);
    }

    public function generateRecurring(BillingService $billing): RedirectResponse
    {
        $created = $billing->generateDueInvoices();

        return back()->with('success', "Generated {$created} due invoice(s).");
    }

    public function cancel(Invoice $invoice, BillingService $billing): JsonResponse
    {
        $invoice = $invoice->getConnection()->transaction(function () use ($invoice, $billing): Invoice {
            $invoice = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ((float) $invoice->paid_amount > 0) {
                throw ValidationException::withMessages([
                    'invoice' => 'An invoice with recorded payments cannot be cancelled.',
                ]);
            }

            $invoice->update(['status' => 'void', 'balance_due' => 0]);

            if ($subscription = $invoice->subscription) {
                $invoice->getConnection()->afterCommit(fn () => $billing->reconcileSubscriptionAfterPayment($subscription));
            }

            return $invoice;
        });

        return response()->json([
            'message' => 'Invoice cancelled successfully.',
            'invoice' => $this->transformInvoice($invoice->fresh()),
        ]);
    }

    protected function transformInvoice(Invoice $invoice, bool $includeDetails = false): array
    {
        $data = [
            'id' => $invoice->id,
            'one_time' => $invoice->isOneTime(),
            'invoice_number' => $invoice->invoice_number,
            'currency' => $invoice->tenant?->currency ?? 'USD',
            'customer_name' => $invoice->customer?->full_name ?? 'N/A',
            'subscription_code' => ($invoice->subscription ?? $invoice->referenceSubscription)?->subscription_code ?? 'N/A',
            'issue_date' => $invoice->issue_date?->toDateString(),
            'due_date' => $invoice->due_date?->toDateString(),
            'billing_period' => $invoice->billingDescription(),
            'subtotal' => (float) $invoice->subtotal,
            'tax' => (float) $invoice->tax_total,
            'discount' => (float) $invoice->discount_total,
            'total' => (float) $invoice->total,
            'paid_amount' => (float) $invoice->paid_amount,
            'balance_due' => $invoice->status === 'void' ? 0.0 : (float) $invoice->balance_due,
            'is_outstanding' => $invoice->isOutstanding(),
            'status' => $invoice->status,
            'days_overdue' => $invoice->isOutstanding() && $invoice->due_date && $invoice->due_date->toDateString() < Invoice::billingToday()->toDateString()
                ? (int) $invoice->due_date->diffInDays(Invoice::billingToday()->toDateString())
                : 0,
            'notes' => $invoice->notes,
        ];

        if ($includeDetails) {
            $taxSettings = app(TaxResolverService::class)->settings((string) $invoice->tenant_id);

            $data['tax_label'] = $taxSettings['name'];
            $data['tax_note'] = $taxSettings['invoice_note'];
            $data['show_tax_id_on_invoice'] = $taxSettings['show_tax_id_on_invoice'];
            $data['tenant_tax_id'] = $invoice->tenant?->tax_id;
            $data['items'] = $invoice->items->map(fn ($item): array => [
                'description' => $item->description,
                'quantity' => $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'tax_percentage' => (float) $item->tax_percentage,
                'tax_amount' => (float) $item->tax_amount,
                'total' => (float) $item->total,
            ])->values();

            $data['payments'] = $invoice->payments->map(fn ($payment): array => [
                'id' => $payment->id,
                'payment_reference' => $payment->payment_reference,
                'date' => $payment->paid_at?->toDateString(),
                'method' => $payment->payment_method ?? 'cash',
                'amount' => (float) $payment->amount,
                'status' => $payment->status,
            ])->values();

            $data['activities'] = app(ActivityLogFormatter::class)
                ->forSubject($invoice, $invoice->tenant_id)
                ->values();
        }

        return $data;
    }
}
