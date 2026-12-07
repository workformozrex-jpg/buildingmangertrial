<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/** A client company. Each of its premises is a tenant record in one building. */
class Company extends BaseModel
{
    protected $fillable = ['name', 'contact_person', 'email', 'phone', 'gstin', 'pan', 'notes'];

    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** Combined figures across the company's tenant records that this login may see. */
    public function totals(array $buildingIds): array
    {
        $tenants = $this->tenants()->whereIn('building_id', $buildingIds)->with(['lease', 'deposit'])->get();
        $ids = $tenants->pluck('id');
        $active = $tenants->where('status', '!=', 'vacated');

        return [
            'premises' => $tenants->count(),
            'active_premises' => $active->count(),
            'buildings' => $active->pluck('building_id')->unique()->count(),
            'monthly_rent' => (float) $active->sum(fn ($t) => $t->lease && $t->lease->status === 'active' ? $t->lease->currentRent() + (float) $t->lease->cam_charge : 0),
            'outstanding' => (float) Invoice::whereIn('tenant_id', $ids)->whereIn('status', ['sent', 'partly_paid', 'overdue'])->sum('balance'),
            'deposits_held' => (float) $tenants->sum(fn ($t) => $t->deposit && in_array($t->deposit->status, ['held', 'partly_refunded'], true) ? (float) $t->deposit->amount - (float) $t->deposit->refund_amount : 0),
        ];
    }
}
