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
use App\Models\PaymentTransaction;
use App\Models\StaffTodo;
use App\Models\User;
use App\Services\ReverbMetricsService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Every KPI, chart bucket, balance total, and pulse counter is computed via
     * pure SQL aggregates on indexed date/status ranges so the dashboard never
     * hydrates full tables or historical patient appointment collections.
     */
    public function __invoke(Request $request): Response
    {
        $today = BookingSetting::clinicToday();
        $user = $request->user();

        if (! $user instanceof User || ! $user->isAdmin()) {
            return $this->renderStaffDashboard($user instanceof User ? $user : null, $today);
        }

        if (! $user->can('manage patients')) {
            return Inertia::render('admin/Dashboard', [
                'referenceDate' => $today->toDateString(),
                'referenceDateLabel' => $today->format('d M Y'),
                'isReferenceToday' => true,
                'stats' => [
                    'todayAppointments' => 0,
                    'todayCompleted' => 0,
                    'frontDeskLoad' => 0,
                    'ratingScore' => 0.0,
                    'satisfactionPercentage' => 0,
                    'referenceDateRevenue' => 0,
                    'referenceDateAppointmentRevenue' => 0,
                    'referenceDateMedicineBookingRevenue' => 0,
                    'revenueGrowthPercent' => 0.0,
                    'retentionRate' => 0.0,
                    'totalPatients' => 0,
                    'pendingDispense' => 0,
                    'pendingBalanceTotal' => 0,
                    'pendingBalanceCount' => 0,
                ],
                'referenceSessionSplit' => [
                    'morning' => 0,
                    'evening' => 0,
                ],
                'operationsPulse' => [
                    'pendingMedicineRequests' => 0,
                    'readyForPharmacy' => 0,
                    'activeCourierParcels' => 0,
                    'pendingFollowUpsToday' => 0,
                    'missedLast7Days' => 0,
                    'blockedAccounts' => 0,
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

        // 1. Resolve Reference Date (today in IST if active appointments or medicine collections exist, else latest active appointment date)
        $hasTodayActivity = Appointment::query()->onDate($today)->exists()
            || MedicineBooking::query()->collectedBetween($today, $today)->exists();

        if ($hasTodayActivity) {
            $referenceDate = $today;
        } else {
            $latestDateString = Appointment::query()->max('appointment_date');
            $referenceDate = $latestDateString ? Carbon::parse($latestDateString)->startOfDay() : $today;
        }

        // Rolling 30-day indexed window for dashboard analytics
        $windowStart = $referenceDate->copy()->subDays(29);
        $windowQuery = Appointment::query()->betweenDates($windowStart, $referenceDate);

        // 2. Reference Date KPIs in ONE single SQL aggregate query (0 models hydrated)
        $refStats = Appointment::query()
            ->onDate($referenceDate)
            ->selectRaw('COUNT(*) as total_count')
            ->selectRaw('SUM(CASE WHEN LOWER(COALESCE(status, ?)) = ? THEN 1 ELSE 0 END) as completed_count', ['', 'complete'])
            ->selectRaw('SUM(CASE WHEN LOWER(COALESCE(status, ?)) != ? THEN 1 ELSE 0 END) as pending_queue_count', ['', 'complete'])
            ->selectRaw('SUM(CASE WHEN on_hold = 1 AND LOWER(COALESCE(status, ?)) != ? THEN 1 ELSE 0 END) as on_hold_count', ['', 'complete'])
            ->selectRaw('SUM(CASE WHEN LOWER(COALESCE(status, ?)) = ? AND (medicine_status = 0 OR medicine_status IS NULL) THEN 1 ELSE 0 END) as pending_dispense_count', ['', 'complete'])
            ->selectRaw('SUM(CASE WHEN slot = ? THEN 1 ELSE 0 END) as morning_count', [Appointment::SLOT_MORNING])
            ->selectRaw('SUM(CASE WHEN slot = ? THEN 1 ELSE 0 END) as evening_count', [Appointment::SLOT_EVENING])
            ->first();

        $todayAppointmentsCount = (int) ($refStats?->total_count ?? 0);
        $todayCompletedCount = (int) ($refStats?->completed_count ?? 0);
        $pendingQueueCount = (int) ($refStats?->pending_queue_count ?? 0);
        $onHoldCount = (int) ($refStats?->on_hold_count ?? 0);
        $pendingDispenseCount = (int) ($refStats?->pending_dispense_count ?? 0);
        $referenceMorningCount = (int) ($refStats?->morning_count ?? 0);
        $referenceEveningCount = (int) ($refStats?->evening_count ?? 0);
        $frontDeskLoadCount = $pendingQueueCount;

        // 3. Patient Retention & Score in pure SQL (scoped to last 30 days, 0 IDs pulled into PHP)
        $totalPatients = Patient::query()->count();

        $activeWindowSub = Appointment::query()
            ->betweenDates($windowStart, $referenceDate)
            ->whereNotNull('patient_id')
            ->select('patient_id')
            ->distinct();

        $activePatientsCount = (int) DB::query()
            ->fromSub($activeWindowSub, 'active_patients')
            ->count();

        $returningPatientsCount = 0;
        if ($activePatientsCount > 0) {
            $returningSub = Appointment::query()
                ->whereIn('patient_id', $activeWindowSub)
                ->select('patient_id')
                ->groupBy('patient_id')
                ->havingRaw('COUNT(*) >= 2');

            $returningPatientsCount = (int) DB::query()
                ->fromSub($returningSub, 'returning_patients')
                ->count();
        }

        $retentionRate = $activePatientsCount > 0
            ? ($returningPatientsCount / $activePatientsCount)
            : 0.0;

        $ratingScore = round(min(5.0, 3.8 + ($retentionRate * 1.2)), 1);
        $satisfactionPercentage = (int) round(82 + ($retentionRate * 17));

        // 4. Revenue Pulse (pure SQL sums across Medicine-Tracking-submitted Appointments + Medicine Bookings)
        $referenceDateAppointmentRevenue = Appointment::collectedRevenueForQuery(
            Appointment::query()->onDate($referenceDate),
        );
        $referenceDateMedicineBookingRevenue = MedicineBooking::collectedRevenueForQuery(
            MedicineBooking::query()->collectedBetween($referenceDate, $referenceDate),
        );
        $referenceDateRevenue = (int) round($referenceDateAppointmentRevenue + $referenceDateMedicineBookingRevenue);

        $previousWeekDate = $referenceDate->copy()->subDays(7);
        $previousWeekRevenue = Appointment::collectedRevenueForQuery(
            Appointment::query()->onDate($previousWeekDate),
        ) + MedicineBooking::collectedRevenueForQuery(
            MedicineBooking::query()->collectedBetween($previousWeekDate, $previousWeekDate),
        );

        $revenueDiff = $referenceDateRevenue - $previousWeekRevenue;
        if ($previousWeekRevenue > 0) {
            $revenueGrowthPercent = round(($revenueDiff / $previousWeekRevenue) * 100, 1);
        } else {
            $revenueGrowthPercent = $referenceDateRevenue > 0 ? 100.0 : 0.0;
        }

        // 5. 7-Day Performance Chart via pure SQL GROUP BY aggregates (<= 7 rows per query)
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

        if (
            $referenceDateMedicineBookingRevenue > 0
            && ! $parsedActiveDays->contains(fn (Carbon $day): bool => $day->isSameDay($referenceDate))
        ) {
            $parsedActiveDays = $parsedActiveDays
                ->push($referenceDate->copy()->startOfDay())
                ->sortBy(fn (Carbon $day): string => $day->toDateString())
                ->slice(-7)
                ->values();
        }

        $firstActiveDay = $parsedActiveDays->first();
        $lastActiveDay = $parsedActiveDays->last();

        $chartTotalsByDate = [];
        $chartMorningByDate = [];
        $chartEveningByDate = [];
        $chartRevenueByDate = [];

        if ($firstActiveDay !== null && $lastActiveDay !== null) {
            $volumeRows = Appointment::query()
                ->betweenDates($firstActiveDay, $lastActiveDay)
                ->select('appointment_date')
                ->selectRaw('COUNT(*) as total_count')
                ->selectRaw('SUM(CASE WHEN slot = ? THEN 1 ELSE 0 END) as morning_count', [Appointment::SLOT_MORNING])
                ->selectRaw('SUM(CASE WHEN slot = ? THEN 1 ELSE 0 END) as evening_count', [Appointment::SLOT_EVENING])
                ->groupBy('appointment_date')
                ->get();

            foreach ($volumeRows as $row) {
                $key = $row->appointment_date?->toDateString() ?? '';
                if ($key === '') {
                    continue;
                }

                $chartTotalsByDate[$key] = ($chartTotalsByDate[$key] ?? 0) + (int) ($row->total_count ?? 0);
                $chartMorningByDate[$key] = ($chartMorningByDate[$key] ?? 0) + (int) ($row->morning_count ?? 0);
                $chartEveningByDate[$key] = ($chartEveningByDate[$key] ?? 0) + (int) ($row->evening_count ?? 0);
            }

            $trackedRevenueRows = Appointment::query()
                ->betweenDates($firstActiveDay, $lastActiveDay)
                ->notWaived()
                ->whereNotNull('paid_amount')
                ->where('paid_amount', '>', 0)
                ->select('appointment_date')
                ->selectRaw('SUM(paid_amount) as total_paid')
                ->groupBy('appointment_date')
                ->get();

            foreach ($trackedRevenueRows as $row) {
                $key = $row->appointment_date?->toDateString() ?? '';
                if ($key === '') {
                    continue;
                }

                $chartRevenueByDate[$key] = ($chartRevenueByDate[$key] ?? 0.0) + (float) ($row->total_paid ?? 0);
            }

            $legacyRevenueRows = Appointment::query()
                ->betweenDates($firstActiveDay, $lastActiveDay)
                ->legacyCollected()
                ->select('appointment_date')
                ->selectRaw('SUM(amount) as total_amount')
                ->groupBy('appointment_date')
                ->get();

            foreach ($legacyRevenueRows as $row) {
                $key = $row->appointment_date?->toDateString() ?? '';
                if ($key === '') {
                    continue;
                }

                $chartRevenueByDate[$key] = ($chartRevenueByDate[$key] ?? 0.0) + (float) ($row->total_amount ?? 0);
            }

            // Include dispensed/completed Medicine Bookings collected within the 7-day window (bucketed in clinic IST)
            MedicineBooking::query()
                ->collectedBetween($firstActiveDay, $lastActiveDay)
                ->notWaived()
                ->select(['status', 'amount', 'paid_amount', 'payment_type', 'payment_status', 'fulfilled_at', 'created_at'])
                ->get()
                ->each(function (MedicineBooking $booking) use (&$chartRevenueByDate): void {
                    $collected = $booking->collectedAmount();
                    if ($collected <= 0.0) {
                        return;
                    }

                    $timestamp = $booking->fulfilled_at ?? $booking->created_at;
                    if ($timestamp === null) {
                        return;
                    }

                    $key = $timestamp->copy()->timezone(BookingSetting::CLINIC_TIMEZONE)->toDateString();
                    $chartRevenueByDate[$key] = ($chartRevenueByDate[$key] ?? 0.0) + $collected;
                });
        }

        $chartData = [];
        foreach ($parsedActiveDays as $parsedDay) {
            $dateKey = $parsedDay->toDateString();

            $chartData[] = [
                'label' => $parsedDay->format('d M'),
                'shortDay' => $parsedDay->format('D'),
                'revenue' => (int) round($chartRevenueByDate[$dateKey] ?? 0.0),
                'appointments' => $chartTotalsByDate[$dateKey] ?? 0,
                'morning' => $chartMorningByDate[$dateKey] ?? 0,
                'evening' => $chartEveningByDate[$dateKey] ?? 0,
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

        // 6. 30-Day Session & Visit Split in ONE single SQL aggregate query
        $windowSplits = (clone $windowQuery)
            ->selectRaw('SUM(CASE WHEN slot = ? THEN 1 ELSE 0 END) as morning_total', [Appointment::SLOT_MORNING])
            ->selectRaw('SUM(CASE WHEN slot = ? THEN 1 ELSE 0 END) as evening_total', [Appointment::SLOT_EVENING])
            ->selectRaw('SUM(CASE WHEN LOWER(COALESCE(appointment_type, ?)) LIKE ? THEN 1 ELSE 0 END) as new_total', ['', '%new%'])
            ->selectRaw('SUM(CASE WHEN LOWER(COALESCE(appointment_type, ?)) LIKE ? THEN 1 ELSE 0 END) as follow_up_total', ['', '%follow%'])
            ->first();

        $morningTotal = (int) ($windowSplits?->morning_total ?? 0);
        $eveningTotal = (int) ($windowSplits?->evening_total ?? 0);
        $newVisitTotal = (int) ($windowSplits?->new_total ?? 0);
        $followUpTotal = (int) ($windowSplits?->follow_up_total ?? 0);

        // 7. Clinic Pending Balance in pure SQL (0 model hydration, no chunkById loops)
        $appointmentBalance = Appointment::pendingBalanceSummaryForQuery(Appointment::query());
        $medicineBookingBalance = MedicineBooking::pendingBalanceSummaryForQuery(MedicineBooking::query());
        $parcelBalance = CourierParcel::pendingBalanceSummaryForQuery(CourierParcel::query()->standalone());

        $pendingBalanceTotal = round(
            $appointmentBalance['amount'] + $medicineBookingBalance['amount'] + $parcelBalance['amount'],
            2,
        );
        $pendingBalanceCount = $appointmentBalance['count'] + $medicineBookingBalance['count'] + $parcelBalance['count'];

        // 8. 30-Day Payment Collections Breakdown (pure SQL GROUP BY)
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
            ->whereIn('payable_type', [
                PaymentTransaction::SOURCE_APPOINTMENT,
                PaymentTransaction::SOURCE_MEDICINE_BOOKING,
            ])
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

        MedicineBooking::query()
            ->collectedBetween($windowStart, $referenceDate)
            ->notWaived()
            ->whereNotNull('paid_amount')
            ->where('paid_amount', '>', 0)
            ->doesntHave('paymentTransactions')
            ->select('payment_type')
            ->selectRaw('COUNT(*) as cnt, SUM(paid_amount) as total_amount')
            ->groupBy('payment_type')
            ->get()
            ->each(fn (MedicineBooking $row) => $addMethodBucket($row->payment_type, (float) $row->total_amount, (int) $row->cnt));

        MedicineBooking::query()
            ->collectedBetween($windowStart, $referenceDate)
            ->notWaived()
            ->whereNull('paid_amount')
            ->where('payment_status', MedicineBooking::PAYMENT_STATUS_PAID)
            ->where('amount', '>', 0)
            ->doesntHave('paymentTransactions')
            ->select('payment_type')
            ->selectRaw('COUNT(*) as cnt, SUM(amount) as total_amount')
            ->groupBy('payment_type')
            ->get()
            ->each(fn (MedicineBooking $row) => $addMethodBucket($row->payment_type, (float) $row->total_amount, (int) $row->cnt));

        $paymentRows = collect($methodBuckets)
            ->map(fn (array $bucket, string $method): array => [
                'method' => $method,
                'count' => $bucket['count'],
                'amount' => (int) round($bucket['amount']),
            ])
            ->sortByDesc('amount')
            ->values();

        if ($pendingBalanceTotal > 0.0) {
            $paymentRows->push([
                'method' => 'Pending Balance',
                'count' => $pendingBalanceCount,
                'amount' => (int) round($pendingBalanceTotal),
            ]);
        }

        $paymentRows = $paymentRows->all();

        // 9. Low Stock Pharmacy Alerts (LIMIT 5 only)
        $lowStockMedicines = MedicineStock::with(['medicine:id,name', 'category:id,name', 'size:id,name'])
            ->select(['id', 'medicine_id', 'category_id', 'size_id', 'quantity'])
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

        // 10. Recent Reference Date Appointments (LIMIT 12 only, zero patient.appointments hydration)
        $recentSource = Appointment::with('patient:id,name')
            ->select([
                'id',
                'patient_id',
                'appointment_number',
                'appointment_order',
                'appointment_date',
                'slot',
                'appointment_type',
                'status',
                'on_hold',
                'amount',
            ])
            ->onDate($referenceDate)
            ->orderBy('appointment_order')
            ->limit(12)
            ->get();

        $patientIdsNeedingTypeCheck = $recentSource
            ->filter(function (Appointment $apt): bool {
                $stored = trim((string) ($apt->appointment_type ?? ''));

                return $apt->patient_id !== null && ($stored === '' || Str::lower($stored) === 'new');
            })
            ->pluck('patient_id')
            ->unique()
            ->values()
            ->all();

        $priorVisitMeta = [];
        if (! empty($patientIdsNeedingTypeCheck)) {
            $priorVisitMeta = Appointment::query()
                ->whereIn('patient_id', $patientIdsNeedingTypeCheck)
                ->select('patient_id')
                ->selectRaw('MIN(id) as min_id')
                ->selectRaw('MIN(appointment_date) as min_date')
                ->selectRaw('SUM(CASE WHEN LOWER(COALESCE(status, ?)) = ? THEN 1 ELSE 0 END) as complete_count', ['', 'complete'])
                ->groupBy('patient_id')
                ->get()
                ->keyBy('patient_id')
                ->all();
        }

        $recentAppointments = $recentSource
            ->map(function (Appointment $apt) use ($priorVisitMeta): array {
                $storedType = trim((string) ($apt->appointment_type ?? ''));

                if ($storedType === '' || Str::lower($storedType) === 'new') {
                    $meta = $apt->patient_id !== null ? ($priorVisitMeta[$apt->patient_id] ?? null) : null;
                    $isCurrentComplete = Str::lower((string) $apt->status) === 'complete';
                    $minDate = $meta?->min_date ? Carbon::parse((string) $meta->min_date)->toDateString() : null;
                    $currentDate = $apt->appointment_date?->toDateString();

                    $hasPriorVisit = $meta !== null && (
                        (int) $meta->min_id < $apt->id
                        || ($minDate !== null && $currentDate !== null && $minDate < $currentDate)
                        || (int) $meta->complete_count >= 2
                        || ((int) $meta->complete_count === 1 && ! $isCurrentComplete)
                    );

                    $displayType = $apt->patient_id === null
                        ? 'Follow Up'
                        : ($hasPriorVisit ? 'Follow Up' : 'New');
                } else {
                    $displayType = $storedType;
                }

                return [
                    'id' => $apt->id,
                    'token' => $apt->appointment_number,
                    'patientName' => $apt->patient?->name ?? 'Walk-in patient',
                    'session' => Appointment::sessionLabelForSlot($apt->slot),
                    'type' => $displayType,
                    'status' => strtolower((string) $apt->status) === 'complete'
                        ? 'Complete'
                        : ($apt->on_hold ? 'On Hold' : 'Waiting'),
                    'amount' => $apt->amount ? (int) $apt->amount : null,
                ];
            })
            ->values()
            ->all();

        // 11. Cross-Department Operations Pulse (indexed pure SQL counts)
        $medicineBookingCounts = MedicineBooking::query()
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending_count', [MedicineBooking::STATUS_PENDING])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as ready_count', [MedicineBooking::STATUS_READY])
            ->first();

        $pendingMedicineRequests = (int) ($medicineBookingCounts?->pending_count ?? 0);
        $readyMedicineBookings = (int) ($medicineBookingCounts?->ready_count ?? 0);

        $activeCourierParcels = CourierParcel::query()
            ->whereIn('parcel_status', ['order_received', 'packed', 'dispatched', 'in_transit'])
            ->count();

        $pendingFollowUpsToday = Appointment::query()
            ->followUpBetween($today, $today)
            ->where('follow_up_message_sent', false)
            ->where('follow_up_reminder_blocked', false)
            ->count()
            + MedicineBooking::query()
                ->followUpBetween($today, $today)
                ->where('follow_up_message_sent', false)
                ->where('follow_up_reminder_blocked', false)
                ->count();

        $sevenDaysAgoIso = $today->copy()->subDays(6)->toDateString();
        $missedQuery = MissedAppointment::query();
        $missedLast7Days = $missedQuery->getConnection()->getDriverName() === 'sqlite'
            ? $missedQuery->whereDate('appointment_date', '>=', $sevenDaysAgoIso)->count()
            : $missedQuery->where('appointment_date', '>=', $sevenDaysAgoIso)->count();

        $blockedAccounts = Patient::query()
            ->where('booking_blocked', true)
            ->whereNull('parent_id')
            ->count();

        return Inertia::render('admin/Dashboard', [
            'referenceDate' => $referenceDate->toDateString(),
            'referenceDateLabel' => $referenceDate->format('d M Y'),
            'isReferenceToday' => $referenceDate->isSameDay($today),
            'stats' => [
                'todayAppointments' => $todayAppointmentsCount,
                'todayCompleted' => $todayCompletedCount,
                'frontDeskLoad' => $frontDeskLoadCount,
                'ratingScore' => $ratingScore,
                'satisfactionPercentage' => $satisfactionPercentage,
                'referenceDateRevenue' => $referenceDateRevenue,
                'referenceDateAppointmentRevenue' => (int) round($referenceDateAppointmentRevenue),
                'referenceDateMedicineBookingRevenue' => (int) round($referenceDateMedicineBookingRevenue),
                'revenueGrowthPercent' => $revenueGrowthPercent,
                'retentionRate' => round($retentionRate * 100, 1),
                'totalPatients' => $totalPatients,
                'pendingDispense' => $pendingDispenseCount,
                'pendingBalanceTotal' => $pendingBalanceTotal,
                'pendingBalanceCount' => $pendingBalanceCount,
            ],
            'referenceSessionSplit' => [
                'morning' => $referenceMorningCount,
                'evening' => $referenceEveningCount,
            ],
            'operationsPulse' => [
                'pendingMedicineRequests' => $pendingMedicineRequests,
                'readyForPharmacy' => $pendingDispenseCount + $readyMedicineBookings,
                'activeCourierParcels' => $activeCourierParcels,
                'pendingFollowUpsToday' => $pendingFollowUpsToday,
                'missedLast7Days' => $missedLast7Days,
                'blockedAccounts' => $blockedAccounts,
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

    /**
     * Render the work-focused Staff Dashboard (zero revenue, payment, or financial metrics).
     */
    private function renderStaffDashboard(?User $user, CarbonInterface $today): Response
    {
        $canManagePatients = $user?->can('manage patients') ?? false;
        $canManageStaff = $user?->can('manage staff') ?? false;
        $todayIso = $today->toDateString();
        $bookingSetting = BookingSetting::current();
        $activeSession = $bookingSetting->activeSessionForTime();

        $formatTimeRange = static function (?string $open, ?string $close): ?string {
            if (! $open && ! $close) {
                return null;
            }

            $openLabel = $open ? Carbon::parse($open)->format('g:i A') : null;
            $closeLabel = $close ? Carbon::parse($close)->format('g:i A') : null;

            return match (true) {
                $openLabel !== null && $closeLabel !== null => "{$openLabel} – {$closeLabel}",
                $openLabel !== null => "From {$openLabel}",
                default => "Until {$closeLabel}",
            };
        };

        $sessionTimings = [
            'morning' => [
                'hours' => $formatTimeRange($bookingSetting->morning_opening_time, $bookingSetting->morning_closing_time),
                'closed' => $bookingSetting->isClosedOn($today, 'morning'),
            ],
            'evening' => [
                'hours' => $formatTimeRange($bookingSetting->evening_opening_time, $bookingSetting->evening_closing_time),
                'closed' => $bookingSetting->isClosedOn($today, 'evening'),
            ],
        ];

        $roles = $user
            ? $user->roles
                ->pluck('name')
                ->map(fn (string $role): string => Str::headline($role))
                ->values()
                ->all()
            : [];

        $consultationQueue = [];
        $vitalsPending = [];
        $pharmacyQueue = [];
        $medicineRequests = [];
        $courierParcels = [];
        $followUpsDueToday = [];
        $lowStockMedicines = [];
        $hasMore = [
            'consultationQueue' => false,
            'vitalsPending' => false,
            'pharmacyQueue' => false,
            'medicineRequests' => false,
            'courierParcels' => false,
            'followUpsDueToday' => false,
        ];

        if ($canManagePatients) {
            // 1. Today's active consultation queue (waiting & on-hold visits only — no fees/amounts)
            $queueLimit = 10;
            $queueRows = Appointment::query()
                ->select([
                    'id',
                    'patient_id',
                    'appointment_number',
                    'appointment_order',
                    'appointment_date',
                    'slot',
                    'status',
                    'on_hold',
                    'purpose_of_appointment',
                ])
                ->with('patient:id,name')
                ->withExists('vital')
                ->onDate($today)
                ->notCompleted()
                ->orderByRaw(
                    "CASE slot
                        WHEN '".Appointment::SLOT_MORNING."' THEN 0
                        WHEN '".Appointment::SLOT_EVENING."' THEN 1
                        ELSE 2
                    END",
                )
                ->orderBy('on_hold')
                ->orderBy('appointment_order')
                ->limit($queueLimit + 1)
                ->get();

            $hasMore['consultationQueue'] = $queueRows->count() > $queueLimit;
            $consultationQueue = $queueRows
                ->take($queueLimit)
                ->map(fn (Appointment $apt): array => [
                    'id' => $apt->id,
                    'token' => $apt->appointment_number ?: str_pad((string) $apt->appointment_order, 2, '0', STR_PAD_LEFT),
                    'patientName' => $apt->patient?->name ?? 'Walk-in patient',
                    'session' => Appointment::sessionLabelForSlot($apt->slot),
                    'status' => $apt->on_hold ? 'On Hold' : 'Waiting',
                    'isOnHold' => (bool) $apt->on_hold,
                    'needsVitals' => ! (bool) $apt->vital_exists,
                    'reason' => $apt->purpose_of_appointment,
                ])
                ->values()
                ->all();

            // 2. Today's appointments still needing vitals recorded
            $vitalsLimit = 8;
            $vitalsRows = Appointment::query()
                ->select([
                    'id',
                    'patient_id',
                    'appointment_number',
                    'appointment_order',
                    'slot',
                    'on_hold',
                ])
                ->with('patient:id,name')
                ->onDate($today)
                ->notCompleted()
                ->whereDoesntHave('vital')
                ->orderByRaw(
                    "CASE slot
                        WHEN '".Appointment::SLOT_MORNING."' THEN 0
                        WHEN '".Appointment::SLOT_EVENING."' THEN 1
                        ELSE 2
                    END",
                )
                ->orderBy('appointment_order')
                ->limit($vitalsLimit + 1)
                ->get();

            $hasMore['vitalsPending'] = $vitalsRows->count() > $vitalsLimit;
            $vitalsPending = $vitalsRows
                ->take($vitalsLimit)
                ->map(fn (Appointment $apt): array => [
                    'id' => $apt->id,
                    'token' => $apt->appointment_number ?: str_pad((string) $apt->appointment_order, 2, '0', STR_PAD_LEFT),
                    'patientName' => $apt->patient?->name ?? 'Walk-in patient',
                    'session' => Appointment::sessionLabelForSlot($apt->slot),
                    'status' => $apt->on_hold ? 'On Hold' : 'Waiting',
                ])
                ->values()
                ->all();

            // 3. Pharmacy counter dispensing queue (completed today visits + ready medicine orders)
            $pharmacyLimit = 8;
            $undispensedVisits = Appointment::query()
                ->select([
                    'id',
                    'patient_id',
                    'appointment_number',
                    'appointment_order',
                    'slot',
                    'days_prescription',
                ])
                ->with('patient:id,name')
                ->onDate($today)
                ->whereIn('status', ['complete', 'Complete', 'COMPLETE'])
                ->where(function ($q): void {
                    $q->where('medicine_status', false)
                        ->orWhereNull('medicine_status');
                })
                ->orderBy('appointment_order')
                ->limit($pharmacyLimit + 1)
                ->get()
                ->map(fn (Appointment $apt): array => [
                    'key' => "apt-{$apt->id}",
                    'kind' => 'appointment',
                    'recordId' => $apt->id,
                    'patientName' => $apt->patient?->name ?? 'Walk-in patient',
                    'badge' => 'Visit Rx',
                    'detail' => 'Token #'.($apt->appointment_number ?: str_pad((string) $apt->appointment_order, 2, '0', STR_PAD_LEFT)).' · '.Appointment::sessionLabelForSlot($apt->slot),
                    'daysPrescription' => $apt->days_prescription ? (int) $apt->days_prescription : null,
                ]);

            $readyOrders = MedicineBooking::query()
                ->select([
                    'id',
                    'patient_id',
                    'fulfillment_type',
                    'days_prescription',
                    'requested_days',
                ])
                ->with('patient:id,name')
                ->where('status', MedicineBooking::STATUS_READY)
                ->orderBy('updated_at')
                ->orderBy('id')
                ->limit($pharmacyLimit + 1)
                ->get()
                ->map(fn (MedicineBooking $booking): array => [
                    'key' => "mb-{$booking->id}",
                    'kind' => 'medicine_booking',
                    'recordId' => $booking->id,
                    'patientName' => $booking->patient?->name ?? 'Patient',
                    'badge' => $booking->fulfillmentTypeLabel(),
                    'detail' => "Order #MB-{$booking->id}",
                    'daysPrescription' => $booking->days_prescription ?: ($booking->requested_days ? (int) $booking->requested_days : null),
                ]);

            $combinedPharmacy = $undispensedVisits->concat($readyOrders);
            $hasMore['pharmacyQueue'] = $combinedPharmacy->count() > $pharmacyLimit;
            $pharmacyQueue = $combinedPharmacy->take($pharmacyLimit)->values()->all();

            // 4. Pending patient medicine booking requests awaiting doctor prescription
            $requestLimit = 8;
            $requestRows = MedicineBooking::query()
                ->select([
                    'id',
                    'patient_id',
                    'fulfillment_type',
                    'requested_days',
                    'created_at',
                ])
                ->with('patient:id,name')
                ->where('status', MedicineBooking::STATUS_PENDING)
                ->orderBy('created_at')
                ->orderBy('id')
                ->limit($requestLimit + 1)
                ->get();

            $hasMore['medicineRequests'] = $requestRows->count() > $requestLimit;
            $medicineRequests = $requestRows
                ->take($requestLimit)
                ->map(function (MedicineBooking $booking): array {
                    $isOverdue = $booking->created_at !== null
                        && $booking->created_at->lt(BookingSetting::clinicNow()->subHours(24));

                    return [
                        'id' => $booking->id,
                        'patientName' => $booking->patient?->name ?? 'Patient',
                        'fulfillmentLabel' => $booking->fulfillmentTypeLabel(),
                        'requestedDays' => $booking->requested_days ? (int) $booking->requested_days : null,
                        'submittedLabel' => $booking->created_at
                            ? $booking->created_at->timezone(BookingSetting::CLINIC_TIMEZONE)->diffForHumans()
                            : 'Recently',
                        'isOverdue' => $isOverdue,
                    ];
                })
                ->values()
                ->all();

            // 5. Courier parcels awaiting packing or dispatch (no financial amounts)
            $parcelLimit = 6;
            $parcelRows = CourierParcel::query()
                ->select([
                    'id',
                    'patient_id',
                    'parcel_status',
                    'parcel_date',
                ])
                ->with('patient:id,name')
                ->whereIn('parcel_status', ['order_received', 'packed'])
                ->orderBy('parcel_date')
                ->orderBy('id')
                ->limit($parcelLimit + 1)
                ->get();

            $hasMore['courierParcels'] = $parcelRows->count() > $parcelLimit;
            $courierParcels = $parcelRows
                ->take($parcelLimit)
                ->map(fn (CourierParcel $parcel): array => [
                    'id' => $parcel->id,
                    'patientName' => $parcel->patient?->name ?? 'Patient',
                    'status' => $parcel->parcel_status,
                    'statusLabel' => str((string) $parcel->parcel_status)->replace('_', ' ')->headline()->toString(),
                    'dateLabel' => $parcel->parcel_date?->format('d M Y') ?? 'No date',
                ])
                ->values()
                ->all();

            // 6. Follow-up reminders due today that have not been sent yet
            $followUpLimit = 6;
            $aptFollowUps = Appointment::query()
                ->select(['id', 'patient_id', 'follow_up_day'])
                ->with(['patient:id,parent_id,name,phone,country_calling_code', 'patient.parent:id,phone,country_calling_code'])
                ->followUpBetween($today, $today)
                ->where('follow_up_message_sent', false)
                ->where('follow_up_reminder_blocked', false)
                ->orderBy('id')
                ->limit($followUpLimit + 1)
                ->get()
                ->map(fn (Appointment $apt): array => [
                    'key' => "apt-fu-{$apt->id}",
                    'patientName' => $apt->patient?->name ?? 'Patient',
                    'sourceLabel' => 'Appointment',
                    'phone' => $apt->patient?->effectivePhone(),
                ]);

            $mbFollowUps = MedicineBooking::query()
                ->select(['id', 'patient_id', 'follow_up_date'])
                ->with(['patient:id,parent_id,name,phone,country_calling_code', 'patient.parent:id,phone,country_calling_code'])
                ->followUpBetween($today, $today)
                ->where('follow_up_message_sent', false)
                ->where('follow_up_reminder_blocked', false)
                ->orderBy('id')
                ->limit($followUpLimit + 1)
                ->get()
                ->map(fn (MedicineBooking $booking): array => [
                    'key' => "mb-fu-{$booking->id}",
                    'patientName' => $booking->patient?->name ?? 'Patient',
                    'sourceLabel' => 'Medicine Order',
                    'phone' => $booking->patient?->effectivePhone(),
                ]);

            $combinedFollowUps = $aptFollowUps->concat($mbFollowUps);
            $hasMore['followUpsDueToday'] = $combinedFollowUps->count() > $followUpLimit;
            $followUpsDueToday = $combinedFollowUps->take($followUpLimit)->values()->all();

            // 7. Medicines needing restock (status label only — out of stock vs low stock)
            $lowStockMedicines = MedicineStock::query()
                ->with(['medicine:id,name', 'category:id,name', 'size:id,name'])
                ->where('quantity', '<=', 5)
                ->orderBy('quantity')
                ->limit(6)
                ->get()
                ->map(fn (MedicineStock $stock): array => [
                    'id' => $stock->id,
                    'name' => $stock->medicine?->name ?? 'Unknown',
                    'category' => $stock->category?->name,
                    'size' => $stock->size?->name,
                    'isOutOfStock' => (int) $stock->quantity <= 0,
                ])
                ->values()
                ->all();
        }

        // 8. Personal & Shared Team To-Dos
        $todos = $user
            ? StaffTodo::query()
                ->visibleTo($user)
                ->with(['user:id,name', 'completedBy:id,name'])
                ->orderBy('is_completed')
                ->orderByRaw("CASE WHEN priority = '".StaffTodo::PRIORITY_HIGH."' THEN 0 ELSE 1 END")
                ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
                ->orderBy('due_date')
                ->orderByDesc('id')
                ->limit(50)
                ->get()
                ->map(function (StaffTodo $todo) use ($user, $todayIso): array {
                    $dueDateIso = $todo->due_date?->toDateString();

                    return [
                        'id' => $todo->id,
                        'title' => $todo->title,
                        'notes' => $todo->notes,
                        'priority' => $todo->priority,
                        'isShared' => (bool) $todo->is_shared,
                        'isCompleted' => (bool) $todo->is_completed,
                        'dueDate' => $dueDateIso,
                        'dueDateLabel' => $todo->due_date?->format('d M Y'),
                        'isOverdue' => ! $todo->is_completed && $dueDateIso !== null && $dueDateIso < $todayIso,
                        'isDueToday' => $dueDateIso === $todayIso,
                        'ownerName' => $todo->user?->name ?? 'Staff',
                        'isMine' => (int) $todo->user_id === (int) $user->id,
                        'completedByName' => $todo->completedBy?->name,
                        'completedAtLabel' => $todo->completed_at
                            ? $todo->completed_at->timezone(BookingSetting::CLINIC_TIMEZONE)->format('d M, g:i A')
                            : null,
                    ];
                })
                ->values()
                ->all()
            : [];

        return Inertia::render('admin/StaffDashboard', [
            'staff' => [
                'name' => $user?->name ?? 'Team Member',
                'roles' => $roles,
                'canManagePatients' => $canManagePatients,
                'canManageStaff' => $canManageStaff,
            ],
            'today' => $todayIso,
            'todayLabel' => $today->format('l, d M Y'),
            'shortDateLabel' => $today->format('d M Y'),
            'activeSession' => $activeSession,
            'sessionTimings' => $sessionTimings,
            'pendingWork' => [
                'consultationQueue' => $consultationQueue,
                'vitalsPending' => $vitalsPending,
                'pharmacyQueue' => $pharmacyQueue,
                'medicineRequests' => $medicineRequests,
                'courierParcels' => $courierParcels,
                'followUpsDueToday' => $followUpsDueToday,
                'lowStockMedicines' => $lowStockMedicines,
                'hasMore' => $hasMore,
            ],
            'todos' => $todos,
        ]);
    }

    /**
     * Return live Reverb WebSocket & broadcasting channel counts (Admin only).
     */
    public function broadcastStatus(Request $request, ReverbMetricsService $reverbMetrics): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isAdmin(), 403);

        return response()->json($reverbMetrics->snapshot());
    }
}
