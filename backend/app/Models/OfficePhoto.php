<?php

namespace App\Models;

use Illuminate\Support\Facades\Storage;

/** A photo of an office, stored on the public disk so the website can show it. */
class OfficePhoto extends BaseModel
{
    protected $fillable = ['office_id', 'path', 'caption', 'sort_order', 'uploaded_by'];

    protected $hidden = ['path'];

    protected $appends = ['url'];

    public function office()
    {
        return $this->belongsTo(Office::class);
    }

    public function getUrlAttribute(): string
    {
        return Storage::disk('public')->url($this->path);
    }
}
