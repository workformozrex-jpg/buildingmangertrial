<?php

namespace App\Http\Controllers\Api;

use App\Models\Building;
use App\Models\Office;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OfficeController extends ApiController
{
    public function index(Request $request, Building $building)
    {
        $this->ensureBuilding($request, $building->id);

        $offices = $building->offices()
            ->with(['leases' => fn ($q) => $q->whereIn('status', ['active', 'draft'])->with('tenant:id,name'), 'photos'])
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->floor, fn ($q, $f) => $q->where('floor', $f))
            ->orderByRaw('CAST(floor AS SIGNED), floor, unit_no')
            ->get();

        return $offices->map(function (Office $o) {
            $lease = $o->leases->first();
            $row = $o->toArray();
            unset($row['leases']);
            $row['current_tenant'] = $lease?->tenant ? ['id' => $lease->tenant->id, 'name' => $lease->tenant->name] : null;

            return $row;
        });
    }

    public function store(Request $request, Building $building)
    {
        $this->ensureBuilding($request, $building->id);
        $office = $building->offices()->create($this->validated($request, $building->id));

        return response()->json($office, 201);
    }

    public function update(Request $request, Office $office)
    {
        $this->ensureBuilding($request, $office->building_id);
        $data = $this->validated($request, $office->building_id, $office);
        $status = $data['status'] ?? null;
        unset($data['status']);
        $office->update($data);
        if ($status) {
            $office->changeStatus($status, $request->user()->id);
        }

        return $office->fresh();
    }

    public function destroy(Request $request, Office $office)
    {
        $this->ensureBuilding($request, $office->building_id);
        abort_if($office->leases()->where('status', 'active')->exists(), 422, 'Office has an active lease.');
        foreach ($office->photos as $photo) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($photo->path);
        }
        $office->delete();

        return response()->noContent();
    }

    public function history(Request $request, Office $office)
    {
        $this->ensureBuilding($request, $office->building_id);

        return $office->statusHistory()->with('user:id,name')->get();
    }

    private function validated(Request $request, int $buildingId, ?Office $office = null): array
    {
        $data = $request->validate([
            'unit_no' => ['required', 'string', 'max:50', Rule::unique('offices')->where('building_id', $buildingId)->ignore($office?->id)],
            'floor' => 'required|string|max:20',
            'carpet_area' => 'required|numeric|min:1',
            'super_area' => 'nullable|numeric|min:0',
            'seats' => 'nullable|integer|min:1|max:5000',
            'space_type' => ['nullable', Rule::in(Office::SPACE_TYPES)],
            'description' => 'nullable|string|max:2000',
            'show_on_website' => 'boolean',
            'asking_rent' => 'required|numeric|min:0',
            'cam_charge' => 'nullable|numeric|min:0',
            'furnishing' => 'nullable|in:bare_shell,warm_shell,furnished',
            'parking_slots' => 'nullable|integer|min:0',
            'meter_no' => 'nullable|string|max:50',
            'amenities' => 'nullable|string|max:500',
            'status' => ['nullable', Rule::in(Office::STATUSES)],
            'notes' => 'nullable|string|max:2000',
        ]);
        if (empty($data['space_type'])) {
            unset($data['space_type']);
        }

        return $data;
    }
}
