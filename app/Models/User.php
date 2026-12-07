<?php

namespace App\Models;

use App\Concerns\HasTeams;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property int|null $current_team_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Team|null $currentTeam
 * @property-read Collection<int, Team> $ownedTeams
 * @property-read Collection<int, Membership> $teamMemberships
 * @property-read Collection<int, Team> $teams
 */
#[Fillable(['name', 'email', 'password', 'current_team_id'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasTeams, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'permission_overrides' => 'array',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Role, $this> */
    public function role(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsToMany<UserGroup, $this> */
    public function groups(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(UserGroup::class, 'user_group_members');
    }

    public function isSuperAdmin(): bool
    {
        return $this->role?->system_key === 'super-admin';
    }

    public function isAdministrator(): bool
    {
        return in_array($this->role?->system_key, ['admin', 'super-admin'], true);
    }

    public function hasModulePermission(string $module, string $action): bool
    {
        if (! isset(\App\ModuleCatalog::all()[$module]) || ! in_array($action, ['view', 'create', 'edit', 'delete'], true)) {
            return false;
        }
        if (in_array($module, ['roles', 'permissions', 'users', 'groups'], true)) {
            return $this->isSuperAdmin();
        }
        if ($this->isAdministrator()) {
            return true;
        }
        $overrides = $this->permission_overrides ?? [];
        $actions = array_key_exists($module, $overrides) ? $overrides[$module] : ($this->role?->permissions[$module] ?? []);

        return in_array($action, $actions, true);
    }

    public function canAccessModule(string $module): bool
    {
        foreach (['view', 'create', 'edit', 'delete'] as $action) {
            if ($this->hasModulePermission($module, $action)) {
                return true;
            }
        }

        return false;
    }
}
