<?php

namespace App\Http\Controllers;

use App\Concerns\ProfileValidationRules;
use App\DataTable;
use App\Models\Activity;
use App\Models\BusinessRecord;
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
            'activity' => ['created_at', 'actor_name', 'action', 'description'],
            default => ['name', 'users_count', 'created_at'],
        };
        $filters = DataTable::filters($request, $sortColumns, $module === 'activity' ? 'created_at' : 'name', $module === 'activity' ? 'desc' : 'asc');
        $query = match ($module) {
            'roles', 'permissions' => Role::query()->withCount('users'),
            'groups' => UserGroup::query()->withCount('members'),
            'activity' => Activity::query()->with('actor')->when(! $request->user()->isAdministrator(), fn ($query) => $query->where('actor_id', $request->user()->id)),
            default => User::query()->with('role'),
        };
        if ($filters['search'] !== '') {
            $searchColumns = match ($module) {
                'activity' => ['description', 'action', 'actor_name'],
                'users' => ['name', 'email'],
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

        return view('access.show', ['title' => $model->getAttribute('name'), 'module' => $module, 'entry' => $model]);
    }

    public function create(Request $request, string $module): View
    {
        $this->authorizeModule($request, $module, 'create');
        abort_if(in_array($module, ['activity', 'permissions'], true), 404);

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
        abort_if(in_array($module, ['activity', 'permissions'], true), 404);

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
        abort_if(in_array($module, ['activity', 'permissions'], true), 404);
        DB::transaction(function () use ($request, $module, $entry): void {
            $model = $this->newModel($module)->newQuery()->lockForUpdate()->findOrFail($entry);
            if ($model instanceof Role && ($model->isProtected() || User::query()->where('role_id', $model->id)->exists())) {
                throw ValidationException::withMessages(['record' => 'Administrator roles and roles assigned to users cannot be deleted. Reassign users before deleting a role.']);
            }
            if ($model instanceof User && ($model->id === $request->user()->id || $model->isSuperAdmin())) {
                throw ValidationException::withMessages(['record' => 'Your own account and super admin accounts cannot be deleted here.']);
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

        return back()->with('success', 'Deleted successfully.');
    }

    private function authorizeModule(Request $request, string $module, string $action): void
    {
        abort_unless(ModuleCatalog::isAccess($module), 404);
        abort_unless($request->user()->hasModulePermission($module, $action), 403);
    }

    private function newModel(string $module): Model
    {
        return match ($module) {
            'roles', 'permissions' => new Role,
            'groups' => new UserGroup,
            'users' => new User,
            default => abort(404),
        };
    }

    private function form(string $module, Model $entry): View
    {
        return view('access.form', [
            'title' => ($entry->exists ? 'Edit ' : 'Create ').match ($module) {
                'roles' => 'role', 'users' => 'user', 'groups' => 'user group', default => 'role permissions'
            },
            'module' => $module, 'entry' => $entry,
            'roles' => Role::query()->orderBy('name')->get(),
            'users' => User::query()->orderBy('name')->get(),
        ]);
    }

    private function save(Request $request, string $module, Model $entry): RedirectResponse
    {
        $rules = ['name' => ['required', 'string', 'max:100']];
        if ($entry instanceof Role) {
            $rules['name'][] = Rule::unique('roles')->ignore($entry->id);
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
            $rules['permissions.'.$key.'.*'] = [Rule::in(['view', 'create', 'edit', 'delete'])];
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
            if ($entry instanceof Role) {
                $entry->permissions = $data['permissions'] ?? [];
            }
            if ($entry instanceof User) {
                $role = Role::query()->findOrFail((int) $data['role_id']);
                if ($entry->isSuperAdmin() && $role->system_key !== 'super-admin') {
                    throw ValidationException::withMessages(['role_id' => 'Super admin accounts cannot be demoted here.']);
                }
                $entry->email = $data['email'];
                if (! empty($data['password'])) {
                    $entry->password = $data['password'];
                }
                $entry->role_id = $role->id;
                $overrides = [];
                foreach ($data['override_modules'] ?? [] as $module) {
                    $overrides[$module] = $data['permissions'][$module] ?? [];
                }
                $entry->permission_overrides = $overrides;
            }
            $isNew = ! $entry->exists;
            $entry->save();
            if ($entry instanceof UserGroup) {
                $entry->members()->sync($data['members'] ?? []);
            }
            Activity::record($request->user(), $isNew ? 'Created' : 'Updated', $entry, $before, $this->snapshot($entry));
        });

        return redirect()->route('access.index', $module)->with('success', 'Saved successfully. Access changes apply on the next request.');
    }

    /** @return array<string, mixed> */
    private function snapshot(Model $entry): array
    {
        $data = $entry->toArray();
        if ($entry instanceof UserGroup) {
            $data['members'] = $entry->members()->pluck('users.id')->all();
        }

        return $data;
    }
}
