<?php

use App\Models\ClinicSetting;
use Inertia\Testing\AssertableInertia as Assert;

test('returns a successful response with Open Graph preview tags', function () {
    ClinicSetting::query()->create([
        'clinic_name' => 'AOM Clinic',
        'tagline' => 'Healing Consciously',
        'doctor_name' => 'Dr. Rajendra S. Sisodiya',
    ]);

    $response = $this->get(route('home'));

    $expectedOgImage = url('/og-image.png?v=1');

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Welcome'))
        ->assertSee('property="og:title" content="AOM Clinic · Healing Consciously"', false)
        ->assertSee('property="og:site_name" content="AOM Clinic"', false)
        ->assertSee("property=\"og:image\" content=\"{$expectedOgImage}\"", false)
        ->assertSee('property="og:image:width" content="1200"', false)
        ->assertSee('property="og:image:height" content="630"', false)
        ->assertSee('name="twitter:card" content="summary_large_image"', false);

    $ogImagePath = public_path('og-image.png');
    expect(file_exists($ogImagePath))->toBeTrue()
        ->and(filesize($ogImagePath))->toBeLessThan(300 * 1024);
});

test('uses ClinicConnect metadata on staff login page', function () {
    $expectedOgImage = url('/og-image.png?v=1');

    $response = $this->get(route('login'));

    $response->assertOk()
        ->assertSee('property="og:site_name" content="ClinicConnect"', false)
        ->assertSee('property="og:title" content="Staff Sign In · ClinicConnect"', false)
        ->assertSee("property=\"og:image\" content=\"{$expectedOgImage}\"", false);
});
