<?php

namespace Tests\Feature;

use App\Models\ElectricityBill;
use App\Models\Payment;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    public function test_part_payment_tds_settlement_and_reversal_recalculate_the_same_invoice(): void
    {
        $this->loginAs('accountant');
        $invoice = $this->invoice();
        $path = "/api/invoices/$invoice->id/payments";
        $this->postJson($path, $this->payment(400, 100))->assertOk()
            ->assertJsonPath('status', 'partly_paid')->assertJsonPath('balance', '500.00');
        $this->postJson("/api/invoices/$invoice->id/cancel")->assertUnprocessable();
        $this->postJson($path, $this->payment(500))->assertOk()
            ->assertJsonPath('status', 'paid')->assertJsonPath('balance', '0.00');
        $last = Payment::max('id');
        $this->deleteJson("/api/payments/$last")->assertOk()->assertJsonPath('balance', '500.00')
            ->assertJsonPath('status', 'partly_paid');
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('cards.collected_month', 500);
    }

    public static function invalidPayments(): array
    {
        return [
            'negative amount' => [-1, 0], 'no money or TDS' => [0, 0],
            'TDS exceeds balance' => [950, 51], 'cash exceeds balance' => [1001, 0],
        ];
    }

    #[DataProvider('invalidPayments')]
    public function test_invalid_credit_is_rejected_without_changing_invoice(int $amount, int $tds): void
    {
        $this->loginAs('admin');
        $invoice = $this->invoice();
        $this->postJson("/api/invoices/$invoice->id/payments", $this->payment($amount, $tds))
            ->assertUnprocessable();
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame('1000.00', $invoice->fresh()->balance);
        $this->assertSame('draft', $invoice->fresh()->status);
    }

    public function test_second_submission_after_full_payment_cannot_credit_twice(): void
    {
        $this->loginAs('manager');
        $invoice = $this->invoice();
        $path = "/api/invoices/$invoice->id/payments";
        $this->postJson($path, $this->payment(900, 100))->assertOk();
        $this->postJson($path, $this->payment(900, 100))->assertUnprocessable();
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_invalid_source_or_cancelled_invoice_cannot_accept_money(): void
    {
        $this->loginAs('accountant');
        $bank = $this->makeBuilding('B')->bankAccounts()->create(['name' => 'Other bank']);
        $invoice = $this->invoice();
        $path = "/api/invoices/$invoice->id/payments";
        $this->postJson($path, $this->payment(20) + ['bank_account_id' => $bank->id])->assertUnprocessable();
        $this->postJson($path, $this->payment(20) + ['bank_account_id' => $bank->id, 'partner_id' => 10])->assertUnprocessable();
        $this->postJson("/api/invoices/$invoice->id/cancel")->assertOk();
        $this->postJson($path, $this->payment(20))->assertUnprocessable();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_meter_rollback_is_rejected_and_minimum_applies_to_calculated_bills(): void
    {
        $this->loginAs('admin');
        $this->lease->update(['min_electricity_charge' => 500]);
        $path = "/api/tenants/{$this->tenant->id}/electricity-bills";
        $bill = ['billing_month' => '2028-01-25', 'prev_reading' => 101, 'rate' => 10];
        $this->postJson($path, $bill + ['curr_reading' => 100])->assertUnprocessable();
        $this->postJson($path, $bill + ['curr_reading' => 102])->assertCreated();
        $this->assertSame('500.00', ElectricityBill::sole()->amount);
        $this->assertSame('2028-01-01', ElectricityBill::sole()->billing_month->toDateString());
    }

    public function test_manually_entered_electricity_amount_cannot_undercut_contract_minimum(): void
    {
        $this->loginAs('admin');
        $this->lease->update(['min_electricity_charge' => 500]);
        $this->postJson("/api/tenants/{$this->tenant->id}/electricity-bills", [
            'billing_month' => '2028-01-01', 'amount' => 50,
        ])->assertUnprocessable();
        $this->assertDatabaseCount('electricity_bills', 0);
    }

    public function test_electricity_invoice_charges_only_the_unpaid_part_and_cancel_restores_it(): void
    {
        $this->loginAs('admin');
        $bill = $this->electricity();
        $path = "/api/electricity-bills/$bill->id/payments";
        $this->postJson($path, $this->payment(250))->assertOk();
        $invoice = $this->billing->createElectricityInvoice($this->tenant);
        $this->assertSame('750.00', $invoice->subtotal);
        $this->assertSame('885.00', $invoice->total);
        $this->assertNull($this->billing->createElectricityInvoice($this->tenant));
        $this->postJson($path, $this->payment(100))->assertUnprocessable();
        $this->postJson("/api/invoices/$invoice->id/cancel")->assertOk();
        $this->assertSame('partly_paid', $bill->refresh()->status);
        $this->assertSame(750.0, $bill->balance);
    }

    public function test_reversing_settlement_reopens_the_linked_electricity_bill(): void
    {
        $this->loginAs('admin');
        $bill = $this->electricity();
        $invoice = $this->billing->createElectricityInvoice($this->tenant);
        $this->postJson("/api/invoices/$invoice->id/payments", $this->payment(1180))->assertOk();
        $this->assertSame('paid', $bill->refresh()->status);
        $payment = Payment::sole();
        $this->deleteJson("/api/payments/$payment->id")->assertOk()->assertJsonPath('balance', '1180.00');
        $this->assertSame('invoiced', $bill->refresh()->status);
        $this->assertNull($bill->paid_on);
        $this->assertSame($invoice->id, $bill->invoice_id);
    }

    private function electricity(): ElectricityBill
    {
        $this->postJson("/api/tenants/{$this->tenant->id}/electricity-bills", [
            'billing_month' => '2028-01-01', 'prev_reading' => 10, 'curr_reading' => 110, 'rate' => 10,
        ])->assertCreated();

        return ElectricityBill::sole();
    }

    public function test_stale_invoice_snapshot_cannot_bypass_the_remaining_balance(): void
    {
        $invoice = $this->invoice();
        $stale = $invoice->fresh();
        $this->billing->recordPayment($invoice, $this->payment(800));
        try {
            $this->billing->recordPayment($stale, $this->payment(250));
            $this->fail('A stale copy allowed more than the outstanding balance.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
        $this->assertSame('200.00', $invoice->fresh()->balance);
        $this->assertDatabaseCount('payments', 1);
    }
}
