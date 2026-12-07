<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Profit of a building for a period, split between its partners by share. */
class ProfitRun extends BaseModel
{
    protected $fillable = ['building_id', 'period_from', 'period_to', 'income', 'expenses', 'profit', 'notes', 'created_by'];

    protected $casts = ['period_from' => 'date', 'period_to' => 'date', 'income' => 'decimal:2', 'expenses' => 'decimal:2', 'profit' => 'decimal:2'];

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(PartnerEntry::class);
    }
}
