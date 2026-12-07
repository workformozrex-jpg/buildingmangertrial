<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A partner (co-owner) who holds a share in one or more buildings. */
class Partner extends BaseModel
{
    protected $fillable = ['name', 'phone', 'email', 'pan', 'address', 'bank_name', 'bank_account', 'ifsc', 'notes'];

    public function buildings(): BelongsToMany
    {
        return $this->belongsToMany(Building::class)->withPivot('id', 'share_pct')->withTimestamps();
    }

    public function entries(): HasMany
    {
        return $this->hasMany(PartnerEntry::class);
    }
}
