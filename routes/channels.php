<?php

use App\Models\MedicineBooking;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function (mixed $user, mixed $id): bool {
    return $user instanceof User && (int) $user->id === (int) $id;
});

Broadcast::channel('clinic-intercom', function (mixed $user): bool {
    return $user instanceof User && $user->can('access admin panel');
});

Broadcast::channel('admin.live-display', function (mixed $user): bool {
    return $user instanceof User && $user->can('access admin panel');
});

Broadcast::channel('admin.medicine-bookings', function (mixed $user): bool {
    return $user instanceof User && $user->can('manage patients');
});

Broadcast::channel('patient.medicine-bookings.{channelToken}', function (mixed $user, string $channelToken): bool {
    return $user instanceof Patient
        && hash_equals(MedicineBooking::familyChannelToken((int) $user->id), $channelToken);
}, ['guards' => ['patient']]);
