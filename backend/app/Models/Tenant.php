<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Tenant extends BaseModel
{
    protected $fillable = [
        'building_id', 'name', 'contact_person', 'email', 'phone', 'billing_address',
        'gstin', 'pan', 'is_interstate', 'status',
    ];

    protected $casts = ['is_interstate' => 'boolean'];

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function leases(): HasMany
    {
        return $this->hasMany(Lease::class);
    }

    public function lease(): HasOne
    {
        // The current lease: newest one that is active or still being signed.
        return $this->hasOne(Lease::class)->ofMany(['id' => 'max'], fn ($q) => $q->whereIn('status', ['active', 'draft']));
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function electricityBills(): HasMany
    {
        return $this->hasMany(ElectricityBill::class);
    }

    public function deposit(): HasOne
    {
        return $this->hasOne(SecurityDeposit::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'documentable_id')->where('documentable_type', 'tenant');
    }

    /** Next rent due date (from the earliest unpaid invoice, or the next month's due day). */
    public function nextRentDue(): ?array
    {
        $open = $this->invoices()->whereIn('status', ['sent', 'partly_paid', 'overdue', 'draft'])->orderBy('due_date')->first();
        if ($open) {
            return ['date' => $open->due_date->toDateString(), 'amount' => (float) $open->balance, 'invoice_id' => $open->id];
        }
        $lease = $this->lease;
        if (! $lease || $lease->status !== 'active') {
            return null;
        }
        $day = min($lease->rent_due_day, 28);
        $date = now()->day <= $day ? now()->setDay($day) : now()->addMonthNoOverflow()->setDay($day);

        return ['date' => $date->toDateString(), 'amount' => $lease->currentRent() + (float) $lease->cam_charge, 'invoice_id' => null];
    }
}
