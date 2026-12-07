<?php

namespace App\Http\Controllers\Api;

use App\Models\Office;
use App\Models\OfficePhoto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Upload, order and delete office photos (admin + manager). The first photo is the cover on the website. */
class OfficePhotoController extends ApiController
{
    private const MAX_PHOTOS = 20;

    public function index(Request $request, Office $office)
    {
        $this->ensureBuilding($request, $office->building_id);

        return $office->photos()->get();
    }

    public function store(Request $request, Office $office)
    {
        $this->ensureBuilding($request, $office->building_id);
        $request->validate([
            'photos' => 'required|array|min:1|max:10',
            'photos.*' => 'image|mimes:jpg,jpeg,png,webp|max:8192',
            'caption' => 'nullable|string|max:255',
        ]);
        abort_if($office->photos()->count() + count($request->file('photos')) > self::MAX_PHOTOS, 422, 'An office can have at most ' . self::MAX_PHOTOS . ' photos.');

        $next = (int) $office->photos()->max('sort_order') + ($office->photos()->exists() ? 1 : 0);
        foreach ($request->file('photos') as $file) {
            $office->photos()->create([
                'path' => $file->store("office-photos/{$office->id}", 'public'),
                'caption' => $request->input('caption'),
                'sort_order' => $next++,
                'uploaded_by' => $request->user()->id,
            ]);
        }

        return response()->json($office->photos()->get(), 201);
    }

    public function update(Request $request, OfficePhoto $photo)
    {
        $this->ensureBuilding($request, $photo->office->building_id);
        $data = $request->validate(['caption' => 'nullable|string|max:255', 'make_cover' => 'boolean']);

        if (array_key_exists('caption', $data)) {
            $photo->update(['caption' => $data['caption']]);
        }
        if ($request->boolean('make_cover')) {
            DB::transaction(function () use ($photo) {
                $order = $photo->office->photos()->where('id', '!=', $photo->id)->pluck('id');
                $photo->update(['sort_order' => 0]);
                foreach ($order as $i => $id) {
                    OfficePhoto::whereKey($id)->update(['sort_order' => $i + 1]);
                }
            });
        }

        return $photo->office->photos()->get();
    }

    public function destroy(Request $request, OfficePhoto $photo)
    {
        $this->ensureBuilding($request, $photo->office->building_id);
        Storage::disk('public')->delete($photo->path);
        $office = $photo->office;
        $photo->delete();

        return $office->photos()->get();
    }
}
