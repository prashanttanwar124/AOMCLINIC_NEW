<?php

use App\Models\Appointment;
use App\Models\MedicineBooking;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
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

test('follow-up reminders include medicine bookings, exclude cancelled bookings, deduplicate with appointments on the same day, and work with the scheduled command', function () {
    configureTestSmsGateway();
    Http::preventStrayRequests();
    Http::fake([
        'unify.smsgateway.center/SMSApi/send*' => Http::response([
            'status' => 'success',
            'transactionId' => 'TXN-MB-1',
        ]),
    ]);

    $user = createAuthorizedReminderStaff();
    $tomorrow = today()->addDay();

    $patientWithBoth = Patient::factory()->create([
        'name' => 'Sunita More',
        'phone' => '9876540001',
    ]);

    $parent = Patient::factory()->create([
        'name' => 'Rajesh More',
        'phone' => '9876540002',
    ]);

    $dependent = Patient::factory()->create([
        'name' => 'Meera More',
        'phone' => null,
        'parent_id' => $parent->id,
    ]);

    $cancelledPatient = Patient::factory()->create([
        'name' => 'Cancelled Case',
        'phone' => '9876540003',
    ]);

    $appointment = Appointment::factory()->create([
        'patient_id' => $patientWithBoth->id,
        'follow_up_day' => $tomorrow->toDateString(),
        'follow_up_message_sent' => false,
    ]);

    $sameDayBooking = MedicineBooking::factory()->ready()->create([
        'patient_id' => $patientWithBoth->id,
        'follow_up_date' => $tomorrow->toDateString(),
        'follow_up_message_sent' => false,
    ]);

    $dependentBooking = MedicineBooking::factory()->completed()->create([
        'patient_id' => $dependent->id,
        'follow_up_date' => $tomorrow->toDateString(),
        'follow_up_message_sent' => false,
    ]);

    $cancelledBooking = MedicineBooking::factory()->create([
        'patient_id' => $cancelledPatient->id,
        'status' => MedicineBooking::STATUS_CANCELLED,
        'follow_up_date' => $tomorrow->toDateString(),
        'follow_up_message_sent' => false,
    ]);

    // Page lists 3 rows (appointment + 2 active/completed medicine bookings; cancelled excluded) and deduplicates to 2 SMS recipients
    $this->actingAs($user)
        ->get(route('admin.follow-up-reminders', [
            'from_date' => $tomorrow->toDateString(),
            'to_date' => $tomorrow->toDateString(),
        ]))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/FollowUpReminders')
            ->where('summary.total', 3)
            ->where('summary.pending', 3)
            ->where('summary.pending_recipients', 2)
            ->where('summary.sent', 0)
            ->has('appointments', 3)
        );

    // Dry-run does not send or mutate
    $this->artisan('follow-up:send-reminders', ['--dry-run' => true])
        ->assertSuccessful();

    Http::assertNothingSent();
    expect($sameDayBooking->fresh()->follow_up_message_sent)->toBeFalse()
        ->and($dependentBooking->fresh()->follow_up_message_sent)->toBeFalse();

    // Live send sends 2 SMS (1 deduplicated for Sunita, 1 via parent phone for Meera) and marks all non-cancelled records sent
    $this->artisan('follow-up:send-reminders')
        ->assertSuccessful();

    Http::assertSentCount(2);

    Http::assertSent(fn (HttpClientRequest $request): bool => str_contains($request->url(), 'SMSApi/send')
        && $request['mobile'] === '9876540001'
        && str_contains($request['msg'], 'Dear Sunita More follow-up'));

    Http::assertSent(fn (HttpClientRequest $request): bool => str_contains($request->url(), 'SMSApi/send')
        && $request['mobile'] === '9876540002'
        && str_contains($request['msg'], 'Dear Meera More follow-up'));

    expect($appointment->fresh()->follow_up_message_sent)->toBeTrue()
        ->and($sameDayBooking->fresh()->follow_up_message_sent)->toBeTrue()
        ->and($dependentBooking->fresh()->follow_up_message_sent)->toBeTrue()
        ->and($cancelledBooking->fresh()->follow_up_message_sent)->toBeFalse();
});

test('blocked appointments and medicine bookings are excluded from pending counts and skipped by manual and scheduled sms sends', function () {
    configureTestSmsGateway();
    Http::preventStrayRequests();
    Http::fake([
        'unify.smsgateway.center/SMSApi/send*' => Http::response([
            'status' => 'success',
            'transactionId' => 'TXN-BLK-1',
        ]),
    ]);

    $user = createAuthorizedReminderStaff();
    $tomorrow = today()->addDay();

    $blockedAptPatient = Patient::factory()->create([
        'name' => 'Blocked Apt Patient',
        'phone' => '9876550001',
    ]);

    $blockedBookingPatient = Patient::factory()->create([
        'name' => 'Blocked Med Patient',
        'phone' => '9876550002',
    ]);

    $partialPatient = Patient::factory()->create([
        'name' => 'Partial Block Patient',
        'phone' => '9876550003',
    ]);

    $blockedApt = Appointment::factory()->create([
        'patient_id' => $blockedAptPatient->id,
        'follow_up_day' => $tomorrow->toDateString(),
        'follow_up_message_sent' => false,
        'follow_up_reminder_blocked' => true,
    ]);

    $blockedBooking = MedicineBooking::factory()->ready()->create([
        'patient_id' => $blockedBookingPatient->id,
        'follow_up_date' => $tomorrow->toDateString(),
        'follow_up_message_sent' => false,
        'follow_up_reminder_blocked' => true,
    ]);

    // Same patient has a blocked appointment AND an unblocked medicine booking on the same day
    $partialBlockedApt = Appointment::factory()->create([
        'patient_id' => $partialPatient->id,
        'follow_up_day' => $tomorrow->toDateString(),
        'follow_up_message_sent' => false,
        'follow_up_reminder_blocked' => true,
    ]);

    $partialAllowedBooking = MedicineBooking::factory()->completed()->create([
        'patient_id' => $partialPatient->id,
        'follow_up_date' => $tomorrow->toDateString(),
        'follow_up_message_sent' => false,
        'follow_up_reminder_blocked' => false,
    ]);

    $this->actingAs($user)
        ->get(route('admin.follow-up-reminders', [
            'from_date' => $tomorrow->toDateString(),
            'to_date' => $tomorrow->toDateString(),
        ]))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.total', 4)
            ->where('summary.blocked', 3)
            ->where('summary.pending', 1)
            ->where('summary.pending_recipients', 1)
            ->where('summary.sent', 0)
        );

    // Send via scheduled command: only 1 SMS sent (for Partial Block Patient's unblocked medicine booking)
    $this->artisan('follow-up:send-reminders')
        ->assertSuccessful();

    Http::assertSentCount(1);
    Http::assertSent(fn (HttpClientRequest $request): bool => str_contains($request->url(), 'SMSApi/send')
        && $request['mobile'] === '9876550003');

    expect($blockedApt->fresh()->follow_up_message_sent)->toBeFalse()
        ->and($blockedBooking->fresh()->follow_up_message_sent)->toBeFalse()
        ->and($partialBlockedApt->fresh()->follow_up_message_sent)->toBeFalse()
        ->and($partialAllowedBooking->fresh()->follow_up_message_sent)->toBeTrue();
});

test('authorized staff can block and unblock appointment and medicine booking reminders from follow-up reminders page, but cannot block already sent ones', function () {
    $user = createAuthorizedReminderStaff();
    $unauthorized = User::factory()->withoutRoles()->create();
    $unauthorized->givePermissionTo(Permission::findOrCreate('access admin panel', 'web'));

    $patient = Patient::factory()->create(['name' => 'Anil Kulkarni', 'phone' => '9876560001']);
    $tomorrow = today()->addDay();

    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'follow_up_day' => $tomorrow->toDateString(),
        'follow_up_message_sent' => false,
        'follow_up_reminder_blocked' => false,
    ]);

    $medicineBooking = MedicineBooking::factory()->ready()->create([
        'patient_id' => $patient->id,
        'follow_up_date' => $tomorrow->toDateString(),
        'follow_up_message_sent' => false,
        'follow_up_reminder_blocked' => false,
    ]);

    $sentAppointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'follow_up_day' => $tomorrow->toDateString(),
        'follow_up_message_sent' => true,
        'follow_up_reminder_blocked' => false,
    ]);

    // Permission check
    $this->actingAs($unauthorized)
        ->patch(route('admin.follow-up-reminders.toggle-block', ['source' => 'appointment', 'recordId' => $appointment->id]), [
            'blocked' => true,
        ])
        ->assertForbidden();

    // Block and unblock appointment
    $this->actingAs($user)
        ->patch(route('admin.follow-up-reminders.toggle-block', ['source' => 'appointment', 'recordId' => $appointment->id]), [
            'blocked' => true,
        ])
        ->assertRedirect()
        ->assertSessionHas('toast.type', 'info');

    expect($appointment->fresh()->follow_up_reminder_blocked)->toBeTrue();

    $this->actingAs($user)
        ->patch(route('admin.follow-up-reminders.toggle-block', ['source' => 'appointment', 'recordId' => $appointment->id]), [
            'blocked' => false,
        ])
        ->assertRedirect();

    expect($appointment->fresh()->follow_up_reminder_blocked)->toBeFalse();

    // Block medicine booking
    $this->actingAs($user)
        ->patch(route('admin.follow-up-reminders.toggle-block', ['source' => 'medicine_booking', 'recordId' => $medicineBooking->id]), [
            'blocked' => true,
        ])
        ->assertRedirect();

    expect($medicineBooking->fresh()->follow_up_reminder_blocked)->toBeTrue();

    // Already-sent appointment cannot be blocked
    $this->actingAs($user)
        ->patch(route('admin.follow-up-reminders.toggle-block', ['source' => 'appointment', 'recordId' => $sentAppointment->id]), [
            'blocked' => true,
        ])
        ->assertRedirect()
        ->assertSessionHas('toast.type', 'warn');

    expect($sentAppointment->fresh()->follow_up_reminder_blocked)->toBeFalse();

    // Saving follow_up_reminder_blocked via Appointment Details update route also persists
    $this->actingAs($user)
        ->patchJson(route('booking.update', $appointment), [
            'chief_complaint' => 'Headache',
            'present_complaint' => 'Migraine since 2 days',
            'treatment' => 'Head - pain frontal',
            'medication_instructions' => '4 pills twice daily',
            'amount' => 300,
            'days_prescription' => 15,
            'follow_up_day' => $tomorrow->toDateString(),
            'follow_up_reminder_blocked' => true,
            'medicines' => [
                ['id' => 'BELLADONNA | 200C | 2 dram', 'label' => 'BELLADONNA | 200C | 2 dram', 'quantity' => 1],
            ],
        ])
        ->assertSuccessful();

    expect($appointment->fresh()->follow_up_reminder_blocked)->toBeTrue();

    // Clearing follow_up_day removes it cleanly and resets follow_up_message_sent
    $this->actingAs($user)
        ->patchJson(route('booking.update', $sentAppointment), [
            'chief_complaint' => 'Headache',
            'present_complaint' => 'Recovered',
            'treatment' => 'Generalities - convalescence',
            'medication_instructions' => 'Stop medicines',
            'amount' => 0,
            'days_prescription' => 0,
            'follow_up_day' => null,
            'follow_up_reminder_blocked' => false,
            'medicines' => [
                ['id' => 'BELLADONNA | 200C | 2 dram', 'label' => 'BELLADONNA | 200C | 2 dram', 'quantity' => 1],
            ],
        ])
        ->assertSuccessful();

    expect($sentAppointment->fresh()->follow_up_day)->toBeNull()
        ->and($sentAppointment->fresh()->follow_up_message_sent)->toBeFalse();
});

test('follow-up reminders validation rejects date ranges exceeding 31 days and accepts up to 31 days', function () {
    configureTestSmsGateway();
    Http::preventStrayRequests();
    Http::fake();

    $user = createAuthorizedReminderStaff();

    $this->actingAs($user)
        ->post(route('admin.follow-up-reminders.send'), [
            'from_date' => '2026-12-01',
            'to_date' => '2027-01-02',
        ])
        ->assertSessionHasErrors(['to_date']);

    $this->actingAs($user)
        ->post(route('admin.follow-up-reminders.send'), [
            'from_date' => '2026-01-01',
            'to_date' => '2028-12-31',
        ])
        ->assertSessionHasErrors(['to_date']);

    $this->actingAs($user)
        ->post(route('admin.follow-up-reminders.send'), [
            'from_date' => '2026-12-01',
            'to_date' => '2027-01-01',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
});

test('concurrent follow-up reminder send is rejected by cache lock without sending duplicate SMS', function () {
    configureTestSmsGateway();
    Http::preventStrayRequests();
    Http::fake();

    $user = createAuthorizedReminderStaff();
    $tomorrow = today()->addDay();

    $patient = Patient::factory()->create([
        'name' => 'Locked Case',
        'phone' => '9876569999',
    ]);

    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'follow_up_day' => $tomorrow->toDateString(),
        'follow_up_message_sent' => false,
    ]);

    $lock = Cache::lock('follow-up-reminders:send', 300);
    expect($lock->get())->toBeTrue();

    try {
        $this->actingAs($user)
            ->post(route('admin.follow-up-reminders.send'), [
                'from_date' => $tomorrow->toDateString(),
                'to_date' => $tomorrow->toDateString(),
            ])
            ->assertRedirect()
            ->assertSessionHas('toast.type', 'error');

        Http::assertNothingSent();
        expect($appointment->fresh()->follow_up_message_sent)->toBeFalse();

        // Dry run preview is still allowed while live send lock is held
        $this->artisan('follow-up:send-reminders', ['--dry-run' => true])
            ->assertSuccessful();
    } finally {
        $lock->release();
    }
});

test('HTML 200 error response from SMS gateway is rejected and does not mark follow-up appointments as sent', function () {
    configureTestSmsGateway();
    Http::preventStrayRequests();
    Http::fake([
        'unify.smsgateway.center/SMSApi/send*' => Http::response(
            '<html><body>Service Temporarily Unavailable</body></html>',
            200,
            ['Content-Type' => 'text/html'],
        ),
    ]);

    $user = createAuthorizedReminderStaff();
    $tomorrow = today()->addDay();

    $patient = Patient::factory()->create([
        'name' => 'Html Failure Case',
        'phone' => '9876568888',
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

    Http::assertSent(fn (HttpClientRequest $request): bool => $request->method() === 'POST' && $request->isForm());
    expect($appointment->fresh()->follow_up_message_sent)->toBeFalse();
});

test('scheduled follow-up command uses clinic IST timezone even when app timezone is UTC', function () {
    configureTestSmsGateway();
    Http::preventStrayRequests();
    Http::fake([
        'unify.smsgateway.center/SMSApi/send*' => Http::response([
            'status' => 'success',
            'transactionId' => 'TXN-IST-1',
        ]),
    ]);

    config(['app.timezone' => 'UTC']);
    // 2026-12-10 19:30 UTC is 2026-12-11 01:00 Asia/Kolkata -> clinic tomorrow is 2026-12-12
    $this->travelTo(CarbonImmutable::parse('2026-12-10 19:30:00', 'UTC'));

    $utcTomorrowPatient = Patient::factory()->create([
        'name' => 'Utc Tomorrow Patient',
        'phone' => '9876570001',
    ]);
    $istTomorrowPatient = Patient::factory()->create([
        'name' => 'Ist Tomorrow Patient',
        'phone' => '9876570002',
    ]);

    $utcTomorrowAppointment = Appointment::factory()->create([
        'patient_id' => $utcTomorrowPatient->id,
        'appointment_date' => '2026-12-01',
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 1,
        'appointment_number' => '1',
        'follow_up_day' => '2026-12-11',
        'follow_up_message_sent' => false,
    ]);
    $istTomorrowAppointment = Appointment::factory()->create([
        'patient_id' => $istTomorrowPatient->id,
        'appointment_date' => '2026-12-01',
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 2,
        'appointment_number' => '2',
        'follow_up_day' => '2026-12-12',
        'follow_up_message_sent' => false,
    ]);

    $this->artisan('follow-up:send-reminders')
        ->assertSuccessful();

    Http::assertSentCount(1);
    Http::assertSent(fn (HttpClientRequest $request): bool => $request['mobile'] === '9876570002');

    expect($utcTomorrowAppointment->fresh()->follow_up_message_sent)->toBeFalse()
        ->and($istTomorrowAppointment->fresh()->follow_up_message_sent)->toBeTrue();
});
