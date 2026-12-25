<?php

namespace App\Http\Controllers\Admin;

use App\Events\QueueUpdated;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\AppointmentRubricChart;
use App\Models\BookingSetting;
use App\Models\ClinicSetting;
use App\Models\MedicineStock;
use App\Models\MissedAppointment;
use App\Models\Patient;
use App\Models\User;
use App\Services\AppointmentDetailsService;
use App\Services\EarningsReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AppointmentController extends Controller
{
    /**
     * Show the paginated list of all appointments.
     */
    public function index(Request $request, AppointmentDetailsService $detailsService): Response
    {
        $search = $request->query('search');
        $status = $request->query('status');
        $session = $request->query('session');
        $appointmentType = $request->query('appointment_type');
        $paymentType = $request->query('payment_type');
        $medicineStatus = $request->query('medicine_status');
        $datePreset = $request->query('date_preset');
        $dateFrom = $request->query('date_from');
        $dateTo = $request->query('date_to');

        $hasNonDateFilter = filled($search)
            || filled($status)
            || filled($session)
            || filled($appointmentType)
            || filled($paymentType)
            || filled($medicineStatus);

        // Default unfiltered view to Last 30 Days so we never scan/sum the entire historical DB
        if (! filled($datePreset) && ! filled($dateFrom) && ! filled($dateTo) && ! $hasNonDateFilter) {
            $datePreset = 'last_30_days';
        }

        if (filled($datePreset) && $datePreset !== 'all' && ! filled($dateFrom) && ! filled($dateTo)) {
            $today = BookingSetting::clinicToday();
            [$dateFrom, $dateTo] = match ($datePreset) {
                'today' => [$today->toDateString(), $today->toDateString()],
                'yesterday' => [$today->copy()->subDay()->toDateString(), $today->copy()->subDay()->toDateString()],
                'last_7_days' => [$today->copy()->subDays(6)->toDateString(), $today->toDateString()],
                'this_week' => [$today->copy()->startOfWeek()->toDateString(), $today->copy()->endOfWeek()->toDateString()],
                'this_month' => [$today->copy()->startOfMonth()->toDateString(), $today->copy()->endOfMonth()->toDateString()],
                'last_30_days' => [$today->copy()->subDays(29)->toDateString(), $today->toDateString()],
                default => [null, null],
            };
        }

        $allowedPerPage = [15, 25, 50, 100];
        $perPage = (int) $request->query('perPage', 15);
        if (! in_array($perPage, $allowedPerPage, true)) {
            $perPage = 15;
        }

        $baseQuery = Appointment::query();

        if (filled($search)) {
            $trimmedSearch = trim((string) $search);
            $matchingPatientIds = Patient::matchingIdsForSearch($trimmedSearch);

            $baseQuery->where(function ($q) use ($trimmedSearch, $matchingPatientIds): void {
                $q->where('appointment_number', 'like', "%{$trimmedSearch}%")
                    ->orWhere('diagnosis', 'like', "%{$trimmedSearch}%")
                    ->orWhere('chief_complaint', 'like', "%{$trimmedSearch}%")
                    ->orWhere('purpose_of_appointment', 'like', "%{$trimmedSearch}%");

                Patient::applyRelationSearch($q, $trimmedSearch, $matchingPatientIds);
            });
        }

        if (filled($dateFrom)) {
            $baseQuery->dateFrom($dateFrom);
        }

        if (filled($dateTo)) {
            $baseQuery->dateTo($dateTo);
        }

        if (filled($session)) {
            $slot = in_array(strtoupper($session), ['M', 'E'], true)
                ? strtoupper($session)
                : Appointment::slotForSession($session);
            $baseQuery->where('slot', $slot);
        }

        if (filled($appointmentType)) {
            $baseQuery->where('appointment_type', $appointmentType);
        }

        if (filled($paymentType)) {
            if ($paymentType === 'unpaid') {
                $baseQuery->where(function ($q): void {
                    $q->whereNull('amount')
                        ->orWhere('amount', '<=', 0)
                        ->orWhere(function ($tracked): void {
                            $tracked
                                ->whereNotNull('paid_amount')
                                ->where('payment_status', '!=', 'paid');
                        })
                        ->orWhere(function ($legacy): void {
                            $legacy
                                ->whereNull('paid_amount')
                                ->whereRaw("LOWER(COALESCE(payment_type, '')) IN ('balance', 'unpaid')");
                        });
                });
            } elseif (Str::lower((string) $paymentType) === 'balance') {
                $baseQuery->where(function ($q): void {
                    $q->where(function ($tracked): void {
                        $tracked
                            ->whereNotNull('paid_amount')
                            ->where('payment_status', '!=', 'paid')
                            ->whereRaw("LOWER(COALESCE(payment_type, '')) != ?", ['not applicable']);
                    })->orWhere(function ($legacy): void {
                        $legacy
                            ->whereNull('paid_amount')
                            ->whereRaw("LOWER(COALESCE(payment_type, '')) IN ('balance', 'unpaid')");
                    });
                });
            } else {
                $baseQuery->where('payment_type', $paymentType);
            }
        }

        if (filled($medicineStatus)) {
            if ($medicineStatus === 'dispatched') {
                $baseQuery->where('medicine_status', true);
            } elseif ($medicineStatus === 'pending') {
                $baseQuery->where('medicine_status', false);
            }
        }

        // Compute all status & billing KPIs in ONE single SQL aggregate query instead of 8 cloned scans
        $isUnboundedAllDates = ! filled($dateFrom) && ! filled($dateTo) && ! $hasNonDateFilter;
        $isAdmin = $request->user() instanceof User && $request->user()->isAdmin();
        $stats = Appointment::summaryStatsForQuery($baseQuery, includeRevenue: $isAdmin && ! $isUnboundedAllDates);

        $summary = [
            'total' => $stats['total'],
            'today' => Appointment::query()->onDate(BookingSetting::clinicToday())->count(),
            'pending' => $stats['pending'],
            'on_hold' => $stats['on_hold'],
            'complete' => $stats['complete'],
            'revenue' => $stats['revenue'],
            'pending_balance' => $isAdmin ? $stats['pending_balance_amount'] : null,
            'pending_balance_count' => $stats['pending_balance_count'],
        ];

        $query = clone $baseQuery;

        if (filled($status)) {
            match ($status) {
                'complete' => $query->completed(),
                'on_hold' => $query->where('on_hold', true)->notCompleted(),
                'pending' => $query->where('on_hold', false)->notCompleted(),
                default => null,
            };
        }

        // Reuse the exact total from the single-pass summary query to eliminate duplicate COUNT(*) full-table scans
        $knownFilteredTotal = match ($status) {
            'complete' => $stats['complete'],
            'on_hold' => $stats['on_hold'],
            'pending' => $stats['pending'],
            null, '' => $stats['total'],
            default => null,
        };

        $orderedQuery = $query->with([
            'patient:id,parent_id,name,email,phone,country_calling_code,date_of_birth,gender,marital_status,city,address,no_show_flagged,booking_blocked',
            'patient.parent:id,phone,country_calling_code,city,address',
        ])
            ->withCount('rubricCharts')
            ->orderByDesc('appointment_date')
            ->orderByRaw("CASE slot WHEN 'M' THEN 0 WHEN 'E' THEN 1 ELSE 2 END")
            ->orderBy('appointment_order')
            ->orderByDesc('id');

        if ($knownFilteredTotal !== null) {
            $currentPage = Paginator::resolveCurrentPage('page');
            $items = $knownFilteredTotal > 0
                ? $orderedQuery->forPage($currentPage, $perPage)->get()
                : collect();

            $paginated = (new LengthAwarePaginator(
                $items,
                $knownFilteredTotal,
                $perPage,
                $currentPage,
                [
                    'path' => Paginator::resolveCurrentPath(),
                    'pageName' => 'page',
                ],
            ))->withQueryString();
        } else {
            $paginated = $orderedQuery
                ->paginate($perPage)
                ->withQueryString();
        }

        $pagePatientIds = $paginated->getCollection()
            ->pluck('patient_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $priorStatsByPatient = $detailsService->priorVisitStatsByPatient($pagePatientIds);

        // Transform paginated items into lightweight list rows (full clinical history lazy-loads on modal open)
        $paginated->getCollection()->transform(function (Appointment $appointment) use ($detailsService, $priorStatsByPatient): array {
            $patient = $appointment->patient;
            $age = $patient?->date_of_birth?->age;
            $phone = $patient?->effectivePhone();
            $session = Appointment::sessionLabelForSlot($appointment->slot);
            $queueStatus = match (true) {
                $appointment->isCompleted() => 'complete',
                (bool) $appointment->on_hold => 'on_hold',
                default => 'pending',
            };

            $priorStats = $appointment->patient_id !== null
                ? ($priorStatsByPatient[(int) $appointment->patient_id] ?? null)
                : null;

            return [
                'id' => $appointment->id,
                'rubricChartsCount' => (int) ($appointment->rubric_charts_count ?? 0),
                'appointmentDate' => $appointment->appointment_date?->toDateString(),
                'appointmentNumber' => $appointment->appointment_number,
                'appointmentSequence' => (int) $appointment->appointment_order,
                'appointmentType' => $detailsService->displayAppointmentTypeFromStats($appointment, $priorStats),
                'isNewPatient' => $detailsService->isFirstTimeVisitFromStats($appointment, $priorStats),
                'amount' => $appointment->amount,
                'paidAmount' => $appointment->collectedAmount(),
                'balanceDue' => $appointment->balanceDue(),
                'paymentType' => $appointment->payment_type,
                'paymentStatus' => $appointment->effectivePaymentStatus(),
                'medicineStatus' => (bool) $appointment->medicine_status,
                'diagnosis' => $appointment->diagnosis,
                'chiefComplaint' => $appointment->chief_complaint,
                'patientName' => $patient?->name ?? 'Walk-in patient',
                'patientNumber' => null,
                'patientId' => $patient?->id,
                'noShowFlagged' => (bool) ($patient?->no_show_flagged ?? false),
                'bookingBlocked' => (bool) ($patient?->booking_blocked ?? false),
                'gender' => $patient?->gender ? str($patient->gender)->headline()->toString() : null,
                'maritalStatus' => Patient::formatMaritalStatus($patient?->marital_status),
                'age' => $age,
                'phone' => $phone,
                'email' => $patient?->email,
                'city' => $patient?->effectiveCity(),
                'dateOfBirth' => $patient?->date_of_birth?->toDateString(),
                'address' => $patient?->effectiveAddress(),
                'session' => $session,
                'onHold' => (bool) $appointment->on_hold,
                'holdOrder' => $appointment->hold_order,
                'queueStatus' => $queueStatus,
                'status' => $appointment->status,
                'reasonForVisit' => $appointment->purpose_of_appointment,
            ];
        });

        return Inertia::render('admin/Appointments', [
            'appointments' => $paginated,
            'summary' => $summary,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'session' => $session,
                'appointment_type' => $appointmentType,
                'payment_type' => $paymentType,
                'medicine_status' => $medicineStatus,
                'date_preset' => $datePreset,
                'date_from' => $request->query('date_from'),
                'date_to' => $request->query('date_to'),
                'perPage' => $perPage,
            ],
            'perPageOptions' => $allowedPerPage,
        ]);
    }

    /**
     * Return full lazy-loaded clinical details, vitals, and past-visit history for an appointment modal.
     */
    public function details(Appointment $appointment, AppointmentDetailsService $detailsService): JsonResponse
    {
        return response()->json([
            'appointment' => $detailsService->buildDetailsModalPayload($appointment),
        ]);
    }

    /**
     * Show the printable / Save-as-PDF earnings report for appointments across a date range.
     */
    public function report(Request $request, EarningsReportService $reportService): Response
    {
        abort_unless($request->user() instanceof User && $request->user()->isAdmin(), 403);

        return Inertia::render('admin/reports/EarningsReport', [
            'report' => $reportService->appointmentsReport($request),
        ]);
    }

    /**
     * Show the receipt view for an appointment.
     */
    public function receipt(Appointment $appointment): Response
    {
        $appointment->load(['patient', 'vital']);
        $clinic = ClinicSetting::current();

        $logoUrl = $clinic->logoUrl();

        return Inertia::render('admin/appointments/Receipt', [
            'appointment' => [
                'id' => $appointment->id,
                'appointment_date_label' => $appointment->appointment_date?->format('d M Y'),
                'appointment_time_label' => $appointment->created_at?->format('h:i A'),
                'patient_name' => $appointment->patient?->name ?? 'Walk-in patient',
                'diagnosis' => $appointment->diagnosis ?? '-',
                'days_prescription' => $appointment->days_prescription ?? 0,
                'amount' => $appointment->amount ?? '0.00',
                'paid_amount' => number_format($appointment->collectedAmount(), 2, '.', ''),
                'balance_due' => number_format($appointment->balanceDue(), 2, '.', ''),
                'payment_type' => $appointment->payment_type ?: 'Cash',
                'payment_status' => Str::title($appointment->effectivePaymentStatus()),
            ],
            'clinic' => [
                'clinic_name' => $clinic->clinic_name,
                'doctor_name' => $clinic->doctor_name,
                'doctor_qualifications' => $clinic->doctor_qualifications,
                'doctor_title' => $clinic->doctor_title,
                'doctor_registration_no' => $clinic->doctor_registration_no,
                'clinic_registration_no' => $clinic->clinic_registration_no,
                'address' => $clinic->address,
                'phone' => $clinic->phone,
                'email' => $clinic->email,
                'logo_url' => $logoUrl,
            ],
        ]);
    }

    /**
     * Delete an appointment from the admin panel.
     */
    public function destroy(Request $request, Appointment $appointment): RedirectResponse|JsonResponse
    {
        $patientName = $appointment->patient?->name ?? 'Walk-in patient';
        $tokenNumber = $appointment->appointment_number;
        $sessionLabel = Appointment::sessionLabelForSlot($appointment->slot);
        $isToday = $appointment->appointment_date?->toDateString() === BookingSetting::clinicToday()->toDateString();

        $deletedBy = $request->user() instanceof User ? $request->user() : null;
        $providedPin = trim((string) $request->input('delete_pin', ''));
        $pinRateLimitKey = 'completed-appointment-delete-pin:'.($deletedBy?->id ?? $request->ip());

        if ($appointment->isCompleted()) {
            BookingSetting::ensureTodayDeletePin();
        }

        $filePaths = DB::transaction(function () use ($appointment, $deletedBy, $providedPin, $pinRateLimitKey): array {
            /** @var Appointment $locked */
            $locked = Appointment::query()
                ->lockForUpdate()
                ->findOrFail($appointment->id);

            $isCompleted = $locked->isCompleted();

            if ($isCompleted) {
                if (RateLimiter::tooManyAttempts($pinRateLimitKey, 10)) {
                    $seconds = RateLimiter::availableIn($pinRateLimitKey);

                    throw ValidationException::withMessages([
                        'delete_pin' => "Too many incorrect PIN attempts. Please try again in {$seconds} seconds.",
                    ]);
                }

                if ($providedPin === '') {
                    throw ValidationException::withMessages([
                        'delete_pin' => 'A 4-digit Admin Delete PIN is required to delete a completed appointment.',
                    ]);
                }

                if (! BookingSetting::verifyDeletePin($providedPin)) {
                    RateLimiter::hit($pinRateLimitKey, 600);

                    throw ValidationException::withMessages([
                        'delete_pin' => 'Invalid Admin Delete PIN. Ask an Admin for today\'s 4-digit PIN from Booking Settings.',
                    ]);
                }

                RateLimiter::clear($pinRateLimitKey);
            }

            if ((bool) $locked->medicine_status === true) {
                $restoreQuantities = [];

                foreach ($locked->medicines ?? [] as $med) {
                    if (! is_array($med) || ! isset($med['id'])) {
                        continue;
                    }

                    $idParts = array_map('trim', explode('|', (string) $med['id']));
                    if (
                        count($idParts) === 3
                        && ctype_digit($idParts[0])
                        && ctype_digit($idParts[1])
                        && ctype_digit($idParts[2])
                    ) {
                        $normalizedKey = "{$idParts[0]} | {$idParts[1]} | {$idParts[2]}";
                        $quantity = (int) ($med['quantity'] ?? 0);

                        if ($quantity > 0) {
                            $restoreQuantities[$normalizedKey] = ($restoreQuantities[$normalizedKey] ?? 0) + $quantity;
                        }
                    }
                }

                ksort($restoreQuantities);

                foreach ($restoreQuantities as $idKey => $quantity) {
                    [$medicineId, $categoryId, $sizeId] = array_map('intval', explode(' | ', $idKey));

                    $stock = MedicineStock::query()
                        ->where('medicine_id', $medicineId)
                        ->where('category_id', $categoryId)
                        ->where('size_id', $sizeId)
                        ->lockForUpdate()
                        ->first();

                    if ($stock) {
                        $stock->update([
                            'quantity' => $stock->quantity + $quantity,
                        ]);
                    }
                }
            }

            $paths = $locked->rubricCharts()
                ->pluck('file_path')
                ->filter(fn (mixed $path): bool => is_string($path) && $path !== '')
                ->values()
                ->all();

            if (! $isCompleted) {
                MissedAppointment::archiveFromAppointment(
                    $locked,
                    MissedAppointment::SOURCE_STAFF_DELETED,
                    $deletedBy,
                );
            }

            $locked->vital()->delete();
            $locked->delete();

            return $paths;
        });

        $disk = Storage::disk(AppointmentRubricChart::STORAGE_DISK);
        foreach ($filePaths as $filePath) {
            if ($disk->exists($filePath)) {
                $disk->delete($filePath);
            }
        }

        broadcast(new QueueUpdated($sessionLabel, affectsPublicQueue: $isToday, affectsBooking: true))->toOthers();

        $toast = [
            'type' => 'success',
            'message' => "Appointment (Token #{$tokenNumber} for {$patientName}) deleted.",
        ];

        if ($request->expectsJson()) {
            return response()->json(['toast' => $toast]);
        }

        Inertia::flash('toast', $toast);

        return back();
    }
}
