<?php

use App\Events\IntercomMessageAcknowledged;
use App\Events\IntercomMessageSent;
use App\Http\Controllers\Admin\IntercomMessageController;
use App\Models\BookingSetting;
use App\Models\IntercomMessage;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

test('guests and patients cannot access intercom endpoints', function () {
    $message = IntercomMessage::factory()->create();

    $this->get(route('admin.intercom.index'))->assertRedirect(route('login'));
    $this->post(route('admin.intercom.store'), ['body' => 'Hello'])->assertRedirect(route('login'));
    $this->patch(route('admin.intercom.acknowledge', $message))->assertRedirect(route('login'));

    $patient = Patient::factory()->create();

    $this->actingAs($patient, 'patient')->get(route('admin.intercom.index'))->assertForbidden();
    $this->actingAs($patient, 'patient')->post(route('admin.intercom.store'), ['body' => 'Hello'])->assertForbidden();
    $this->actingAs($patient, 'patient')->patch(route('admin.intercom.acknowledge', $message))->assertForbidden();
});

test('users without access admin panel permission are forbidden from intercom endpoints', function () {
    $unprivileged = User::factory()->withoutRoles()->create();
    $message = IntercomMessage::factory()->create();

    $this->actingAs($unprivileged)->getJson(route('admin.intercom.index'))->assertForbidden();
    $this->actingAs($unprivileged)->postJson(route('admin.intercom.store'), ['body' => 'Hello'])->assertForbidden();
    $this->actingAs($unprivileged)->patchJson(route('admin.intercom.acknowledge', $message))->assertForbidden();
});

test('all clinic staff roles can access intercom endpoints after seeding', function (string $roleName) {
    $this->seed(RoleAndPermissionSeeder::class);

    $user = User::factory()->withoutRoles()->create();
    $user->assignRole(Role::findByName($roleName, 'web'));

    $this->actingAs($user)->getJson(route('admin.intercom.index'))->assertSuccessful();
})->with([
    'doctor',
    'reception',
    'pharmacy',
    'staff',
    'admin',
]);

test('private clinic-intercom broadcast channel authorizes only users with access admin panel', function () {
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-reverb-key',
        'broadcasting.connections.reverb.secret' => 'test-reverb-secret',
        'broadcasting.connections.reverb.app_id' => 'test-reverb-app',
    ]);

    app(BroadcastManager::class)->purge('reverb');
    require base_path('routes/channels.php');

    $doctor = User::factory()->withRole('doctor')->create();
    $unprivileged = User::factory()->withoutRoles()->create();
    $patient = Patient::factory()->create();

    $this->actingAs($doctor)
        ->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-clinic-intercom',
        ])
        ->assertSuccessful()
        ->assertJsonStructure(['auth']);

    $this->actingAs($unprivileged)
        ->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-clinic-intercom',
        ])
        ->assertForbidden();

    $this->actingAs($patient, 'patient')
        ->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-clinic-intercom',
        ])
        ->assertForbidden();

    $this->postJson('/broadcasting/auth', [
        'socket_id' => '1234.5678',
        'channel_name' => 'private-clinic-intercom',
    ])->assertForbidden();
});

test('intercom index returns today IST shift messages by default and reveals older messages when requested', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-03 10:15:00', BookingSetting::CLINIC_TIMEZONE));

    $doctor = User::factory()->withRole('doctor')->create(['name' => 'Dr. Sharma']);
    $reception = User::factory()->withRole('reception')->create(['name' => 'Neha Desk']);

    $yesterdayLastMinute = IntercomMessage::factory()->create([
        'sender_id' => $reception->id,
        'sender_name' => $reception->name,
        'sender_role' => 'reception',
        'body' => 'Yesterday closing note',
        'created_at' => CarbonImmutable::parse('2026-12-02 23:55:00', BookingSetting::CLINIC_TIMEZONE)
            ->setTimezone(config('app.timezone')),
    ]);

    $todayMorning = IntercomMessage::factory()->create([
        'sender_id' => $doctor->id,
        'sender_name' => $doctor->name,
        'sender_role' => 'doctor',
        'body' => 'Send Next Patient',
        'created_at' => CarbonImmutable::parse('2026-12-03 00:05:00', BookingSetting::CLINIC_TIMEZONE)
            ->setTimezone(config('app.timezone')),
    ]);

    $todayLater = IntercomMessage::factory()->create([
        'sender_id' => $reception->id,
        'sender_name' => $reception->name,
        'sender_role' => 'reception',
        'body' => 'Priority Patient?',
        'created_at' => CarbonImmutable::parse('2026-12-03 09:30:00', BookingSetting::CLINIC_TIMEZONE)
            ->setTimezone(config('app.timezone')),
    ]);

    $defaultResponse = $this->actingAs($doctor)->getJson(route('admin.intercom.index'));

    $defaultResponse->assertSuccessful()
        ->assertJsonPath('hasOlder', true)
        ->assertJsonPath('todayDate', '2026-12-03')
        ->assertJsonCount(2, 'messages')
        ->assertJsonCount(0, 'olderMessages')
        ->assertJsonPath('messages.0.id', $todayMorning->id)
        ->assertJsonPath('messages.1.id', $todayLater->id);

    $withOlderResponse = $this->actingAs($doctor)->getJson(route('admin.intercom.index', ['include_older' => 1]));

    $withOlderResponse->assertSuccessful()
        ->assertJsonPath('hasOlder', true)
        ->assertJsonCount(2, 'messages')
        ->assertJsonCount(1, 'olderMessages')
        ->assertJsonPath('olderMessages.0.id', $yesterdayLastMinute->id)
        ->assertJsonPath('olderMessages.0.isToday', false)
        ->assertJsonPath('messages.0.isToday', true);
});

test('intercom index reports hasOlder false when only today messages exist', function () {
    $staff = User::factory()->withRole('staff')->create();

    IntercomMessage::factory()->create([
        'sender_id' => $staff->id,
        'sender_name' => $staff->name,
        'sender_role' => 'staff',
        'body' => 'Today only message',
    ]);

    $this->actingAs($staff)
        ->getJson(route('admin.intercom.index'))
        ->assertSuccessful()
        ->assertJsonPath('hasOlder', false)
        ->assertJsonCount(1, 'messages');
});

test('sending an intercom message defaults target_role to all, resolves role priority, and broadcasts event', function () {
    Event::fake([IntercomMessageSent::class]);

    $doctorAdmin = User::factory()->withRole('admin')->create(['name' => 'Dr. Mehta']);
    $doctorRole = Role::findOrCreate('doctor', 'web');
    $doctorAdmin->assignRole($doctorRole);

    $response = $this->actingAs($doctorAdmin)->postJson(route('admin.intercom.store'), [
        'body' => '  Call Staff Inside  ',
        'kind' => 'ping',
    ]);

    $response->assertCreated()
        ->assertJsonPath('message.senderName', 'Dr. Mehta')
        ->assertJsonPath('message.senderRole', 'doctor')
        ->assertJsonPath('message.targetRole', 'all')
        ->assertJsonPath('message.kind', 'ping')
        ->assertJsonPath('message.body', 'Call Staff Inside');

    $this->assertDatabaseHas('intercom_messages', [
        'sender_id' => $doctorAdmin->id,
        'sender_role' => 'doctor',
        'target_role' => 'all',
        'kind' => 'ping',
        'body' => 'Call Staff Inside',
    ]);

    Event::assertDispatched(IntercomMessageSent::class, function (IntercomMessageSent $event): bool {
        $channels = $event->broadcastOn();

        return $channels[0] instanceof PrivateChannel
            && $channels[0]->name === 'private-clinic-intercom'
            && $event->broadcastWith()['message']['targetRole'] === 'all'
            && $event->broadcastWith()['message']['body'] === 'Call Staff Inside';
    });
});

test('intercom supports targeted messages for doctor, reception, and pharmacy', function (string $targetRole) {
    Event::fake([IntercomMessageSent::class]);

    $user = User::factory()->withRole('doctor')->create();

    $response = $this->actingAs($user)->postJson(route('admin.intercom.store'), [
        'body' => "Alert for {$targetRole}",
        'target_role' => $targetRole,
        'kind' => 'ping',
    ]);

    $response->assertCreated()
        ->assertJsonPath('message.targetRole', $targetRole);

    Event::assertDispatched(IntercomMessageSent::class, function (IntercomMessageSent $event) use ($targetRole): bool {
        return $event->broadcastWith()['message']['targetRole'] === $targetRole;
    });
})->with([
    'all',
    'doctor',
    'reception',
    'pharmacy',
]);

test('intercom message validation rejects empty body, oversized body, invalid target, and invalid kind', function (array $payload, string $errorField) {
    $staff = User::factory()->withRole('staff')->create();

    $this->actingAs($staff)
        ->postJson(route('admin.intercom.store'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($errorField);
})->with([
    'empty body' => [['body' => '   '], 'body'],
    'body too long' => [['body' => str_repeat('a', 501)], 'body'],
    'invalid target' => [['body' => 'Hello', 'target_role' => 'patient'], 'target_role'],
    'unknown target' => [['body' => 'Hello', 'target_role' => 'security'], 'target_role'],
    'invalid kind' => [['body' => 'Hello', 'kind' => 'invalid-kind'], 'kind'],
]);

test('staff can acknowledge an intercom message once and broadcast Coming / Done in real time', function () {
    Event::fake([IntercomMessageAcknowledged::class]);

    $doctor = User::factory()->withRole('doctor')->create(['name' => 'Dr. Rao']);
    $reception = User::factory()->withRole('reception')->create(['name' => 'Priya Front']);
    $pharmacy = User::factory()->withRole('pharmacy')->create(['name' => 'Amit Meds']);

    $message = IntercomMessage::factory()->create([
        'sender_id' => $doctor->id,
        'sender_name' => $doctor->name,
        'sender_role' => 'doctor',
        'target_role' => 'reception',
        'kind' => 'ping',
        'body' => 'Send Next Patient',
    ]);

    $firstAck = $this->actingAs($reception)
        ->patchJson(route('admin.intercom.acknowledge', $message));

    $firstAck->assertSuccessful()
        ->assertJsonPath('message.acknowledgedById', $reception->id)
        ->assertJsonPath('message.acknowledgedByName', 'Priya Front')
        ->assertJsonPath('message.acknowledgedByRole', 'reception');

    expect($firstAck->json('message.acknowledgedAt'))->not->toBeNull();

    Event::assertDispatchedTimes(IntercomMessageAcknowledged::class, 1);
    Event::assertDispatched(IntercomMessageAcknowledged::class, function (IntercomMessageAcknowledged $event) use ($message, $reception): bool {
        $channels = $event->broadcastOn();

        return $channels[0] instanceof PrivateChannel
            && $channels[0]->name === 'private-clinic-intercom'
            && $event->broadcastWith()['message']['id'] === $message->id
            && $event->broadcastWith()['message']['acknowledgedById'] === $reception->id;
    });

    // Second acknowledgement is idempotent and does not overwrite or re-broadcast
    $secondAck = $this->actingAs($pharmacy)
        ->patchJson(route('admin.intercom.acknowledge', $message));

    $secondAck->assertSuccessful()
        ->assertJsonPath('message.acknowledgedById', $reception->id)
        ->assertJsonPath('message.acknowledgedByName', 'Priya Front');

    Event::assertDispatchedTimes(IntercomMessageAcknowledged::class, 1);
});

test('concurrent acknowledge requests with stale hydrated models preserve first acknowledger and dispatch once', function () {
    Event::fake([IntercomMessageAcknowledged::class]);

    $doctor = User::factory()->withRole('doctor')->create(['name' => 'Dr. Rao']);
    $reception = User::factory()->withRole('reception')->create(['name' => 'Priya Front']);
    $pharmacy = User::factory()->withRole('pharmacy')->create(['name' => 'Amit Meds']);

    $message = IntercomMessage::factory()->create([
        'sender_id' => $doctor->id,
        'sender_name' => $doctor->name,
        'sender_role' => 'doctor',
        'target_role' => 'all',
        'kind' => 'ping',
        'body' => 'Call Staff Inside',
    ]);

    $staleModelA = IntercomMessage::query()->findOrFail($message->id);
    $staleModelB = IntercomMessage::query()->findOrFail($message->id);

    $requestA = Request::create(route('admin.intercom.acknowledge', $message), 'PATCH');
    $requestA->setUserResolver(fn (): User => $reception);

    $requestB = Request::create(route('admin.intercom.acknowledge', $message), 'PATCH');
    $requestB->setUserResolver(fn (): User => $pharmacy);

    $controller = app(IntercomMessageController::class);

    $responseA = $controller->acknowledge($requestA, $staleModelA);
    $responseB = $controller->acknowledge($requestB, $staleModelB);

    expect($responseA->getData(true)['message']['acknowledgedById'])->toBe($reception->id)
        ->and($responseA->getData(true)['message']['acknowledgedByName'])->toBe('Priya Front')
        ->and($responseB->getData(true)['message']['acknowledgedById'])->toBe($reception->id)
        ->and($responseB->getData(true)['message']['acknowledgedByName'])->toBe('Priya Front')
        ->and($message->fresh()->acknowledged_by_id)->toBe($reception->id)
        ->and($message->fresh()->acknowledged_by_name)->toBe('Priya Front');

    Event::assertDispatchedTimes(IntercomMessageAcknowledged::class, 1);
});

test('todayShift includes fractional-second IST end-of-day timestamps and toPayload does not mutate created_at timezone', function () {
    $previousAppTimezone = (string) config('app.timezone');
    $previousPhpTimezone = date_default_timezone_get();

    config(['app.timezone' => 'UTC']);
    date_default_timezone_set('UTC');

    try {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 10:15:00', BookingSetting::CLINIC_TIMEZONE));

        $staff = User::factory()->withRole('staff')->create(['name' => 'Clinic Desk']);

        $yesterdayFractionalUtc = CarbonImmutable::parse('2026-12-02 23:59:59.500000', BookingSetting::CLINIC_TIMEZONE)
            ->setTimezone('UTC')
            ->format('Y-m-d H:i:s.u');

        $todayFractionalUtc = CarbonImmutable::parse('2026-12-03 23:59:59.500000', BookingSetting::CLINIC_TIMEZONE)
            ->setTimezone('UTC')
            ->format('Y-m-d H:i:s.u');

        DB::table('intercom_messages')->insert([
            [
                'sender_id' => $staff->id,
                'sender_name' => $staff->name,
                'sender_role' => 'staff',
                'target_role' => 'all',
                'kind' => 'custom',
                'body' => 'Yesterday fractional end-of-day',
                'created_at' => $yesterdayFractionalUtc,
                'updated_at' => $yesterdayFractionalUtc,
            ],
            [
                'sender_id' => $staff->id,
                'sender_name' => $staff->name,
                'sender_role' => 'staff',
                'target_role' => 'all',
                'kind' => 'custom',
                'body' => 'Today fractional end-of-day',
                'created_at' => $todayFractionalUtc,
                'updated_at' => $todayFractionalUtc,
            ],
        ]);

        expect(IntercomMessage::query()->todayShift()->pluck('body')->all())
            ->toBe(['Today fractional end-of-day'])
            ->and(IntercomMessage::query()->beforeTodayShift()->pluck('body')->all())
            ->toBe(['Yesterday fractional end-of-day']);

        $todayMessage = IntercomMessage::query()->todayShift()->firstOrFail();
        $originalTimezone = $todayMessage->created_at?->timezoneName;
        $payload = $todayMessage->toPayload();

        expect($payload['isToday'])->toBeTrue()
            ->and($payload['timeLabel'])->toBe('11:59 PM')
            ->and($payload['dateLabel'])->toBe('03 Dec 2026')
            ->and($originalTimezone)->toBe('UTC')
            ->and($todayMessage->created_at?->timezoneName)->toBe('UTC');
    } finally {
        config(['app.timezone' => $previousAppTimezone]);
        date_default_timezone_set($previousPhpTimezone);
    }
});

test('inertia shared auth props expose clinic roles and permissions for intercom UI routing', function (string $roleName) {
    $user = User::factory()->withRole($roleName)->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.roles', fn ($roles): bool => collect($roles)->contains($roleName))
            ->where('auth.permissions', fn ($perms): bool => collect($perms)->contains('access admin panel'))
        );
})->with([
    'doctor',
    'reception',
    'pharmacy',
    'staff',
]);

test('role controller protects doctor, reception, and pharmacy core roles from rename and deletion', function (string $protectedRoleName) {
    $this->seed(RoleAndPermissionSeeder::class);

    $admin = User::factory()->withRole('admin')->create();
    $protectedRole = Role::findByName($protectedRoleName, 'web');

    $this->actingAs($admin)
        ->patch(route('admin.roles.update', $protectedRole), [
            'name' => "{$protectedRoleName}_renamed",
            'permissions' => ['access admin panel', 'manage patients'],
        ])
        ->assertRedirect();

    expect($protectedRole->fresh()->name)->toBe($protectedRoleName);

    $this->actingAs($admin)
        ->delete(route('admin.roles.destroy', $protectedRole))
        ->assertRedirect();

    expect(Role::where('name', $protectedRoleName)->exists())->toBeTrue();
})->with([
    'doctor',
    'reception',
    'pharmacy',
    'staff',
    'admin',
]);

test('admin pages render a csrf-token meta tag for private intercom channel authentication', function () {
    $staff = User::factory()->withRole('reception')->create();

    $response = $this->actingAs($staff)->get(route('dashboard'));

    $response->assertOk()
        ->assertSee('<meta name="csrf-token"', false);
});
