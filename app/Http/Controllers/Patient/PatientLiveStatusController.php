<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\Patient;
use App\Services\LiveQueueSnapshotService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PatientLiveStatusController extends Controller
{
    public function __construct(
        private readonly LiveQueueSnapshotService $liveQueueSnapshotService,
    ) {}

    /**
     * Show the live status board for today's appointments using the cached lean queue snapshot.
     */
    public function show(Request $request): Response
    {
        /** @var Patient|null $patient */
        $patient = $request->user('patient');
        $today = BookingSetting::clinicToday();

        $snapshot = $this->liveQueueSnapshotService->getPublicSnapshot();

        $familyIds = $patient ? $patient->manageablePatientIds() : [];
        $familyAppointments = $familyIds !== []
            ? Appointment::query()
                ->select([
                    'id',
                    'patient_id',
                    'appointment_number',
                    'appointment_order',
                    'slot',
                    'status',
                    'on_hold',
                ])
                ->with('patient:id,name')
                ->whereIn('patient_id', $familyIds)
                ->onDate($today)
                ->orderBy('appointment_order')
                ->orderBy('id')
                ->get()
            : collect();

        $familyTokensBySession = [
            'Morning' => [],
            'Evening' => [],
        ];

        foreach ($familyAppointments as $familyApt) {
            $session = Appointment::sessionLabelForSlot($familyApt->slot);
            $familyTokensBySession[$session][(string) $familyApt->appointment_number] = true;
        }

        $morningQueue = array_map(
            static fn (array $item): array => [
                'token' => $item['token'],
                'sequence' => $item['sequence'],
                'status' => $item['status'],
                'isPatient' => isset($familyTokensBySession['Morning'][$item['token']]),
            ],
            $snapshot['morningQueue'],
        );

        $eveningQueue = array_map(
            static fn (array $item): array => [
                'token' => $item['token'],
                'sequence' => $item['sequence'],
                'status' => $item['status'],
                'isPatient' => isset($familyTokensBySession['Evening'][$item['token']]),
            ],
            $snapshot['eveningQueue'],
        );

        $queueBySession = [
            'Morning' => $morningQueue,
            'Evening' => $eveningQueue,
        ];

        $patientAppointmentsToday = $familyAppointments
            ->map(function (Appointment $patientAptToday) use ($queueBySession): array {
                $session = Appointment::sessionLabelForSlot($patientAptToday->slot);
                $sessionQueue = $queueBySession[$session] ?? [];
                $token = (string) $patientAptToday->appointment_number;
                $sequence = (int) $patientAptToday->appointment_order;

                $matchedItem = collect($sessionQueue)->first(
                    fn (array $item): bool => $item['token'] === $token && $item['sequence'] === $sequence
                );

                $status = $matchedItem['status'] ?? match (true) {
                    Str::lower((string) $patientAptToday->status) === 'complete' => 'complete',
                    (bool) $patientAptToday->on_hold => 'on_hold',
                    default => 'pending',
                };

                $queuePosition = collect($sessionQueue)
                    ->filter(fn (array $item): bool => $item['status'] === 'pending' && $item['sequence'] < $sequence)
                    ->count();

                return [
                    'id' => $patientAptToday->id,
                    'patientName' => $patientAptToday->patient?->name,
                    'token' => $token,
                    'session' => $session,
                    'status' => $status,
                    'queuePosition' => $queuePosition,
                    'onHold' => (bool) $patientAptToday->on_hold,
                ];
            })
            ->values()
            ->all();

        $patientAppointmentToday = $patientAppointmentsToday[0] ?? null;

        // Set the custom root Blade file for this live layout view
        Inertia::setRootView('live');

        return Inertia::render('patient/LiveStatus', [
            'today' => $snapshot['today'],
            'todayFormatted' => $snapshot['todayFormatted'],
            'currentSession' => $snapshot['currentSession'],
            'morningTimings' => $snapshot['morningTimings'],
            'eveningTimings' => $snapshot['eveningTimings'],
            'isMorningClosed' => $snapshot['isMorningClosed'],
            'isEveningClosed' => $snapshot['isEveningClosed'],
            'isMorningRunning' => $snapshot['isMorningRunning'],
            'isEveningRunning' => $snapshot['isEveningRunning'],
            'noticeEnabled' => $snapshot['noticeEnabled'],
            'noticeText' => $snapshot['noticeText'],
            'morningRunningToken' => $snapshot['morningRunningToken'],
            'eveningRunningToken' => $snapshot['eveningRunningToken'],
            'morningQueue' => $morningQueue,
            'eveningQueue' => $eveningQueue,
            'patientAppointmentToday' => $patientAppointmentToday,
            'patientAppointmentsToday' => $patientAppointmentsToday,
        ]);
    }
}
