<?php

namespace App\Http\Controllers\Admin;

use App\Events\MedicineBookingUpdated;
use App\Events\QueueUpdated;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MedicineTracking\UpdateMedicineTrackingBookingRequest;
use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\Category;
use App\Models\MedicineBooking;
use App\Models\MedicineStock;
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

class MedicineTrackingController extends Controller
{
    public function __construct(
        private readonly MedicineBookingService $medicineBookingService,
    ) {}

    /**
     * Show today's appointments queue AND doctor-prescribed medicine bookings awaiting counter dispensing & billing.
     */
    public function index(Request $request): Response
    {
        $today = BookingSetting::clinicToday()->toDateString();
        $activeQueueTab = $request->query('tab') === 'bookings' ? 'bookings' : 'appointments';

        $appointments = Appointment::query()
            ->with([
                'patient:id,parent_id,name,email,phone,country_calling_code,date_of_birth,gender,city,address',
                'patient.parent:id,phone,country_calling_code,city,address',
            ])
            ->whereDate('appointment_date', $today)
            ->where('status', 'complete')
            ->where('medicine_status', false)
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
        $previousMedicines = [];

        if ($selectedId) {
            $selectedAppointment = $appointments->firstWhere('id', $selectedId);
            if (! $selectedAppointment) {
                $selectedAppointment = Appointment::with([
                    'patient:id,parent_id,name,email,phone,country_calling_code,date_of_birth,gender,city,address',
                    'patient.parent:id,phone,country_calling_code,city,address',
                ])->find($selectedId);
            }

            if ($selectedAppointment && $selectedAppointment->patient) {
                $previousMedicines = Appointment::query()
                    ->where('patient_id', $selectedAppointment->patient_id)
                    ->where('status', 'complete')
                    ->where('id', '!=', $selectedAppointment->id)
                    ->orderByDesc('appointment_date')
                    ->orderByDesc('id')
                    ->get(['id', 'appointment_date', 'medicines', 'treatment', 'diagnosis', 'days_prescription', 'amount', 'payment_type'])
                    ->map(fn (Appointment $apt): array => [
                        'id' => $apt->id,
                        'date' => $apt->appointment_date?->toDateString(),
                        'dateLabel' => $apt->appointment_date?->format('d M Y'),
                        'medicines' => $apt->parsedMedicines(),
                        'treatment' => $apt->treatment,
                        'diagnosis' => $apt->diagnosis,
                        'daysPrescription' => $apt->days_prescription,
                        'amount' => $apt->amount,
                        'paymentType' => $apt->payment_type,
                    ])
                    ->all();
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
            'appointmentType' => $apt->appointment_type,
            'status' => $apt->status,
            'medicineStatus' => (bool) $apt->medicine_status,
            'amount' => $apt->amount,
            'paymentType' => $apt->payment_type,
            'daysPrescription' => $apt->days_prescription,
            'followUpDate' => $apt->follow_up_day?->format('d M Y'),
            'diagnosis' => $apt->diagnosis,
            'treatment' => $apt->treatment,
            'medicationInstructions' => $apt->medication_instructions,
        ])->all();

        // Doctor-prescribed medicine bookings waiting for counter dispensing & payment collection
        $medicineBookings = MedicineBooking::query()
            ->with([
                'patient:id,parent_id,name,email,phone,country_calling_code,date_of_birth,gender,marital_status,city,address',
                'patient.parent:id,name,phone,country_calling_code,city,address',
                'bookedByPatient:id,name',
                'bookedByUser:id,name',
                'courierParcel:id,parcel_status,payment_status',
            ])
            ->where('status', MedicineBooking::STATUS_READY)
            ->orderBy('updated_at')
            ->orderBy('id')
            ->get();

        $selectedBookingId = $request->query('booking');
        $selectedMedicineBooking = null;
        $bookingPatientHistory = [];

        if ($selectedBookingId) {
            $selectedMedicineBooking = $medicineBookings->firstWhere('id', (int) $selectedBookingId);
            if (! $selectedMedicineBooking) {
                $selectedMedicineBooking = MedicineBooking::query()
                    ->where('status', MedicineBooking::STATUS_READY)
                    ->with([
                        'patient:id,parent_id,name,email,phone,country_calling_code,date_of_birth,gender,marital_status,city,address',
                        'patient.parent:id,name,phone,country_calling_code,city,address',
                        'bookedByPatient:id,name',
                        'bookedByUser:id,name',
                        'courierParcel:id,parcel_status,payment_status',
                    ])
                    ->find((int) $selectedBookingId);
            }
        }

        if (! $selectedMedicineBooking && $medicineBookings->isNotEmpty()) {
            $selectedMedicineBooking = $medicineBookings->first();
        }

        if ($selectedMedicineBooking?->patient !== null) {
            $bookingPatientHistory = $this->medicineBookingService->patientClinicalHistory(
                $selectedMedicineBooking->patient,
                excludeMedicineBookingId: $selectedMedicineBooking->id,
            );
        }

        $transformedMedicineBookings = $medicineBookings
            ->map(fn (MedicineBooking $booking): array => $this->transformMedicineBooking($booking))
            ->values()
            ->all();

        $medicinesInventory = MedicineStock::with(['medicine', 'category', 'size'])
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

        $categories = Category::orderBy('name')->pluck('name')->all();
        $sizes = Size::orderBy('name')->pluck('name')->all();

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
                'appointmentType' => $selectedAppointment->appointment_type,
                'status' => $selectedAppointment->status,
                'medicineStatus' => (bool) $selectedAppointment->medicine_status,
                'amount' => $selectedAppointment->amount,
                'paymentType' => $selectedAppointment->payment_type,
                'daysPrescription' => $selectedAppointment->days_prescription,
                'followUpDate' => $selectedAppointment->follow_up_day?->format('d M Y'),
                'diagnosis' => $selectedAppointment->diagnosis,
                'treatment' => $selectedAppointment->treatment,
                'medicationInstructions' => $selectedAppointment->medication_instructions,
                'medicines' => $selectedAppointment->parsedMedicines(),
            ];
        }

        return Inertia::render('admin/MedicineTracking', [
            'activeQueueTab' => $activeQueueTab,
            'appointments' => $transformedAppointments,
            'selectedId' => $selectedId ? (int) $selectedId : null,
            'selectedAppointment' => $transformedSelected,
            'previousMedicines' => $previousMedicines,
            'medicineBookings' => $transformedMedicineBookings,
            'selectedBookingId' => $selectedMedicineBooking?->id,
            'selectedMedicineBooking' => $selectedMedicineBooking
                ? $this->transformMedicineBooking($selectedMedicineBooking, detailed: true)
                : null,
            'bookingPatientHistory' => $bookingPatientHistory,
            'medicinesInventory' => $medicinesInventory,
            'categories' => $categories,
            'sizes' => $sizes,
        ]);
    }

    /**
     * Update current appointment prescription medicines and log payment details.
     */
    public function update(Request $request, Appointment $appointment): RedirectResponse
    {
        $validated = $request->validate([
            'medicines' => ['nullable', 'array'],
            'medicines.*.name' => ['required', 'string', 'max:255'],
            'medicines.*.category' => ['required', 'string', 'max:50'],
            'medicines.*.size' => ['required', 'string', 'max:50'],
            'medicines.*.quantity' => ['required', 'integer', 'min:1'],
            'amount' => ['required', 'numeric', 'min:0'],
            'payment_type' => ['required', 'string', 'max:50'],
        ]);

        DB::transaction(function () use ($appointment, $validated): void {
            $lockedAppointment = Appointment::query()
                ->lockForUpdate()
                ->findOrFail($appointment->id);

            $wasDispensed = (bool) $lockedAppointment->medicine_status;
            $existingMedicines = $wasDispensed ? ($lockedAppointment->medicines ?? []) : [];
            $existingQuantities = [];

            if ($wasDispensed) {
                foreach ($existingMedicines as $med) {
                    if (! is_array($med) || ! isset($med['id'])) {
                        continue;
                    }

                    $idParts = array_map('trim', explode('|', (string) $med['id']));
                    $normalizedId = (
                        count($idParts) === 3
                        && ctype_digit($idParts[0])
                        && ctype_digit($idParts[1])
                        && ctype_digit($idParts[2])
                    )
                        ? "{$idParts[0]} | {$idParts[1]} | {$idParts[2]}"
                        : (string) $med['id'];

                    $existingQuantities[$normalizedId] = ($existingQuantities[$normalizedId] ?? 0) + (int) ($med['quantity'] ?? 0);
                }
            }

            // Consolidate duplicate medicine entries in the incoming payload
            $consolidatedItems = [];
            foreach ($validated['medicines'] ?? [] as $item) {
                $compositeKey = mb_strtolower(trim($item['name'])).'|'.mb_strtolower(trim($item['category'])).'|'.mb_strtolower(trim($item['size']));
                if (! isset($consolidatedItems[$compositeKey])) {
                    $consolidatedItems[$compositeKey] = [
                        'name' => $item['name'],
                        'category' => $item['category'],
                        'size' => $item['size'],
                        'quantity' => (int) $item['quantity'],
                    ];
                } else {
                    $consolidatedItems[$compositeKey]['quantity'] += (int) $item['quantity'];
                }
            }

            $storedMedicines = [];
            $newIds = [];
            foreach ($consolidatedItems as $item) {
                $stock = MedicineStock::whereHas('medicine', function ($q) use ($item) {
                    $q->where('name', $item['name']);
                })
                    ->whereHas('category', function ($q) use ($item) {
                        $q->where('name', $item['category']);
                    })
                    ->whereHas('size', function ($q) use ($item) {
                        $q->where('name', $item['size']);
                    })
                    ->lockForUpdate()
                    ->first();

                if ($stock) {
                    $idKey = "{$stock->medicine_id} | {$stock->category_id} | {$stock->size_id}";
                    $newIds[] = $idKey;

                    $quantityReduction = (int) $item['quantity'];
                    $existingReduction = $existingQuantities[$idKey] ?? 0;
                    $diff = $quantityReduction - $existingReduction;

                    if ($diff > 0 && $stock->quantity < $diff) {
                        throw ValidationException::withMessages([
                            'medicines' => "Insufficient stock for {$item['name']} ({$stock->quantity} available).",
                        ]);
                    }

                    if ($diff !== 0) {
                        $stock->update([
                            'quantity' => $stock->quantity - $diff,
                        ]);
                    }

                    $storedMedicines[] = [
                        'id' => $idKey,
                        'label' => trim(strtoupper($stock->medicine?->name ?? '').' | '.($stock->category?->name ?? '').' | '.($stock->size?->name ?? '')),
                        'quantity' => $quantityReduction,
                    ];
                } else {
                    $idKey = trim(strtoupper($item['name']).' | '.strtoupper($item['category']).' | '.strtoupper($item['size']));
                    $storedMedicines[] = [
                        'id' => $idKey,
                        'label' => trim(strtoupper($item['name']).' | '.strtoupper($item['category']).' | '.strtoupper($item['size'])),
                        'quantity' => (int) $item['quantity'],
                    ];
                }
            }

            // Restore stock for any removed inventory medicines only when previously dispensed
            if ($wasDispensed) {
                foreach ($existingQuantities as $idKey => $oldQuantity) {
                    if ($oldQuantity <= 0 || in_array($idKey, $newIds, true)) {
                        continue;
                    }

                    $idParts = array_map('trim', explode('|', (string) $idKey));
                    if (
                        count($idParts) === 3
                        && ctype_digit($idParts[0])
                        && ctype_digit($idParts[1])
                        && ctype_digit($idParts[2])
                    ) {
                        $stock = MedicineStock::where('medicine_id', (int) $idParts[0])
                            ->where('category_id', (int) $idParts[1])
                            ->where('size_id', (int) $idParts[2])
                            ->lockForUpdate()
                            ->first();

                        if ($stock) {
                            $stock->update([
                                'quantity' => $stock->quantity + $oldQuantity,
                            ]);
                        }
                    }
                }
            }

            $lockedAppointment->update([
                'medicines' => $storedMedicines,
                'amount' => (string) $validated['amount'],
                'payment_type' => $validated['payment_type'],
                'medicine_status' => true,
            ]);
        });

        $sessionLabel = Appointment::sessionLabelForSlot($appointment->slot);
        broadcast(new QueueUpdated($sessionLabel))->toOthers();

        $patientName = $appointment->patient?->name ?? 'Walk-in patient';

        return redirect()->route('admin.medicine-tracking')->with('toast', [
            'type' => 'success',
            'message' => "Medicine tracking and payment updated for {$patientName}.",
        ]);
    }

    /**
     * Dispense a doctor-prescribed medicine booking, deduct stock, collect payment, and auto-link Courier Parcel if courier.
     */
    public function updateMedicineBooking(
        UpdateMedicineTrackingBookingRequest $request,
        MedicineBooking $medicineBooking,
    ): RedirectResponse {
        /** @var User $staff */
        $staff = $request->user();

        $updated = $this->medicineBookingService->dispenseFromTracking(
            $medicineBooking,
            $request->validated(),
            $staff,
        );

        broadcast(new MedicineBookingUpdated($updated, 'updated'));

        $patientName = $updated->patient?->name ?? 'Patient';
        $message = $updated->fulfillment_type === MedicineBooking::FULFILLMENT_COURIER && $updated->courier_parcel_id
            ? "Medicines dispensed, payment logged, and Courier Parcel #{$updated->courier_parcel_id} created for {$patientName}."
            : "Medicines dispensed and payment logged for {$patientName}.";

        return redirect()
            ->route('admin.medicine-tracking', ['tab' => 'bookings'])
            ->with('toast', [
                'type' => 'success',
                'message' => $message,
            ]);
    }

    /**
     * Transform a MedicineBooking for the Medicine Tracking counter workspace.
     *
     * @return array<string, mixed>
     */
    private function transformMedicineBooking(MedicineBooking $booking, bool $detailed = false): array
    {
        $patient = $booking->patient;
        $fallbackAddress = collect([
            $patient?->effectiveAddress(),
            $patient?->effectiveCity(),
        ])->filter(fn ($v) => filled($v))->unique()->implode(', ');

        $medicines = $booking->parsedMedicines();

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
            'fulfillmentType' => $booking->fulfillment_type,
            'fulfillmentLabel' => $booking->fulfillmentTypeLabel(),
            'improvementPercentage' => $booking->improvement_percentage,
            'status' => $booking->status,
            'statusLabel' => $booking->statusLabel(),
            'deliveryAddress' => filled($booking->delivery_address)
                ? $booking->delivery_address
                : ($fallbackAddress !== '' ? $fallbackAddress : null),
            'requestedDays' => $booking->requested_days,
            'daysPrescription' => $booking->days_prescription ?? $booking->requested_days,
            'followUpDate' => $booking->follow_up_date?->format('d M Y'),
            'complaints' => $booking->complaints,
            'medicationInstructions' => $booking->medication_instructions,
            'staffNotes' => $booking->staff_notes,
            'amount' => $booking->amount !== null ? (string) $booking->amount : null,
            'paymentType' => $booking->payment_type,
            'paymentStatus' => $booking->payment_status,
            'courierParcelId' => $booking->courier_parcel_id,
            'medicinesCount' => count($medicines),
            'bookedByLabel' => $booking->bookedByPatient
                ? "Online by {$booking->bookedByPatient->name}"
                : ($booking->bookedByUser ? "Desk by {$booking->bookedByUser->name}" : 'Online'),
            'createdAtLabel' => $booking->created_at?->timezone(BookingSetting::CLINIC_TIMEZONE)->format('d M Y, g:i A'),
        ];

        if ($detailed) {
            $data['medicines'] = $medicines;
        }

        return $data;
    }
}
