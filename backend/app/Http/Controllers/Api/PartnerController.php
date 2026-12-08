<?php

namespace App\Http\Controllers\Api;

use App\Models\Partner;
use App\Services\LedgerService;
use Illuminate\Http\Request;

/** Partner profiles: details, shares in buildings, and the partner's ledger. */
class PartnerController extends ApiController
{
    public function __construct(private LedgerService $ledger) {}

    public function index(Request $request)
    {
        $ids = $this->buildingIds($request);

        return Partner::with(['buildings' => fn ($q) => $q->whereIn('buildings.id', $ids)->select('buildings.id', 'buildings.name')])
            ->orderBy('name')
            ->when($request->search, fn ($q, $s) => $q->where('name', 'like', "%{$s}%"))
            ->get()
            ->map(fn (Partner $p) => array_merge($p->toArray(), $this->ledger->partnerTotals($p->id)));
    }

    public function show(Request $request, Partner $partner)
    {
        $ids = $this->buildingIds($request);
        $only = $request->integer('building_id') ?: null;
        $buildings = $partner->buildings()->whereIn('buildings.id', $ids)->get(['buildings.id', 'buildings.name', 'buildings.code']);

        return array_merge($partner->toArray(), [
            'buildings' => $buildings->map(fn ($b) => [
                'id' => $b->id, 'name' => $b->name, 'code' => $b->code,
                'share_pct' => (float) $b->pivot->share_pct,
            ] + $this->ledger->partnerTotals($partner->id, $b->id))->values(),
            'totals' => $this->ledger->partnerTotals($partner->id),
            'ledger' => $this->ledger->partnerLedger($partner, $ids, $only),
        ]);
    }

    public function store(Request $request)
    {
        return response()->json(Partner::create($this->validated($request)), 201);
    }

    public function update(Request $request, Partner $partner)
    {
        $partner->update($this->validated($request));

        return $partner;
    }

    public function destroy(Partner $partner)
    {
        abort_if($partner->buildings()->exists(), 422, 'Remove this partner from their buildings first.');
        abort_if($partner->entries()->exists(), 422, 'This partner has ledger entries. Delete those first, or keep the profile.');
        abort_if(\App\Models\Payment::where('partner_id', $partner->id)->exists() || \App\Models\ExpensePayment::where('partner_id', $partner->id)->exists() || \App\Models\ElectricityPayment::where('partner_id', $partner->id)->exists(),
            422, 'Rent or expenses are recorded against this partner. Keep the profile for the records.');
        $partner->delete();

        return response()->noContent();
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            'pan' => 'nullable|string|max:20',
            'address' => 'nullable|string|max:500',
            'bank_name' => 'nullable|string|max:100',
            'bank_account' => 'nullable|string|max:40',
            'ifsc' => 'nullable|string|max:20',
            'notes' => 'nullable|string|max:1000',
        ]);
    }
}
