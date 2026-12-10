<?php

namespace App\Http\Controllers\Admin;

use App\Events\MedicineBookingUpdated;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MedicineBookings\StoreAdminMedicineBookingRequest;
use App\Http\Requests\Admin\MedicineBookings\UpdateAdminMedicineBookingRequest;
use App\Models\BookingSetting;
use App\Models\Category;
use App\Models\ClinicSetting;
use App\Models\MedicineBooking;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\Size;
use App\Models\User;
use App\Services\MedicineBookingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MedicineBookingController extends Controller
{
    public function __construct(
        private readonly MedicineBookingService $medicineBookingService,
    ) {}

    /**
     * Show the Admin Medicine Bookings split-view workspace.
     */
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $statusFilter = trim((string) $request->query('status', 'active'));
        $fulfillmentFilter = trim((string) $request->query('fulfillment', 'all'));

        $query = MedicineBooking::query()
            ->with([
                'patient:id,parent_id,name,email,phone,country_calling_code,date_of_birth,gender,marital_status,city,address',
                'patient.parent:id,name,phone,country_calling_code,city,address',
                'bookedByPatient:id,name',
                'bookedByUser:id,name',
                'fulfilledByUser:id,name',
                'courierParcel:id,parcel_status,payment_status',
            ]);

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->whereHas('patient', fn ($qp) => $qp->search($search))
                    ->orWhere('complaints', 'like', "%{$search}%")
                    ->orWhere('delivery_address', 'like', "%{$search}%")
                    ->orWhere('medication_instructions', 'like', "%{$search}%");

                if (ctype_digit($search)) {
                    $q->orWhere('id', (int) $search);
                }
            });
        }

        if ($statusFilter === 'active') {
            $query->whereIn('status', MedicineBooking::ACTIVE_STATUSES);
        } elseif ($statusFilter === 'ready_or_dispatched') {
            $query->whereIn('status', [MedicineBooking::STATUS_READY, MedicineBooking::STATUS_DISPATCHED]);
        } elseif (in_array($statusFilter, [
            MedicineBooking::STATUS_PENDING,
            MedicineBooking::STATUS_READY,
            MedicineBooking::STATUS_DISPATCHED,
            MedicineBooking::STATUS_COMPLETED,
            MedicineBooking::STATUS_CANCELLED,
        ], true)) {
            $query->where('status', $statusFilter);
        }

        if (in_array($fulfillmentFilter, [MedicineBooking::FULFILLMENT_PICKUP, MedicineBooking::FULFILLMENT_COURIER], true)) {
            $query->where('fulfillment_type', $fulfillmentFilter);
        }

        $bookings = $query
            ->orderByRaw(
                "CASE status
                    WHEN 'pending' THEN 0
                    WHEN 'ready' THEN 1
                    WHEN 'dispatched' THEN 2
                    WHEN 'completed' THEN 3
                    ELSE 4
                END",
            )
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $selectedId = $request->query('selected');
        if (! $selectedId && $bookings->isNotEmpty()) {
            $selectedId = (string) $bookings->first()->id;
        }

        $selectedBooking = null;
        $patientHistory = [];

        if ($selectedId) {
            $selectedBooking = $bookings->firstWhere('id', (int) $selectedId);

            if (! $selectedBooking) {
                $selectedBooking = MedicineBooking::query()
                    ->with([
                        'patient:id,parent_id,name,email,phone,country_calling_code,date_of_birth,gender,marital_status,city,address',
                        'patient.parent:id,name,phone,country_calling_code,city,address',
                        'bookedByPatient:id,name',
                        'bookedByUser:id,name',
                        'fulfilledByUser:id,name',
                        'courierParcel:id,parcel_status,payment_status',
                    ])
                    ->find((int) $selectedId);
            }

            if ($selectedBooking?->patient !== null) {
                $patientHistory = $this->medicineBookingService->patientClinicalHistory(
                    $selectedBooking->patient,
                    excludeMedicineBookingId: $selectedBooking->id,
                );
            }
        }

        $todayStart = BookingSetting::clinicToday()->utc();
        $todayEnd = BookingSetting::clinicToday()->endOfDay()->utc();

        $summary = [
            'pending' => MedicineBooking::where('status', MedicineBooking::STATUS_PENDING)->count(),
            'ready_or_dispatched' => MedicineBooking::whereIn('status', [MedicineBooking::STATUS_READY, MedicineBooking::STATUS_DISPATCHED])->count(),
            'completed_today' => MedicineBooking::where('status', MedicineBooking::STATUS_COMPLETED)
                ->whereBetween('fulfilled_at', [$todayStart, $todayEnd])
                ->count(),
            'total_active' => MedicineBooking::whereIn('status', MedicineBooking::ACTIVE_STATUSES)->count(),
        ];

        $medicinesInventory = MedicineStock::query()
            ->with(['medicine', 'category', 'size'])
            ->get()
            ->map(fn (MedicineStock $stock): array => [
                'id' => $stock->id,
                'medicine_id' => $stock->medicine_id,
                'category_id' => $stock->category_id,
                'size_id' => $stock->size_id,
                'name' => $stock->medicine?->name ?? '',
                'category' => $stock->category?->name,
                'size' => $stock->size?->name,
                'quantity' => $stock->quantity,
            ])
            ->sortBy('name')
            ->values()
            ->all();

        $categories = Category::query()->orderBy('name')->pluck('name')->all();
        $sizes = Size::query()->orderBy('name')->pluck('name')->all();

        return Inertia::render('admin/MedicineBookings', [
            'bookings' => $bookings->map(fn (MedicineBooking $booking): array => $this->transformBooking($booking))->values()->all(),
            'selectedId' => $selectedBooking?->id,
            'selectedBooking' => $selectedBooking ? $this->transformBooking($selectedBooking, detailed: true) : null,
            'patientHistory' => $patientHistory,
            'summary' => $summary,
            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
                'fulfillment' => $fulfillmentFilter,
            ],
            'medicinesInventory' => $medicinesInventory,
            'categories' => $categories,
            'sizes' => $sizes,
            'clinicToday' => BookingSetting::clinicToday()->toDateString(),
        ]);
    }

    /**
     * Store a walk-in or phone medicine booking created by clinic staff.
     */
    public function store(StoreAdminMedicineBookingRequest $request): RedirectResponse
    {
        /** @var User $staff */
        $staff = $request->user();
        $validated = $request->validated();

        $booking = DB::transaction(function () use ($validated, $staff): MedicineBooking {
            $patientId = (int) $validated['patient_id'];
            $existing = MedicineBooking::activeForPatient($patientId, lockForUpdate: true);

            if ($existing !== null) {
                throw ValidationException::withMessages([
                    'patient_id' => "This patient already has an active medicine booking (#{$existing->id} · {$existing->statusLabel()}).",
                ]);
            }

            $deliveryAddress = $validated['delivery_address'] ?? null;
            if ($validated['fulfillment_type'] === MedicineBooking::FULFILLMENT_COURIER && blank($deliveryAddress)) {
                $patient = Patient::with('parent')->find($patientId);
                if ($patient) {
                    $deliveryAddress = collect([$patient->effectiveAddress(), $patient->effectiveCity()])
                        ->filter(fn ($v) => filled($v))
                        ->unique()
                        ->implode(', ');
                }
            }

            return MedicineBooking::query()->create([
                'patient_id' => $patientId,
                'booked_by_user_id' => $staff->id,
                'request_type' => $validated['request_type'],
                'fulfillment_type' => $validated['fulfillment_type'],
                'status' => MedicineBooking::STATUS_PENDING,
                'preferred_date' => $validated['fulfillment_type'] === MedicineBooking::FULFILLMENT_PICKUP
                    ? $validated['preferred_date']
                    : null,
                'preferred_session' => $validated['fulfillment_type'] === MedicineBooking::FULFILLMENT_PICKUP
                    ? $validated['preferred_session']
                    : null,
                'delivery_address' => $validated['fulfillment_type'] === MedicineBooking::FULFILLMENT_COURIER
                    ? ($deliveryAddress ?: null)
                    : null,
                'requested_days' => $validated['requested_days'] ?? null,
                'complaints' => $validated['complaints'] ?? null,
                'medicines' => [],
                'payment_status' => 'unpaid',
            ]);
        });

        $booking->load('patient:id,name,parent_id');
        broadcast(new MedicineBookingUpdated($booking, 'created'));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Medicine booking #{$booking->id} created for {$booking->patient?->name}.",
        ]);

        return to_route('admin.medicine-bookings', ['selected' => $booking->id]);
    }

    /**
     * Fulfill / update a medicine booking with atomic MedicineStock deduction and billing.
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
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Medicine booking #{$updated->id} for {$patientName} updated ({$updated->statusLabel()}).",
        ]);

        return to_route('admin.medicine-bookings', array_filter([
            'selected' => $updated->id,
            'status' => $request->query('status'),
            'fulfillment' => $request->query('fulfillment'),
            'search' => $request->query('search'),
        ]));
    }

    /**
     * Send a courier medicine booking to Courier Parcels (idempotent 1-click bridge).
     */
    public function sendToCourier(MedicineBooking $medicineBooking): RedirectResponse
    {
        $wasLinked = $medicineBooking->courier_parcel_id !== null;
        $parcel = $this->medicineBookingService->sendToCourierParcel($medicineBooking);

        Inertia::flash('toast', [
            'type' => $wasLinked ? 'info' : 'success',
            'message' => $wasLinked
                ? "Already linked to Courier Parcel #{$parcel->id}."
                : "Courier Parcel #{$parcel->id} created and linked to Medicine Booking #{$medicineBooking->id}.",
        ]);

        return to_route('admin.medicine-bookings', ['selected' => $medicineBooking->id]);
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
                'request_type_label' => $medicineBooking->requestTypeLabel(),
                'status_label' => $medicineBooking->statusLabel(),
                'complaints' => $medicineBooking->complaints,
                'medicines' => $medicineBooking->parsedMedicines(),
                'days_prescription' => $medicineBooking->days_prescription ?? $medicineBooking->requested_days ?? 0,
                'follow_up_date' => $medicineBooking->follow_up_date?->format('d M Y'),
                'medication_instructions' => $medicineBooking->medication_instructions,
                'amount' => $medicineBooking->amount !== null ? (string) $medicineBooking->amount : '0.00',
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
    public function destroy(MedicineBooking $medicineBooking): RedirectResponse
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

        return to_route('admin.medicine-bookings');
    }

    /**
     * Transform a MedicineBooking model for the Admin Vue workspace.
     *
     * @return array<string, mixed>
     */
    private function transformBooking(MedicineBooking $booking, bool $detailed = false): array
    {
        $patient = $booking->patient;
        $fallbackAddress = collect([
            $patient?->effectiveAddress(),
            $patient?->effectiveCity(),
        ])->filter(fn ($v) => filled($v))->unique()->implode(', ');

        $data = [
            'id' => $booking->id,
            'patientId' => $patient?->id,
            'patientName' => $patient?->name ?? 'Unknown Patient',
            'parentName' => $patient?->parent?->name,
            'isDependent' => $patient?->parent_id !== null,
            'gender' => $patient?->gender ? Str::headline((string) $patient->gender) : null,
            'maritalStatus' => $patient?->marital_status ? Str::headline((string) $patient->marital_status) : null,
            'age' => $patient?->date_of_birth?->age,
            'phone' => $patient?->effectivePhone(),
            'city' => $patient?->effectiveCity(),
            'address' => $patient?->effectiveAddress(),
            'requestType' => $booking->request_type,
            'requestTypeLabel' => $booking->requestTypeLabel(),
            'fulfillmentType' => $booking->fulfillment_type,
            'fulfillmentLabel' => $booking->fulfillmentTypeLabel(),
            'status' => $booking->status,
            'statusLabel' => $booking->statusLabel(),
            'preferredDate' => $booking->preferred_date?->toDateString(),
            'preferredDateLabel' => $booking->preferred_date?->format('d M Y'),
            'preferredSession' => $booking->preferred_session ? Str::title($booking->preferred_session) : null,
            'deliveryAddress' => filled($booking->delivery_address) ? $booking->delivery_address : ($fallbackAddress !== '' ? $fallbackAddress : null),
            'requestedDays' => $booking->requested_days,
            'complaints' => $booking->complaints,
            'daysPrescription' => $booking->days_prescription,
            'followUpDate' => $booking->follow_up_date?->toDateString(),
            'followUpDateLabel' => $booking->follow_up_date?->format('d M Y'),
            'amount' => $booking->amount !== null ? (string) $booking->amount : null,
            'paymentType' => $booking->payment_type,
            'paymentStatus' => $booking->payment_status,
            'stockDeducted' => (bool) $booking->stock_deducted,
            'courierParcelId' => $booking->courier_parcel_id,
            'courierParcelStatus' => $booking->courierParcel?->parcel_status
                ? Str::headline((string) $booking->courierParcel->parcel_status)
                : null,
            'bookedByLabel' => $booking->bookedByPatient
                ? "Online by {$booking->bookedByPatient->name}"
                : ($booking->bookedByUser ? "Desk by {$booking->bookedByUser->name}" : 'Online'),
            'fulfilledByName' => $booking->fulfilledByUser?->name,
            'createdAtLabel' => $booking->created_at?->timezone(BookingSetting::CLINIC_TIMEZONE)->format('d M Y, g:i A'),
            'fulfilledAtLabel' => $booking->fulfilled_at?->timezone(BookingSetting::CLINIC_TIMEZONE)->format('d M Y, g:i A'),
        ];

        if ($detailed) {
            $data['medicines'] = $booking->parsedMedicines();
            $data['medicationInstructions'] = $booking->medication_instructions;
            $data['staffNotes'] = $booking->staff_notes;
        }

        return $data;
    }
}
