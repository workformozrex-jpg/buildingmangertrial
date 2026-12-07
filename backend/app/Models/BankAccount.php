<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A company bank account of a building. Rent can go into it and expenses can be paid from it. */
class BankAccount extends BaseModel
{
    protected $fillable = ['building_id', 'name', 'bank_name', 'account_no', 'ifsc', 'opening_balance', 'opening_date', 'is_default'];

    protected $casts = ['opening_balance' => 'decimal:2', 'opening_date' => 'date', 'is_default' => 'boolean'];

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }
}
