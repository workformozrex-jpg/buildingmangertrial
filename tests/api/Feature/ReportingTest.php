<?php

namespace Tests\Feature;

use App\Models\Partner;
use App\Services\LedgerService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportingTest extends TestCase
{
    public static function taxCases(): array
    {
        return ['interstate' => [true, 0, 5742], 'local' => [false, 2871, 0]];
    }

    #[DataProvider('taxCases')]
    public function test_tax_summary_excludes_drafts_and_cancellations_and_separates_tds(
        bool $interstate, int $halfTax, int $igst
    ): void {
        $this->loginAs('ca');
        $this->tenant->update(['is_interstate' => $interstate]);
        $invoice = $this->billing->createForLease($this->lease, now());
        $this->billing->recordPayment($invoice, $this->payment(9000, 1000));
        $this->invoice(250);
        $this->billing->cancel($this->invoice(500));
        $this->getJson('/api/reports/gst-summary?from=2028-02-01&to=2028-02-01')->assertOk()
            ->assertJsonPath('months.0.invoices', 1)->assertJsonPath('totals.taxable', 31900)
            ->assertJsonPath('totals.cgst', $halfTax)->assertJsonPath('totals.sgst', $halfTax)
            ->assertJsonPath('totals.igst', $igst)->assertJsonPath('totals.invoiced', 37642)
            ->assertJsonPath('totals.collected', 9000)->assertJsonPath('totals.tds', 1000);
    }

    public function test_partner_rounding_conserves_the_total_down_to_one_paisa(): void
    {
        foreach ([34, 33, 33] as $i => $share) {
            $partner = Partner::create(['name' => "Partner $i"]);
            $this->building->partners()->attach($partner, ['share_pct' => $share]);
        }
        $ledger = app(LedgerService::class);
        foreach ([0.01, 1000.01, -253.51] as $amount) {
            $split = $ledger->split($this->building, $amount);
            $this->assertCount(3, $split);
            $this->assertSame($amount, round(array_sum(array_column($split, 'amount')), 2));
        }
    }

    public function test_cash_ledger_separates_withheld_tax_and_excludes_next_days_receipts(): void
    {
        $this->loginAs('accountant');
        $invoice = $this->invoice();
        $this->billing->recordPayment($invoice, $this->payment(600, 100));
        $this->billing->recordPayment($invoice, ['paid_on' => '2028-02-02'] + $this->payment(300));
        $url = "/api/buildings/{$this->building->id}/ledger?from=2028-02-01&to=2028-02-01";
        $this->getJson($url)->assertOk()->assertJsonPath('period.income', 600)
            ->assertJsonPath('all_time.income', 900)->assertJsonCount(1, 'rows');
    }
}
