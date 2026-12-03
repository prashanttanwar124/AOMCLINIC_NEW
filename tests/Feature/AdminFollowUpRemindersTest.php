<?php

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function createAuthorizedReminderStaff(): User
{
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('access admin panel', 'web'));
    $user->givePermissionTo(Permission::findOrCreate('manage patients', 'web'));

    return $user;
}

function configureTestSmsGateway(): void
{
    config([
        'inertia.ssr.enabled' => false,
        'services.sms_gateway.enabled' => true,
        'services.sms_gateway.base_url' => 'https://unify.smsgateway.center/SMSApi',
        'services.sms_gateway.user_id' => 'testclinic',
        'services.sms_gateway.password' => 'secretpass',
        'services.sms_gateway.sender_id' => 'AOMCLI',
        'services.sms_gateway.dlt_entity_id' => '1201159306998467057',
        'services.sms_gateway.followup_template_id' => '1207161815896327624',
    ]);
}

test('unauthenticated guests are redirected to login from follow-up reminders', function () {
    $this->get(route('admin.follow-up-reminders'))
        ->assertRedirect(route('login'));

    $this->post(route('admin.follow-up-reminders.send'), [
        'from_date' => today()->toDateString(),
        'to_date' => today()->toDateString(),
    ])->assertRedirect(route('login'));
});

test('users without manage patients permission cannot access follow-up reminders', function () {
    $user = User::factory()->withoutRoles()->create();
    $user->givePermissionTo(Permission::findOrCreate('access admin panel', 'web'));

    $this->actingAs($user)
        ->get(route('admin.follow-up-reminders'))
        ->assertForbidden();

    $this->actingAs($user)
        ->post(route('admin.follow-up-reminders.send'), [
            'from_date' => today()->toDateString(),
            'to_date' => today()->toDateString(),
        ])
        ->assertForbidden();
});

test('authorized staff can view follow-up reminders and deferred sms balance', function () {
    configureTestSmsGateway();
    Http::preventStrayRequests();
    Http::fake([
        'unify.smsgateway.center/SMSApi/account/readstatus*' => Http::response([
            'response' => [
                'status' => 'success',
                'account' => [
                    'smsBalance' => '4250',
                    'expiryDate' => '2027-12-31',
                ],
            ],
        ]),
    ]);

    $user = createAuthorizedReminderStaff();
    $tomorrow = today()->addDay();

    $patient = Patient::factory()->create([
        'name' => 'rohit sharma',
        'phone' => '+91 9876543210',
    ]);

    Appointment::factory()->create([
        'patient_id' => $patient->id,
        'follow_up_day' => $tomorrow->toDateString(),
        'follow_up_message_sent' => false,
    ]);

    $this->actingAs($user)
        ->get(route('admin.follow-up-reminders'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/FollowUpReminders')
            ->where('filters.from_date', $tomorrow->toDateString())
            ->where('filters.to_date', $tomorrow->toDateString())
            ->where('summary.total', 1)
            ->where('summary.pending_recipients', 1)
            ->where('summary.sent', 0)
            ->where('smsGatewayConfigured', true)
            ->missing('smsBalance')
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('smsBalance.configured', true)
                ->where('smsBalance.available', true)
                ->where('smsBalance.balance', '4250')
                ->where('smsBalance.expiry_date', '2027-12-31')
                ->where('smsBalance.sender_id', 'AOMCLI')
            )
        );
});

test('sending follow-up reminders deduplicates per patient and date, supports parent phone fallback, and marks appointments sent', function () {
    configureTestSmsGateway();
    Http::preventStrayRequests();
    Http::fake([
        'unify.smsgateway.center/SMSApi/send*' => Http::response([
            'status' => 'success',
            'transactionId' => 'TXN-12345',
        ]),
    ]);

    $user = createAuthorizedReminderStaff();
    $fromDate = today()->addDay();
    $toDate = today()->addDays(2);

    $parentPatient = Patient::factory()->create([
        'name' => 'Asha Patil',
        'phone' => '+919876500001',
    ]);

    $dependentPatient = Patient::factory()->create([
        'name' => 'Aarav Patil',
        'phone' => null,
        'parent_id' => $parentPatient->id,
    ]);

    $alreadySentPatient = Patient::factory()->create([
        'name' => 'Already Sent',
        'phone' => '9876500002',
    ]);

    $apt1 = Appointment::factory()->create([
        'patient_id' => $parentPatient->id,
        'appointment_order' => 1,
        'appointment_number' => '1',
        'follow_up_day' => $fromDate->toDateString(),
        'follow_up_message_sent' => false,
    ]);

    $apt2DuplicateSameDay = Appointment::factory()->create([
        'patient_id' => $parentPatient->id,
        'appointment_order' => 2,
        'appointment_number' => '2',
        'follow_up_day' => $fromDate->toDateString(),
        'follow_up_message_sent' => false,
    ]);

    $dependentApt = Appointment::factory()->create([
        'patient_id' => $dependentPatient->id,
        'appointment_order' => 3,
        'appointment_number' => '3',
        'follow_up_day' => $toDate->toDateString(),
        'follow_up_message_sent' => false,
    ]);

    $alreadySentApt = Appointment::factory()->create([
        'patient_id' => $alreadySentPatient->id,
        'appointment_order' => 4,
        'appointment_number' => '4',
        'follow_up_day' => $fromDate->toDateString(),
        'follow_up_message_sent' => true,
    ]);

    $this->actingAs($user)
        ->post(route('admin.follow-up-reminders.send'), [
            'from_date' => $fromDate->toDateString(),
            'to_date' => $toDate->toDateString(),
        ])
        ->assertRedirect(route('admin.follow-up-reminders', [
            'from_date' => $fromDate->toDateString(),
            'to_date' => $toDate->toDateString(),
        ]))
        ->assertSessionHas('toast.type', 'success');

    Http::assertSentCount(2);

    Http::assertSent(function (HttpClientRequest $request) use ($fromDate): bool {
        $expectedMsg = 'Dear Asha Patil follow-up for Aom Clinic is schedule on '.$fromDate->format('jS F Y').'. Kindly take appointment on aomclinic.in - Regards Dr. Appasaheb Waghmare.';

        return str_contains($request->url(), 'SMSApi/send')
            && $request['mobile'] === '9876500001'
            && $request['msg'] === $expectedMsg
            && $request['senderid'] === 'AOMCLI'
            && $request['dltEntityId'] === '1201159306998467057'
            && $request['dltTemplateId'] === '1207161815896327624';
    });

    Http::assertSent(function (HttpClientRequest $request) use ($toDate): bool {
        $expectedMsg = 'Dear Aarav Patil follow-up for Aom Clinic is schedule on '.$toDate->format('jS F Y').'. Kindly take appointment on aomclinic.in - Regards Dr. Appasaheb Waghmare.';

        return str_contains($request->url(), 'SMSApi/send')
            && $request['mobile'] === '9876500001'
            && $request['msg'] === $expectedMsg;
    });

    expect($apt1->fresh()->follow_up_message_sent)->toBeTrue()
        ->and($apt2DuplicateSameDay->fresh()->follow_up_message_sent)->toBeTrue()
        ->and($dependentApt->fresh()->follow_up_message_sent)->toBeTrue()
        ->and($alreadySentApt->fresh()->follow_up_message_sent)->toBeTrue();
});

test('failed sms gateway response does not mark appointments as sent', function () {
    configureTestSmsGateway();
    Http::preventStrayRequests();
    Http::fake([
        'unify.smsgateway.center/SMSApi/send*' => Http::response([
            'status' => 'error',
            'reason' => 'Insufficient balance',
        ]),
    ]);

    $user = createAuthorizedReminderStaff();
    $tomorrow = today()->addDay();

    $patient = Patient::factory()->create([
        'name' => 'Failed Case',
        'phone' => '9876543211',
    ]);

    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'follow_up_day' => $tomorrow->toDateString(),
        'follow_up_message_sent' => false,
    ]);

    $this->actingAs($user)
        ->post(route('admin.follow-up-reminders.send'), [
            'from_date' => $tomorrow->toDateString(),
            'to_date' => $tomorrow->toDateString(),
        ])
        ->assertRedirect()
        ->assertSessionHas('toast.type', 'error');

    expect($appointment->fresh()->follow_up_message_sent)->toBeFalse();
});

test('follow-up reminders validation rejects end date before start date', function () {
    $user = createAuthorizedReminderStaff();

    $this->actingAs($user)
        ->post(route('admin.follow-up-reminders.send'), [
            'from_date' => '2026-12-10',
            'to_date' => '2026-12-05',
        ])
        ->assertSessionHasErrors(['to_date']);
});

test('scheduled artisan command sends reminders for tomorrow and supports dry-run', function () {
    configureTestSmsGateway();
    Http::preventStrayRequests();
    Http::fake([
        'unify.smsgateway.center/SMSApi/send*' => Http::response([
            'status' => 'success',
            'transactionId' => 'TXN-CMD-1',
        ]),
    ]);

    $tomorrow = today()->addDay();
    $patient = Patient::factory()->create([
        'name' => 'Kiran Joshi',
        'phone' => '9988776655',
    ]);

    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'follow_up_day' => $tomorrow->toDateString(),
        'follow_up_message_sent' => false,
    ]);

    $this->artisan('follow-up:send-reminders', ['--dry-run' => true])
        ->assertSuccessful();

    Http::assertNothingSent();
    expect($appointment->fresh()->follow_up_message_sent)->toBeFalse();

    $this->artisan('follow-up:send-reminders')
        ->assertSuccessful();

    Http::assertSentCount(1);
    expect($appointment->fresh()->follow_up_message_sent)->toBeTrue();
});
