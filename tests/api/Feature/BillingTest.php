<?php

namespace Tests\Feature;

use App\Mail\RentReminderMail;
use App\Models\Invoice;
use App\Models\Lessor;
use App\Support\Company;
use Carbon\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BillingTest extends TestCase
{
    public function test_last_day_of_leap_month_is_one_billable_day_with_cam_and_tax(): void
    {
        $this->lease->update(['start_date' => '2028-02-29']);
        $this->travelTo(Carbon::parse('2028-02-29 12:00'));
        $invoice = $this->billing->createForLease($this->lease, now());
        $this->assertSame('1100.00', $invoice->subtotal);
        $this->assertSame('198.00', $invoice->gst_amount);
        $this->assertSame('1298.00', $invoice->total);
        $this->assertStringContainsString('1/29 days', $invoice->lines->first()->description);
        $this->assertTrue($invoice->due_date->isAfter(now()));
    }

    public function test_ended_lease_bills_through_move_out_once_and_cancellation_sticks(): void
    {
        $this->lease->update(['status' => 'ended', 'move_out_date' => '2028-02-10']);
        $first = $this->billing->generateDue();
        $this->assertSame([], $first['failed']);
        $this->assertCount(1, $first['created']);
        $invoice = Invoice::sole();
        $this->assertSame('11000.00', $invoice->subtotal);
        $this->assertSame(1, $this->billing->generateDue()['skipped']);
        $this->billing->cancel($invoice);
        $this->assertSame(1, $this->billing->generateDue()['skipped']);
        $this->assertSame([], $this->billing->generateDue(Carbon::parse('2028-03-01'))['created']);
        $this->assertSame('cancelled', Invoice::sole()->status);
        Mail::assertNothingSent();
    }

    public function test_generation_waits_for_the_invoice_day_and_ignores_inactive_buildings(): void
    {
        $this->building->update(['invoice_day' => 3]);
        $this->assertSame([], $this->billing->generateDue()['created']);
        $this->travelTo(Carbon::parse('2028-02-03'));
        $this->building->update(['status' => 'inactive']);
        $this->assertSame([], $this->billing->generateDue()['created']);
        $this->building->update(['status' => 'active']);
        $this->artisan('invoices:generate')->assertSuccessful();
        $this->assertSame('37642.00', Invoice::sole()->total);
    }

    public function test_invoice_series_restart_in_april_and_old_issuer_stays_on_invoice(): void
    {
        $issuer = $this->building->lessor_id;
        $march = Carbon::parse('2028-03-31');
        $this->assertSame('Inv/27-28/03/001', Company::nextInvoiceNumber($march, $issuer));
        $this->assertSame('Inv/27-28/03/002', Company::nextInvoiceNumber($march, $issuer));
        $this->assertSame('Inv/28-29/04/001', Company::nextInvoiceNumber(Carbon::parse('2028-04-01'), $issuer));
        $invoice = $this->invoice();
        $second = Lessor::create(['name' => 'Second issuer', 'profile' => ['invoice_prefix' => 'B']]);
        $this->building->update(['lessor_id' => $second->id]);
        $this->assertSame('B/27-28/02/001', $this->invoice()->invoice_no);
        $this->assertSame($issuer, $invoice->fresh()->lessor_id);
    }

    public function test_grace_period_is_inclusive_and_rerunning_the_job_does_not_duplicate_reminders(): void
    {
        $invoice = $this->billing->createForLease($this->lease, now());
        $invoice->update(['status' => 'sent']);
        $this->travelTo(Carbon::parse('2028-02-08 18:00'));
        $this->artisan('rent:reminders')->assertSuccessful();
        $this->assertSame('sent', $invoice->fresh()->status);
        Mail::assertNothingSent();
        $this->travelTo(Carbon::parse('2028-02-09 06:30'));
        $this->artisan('rent:reminders')->assertSuccessful();
        $this->artisan('rent:reminders')->assertSuccessful();
        $this->assertSame('overdue', $invoice->fresh()->status);
        Mail::assertSent(RentReminderMail::class, 1);
        $this->assertDatabaseHas('reminder_logs', ['type' => 'overdue_1', 'status' => 'sent', 'invoice_id' => $invoice->id]);
    }

    public function test_tenant_can_download_an_issued_invoice_as_a_pdf(): void
    {
        $invoice = $this->billing->createForLease($this->lease, now());
        $invoice->update(['status' => 'sent']);
        $this->loginAs('tenant');
        $response = $this->getJson("/api/portal/invoices/$invoice->id/pdf")->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }
}
