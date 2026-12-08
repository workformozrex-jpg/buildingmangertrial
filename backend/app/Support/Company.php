<?php

namespace App\Support;

use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The company that issues invoices and signs rent agreements (Settings → Company profile).
 */
class Company
{
    public const DEFAULTS = [
        'legal_name' => 'CORPORATE CANVAS PRIVATE LIMITED',
        'address' => '',
        'city_line' => '',
        'state_name' => 'Uttar Pradesh',
        'state_code' => '09',
        'gstin' => '',
        'pan' => '',
        'cin' => '',
        'udyam' => '',
        'phone' => '',
        'email' => '',
        'bank_holder' => '',
        'bank_name' => '',
        'bank_account' => '',
        'bank_branch_ifsc' => '',
        'signatories' => '',            // e.g. "Mr. Rahul Dixit and Mr. Sanyam" (rent agreement)
        'signature_path' => null,       // stamp / signature image for invoices
        'invoice_prefix' => 'Inv',      // Inv/26-27/12/061
        'invoice_seq_digits' => 3,
        'email_sender_name' => '',      // signs the invoice email, e.g. "Mahak"
        'email_department' => 'Account Department',
        'holdover_per_day' => 3000,     // rent agreement, holding-over damages per day
        'agreement_place' => 'NOIDA',
    ];

    public static function profile(): array
    {
        return array_merge(self::DEFAULTS, Setting::getValue('company', []) ?? []);
    }

    /** "26-27" for any date from 1 Apr 2026 to 31 Mar 2027. */
    public static function fy(Carbon $date): string
    {
        $start = $date->month >= 4 ? $date->year : $date->year - 1;

        return substr((string) $start, -2).'-'.substr((string) ($start + 1), -2);
    }

    /**
     * Next number in the single company-wide series: Inv/26-27/12/061.
     * The running number restarts every April. Call inside a transaction.
     */
    public static function nextInvoiceNumber(Carbon $date): string
    {
        $p = self::profile();
        $fy = self::fy($date);

        return DB::transaction(function () use ($p, $fy, $date) {
            $row = Setting::lockForUpdate()->find('invoice_counter');
            $counters = $row?->value ?? [];
            $next = ((int) ($counters[$fy] ?? 0)) + 1;
            $counters[$fy] = $next;
            Setting::put('invoice_counter', $counters);

            return sprintf('%s/%s/%s/%s', $p['invoice_prefix'] ?: 'Inv', $fy, $date->format('m'), str_pad((string) $next, (int) ($p['invoice_seq_digits'] ?: 3), '0', STR_PAD_LEFT));
        });
    }

    /** Last running number used in a financial year (for Settings). */
    public static function lastInvoiceSeq(string $fy): int
    {
        return (int) ((Setting::getValue('invoice_counter', []) ?? [])[$fy] ?? 0);
    }

    public static function setLastInvoiceSeq(string $fy, int $seq): void
    {
        DB::transaction(function () use ($fy, $seq) {
            Setting::lockForUpdate()->find('invoice_counter');
            $c = Setting::getValue('invoice_counter', []) ?? [];
            $c[$fy] = $seq;
            Setting::put('invoice_counter', $c);
        });
    }
}
