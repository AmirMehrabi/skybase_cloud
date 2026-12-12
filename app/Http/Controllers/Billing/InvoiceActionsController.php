<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\InvoiceFiltersRequest;
use App\Jobs\ImportExport\ProcessExportJob;
use App\Models\ImportExportRun;
use App\Models\Invoice;
use App\Services\InvoiceDocuments;
use App\Services\SpreadsheetSecurity;
use App\Services\TaxResolverService;
use App\Services\TenantNotificationService;
use App\Support\Notifications\NotificationEventRegistry;
use App\Support\UserGroups\UserGroupContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;

class InvoiceActionsController extends Controller
{
    public function pdf(Invoice $invoice, InvoiceDocuments $documents, TaxResolverService $tax): Response
    {
        $invoice->load(['tenant', 'customer', 'subscription', 'referenceSubscription', 'items', 'payments']);

        try {
            $pdf = $documents->pdf('billing.invoices.document', [
                'invoice' => $invoice,
                'tax' => $tax->settings($invoice->tenant_id),
            ]);
        } catch (ProcessFailedException|ProcessTimedOutException $exception) {
            report($exception);
            abort(503, 'Invoice PDF generation is temporarily unavailable.');
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.Str::slug($invoice->invoice_number).'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function duplicate(Invoice $invoice): View
    {
        $invoice->load(['customer', 'subscription', 'referenceSubscription', 'items']);
        abort_unless($invoice->customer, 404);

        return view('billing.invoices.create', [
            'dueDate' => Invoice::billingToday()->addDays(7)->toDateString(),
            'submissionKey' => (string) Str::uuid(),
            'duplicate' => [
                'source' => $invoice->invoice_number,
                'customer' => $invoice->customer->only(['id', 'name', 'customer_code']),
                'reference' => ($invoice->referenceSubscription ?? $invoice->subscription)?->id,
                'notes' => $invoice->notes,
                'has_discounts' => (float) $invoice->discount_total > 0 || $invoice->items->contains(fn ($item): bool => (float) $item->discount_amount > 0),
                'items' => $invoice->items->map->only(['description', 'quantity', 'unit_price'])->values()->all(),
            ],
        ]);
    }

    public function markSent(Invoice $invoice): RedirectResponse
    {
        $invoice->getConnection()->transaction(function () use ($invoice): void {
            $locked = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            if (! in_array($locked->status, ['issued', 'partially_paid', 'overdue', 'paid'], true)) {
                throw ValidationException::withMessages(['invoice' => 'Only issued invoices can be marked as sent.']);
            }
            if ($locked->sent_at === null) {
                $locked->update(['sent_at' => now(), 'sent_by' => auth()->id()]);
            }
        });

        return back()->with('success', 'Invoice marked as sent.');
    }

    public function reminder(Invoice $invoice, TenantNotificationService $notifications): RedirectResponse
    {
        $recorded = $invoice->getConnection()->transaction(function () use ($invoice, $notifications): bool {
            $locked = Invoice::query()->with('customer')->lockForUpdate()->findOrFail($invoice->id);
            if (! $locked->isOutstanding() || ! $locked->customer) {
                throw ValidationException::withMessages(['invoice' => 'Only invoices with an outstanding balance can receive a reminder.']);
            }
            if ($locked->reminder_requested_at?->greaterThan(now()->subMinutes(5))) {
                return false;
            }

            $locked->update(['reminder_requested_at' => now()]);
            $balance = (tenant()->currency ?? 'USD').' '.$locked->balance_due;
            $due = $locked->due_date->toDateString();
            $notifications->notifyCustomer($locked->customer, NotificationEventRegistry::INVOICE_MANUAL_REMINDER, [
                'title' => 'Invoice payment reminder',
                'body' => "Invoice {$locked->invoice_number} has an outstanding balance of {$balance}. Due date {$due}.",
                'invoice_id' => $locked->id,
                'invoice_amount' => $locked->balance_due,
                'invoice_unpaid' => true,
                'due_date' => $due,
                'event_identity' => 'manual-invoice:'.$locked->id.':'.$locked->reminder_requested_at->timestamp,
                'action_url' => route('customer.invoices.index'),
            ], $locked);

            return true;
        });

        return back()->with('success', $recorded ? 'Reminder requested. Check communication history for delivery status.' : 'A reminder was requested recently.');
    }

    public function csv(InvoiceFiltersRequest $request, InvoiceDocuments $documents): StreamedResponse|RedirectResponse
    {
        $query = $documents->query($request->validated());
        if (! $query->exists()) {
            return back()->with('success', 'No invoices match the export filters.');
        }

        return response()->streamDownload(function () use ($query, $documents): void {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, InvoiceDocuments::HEADINGS, escape: '');
            foreach ($query->lazy(500) as $invoice) {
                $row = array_map(fn (string|float $value): string|float => is_string($value) ? SpreadsheetSecurity::csvValue($value) : $value, $documents->row($invoice));
                fputcsv($stream, $row, escape: '');
            }
            fclose($stream);
        }, 'invoices.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function queueExport(InvoiceFiltersRequest $request, string $format, InvoiceDocuments $documents): RedirectResponse
    {
        $filters = $request->validated();
        if (! $documents->query($filters)->exists()) {
            return back()->with('success', 'No invoices match the export filters.');
        }

        $run = ImportExportRun::create([
            'tenant_id' => tenant_id(),
            'user_id' => $request->user()->id,
            'module' => 'invoices',
            'direction' => ImportExportRun::DIRECTION_EXPORT,
            'status' => ImportExportRun::STATUS_QUEUED,
            'disk' => 'imports',
            'filters' => $filters + ['format' => $format, 'requester_group' => app(UserGroupContext::class)->groupId(), 'requester_unrestricted' => app(UserGroupContext::class)->bypassesScope()],
        ]);
        ProcessExportJob::dispatch($run->id, $run->tenant_id)->afterCommit();

        return redirect()->route('billing.invoices.index', $filters)->with('success', 'Export requested. Check Recent exports for progress.');
    }

    public function downloadExport(ImportExportRun $run): StreamedResponse
    {
        abort_unless($run->module === 'invoices' && (string) $run->tenant_id === (string) tenant_id()
            && (int) $run->user_id === (int) auth()->id()
            && ($run->filters['requester_group'] ?? null) === app(UserGroupContext::class)->groupId()
            && ($run->filters['requester_unrestricted'] ?? false) === app(UserGroupContext::class)->bypassesScope()
            && $run->status === ImportExportRun::STATUS_COMPLETED
            && $run->file_path && Storage::disk($run->disk)->exists($run->file_path), 404);

        return Storage::disk($run->disk)->download($run->file_path, basename($run->file_path), ['Cache-Control' => 'private, no-store']);
    }
}
