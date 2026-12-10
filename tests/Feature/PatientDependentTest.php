<?php

use App\Models\Patient;

test('patient-side dependents management routes are disabled because admin manages dependents', function () {
    $parent = Patient::factory()->create();
    $dependent = Patient::factory()->create(['parent_id' => $parent->id]);

    $this->actingAs($parent, 'patient')
        ->get('/care/dependents')
        ->assertNotFound();

    $this->actingAs($parent, 'patient')
        ->get('/patient/dependents')
        ->assertNotFound();

    $this->actingAs($parent, 'patient')
        ->post('/patient/dependents', [
            'name' => 'Unauthorized Dependent',
            'phone' => '9876543210',
        ])
        ->assertNotFound();

    $this->actingAs($parent, 'patient')
        ->patch("/patient/dependents/{$dependent->id}", [
            'name' => 'Updated Name',
        ])
        ->assertNotFound();
});
