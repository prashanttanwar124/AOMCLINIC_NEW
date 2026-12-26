<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\CourierParcel;
use App\Models\MedicineBooking;
use App\Models\MedicineStock;
use App\Models\MissedAppointment;
use App\Models\Patient;
use App\Rules\ValidPhoneNumber;
use App\Services\BalancePaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PatientController extends Controller
{
    public function __construct(
        private readonly BalancePaymentService $balancePaymentService,
    ) {}

    /**
     * Search patients by name, email, or phone.
     */
    public function search(Request $request): JsonResponse
    {
        $search = $request->query('query');

        $matchedIds = filled($search)
            ? Patient::matchingIdsForSearch((string) $search)
            : null;

        if ($matchedIds === []) {
            return response()->json([]);
        }

        $patientsQuery = Patient::query()
            ->with([
                'parent',
                'children' => fn ($q) => $q->withCount('appointments'),
            ])
            ->withCount('appointments')
            ->when(
                $matchedIds !== null,
                fn ($q) => $q->whereIn('id', $matchedIds),
                fn ($q) => $q->search($search),
            );

        $trimmedSearch = trim((string) $search);

        if ($trimmedSearch !== '') {
            $lowerSearch = Str::lower($trimmedSearch);
            $escapedSearch = addcslashes($lowerSearch, '%_\\');
            $digitsOnly = preg_replace('/\D+/', '', $trimmedSearch) ?? '';

            if (preg_match('/^#?(\d+)$/', $trimmedSearch, $idMatch)) {
                $exactId = (int) $idMatch[1];
                $patientsQuery->orderByRaw(
                    'CASE WHEN id = ? THEN 0 WHEN phone LIKE ? THEN 1 ELSE 2 END',
                    [$exactId, "%{$digitsOnly}%"],
                );
            } else {
                $patientsQuery->orderByRaw(
                    'CASE WHEN LOWER(name) LIKE ? THEN 0 WHEN LOWER(name) LIKE ? THEN 1 ELSE 2 END',
                    ["{$escapedSearch}%", "%{$escapedSearch}%"],
                );
            }
        }

        $patients = $patientsQuery
            ->orderBy('name')
            ->limit(25)
            ->get();

        $allPatientIds = $patients
            ->pluck('id')
            ->merge($patients->flatMap(fn (Patient $patient) => $patient->children->pluck('id')))
            ->unique()
            ->values();

        $activeAppointmentsByPatient = $allPatientIds->isNotEmpty()
            ? Appointment::query()
                ->whereIn('patient_id', $allPatientIds)
                ->dateFrom(BookingSetting::clinicToday())
                ->notCompleted()
                ->orderBy('appointment_date')
                ->orderBy('appointment_order')
                ->get()
                ->groupBy('patient_id')
            : collect();

        $activeMedicineBookingsByPatient = $allPatientIds->isNotEmpty()
            ? MedicineBooking::query()
                ->whereIn('patient_id', $allPatientIds)
                ->whereIn('status', MedicineBooking::ACTIVE_STATUSES)
                ->orderByDesc('id')
                ->get()
                ->groupBy('patient_id')
            : collect();

        $missedCountsByPatient = $allPatientIds->isNotEmpty()
            ? MissedAppointment::query()
                ->selectRaw('patient_id, COUNT(*) as aggregate')
                ->whereIn('patient_id', $allPatientIds)
                ->groupBy('patient_id')
                ->pluck('aggregate', 'patient_id')
                ->map(fn ($count): int => (int) $count)
                ->all()
            : [];

        $familyRootIds = $patients
            ->map(fn (Patient $patient): int => $patient->familyRootId())
            ->unique()
            ->values();

        $blockedFamilyReasons = [];
        if ($familyRootIds->isNotEmpty()) {
            $blockedRows = Patient::query()
                ->select(['id', 'parent_id', 'booking_blocked_reason'])
                ->where('booking_blocked', true)
                ->where(function ($q) use ($familyRootIds): void {
                    $q->whereIn('id', $familyRootIds)
                        ->orWhereIn('parent_id', $familyRootIds);
                })
                ->get();

            foreach ($blockedRows as $blockedRow) {
                $rootId = (int) ($blockedRow->parent_id ?? $blockedRow->id);
                if (! array_key_exists($rootId, $blockedFamilyReasons) || ($blockedFamilyReasons[$rootId] === null && filled($blockedRow->booking_blocked_reason))) {
                    $blockedFamilyReasons[$rootId] = filled($blockedRow->booking_blocked_reason)
                        ? trim((string) $blockedRow->booking_blocked_reason)
                        : null;
                }
            }
        }

        return response()->json(
            $patients->map(function (Patient $patient) use ($activeAppointmentsByPatient, $activeMedicineBookingsByPatient, $missedCountsByPatient, $blockedFamilyReasons): array {
                $effectivePhone = $patient->effectivePhone();

                $rawAddress = $patient->address ?: $patient->parent?->address;
                $rawCity = $patient->city ?: $patient->parent?->city;
                $deliveryAddress = collect([$rawAddress, $rawCity])
                    ->filter(fn ($v) => filled($v))
                    ->unique()
                    ->implode(', ');

                $compactPhone = $effectivePhone !== null
                    ? preg_replace('/\s+/', '', $effectivePhone)
                    : null;

                $dependentSuffix = $patient->parent ? " [Dependent of {$patient->parent->name}]" : '';

                /** @var Appointment|null $activeAppointment */
                $activeAppointment = $activeAppointmentsByPatient->get($patient->id)?->first();
                /** @var MedicineBooking|null $activeMedicineBooking */
                $activeMedicineBooking = $activeMedicineBookingsByPatient->get($patient->id)?->first();

                $familyRootId = $patient->familyRootId();
                $isFamilyBlocked = array_key_exists($familyRootId, $blockedFamilyReasons) || (bool) $patient->booking_blocked;
                $familyBlockedReason = $isFamilyBlocked
                    ? ($patient->booking_blocked_reason ?: ($blockedFamilyReasons[$familyRootId] ?? null))
                    : null;

                return [
                    'id' => $patient->id,
                    'name' => $patient->name,
                    'email' => $patient->email ?: $patient->parent?->email,
                    'phone' => $effectivePhone,
                    'address' => $deliveryAddress !== '' ? $deliveryAddress : $rawAddress,
                    'city' => $rawCity,
                    'delivery_address' => $deliveryAddress !== '' ? $deliveryAddress : $rawAddress,
                    'parent_id' => $patient->parent_id,
                    'parent_name' => $patient->parent?->name,
                    'has_prior_appointments' => $patient->appointments_count > 0,
                    'has_dependents' => $patient->children->isNotEmpty(),
                    'no_show_flagged' => (bool) $patient->no_show_flagged,
                    'booking_blocked' => $isFamilyBlocked,
                    'booking_blocked_reason' => $familyBlockedReason,
                    'missed_appointments_count' => $missedCountsByPatient[$patient->id] ?? 0,
                    'active_appointment' => Appointment::activeUpcomingSummary($activeAppointment),
                    'active_medicine_booking' => MedicineBooking::activeSummary($activeMedicineBooking),
                    'children' => $patient->children->map(function (Patient $child) use ($activeAppointmentsByPatient, $activeMedicineBookingsByPatient, $missedCountsByPatient, $effectivePhone, $patient, $rawAddress, $rawCity, $isFamilyBlocked, $familyBlockedReason): array {
                        /** @var Appointment|null $childActiveAppointment */
                        $childActiveAppointment = $activeAppointmentsByPatient->get($child->id)?->first();
                        /** @var MedicineBooking|null $childActiveMedicineBooking */
                        $childActiveMedicineBooking = $activeMedicineBookingsByPatient->get($child->id)?->first();
                        $childDeliveryAddress = collect([$child->address ?: $rawAddress, $child->city ?: $rawCity])->filter(fn ($v) => filled($v))->unique()->implode(', ') ?: $rawAddress;
                        $childBlocked = $isFamilyBlocked || (bool) $child->booking_blocked;

                        return [
                            'id' => $child->id,
                            'name' => $child->name,
                            'phone' => $child->setRelation('parent', $patient)->effectivePhone() ?? $effectivePhone,
                            'address' => $childDeliveryAddress,
                            'delivery_address' => $childDeliveryAddress,
                            'parent_id' => $patient->id,
                            'parent_name' => $patient->name,
                            'has_prior_appointments' => $child->appointments_count > 0,
                            'no_show_flagged' => (bool) $child->no_show_flagged,
                            'booking_blocked' => $childBlocked,
                            'booking_blocked_reason' => $childBlocked ? ($child->booking_blocked_reason ?: $familyBlockedReason) : null,
                            'missed_appointments_count' => $missedCountsByPatient[$child->id] ?? 0,
                            'active_appointment' => Appointment::activeUpcomingSummary($childActiveAppointment),
                            'active_medicine_booking' => MedicineBooking::activeSummary($childActiveMedicineBooking),
                        ];
                    })->values()->all(),
                    'label' => $patient->name.' (#'.$patient->id.')'.$dependentSuffix.($compactPhone ? " - {$compactPhone}" : ($patient->email ? " - {$patient->email}" : '')),
                ];
            })
        );
    }

    /**
     * Get the consolidated clinical and delivery history of a patient.
     */
    public function history(Patient $patient): JsonResponse
    {
        $appointments = $patient->appointments()
            ->with('vital')
            ->orderByDesc('appointment_date')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn ($apt) => [
                'type' => 'appointment',
                'id' => $apt->id,
                'date' => $apt->appointment_date?->toDateString(),
                'title' => 'Appointment: '.$apt->appointment_number,
                'appointment_type' => $apt->appointment_type,
                'status' => $apt->status,
                'amount' => $apt->amount,
                'paid_amount' => $apt->collectedAmount(),
                'balance_due' => $apt->balanceDue(),
                'payment_type' => $apt->payment_type,
                'payment_status' => $apt->effectivePaymentStatus(),
                'slot' => $apt->slot,
                'purpose' => $apt->purpose_of_appointment,
                'complaint' => $apt->chief_complaint,
                'presenting_complaint' => $apt->present_complaint,
                'associated_complaint' => $apt->associated_complaint,
                'past_history' => $apt->past_history,
                'diagnosis' => $apt->diagnosis,
                'treatment' => $apt->treatment,
                'medication_instructions' => $apt->medication_instructions,
                'staff_notes' => $apt->staff_notes,
                'medicines' => $apt->medicines ?? [],
                'vitals' => $apt->vital ? [
                    'weight' => $apt->vital->weight,
                    'temp' => $apt->vital->temperature,
                    'bp' => $apt->vital->blood_pressure,
                    'pulse' => $apt->vital->pulse_rate,
                    'spo2' => $apt->vital->spo2,
                    'medical_history' => is_array($apt->vital->medical_history) ? $apt->vital->medical_history : [],
                    'medical_history_other' => $apt->vital->medical_history_other,
                    'notes' => $apt->vital->notes,
                ] : null,
            ]);

        $parcels = $patient->courierParcels()
            ->orderByDesc('parcel_date')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn ($parcel) => [
                'type' => 'parcel',
                'id' => $parcel->id,
                'date' => $parcel->parcel_date?->toDateString(),
                'title' => 'Courier Parcel',
                'parcel_status' => $parcel->parcel_status,
                'payment_status' => $parcel->payment_status,
                'payment_type' => $parcel->payment_type,
                'amount' => $parcel->amount,
                'paid_amount' => $parcel->collectedAmount(),
                'balance_due' => $parcel->balanceDue(),
                'medicines' => $parcel->medicines ?? [],
                'address' => $parcel->address,
                'complaints' => $parcel->complaints,
                'days_prescription' => $parcel->days_prescription,
                'notes' => $parcel->notes,
                'delivered_date' => $parcel->delivered_date?->toDateString(),
                'instructions_given' => (bool) $parcel->instructions_given,
                'instruction_note' => $parcel->instruction_note,
            ]);

        $medicineBookings = $patient->medicineBookings()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (MedicineBooking $booking): array => [
                'type' => 'medicine_booking',
                'id' => $booking->id,
                'date' => $booking->created_at?->timezone(BookingSetting::CLINIC_TIMEZONE)->toDateString(),
                'title' => "Medicine Booking #MB-{$booking->id}",
                'status' => $booking->statusLabel(),
                'status_key' => $booking->status,
                'fulfillment_label' => $booking->fulfillmentTypeLabel(),
                'improvement_percentage' => $booking->improvement_percentage,
                'payment_status' => $booking->payment_status,
                'payment_type' => $booking->payment_type,
                'amount' => $booking->amount,
                'paid_amount' => $booking->collectedAmount(),
                'balance_due' => $booking->balanceDue(),
                'medicines' => $booking->parsedMedicines(),
                'chief_complaint' => $booking->chief_complaint,
                'complaints' => $booking->complaints,
                'days_prescription' => $booking->days_prescription ?? $booking->requested_days,
                'address' => $booking->delivery_address,
                'medication_instructions' => $booking->medication_instructions,
                'notes' => $booking->staff_notes,
            ]);

        $timeline = $appointments
            ->concat($medicineBookings)
            ->concat($parcels)
            ->sortByDesc('date')
            ->take(10)
            ->values();

        $patient->loadMissing('parent');
        $balanceTotals = $this->balancePaymentService->patientBalanceTotals([$patient->id]);
        $patientBalance = $balanceTotals[$patient->id] ?? ['total_due' => 0.0, 'due_count' => 0];

        return response()->json([
            'patient' => [
                'id' => $patient->id,
                'name' => $patient->name,
                'email' => $patient->email,
                'phone' => $patient->effectivePhone(),
            ],
            'balanceSummary' => [
                'totalDue' => $patientBalance['total_due'],
                'dueCount' => $patientBalance['due_count'],
            ],
            'timeline' => $timeline,
        ]);
    }

    /**
     * Get the complete chronological medicine history (all appointments + courier parcels) for a patient.
     */
    public function medicineHistory(Patient $patient): JsonResponse
    {
        $allAppointments = $patient->appointments()
            ->orderByDesc('appointment_date')
            ->orderByDesc('id')
            ->get();

        $patient->setRelation('appointments', $allAppointments);

        $allParcels = $patient->courierParcels()
            ->orderByDesc('parcel_date')
            ->orderByDesc('id')
            ->get();

        $allMedicineBookings = $patient->medicineBookings()
            ->whereIn('status', [
                MedicineBooking::STATUS_READY,
                MedicineBooking::STATUS_DISPATCHED,
                MedicineBooking::STATUS_COMPLETED,
            ])
            ->orderByDesc('fulfilled_at')
            ->orderByDesc('id')
            ->get();

        $needsStockLookup = $allParcels->contains(fn (CourierParcel $parcel): bool => ! empty($parcel->medicines))
            || $allMedicineBookings->contains(fn (MedicineBooking $booking): bool => ! empty($booking->medicines))
            || $allAppointments->contains(function (Appointment $apt): bool {
                foreach ($apt->medicines ?? [] as $med) {
                    if (is_string($med) && trim($med) !== '') {
                        return true;
                    }
                }

                return false;
            });

        $stockLookup = [];
        if ($needsStockLookup) {
            MedicineStock::query()
                ->with(['medicine', 'category', 'size'])
                ->get()
                ->each(function (MedicineStock $stock) use (&$stockLookup): void {
                    $parts = collect([
                        $stock->medicine?->name ?? '',
                        $stock->category?->name ?? '',
                        $stock->size?->name ?? '',
                    ])
                        ->map(fn (string $part): string => trim($part))
                        ->filter(fn (string $part): bool => $part !== '')
                        ->values();

                    if ($parts->isEmpty()) {
                        return;
                    }

                    $normalizedKey = Str::upper($parts->implode(' | '));
                    $label = Str::upper($parts->first()).($parts->count() > 1 ? ' | '.$parts->slice(1)->implode(' | ') : '');

                    $stockLookup[$normalizedKey] = [
                        'id' => "{$stock->medicine_id} | {$stock->category_id} | {$stock->size_id}",
                        'label' => $label,
                        'medicine_id' => (string) $stock->medicine_id,
                        'category_id' => (string) $stock->category_id,
                        'size_id' => (string) $stock->size_id,
                    ];
                });
        }

        $normalizeMedicines = static function (array $rawMedicines) use ($stockLookup): array {
            $normalized = [];

            foreach ($rawMedicines as $med) {
                if (is_array($med)) {
                    $label = trim((string) ($med['label'] ?? $med['name'] ?? ''));
                    $id = trim((string) ($med['id'] ?? $label));

                    if ($label === '' && $id === '') {
                        continue;
                    }

                    $entry = [
                        'id' => $id !== '' ? $id : $label,
                        'label' => $label !== '' ? $label : $id,
                    ];

                    foreach (['medicine_id', 'category_id', 'size_id'] as $metaKey) {
                        if (filled($med[$metaKey] ?? null)) {
                            $entry[$metaKey] = (string) $med[$metaKey];
                        }
                    }

                    $normalized[] = $entry;

                    continue;
                }

                if (is_string($med)) {
                    $trimmed = trim($med);
                    if ($trimmed === '') {
                        continue;
                    }

                    $lookupKey = Str::upper(
                        collect(explode('|', $trimmed))
                            ->map(fn (string $part): string => trim($part))
                            ->filter(fn (string $part): bool => $part !== '')
                            ->implode(' | ')
                    );

                    if (isset($stockLookup[$lookupKey])) {
                        $normalized[] = $stockLookup[$lookupKey];
                    } else {
                        $normalized[] = [
                            'id' => $trimmed,
                            'label' => $trimmed,
                        ];
                    }
                }
            }

            return $normalized;
        };

        $appointmentEntries = $allAppointments
            ->map(function (Appointment $apt) use ($patient, $normalizeMedicines): ?array {
                $medicines = $normalizeMedicines($apt->parsedMedicines());
                $daysPrescription = $apt->days_prescription !== null && (int) $apt->days_prescription > 0
                    ? (int) $apt->days_prescription
                    : null;
                $hasContent = ! empty($medicines)
                    || filled($apt->chief_complaint)
                    || filled($apt->diagnosis)
                    || filled($apt->medication_instructions)
                    || filled($apt->treatment)
                    || $daysPrescription !== null;

                if (! $hasContent) {
                    return null;
                }

                $sessionLabel = Appointment::sessionLabelForSlot($apt->slot);
                $typeLabel = $apt->setRelation('patient', $patient)->displayAppointmentType();

                return [
                    'key' => "appointment-{$apt->id}",
                    'source' => 'appointment',
                    'sourceId' => $apt->id,
                    'date' => $apt->appointment_date?->toDateString(),
                    'dateLabel' => $apt->appointment_date?->format('d M Y') ?? 'No date',
                    'badge' => "{$sessionLabel} · {$typeLabel}",
                    'status' => $apt->status ?: 'pending',
                    'appointmentNumber' => $apt->appointment_number,
                    'medicines' => $medicines,
                    'daysPrescription' => $daysPrescription,
                    'instructions' => $apt->medication_instructions,
                    'diagnosis' => $apt->diagnosis,
                    'complaints' => $apt->chief_complaint,
                    'treatment' => $apt->treatment,
                ];
            })
            ->filter()
            ->values();

        $parcelEntries = $allParcels
            ->map(function (CourierParcel $parcel) use ($normalizeMedicines): ?array {
                $medicines = $normalizeMedicines($parcel->medicines ?? []);
                $daysPrescription = $parcel->days_prescription !== null && (int) $parcel->days_prescription > 0
                    ? (int) $parcel->days_prescription
                    : null;
                $hasContent = ! empty($medicines)
                    || filled($parcel->complaints)
                    || filled($parcel->instruction_note)
                    || filled($parcel->notes)
                    || $daysPrescription !== null;

                if (! $hasContent) {
                    return null;
                }

                $statusLabel = str((string) $parcel->parcel_status)->replace('_', ' ')->headline()->toString();

                return [
                    'key' => "parcel-{$parcel->id}",
                    'source' => 'parcel',
                    'sourceId' => $parcel->id,
                    'date' => $parcel->parcel_date?->toDateString(),
                    'dateLabel' => $parcel->parcel_date?->format('d M Y') ?? 'No date',
                    'badge' => "Courier · {$statusLabel}",
                    'status' => $parcel->parcel_status,
                    'appointmentNumber' => null,
                    'medicines' => $medicines,
                    'daysPrescription' => $daysPrescription,
                    'instructions' => $parcel->instruction_note,
                    'diagnosis' => null,
                    'complaints' => $parcel->complaints,
                    'treatment' => $parcel->notes,
                ];
            })
            ->filter()
            ->values();

        $medicineBookingEntries = $allMedicineBookings
            ->map(function (MedicineBooking $booking) use ($normalizeMedicines): ?array {
                $medicines = $normalizeMedicines($booking->parsedMedicines());
                $daysPrescription = $booking->days_prescription !== null && (int) $booking->days_prescription > 0
                    ? (int) $booking->days_prescription
                    : null;
                $hasContent = ! empty($medicines)
                    || filled($booking->chief_complaint)
                    || filled($booking->complaints)
                    || filled($booking->medication_instructions)
                    || filled($booking->staff_notes)
                    || $daysPrescription !== null;

                if (! $hasContent) {
                    return null;
                }

                $entryDate = $booking->fulfilled_at ?? $booking->created_at;

                return [
                    'key' => "medicine-booking-{$booking->id}",
                    'source' => 'medicine_booking',
                    'sourceId' => $booking->id,
                    'date' => $entryDate?->toDateString(),
                    'dateLabel' => $entryDate?->format('d M Y') ?? 'No date',
                    'badge' => "Medicine · {$booking->fulfillmentTypeLabel()}",
                    'status' => $booking->status,
                    'appointmentNumber' => null,
                    'medicines' => $medicines,
                    'daysPrescription' => $daysPrescription,
                    'instructions' => $booking->medication_instructions,
                    'diagnosis' => null,
                    'chiefComplaint' => $booking->chief_complaint,
                    'complaints' => $booking->complaints,
                    'treatment' => $booking->staff_notes,
                ];
            })
            ->filter()
            ->values();

        $entries = $appointmentEntries
            ->concat($medicineBookingEntries)
            ->concat($parcelEntries)
            ->sortByDesc(fn (array $entry): array => [
                $entry['date'] ?? '',
                match ($entry['source']) {
                    'appointment' => 2,
                    'medicine_booking' => 1,
                    default => 0,
                },
                $entry['sourceId'],
            ])
            ->values();

        return response()->json([
            'patientId' => $patient->id,
            'totalCount' => $entries->count(),
            'entries' => $entries->all(),
        ]);
    }

    /**
     * Show the paginated list of all patients with search filter.
     */
    public function index(Request $request): Response
    {
        $id = $request->query('id');
        $search = $request->query('search');
        $filter = $request->query('filter', 'all');

        $clinicBalance = $filter === 'with_balance'
            ? $this->balancePaymentService->clinicPendingBalanceSummary()
            : null;

        $query = Patient::query();

        if ($filter === 'dependents') {
            $query->whereNotNull('parent_id');
        } elseif ($filter === 'account_holders') {
            $query->whereNull('parent_id');
        } elseif ($filter === 'with_balance') {
            $query->whereIn('id', $clinicBalance['patient_ids']);
        }

        if (filled($search)) {
            $matchedPatientIds = Patient::matchingIdsForSearch((string) $search);

            if ($matchedPatientIds === []) {
                $query->whereRaw('1 = 0');
            } elseif ($matchedPatientIds !== null) {
                $query->whereIn('id', $matchedPatientIds);
            } else {
                $query->search($search);
            }
        }

        if (filled($id)) {
            $query->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [(int) $id]);
        }

        $paginated = $query->with([
            'appointments' => fn ($aptQuery) => $aptQuery
                ->select([
                    'id',
                    'patient_id',
                    'appointment_date',
                    'appointment_number',
                    'appointment_order',
                    'slot',
                    'appointment_type',
                    'status',
                    'on_hold',
                    'hold_order',
                    'amount',
                    'purpose_of_appointment',
                ])
                ->withCount('rubricCharts')
                ->orderByDesc('appointment_date')
                ->orderByDesc('id')
                ->limit(15),
            'children',
            'parent',
        ])
            ->withCount('missedAppointments')
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        $balanceTotals = $this->balancePaymentService->patientBalanceTotals(
            $paginated->getCollection()->pluck('id')->all(),
        );

        $paginated->getCollection()->transform(function (Patient $patient) use ($balanceTotals): array {
            $patientBalance = $balanceTotals[$patient->id] ?? ['total_due' => 0.0, 'due_count' => 0];
            $age = $patient->date_of_birth?->age;
            $phone = $patient->effectivePhone();
            $effectiveAddress = $patient->address ?: $patient->parent?->address;
            $effectiveCity = $patient->city ?: $patient->parent?->city;

            $todayDateString = BookingSetting::clinicToday()->toDateString();
            $appointments = $patient->appointments
                ->sortByDesc(fn (Appointment $appointment): array => [
                    $appointment->appointment_date?->toDateString() === $todayDateString ? 1 : 0,
                    $appointment->appointment_date?->toDateString() ?? '',
                    $appointment->id,
                ])
                ->take(15)
                ->values()
                ->map(function (Appointment $appointment) use ($patient, $age, $phone, $effectiveAddress, $effectiveCity): array {
                    $session = Appointment::sessionLabelForSlot($appointment->slot);
                    $queueStatus = match (true) {
                        $appointment->isCompleted() => 'complete',
                        (bool) $appointment->on_hold => 'on_hold',
                        default => 'pending',
                    };

                    return [
                        'id' => $appointment->id,
                        'rubricChartsCount' => (int) ($appointment->rubric_charts_count ?? 0),
                        'appointmentDate' => $appointment->appointment_date?->toDateString(),
                        'appointmentDateLabel' => $appointment->appointment_date?->format('d M Y'),
                        'appointmentNumber' => $appointment->appointment_number,
                        'appointmentSequence' => (int) $appointment->appointment_order,
                        'appointmentType' => $appointment->appointment_type,
                        'amount' => $appointment->amount,
                        'patientName' => $patient->name,
                        'patientNumber' => null,
                        'patientId' => $patient->id,
                        'gender' => $patient->gender ? str($patient->gender)->headline()->toString() : null,
                        'maritalStatus' => Patient::formatMaritalStatus($patient->marital_status),
                        'age' => $age,
                        'phone' => $phone,
                        'email' => $patient->email,
                        'city' => $effectiveCity,
                        'dateOfBirth' => $patient->date_of_birth?->toDateString(),
                        'address' => $effectiveAddress,
                        'session' => $session,
                        'onHold' => (bool) $appointment->on_hold,
                        'holdOrder' => $appointment->hold_order,
                        'queueStatus' => $queueStatus,
                        'status' => $appointment->status,
                        'reasonForVisit' => $appointment->purpose_of_appointment,
                    ];
                })->all();

            $normalizedGender = $this->normalizeGender($patient->gender);
            $normalizedMaritalStatus = $this->normalizeMaritalStatus($patient->marital_status);

            return [
                'id' => $patient->id,
                'patientNumber' => null,
                'name' => $patient->name,
                'email' => $patient->email,
                'phone' => $phone,
                'rawPhone' => $patient->phone ?: $patient->parent?->phone,
                'ownPhone' => $patient->phone,
                'countryCode' => $patient->country_code ?? $patient->parent?->country_code ?? 'IN',
                'countryCallingCode' => $patient->country_calling_code ?? $patient->parent?->country_calling_code ?? '91',
                'gender' => $normalizedGender ? str($normalizedGender)->headline()->toString() : null,
                'genderValue' => $normalizedGender,
                'maritalStatus' => Patient::formatMaritalStatus($normalizedMaritalStatus),
                'maritalStatusValue' => $normalizedMaritalStatus,
                'age' => $age,
                'city' => $effectiveCity,
                'dateOfBirth' => $patient->date_of_birth?->toDateString(),
                'address' => $effectiveAddress,
                'balanceDue' => $patientBalance['total_due'],
                'balanceCount' => $patientBalance['due_count'],
                'noShowFlagged' => (bool) $patient->no_show_flagged,
                'bookingBlocked' => (bool) $patient->booking_blocked,
                'bookingBlockedReason' => $patient->booking_blocked_reason,
                'missedAppointmentsCount' => (int) ($patient->missed_appointments_count ?? 0),
                'appointments' => $appointments,
                'children' => $patient->children->map(fn (Patient $child): array => [
                    'id' => $child->id,
                    'name' => $child->name,
                    'email' => $child->email,
                    'phone' => $child->setRelation('parent', $patient)->effectivePhone() ?? $phone,
                    'ownPhone' => $child->phone,
                    'countryCode' => $child->country_code ?? $patient->country_code ?? 'IN',
                    'countryCallingCode' => $child->country_calling_code ?? $patient->country_calling_code ?? '91',
                    'city' => $child->city ?: $patient->city,
                    'address' => $child->address ?: $patient->address,
                    'gender' => $child->gender ? str($child->gender)->headline()->toString() : null,
                    'maritalStatus' => Patient::formatMaritalStatus($child->marital_status),
                    'age' => $child->date_of_birth?->age,
                ])->all(),
                'parent' => $patient->parent ? [
                    'id' => $patient->parent->id,
                    'name' => $patient->parent->name,
                    'email' => $patient->parent->email,
                    'phone' => $patient->parent->effectivePhone(),
                ] : null,
            ];
        });

        return Inertia::render('admin/Patients', [
            'patients' => $paginated,
            'balanceSummary' => function () use ($clinicBalance): array {
                $summary = $clinicBalance ?? $this->balancePaymentService->clinicPendingBalanceSummary();

                return [
                    'totalDue' => $summary['total_due'],
                    'dueCount' => $summary['due_count'],
                    'patientsWithBalance' => count($summary['patient_ids']),
                ];
            },
            'filters' => [
                'id' => $id,
                'search' => $search,
                'filter' => $filter,
            ],
        ]);
    }

    /**
     * Store a newly created patient from the admin registry.
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $isDependent = filled($request->input('parent_id'));

        $request->merge([
            'gender' => $this->normalizeGender($request->input('gender')),
            'marital_status' => $this->normalizeMaritalStatus($request->input('marital_status')),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'not_regex:/[<>]/'],
            'email' => ['nullable', 'string', 'email', 'max:255', Rule::unique(Patient::class, 'email')],
            'phone' => [$isDependent ? 'nullable' : 'required', 'string', 'max:30', new ValidPhoneNumber],
            'country_code' => ['nullable', 'string', 'size:2'],
            'country_calling_code' => ['nullable', 'string', 'max:6'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'gender' => ['nullable', 'string', Rule::in(['male', 'female', 'other', 'prefer_not_to_say'])],
            'marital_status' => ['nullable', 'string', Rule::in(Patient::MARITAL_STATUS_VALUES)],
            'city' => [$isDependent ? 'nullable' : 'required', 'string', 'max:255', 'not_regex:/[<>]/'],
            'address' => [$isDependent ? 'nullable' : 'required', 'string', 'max:1000', 'not_regex:/[<>]/'],
            'password' => ['nullable', 'string', Password::default()],
            'parent_id' => ['nullable', 'integer', 'exists:patients,id'],
        ]);

        $parent = filled($validated['parent_id'] ?? null)
            ? Patient::find((int) $validated['parent_id'])
            : null;

        if ($parent && $parent->parent_id !== null) {
            $parent = Patient::find($parent->parent_id) ?? $parent;
        }

        $callingCode = ltrim((string) ($validated['country_calling_code'] ?? $parent?->country_calling_code ?? '91'), '+') ?: '91';
        $rawPhone = trim((string) ($validated['phone'] ?? ''));

        if ($rawPhone !== '' && str_starts_with($rawPhone, "+{$callingCode}")) {
            $rawPhone = trim(substr($rawPhone, strlen("+{$callingCode}")));
        }

        $payload = [
            'name' => $validated['name'],
            'email' => filled($validated['email'] ?? null) ? $validated['email'] : null,
            'phone' => $rawPhone !== '' ? $rawPhone : null,
            'country_code' => strtoupper((string) ($validated['country_code'] ?? $parent?->country_code ?? 'IN')) ?: 'IN',
            'country_calling_code' => $callingCode,
            'date_of_birth' => filled($validated['date_of_birth'] ?? null) ? $validated['date_of_birth'] : null,
            'gender' => filled($validated['gender'] ?? null) ? $validated['gender'] : null,
            'marital_status' => filled($validated['marital_status'] ?? null) ? $validated['marital_status'] : null,
            'city' => filled($validated['city'] ?? null) ? $validated['city'] : $parent?->city,
            'address' => filled($validated['address'] ?? null) ? $validated['address'] : $parent?->address,
            'parent_id' => $parent?->id,
        ];

        if (filled($validated['password'] ?? null)) {
            $payload['password'] = $validated['password'];
        }

        $patient = $this->withPhoneLock($rawPhone, $callingCode, function () use ($rawPhone, $callingCode, $payload): Patient {
            if ($rawPhone !== '') {
                $this->ensureUniquePhone($rawPhone, $callingCode);
            }

            return Patient::create($payload);
        });

        if ($request->expectsJson()) {
            $effectivePhone = $patient->setRelation('parent', $parent)->effectivePhone();

            $deliveryAddress = collect([$patient->address, $patient->city])
                ->filter(fn ($v) => filled($v))
                ->unique()
                ->implode(', ');

            return response()->json([
                'patient' => [
                    'id' => $patient->id,
                    'name' => $patient->name,
                    'email' => $patient->email,
                    'phone' => $effectivePhone,
                    'marital_status' => $patient->marital_status,
                    'address' => $deliveryAddress !== '' ? $deliveryAddress : $patient->address,
                    'city' => $patient->city,
                    'delivery_address' => $deliveryAddress !== '' ? $deliveryAddress : $patient->address,
                    'parent_id' => $patient->parent_id,
                    'parent_name' => $parent?->name,
                    'has_dependents' => false,
                    'children' => [],
                    'label' => $patient->name.' (#'.$patient->id.')'.($effectivePhone ? " - {$effectivePhone}" : ''),
                ],
                'message' => "Patient {$patient->name} added successfully.",
            ]);
        }

        return to_route('admin.patients', ['id' => $patient->id])->with('toast', [
            'type' => 'success',
            'message' => "Patient {$patient->name} added successfully.",
        ]);
    }

    /**
     * Update an existing patient's profile from the admin registry.
     */
    public function update(Request $request, Patient $patient): RedirectResponse
    {
        $isDependent = $patient->parent_id !== null;
        if ($isDependent) {
            $patient->loadMissing('parent');
        }

        $request->merge([
            'gender' => $this->normalizeGender($request->input('gender')),
            'marital_status' => $this->normalizeMaritalStatus($request->input('marital_status')),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'not_regex:/[<>]/'],
            'email' => ['nullable', 'string', 'email', 'max:255', Rule::unique(Patient::class, 'email')->ignore($patient->id)],
            'phone' => [$isDependent ? 'nullable' : 'required', 'string', 'max:30', new ValidPhoneNumber],
            'country_code' => ['nullable', 'string', 'size:2'],
            'country_calling_code' => ['nullable', 'string', 'max:6'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'gender' => ['nullable', 'string', Rule::in(['male', 'female', 'other', 'prefer_not_to_say'])],
            'marital_status' => ['nullable', 'string', Rule::in(Patient::MARITAL_STATUS_VALUES)],
            'city' => [$isDependent ? 'nullable' : 'required', 'string', 'max:255', 'not_regex:/[<>]/'],
            'address' => [$isDependent ? 'nullable' : 'required', 'string', 'max:1000', 'not_regex:/[<>]/'],
            'password' => ['nullable', 'string', Password::default()],
        ]);

        $callingCode = ltrim((string) ($validated['country_calling_code'] ?? $patient->country_calling_code ?? '91'), '+') ?: '91';
        $rawPhone = trim((string) ($validated['phone'] ?? ''));

        if ($rawPhone !== '' && str_starts_with($rawPhone, "+{$callingCode}")) {
            $rawPhone = trim(substr($rawPhone, strlen("+{$callingCode}")));
        }

        if ($isDependent && $rawPhone !== '' && $patient->parent !== null) {
            $parentPhone = trim((string) $patient->parent->phone);
            $parentCalling = ltrim((string) ($patient->parent->country_calling_code ?? '91'), '+') ?: '91';
            if ($this->sameNormalizedPhone($rawPhone, $callingCode, $parentPhone, $parentCalling)) {
                $rawPhone = '';
            }
        }

        $phoneChanged = ! $this->sameNormalizedPhone(
            $rawPhone,
            $callingCode,
            trim((string) $patient->phone),
            ltrim((string) ($patient->country_calling_code ?? '91'), '+') ?: '91',
        );

        $payload = [
            'name' => $validated['name'],
            'email' => filled($validated['email'] ?? null) ? $validated['email'] : null,
            'phone' => $rawPhone !== '' ? $rawPhone : null,
            'country_code' => strtoupper((string) ($validated['country_code'] ?? $patient->country_code ?? 'IN')) ?: 'IN',
            'country_calling_code' => $callingCode,
            'date_of_birth' => filled($validated['date_of_birth'] ?? null) ? $validated['date_of_birth'] : null,
            'gender' => filled($validated['gender'] ?? null) ? $validated['gender'] : null,
            'marital_status' => filled($validated['marital_status'] ?? null) ? $validated['marital_status'] : null,
            'city' => $isDependent
                ? ($patient->parent?->city ?: (filled($validated['city'] ?? null) ? $validated['city'] : $patient->city))
                : (filled($validated['city'] ?? null) ? $validated['city'] : null),
            'address' => $isDependent
                ? ($patient->parent?->address ?: (filled($validated['address'] ?? null) ? $validated['address'] : $patient->address))
                : (filled($validated['address'] ?? null) ? $validated['address'] : null),
        ];

        if (filled($validated['password'] ?? null)) {
            $payload['password'] = $validated['password'];
        }

        [$addressOrCityChanged, $syncedDependentsCount] = $this->withPhoneLock(
            $rawPhone !== '' && $phoneChanged ? $rawPhone : '',
            $callingCode,
            function () use ($patient, $payload, $isDependent, $rawPhone, $callingCode, $phoneChanged): array {
                if ($rawPhone !== '' && $phoneChanged) {
                    $this->ensureUniquePhone($rawPhone, $callingCode, $patient->id);
                }

                return DB::transaction(function () use ($patient, $payload, $isDependent): array {
                    $patient->update($payload);

                    if ($isDependent) {
                        return [false, 0];
                    }

                    $changed = $patient->wasChanged(['address', 'city']);
                    $syncedCount = $patient->children()->update([
                        'city' => $patient->city,
                        'address' => $patient->address,
                    ]);

                    return [$changed, $syncedCount];
                });
            },
        );

        $toastMessage = $addressOrCityChanged && $syncedDependentsCount > 0
            ? "Patient {$patient->name} updated successfully. Address and city synced to {$syncedDependentsCount} linked ".($syncedDependentsCount === 1 ? 'dependent.' : 'dependents.')
            : "Patient {$patient->name} updated successfully.";

        return back()->with('toast', [
            'type' => 'success',
            'message' => $toastMessage,
        ]);
    }

    /**
     * Join another patient (dependent) to this patient (parent) account.
     */
    public function join(Request $request, Patient $patient): RedirectResponse
    {
        $validated = $request->validate([
            'dependent_id' => ['required', 'integer', 'exists:patients,id'],
        ]);

        $dependentId = (int) $validated['dependent_id'];

        if ($dependentId === $patient->id) {
            return back()->withErrors(['dependent_id' => 'A patient cannot be joined to themselves.']);
        }

        [$parentName, $dependentName, $previousParentName] = DB::transaction(function () use ($patient, $dependentId): array {
            $ids = [$patient->id, $dependentId];
            sort($ids);

            $lockedPatients = Patient::query()
                ->whereIn('id', $ids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            /** @var Patient|null $lockedParent */
            $lockedParent = $lockedPatients->get($patient->id);
            /** @var Patient|null $lockedDependent */
            $lockedDependent = $lockedPatients->get($dependentId);

            if ($lockedParent === null || $lockedDependent === null) {
                throw ValidationException::withMessages([
                    'dependent_id' => 'The selected patient could not be found.',
                ]);
            }

            if ($lockedDependent->children()->exists()) {
                throw ValidationException::withMessages([
                    'dependent_id' => 'This patient is an account holder with their own dependents and cannot be linked under another account.',
                ]);
            }

            if ($lockedParent->parent_id !== null) {
                throw ValidationException::withMessages([
                    'dependent_id' => 'A dependent patient account cannot have dependents.',
                ]);
            }

            $previousParentName = null;

            if ($lockedDependent->parent_id !== null) {
                if ($lockedDependent->parent_id === $lockedParent->id) {
                    throw ValidationException::withMessages([
                        'dependent_id' => 'This patient is already linked as a dependent under this account.',
                    ]);
                }

                $previousParentName = Patient::query()
                    ->whereKey($lockedDependent->parent_id)
                    ->value('name');
            }

            // Check for circular dependency
            $visitedIds = [];
            $current = $lockedParent;
            while ($current !== null) {
                if ($current->id === $lockedDependent->id || in_array($current->id, $visitedIds, true)) {
                    throw ValidationException::withMessages([
                        'dependent_id' => 'This would create a circular relationship.',
                    ]);
                }

                $visitedIds[] = $current->id;
                $current = $current->parent_id !== null ? Patient::query()->find($current->parent_id) : null;
            }

            $lockedDependent->update([
                'parent_id' => $lockedParent->id,
                'phone' => null,
                'country_code' => $lockedParent->country_code ?? $lockedDependent->country_code ?? 'IN',
                'country_calling_code' => $lockedParent->country_calling_code ?? $lockedDependent->country_calling_code ?? '91',
                'city' => $lockedParent->city,
                'address' => $lockedParent->address,
            ]);

            return [$lockedParent->name, $lockedDependent->name, is_string($previousParentName) ? $previousParentName : null];
        });

        $message = $previousParentName !== null
            ? "{$dependentName} moved from {$previousParentName}'s account and linked under {$parentName}'s account."
            : "{$dependentName} successfully added as a dependent under {$parentName}'s account.";

        return back()->with('toast', [
            'type' => 'success',
            'message' => $message,
        ]);
    }

    /**
     * Unlink this patient from their parent account and assign their own phone number and address.
     */
    public function unlink(Request $request, Patient $patient): RedirectResponse
    {
        if ($patient->parent_id === null) {
            $message = "{$patient->name} is already a standalone primary account and cannot be unlinked.";

            return back()
                ->withErrors(['patient' => $message])
                ->with('toast', [
                    'type' => 'error',
                    'message' => $message,
                ]);
        }

        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:30', new ValidPhoneNumber],
            'country_code' => ['nullable', 'string', 'size:2'],
            'country_calling_code' => ['nullable', 'string', 'max:6'],
            'city' => ['required', 'string', 'max:255', 'not_regex:/[<>]/'],
            'address' => ['required', 'string', 'max:1000', 'not_regex:/[<>]/'],
        ]);

        $unlinkCallingCode = ltrim((string) ($validated['country_calling_code'] ?? $patient->country_calling_code ?? '91'), '+') ?: '91';
        $unlinkRawPhone = trim((string) $validated['phone']);

        if ($unlinkRawPhone !== '' && str_starts_with($unlinkRawPhone, "+{$unlinkCallingCode}")) {
            $unlinkRawPhone = trim(substr($unlinkRawPhone, strlen("+{$unlinkCallingCode}")));
        }

        $parentName = $this->withPhoneLock($unlinkRawPhone, $unlinkCallingCode, fn (): string => DB::transaction(function () use ($patient, $validated): string {
            /** @var Patient $lockedPatient */
            $lockedPatient = Patient::query()
                ->with('parent')
                ->lockForUpdate()
                ->findOrFail($patient->id);

            if ($lockedPatient->parent_id === null) {
                throw ValidationException::withMessages([
                    'patient' => "{$lockedPatient->name} is already a standalone primary account and cannot be unlinked.",
                ]);
            }

            $parent = $lockedPatient->parent;
            $callingCode = ltrim((string) ($validated['country_calling_code'] ?? $lockedPatient->country_calling_code ?? $parent?->country_calling_code ?? '91'), '+') ?: '91';
            $rawPhone = trim((string) $validated['phone']);

            if ($rawPhone !== '' && str_starts_with($rawPhone, "+{$callingCode}")) {
                $rawPhone = trim(substr($rawPhone, strlen("+{$callingCode}")));
            }

            if ($parent && filled($parent->phone)) {
                $normalizeDigits = static fn (?string $value): string => preg_replace('/\D+/', '', (string) $value) ?? '';
                $submittedDigits = $normalizeDigits($rawPhone);
                $parentDigits = $normalizeDigits($parent->phone);
                $submittedFullDigits = $normalizeDigits($callingCode.$rawPhone);
                $parentFullDigits = $normalizeDigits(($parent->country_calling_code ?? '91').$parent->phone);

                if (
                    ($submittedDigits !== '' && $submittedDigits === $parentDigits)
                    || ($submittedFullDigits !== '' && $submittedFullDigits === $parentFullDigits)
                ) {
                    throw ValidationException::withMessages([
                        'phone' => "The phone number must be different from {$parent->name}'s phone number.",
                    ]);
                }
            }

            $this->ensureUniquePhone($rawPhone, $callingCode, $lockedPatient->id);

            $lockedPatient->update([
                'parent_id' => null,
                'phone' => $rawPhone,
                'country_code' => strtoupper((string) ($validated['country_code'] ?? $lockedPatient->country_code ?? $parent?->country_code ?? 'IN')) ?: 'IN',
                'country_calling_code' => $callingCode,
                'city' => filled($validated['city'] ?? null) ? $validated['city'] : null,
                'address' => $validated['address'],
            ]);

            return $parent ? $parent->name : 'parent';
        }));

        return back()->with('toast', [
            'type' => 'success',
            'message' => "{$patient->name} unlinked from {$parentName}'s account successfully.",
        ]);
    }

    /**
     * Compare two phone numbers by normalized local/full digits.
     */
    private function sameNormalizedPhone(string $rawA, string $callingA, string $rawB, string $callingB): bool
    {
        if (trim($rawA) === '' && trim($rawB) === '') {
            return true;
        }

        return Patient::phonesMatch($rawA, $callingA, $rawB, $callingB);
    }

    /**
     * Execute a write operation under a short per-phone lock to prevent concurrent duplicate registrations.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    private function withPhoneLock(string $rawPhone, string $callingCode, callable $callback): mixed
    {
        $normalized = Patient::normalizePhoneForLookup($rawPhone, $callingCode);

        if ($normalized === null) {
            return $callback();
        }

        return Cache::lock("patient_phone_unique:{$normalized}", 10)->block(5, $callback);
    }

    /**
     * Ensure no other patient already uses the same normalized phone number.
     */
    private function ensureUniquePhone(string $rawPhone, string $callingCode, ?int $ignorePatientId = null): void
    {
        $duplicate = Patient::findDuplicateByPhone($rawPhone, $callingCode, $ignorePatientId);

        if ($duplicate !== null) {
            throw ValidationException::withMessages([
                'phone' => "This phone number is already registered to {$duplicate->name}. If this is a family member, add them as a dependent instead.",
            ]);
        }
    }

    /**
     * Normalize legacy or case-variant gender strings (e.g. "Female", "M", "") to canonical option values.
     */
    private function normalizeGender(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $normalized = Str::of($value)
            ->trim()
            ->lower()
            ->replace(['-', ' '], '_')
            ->replaceMatches('/_+/', '_')
            ->toString();

        if ($normalized === '') {
            return null;
        }

        return match ($normalized) {
            'm' => 'male',
            'f' => 'female',
            default => $normalized,
        };
    }

    /**
     * Normalize case-variant or empty marital status strings to canonical option values.
     */
    private function normalizeMaritalStatus(mixed $value): ?string
    {
        return Patient::normalizeMaritalStatus($value);
    }
}
