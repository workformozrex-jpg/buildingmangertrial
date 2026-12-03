<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A vendor (carpenter, electrician, plumber …) or an employee. */
class Contact extends BaseModel
{
    public const VENDOR_CATEGORIES = [
        'Carpenter', 'Electrician', 'Plumber', 'Painter', 'AC / HVAC technician', 'Lift maintenance',
        'Housekeeping agency', 'Security agency', 'Pest control', 'Civil contractor', 'DG / generator service',
        'Fire safety', 'IT / networking', 'Other',
    ];

    public const EMPLOYEE_ROLES = [
        'Building manager', 'Supervisor', 'Security guard', 'Housekeeping staff', 'Electrician', 'Plumber',
        'Lift operator', 'Receptionist', 'Accountant', 'Driver', 'Other',
    ];

    protected $fillable = [
        'type', 'name', 'category', 'contact_person', 'phone', 'alt_phone', 'email', 'address', 'gstin', 'pan',
        'bank_details', 'rate_info', 'amc_start', 'amc_end', 'amc_amount', 'employee_code', 'joining_date',
        'leaving_date', 'shift', 'salary', 'emergency_contact', 'rating', 'notes', 'status',
    ];

    protected $casts = [
        'amc_start' => 'date',
        'amc_end' => 'date',
        'joining_date' => 'date',
        'leaving_date' => 'date',
        'amc_amount' => 'decimal:2',
        'salary' => 'decimal:2',
    ];

    public function buildings(): BelongsToMany
    {
        return $this->belongsToMany(Building::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'vendor_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'documentable_id')->where('documentable_type', 'contact');
    }
}
