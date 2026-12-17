<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

test('security page is displayed without two factor authentication props', function () {
    $user = User::factory()->withPhone('9876543210')->create();

    $this->actingAs($user)
        ->get(route('security.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/settings/Security')
            ->has('passwordRules')
            ->where('hasRecoveryPhone', true)
            ->where('maskedRecoveryPhone', '••••••3210')
            ->where('passwordChangedAt', null)
            ->missing('canManagePasskeys')
            ->missing('passkeys')
            ->missing('canManageTwoFactor')
            ->missing('twoFactorEnabled')
            ->missing('requiresConfirmation'),
        );
});

test('two factor authentication endpoints are disabled', function () {
    $user = User::factory()->create();

    $this->get('/two-factor-challenge')->assertNotFound();
    $this->actingAs($user)->post('/user/two-factor-authentication')->assertNotFound();
    $this->actingAs($user)->get('/user/two-factor-qr-code')->assertNotFound();
    $this->actingAs($user)->get('/user/two-factor-recovery-codes')->assertNotFound();
});

test('password can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('security.edit'));

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
});

test('correct password must be provided to update password', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'wrong-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    $response
        ->assertSessionHasErrors('current_password')
        ->assertRedirect(route('security.edit'));
});

test('passkey authentication endpoints are disabled', function () {
    $this->get('/passkeys/login/options')->assertNotFound();
    $this->post('/passkeys/login')->assertNotFound();
});
