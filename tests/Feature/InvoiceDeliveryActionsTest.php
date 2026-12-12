<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\ImportExportRun;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Models\User;
use App\Services\InvoiceDocuments;
use App\Services\TenantNotificationService;
use App\Support\Notifications\NotificationEventRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class InvoiceDeliveryActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_duplicate_prefills_a_new_form_without_issuing_an_invoice(): void
    {
        [$owner, $invoice] = $this->account();
        $invoice->items()->create(['tenant_id' => $invoice->tenant_id, 'description' => 'Router', 'quantity' => 1, 'unit_price' => 25]);

        $this->actingAs($owner)->get(route('billing.invoices.duplicate', $invoice))->assertOk()
            ->assertViewHas('duplicate', fn (array $copy): bool => $copy['items'][0]['description'] === 'Router');

        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_mark_as_sent_records_the_actor_once_and_preserves_payment_status(): void
    {
        [$owner, $invoice] = $this->account();
        $this->actingAs($owner)->patch(route('billing.invoices.sent', $invoice))->assertRedirect();
        $original = $invoice->fresh()->sent_at;
        $this->assertNotNull($original);
        $this->travel(10)->minutes();
        $this->patch(route('billing.invoices.sent', $invoice))->assertRedirect();
        $this->assertTrue($original->equalTo($invoice->fresh()->sent_at));
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'sent_by' => $owner->id, 'status' => 'issued']);
    }

    public function test_reminders_are_deduplicated_and_require_an_outstanding_invoice(): void
    {
        [$owner, $invoice] = $this->account();
        $this->mock(TenantNotificationService::class)
            ->shouldReceive('notifyCustomer')->once()
            ->with(Mockery::type(Customer::class), NotificationEventRegistry::INVOICE_MANUAL_REMINDER, Mockery::on(
                fn (array $payload): bool => $payload['invoice_unpaid'] && $payload['invoice_id'] === $invoice->id
            ), Mockery::type(Invoice::class));

        $this->actingAs($owner)->post(route('billing.invoices.reminder', $invoice))->assertRedirect();
        $this->post(route('billing.invoices.reminder', $invoice))->assertSessionHas('success', 'A reminder was requested recently.');
        $invoice->update(['status' => 'paid', 'balance_due' => 0]);
        $this->postJson(route('billing.invoices.reminder', $invoice))->assertJsonValidationErrors('invoice');
    }

    public function test_exports_share_list_filters_and_excel_download_is_private(): void
    {
        Storage::fake('imports');
        [$owner, $invoice] = $this->account();
        [$foreignOwner, $foreignInvoice] = $this->account();
        $invoice->customer()->update(['name' => '=2+2', 'company_name' => '=2+2', 'customer_type' => 'business']);
        $this->actingAs($owner)->get(route('billing.invoices.index', ['search' => $invoice->invoice_number]))
            ->assertOk()->assertViewHas('invoices', fn ($invoices): bool => $invoices->pluck('id')->all() === [$invoice->id]);
        $csv = $this->get(route('billing.invoices.exports.csv', ['status' => 'issued']))->assertOk()->streamedContent();
        $this->assertStringContainsString($invoice->invoice_number, $csv);
        $this->assertStringNotContainsString($foreignInvoice->invoice_number, $csv);
        $this->assertStringContainsString("'=2+2", $csv);

        $this->post(route('billing.invoices.exports.store', ['format' => 'xlsx', 'status' => 'issued']))->assertRedirect();
        $run = ImportExportRun::query()->where('tenant_id', $owner->tenant_id)->firstOrFail();
        $this->assertSame(ImportExportRun::STATUS_COMPLETED, $run->status);
        $sheet = IOFactory::load(Storage::disk('imports')->path($run->file_path))->getActiveSheet();
        $this->assertSame('=2+2', $sheet->getCell('C2')->getValue());
        $this->assertSame('s', $sheet->getCell('C2')->getDataType());
        $this->assertSame('n', $sheet->getCell('L2')->getDataType());
        $this->get(route('billing.invoices.exports.download', $run))->assertOk();
        $this->actingAs($foreignOwner)->get(route('billing.invoices.exports.download', $run))->assertNotFound();
    }

    public function test_invoice_and_register_pdfs_render_and_are_tenant_scoped(): void
    {
        Storage::fake('imports');
        [$owner, $invoice] = $this->account();
        [$foreignOwner] = $this->account();
        $invoice->items()->create(['tenant_id' => $invoice->tenant_id, 'description' => 'نصب مودم', 'quantity' => 1, 'unit_price' => 25]);
        $this->actingAs($foreignOwner)->get(route('billing.invoices.pdf', $invoice))->assertNotFound();
        $this->actingAs($owner);
        if (! is_executable(config('services.invoice_pdf.browser'))) {
            $this->partialMock(InvoiceDocuments::class)->shouldReceive('pdf')->twice()->andReturn('%PDF-1.4 test fixture');
        }

        $response = $this->get(route('billing.invoices.pdf', $invoice))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());

        $this->post(route('billing.invoices.exports.store', ['format' => 'pdf']))->assertRedirect();
        $run = ImportExportRun::query()->where('tenant_id', $owner->tenant_id)->firstOrFail();
        $this->assertSame(ImportExportRun::STATUS_COMPLETED, $run->status);
        $this->assertStringStartsWith('%PDF-', Storage::disk('imports')->get($run->file_path));
    }

    private function account(): array
    {
        $tenant = Tenant::factory()->create(['status' => 'active', 'currency' => 'ZAR']);
        $owner = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'owner']);
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id]);
        $invoice = Invoice::create([
            'tenant_id' => $tenant->id, 'customer_id' => $customer->id, 'type' => 'one_time',
            'invoice_number' => 'INV-'.$customer->id, 'issue_date' => today(), 'due_date' => today()->addWeek(),
            'status' => 'issued', 'subtotal' => 25, 'total' => 25, 'balance_due' => 25,
        ]);

        return [$owner, $invoice];
    }
}
