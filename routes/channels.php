<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('clinic-intercom', function (mixed $user): bool {
    return $user instanceof User && $user->can('access admin panel');
});

Broadcast::channel('admin.medicine-bookings', function (mixed $user): bool {
    return $user instanceof User && $user->can('manage patients');
});
