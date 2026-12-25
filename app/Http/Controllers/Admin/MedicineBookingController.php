<?php

namespace App\Http\Controllers\Admin;

use App\Events\MedicineBookingUpdated;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MedicineBookings\StoreAdminMedicineBookingRequest;
use App\Http\Requests\Admin\MedicineBookings\UpdateAdminMedicineBookingRequest;
use App\Models\BookingSetting;
use App\Models\ClinicSetting;
use App\Models\MedicineBooking;
use App\Models\Patient;
use App\Models\User;
use App\Services\BalancePaymentService;
use App\Services\EarningsReportService;
use App\Services\MedicineBookingService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MedicineBookingController extends Controller
{
    public function __construct(
        private readonly MedicineBookingService $medicineBookingService,
        private readonly BalancePaymentService $balancePaymentService,
    ) {}

    /**
     * Show the dedicated admin Book Medicine page (mirroring Book Appointment).
     */
    public function create(): Response
    {
        return Inertia::render('admin/BookMedicine', [
            'today' => BookingSetting::clinicToday()->toDateString(),
        ]);
    }

    /**
     * Store a medicine booking created by clinic staff from Book Medicine.
     */
    public function store(StoreAdminMedicineBookingRequest $request): RedirectResponse
    {
        /** @var User $staff */
        $staff = $request->user();
        $validated = $request->validated();

        $booking = DB::transaction(function () use ($validated, $staff): MedicineBooking {
            $patientId = (int) $validated['patient_id'];
            /** @var Patient $patient */
            $patient = Patient::query()
                ->with('parent')
                ->lockForUpdate()
                ->findOrFail($patientId);

            $existing = MedicineBooking::activeForPatient($patient->id, lockForUpdate: true);

            if ($existing !== null) {
                throw ValidationException::withMessages([
                    'patient_id' => "This patient already has an active medicine request (#MB-{$existing->id} · {$existing->statusLabel()}).",
                ]);
            }

            $deliveryAddress = $validated['delivery_address'] ?? null;
            if ($validated['fulfillment_type'] === MedicineBooking::FULFILLMENT_COURIER && blank($deliveryAddress)) {
                $deliveryAddress = collect([$patient->effectiveAddress(), $patient->effectiveCity()])
                    ->filter(fn ($v) => filled($v))
                    ->unique()
                    ->implode(', ');
            }

            return MedicineBooking::query()->create([
                'patient_id' => $patient->id,
                'booked_by_user_id' => $staff->id,
                'fulfillment_type' => $validated['fulfillment_type'],
                'improvement_percentage' => $validated['improvement_percentage'],
                'status' => MedicineBooking::STATUS_PENDING,
                'delivery_address' => $validated['fulfillment_type'] === MedicineBooking::FULFILLMENT_COURIER
                    ? ($deliveryAddress ?: null)
                    : null,
                'requested_days' => $validated['requested_days'] ?? null,
                'complaints' => $validated['complaints'] ?? null,
                'chief_complaint' => $validated['chief_complaint'] ?? null,
                'medicines' => [],
                'payment_status' => 'unpaid',
            ]);
        });

        $booking->load('patient:id,name,parent_id');
        broadcast(new MedicineBookingUpdated($booking, 'created'));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Medicine request #MB-{$booking->id} created for {$booking->patient?->name}.",
        ]);

        return to_route('booking', ['tab' => 'medicines']);
    }

    /**
     * Show the paginated All Medicine Bookings registry (mirroring All Appointments).
     */
    public function all(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');
        $fulfillment = $request->query('fulfillment');
        $paymentType = $request->query('payment_type');
        $datePreset = $request->query('date_preset');
        $dateFrom = $request->query('date_from');
        $dateTo = $request->query('date_to');

        if (filled($datePreset) && ! filled($dateFrom) && ! filled($dateTo)) {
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

        $baseQuery = MedicineBooking::query();

        if ($search !== '') {
            $matchingPatientIds = Patient::matchingIdsForSearch($search);

            $baseQuery->where(function ($q) use ($search, $matchingPatientIds): void {
                $q->where('chief_complaint', 'like', "%{$search}%")
                    ->orWhere('complaints', 'like', "%{$search}%")
                    ->orWhere('delivery_address', 'like', "%{$search}%")
                    ->orWhere('medication_instructions', 'like', "%{$search}%")
                    ->orWhere('staff_notes', 'like', "%{$search}%");

                Patient::applyRelationSearch($q, $search, $matchingPatientIds);

                $cleanId = ltrim(Str::upper($search), '#MB-');
                if ($cleanId !== '' && ctype_digit($cleanId)) {
                    $q->orWhere('id', (int) $cleanId);
                }
            });
        }

        $appTimezone = (string) config('app.timezone', BookingSetting::CLINIC_TIMEZONE);

        if (filled($dateFrom)) {
            $parsedFrom = $this->parseClinicDate($dateFrom);
            if ($parsedFrom !== null) {
                $fromBoundary = $parsedFrom->startOfDay()->setTimezone($appTimezone);
                $baseQuery->where('created_at', '>=', $fromBoundary);
            }
        }

        if (filled($dateTo)) {
            $parsedTo = $this->parseClinicDate($dateTo);
            if ($parsedTo !== null) {
                $toBoundary = $parsedTo->endOfDay()->setTimezone($appTimezone);
                $baseQuery->where('created_at', '<=', $toBoundary);
            }
        }

        if (in_array($fulfillment, [MedicineBooking::FULFILLMENT_PICKUP, MedicineBooking::FULFILLMENT_COURIER], true)) {
            $baseQuery->where('fulfillment_type', $fulfillment);
        }

        if (filled($paymentType)) {
            if ($paymentType === 'unpaid') {
                $baseQuery->where(function ($q): void {
                    $q->whereIn('payment_status', [
                        MedicineBooking::PAYMENT_STATUS_UNPAID,
                        MedicineBooking::PAYMENT_STATUS_PARTIAL,
                    ])
                        ->orWhereNull('amount')
                        ->orWhere('amount', '<=', 0);
                });
            } elseif (Str::lower((string) $paymentType) === 'balance') {
                $baseQuery->whereIn('status', MedicineBooking::STOCK_DEDUCTED_STATUSES)
                    ->where('payment_status', '!=', MedicineBooking::PAYMENT_STATUS_PAID)
                    ->whereRaw("LOWER(COALESCE(payment_type, '')) != ?", ['not applicable']);
            } else {
                $baseQuery->where('payment_type', $paymentType);
            }
        }

        $todayStart = BookingSetting::clinicToday()->setTimezone($appTimezone);
        $todayEnd = BookingSetting::clinicToday()->endOfDay()->setTimezone($appTimezone);

        $isAdmin = $request->user() instanceof User && $request->user()->isAdmin();
        $stats = MedicineBooking::summaryStatsForQuery($baseQuery, includeRevenue: $isAdmin);

        $summary = [
            'total' => $stats['total'],
            'today' => MedicineBooking::whereBetween('created_at', [$todayStart, $todayEnd])->count(),
            'pending' => $stats['pending'],
            'in_tracking' => $stats['in_tracking'],
            'dispatched' => $stats['dispatched'],
            'completed' => $stats['completed'],
            'cancelled' => $stats['cancelled'],
            'revenue' => $stats['revenue'],
            'pending_balance' => $isAdmin ? $stats['pending_balance_amount'] : null,
            'pending_balance_count' => $stats['pending_balance_count'],
        ];

        $query = clone $baseQuery;

        if (filled($status)) {
            if ($status === 'in_tracking') {
                $query->where('status', MedicineBooking::STATUS_READY);
            } elseif (in_array($status, [
                MedicineBooking::STATUS_PENDING,
                MedicineBooking::STATUS_READY,
                MedicineBooking::STATUS_DISPATCHED,
                MedicineBooking::STATUS_COMPLETED,
                MedicineBooking::STATUS_CANCELLED,
            ], true)) {
                $query->where('status', $status);
            }
        }

        $knownFilteredTotal = match ($status) {
            'in_tracking', MedicineBooking::STATUS_READY => $stats['in_tracking'],
            MedicineBooking::STATUS_PENDING => $stats['pending'],
            MedicineBooking::STATUS_DISPATCHED => $stats['dispatched'],
            MedicineBooking::STATUS_COMPLETED => $stats['completed'],
            MedicineBooking::STATUS_CANCELLED => $stats['cancelled'],
            null, '' => $stats['total'],
            default => null,
        };

        $orderedQuery = $query
            ->with([
                'patient:id,parent_id,name,email,phone,country_calling_code,date_of_birth,gender,marital_status,city,address',
                'patient.parent:id,name,phone,country_calling_code,city,address',
                'bookedByPatient:id,name',
                'bookedByUser:id,name',
                'fulfilledByUser:id,name',
                'courierParcel:id,parcel_status,payment_status',
            ])
            ->orderByDesc('created_at')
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

        $paginated->getCollection()->transform(
            fn (MedicineBooking $booking): array => $this->transformBooking($booking, detailed: true),
        );

        return Inertia::render('admin/AllMedicineBookings', [
            'bookings' => $paginated,
            'summary' => $summary,
            'filters' => [
                'search' => $search !== '' ? $search : null,
                'status' => $status,
                'fulfillment' => $fulfillment,
                'payment_type' => $paymentType,
                'date_preset' => $datePreset,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'perPage' => $perPage,
            ],
            'perPageOptions' => $allowedPerPage,
            'clinicToday' => BookingSetting::clinicToday()->toDateString(),
        ]);
    }

    /**
     * Show the printable / Save-as-PDF earnings report for medicine bookings across a date range.
     */
    public function report(Request $request, EarningsReportService $reportService): Response
    {
        abort_unless($request->user() instanceof User && $request->user()->isAdmin(), 403);

        return Inertia::render('admin/reports/EarningsReport', [
            'report' => $reportService->medicineBookingsReport($request),
        ]);
    }

    /**
     * Return detailed medicine booking payload and full clinical history for the Booking Desk popup.
     */
    public function details(MedicineBooking $medicineBooking): JsonResponse
    {
        $medicineBooking->load([
            'patient:id,parent_id,name,email,phone,country_calling_code,date_of_birth,gender,marital_status,city,address',
            'patient.parent:id,name,phone,country_calling_code,city,address',
            'bookedByPatient:id,name',
            'bookedByUser:id,name',
            'fulfilledByUser:id,name',
            'courierParcel:id,parcel_status,payment_status',
        ]);

        $patientHistory = $medicineBooking->patient !== null
            ? $this->medicineBookingService->patientClinicalHistory(
                $medicineBooking->patient,
                excludeMedicineBookingId: $medicineBooking->id,
            )
            : [];

        $patientBalance = null;
        if ($medicineBooking->patient_id !== null) {
            $totals = $this->balancePaymentService->patientBalanceTotals([(int) $medicineBooking->patient_id]);
            $patientBalance = $totals[(int) $medicineBooking->patient_id] ?? null;
        }

        return response()->json([
            'booking' => $this->medicineBookingService->transformBooking($medicineBooking, true, $patientBalance),
            'patientHistory' => $patientHistory,
            'clinicToday' => BookingSetting::clinicToday()->toDateString(),
        ]);
    }

    /**
     * Save prescribed medicines / send to Medicine Tracking or update status on a medicine booking.
     */
    public function update(UpdateAdminMedicineBookingRequest $request, MedicineBooking $medicineBooking): RedirectResponse
    {
        /** @var User $staff */
        $staff = $request->user();

        $updated = $this->medicineBookingService->fulfill(
            $medicineBooking,
            $request->validated(),
            $staff,
        );

        broadcast(new MedicineBookingUpdated($updated, 'updated'));

        $patientName = $updated->patient?->name ?? 'Patient';
        $message = $updated->status === MedicineBooking::STATUS_READY
            ? "Medicines prescribed for {$patientName} and sent to Medicine Tracking."
            : "Medicine booking #{$updated->id} for {$patientName} updated ({$updated->statusLabel()}).";

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $message,
        ]);

        if ($request->query('from') === 'all') {
            return back();
        }

        return to_route('booking', ['tab' => 'medicines']);
    }

    /**
     * Send a courier medicine booking to Courier Parcels (idempotent 1-click bridge).
     */
    public function sendToCourier(Request $request, MedicineBooking $medicineBooking): RedirectResponse
    {
        $wasLinked = $medicineBooking->courier_parcel_id !== null;
        $parcel = $this->medicineBookingService->sendToCourierParcel($medicineBooking);

        Inertia::flash('toast', [
            'type' => $wasLinked ? 'info' : 'success',
            'message' => $wasLinked
                ? "Already linked to Courier Parcel #{$parcel->id}."
                : "Courier Parcel #{$parcel->id} created and linked to Medicine Booking #{$medicineBooking->id}.",
        ]);

        if ($request->query('from') === 'all') {
            return back();
        }

        return to_route('booking', ['tab' => 'medicines']);
    }

    /**
     * Render a printable receipt for a medicine booking.
     */
    public function receipt(MedicineBooking $medicineBooking): Response
    {
        $medicineBooking->load(['patient.parent', 'fulfilledByUser']);
        $clinic = ClinicSetting::current();

        $receiptDate = $medicineBooking->fulfilled_at ?? $medicineBooking->created_at;

        return Inertia::render('admin/medicine-bookings/Receipt', [
            'booking' => [
                'id' => $medicineBooking->id,
                'date_label' => $receiptDate?->timezone(BookingSetting::CLINIC_TIMEZONE)->format('d M Y') ?? BookingSetting::clinicToday()->format('d M Y'),
                'time_label' => $receiptDate?->timezone(BookingSetting::CLINIC_TIMEZONE)->format('h:i A') ?? '',
                'patient_name' => $medicineBooking->patient?->name ?? 'Walk-in Patient',
                'patient_id' => $medicineBooking->patient_id,
                'patient_phone' => $medicineBooking->patient?->effectivePhone(),
                'fulfillment_label' => $medicineBooking->fulfillmentTypeLabel(),
                'improvement_percentage' => $medicineBooking->improvement_percentage,
                'status_label' => $medicineBooking->statusLabel(),
                'chief_complaint' => $medicineBooking->chief_complaint,
                'complaints' => $medicineBooking->complaints,
                'medicines' => $medicineBooking->parsedMedicines(),
                'days_prescription' => $medicineBooking->days_prescription ?? $medicineBooking->requested_days ?? 0,
                'follow_up_date' => $medicineBooking->follow_up_date?->format('d M Y'),
                'medication_instructions' => $medicineBooking->medication_instructions,
                'amount' => $medicineBooking->amount !== null ? (string) $medicineBooking->amount : '0.00',
                'paid_amount' => number_format($medicineBooking->collectedAmount(), 2, '.', ''),
                'balance_due' => number_format($medicineBooking->balanceDue(), 2, '.', ''),
                'payment_type' => $medicineBooking->payment_type ?: 'Cash',
                'payment_status' => Str::title((string) $medicineBooking->payment_status),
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
                'logo_url' => $clinic->logoUrl(),
            ],
        ]);
    }

    /**
     * Delete a medicine booking (restoring any deducted inventory stock first).
     */
    public function destroy(Request $request, MedicineBooking $medicineBooking): RedirectResponse
    {
        $medicineBooking->load('patient:id,name,parent_id');
        $bookingId = $medicineBooking->id;
        $patientName = $medicineBooking->patient?->name ?? 'Patient';

        DB::transaction(function () use ($medicineBooking): void {
            /** @var MedicineBooking $locked */
            $locked = MedicineBooking::query()->lockForUpdate()->findOrFail($medicineBooking->id);
            $this->medicineBookingService->restoreStock($locked);
            $locked->delete();
        });

        broadcast(new MedicineBookingUpdated($medicineBooking, 'deleted'));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Medicine booking #{$bookingId} for {$patientName} deleted.",
        ]);

        if ($request->query('from') === 'all') {
            return to_route('admin.medicine-bookings.all');
        }

        return to_route('booking', ['tab' => 'medicines']);
    }

    /**
     * Transform a MedicineBooking model for the Admin Vue workspaces.
     *
     * @return array<string, mixed>
     */
    private function transformBooking(MedicineBooking $booking, bool $detailed = false): array
    {
        return $this->medicineBookingService->transformBooking($booking, $detailed);
    }

    /**
     * Safely parse a Y-m-d date filter string in clinic IST timezone.
     */
    private function parseClinicDate(mixed $value): ?Carbon
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) !== 1) {
            return null;
        }

        try {
            $parsed = Carbon::createFromFormat('!Y-m-d', $trimmed, BookingSetting::CLINIC_TIMEZONE);

            if ($parsed === false || $parsed->toDateString() !== $trimmed) {
                return null;
            }

            return $parsed;
        } catch (\Throwable) {
            return null;
        }
    }
}
