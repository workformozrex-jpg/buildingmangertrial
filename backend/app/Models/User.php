<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Roles
 *  admin       everything, including user logins
 *  manager     sub-admin: runs the buildings assigned to them (offices, tenants, money)
 *  accountant  invoices, payments, deposits, expenses for all buildings
 *  ca          chartered accountant: read-only view of all accounts + report downloads
 *  tenant      only their own portal (invoices, payments, deposit, documents)
 */
class User extends Authenticatable
{
    use HasApiTokens, Notifiable;

    public const ROLES = ['admin', 'manager', 'accountant', 'ca', 'tenant'];

    /** Roles that work inside the office app (everyone except tenants). */
    public const STAFF = ['admin', 'manager', 'accountant', 'ca'];

    protected $fillable = ['name', 'email', 'password', 'role', 'tenant_id', 'company_id', 'is_active', 'must_change_password', 'last_login_at'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    protected function serializeDate(\DateTimeInterface $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }

    public function buildings(): BelongsToMany
    {
        return $this->belongsToMany(Building::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** Tenant records a tenant login may see: its own, or every premises of its company. */
    public function portalTenantIds(): array
    {
        if ($this->company_id) {
            return array_map('intval', Tenant::where('company_id', $this->company_id)->pluck('id')->all());
        }

        return $this->tenant_id ? [(int) $this->tenant_id] : [];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isTenant(): bool
    {
        return $this->role === 'tenant';
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /** Managers see only their assigned buildings; tenants see none (they use the portal); other staff see all. */
    public function buildingIds(): array
    {
        if ($this->role === 'tenant') {
            return [];
        }
        if ($this->role === 'manager') {
            return array_map('intval', $this->buildings()->pluck('buildings.id')->all());
        }

        return array_map('intval', Building::pluck('id')->all());
    }

    public function canAccessBuilding(int $buildingId): bool
    {
        return in_array((int) $buildingId, $this->buildingIds(), true);
    }

    /** Salaries and bank details. */
    public function canSeeSensitive(): bool
    {
        return $this->hasRole('admin', 'accountant', 'ca');
    }
}
