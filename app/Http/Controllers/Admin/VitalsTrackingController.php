<?php

namespace App\Http\Controllers\Admin;

use App\Events\QueueUpdated;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\AppointmentVital;
use App\Models\BookingSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class VitalsTrackingController extends Controller
{
    /**
     * Show today's appointments queue for vitals tracking.
     */
    public function index(Request $request): Response
    {
        $today = BookingSetting::clinicToday()->toDateString();

        $appointments = Appointment::query()
            ->with([
                'patient:id,parent_id,name,email,phone,country_calling_code,date_of_birth,gender,city,address',
                'patient.parent:id,phone,country_calling_code,city,address',
                'vital',
            ])
            ->onDate($today)
            ->where('status', 'pending')
            ->orderByRaw(
                "CASE slot
                    WHEN '".Appointment::SLOT_MORNING."' THEN 0
                    WHEN '".Appointment::SLOT_EVENING."' THEN 1
                    ELSE 2
                END",
            )
            ->orderBy('appointment_order')
            ->get();

        $selectedId = $request->query('selected');
        if (! $selectedId && $appointments->isNotEmpty()) {
            $selectedId = (string) $appointments->first()->id;
        }

        $selectedAppointment = null;

        if ($selectedId) {
            $selectedAppointment = $appointments->firstWhere('id', $selectedId);
            if (! $selectedAppointment) {
                $selectedAppointment = Appointment::with([
                    'patient:id,parent_id,name,email,phone,country_calling_code,date_of_birth,gender,city,address',
                    'patient.parent:id,phone,country_calling_code,city,address',
                    'vital',
                ])->find($selectedId);
            }
        }

        $transformedAppointments = $appointments->map(fn (Appointment $apt): array => [
            'id' => $apt->id,
            'patientId' => $apt->patient?->id,
            'patientName' => $apt->patient?->name ?? 'Walk-in patient',
            'gender' => $apt->patient?->gender ? str($apt->patient->gender)->headline()->toString() : null,
            'age' => $apt->patient?->date_of_birth?->age,
            'phone' => $apt->patient?->effectivePhone(),
            'session' => Appointment::sessionLabelForSlot($apt->slot),
            'appointmentNumber' => $apt->appointment_number,
            'appointmentSequence' => (int) $apt->appointment_order,
            'status' => $apt->status,
            'hasVitals' => $apt->vital !== null,
        ])->all();

        $transformedSelected = null;
        if ($selectedAppointment) {
            $transformedSelected = [
                'id' => $selectedAppointment->id,
                'patientId' => $selectedAppointment->patient?->id,
                'patientName' => $selectedAppointment->patient?->name ?? 'Walk-in patient',
                'gender' => $selectedAppointment->patient?->gender ? str($selectedAppointment->patient->gender)->headline()->toString() : null,
                'age' => $selectedAppointment->patient?->date_of_birth?->age,
                'phone' => $selectedAppointment->patient?->effectivePhone(),
                'session' => Appointment::sessionLabelForSlot($selectedAppointment->slot),
                'appointmentNumber' => $selectedAppointment->appointment_number,
                'appointmentSequence' => (int) $selectedAppointment->appointment_order,
                'status' => $selectedAppointment->status,
                'vitals' => $selectedAppointment->vital ? [
                    'temperature' => $selectedAppointment->vital->temperature,
                    'weight' => $selectedAppointment->vital->weight,
                    'blood_pressure' => $selectedAppointment->vital->blood_pressure,
                    'pulse_rate' => $selectedAppointment->vital->pulse_rate,
                    'spo2' => $selectedAppointment->vital->spo2,
                    'medical_history' => $selectedAppointment->vital->medical_history ?? [],
                    'medical_history_other' => $selectedAppointment->vital->medical_history_other ?? '',
                    'notes' => $selectedAppointment->vital->notes,
                ] : [
                    'temperature' => '',
                    'weight' => '',
                    'blood_pressure' => '',
                    'pulse_rate' => '',
                    'spo2' => '',
                    'medical_history' => [],
                    'medical_history_other' => '',
                    'notes' => '',
                ],
            ];
        }

        return Inertia::render('admin/VitalsTracking', [
            'appointments' => $transformedAppointments,
            'selectedId' => $selectedId ? (int) $selectedId : null,
            'selectedAppointment' => $transformedSelected,
            'medicalHistoryOptions' => AppointmentVital::MEDICAL_HISTORY_OPTIONS,
        ]);
    }

    /**
     * Store or update patient vitals for the appointment.
     */
    public function update(Request $request, Appointment $appointment): RedirectResponse
    {
        $validated = $request->validate([
            'temperature' => ['nullable', 'string', 'max:50'],
            'weight' => ['nullable', 'string', 'max:50'],
            'blood_pressure' => ['nullable', 'string', 'max:50'],
            'pulse_rate' => ['nullable', 'string', 'max:50'],
            'spo2' => ['nullable', 'string', 'max:50'],
            'medical_history' => ['nullable', 'array'],
            'medical_history.*' => ['string', Rule::in(AppointmentVital::MEDICAL_HISTORY_OPTIONS)],
            'medical_history_other' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $medicalHistory = array_values(array_unique($validated['medical_history'] ?? []));
        $validated['medical_history'] = $medicalHistory !== [] ? $medicalHistory : null;
        $validated['medical_history_other'] = in_array('Others', $medicalHistory, true) && filled($validated['medical_history_other'] ?? null)
            ? trim((string) $validated['medical_history_other'])
            : null;

        $appointment->vital()->updateOrCreate([], $validated);

        $sessionLabel = Appointment::sessionLabelForSlot($appointment->slot);
        broadcast(new QueueUpdated($sessionLabel, affectsPublicQueue: false, affectsBooking: false))->toOthers();

        $patientName = $appointment->patient?->name ?? 'Walk-in patient';

        return redirect()->route('admin.vitals-tracking', ['selected' => $appointment->id])->with('toast', [
            'type' => 'success',
            'message' => "Vitals updated for {$patientName}.",
        ]);
    }
}
