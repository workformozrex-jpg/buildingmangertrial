<?php

namespace App\Http\Controllers\Api;

use App\Models\Setting;
use App\Support\Company;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Company profile: printed on invoices, invoice emails and rent agreements. */
class SettingsController extends ApiController
{
    public function company()
    {
        $p = Company::profile();
        $fy = Company::fy(now());
        $p['signature_url'] = $p['signature_path'] ? url('/api/settings/company/signature').'?v='.substr(md5($p['signature_path']), 0, 8) : null;
        $p['fy'] = $fy;
        $p['last_invoice_seq'] = Company::lastInvoiceSeq($fy);
        $p['next_invoice_no'] = sprintf('%s/%s/%s/%s', $p['invoice_prefix'] ?: 'Inv', $fy, now()->format('m'), str_pad((string) ($p['last_invoice_seq'] + 1), (int) ($p['invoice_seq_digits'] ?: 3), '0', STR_PAD_LEFT));

        return $p;
    }

    public function updateCompany(Request $request)
    {
        $data = $request->validate([
            'legal_name' => 'required|string|max:255',
            'address' => 'nullable|string|max:500',
            'city_line' => 'nullable|string|max:255',
            'state_name' => 'nullable|string|max:100',
            'state_code' => 'nullable|string|max:5',
            'gstin' => 'nullable|string|max:20',
            'pan' => 'nullable|string|max:20',
            'cin' => 'nullable|string|max:30',
            'udyam' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'bank_holder' => 'nullable|string|max:255',
            'bank_name' => 'nullable|string|max:255',
            'bank_account' => 'nullable|string|max:50',
            'bank_branch_ifsc' => 'nullable|string|max:255',
            'signatories' => 'nullable|string|max:255',
            'invoice_prefix' => 'nullable|string|max:20|regex:/^[A-Za-z0-9-]*$/',
            'invoice_seq_digits' => 'nullable|integer|min:1|max:6',
            'email_sender_name' => 'nullable|string|max:100',
            'email_department' => 'nullable|string|max:100',
            'holdover_per_day' => 'nullable|integer|min:0',
            'agreement_place' => 'nullable|string|max:100',
            'last_invoice_seq' => 'nullable|integer|min:0', // continue your existing numbering this financial year
        ]);
        if (array_key_exists('last_invoice_seq', $data) && $data['last_invoice_seq'] !== null) {
            Company::setLastInvoiceSeq(Company::fy(now()), (int) $data['last_invoice_seq']);
        }
        unset($data['last_invoice_seq']);
        $current = Setting::getValue('company', []) ?? [];
        Setting::put('company', array_merge($current, $data));

        return $this->company();
    }

    /** Stamp / signature image printed above "Authorised Signatory" on invoices. */
    public function uploadSignature(Request $request)
    {
        $request->validate(['file' => 'required|image|mimes:png,jpg,jpeg|max:2048']);
        $current = Setting::getValue('company', []) ?? [];
        if (! empty($current['signature_path'])) {
            Storage::disk('local')->delete($current['signature_path']);
        }
        $current['signature_path'] = $request->file('file')->store('company', 'local');
        Setting::put('company', $current);

        return $this->company();
    }

    public function deleteSignature()
    {
        $current = Setting::getValue('company', []) ?? [];
        if (! empty($current['signature_path'])) {
            Storage::disk('local')->delete($current['signature_path']);
        }
        $current['signature_path'] = null;
        Setting::put('company', $current);

        return $this->company();
    }

    public function signature()
    {
        $path = Company::profile()['signature_path'];
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path));
    }
}
