<?php

namespace App\Http\Controllers\Admin;

use App\Events\QueueUpdated;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\Category;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Size;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MedicineTrackingController extends Controller
{
    /**
     * Show today's appointments queue with medicine tracking and billing panel.
     */
    public function index(Request $request): Response
    {
        $today = BookingSetting::clinicToday()->toDateString();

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

        // Get matching transformed active appointment details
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
            'appointments' => $transformedAppointments,
            'selectedId' => $selectedId ? (int) $selectedId : null,
            'selectedAppointment' => $transformedSelected,
            'previousMedicines' => $previousMedicines,
            'medicinesInventory' => $medicinesInventory,
            'categories' => $categories,
            'sizes' => $sizes,
        ]);
    }

    /**
     * Update current prescription medicines and log payment details.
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

            $existingMedicines = $lockedAppointment->medicines ?? [];
            $existingQuantities = [];
            foreach ($existingMedicines as $med) {
                if (is_array($med) && isset($med['id'])) {
                    $existingQuantities[$med['id']] = ($existingQuantities[$med['id']] ?? 0) + (int) ($med['quantity'] ?? 0);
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

            // Restore stock for any removed inventory medicines
            foreach ($existingMedicines as $med) {
                if (is_array($med) && isset($med['id']) && ! in_array($med['id'], $newIds, true)) {
                    $idParts = array_map('trim', explode('|', (string) $med['id']));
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
                                'quantity' => $stock->quantity + (int) ($med['quantity'] ?? 0),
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
}
