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
use App\Services\EarningsReportService;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AppointmentController extends Controller
{
    /**
     * Show the paginated list of all appointments.
     */
    public function index(Request $request): Response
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
            $baseQuery->where(function ($q) use ($search) {
                $q->whereHas('patient', function ($pq) use ($search) {
                    $pq->search($search);
                })
                    ->orWhere('appointment_number', 'like', "%{$search}%")
                    ->orWhere('diagnosis', 'like', "%{$search}%")
                    ->orWhere('chief_complaint', 'like', "%{$search}%")
                    ->orWhere('purpose_of_appointment', 'like', "%{$search}%");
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

        // Compute status & billing summary via indexed Eloquent queries (never sum full unbounded DB)
        $isUnboundedAllDates = ! filled($dateFrom) && ! filled($dateTo) && ! $hasNonDateFilter;
        $totalCount = (clone $baseQuery)->count();
        $pendingCount = (clone $baseQuery)->where('on_hold', false)->notCompleted()->count();
        $onHoldCount = (clone $baseQuery)->where('on_hold', true)->notCompleted()->count();
        $completeCount = max(0, $totalCount - $pendingCount - $onHoldCount);
        $pendingBalance = Appointment::pendingBalanceSummaryForQuery($baseQuery);

        $summary = [
            'total' => $totalCount,
            'today' => Appointment::query()->onDate(BookingSetting::clinicToday())->count(),
            'pending' => $pendingCount,
            'on_hold' => $onHoldCount,
            'complete' => $completeCount,
            'revenue' => $isUnboundedAllDates ? null : Appointment::collectedRevenueForQuery($baseQuery),
            'pending_balance' => $pendingBalance['amount'],
            'pending_balance_count' => $pendingBalance['count'],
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

        $paginated = $query->with([
            'patient:id,parent_id,name,email,phone,country_calling_code,date_of_birth,gender,marital_status,city,address,no_show_flagged,booking_blocked',
            'patient.parent:id,phone,country_calling_code,city,address',
            'patient.appointments' => fn ($query) => $query->withCount('rubricCharts'),
            'patient.appointments.vital',
            'vital',
        ])
            ->withCount('rubricCharts')
            ->orderByDesc('appointment_date')
            ->orderByRaw("CASE slot WHEN 'M' THEN 0 WHEN 'E' THEN 1 ELSE 2 END")
            ->orderBy('appointment_order')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        // We transform the paginated items preserving the pagination wrapper metadata
        $paginated->getCollection()->transform(function (Appointment $appointment): array {
            $patient = $appointment->patient;
            $age = $patient?->date_of_birth?->age;
            $phone = $patient?->effectivePhone();
            $session = Appointment::sessionLabelForSlot($appointment->slot);
            $queueStatus = match (true) {
                Str::lower((string) $appointment->status) === 'complete' => 'complete',
                $appointment->on_hold => 'on_hold',
                default => 'pending',
            };

            $patientAppointments = $patient?->appointments ?? collect();
            $todayDateString = BookingSetting::clinicToday()->toDateString();
            $patientAppointments = $patientAppointments
                ->sortByDesc(fn (Appointment $apt): array => [
                    $apt->appointment_date?->toDateString() === $todayDateString ? 1 : 0,
                    $apt->id === $appointment->id ? 1 : 0,
                    $apt->appointment_date?->toDateString() ?? '',
                    $apt->id,
                ])
                ->take(15)
                ->values();

            $history = $patientAppointments->map(fn (Appointment $apt): array => [
                'id' => $apt->id,
                'appointmentDate' => $apt->appointment_date?->toDateString(),
                'appointmentDateLabel' => $apt->appointment_date?->format('d M Y'),
                'appointmentType' => $apt->setRelation('patient', $patient)->displayAppointmentType(),
                'session' => Appointment::sessionLabelForSlot($apt->slot),
                'status' => $apt->status,
                'rubricChartsCount' => (int) ($apt->rubric_charts_count ?? 0),
                'editable' => [
                    'purpose_of_appointment' => $apt->purpose_of_appointment,
                    'chief_complaint' => $apt->chief_complaint,
                    'present_complaint' => $apt->present_complaint,
                    'associated_complaint' => $apt->associated_complaint,
                    'past_history' => $apt->past_history,
                    'family_history_father_side' => $apt->family_history_father_side,
                    'family_history_mother_side' => $apt->family_history_mother_side,
                    'history_of_vaccination' => $apt->history_of_vaccination,
                    'addiction' => $apt->addiction,
                    'diet' => $apt->diet,
                    'occupation' => $apt->occupation,
                    'number_of_children' => $apt->number_of_children,
                    'medicine_taking' => $apt->medicine_taking,
                    'appetite' => $apt->appetite,
                    'thirst' => $apt->thirst,
                    'sleep' => $apt->sleep,
                    'urine' => $apt->urine,
                    'stool' => $apt->stool,
                    'pysical_examination' => $apt->pysical_examination,
                    'as_a_person' => $apt->as_a_person,
                    'nature_of_person' => $apt->nature_of_person,
                    'anxiety' => $apt->anxiety,
                    'fear' => $apt->fear,
                    'nature' => $apt->nature,
                    'dreams' => $apt->dreams,
                    'desire' => $apt->desire,
                    'craving' => $apt->craving,
                    'diagnosis' => $apt->diagnosis,
                    'treatment' => $apt->treatment,
                    'medication_instructions' => $apt->medication_instructions,
                    'staff_notes' => $apt->staff_notes,
                    'follow_up_day' => $apt->follow_up_day?->toDateString(),
                    'follow_up_reminder_blocked' => (bool) $apt->follow_up_reminder_blocked,
                    'days_prescription' => $apt->days_prescription,
                    'amount' => $apt->amount,
                    'medicines' => $apt->parsedMedicines(),
                    'temperature' => $apt->vital?->temperature ?? '',
                    'weight' => $apt->vital?->weight ?? '',
                    'blood_pressure' => $apt->vital?->blood_pressure ?? '',
                    'pulse_rate' => $apt->vital?->pulse_rate ?? '',
                    'spo2' => $apt->vital?->spo2 ?? '',
                    'medical_history' => $apt->vital?->medical_history ?? [],
                    'medical_history_other' => $apt->vital?->medical_history_other ?? '',
                    'notes' => $apt->vital?->notes ?? '',
                ],
            ])->all();

            return [
                'id' => $appointment->id,
                'rubricChartsCount' => (int) ($appointment->rubric_charts_count ?? 0),
                'history' => $history,
                'appointmentDate' => $appointment->appointment_date?->toDateString(),
                'appointmentNumber' => $appointment->appointment_number,
                'appointmentSequence' => (int) $appointment->appointment_order,
                'appointmentType' => $appointment->displayAppointmentType(),
                'isNewPatient' => $appointment->isFirstTimeVisit(),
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
                'onHold' => $appointment->on_hold,
                'holdOrder' => $appointment->hold_order,
                'queueStatus' => $queueStatus,
                'status' => $appointment->status,
                'reasonForVisit' => $appointment->purpose_of_appointment,
                'details' => [
                    'associatedComplaint' => $appointment->associated_complaint,
                    'chiefComplaint' => $appointment->chief_complaint,
                    'presentingComplaint' => $appointment->present_complaint,
                    'medicalHistory' => $appointment->past_history,
                    'paternalFamilyHistory' => $appointment->family_history_father_side,
                    'maternalFamilyHistory' => $appointment->family_history_mother_side,
                    'vaccinationHistory' => $appointment->history_of_vaccination,
                    'addictionHistory' => $appointment->addiction,
                    'dietaryHabits' => $appointment->diet,
                    'occupation' => $appointment->occupation,
                    'childrenCount' => is_numeric($appointment->number_of_children) ? (int) $appointment->number_of_children : null,
                    'currentMedications' => $appointment->medicine_taking,
                    'appetite' => $appointment->appetite,
                    'thirst' => $appointment->thirst,
                    'sleepPattern' => $appointment->sleep,
                    'urination' => $appointment->urine,
                    'bowelMovements' => $appointment->stool,
                    'physicalExamination' => $appointment->pysical_examination,
                    'personalityNotes' => $appointment->as_a_person,
                    'temperament' => $appointment->nature_of_person,
                    'anxietyNotes' => $appointment->anxiety,
                    'fearNotes' => $appointment->fear,
                    'generalNature' => $appointment->nature,
                    'dreamNotes' => $appointment->dreams,
                    'desires' => $appointment->desire,
                    'cravings' => $appointment->craving,
                    'followUpDate' => $this->formatDate($appointment->follow_up_day),
                    'prescriptionDays' => $appointment->days_prescription,
                    'medicationInstructions' => $appointment->medication_instructions,
                    'staffNotes' => $appointment->staff_notes,
                    'diagnosisNotes' => $appointment->diagnosis,
                    'treatmentNotes' => $appointment->treatment,
                ],
                'editable' => [
                    'purpose_of_appointment' => $appointment->purpose_of_appointment,
                    'chief_complaint' => $appointment->chief_complaint,
                    'present_complaint' => $appointment->present_complaint,
                    'associated_complaint' => $appointment->associated_complaint,
                    'past_history' => $appointment->past_history,
                    'family_history_father_side' => $appointment->family_history_father_side,
                    'family_history_mother_side' => $appointment->family_history_mother_side,
                    'history_of_vaccination' => $appointment->history_of_vaccination,
                    'addiction' => $appointment->addiction,
                    'diet' => $appointment->diet,
                    'occupation' => $appointment->occupation,
                    'number_of_children' => $appointment->number_of_children,
                    'medicine_taking' => $appointment->medicine_taking,
                    'appetite' => $appointment->appetite,
                    'thirst' => $appointment->thirst,
                    'sleep' => $appointment->sleep,
                    'urine' => $appointment->urine,
                    'stool' => $appointment->stool,
                    'pysical_examination' => $appointment->pysical_examination,
                    'as_a_person' => $appointment->as_a_person,
                    'nature_of_person' => $appointment->nature_of_person,
                    'anxiety' => $appointment->anxiety,
                    'fear' => $appointment->fear,
                    'nature' => $appointment->nature,
                    'dreams' => $appointment->dreams,
                    'desire' => $appointment->desire,
                    'craving' => $appointment->craving,
                    'diagnosis' => $appointment->diagnosis,
                    'treatment' => $appointment->treatment,
                    'medication_instructions' => $appointment->medication_instructions,
                    'staff_notes' => $appointment->staff_notes,
                    'follow_up_day' => $appointment->follow_up_day?->toDateString(),
                    'follow_up_reminder_blocked' => (bool) $appointment->follow_up_reminder_blocked,
                    'days_prescription' => $appointment->days_prescription,
                    'amount' => $appointment->amount,
                    'medicines' => $appointment->parsedMedicines(),
                    'temperature' => $appointment->vital?->temperature ?? '',
                    'weight' => $appointment->vital?->weight ?? '',
                    'blood_pressure' => $appointment->vital?->blood_pressure ?? '',
                    'pulse_rate' => $appointment->vital?->pulse_rate ?? '',
                    'spo2' => $appointment->vital?->spo2 ?? '',
                    'medical_history' => $appointment->vital?->medical_history ?? [],
                    'medical_history_other' => $appointment->vital?->medical_history_other ?? '',
                    'notes' => $appointment->vital?->notes ?? '',
                ],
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

    private function formatDate(?CarbonInterface $date): ?string
    {
        return $date?->format('d M Y');
    }

    /**
     * Show the printable / Save-as-PDF earnings report for appointments across a date range.
     */
    public function report(Request $request, EarningsReportService $reportService): Response
    {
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

        $deletedBy = $request->user() instanceof User ? $request->user() : null;

        $filePaths = DB::transaction(function () use ($appointment, $deletedBy): array {
            /** @var Appointment $locked */
            $locked = Appointment::query()
                ->lockForUpdate()
                ->findOrFail($appointment->id);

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

            MissedAppointment::archiveFromAppointment(
                $locked,
                MissedAppointment::SOURCE_STAFF_DELETED,
                $deletedBy,
            );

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

        broadcast(new QueueUpdated($sessionLabel))->toOthers();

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
