<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'role', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'is_active' => 'boolean'];
    }

    protected function serializeDate(\DateTimeInterface $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }

    public function buildings(): BelongsToMany
    {
        return $this->belongsToMany(Building::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /** Managers see only their assigned buildings; everyone else sees all. */
    public function buildingIds(): array
    {
        if ($this->role === 'manager') {
            return array_map('intval', $this->buildings()->pluck('buildings.id')->all());
        }

        return array_map('intval', Building::pluck('id')->all());
    }

    public function canAccessBuilding(int $buildingId): bool
    {
        return in_array((int) $buildingId, $this->buildingIds(), true);
    }

    public function canSeeSensitive(): bool
    {
        return $this->hasRole('admin', 'accountant');
    }
}
