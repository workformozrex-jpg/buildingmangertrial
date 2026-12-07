<?php

namespace App\Http\Controllers\Api;

use App\Models\Office;
use Illuminate\Http\Request;

/**
 * Public website data. No login. Only offices that are available right now (and not hidden from the website),
 * in active buildings, with the fields a visitor needs. No tenant, rent-roll or internal data is ever returned.
 */
class PublicController extends ApiController
{
    public function offices(Request $request)
    {
        $offices = $this->query()
            ->when($request->building_id, fn ($q, $v) => $q->where('building_id', $v))
            ->when($request->space_type, fn ($q, $v) => $q->where('space_type', $v))
            ->when($request->min_seats, fn ($q, $v) => $q->where('seats', '>=', (int) $v))
            ->get();

        $buildings = $offices->pluck('building')->unique('id')->values()
            ->map(fn ($b) => ['id' => $b->id, 'name' => $b->name, 'address' => $this->address($b)]);

        return [
            'offices' => $offices->map(fn (Office $o) => $this->present($o))->values(),
            'buildings' => $buildings,
            'show_rent' => config('website.show_rent'),
            'updated_at' => now()->toIso8601String(),
        ];
    }

    public function office(Office $office)
    {
        $found = $this->query()->whereKey($office->id)->first();
        abort_unless($found, 404, 'This office is no longer available.');

        return $this->present($found, true);
    }

    private function query()
    {
        return Office::with(['building:id,name,address,city,state,pincode,status', 'photos'])
            ->where('show_on_website', true)
            ->whereIn('status', config('website.statuses') ?: ['available'])
            ->whereHas('building', fn ($b) => $b->where('status', 'active'))
            ->orderBy('building_id')
            ->orderByRaw('CAST(floor AS SIGNED), floor, unit_no');
    }

    private function present(Office $o, bool $full = false): array
    {
        $row = [
            'id' => $o->id,
            'unit_no' => $o->unit_no,
            'floor' => $o->floor,
            'space_type' => $o->space_type,
            'carpet_area' => (float) $o->carpet_area,
            'super_area' => $o->super_area ? (float) $o->super_area : null,
            'seats' => $o->seats,
            'furnishing' => $o->furnishing,
            'parking_slots' => $o->parking_slots,
            'amenities' => array_values(array_filter(array_map('trim', explode(',', (string) $o->amenities)))),
            'description' => $o->description,
            'status' => $o->status,
            'building' => ['id' => $o->building->id, 'name' => $o->building->name, 'address' => $this->address($o->building)],
            'photos' => $o->photos->map(fn ($p) => ['url' => $p->url, 'caption' => $p->caption])->values(),
            'rent' => config('website.show_rent') ? (float) $o->asking_rent : null,
        ];
        if (! $full) {
            $row['photos'] = $row['photos']->take(6);
        }

        return $row;
    }

    private function address($b): string
    {
        return collect([$b->address, $b->city, $b->pincode])->filter()->implode(', ');
    }
}
