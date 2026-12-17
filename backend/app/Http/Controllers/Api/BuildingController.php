<?php

namespace App\Http\Controllers\Api;

use App\Models\Building;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BuildingController extends ApiController
{
    public function index(Request $request)
    {
        return Building::with('lessor:id,name')->whereIn('id', $this->buildingIds($request))
            ->orderBy('name')
            ->get()
            ->map(fn (Building $b) => array_merge($b->toArray(), ['summary' => $b->summary()]));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['lessor_id'] ??= \App\Models\Lessor::default()->id;
        $building = Building::create($data);

        return response()->json($building, 201);
    }

    public function show(Request $request, Building $building)
    {
        $this->ensureBuilding($request, $building->id);

        return array_merge(
            $building->load('managers:id,name,email', 'lessor:id,name')->toArray(),
            ['summary' => $building->summary()]
        );
    }

    public function documents(Request $request, Building $building)
    {
        $this->ensureBuilding($request, $building->id);

        return \App\Models\Document::where('documentable_type', 'building')->where('documentable_id', $building->id)->latest()->get();
    }

    public function update(Request $request, Building $building)
    {
        $building->update($this->validated($request, $building));

        return $building;
    }

    public function destroy(Building $building)
    {
        abort_if($building->tenants()->where('status', '!=', 'vacated')->exists(), 422, 'Building has active tenants. Mark it inactive instead.');
        $building->delete();

        return response()->noContent();
    }

    private function validated(Request $request, ?Building $building = null): array
    {
        return $request->validate([
            'lessor_id' => 'nullable|integer|exists:lessors,id',
            'name' => 'required|string|max:255',
            'code' => ['required', 'alpha_num', 'max:10', Rule::unique('buildings')->ignore($building?->id)],
            'address' => 'required|string|max:500',
            'city' => 'required|string|max:100',
            'state' => 'required|string|max:100',
            'pincode' => 'nullable|string|max:10',
            'total_floors' => 'required|integer|min:1|max:200',
            'total_area' => 'nullable|numeric|min:0',
            'owner_name' => 'required|string|max:255',
            'head_owner_name' => 'nullable|string|max:255',
            'head_lease_date' => 'nullable|date',
            'authority_permission_date' => 'nullable|date',
            'gstin' => 'nullable|string|max:20',
            'bank_details' => 'nullable|string|max:2000',
            'invoice_day' => 'required|integer|min:1|max:28',
            'auto_send_invoices' => 'boolean',
            'electricity_rate' => 'required|numeric|min:0',
            'electricity_gst_rate' => 'nullable|numeric|min:0|max:28',
            'bill_electricity_with_rent' => 'boolean',
            'status' => 'required|in:active,inactive',
        ]);
    }
}
