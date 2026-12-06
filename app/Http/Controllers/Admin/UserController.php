<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SmsGatewayService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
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
            ->when(filled($search), function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });

        $users = $usersQuery->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        // Transform collection to include roles
        $users->getCollection()->transform(function (User $user) {
            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'roles' => $user->getRoleNames()->all(),
                'created_at' => $user->created_at?->toDateString(),
            ];
        });

        $roles = Role::orderBy('name')->get(['id', 'name']);

        return Inertia::render('admin/Users', [
            'users' => $users,
            'roles' => $roles,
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
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', Password::default()],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'exists:roles,name'],
        ]);

        $normalizedPhone = $this->normalizeOptionalPhone($validated['phone'] ?? null, $smsGateway);

        if (filled($validated['phone'] ?? null) && $normalizedPhone === null) {
            return redirect()->back()
                ->withErrors(['phone' => 'Please enter a valid 10-digit mobile number.'])
                ->withInput();
        }

        if (in_array('admin', $validated['roles'], true) && ! $request->user()?->hasRole('admin')) {
            abort(403, 'Only administrators can assign the admin role.');
        }

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $normalizedPhone,
            'password' => Hash::make($validated['password']),
        ]);

        $user->syncRoles($validated['roles']);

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
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['nullable', 'string', Password::default()],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'exists:roles,name'],
        ]);

        $normalizedPhone = $this->normalizeOptionalPhone($validated['phone'] ?? null, $smsGateway);

        if (filled($validated['phone'] ?? null) && $normalizedPhone === null) {
            return redirect()->back()
                ->withErrors(['phone' => 'Please enter a valid 10-digit mobile number.'])
                ->withInput();
        }

        $actorIsAdmin = (bool) $request->user()?->hasRole('admin');
        $targetIsAdmin = $user->hasRole('admin');
        $assigningAdmin = in_array('admin', $validated['roles'], true);

        if (($targetIsAdmin || $assigningAdmin) && ! $actorIsAdmin) {
            abort(403, 'Only administrators can assign or modify admin accounts.');
        }

        if ($targetIsAdmin && ! $assigningAdmin && User::role('admin')->count() <= 1) {
            return redirect()->back()
                ->withErrors(['roles' => 'Cannot remove the admin role from the last administrator.'])
                ->with('toast', [
                    'type' => 'error',
                    'message' => 'Cannot remove the admin role from the last administrator.',
                ]);
        }

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $normalizedPhone,
        ]);

        if ($request->filled('password')) {
            $user->update([
                'password' => Hash::make($request->input('password')),
            ]);
        }

        $user->syncRoles($validated['roles']);

        return redirect()->back()->with('toast', [
            'type' => 'success',
            'message' => "User {$user->name} updated successfully.",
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
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->id === auth()->id()) {
            return redirect()->back()->with('toast', [
                'type' => 'error',
                'message' => 'You cannot delete your own account.',
            ]);
        }

        if ($user->hasRole('admin')) {
            if (! $request->user()?->hasRole('admin')) {
                abort(403, 'Only administrators can delete admin accounts.');
            }

            if (User::role('admin')->count() <= 1) {
                return redirect()->back()->with('toast', [
                    'type' => 'error',
                    'message' => 'Cannot delete the last administrator account.',
                ]);
            }
        }

        $name = $user->name;
        $user->delete();

        return redirect()->back()->with('toast', [
            'type' => 'success',
            'message' => "User {$name} deleted successfully.",
        ]);
    }
}
