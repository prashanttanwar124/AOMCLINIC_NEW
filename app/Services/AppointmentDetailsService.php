<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\MissedAppointment;
use App\Models\Patient;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AppointmentDetailsService
{
    public function __construct(
        private readonly BalancePaymentService $balancePaymentService,
    ) {}

    /**
     * Load lightweight per-patient aggregate visit stats in one SQL query so list pages
     * can compute first-time-visit and appointment type without eager-loading `patient.appointments`.
     *
     * @param  array<int, int>  $patientIds
     * @return array<int, object{patient_id: int, min_id: int|null, min_date: string|null, complete_count: int|string}>
     */
    public function priorVisitStatsByPatient(array $patientIds): array
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $patientIds))));

        if ($cleanIds === []) {
            return [];
        }

        /** @var array<int, object{patient_id: int, min_id: int|null, min_date: string|null, complete_count: int|string}> $stats */
        $stats = DB::table('appointments')
            ->selectRaw("patient_id, MIN(id) as min_id, MIN(appointment_date) as min_date, SUM(CASE WHEN LOWER(COALESCE(status, '')) = 'complete' THEN 1 ELSE 0 END) as complete_count")
            ->whereIn('patient_id', $cleanIds)
            ->groupBy('patient_id')
            ->get()
            ->keyBy(fn (object $row): int => (int) $row->patient_id)
            ->all();

        return $stats;
    }

    /**
     * Determine whether an appointment is the patient's first-ever visit using pre-aggregated stats.
     */
    public function isFirstTimeVisitFromStats(Appointment $appointment, ?object $stats): bool
    {
        if ($appointment->patient_id === null) {
            return false;
        }

        if ($stats === null) {
            return true;
        }

        $minDate = $stats->min_date !== null ? substr((string) $stats->min_date, 0, 10) : null;
        $aptDate = $appointment->appointment_date?->toDateString();

        $hasEarlierDate = $minDate !== null && $aptDate !== null && $minDate < $aptDate;
        $hasEarlierId = $stats->min_id !== null && (int) $stats->min_id < (int) $appointment->id;
        $completeCount = (int) ($stats->complete_count ?? 0);
        $hasOtherComplete = $completeCount > ($appointment->isCompleted() ? 1 : 0);

        return ! ($hasEarlierDate || $hasEarlierId || $hasOtherComplete);
    }

    /**
     * Resolve display appointment type using pre-aggregated stats so returning patients are never labeled "New".
     */
    public function displayAppointmentTypeFromStats(Appointment $appointment, ?object $stats): string
    {
        $stored = trim((string) ($appointment->appointment_type ?? ''));

        if ($stored === '' || Str::lower($stored) === 'new') {
            return $this->isFirstTimeVisitFromStats($appointment, $stats) ? 'New' : 'Follow Up';
        }

        return $stored;
    }

    /**
     * Build the full lazy-loaded payload for AppointmentDetailsDialog (selected visit + up to 15 past visits with vitals).
     *
     * @return array<string, mixed>
     */
    public function buildDetailsModalPayload(Appointment $appointment): array
    {
        $appointment->loadMissing([
            'patient:id,parent_id,name,email,phone,country_calling_code,date_of_birth,gender,marital_status,city,address,no_show_flagged,booking_blocked',
            'patient.parent:id,phone,country_calling_code,city,address',
            'vital',
        ]);
        $appointment->loadCount('rubricCharts');

        $patient = $appointment->patient;
        $patientId = $patient?->id;

        $priorStats = $patientId !== null
            ? ($this->priorVisitStatsByPatient([$patientId])[$patientId] ?? null)
            : null;

        $patientBalance = null;
        $missedAppointmentsCount = 0;

        if ($patientId !== null) {
            $balanceTotals = $this->balancePaymentService->patientBalanceTotals([$patientId]);
            $patientBalance = $balanceTotals[$patientId] ?? null;
            $missedAppointmentsCount = MissedAppointment::query()
                ->where('patient_id', $patientId)
                ->count();
        }

        $recentAppointments = $this->loadPatientHistoryAppointments($appointment, $patient);

        $todayDateString = BookingSetting::clinicToday()->toDateString();

        $history = $recentAppointments
            ->sortByDesc(fn (Appointment $apt): array => [
                $apt->id === $appointment->id ? 1 : 0,
                $apt->appointment_date?->toDateString() === $todayDateString ? 1 : 0,
                $apt->appointment_date?->toDateString() ?? '',
                $apt->id,
            ])
            ->take(15)
            ->values()
            ->map(fn (Appointment $apt): array => [
                'id' => $apt->id,
                'appointmentDate' => $apt->appointment_date?->toDateString(),
                'appointmentDateLabel' => $apt->appointment_date?->format('d M Y'),
                'appointmentType' => $this->displayAppointmentTypeFromStats($apt, $priorStats),
                'session' => Appointment::sessionLabelForSlot($apt->slot),
                'status' => $apt->status,
                'rubricChartsCount' => (int) ($apt->rubric_charts_count ?? 0),
                'editable' => $this->editablePayload($apt),
                'vitals' => $this->vitalsPayload($apt),
            ])
            ->all();

        $session = Appointment::sessionLabelForSlot($appointment->slot);
        $queueStatus = match (true) {
            $appointment->isCompleted() => 'complete',
            (bool) $appointment->on_hold => 'on_hold',
            default => 'pending',
        };

        return [
            'id' => $appointment->id,
            'rubricChartsCount' => (int) ($appointment->rubric_charts_count ?? 0),
            'history' => $history,
            'appointmentDate' => $appointment->appointment_date?->toDateString(),
            'appointmentNumber' => $appointment->appointment_number,
            'appointmentSequence' => (int) $appointment->appointment_order,
            'appointmentType' => $this->displayAppointmentTypeFromStats($appointment, $priorStats),
            'isNewPatient' => $this->isFirstTimeVisitFromStats($appointment, $priorStats),
            'amount' => $appointment->amount,
            'paidAmount' => $appointment->collectedAmount(),
            'balanceDue' => $appointment->balanceDue(),
            'paymentType' => $appointment->payment_type,
            'paymentStatus' => $appointment->effectivePaymentStatus(),
            'patientBalanceDue' => $patientBalance['total_due'] ?? 0.0,
            'patientBalanceCount' => $patientBalance['due_count'] ?? 0,
            'patientName' => $patient?->name ?? 'Walk-in patient',
            'patientNumber' => null,
            'patientId' => $patientId,
            'noShowFlagged' => (bool) ($patient?->no_show_flagged ?? false),
            'bookingBlocked' => (bool) ($patient?->booking_blocked ?? false),
            'missedAppointmentsCount' => $missedAppointmentsCount,
            'familyGroupId' => $patient ? ($patient->parent_id ?? $patient->id) : null,
            'gender' => $patient?->gender ? str($patient->gender)->headline()->toString() : null,
            'maritalStatus' => Patient::formatMaritalStatus($patient?->marital_status),
            'age' => $patient?->date_of_birth?->age,
            'dateOfBirth' => $patient?->date_of_birth?->toDateString(),
            'phone' => $patient?->effectivePhone(),
            'email' => $patient?->email,
            'city' => $patient?->effectiveCity(),
            'address' => $patient?->effectiveAddress(),
            'session' => $session,
            'onHold' => (bool) $appointment->on_hold,
            'holdOrder' => $appointment->hold_order,
            'queueStatus' => $queueStatus,
            'status' => $appointment->status,
            'reasonForVisit' => $appointment->purpose_of_appointment,
            'details' => $this->detailsPayload($appointment),
            'editable' => $this->editablePayload($appointment),
        ];
    }

    /**
     * Build the editable clinical + vitals payload for an appointment.
     *
     * @return array<string, mixed>
     */
    public function editablePayload(Appointment $appointment): array
    {
        return [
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
        ];
    }

    /**
     * Build the structured read-only details payload for an appointment.
     *
     * @return array<string, mixed>
     */
    public function detailsPayload(Appointment $appointment): array
    {
        return [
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
            'childrenCount' => is_numeric($appointment->number_of_children)
                ? (int) $appointment->number_of_children
                : null,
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
            'vitals' => $this->vitalsPayload($appointment),
        ];
    }

    /**
     * Build the normalized vitals summary for an appointment.
     *
     * @return array<string, mixed>|null
     */
    public function vitalsPayload(Appointment $appointment): ?array
    {
        if (! $appointment->vital) {
            return null;
        }

        return [
            'temperature' => $appointment->vital->temperature,
            'weight' => $appointment->vital->weight,
            'blood_pressure' => $appointment->vital->blood_pressure,
            'pulse_rate' => $appointment->vital->pulse_rate,
            'spo2' => $appointment->vital->spo2,
            'medical_history' => $appointment->vital->medical_history ?? [],
            'medical_history_other' => $appointment->vital->medical_history_other,
            'notes' => $appointment->vital->notes,
        ];
    }

    /**
     * Fetch up to 15 most recent visits for the patient, always ensuring the target appointment is included.
     *
     * @return Collection<int, Appointment>
     */
    private function loadPatientHistoryAppointments(Appointment $appointment, ?Patient $patient): Collection
    {
        if ($patient === null) {
            return collect([$appointment]);
        }

        $recent = $patient->appointments()
            ->with('vital')
            ->withCount('rubricCharts')
            ->orderByDesc('appointment_date')
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        if (! $recent->contains('id', $appointment->id)) {
            $recent->prepend($appointment);
        }

        return $recent;
    }

    private function formatDate(?CarbonInterface $date): ?string
    {
        return $date?->format('d M Y');
    }
}
