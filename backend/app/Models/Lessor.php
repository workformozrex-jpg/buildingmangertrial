<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/** One of "our companies": owns buildings, issues their invoices and signs their rent agreements. */
class Lessor extends BaseModel
{
    protected $fillable = ['name', 'profile', 'signature_path', 'logo_path', 'invoice_counter', 'is_default'];

    protected $casts = ['profile' => 'array', 'invoice_counter' => 'array', 'is_default' => 'boolean'];

    protected $hidden = ['signature_path', 'logo_path', 'invoice_counter'];

    public function buildings(): HasMany
    {
        return $this->hasMany(Building::class);
    }

    public static function default(): self
    {
        return static::where('is_default', true)->first() ?? static::orderBy('id')->firstOrFail();
    }
}
