<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Building extends BaseModel
{
    protected $fillable = [
        'lessor_id', 'name', 'code', 'address', 'city', 'state', 'pincode', 'total_floors', 'total_area',
        'owner_name', 'head_owner_name', 'head_lease_date', 'authority_permission_date', 'gstin', 'bank_details', 'invoice_day', 'auto_send_invoices',
        'electricity_rate', 'electricity_gst_rate', 'bill_electricity_with_rent', 'status',
    ];

    protected $casts = [
        'auto_send_invoices' => 'boolean',
        'bill_electricity_with_rent' => 'boolean',
        'total_area' => 'decimal:2',
        'electricity_rate' => 'decimal:2',
        'electricity_gst_rate' => 'decimal:2',
        'head_lease_date' => 'date',
        'authority_permission_date' => 'date',
    ];

    public function offices(): HasMany
    {
        return $this->hasMany(Office::class);
    }

    /** The company (of ours) that owns this building and issues its invoices. */
    public function lessor(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Lessor::class);
    }

    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function managers(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function contacts(): BelongsToMany
    {
        return $this->belongsToMany(Contact::class);
    }

    public function partners(): BelongsToMany
    {
        return $this->belongsToMany(Partner::class)->withPivot('id', 'share_pct')->withTimestamps()->orderByDesc('building_partner.share_pct');
    }

    public function bankAccounts(): HasMany
    {
        return $this->hasMany(BankAccount::class)->orderByDesc('is_default')->orderBy('name');
    }

    /** Office counts, rent roll and dues for the building summary cards. */
    public function summary(): array
    {
        $counts = $this->offices()->selectRaw('status, COUNT(*) c, SUM(carpet_area) a')->groupBy('status')->get()->keyBy('status');
        $total = (int) $counts->sum('c');
        $occupied = (int) (($counts['occupied']->c ?? 0) + ($counts['notice']->c ?? 0));

        $rentRoll = Lease::where('status', 'active')
            ->whereHas('tenant', fn ($q) => $q->where('building_id', $this->id))
            ->sum('monthly_rent');

        return [
            'total_offices' => $total,
            'available' => (int) ($counts['available']->c ?? 0),
            'occupied' => $occupied,
            'in_process' => (int) ($counts['in_process']->c ?? 0),
            'maintenance' => (int) ($counts['maintenance']->c ?? 0),
            'occupancy_pct' => $total ? round($occupied * 100 / $total, 1) : 0,
            'vacant_area' => (float) ($counts['available']->a ?? 0),
            'rent_roll' => (float) $rentRoll,
            'outstanding' => (float) $this->invoices()->whereNotIn('status', ['paid', 'cancelled', 'draft'])->sum('balance'),
            'maintenance_month' => (float) $this->expenses()->approved()->whereBetween('expense_date', [now()->startOfMonth(), now()->endOfMonth()])->sum('amount'),
            'maintenance_year' => (float) $this->expenses()->approved()->whereYear('expense_date', now()->year)->sum('amount'),
        ];
    }
}
