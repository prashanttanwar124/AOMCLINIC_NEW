<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdatePatientNoShowControlsRequest;
use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\MissedAppointment;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class MissedAppointmentController extends Controller
{
    /**
     * Show the Missed Appointments archive and repeat no-show patient controls page.
     */
    public function index(Request $request): Response
    {
        $tab = $request->query('tab') === 'patients' ? 'patients' : 'log';
        $search = trim((string) $request->query('search', ''));
        $source = $request->query('source');
        $lastStatus = $request->query('last_status');
        $session = $request->query('session');
        $datePreset = $request->query('date_preset');
        $rawDateFrom = $this->sanitizeDate($request->query('date_from'));
        $rawDateTo = $this->sanitizeDate($request->query('date_to'));
        $dateFrom = $rawDateFrom;
        $dateTo = $rawDateTo;
        $patientFilter = (string) $request->query('patient_filter', 'all');

        if (! in_array($patientFilter, ['all', 'repeat', 'flagged', 'blocked'], true)) {
            $patientFilter = 'all';
        }

        $allowedPerPage = [15, 25, 50, 100];
        $perPage = (int) $request->query('perPage', 15);
        if (! in_array($perPage, $allowedPerPage, true)) {
            $perPage = 15;
        }

        $today = BookingSetting::clinicToday();
        $thirtyDaysAgo = $today->copy()->subDays(29)->toDateString();

        if (filled($datePreset) && $datePreset !== 'all' && $dateFrom === null && $dateTo === null) {
            [$dateFrom, $dateTo] = match ($datePreset) {
                'today' => [$today->toDateString(), $today->toDateString()],
                'yesterday' => [$today->copy()->subDay()->toDateString(), $today->copy()->subDay()->toDateString()],
                'this_week' => [$today->copy()->startOfWeek()->toDateString(), $today->copy()->endOfWeek()->toDateString()],
                'last_7_days' => [$today->copy()->subDays(6)->toDateString(), $today->toDateString()],
                'this_month' => [$today->copy()->startOfMonth()->toDateString(), $today->copy()->endOfMonth()->toDateString()],
                'last_30_days' => [$today->copy()->subDays(29)->toDateString(), $today->toDateString()],
                default => [null, null],
            };
        }

        // Log query
        $logQuery = MissedAppointment::query();
        $matchingPatientIds = $search !== '' ? Patient::matchingIdsForSearch($search) : [];

        if ($search !== '') {
            $logQuery->where(function (Builder $q) use ($search, $matchingPatientIds): void {
                $q->where('patient_name', 'like', "%{$search}%")
                    ->orWhere('patient_phone', 'like', "%{$search}%")
                    ->orWhere('appointment_number', 'like', "%{$search}%")
                    ->orWhere('purpose_of_appointment', 'like', "%{$search}%");

                Patient::applyRelationSearch($q, $search, $matchingPatientIds);
            });
        }

        if (in_array($source, [MissedAppointment::SOURCE_NIGHTLY_CLEANUP, MissedAppointment::SOURCE_STAFF_DELETED], true)) {
            $logQuery->where('source', $source);
        } else {
            $source = null;
        }

        if (in_array($lastStatus, [MissedAppointment::STATUS_PENDING, MissedAppointment::STATUS_ON_HOLD, MissedAppointment::STATUS_COMPLETE], true)) {
            $logQuery->where('last_status', $lastStatus);
        } else {
            $lastStatus = null;
        }

        if (filled($session)) {
            $slot = in_array(strtoupper((string) $session), [Appointment::SLOT_MORNING, Appointment::SLOT_EVENING], true)
                ? strtoupper((string) $session)
                : Appointment::slotForSession((string) $session);
            $logQuery->where('slot', $slot);
            $session = Appointment::sessionLabelForSlot($slot);
        } else {
            $session = null;
        }

        if ($dateFrom !== null) {
            $logQuery->dateFrom($dateFrom);
        }

        if ($dateTo !== null) {
            $logQuery->dateTo($dateTo);
        }

        $paginatedLogs = $logQuery
            ->with([
                'patient:id,parent_id,name,phone,country_calling_code,no_show_flagged,booking_blocked,booking_blocked_reason',
                'patient.parent:id,phone,country_calling_code',
                'deletedByUser:id,name',
            ])
            ->orderByDesc('appointment_date')
            ->orderByDesc('archived_at')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'log_page')
            ->withQueryString();

        $logPatientIds = $paginatedLogs->getCollection()
            ->pluck('patient_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $missedCountsByPatient = $logPatientIds !== []
            ? MissedAppointment::query()
                ->selectRaw('patient_id, COUNT(*) as aggregate')
                ->whereIn('patient_id', $logPatientIds)
                ->groupBy('patient_id')
                ->pluck('aggregate', 'patient_id')
                ->map(fn ($count): int => (int) $count)
                ->all()
            : [];

        $paginatedLogs->getCollection()->transform(function (MissedAppointment $record) use ($missedCountsByPatient): array {
            $patient = $record->patient;
            $patientId = $record->patient_id !== null ? (int) $record->patient_id : null;
            $tokenNumber = filled($record->appointment_number)
                ? '#'.ltrim((string) $record->appointment_number, '#')
                : ($record->appointment_order !== null ? '#'.str_pad((string) $record->appointment_order, 2, '0', STR_PAD_LEFT) : null);

            return [
                'id' => $record->id,
                'patientId' => $patientId,
                'patientName' => $patient?->name ?? $record->patient_name,
                'patientPhone' => $patient?->effectivePhone() ?? $record->patient_phone,
                'appointmentDate' => $record->appointment_date?->toDateString(),
                'appointmentDateLabel' => $record->appointment_date?->format('d M Y') ?? '—',
                'session' => Appointment::sessionLabelForSlot($record->slot),
                'tokenNumber' => $tokenNumber,
                'appointmentType' => $record->appointment_type ?: 'Follow Up',
                'lastStatus' => $record->last_status,
                'lastStatusLabel' => $record->lastStatusLabel(),
                'source' => $record->source,
                'sourceLabel' => $record->sourceLabel(),
                'deletedByName' => $record->deletedByUser?->name,
                'purpose' => $record->purpose_of_appointment,
                'archivedAtLabel' => $record->archived_at?->timezone(BookingSetting::CLINIC_TIMEZONE)->format('d M Y, h:i A') ?? '—',
                'totalMissedCount' => $patientId !== null ? ($missedCountsByPatient[$patientId] ?? 1) : 1,
                'noShowFlagged' => (bool) ($patient?->no_show_flagged ?? false),
                'bookingBlocked' => (bool) ($patient?->booking_blocked ?? false),
                'bookingBlockedReason' => $patient?->booking_blocked_reason,
            ];
        });

        // Patients & Controls query (patients with >= 1 missed appointment OR flagged OR blocked)
        $patientsQuery = Patient::query()
            ->select([
                'id',
                'parent_id',
                'name',
                'phone',
                'country_calling_code',
                'no_show_flagged',
                'booking_blocked',
                'booking_blocked_reason',
                'no_show_flagged_at',
                'booking_blocked_at',
            ])
            ->with('parent:id,phone,country_calling_code')
            ->withCount('missedAppointments')
            ->withCount([
                'missedAppointments as recent_missed_count' => fn (Builder $q) => $q->dateFrom($thirtyDaysAgo),
            ])
            ->withMax('missedAppointments', 'appointment_date')
            ->where(function (Builder $q): void {
                $q->has('missedAppointments')
                    ->orWhere('no_show_flagged', true)
                    ->orWhere('booking_blocked', true);
            });

        if ($search !== '') {
            if ($matchingPatientIds === null) {
                $patientsQuery->search($search);
            } elseif ($matchingPatientIds === []) {
                $patientsQuery->whereRaw('1 = 0');
            } else {
                $patientsQuery->whereIn('id', $matchingPatientIds);
            }
        }

        if ($patientFilter === 'flagged') {
            $patientsQuery->where('no_show_flagged', true);
        } elseif ($patientFilter === 'blocked') {
            $patientsQuery->where('booking_blocked', true);
        } elseif ($patientFilter === 'repeat') {
            $patientsQuery->has('missedAppointments', '>=', 2);
        }

        $paginatedPatients = $patientsQuery
            ->orderByDesc('booking_blocked')
            ->orderByDesc('no_show_flagged')
            ->orderByDesc('missed_appointments_count')
            ->orderBy('name')
            ->paginate($perPage, ['*'], 'patients_page')
            ->withQueryString();

        $paginatedPatients->getCollection()->transform(function (Patient $patient): array {
            $lastMissedRaw = $patient->getAttribute('missed_appointments_max_appointment_date');
            $lastMissedLabel = is_string($lastMissedRaw) && $lastMissedRaw !== ''
                ? Carbon::parse($lastMissedRaw)->format('d M Y')
                : null;

            return [
                'id' => $patient->id,
                'name' => $patient->name,
                'phone' => $patient->effectivePhone(),
                'totalMissedCount' => (int) ($patient->missed_appointments_count ?? 0),
                'recentMissedCount' => (int) ($patient->getAttribute('recent_missed_count') ?? 0),
                'lastMissedDateLabel' => $lastMissedLabel,
                'noShowFlagged' => (bool) $patient->no_show_flagged,
                'bookingBlocked' => (bool) $patient->booking_blocked,
                'bookingBlockedReason' => $patient->booking_blocked_reason,
                'noShowFlaggedAtLabel' => $patient->no_show_flagged_at?->timezone(BookingSetting::CLINIC_TIMEZONE)->format('d M Y'),
                'bookingBlockedAtLabel' => $patient->booking_blocked_at?->timezone(BookingSetting::CLINIC_TIMEZONE)->format('d M Y'),
            ];
        });

        // Summary KPI cards (single-pass aggregates instead of 7 separate count queries)
        $todayDate = $today->toDateString();
        $missedSummaryRow = MissedAppointment::query()
            ->toBase()
            ->selectRaw('
                COUNT(*) AS total_count,
                COALESCE(SUM(CASE WHEN DATE(appointment_date) = ? THEN 1 ELSE 0 END), 0) AS today_count,
                COALESCE(SUM(CASE WHEN source = ? THEN 1 ELSE 0 END), 0) AS nightly_count,
                COALESCE(SUM(CASE WHEN source = ? THEN 1 ELSE 0 END), 0) AS staff_deleted_count
            ', [
                $todayDate,
                MissedAppointment::SOURCE_NIGHTLY_CLEANUP,
                MissedAppointment::SOURCE_STAFF_DELETED,
            ])
            ->first();

        $patientSummaryRow = Patient::query()
            ->toBase()
            ->selectRaw('
                COALESCE(SUM(CASE WHEN no_show_flagged = 1 THEN 1 ELSE 0 END), 0) AS flagged_count,
                COALESCE(SUM(CASE WHEN booking_blocked = 1 THEN 1 ELSE 0 END), 0) AS blocked_count
            ')
            ->first();

        $summary = [
            'total' => (int) ($missedSummaryRow->total_count ?? 0),
            'today' => (int) ($missedSummaryRow->today_count ?? 0),
            'nightlyCleanup' => (int) ($missedSummaryRow->nightly_count ?? 0),
            'staffDeleted' => (int) ($missedSummaryRow->staff_deleted_count ?? 0),
            'flaggedPatients' => (int) ($patientSummaryRow->flagged_count ?? 0),
            'blockedPatients' => (int) ($patientSummaryRow->blocked_count ?? 0),
            'patientsCount' => Patient::query()
                ->where(function (Builder $q): void {
                    $q->has('missedAppointments')
                        ->orWhere('no_show_flagged', true)
                        ->orWhere('booking_blocked', true);
                })
                ->count(),
        ];

        return Inertia::render('admin/MissedAppointments', [
            'tab' => $tab,
            'records' => $paginatedLogs,
            'patients' => $paginatedPatients,
            'summary' => $summary,
            'filters' => [
                'search' => $search !== '' ? $search : null,
                'source' => $source,
                'last_status' => $lastStatus,
                'session' => $session,
                'date_preset' => filled($datePreset) ? (string) $datePreset : null,
                'date_from' => $rawDateFrom,
                'date_to' => $rawDateTo,
                'patient_filter' => $patientFilter,
                'perPage' => $perPage,
            ],
            'perPageOptions' => $allowedPerPage,
            'clinicToday' => $today->toDateString(),
        ]);
    }

    /**
     * Toggle a patient's Red Badge (no_show_flagged) and/or full-family Online Booking Block (booking_blocked).
     */
    public function updatePatientControls(UpdatePatientNoShowControlsRequest $request, Patient $patient): RedirectResponse
    {
        $validated = $request->validated();
        $messages = [];

        DB::transaction(function () use ($validated, $patient, &$messages): void {
            if (array_key_exists('no_show_flagged', $validated)) {
                $nextFlag = (bool) $validated['no_show_flagged'];
                $patient->no_show_flagged = $nextFlag;
                $patient->no_show_flagged_at = $nextFlag ? now() : null;
                $patient->save();

                $messages[] = $nextFlag
                    ? "Red badge turned ON for {$patient->name}."
                    : "Red badge turned OFF for {$patient->name}.";
            }

            if (array_key_exists('booking_blocked', $validated)) {
                $nextBlocked = (bool) $validated['booking_blocked'];
                $now = now();
                $familyIds = $patient->familyMemberIds();
                $linkedCount = max(0, count($familyIds) - 1);

                $updatePayload = [
                    'booking_blocked' => $nextBlocked,
                    'booking_blocked_at' => $nextBlocked ? $now : null,
                ];

                if (! $nextBlocked) {
                    $updatePayload['booking_blocked_reason'] = null;
                } elseif (array_key_exists('booking_blocked_reason', $validated)) {
                    $updatePayload['booking_blocked_reason'] = filled($validated['booking_blocked_reason'])
                        ? trim((string) $validated['booking_blocked_reason'])
                        : null;
                }

                Patient::query()
                    ->whereIn('id', $familyIds)
                    ->update($updatePayload);

                $familySuffix = $linkedCount > 0
                    ? ' and '.$linkedCount.' linked family '.($linkedCount === 1 ? 'member' : 'members')
                    : '';

                $messages[] = $nextBlocked
                    ? "Online appointment & medicine booking blocked for {$patient->name}{$familySuffix}."
                    : "Online appointment & medicine booking unblocked for {$patient->name}{$familySuffix}.";
            } elseif (array_key_exists('booking_blocked_reason', $validated) && $patient->isFamilyBookingBlocked()) {
                $reason = filled($validated['booking_blocked_reason'])
                    ? trim((string) $validated['booking_blocked_reason'])
                    : null;

                Patient::query()
                    ->whereIn('id', $patient->familyMemberIds())
                    ->update(['booking_blocked_reason' => $reason]);

                $messages[] = "Updated booking block note for {$patient->name}'s account.";
            }
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $messages !== [] ? implode(' ', $messages) : "Updated controls for {$patient->name}.",
        ]);

        return back();
    }

    /**
     * Permanently remove a single entry from the missed appointments log.
     */
    public function destroy(MissedAppointment $missedAppointment): RedirectResponse
    {
        $patientName = $missedAppointment->patient_name;
        $missedAppointment->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Removed missed appointment log entry for {$patientName}.",
        ]);

        return back();
    }

    /**
     * Sanitize a Y-m-d date filter string.
     */
    private function sanitizeDate(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) === 1 ? $trimmed : null;
    }
}
