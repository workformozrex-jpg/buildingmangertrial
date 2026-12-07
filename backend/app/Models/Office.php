<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Office extends BaseModel
{
    public const STATUSES = ['available', 'in_process', 'occupied', 'notice', 'maintenance'];

    protected $fillable = [
        'building_id', 'unit_no', 'floor', 'carpet_area', 'super_area', 'seats', 'space_type', 'asking_rent', 'cam_charge',
        'furnishing', 'parking_slots', 'meter_no', 'amenities', 'description', 'status', 'show_on_website', 'notes',
    ];

    protected $casts = [
        'carpet_area' => 'decimal:2',
        'super_area' => 'decimal:2',
        'asking_rent' => 'decimal:2',
        'cam_charge' => 'decimal:2',
        'show_on_website' => 'boolean',
    ];

    public const SPACE_TYPES = ['private_office', 'cabin', 'coworking', 'meeting_room', 'floor'];

    protected $appends = ['rate_per_sqft'];

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function leases(): BelongsToMany
    {
        return $this->belongsToMany(Lease::class);
    }

    /** Photos in display order; the first is the cover on the website. */
    public function photos(): HasMany
    {
        return $this->hasMany(OfficePhoto::class)->orderBy('sort_order')->orderBy('id');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(OfficeStatusHistory::class)->latest('created_at');
    }

    public function getRatePerSqftAttribute(): ?float
    {
        return $this->carpet_area > 0 ? round($this->asking_rent / $this->carpet_area, 2) : null;
    }

    /** The tenant on the current active lease, if any. */
    public function currentTenant(): ?Tenant
    {
        return $this->leases()->where('status', 'active')->with('tenant')->first()?->tenant;
    }

    public function changeStatus(string $to, ?int $userId = null): void
    {
        if ($this->status === $to) {
            return;
        }
        OfficeStatusHistory::create([
            'office_id' => $this->id,
            'from_status' => $this->status,
            'to_status' => $to,
            'changed_by' => $userId,
            'created_at' => now(),
        ]);
        $this->status = $to;
        $this->save();
    }
}
