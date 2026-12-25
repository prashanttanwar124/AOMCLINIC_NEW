<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\ValidPhoneNumber;
use App\Services\SmsGatewayService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        $search = $request->query('search');

        $usersQuery = User::query()
            ->with('roles')
            ->when(filled($search), function ($q) use ($search): void {
                $escaped = addcslashes(trim((string) $search), '%_\\');
                $q->where(function ($sub) use ($escaped): void {
                    $sub->where('name', 'like', "%{$escaped}%")
                        ->orWhere('email', 'like', "%{$escaped}%")
                        ->orWhere('phone', 'like', "%{$escaped}%");
                });
            });

        $users = $usersQuery->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        $users->getCollection()->transform(function (User $user): array {
            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'roles' => $user->getRoleNames()->all(),
                'created_at' => $user->created_at?->toDateString(),
            ];
        });

        return Inertia::render('admin/Users', [
            'users' => $users,
            'roles' => fn () => Role::query()
                ->where('guard_name', 'web')
                ->orderBy('name')
                ->get(['id', 'name']),
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, SmsGatewayService $smsGateway): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30', new ValidPhoneNumber(10, 15)],
            'password' => ['required', 'string', Password::default()],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
        ]);

        $resolvedRoles = $this->resolveWebRoles($validated['roles']);

        if ($resolvedRoles->isEmpty()) {
            throw ValidationException::withMessages([
                'roles' => 'Please select at least one valid role.',
            ]);
        }

        $actor = $request->user();
        $actorIsAdmin = $this->isAdminUser($actor);
        $assigningAdmin = $resolvedRoles->contains(fn (Role $role): bool => strcasecmp($role->name, 'admin') === 0);

        if (! $actorIsAdmin) {
            if ($assigningAdmin) {
                abort(403, 'Only administrators can assign the admin role.');
            }

            $this->assertActorHoldsRolesPermissions($actor, $resolvedRoles);
        }

        $normalizedPhone = $this->normalizeOptionalPhone($validated['phone'] ?? null, $smsGateway);

        if (filled($validated['phone'] ?? null) && $normalizedPhone === null) {
            return redirect()->back()
                ->withErrors(['phone' => 'Please enter a valid 10-digit mobile number.'])
                ->withInput();
        }

        if ($normalizedPhone !== null && $this->normalizedPhoneExists($normalizedPhone, $smsGateway)) {
            return redirect()->back()
                ->withErrors(['phone' => 'This mobile number is already associated with another staff account.'])
                ->withInput();
        }

        $user = DB::transaction(function () use ($validated, $normalizedPhone, $resolvedRoles): User {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $normalizedPhone,
                'password' => Hash::make($validated['password']),
            ]);

            $user->syncRoles($resolvedRoles);

            return $user;
        });

        return redirect()->back()->with('toast', [
            'type' => 'success',
            'message' => "User {$user->name} created successfully.",
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, User $user, SmsGatewayService $smsGateway): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30', new ValidPhoneNumber(10, 15)],
            'password' => ['nullable', 'string', Password::default()],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
        ]);

        $resolvedRoles = $this->resolveWebRoles($validated['roles']);

        if ($resolvedRoles->isEmpty()) {
            throw ValidationException::withMessages([
                'roles' => 'Please select at least one valid role.',
            ]);
        }

        $actor = $request->user();
        $actorIsAdmin = $this->isAdminUser($actor);
        $targetIsAdmin = $this->isAdminUser($user);
        $assigningAdmin = $resolvedRoles->contains(fn (Role $role): bool => strcasecmp($role->name, 'admin') === 0);

        if (! $actorIsAdmin) {
            if ($targetIsAdmin || $assigningAdmin) {
                abort(403, 'Only administrators can assign or modify admin accounts.');
            }

            if ($actor !== null && $user->id === $actor->id) {
                $currentRoleIds = $actor->roles()->where('guard_name', 'web')->pluck('id')->sort()->values()->all();
                $submittedRoleIds = $resolvedRoles->pluck('id')->sort()->values()->all();

                if ($currentRoleIds !== $submittedRoleIds) {
                    abort(403, 'You cannot change your own assigned roles.');
                }
            }

            $this->assertActorHoldsRolesPermissions($actor, $resolvedRoles);
        }

        $normalizedPhone = $this->normalizeOptionalPhone($validated['phone'] ?? null, $smsGateway);

        if (filled($validated['phone'] ?? null) && $normalizedPhone === null) {
            return redirect()->back()
                ->withErrors(['phone' => 'Please enter a valid 10-digit mobile number.'])
                ->withInput();
        }

        if ($normalizedPhone !== null && $this->normalizedPhoneExists($normalizedPhone, $smsGateway, $user->id)) {
            return redirect()->back()
                ->withErrors(['phone' => 'This mobile number is already associated with another staff account.'])
                ->withInput();
        }

        $passwordChanged = $request->filled('password');
        $changedAt = $passwordChanged ? now() : null;

        $removedLastAdmin = DB::transaction(function () use (
            $user,
            $validated,
            $normalizedPhone,
            $resolvedRoles,
            $assigningAdmin,
            $passwordChanged,
            $changedAt,
            $request,
        ): bool {
            $freshTarget = User::query()->lockForUpdate()->findOrFail($user->id);
            $freshTargetIsAdmin = $this->isAdminUser($freshTarget);

            if ($freshTargetIsAdmin && ! $assigningAdmin && User::role('admin', 'web')->lockForUpdate()->count() <= 1) {
                return true;
            }

            $freshTarget->fill([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $normalizedPhone,
            ]);

            if ($passwordChanged && $changedAt !== null) {
                $freshTarget->forceFill([
                    'password' => Hash::make((string) $request->input('password')),
                    'remember_token' => Str::random(60),
                    'password_changed_at' => $changedAt,
                ]);
            }

            $freshTarget->save();
            $freshTarget->syncRoles($resolvedRoles);

            return false;
        });

        if ($removedLastAdmin) {
            return redirect()->back()
                ->withErrors(['roles' => 'Cannot remove the admin role from the last administrator.'])
                ->with('toast', [
                    'type' => 'error',
                    'message' => 'Cannot remove the admin role from the last administrator.',
                ]);
        }

        if ($passwordChanged && $changedAt !== null) {
            $editingSelf = $actor !== null && $actor->id === $user->id;

            if ($editingSelf && $request->hasSession()) {
                $request->session()->put('auth_password_stamp_web', $changedAt->getTimestamp());
            }

            $this->invalidateUserSessions(
                userId: $user->id,
                exceptSessionId: $editingSelf && $request->hasSession() ? $request->session()->getId() : null,
            );
        }

        $user->refresh();

        return redirect()->back()->with('toast', [
            'type' => 'success',
            'message' => "User {$user->name} updated successfully.",
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();

        if ($user->id === $actor?->id) {
            return redirect()->back()->with('toast', [
                'type' => 'error',
                'message' => 'You cannot delete your own account.',
            ]);
        }

        if ($this->isAdminUser($user) && ! $this->isAdminUser($actor)) {
            abort(403, 'Only administrators can delete admin accounts.');
        }

        $name = $user->name;

        $blockedLastAdmin = DB::transaction(function () use ($user): bool {
            $freshTarget = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($this->isAdminUser($freshTarget) && User::role('admin', 'web')->lockForUpdate()->count() <= 1) {
                return true;
            }

            $freshTarget->delete();

            return false;
        });

        if ($blockedLastAdmin) {
            return redirect()->back()->with('toast', [
                'type' => 'error',
                'message' => 'Cannot delete the last administrator account.',
            ]);
        }

        $this->invalidateUserSessions($user->id);

        return redirect()->back()->with('toast', [
            'type' => 'success',
            'message' => "User {$name} deleted successfully.",
        ]);
    }

    /**
     * Normalize an optional staff mobile number for SMS OTP delivery.
     */
    private function normalizeOptionalPhone(?string $phone, SmsGatewayService $smsGateway): ?string
    {
        if (! filled($phone)) {
            return null;
        }

        return $smsGateway->normalizeMobile($phone);
    }

    /**
     * Check whether another staff account already uses the same normalized mobile number.
     */
    private function normalizedPhoneExists(
        string $normalizedPhone,
        SmsGatewayService $smsGateway,
        ?int $ignoreUserId = null,
    ): bool {
        return User::query()
            ->select(['id', 'phone'])
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->when($ignoreUserId !== null, fn ($query) => $query->whereKeyNot($ignoreUserId))
            ->get()
            ->contains(fn (User $existingUser): bool => $smsGateway->normalizeMobile($existingUser->phone) === $normalizedPhone);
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
     * Resolve web-guard Role models matching the submitted role names.
     *
     * @param  array<int, string>  $roleNames
     * @return Collection<int, Role>
     */
    private function resolveWebRoles(array $roleNames): Collection
    {
        $normalizedNames = collect($roleNames)
            ->map(fn (string $name): string => strtolower(trim($name)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($normalizedNames === []) {
            return new Collection;
        }

        return Role::query()
            ->where('guard_name', 'web')
            ->whereIn(DB::raw('LOWER(name)'), $normalizedNames)
            ->with('permissions')
            ->get();
    }

    /**
     * Ensure a non-admin actor holds every permission granted by the resolved roles.
     *
     * @param  Collection<int, Role>  $roles
     */
    private function assertActorHoldsRolesPermissions(?User $actor, Collection $roles): void
    {
        $actorPermissions = $actor !== null
            ? $actor->getAllPermissions()
                ->pluck('name')
                ->map(fn (string $name): string => strtolower($name))
                ->all()
            : [];

        $requiredPermissions = $roles
            ->flatMap(fn (Role $role) => $role->permissions)
            ->filter(fn (Permission $permission): bool => $permission->guard_name === 'web');

        foreach ($requiredPermissions as $permission) {
            if (! in_array(strtolower($permission->name), $actorPermissions, true)) {
                abort(403, 'You cannot assign roles that include permissions you do not hold.');
            }
        }
    }

    /**
     * Delete database-backed sessions for a user, optionally keeping the current session.
     */
    private function invalidateUserSessions(int $userId, ?string $exceptSessionId = null): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        $query = DB::connection(config('session.connection'))
            ->table((string) config('session.table', 'sessions'))
            ->where('user_id', $userId);

        if ($exceptSessionId !== null && $exceptSessionId !== '') {
            $query->where('id', '!=', $exceptSessionId);
        }

        $query->delete();
    }
}
