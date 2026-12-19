<?php

use App\Models\ClinicSetting;
use Inertia\Testing\AssertableInertia as Assert;

test('unknown web URLs render the custom Inertia 404 Error page with clinic metadata', function () {
    ClinicSetting::query()->create([
        'clinic_name' => 'AOM Homeopathic Clinic',
        'clinic_tagline' => 'Healing Consciously',
        'phone' => '+91 98765 43210',
    ]);

    $this->get('/this-page-does-not-exist')
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Error')
            ->where('status', 404)
            ->where('requestedPath', '/this-page-does-not-exist')
            ->where('clinic.name', 'AOM Homeopathic Clinic')
            ->where('clinic.tagline', 'Healing Consciously')
            ->where('clinic.phone', '+91 98765 43210')
            ->missing('isStaffSignedIn')
        );
});

test('unknown JSON requests still receive standard 404 JSON responses', function () {
    $this->getJson('/this-api-does-not-exist')
        ->assertNotFound()
        ->assertJsonStructure(['message']);
});
