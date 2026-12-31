<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { useEchoPublic } from '@laravel/echo-vue';
import {
    Activity,
    ArrowUpRight,
    BellRing,
    CalendarCheck2,
    CalendarPlus,
    CalendarX2,
    CheckCircle2,
    ChevronDown,
    ChevronRight,
    CircleAlert,
    Clock,
    History,
    Landmark,
    MonitorCheck,
    PackageCheck,
    Pill,
    PillBottle,
    QrCode,
    Radio,
    RefreshCw,
    Search,
    Smartphone,
    TrendingUp,
    Truck,
    Users,
    Wallet,
    WifiOff,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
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

const page = usePage();
let isPageActive = true;

// =========================================================================
// GREETING HERO (IST DYNAMIC DATE & TIME)
// =========================================================================
const currentIstDateLine = computed<string>(() => {
    try {
        return new Intl.DateTimeFormat('en-US', {
            timeZone: 'Asia/Kolkata',
            weekday: 'long',
            month: 'long',
            day: 'numeric',
            year: 'numeric',
        }).format(new Date());
    } catch {
        return props.referenceDateLabel;
    }
});

const istHour = computed<number>(() => {
    try {
        return Number(
            new Intl.DateTimeFormat('en-IN', {
                timeZone: 'Asia/Kolkata',
                hour: 'numeric',
                hour12: false,
            }).format(new Date()),
        );
    } catch {
        return 9;
    }
});

const greetingPrefix = computed<string>(() => {
    if (istHour.value < 12) {
        return 'Good morning';
    }

    if (istHour.value < 17) {
        return 'Good afternoon';
    }

    return 'Good evening';
});

const greetingName = computed<string>(() => {
    const raw = (page.props.auth.staff?.name ?? '').trim();

    if (!raw) {
        return 'Doctor';
    }

    const parts = raw.split(/\s+/).filter(Boolean);

    if (parts.length >= 2 && /^dr\.?$/i.test(parts[0])) {
        return `Dr. ${parts[1]}`;
    }

    return parts[0];
});

const activeSessionLabel = computed<string>(() =>
    istHour.value < 15 ? 'Morning OPD' : 'Evening OPD',
);

const heroSubtitle = computed<string>(() => {
    const waitingCount =
        props.queueBreakdown.pending + props.queueBreakdown.onHold;

    if (!props.isReferenceToday) {
        return `Viewing clinic activity for ${props.referenceDateLabel} · ${props.stats.todayAppointments} scheduled visits.`;
    }

    if (waitingCount > 0) {
        return `${activeSessionLabel.value} is active · ${waitingCount} ${waitingCount === 1 ? 'patient' : 'patients'} waiting in queue.`;
    }

    return `${activeSessionLabel.value} is active · queue is calm and clear right now.`;
});

// =========================================================================
// REVERB / ECHO LIVE BROADCASTING STATUS
// =========================================================================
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
const showTelemetryDetails = ref(false);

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
    void fetchBroadcastMetrics();
});

onBeforeUnmount(() => {
    isPageActive = false;
});

useEchoPublic(
    'live-queue',
    'QueueUpdated',
    () => {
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
    },
);

// =========================================================================
// FORMATTERS & DERIVED METRICS
// =========================================================================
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

const pendingBalanceTotal = computed<number>(
    () => props.stats.pendingBalanceTotal ?? 0,
);
const pendingBalanceCount = computed<number>(
    () => props.stats.pendingBalanceCount ?? 0,
);

const needsAttentionCount = computed<number>(
    () =>
        props.operationsPulse.pendingMedicineRequests +
        props.operationsPulse.readyForPharmacy +
        props.operationsPulse.pendingFollowUpsToday +
        props.operationsPulse.activeCourierParcels,
);

const needsAttentionSubtext = computed<string>(() => {
    const parts: string[] = [];

    if (props.operationsPulse.readyForPharmacy > 0) {
        parts.push(
            `${props.operationsPulse.readyForPharmacy} ${props.operationsPulse.readyForPharmacy === 1 ? 'Pharmacy refill' : 'Pharmacy refills'}`,
        );
    } else if (props.operationsPulse.pendingMedicineRequests > 0) {
        parts.push(
            `${props.operationsPulse.pendingMedicineRequests} Med ${props.operationsPulse.pendingMedicineRequests === 1 ? 'request' : 'requests'}`,
        );
    }

    if (props.operationsPulse.pendingFollowUpsToday > 0) {
        parts.push(
            `${props.operationsPulse.pendingFollowUpsToday} ${props.operationsPulse.pendingFollowUpsToday === 1 ? 'Follow-up' : 'Follow-ups'}`,
        );
    } else if (props.operationsPulse.activeCourierParcels > 0) {
        parts.push(
            `${props.operationsPulse.activeCourierParcels} ${props.operationsPulse.activeCourierParcels === 1 ? 'Courier parcel' : 'Courier parcels'}`,
        );
    }

    if (parts.length > 0) {
        return parts.join(' · ');
    }

    if (props.operationsPulse.missedLast7Days > 0) {
        return `${props.operationsPulse.missedLast7Days} missed visits in last 7 days`;
    }

    return 'All desks & reminders are caught up';
});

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

// =========================================================================
// SMOOTH AIRY EMERALD SPLINE CHART (MATCHES PREVIEW)
// =========================================================================
const activeTab = ref<'appointments' | 'revenue'>('appointments');
const hoveredChartIndex = ref<number | null>(null);

const CHART_W = 680;
const CHART_H = 236;
const PAD_L = 48;
const PAD_R = 22;
const PAD_T = 28;
const PAD_B = 34;
const PLOT_W = CHART_W - PAD_L - PAD_R;
const PLOT_H = CHART_H - PAD_T - PAD_B;

function computeNiceMax(rawMax: number, isCurrency: boolean): number {
    if (rawMax <= 0) {
        return isCurrency ? 1000 : 10;
    }

    const padded = rawMax * 1.18;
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

    const values = items.map((d) => (isRev ? d.revenue : d.appointments));
    const rawMax = Math.max(0, ...values);
    const maxY = computeNiceMax(rawMax, isRev);
    const baselineY = PAD_T + PLOT_H;
    const stepX = count > 1 ? PLOT_W / (count - 1) : 0;

    const yTicks = [0, 0.25, 0.5, 0.75, 1].map((ratio) => {
        const val = maxY * ratio;

        return {
            y: baselineY - ratio * PLOT_H,
            label: isRev
                ? `₹${formatCompact(val)}`
                : Math.round(val).toString(),
        };
    });

    const peakVal = Math.max(0, ...values);
    let peakIndex = -1;

    const points = items.map((d, idx) => {
        const x = count === 1 ? PAD_L + PLOT_W / 2 : PAD_L + stepX * idx;
        const val = isRev ? d.revenue : d.appointments;
        const y = baselineY - (val / maxY) * PLOT_H;
        const isPeak = peakVal > 0 && val === peakVal && peakIndex === -1;

        if (isPeak) {
            peakIndex = idx;
        }

        const slotW = count > 0 ? PLOT_W / count : PLOT_W;

        return {
            idx,
            label: d.label,
            shortDay: d.shortDay ?? d.label,
            revenue: d.revenue,
            appointments: d.appointments,
            morning: d.morning ?? Math.ceil(d.appointments / 2),
            evening: d.evening ?? Math.floor(d.appointments / 2),
            x,
            y,
            slotX: Math.max(PAD_L, x - slotW / 2),
            slotW,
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
        peakIndex,
    };
});

const highlightedPoint = computed(() => {
    const pts = performanceChart.value.points;

    if (pts.length === 0) {
        return null;
    }

    if (hoveredChartIndex.value !== null && pts[hoveredChartIndex.value]) {
        return pts[hoveredChartIndex.value];
    }

    if (performanceChart.value.peakIndex >= 0) {
        return pts[performanceChart.value.peakIndex];
    }

    return null;
});

const tooltipStyle = computed(() => {
    const pt = highlightedPoint.value;

    if (!pt) {
        return {};
    }

    const leftPercent = (pt.x / CHART_W) * 100;
    const topPercent = (pt.y / CHART_H) * 100;

    return {
        left: `${Math.min(86, Math.max(14, leftPercent))}%`,
        top: `${Math.max(10, topPercent - 6)}%`,
    };
});

// =========================================================================
// RIGHT COLUMN: LIVE DESK & REFILLS FEED (MATCHES PREVIEW)
// =========================================================================
const feedMode = ref<'all' | 'completed'>('all');

type FeedCardItem = {
    key: string;
    title: string;
    timeMeta: string;
    detail: string;
    statusLabel: string;
    statusTone: 'amber' | 'mint' | 'lavender' | 'sky' | 'rose';
    ctaLabel: string;
    href: string;
};

const activeFeedItems = computed<FeedCardItem[]>(() => {
    const items: FeedCardItem[] = [];

    const waitingApt = props.recentAppointments.find(
        (apt) => apt.status !== 'Complete',
    );

    if (waitingApt) {
        items.push({
            key: `apt-${waitingApt.id}`,
            title: `Token #${waitingApt.token ?? '—'} · ${waitingApt.patientName}`,
            timeMeta: waitingApt.session,
            detail: `${waitingApt.type} consultation${waitingApt.amount ? ` · ${formatInr(waitingApt.amount)}` : ''}`,
            statusLabel:
                waitingApt.status === 'On Hold'
                    ? 'On hold'
                    : 'Waiting in lobby',
            statusTone: waitingApt.status === 'On Hold' ? 'rose' : 'amber',
            ctaLabel: 'Open Desk',
            href: booking().url,
        });
    }

    if (props.operationsPulse.readyForPharmacy > 0) {
        items.push({
            key: 'pharmacy-ready',
            title: 'Pharmacy Dispatch',
            timeMeta: `${props.operationsPulse.readyForPharmacy} ready`,
            detail: 'Prescribed medicines packed and ready for counter handout.',
            statusLabel: 'Ready to pack',
            statusTone: 'mint',
            ctaLabel: 'Dispense',
            href: medicineTracking().url,
        });
    }

    if (props.operationsPulse.pendingMedicineRequests > 0) {
        items.push({
            key: 'med-requests',
            title: 'Medicine Refill Requests',
            timeMeta: `${props.operationsPulse.pendingMedicineRequests} pending`,
            detail: 'Prescription refill requests submitted via Care Space.',
            statusLabel: 'Needs review',
            statusTone: 'lavender',
            ctaLabel: 'Review',
            href: booking({ query: { tab: 'medicines' } }).url,
        });
    }

    if (props.operationsPulse.pendingFollowUpsToday > 0) {
        items.push({
            key: 'followups',
            title: 'Follow-up Reminders',
            timeMeta: 'Due today',
            detail: `${props.operationsPulse.pendingFollowUpsToday} patients scheduled for follow-up SMS reminders.`,
            statusLabel: 'Due today',
            statusTone: 'sky',
            ctaLabel: 'Send SMS',
            href: followUpReminders().url,
        });
    }

    if (props.operationsPulse.activeCourierParcels > 0) {
        items.push({
            key: 'courier',
            title: 'Courier Parcels',
            timeMeta: `${props.operationsPulse.activeCourierParcels} active`,
            detail: 'Outstation medicine parcels awaiting packing or dispatch.',
            statusLabel: 'In dispatch',
            statusTone: 'sky',
            ctaLabel: 'Track',
            href: courierParcels().url,
        });
    }

    if (props.operationsPulse.missedLast7Days > 0) {
        items.push({
            key: 'missed',
            title: 'Missed Appointments',
            timeMeta: 'Last 7 days',
            detail: `${props.operationsPulse.missedLast7Days} no-shows or cancellations${props.operationsPulse.blockedAccounts > 0 ? ` · ${props.operationsPulse.blockedAccounts} restricted` : ''}.`,
            statusLabel: 'Review',
            statusTone: 'rose',
            ctaLabel: 'Inspect',
            href: missedAppointments().url,
        });
    }

    return items.slice(0, 5);
});

const completedFeedItems = computed<FeedCardItem[]>(() =>
    props.recentAppointments
        .filter((apt) => apt.status === 'Complete')
        .slice(0, 5)
        .map((apt) => ({
            key: `done-${apt.id}`,
            title: `Token #${apt.token ?? '—'} · ${apt.patientName}`,
            timeMeta: apt.session,
            detail: `${apt.type} visit completed${apt.amount ? ` · ${formatInr(apt.amount)} billed` : ''}`,
            statusLabel: 'Completed',
            statusTone: 'mint' as const,
            ctaLabel: 'View',
            href: appointments().url,
        })),
);

const visibleFeedItems = computed<FeedCardItem[]>(() =>
    feedMode.value === 'all' ? activeFeedItems.value : completedFeedItems.value,
);

// =========================================================================
// TODAY'S QUEUE TABLE FILTER & SEARCH
// =========================================================================
const queueSessionFilter = ref<'all' | 'morning' | 'evening'>('all');
const showQueueSearch = ref(false);
const queueSearchQuery = ref('');

const filteredRecentAppointments = computed(() => {
    const query = queueSearchQuery.value.trim().toLowerCase();

    return props.recentAppointments.filter((apt) => {
        if (
            queueSessionFilter.value !== 'all' &&
            apt.session.toLowerCase() !== queueSessionFilter.value
        ) {
            return false;
        }

        if (query) {
            const matchName = apt.patientName.toLowerCase().includes(query);
            const matchToken = (apt.token ?? '').toLowerCase().includes(query);

            return matchName || matchToken;
        }

        return true;
    });
});

// =========================================================================
// SECONDARY ANALYTICS: VISIT SPLIT & PAYMENTS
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

        if (lower.includes('balance')) {
            color = '#d97706';
            icon = Clock;
        } else if (lower.includes('cash')) {
            color = '#0b6e5c';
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
        };
    });
});
</script>

<template>
    <div class="aurora-dash">
        <Head title="Dashboard" />

        <!-- Greeting Hero Row -->
        <section class="dash-hero">
            <div class="dash-hero__copy">
                <p class="dash-hero__date">{{ currentIstDateLine }}</p>
                <h1 class="dash-hero__title">
                    {{ greetingPrefix }}, {{ greetingName }}!
                </h1>
                <p class="dash-hero__sub">{{ heroSubtitle }}</p>
            </div>

            <div class="dash-hero__actions">
                <Link
                    :href="bookAppointmentRoute().url"
                    class="dash-pill-btn dash-pill-btn--ghost"
                >
                    <CalendarPlus :size="15" :stroke-width="1.85" />
                    <span>Book Appointment</span>
                </Link>
                <Link
                    :href="bookMedicineRoute().url"
                    class="dash-pill-btn dash-pill-btn--ghost"
                >
                    <PillBottle :size="15" :stroke-width="1.85" />
                    <span>Book Medicine</span>
                </Link>
                <Link
                    :href="booking().url"
                    class="dash-pill-btn dash-pill-btn--dark"
                >
                    <MonitorCheck :size="15" :stroke-width="1.85" />
                    <span>Booking Desk</span>
                </Link>
            </div>
        </section>

        <!-- Row 1: 3 Airy KPI Cards -->
        <section class="dash-kpis" aria-label="Today's clinic metrics">
            <!-- KPI 1: OPD Visits Today (Sky) -->
            <Link :href="booking().url" class="dash-kpi">
                <div class="dash-kpi__head">
                    <span class="dash-sq is-sky" aria-hidden="true">
                        <CalendarCheck2 :size="17" :stroke-width="1.85" />
                    </span>
                    <span class="dash-kpi__label">
                        {{
                            props.isReferenceToday
                                ? 'OPD Visits Today'
                                : 'Active Day Visits'
                        }}
                    </span>
                </div>

                <div class="dash-kpi__metric">
                    <strong>
                        {{ props.stats.todayAppointments.toLocaleString('en-IN') }}
                    </strong>
                    <span>tokens served</span>
                </div>

                <p class="dash-kpi__foot">
                    {{ formatInr(props.stats.referenceDateRevenue) }} collected
                    ·
                    {{
                        props.stats.revenueGrowthPercent >= 0 ? '+' : ''
                    }}{{ props.stats.revenueGrowthPercent }}% vs week
                    <template v-if="pendingBalanceTotal > 0">
                        · {{ formatInr(pendingBalanceTotal) }} due
                    </template>
                </p>
            </Link>

            <!-- KPI 2: Queue Flow (Mint) -->
            <Link :href="booking().url" class="dash-kpi">
                <div class="dash-kpi__head">
                    <span class="dash-sq is-mint" aria-hidden="true">
                        <History :size="17" :stroke-width="1.85" />
                    </span>
                    <span class="dash-kpi__label">Queue Flow</span>
                </div>

                <div class="dash-kpi__metric">
                    <strong>{{ completionPercent }}%</strong>
                    <span>completed consultations</span>
                </div>

                <p class="dash-kpi__foot">
                    {{ props.stats.todayCompleted }} done ·
                    {{ props.referenceSessionSplit.morning }} Morning ·
                    {{ props.referenceSessionSplit.evening }} Evening
                </p>
            </Link>

            <!-- KPI 3: Needs Attention (Rose) -->
            <Link
                :href="
                    props.operationsPulse.readyForPharmacy > 0
                        ? medicineTracking().url
                        : booking().url
                "
                class="dash-kpi"
            >
                <div class="dash-kpi__head">
                    <span class="dash-sq is-rose" aria-hidden="true">
                        <CircleAlert :size="17" :stroke-width="1.85" />
                    </span>
                    <span class="dash-kpi__label">Needs Attention</span>
                </div>

                <div class="dash-kpi__metric">
                    <strong>
                        {{ String(needsAttentionCount).padStart(2, '0') }}
                    </strong>
                    <span>Pending</span>
                </div>

                <p class="dash-kpi__foot">{{ needsAttentionSubtext }}</p>
            </Link>
        </section>

        <!-- Row 2: Main 2-Column Workspace (1.65fr / 1fr) -->
        <section class="dash-main-grid">
            <!-- Left Column -->
            <div class="dash-left-col">
                <!-- Weekly OPD & Collections Spline Card -->
                <article class="dash-card">
                    <header class="dash-card__head">
                        <div class="dash-card__title-group">
                            <span class="dash-sq is-mint" aria-hidden="true">
                                <TrendingUp :size="17" :stroke-width="1.85" />
                            </span>
                            <h2 class="dash-card__title">
                                Weekly OPD &amp; Collections
                            </h2>
                        </div>

                        <div class="dash-seg-pill" role="tablist">
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="activeTab === 'appointments'"
                                class="dash-seg-pill__btn"
                                :class="{
                                    'is-active': activeTab === 'appointments',
                                }"
                                @click="activeTab = 'appointments'"
                            >
                                Visits
                            </button>
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="activeTab === 'revenue'"
                                class="dash-seg-pill__btn"
                                :class="{
                                    'is-active': activeTab === 'revenue',
                                }"
                                @click="activeTab = 'revenue'"
                            >
                                Collections
                            </button>
                        </div>
                    </header>

                    <!-- Quiet Inline Totals -->
                    <div
                        v-if="!isSevenDayLoading && props.analyticsSummary"
                        class="dash-chart-summary"
                    >
                        <span>
                            <strong>
                                {{
                                    activeTab === 'revenue'
                                        ? formatInr(
                                              props.analyticsSummary
                                                  .weeklyRevenueTotal,
                                          )
                                        : `${props.analyticsSummary.weeklyAppointmentsTotal.toLocaleString('en-IN')} visits`
                                }}
                            </strong>
                            7-day total
                        </span>
                        <span class="dash-dot-sep" aria-hidden="true">·</span>
                        <span>
                            <strong>
                                {{
                                    activeTab === 'revenue'
                                        ? formatInr(
                                              props.analyticsSummary
                                                  .dailyRevenueAverage,
                                          )
                                        : `${props.analyticsSummary.dailyAppointmentsAverage}/day`
                                }}
                            </strong>
                            daily avg
                        </span>
                        <span class="dash-dot-sep" aria-hidden="true">·</span>
                        <span>
                            Peak
                            <strong>
                                {{
                                    activeTab === 'revenue'
                                        ? `${formatInr(props.analyticsSummary.peakRevenue)} (${props.analyticsSummary.peakRevenueDay})`
                                        : `${props.analyticsSummary.peakAppointments} (${props.analyticsSummary.peakAppointmentsDay})`
                                }}
                            </strong>
                        </span>
                    </div>

                    <!-- Deferred Skeleton -->
                    <div
                        v-if="isSevenDayLoading"
                        class="dash-chart-skeleton"
                        aria-busy="true"
                    >
                        <div class="dash-skel-shimmer dash-skel-wave" />
                    </div>

                    <!-- Smooth Emerald Spline SVG Chart -->
                    <div
                        v-else-if="(props.chartData?.length ?? 0) > 0"
                        class="dash-spline-wrap"
                        @mouseleave="hoveredChartIndex = null"
                    >
                        <div
                            v-if="highlightedPoint"
                            class="dash-spline-tooltip"
                            :style="tooltipStyle"
                            role="status"
                        >
                            <strong>
                                {{
                                    activeTab === 'revenue'
                                        ? formatInr(highlightedPoint.revenue)
                                        : `${highlightedPoint.appointments} visits`
                                }}
                            </strong>
                            <span>
                                {{ highlightedPoint.shortDay }} ·
                                {{ highlightedPoint.label }}
                            </span>
                        </div>

                        <svg
                            :viewBox="`0 0 ${CHART_W} ${CHART_H}`"
                            class="dash-spline-svg"
                            role="img"
                            :aria-label="
                                activeTab === 'revenue'
                                    ? 'Weekly collections spline chart'
                                    : 'Weekly OPD visits spline chart'
                            "
                        >
                            <defs>
                                <linearGradient
                                    id="auroraAreaFill"
                                    x1="0"
                                    y1="0"
                                    x2="0"
                                    y2="1"
                                >
                                    <stop
                                        offset="0%"
                                        stop-color="#0b6e5c"
                                        stop-opacity="0.22"
                                    />
                                    <stop
                                        offset="62%"
                                        stop-color="#86efac"
                                        stop-opacity="0.14"
                                    />
                                    <stop
                                        offset="100%"
                                        stop-color="#fef3c7"
                                        stop-opacity="0.06"
                                    />
                                </linearGradient>
                            </defs>

                            <!-- Gridlines & Y Ticks -->
                            <g
                                v-for="(tick, idx) in performanceChart.yTicks"
                                :key="idx"
                            >
                                <line
                                    :x1="PAD_L"
                                    :x2="CHART_W - PAD_R"
                                    :y1="tick.y"
                                    :y2="tick.y"
                                    class="dash-spline-grid"
                                />
                                <text
                                    :x="PAD_L - 12"
                                    :y="tick.y + 4"
                                    text-anchor="end"
                                    class="dash-spline-axis"
                                >
                                    {{ tick.label }}
                                </text>
                            </g>

                            <!-- Area + Emerald Curve -->
                            <path
                                v-if="performanceChart.areaPath"
                                :d="performanceChart.areaPath"
                                fill="url(#auroraAreaFill)"
                            />
                            <path
                                v-if="performanceChart.linePath"
                                :d="performanceChart.linePath"
                                fill="none"
                                class="dash-spline-stroke"
                                stroke-width="2.4"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                            />

                            <!-- Active Point Dot -->
                            <g v-if="highlightedPoint">
                                <circle
                                    :cx="highlightedPoint.x"
                                    :cy="highlightedPoint.y"
                                    r="9"
                                    class="dash-spline-halo"
                                />
                                <circle
                                    :cx="highlightedPoint.x"
                                    :cy="highlightedPoint.y"
                                    r="4.5"
                                    class="dash-spline-dot"
                                />
                            </g>

                            <!-- X Axis Labels + Interactive Hit Zones -->
                            <g
                                v-for="pt in performanceChart.points"
                                :key="`pt-${pt.idx}`"
                            >
                                <text
                                    :x="pt.x"
                                    :y="CHART_H - 8"
                                    text-anchor="middle"
                                    class="dash-spline-axis"
                                    :class="{
                                        'is-active':
                                            highlightedPoint?.idx === pt.idx,
                                    }"
                                >
                                    {{ pt.shortDay || pt.label }}
                                </text>
                                <rect
                                    :x="pt.slotX"
                                    :y="0"
                                    :width="pt.slotW"
                                    :height="CHART_H"
                                    fill="transparent"
                                    class="dash-spline-hit"
                                    @mouseenter="hoveredChartIndex = pt.idx"
                                    @focus="hoveredChartIndex = pt.idx"
                                    @click="hoveredChartIndex = pt.idx"
                                />
                            </g>
                        </svg>
                    </div>

                    <div v-else class="dash-empty-box">
                        <TrendingUp :size="18" :stroke-width="1.75" />
                        <span>No 7-day trend data available yet.</span>
                    </div>
                </article>

                <!-- Today's Queue Table Card -->
                <article class="dash-card dash-card--table">
                    <header class="dash-card__head">
                        <div class="dash-card__title-group">
                            <span
                                class="dash-sq is-lavender"
                                aria-hidden="true"
                            >
                                <Users :size="17" :stroke-width="1.85" />
                            </span>
                            <h2 class="dash-card__title">Today's Queue</h2>
                        </div>

                        <div class="dash-table-tools">
                            <input
                                v-if="showQueueSearch"
                                v-model="queueSearchQuery"
                                type="search"
                                placeholder="Search patient or token..."
                                class="dash-inline-search"
                            />
                            <button
                                type="button"
                                class="dash-round-icon"
                                :class="{ 'is-active': showQueueSearch }"
                                aria-label="Search queue"
                                @click="
                                    showQueueSearch = !showQueueSearch;
                                    if (!showQueueSearch) {
                                        queueSearchQuery = '';
                                    }
                                "
                            >
                                <Search :size="15" :stroke-width="1.85" />
                            </button>

                            <div class="dash-seg-pill dash-seg-pill--sm">
                                <button
                                    type="button"
                                    class="dash-seg-pill__btn"
                                    :class="{
                                        'is-active':
                                            queueSessionFilter === 'all',
                                    }"
                                    @click="queueSessionFilter = 'all'"
                                >
                                    All
                                </button>
                                <button
                                    type="button"
                                    class="dash-seg-pill__btn"
                                    :class="{
                                        'is-active':
                                            queueSessionFilter === 'morning',
                                    }"
                                    @click="queueSessionFilter = 'morning'"
                                >
                                    Morning
                                </button>
                                <button
                                    type="button"
                                    class="dash-seg-pill__btn"
                                    :class="{
                                        'is-active':
                                            queueSessionFilter === 'evening',
                                    }"
                                    @click="queueSessionFilter = 'evening'"
                                >
                                    Evening
                                </button>
                            </div>
                        </div>
                    </header>

                    <div
                        v-if="filteredRecentAppointments.length > 0"
                        class="dash-table-scroll"
                    >
                        <table class="dash-table">
                            <thead>
                                <tr>
                                    <th>Token</th>
                                    <th>Patient</th>
                                    <th>Session</th>
                                    <th>Visit</th>
                                    <th>Status</th>
                                    <th class="is-right">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="apt in filteredRecentAppointments"
                                    :key="apt.id"
                                    @click="router.visit(booking().url)"
                                >
                                    <td>
                                        <span class="dash-token">
                                            #{{ apt.token ?? '—' }}
                                        </span>
                                    </td>
                                    <td>
                                        <div class="dash-patient">
                                            <span
                                                class="dash-avatar"
                                                aria-hidden="true"
                                            >
                                                {{
                                                    getInitials(apt.patientName)
                                                }}
                                            </span>
                                            <div class="dash-patient__copy">
                                                <strong>
                                                    {{ apt.patientName }}
                                                </strong>
                                                <small v-if="apt.amount">
                                                    {{ formatInr(apt.amount) }}
                                                </small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="dash-muted-text">
                                            {{ apt.session }}
                                        </span>
                                    </td>
                                    <td>
                                        <span class="dash-muted-text">
                                            {{ apt.type }}
                                        </span>
                                    </td>
                                    <td>
                                        <span
                                            class="dash-status-pill"
                                            :class="
                                                apt.status === 'Complete'
                                                    ? 'is-mint'
                                                    : apt.status === 'On Hold'
                                                      ? 'is-rose'
                                                      : 'is-amber'
                                            "
                                        >
                                            {{ apt.status }}
                                        </span>
                                    </td>
                                    <td class="is-right">
                                        <span class="dash-row-arrow">
                                            <ChevronRight
                                                :size="16"
                                                :stroke-width="1.8"
                                            />
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div v-else class="dash-empty-box">
                        <CalendarCheck2 :size="18" :stroke-width="1.75" />
                        <span>
                            {{
                                props.recentAppointments.length === 0
                                    ? 'No appointments recorded for this date yet.'
                                    : 'No matching appointments found.'
                            }}
                        </span>
                    </div>

                    <div class="dash-card__footer-link">
                        <Link :href="appointments().url" class="dash-text-link">
                            <span>View all appointments</span>
                            <ArrowUpRight :size="14" :stroke-width="1.9" />
                        </Link>
                    </div>
                </article>
            </div>

            <!-- Right Column: Live Desk & Refills -->
            <aside class="dash-card dash-feed-card">
                <header class="dash-card__head">
                    <div class="dash-card__title-group">
                        <span class="dash-sq is-rose" aria-hidden="true">
                            <PackageCheck :size="17" :stroke-width="1.85" />
                        </span>
                        <h2 class="dash-card__title">Live Desk &amp; Refills</h2>
                    </div>

                    <div class="dash-feed-toggle" role="tablist">
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="feedMode === 'all'"
                            class="dash-feed-toggle__btn"
                            :class="{ 'is-active': feedMode === 'all' }"
                            @click="feedMode = 'all'"
                        >
                            All
                        </button>
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="feedMode === 'completed'"
                            class="dash-feed-toggle__btn"
                            :class="{ 'is-active': feedMode === 'completed' }"
                            @click="feedMode = 'completed'"
                        >
                            Completed
                        </button>
                    </div>
                </header>

                <div v-if="visibleFeedItems.length > 0" class="dash-feed-list">
                    <article
                        v-for="item in visibleFeedItems"
                        :key="item.key"
                        class="dash-feed-item"
                    >
                        <div class="dash-feed-item__head">
                            <strong>{{ item.title }}</strong>
                            <span>{{ item.timeMeta }}</span>
                        </div>

                        <p class="dash-feed-item__inset">{{ item.detail }}</p>

                        <div class="dash-feed-item__foot">
                            <span
                                class="dash-status-pill"
                                :class="`is-${item.statusTone}`"
                            >
                                {{ item.statusLabel }}
                            </span>
                            <Link :href="item.href" class="dash-outline-pill">
                                {{ item.ctaLabel }}
                            </Link>
                        </div>
                    </article>
                </div>

                <div v-else class="dash-empty-box dash-empty-box--tall">
                    <CheckCircle2 :size="24" :stroke-width="1.7" />
                    <strong>
                        {{
                            feedMode === 'all'
                                ? 'All desks are clear'
                                : 'No completed visits yet'
                        }}
                    </strong>
                    <span>
                        {{
                            feedMode === 'all'
                                ? 'No pending queue items, refills, or reminders right now.'
                                : 'Completed consultations for this day will appear here.'
                        }}
                    </span>
                </div>

                <!-- Quiet Quick Links Footer -->
                <div class="dash-feed-links">
                    <Link :href="booking().url" class="dash-mini-link">
                        <MonitorCheck :size="13" :stroke-width="1.85" />
                        <span>Queue</span>
                    </Link>
                    <Link
                        :href="medicineTracking().url"
                        class="dash-mini-link"
                    >
                        <PillBottle :size="13" :stroke-width="1.85" />
                        <span>Pharmacy</span>
                    </Link>
                    <Link
                        :href="courierParcels().url"
                        class="dash-mini-link"
                    >
                        <Truck :size="13" :stroke-width="1.85" />
                        <span>Parcels</span>
                    </Link>
                    <Link
                        :href="followUpReminders().url"
                        class="dash-mini-link"
                    >
                        <BellRing :size="13" :stroke-width="1.85" />
                        <span>Follow-ups</span>
                    </Link>
                    <Link :href="patients().url" class="dash-mini-link">
                        <Users :size="13" :stroke-width="1.85" />
                        <span>Patients</span>
                    </Link>
                    <Link
                        :href="missedAppointments().url"
                        class="dash-mini-link"
                    >
                        <CalendarX2 :size="13" :stroke-width="1.85" />
                        <span>Missed</span>
                    </Link>
                </div>
            </aside>
        </section>

        <!-- Row 3: Calm Secondary Insights (Payments, Visit Mix, Low Stock) -->
        <section class="dash-secondary-grid">
            <!-- Payment Collections -->
            <article class="dash-card">
                <header class="dash-card__head">
                    <div class="dash-card__title-group">
                        <span class="dash-sq is-mint" aria-hidden="true">
                            <Wallet :size="16" :stroke-width="1.85" />
                        </span>
                        <div>
                            <h3 class="dash-card__title dash-card__title--sm">
                                Payment Breakdown
                            </h3>
                            <p class="dash-card__sub">Last 30 days</p>
                        </div>
                    </div>
                    <strong
                        v-if="!isPaymentBreakdownLoading && totalPaymentVolume > 0"
                        class="dash-card__total"
                    >
                        {{ formatInr(totalPaymentVolume) }}
                    </strong>
                </header>

                <div
                    v-if="isPaymentBreakdownLoading"
                    class="dash-stack-list"
                    aria-busy="true"
                >
                    <div
                        v-for="w in [78, 54, 34]"
                        :key="w"
                        class="dash-skel-shimmer"
                        :style="{
                            width: `${w}%`,
                            height: '12px',
                            borderRadius: '999px',
                        }"
                    />
                </div>

                <div
                    v-else-if="enrichedPayments.length > 0"
                    class="dash-stack-list"
                >
                    <div
                        v-for="row in enrichedPayments"
                        :key="row.method"
                        class="dash-bar-row"
                    >
                        <div class="dash-bar-row__head">
                            <span class="dash-bar-row__label">
                                <component
                                    :is="row.icon"
                                    :size="13"
                                    :stroke-width="1.8"
                                    :style="{ color: row.color }"
                                />
                                <span>{{ row.method }}</span>
                                <small>({{ row.count }})</small>
                            </span>
                            <strong>{{ formatInr(row.amount) }}</strong>
                        </div>
                        <div class="dash-progress">
                            <span
                                class="dash-progress__fill"
                                :style="{
                                    width: `${Math.max(row.percent, row.amount > 0 ? 4 : 0)}%`,
                                    background: row.color,
                                }"
                            />
                        </div>
                    </div>
                </div>

                <div v-else class="dash-empty-box">
                    <Wallet :size="16" :stroke-width="1.75" />
                    <span>No payment records in the last 30 days.</span>
                </div>
            </article>

            <!-- Visit Distribution & Retention -->
            <article class="dash-card">
                <header class="dash-card__head">
                    <div class="dash-card__title-group">
                        <span class="dash-sq is-sky" aria-hidden="true">
                            <Clock :size="16" :stroke-width="1.85" />
                        </span>
                        <div>
                            <h3 class="dash-card__title dash-card__title--sm">
                                Visit Mix &amp; Retention
                            </h3>
                            <p class="dash-card__sub">
                                {{ props.stats.retentionRate }}% returning ·
                                {{
                                    (
                                        props.stats.totalPatients ?? 0
                                    ).toLocaleString('en-IN')
                                }}
                                patients
                            </p>
                        </div>
                    </div>
                </header>

                <div
                    v-if="isVisitDistributionLoading"
                    class="dash-stack-list"
                    aria-busy="true"
                >
                    <div
                        class="dash-skel-shimmer"
                        style="width: 100%; height: 14px; border-radius: 999px"
                    />
                    <div
                        class="dash-skel-shimmer"
                        style="width: 82%; height: 14px; border-radius: 999px"
                    />
                </div>

                <div v-else class="dash-stack-list">
                    <div class="dash-bar-row">
                        <div class="dash-bar-row__head">
                            <span class="dash-bar-row__label">
                                Morning vs Evening
                            </span>
                            <small>
                                {{ props.sessionSplit?.morning ?? 0 }}M ·
                                {{ props.sessionSplit?.evening ?? 0 }}E
                            </small>
                        </div>
                        <div class="dash-dual-track">
                            <span
                                class="is-mint"
                                :style="{ width: `${morningPercent}%` }"
                            />
                            <span
                                class="is-sky"
                                :style="{ width: `${eveningPercent}%` }"
                            />
                        </div>
                    </div>

                    <div class="dash-bar-row">
                        <div class="dash-bar-row__head">
                            <span class="dash-bar-row__label">
                                New vs Follow-Up
                            </span>
                            <small>
                                {{ props.visitTypeSplit?.newVisits ?? 0 }} New ·
                                {{
                                    props.visitTypeSplit?.followUpVisits ?? 0
                                }}
                                Follow-up
                            </small>
                        </div>
                        <div class="dash-dual-track">
                            <span
                                class="is-emerald"
                                :style="{ width: `${newVisitPercent}%` }"
                            />
                            <span
                                class="is-lavender"
                                :style="{ width: `${followUpPercent}%` }"
                            />
                        </div>
                    </div>

                    <p
                        v-if="pendingBalanceTotal > 0"
                        class="dash-inline-note"
                    >
                        {{ formatInr(pendingBalanceTotal) }} pending balance
                        across {{ pendingBalanceCount }}
                        {{ pendingBalanceCount === 1 ? 'bill' : 'bills' }}.
                    </p>
                </div>
            </article>

            <!-- Low Stock Alerts -->
            <article class="dash-card">
                <header class="dash-card__head">
                    <div class="dash-card__title-group">
                        <span class="dash-sq is-amber" aria-hidden="true">
                            <Pill :size="16" :stroke-width="1.85" />
                        </span>
                        <div>
                            <h3 class="dash-card__title dash-card__title--sm">
                                Low Stock Medicines
                            </h3>
                            <p class="dash-card__sub">20 or fewer units left</p>
                        </div>
                    </div>
                    <Link :href="medicines().url" class="dash-text-link">
                        <span>Manage</span>
                        <ArrowUpRight :size="13" :stroke-width="1.9" />
                    </Link>
                </header>

                <div
                    v-if="props.lowStockMedicines.length > 0"
                    class="dash-stock-list"
                >
                    <Link
                        v-for="item in props.lowStockMedicines.slice(0, 5)"
                        :key="item.id"
                        :href="medicines().url"
                        class="dash-stock-row"
                    >
                        <div class="dash-stock-row__copy">
                            <strong>{{ item.name }}</strong>
                            <small>
                                {{
                                    [item.category, item.size]
                                        .filter(Boolean)
                                        .join(' · ') || 'Standard'
                                }}
                            </small>
                        </div>
                        <span
                            class="dash-status-pill"
                            :class="
                                item.quantity <= 5 ? 'is-rose' : 'is-amber'
                            "
                        >
                            {{
                                item.quantity <= 0
                                    ? 'Out'
                                    : `${item.quantity} left`
                            }}
                        </span>
                    </Link>
                </div>

                <div v-else class="dash-empty-box">
                    <CheckCircle2 :size="17" :stroke-width="1.75" />
                    <span>All medicine stock levels are healthy.</span>
                </div>
            </article>
        </section>

        <!-- Quiet Collapsible Live Broadcast / Reverb Status Strip -->
        <section
            class="dash-telemetry"
            aria-label="Live Echo and Reverb broadcasting status"
        >
            <div class="dash-telemetry__bar">
                <button
                    type="button"
                    class="dash-telemetry__toggle"
                    @click="showTelemetryDetails = !showTelemetryDetails"
                >
                    <span
                        class="dash-telemetry__dot"
                        :class="
                            broadcastMetrics?.status === 'online'
                                ? 'is-online'
                                : broadcastMetrics?.status === 'offline'
                                  ? 'is-offline'
                                  : 'is-muted'
                        "
                        aria-hidden="true"
                    />
                    <WifiOff
                        v-if="broadcastMetrics?.status === 'offline'"
                        :size="14"
                        :stroke-width="1.8"
                    />
                    <Radio v-else :size="14" :stroke-width="1.8" />
                    <strong>
                        {{
                            isLoadingBroadcastMetrics && !broadcastMetrics
                                ? 'Checking Reverb...'
                                : broadcastMetrics?.status === 'online'
                                  ? 'Live Sync Online'
                                  : broadcastMetrics?.status === 'offline'
                                    ? 'Live Sync Offline'
                                    : 'Live Sync Disabled'
                        }}
                    </strong>
                    <span class="dash-telemetry__meta">
                        <Smartphone :size="12" />
                        {{ broadcastMetrics?.connections ?? '—' }} clients ·
                        <Activity :size="12" />
                        {{ broadcastMetrics?.activeChannels ?? '—' }} channels ·
                        {{ broadcastMetrics?.totalSubscriptions ?? '—' }} subs
                    </span>
                    <ChevronDown
                        :size="14"
                        class="dash-telemetry__caret"
                        :class="{ 'is-open': showTelemetryDetails }"
                    />
                </button>

                <button
                    type="button"
                    class="dash-outline-pill"
                    :disabled="isLoadingBroadcastMetrics"
                    @click="fetchBroadcastMetrics"
                >
                    <RefreshCw
                        :size="12"
                        :class="{ 'is-spin': isLoadingBroadcastMetrics }"
                    />
                    <span>Refresh</span>
                </button>
            </div>

            <div
                v-if="showTelemetryDetails"
                class="dash-telemetry__details"
            >
                <template
                    v-if="
                        broadcastMetrics?.status === 'online' &&
                        broadcastMetrics.channels.length > 0
                    "
                >
                    <span
                        v-for="ch in broadcastMetrics.channels"
                        :key="ch.name"
                        class="dash-ch-pill"
                        :title="ch.name"
                    >
                        <span class="dash-telemetry__dot is-online" />
                        <span>{{ ch.label }}</span>
                        <strong>{{ ch.subscribers }}</strong>
                    </span>
                </template>
                <span
                    v-else-if="broadcastMetrics?.message"
                    class="dash-muted-text"
                >
                    {{ broadcastMetrics.message }}
                </span>
                <span v-else class="dash-muted-text">
                    No active WebSocket channel listeners right now.
                    <template v-if="broadcastMetrics?.checkedAt">
                        Checked at {{ broadcastMetrics.checkedAt }} IST.
                    </template>
                </span>
            </div>
        </section>
    </div>
</template>

<style scoped>
/* =========================================================================
   Airy Pastel Aurora Doctor Dashboard
   ========================================================================= */
.aurora-dash {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

/* Pastel Icon Squircles */
.dash-sq {
    width: 34px;
    height: 34px;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.dash-sq.is-sky {
    background: #e8f4fd;
    color: #0284c7;
}

.dash-sq.is-mint {
    background: #e6f7f1;
    color: #0b6e5c;
}

.dash-sq.is-rose {
    background: #feeeed;
    color: #dc2626;
}

.dash-sq.is-lavender {
    background: #f1ecfe;
    color: #7c3aed;
}

.dash-sq.is-amber {
    background: #fef6df;
    color: #b45309;
}

:global(html.app-dark .dash-sq.is-sky) {
    background: rgba(2, 132, 199, 0.16);
    color: #38bdf8;
}

:global(html.app-dark .dash-sq.is-mint) {
    background: rgba(30, 196, 165, 0.16);
    color: #2dd4bf;
}

:global(html.app-dark .dash-sq.is-rose) {
    background: rgba(220, 38, 38, 0.16);
    color: #f87171;
}

:global(html.app-dark .dash-sq.is-lavender) {
    background: rgba(124, 58, 237, 0.18);
    color: #a78bfa;
}

:global(html.app-dark .dash-sq.is-amber) {
    background: rgba(217, 119, 6, 0.18);
    color: #fbbf24;
}

/* Greeting Hero */
.dash-hero {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 18px;
    flex-wrap: wrap;
    padding: 6px 2px 4px;
}

.dash-hero__copy {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.dash-hero__date {
    margin: 0;
    font-size: 0.85rem;
    font-weight: 500;
    color: var(--mc-ink-2, #4c5b61);
}

.dash-hero__title {
    margin: 0;
    font-size: clamp(1.95rem, 3.2vw, 2.55rem);
    font-weight: 600;
    letter-spacing: -0.035em;
    line-height: 1.1;
    color: var(--mc-ink, #11181c);
}

.dash-hero__sub {
    margin: 2px 0 0;
    font-size: 0.94rem;
    color: var(--mc-ink-2, #4c5b61);
}

.dash-hero__actions {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.dash-pill-btn {
    height: 38px;
    padding: 0 16px;
    border-radius: 999px;
    font-size: 0.83rem;
    font-weight: 600;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    white-space: nowrap;
    transition:
        background-color 0.15s ease,
        border-color 0.15s ease,
        transform 0.15s ease,
        box-shadow 0.15s ease;
}

.dash-pill-btn:hover {
    transform: translateY(-1px);
}

.dash-pill-btn--ghost {
    background-color: var(--mc-glass-bg, rgba(255, 255, 255, 0.46));
    background-image: var(--mc-glass-sheen);
    border: 1px solid var(--mc-glass-border, rgba(255, 255, 255, 0.86));
    color: var(--mc-ink, #11181c);
    box-shadow: var(--mc-glass-shadow, 0 10px 36px -12px rgba(15, 23, 26, 0.09));
}

.dash-pill-btn--ghost:hover {
    background-color: var(--mc-glass-bg-strong, rgba(255, 255, 255, 0.68));
    box-shadow: var(--mc-glass-shadow-hover, var(--mc-glass-shadow));
}

.dash-pill-btn--dark {
    background: var(--mc-pill-dark, #141c1f);
    border: 1px solid transparent;
    color: var(--mc-pill-dark-ink, #ffffff);
    box-shadow: 0 8px 18px -10px rgba(15, 23, 26, 0.4);
}

.dash-pill-btn--dark:hover {
    opacity: 0.92;
}

/* 3-Column KPI Strip */
.dash-kpis {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
}

.dash-kpi {
    display: flex;
    flex-direction: column;
    gap: 14px;
    padding: 20px 22px;
    border-radius: var(--mc-radius-card, 20px);
    border: 1px solid var(--mc-glass-border, rgba(255, 255, 255, 0.86));
    background-color: var(--mc-glass-bg, rgba(255, 255, 255, 0.46));
    background-image: var(--mc-glass-sheen);
    box-shadow: var(
        --mc-glass-shadow,
        0 10px 36px -12px rgba(15, 23, 26, 0.09),
        0 2px 10px -4px rgba(15, 23, 26, 0.05),
        inset 0 1px 0 rgba(255, 255, 255, 0.96),
        inset 0 0 0 1px rgba(255, 255, 255, 0.38)
    );
    text-decoration: none;
    color: inherit;
    transition:
        transform 0.18s ease,
        background-color 0.18s ease,
        border-color 0.18s ease,
        box-shadow 0.18s ease;
}

.dash-kpi:hover {
    transform: translateY(-2px);
    background-color: var(--mc-glass-bg-strong, rgba(255, 255, 255, 0.68));
    border-color: var(--mc-glass-border, rgba(255, 255, 255, 0.96));
    box-shadow: var(
        --mc-glass-shadow-hover,
        0 16px 42px -14px rgba(15, 23, 26, 0.14),
        inset 0 1px 0 rgba(255, 255, 255, 1)
    );
}

.dash-kpi__head {
    display: flex;
    align-items: center;
    gap: 11px;
}

.dash-kpi__label {
    font-size: 0.9rem;
    font-weight: 500;
    color: var(--mc-ink, #11181c);
}

.dash-kpi__metric {
    display: flex;
    align-items: baseline;
    gap: 10px;
    flex-wrap: wrap;
}

.dash-kpi__metric strong {
    font-size: clamp(2.1rem, 2.8vw, 2.55rem);
    font-weight: 500;
    letter-spacing: -0.04em;
    line-height: 1;
    color: var(--mc-ink, #11181c);
    font-variant-numeric: tabular-nums;
}

.dash-kpi__metric span {
    font-size: 0.88rem;
    color: var(--mc-ink-2, #4c5b61);
}

.dash-kpi__foot {
    margin: 0;
    font-size: 0.82rem;
    color: var(--mc-ink-2, #4c5b61);
    line-height: 1.4;
}

/* Main 2-Column Grid (1.65fr / 1fr) */
.dash-main-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.65fr) minmax(320px, 1fr);
    gap: 18px;
    align-items: start;
}

.dash-left-col {
    display: flex;
    flex-direction: column;
    gap: 18px;
    min-width: 0;
}

.dash-card {
    border-radius: var(--mc-radius-card, 20px);
    border: 1px solid var(--mc-glass-border, rgba(255, 255, 255, 0.86));
    background-color: var(--mc-glass-bg, rgba(255, 255, 255, 0.46));
    background-image: var(--mc-glass-sheen);
    box-shadow: var(
        --mc-glass-shadow,
        0 10px 36px -12px rgba(15, 23, 26, 0.09),
        0 2px 10px -4px rgba(15, 23, 26, 0.05),
        inset 0 1px 0 rgba(255, 255, 255, 0.96),
        inset 0 0 0 1px rgba(255, 255, 255, 0.38)
    );
    padding: 20px 22px;
    display: flex;
    flex-direction: column;
    gap: 16px;
    min-width: 0;
}

.dash-card__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}

.dash-card__title-group {
    display: flex;
    align-items: center;
    gap: 11px;
    min-width: 0;
}

.dash-card__title {
    margin: 0;
    font-size: 1rem;
    font-weight: 600;
    letter-spacing: -0.02em;
    color: var(--mc-ink, #11181c);
}

.dash-card__title--sm {
    font-size: 0.94rem;
}

.dash-card__sub {
    margin: 1px 0 0;
    font-size: 0.76rem;
    color: var(--mc-ink-3, #7b8a90);
}

.dash-card__total {
    font-size: 0.95rem;
    font-weight: 700;
    color: var(--mc-ink, #11181c);
    font-variant-numeric: tabular-nums;
}

/* Segmented Pills */
.dash-seg-pill {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    padding: 3px;
    border-radius: 999px;
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
}

.dash-seg-pill__btn {
    height: 30px;
    padding: 0 13px;
    border-radius: 999px;
    border: none;
    background: transparent;
    color: var(--mc-ink-2, #4c5b61);
    font-family: inherit;
    font-size: 0.78rem;
    font-weight: 600;
    cursor: pointer;
    transition:
        background-color 0.15s ease,
        color 0.15s ease,
        box-shadow 0.15s ease;
}

.dash-seg-pill--sm .dash-seg-pill__btn {
    height: 28px;
    padding: 0 11px;
    font-size: 0.75rem;
}

.dash-seg-pill__btn.is-active {
    background: var(--mc-surface, #ffffff);
    color: var(--mc-ink, #11181c);
    box-shadow: 0 2px 8px -3px rgba(15, 23, 26, 0.12);
}

/* Feed Toggle (Emerald Active Pill like Preview) */
.dash-feed-toggle {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 3px;
    border-radius: 999px;
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
}

.dash-feed-toggle__btn {
    height: 30px;
    padding: 0 14px;
    border-radius: 999px;
    border: none;
    background: transparent;
    color: var(--mc-ink-2, #4c5b61);
    font-family: inherit;
    font-size: 0.78rem;
    font-weight: 600;
    cursor: pointer;
    transition:
        background-color 0.15s ease,
        color 0.15s ease;
}

.dash-feed-toggle__btn.is-active {
    background: var(--mc-brand, #0b6e5c);
    color: #ffffff;
}

/* Weekly Chart Summary & Spline Stage */
.dash-chart-summary {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
    font-size: 0.8rem;
    color: var(--mc-ink-3, #7b8a90);
    margin-top: -6px;
}

.dash-chart-summary strong {
    color: var(--mc-ink, #11181c);
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}

.dash-dot-sep {
    opacity: 0.5;
}

.dash-spline-wrap {
    position: relative;
    width: 100%;
    padding-top: 4px;
}

.dash-spline-svg {
    width: 100%;
    height: auto;
    display: block;
    overflow: visible;
}

.dash-spline-grid {
    stroke: var(--mc-line, rgba(15, 23, 26, 0.07));
    stroke-width: 1;
}

.dash-spline-stroke {
    stroke: var(--mc-brand, #0b6e5c);
}

.dash-spline-halo {
    fill: rgba(11, 110, 92, 0.16);
}

:global(html.app-dark .dash-spline-halo) {
    fill: rgba(30, 196, 165, 0.22);
}

.dash-spline-dot {
    fill: var(--mc-brand, #0b6e5c);
    stroke: var(--mc-surface, #ffffff);
    stroke-width: 2;
}

.dash-spline-axis {
    font-size: 11px;
    fill: var(--mc-ink-3, #7b8a90);
    font-family: inherit;
}

.dash-spline-axis.is-active {
    fill: var(--mc-ink, #11181c);
    font-weight: 600;
}

.dash-spline-hit {
    cursor: pointer;
}

.dash-spline-tooltip {
    position: absolute;
    transform: translate(-50%, -100%);
    pointer-events: none;
    background: var(--mc-glass-bg-strong, rgba(255, 255, 255, 0.82));
    border: 1px solid var(--mc-glass-border, rgba(255, 255, 255, 0.9));
    border-radius: 999px;
    padding: 5px 12px;
    box-shadow: 0 10px 24px -10px rgba(15, 23, 26, 0.18);
    display: inline-flex;
    align-items: center;
    gap: 6px;
    white-space: nowrap;
    z-index: 4;
}

.dash-spline-tooltip strong {
    font-size: 0.78rem;
    font-weight: 700;
    color: var(--mc-ink, #11181c);
    font-variant-numeric: tabular-nums;
}

.dash-spline-tooltip span {
    font-size: 0.7rem;
    color: var(--mc-ink-3, #7b8a90);
}

.dash-chart-skeleton {
    height: 196px;
    display: flex;
    align-items: center;
}

.dash-skel-wave {
    width: 100%;
    height: 100%;
    border-radius: 14px;
}

.dash-skel-shimmer {
    background: linear-gradient(
        90deg,
        var(--mc-subtle, #f5f7f6) 25%,
        rgba(15, 23, 26, 0.06) 50%,
        var(--mc-subtle, #f5f7f6) 75%
    );
    background-size: 200% 100%;
    animation: dashShimmer 1.4s ease-in-out infinite;
}

@keyframes dashShimmer {
    0% {
        background-position: 200% 0;
    }
    100% {
        background-position: -200% 0;
    }
}

/* Today's Queue Table */
.dash-table-tools {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.dash-inline-search {
    height: 34px;
    width: 178px;
    padding: 0 13px;
    border-radius: 999px;
    border: 1px solid var(--mc-input-border, rgba(15, 23, 26, 0.16));
    background: var(--mc-input-bg, rgba(255, 255, 255, 0.9));
    color: var(--mc-ink, #11181c);
    font-family: inherit;
    font-size: 0.78rem;
    box-shadow:
        0 1px 2px rgba(15, 23, 26, 0.04),
        inset 0 1px 2px rgba(15, 23, 26, 0.03);
    outline: none;
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease,
        box-shadow 0.15s ease;
}

.dash-inline-search::placeholder {
    color: var(--mc-ink-3, #7b8a90);
}

.dash-inline-search:hover {
    border-color: var(--mc-input-border-hover, rgba(15, 23, 26, 0.28));
    background: var(--mc-surface, #ffffff);
}

.dash-inline-search:focus {
    border-color: var(--mc-brand, #0b6e5c);
    background: var(--mc-surface, #ffffff);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--mc-brand, #0b6e5c) 16%, transparent);
}

:global(html.app-dark .dash-inline-search) {
    border-color: var(--mc-input-border, rgba(237, 244, 242, 0.2));
    background: var(--mc-input-bg, rgba(12, 20, 24, 0.8));
}

:global(html.app-dark .dash-inline-search:hover),
:global(html.app-dark .dash-inline-search:focus) {
    background: var(--mc-surface, #11191c);
}

.dash-round-icon {
    width: 34px;
    height: 34px;
    border-radius: 999px;
    border: 1px solid var(--mc-glass-border, rgba(255, 255, 255, 0.82));
    background: var(--mc-glass-bg-subtle, rgba(255, 255, 255, 0.42));
    color: var(--mc-ink-2, #4c5b61);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition:
        background-color 0.14s ease,
        color 0.14s ease,
        border-color 0.14s ease;
}

.dash-round-icon:hover,
.dash-round-icon.is-active {
    background: var(--mc-brand-soft, #e9f7f2);
    border-color: var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
}

.dash-table-scroll {
    width: 100%;
    overflow-x: auto;
}

.dash-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 540px;
}

.dash-table th {
    padding: 8px 10px 10px;
    text-align: left;
    font-size: 0.72rem;
    font-weight: 600;
    color: var(--mc-ink-3, #7b8a90);
    border-bottom: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
}

.dash-table th.is-right,
.dash-table td.is-right {
    text-align: right;
}

.dash-table tbody tr {
    cursor: pointer;
    transition: background-color 0.14s ease;
}

.dash-table tbody tr:hover {
    background: var(--mc-subtle, #f5f7f6);
}

.dash-table td {
    padding: 11px 10px;
    font-size: 0.84rem;
    border-bottom: 1px solid var(--mc-line, rgba(15, 23, 26, 0.05));
    vertical-align: middle;
}

.dash-table tbody tr:last-child td {
    border-bottom: none;
}

.dash-token {
    display: inline-flex;
    align-items: center;
    padding: 3px 9px;
    border-radius: 999px;
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    font-size: 0.76rem;
    font-weight: 700;
    color: var(--mc-ink, #11181c);
    font-variant-numeric: tabular-nums;
}

.dash-patient {
    display: flex;
    align-items: center;
    gap: 10px;
}

.dash-avatar {
    width: 30px;
    height: 30px;
    border-radius: 999px;
    background: #e8f4fd;
    color: #0284c7;
    font-size: 0.68rem;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

:global(html.app-dark .dash-avatar) {
    background: rgba(2, 132, 199, 0.18);
    color: #38bdf8;
}

.dash-patient__copy {
    display: flex;
    flex-direction: column;
    line-height: 1.2;
}

.dash-patient__copy strong {
    font-weight: 600;
    color: var(--mc-ink, #11181c);
}

.dash-patient__copy small {
    font-size: 0.72rem;
    color: var(--mc-ink-3, #7b8a90);
    font-variant-numeric: tabular-nums;
}

.dash-muted-text {
    color: var(--mc-ink-2, #4c5b61);
    font-size: 0.81rem;
}

.dash-row-arrow {
    color: var(--mc-ink-3, #7b8a90);
    display: inline-flex;
}

.dash-card__footer-link {
    display: flex;
    justify-content: flex-end;
    padding-top: 2px;
}

.dash-text-link {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 0.8rem;
    font-weight: 600;
    color: var(--mc-brand, #0b6e5c);
    text-decoration: none;
}

.dash-text-link:hover {
    text-decoration: underline;
}

/* Status Pills */
.dash-status-pill {
    display: inline-flex;
    align-items: center;
    padding: 4px 10px;
    border-radius: 999px;
    font-size: 0.72rem;
    font-weight: 600;
    white-space: nowrap;
}

.dash-status-pill.is-mint {
    background: #e6f7f1;
    color: #0b6e5c;
}

.dash-status-pill.is-amber {
    background: #fef6df;
    color: #b45309;
}

.dash-status-pill.is-rose {
    background: #feeeed;
    color: #dc2626;
}

.dash-status-pill.is-sky {
    background: #e8f4fd;
    color: #0284c7;
}

.dash-status-pill.is-lavender {
    background: #f1ecfe;
    color: #7c3aed;
}

:global(html.app-dark .dash-status-pill.is-mint) {
    background: rgba(30, 196, 165, 0.16);
    color: #2dd4bf;
}

:global(html.app-dark .dash-status-pill.is-amber) {
    background: rgba(217, 119, 6, 0.2);
    color: #fbbf24;
}

:global(html.app-dark .dash-status-pill.is-rose) {
    background: rgba(220, 38, 38, 0.2);
    color: #f87171;
}

:global(html.app-dark .dash-status-pill.is-sky) {
    background: rgba(2, 132, 199, 0.2);
    color: #38bdf8;
}

:global(html.app-dark .dash-status-pill.is-lavender) {
    background: rgba(124, 58, 237, 0.2);
    color: #c4b5fd;
}

/* Right Feed Card */
.dash-feed-list {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.dash-feed-item {
    padding: 15px 16px;
    border-radius: var(--mc-radius-inner, 14px);
    border: 1px solid var(--mc-glass-border, rgba(255, 255, 255, 0.72));
    background: var(--mc-glass-bg-subtle, rgba(255, 255, 255, 0.42));
    display: flex;
    flex-direction: column;
    gap: 11px;
}

.dash-feed-item__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}

.dash-feed-item__head strong {
    font-size: 0.89rem;
    font-weight: 600;
    color: var(--mc-ink, #11181c);
}

.dash-feed-item__head span {
    font-size: 0.72rem;
    color: var(--mc-ink-3, #7b8a90);
    white-space: nowrap;
}

.dash-feed-item__inset {
    margin: 0;
    padding: 10px 12px;
    border-radius: 10px;
    background: var(--mc-glass-bg-subtle, rgba(255, 255, 255, 0.42));
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.06));
    font-size: 0.8rem;
    line-height: 1.45;
    color: var(--mc-ink-2, #4c5b61);
}

.dash-feed-item__foot {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}

.dash-outline-pill {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    height: 30px;
    padding: 0 13px;
    border-radius: 999px;
    border: 1px solid var(--mc-glass-border, rgba(255, 255, 255, 0.82));
    background: var(--mc-glass-bg-strong, rgba(255, 255, 255, 0.74));
    color: var(--mc-ink, #11181c);
    font-family: inherit;
    font-size: 0.75rem;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
    white-space: nowrap;
    transition:
        background-color 0.14s ease,
        border-color 0.14s ease;
}

.dash-outline-pill:hover {
    background: var(--mc-subtle, #f5f7f6);
    border-color: var(--mc-brand-border, #bfe8db);
}

.dash-feed-links {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    padding-top: 6px;
    border-top: 1px solid var(--mc-line, rgba(15, 23, 26, 0.06));
}

.dash-mini-link {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 5px 11px;
    border-radius: 999px;
    background: var(--mc-subtle, #f5f7f6);
    color: var(--mc-ink-2, #4c5b61);
    font-size: 0.74rem;
    font-weight: 600;
    text-decoration: none;
    transition:
        background-color 0.14s ease,
        color 0.14s ease;
}

.dash-mini-link:hover {
    background: var(--mc-brand-soft, #e9f7f2);
    color: var(--mc-brand, #0b6e5c);
}

/* Secondary 3-Column Row */
.dash-secondary-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
}

.dash-stack-list {
    display: flex;
    flex-direction: column;
    gap: 13px;
}

.dash-bar-row {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.dash-bar-row__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    font-size: 0.81rem;
}

.dash-bar-row__label {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-weight: 500;
    color: var(--mc-ink, #11181c);
}

.dash-bar-row__label small,
.dash-bar-row__head small {
    color: var(--mc-ink-3, #7b8a90);
    font-size: 0.74rem;
}

.dash-bar-row__head strong {
    font-weight: 600;
    color: var(--mc-ink, #11181c);
    font-variant-numeric: tabular-nums;
}

.dash-progress {
    height: 7px;
    border-radius: 999px;
    background: var(--mc-subtle, #f5f7f6);
    overflow: hidden;
}

.dash-progress__fill {
    display: block;
    height: 100%;
    border-radius: 999px;
}

.dash-dual-track {
    display: flex;
    gap: 3px;
    height: 8px;
    border-radius: 999px;
    overflow: hidden;
    background: var(--mc-subtle, #f5f7f6);
}

.dash-dual-track .is-mint {
    background: #0b6e5c;
}

.dash-dual-track .is-sky {
    background: #38bdf8;
}

.dash-dual-track .is-emerald {
    background: #10b981;
}

.dash-dual-track .is-lavender {
    background: #8b5cf6;
}

.dash-inline-note {
    margin: 2px 0 0;
    padding: 8px 11px;
    border-radius: 10px;
    background: #fef6df;
    color: #92400e;
    font-size: 0.76rem;
    font-weight: 500;
}

:global(html.app-dark .dash-inline-note) {
    background: rgba(217, 119, 6, 0.16);
    color: #fbbf24;
}

.dash-stock-list {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.dash-stock-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 9px 12px;
    border-radius: 12px;
    background: var(--mc-glass-bg-subtle, rgba(255, 255, 255, 0.42));
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.06));
    text-decoration: none;
    color: inherit;
    transition: background-color 0.14s ease;
}

.dash-stock-row:hover {
    background: var(--mc-brand-soft, #e9f7f2);
}

.dash-stock-row__copy {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.dash-stock-row__copy strong {
    font-size: 0.82rem;
    font-weight: 600;
    color: var(--mc-ink, #11181c);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.dash-stock-row__copy small {
    font-size: 0.72rem;
    color: var(--mc-ink-3, #7b8a90);
}

/* Empty Boxes */
.dash-empty-box {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 22px 16px;
    border-radius: 14px;
    background: var(--mc-glass-bg-subtle, rgba(255, 255, 255, 0.42));
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.06));
    color: var(--mc-ink-3, #7b8a90);
    font-size: 0.82rem;
    text-align: center;
}

.dash-empty-box--tall {
    padding: 36px 18px;
}

.dash-empty-box strong {
    color: var(--mc-ink, #11181c);
    font-size: 0.9rem;
}

/* Quiet Collapsible Reverb Telemetry Strip */
.dash-telemetry {
    border-radius: 16px;
    border: 1px solid var(--mc-glass-border, rgba(255, 255, 255, 0.86));
    background-color: var(--mc-glass-bg, rgba(255, 255, 255, 0.46));
    background-image: var(--mc-glass-sheen);
    box-shadow: var(--mc-glass-shadow, 0 10px 36px -12px rgba(15, 23, 26, 0.09));
    padding: 10px 16px;
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.dash-telemetry__bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}

.dash-telemetry__toggle {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
    border: none;
    background: transparent;
    color: var(--mc-ink-2, #4c5b61);
    font-family: inherit;
    font-size: 0.79rem;
    cursor: pointer;
    padding: 2px 0;
}

.dash-telemetry__toggle strong {
    color: var(--mc-ink, #11181c);
    font-weight: 600;
}

.dash-telemetry__meta {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    color: var(--mc-ink-3, #7b8a90);
    font-size: 0.75rem;
    font-variant-numeric: tabular-nums;
}

.dash-telemetry__dot {
    width: 7px;
    height: 7px;
    border-radius: 999px;
    flex-shrink: 0;
}

.dash-telemetry__dot.is-online {
    background: #10b981;
}

.dash-telemetry__dot.is-offline {
    background: #ef4444;
}

.dash-telemetry__dot.is-muted {
    background: #94a3b8;
}

.dash-telemetry__caret {
    transition: transform 0.18s ease;
    color: var(--mc-ink-3, #7b8a90);
}

.dash-telemetry__caret.is-open {
    transform: rotate(180deg);
}

.dash-telemetry__details {
    display: flex;
    flex-wrap: wrap;
    gap: 7px;
    padding-top: 10px;
    border-top: 1px solid var(--mc-line, rgba(15, 23, 26, 0.06));
}

.dash-ch-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 11px;
    border-radius: 999px;
    background: var(--mc-subtle, #f5f7f6);
    font-size: 0.73rem;
    color: var(--mc-ink-2, #4c5b61);
}

.dash-ch-pill strong {
    color: var(--mc-ink, #11181c);
}

.is-spin {
    animation: dashSpin 0.8s linear infinite;
}

@keyframes dashSpin {
    to {
        transform: rotate(360deg);
    }
}

/* Responsive */
@media (max-width: 1120px) {
    .dash-main-grid {
        grid-template-columns: 1fr;
    }

    .dash-secondary-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 780px) {
    .dash-kpis,
    .dash-secondary-grid {
        grid-template-columns: 1fr;
    }

    .dash-hero {
        align-items: flex-start;
    }
}

@media (max-width: 640px) {
    .dash-card,
    .dash-kpi {
        padding: 16px 16px;
        border-radius: 18px;
    }

    .dash-hero__actions {
        width: 100%;
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
    }

    .dash-pill-btn {
        flex: 0 1 auto;
        height: 36px;
        padding: 0 0.95rem;
        font-size: 0.82rem;
        justify-content: center;
    }

    .dash-inline-search {
        width: 100%;
    }
}
</style>
