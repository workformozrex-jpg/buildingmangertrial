<?php

namespace App\Http\Controllers\Api;

use App\Models\Invoice;
use App\Models\Lessor;
use App\Support\Company;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Settings → Companies: our company profiles. Each building belongs to one; it is printed on that
 * building's invoices, emails and rent agreements, with its own invoice series and stamp.
 */
class SettingsController extends ApiController
{
    private const IMAGES = ['signature' => 'signature_path', 'logo' => 'logo_path'];

    public function index()
    {
        return Lessor::with('buildings:id,name,lessor_id')->orderByDesc('is_default')->orderBy('name')->get()->map(fn (Lessor $l) => $this->present($l));
    }

    private function present(Lessor $l): array
    {
        $l->loadMissing('buildings:id,name,lessor_id');
        $p = Company::profile($l);
        $fy = Company::fy(now());
        $seq = Company::lastInvoiceSeq($fy, $l->id);
        $img = fn ($kind, $path) => $path ? url("/api/lessors/{$l->id}/image/{$kind}").'?v='.substr(md5($path), 0, 8) : null;
        unset($p['signature_path'], $p['logo_path']);

        return $p + [
            'is_default' => $l->is_default,
            'buildings' => $l->buildings->map->only(['id', 'name'])->values(),
            'invoices_count' => Invoice::where('lessor_id', $l->id)->count(),
            'fy' => $fy,
            'last_invoice_seq' => $seq,
            'next_invoice_no' => Company::format($p, $fy, now(), $seq + 1),
            'signature_url' => $img('signature', $l->signature_path),
            'logo_url' => $img('logo', $l->logo_path),
        ];
    }

    /** The default company (older screens). */
    public function company()
    {
        return $this->present(Lessor::default());
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:120',
            'legal_name' => 'required|string|max:255',
            'address' => 'nullable|string|max:500',
            'city_line' => 'nullable|string|max:255',
            'state_name' => 'nullable|string|max:100',
            'state_code' => 'nullable|string|max:5',
            'gstin' => ['nullable', 'string', 'max:15', 'regex:/^$|^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/'],
            'pan' => ['nullable', 'string', 'max:10', 'regex:/^$|^[A-Z]{5}[0-9]{4}[A-Z]$/'],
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
            'last_invoice_seq' => 'nullable|integer|min:0', // continue the company's existing numbering this financial year
            'building_ids' => 'nullable|array',
            'building_ids.*' => 'integer|exists:buildings,id',
        ], ['gstin.regex' => 'GSTIN format looks wrong (15 characters, e.g. 09AAECI7868R1ZF).', 'pan.regex' => 'PAN format looks wrong (e.g. AAECI7868R).']);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $l = DB::transaction(function () use ($data) {
            $l = Lessor::create(['name' => $data['name'], 'profile' => $this->profileOf($data), 'is_default' => ! Lessor::exists()]);
            $this->afterSave($l, $data);

            return $l;
        });

        return response()->json($this->present($l->fresh()), 201);
    }

    public function update(Request $request, Lessor $lessor)
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($lessor, $data) {
            $lessor->update(['name' => $data['name'], 'profile' => array_merge($lessor->profile ?? [], $this->profileOf($data))]);
            $this->afterSave($lessor, $data);
        });

        return $this->present($lessor->fresh());
    }

    private function profileOf(array $data): array
    {
        $p = array_intersect_key($data, Company::DEFAULTS);
        foreach (['gstin', 'pan'] as $k) {
            if (isset($p[$k])) {
                $p[$k] = strtoupper($p[$k]);
            }
        }

        return $p;
    }

    private function afterSave(Lessor $l, array $data): void
    {
        if (array_key_exists('last_invoice_seq', $data) && $data['last_invoice_seq'] !== null) {
            Company::setLastInvoiceSeq(Company::fy(now()), (int) $data['last_invoice_seq'], $l->id);
        }
        if (isset($data['building_ids'])) {
            // Buildings ticked here move to this company (from now on; old invoices keep the company that issued them).
            \App\Models\Building::whereIn('id', $data['building_ids'])->update(['lessor_id' => $l->id]);
            \App\Models\Building::where('lessor_id', $l->id)->whereNotIn('id', $data['building_ids'])->update(['lessor_id' => Lessor::default()->id === $l->id ? null : Lessor::default()->id]);
        }
    }

    public function makeDefault(Lessor $lessor)
    {
        DB::transaction(function () use ($lessor) {
            Lessor::where('id', '!=', $lessor->id)->update(['is_default' => false]);
            $lessor->update(['is_default' => true]);
            \App\Models\Building::whereNull('lessor_id')->update(['lessor_id' => $lessor->id]);
        });

        return $this->index();
    }

    public function destroy(Lessor $lessor)
    {
        abort_if($lessor->is_default, 422, 'This is the default company. Make another company the default first.');
        abort_if($lessor->buildings()->exists(), 422, 'Move this company’s buildings to another company first.');
        abort_if(Invoice::where('lessor_id', $lessor->id)->exists(), 422, 'This company has issued invoices, so it cannot be deleted.');
        foreach (self::IMAGES as $col) {
            if ($lessor->$col) {
                Storage::disk('local')->delete($lessor->$col);
            }
        }
        $lessor->delete();

        return response()->noContent();
    }

    /** Stamp / signature (above "Authorised Signatory") or logo on this company's invoices. */
    public function uploadImage(Request $request, Lessor $lessor, string $kind)
    {
        $col = self::IMAGES[$kind] ?? abort(404);
        $request->validate(['file' => 'required|image|mimes:png,jpg,jpeg|max:2048']);
        if ($lessor->$col) {
            Storage::disk('local')->delete($lessor->$col);
        }
        $lessor->update([$col => $request->file('file')->store('company', 'local')]);

        return $this->present($lessor->fresh());
    }

    public function deleteImage(Lessor $lessor, string $kind)
    {
        $col = self::IMAGES[$kind] ?? abort(404);
        if ($lessor->$col) {
            Storage::disk('local')->delete($lessor->$col);
        }
        $lessor->update([$col => null]);

        return $this->present($lessor->fresh());
    }

    public function image(Lessor $lessor, string $kind)
    {
        $path = $lessor->{self::IMAGES[$kind] ?? abort(404)};
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path));
    }
}
