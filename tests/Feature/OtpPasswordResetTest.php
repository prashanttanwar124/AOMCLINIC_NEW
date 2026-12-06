<?php

use App\Models\PasswordResetOtp;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    config([
        'inertia.ssr.enabled' => false,
        'services.sms_gateway.enabled' => true,
        'services.sms_gateway.base_url' => 'https://unify.smsgateway.center/SMSApi',
        'services.sms_gateway.user_id' => 'testclinic',
        'services.sms_gateway.password' => 'secretpass',
        'services.sms_gateway.sender_id' => 'AOMCLI',
        'services.sms_gateway.dlt_entity_id' => '1201159306998467057',
        'services.sms_gateway.otp_template_id' => '1207161962266223542',
    ]);
});

/**
 * Fake SMS Gateway Center send responses and capture the latest 6-digit OTP sent.
 *
 * @param  string|null  $capturedOtp  Populated by reference with the latest OTP sent.
 */
function fakeOtpSmsGateway(?string &$capturedOtp): void
{
    Http::preventStrayRequests();
    Http::fake(function (HttpClientRequest $request) use (&$capturedOtp) {
        if (str_contains($request->url(), 'SMSApi/send')) {
            $message = (string) ($request['msg'] ?? '');

            if (preg_match('/Your Password for AOM CLINIC is (\d{6}) Regards Dr\. Appasaheb Waghmare\./', $message, $matches)) {
                $capturedOtp = $matches[1];
            }

            return Http::response([
                'status' => 'success',
                'transactionId' => 'TXN-OTP-1001',
            ]);
        }

        return Http::response([], 404);
    });
}

test('admin and patient forgot password screens render initial request step', function () {
    $this->get(route('password.request'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/ForgotPassword')
            ->where('step', 'request')
            ->where('maskedMobile', null)
        );

    $this->get(route('patient.password.request'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/auth/ForgotPassword')
            ->where('step', 'request')
            ->where('maskedMobile', null)
        );
});

test('admin staff can complete full SMS OTP password reset using email or phone and exact DLT template', function (string $identifierInput) {
    $capturedOtp = null;
    fakeOtpSmsGateway($capturedOtp);

    $staff = User::factory()->withPhone('9876543210')->create([
        'email' => 'doctor@clinic.test',
        'password' => 'OldPassword!123',
    ]);

    $identifier = $identifierInput === 'email' ? $staff->email : '+91 98765 43210';

    $this->post(route('admin.password.otp.send'), [
        'identifier' => $identifier,
    ])
        ->assertRedirect(route('password.request'))
        ->assertSessionHasNoErrors();

    expect($capturedOtp)->not->toBeNull()
        ->and(strlen((string) $capturedOtp))->toBe(6);

    Http::assertSentCount(1);
    Http::assertSent(function (HttpClientRequest $request) use ($capturedOtp): bool {
        return str_contains($request->url(), 'SMSApi/send')
            && $request['mobile'] === '9876543210'
            && $request['msg'] === "Your Password for AOM CLINIC is {$capturedOtp} Regards Dr. Appasaheb Waghmare."
            && $request['senderid'] === 'AOMCLI'
            && $request['dltEntityId'] === '1201159306998467057'
            && $request['dltTemplateId'] === '1207161962266223542'
            && $request['duplicatecheck'] === 'false';
    });

    $otpRecord = PasswordResetOtp::query()->latest('id')->firstOrFail();

    expect($otpRecord->scope)->toBe(PasswordResetOtp::SCOPE_ADMIN)
        ->and($otpRecord->mobile)->toBe('9876543210')
        ->and($otpRecord->otp_hash)->not->toBe($capturedOtp)
        ->and(Hash::check((string) $capturedOtp, $otpRecord->otp_hash))->toBeTrue();

    $this->get(route('password.request'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/ForgotPassword')
            ->where('step', 'verify')
            ->where('maskedMobile', '******3210')
        );

    $this->post(route('admin.password.otp.verify'), [
        'otp' => $capturedOtp,
    ])
        ->assertRedirect(route('password.request'))
        ->assertSessionHasNoErrors();

    $this->get(route('password.request'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/ForgotPassword')
            ->where('step', 'reset')
        );

    $this->post(route('admin.password.otp.reset'), [
        'password' => 'NewStaffPass!2026',
        'password_confirmation' => 'NewStaffPass!2026',
    ])
        ->assertRedirect(route('login'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status');

    expect(Hash::check('NewStaffPass!2026', $staff->fresh()->password))->toBeTrue()
        ->and($otpRecord->fresh()->consumed_at)->not->toBeNull();
})->with([
    'by email' => 'email',
    'by phone' => 'phone',
]);

test('admin staff without a saved mobile number receives a clear error and no SMS is sent', function () {
    $capturedOtp = null;
    fakeOtpSmsGateway($capturedOtp);

    $staff = User::factory()->create([
        'email' => 'nophone@clinic.test',
        'phone' => null,
    ]);

    $this->post(route('admin.password.otp.send'), [
        'identifier' => $staff->email,
    ])
        ->assertRedirect(route('password.request'))
        ->assertSessionHasErrors('identifier');

    Http::assertNothingSent();
});

test('patient can complete full SMS OTP password reset by phone and sign in with new password', function () {
    $capturedOtp = null;
    fakeOtpSmsGateway($capturedOtp);

    $patient = Patient::factory()->create([
        'phone' => '+91 98220 11223',
        'password' => 'OldPatientPass1',
    ]);

    $this->post(route('patient.password.otp.send'), [
        'identifier' => '9822011223',
    ])
        ->assertRedirect(route('patient.password.request'))
        ->assertSessionHasNoErrors();

    expect($capturedOtp)->not->toBeNull();

    Http::assertSent(function (HttpClientRequest $request) use ($capturedOtp): bool {
        return str_contains($request->url(), 'SMSApi/send')
            && $request['mobile'] === '9822011223'
            && $request['msg'] === "Your Password for AOM CLINIC is {$capturedOtp} Regards Dr. Appasaheb Waghmare."
            && $request['dltTemplateId'] === '1207161962266223542';
    });

    $this->post(route('patient.password.otp.verify'), [
        'otp' => $capturedOtp,
    ])
        ->assertRedirect(route('patient.password.request'))
        ->assertSessionHasNoErrors();

    $this->post(route('patient.password.otp.reset'), [
        'password' => 'clinic1234',
        'password_confirmation' => 'clinic1234',
    ])
        ->assertRedirect(route('patient.login'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status');

    expect(Hash::check('clinic1234', $patient->fresh()->password))->toBeTrue();

    $this->post(route('patient.login.store'), [
        'email' => '9822011223',
        'password' => 'clinic1234',
    ])->assertRedirect(route('patient.dashboard', absolute: false));

    $this->assertAuthenticatedAs($patient->fresh(), 'patient');
});

test('OTP expiry stays unchanged after a wrong attempt and allows verifying with the right OTP', function () {
    $capturedOtp = null;
    fakeOtpSmsGateway($capturedOtp);

    $patient = Patient::factory()->create([
        'phone' => '9822011224',
        'password' => 'OldPass123',
    ]);

    $this->post(route('patient.password.otp.send'), [
        'identifier' => '9822011224',
    ])->assertSessionHasNoErrors();

    $otpRecord = PasswordResetOtp::query()->latest('id')->firstOrFail();
    $originalExpiresAt = $otpRecord->expires_at?->toIso8601String();
    $wrongOtp = $capturedOtp === '111111' ? '222222' : '111111';

    $this->post(route('patient.password.otp.verify'), [
        'otp' => $wrongOtp,
    ])->assertSessionHasErrors('otp');

    expect($otpRecord->fresh()->attempts)->toBe(1)
        ->and($otpRecord->fresh()->expires_at?->toIso8601String())->toBe($originalExpiresAt);

    $this->post(route('patient.password.otp.verify'), [
        'otp' => $capturedOtp,
    ])->assertSessionHasNoErrors();

    expect($otpRecord->fresh()->expires_at?->toIso8601String())->toBe($originalExpiresAt);

    $this->post(route('patient.password.otp.reset'), [
        'password' => 'Recovered123',
        'password_confirmation' => 'Recovered123',
    ])
        ->assertRedirect(route('patient.login'))
        ->assertSessionHasNoErrors();

    expect(Hash::check('Recovered123', $patient->fresh()->password))->toBeTrue();
});

test('walk-in patient without a password yet can activate portal password via SMS OTP', function () {
    $capturedOtp = null;
    fakeOtpSmsGateway($capturedOtp);

    $walkIn = Patient::factory()->create([
        'phone' => '9765432109',
        'email' => null,
        'password' => null,
    ]);

    $this->post(route('patient.password.otp.send'), [
        'identifier' => '9765432109',
    ])->assertSessionHasNoErrors();

    $this->post(route('patient.password.otp.verify'), [
        'otp' => $capturedOtp,
    ])->assertSessionHasNoErrors();

    $this->post(route('patient.password.otp.reset'), [
        'password' => 'welcome123',
        'password_confirmation' => 'welcome123',
    ])
        ->assertRedirect(route('patient.login'))
        ->assertSessionHasNoErrors();

    expect(Hash::check('welcome123', $walkIn->fresh()->password))->toBeTrue();
});

test('patient OTP reset by email uses dependent parent phone fallback when dependent has no phone', function () {
    $capturedOtp = null;
    fakeOtpSmsGateway($capturedOtp);

    $parent = Patient::factory()->create([
        'phone' => '9911223344',
    ]);

    $child = Patient::factory()->create([
        'parent_id' => $parent->id,
        'phone' => null,
        'email' => 'child@family.test',
        'password' => 'oldpass123',
    ]);

    $this->post(route('patient.password.otp.send'), [
        'identifier' => 'child@family.test',
    ])->assertSessionHasNoErrors();

    Http::assertSent(fn (HttpClientRequest $request): bool => $request['mobile'] === '9911223344');

    $this->post(route('patient.password.otp.verify'), [
        'otp' => $capturedOtp,
    ])->assertSessionHasNoErrors();

    $this->post(route('patient.password.otp.reset'), [
        'password' => 'childnew123',
        'password_confirmation' => 'childnew123',
    ])->assertRedirect(route('patient.login'));

    expect(Hash::check('childnew123', $child->fresh()->password))->toBeTrue();
});

test('OTP locks out after 5 wrong attempts and rejects expired OTPs', function () {
    $capturedOtp = null;
    fakeOtpSmsGateway($capturedOtp);

    Patient::factory()->create([
        'phone' => '9123456789',
        'password' => 'initialpass',
    ]);

    $this->post(route('patient.password.otp.send'), [
        'identifier' => '9123456789',
    ])->assertSessionHasNoErrors();

    $wrongOtp = $capturedOtp === '111111' ? '222222' : '111111';

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $this->post(route('patient.password.otp.verify'), [
            'otp' => $wrongOtp,
        ])->assertSessionHasErrors('otp');
    }

    // Even the real OTP is now rejected because max attempts consumed it
    $this->post(route('patient.password.otp.verify'), [
        'otp' => $capturedOtp,
    ])->assertSessionHasErrors('otp');

    // Now test expiry after 11 minutes
    $this->travel(2)->minutes();
    $secondOtp = null;
    fakeOtpSmsGateway($secondOtp);

    $this->post(route('patient.password.otp.send'), [
        'identifier' => '9123456789',
    ])->assertSessionHasNoErrors();

    $this->travel(11)->minutes();

    $this->post(route('patient.password.otp.verify'), [
        'otp' => $secondOtp,
    ])->assertSessionHasErrors('otp');
});

test('resend OTP enforces 60-second cooldown and invalidates previous OTP once resent', function () {
    $capturedOtp = null;
    fakeOtpSmsGateway($capturedOtp);

    User::factory()->withPhone('9988776655')->create();

    $this->post(route('admin.password.otp.send'), [
        'identifier' => '9988776655',
    ])->assertSessionHasNoErrors();

    $firstOtp = $capturedOtp;

    // Immediate resend within 60 seconds is blocked
    $this->post(route('admin.password.otp.send'), [
        'resend' => true,
    ])->assertSessionHasErrors('otp');

    Http::assertSentCount(1);

    // After 61 seconds, resend succeeds and invalidates first OTP
    $this->travel(61)->seconds();

    $this->post(route('admin.password.otp.send'), [
        'resend' => true,
    ])->assertSessionHasNoErrors();

    Http::assertSentCount(2);
    $secondOtp = $capturedOtp;

    if ($secondOtp !== $firstOtp) {
        $this->post(route('admin.password.otp.verify'), [
            'otp' => $firstOtp,
        ])->assertSessionHasErrors('otp');
    }

    $this->post(route('admin.password.otp.verify'), [
        'otp' => $secondOtp,
    ])->assertSessionHasNoErrors();
});

test('direct password reset without OTP verification is rejected and cancel clears session', function () {
    $patient = Patient::factory()->create([
        'phone' => '9000011111',
        'password' => 'keepmepass',
    ]);

    $this->post(route('patient.password.otp.reset'), [
        'password' => 'hacked1234',
        'password_confirmation' => 'hacked1234',
    ])
        ->assertRedirect(route('patient.password.request'))
        ->assertSessionHasErrors('identifier');

    expect(Hash::check('keepmepass', $patient->fresh()->password))->toBeTrue();

    $capturedOtp = null;
    fakeOtpSmsGateway($capturedOtp);

    $this->post(route('patient.password.otp.send'), [
        'identifier' => '9000011111',
    ])->assertSessionHasNoErrors();

    $this->post(route('patient.password.otp.cancel'))
        ->assertRedirect(route('patient.password.request'));

    $this->get(route('patient.password.request'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('step', 'request')
            ->where('maskedMobile', null)
        );
});

test('SMS gateway error returns validation error and does not advance to verify step', function () {
    Http::preventStrayRequests();
    Http::fake([
        'unify.smsgateway.center/SMSApi/send*' => Http::response([
            'status' => 'error',
            'reason' => 'Insufficient SMS balance',
        ]),
    ]);

    Patient::factory()->create([
        'phone' => '9888877777',
    ]);

    $this->post(route('patient.password.otp.send'), [
        'identifier' => '9888877777',
    ])
        ->assertRedirect(route('patient.password.request'))
        ->assertSessionHasErrors('identifier');

    $this->get(route('patient.password.request'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('step', 'request')
        );

    expect(PasswordResetOtp::query()->latest('id')->first()?->consumed_at)->not->toBeNull();
});

test('admin user management and profile settings persist normalized staff mobile numbers', function () {
    Role::findOrCreate('doctor', 'web');
    $admin = User::factory()->withRole('admin')->create();

    $this->actingAs($admin)
        ->post(route('admin.users.store'), [
            'name' => 'Dr. Priya Kulkarni',
            'email' => 'priya@clinic.test',
            'phone' => '+91 98230-44556',
            'password' => 'StrongPass123!',
            'roles' => ['doctor'],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $createdUser = User::query()->where('email', 'priya@clinic.test')->firstOrFail();

    expect($createdUser->phone)->toBe('9823044556');

    $this->actingAs($createdUser)
        ->patch(route('profile.update'), [
            'name' => $createdUser->name,
            'email' => $createdUser->email,
            'phone' => '09823044557',
        ])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasNoErrors();

    expect($createdUser->fresh()->phone)->toBe('9823044557');
});
