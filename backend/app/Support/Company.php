<?php

namespace App\Support;

use App\Models\Building;
use App\Models\Lessor;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * "Our companies" (Settings → Companies). Each building belongs to one company; its invoices,
 * emails and rent agreements are issued in that company's name, with its own invoice series.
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
        'invoice_prefix' => 'Inv',      // Inv/26-27/12/061
        'invoice_seq_digits' => 3,
        'email_sender_name' => '',      // signs the emails, e.g. "Mahak"
        'email_department' => 'Account Department',
        'holdover_per_day' => 3000,     // rent agreement, holding-over damages per day
        'agreement_place' => 'NOIDA',
    ];

    /** Profile of one company (default company when no id), plus id, name, signature_path, logo_path. */
    public static function profile(Lessor|int|null $lessor = null): array
    {
        $l = $lessor instanceof Lessor ? $lessor : ($lessor ? Lessor::find($lessor) : null);
        $l ??= Lessor::default();

        return array_merge(self::DEFAULTS, $l->profile ?? [], [
            'id' => $l->id, 'name' => $l->name, 'signature_path' => $l->signature_path, 'logo_path' => $l->logo_path,
        ]);
    }

    /** The company a building belongs to. */
    public static function forBuilding(Building|int|null $building): array
    {
        $b = $building instanceof Building ? $building : ($building ? Building::find($building) : null);

        return self::profile($b?->lessor_id);
    }

    /** "26-27" for any date from 1 Apr 2026 to 31 Mar 2027. */
    public static function fy(Carbon $date): string
    {
        $start = $date->month >= 4 ? $date->year : $date->year - 1;

        return substr((string) $start, -2).'-'.substr((string) ($start + 1), -2);
    }

    /**
     * Next number in the company's own series: Inv/26-27/12/061.
     * The running number restarts every April. Each company (GSTIN) has its own series.
     */
    public static function nextInvoiceNumber(Carbon $date, ?int $lessorId = null): string
    {
        $fy = self::fy($date);

        return DB::transaction(function () use ($fy, $date, $lessorId) {
            $l = Lessor::lockForUpdate()->find($lessorId ?? Lessor::default()->id);
            $p = array_merge(self::DEFAULTS, $l->profile ?? []);
            $counters = $l->invoice_counter ?? [];
            $next = ((int) ($counters[$fy] ?? 0)) + 1;
            $counters[$fy] = $next;
            $l->invoice_counter = $counters;
            $l->save();

            return self::format($p, $fy, $date, $next);
        });
    }

    public static function format(array $p, string $fy, Carbon $date, int $seq): string
    {
        return sprintf('%s/%s/%s/%s', $p['invoice_prefix'] ?: 'Inv', $fy, $date->format('m'), str_pad((string) $seq, (int) ($p['invoice_seq_digits'] ?: 3), '0', STR_PAD_LEFT));
    }

    /** Last running number used in a financial year (for Settings). */
    public static function lastInvoiceSeq(string $fy, ?int $lessorId = null): int
    {
        $l = $lessorId ? Lessor::find($lessorId) : Lessor::default();

        return (int) (($l?->invoice_counter ?? [])[$fy] ?? 0);
    }

    public static function setLastInvoiceSeq(string $fy, int $seq, ?int $lessorId = null): void
    {
        DB::transaction(function () use ($fy, $seq, $lessorId) {
            $l = Lessor::lockForUpdate()->find($lessorId ?? Lessor::default()->id);
            $c = $l->invoice_counter ?? [];
            $c[$fy] = $seq;
            $l->invoice_counter = $c;
            $l->save();
        });
    }

    /** Image (stamp / logo) as a data URI for PDFs; null when there is none. */
    public static function imageDataUri(?string $path): ?string
    {
        if (! $path || ! \Illuminate\Support\Facades\Storage::disk('local')->exists($path)) {
            return null;
        }
        $full = \Illuminate\Support\Facades\Storage::disk('local')->path($path);

        return 'data:'.(mime_content_type($full) ?: 'image/png').';base64,'.base64_encode(file_get_contents($full));
    }
}
