<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Lessor;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

// Decisions taken after the review: invoice numbers are unique per issuing company,
// and issuing an invoice is separate from emailing it.
class InvoicePolicyTest extends TestCase
{
    public function test_two_companies_may_use_the_same_prefix_and_number(): void
    {
        $first = $this->invoice();
        $second = Lessor::create(['name' => 'Second issuer', 'profile' => []]);
        $this->building->update(['lessor_id' => $second->id]);

        $other = $this->invoice();

        $this->assertSame($first->invoice_no, $other->invoice_no);
        $this->assertNotSame($first->lessor_id, $other->lessor_id);
        $this->assertSame(2, Invoice::where('invoice_no', $first->invoice_no)->count());
    }

    public function test_same_company_still_cannot_repeat_a_number(): void
    {
        $first = $this->invoice();
        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        Invoice::create($first->only(['building_id', 'lessor_id', 'tenant_id', 'kind', 'invoice_no', 'issue_date', 'due_date']) + ['status' => 'draft']);
    }

    public function test_failed_email_leaves_the_invoice_issued_but_not_emailed_and_retry_does_not_reissue(): void
    {
        $invoice = $this->invoice();
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('Simulated mail outage'));

        $this->assertFalse($this->billing->send($invoice));
        $invoice->refresh();
        $this->assertSame('sent', $invoice->status); // issued
        $this->assertSame('failed', $invoice->email_status);
        $this->assertNull($invoice->emailed_at);
        $issuedAt = $invoice->sent_at;
        $this->assertNotNull($issuedAt);
        $this->assertDatabaseHas('reminder_logs', ['invoice_id' => $invoice->id, 'status' => 'failed']);

        // The mail server is back: the same invoice is emailed again.
        $pending = \Mockery::mock();
        $pending->shouldReceive('cc')->andReturnSelf();
        $pending->shouldReceive('send')->once();
        Mail::shouldReceive('to')->once()->andReturn($pending);
        $this->travel(5)->minutes();
        $this->assertTrue($this->billing->send($invoice->fresh()));
        $invoice->refresh();
        $this->assertSame('sent', $invoice->email_status);
        $this->assertNotNull($invoice->emailed_at);
        $this->assertTrue($issuedAt->equalTo($invoice->sent_at)); // not re-issued
        $this->assertSame(1, Invoice::where('tenant_id', $this->tenant->id)->count());
    }

    protected function invoice(int $amount = 1000): Invoice
    {
        return $this->billing->createManual([
            'tenant_id' => $this->tenant->id, 'due_date' => '2028-02-05',
            'lines' => [['description' => 'Service', 'amount' => $amount]],
        ])->refresh();
    }
}
