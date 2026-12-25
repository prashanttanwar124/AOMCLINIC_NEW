<?php

namespace App\Http\Controllers\Admin;

use App\Events\MedicineBookingUpdated;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCourierParcelRequest;
use App\Http\Requests\Admin\UpdateCourierParcelRequest;
use App\Models\CourierParcel;
use App\Models\MedicineBooking;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\BalancePaymentService;
use App\Services\EarningsReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CourierParcelController extends Controller
{
    public function __construct(
        private readonly BalancePaymentService $balancePaymentService,
    ) {}

    /**
     * Display a listing of courier parcels.
     */
    public function index(Request $request): Response
    {
        $search = $request->query('search');
        $status = $request->query('status');
        $paymentStatus = $request->query('payment_status');

        $query = CourierParcel::query()->with(['patient.parent']);

        if (filled($search)) {
            $trimmedSearch = trim((string) $search);
            $matchingPatientIds = Patient::matchingIdsForSearch($trimmedSearch);

            $query->where(function ($q) use ($trimmedSearch, $matchingPatientIds): void {
                $q->where('complaints', 'like', "%{$trimmedSearch}%")
                    ->orWhere('address', 'like', "%{$trimmedSearch}%")
                    ->orWhere('notes', 'like', "%{$trimmedSearch}%");

                Patient::applyRelationSearch($q, $trimmedSearch, $matchingPatientIds);
            });
        }

        if (filled($status)) {
            $query->where('parcel_status', $status);
        }

        if (filled($paymentStatus)) {
            if ($paymentStatus === 'unpaid') {
                $query->where('payment_status', '!=', 'paid');
            } else {
                $query->where('payment_status', $paymentStatus);
            }
        }

        $paginated = $query->orderByDesc('parcel_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $paginated->getCollection()->transform(function (CourierParcel $parcel): array {
            $patient = $parcel->patient;
            $effectivePhone = $patient?->effectivePhone();

            $fallbackAddress = collect([
                $patient?->address ?: $patient?->parent?->address,
                $patient?->city ?: $patient?->parent?->city,
            ])->filter(fn ($v) => filled($v))->unique()->implode(', ');

            return [
                'id' => $parcel->id,
                'patient_id' => $parcel->patient_id,
                'patient_name' => $patient?->name ?? 'N/A',
                'patient_phone' => $effectivePhone,
                'patient_email' => $patient?->email ?: $patient?->parent?->email,
                'parcel_status' => $parcel->parcel_status,
                'parcel_date' => $parcel->parcel_date?->toDateString(),
                'amount' => $parcel->amount,
                'paid_amount' => $parcel->collectedAmount(),
                'balance_due' => $parcel->balanceDue(),
                'payment_type' => $parcel->payment_type,
                'payment_status' => $parcel->payment_status,
                'medicines' => $parcel->medicines ?? [],
                'address' => filled($parcel->address) ? $parcel->address : ($fallbackAddress !== '' ? $fallbackAddress : null),
                'complaints' => $parcel->complaints,
                'days_prescription' => $parcel->days_prescription,
                'notes' => $parcel->notes,
                'delivered_date' => $parcel->delivered_date?->toDateString(),
                'instructions_given' => (bool) $parcel->instructions_given,
                'instruction_note' => $parcel->instruction_note,
            ];
        });

        // Single-pass summary aggregate instead of 8 separate cloned queries
        $isAdmin = $request->user() instanceof User && $request->user()->isAdmin();
        $stats = CourierParcel::summaryStatsForQuery(CourierParcel::query(), includeRevenue: $isAdmin);

        $summary = [
            'total' => $stats['total'],
            'delivered' => $stats['delivered'],
            'in_progress' => $stats['in_progress'],
            'unpaid_count' => $stats['unpaid_count'],
            'unpaid_amount' => $isAdmin ? $stats['unpaid_amount'] : null,
            'paid_amount' => $stats['paid_amount'],
        ];

        return Inertia::render('admin/CourierParcels', [
            'parcels' => $paginated,
            'summary' => $summary,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'payment_status' => $paymentStatus,
            ],
            // Lazy closure: loaded on initial visit, skipped on partial search/filter reloads
            'medicinesInventory' => fn (): array => MedicineStock::with(['medicine', 'category', 'size'])
                ->get()
                ->map(function (MedicineStock $stock): string {
                    $name = $stock->medicine?->name ?? '';
                    $cat = $stock->category?->name ?? '';
                    $size = $stock->size?->name ?? '';

                    return collect([strtoupper($name), strtoupper($cat), strtoupper($size)])
                        ->filter(fn ($v) => $v !== '')
                        ->implode(' | ');
                })
                ->unique()
                ->values()
                ->all(),
        ]);
    }

    /**
     * Show the printable / Save-as-PDF earnings report for courier parcels across a date range.
     */
    public function report(Request $request, EarningsReportService $reportService): Response
    {
        abort_unless($request->user() instanceof User && $request->user()->isAdmin(), 403);

        return Inertia::render('admin/reports/EarningsReport', [
            'report' => $reportService->courierParcelsReport($request),
        ]);
    }

    /**
     * Store a newly created courier parcel in storage.
     */
    public function store(StoreCourierParcelRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $validated['instructions_given'] = (bool) ($validated['instructions_given'] ?? false);
        $isPaid = ($validated['payment_status'] ?? 'unpaid') === 'paid';
        $validated['paid_amount'] = $isPaid ? round((float) ($validated['amount'] ?? 0), 2) : 0.0;
        $validated['payment_type'] = $isPaid ? 'Cash' : 'Balance';
        $validated['payment_settled_at'] = $isPaid ? now() : null;

        if (blank($validated['address'] ?? null)) {
            $patient = Patient::with('parent')->find($validated['patient_id']);
            if ($patient) {
                $autoAddress = collect([
                    $patient->address ?: $patient->parent?->address,
                    $patient->city ?: $patient->parent?->city,
                ])->filter(fn ($v) => filled($v))->unique()->implode(', ');

                if ($autoAddress !== '') {
                    $validated['address'] = $autoAddress;
                }
            }
        }

        $parcel = CourierParcel::query()->create($validated);

        if ($isPaid && $parcel->collectedAmount() > 0.0 && $request->user() instanceof User) {
            $this->balancePaymentService->logTransaction(
                patientId: $parcel->patient_id ? (int) $parcel->patient_id : null,
                source: PaymentTransaction::SOURCE_COURIER_PARCEL,
                recordId: $parcel->id,
                amount: $parcel->collectedAmount(),
                paymentMethod: 'Cash',
                staff: $request->user(),
                kind: PaymentTransaction::KIND_INITIAL,
            );
        }

        $toast = [
            'type' => 'success',
            'message' => "Courier parcel for {$parcel->patient?->name} created successfully.",
        ];

        Inertia::flash('toast', $toast);

        return to_route('admin.courier-parcels');
    }

    /**
     * Update the specified courier parcel in storage.
     */
    public function update(UpdateCourierParcelRequest $request, CourierParcel $courierParcel): RedirectResponse
    {
        $validated = $request->validated();
        $validated['instructions_given'] = (bool) ($validated['instructions_given'] ?? false);
        $isPaid = ($validated['payment_status'] ?? 'unpaid') === 'paid';
        $validated['paid_amount'] = $isPaid ? round((float) ($validated['amount'] ?? 0), 2) : 0.0;
        $validated['payment_type'] = $isPaid ? 'Cash' : 'Balance';
        $validated['payment_settled_at'] = $isPaid ? now() : null;

        $updatedBookings = DB::transaction(function () use ($courierParcel, $validated, $request): array {
            /** @var CourierParcel $lockedParcel */
            $lockedParcel = CourierParcel::query()
                ->lockForUpdate()
                ->findOrFail($courierParcel->id);

            $previousPaid = $lockedParcel->collectedAmount();
            $nextAmount = round(max(0.0, (float) ($validated['amount'] ?? $lockedParcel->amount ?? 0)), 2);
            $nextPaymentStatus = (string) ($validated['payment_status'] ?? $lockedParcel->payment_status ?? 'unpaid');

            $requestedPaymentType = $request->input('payment_type');
            if ($nextPaymentStatus === 'paid') {
                $validated['paid_amount'] = $nextAmount;
                $validated['payment_type'] = is_string($requestedPaymentType)
                    && $requestedPaymentType !== ''
                    && strtolower($requestedPaymentType) !== 'balance'
                    ? $requestedPaymentType
                    : ($lockedParcel->payment_type && strtolower($lockedParcel->payment_type) !== 'balance'
                        ? $lockedParcel->payment_type
                        : 'Cash');
                $validated['payment_settled_at'] = $lockedParcel->payment_settled_at ?? now();
            } else {
                $cappedPaid = min($previousPaid, $nextAmount);
                $validated['paid_amount'] = $cappedPaid >= $nextAmount ? 0.0 : $cappedPaid;
                $validated['payment_status'] = $validated['paid_amount'] > 0.0 ? 'partial' : 'unpaid';
                $validated['payment_type'] = 'Balance';
                $validated['payment_settled_at'] = null;
            }

            $lockedParcel->update($validated);

            if ($nextPaymentStatus === 'paid' && $nextAmount > $previousPaid && $request->user() instanceof User) {
                $this->balancePaymentService->logTransaction(
                    patientId: $lockedParcel->patient_id ? (int) $lockedParcel->patient_id : null,
                    source: PaymentTransaction::SOURCE_COURIER_PARCEL,
                    recordId: $lockedParcel->id,
                    amount: round($nextAmount - $previousPaid, 2),
                    paymentMethod: (string) ($validated['payment_type'] ?: 'Cash'),
                    staff: $request->user(),
                    kind: PaymentTransaction::KIND_SETTLEMENT,
                    notes: 'Marked paid in Courier Parcels',
                );
            }

            $touchedBookings = [];

            if ($lockedParcel->parcel_status === 'delivered') {
                $linkedBookings = MedicineBooking::query()
                    ->with('patient:id,name,parent_id')
                    ->where('courier_parcel_id', $lockedParcel->id)
                    ->where('status', MedicineBooking::STATUS_DISPATCHED)
                    ->lockForUpdate()
                    ->get();

                foreach ($linkedBookings as $linkedBooking) {
                    $linkedBooking->update([
                        'status' => MedicineBooking::STATUS_COMPLETED,
                    ]);
                    $touchedBookings[$linkedBooking->id] = $linkedBooking->fresh('patient:id,name,parent_id');
                }
            }

            foreach ($this->balancePaymentService->syncParcelToLinkedMedicineBookings($lockedParcel) as $syncedBooking) {
                $touchedBookings[$syncedBooking->id] = $syncedBooking;
            }

            return array_values($touchedBookings);
        });

        foreach ($updatedBookings as $linkedBooking) {
            if ($linkedBooking !== null) {
                broadcast(new MedicineBookingUpdated($linkedBooking, 'updated'));
            }
        }

        $toast = [
            'type' => 'success',
            'message' => 'Courier parcel updated successfully.',
        ];

        Inertia::flash('toast', $toast);

        return to_route('admin.courier-parcels');
    }

    /**
     * Remove the specified courier parcel from storage.
     */
    public function destroy(CourierParcel $courierParcel): RedirectResponse
    {
        $courierParcel->delete();

        $toast = [
            'type' => 'success',
            'message' => 'Courier parcel deleted successfully.',
        ];

        Inertia::flash('toast', $toast);

        return to_route('admin.courier-parcels');
    }
}
