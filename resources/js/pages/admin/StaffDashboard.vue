<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { echo, echoIsConfigured, useEchoPublic } from '@laravel/echo-vue';
import {
    AlertCircle,
    ArrowRight,
    ArrowUpRight,
    BellRing,
    Calendar,
    CalendarPlus,
    Check,
    CheckCircle2,
    CheckSquare,
    ClipboardList,
    Clock,
    FileCheck2,
    Flag,
    HeartPulse,
    Lock,
    MonitorCheck,
    Moon,
    PackageCheck,
    Pill,
    PillBottle,
    Plus,
    Sparkles,
    Sun,
    Trash2,
    Truck,
    UserRound,
    Users,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import Button from 'primevue/button';
import InputText from 'primevue/inputtext';
import Tag from 'primevue/tag';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import {
    destroy as destroyTodoAction,
    store as storeTodoAction,
    update as updateTodoAction,
} from '@/actions/App/Http/Controllers/Admin/StaffTodoController';
import InputError from '@/components/InputError.vue';
import { booking, dashboard } from '@/routes';
import {
    bookingSettings,
    courierParcels,
    followUpReminders,
    medicalCertificates,
    medicines,
    medicineTracking,
    patients,
    vitalsTracking,
} from '@/routes/admin';
import { book as bookAppointmentRoute } from '@/routes/admin/appointments';
import { book as bookMedicineRoute } from '@/routes/admin/medicine-bookings';

type QueueWorkItem = {
    id: number;
    token: string;
    patientName: string;
    session: string;
    status: string;
    isOnHold: boolean;
    needsVitals: boolean;
    reason: string | null;
};

type VitalsWorkItem = {
    id: number;
    token: string;
    patientName: string;
    session: string;
    status: string;
};

type PharmacyWorkItem = {
    key: string;
    kind: 'appointment' | 'medicine_booking';
    recordId: number;
    patientName: string;
    badge: string;
    detail: string;
    daysPrescription: number | null;
};

type MedicineRequestItem = {
    id: number;
    patientName: string;
    fulfillmentLabel: string;
    requestedDays: number | null;
    submittedLabel: string;
    isOverdue: boolean;
};

type CourierParcelItem = {
    id: number;
    patientName: string;
    status: string;
    statusLabel: string;
    dateLabel: string;
};

type FollowUpWorkItem = {
    key: string;
    patientName: string;
    sourceLabel: string;
    phone: string | null;
};

type LowStockWorkItem = {
    id: number;
    name: string;
    category: string | null;
    size: string | null;
    isOutOfStock: boolean;
};

type StaffTodoItem = {
    id: number;
    title: string;
    notes: string | null;
    priority: 'normal' | 'high';
    isShared: boolean;
    isCompleted: boolean;
    dueDate: string | null;
    dueDateLabel: string | null;
    isOverdue: boolean;
    isDueToday: boolean;
    ownerName: string;
    isMine: boolean;
    completedByName: string | null;
    completedAtLabel: string | null;
};

type SessionTimingSlot = {
    hours: string | null;
    closed: boolean;
};

type WorkTab = 'all' | 'queue' | 'vitals' | 'pharmacy' | 'logistics';
type TodoTab = 'pending' | 'team' | 'done';

const props = withDefaults(
    defineProps<{
        staff: {
            name: string;
            roles: string[];
            canManagePatients: boolean;
            canManageStaff: boolean;
        };
        today: string;
        todayLabel: string;
        shortDateLabel: string;
        activeSession: string;
        sessionTimings?: {
            morning: SessionTimingSlot;
            evening: SessionTimingSlot;
        };
        pendingWork: {
            consultationQueue: QueueWorkItem[];
            vitalsPending: VitalsWorkItem[];
            pharmacyQueue: PharmacyWorkItem[];
            medicineRequests: MedicineRequestItem[];
            courierParcels: CourierParcelItem[];
            followUpsDueToday: FollowUpWorkItem[];
            lowStockMedicines: LowStockWorkItem[];
            hasMore: {
                consultationQueue: boolean;
                vitalsPending: boolean;
                pharmacyQueue: boolean;
                medicineRequests: boolean;
                courierParcels: boolean;
                followUpsDueToday: boolean;
            };
        };
        todos?: StaffTodoItem[];
    }>(),
    {
        sessionTimings: () => ({
            morning: { hours: null, closed: false },
            evening: { hours: null, closed: false },
        }),
        todos: () => [],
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
const currentIstTime = ref('');
let isPageActive = true;
let refreshTimer: ReturnType<typeof setTimeout> | null = null;
let clockInterval: ReturnType<typeof setInterval> | null = null;

function updateClock(): void {
    currentIstTime.value = new Intl.DateTimeFormat('en-IN', {
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
        timeZone: 'Asia/Kolkata',
    }).format(new Date());
}

function scheduleRefresh(): void {
    if (!isPageActive) {
        return;
    }

    if (refreshTimer) {
        clearTimeout(refreshTimer);
    }

    refreshTimer = setTimeout(() => {
        if (!isPageActive) {
            return;
        }

        router.reload({
            only: ['pendingWork', 'todos', 'activeSession', 'sessionTimings'],
        });
    }, 550);
}

let subscribedMedicineChannel = false;

useEchoPublic('live-queue', 'QueueUpdated', () => {
    scheduleRefresh();
});

if (echoIsConfigured()) {
    try {
        echo()
            .private('admin.medicine-bookings')
            .listen('MedicineBookingUpdated', () => {
                scheduleRefresh();
            });
        subscribedMedicineChannel = true;
    } catch {
        subscribedMedicineChannel = false;
    }
}

onMounted(() => {
    canTeleportActions.value = Boolean(
        document.getElementById('admin-header-actions'),
    );
    updateClock();
    clockInterval = setInterval(updateClock, 30000);
});

onBeforeUnmount(() => {
    isPageActive = false;

    if (subscribedMedicineChannel && echoIsConfigured()) {
        try {
            echo().leave('admin.medicine-bookings');
        } catch {
            // Ignore Echo disconnect cleanup errors.
        }
    }

    if (refreshTimer) {
        clearTimeout(refreshTimer);
        refreshTimer = null;
    }

    if (clockInterval) {
        clearInterval(clockInterval);
        clockInterval = null;
    }
});

const greetingText = computed<string>(() => {
    const hour = Number(
        new Intl.DateTimeFormat('en-IN', {
            hour: 'numeric',
            hour12: false,
            timeZone: 'Asia/Kolkata',
        }).format(new Date()),
    );

    if (hour < 12) {
        return 'Good Morning';
    }

    if (hour < 17) {
        return 'Good Afternoon';
    }

    return 'Good Evening';
});

const staffFirstName = computed<string>(() => {
    const first = props.staff.name.trim().split(/\s+/)[0];

    return first || 'Team';
});

function patientInitials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);

    if (parts.length === 0) {
        return 'PT';
    }

    if (parts.length === 1) {
        return parts[0].slice(0, 2).toUpperCase();
    }

    return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase();
}

const hasAnyPendingWork = computed<boolean>(
    () =>
        props.pendingWork.consultationQueue.length > 0 ||
        props.pendingWork.vitalsPending.length > 0 ||
        props.pendingWork.pharmacyQueue.length > 0 ||
        props.pendingWork.medicineRequests.length > 0 ||
        props.pendingWork.courierParcels.length > 0 ||
        props.pendingWork.followUpsDueToday.length > 0 ||
        props.pendingWork.lowStockMedicines.length > 0,
);

type SpotlightWork = {
    eyebrow: string;
    title: string;
    meta: string;
    badge: string;
    ctaLabel: string;
    href: string;
    tone: 'teal' | 'violet' | 'amber' | 'emerald';
};

const upNextSpotlight = computed<SpotlightWork | null>(() => {
    if (!props.staff.canManagePatients) {
        return null;
    }

    const nextWaiting =
        props.pendingWork.consultationQueue.find((q) => !q.isOnHold) ??
        props.pendingWork.consultationQueue[0];

    if (nextWaiting) {
        return {
            eyebrow: nextWaiting.isOnHold
                ? 'On Hold in Queue'
                : 'Up Next at Desk',
            title: nextWaiting.patientName,
            meta: `Token #${nextWaiting.token} · ${nextWaiting.session}${nextWaiting.needsVitals ? ' · Vitals pending' : ''}`,
            badge: nextWaiting.status,
            ctaLabel: 'Open Desk',
            href: booking().url,
            tone: 'teal',
        };
    }

    const nextPharmacy = props.pendingWork.pharmacyQueue[0];

    if (nextPharmacy) {
        return {
            eyebrow: 'Ready at Pharmacy',
            title: nextPharmacy.patientName,
            meta: `${nextPharmacy.badge} · ${nextPharmacy.detail}`,
            badge: 'Dispense',
            ctaLabel: 'Open Tracking',
            href: pharmacyItemHref(nextPharmacy),
            tone: 'violet',
        };
    }

    const nextRequest = props.pendingWork.medicineRequests[0];

    if (nextRequest) {
        return {
            eyebrow: 'Medicine Request',
            title: nextRequest.patientName,
            meta: `${nextRequest.fulfillmentLabel} · Requested ${nextRequest.submittedLabel}`,
            badge: nextRequest.isOverdue ? 'Priority' : 'Pending',
            ctaLabel: 'Review Request',
            href: booking({ query: { tab: 'medicines' } }).url,
            tone: 'amber',
        };
    }

    return null;
});

type WorkLaneCard = {
    key: string;
    title: string;
    subtitle: string;
    statusText: string;
    hasPending: boolean;
    href: string;
    icon: LucideIcon;
    tone: 'teal' | 'sky' | 'violet' | 'amber' | 'rose' | 'emerald';
};

const workLanes = computed<WorkLaneCard[]>(() => [
    {
        key: 'desk',
        title: 'Booking Desk',
        subtitle: 'Waiting & on-hold',
        statusText:
            props.pendingWork.consultationQueue.length > 0
                ? 'In Queue'
                : 'All Clear',
        hasPending: props.pendingWork.consultationQueue.length > 0,
        href: booking().url,
        icon: MonitorCheck,
        tone: 'teal',
    },
    {
        key: 'vitals',
        title: 'Vitals Tracking',
        subtitle: 'Check-in vitals',
        statusText:
            props.pendingWork.vitalsPending.length > 0
                ? 'Needs Vitals'
                : 'All Clear',
        hasPending: props.pendingWork.vitalsPending.length > 0,
        href: vitalsTracking().url,
        icon: HeartPulse,
        tone: 'rose',
    },
    {
        key: 'pharmacy',
        title: 'Medicine Tracking',
        subtitle: 'Counter dispensing',
        statusText:
            props.pendingWork.pharmacyQueue.length > 0
                ? 'Ready Now'
                : 'All Clear',
        hasPending: props.pendingWork.pharmacyQueue.length > 0,
        href: medicineTracking().url,
        icon: PackageCheck,
        tone: 'violet',
    },
    {
        key: 'requests',
        title: 'Med Requests',
        subtitle: 'Doctor review',
        statusText:
            props.pendingWork.medicineRequests.length > 0
                ? 'Needs Review'
                : 'All Clear',
        hasPending: props.pendingWork.medicineRequests.length > 0,
        href: booking({ query: { tab: 'medicines' } }).url,
        icon: PillBottle,
        tone: 'amber',
    },
    {
        key: 'parcels',
        title: 'Courier Parcels',
        subtitle: 'Pack & dispatch',
        statusText:
            props.pendingWork.courierParcels.length > 0
                ? 'To Dispatch'
                : 'All Clear',
        hasPending: props.pendingWork.courierParcels.length > 0,
        href: courierParcels().url,
        icon: Truck,
        tone: 'sky',
    },
    {
        key: 'followups',
        title: 'Follow-Ups',
        subtitle: 'Reminders today',
        statusText:
            props.pendingWork.followUpsDueToday.length > 0
                ? 'Due Today'
                : 'All Clear',
        hasPending: props.pendingWork.followUpsDueToday.length > 0,
        href: followUpReminders().url,
        icon: BellRing,
        tone: 'emerald',
    },
]);

const activeWorkTab = ref<WorkTab>('all');

const hasQueueWork = computed(
    () => props.pendingWork.consultationQueue.length > 0,
);
const hasVitalsWork = computed(
    () => props.pendingWork.vitalsPending.length > 0,
);
const hasPharmacyWork = computed(
    () =>
        props.pendingWork.pharmacyQueue.length > 0 ||
        props.pendingWork.medicineRequests.length > 0 ||
        props.pendingWork.lowStockMedicines.length > 0,
);
const hasLogisticsWork = computed(
    () =>
        props.pendingWork.courierParcels.length > 0 ||
        props.pendingWork.followUpsDueToday.length > 0,
);

const showQueueSection = computed<boolean>(
    () =>
        (activeWorkTab.value === 'all' || activeWorkTab.value === 'queue') &&
        props.pendingWork.consultationQueue.length > 0,
);

const showVitalsSection = computed<boolean>(
    () =>
        (activeWorkTab.value === 'all' || activeWorkTab.value === 'vitals') &&
        props.pendingWork.vitalsPending.length > 0,
);

const showPharmacySection = computed<boolean>(
    () =>
        (activeWorkTab.value === 'all' || activeWorkTab.value === 'pharmacy') &&
        props.pendingWork.pharmacyQueue.length > 0,
);

const showRequestsSection = computed<boolean>(
    () =>
        (activeWorkTab.value === 'all' || activeWorkTab.value === 'pharmacy') &&
        props.pendingWork.medicineRequests.length > 0,
);

const showParcelsSection = computed<boolean>(
    () =>
        (activeWorkTab.value === 'all' ||
            activeWorkTab.value === 'logistics') &&
        props.pendingWork.courierParcels.length > 0,
);

const showFollowUpsSection = computed<boolean>(
    () =>
        (activeWorkTab.value === 'all' ||
            activeWorkTab.value === 'logistics') &&
        props.pendingWork.followUpsDueToday.length > 0,
);

const showLowStockSection = computed<boolean>(
    () =>
        (activeWorkTab.value === 'all' ||
            activeWorkTab.value === 'pharmacy' ||
            activeWorkTab.value === 'logistics') &&
        props.pendingWork.lowStockMedicines.length > 0,
);

const activeTabHasItems = computed<boolean>(
    () =>
        showQueueSection.value ||
        showVitalsSection.value ||
        showPharmacySection.value ||
        showRequestsSection.value ||
        showParcelsSection.value ||
        showFollowUpsSection.value ||
        showLowStockSection.value,
);

function pharmacyItemHref(item: PharmacyWorkItem): string {
    if (item.kind === 'medicine_booking') {
        return medicineTracking({
            query: { tab: 'bookings', booking: item.recordId },
        }).url;
    }

    return medicineTracking({ query: { selected: item.recordId } }).url;
}

// =========================================================================
// PERSONAL & TEAM TO-DO CHECKLIST
// =========================================================================
const activeTodoTab = ref<TodoTab>('pending');
const showNoteInput = ref(false);
const busyTodoIds = ref<number[]>([]);

const todoForm = useForm({
    title: '',
    notes: '',
    priority: 'normal' as 'normal' | 'high',
    is_shared: false,
    due_date: '' as string,
});

const quickTodoTemplates = [
    'Confirm courier addresses for today',
    'Check low-stock medicines for reorder',
    'Follow up with on-hold patients',
    'Verify tomorrow morning slot schedule',
];

const tomorrowIso = computed<string>(() => {
    const [year, month, day] = props.today.split('-').map(Number);

    if (!year || !month || !day) {
        return '';
    }

    const next = new Date(year, month - 1, day + 1);
    const yyyy = next.getFullYear();
    const mm = String(next.getMonth() + 1).padStart(2, '0');
    const dd = String(next.getDate()).padStart(2, '0');

    return `${yyyy}-${mm}-${dd}`;
});

function setDuePreset(preset: 'none' | 'today' | 'tomorrow'): void {
    if (preset === 'today') {
        todoForm.due_date = props.today;
    } else if (preset === 'tomorrow') {
        todoForm.due_date = tomorrowIso.value;
    } else {
        todoForm.due_date = '';
    }
}

function applyTodoTemplate(text: string): void {
    todoForm.title = text;
}

function submitTodo(): void {
    if (!todoForm.title.trim() || todoForm.processing) {
        return;
    }

    todoForm.post(storeTodoAction().url, {
        preserveScroll: true,
        onSuccess: () => {
            todoForm.reset('title', 'notes', 'due_date');
            todoForm.priority = 'normal';
            showNoteInput.value = false;

            if (activeTodoTab.value === 'done') {
                activeTodoTab.value = 'pending';
            }
        },
    });
}

function patchTodo(
    todo: StaffTodoItem,
    payload: { is_completed?: boolean; priority?: 'normal' | 'high' },
): void {
    if (busyTodoIds.value.includes(todo.id)) {
        return;
    }

    busyTodoIds.value = [...busyTodoIds.value, todo.id];
    router.patch(updateTodoAction(todo.id).url, payload, {
        preserveScroll: true,
        onFinish: () => {
            busyTodoIds.value = busyTodoIds.value.filter(
                (id) => id !== todo.id,
            );
        },
    });
}

function toggleTodo(todo: StaffTodoItem): void {
    patchTodo(todo, { is_completed: !todo.isCompleted });
}

function toggleTodoPriority(todo: StaffTodoItem): void {
    patchTodo(todo, {
        priority: todo.priority === 'high' ? 'normal' : 'high',
    });
}

function deleteTodo(todo: StaffTodoItem): void {
    if (busyTodoIds.value.includes(todo.id)) {
        return;
    }

    busyTodoIds.value = [...busyTodoIds.value, todo.id];
    router.delete(destroyTodoAction(todo.id).url, {
        preserveScroll: true,
        onFinish: () => {
            busyTodoIds.value = busyTodoIds.value.filter(
                (id) => id !== todo.id,
            );
        },
    });
}

const filteredTodos = computed<StaffTodoItem[]>(() => {
    if (activeTodoTab.value === 'done') {
        return props.todos.filter((t) => t.isCompleted);
    }

    if (activeTodoTab.value === 'team') {
        return props.todos.filter((t) => !t.isCompleted && t.isShared);
    }

    return props.todos.filter((t) => !t.isCompleted);
});

const hasPendingTodos = computed<boolean>(() =>
    props.todos.some((t) => !t.isCompleted),
);

const hasTeamTodos = computed<boolean>(() =>
    props.todos.some((t) => !t.isCompleted && t.isShared),
);
</script>

<template>
    <div class="page-grid staff-dashboard-page">
        <Head title="Staff Workspace" />

        <!-- Teleported Header Actions -->
        <Teleport v-if="canTeleportActions" to="#admin-header-actions">
            <div class="staff-header-actions">
                <span class="staff-shift-pill">
                    <span
                        class="staff-shift-pill__dot"
                        aria-hidden="true"
                    ></span>
                    <span>
                        {{ props.activeSession }} · {{ props.shortDateLabel }}
                    </span>
                </span>
                <template v-if="props.staff.canManagePatients">
                    <Button
                        type="button"
                        label="Book Appointment"
                        severity="secondary"
                        outlined
                        size="small"
                        class="staff-action-btn"
                        @click="router.visit(bookAppointmentRoute().url)"
                    >
                        <template #icon>
                            <span class="staff-btn-icon" aria-hidden="true">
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
                        class="staff-action-btn"
                        @click="router.visit(bookMedicineRoute().url)"
                    >
                        <template #icon>
                            <span class="staff-btn-icon" aria-hidden="true">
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
                        class="staff-action-btn"
                        @click="router.visit(booking().url)"
                    >
                        <template #icon>
                            <span class="staff-btn-icon" aria-hidden="true">
                                <MonitorCheck
                                    :size="15"
                                    :stroke-width="2"
                                    :absolute-stroke-width="true"
                                />
                            </span>
                        </template>
                    </Button>
                </template>
            </div>
        </Teleport>

        <!-- Executive Shift Hero + Live "Up Next" Spotlight -->
        <section class="staff-hero">
            <div class="staff-hero__left">
                <div class="staff-hero__meta-row">
                    <span class="staff-session-chip">
                        <span class="staff-inline-icon" aria-hidden="true">
                            <Sun
                                v-if="props.activeSession === 'Morning'"
                                :size="14"
                                :stroke-width="2.1"
                                :absolute-stroke-width="true"
                            />
                            <Moon
                                v-else
                                :size="14"
                                :stroke-width="2.1"
                                :absolute-stroke-width="true"
                            />
                        </span>
                        <span>{{ props.activeSession }} Session</span>
                    </span>
                    <span v-if="currentIstTime" class="staff-clock-pill">
                        <span class="staff-inline-icon" aria-hidden="true">
                            <Clock
                                :size="12"
                                :stroke-width="2.2"
                                :absolute-stroke-width="true"
                            />
                        </span>
                        <span>{{ currentIstTime }} IST</span>
                    </span>
                    <span class="staff-date-text">{{ props.todayLabel }}</span>
                    <span
                        v-for="role in props.staff.roles"
                        :key="role"
                        class="staff-role-pill"
                    >
                        {{ role }}
                    </span>
                </div>

                <h2 class="staff-hero__title">
                    {{ greetingText }}, {{ staffFirstName }}
                </h2>
                <p class="staff-hero__subtitle">
                    <template v-if="hasAnyPendingWork || hasPendingTodos">
                        Your live shift board is ready. Handle the next pending
                        patient or order below and keep your checklist moving.
                    </template>
                    <template v-else>
                        Everything is clear across the clinic right now — no
                        pending queues or open shift to-dos.
                    </template>
                </p>

                <div
                    v-if="props.staff.canManagePatients"
                    class="staff-shortcut-strip"
                >
                    <Link :href="patients().url" class="staff-shortcut-pill">
                        <span class="staff-inline-icon" aria-hidden="true">
                            <UserRound
                                :size="14"
                                :stroke-width="2"
                                :absolute-stroke-width="true"
                            />
                        </span>
                        <span>Patients</span>
                    </Link>
                    <Link
                        :href="medicalCertificates().url"
                        class="staff-shortcut-pill"
                    >
                        <span class="staff-inline-icon" aria-hidden="true">
                            <FileCheck2
                                :size="14"
                                :stroke-width="2"
                                :absolute-stroke-width="true"
                            />
                        </span>
                        <span>Certificates</span>
                    </Link>
                    <Link
                        :href="courierParcels().url"
                        class="staff-shortcut-pill"
                    >
                        <span class="staff-inline-icon" aria-hidden="true">
                            <Truck
                                :size="14"
                                :stroke-width="2"
                                :absolute-stroke-width="true"
                            />
                        </span>
                        <span>Parcels</span>
                    </Link>
                    <Link :href="medicines().url" class="staff-shortcut-pill">
                        <span class="staff-inline-icon" aria-hidden="true">
                            <Pill
                                :size="14"
                                :stroke-width="2"
                                :absolute-stroke-width="true"
                            />
                        </span>
                        <span>Inventory</span>
                    </Link>
                </div>
            </div>

            <!-- Live Spotlight Card -->
            <div v-if="props.staff.canManagePatients" class="staff-hero__right">
                <Link
                    v-if="upNextSpotlight"
                    :href="upNextSpotlight.href"
                    class="staff-spotlight"
                    :class="`is-${upNextSpotlight.tone}`"
                >
                    <div class="staff-spotlight__top">
                        <span class="staff-spotlight__eyebrow">
                            <span class="staff-spotlight__pulse"></span>
                            <span>{{ upNextSpotlight.eyebrow }}</span>
                        </span>
                        <span class="staff-spotlight__badge">
                            {{ upNextSpotlight.badge }}
                        </span>
                    </div>
                    <strong class="staff-spotlight__title">
                        {{ upNextSpotlight.title }}
                    </strong>
                    <span class="staff-spotlight__meta">
                        {{ upNextSpotlight.meta }}
                    </span>
                    <span class="staff-spotlight__cta">
                        <span>{{ upNextSpotlight.ctaLabel }}</span>
                        <span class="staff-inline-icon" aria-hidden="true">
                            <ArrowRight
                                :size="14"
                                :stroke-width="2.3"
                                :absolute-stroke-width="true"
                            />
                        </span>
                    </span>
                </Link>

                <div v-else class="staff-spotlight is-clear">
                    <span class="staff-spotlight__clear-icon" aria-hidden="true">
                        <CheckCircle2
                            :size="22"
                            :stroke-width="2"
                            :absolute-stroke-width="true"
                        />
                    </span>
                    <strong class="staff-spotlight__title">
                        Queues All Clear
                    </strong>
                    <span class="staff-spotlight__meta">
                        No patients waiting or ready orders pending right now.
                    </span>
                </div>
            </div>
        </section>

        <!-- Department Status Dock (Matches Admin Dashboard Pulse Dock — Zero Numbers) -->
        <section
            v-if="props.staff.canManagePatients"
            class="staff-dock-grid"
            aria-label="Clinic work areas"
        >
            <Link
                v-for="lane in workLanes"
                :key="lane.key"
                :href="lane.href"
                class="staff-dock-card"
                :class="[`is-${lane.tone}`, { 'is-active-work': lane.hasPending }]"
            >
                <span class="staff-dock-card__icon" aria-hidden="true">
                    <component
                        :is="lane.icon"
                        :size="17"
                        :stroke-width="2"
                        :absolute-stroke-width="true"
                    />
                </span>
                <div class="staff-dock-card__copy">
                    <div class="staff-dock-card__title-row">
                        <strong>{{ lane.title }}</strong>
                        <span
                            class="staff-dock-card__arrow"
                            aria-hidden="true"
                        >
                            <ArrowUpRight
                                :size="14"
                                :stroke-width="2"
                                :absolute-stroke-width="true"
                            />
                        </span>
                    </div>
                    <span
                        class="staff-dock-card__status"
                        :class="{ 'is-pending': lane.hasPending }"
                    >
                        <span class="staff-dock-card__dot"></span>
                        <span>{{ lane.statusText }}</span>
                    </span>
                </div>
            </Link>
        </section>

        <!-- Main 2-Column Bento Workspace -->
        <div
            class="staff-workspace-grid"
            :class="{ 'is-todos-only': !props.staff.canManagePatients }"
        >
            <!-- Left Column: Live Pending Work Board -->
            <section
                v-if="props.staff.canManagePatients"
                class="staff-panel staff-work-panel"
            >
                <header class="staff-panel__header">
                    <div class="staff-panel__title-group">
                        <span class="staff-panel__icon" aria-hidden="true">
                            <ClipboardList
                                :size="18"
                                :stroke-width="2"
                                :absolute-stroke-width="true"
                            />
                        </span>
                        <div>
                            <h3>Pending Work</h3>
                            <p>
                                Actionable patients, prescriptions, and clinic
                                tasks ready now
                            </p>
                        </div>
                    </div>

                    <div class="staff-filter-pills" role="tablist">
                        <button
                            type="button"
                            role="tab"
                            class="staff-pill"
                            :class="{ 'is-active': activeWorkTab === 'all' }"
                            :aria-selected="activeWorkTab === 'all'"
                            @click="activeWorkTab = 'all'"
                        >
                            <span>All</span>
                        </button>
                        <button
                            type="button"
                            role="tab"
                            class="staff-pill"
                            :class="{ 'is-active': activeWorkTab === 'queue' }"
                            :aria-selected="activeWorkTab === 'queue'"
                            @click="activeWorkTab = 'queue'"
                        >
                            <span>Queue</span>
                            <span
                                v-if="hasQueueWork"
                                class="staff-pill__dot"
                                aria-hidden="true"
                            ></span>
                        </button>
                        <button
                            type="button"
                            role="tab"
                            class="staff-pill"
                            :class="{ 'is-active': activeWorkTab === 'vitals' }"
                            :aria-selected="activeWorkTab === 'vitals'"
                            @click="activeWorkTab = 'vitals'"
                        >
                            <span>Vitals</span>
                            <span
                                v-if="hasVitalsWork"
                                class="staff-pill__dot is-rose"
                                aria-hidden="true"
                            ></span>
                        </button>
                        <button
                            type="button"
                            role="tab"
                            class="staff-pill"
                            :class="{
                                'is-active': activeWorkTab === 'pharmacy',
                            }"
                            :aria-selected="activeWorkTab === 'pharmacy'"
                            @click="activeWorkTab = 'pharmacy'"
                        >
                            <span>Pharmacy</span>
                            <span
                                v-if="hasPharmacyWork"
                                class="staff-pill__dot is-violet"
                                aria-hidden="true"
                            ></span>
                        </button>
                        <button
                            type="button"
                            role="tab"
                            class="staff-pill"
                            :class="{
                                'is-active': activeWorkTab === 'logistics',
                            }"
                            :aria-selected="activeWorkTab === 'logistics'"
                            @click="activeWorkTab = 'logistics'"
                        >
                            <span>Parcels & SMS</span>
                            <span
                                v-if="hasLogisticsWork"
                                class="staff-pill__dot is-sky"
                                aria-hidden="true"
                            ></span>
                        </button>
                    </div>
                </header>

                <div v-if="!activeTabHasItems" class="staff-clear-state">
                    <span class="staff-clear-state__icon" aria-hidden="true">
                        <CheckCircle2
                            :size="28"
                            :stroke-width="1.9"
                            :absolute-stroke-width="true"
                        />
                    </span>
                    <strong>All caught up!</strong>
                    <p>No pending work in this section right now.</p>
                </div>

                <div v-else class="staff-work-groups">
                    <!-- 1. Consultation Queue -->
                    <div v-if="showQueueSection" class="work-group">
                        <div class="work-group__header">
                            <div class="work-group__title">
                                <span
                                    class="work-group__icon is-teal"
                                    aria-hidden="true"
                                >
                                    <MonitorCheck
                                        :size="15"
                                        :stroke-width="2"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                                <h4>Consultation Queue</h4>
                            </div>
                            <Link :href="booking().url" class="work-group__link">
                                <span>Booking Desk</span>
                                <span
                                    class="staff-inline-icon"
                                    aria-hidden="true"
                                >
                                    <ArrowRight
                                        :size="13"
                                        :stroke-width="2.2"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                            </Link>
                        </div>

                        <div class="work-list">
                            <Link
                                v-for="item in props.pendingWork
                                    .consultationQueue"
                                :key="item.id"
                                :href="booking().url"
                                class="work-row"
                            >
                                <span class="work-token">#{{ item.token }}</span>
                                <div class="work-row__body">
                                    <strong>{{ item.patientName }}</strong>
                                    <span class="work-row__meta">
                                        {{ item.session }}
                                        <template v-if="item.reason">
                                            · {{ item.reason }}
                                        </template>
                                    </span>
                                </div>
                                <div class="work-row__tags">
                                    <Tag
                                        v-if="item.needsVitals"
                                        value="Needs Vitals"
                                        severity="warn"
                                        rounded
                                        class="work-tag"
                                    />
                                    <Tag
                                        :value="item.status"
                                        :severity="
                                            item.isOnHold ? 'danger' : 'info'
                                        "
                                        rounded
                                        class="work-tag"
                                    />
                                </div>
                            </Link>
                        </div>

                        <Link
                            v-if="props.pendingWork.hasMore.consultationQueue"
                            :href="booking().url"
                            class="work-more-link"
                        >
                            More patients waiting in Booking Desk →
                        </Link>
                    </div>

                    <!-- 2. Vitals Pending -->
                    <div v-if="showVitalsSection" class="work-group">
                        <div class="work-group__header">
                            <div class="work-group__title">
                                <span
                                    class="work-group__icon is-rose"
                                    aria-hidden="true"
                                >
                                    <HeartPulse
                                        :size="15"
                                        :stroke-width="2"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                                <h4>Vitals To Record</h4>
                            </div>
                            <Link
                                :href="vitalsTracking().url"
                                class="work-group__link"
                            >
                                <span>Vitals Tracking</span>
                                <span
                                    class="staff-inline-icon"
                                    aria-hidden="true"
                                >
                                    <ArrowRight
                                        :size="13"
                                        :stroke-width="2.2"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                            </Link>
                        </div>

                        <div class="work-list">
                            <Link
                                v-for="item in props.pendingWork.vitalsPending"
                                :key="item.id"
                                :href="
                                    vitalsTracking({
                                        query: { selected: item.id },
                                    }).url
                                "
                                class="work-row"
                            >
                                <span class="work-token is-rose">
                                    #{{ item.token }}
                                </span>
                                <div class="work-row__body">
                                    <strong>{{ item.patientName }}</strong>
                                    <span class="work-row__meta">
                                        {{ item.session }} · {{ item.status }}
                                    </span>
                                </div>
                                <span class="work-cta-chip is-rose">
                                    Record Vitals
                                </span>
                            </Link>
                        </div>

                        <Link
                            v-if="props.pendingWork.hasMore.vitalsPending"
                            :href="vitalsTracking().url"
                            class="work-more-link"
                        >
                            View all pending vitals →
                        </Link>
                    </div>

                    <!-- 3. Pharmacy Dispensing Queue -->
                    <div v-if="showPharmacySection" class="work-group">
                        <div class="work-group__header">
                            <div class="work-group__title">
                                <span
                                    class="work-group__icon is-violet"
                                    aria-hidden="true"
                                >
                                    <PackageCheck
                                        :size="15"
                                        :stroke-width="2"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                                <h4>Ready at Pharmacy Counter</h4>
                            </div>
                            <Link
                                :href="medicineTracking().url"
                                class="work-group__link"
                            >
                                <span>Medicine Tracking</span>
                                <span
                                    class="staff-inline-icon"
                                    aria-hidden="true"
                                >
                                    <ArrowRight
                                        :size="13"
                                        :stroke-width="2.2"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                            </Link>
                        </div>

                        <div class="work-list">
                            <Link
                                v-for="item in props.pendingWork.pharmacyQueue"
                                :key="item.key"
                                :href="pharmacyItemHref(item)"
                                class="work-row"
                            >
                                <span class="work-avatar is-violet">
                                    {{ patientInitials(item.patientName) }}
                                </span>
                                <div class="work-row__body">
                                    <strong>{{ item.patientName }}</strong>
                                    <span class="work-row__meta">
                                        {{ item.badge }} · {{ item.detail }}
                                        <template v-if="item.daysPrescription">
                                            · {{ item.daysPrescription }}d Rx
                                        </template>
                                    </span>
                                </div>
                                <span class="work-cta-chip is-violet">
                                    Dispense
                                </span>
                            </Link>
                        </div>

                        <Link
                            v-if="props.pendingWork.hasMore.pharmacyQueue"
                            :href="medicineTracking().url"
                            class="work-more-link"
                        >
                            More ready prescriptions in Medicine Tracking →
                        </Link>
                    </div>

                    <!-- 4. Medicine Booking Requests -->
                    <div v-if="showRequestsSection" class="work-group">
                        <div class="work-group__header">
                            <div class="work-group__title">
                                <span
                                    class="work-group__icon is-amber"
                                    aria-hidden="true"
                                >
                                    <PillBottle
                                        :size="15"
                                        :stroke-width="2"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                                <h4>Medicine Requests to Prescribe</h4>
                            </div>
                            <Link
                                :href="
                                    booking({ query: { tab: 'medicines' } }).url
                                "
                                class="work-group__link"
                            >
                                <span>Medicine Queue</span>
                                <span
                                    class="staff-inline-icon"
                                    aria-hidden="true"
                                >
                                    <ArrowRight
                                        :size="13"
                                        :stroke-width="2.2"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                            </Link>
                        </div>

                        <div class="work-list">
                            <Link
                                v-for="req in props.pendingWork
                                    .medicineRequests"
                                :key="req.id"
                                :href="
                                    booking({ query: { tab: 'medicines' } }).url
                                "
                                class="work-row"
                            >
                                <span class="work-avatar is-amber">
                                    {{ patientInitials(req.patientName) }}
                                </span>
                                <div class="work-row__body">
                                    <strong>{{ req.patientName }}</strong>
                                    <span class="work-row__meta">
                                        {{ req.fulfillmentLabel }} · Requested
                                        {{ req.submittedLabel }}
                                        <template v-if="req.requestedDays">
                                            · {{ req.requestedDays }}d
                                        </template>
                                    </span>
                                </div>
                                <div class="work-row__tags">
                                    <Tag
                                        v-if="req.isOverdue"
                                        value="Priority"
                                        severity="danger"
                                        rounded
                                        class="work-tag"
                                    />
                                    <span class="work-cta-chip">Review</span>
                                </div>
                            </Link>
                        </div>
                    </div>

                    <!-- 5. Courier Parcels -->
                    <div v-if="showParcelsSection" class="work-group">
                        <div class="work-group__header">
                            <div class="work-group__title">
                                <span
                                    class="work-group__icon is-sky"
                                    aria-hidden="true"
                                >
                                    <Truck
                                        :size="15"
                                        :stroke-width="2"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                                <h4>Courier Parcels To Pack & Dispatch</h4>
                            </div>
                            <Link
                                :href="courierParcels().url"
                                class="work-group__link"
                            >
                                <span>Courier Parcels</span>
                                <span
                                    class="staff-inline-icon"
                                    aria-hidden="true"
                                >
                                    <ArrowRight
                                        :size="13"
                                        :stroke-width="2.2"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                            </Link>
                        </div>

                        <div class="work-list">
                            <Link
                                v-for="parcel in props.pendingWork
                                    .courierParcels"
                                :key="parcel.id"
                                :href="courierParcels().url"
                                class="work-row"
                            >
                                <span class="work-avatar is-sky">
                                    {{ patientInitials(parcel.patientName) }}
                                </span>
                                <div class="work-row__body">
                                    <strong>{{ parcel.patientName }}</strong>
                                    <span class="work-row__meta">
                                        Parcel Date · {{ parcel.dateLabel }}
                                    </span>
                                </div>
                                <Tag
                                    :value="parcel.statusLabel"
                                    :severity="
                                        parcel.status === 'packed'
                                            ? 'info'
                                            : 'warn'
                                    "
                                    rounded
                                    class="work-tag"
                                />
                            </Link>
                        </div>
                    </div>

                    <!-- 6. Follow-Up Reminders Due Today -->
                    <div v-if="showFollowUpsSection" class="work-group">
                        <div class="work-group__header">
                            <div class="work-group__title">
                                <span
                                    class="work-group__icon is-emerald"
                                    aria-hidden="true"
                                >
                                    <BellRing
                                        :size="15"
                                        :stroke-width="2"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                                <h4>Follow-Up Reminders Due Today</h4>
                            </div>
                            <Link
                                :href="followUpReminders().url"
                                class="work-group__link"
                            >
                                <span>Follow-Ups</span>
                                <span
                                    class="staff-inline-icon"
                                    aria-hidden="true"
                                >
                                    <ArrowRight
                                        :size="13"
                                        :stroke-width="2.2"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                            </Link>
                        </div>

                        <div class="work-list">
                            <Link
                                v-for="item in props.pendingWork
                                    .followUpsDueToday"
                                :key="item.key"
                                :href="followUpReminders().url"
                                class="work-row"
                            >
                                <span class="work-avatar is-emerald">
                                    {{ patientInitials(item.patientName) }}
                                </span>
                                <div class="work-row__body">
                                    <strong>{{ item.patientName }}</strong>
                                    <span class="work-row__meta">
                                        {{ item.sourceLabel }}
                                        <template v-if="item.phone">
                                            · {{ item.phone }}
                                        </template>
                                    </span>
                                </div>
                                <span class="work-cta-chip">Send SMS</span>
                            </Link>
                        </div>
                    </div>

                    <!-- 7. Inventory Restock Needed -->
                    <div v-if="showLowStockSection" class="work-group">
                        <div class="work-group__header">
                            <div class="work-group__title">
                                <span
                                    class="work-group__icon is-amber"
                                    aria-hidden="true"
                                >
                                    <Pill
                                        :size="15"
                                        :stroke-width="2"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                                <h4>Inventory Restock Needed</h4>
                            </div>
                            <Link
                                :href="medicines().url"
                                class="work-group__link"
                            >
                                <span>Inventory</span>
                                <span
                                    class="staff-inline-icon"
                                    aria-hidden="true"
                                >
                                    <ArrowRight
                                        :size="13"
                                        :stroke-width="2.2"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                            </Link>
                        </div>

                        <div class="stock-chip-grid">
                            <Link
                                v-for="med in props.pendingWork
                                    .lowStockMedicines"
                                :key="med.id"
                                :href="medicines().url"
                                class="stock-chip"
                                :class="{ 'is-out': med.isOutOfStock }"
                            >
                                <div class="stock-chip__info">
                                    <strong>{{ med.name }}</strong>
                                    <span v-if="med.category || med.size">
                                        {{
                                            [med.category, med.size]
                                                .filter(Boolean)
                                                .join(' · ')
                                        }}
                                    </span>
                                </div>
                                <Tag
                                    :value="
                                        med.isOutOfStock
                                            ? 'Out of Stock'
                                            : 'Low Stock'
                                    "
                                    :severity="
                                        med.isOutOfStock ? 'danger' : 'warn'
                                    "
                                    rounded
                                    class="work-tag"
                                />
                            </Link>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Right Column: Tasks & To-Dos + Today's Clinic Hours -->
            <div class="staff-side-column">
                <aside class="staff-panel staff-todos-panel">
                    <header
                        class="staff-panel__header staff-panel__header--stack"
                    >
                        <div class="staff-panel__title-group">
                            <span
                                class="staff-panel__icon is-teal"
                                aria-hidden="true"
                            >
                                <CheckSquare
                                    :size="18"
                                    :stroke-width="2"
                                    :absolute-stroke-width="true"
                                />
                            </span>
                            <div>
                                <h3>Tasks & To-Dos</h3>
                                <p>
                                    Personal checklist & shared clinic reminders
                                </p>
                            </div>
                        </div>

                        <div class="staff-filter-pills" role="tablist">
                            <button
                                type="button"
                                role="tab"
                                class="staff-pill"
                                :class="{
                                    'is-active': activeTodoTab === 'pending',
                                }"
                                :aria-selected="activeTodoTab === 'pending'"
                                @click="activeTodoTab = 'pending'"
                            >
                                <span>Open</span>
                                <span
                                    v-if="hasPendingTodos"
                                    class="staff-pill__dot"
                                    aria-hidden="true"
                                ></span>
                            </button>
                            <button
                                type="button"
                                role="tab"
                                class="staff-pill"
                                :class="{
                                    'is-active': activeTodoTab === 'team',
                                }"
                                :aria-selected="activeTodoTab === 'team'"
                                @click="activeTodoTab = 'team'"
                            >
                                <span>Team</span>
                                <span
                                    v-if="hasTeamTodos"
                                    class="staff-pill__dot is-sky"
                                    aria-hidden="true"
                                ></span>
                            </button>
                            <button
                                type="button"
                                role="tab"
                                class="staff-pill"
                                :class="{
                                    'is-active': activeTodoTab === 'done',
                                }"
                                :aria-selected="activeTodoTab === 'done'"
                                @click="activeTodoTab = 'done'"
                            >
                                <span>Done</span>
                            </button>
                        </div>
                    </header>

                    <!-- Quick Add To-Do Form -->
                    <form class="todo-composer" @submit.prevent="submitTodo">
                        <div class="todo-composer__row">
                            <InputText
                                v-model="todoForm.title"
                                placeholder="What needs to be done?"
                                maxlength="255"
                                class="todo-composer__input"
                                :invalid="Boolean(todoForm.errors.title)"
                                :disabled="todoForm.processing"
                                fluid
                            />
                            <Button
                                type="submit"
                                label="Add"
                                severity="primary"
                                size="small"
                                class="staff-action-btn"
                                :loading="todoForm.processing"
                                :disabled="
                                    !todoForm.title.trim() ||
                                    todoForm.processing
                                "
                            >
                                <template #icon>
                                    <span
                                        class="staff-btn-icon"
                                        aria-hidden="true"
                                    >
                                        <Plus
                                            :size="15"
                                            :stroke-width="2.3"
                                            :absolute-stroke-width="true"
                                        />
                                    </span>
                                </template>
                            </Button>
                        </div>
                        <InputError :message="todoForm.errors.title" />

                        <InputText
                            v-if="showNoteInput"
                            v-model="todoForm.notes"
                            placeholder="Optional note (patient name, courier detail, etc.)..."
                            maxlength="500"
                            class="todo-composer__note-input"
                            :disabled="todoForm.processing"
                            fluid
                        />

                        <div class="todo-composer__options">
                            <button
                                type="button"
                                class="todo-opt-chip"
                                :class="{
                                    'is-urgent': todoForm.priority === 'high',
                                }"
                                @click="
                                    todoForm.priority =
                                        todoForm.priority === 'high'
                                            ? 'normal'
                                            : 'high'
                                "
                            >
                                <span
                                    class="staff-inline-icon"
                                    aria-hidden="true"
                                >
                                    <Flag
                                        :size="12"
                                        :stroke-width="2.2"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                                <span>
                                    {{
                                        todoForm.priority === 'high'
                                            ? 'Urgent'
                                            : 'Normal'
                                    }}
                                </span>
                            </button>

                            <button
                                type="button"
                                class="todo-opt-chip"
                                :class="{ 'is-team': todoForm.is_shared }"
                                @click="
                                    todoForm.is_shared = !todoForm.is_shared
                                "
                            >
                                <span
                                    class="staff-inline-icon"
                                    aria-hidden="true"
                                >
                                    <Users
                                        v-if="todoForm.is_shared"
                                        :size="12"
                                        :stroke-width="2.2"
                                        :absolute-stroke-width="true"
                                    />
                                    <Lock
                                        v-else
                                        :size="12"
                                        :stroke-width="2.2"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                                <span>
                                    {{
                                        todoForm.is_shared
                                            ? 'Clinic Team'
                                            : 'Only Me'
                                    }}
                                </span>
                            </button>

                            <button
                                type="button"
                                class="todo-opt-chip"
                                :class="{
                                    'is-date': todoForm.due_date === props.today,
                                }"
                                @click="
                                    setDuePreset(
                                        todoForm.due_date === props.today
                                            ? 'none'
                                            : 'today',
                                    )
                                "
                            >
                                <span
                                    class="staff-inline-icon"
                                    aria-hidden="true"
                                >
                                    <Calendar
                                        :size="12"
                                        :stroke-width="2.2"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                                <span>Today</span>
                            </button>

                            <button
                                type="button"
                                class="todo-opt-chip"
                                :class="{
                                    'is-date':
                                        todoForm.due_date === tomorrowIso,
                                }"
                                @click="
                                    setDuePreset(
                                        todoForm.due_date === tomorrowIso
                                            ? 'none'
                                            : 'tomorrow',
                                    )
                                "
                            >
                                <span>Tomorrow</span>
                            </button>

                            <button
                                type="button"
                                class="todo-opt-chip"
                                :class="{ 'is-active': showNoteInput }"
                                @click="showNoteInput = !showNoteInput"
                            >
                                <span>{{
                                    showNoteInput ? 'Hide Note' : '+ Note'
                                }}</span>
                            </button>
                        </div>
                    </form>

                    <!-- To-Do Checklist Items -->
                    <div v-if="filteredTodos.length === 0" class="todo-empty">
                        <span class="todo-empty__icon" aria-hidden="true">
                            <Sparkles
                                v-if="activeTodoTab !== 'done'"
                                :size="22"
                                :stroke-width="1.9"
                                :absolute-stroke-width="true"
                            />
                            <CheckCircle2
                                v-else
                                :size="22"
                                :stroke-width="1.9"
                                :absolute-stroke-width="true"
                            />
                        </span>
                        <p v-if="activeTodoTab === 'done'">
                            Completed tasks will appear here.
                        </p>
                        <p v-else-if="activeTodoTab === 'team'">
                            No shared clinic team tasks right now. Toggle
                            <strong>Clinic Team</strong> above to leave a note
                            for teammates.
                        </p>
                        <template v-else>
                            <p>Your checklist is clear. Quick-add a task:</p>
                            <div class="todo-template-chips">
                                <button
                                    v-for="tpl in quickTodoTemplates"
                                    :key="tpl"
                                    type="button"
                                    class="todo-template-chip"
                                    @click="applyTodoTemplate(tpl)"
                                >
                                    + {{ tpl }}
                                </button>
                            </div>
                        </template>
                    </div>

                    <ul v-else class="todo-list">
                        <li
                            v-for="todo in filteredTodos"
                            :key="todo.id"
                            class="todo-item"
                            :class="{
                                'is-done': todo.isCompleted,
                                'is-urgent':
                                    !todo.isCompleted &&
                                    todo.priority === 'high',
                            }"
                        >
                            <button
                                type="button"
                                class="todo-check-btn"
                                :class="{ 'is-checked': todo.isCompleted }"
                                :disabled="busyTodoIds.includes(todo.id)"
                                :aria-label="
                                    todo.isCompleted
                                        ? 'Mark task incomplete'
                                        : 'Mark task done'
                                "
                                @click="toggleTodo(todo)"
                            >
                                <span
                                    v-if="todo.isCompleted"
                                    class="staff-inline-icon"
                                    aria-hidden="true"
                                >
                                    <Check
                                        :size="13"
                                        :stroke-width="2.8"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                            </button>

                            <div class="todo-item__body">
                                <span class="todo-item__title">
                                    {{ todo.title }}
                                </span>

                                <p v-if="todo.notes" class="todo-item__notes">
                                    {{ todo.notes }}
                                </p>

                                <div class="todo-item__meta">
                                    <span
                                        v-if="
                                            !todo.isCompleted &&
                                            todo.priority === 'high'
                                        "
                                        class="todo-meta-tag is-urgent"
                                    >
                                        <span
                                            class="staff-inline-icon"
                                            aria-hidden="true"
                                        >
                                            <AlertCircle
                                                :size="11"
                                                :stroke-width="2.3"
                                                :absolute-stroke-width="true"
                                            />
                                        </span>
                                        <span>Urgent</span>
                                    </span>
                                    <span
                                        v-if="todo.isShared"
                                        class="todo-meta-tag is-team"
                                    >
                                        <span
                                            class="staff-inline-icon"
                                            aria-hidden="true"
                                        >
                                            <Users
                                                :size="11"
                                                :stroke-width="2.2"
                                                :absolute-stroke-width="true"
                                            />
                                        </span>
                                        <span>Team</span>
                                    </span>
                                    <span
                                        v-if="todo.dueDateLabel"
                                        class="todo-meta-tag"
                                        :class="{
                                            'is-overdue': todo.isOverdue,
                                            'is-today':
                                                todo.isDueToday &&
                                                !todo.isOverdue,
                                        }"
                                    >
                                        <span
                                            class="staff-inline-icon"
                                            aria-hidden="true"
                                        >
                                            <Clock
                                                :size="11"
                                                :stroke-width="2.2"
                                                :absolute-stroke-width="true"
                                            />
                                        </span>
                                        <span>
                                            {{
                                                todo.isOverdue
                                                    ? `Overdue · ${todo.dueDateLabel}`
                                                    : todo.isDueToday
                                                      ? 'Today'
                                                      : todo.dueDateLabel
                                            }}
                                        </span>
                                    </span>
                                    <span
                                        v-if="
                                            todo.isCompleted &&
                                            todo.completedByName
                                        "
                                        class="todo-meta-caption"
                                    >
                                        Done by {{ todo.completedByName }}
                                        <template v-if="todo.completedAtLabel">
                                            · {{ todo.completedAtLabel }}
                                        </template>
                                    </span>
                                    <span
                                        v-else-if="
                                            todo.isShared && !todo.isMine
                                        "
                                        class="todo-meta-caption"
                                    >
                                        By {{ todo.ownerName }}
                                    </span>
                                </div>
                            </div>

                            <div class="todo-item__actions">
                                <button
                                    v-if="!todo.isCompleted"
                                    type="button"
                                    class="todo-icon-btn"
                                    :class="{
                                        'is-flagged': todo.priority === 'high',
                                    }"
                                    :disabled="busyTodoIds.includes(todo.id)"
                                    :title="
                                        todo.priority === 'high'
                                            ? 'Remove urgent priority'
                                            : 'Mark as urgent'
                                    "
                                    :aria-label="
                                        todo.priority === 'high'
                                            ? 'Remove urgent priority'
                                            : 'Mark as urgent'
                                    "
                                    @click="toggleTodoPriority(todo)"
                                >
                                    <span
                                        class="staff-inline-icon"
                                        aria-hidden="true"
                                    >
                                        <Flag
                                            :size="13"
                                            :stroke-width="2.1"
                                            :absolute-stroke-width="true"
                                        />
                                    </span>
                                </button>
                                <button
                                    type="button"
                                    class="todo-icon-btn is-danger"
                                    :disabled="busyTodoIds.includes(todo.id)"
                                    title="Delete task"
                                    aria-label="Delete task"
                                    @click="deleteTodo(todo)"
                                >
                                    <span
                                        class="staff-inline-icon"
                                        aria-hidden="true"
                                    >
                                        <Trash2
                                            :size="13"
                                            :stroke-width="2"
                                            :absolute-stroke-width="true"
                                        />
                                    </span>
                                </button>
                            </div>
                        </li>
                    </ul>
                </aside>

                <!-- Today's Clinic Shift Timings Card -->
                <section class="staff-panel staff-hours-panel">
                    <div class="staff-hours-header">
                        <div class="staff-hours-header__title">
                            <span
                                class="staff-hours-header__icon"
                                aria-hidden="true"
                            >
                                <Clock
                                    :size="16"
                                    :stroke-width="2"
                                    :absolute-stroke-width="true"
                                />
                            </span>
                            <div>
                                <h4>Today's Clinic Hours</h4>
                                <p>{{ props.todayLabel }}</p>
                            </div>
                        </div>
                        <Link
                            v-if="
                                props.staff.canManagePatients ||
                                props.staff.canManageStaff
                            "
                            :href="bookingSettings().url"
                            class="work-group__link"
                        >
                            <span>Manage</span>
                            <span class="staff-inline-icon" aria-hidden="true">
                                <ArrowRight
                                    :size="13"
                                    :stroke-width="2.2"
                                    :absolute-stroke-width="true"
                                />
                            </span>
                        </Link>
                    </div>

                    <div class="staff-hours-grid">
                        <div
                            class="staff-hours-slot"
                            :class="{
                                'is-live':
                                    props.activeSession === 'Morning' &&
                                    !props.sessionTimings.morning.closed,
                                'is-closed':
                                    props.sessionTimings.morning.closed,
                            }"
                        >
                            <div class="staff-hours-slot__top">
                                <span
                                    class="staff-hours-slot__label"
                                >
                                    <span
                                        class="staff-inline-icon"
                                        aria-hidden="true"
                                    >
                                        <Sun
                                            :size="14"
                                            :stroke-width="2.1"
                                            :absolute-stroke-width="true"
                                        />
                                    </span>
                                    <span>Morning</span>
                                </span>
                                <span
                                    v-if="props.sessionTimings.morning.closed"
                                    class="staff-hours-pill is-closed"
                                >
                                    Closed
                                </span>
                                <span
                                    v-else-if="
                                        props.activeSession === 'Morning'
                                    "
                                    class="staff-hours-pill is-live"
                                >
                                    Active
                                </span>
                            </div>
                            <strong class="staff-hours-slot__time">
                                {{
                                    props.sessionTimings.morning.closed
                                        ? 'Session closed today'
                                        : props.sessionTimings.morning.hours ||
                                          'Standard hours'
                                }}
                            </strong>
                        </div>

                        <div
                            class="staff-hours-slot"
                            :class="{
                                'is-live':
                                    props.activeSession === 'Evening' &&
                                    !props.sessionTimings.evening.closed,
                                'is-closed':
                                    props.sessionTimings.evening.closed,
                            }"
                        >
                            <div class="staff-hours-slot__top">
                                <span class="staff-hours-slot__label">
                                    <span
                                        class="staff-inline-icon"
                                        aria-hidden="true"
                                    >
                                        <Moon
                                            :size="14"
                                            :stroke-width="2.1"
                                            :absolute-stroke-width="true"
                                        />
                                    </span>
                                    <span>Evening</span>
                                </span>
                                <span
                                    v-if="props.sessionTimings.evening.closed"
                                    class="staff-hours-pill is-closed"
                                >
                                    Closed
                                </span>
                                <span
                                    v-else-if="
                                        props.activeSession === 'Evening'
                                    "
                                    class="staff-hours-pill is-live"
                                >
                                    Active
                                </span>
                            </div>
                            <strong class="staff-hours-slot__time">
                                {{
                                    props.sessionTimings.evening.closed
                                        ? 'Session closed today'
                                        : props.sessionTimings.evening.hours ||
                                          'Standard hours'
                                }}
                            </strong>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </div>
</template>

<style scoped>
.staff-dashboard-page {
    display: flex;
    flex-direction: column;
    gap: 1.2rem;
}

.staff-header-actions {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    flex-wrap: wrap;
}

.staff-shift-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    height: 2rem;
    padding: 0 0.75rem;
    border-radius: 999px;
    border: 1px solid
        color-mix(in srgb, var(--primary-color) 25%, var(--surface-border));
    background: color-mix(in srgb, var(--primary-color) 8%, var(--surface-card));
    font-size: 0.78rem;
    font-weight: 600;
    color: var(--text-color);
    white-space: nowrap;
}

.staff-shift-pill__dot {
    width: 0.46rem;
    height: 0.46rem;
    border-radius: 999px;
    background: #10b981;
    box-shadow: 0 0 0 3px color-mix(in srgb, #10b981 24%, transparent);
}

.staff-action-btn {
    width: auto !important;
    white-space: nowrap;
}

.staff-btn-icon,
.staff-inline-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    line-height: 1;
}

/* Executive Shift Hero */
.staff-hero {
    display: grid;
    grid-template-columns: minmax(0, 1.55fr) minmax(260px, 0.85fr);
    gap: 1.25rem;
    align-items: center;
    padding: 1.4rem 1.55rem;
    border-radius: var(--content-border-radius, 12px);
    border: 1px solid var(--surface-border);
    background:
        radial-gradient(
            circle at 96% 8%,
            color-mix(in srgb, var(--primary-color) 12%, transparent) 0%,
            transparent 48%
        ),
        linear-gradient(
            135deg,
            var(--surface-card) 0%,
            color-mix(in srgb, var(--surface-ground) 38%, var(--surface-card))
                100%
        );
}

@media (max-width: 960px) {
    .staff-hero {
        grid-template-columns: 1fr;
    }
}

.staff-hero__left {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
    min-width: 0;
}

.staff-hero__meta-row {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.staff-session-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    height: 1.6rem;
    padding: 0 0.65rem;
    border-radius: 999px;
    background: color-mix(
        in srgb,
        var(--primary-color) 13%,
        var(--surface-card)
    );
    color: var(--primary-color);
    font-size: 0.72rem;
    font-weight: 700;
}

.staff-clock-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    height: 1.55rem;
    padding: 0 0.58rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    font-size: 0.72rem;
    font-weight: 700;
    color: var(--text-color);
    font-variant-numeric: tabular-nums;
}

.staff-date-text {
    font-size: 0.78rem;
    font-weight: 600;
    color: var(--text-secondary-color);
}

.staff-role-pill {
    display: inline-flex;
    align-items: center;
    height: 1.5rem;
    padding: 0 0.58rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    font-size: 0.7rem;
    font-weight: 700;
    color: var(--text-secondary-color);
}

.staff-hero__title {
    margin: 0.12rem 0 0;
    font-size: 1.55rem;
    font-weight: 800;
    letter-spacing: -0.025em;
    color: var(--text-color);
    line-height: 1.2;
}

.staff-hero__subtitle {
    margin: 0;
    font-size: 0.86rem;
    line-height: 1.5;
    color: var(--text-secondary-color);
    max-width: 40rem;
}

.staff-shortcut-strip {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
    margin-top: 0.35rem;
}

.staff-shortcut-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    height: 1.95rem;
    padding: 0 0.72rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-color);
    font-size: 0.75rem;
    font-weight: 700;
    text-decoration: none;
    transition:
        border-color 0.15s ease,
        color 0.15s ease,
        transform 0.15s ease;
}

.staff-shortcut-pill:hover {
    border-color: var(--primary-color);
    color: var(--primary-color);
    transform: translateY(-1px);
}

/* Live Up-Next Spotlight Card */
.staff-spotlight {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    padding: 1.05rem 1.15rem;
    border-radius: var(--content-border-radius, 12px);
    border: 1px solid
        color-mix(in srgb, var(--primary-color) 28%, var(--surface-border));
    background: var(--surface-card);
    text-decoration: none;
    color: var(--text-color);
    box-shadow: 0 10px 24px -18px rgba(15, 23, 42, 0.25);
    transition:
        border-color 0.18s ease,
        transform 0.18s ease,
        box-shadow 0.18s ease;
}

.staff-spotlight:hover:not(.is-clear) {
    border-color: var(--primary-color);
    transform: translateY(-2px);
    box-shadow: 0 14px 28px -18px rgba(15, 23, 42, 0.3);
}

.staff-spotlight.is-violet {
    border-color: color-mix(in srgb, #7c3aed 32%, var(--surface-border));
}

.staff-spotlight.is-amber {
    border-color: color-mix(in srgb, #d97706 32%, var(--surface-border));
}

.staff-spotlight.is-clear {
    align-items: flex-start;
    border-color: color-mix(in srgb, #10b981 30%, var(--surface-border));
    background: color-mix(in srgb, #10b981 5%, var(--surface-card));
}

.staff-spotlight__clear-icon {
    width: 2.15rem;
    height: 2.15rem;
    border-radius: 9px;
    background: color-mix(in srgb, #10b981 14%, var(--surface-card));
    color: #059669;
    display: grid;
    place-items: center;
    margin-bottom: 0.15rem;
}

.staff-spotlight__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.staff-spotlight__eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 0.38rem;
    font-size: 0.7rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--primary-color);
}

.staff-spotlight.is-violet .staff-spotlight__eyebrow {
    color: #6d28d9;
}

.staff-spotlight.is-amber .staff-spotlight__eyebrow {
    color: #b45309;
}

.staff-spotlight__pulse {
    width: 0.42rem;
    height: 0.42rem;
    border-radius: 999px;
    background: currentColor;
    box-shadow: 0 0 0 3px color-mix(in srgb, currentColor 22%, transparent);
}

.staff-spotlight__badge {
    padding: 0.16rem 0.52rem;
    border-radius: 999px;
    background: var(--surface-ground);
    border: 1px solid var(--surface-border);
    font-size: 0.68rem;
    font-weight: 700;
    color: var(--text-secondary-color);
}

.staff-spotlight__title {
    font-size: 1.05rem;
    font-weight: 800;
    color: var(--text-color);
    line-height: 1.25;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.staff-spotlight__meta {
    font-size: 0.77rem;
    color: var(--text-secondary-color);
    line-height: 1.35;
}

.staff-spotlight__cta {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    margin-top: 0.35rem;
    font-size: 0.78rem;
    font-weight: 800;
    color: var(--primary-color);
}

/* Department Status Dock */
.staff-dock-grid {
    display: grid;
    grid-template-columns: repeat(6, minmax(0, 1fr));
    gap: 0.75rem;
}

@media (max-width: 1320px) {
    .staff-dock-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

@media (max-width: 680px) {
    .staff-dock-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

.staff-dock-card {
    display: flex;
    align-items: center;
    gap: 0.72rem;
    padding: 0.8rem 0.9rem;
    border-radius: var(--content-border-radius, 12px);
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    text-decoration: none;
    color: var(--text-color);
    transition:
        border-color 0.16s ease,
        box-shadow 0.16s ease,
        transform 0.16s ease;
}

.staff-dock-card:hover {
    border-color: color-mix(
        in srgb,
        var(--primary-color) 45%,
        var(--surface-border)
    );
    box-shadow: 0 8px 20px -14px rgba(15, 23, 42, 0.22);
    transform: translateY(-1px);
}

.staff-dock-card__icon {
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 9px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.staff-dock-card.is-teal .staff-dock-card__icon {
    background: color-mix(in srgb, #0d9488 12%, var(--surface-card));
    color: #0d9488;
}

.staff-dock-card.is-rose .staff-dock-card__icon {
    background: color-mix(in srgb, #e11d48 12%, var(--surface-card));
    color: #e11d48;
}

.staff-dock-card.is-violet .staff-dock-card__icon {
    background: color-mix(in srgb, #7c3aed 12%, var(--surface-card));
    color: #7c3aed;
}

.staff-dock-card.is-amber .staff-dock-card__icon {
    background: color-mix(in srgb, #d97706 13%, var(--surface-card));
    color: #d97706;
}

.staff-dock-card.is-sky .staff-dock-card__icon {
    background: color-mix(in srgb, #0284c7 12%, var(--surface-card));
    color: #0284c7;
}

.staff-dock-card.is-emerald .staff-dock-card__icon {
    background: color-mix(in srgb, #059669 12%, var(--surface-card));
    color: #059669;
}

.staff-dock-card__copy {
    display: flex;
    flex-direction: column;
    gap: 0.18rem;
    min-width: 0;
    flex: 1 1 auto;
}

.staff-dock-card__title-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.25rem;
}

.staff-dock-card__title-row strong {
    font-size: 0.82rem;
    font-weight: 700;
    color: var(--text-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.staff-dock-card__arrow {
    color: var(--text-secondary-color);
    opacity: 0.55;
    display: inline-flex;
    transition:
        opacity 0.15s ease,
        transform 0.15s ease;
}

.staff-dock-card:hover .staff-dock-card__arrow {
    opacity: 1;
    color: var(--primary-color);
    transform: translate(1px, -1px);
}

.staff-dock-card__status {
    display: inline-flex;
    align-items: center;
    gap: 0.32rem;
    font-size: 0.71rem;
    font-weight: 700;
    color: #059669;
}

.staff-dock-card__dot {
    width: 0.38rem;
    height: 0.38rem;
    border-radius: 999px;
    background: #10b981;
}

.staff-dock-card__status.is-pending {
    color: #b45309;
}

.staff-dock-card__status.is-pending .staff-dock-card__dot {
    background: #f59e0b;
}

/* Main 2-Column Workspace */
.staff-workspace-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.4fr) minmax(340px, 1fr);
    gap: 1.2rem;
    align-items: start;
}

.staff-workspace-grid.is-todos-only {
    grid-template-columns: minmax(0, 46rem);
}

@media (max-width: 1080px) {
    .staff-workspace-grid {
        grid-template-columns: 1fr;
    }
}

.staff-side-column {
    display: flex;
    flex-direction: column;
    gap: 1.2rem;
}

.staff-panel {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    padding: 1.25rem;
    border-radius: var(--content-border-radius, 12px);
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
}

.staff-panel__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.85rem;
    flex-wrap: wrap;
}

.staff-panel__header--stack {
    align-items: flex-start;
}

.staff-panel__title-group {
    display: flex;
    align-items: center;
    gap: 0.75rem;
}

.staff-panel__icon {
    width: 2.35rem;
    height: 2.35rem;
    border-radius: 10px;
    background: color-mix(
        in srgb,
        var(--primary-color) 11%,
        var(--surface-card)
    );
    color: var(--primary-color);
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.staff-panel__title-group h3 {
    margin: 0;
    font-size: 1.02rem;
    font-weight: 700;
    color: var(--text-color);
    line-height: 1.25;
}

.staff-panel__title-group p {
    margin: 0.12rem 0 0;
    font-size: 0.78rem;
    color: var(--text-secondary-color);
}

.staff-filter-pills {
    display: inline-flex;
    align-items: center;
    gap: 0.22rem;
    padding: 0.22rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    flex-wrap: wrap;
}

.staff-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    border: none;
    background: transparent;
    color: var(--text-secondary-color);
    padding: 0.34rem 0.72rem;
    border-radius: 999px;
    font-family: inherit;
    font-size: 0.74rem;
    font-weight: 700;
    cursor: pointer;
    white-space: nowrap;
    transition:
        background-color 0.15s ease,
        color 0.15s ease;
}

.staff-pill:hover {
    color: var(--text-color);
}

.staff-pill.is-active {
    background: var(--surface-card);
    color: var(--primary-color);
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.08);
}

.staff-pill__dot {
    width: 0.38rem;
    height: 0.38rem;
    border-radius: 999px;
    background: #f59e0b;
}

.staff-pill__dot.is-rose {
    background: #e11d48;
}

.staff-pill__dot.is-violet {
    background: #7c3aed;
}

.staff-pill__dot.is-sky {
    background: #0284c7;
}

/* Pending Work Groups */
.staff-work-groups {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.work-group {
    display: flex;
    flex-direction: column;
    gap: 0.6rem;
    padding: 0.9rem 1rem;
    border-radius: var(--content-border-radius, 12px);
    border: 1px solid var(--surface-border);
    background: color-mix(
        in srgb,
        var(--surface-ground) 45%,
        var(--surface-card)
    );
}

.work-group__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.work-group__title {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.work-group__icon {
    width: 1.7rem;
    height: 1.7rem;
    border-radius: 7px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.work-group__icon.is-teal {
    background: color-mix(in srgb, #0d9488 14%, var(--surface-card));
    color: #0d9488;
}

.work-group__icon.is-rose {
    background: color-mix(in srgb, #e11d48 14%, var(--surface-card));
    color: #e11d48;
}

.work-group__icon.is-violet {
    background: color-mix(in srgb, #7c3aed 14%, var(--surface-card));
    color: #7c3aed;
}

.work-group__icon.is-amber {
    background: color-mix(in srgb, #d97706 14%, var(--surface-card));
    color: #d97706;
}

.work-group__icon.is-sky {
    background: color-mix(in srgb, #0284c7 14%, var(--surface-card));
    color: #0284c7;
}

.work-group__icon.is-emerald {
    background: color-mix(in srgb, #059669 14%, var(--surface-card));
    color: #059669;
}

.work-group__title h4 {
    margin: 0;
    font-size: 0.88rem;
    font-weight: 700;
    color: var(--text-color);
}

.work-group__link {
    display: inline-flex;
    align-items: center;
    gap: 0.28rem;
    font-size: 0.75rem;
    font-weight: 700;
    color: var(--primary-color);
    text-decoration: none;
}

.work-group__link:hover {
    text-decoration: underline;
}

.work-list {
    display: flex;
    flex-direction: column;
    gap: 0.42rem;
}

.work-row {
    display: flex;
    align-items: center;
    gap: 0.7rem;
    padding: 0.62rem 0.75rem;
    border-radius: 10px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    text-decoration: none;
    color: var(--text-color);
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease,
        transform 0.15s ease;
}

.work-row:hover {
    border-color: color-mix(
        in srgb,
        var(--primary-color) 42%,
        var(--surface-border)
    );
    background: color-mix(in srgb, var(--primary-color) 3%, var(--surface-card));
    transform: translateX(2px);
}

.work-token {
    min-width: 2.55rem;
    height: 1.85rem;
    padding: 0 0.45rem;
    border-radius: 8px;
    background: color-mix(
        in srgb,
        var(--primary-color) 11%,
        var(--surface-card)
    );
    color: var(--primary-color);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.75rem;
    font-weight: 800;
    flex-shrink: 0;
}

.work-token.is-rose {
    background: color-mix(in srgb, #e11d48 12%, var(--surface-card));
    color: #be123c;
}

.work-avatar {
    width: 2rem;
    height: 2rem;
    border-radius: 8px;
    display: grid;
    place-items: center;
    font-size: 0.7rem;
    font-weight: 800;
    flex-shrink: 0;
    background: var(--surface-ground);
    color: var(--text-color);
}

.work-avatar.is-violet {
    background: color-mix(in srgb, #7c3aed 12%, var(--surface-card));
    color: #6d28d9;
}

.work-avatar.is-amber {
    background: color-mix(in srgb, #d97706 13%, var(--surface-card));
    color: #b45309;
}

.work-avatar.is-sky {
    background: color-mix(in srgb, #0284c7 12%, var(--surface-card));
    color: #0369a1;
}

.work-avatar.is-emerald {
    background: color-mix(in srgb, #059669 12%, var(--surface-card));
    color: #047857;
}

.work-row__body {
    display: flex;
    flex-direction: column;
    gap: 0.08rem;
    min-width: 0;
    flex: 1 1 auto;
}

.work-row__body strong {
    font-size: 0.84rem;
    font-weight: 700;
    color: var(--text-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.work-row__meta {
    font-size: 0.74rem;
    color: var(--text-secondary-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.work-row__tags {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    flex-shrink: 0;
}

.work-tag {
    font-size: 0.68rem !important;
    font-weight: 700 !important;
    padding: 0.18rem 0.5rem !important;
}

.work-cta-chip {
    display: inline-flex;
    align-items: center;
    height: 1.75rem;
    padding: 0 0.68rem;
    border-radius: 999px;
    border: 1px solid
        color-mix(in srgb, var(--primary-color) 32%, var(--surface-border));
    background: color-mix(in srgb, var(--primary-color) 8%, var(--surface-card));
    color: var(--primary-color);
    font-size: 0.72rem;
    font-weight: 700;
    white-space: nowrap;
    flex-shrink: 0;
}

.work-cta-chip.is-violet {
    border-color: color-mix(in srgb, #7c3aed 32%, var(--surface-border));
    background: color-mix(in srgb, #7c3aed 9%, var(--surface-card));
    color: #6d28d9;
}

.work-cta-chip.is-rose {
    border-color: color-mix(in srgb, #e11d48 32%, var(--surface-border));
    background: color-mix(in srgb, #e11d48 9%, var(--surface-card));
    color: #be123c;
}

.work-more-link {
    font-size: 0.75rem;
    font-weight: 700;
    color: var(--primary-color);
    text-decoration: none;
    padding-top: 0.15rem;
}

.work-more-link:hover {
    text-decoration: underline;
}

.stock-chip-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.45rem;
}

@media (max-width: 640px) {
    .stock-chip-grid {
        grid-template-columns: 1fr;
    }
}

.stock-chip {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    padding: 0.58rem 0.72rem;
    border-radius: 10px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    text-decoration: none;
    color: var(--text-color);
    transition: border-color 0.15s ease;
}

.stock-chip:hover {
    border-color: var(--primary-color);
}

.stock-chip.is-out {
    border-color: color-mix(in srgb, #ef4444 30%, var(--surface-border));
}

.stock-chip__info {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.stock-chip__info strong {
    font-size: 0.8rem;
    font-weight: 700;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.stock-chip__info span {
    font-size: 0.7rem;
    color: var(--text-secondary-color);
}

.staff-clear-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.35rem;
    padding: 3.25rem 1.25rem;
    border-radius: var(--content-border-radius, 12px);
    border: 1px dashed var(--surface-border);
    text-align: center;
}

.staff-clear-state__icon {
    width: 3.2rem;
    height: 3.2rem;
    border-radius: 999px;
    background: color-mix(in srgb, #10b981 12%, var(--surface-card));
    color: #059669;
    display: grid;
    place-items: center;
    margin-bottom: 0.25rem;
}

.staff-clear-state strong {
    font-size: 0.96rem;
    color: var(--text-color);
}

.staff-clear-state p {
    margin: 0;
    font-size: 0.8rem;
    color: var(--text-secondary-color);
}

/* Clinic To-Dos Panel */
.todo-composer {
    display: flex;
    flex-direction: column;
    gap: 0.55rem;
    padding: 0.85rem;
    border-radius: var(--content-border-radius, 12px);
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
}

.todo-composer__row {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.todo-composer__input {
    font-size: 0.84rem;
}

.todo-composer__note-input {
    font-size: 0.78rem;
}

.todo-composer__options {
    display: flex;
    align-items: center;
    gap: 0.38rem;
    flex-wrap: wrap;
}

.todo-opt-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.28rem;
    height: 1.65rem;
    padding: 0 0.58rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-secondary-color);
    font-family: inherit;
    font-size: 0.7rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.15s ease;
}

.todo-opt-chip:hover {
    border-color: var(--primary-color);
    color: var(--text-color);
}

.todo-opt-chip.is-urgent {
    border-color: color-mix(in srgb, #ef4444 40%, var(--surface-border));
    background: color-mix(in srgb, #ef4444 10%, var(--surface-card));
    color: #dc2626;
}

.todo-opt-chip.is-team,
.todo-opt-chip.is-date,
.todo-opt-chip.is-active {
    border-color: color-mix(
        in srgb,
        var(--primary-color) 42%,
        var(--surface-border)
    );
    background: color-mix(
        in srgb,
        var(--primary-color) 10%,
        var(--surface-card)
    );
    color: var(--primary-color);
}

.todo-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    padding: 1.85rem 1rem;
    border-radius: var(--content-border-radius, 12px);
    border: 1px dashed var(--surface-border);
    text-align: center;
    color: var(--text-secondary-color);
}

.todo-empty__icon {
    width: 2.6rem;
    height: 2.6rem;
    border-radius: 999px;
    background: color-mix(in srgb, var(--primary-color) 10%, var(--surface-card));
    color: var(--primary-color);
    display: grid;
    place-items: center;
}

.todo-empty p {
    margin: 0;
    font-size: 0.8rem;
    line-height: 1.45;
    max-width: 19rem;
}

.todo-template-chips {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 0.38rem;
    margin-top: 0.25rem;
}

.todo-template-chip {
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-color);
    padding: 0.28rem 0.6rem;
    border-radius: 999px;
    font-family: inherit;
    font-size: 0.7rem;
    font-weight: 600;
    cursor: pointer;
    transition:
        border-color 0.15s ease,
        color 0.15s ease;
}

.todo-template-chip:hover {
    border-color: var(--primary-color);
    color: var(--primary-color);
}

.todo-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

.todo-item {
    display: flex;
    align-items: flex-start;
    gap: 0.65rem;
    padding: 0.72rem 0.78rem;
    border-radius: 10px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease;
}

.todo-item:hover {
    border-color: color-mix(
        in srgb,
        var(--primary-color) 32%,
        var(--surface-border)
    );
}

.todo-item.is-urgent {
    border-left: 3px solid #ef4444;
}

.todo-item.is-done {
    background: color-mix(
        in srgb,
        var(--surface-ground) 65%,
        var(--surface-card)
    );
    opacity: 0.82;
}

.todo-check-btn {
    width: 1.35rem;
    height: 1.35rem;
    margin-top: 0.08rem;
    border-radius: 999px;
    border: 1.8px solid var(--surface-border);
    background: var(--surface-card);
    color: #ffffff;
    display: grid;
    place-items: center;
    flex-shrink: 0;
    cursor: pointer;
    transition: all 0.15s ease;
}

.todo-check-btn:hover {
    border-color: var(--primary-color);
}

.todo-check-btn.is-checked {
    border-color: #10b981;
    background: #10b981;
}

.todo-item__body {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    min-width: 0;
    flex: 1 1 auto;
}

.todo-item__title {
    font-size: 0.84rem;
    font-weight: 600;
    color: var(--text-color);
    line-height: 1.35;
    word-break: break-word;
}

.todo-item.is-done .todo-item__title {
    text-decoration: line-through;
    color: var(--text-secondary-color);
}

.todo-item__notes {
    margin: 0;
    font-size: 0.75rem;
    color: var(--text-secondary-color);
    line-height: 1.4;
    word-break: break-word;
}

.todo-item__meta {
    display: flex;
    align-items: center;
    gap: 0.35rem;
    flex-wrap: wrap;
}

.todo-meta-tag {
    display: inline-flex;
    align-items: center;
    gap: 0.22rem;
    padding: 0.12rem 0.45rem;
    border-radius: 999px;
    background: var(--surface-ground);
    font-size: 0.66rem;
    font-weight: 700;
    color: var(--text-secondary-color);
}

.todo-meta-tag.is-urgent,
.todo-meta-tag.is-overdue {
    background: color-mix(in srgb, #ef4444 12%, var(--surface-card));
    color: #dc2626;
}

.todo-meta-tag.is-team,
.todo-meta-tag.is-today {
    background: color-mix(
        in srgb,
        var(--primary-color) 11%,
        var(--surface-card)
    );
    color: var(--primary-color);
}

.todo-meta-caption {
    font-size: 0.68rem;
    color: var(--text-secondary-color);
}

.todo-item__actions {
    display: inline-flex;
    align-items: center;
    gap: 0.15rem;
    flex-shrink: 0;
}

.todo-icon-btn {
    width: 1.7rem;
    height: 1.7rem;
    border-radius: 7px;
    border: none;
    background: transparent;
    color: var(--text-secondary-color);
    display: grid;
    place-items: center;
    cursor: pointer;
    transition:
        background-color 0.15s ease,
        color 0.15s ease;
}

.todo-icon-btn:hover {
    background: var(--surface-ground);
    color: var(--text-color);
}

.todo-icon-btn.is-flagged {
    color: #dc2626;
    background: color-mix(in srgb, #ef4444 10%, var(--surface-card));
}

.todo-icon-btn.is-danger:hover {
    background: color-mix(in srgb, #ef4444 12%, var(--surface-card));
    color: #dc2626;
}

/* Today's Clinic Hours Card */
.staff-hours-panel {
    gap: 0.8rem;
}

.staff-hours-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.65rem;
}

.staff-hours-header__title {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    min-width: 0;
}

.staff-hours-header__icon {
    width: 2.1rem;
    height: 2.1rem;
    border-radius: 9px;
    background: color-mix(
        in srgb,
        var(--primary-color) 11%,
        var(--surface-card)
    );
    color: var(--primary-color);
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.staff-hours-header h4 {
    margin: 0;
    font-size: 0.92rem;
    font-weight: 700;
    color: var(--text-color);
}

.staff-hours-header p {
    margin: 0.08rem 0 0;
    font-size: 0.74rem;
    color: var(--text-secondary-color);
}

.staff-hours-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.65rem;
}

.staff-hours-slot {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    padding: 0.75rem 0.85rem;
    border-radius: 10px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
}

.staff-hours-slot.is-live {
    border-color: color-mix(
        in srgb,
        var(--primary-color) 38%,
        var(--surface-border)
    );
    background: color-mix(in srgb, var(--primary-color) 5%, var(--surface-card));
}

.staff-hours-slot.is-closed {
    opacity: 0.72;
}

.staff-hours-slot__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.35rem;
}

.staff-hours-slot__label {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    font-size: 0.74rem;
    font-weight: 700;
    color: var(--text-secondary-color);
}

.staff-hours-pill {
    padding: 0.1rem 0.45rem;
    border-radius: 999px;
    font-size: 0.65rem;
    font-weight: 800;
}

.staff-hours-pill.is-live {
    background: color-mix(in srgb, #10b981 14%, var(--surface-card));
    color: #059669;
}

.staff-hours-pill.is-closed {
    background: color-mix(in srgb, #ef4444 12%, var(--surface-card));
    color: #dc2626;
}

.staff-hours-slot__time {
    font-size: 0.82rem;
    font-weight: 700;
    color: var(--text-color);
}

@media (max-width: 640px) {
    .staff-hero {
        padding: 1.1rem;
    }

    .staff-hero__title {
        font-size: 1.3rem;
    }

    .staff-panel {
        padding: 1rem;
    }

    .staff-hours-grid {
        grid-template-columns: 1fr;
    }
}
</style>
