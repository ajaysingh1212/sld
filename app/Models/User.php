<?php

namespace App\Models;

use App\Concerns\HasTeams;
use App\ModuleCatalog;
use App\PanelPreferences;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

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
 * @property array<string,mixed>|null $company_profile
 * @property array{font_size?: int, font_family?: string}|null $panel_settings
 * @property array<string, list<string>>|null $permission_overrides
 * @property-read Role|null $role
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

    protected static function booted(): void
    {
        static::deleting(function (User $user): void {
            $user->ensureCanBeDeleted();
        });
    }

    public function ensureCanBeDeleted(): void
    {
        if ($this->isSuperAdmin() && static::query()->whereHas('role', fn ($query) => $query->where('system_key', 'super-admin'))->count() <= 1) {
            throw ValidationException::withMessages(['password' => 'The last super admin account cannot be deleted.']);
        }
        if (Activation::query()->where(fn ($query) => $query->where('created_by', $this->id)->orWhere('updated_by', $this->id)->orWhere('reviewed_by', $this->id))->exists()
            || BusinessRecord::withTrashed()->where(fn ($query) => $query->where('created_by', $this->id)->orWhere('updated_by', $this->id))->exists()) {
            throw ValidationException::withMessages(['password' => 'This account has business history and cannot be deleted.']);
        }
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'permission_overrides' => 'array',
            'panel_settings' => 'array',
            'company_profile' => 'array',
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

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsToMany<UserGroup, $this> */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(UserGroup::class, 'user_group_members');
    }

    /** @return array{font_size: int, font_family: string} */
    public function panelPreferences(): array
    {
        $settings = $this->panel_settings ?? [];

        return [
            'font_size' => in_array($settings['font_size'] ?? null, PanelPreferences::SIZES, true) ? $settings['font_size'] : 16,
            'font_family' => isset(PanelPreferences::FONTS[$settings['font_family'] ?? '']) ? $settings['font_family'] : 'instrument',
        ];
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
        if (! isset(ModuleCatalog::all()[$module]) || ! in_array($action, ['view', 'create', 'edit', 'delete'], true)) {
            return false;
        }
        if ($this->isAdministrator()) {
            return true;
        }
        if (in_array($module, ['roles', 'permissions', 'users', 'groups'], true)) {
            return false;
        }
        $overrides = $this->permission_overrides ?? [];
        $actions = array_key_exists($module, $overrides) ? $overrides[$module] : ($this->role?->effectivePermissions()[$module] ?? []);

        return in_array($action, $actions, true);
    }

    public function canRequestActivation(): bool
    {
        return $this->isAdministrator() || Party::query()->where('user_id', $this->id)->whereHas('record')->exists();
    }

    public function canAccessModule(string $module): bool
    {
        if ($module === 'activation' && $this->canRequestActivation()) {
            return true;
        }
        foreach (['view', 'create', 'edit', 'delete'] as $action) {
            if ($this->hasModulePermission($module, $action)) {
                return true;
            }
        }

        return false;
    }
}
