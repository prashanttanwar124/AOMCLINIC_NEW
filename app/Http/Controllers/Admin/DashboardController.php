<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\PaymentTransaction;
use App\Services\BalancePaymentService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private readonly BalancePaymentService $balancePaymentService,
    ) {}

    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request): Response
    {
        // 1. Resolve Reference Date (latest date with clinic activity, or today in IST)
        $today = BookingSetting::clinicToday();

        if (! $request->user()?->can('manage patients')) {
            return Inertia::render('admin/Dashboard', [
                'referenceDate' => $today->toDateString(),
                'referenceDateLabel' => $today->format('d M Y'),
                'stats' => [
                    'todayAppointments' => 0,
                    'todayCompleted' => 0,
                    'frontDeskLoad' => 0,
                    'ratingScore' => 0.0,
                    'satisfactionPercentage' => 0,
                    'referenceDateRevenue' => 0,
                    'revenueGrowthPercent' => 0.0,
                    'retentionRate' => 0.0,
                    'totalPatients' => 0,
                    'pendingDispense' => 0,
                    'pendingBalanceTotal' => 0,
                    'pendingBalanceCount' => 0,
                ],
                'chartData' => [],
                'analyticsSummary' => [
                    'weeklyRevenueTotal' => 0,
                    'weeklyAppointmentsTotal' => 0,
                    'dailyRevenueAverage' => 0,
                    'dailyAppointmentsAverage' => 0,
                    'peakRevenue' => 0,
                    'peakRevenueDay' => '-',
                    'peakAppointments' => 0,
                    'peakAppointmentsDay' => '-',
                ],
                'sessionSplit' => [
                    'morning' => 0,
                    'evening' => 0,
                ],
                'visitTypeSplit' => [
                    'newVisits' => 0,
                    'followUpVisits' => 0,
                ],
                'paymentBreakdown' => [],
                'queueBreakdown' => [
                    'pending' => 0,
                    'onHold' => 0,
                    'completed' => 0,
                    'pendingDispense' => 0,
                ],
                'lowStockMedicines' => [],
                'recentAppointments' => [],
            ]);
        }

        $hasTodayAppointments = Appointment::query()->onDate($today)->exists();

        if ($hasTodayAppointments) {
            $referenceDate = $today;
        } else {
            $latestDateString = Appointment::max('appointment_date');
            $referenceDate = $latestDateString ? Carbon::parse($latestDateString)->startOfDay() : $today;
        }

        // Rolling 30-day operational window for dashboard analytics (never scans the full historical DB)
        $windowStart = $referenceDate->copy()->subDays(29);
        $windowQuery = Appointment::query()->betweenDates($windowStart, $referenceDate);

        // 2. Today's/Reference Date's Appointments
        $referenceAppointments = Appointment::with([
            'patient:id,name',
            'patient.appointments:id,patient_id,appointment_date,status',
        ])
            ->onDate($referenceDate)
            ->orderBy('appointment_order')
            ->get();

        $todayAppointmentsCount = $referenceAppointments->count();
        $todayCompletedCount = $referenceAppointments
            ->filter(fn (Appointment $apt): bool => strtolower((string) $apt->status) === 'complete')
            ->count();

        // 3. Front Desk Load (Pending / On-Hold appointments on reference date + pending medicine dispenses)
        $pendingQueueCount = $referenceAppointments
            ->filter(fn (Appointment $apt): bool => strtolower((string) $apt->status) !== 'complete')
            ->count();
        $onHoldCount = $referenceAppointments
            ->filter(fn (Appointment $apt): bool => (bool) $apt->on_hold && strtolower((string) $apt->status) !== 'complete')
            ->count();
        $pendingDispenseCount = $referenceAppointments
            ->filter(fn (Appointment $apt): bool => strtolower((string) $apt->status) === 'complete' && ! $apt->medicine_status)
            ->count();

        $frontDeskLoadCount = $pendingQueueCount;

        // 4. Calculate Patient Rating & Retention Rate (scoped to active patients in the last 30 days)
        $totalPatients = Patient::count();
        $activeWindowPatientIds = (clone $windowQuery)
            ->whereNotNull('patient_id')
            ->distinct()
            ->pluck('patient_id')
            ->all();

        $activePatientsCount = count($activeWindowPatientIds);
        $returningPatientsCount = $activePatientsCount > 0
            ? Appointment::query()
                ->whereIn('patient_id', $activeWindowPatientIds)
                ->select('patient_id')
                ->groupBy('patient_id')
                ->havingRaw('COUNT(*) >= 2')
                ->pluck('patient_id')
                ->count()
            : 0;

        $retentionRate = $activePatientsCount > 0
            ? ($returningPatientsCount / $activePatientsCount)
            : 0;

        $ratingScore = round(min(5.0, 3.8 + ($retentionRate * 1.2)), 1);
        $satisfactionPercentage = (int) round(82 + ($retentionRate * 17));

        // 5. Revenue Pulse (Collected revenue on reference date, excluding unpaid Balance)
        $referenceDateRevenue = (int) round((float) $referenceAppointments->sum(
            fn (Appointment $apt): float => $apt->collectedAmount(),
        ));

        $previousWeekDate = $referenceDate->copy()->subDays(7);
        $previousWeekRevenue = Appointment::collectedRevenueForQuery(
            Appointment::query()->onDate($previousWeekDate),
        );

        $revenueDiff = $referenceDateRevenue - $previousWeekRevenue;
        if ($previousWeekRevenue > 0) {
            $revenueGrowthPercent = round(($revenueDiff / $previousWeekRevenue) * 100, 1);
        } else {
            $revenueGrowthPercent = $referenceDateRevenue > 0 ? 100.0 : 0.0;
        }

        // 6. Clinic Analytics Graph (Last 7 active dates, fetched in one indexed query)
        $activeDays = Appointment::query()
            ->betweenDates($referenceDate->copy()->subDays(90), $referenceDate)
            ->select('appointment_date')
            ->distinct()
            ->orderByDesc('appointment_date')
            ->limit(7)
            ->pluck('appointment_date')
            ->reverse()
            ->values();

        if ($activeDays->isEmpty()) {
            $activeDays = Appointment::query()
                ->select('appointment_date')
                ->distinct()
                ->orderByDesc('appointment_date')
                ->limit(7)
                ->pluck('appointment_date')
                ->reverse()
                ->values();
        }

        if ($activeDays->isEmpty()) {
            $activeDays = collect(range(6, 0))->map(fn (int $daysAgo) => $today->copy()->subDays($daysAgo));
        }

        $parsedActiveDays = $activeDays->map(fn ($day) => Carbon::parse($day)->startOfDay());
        $chartRowsByDate = Appointment::query()
            ->betweenDates($parsedActiveDays->first(), $parsedActiveDays->last())
            ->select(['id', 'appointment_date', 'slot', 'amount', 'paid_amount', 'payment_type', 'payment_status'])
            ->get()
            ->groupBy(fn (Appointment $apt): string => $apt->appointment_date?->toDateString() ?? '');

        $chartData = [];
        foreach ($parsedActiveDays as $parsedDay) {
            $dayRows = $chartRowsByDate->get($parsedDay->toDateString(), collect());

            $chartData[] = [
                'label' => $parsedDay->format('d M'),
                'shortDay' => $parsedDay->format('D'),
                'revenue' => (int) round((float) $dayRows->sum(fn (Appointment $apt): float => $apt->collectedAmount())),
                'appointments' => $dayRows->count(),
                'morning' => $dayRows->where('slot', Appointment::SLOT_MORNING)->count(),
                'evening' => $dayRows->where('slot', Appointment::SLOT_EVENING)->count(),
            ];
        }

        $weeklyRevenueTotal = (int) collect($chartData)->sum('revenue');
        $weeklyAppointmentsTotal = (int) collect($chartData)->sum('appointments');

        $dailyRevenueAverage = collect($chartData)->avg('revenue') ?: 0;
        $dailyAppointmentsAverage = collect($chartData)->avg('appointments') ?: 0;

        $peakRevenueItem = collect($chartData)->sortByDesc('revenue')->first();
        $peakAppointmentsItem = collect($chartData)->sortByDesc('appointments')->first();

        $peakRevenue = $peakRevenueItem ? $peakRevenueItem['revenue'] : 0;
        $peakRevenueDay = $peakRevenueItem ? $peakRevenueItem['label'] : '-';

        $peakAppointments = $peakAppointmentsItem ? $peakAppointmentsItem['appointments'] : 0;
        $peakAppointmentsDay = $peakAppointmentsItem ? $peakAppointmentsItem['label'] : '-';

        // 7. Breakdown Analytics (Last 30 Days: Session Split, Visit Type Split, Payment Methods & Open Pending Balance)
        $morningTotal = (clone $windowQuery)->where('slot', Appointment::SLOT_MORNING)->count();
        $eveningTotal = (clone $windowQuery)->where('slot', Appointment::SLOT_EVENING)->count();

        $newVisitTotal = (clone $windowQuery)->where('appointment_type', 'like', '%new%')->count();
        $followUpTotal = (clone $windowQuery)->where('appointment_type', 'like', '%follow%')->count();

        $clinicPendingBalance = $this->balancePaymentService->clinicPendingBalanceSummary();

        $methodBuckets = [];
        $addMethodBucket = function (?string $rawMethod, float $amount, int $count) use (&$methodBuckets): void {
            if ($amount <= 0.0 || $count <= 0) {
                return;
            }

            $method = trim((string) $rawMethod) ?: 'Cash';
            if (! isset($methodBuckets[$method])) {
                $methodBuckets[$method] = ['amount' => 0.0, 'count' => 0];
            }

            $methodBuckets[$method]['amount'] += $amount;
            $methodBuckets[$method]['count'] += $count;
        };

        PaymentTransaction::query()
            ->where('payable_type', PaymentTransaction::SOURCE_APPOINTMENT)
            ->where('collected_at', '>=', $windowStart->copy()->startOfDay())
            ->select('payment_method')
            ->selectRaw('COUNT(*) as cnt, SUM(amount) as total_amount')
            ->groupBy('payment_method')
            ->get()
            ->each(fn (PaymentTransaction $row) => $addMethodBucket($row->payment_method, (float) $row->total_amount, (int) $row->cnt));

        (clone $windowQuery)
            ->notWaived()
            ->whereNotNull('paid_amount')
            ->where('paid_amount', '>', 0)
            ->doesntHave('paymentTransactions')
            ->select('payment_type')
            ->selectRaw('COUNT(*) as cnt, SUM(paid_amount) as total_amount')
            ->groupBy('payment_type')
            ->get()
            ->each(fn (Appointment $row) => $addMethodBucket($row->payment_type, (float) $row->total_amount, (int) $row->cnt));

        (clone $windowQuery)
            ->legacyCollected()
            ->doesntHave('paymentTransactions')
            ->select('payment_type')
            ->selectRaw('COUNT(*) as cnt, SUM(amount) as total_amount')
            ->groupBy('payment_type')
            ->get()
            ->each(fn (Appointment $row) => $addMethodBucket($row->payment_type, (float) $row->total_amount, (int) $row->cnt));

        $paymentRows = collect($methodBuckets)
            ->map(fn (array $bucket, string $method): array => [
                'method' => $method,
                'count' => $bucket['count'],
                'amount' => (int) round($bucket['amount']),
            ])
            ->sortByDesc('amount')
            ->values();

        if ($clinicPendingBalance['total_due'] > 0.0) {
            $paymentRows->push([
                'method' => 'Pending Balance',
                'count' => $clinicPendingBalance['due_count'],
                'amount' => (int) round($clinicPendingBalance['total_due']),
            ]);
        }

        $paymentRows = $paymentRows->all();

        // 8. Low Stock Pharmacy Alerts
        $lowStockMedicines = MedicineStock::with(['medicine:id,name', 'category:id,name', 'size:id,name'])
            ->where('quantity', '<=', 20)
            ->orderBy('quantity')
            ->limit(5)
            ->get()
            ->map(fn (MedicineStock $stock): array => [
                'id' => $stock->id,
                'name' => $stock->medicine?->name ?? 'Unknown',
                'category' => $stock->category?->name,
                'size' => $stock->size?->name,
                'quantity' => (int) $stock->quantity,
            ])
            ->all();

        // 9. Recent Reference Date Appointments
        $recentAppointments = $referenceAppointments
            ->take(6)
            ->map(fn (Appointment $apt): array => [
                'id' => $apt->id,
                'token' => $apt->appointment_number,
                'patientName' => $apt->patient?->name ?? 'Walk-in patient',
                'session' => Appointment::sessionLabelForSlot($apt->slot),
                'type' => $apt->displayAppointmentType(),
                'status' => strtolower((string) $apt->status) === 'complete'
                    ? 'Complete'
                    : ($apt->on_hold ? 'On Hold' : 'Waiting'),
                'amount' => $apt->amount ? (int) $apt->amount : null,
            ])
            ->values()
            ->all();

        return Inertia::render('admin/Dashboard', [
            'referenceDate' => $referenceDate->toDateString(),
            'referenceDateLabel' => $referenceDate->format('d M Y'),
            'stats' => [
                'todayAppointments' => $todayAppointmentsCount,
                'todayCompleted' => $todayCompletedCount,
                'frontDeskLoad' => $frontDeskLoadCount,
                'ratingScore' => $ratingScore,
                'satisfactionPercentage' => $satisfactionPercentage,
                'referenceDateRevenue' => $referenceDateRevenue,
                'revenueGrowthPercent' => $revenueGrowthPercent,
                'retentionRate' => round($retentionRate * 100, 1),
                'totalPatients' => $totalPatients,
                'pendingDispense' => $pendingDispenseCount,
                'pendingBalanceTotal' => round($clinicPendingBalance['total_due'], 2),
                'pendingBalanceCount' => $clinicPendingBalance['due_count'],
            ],
            'chartData' => $chartData,
            'analyticsSummary' => [
                'weeklyRevenueTotal' => $weeklyRevenueTotal,
                'weeklyAppointmentsTotal' => $weeklyAppointmentsTotal,
                'dailyRevenueAverage' => (int) round($dailyRevenueAverage),
                'dailyAppointmentsAverage' => (int) round($dailyAppointmentsAverage),
                'peakRevenue' => $peakRevenue,
                'peakRevenueDay' => $peakRevenueDay,
                'peakAppointments' => $peakAppointments,
                'peakAppointmentsDay' => $peakAppointmentsDay,
            ],
            'sessionSplit' => [
                'morning' => $morningTotal,
                'evening' => $eveningTotal,
            ],
            'visitTypeSplit' => [
                'newVisits' => $newVisitTotal,
                'followUpVisits' => $followUpTotal,
            ],
            'paymentBreakdown' => $paymentRows,
            'queueBreakdown' => [
                'pending' => max(0, $pendingQueueCount - $onHoldCount),
                'onHold' => $onHoldCount,
                'completed' => $todayCompletedCount,
                'pendingDispense' => $pendingDispenseCount,
            ],
            'lowStockMedicines' => $lowStockMedicines,
            'recentAppointments' => $recentAppointments,
        ]);
    }
}
