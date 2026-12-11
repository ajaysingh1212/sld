<?php

namespace App\Http\Controllers;

use App\Concerns\ProfileValidationRules;
use App\DataTable;
use App\Models\Activation;
use App\Models\Activity;
use App\Models\BusinessRecord;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserGroup;
use App\ModuleCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AccessController extends Controller
{
    use ProfileValidationRules;

    public function index(Request $request, string $module): View
    {
        $this->authorizeModule($request, $module, 'view');
        $sortColumns = match ($module) {
            'users' => ['name', 'email', 'created_at'],
            'groups' => ['name', 'members_count', 'created_at'],
            'permissions' => ['name', 'roles_count', 'created_at'],
            'activity' => ['created_at', 'actor_name', 'action', 'description'],
            default => ['name', 'users_count', 'created_at'],
        };
        $filters = DataTable::filters($request, $sortColumns, $module === 'activity' ? 'created_at' : 'name', $module === 'activity' ? 'desc' : 'asc');
        $query = match ($module) {
            'roles' => Role::query()->withCount('users'),
            'permissions' => Permission::query()->with('roles')->withCount('roles'),
            'groups' => UserGroup::query()->withCount('members'),
            'activity' => Activity::query()->with('actor')->when(! $request->user()->isAdministrator(), fn ($query) => $query->where('actor_id', $request->user()->id)),
            default => User::query()->with('role'),
        };
        if ($filters['search'] !== '') {
            $searchColumns = match ($module) {
                'activity' => ['description', 'action', 'actor_name'],
                'users' => ['name', 'email'],
                'permissions' => ['name', 'description'],
                default => ['name'],
            };
            $query->where(function ($query) use ($searchColumns, $filters): void {
                foreach ($searchColumns as $column) {
                    $query->orWhere($column, 'like', '%'.$filters['search'].'%');
                }
            });
        }

        return view('access.index', [
            'title' => ModuleCatalog::label($module), 'module' => $module, 'filters' => $filters,
            'entries' => $query->orderBy($filters['sort'], $filters['direction'])->orderBy('id')->paginate($filters['per_page'])->withQueryString(),
        ]);
    }

    public function show(Request $request, string $module, int $entry): View
    {
        $this->authorizeModule($request, $module, 'view');
        abort_if($module === 'activity', 404);
        $model = $this->newModel($module)->newQuery()->findOrFail($entry);
        if ($model instanceof User) {
            $model->load(['role', 'groups']);
        }
        if ($model instanceof UserGroup) {
            $model->load('members');
        }
        if ($model instanceof Permission) {
            $model->load('roles');
        }

        return view('access.show', ['title' => $model->getAttribute('name'), 'module' => $module, 'entry' => $model]);
    }

    public function create(Request $request, string $module): View
    {
        $this->authorizeModule($request, $module, 'create');
        abort_if($module === 'activity', 404);

        return $this->form($module, $this->newModel($module));
    }

    public function edit(Request $request, string $module, int $entry): View
    {
        $this->authorizeModule($request, $module, 'edit');
        abort_if($module === 'activity', 404);

        return $this->form($module, $this->newModel($module)->newQuery()->findOrFail($entry));
    }

    public function store(Request $request, string $module): RedirectResponse
    {
        $this->authorizeModule($request, $module, 'create');
        abort_if($module === 'activity', 404);

        return $this->save($request, $module, $this->newModel($module));
    }

    public function update(Request $request, string $module, int $entry): RedirectResponse
    {
        $this->authorizeModule($request, $module, 'edit');
        abort_if($module === 'activity', 404);

        return $this->save($request, $module, $this->newModel($module)->newQuery()->findOrFail($entry));
    }

    public function destroy(Request $request, string $module, int $entry): RedirectResponse
    {
        $this->authorizeModule($request, $module, 'delete');
        abort_if($module === 'activity', 404);
        DB::transaction(function () use ($request, $module, $entry): void {
            $model = $this->newModel($module)->newQuery()->lockForUpdate()->findOrFail($entry);
            if ($model instanceof Role && ($model->isProtected() || User::query()->where('role_id', $model->id)->exists() || Activation::query()->where('role_id', $model->id)->exists())) {
                throw ValidationException::withMessages(['record' => 'Administrator roles, assigned roles and roles with activation history cannot be deleted.']);
            }
            if ($model instanceof User && $model->id === $request->user()->id) {
                throw ValidationException::withMessages(['record' => 'Use profile settings to delete your own account.']);
            }
            if ($model instanceof User && BusinessRecord::withTrashed()->where(fn ($query) => $query->where('created_by', $model->id)->orWhere('updated_by', $model->id))->exists()) {
                throw ValidationException::withMessages(['record' => 'This user has business history. Keep the user to preserve ownership.']);
            }
            if ($model instanceof UserGroup && BusinessRecord::withTrashed()->where('user_group_id', $model->id)->exists()) {
                throw ValidationException::withMessages(['record' => 'This group has shared records. Remove members instead of deleting its history.']);
            }
            $before = $this->snapshot($model);
            $model->delete();
            Activity::record($request->user(), 'Deleted', $model, $before);
        });

        return back()->with('success', 'Deleted successfully. Access changes apply on the next request.');
    }

    private function authorizeModule(Request $request, string $module, string $action): void
    {
        abort_unless(ModuleCatalog::isAccess($module), 404);
        abort_unless($request->user()->hasModulePermission($module, $action), 403);
    }

    private function newModel(string $module): Model
    {
        return match ($module) {
            'roles' => new Role,
            'permissions' => new Permission,
            'groups' => new UserGroup,
            'users' => new User,
            default => abort(404),
        };
    }

    private function form(string $module, Model $entry): View
    {
        return view($module === 'permissions' ? 'access.permission-form' : 'access.form', [
            'title' => ($entry->exists ? 'Edit ' : 'Create ').match ($module) {
                'roles' => 'role', 'users' => 'user', 'groups' => 'user group', default => 'permission set'
            },
            'module' => $module, 'entry' => $entry,
            'roles' => Role::query()->orderBy('name')->get(),
            'permissionSets' => Permission::query()->orderBy('name')->get(),
            'users' => User::query()->orderBy('name')->get(),
        ]);
    }

    private function save(Request $request, string $module, Model $entry): RedirectResponse
    {
        $rules = ['name' => ['required', 'string', 'max:100']];
        if ($entry instanceof Role) {
            $rules['name'][] = Rule::unique('roles')->ignore($entry->id);
            $rules['permission_set_ids'] = ['nullable', 'array'];
            $rules['permission_set_ids.*'] = ['integer', 'distinct', Rule::exists('permissions', 'id')];
        }
        if ($entry instanceof Permission) {
            $rules['name'][] = Rule::unique('permissions')->ignore($entry->id);
            $rules['description'] = ['nullable', 'string', 'max:1000'];
            $rules['role_ids'] = ['nullable', 'array'];
            $rules['role_ids.*'] = ['integer', 'distinct', Rule::exists('roles', 'id')];
        }
        if ($entry instanceof UserGroup) {
            $rules['name'][] = Rule::unique('user_groups')->ignore($entry->id);
            $rules['members'] = ['nullable', 'array'];
            $rules['members.*'] = ['integer', 'distinct', Rule::exists('users', 'id')];
        }
        if ($entry instanceof User) {
            $rules += [
                'email' => $this->emailRules($entry->id),
                'password' => [$entry->exists ? 'nullable' : 'required', 'string', Password::min(8)],
                'role_id' => ['required', 'integer', Rule::exists('roles', 'id')],
                'override_modules' => ['nullable', 'array'],
                'override_modules.*' => [Rule::in(array_keys(ModuleCatalog::all()))],
            ];
        }
        $rules['permissions'] = ['nullable', 'array:'.implode(',', array_keys(ModuleCatalog::all()))];
        foreach (array_keys(ModuleCatalog::all()) as $key) {
            $rules['permissions.'.$key] = ['nullable', 'array'];
            $rules['permissions.'.$key.'.*'] = [Rule::in(ModuleCatalog::assignableActions($key))];
        }
        if ($entry instanceof User) {
            $request->merge(['email' => Str::lower($request->string('email')->toString())]);
        }
        $data = $request->validate($rules);
        DB::transaction(function () use ($request, $entry, $data): void {
            if ($entry->exists) {
                $entry->refresh();
            }
            $before = $entry->exists ? $this->snapshot($entry) : null;
            $entry->setAttribute('name', $data['name']);
            if ($entry instanceof Role || $entry instanceof Permission) {
                $entry->permissions = $data['permissions'] ?? [];
            }
            if ($entry instanceof Permission) {
                $entry->description = $data['description'] ?? null;
            }
            if ($entry instanceof User) {
                $role = Role::query()->findOrFail((int) $data['role_id']);
                if ($entry->isSuperAdmin() && $role->system_key !== 'super-admin') {
                    $superAdmins = User::query()->whereHas('role', fn ($query) => $query->where('system_key', 'super-admin'))->lockForUpdate()->get();
                    if ($superAdmins->count() <= 1) {
                        throw ValidationException::withMessages(['role_id' => 'Create another super admin before changing the last super admin role.']);
                    }
                }
                $entry->email = $data['email'];
                if (! empty($data['password'])) {
                    $entry->password = $data['password'];
                }
                $entry->role_id = $role->id;
                $overrides = [];
                foreach ($data['override_modules'] ?? [] as $key) {
                    $overrides[$key] = $data['permissions'][$key] ?? [];
                }
                $entry->permission_overrides = $overrides;
            }
            $isNew = ! $entry->exists;
            $entry->save();
            if ($entry instanceof UserGroup) {
                $entry->members()->sync($data['members'] ?? []);
            }
            if ($entry instanceof Role) {
                $entry->permissionSets()->sync($data['permission_set_ids'] ?? []);
            }
            if ($entry instanceof Permission) {
                $entry->roles()->sync($data['role_ids'] ?? []);
            }
            Activity::record($request->user(), $isNew ? 'Created' : 'Updated', $entry, $before, $this->snapshot($entry));
        }, 3);

        return redirect()->route('access.index', $module)->with('success', 'Saved successfully. Access changes apply on the next request.');
    }

    /** @return array<string, mixed> */
    private function snapshot(Model $entry): array
    {
        $data = $entry->toArray();
        if ($entry instanceof UserGroup) {
            $data['members'] = $entry->members()->pluck('users.id')->all();
        }
        if ($entry instanceof Permission) {
            $data['role_ids'] = $entry->roles()->orderBy('roles.id')->pluck('roles.id')->all();
        }
        if ($entry instanceof Role) {
            $data['permission_set_ids'] = $entry->permissionSets()->orderBy('permissions.id')->pluck('permissions.id')->all();
        }

        return $data;
    }
}
