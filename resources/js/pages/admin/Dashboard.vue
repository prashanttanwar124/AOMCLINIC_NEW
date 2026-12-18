<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { useEchoPublic } from '@laravel/echo-vue';
import {
    Activity,
    ArrowUpRight,
    BellRing,
    CalendarCheck2,
    CalendarPlus,
    CalendarX2,
    CheckCircle2,
    ChevronRight,
    Clock,
    IndianRupee,
    Landmark,
    MonitorCheck,
    Moon,
    PackageCheck,
    Pill,
    PillBottle,
    QrCode,
    Radio,
    RefreshCw,
    Repeat,
    Smartphone,
    Sun,
    TrendingDown,
    TrendingUp,
    Truck,
    UserPlus,
    Users,
    Wallet,
    WifiOff,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import Button from 'primevue/button';
import Tag from 'primevue/tag';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { broadcastStatus } from '@/actions/App/Http/Controllers/Admin/DashboardController';
import http from '@/lib/http';
import { booking, dashboard } from '@/routes';
import {
    appointments,
    courierParcels,
    followUpReminders,
    medicines,
    medicineTracking,
    missedAppointments,
    patients,
} from '@/routes/admin';
import { book as bookAppointmentRoute } from '@/routes/admin/appointments';
import { book as bookMedicineRoute } from '@/routes/admin/medicine-bookings';

type ChartPoint = {
    label: string;
    shortDay?: string;
    revenue: number;
    appointments: number;
    morning?: number;
    evening?: number;
};

type PaymentRow = {
    method: string;
    count: number;
    amount: number;
};

type LowStockItem = {
    id: number;
    name: string;
    category: string | null;
    size: string | null;
    quantity: number;
};

type RecentAppointmentItem = {
    id: number;
    token: string | null;
    patientName: string;
    session: string;
    type: string;
    status: string;
    amount: number | null;
};

const props = withDefaults(
    defineProps<{
        referenceDate: string;
        referenceDateLabel: string;
        isReferenceToday?: boolean;
        stats: {
            todayAppointments: number;
            todayCompleted: number;
            frontDeskLoad: number;
            ratingScore: number;
            satisfactionPercentage: number;
            referenceDateRevenue: number;
            referenceDateAppointmentRevenue?: number;
            referenceDateMedicineBookingRevenue?: number;
            revenueGrowthPercent: number;
            retentionRate: number;
            totalPatients?: number;
            pendingDispense?: number;
            pendingBalanceTotal?: number;
            pendingBalanceCount?: number;
        };
        referenceSessionSplit?: {
            morning: number;
            evening: number;
        };
        operationsPulse?: {
            pendingMedicineRequests: number;
            readyForPharmacy: number;
            activeCourierParcels: number;
            pendingFollowUpsToday: number;
            missedLast7Days: number;
            blockedAccounts: number;
        };
        chartData?: ChartPoint[];
        analyticsSummary?: {
            weeklyRevenueTotal: number;
            weeklyAppointmentsTotal: number;
            dailyRevenueAverage: number;
            dailyAppointmentsAverage: number;
            peakRevenue: number;
            peakRevenueDay: string;
            peakAppointments: number;
            peakAppointmentsDay: string;
        };
        sessionSplit?: {
            morning: number;
            evening: number;
        };
        visitTypeSplit?: {
            newVisits: number;
            followUpVisits: number;
        };
        paymentBreakdown?: PaymentRow[];
        queueBreakdown?: {
            pending: number;
            onHold: number;
            completed: number;
            pendingDispense: number;
        };
        lowStockMedicines?: LowStockItem[];
        recentAppointments?: RecentAppointmentItem[];
    }>(),
    {
        isReferenceToday: true,
        referenceSessionSplit: () => ({ morning: 0, evening: 0 }),
        operationsPulse: () => ({
            pendingMedicineRequests: 0,
            readyForPharmacy: 0,
            activeCourierParcels: 0,
            pendingFollowUpsToday: 0,
            missedLast7Days: 0,
            blockedAccounts: 0,
        }),
        queueBreakdown: () => ({
            pending: 0,
            onHold: 0,
            completed: 0,
            pendingDispense: 0,
        }),
        lowStockMedicines: () => [],
        recentAppointments: () => [],
    },
);

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard(),
            },
        ],
    },
});

const canTeleportActions = ref(false);
let isPageActive = true;

type BroadcastChannelMetric = {
    name: string;
    label: string;
    subscribers: number;
    isGroup: boolean;
};

type BroadcastStatusSnapshot = {
    status: 'online' | 'offline' | 'disabled';
    driver: string;
    connections: number;
    activeChannels: number;
    totalSubscriptions: number;
    channels: BroadcastChannelMetric[];
    checkedAt: string;
    message: string | null;
};

const broadcastMetrics = ref<BroadcastStatusSnapshot | null>(null);
const isLoadingBroadcastMetrics = ref(false);

async function fetchBroadcastMetrics(): Promise<void> {
    if (isLoadingBroadcastMetrics.value) {
        return;
    }

    isLoadingBroadcastMetrics.value = true;

    try {
        const { data } = await http.get<BroadcastStatusSnapshot>(
            broadcastStatus().url,
        );

        if (isPageActive) {
            broadcastMetrics.value = data;
        }
    } catch {
        if (isPageActive) {
            broadcastMetrics.value = {
                status: 'offline',
                driver: 'reverb',
                connections: 0,
                activeChannels: 0,
                totalSubscriptions: 0,
                channels: [],
                checkedAt: '',
                message: 'Could not reach broadcasting status endpoint.',
            };
        }
    } finally {
        if (isPageActive) {
            isLoadingBroadcastMetrics.value = false;
        }
    }
}

onMounted(() => {
    canTeleportActions.value = Boolean(
        document.getElementById('admin-header-actions'),
    );
    void fetchBroadcastMetrics();
});

onBeforeUnmount(() => {
    isPageActive = false;
});

useEchoPublic('live-queue', 'QueueUpdated', () => {
    if (!isPageActive) {
        return;
    }

    router.reload({
        only: [
            'isReferenceToday',
            'stats',
            'referenceSessionSplit',
            'operationsPulse',
            'chartData',
            'analyticsSummary',
            'sessionSplit',
            'visitTypeSplit',
            'paymentBreakdown',
            'queueBreakdown',
            'lowStockMedicines',
            'recentAppointments',
        ],
    });
});

const activeTab = ref<'revenue' | 'appointments'>('revenue');
const hoveredChartIndex = ref<number | null>(null);
const hoveredQueueKey = ref<string | null>(null);
const queueSessionFilter = ref<'all' | 'morning' | 'evening'>('all');

function formatCompact(num: number): string {
    if (num >= 100000) {
        return `${(num / 100000).toFixed(1).replace(/\.0$/, '')}L`;
    }

    if (num >= 1000) {
        return `${(num / 1000).toFixed(1).replace(/\.0$/, '')}k`;
    }

    return Math.round(num).toString();
}

function formatInr(num: number): string {
    return `₹${Math.round(num).toLocaleString('en-IN')}`;
}

function getInitials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);

    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase();
    }

    return (parts[0]?.slice(0, 2) || 'PT').toUpperCase();
}

const completionPercent = computed<number>(() => {
    if (props.stats.todayAppointments <= 0) {
        return 0;
    }

    return Math.min(
        100,
        Math.round(
            (props.stats.todayCompleted / props.stats.todayAppointments) * 100,
        ),
    );
});

const retentionPercentClamped = computed<number>(() =>
    Math.min(100, Math.max(0, Math.round(props.stats.retentionRate))),
);

const pendingBalanceTotal = computed<number>(
    () => props.stats.pendingBalanceTotal ?? 0,
);
const pendingBalanceCount = computed<number>(
    () => props.stats.pendingBalanceCount ?? 0,
);

// Mini 36x36 KPI ring helper (r = 14, C ≈ 87.96)
const MINI_RING_C = 2 * Math.PI * 14;
const miniRingOffset = (percent: number): number =>
    MINI_RING_C * (1 - Math.min(100, Math.max(0, percent)) / 100);

const isSevenDayLoading = computed<boolean>(
    () =>
        props.chartData === undefined || props.analyticsSummary === undefined,
);
const isVisitDistributionLoading = computed<boolean>(
    () => props.sessionSplit === undefined || props.visitTypeSplit === undefined,
);
const isPaymentBreakdownLoading = computed<boolean>(
    () => props.paymentBreakdown === undefined,
);

// Mini KPI Sparkline (7-day revenue inside the Collected Revenue card)
const kpiSparkline = computed(() => {
    const values = (props.chartData ?? []).map((d) => d.revenue);

    if (values.length < 2) {
        return null;
    }

    const w = 112;
    const h = 28;
    const padX = 2;
    const padY = 4;
    const maxV = Math.max(...values, 1);
    const minV = Math.min(...values, 0);
    const range = Math.max(maxV - minV, 1);

    const pts = values.map((v, i) => ({
        x: padX + (i / (values.length - 1)) * (w - padX * 2),
        y: padY + (1 - (v - minV) / range) * (h - padY * 2),
    }));

    const line = buildMonotonePath(pts);
    const area = `${line} L ${pts[pts.length - 1].x.toFixed(1)} ${h} L ${pts[0].x.toFixed(1)} ${h} Z`;
    const last = pts[pts.length - 1];

    return { line, area, last };
});

// Live Queue Load micro-stacked bar shares
const queueActiveTotal = computed(
    () =>
        props.queueBreakdown.pending +
        props.queueBreakdown.onHold +
        props.queueBreakdown.pendingDispense,
);

const queueMicroShares = computed(() => {
    const total = queueActiveTotal.value;

    if (total <= 0) {
        return { waiting: 0, onHold: 0, pharmacy: 0 };
    }

    return {
        waiting: (props.queueBreakdown.pending / total) * 100,
        onHold: (props.queueBreakdown.onHold / total) * 100,
        pharmacy: (props.queueBreakdown.pendingDispense / total) * 100,
    };
});

// =========================================================================
// CUSTOM MODERN INTERACTIVE SVG PERFORMANCE CHART (ZERO CHART.JS CANVAS!)
// =========================================================================
const CHART_W = 680;
const CHART_H = 248;
const PAD_L = 52;
const PAD_R = 20;
const PAD_T = 22;
const PAD_B = 42;
const PLOT_W = CHART_W - PAD_L - PAD_R;
const PLOT_H = CHART_H - PAD_T - PAD_B;

function computeNiceMax(rawMax: number, isCurrency: boolean): number {
    if (rawMax <= 0) {
        return isCurrency ? 1000 : 4;
    }

    const padded = rawMax * 1.15;
    const magnitude = Math.pow(10, Math.floor(Math.log10(padded)));
    const normalized = padded / magnitude;
    let nice = 10;

    if (normalized <= 1.2) {
        nice = 1.2;
    } else if (normalized <= 1.5) {
        nice = 1.5;
    } else if (normalized <= 2) {
        nice = 2;
    } else if (normalized <= 2.5) {
        nice = 2.5;
    } else if (normalized <= 3) {
        nice = 3;
    } else if (normalized <= 4) {
        nice = 4;
    } else if (normalized <= 5) {
        nice = 5;
    } else if (normalized <= 6) {
        nice = 6;
    } else if (normalized <= 8) {
        nice = 8;
    }

    return Math.ceil(nice * magnitude);
}

/**
 * Fritsch-Carlson monotone cubic spline so the curve never dips below zero.
 */
function buildMonotonePath(points: Array<{ x: number; y: number }>): string {
    const n = points.length;

    if (n === 0) {
        return '';
    }

    if (n === 1) {
        return `M ${points[0].x.toFixed(1)} ${points[0].y.toFixed(1)}`;
    }

    const dx: number[] = [];
    const dy: number[] = [];
    const m: number[] = [];

    for (let i = 0; i < n - 1; i += 1) {
        dx.push(points[i + 1].x - points[i].x);
        dy.push(points[i + 1].y - points[i].y);
        m.push(dx[i] !== 0 ? dy[i] / dx[i] : 0);
    }

    const tangents: number[] = new Array(n).fill(0);
    tangents[0] = m[0];
    tangents[n - 1] = m[n - 2];

    for (let i = 1; i < n - 1; i += 1) {
        if (m[i - 1] * m[i] <= 0) {
            tangents[i] = 0;
        } else {
            const w1 = 2 * dx[i] + dx[i - 1];
            const w2 = dx[i] + 2 * dx[i - 1];
            tangents[i] = (w1 + w2) / (w1 / m[i - 1] + w2 / m[i]);
        }
    }

    let path = `M ${points[0].x.toFixed(1)} ${points[0].y.toFixed(1)}`;

    for (let i = 0; i < n - 1; i += 1) {
        const step = dx[i] / 3;
        const cp1x = points[i].x + step;
        const cp1y = points[i].y + tangents[i] * step;
        const cp2x = points[i + 1].x - step;
        const cp2y = points[i + 1].y - tangents[i + 1] * step;

        path += ` C ${cp1x.toFixed(1)} ${cp1y.toFixed(1)}, ${cp2x.toFixed(1)} ${cp2y.toFixed(1)}, ${points[i + 1].x.toFixed(1)} ${points[i + 1].y.toFixed(1)}`;
    }

    return path;
}

const performanceChart = computed(() => {
    const items = props.chartData ?? [];
    const count = items.length;
    const isRev = activeTab.value === 'revenue';

    const rawMax = isRev
        ? Math.max(0, ...items.map((d) => d.revenue))
        : Math.max(
              0,
              ...items.map((d) =>
                  Math.max(
                      d.morning ?? Math.ceil(d.appointments / 2),
                      d.evening ?? Math.floor(d.appointments / 2),
                  ),
              ),
          );

    const maxY = computeNiceMax(rawMax, isRev);
    const baselineY = PAD_T + PLOT_H;
    const slotW = count > 0 ? PLOT_W / count : PLOT_W;

    const yTicks = [0, 0.25, 0.5, 0.75, 1].map((ratio) => {
        const val = maxY * ratio;

        return {
            y: baselineY - ratio * PLOT_H,
            label: isRev
                ? `₹${formatCompact(val)}`
                : Math.round(val).toString(),
            isBaseline: ratio === 0,
        };
    });

    const peakVal = isRev
        ? Math.max(0, ...items.map((d) => d.revenue))
        : Math.max(0, ...items.map((d) => d.appointments));

    const points = items.map((d, idx) => {
        const cx =
            count === 1
                ? PAD_L + PLOT_W / 2
                : PAD_L + slotW * idx + slotW / 2;
        const morning = d.morning ?? Math.ceil(d.appointments / 2);
        const evening = d.evening ?? Math.floor(d.appointments / 2);
        const revY = baselineY - (d.revenue / maxY) * PLOT_H;
        const morningH = (morning / maxY) * PLOT_H;
        const eveningH = (evening / maxY) * PLOT_H;
        const barW = Math.min(20, Math.max(10, slotW * 0.24));
        const barGap = 4;

        const isPeak =
            peakVal > 0 && (isRev ? d.revenue === peakVal : d.appointments === peakVal);

        return {
            idx,
            label: d.label,
            shortDay: d.shortDay ?? '',
            revenue: d.revenue,
            appointments: d.appointments,
            morning,
            evening,
            cx,
            slotX: PAD_L + slotW * idx,
            slotW,
            x: cx,
            y: revY,
            barW,
            morningX: cx - barW - barGap / 2,
            morningY: baselineY - morningH,
            morningH: Math.max(morning > 0 ? 3 : 0, morningH),
            eveningX: cx + barGap / 2,
            eveningY: baselineY - eveningH,
            eveningH: Math.max(evening > 0 ? 3 : 0, eveningH),
            isPeak,
        };
    });

    const linePath = buildMonotonePath(points.map((p) => ({ x: p.x, y: p.y })));
    const areaPath =
        points.length >= 2
            ? `${linePath} L ${points[points.length - 1].x.toFixed(1)} ${baselineY} L ${points[0].x.toFixed(1)} ${baselineY} Z`
            : '';

    return {
        yTicks,
        points,
        linePath,
        areaPath,
        baselineY,
    };
});

const activeHoveredPoint = computed(() => {
    if (hoveredChartIndex.value === null) {
        return null;
    }

    return performanceChart.value.points[hoveredChartIndex.value] ?? null;
});

const tooltipStyle = computed(() => {
    const pt = activeHoveredPoint.value;

    if (!pt) {
        return {};
    }

    const leftPercent = (pt.cx / CHART_W) * 100;
    const clamped = Math.min(82, Math.max(18, leftPercent));

    return {
        left: `${clamped}%`,
    };
});

// =========================================================================
// CUSTOM INTERACTIVE MULTI-ARC RADIAL RING (TODAY'S QUEUE FLOW)
// =========================================================================
const RING_R = 64;
const RING_C = 2 * Math.PI * RING_R;

type QueueStage = {
    key: string;
    label: string;
    value: number;
    color: string;
    href: string;
};

const queueStages = computed<QueueStage[]>(() => [
    {
        key: 'completed',
        label: 'Completed',
        value: props.queueBreakdown.completed,
        color: '#0d9488',
        href: appointments().url,
    },
    {
        key: 'pharmacy',
        label: 'At Pharmacy',
        value: props.queueBreakdown.pendingDispense,
        color: '#7c3aed',
        href: medicineTracking().url,
    },
    {
        key: 'waiting',
        label: 'Waiting',
        value: props.queueBreakdown.pending,
        color: '#0284c7',
        href: booking().url,
    },
    {
        key: 'onHold',
        label: 'On Hold',
        value: props.queueBreakdown.onHold,
        color: '#f59e0b',
        href: booking().url,
    },
]);

const totalQueueUnits = computed(() =>
    queueStages.value.reduce((sum, item) => sum + item.value, 0),
);

const queueArcs = computed(() => {
    const total = totalQueueUnits.value;

    if (total <= 0) {
        return [];
    }

    const activeSegments = queueStages.value.filter((s) => s.value > 0);
    const gap = activeSegments.length > 1 ? 6 : 0;
    let cumulative = 0;

    return activeSegments.map((stage) => {
        const rawLen = (stage.value / total) * RING_C;
        const visibleLen = Math.max(4, rawLen - gap);
        const offset = -cumulative;
        cumulative += rawLen;

        return {
            ...stage,
            percent: Math.round((stage.value / total) * 100),
            dashArray: `${visibleLen.toFixed(2)} ${(RING_C - visibleLen).toFixed(2)}`,
            dashOffset: offset.toFixed(2),
        };
    });
});

const ringCenterReadout = computed(() => {
    if (hoveredQueueKey.value) {
        const found = queueStages.value.find(
            (s) => s.key === hoveredQueueKey.value,
        );

        if (found) {
            return {
                primary: String(found.value),
                secondary: found.label,
                color: found.color,
            };
        }
    }

    return {
        primary: totalQueueUnits.value > 0 ? `${completionPercent.value}%` : '0%',
        secondary:
            totalQueueUnits.value > 0
                ? `${props.stats.todayCompleted} of ${props.stats.todayAppointments} done`
                : 'No visits yet',
        color: 'var(--text-color)',
    };
});

// =========================================================================
// OPERATIONS PULSE DOCK (5 DEPARTMENT QUEUES)
// =========================================================================
type PulseTile = {
    label: string;
    value: number;
    sub: string;
    href: string;
    icon: LucideIcon;
    tone: 'teal' | 'amber' | 'sky' | 'violet' | 'rose';
    highlight: boolean;
};

const pulseTiles = computed<PulseTile[]>(() => [
    {
        label: 'Medicine Requests',
        value: props.operationsPulse.pendingMedicineRequests,
        sub: 'Pending doctor review',
        href: booking({ query: { tab: 'medicines' } }).url,
        icon: PillBottle,
        tone: 'amber',
        highlight: props.operationsPulse.pendingMedicineRequests > 0,
    },
    {
        label: 'Pharmacy Dispatch',
        value: props.operationsPulse.readyForPharmacy,
        sub: 'Awaiting counter handout',
        href: medicineTracking().url,
        icon: PackageCheck,
        tone: 'violet',
        highlight: props.operationsPulse.readyForPharmacy > 0,
    },
    {
        label: 'Courier Parcels',
        value: props.operationsPulse.activeCourierParcels,
        sub: 'Active shipments',
        href: courierParcels().url,
        icon: Truck,
        tone: 'sky',
        highlight: props.operationsPulse.activeCourierParcels > 0,
    },
    {
        label: 'Follow-ups Today',
        value: props.operationsPulse.pendingFollowUpsToday,
        sub: 'Reminders pending',
        href: followUpReminders().url,
        icon: BellRing,
        tone: 'teal',
        highlight: props.operationsPulse.pendingFollowUpsToday > 0,
    },
    {
        label: 'Missed (7 Days)',
        value: props.operationsPulse.missedLast7Days,
        sub:
            props.operationsPulse.blockedAccounts > 0
                ? `${props.operationsPulse.blockedAccounts} blocked online`
                : 'No-shows & cancellations',
        href: missedAppointments().url,
        icon: CalendarX2,
        tone: 'rose',
        highlight: props.operationsPulse.missedLast7Days > 0,
    },
]);

// =========================================================================
// 30-DAY VISIT DISTRIBUTION + PAYMENT COLLECTIONS
// =========================================================================
const totalSessionVisits = computed(
    () => (props.sessionSplit?.morning ?? 0) + (props.sessionSplit?.evening ?? 0),
);
const morningPercent = computed(() =>
    totalSessionVisits.value > 0
        ? Math.round(
              ((props.sessionSplit?.morning ?? 0) / totalSessionVisits.value) *
                  100,
          )
        : 0,
);
const eveningPercent = computed(() =>
    totalSessionVisits.value > 0 ? 100 - morningPercent.value : 0,
);

const totalTypeVisits = computed(
    () =>
        (props.visitTypeSplit?.newVisits ?? 0) +
        (props.visitTypeSplit?.followUpVisits ?? 0),
);
const newVisitPercent = computed(() =>
    totalTypeVisits.value > 0
        ? Math.round(
              ((props.visitTypeSplit?.newVisits ?? 0) / totalTypeVisits.value) *
                  100,
          )
        : 0,
);
const followUpPercent = computed(() =>
    totalTypeVisits.value > 0 ? 100 - newVisitPercent.value : 0,
);

type EnrichedPaymentRow = PaymentRow & {
    percent: number;
    color: string;
    icon: LucideIcon;
    isBalance: boolean;
};

const totalPaymentVolume = computed(() =>
    (props.paymentBreakdown ?? []).reduce((sum, row) => sum + row.amount, 0),
);

const enrichedPayments = computed<EnrichedPaymentRow[]>(() => {
    const total = totalPaymentVolume.value;

    return (props.paymentBreakdown ?? []).map((row) => {
        const lower = row.method.toLowerCase();
        let color = '#64748b';
        let icon: LucideIcon = Wallet;
        let isBalance = false;

        if (lower.includes('balance')) {
            color = '#d97706';
            icon = Clock;
            isBalance = true;
        } else if (lower.includes('cash')) {
            color = '#059669';
            icon = Wallet;
        } else if (lower.includes('upi')) {
            color = '#0284c7';
            icon = QrCode;
        } else if (lower.includes('net')) {
            color = '#7c3aed';
            icon = Landmark;
        }

        return {
            ...row,
            percent: total > 0 ? Math.round((row.amount / total) * 100) : 0,
            color,
            icon,
            isBalance,
        };
    });
});

// =========================================================================
// QUEUE SNAPSHOT INTERACTIVE FILTERING
// =========================================================================
const filteredRecentAppointments = computed(() => {
    if (queueSessionFilter.value === 'all') {
        return props.recentAppointments;
    }

    return props.recentAppointments.filter(
        (apt) => apt.session.toLowerCase() === queueSessionFilter.value,
    );
});

const snapshotSessionCounts = computed(() => {
    let morning = 0;
    let evening = 0;

    for (const apt of props.recentAppointments) {
        if (apt.session.toLowerCase() === 'morning') {
            morning += 1;
        } else {
            evening += 1;
        }
    }

    return {
        all: props.recentAppointments.length,
        morning,
        evening,
    };
});
</script>

<template>
    <div class="page-grid admin-dashboard-page">
        <Head title="Dashboard" />

        <!-- Teleported Header Actions -->
        <Teleport v-if="canTeleportActions" to="#admin-header-actions">
            <div class="dash-header-actions">
                <span
                    class="dash-date-pill"
                    :class="{ 'is-live': props.isReferenceToday }"
                >
                    <span class="dash-date-pill__dot" aria-hidden="true"></span>
                    <span>
                        {{ props.isReferenceToday ? 'Live' : 'Active' }} ·
                        {{ props.referenceDateLabel }}
                    </span>
                </span>
                <Button
                    type="button"
                    label="Book Appointment"
                    severity="secondary"
                    outlined
                    size="small"
                    class="btn-auto"
                    @click="router.visit(bookAppointmentRoute().url)"
                >
                    <template #icon>
                        <span class="dash-btn-icon" aria-hidden="true">
                            <CalendarPlus
                                :size="15"
                                :stroke-width="2"
                                :absolute-stroke-width="true"
                            />
                        </span>
                    </template>
                </Button>
                <Button
                    type="button"
                    label="Book Medicine"
                    severity="secondary"
                    outlined
                    size="small"
                    class="btn-auto"
                    @click="router.visit(bookMedicineRoute().url)"
                >
                    <template #icon>
                        <span class="dash-btn-icon" aria-hidden="true">
                            <PillBottle
                                :size="15"
                                :stroke-width="2"
                                :absolute-stroke-width="true"
                            />
                        </span>
                    </template>
                </Button>
                <Button
                    type="button"
                    label="Booking Desk"
                    severity="primary"
                    size="small"
                    class="btn-auto"
                    @click="router.visit(booking().url)"
                >
                    <template #icon>
                        <span class="dash-btn-icon" aria-hidden="true">
                            <MonitorCheck
                                :size="15"
                                :stroke-width="2"
                                :absolute-stroke-width="true"
                            />
                        </span>
                    </template>
                </Button>
            </div>
        </Teleport>

        <!-- Row 0: Live Echo & Broadcasting Telemetry Bar (Top, Admin Only) -->
        <section
            class="page-card dash-live-telemetry"
            :class="
                broadcastMetrics?.status === 'online'
                    ? 'is-online'
                    : broadcastMetrics?.status === 'offline'
                      ? 'is-offline'
                      : 'is-muted'
            "
            aria-label="Live Echo and Reverb broadcasting status"
        >
            <div class="dash-telemetry-head">
                <div class="dash-telemetry-brand">
                    <span
                        class="dash-telemetry-icon"
                        :class="
                            broadcastMetrics?.status === 'online'
                                ? 'is-online'
                                : broadcastMetrics?.status === 'offline'
                                  ? 'is-offline'
                                  : 'is-muted'
                        "
                        aria-hidden="true"
                    >
                        <WifiOff
                            v-if="broadcastMetrics?.status === 'offline'"
                            :size="16"
                            :stroke-width="2.1"
                            :absolute-stroke-width="true"
                        />
                        <Radio
                            v-else
                            :size="16"
                            :stroke-width="2.1"
                            :absolute-stroke-width="true"
                        />
                    </span>

                    <div class="dash-telemetry-title-wrap">
                        <div class="dash-telemetry-title-row">
                            <h3 class="dash-telemetry-title">
                                Live Echo &amp; Broadcasting
                            </h3>
                            <span
                                class="dash-telemetry-pill"
                                :class="
                                    broadcastMetrics?.status === 'online'
                                        ? 'is-online'
                                        : broadcastMetrics?.status === 'offline'
                                          ? 'is-offline'
                                          : 'is-muted'
                                "
                            >
                                <span
                                    class="dash-telemetry-pill__dot"
                                    aria-hidden="true"
                                ></span>
                                <span>
                                    {{
                                        isLoadingBroadcastMetrics &&
                                        !broadcastMetrics
                                            ? 'Checking...'
                                            : broadcastMetrics?.status ===
                                                'online'
                                              ? 'Reverb Online'
                                              : broadcastMetrics?.status ===
                                                  'offline'
                                                ? 'Reverb Offline'
                                                : 'Disabled'
                                    }}
                                </span>
                            </span>
                            <span
                                v-if="broadcastMetrics?.driver"
                                class="dash-telemetry-driver"
                            >
                                {{ broadcastMetrics.driver.toUpperCase() }}
                            </span>
                        </div>
                        <span class="dash-telemetry-sub">
                            Live WebSocket connections &amp; channels
                            <template v-if="broadcastMetrics?.checkedAt">
                                · Updated {{ broadcastMetrics.checkedAt }} IST
                            </template>
                        </span>
                    </div>
                </div>

                <Button
                    type="button"
                    label="Refresh"
                    severity="secondary"
                    outlined
                    size="small"
                    class="btn-auto dash-telemetry-refresh"
                    :loading="isLoadingBroadcastMetrics"
                    @click="fetchBroadcastMetrics"
                >
                    <template #icon>
                        <span class="dash-btn-icon" aria-hidden="true">
                            <RefreshCw
                                :size="13"
                                :stroke-width="2.2"
                                :absolute-stroke-width="true"
                            />
                        </span>
                    </template>
                </Button>
            </div>

            <div class="dash-telemetry-strip">
                <div class="dash-telemetry-metrics">
                    <div class="dash-telemetry-metric">
                        <span
                            class="dash-telemetry-metric__icon is-teal"
                            aria-hidden="true"
                        >
                            <Smartphone
                                :size="15"
                                :stroke-width="2"
                                :absolute-stroke-width="true"
                            />
                        </span>
                        <div class="dash-telemetry-metric__copy">
                            <span class="dash-telemetry-metric__label">
                                Echo Clients
                            </span>
                            <strong class="dash-telemetry-metric__val">
                                {{
                                    broadcastMetrics
                                        ? broadcastMetrics.connections.toLocaleString(
                                              'en-IN',
                                          )
                                        : '—'
                                }}
                            </strong>
                        </div>
                    </div>

                    <span class="dash-telemetry-sep" aria-hidden="true"></span>

                    <div class="dash-telemetry-metric">
                        <span
                            class="dash-telemetry-metric__icon is-sky"
                            aria-hidden="true"
                        >
                            <Radio
                                :size="15"
                                :stroke-width="2"
                                :absolute-stroke-width="true"
                            />
                        </span>
                        <div class="dash-telemetry-metric__copy">
                            <span class="dash-telemetry-metric__label">
                                Active Channels
                            </span>
                            <strong class="dash-telemetry-metric__val">
                                {{
                                    broadcastMetrics
                                        ? broadcastMetrics.activeChannels.toLocaleString(
                                              'en-IN',
                                          )
                                        : '—'
                                }}
                            </strong>
                        </div>
                    </div>

                    <span class="dash-telemetry-sep" aria-hidden="true"></span>

                    <div class="dash-telemetry-metric">
                        <span
                            class="dash-telemetry-metric__icon is-violet"
                            aria-hidden="true"
                        >
                            <Activity
                                :size="15"
                                :stroke-width="2"
                                :absolute-stroke-width="true"
                            />
                        </span>
                        <div class="dash-telemetry-metric__copy">
                            <span class="dash-telemetry-metric__label">
                                Subscriptions
                            </span>
                            <strong class="dash-telemetry-metric__val">
                                {{
                                    broadcastMetrics
                                        ? broadcastMetrics.totalSubscriptions.toLocaleString(
                                              'en-IN',
                                          )
                                        : '—'
                                }}
                            </strong>
                        </div>
                    </div>
                </div>

                <div class="dash-telemetry-channels">
                    <template
                        v-if="
                            broadcastMetrics?.status === 'online' &&
                            broadcastMetrics.channels.length > 0
                        "
                    >
                        <div
                            v-for="ch in broadcastMetrics.channels"
                            :key="ch.name"
                            class="dash-telemetry-ch-pill"
                            :title="ch.name"
                        >
                            <span
                                class="dash-telemetry-ch-pill__dot"
                                aria-hidden="true"
                            ></span>
                            <span class="dash-telemetry-ch-pill__name">
                                {{ ch.label }}
                            </span>
                            <strong class="dash-telemetry-ch-pill__count">
                                {{ ch.subscribers }}
                            </strong>
                        </div>
                    </template>

                    <span
                        v-else-if="broadcastMetrics?.status === 'online'"
                        class="dash-telemetry-empty"
                    >
                        Reverb running — no active channel listeners yet
                    </span>

                    <span
                        v-else-if="broadcastMetrics?.message"
                        class="dash-telemetry-empty is-warn"
                    >
                        {{ broadcastMetrics.message }}
                    </span>

                    <span v-else class="dash-telemetry-empty">
                        Checking live Reverb channels...
                    </span>
                </div>
            </div>
        </section>

        <!-- Row 1: 4 Executive KPI Cards with Embedded Micro-Visuals -->
        <section
            class="dash-kpi-grid"
            aria-label="Key clinic performance metrics"
        >
            <!-- KPI 1: Today's Appointments + Mini Completion Ring -->
            <Link :href="booking().url" class="dash-kpi-card dash-kpi-card--teal">
                <div class="dash-kpi-card__top">
                    <span class="dash-kpi-card__icon is-teal" aria-hidden="true">
                        <CalendarCheck2
                            :size="17"
                            :stroke-width="2"
                            :absolute-stroke-width="true"
                        />
                    </span>
                    <span class="dash-kpi-card__label">
                        {{
                            props.isReferenceToday
                                ? "Today's Appointments"
                                : 'Active Day Visits'
                        }}
                    </span>
                    <span class="dash-kpi-card__arrow" aria-hidden="true">
                        <ArrowUpRight
                            :size="15"
                            :stroke-width="2"
                            :absolute-stroke-width="true"
                        />
                    </span>
                </div>

                <div class="dash-kpi-card__body">
                    <div class="dash-kpi-card__num-col">
                        <strong class="dash-kpi-card__value">
                            {{ props.stats.todayAppointments.toLocaleString('en-IN') }}
                        </strong>
                        <span class="dash-kpi-card__sub-pill is-teal">
                            {{ props.stats.todayCompleted }} completed
                        </span>
                    </div>

                    <div class="dash-mini-ring" aria-hidden="true">
                        <svg viewBox="0 0 36 36" class="dash-mini-ring__svg">
                            <circle
                                cx="18"
                                cy="18"
                                r="14"
                                class="dash-mini-ring__track"
                            />
                            <circle
                                cx="18"
                                cy="18"
                                r="14"
                                class="dash-mini-ring__arc is-teal"
                                :stroke-dasharray="MINI_RING_C.toFixed(2)"
                                :stroke-dashoffset="
                                    miniRingOffset(completionPercent).toFixed(2)
                                "
                            />
                        </svg>
                        <span class="dash-mini-ring__val">
                            {{ completionPercent }}%
                        </span>
                    </div>
                </div>

                <div class="dash-kpi-card__foot">
                    <span class="dash-mini-chip">
                        <span class="dash-inline-icon" aria-hidden="true">
                            <Sun
                                :size="12"
                                :stroke-width="2.1"
                                :absolute-stroke-width="true"
                            />
                        </span>
                        {{ props.referenceSessionSplit.morning }} Morning
                    </span>
                    <span class="dash-mini-chip">
                        <span class="dash-inline-icon" aria-hidden="true">
                            <Moon
                                :size="12"
                                :stroke-width="2.1"
                                :absolute-stroke-width="true"
                            />
                        </span>
                        {{ props.referenceSessionSplit.evening }} Evening
                    </span>
                </div>
            </Link>

            <!-- KPI 2: Live Queue Load + Micro Stacked Stage Bar -->
            <Link :href="booking().url" class="dash-kpi-card dash-kpi-card--amber">
                <div class="dash-kpi-card__top">
                    <span class="dash-kpi-card__icon is-amber" aria-hidden="true">
                        <Clock
                            :size="17"
                            :stroke-width="2"
                            :absolute-stroke-width="true"
                        />
                    </span>
                    <span class="dash-kpi-card__label">Live Queue Load</span>
                    <span class="dash-kpi-card__arrow" aria-hidden="true">
                        <ArrowUpRight
                            :size="15"
                            :stroke-width="2"
                            :absolute-stroke-width="true"
                        />
                    </span>
                </div>

                <div class="dash-kpi-card__body">
                    <div class="dash-kpi-card__num-col">
                        <strong class="dash-kpi-card__value">
                            {{ String(props.stats.frontDeskLoad).padStart(2, '0') }}
                        </strong>
                        <span
                            class="dash-kpi-card__sub-pill"
                            :class="
                                props.stats.frontDeskLoad > 0
                                    ? 'is-amber'
                                    : 'is-emerald'
                            "
                        >
                            {{
                                props.stats.frontDeskLoad > 0
                                    ? 'Active desk'
                                    : 'Queue clear'
                            }}
                        </span>
                    </div>
                </div>

                <div class="dash-micro-stack" aria-hidden="true">
                    <div
                        class="dash-micro-stack__seg is-sky"
                        :style="{ width: `${queueMicroShares.waiting}%` }"
                    ></div>
                    <div
                        class="dash-micro-stack__seg is-amber"
                        :style="{ width: `${queueMicroShares.onHold}%` }"
                    ></div>
                    <div
                        class="dash-micro-stack__seg is-violet"
                        :style="{ width: `${queueMicroShares.pharmacy}%` }"
                    ></div>
                </div>

                <p class="dash-kpi-card__note">
                    {{ props.queueBreakdown.pending }} waiting ·
                    {{ props.queueBreakdown.onHold }} on hold ·
                    {{ props.queueBreakdown.pendingDispense }} pharmacy
                </p>
            </Link>

            <!-- KPI 3: Collected Revenue + Embedded 7-Day SVG Sparkline -->
            <Link
                :href="appointments().url"
                class="dash-kpi-card dash-kpi-card--emerald"
            >
                <div class="dash-kpi-card__top">
                    <span
                        class="dash-kpi-card__icon is-emerald"
                        aria-hidden="true"
                    >
                        <IndianRupee
                            :size="17"
                            :stroke-width="2"
                            :absolute-stroke-width="true"
                        />
                    </span>
                    <span class="dash-kpi-card__label">Collected Revenue</span>
                    <span class="dash-kpi-card__arrow" aria-hidden="true">
                        <ArrowUpRight
                            :size="15"
                            :stroke-width="2"
                            :absolute-stroke-width="true"
                        />
                    </span>
                </div>

                <div class="dash-kpi-card__body">
                    <div class="dash-kpi-card__num-col">
                        <strong class="dash-kpi-card__value">
                            {{ formatInr(props.stats.referenceDateRevenue) }}
                        </strong>
                        <span
                            class="dash-kpi-card__sub-pill"
                            :class="
                                props.stats.revenueGrowthPercent >= 0
                                    ? 'is-emerald'
                                    : 'is-rose'
                            "
                        >
                            <span class="dash-inline-icon" aria-hidden="true">
                                <TrendingUp
                                    v-if="props.stats.revenueGrowthPercent >= 0"
                                    :size="11"
                                    :stroke-width="2.3"
                                    :absolute-stroke-width="true"
                                />
                                <TrendingDown
                                    v-else
                                    :size="11"
                                    :stroke-width="2.3"
                                    :absolute-stroke-width="true"
                                />
                            </span>
                            {{
                                props.stats.revenueGrowthPercent >= 0 ? '+' : ''
                            }}{{ props.stats.revenueGrowthPercent }}% vs wk
                        </span>
                    </div>

                    <svg
                        v-if="kpiSparkline"
                        viewBox="0 0 112 28"
                        class="dash-kpi-spark"
                        aria-hidden="true"
                    >
                        <defs>
                            <linearGradient
                                id="kpiSparkGrad"
                                x1="0"
                                y1="0"
                                x2="0"
                                y2="1"
                            >
                                <stop
                                    offset="0%"
                                    stop-color="#10b981"
                                    stop-opacity="0.32"
                                />
                                <stop
                                    offset="100%"
                                    stop-color="#10b981"
                                    stop-opacity="0"
                                />
                            </linearGradient>
                        </defs>
                        <path
                            :d="kpiSparkline.area"
                            fill="url(#kpiSparkGrad)"
                        />
                        <path
                            :d="kpiSparkline.line"
                            fill="none"
                            stroke="#059669"
                            stroke-width="2"
                            stroke-linecap="round"
                        />
                        <circle
                            :cx="kpiSparkline.last.x"
                            :cy="kpiSparkline.last.y"
                            r="2.8"
                            fill="#059669"
                        />
                    </svg>
                    <div
                        v-else-if="isSevenDayLoading"
                        class="dash-kpi-spark-skeleton"
                        aria-hidden="true"
                    >
                        <span
                            v-for="bar in [42, 68, 52, 84, 62, 92, 74]"
                            :key="bar"
                            class="dash-kpi-spark-skeleton__bar"
                            :style="{ height: `${bar}%` }"
                        ></span>
                    </div>
                </div>

                <p
                    class="dash-kpi-card__note"
                    :class="{ 'is-warn': pendingBalanceTotal > 0 }"
                >
                    <template
                        v-if="
                            (props.stats.referenceDateMedicineBookingRevenue ??
                                0) > 0
                        "
                    >
                        Visits
                        {{
                            formatInr(
                                props.stats.referenceDateAppointmentRevenue ??
                                    0,
                            )
                        }}
                        · Medicine
                        {{
                            formatInr(
                                props.stats
                                    .referenceDateMedicineBookingRevenue ?? 0,
                            )
                        }}
                        <template v-if="pendingBalanceTotal > 0">
                            · {{ formatInr(pendingBalanceTotal) }} due
                        </template>
                    </template>
                    <template v-else-if="pendingBalanceTotal > 0">
                        {{ formatInr(pendingBalanceTotal) }} pending balance ({{
                            pendingBalanceCount
                        }}
                        {{ pendingBalanceCount === 1 ? 'bill' : 'bills' }})
                    </template>
                    <template v-else-if="props.analyticsSummary">
                        {{ formatInr(props.analyticsSummary.dailyRevenueAverage) }}
                        daily avg · Visits &amp; Medicine
                    </template>
                    <template v-else>
                        Today's Visits &amp; Medicine collections
                    </template>
                </p>
            </Link>

            <!-- KPI 4: Patient Retention + Mini Retention Ring -->
            <Link :href="patients().url" class="dash-kpi-card dash-kpi-card--sky">
                <div class="dash-kpi-card__top">
                    <span class="dash-kpi-card__icon is-sky" aria-hidden="true">
                        <Users
                            :size="17"
                            :stroke-width="2"
                            :absolute-stroke-width="true"
                        />
                    </span>
                    <span class="dash-kpi-card__label">Patient Retention</span>
                    <span class="dash-kpi-card__arrow" aria-hidden="true">
                        <ArrowUpRight
                            :size="15"
                            :stroke-width="2"
                            :absolute-stroke-width="true"
                        />
                    </span>
                </div>

                <div class="dash-kpi-card__body">
                    <div class="dash-kpi-card__num-col">
                        <strong class="dash-kpi-card__value">
                            {{ props.stats.retentionRate }}%
                        </strong>
                        <span class="dash-kpi-card__sub-pill is-sky">
                            30-day returning
                        </span>
                    </div>

                    <div class="dash-mini-ring" aria-hidden="true">
                        <svg viewBox="0 0 36 36" class="dash-mini-ring__svg">
                            <circle
                                cx="18"
                                cy="18"
                                r="14"
                                class="dash-mini-ring__track"
                            />
                            <circle
                                cx="18"
                                cy="18"
                                r="14"
                                class="dash-mini-ring__arc is-sky"
                                :stroke-dasharray="MINI_RING_C.toFixed(2)"
                                :stroke-dashoffset="
                                    miniRingOffset(
                                        retentionPercentClamped,
                                    ).toFixed(2)
                                "
                            />
                        </svg>
                        <span class="dash-mini-ring__val">
                            {{ props.stats.ratingScore.toFixed(1) }}
                        </span>
                    </div>
                </div>

                <p class="dash-kpi-card__note">
                    {{ (props.stats.totalPatients ?? 0).toLocaleString('en-IN') }}
                    registered patients · {{ props.stats.ratingScore.toFixed(1) }}★
                    care score
                </p>
            </Link>
        </section>

        <!-- Row 2: Unified Operations Command Dock -->
        <section
            class="page-card dash-pulse-dock"
            aria-label="Live clinic department queues"
        >
            <Link
                v-for="tile in pulseTiles"
                :key="tile.label"
                :href="tile.href"
                class="dash-pulse-item"
                :class="[
                    `is-${tile.tone}`,
                    { 'is-attention': tile.highlight },
                ]"
            >
                <span
                    class="dash-pulse-item__icon"
                    :class="`is-${tile.tone}`"
                    aria-hidden="true"
                >
                    <component
                        :is="tile.icon"
                        :size="17"
                        :stroke-width="1.95"
                        :absolute-stroke-width="true"
                    />
                </span>
                <div class="dash-pulse-item__copy">
                    <span class="dash-pulse-item__label">{{ tile.label }}</span>
                    <small class="dash-pulse-item__sub">{{ tile.sub }}</small>
                </div>
                <span
                    class="dash-pulse-item__count"
                    :class="{ 'is-highlighted': tile.highlight }"
                >
                    {{ tile.value }}
                </span>
            </Link>
        </section>

        <!-- Row 3: Custom Interactive SVG 7-Day Performance + Radial Queue Flow -->
        <section class="dash-primary-grid">
            <article class="page-card dash-panel dash-perf-panel">
                <div class="dash-panel__header">
                    <div>
                        <h3 class="dash-panel__title">
                            7-Day Clinic Performance
                        </h3>
                        <p class="dash-panel__subtitle">
                            Collected revenue (appointments + medicine orders)
                            and session volume
                        </p>
                    </div>

                    <div class="dash-segmented" role="tablist">
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="activeTab === 'revenue'"
                            class="dash-segmented__btn"
                            :class="{ 'is-active': activeTab === 'revenue' }"
                            @click="activeTab = 'revenue'"
                        >
                            <span class="dash-inline-icon" aria-hidden="true">
                                <IndianRupee
                                    :size="13"
                                    :stroke-width="2.1"
                                    :absolute-stroke-width="true"
                                />
                            </span>
                            <span>Revenue</span>
                        </button>
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="activeTab === 'appointments'"
                            class="dash-segmented__btn"
                            :class="{
                                'is-active': activeTab === 'appointments',
                            }"
                            @click="activeTab = 'appointments'"
                        >
                            <span class="dash-inline-icon" aria-hidden="true">
                                <CalendarCheck2
                                    :size="13"
                                    :stroke-width="2.1"
                                    :absolute-stroke-width="true"
                                />
                            </span>
                            <span>Appointments</span>
                        </button>
                    </div>
                </div>

                <!-- Inline 7-Day Metrics Strip -->
                <div
                    v-if="isSevenDayLoading"
                    class="dash-metric-strip"
                    aria-busy="true"
                    aria-label="Loading 7-day clinic performance metrics"
                >
                    <div
                        v-for="idx in 3"
                        :key="`metric-skel-${idx}`"
                        class="dash-metric-strip__item"
                    >
                        <span
                            class="dash-skel-box"
                            style="width: 4.8rem; height: 0.68rem"
                        ></span>
                        <span
                            class="dash-skel-box"
                            style="
                                width: 6.8rem;
                                height: 1.1rem;
                                margin-top: 0.25rem;
                            "
                        ></span>
                    </div>
                </div>
                <div v-else class="dash-metric-strip">
                    <div class="dash-metric-strip__item">
                        <span class="dash-metric-strip__label">
                            7-Day Total
                        </span>
                        <strong class="dash-metric-strip__value">
                            {{
                                activeTab === 'revenue'
                                    ? formatInr(
                                          props.analyticsSummary!
                                              .weeklyRevenueTotal,
                                      )
                                    : `${props.analyticsSummary!.weeklyAppointmentsTotal.toLocaleString('en-IN')} visits`
                            }}
                        </strong>
                    </div>
                    <div class="dash-metric-strip__item">
                        <span class="dash-metric-strip__label">
                            Daily Average
                        </span>
                        <strong class="dash-metric-strip__value">
                            {{
                                activeTab === 'revenue'
                                    ? formatInr(
                                          props.analyticsSummary!
                                              .dailyRevenueAverage,
                                      )
                                    : `${props.analyticsSummary!.dailyAppointmentsAverage} / day`
                            }}
                        </strong>
                    </div>
                    <div class="dash-metric-strip__item">
                        <span class="dash-metric-strip__label">Peak Day</span>
                        <strong class="dash-metric-strip__value">
                            {{
                                activeTab === 'revenue'
                                    ? `${formatInr(props.analyticsSummary!.peakRevenue)} · ${props.analyticsSummary!.peakRevenueDay}`
                                    : `${props.analyticsSummary!.peakAppointments} visits · ${props.analyticsSummary!.peakAppointmentsDay}`
                            }}
                        </strong>
                    </div>
                </div>

                <!-- Legend for Appointments View -->
                <div
                    v-if="
                        !isSevenDayLoading &&
                        activeTab === 'appointments' &&
                        (props.chartData?.length ?? 0) > 0
                    "
                    class="dash-svg-legend"
                >
                    <span class="dash-svg-legend__item">
                        <span class="dash-svg-legend__dot is-teal"></span>
                        Morning Session
                    </span>
                    <span class="dash-svg-legend__item">
                        <span class="dash-svg-legend__dot is-sky"></span>
                        Evening Session
                    </span>
                </div>

                <!-- Deferred Loading Skeleton for 7-Day Chart -->
                <div
                    v-if="isSevenDayLoading"
                    class="dash-chart-skeleton"
                    aria-busy="true"
                    aria-label="Loading 7-day trend chart"
                >
                    <div class="dash-chart-skeleton__grid" aria-hidden="true">
                        <span
                            v-for="row in 4"
                            :key="`skel-grid-${row}`"
                            class="dash-chart-skeleton__line"
                        ></span>
                    </div>
                    <div class="dash-chart-skeleton__bars" aria-hidden="true">
                        <div
                            v-for="(pct, idx) in [48, 72, 58, 88, 64, 94, 70]"
                            :key="`skel-bar-${idx}`"
                            class="dash-chart-skeleton__col"
                        >
                            <span
                                class="dash-skel-box dash-chart-skeleton__bar"
                                :style="{ height: `${pct}%` }"
                            ></span>
                            <span
                                class="dash-skel-box dash-chart-skeleton__tick"
                            ></span>
                        </div>
                    </div>
                </div>

                <!-- Interactive Vector SVG Chart -->
                <div
                    v-else-if="(props.chartData?.length ?? 0) > 0"
                    class="dash-svg-stage"
                    @mouseleave="hoveredChartIndex = null"
                >
                    <!-- Floating Glass Tooltip -->
                    <Transition name="dash-tip">
                        <div
                            v-if="activeHoveredPoint"
                            class="dash-svg-tooltip"
                            :style="tooltipStyle"
                            role="status"
                        >
                            <div class="dash-svg-tooltip__head">
                                <span>
                                    {{ activeHoveredPoint.shortDay }} ·
                                    {{ activeHoveredPoint.label }}
                                </span>
                                <span
                                    v-if="activeHoveredPoint.isPeak"
                                    class="dash-svg-tooltip__peak"
                                >
                                    Peak
                                </span>
                            </div>
                            <strong class="dash-svg-tooltip__primary">
                                {{
                                    activeTab === 'revenue'
                                        ? formatInr(activeHoveredPoint.revenue)
                                        : `${activeHoveredPoint.appointments} visits`
                                }}
                            </strong>
                            <div class="dash-svg-tooltip__meta">
                                <template v-if="activeTab === 'revenue'">
                                    <span>
                                        {{ activeHoveredPoint.appointments }}
                                        visits
                                    </span>
                                    <span>·</span>
                                    <span>
                                        {{ activeHoveredPoint.morning }}M /
                                        {{ activeHoveredPoint.evening }}E
                                    </span>
                                </template>
                                <template v-else>
                                    <span>
                                        Morning {{ activeHoveredPoint.morning }}
                                    </span>
                                    <span>·</span>
                                    <span>
                                        Evening {{ activeHoveredPoint.evening }}
                                    </span>
                                    <span>·</span>
                                    <span>
                                        {{ formatInr(activeHoveredPoint.revenue) }}
                                    </span>
                                </template>
                            </div>
                        </div>
                    </Transition>

                    <svg
                        :viewBox="`0 0 ${CHART_W} ${CHART_H}`"
                        class="dash-svg-chart"
                        role="img"
                        :aria-label="
                            activeTab === 'revenue'
                                ? '7-day revenue trend chart'
                                : '7-day appointments chart'
                        "
                    >
                        <defs>
                            <linearGradient
                                id="dashAreaGrad"
                                x1="0"
                                y1="0"
                                x2="0"
                                y2="1"
                            >
                                <stop
                                    offset="0%"
                                    stop-color="#0d9488"
                                    stop-opacity="0.26"
                                />
                                <stop
                                    offset="78%"
                                    stop-color="#0d9488"
                                    stop-opacity="0.04"
                                />
                                <stop
                                    offset="100%"
                                    stop-color="#0d9488"
                                    stop-opacity="0"
                                />
                            </linearGradient>
                            <linearGradient
                                id="dashMorningBar"
                                x1="0"
                                y1="0"
                                x2="0"
                                y2="1"
                            >
                                <stop offset="0%" stop-color="#14b8a6" />
                                <stop offset="100%" stop-color="#0f766e" />
                            </linearGradient>
                            <linearGradient
                                id="dashEveningBar"
                                x1="0"
                                y1="0"
                                x2="0"
                                y2="1"
                            >
                                <stop offset="0%" stop-color="#38bdf8" />
                                <stop offset="100%" stop-color="#0284c7" />
                            </linearGradient>
                        </defs>

                        <!-- Horizontal Gridlines & Y-Axis Ticks -->
                        <g
                            v-for="(tick, tIdx) in performanceChart.yTicks"
                            :key="tIdx"
                        >
                            <line
                                :x1="PAD_L"
                                :x2="CHART_W - PAD_R"
                                :y1="tick.y"
                                :y2="tick.y"
                                class="dash-svg-grid"
                                :class="{ 'is-base': tick.isBaseline }"
                            />
                            <text
                                :x="PAD_L - 10"
                                :y="tick.y + 4"
                                text-anchor="end"
                                class="dash-svg-axis-y"
                            >
                                {{ tick.label }}
                            </text>
                        </g>

                        <!-- Hover Column Soft Band -->
                        <rect
                            v-if="activeHoveredPoint"
                            :x="activeHoveredPoint.slotX + 4"
                            :y="PAD_T"
                            :width="Math.max(0, activeHoveredPoint.slotW - 8)"
                            :height="PLOT_H"
                            rx="10"
                            class="dash-svg-hover-band"
                        />

                        <!-- REVENUE MODE: Smooth Gradient Area + Monotone Curve -->
                        <g v-if="activeTab === 'revenue'">
                            <path
                                v-if="performanceChart.areaPath"
                                :d="performanceChart.areaPath"
                                fill="url(#dashAreaGrad)"
                            />
                            <path
                                v-if="performanceChart.linePath"
                                :d="performanceChart.linePath"
                                fill="none"
                                stroke="#0d9488"
                                stroke-width="2.75"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                            />

                            <!-- Vertical Guide Hairline on Hover -->
                            <line
                                v-if="activeHoveredPoint"
                                :x1="activeHoveredPoint.x"
                                :x2="activeHoveredPoint.x"
                                :y1="activeHoveredPoint.y"
                                :y2="performanceChart.baselineY"
                                class="dash-svg-crosshair"
                            />

                            <!-- Nodes -->
                            <g
                                v-for="pt in performanceChart.points"
                                :key="pt.idx"
                            >
                                <!-- Subtle Halo on Peak or Hovered -->
                                <circle
                                    v-if="
                                        hoveredChartIndex === pt.idx ||
                                        (hoveredChartIndex === null &&
                                            pt.isPeak)
                                    "
                                    :cx="pt.x"
                                    :cy="pt.y"
                                    r="9"
                                    class="dash-svg-halo"
                                />
                                <circle
                                    :cx="pt.x"
                                    :cy="pt.y"
                                    :r="hoveredChartIndex === pt.idx ? 5.2 : 3.6"
                                    class="dash-svg-dot"
                                    :class="{
                                        'is-active':
                                            hoveredChartIndex === pt.idx,
                                        'is-peak': pt.isPeak,
                                    }"
                                />
                            </g>
                        </g>

                        <!-- APPOINTMENTS MODE: Modern Paired Gradient Bars -->
                        <g v-else>
                            <g
                                v-for="pt in performanceChart.points"
                                :key="pt.idx"
                                :class="{
                                    'is-dimmed':
                                        hoveredChartIndex !== null &&
                                        hoveredChartIndex !== pt.idx,
                                }"
                                class="dash-svg-bar-group"
                            >
                                <rect
                                    v-if="pt.morningH > 0"
                                    :x="pt.morningX"
                                    :y="pt.morningY"
                                    :width="pt.barW"
                                    :height="pt.morningH"
                                    rx="5"
                                    fill="url(#dashMorningBar)"
                                />
                                <rect
                                    v-if="pt.eveningH > 0"
                                    :x="pt.eveningX"
                                    :y="pt.eveningY"
                                    :width="pt.barW"
                                    :height="pt.eveningH"
                                    rx="5"
                                    fill="url(#dashEveningBar)"
                                />
                                <text
                                    v-if="hoveredChartIndex === pt.idx"
                                    :x="pt.cx"
                                    :y="
                                        Math.min(pt.morningY, pt.eveningY) - 7
                                    "
                                    text-anchor="middle"
                                    class="dash-svg-bar-val"
                                >
                                    {{ pt.appointments }}
                                </text>
                            </g>
                        </g>

                        <!-- X-Axis Labels + Full-Height Interactive Hit Columns -->
                        <g
                            v-for="pt in performanceChart.points"
                            :key="`hit-${pt.idx}`"
                        >
                            <text
                                :x="pt.cx"
                                :y="CHART_H - 20"
                                text-anchor="middle"
                                class="dash-svg-axis-day"
                                :class="{
                                    'is-active': hoveredChartIndex === pt.idx,
                                }"
                            >
                                {{ pt.shortDay }}
                            </text>
                            <text
                                :x="pt.cx"
                                :y="CHART_H - 5"
                                text-anchor="middle"
                                class="dash-svg-axis-x"
                                :class="{
                                    'is-active': hoveredChartIndex === pt.idx,
                                }"
                            >
                                {{ pt.label }}
                            </text>
                            <rect
                                :x="pt.slotX"
                                :y="0"
                                :width="pt.slotW"
                                :height="CHART_H"
                                fill="transparent"
                                class="dash-svg-hit"
                                @mouseenter="hoveredChartIndex = pt.idx"
                                @focus="hoveredChartIndex = pt.idx"
                                @click="
                                    hoveredChartIndex =
                                        hoveredChartIndex === pt.idx
                                            ? null
                                            : pt.idx
                                "
                            />
                        </g>
                    </svg>
                </div>

                <div v-else class="dash-empty-state">
                    <span class="dash-empty-state__icon" aria-hidden="true">
                        <TrendingUp
                            :size="18"
                            :stroke-width="1.8"
                            :absolute-stroke-width="true"
                        />
                    </span>
                    <span>No 7-day trend data available yet.</span>
                </div>
            </article>

            <!-- Right Panel: Custom Interactive Multi-Arc SVG Ring -->
            <article class="page-card dash-panel dash-queue-panel">
                <div class="dash-panel__header">
                    <div>
                        <h3 class="dash-panel__title">Today's Queue Flow</h3>
                        <p class="dash-panel__subtitle">
                            Live pipeline · {{ props.referenceDateLabel }}
                        </p>
                    </div>
                    <span class="dash-live-chip">
                        <span class="dash-live-chip__dot"></span>
                        Live
                    </span>
                </div>

                <div
                    class="dash-radial-stage"
                    @mouseleave="hoveredQueueKey = null"
                >
                    <svg
                        viewBox="0 0 168 168"
                        class="dash-radial-svg"
                        role="img"
                        aria-label="Today's queue status ring"
                    >
                        <!-- Ambient Base Track -->
                        <circle
                            cx="84"
                            cy="84"
                            :r="RING_R"
                            class="dash-radial-track"
                        />
                        <!-- Multi-Stage Rounded Arcs -->
                        <circle
                            v-for="arc in queueArcs"
                            :key="arc.key"
                            cx="84"
                            cy="84"
                            :r="RING_R"
                            fill="none"
                            :stroke="arc.color"
                            :stroke-width="
                                hoveredQueueKey === arc.key ? 16 : 13
                            "
                            stroke-linecap="round"
                            :stroke-dasharray="arc.dashArray"
                            :stroke-dashoffset="arc.dashOffset"
                            class="dash-radial-arc"
                            :class="{
                                'is-dimmed':
                                    hoveredQueueKey !== null &&
                                    hoveredQueueKey !== arc.key,
                            }"
                            @mouseenter="hoveredQueueKey = arc.key"
                        />
                    </svg>

                    <div class="dash-radial-center">
                        <strong :style="{ color: ringCenterReadout.color }">
                            {{ ringCenterReadout.primary }}
                        </strong>
                        <span>{{ ringCenterReadout.secondary }}</span>
                    </div>
                </div>

                <div class="dash-stage-list">
                    <Link
                        v-for="stage in queueStages"
                        :key="stage.key"
                        :href="stage.href"
                        class="dash-stage-row"
                        :class="{ 'is-hovered': hoveredQueueKey === stage.key }"
                        @mouseenter="hoveredQueueKey = stage.key"
                        @mouseleave="hoveredQueueKey = null"
                    >
                        <div class="dash-stage-row__left">
                            <span
                                class="dash-stage-row__dot"
                                :style="{ background: stage.color }"
                            ></span>
                            <span class="dash-stage-row__label">
                                {{ stage.label }}
                            </span>
                        </div>
                        <div class="dash-stage-row__right">
                            <strong>{{ stage.value }}</strong>
                            <span>
                                {{
                                    totalQueueUnits > 0
                                        ? `${Math.round((stage.value / totalQueueUnits) * 100)}%`
                                        : '0%'
                                }}
                            </span>
                        </div>
                    </Link>
                </div>
            </article>
        </section>

        <!-- Row 4: 3 Operational Insight Cards -->
        <section class="dash-secondary-grid">
            <!-- Card 1: Clean 30-Day Visit Distribution -->
            <article class="page-card dash-panel">
                <div class="dash-panel__header">
                    <div>
                        <h3 class="dash-panel__title">Visit Distribution</h3>
                        <p class="dash-panel__subtitle">
                            Last 30 days · Sessions &amp; patient types
                        </p>
                    </div>
                    <span
                        v-if="isVisitDistributionLoading"
                        class="dash-skel-box"
                        style="
                            width: 4.5rem;
                            height: 1.55rem;
                            border-radius: 999px;
                        "
                        aria-hidden="true"
                    ></span>
                    <span v-else class="dash-subtle-pill">
                        {{ totalSessionVisits.toLocaleString('en-IN') }} visits
                    </span>
                </div>

                <div
                    v-if="isVisitDistributionLoading"
                    class="dash-split-stack"
                    aria-busy="true"
                    aria-label="Loading 30-day visit distribution"
                >
                    <div
                        v-for="idx in 2"
                        :key="`split-skel-${idx}`"
                        class="dash-split-card"
                    >
                        <div class="dash-split-card__head">
                            <span
                                class="dash-skel-box"
                                style="width: 6.4rem; height: 0.78rem"
                            ></span>
                            <span
                                class="dash-skel-box"
                                style="width: 3.6rem; height: 0.72rem"
                            ></span>
                        </div>
                        <span
                            class="dash-skel-box"
                            style="
                                width: 100%;
                                height: 0.62rem;
                                border-radius: 999px;
                            "
                        ></span>
                        <div class="dash-split-legend">
                            <span
                                class="dash-skel-box"
                                style="width: 7.2rem; height: 0.9rem"
                            ></span>
                            <span
                                class="dash-skel-box"
                                style="width: 7.2rem; height: 0.9rem"
                            ></span>
                        </div>
                    </div>
                </div>
                <div v-else class="dash-split-stack">
                    <!-- Morning vs Evening -->
                    <div class="dash-split-card">
                        <div class="dash-split-card__head">
                            <span class="dash-split-card__title">
                                Session Split
                            </span>
                            <span class="dash-split-card__meta">
                                {{ totalSessionVisits }} total
                            </span>
                        </div>

                        <div class="dash-dual-bar" aria-hidden="true">
                            <div
                                class="dash-dual-bar__seg is-teal"
                                :style="{ width: `${morningPercent}%` }"
                            ></div>
                            <div
                                class="dash-dual-bar__seg is-sky"
                                :style="{ width: `${eveningPercent}%` }"
                            ></div>
                        </div>

                        <div class="dash-split-legend">
                            <div class="dash-split-legend__item">
                                <span
                                    class="dash-split-legend__icon is-teal"
                                    aria-hidden="true"
                                >
                                    <Sun
                                        :size="12"
                                        :stroke-width="2.1"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                                <span class="dash-split-legend__name">
                                    Morning
                                </span>
                                <strong>
                                    {{ props.sessionSplit?.morning ?? 0 }}
                                    <em>({{ morningPercent }}%)</em>
                                </strong>
                            </div>
                            <div class="dash-split-legend__item">
                                <span
                                    class="dash-split-legend__icon is-sky"
                                    aria-hidden="true"
                                >
                                    <Moon
                                        :size="12"
                                        :stroke-width="2.1"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                                <span class="dash-split-legend__name">
                                    Evening
                                </span>
                                <strong>
                                    {{ props.sessionSplit?.evening ?? 0 }}
                                    <em>({{ eveningPercent }}%)</em>
                                </strong>
                            </div>
                        </div>
                    </div>

                    <!-- New Visits vs Follow-Up -->
                    <div class="dash-split-card">
                        <div class="dash-split-card__head">
                            <span class="dash-split-card__title">
                                Patient Visit Type
                            </span>
                            <span class="dash-split-card__meta">
                                {{ totalTypeVisits }} classified
                            </span>
                        </div>

                        <div class="dash-dual-bar" aria-hidden="true">
                            <div
                                class="dash-dual-bar__seg is-emerald"
                                :style="{ width: `${newVisitPercent}%` }"
                            ></div>
                            <div
                                class="dash-dual-bar__seg is-violet"
                                :style="{ width: `${followUpPercent}%` }"
                            ></div>
                        </div>

                        <div class="dash-split-legend">
                            <div class="dash-split-legend__item">
                                <span
                                    class="dash-split-legend__icon is-emerald"
                                    aria-hidden="true"
                                >
                                    <UserPlus
                                        :size="12"
                                        :stroke-width="2.1"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                                <span class="dash-split-legend__name">
                                    New
                                </span>
                                <strong>
                                    {{ props.visitTypeSplit?.newVisits ?? 0 }}
                                    <em>({{ newVisitPercent }}%)</em>
                                </strong>
                            </div>
                            <div class="dash-split-legend__item">
                                <span
                                    class="dash-split-legend__icon is-violet"
                                    aria-hidden="true"
                                >
                                    <Repeat
                                        :size="12"
                                        :stroke-width="2.1"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                                <span class="dash-split-legend__name">
                                    Follow-Up
                                </span>
                                <strong>
                                    {{
                                        props.visitTypeSplit?.followUpVisits ??
                                        0
                                    }}
                                    <em>({{ followUpPercent }}%)</em>
                                </strong>
                            </div>
                        </div>
                    </div>
                </div>
            </article>

            <!-- Card 2: Payment Collections Breakdown -->
            <article class="page-card dash-panel">
                <div class="dash-panel__header">
                    <div>
                        <h3 class="dash-panel__title">Payment Collections</h3>
                        <p class="dash-panel__subtitle">
                            Last 30 days · Payments &amp; open balances
                        </p>
                    </div>
                    <span
                        v-if="isPaymentBreakdownLoading"
                        class="dash-skel-box"
                        style="
                            width: 4.8rem;
                            height: 1.35rem;
                            border-radius: 8px;
                        "
                        aria-hidden="true"
                    ></span>
                    <strong
                        v-else-if="totalPaymentVolume > 0"
                        class="dash-panel__total"
                    >
                        {{ formatInr(totalPaymentVolume) }}
                    </strong>
                </div>

                <div
                    v-if="isPaymentBreakdownLoading"
                    class="dash-payment-list"
                    aria-busy="true"
                    aria-label="Loading 30-day payment collections"
                >
                    <div
                        v-for="(barW, idx) in [78, 52, 34]"
                        :key="`pay-skel-${idx}`"
                        class="dash-payment-row"
                    >
                        <div class="dash-payment-row__head">
                            <div class="dash-payment-row__left">
                                <span
                                    class="dash-skel-box"
                                    style="
                                        width: 1.65rem;
                                        height: 1.65rem;
                                        border-radius: 7px;
                                    "
                                ></span>
                                <span
                                    class="dash-skel-box"
                                    style="width: 5.2rem; height: 0.8rem"
                                ></span>
                            </div>
                            <span
                                class="dash-skel-box"
                                style="width: 4.2rem; height: 0.85rem"
                            ></span>
                        </div>
                        <div class="dash-payment-bar" aria-hidden="true">
                            <span
                                class="dash-skel-box"
                                :style="{
                                    width: `${barW}%`,
                                    height: '100%',
                                    borderRadius: '999px',
                                }"
                            ></span>
                        </div>
                    </div>
                </div>
                <div
                    v-else-if="enrichedPayments.length > 0"
                    class="dash-payment-list"
                >
                    <div
                        v-for="row in enrichedPayments"
                        :key="row.method"
                        class="dash-payment-row"
                        :class="{ 'is-balance': row.isBalance }"
                    >
                        <div class="dash-payment-row__head">
                            <div class="dash-payment-row__left">
                                <span
                                    class="dash-payment-row__icon"
                                    :style="{
                                        background: `color-mix(in srgb, ${row.color} 13%, transparent)`,
                                        color: row.color,
                                    }"
                                    aria-hidden="true"
                                >
                                    <component
                                        :is="row.icon"
                                        :size="14"
                                        :stroke-width="2"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                                <span class="dash-payment-row__name">
                                    {{ row.method }}
                                </span>
                                <span class="dash-payment-row__count">
                                    {{ row.count }}
                                    {{ row.count === 1 ? 'bill' : 'bills' }}
                                </span>
                            </div>
                            <div class="dash-payment-row__right">
                                <strong>{{ formatInr(row.amount) }}</strong>
                                <span>{{ row.percent }}%</span>
                            </div>
                        </div>
                        <div class="dash-payment-bar" aria-hidden="true">
                            <div
                                class="dash-payment-bar__fill"
                                :style="{
                                    width: `${Math.max(row.percent, row.amount > 0 ? 4 : 0)}%`,
                                    background: row.color,
                                }"
                            ></div>
                        </div>
                    </div>
                </div>
                <div v-else class="dash-empty-state">
                    <span class="dash-empty-state__icon" aria-hidden="true">
                        <Wallet
                            :size="18"
                            :stroke-width="1.8"
                            :absolute-stroke-width="true"
                        />
                    </span>
                    <span>No payment records in the last 30 days.</span>
                </div>
            </article>

            <!-- Card 3: Low Stock Pharmacy Alerts -->
            <article class="page-card dash-panel">
                <div class="dash-panel__header">
                    <div>
                        <h3 class="dash-panel__title">Low Stock Alerts</h3>
                        <p class="dash-panel__subtitle">
                            Medicines with 20 or fewer units left
                        </p>
                    </div>
                    <Link :href="medicines().url" class="dash-panel__link">
                        Manage Stock
                        <ArrowUpRight
                            :size="14"
                            :stroke-width="2.1"
                            :absolute-stroke-width="true"
                        />
                    </Link>
                </div>

                <div
                    v-if="props.lowStockMedicines.length > 0"
                    class="dash-stock-list"
                >
                    <Link
                        v-for="item in props.lowStockMedicines"
                        :key="item.id"
                        :href="medicines().url"
                        class="dash-stock-row"
                        :class="{ 'is-critical': item.quantity <= 5 }"
                    >
                        <span
                            class="dash-stock-row__icon"
                            :class="
                                item.quantity <= 5 ? 'is-critical' : 'is-warn'
                            "
                            aria-hidden="true"
                        >
                            <Pill
                                :size="15"
                                :stroke-width="2"
                                :absolute-stroke-width="true"
                            />
                        </span>
                        <div class="dash-stock-row__info">
                            <strong>{{ item.name }}</strong>
                            <span>
                                {{
                                    [item.category, item.size]
                                        .filter(Boolean)
                                        .join(' · ') || 'Standard'
                                }}
                            </span>
                            <div class="dash-stock-bar" aria-hidden="true">
                                <div
                                    class="dash-stock-bar__fill"
                                    :class="
                                        item.quantity <= 5
                                            ? 'is-critical'
                                            : 'is-warn'
                                    "
                                    :style="{
                                        width: `${Math.min(100, Math.max(4, Math.round((Math.max(0, item.quantity) / 20) * 100)))}%`,
                                    }"
                                ></div>
                            </div>
                        </div>
                        <Tag
                            :severity="item.quantity <= 5 ? 'danger' : 'warn'"
                            :value="
                                item.quantity <= 0
                                    ? 'Out'
                                    : `${item.quantity} left`
                            "
                            rounded
                        />
                    </Link>
                </div>
                <div v-else class="dash-empty-state is-healthy">
                    <span
                        class="dash-empty-state__icon is-healthy"
                        aria-hidden="true"
                    >
                        <CheckCircle2
                            :size="18"
                            :stroke-width="2"
                            :absolute-stroke-width="true"
                        />
                    </span>
                    <span>All medicine stock levels are healthy.</span>
                </div>
            </article>
        </section>

        <!-- Row 5: Interactive Queue Snapshot Table -->
        <section class="page-card admin-table-card dash-snapshot-panel">
            <div class="dash-snapshot-header">
                <div>
                    <h3 class="dash-panel__title">
                        Queue Snapshot · {{ props.referenceDateLabel }}
                    </h3>
                    <p class="dash-panel__subtitle">
                        Latest scheduled patients for the active clinic day
                    </p>
                </div>

                <div class="dash-snapshot-controls">
                    <div
                        v-if="props.recentAppointments.length > 0"
                        class="dash-segmented dash-segmented--sm"
                        role="tablist"
                    >
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="queueSessionFilter === 'all'"
                            class="dash-segmented__btn"
                            :class="{
                                'is-active': queueSessionFilter === 'all',
                            }"
                            @click="queueSessionFilter = 'all'"
                        >
                            All ({{ snapshotSessionCounts.all }})
                        </button>
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="queueSessionFilter === 'morning'"
                            class="dash-segmented__btn"
                            :class="{
                                'is-active': queueSessionFilter === 'morning',
                            }"
                            @click="queueSessionFilter = 'morning'"
                        >
                            Morning ({{ snapshotSessionCounts.morning }})
                        </button>
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="queueSessionFilter === 'evening'"
                            class="dash-segmented__btn"
                            :class="{
                                'is-active': queueSessionFilter === 'evening',
                            }"
                            @click="queueSessionFilter = 'evening'"
                        >
                            Evening ({{ snapshotSessionCounts.evening }})
                        </button>
                    </div>

                    <Link :href="appointments().url" class="dash-panel__link">
                        View All Appointments
                        <ArrowUpRight
                            :size="14"
                            :stroke-width="2.1"
                            :absolute-stroke-width="true"
                        />
                    </Link>
                </div>
            </div>

            <div
                v-if="filteredRecentAppointments.length > 0"
                class="dash-table-wrap"
            >
                <table class="dash-apt-table">
                    <thead>
                        <tr>
                            <th>Token</th>
                            <th>Patient</th>
                            <th>Session</th>
                            <th>Visit Type</th>
                            <th>Fee</th>
                            <th>Status</th>
                            <th style="width: 2.5rem"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="apt in filteredRecentAppointments"
                            :key="apt.id"
                            class="dash-apt-table__row"
                            @click="router.visit(booking().url)"
                        >
                            <td>
                                <span class="admin-token-chip">
                                    #{{ apt.token ?? '-' }}
                                </span>
                            </td>
                            <td>
                                <div class="dash-patient-cell">
                                    <span
                                        class="dash-patient-avatar"
                                        aria-hidden="true"
                                    >
                                        {{ getInitials(apt.patientName) }}
                                    </span>
                                    <strong class="dash-patient-name">
                                        {{ apt.patientName }}
                                    </strong>
                                </div>
                            </td>
                            <td>
                                <span
                                    class="admin-session-badge"
                                    :class="`admin-session-badge--${apt.session.toLowerCase()}`"
                                >
                                    <span
                                        class="dash-inline-icon"
                                        aria-hidden="true"
                                    >
                                        <Sun
                                            v-if="
                                                apt.session.toLowerCase() ===
                                                'morning'
                                            "
                                            :size="13"
                                            :stroke-width="2"
                                            :absolute-stroke-width="true"
                                        />
                                        <Moon
                                            v-else
                                            :size="13"
                                            :stroke-width="2"
                                            :absolute-stroke-width="true"
                                        />
                                    </span>
                                    {{ apt.session }}
                                </span>
                            </td>
                            <td>
                                <span
                                    class="admin-type-badge"
                                    :class="`admin-type-badge--${apt.type.toLowerCase().replace(' ', '-')}`"
                                >
                                    {{ apt.type }}
                                </span>
                            </td>
                            <td>
                                <strong class="dash-fee-cell">
                                    {{
                                        apt.amount ? formatInr(apt.amount) : '—'
                                    }}
                                </strong>
                            </td>
                            <td>
                                <Tag
                                    :severity="
                                        apt.status === 'Complete'
                                            ? 'success'
                                            : apt.status === 'On Hold'
                                              ? 'warn'
                                              : 'info'
                                    "
                                    :value="apt.status"
                                    rounded
                                />
                            </td>
                            <td>
                                <span
                                    class="dash-row-chevron"
                                    aria-hidden="true"
                                >
                                    <ChevronRight
                                        :size="16"
                                        :stroke-width="2"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else class="dash-empty-state dash-empty-state--padded">
                <span class="dash-empty-state__icon" aria-hidden="true">
                    <CalendarCheck2
                        :size="18"
                        :stroke-width="1.8"
                        :absolute-stroke-width="true"
                    />
                </span>
                <span>
                    {{
                        props.recentAppointments.length === 0
                            ? 'No appointments recorded for this date yet.'
                            : 'No appointments in this session.'
                    }}
                </span>
            </div>
        </section>
    </div>
</template>

<style scoped>
.admin-dashboard-page {
    display: grid;
    gap: 1.15rem;
}

/* Header Action Cluster */
.dash-header-actions {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.dash-date-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    padding: 0.34rem 0.72rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    color: var(--text-color);
    font-size: 0.78rem;
    font-weight: 700;
    white-space: nowrap;
}

.dash-date-pill__dot {
    width: 0.45rem;
    height: 0.45rem;
    border-radius: 999px;
    background: var(--text-secondary-color);
    flex-shrink: 0;
}

.dash-date-pill.is-live {
    border-color: color-mix(in srgb, #10b981 35%, var(--surface-border));
    background: color-mix(in srgb, #10b981 10%, var(--surface-card));
    color: #059669;
}

.dash-date-pill.is-live .dash-date-pill__dot {
    background: #10b981;
    box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.22);
}

.dash-btn-icon,
.dash-inline-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.dash-btn-icon {
    margin-right: 0.35rem;
}

/* Row 1: 4 Executive KPI Cards */
.dash-kpi-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 0.95rem;
}

.dash-kpi-card {
    position: relative;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 0.72rem;
    padding: 1.12rem 1.22rem;
    border-radius: var(--content-border-radius, 12px);
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    text-decoration: none;
    color: inherit;
    overflow: hidden;
    transition:
        transform 0.18s ease,
        border-color 0.18s ease,
        box-shadow 0.18s ease;
}

.dash-kpi-card::before {
    content: '';
    position: absolute;
    inset: 0 0 auto 0;
    height: 3px;
    opacity: 0;
    transition: opacity 0.18s ease;
}

.dash-kpi-card--teal::before {
    background: linear-gradient(90deg, #0f766e, #14b8a6);
}

.dash-kpi-card--amber::before {
    background: linear-gradient(90deg, #d97706, #fbbf24);
}

.dash-kpi-card--emerald::before {
    background: linear-gradient(90deg, #059669, #34d399);
}

.dash-kpi-card--sky::before {
    background: linear-gradient(90deg, #0284c7, #38bdf8);
}

.dash-kpi-card:hover {
    transform: translateY(-2px);
    border-color: color-mix(
        in srgb,
        var(--primary-color) 42%,
        var(--surface-border)
    );
    box-shadow: 0 12px 24px -14px rgba(15, 23, 42, 0.2);
}

.dash-kpi-card:hover::before {
    opacity: 1;
}

.dash-kpi-card__top {
    display: flex;
    align-items: center;
    gap: 0.58rem;
}

.dash-kpi-card__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 2.05rem;
    width: 2.05rem;
    height: 2.05rem;
    border-radius: 10px;
}

.dash-kpi-card__icon.is-teal {
    background: color-mix(in srgb, #0d9488 13%, transparent);
    color: #0d9488;
}

.dash-kpi-card__icon.is-amber {
    background: color-mix(in srgb, #d97706 13%, transparent);
    color: #d97706;
}

.dash-kpi-card__icon.is-emerald {
    background: color-mix(in srgb, #059669 13%, transparent);
    color: #059669;
}

.dash-kpi-card__icon.is-sky {
    background: color-mix(in srgb, #0284c7 13%, transparent);
    color: #0284c7;
}

.dash-kpi-card__label {
    flex: 1 1 auto;
    min-width: 0;
    font-size: 0.81rem;
    font-weight: 700;
    color: var(--text-secondary-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.dash-kpi-card__arrow {
    display: inline-flex;
    align-items: center;
    color: var(--text-secondary-color);
    opacity: 0.45;
    transition:
        opacity 0.16s ease,
        transform 0.16s ease,
        color 0.16s ease;
}

.dash-kpi-card:hover .dash-kpi-card__arrow {
    opacity: 1;
    color: var(--primary-color);
    transform: translate(1px, -1px);
}

.dash-kpi-card__body {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}

.dash-kpi-card__num-col {
    display: flex;
    flex-direction: column;
    gap: 0.32rem;
    min-width: 0;
}

.dash-kpi-card__value {
    font-size: 1.85rem;
    font-weight: 800;
    letter-spacing: -0.03em;
    line-height: 1.05;
    color: var(--text-color);
    font-variant-numeric: tabular-nums;
}

.dash-kpi-card__sub-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.22rem;
    align-self: flex-start;
    padding: 0.14rem 0.5rem;
    border-radius: 999px;
    font-size: 0.7rem;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}

.dash-kpi-card__sub-pill.is-teal {
    background: color-mix(in srgb, #0d9488 12%, transparent);
    color: #0f766e;
}

.dash-kpi-card__sub-pill.is-emerald {
    background: color-mix(in srgb, #059669 12%, transparent);
    color: #047857;
}

.dash-kpi-card__sub-pill.is-amber {
    background: color-mix(in srgb, #d97706 13%, transparent);
    color: #b45309;
}

.dash-kpi-card__sub-pill.is-sky {
    background: color-mix(in srgb, #0284c7 12%, transparent);
    color: #0369a1;
}

.dash-kpi-card__sub-pill.is-rose {
    background: color-mix(in srgb, #e11d48 12%, transparent);
    color: #be123c;
}

/* Mini KPI Radial Ring */
.dash-mini-ring {
    position: relative;
    width: 3rem;
    height: 3rem;
    flex-shrink: 0;
}

.dash-mini-ring__svg {
    width: 100%;
    height: 100%;
    transform: rotate(-90deg);
}

.dash-mini-ring__track {
    fill: none;
    stroke: color-mix(in srgb, var(--surface-border) 80%, transparent);
    stroke-width: 3.4;
}

.dash-mini-ring__arc {
    fill: none;
    stroke-width: 3.4;
    stroke-linecap: round;
    transition: stroke-dashoffset 0.35s ease;
}

.dash-mini-ring__arc.is-teal {
    stroke: #0d9488;
}

.dash-mini-ring__arc.is-sky {
    stroke: #0284c7;
}

.dash-mini-ring__val {
    position: absolute;
    inset: 0;
    display: grid;
    place-items: center;
    font-size: 0.68rem;
    font-weight: 800;
    color: var(--text-color);
    font-variant-numeric: tabular-nums;
}

/* Mini KPI Sparkline */
.dash-kpi-spark {
    width: 6.2rem;
    height: 2rem;
    flex-shrink: 0;
    overflow: visible;
}

/* Mini Session Chips & Queue Micro Bar */
.dash-kpi-card__foot {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
}

.dash-mini-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.28rem;
    padding: 0.16rem 0.48rem;
    border-radius: 6px;
    background: var(--surface-ground);
    border: 1px solid var(--surface-border);
    font-size: 0.72rem;
    font-weight: 700;
    color: var(--text-secondary-color);
    font-variant-numeric: tabular-nums;
}

.dash-micro-stack {
    display: flex;
    width: 100%;
    height: 5px;
    border-radius: 999px;
    overflow: hidden;
    gap: 2px;
    background: color-mix(in srgb, var(--surface-border) 75%, transparent);
}

.dash-micro-stack__seg {
    height: 100%;
    transition: width 0.3s ease;
}

.dash-micro-stack__seg.is-sky {
    background: #0284c7;
}

.dash-micro-stack__seg.is-amber {
    background: #f59e0b;
}

.dash-micro-stack__seg.is-violet {
    background: #7c3aed;
}

.dash-kpi-card__note {
    margin: 0;
    font-size: 0.76rem;
    line-height: 1.38;
    color: var(--text-secondary-color);
    font-variant-numeric: tabular-nums;
}

.dash-kpi-card__note.is-warn {
    color: #b45309;
    font-weight: 600;
}

/* Row 2: Unified Operations Command Dock */
.dash-pulse-dock {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    padding: 0;
    overflow: hidden;
    border-radius: var(--content-border-radius, 12px);
}

.dash-pulse-item {
    display: flex;
    align-items: center;
    gap: 0.72rem;
    padding: 0.9rem 1.05rem;
    text-decoration: none;
    color: inherit;
    border-right: 1px solid var(--surface-border);
    transition: background-color 0.16s ease;
}

.dash-pulse-item:last-child {
    border-right: none;
}

.dash-pulse-item:hover {
    background: color-mix(
        in srgb,
        var(--surface-hover) 68%,
        var(--surface-card)
    );
}

.dash-pulse-item__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 2.1rem;
    width: 2.1rem;
    height: 2.1rem;
    border-radius: 9px;
}

.dash-pulse-item__icon.is-amber {
    background: color-mix(in srgb, #d97706 13%, transparent);
    color: #d97706;
}

.dash-pulse-item__icon.is-violet {
    background: color-mix(in srgb, #7c3aed 13%, transparent);
    color: #7c3aed;
}

.dash-pulse-item__icon.is-sky {
    background: color-mix(in srgb, #0284c7 13%, transparent);
    color: #0284c7;
}

.dash-pulse-item__icon.is-teal {
    background: color-mix(in srgb, #0d9488 13%, transparent);
    color: #0d9488;
}

.dash-pulse-item__icon.is-rose {
    background: color-mix(in srgb, #e11d48 13%, transparent);
    color: #e11d48;
}

.dash-pulse-item__copy {
    flex: 1 1 auto;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 0.08rem;
}

.dash-pulse-item__label {
    font-size: 0.8rem;
    font-weight: 700;
    color: var(--text-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.dash-pulse-item__sub {
    font-size: 0.7rem;
    color: var(--text-secondary-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.dash-pulse-item__count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.9rem;
    height: 1.75rem;
    padding: 0 0.45rem;
    border-radius: 8px;
    background: var(--surface-ground);
    font-size: 0.94rem;
    font-weight: 800;
    color: var(--text-color);
    font-variant-numeric: tabular-nums;
    flex-shrink: 0;
}

.dash-pulse-item.is-amber .dash-pulse-item__count.is-highlighted {
    background: color-mix(in srgb, #d97706 14%, transparent);
    color: #b45309;
}

.dash-pulse-item.is-violet .dash-pulse-item__count.is-highlighted {
    background: color-mix(in srgb, #7c3aed 14%, transparent);
    color: #6d28d9;
}

.dash-pulse-item.is-sky .dash-pulse-item__count.is-highlighted {
    background: color-mix(in srgb, #0284c7 14%, transparent);
    color: #0369a1;
}

.dash-pulse-item.is-teal .dash-pulse-item__count.is-highlighted {
    background: color-mix(in srgb, #0d9488 14%, transparent);
    color: #0f766e;
}

.dash-pulse-item.is-rose .dash-pulse-item__count.is-highlighted {
    background: color-mix(in srgb, #e11d48 14%, transparent);
    color: #be123c;
}

/* Shared Panel Styles */
.dash-panel {
    display: flex;
    flex-direction: column;
    gap: 0.95rem;
    padding: 1.25rem 1.35rem;
    border-radius: var(--content-border-radius, 12px);
}

.dash-panel__header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.dash-panel__title {
    margin: 0;
    font-size: 1rem;
    font-weight: 800;
    color: var(--text-color);
    letter-spacing: -0.015em;
}

.dash-panel__subtitle {
    margin: 0.16rem 0 0;
    font-size: 0.77rem;
    color: var(--text-secondary-color);
}

.dash-panel__total {
    font-size: 0.96rem;
    font-weight: 800;
    color: var(--primary-color);
    font-variant-numeric: tabular-nums;
}

.dash-panel__link {
    display: inline-flex;
    align-items: center;
    gap: 0.22rem;
    font-size: 0.79rem;
    font-weight: 700;
    color: var(--primary-color);
    text-decoration: none;
    white-space: nowrap;
}

.dash-panel__link:hover {
    text-decoration: underline;
}

.dash-subtle-pill {
    padding: 0.2rem 0.58rem;
    border-radius: 999px;
    background: var(--surface-ground);
    border: 1px solid var(--surface-border);
    font-size: 0.73rem;
    font-weight: 700;
    color: var(--text-secondary-color);
    font-variant-numeric: tabular-nums;
}

/* Segmented Controls */
.dash-segmented {
    display: inline-flex;
    align-items: center;
    gap: 0.2rem;
    padding: 0.22rem;
    border-radius: 10px;
    background: var(--surface-ground);
    border: 1px solid var(--surface-border);
}

.dash-segmented__btn {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.36rem 0.74rem;
    border-radius: 7px;
    border: none;
    background: transparent;
    color: var(--text-secondary-color);
    font-family: inherit;
    font-size: 0.78rem;
    font-weight: 700;
    cursor: pointer;
    white-space: nowrap;
    transition:
        background-color 0.15s ease,
        color 0.15s ease,
        box-shadow 0.15s ease;
}

.dash-segmented--sm .dash-segmented__btn {
    padding: 0.28rem 0.62rem;
    font-size: 0.74rem;
}

.dash-segmented__btn.is-active {
    background: var(--surface-card);
    color: var(--primary-color);
    box-shadow: 0 1px 4px rgba(15, 23, 42, 0.08);
}

/* Row 3: Primary Analytics Grid */
.dash-primary-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.85fr) minmax(19.5rem, 1fr);
    gap: 1.15rem;
}

.dash-metric-strip {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.75rem;
    padding: 0.75rem 0.95rem;
    border-radius: 10px;
    background: var(--surface-ground);
    border: 1px solid var(--surface-border);
}

.dash-metric-strip__item {
    display: flex;
    flex-direction: column;
    gap: 0.14rem;
    min-width: 0;
}

.dash-metric-strip__label {
    font-size: 0.69rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.055em;
    color: var(--text-secondary-color);
}

.dash-metric-strip__value {
    font-size: 1rem;
    font-weight: 800;
    color: var(--text-color);
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* Custom Interactive SVG Performance Chart */
.dash-svg-legend {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 1rem;
    margin-top: -0.3rem;
}

.dash-svg-legend__item {
    display: inline-flex;
    align-items: center;
    gap: 0.38rem;
    font-size: 0.74rem;
    font-weight: 700;
    color: var(--text-secondary-color);
}

.dash-svg-legend__dot {
    width: 0.5rem;
    height: 0.5rem;
    border-radius: 999px;
}

.dash-svg-legend__dot.is-teal {
    background: #0d9488;
}

.dash-svg-legend__dot.is-sky {
    background: #0284c7;
}

.dash-svg-stage {
    position: relative;
    width: 100%;
    aspect-ratio: 680 / 248;
    min-height: 14.5rem;
    user-select: none;
}

.dash-svg-chart {
    width: 100%;
    height: 100%;
    display: block;
    overflow: visible;
}

.dash-svg-grid {
    stroke: color-mix(in srgb, var(--surface-border) 82%, transparent);
    stroke-width: 1;
    stroke-dasharray: 3 4;
}

.dash-svg-grid.is-base {
    stroke-dasharray: none;
    stroke: var(--surface-border);
}

.dash-svg-axis-y {
    fill: var(--text-secondary-color);
    font-size: 10.5px;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}

.dash-svg-axis-day {
    fill: var(--text-secondary-color);
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    transition: fill 0.14s ease;
}

.dash-svg-axis-x {
    fill: var(--text-secondary-color);
    font-size: 11px;
    font-weight: 600;
    transition: fill 0.14s ease;
}

.dash-svg-axis-day.is-active,
.dash-svg-axis-x.is-active {
    fill: var(--primary-color);
    font-weight: 800;
}

.dash-svg-hover-band {
    fill: color-mix(in srgb, var(--primary-color) 6%, transparent);
}

.dash-svg-crosshair {
    stroke: color-mix(in srgb, #0d9488 45%, transparent);
    stroke-width: 1.25;
    stroke-dasharray: 3 3;
}

.dash-svg-halo {
    fill: rgba(13, 148, 136, 0.18);
}

.dash-svg-dot {
    fill: var(--surface-card);
    stroke: #0d9488;
    stroke-width: 2.3;
    transition: r 0.14s ease;
}

.dash-svg-dot.is-active,
.dash-svg-dot.is-peak {
    fill: #0d9488;
    stroke: var(--surface-card);
    stroke-width: 2.4;
}

.dash-svg-bar-group {
    transition: opacity 0.15s ease;
}

.dash-svg-bar-group.is-dimmed {
    opacity: 0.35;
}

.dash-svg-bar-val {
    fill: var(--text-color);
    font-size: 11px;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
}

.dash-svg-hit {
    cursor: pointer;
    outline: none;
}

/* Floating Glass Tooltip */
.dash-svg-tooltip {
    position: absolute;
    top: 0.25rem;
    transform: translateX(-50%);
    z-index: 10;
    pointer-events: none;
    min-width: 10.5rem;
    padding: 0.58rem 0.78rem;
    border-radius: 11px;
    border: 1px solid color-mix(in srgb, var(--surface-border) 80%, transparent);
    background: color-mix(in srgb, var(--surface-card) 94%, transparent);
    backdrop-filter: blur(8px);
    box-shadow: 0 10px 26px -8px rgba(15, 23, 42, 0.2);
}

.dash-svg-tooltip__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.45rem;
    font-size: 0.7rem;
    font-weight: 700;
    color: var(--text-secondary-color);
}

.dash-svg-tooltip__peak {
    padding: 0.08rem 0.4rem;
    border-radius: 999px;
    background: color-mix(in srgb, #0d9488 15%, transparent);
    color: #0f766e;
    font-size: 0.64rem;
    font-weight: 800;
    text-transform: uppercase;
}

.dash-svg-tooltip__primary {
    display: block;
    margin-top: 0.14rem;
    font-size: 1.02rem;
    font-weight: 800;
    color: var(--text-color);
    font-variant-numeric: tabular-nums;
}

.dash-svg-tooltip__meta {
    display: flex;
    align-items: center;
    gap: 0.32rem;
    margin-top: 0.15rem;
    font-size: 0.7rem;
    font-weight: 600;
    color: var(--text-secondary-color);
    white-space: nowrap;
}

.dash-tip-enter-active,
.dash-tip-leave-active {
    transition: opacity 0.12s ease;
}

.dash-tip-enter-from,
.dash-tip-leave-to {
    opacity: 0;
}

/* Live Queue Flow Multi-Arc Radial Ring */
.dash-live-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.2rem 0.6rem;
    border-radius: 999px;
    background: color-mix(in srgb, #10b981 12%, transparent);
    color: #059669;
    font-size: 0.71rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}

.dash-live-chip__dot {
    width: 0.42rem;
    height: 0.42rem;
    border-radius: 999px;
    background: #10b981;
}

.dash-radial-stage {
    position: relative;
    width: 11.2rem;
    height: 11.2rem;
    margin: 0.25rem auto;
}

.dash-radial-svg {
    width: 100%;
    height: 100%;
    transform: rotate(-90deg);
    overflow: visible;
}

.dash-radial-track {
    fill: none;
    stroke: color-mix(in srgb, var(--surface-border) 72%, transparent);
    stroke-width: 13;
}

.dash-radial-arc {
    cursor: pointer;
    transition:
        stroke-width 0.16s ease,
        opacity 0.16s ease;
}

.dash-radial-arc.is-dimmed {
    opacity: 0.26;
}

.dash-radial-center {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    pointer-events: none;
    text-align: center;
    padding: 0 1.4rem;
}

.dash-radial-center strong {
    font-size: 1.72rem;
    font-weight: 800;
    line-height: 1.05;
    font-variant-numeric: tabular-nums;
    transition: color 0.15s ease;
}

.dash-radial-center span {
    margin-top: 0.2rem;
    font-size: 0.72rem;
    font-weight: 600;
    color: var(--text-secondary-color);
}

.dash-stage-list {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.5rem;
}

.dash-stage-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.4rem;
    padding: 0.52rem 0.72rem;
    border-radius: 10px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    text-decoration: none;
    color: var(--text-color);
    font-size: 0.79rem;
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease;
}

.dash-stage-row:hover,
.dash-stage-row.is-hovered {
    border-color: var(--primary-color);
    background: color-mix(
        in srgb,
        var(--primary-color) 6%,
        var(--surface-card)
    );
}

.dash-stage-row__left {
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    min-width: 0;
}

.dash-stage-row__dot {
    width: 0.5rem;
    height: 0.5rem;
    border-radius: 999px;
    flex-shrink: 0;
}

.dash-stage-row__label {
    font-weight: 600;
    color: var(--text-secondary-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.dash-stage-row__right {
    display: inline-flex;
    align-items: baseline;
    gap: 0.25rem;
    font-variant-numeric: tabular-nums;
    flex-shrink: 0;
}

.dash-stage-row__right strong {
    font-weight: 800;
}

.dash-stage-row__right span {
    font-size: 0.68rem;
    font-weight: 600;
    color: var(--text-secondary-color);
}

/* Row 4: Operational Insights Trio */
.dash-secondary-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 1.15rem;
}

/* Visit Distribution */
.dash-split-stack {
    display: flex;
    flex-direction: column;
    gap: 0.9rem;
    flex: 1;
    justify-content: center;
}

.dash-split-card {
    display: flex;
    flex-direction: column;
    gap: 0.55rem;
    padding: 0.85rem 0.95rem;
    border-radius: 10px;
    background: var(--surface-ground);
    border: 1px solid var(--surface-border);
}

.dash-split-card__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.dash-split-card__title {
    font-size: 0.78rem;
    font-weight: 700;
    color: var(--text-color);
}

.dash-split-card__meta {
    font-size: 0.71rem;
    font-weight: 600;
    color: var(--text-secondary-color);
    font-variant-numeric: tabular-nums;
}

.dash-dual-bar {
    display: flex;
    width: 100%;
    height: 8px;
    border-radius: 999px;
    overflow: hidden;
    background: color-mix(in srgb, var(--surface-border) 80%, transparent);
    gap: 2px;
}

.dash-dual-bar__seg {
    height: 100%;
    transition: width 0.35s ease;
}

.dash-dual-bar__seg.is-teal {
    background: linear-gradient(90deg, #0f766e, #14b8a6);
}

.dash-dual-bar__seg.is-sky {
    background: linear-gradient(90deg, #0284c7, #38bdf8);
}

.dash-dual-bar__seg.is-emerald {
    background: linear-gradient(90deg, #059669, #34d399);
}

.dash-dual-bar__seg.is-violet {
    background: linear-gradient(90deg, #6d28d9, #a78bfa);
}

.dash-split-legend {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.6rem;
    flex-wrap: wrap;
}

.dash-split-legend__item {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    font-size: 0.77rem;
}

.dash-split-legend__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.35rem;
    height: 1.35rem;
    border-radius: 6px;
}

.dash-split-legend__icon.is-teal {
    background: color-mix(in srgb, #0d9488 14%, transparent);
    color: #0f766e;
}

.dash-split-legend__icon.is-sky {
    background: color-mix(in srgb, #0284c7 14%, transparent);
    color: #0369a1;
}

.dash-split-legend__icon.is-emerald {
    background: color-mix(in srgb, #059669 14%, transparent);
    color: #047857;
}

.dash-split-legend__icon.is-violet {
    background: color-mix(in srgb, #7c3aed 14%, transparent);
    color: #6d28d9;
}

.dash-split-legend__name {
    color: var(--text-secondary-color);
    font-weight: 600;
}

.dash-split-legend__item strong {
    color: var(--text-color);
    font-weight: 800;
    font-variant-numeric: tabular-nums;
}

.dash-split-legend__item em {
    font-style: normal;
    font-weight: 600;
    color: var(--text-secondary-color);
    margin-left: 0.12rem;
}

/* Payment Collections */
.dash-payment-list {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
}

.dash-payment-row {
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
    padding: 0.62rem 0.78rem;
    border-radius: 10px;
    background: var(--surface-ground);
    border: 1px solid var(--surface-border);
}

.dash-payment-row.is-balance {
    border-color: color-mix(in srgb, #d97706 34%, var(--surface-border));
}

.dash-payment-row__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.dash-payment-row__left {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    min-width: 0;
}

.dash-payment-row__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 1.65rem;
    width: 1.65rem;
    height: 1.65rem;
    border-radius: 7px;
}

.dash-payment-row__name {
    font-size: 0.81rem;
    font-weight: 700;
    color: var(--text-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.dash-payment-row__count {
    font-size: 0.69rem;
    font-weight: 600;
    color: var(--text-secondary-color);
    white-space: nowrap;
}

.dash-payment-row__right {
    display: inline-flex;
    align-items: baseline;
    gap: 0.35rem;
    flex-shrink: 0;
    font-variant-numeric: tabular-nums;
}

.dash-payment-row__right strong {
    font-size: 0.85rem;
    font-weight: 800;
    color: var(--text-color);
}

.dash-payment-row__right span {
    font-size: 0.71rem;
    font-weight: 700;
    color: var(--text-secondary-color);
}

.dash-payment-bar {
    width: 100%;
    height: 5px;
    border-radius: 999px;
    background: color-mix(in srgb, var(--surface-border) 75%, transparent);
    overflow: hidden;
}

.dash-payment-bar__fill {
    height: 100%;
    border-radius: 999px;
    transition: width 0.35s ease;
}

/* Low Stock Pharmacy Alerts */
.dash-stock-list {
    display: flex;
    flex-direction: column;
    gap: 0.52rem;
}

.dash-stock-row {
    display: flex;
    align-items: center;
    gap: 0.7rem;
    padding: 0.6rem 0.78rem;
    border-radius: 10px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    text-decoration: none;
    color: inherit;
    transition: border-color 0.15s ease;
}

.dash-stock-row:hover {
    border-color: var(--primary-color);
}

.dash-stock-row.is-critical {
    border-color: color-mix(in srgb, #e11d48 30%, var(--surface-border));
}

.dash-stock-row__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 1.85rem;
    width: 1.85rem;
    height: 1.85rem;
    border-radius: 8px;
}

.dash-stock-row__icon.is-critical {
    background: color-mix(in srgb, #e11d48 13%, transparent);
    color: #e11d48;
}

.dash-stock-row__icon.is-warn {
    background: color-mix(in srgb, #d97706 13%, transparent);
    color: #d97706;
}

.dash-stock-row__info {
    flex: 1 1 auto;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 0.16rem;
}

.dash-stock-row__info strong {
    font-size: 0.83rem;
    font-weight: 700;
    color: var(--text-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.dash-stock-row__info span {
    font-size: 0.71rem;
    color: var(--text-secondary-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.dash-stock-bar {
    width: 100%;
    height: 3.5px;
    margin-top: 0.1rem;
    border-radius: 999px;
    background: color-mix(in srgb, var(--surface-border) 75%, transparent);
    overflow: hidden;
}

.dash-stock-bar__fill {
    height: 100%;
    border-radius: 999px;
}

.dash-stock-bar__fill.is-critical {
    background: #e11d48;
}

.dash-stock-bar__fill.is-warn {
    background: #f59e0b;
}

/* Empty State */
.dash-empty-state {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.55rem;
    min-height: 9rem;
    padding: 1rem;
    border-radius: 10px;
    background: var(--surface-ground);
    border: 1px dashed var(--surface-border);
    color: var(--text-secondary-color);
    font-size: 0.83rem;
    font-weight: 600;
}

.dash-empty-state.is-healthy {
    border-color: color-mix(in srgb, #10b981 35%, var(--surface-border));
    background: color-mix(in srgb, #10b981 6%, var(--surface-ground));
    color: #059669;
}

.dash-empty-state__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.dash-empty-state--padded {
    margin: 1.15rem;
}

/* Row 5: Queue Snapshot Table */
.dash-snapshot-panel {
    padding: 0;
    overflow: hidden;
    border-radius: var(--content-border-radius, 12px);
}

.dash-snapshot-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
    padding: 1.1rem 1.35rem;
    border-bottom: 1px solid var(--surface-border);
    background: var(--surface-card);
}

.dash-snapshot-controls {
    display: flex;
    align-items: center;
    gap: 0.9rem;
    flex-wrap: wrap;
}

.dash-table-wrap {
    overflow-x: auto;
}

.dash-apt-table {
    width: 100%;
    border-collapse: collapse;
    text-align: left;
    font-size: 0.86rem;
}

.dash-apt-table th {
    padding: 0.78rem 1.2rem;
    font-size: 0.71rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.055em;
    color: var(--text-secondary-color);
    background: color-mix(in srgb, var(--surface-50) 80%, var(--surface-card));
    border-bottom: 1px solid var(--surface-border);
    white-space: nowrap;
}

.dash-apt-table td {
    padding: 0.82rem 1.2rem;
    border-bottom: 1px solid var(--surface-border);
    color: var(--text-color);
    vertical-align: middle;
}

.dash-apt-table__row {
    border-left: 3px solid transparent;
    cursor: pointer;
    transition:
        background-color 0.15s ease,
        border-color 0.15s ease;
}

.dash-apt-table__row:nth-child(odd) {
    background: color-mix(in srgb, var(--surface-card) 96%, var(--surface-50));
}

.dash-apt-table__row:hover {
    background: color-mix(in srgb, var(--surface-hover) 78%, var(--surface-card));
    border-left-color: var(--primary-color);
}

.dash-apt-table tbody tr:last-child td {
    border-bottom: none;
}

.dash-patient-cell {
    display: inline-flex;
    align-items: center;
    gap: 0.6rem;
}

.dash-patient-avatar {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 1.9rem;
    width: 1.9rem;
    height: 1.9rem;
    border-radius: 999px;
    background: color-mix(in srgb, var(--primary-color) 12%, transparent);
    color: var(--primary-color);
    font-size: 0.72rem;
    font-weight: 800;
}

.dash-patient-name {
    font-weight: 700;
    color: var(--text-color);
}

.dash-fee-cell {
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}

.dash-row-chevron {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: var(--text-secondary-color);
    opacity: 0.4;
    transition:
        opacity 0.15s ease,
        transform 0.15s ease,
        color 0.15s ease;
}

.dash-apt-table__row:hover .dash-row-chevron {
    opacity: 1;
    color: var(--primary-color);
    transform: translateX(2px);
}

/* Responsive Breakpoints */
@media (max-width: 1280px) {
    .dash-kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .dash-pulse-dock {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .dash-pulse-item {
        border-bottom: 1px solid var(--surface-border);
    }

    .dash-primary-grid,
    .dash-secondary-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 768px) {
    .dash-pulse-dock {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 640px) {
    .dash-kpi-grid,
    .dash-pulse-dock,
    .dash-metric-strip {
        grid-template-columns: 1fr;
    }

    .dash-pulse-item {
        border-right: none;
    }

    .dash-pulse-item:last-child {
        border-bottom: none;
    }

    .dash-header-actions {
        width: 100%;
    }
}

/* Live Echo & Broadcasting Top Telemetry Bar */
.dash-live-telemetry {
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
    padding: 0.95rem 1.15rem !important;
    background: var(--surface-card);
    border: 1px solid var(--surface-border);
    position: relative;
    overflow: hidden;
}

.dash-live-telemetry.is-online {
    background:
        radial-gradient(
            circle at 4% 0%,
            color-mix(in srgb, #10b981 9%, transparent) 0%,
            transparent 42%
        ),
        var(--surface-card);
    border-color: color-mix(in srgb, #10b981 26%, var(--surface-border));
}

.dash-live-telemetry.is-offline {
    background:
        radial-gradient(
            circle at 4% 0%,
            color-mix(in srgb, #ef4444 8%, transparent) 0%,
            transparent 42%
        ),
        var(--surface-card);
    border-color: color-mix(in srgb, #ef4444 26%, var(--surface-border));
}

.dash-telemetry-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.85rem;
    flex-wrap: wrap;
}

.dash-telemetry-brand {
    display: flex;
    align-items: center;
    gap: 0.72rem;
    min-width: 0;
}

.dash-telemetry-icon {
    width: 2.2rem;
    height: 2.2rem;
    border-radius: 10px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
    background: var(--surface-ground);
    color: var(--text-secondary-color);
}

.dash-telemetry-icon.is-online {
    background: color-mix(in srgb, #10b981 13%, var(--surface-card));
    color: #059669;
}

.dash-telemetry-icon.is-offline {
    background: color-mix(in srgb, #ef4444 12%, var(--surface-card));
    color: #dc2626;
}

.dash-telemetry-title-wrap {
    display: flex;
    flex-direction: column;
    gap: 0.12rem;
    min-width: 0;
}

.dash-telemetry-title-row {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
}

.dash-telemetry-title {
    margin: 0;
    font-size: 0.92rem;
    font-weight: 800;
    color: var(--text-color);
    line-height: 1.25;
}

.dash-telemetry-sub {
    font-size: 0.73rem;
    color: var(--text-secondary-color);
    line-height: 1.3;
}

.dash-telemetry-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.34rem;
    height: 1.38rem;
    padding: 0 0.56rem;
    border-radius: 999px;
    font-size: 0.68rem;
    font-weight: 800;
    background: var(--surface-ground);
    color: var(--text-secondary-color);
}

.dash-telemetry-pill__dot {
    width: 0.38rem;
    height: 0.38rem;
    border-radius: 999px;
    background: currentColor;
}

.dash-telemetry-pill.is-online {
    background: color-mix(in srgb, #10b981 13%, var(--surface-card));
    color: #059669;
}

.dash-telemetry-pill.is-online .dash-telemetry-pill__dot {
    box-shadow: 0 0 0 3px color-mix(in srgb, #10b981 26%, transparent);
}

.dash-telemetry-pill.is-offline {
    background: color-mix(in srgb, #ef4444 12%, var(--surface-card));
    color: #dc2626;
}

.dash-telemetry-driver {
    padding: 0.1rem 0.44rem;
    border-radius: 6px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    font-size: 0.64rem;
    font-weight: 800;
    letter-spacing: 0.05em;
    color: var(--text-secondary-color);
}

.dash-telemetry-refresh {
    width: auto !important;
    flex-shrink: 0;
    white-space: nowrap;
}

.dash-telemetry-strip {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
    padding-top: 0.78rem;
    border-top: 1px solid var(--surface-border);
}

.dash-telemetry-metrics {
    display: flex;
    align-items: center;
    gap: 1rem;
    flex-wrap: wrap;
}

.dash-telemetry-metric {
    display: flex;
    align-items: center;
    gap: 0.58rem;
}

.dash-telemetry-metric__icon {
    width: 2rem;
    height: 2rem;
    border-radius: 9px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.dash-telemetry-metric__icon.is-teal {
    background: color-mix(in srgb, #0d9488 11%, var(--surface-card));
    color: #0d9488;
}

.dash-telemetry-metric__icon.is-sky {
    background: color-mix(in srgb, #0284c7 11%, var(--surface-card));
    color: #0284c7;
}

.dash-telemetry-metric__icon.is-violet {
    background: color-mix(in srgb, #7c3aed 11%, var(--surface-card));
    color: #7c3aed;
}

.dash-telemetry-metric__copy {
    display: flex;
    flex-direction: column;
    gap: 0.02rem;
}

.dash-telemetry-metric__label {
    font-size: 0.69rem;
    font-weight: 600;
    color: var(--text-secondary-color);
    line-height: 1.2;
}

.dash-telemetry-metric__val {
    font-size: 1.15rem;
    font-weight: 800;
    color: var(--text-color);
    line-height: 1.15;
    font-variant-numeric: tabular-nums;
}

.dash-telemetry-sep {
    width: 1px;
    height: 1.85rem;
    background: var(--surface-border);
    flex-shrink: 0;
}

.dash-telemetry-channels {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
    flex: 1 1 auto;
    justify-content: flex-end;
}

.dash-telemetry-ch-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    height: 2rem;
    padding: 0 0.35rem 0 0.65rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    font-size: 0.75rem;
    color: var(--text-color);
}

.dash-telemetry-ch-pill__dot {
    width: 0.38rem;
    height: 0.38rem;
    border-radius: 999px;
    background: #10b981;
    flex-shrink: 0;
}

.dash-telemetry-ch-pill__name {
    font-weight: 700;
    color: var(--text-color);
    white-space: nowrap;
}

.dash-telemetry-ch-pill__count {
    min-width: 1.5rem;
    height: 1.45rem;
    padding: 0 0.4rem;
    border-radius: 999px;
    background: color-mix(
        in srgb,
        var(--primary-color) 12%,
        var(--surface-card)
    );
    color: var(--primary-color);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.72rem;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
}

.dash-telemetry-empty {
    font-size: 0.76rem;
    color: var(--text-secondary-color);
}

.dash-telemetry-empty.is-warn {
    color: #b45309;
    font-weight: 600;
}

@media (max-width: 900px) {
    .dash-telemetry-channels {
        justify-content: flex-start;
        width: 100%;
    }
}

@media (max-width: 640px) {
    .dash-telemetry-sep {
        display: none;
    }

    .dash-telemetry-metrics {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 0.55rem;
        width: 100%;
    }
}

/* =========================================================================
   DEFERRED ANALYTICS PULSING SKELETONS
   ========================================================================= */
@keyframes dashSkeletonPulse {
    0%,
    100% {
        opacity: 0.45;
    }

    50% {
        opacity: 0.92;
    }
}

.dash-skel-box {
    display: inline-block;
    border-radius: 6px;
    background: color-mix(
        in srgb,
        var(--surface-border) 78%,
        var(--surface-ground)
    );
    animation: dashSkeletonPulse 1.45s ease-in-out infinite;
    flex-shrink: 0;
}

.dash-kpi-spark-skeleton {
    width: 112px;
    height: 28px;
    display: flex;
    align-items: flex-end;
    gap: 6px;
    padding: 2px 4px;
    flex-shrink: 0;
}

.dash-kpi-spark-skeleton__bar {
    flex: 1 1 0;
    border-radius: 3px;
    background: color-mix(in srgb, #10b981 24%, var(--surface-border));
    animation: dashSkeletonPulse 1.45s ease-in-out infinite;
}

.dash-chart-skeleton {
    position: relative;
    height: 248px;
    padding: 1.25rem 1.1rem 0.65rem;
    border-radius: 12px;
    background: color-mix(in srgb, var(--surface-ground) 55%, transparent);
    display: flex;
    flex-direction: column;
    justify-content: flex-end;
    overflow: hidden;
}

.dash-chart-skeleton__grid {
    position: absolute;
    inset: 1.35rem 1.1rem 2.35rem;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    pointer-events: none;
}

.dash-chart-skeleton__line {
    width: 100%;
    height: 1px;
    background: color-mix(in srgb, var(--surface-border) 65%, transparent);
}

.dash-chart-skeleton__bars {
    position: relative;
    z-index: 1;
    height: 100%;
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    gap: 0.85rem;
    align-items: end;
}

.dash-chart-skeleton__col {
    height: 100%;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: flex-end;
    gap: 0.65rem;
}

.dash-chart-skeleton__bar {
    width: min(30px, 68%);
    border-radius: 8px 8px 4px 4px;
}

.dash-chart-skeleton__tick {
    width: 2.3rem;
    height: 0.58rem;
    border-radius: 999px;
}

@media (prefers-reduced-motion: reduce) {
    .dash-skel-box,
    .dash-kpi-spark-skeleton__bar {
        animation: none;
        opacity: 0.7;
    }
}
</style>
