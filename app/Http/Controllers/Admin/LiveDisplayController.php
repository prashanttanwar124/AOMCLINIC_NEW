<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BookingSetting;
use App\Models\ClinicSetting;
use App\Models\User;
use App\Services\LiveQueueSnapshotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LiveDisplayController extends Controller
{
    public function __construct(
        private readonly LiveQueueSnapshotService $liveQueueSnapshotService,
    ) {}

    /**
     * Render the Admin Waiting-Room TV / Kiosk Display using the cached zero-PHI queue snapshot.
     */
    public function __invoke(Request $request): Response
    {
        $staff = $request->user('web');
        abort_unless($staff instanceof User && $staff->can('access admin panel'), 403);

        $snapshot = $this->liveQueueSnapshotService->getPublicSnapshot();
        $clinic = ClinicSetting::current();

        Inertia::setRootView('live');

        return Inertia::render('admin/LiveDisplay', [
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
            'morningQueue' => $snapshot['morningQueue'],
            'eveningQueue' => $snapshot['eveningQueue'],
            'walkInPin' => BookingSetting::currentWalkInPin(),
            'walkInUrl' => route('patient.walk-in'),
            'clinicDisplay' => [
                'name' => trim((string) ($clinic->clinic_name ?? '')) ?: config('app.name', 'ClinicConnect'),
                'tagline' => $clinic->resolvedTagline(),
                'doctorName' => $clinic->doctor_name,
                'doctorQualifications' => $clinic->doctor_qualifications,
                'phone' => $clinic->phone,
                'logoUrl' => $clinic->logoUrl(),
            ],
        ]);
    }

    /**
     * Return a lightweight cached zero-PHI queue & PIN snapshot JSON payload
     * for Smart TVs and waiting-room displays (automatic WebSocket fallback & drift sync).
     */
    public function snapshot(Request $request): JsonResponse
    {
        $staff = $request->user('web');
        abort_unless($staff instanceof User && $staff->can('access admin panel'), 403);

        return response()
            ->json([
                'snapshot' => $this->liveQueueSnapshotService->getCompactPublicSnapshot(),
                'walkInPin' => BookingSetting::currentWalkInPin(),
                'walkInUrl' => route('patient.walk-in'),
                'serverTimeMs' => (int) round(microtime(true) * 1000),
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache');
    }
}
