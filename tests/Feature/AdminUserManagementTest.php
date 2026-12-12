<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    // Standard setup
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

test('unauthenticated guests are redirected to login', function () {
    $response = $this->get(route('admin.users'));
    $response->assertRedirect(route('login'));

    $response2 = $this->get(route('admin.roles'));
    $response2->assertRedirect(route('login'));
});

test('unauthorized users without manage staff permission are forbidden', function () {
    $user = User::factory()->create();
    // No roles/permissions assigned

    $response = $this->actingAs($user)->get(route('admin.users'));
    $response->assertForbidden();

    $response2 = $this->actingAs($user)->get(route('admin.roles'));
    $response2->assertForbidden();
});

test('authorized users with manage staff permission can view users and roles list', function () {
    $user = User::factory()->create();

    // Create custom role and permission
    $permission = Permission::findOrCreate('manage staff', 'web');
    $user->givePermissionTo($permission);

    $response = $this->actingAs($user)->get(route('admin.users'));
    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/Users')
            ->has('users')
            ->has('roles')
        );

    $response2 = $this->actingAs($user)->get(route('admin.roles'));
    $response2->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/Roles')
            ->has('roles')
            ->has('permissions')
        );
});

test('authorized users can create and edit users and assign roles', function () {
    $admin = User::factory()->create();
    $admin->givePermissionTo(Permission::findOrCreate('manage staff', 'web'));

    $staffRole = Role::findOrCreate('staff', 'web');

    // Create user
    $response = $this->actingAs($admin)->post(route('admin.users.store'), [
        'name' => 'John Staff',
        'email' => 'john@example.com',
        'password' => 'Password123!',
        'roles' => ['staff'],
    ]);

    $response->assertRedirect();
    $newUser = User::where('email', 'john@example.com')->first();
    expect($newUser)->not->toBeNull();
    expect($newUser->name)->toBe('John Staff');
    expect($newUser->hasRole('staff'))->toBeTrue();

    // Edit user
    $response2 = $this->actingAs($admin)->patch(route('admin.users.update', $newUser->id), [
        'name' => 'John Staff Updated',
        'email' => 'john.updated@example.com',
        'roles' => ['staff'],
    ]);

    $response2->assertRedirect();
    $newUser->refresh();
    expect($newUser->name)->toBe('John Staff Updated');
    expect($newUser->email)->toBe('john.updated@example.com');
});

test('authorized users can delete other users but not themselves', function () {
    $admin = User::factory()->create();
    $admin->givePermissionTo(Permission::findOrCreate('manage staff', 'web'));

    $otherUser = User::factory()->create();

    // Prevent deleting self
    $response = $this->actingAs($admin)->delete(route('admin.users.destroy', $admin->id));
    $response->assertRedirect();
    expect(User::find($admin->id))->not->toBeNull();

    // Delete other user
    $response2 = $this->actingAs($admin)->delete(route('admin.users.destroy', $otherUser->id));
    $response2->assertRedirect();
    expect(User::find($otherUser->id))->toBeNull();
});

test('authorized users can create, edit and delete custom roles', function () {
    $admin = User::factory()->create();
    $admin->givePermissionTo(Permission::findOrCreate('manage staff', 'web'));

    $perm1 = Permission::findOrCreate('manage patients', 'web');

    // Create custom role
    $response = $this->actingAs($admin)->post(route('admin.roles.store'), [
        'name' => 'Custom Clerk',
        'permissions' => ['manage patients'],
    ]);

    $response->assertRedirect();
    $newRole = Role::findByName('Custom Clerk');
    expect($newRole)->not->toBeNull();
    expect($newRole->hasPermissionTo('manage patients'))->toBeTrue();

    // Edit custom role
    $response2 = $this->actingAs($admin)->patch(route('admin.roles.update', $newRole->id), [
        'name' => 'Clerk Supervisor',
        'permissions' => ['manage patients'],
    ]);

    $response2->assertRedirect();
    $newRole->refresh();
    expect($newRole->name)->toBe('Clerk Supervisor');

    // Delete custom role
    $response3 = $this->actingAs($admin)->delete(route('admin.roles.destroy', $newRole->id));
    $response3->assertRedirect();
    expect(Role::where('name', 'Clerk Supervisor')->exists())->toBeFalse();
});

test('user management enforces normalized mobile phone uniqueness across staff accounts', function () {
    $admin = User::factory()->withRole('admin')->create(['phone' => '9876543210']);
    $other = User::factory()->withRole('staff')->create(['phone' => '9123456789']);

    // Cannot create a new user with the same normalized phone in a different format
    $this->actingAs($admin)->post(route('admin.users.store'), [
        'name' => 'Duplicate Phone Staff',
        'email' => 'dup.phone@example.com',
        'phone' => '+91 98765-43210',
        'password' => 'Password123!',
        'roles' => ['staff'],
    ])->assertSessionHasErrors('phone');

    // Cannot update another user to collide with an existing staff phone
    $this->actingAs($admin)->patch(route('admin.users.update', $other), [
        'name' => $other->name,
        'email' => $other->email,
        'phone' => '09876543210',
        'roles' => ['staff'],
    ])->assertSessionHasErrors('phone');

    // Updating a user with their own normalized phone succeeds
    $this->actingAs($admin)->patch(route('admin.users.update', $other), [
        'name' => $other->name,
        'email' => $other->email,
        'phone' => '+91 91234 56789',
        'roles' => ['staff'],
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($other->fresh()->phone)->toBe('9123456789');
});

test('role creation rejects case-insensitive collisions with core roles and non-web guard permissions', function () {
    $admin = User::factory()->withRole('admin')->create();
    Permission::findOrCreate('patient only perm', 'patient');

    $this->actingAs($admin)->post(route('admin.roles.store'), [
        'name' => 'Admin',
        'permissions' => ['access admin panel'],
    ])->assertSessionHasErrors('name');

    $this->actingAs($admin)->post(route('admin.roles.store'), [
        'name' => 'STAFF',
        'permissions' => ['access admin panel'],
    ])->assertSessionHasErrors('name');

    $this->actingAs($admin)->post(route('admin.roles.store'), [
        'name' => 'Cross Guard Role',
        'permissions' => ['patient only perm'],
    ])->assertSessionHasErrors('permissions.0');
});

test('admin password update rotates remember token, stamps password_changed_at, and revokes target database sessions', function () {
    config(['session.driver' => 'database']);

    $admin = User::factory()->withRole('admin')->create();
    $staff = User::factory()->withRole('staff')->create([
        'remember_token' => 'initial-remember-token',
        'password_changed_at' => null,
    ]);

    DB::table(config('session.table', 'sessions'))->insert([
        'id' => 'target-staff-session-1',
        'user_id' => $staff->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'StaffBrowser',
        'payload' => base64_encode(serialize([])),
        'last_activity' => time(),
    ]);

    $this->actingAs($admin)->patch(route('admin.users.update', $staff), [
        'name' => $staff->name,
        'email' => $staff->email,
        'password' => 'RotatedPassword123!',
        'roles' => ['staff'],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $staff->refresh();

    expect($staff->remember_token)->not->toBe('initial-remember-token')
        ->and($staff->password_changed_at)->not->toBeNull()
        ->and(DB::table(config('session.table', 'sessions'))->where('id', 'target-staff-session-1')->exists())->toBeFalse();
});
