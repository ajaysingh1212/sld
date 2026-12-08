<?php

namespace App\Models;

use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property array<string, list<string>> $permissions */
class Role extends Model
{
    /** @use HasFactory<RoleFactory> */
    use HasFactory;

    protected $guarded = [];

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return BelongsToMany<Permission, $this> */
    public function permissionSets(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'permission_role')->withTimestamps();
    }

    /** @return array<string, list<string>> */
    public function effectivePermissions(): array
    {
        $permissions = $this->permissions;
        foreach ($this->permissionSets as $permissionSet) {
            foreach ($permissionSet->permissions as $module => $actions) {
                $permissions[$module] = array_values(array_unique(array_merge($permissions[$module] ?? [], $actions)));
            }
        }

        return $permissions;
    }

    public function isProtected(): bool
    {
        return in_array($this->system_key, ['super-admin', 'admin'], true);
    }

    protected function casts(): array
    {
        return ['permissions' => 'array'];
    }
}
