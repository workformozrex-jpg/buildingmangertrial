<?php

namespace App\Services;

use App\Models\Tenant;
use App\Support\Company;
use App\Support\Money;
use Carbon\Carbon;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\TemplateProcessor;

/**
 * Fills the company's rent agreement (resources/templates/rent_agreement.docx) with a tenant's details.
 * Anything not known yet is left as a blank line to fill by hand before notarisation.
 */
class AgreementService
{
    public const BLANK = '____________';

    public const DOC_TYPE = 'notarised_agreement';

    public const CUSTOM_PATH = 'templates/rent_agreement.docx'; // uploaded in Settings → Formats (local disk)

    /** Placeholders the template can use, with what they print. */
    public const PLACEHOLDERS = [
        'AGR_PLACE' => 'Place of execution (company profile), e.g. NOIDA',
        'AGR_DAY' => 'Day of the agreement date, e.g. 1st (lease start)',
        'AGR_MONTH' => 'Month, e.g. December',
        'AGR_YEAR' => 'Year, e.g. 2026',
        'LESSOR_NAME' => 'Company name in capitals',
        'LESSOR_NAME_TITLE' => 'Company name as written in the profile',
        'LESSOR_ADDRESS' => 'Company registered office',
        'LESSOR_SIGNATORIES' => 'Company’s authorised signatories',
        'TENANT_NAME' => 'Tenant name',
        'TENANT_PAN' => 'Tenant PAN',
        'TENANT_GSTIN' => 'Tenant GSTIN',
        'TENANT_ADDRESS' => 'Tenant registered / billing address',
        'TENANT_SIGNATORY' => 'Tenant’s signatory (main contact person)',
        'HEAD_LEASE_DATE' => 'Date of the building’s lease with its owner',
        'OWNER_NAME' => 'Building owner',
        'AUTHORITY_DATE' => 'Noida Authority permission date',
        'PREMISES' => 'Offices with floor, and the building address',
        'RENT' => 'Monthly rent in figures, e.g. 5,10,000',
        'RENT_WORDS' => 'Monthly rent in words, e.g. Five Lakh Ten Thousand',
        'CAM_TEXT' => 'Maintenance charge, e.g. Rs. 9,600/- per month, or nil',
        'DUE_DAY' => 'Rent due day, e.g. 7th',
        'DEPOSIT' => 'Security deposit in figures',
        'DEPOSIT_WORDS' => 'Security deposit in words',
        'DEP_MONTHS' => 'Deposit as months of rent, e.g. 3',
        'DEP_MONTHS_WORDS' => 'Same in words, e.g. three',
        'TOKEN' => 'Token amount (first deposit instalment)',
        'DEP_BALANCE' => 'Deposit balance after the token',
        'TERM_TEXT' => 'Lease term, e.g. 11 (Eleven)',
        'TERM_TEXT_L' => 'Lease term, e.g. 11 (eleven)',
        'PERIOD' => 'Lease period, e.g. 01.12.2026 to 31.10.2027',
        'LOCKIN_TEXT' => 'Lock-in, e.g. 11 (Eleven)',
        'LOCKIN_TEXT_L' => 'Lock-in, e.g. 11 (eleven)',
        'NOTICE_TEXT' => 'Notice, e.g. 1 (one) month’s',
        'ESC' => 'Escalation %, e.g. 5',
        'ESC_WORDS' => 'Escalation in words, e.g. five',
        'ELEC_RATE' => 'Electricity rate per unit',
        'MIN_ELEC' => 'Minimum monthly electricity charge',
        'POSSESSION' => 'Possession date (lease start)',
        'HOLDOVER' => 'Holding-over charge per day, e.g. Rs. 3,000/- (Rupees Three Thousand only)',
        'INV_NO' => 'Annexure-A table row: serial number (put all five INV_ placeholders in one table row)',
        'INV_ITEM' => 'Annexure-A table row: item / description from the tenant’s handover inventory',
        'INV_QTY' => 'Annexure-A table row: quantity',
        'INV_COND' => 'Annexure-A table row: condition',
        'INV_REMARKS' => 'Annexure-A table row: remarks',
    ];

    /** Annexure-A: one table row per handover item (8 blank numbered rows when none are entered yet). */
    private function fillInventory(TemplateProcessor $tpl, Tenant $tenant): void
    {
        if (! in_array('INV_ITEM', $tpl->getVariables(), true)) {
            return; // a custom template without the inventory row
        }
        $items = array_values(array_filter($tenant->handover_items ?? [], fn ($i) => trim($i['item'] ?? '') !== ''));
        $n = max(count($items), $items ? 0 : 8);
        $tpl->cloneRow('INV_ITEM', $n);
        for ($i = 1; $i <= $n; $i++) {
            $it = $items[$i - 1] ?? [];
            $tpl->setValue("INV_NO#{$i}", $i.'.');
            $tpl->setValue("INV_ITEM#{$i}", $it['item'] ?? '');
            $tpl->setValue("INV_QTY#{$i}", isset($it['qty']) && $it['qty'] !== '' ? (string) $it['qty'] : '');
            $tpl->setValue("INV_COND#{$i}", $it['condition'] ?? '');
            $tpl->setValue("INV_REMARKS#{$i}", $it['remarks'] ?? '');
        }
    }

    public static function templatePath(): string
    {
        $disk = \Illuminate\Support\Facades\Storage::disk('local');

        return $disk->exists(self::CUSTOM_PATH) ? $disk->path(self::CUSTOM_PATH) : resource_path('templates/rent_agreement.docx');
    }

    /** Placeholders found in a .docx (Word may split them across runs, so tags are ignored). */
    public static function placeholdersIn(string $path): array
    {
        $zip = new \ZipArchive();
        abort_unless($zip->open($path) === true, 422, 'This is not a Word .docx file.');
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        abort_unless($xml !== false, 422, 'This is not a Word .docx file.');
        $text = preg_replace('/<[^>]+>/', '', $xml);
        preg_match_all('/\$\{([A-Z_]+)\}/', $text, $m);

        return array_values(array_unique($m[1]));
    }

    /** @return array<string,string> placeholder => text */
    public function values(Tenant $tenant): array
    {
        $tenant->loadMissing(['building', 'lease.offices', 'deposit.receipts']);
        $c = Company::forBuilding($tenant->building);
        $b = $tenant->building;
        $l = $tenant->lease;
        $start = $l?->start_date ? Carbon::parse($l->start_date) : null;
        $end = $l?->end_date ? Carbon::parse($l->end_date) : null;
        $months = ($start && $end) ? max((int) round($start->floatDiffInMonths($end->copy()->addDay())), 1) : 11;
        $rent = (float) ($l->monthly_rent ?? 0);
        $dep = $tenant->deposit;
        $depAmt = (float) ($dep->amount ?? 0);
        $token = (float) ($dep?->receipts->first()?->amount ?? 0);
        $depMonths = $rent > 0 && $depAmt > 0 ? round($depAmt / $rent, 1) : 0;
        $depMonthsText = fmod($depMonths, 1.0) == 0.0 ? (string) (int) $depMonths : (string) $depMonths;
        $n = fn ($v) => $v > 0 ? Money::whole($v) : self::BLANK;
        $w = fn ($v) => $v > 0 ? Money::plainWords((int) round($v)) : self::BLANK;
        $num = fn (int $x, bool $cap) => $x.' ('.($cap ? Money::plainWords($x) : strtolower(Money::plainWords($x))).')';
        $date = fn ($d) => $d ? Carbon::parse($d)->format('d.m.Y') : self::BLANK;
        $notice = (int) ($l->notice_months ?? 1);
        $esc = (float) ($l->escalation_pct ?? 0);
        $escText = fmod($esc, 1.0) == 0.0 ? (string) (int) $esc : rtrim(rtrim(number_format($esc, 2), '0'), '.');
        $holdover = (int) ($c['holdover_per_day'] ?: 0);
        $offices = ($l?->offices ?? collect())->map(fn ($o) => trim(self::floorLabel($o->floor).' Office No. '.$o->unit_no))->implode(', ');
        $premises = trim(implode(', ', array_filter([$offices, $b->name !== $b->address ? $b->address : null, $b->city, $b->state])), ', ');

        return [
            'AGR_PLACE' => mb_strtoupper($c['agreement_place'] ?: 'NOIDA'),
            'AGR_DAY' => $start ? Money::ordinal($start->day) : '______',
            'AGR_MONTH' => $start ? $start->format('F') : '______________',
            'AGR_YEAR' => $start ? $start->format('Y') : '20____',
            'LESSOR_NAME' => mb_strtoupper($c['legal_name']),
            'LESSOR_NAME_TITLE' => $c['legal_name'],
            'LESSOR_ADDRESS' => trim($c['address'].($c['city_line'] ? ', '.$c['city_line'] : '')) ?: self::BLANK,
            'LESSOR_SIGNATORIES' => $c['signatories'] ?: self::BLANK,
            'TENANT_NAME' => $tenant->name,
            'TENANT_PAN' => $tenant->pan ?: self::BLANK,
            'TENANT_GSTIN' => $tenant->gstin ?: self::BLANK,
            'TENANT_ADDRESS' => $tenant->billing_address ?: self::BLANK,
            'TENANT_SIGNATORY' => $tenant->contact_person ?: self::BLANK,
            'HEAD_LEASE_DATE' => $date($b->head_lease_date),
            'OWNER_NAME' => $b->head_owner_name ?: self::BLANK,
            'AUTHORITY_DATE' => $date($b->authority_permission_date),
            'PREMISES' => $premises ?: self::BLANK,
            'RENT' => $n($rent),
            'RENT_WORDS' => $w($rent),
            'CAM_TEXT' => (float) ($l->cam_charge ?? 0) > 0 ? 'Rs. '.Money::whole($l->cam_charge).'/- per month' : 'nil',
            'DUE_DAY' => Money::ordinal((int) ($l->rent_due_day ?? 7)),
            'DEPOSIT' => $n($depAmt),
            'DEPOSIT_WORDS' => $w($depAmt),
            'DEP_MONTHS' => $depMonths ? $depMonthsText : '…',
            'DEP_MONTHS_WORDS' => $depMonths && fmod($depMonths, 1.0) == 0.0 ? strtolower(Money::plainWords((int) $depMonths)) : ($depMonths ? $depMonthsText : '…'),
            'TOKEN' => $n($token),
            'DEP_BALANCE' => $depAmt > 0 ? Money::whole(max($depAmt - $token, 0)) : self::BLANK,
            'TERM_TEXT' => $num($months, true),
            'TERM_TEXT_L' => $num($months, false),
            'PERIOD' => $start && $end ? $date($start).' to '.$date($end) : self::BLANK,
            'LOCKIN_TEXT' => $num((int) ($l->lock_in_months ?? $months), true),
            'LOCKIN_TEXT_L' => $num((int) ($l->lock_in_months ?? $months), false),
            'NOTICE_TEXT' => $num($notice, false).($notice === 1 ? ' month’s' : ' months’'),
            'ESC' => $escText,
            'ESC_WORDS' => $esc > 0 && fmod($esc, 1.0) == 0.0 ? strtolower(Money::plainWords((int) $esc)) : $escText,
            'ELEC_RATE' => rtrim(rtrim(number_format((float) $b->electricity_rate, 2, '.', ''), '0'), '.'),
            'MIN_ELEC' => $n((float) ($l->min_electricity_charge ?? 0)),
            'POSSESSION' => $date($start),
            'HOLDOVER' => $holdover > 0 ? 'Rs. '.Money::whole($holdover).'/- (Rupees '.Money::plainWords($holdover).' only)' : 'Rs. '.self::BLANK.'/-',
        ];
    }

    /** Path of a filled .docx in a temp file. */
    public function make(Tenant $tenant): string
    {
        $previous = Settings::isOutputEscapingEnabled();
        Settings::setOutputEscapingEnabled(true);
        try {
            $tpl = new TemplateProcessor(self::templatePath());
            foreach ($this->values($tenant) as $k => $v) {
                $tpl->setValue($k, $v);
            }
            $this->fillInventory($tpl, $tenant);

            return $tpl->save();
        } finally {
            Settings::setOutputEscapingEnabled($previous);
        }
    }

    public function filename(Tenant $tenant): string
    {
        return 'Rent Agreement - '.preg_replace('/[^A-Za-z0-9 ._-]/', '', $tenant->name).'.docx';
    }

    /** "0" / "G" → "Ground Floor", "2" → "2nd Floor", "Mezzanine" → "Mezzanine Floor". */
    public static function floorLabel($floor): string
    {
        $f = trim((string) $floor);
        if ($f === '' ) {
            return '';
        }
        if (in_array(strtolower($f), ['0', 'g', 'gf', 'ground', 'ground floor'], true)) {
            return 'Ground Floor';
        }
        if (ctype_digit($f)) {
            return Money::ordinal((int) $f).' Floor';
        }

        return stripos($f, 'floor') !== false ? $f : $f.' Floor';
    }
}
