<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    /**
     * Core clinic roles that cannot be renamed or deleted.
     *
     * @var array<int, string>
     */
    private const CORE_ROLES = [
        'admin',
        'staff',
        'doctor',
        'reception',
        'pharmacy',
    ];

    /**
     * Display a listing of the resource.
     */
    public function index(): Response
    {
        $roles = Role::query()
            ->where('guard_name', 'web')
            ->with('permissions')
            ->orderBy('name')
            ->get()
            ->map(function (Role $role): array {
                return [
                    'id' => $role->id,
                    'name' => $role->name,
                    'permissions' => $role->permissions->pluck('name')->all(),
                    'created_at' => $role->created_at?->toDateString(),
                ];
            });

        $permissions = Permission::query()
            ->where('guard_name', 'web')
            ->orderBy('name')
            ->get(['id', 'name']);

        return Inertia::render('admin/Roles', [
            'roles' => $roles,
            'permissions' => $permissions,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('roles', 'name')->where('guard_name', 'web'),
                function (string $attribute, mixed $value, Closure $fail): void {
                    $normalized = strtolower(trim((string) $value));

                    if (in_array($normalized, self::CORE_ROLES, true)) {
                        $fail('This role name is reserved for a core system role.');

                        return;
                    }

                    $duplicateExists = Role::query()
                        ->where('guard_name', 'web')
                        ->whereRaw('LOWER(name) = ?', [$normalized])
                        ->exists();

                    if ($duplicateExists) {
                        $fail('A role with this name already exists.');
                    }
                },
            ],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => [
                'string',
                Rule::exists('permissions', 'name')->where('guard_name', 'web'),
            ],
        ]);

        $actor = $request->user();
        $resolvedPermissions = isset($validated['permissions'])
            ? $this->resolveWebPermissions($validated['permissions'])
            : null;

        if (! $this->isAdminUser($actor) && $resolvedPermissions !== null) {
            $this->assertActorHoldsPermissions($actor, $resolvedPermissions);
        }

        $role = DB::transaction(function () use ($validated, $resolvedPermissions): Role {
            $role = Role::create([
                'name' => $validated['name'],
                'guard_name' => 'web',
            ]);

            if ($resolvedPermissions !== null) {
                $role->syncPermissions($resolvedPermissions);
            }

            return $role;
        });

        return redirect()->back()->with('toast', [
            'type' => 'success',
            'message' => "Role {$role->name} created successfully.",
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Role $role): RedirectResponse
    {
        $actor = $request->user();
        $actorIsAdmin = $this->isAdminUser($actor);
        $isCoreRole = in_array(strtolower($role->name), self::CORE_ROLES, true);

        if (! $actorIsAdmin) {
            if ($isCoreRole) {
                abort(403, 'Only administrators can modify core system roles.');
            }

            if ($actor?->hasRole($role)) {
                abort(403, 'You cannot modify a role currently assigned to your own account.');
            }

            $existingRolePermissions = $role->permissions()->where('guard_name', 'web')->get();
            $this->assertActorHoldsPermissions($actor, $existingRolePermissions);
        }

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('roles', 'name')->where('guard_name', 'web')->ignore($role->id),
                function (string $attribute, mixed $value, Closure $fail) use ($role, $isCoreRole): void {
                    $normalized = strtolower(trim((string) $value));

                    if (! $isCoreRole && in_array($normalized, self::CORE_ROLES, true)) {
                        $fail('This role name is reserved for a core system role.');

                        return;
                    }

                    $duplicateExists = Role::query()
                        ->where('guard_name', 'web')
                        ->whereKeyNot($role->id)
                        ->whereRaw('LOWER(name) = ?', [$normalized])
                        ->exists();

                    if ($duplicateExists) {
                        $fail('A role with this name already exists.');
                    }
                },
            ],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => [
                'string',
                Rule::exists('permissions', 'name')->where('guard_name', 'web'),
            ],
        ]);

        $resolvedPermissions = isset($validated['permissions'])
            ? $this->resolveWebPermissions($validated['permissions'])
            : null;

        if (! $actorIsAdmin && $resolvedPermissions !== null) {
            $this->assertActorHoldsPermissions($actor, $resolvedPermissions);
        }

        if ($isCoreRole && $role->name !== $validated['name']) {
            return redirect()->back()->with('toast', [
                'type' => 'error',
                'message' => 'System roles cannot be renamed.',
            ]);
        }

        if (strtolower($role->name) === 'admin') {
            $requiredPermissions = ['access admin panel', 'manage patients', 'manage staff'];
            $existingCorePermissions = Permission::query()
                ->where('guard_name', 'web')
                ->whereIn('name', $requiredPermissions)
                ->pluck('name')
                ->all();
            $submittedPermissions = $resolvedPermissions !== null
                ? $resolvedPermissions->pluck('name')->all()
                : $role->permissions()->where('guard_name', 'web')->pluck('name')->all();

            if (array_diff($existingCorePermissions, $submittedPermissions) !== []) {
                return redirect()->back()
                    ->withErrors(['permissions' => 'The admin system role must retain all core permissions.'])
                    ->with('toast', [
                        'type' => 'error',
                        'message' => 'The admin system role must retain all core permissions.',
                    ]);
            }
        }

        DB::transaction(function () use ($role, $validated, $resolvedPermissions): void {
            $role->update([
                'name' => $validated['name'],
            ]);

            if ($resolvedPermissions !== null) {
                $role->syncPermissions($resolvedPermissions);
            }
        });

        return redirect()->back()->with('toast', [
            'type' => 'success',
            'message' => "Role {$role->name} updated successfully.",
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Role $role): RedirectResponse
    {
        $actor = $request->user();
        $actorIsAdmin = $this->isAdminUser($actor);

        if (in_array(strtolower($role->name), self::CORE_ROLES, true)) {
            if (! $actorIsAdmin) {
                abort(403, 'Only administrators can manage core system roles.');
            }

            return redirect()->back()->with('toast', [
                'type' => 'error',
                'message' => 'System roles cannot be deleted.',
            ]);
        }

        if (! $actorIsAdmin) {
            if ($actor?->hasRole($role)) {
                abort(403, 'You cannot delete a role currently assigned to your own account.');
            }

            $rolePermissions = $role->permissions()->where('guard_name', 'web')->get();
            $this->assertActorHoldsPermissions($actor, $rolePermissions);
        }

        $name = $role->name;

        DB::transaction(function () use ($role): void {
            $role->delete();
        });

        return redirect()->back()->with('toast', [
            'type' => 'success',
            'message' => "Role {$name} deleted successfully.",
        ]);
    }

    /**
     * Determine whether the given user holds the web-guard admin role.
     */
    private function isAdminUser(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        $user->loadMissing('roles');

        return $user->roles->contains(
            fn (Role $role): bool => $role->guard_name === 'web' && strcasecmp($role->name, 'admin') === 0
        );
    }

    /**
     * Resolve web-guard Permission models matching the submitted permission names.
     *
     * @param  array<int, string>  $permissionNames
     * @return Collection<int, Permission>
     */
    private function resolveWebPermissions(array $permissionNames): Collection
    {
        $normalizedNames = collect($permissionNames)
            ->map(fn (string $name): string => strtolower(trim($name)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($normalizedNames === []) {
            return new Collection;
        }

        return Permission::query()
            ->where('guard_name', 'web')
            ->whereIn(DB::raw('LOWER(name)'), $normalizedNames)
            ->get();
    }

    /**
     * Ensure a non-admin actor holds every permission in the given collection.
     *
     * @param  Collection<int, Permission>  $permissions
     */
    private function assertActorHoldsPermissions(?User $actor, Collection $permissions): void
    {
        if ($permissions->isEmpty()) {
            return;
        }

        $actorPermissions = $actor !== null
            ? $actor->getAllPermissions()
                ->pluck('name')
                ->map(fn (string $name): string => strtolower($name))
                ->all()
            : [];

        foreach ($permissions as $permission) {
            if (! in_array(strtolower($permission->name), $actorPermissions, true)) {
                abort(403, 'You cannot assign or manage permissions that you do not hold.');
            }
        }
    }
}
