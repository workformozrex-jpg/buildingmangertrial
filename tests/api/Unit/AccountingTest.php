<?php

namespace Tests\Unit;

use App\Models\Lease;
use App\Support\Company;
use App\Support\Money;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AccountingTest extends TestCase
{
    public static function fiscalBoundaries(): array
    {
        return [
            ['2027-03-31 23:59:59', '26-27'], ['2027-04-01', '27-28'],
            ['2028-02-29', '27-28'], ['2099-12-31', '99-00'],
        ];
    }

    #[DataProvider('fiscalBoundaries')]
    public function test_financial_year_changes_on_april_first(string $date, string $fy): void
    {
        self::assertSame($fy, Company::fy(Carbon::parse($date, 'Asia/Kolkata')));
    }

    public function test_invoice_words_and_grouping_include_paise_and_crores(): void
    {
        self::assertSame('INR Zero Only', Money::inrWords(0));
        self::assertSame('INR One Crore Two Lakh Three Thousand Four Hundred Five and Six Paise Only', Money::inrWords(10203405.06));
        self::assertSame('-₹1,02,03,405.06', Money::inr(-10203405.06));
        self::assertSame('1,00,000', Money::whole(99999.50));
    }

    public function test_escalation_compounds_without_mutating_the_start_date(): void
    {
        // Raw date attributes need a database date format even on an unpersisted model.
        $lease = (new Lease)->setDateFormat('Y-m-d H:i:s')->fill([
            'start_date' => '2026-02-01', 'end_date' => '2028-02-01',
            'monthly_rent' => 1000, 'escalation_pct' => 10, 'escalation_every_months' => 12,
        ]);
        self::assertSame(1000.0, $lease->currentRent(Carbon::parse('2027-01-31')));
        self::assertSame(1100.0, $lease->currentRent(Carbon::parse('2027-02-01')));
        self::assertSame(1210.0, $lease->currentRent(Carbon::parse('2028-02-01')));
        self::assertNull($lease->nextEscalation(Carbon::parse('2028-02-02')));
        self::assertSame('2026-02-01', $lease->start_date->toDateString());
    }
}
