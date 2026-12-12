<?php

namespace App\Services;

use App\Models\ImportExportRun;
use App\Models\Invoice;
use App\Support\ImportExport\ImportExportSchema;
use App\Support\UserGroups\UserGroupContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Symfony\Component\Process\Process;

class InvoiceDocuments
{
    public const HEADINGS = ['Invoice', 'Type', 'Customer', 'Subscription', 'Issued', 'Due', 'Status', 'Sent', 'Currency', 'Subtotal', 'Tax', 'Total', 'Paid', 'Balance'];

    public function query(array $filters): Builder
    {
        return Invoice::query()
            ->with(['customer', 'subscription', 'referenceSubscription'])
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $query->where(fn (Builder $query) => $query->whereLike('invoice_number', '%'.$search.'%')
                    ->orWhereHas('customer', fn (Builder $customer) => $customer->whereLike('name', '%'.$search.'%')));
            })
            ->when($filters['customer'] ?? null, fn (Builder $query, string $name) => $query
                ->whereHas('customer', fn (Builder $customer) => $customer->whereLike('name', '%'.$name.'%')))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['date_from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('issue_date', '>=', $date))
            ->when($filters['date_to'] ?? null, fn (Builder $query, string $date) => $query->whereDate('issue_date', '<=', $date))
            ->latest('created_at')->orderByDesc('id');
    }

    public function row(Invoice $invoice): array
    {
        return [
            $invoice->invoice_number, $invoice->isOneTime() ? 'One-time' : 'Subscription',
            $invoice->customer?->full_name ?? '', ($invoice->subscription ?? $invoice->referenceSubscription)?->subscription_code ?? '',
            $invoice->issue_date?->toDateString() ?? '', $invoice->due_date?->toDateString() ?? '', $invoice->status,
            $invoice->sent_at?->toDateString() ?? '', tenant()->currency ?? 'USD',
            (float) $invoice->subtotal, (float) $invoice->tax_total, (float) $invoice->total,
            (float) $invoice->paid_amount, (float) $invoice->balance_due,
        ];
    }

    public function export(ImportExportRun $run): void
    {
        $scope = app(UserGroupContext::class);
        abort_unless(auth()->user()?->hasPermission('billing.read')
            && ($run->filters['requester_group'] ?? null) === $scope->groupId()
            && ($run->filters['requester_unrestricted'] ?? false) === $scope->bypassesScope(), 403);
        $format = $run->filters['format'];
        $query = $this->query($run->filters);
        $limit = $format === 'pdf' ? min(2000, config('security.export_max_rows', 10000)) : config('security.export_max_rows', 10000);
        $invoices = $query->limit($limit + 1)->get();
        if ($invoices->count() > $limit) {
            $run->markFailed("Export exceeds {$limit} rows. Narrow the invoice filters.");

            return;
        }

        $rows = $invoices->map($this->row(...))->all();
        $disk = Storage::disk($run->disk);
        $directory = ImportExportSchema::basePath($run->tenant_id, $run->id);
        $path = $directory.'/invoices-'.$run->id.'.'.$format;
        $disk->makeDirectory($directory);

        if ($format === 'pdf') {
            $pdf = $this->pdf('billing.invoices.document', ['headings' => self::HEADINGS, 'rows' => $rows]);
            if (! $disk->put($path, $pdf)) {
                throw new RuntimeException('Unable to store invoice PDF.');
            }
        } else {
            $spreadsheet = new Spreadsheet;
            try {
                $sheet = $spreadsheet->getActiveSheet();
                $sheet->setTitle('Invoices');
                $sheet->fromArray(self::HEADINGS);
                foreach ($rows as $index => $row) {
                    foreach ($row as $column => $value) {
                        $sheet->setCellValueExplicit([$column + 1, $index + 2], $value, is_float($value) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
                    }
                }
                $sheet->freezePane('A2');
                (new Xlsx($spreadsheet))->save($disk->path($path));
            } finally {
                $spreadsheet->disconnectWorksheets();
            }
        }

        $run->markCompleted(['file_path' => $path, 'total_rows' => count($rows), 'processed_rows' => count($rows)]);
    }

    public function pdf(string $view, array $data): string
    {
        $directory = storage_path('app/invoice-pdf-'.Str::uuid());
        File::makeDirectory($directory, 0700, true);
        try {
            File::put($directory.'/invoice.html', view($view, $data)->render());
            $process = new Process([
                config('services.invoice_pdf.browser', '/usr/bin/google-chrome'),
                '--headless', '--disable-gpu', '--disable-background-networking',
                '--user-data-dir='.$directory.'/chrome', '--no-pdf-header-footer',
                '--print-to-pdf='.$directory.'/invoice.pdf', 'file://'.$directory.'/invoice.html',
            ]);
            $process->setTimeout(45)->mustRun();

            return File::get($directory.'/invoice.pdf');
        } finally {
            File::deleteDirectory($directory);
        }
    }
}
