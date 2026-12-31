<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { echo, echoIsConfigured, useEchoPublic } from '@laravel/echo-vue';
import {
    AlertCircle,
    ArrowRight,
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
import InputText from 'primevue/inputtext';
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

// =========================================================================
// GREETING & SUMMARY METRICS
// =========================================================================
const greetingText = computed<string>(() => {
    const hour = Number(
        new Intl.DateTimeFormat('en-IN', {
            hour: 'numeric',
            hour12: false,
            timeZone: 'Asia/Kolkata',
        }).format(new Date()),
    );

    if (hour < 12) {
        return 'Good morning';
    }

    if (hour < 17) {
        return 'Good afternoon';
    }

    return 'Good evening';
});

const staffFirstName = computed<string>(() => {
    const first = props.staff.name.trim().split(/\s+/)[0];

    return first || 'Team';
});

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

const pharmacyAndVitalsCount = computed<number>(
    () =>
        props.pendingWork.vitalsPending.length +
        props.pendingWork.pharmacyQueue.length +
        props.pendingWork.medicineRequests.length,
);

const attentionTotalCount = computed<number>(
    () =>
        props.pendingWork.courierParcels.length +
        props.pendingWork.followUpsDueToday.length +
        props.pendingWork.lowStockMedicines.length,
);

const heroSubtitle = computed<string>(() => {
    if (hasAnyPendingWork.value) {
        return `${props.activeSession} session active${currentIstTime.value ? ` · ${currentIstTime.value} IST` : ''} · keep the desk and checklist moving calmly.`;
    }

    return `${props.activeSession} session active · all desks and queues are clear right now.`;
});

function pharmacyItemHref(item: PharmacyWorkItem): string {
    if (item.kind === 'medicine_booking') {
        return medicineTracking({
            query: { tab: 'bookings', booking: item.recordId },
        }).url;
    }

    return medicineTracking({ query: { selected: item.recordId } }).url;
}

// =========================================================================
// WORKBOARD FILTERING
// =========================================================================
const activeWorkTab = ref<WorkTab>('all');

const showQueueSection = computed(
    () =>
        (activeWorkTab.value === 'all' || activeWorkTab.value === 'queue') &&
        props.pendingWork.consultationQueue.length > 0,
);
const showVitalsSection = computed(
    () =>
        (activeWorkTab.value === 'all' || activeWorkTab.value === 'vitals') &&
        props.pendingWork.vitalsPending.length > 0,
);
const showPharmacySection = computed(
    () =>
        (activeWorkTab.value === 'all' || activeWorkTab.value === 'pharmacy') &&
        props.pendingWork.pharmacyQueue.length > 0,
);
const showRequestsSection = computed(
    () =>
        (activeWorkTab.value === 'all' || activeWorkTab.value === 'pharmacy') &&
        props.pendingWork.medicineRequests.length > 0,
);
const showParcelsSection = computed(
    () =>
        (activeWorkTab.value === 'all' ||
            activeWorkTab.value === 'logistics') &&
        props.pendingWork.courierParcels.length > 0,
);
const showFollowUpsSection = computed(
    () =>
        (activeWorkTab.value === 'all' ||
            activeWorkTab.value === 'logistics') &&
        props.pendingWork.followUpsDueToday.length > 0,
);
const showLowStockSection = computed(
    () =>
        (activeWorkTab.value === 'all' ||
            activeWorkTab.value === 'pharmacy' ||
            activeWorkTab.value === 'logistics') &&
        props.pendingWork.lowStockMedicines.length > 0,
);

const activeTabHasItems = computed(
    () =>
        showQueueSection.value ||
        showVitalsSection.value ||
        showPharmacySection.value ||
        showRequestsSection.value ||
        showParcelsSection.value ||
        showFollowUpsSection.value ||
        showLowStockSection.value,
);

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

const hasPendingTodos = computed(() =>
    props.todos.some((t) => !t.isCompleted),
);
const hasTeamTodos = computed(() =>
    props.todos.some((t) => !t.isCompleted && t.isShared),
);
</script>

<template>
    <div class="staff-aurora">
        <Head title="Staff Workspace" />

        <!-- Greeting Hero -->
        <section class="staff-hero">
            <div class="staff-hero__copy">
                <div class="staff-hero__eyebrow">
                    <span>{{ props.todayLabel }}</span>
                    <span
                        v-for="role in props.staff.roles"
                        :key="role"
                        class="staff-role-pill"
                    >
                        {{ role }}
                    </span>
                </div>
                <h1 class="staff-hero__title">
                    {{ greetingText }}, {{ staffFirstName }}!
                </h1>
                <p class="staff-hero__sub">{{ heroSubtitle }}</p>
            </div>

            <div
                v-if="props.staff.canManagePatients"
                class="staff-hero__actions"
            >
                <Link
                    :href="bookAppointmentRoute().url"
                    class="staff-pill-btn staff-pill-btn--ghost"
                >
                    <CalendarPlus :size="15" :stroke-width="1.85" />
                    <span>Book Appointment</span>
                </Link>
                <Link
                    :href="bookMedicineRoute().url"
                    class="staff-pill-btn staff-pill-btn--ghost"
                >
                    <PillBottle :size="15" :stroke-width="1.85" />
                    <span>Book Medicine</span>
                </Link>
                <Link
                    :href="booking().url"
                    class="staff-pill-btn staff-pill-btn--dark"
                >
                    <MonitorCheck :size="15" :stroke-width="1.85" />
                    <span>Booking Desk</span>
                </Link>
            </div>
        </section>

        <!-- 3 Airy KPI Cards -->
        <section
            v-if="props.staff.canManagePatients"
            class="staff-kpis"
            aria-label="Shift snapshot"
        >
            <Link :href="booking().url" class="staff-kpi">
                <div class="staff-kpi__head">
                    <span class="staff-sq is-sky" aria-hidden="true">
                        <MonitorCheck :size="17" :stroke-width="1.85" />
                    </span>
                    <span class="staff-kpi__label">Consultation Queue</span>
                </div>
                <div class="staff-kpi__metric">
                    <strong>
                        {{
                            String(
                                props.pendingWork.consultationQueue.length,
                            ).padStart(2, '0')
                        }}
                    </strong>
                    <span>patients waiting</span>
                </div>
                <p class="staff-kpi__foot">
                    {{ props.activeSession }} OPD · {{ props.shortDateLabel }}
                </p>
            </Link>

            <Link :href="medicineTracking().url" class="staff-kpi">
                <div class="staff-kpi__head">
                    <span class="staff-sq is-mint" aria-hidden="true">
                        <PackageCheck :size="17" :stroke-width="1.85" />
                    </span>
                    <span class="staff-kpi__label">Vitals &amp; Pharmacy</span>
                </div>
                <div class="staff-kpi__metric">
                    <strong>
                        {{ String(pharmacyAndVitalsCount).padStart(2, '0') }}
                    </strong>
                    <span>active handoffs</span>
                </div>
                <p class="staff-kpi__foot">
                    {{ props.pendingWork.vitalsPending.length }} vitals ·
                    {{ props.pendingWork.pharmacyQueue.length }} ready ·
                    {{ props.pendingWork.medicineRequests.length }} requests
                </p>
            </Link>

            <Link :href="followUpReminders().url" class="staff-kpi">
                <div class="staff-kpi__head">
                    <span class="staff-sq is-rose" aria-hidden="true">
                        <BellRing :size="17" :stroke-width="1.85" />
                    </span>
                    <span class="staff-kpi__label">Parcels &amp; Alerts</span>
                </div>
                <div class="staff-kpi__metric">
                    <strong>
                        {{ String(attentionTotalCount).padStart(2, '0') }}
                    </strong>
                    <span>items due</span>
                </div>
                <p class="staff-kpi__foot">
                    {{ props.pendingWork.courierParcels.length }} parcels ·
                    {{ props.pendingWork.followUpsDueToday.length }} follow-ups ·
                    {{ props.pendingWork.lowStockMedicines.length }} restock
                </p>
            </Link>
        </section>

        <!-- Quick Shortcuts Strip -->
        <nav
            v-if="props.staff.canManagePatients"
            class="staff-shortcuts"
            aria-label="Quick clinic shortcuts"
        >
            <Link :href="vitalsTracking().url" class="staff-shortcut">
                <HeartPulse :size="14" :stroke-width="1.85" />
                <span>Vitals</span>
            </Link>
            <Link :href="medicineTracking().url" class="staff-shortcut">
                <PackageCheck :size="14" :stroke-width="1.85" />
                <span>Medicine Tracking</span>
            </Link>
            <Link :href="courierParcels().url" class="staff-shortcut">
                <Truck :size="14" :stroke-width="1.85" />
                <span>Courier Parcels</span>
            </Link>
            <Link :href="followUpReminders().url" class="staff-shortcut">
                <BellRing :size="14" :stroke-width="1.85" />
                <span>Follow-Ups</span>
            </Link>
            <Link :href="patients().url" class="staff-shortcut">
                <UserRound :size="14" :stroke-width="1.85" />
                <span>Patients</span>
            </Link>
            <Link :href="medicalCertificates().url" class="staff-shortcut">
                <FileCheck2 :size="14" :stroke-width="1.85" />
                <span>Certificates</span>
            </Link>
            <Link :href="medicines().url" class="staff-shortcut">
                <Pill :size="14" :stroke-width="1.85" />
                <span>Inventory</span>
            </Link>
        </nav>

        <!-- Main 2-Column Workspace -->
        <div
            class="staff-grid"
            :class="{ 'is-single': !props.staff.canManagePatients }"
        >
            <!-- Left: Live Pending Workboard -->
            <section
                v-if="props.staff.canManagePatients"
                class="staff-card"
            >
                <header class="staff-card__head">
                    <div class="staff-card__title-group">
                        <span class="staff-sq is-lavender" aria-hidden="true">
                            <ClipboardList :size="17" :stroke-width="1.85" />
                        </span>
                        <div>
                            <h2 class="staff-card__title">Pending Work</h2>
                            <p class="staff-card__sub">
                                Patients, prescriptions &amp; tasks ready now
                            </p>
                        </div>
                    </div>

                    <div class="staff-seg-pill" role="tablist">
                        <button
                            v-for="tab in [
                                { id: 'all', label: 'All' },
                                { id: 'queue', label: 'Queue' },
                                { id: 'vitals', label: 'Vitals' },
                                { id: 'pharmacy', label: 'Pharmacy' },
                                { id: 'logistics', label: 'Parcels' },
                            ] as Array<{ id: WorkTab; label: string }>"
                            :key="tab.id"
                            type="button"
                            role="tab"
                            :aria-selected="activeWorkTab === tab.id"
                            class="staff-seg-pill__btn"
                            :class="{ 'is-active': activeWorkTab === tab.id }"
                            @click="activeWorkTab = tab.id"
                        >
                            {{ tab.label }}
                        </button>
                    </div>
                </header>

                <div v-if="!activeTabHasItems" class="staff-empty">
                    <CheckCircle2 :size="24" :stroke-width="1.7" />
                    <strong>All caught up!</strong>
                    <span>No pending work in this view right now.</span>
                </div>

                <div v-else class="staff-groups">
                    <!-- 1. Consultation Queue -->
                    <div v-if="showQueueSection" class="staff-group">
                        <div class="staff-group__head">
                            <h3>Consultation Queue</h3>
                            <Link :href="booking().url" class="staff-link">
                                <span>Booking Desk</span>
                                <ArrowRight :size="13" />
                            </Link>
                        </div>

                        <div class="staff-item-list">
                            <article
                                v-for="item in props.pendingWork
                                    .consultationQueue"
                                :key="item.id"
                                class="staff-item"
                            >
                                <div class="staff-item__head">
                                    <strong>
                                        Token #{{ item.token }} ·
                                        {{ item.patientName }}
                                    </strong>
                                    <span>{{ item.session }}</span>
                                </div>
                                <p v-if="item.reason" class="staff-item__inset">
                                    {{ item.reason }}
                                </p>
                                <div class="staff-item__foot">
                                    <div class="staff-pill-row">
                                        <span
                                            v-if="item.needsVitals"
                                            class="staff-status is-amber"
                                        >
                                            Needs vitals
                                        </span>
                                        <span
                                            class="staff-status"
                                            :class="
                                                item.isOnHold
                                                    ? 'is-rose'
                                                    : 'is-sky'
                                            "
                                        >
                                            {{ item.status }}
                                        </span>
                                    </div>
                                    <Link
                                        :href="booking().url"
                                        class="staff-outline-pill"
                                    >
                                        Open Desk
                                    </Link>
                                </div>
                            </article>
                        </div>
                        <Link
                            v-if="props.pendingWork.hasMore.consultationQueue"
                            :href="booking().url"
                            class="staff-more-link"
                        >
                            More patients waiting in Booking Desk →
                        </Link>
                    </div>

                    <!-- 2. Vitals Pending -->
                    <div v-if="showVitalsSection" class="staff-group">
                        <div class="staff-group__head">
                            <h3>Vitals to Record</h3>
                            <Link
                                :href="vitalsTracking().url"
                                class="staff-link"
                            >
                                <span>Vitals Tracking</span>
                                <ArrowRight :size="13" />
                            </Link>
                        </div>

                        <div class="staff-item-list">
                            <article
                                v-for="item in props.pendingWork.vitalsPending"
                                :key="item.id"
                                class="staff-item"
                            >
                                <div class="staff-item__head">
                                    <strong>
                                        Token #{{ item.token }} ·
                                        {{ item.patientName }}
                                    </strong>
                                    <span>{{ item.session }}</span>
                                </div>
                                <div class="staff-item__foot">
                                    <span class="staff-status is-rose">
                                        {{ item.status }}
                                    </span>
                                    <Link
                                        :href="
                                            vitalsTracking({
                                                query: { selected: item.id },
                                            }).url
                                        "
                                        class="staff-outline-pill"
                                    >
                                        Record Vitals
                                    </Link>
                                </div>
                            </article>
                        </div>
                    </div>

                    <!-- 3. Pharmacy Queue -->
                    <div v-if="showPharmacySection" class="staff-group">
                        <div class="staff-group__head">
                            <h3>Ready at Pharmacy Counter</h3>
                            <Link
                                :href="medicineTracking().url"
                                class="staff-link"
                            >
                                <span>Medicine Tracking</span>
                                <ArrowRight :size="13" />
                            </Link>
                        </div>

                        <div class="staff-item-list">
                            <article
                                v-for="item in props.pendingWork.pharmacyQueue"
                                :key="item.key"
                                class="staff-item"
                            >
                                <div class="staff-item__head">
                                    <strong>{{ item.patientName }}</strong>
                                    <span>{{ item.badge }}</span>
                                </div>
                                <p class="staff-item__inset">
                                    {{ item.detail }}
                                    <template v-if="item.daysPrescription">
                                        · {{ item.daysPrescription }}-day Rx
                                    </template>
                                </p>
                                <div class="staff-item__foot">
                                    <span class="staff-status is-mint">
                                        Ready to dispense
                                    </span>
                                    <Link
                                        :href="pharmacyItemHref(item)"
                                        class="staff-outline-pill"
                                    >
                                        Dispense
                                    </Link>
                                </div>
                            </article>
                        </div>
                    </div>

                    <!-- 4. Medicine Requests -->
                    <div v-if="showRequestsSection" class="staff-group">
                        <div class="staff-group__head">
                            <h3>Medicine Requests to Prescribe</h3>
                            <Link
                                :href="
                                    booking({ query: { tab: 'medicines' } }).url
                                "
                                class="staff-link"
                            >
                                <span>Medicine Queue</span>
                                <ArrowRight :size="13" />
                            </Link>
                        </div>

                        <div class="staff-item-list">
                            <article
                                v-for="req in props.pendingWork
                                    .medicineRequests"
                                :key="req.id"
                                class="staff-item"
                            >
                                <div class="staff-item__head">
                                    <strong>{{ req.patientName }}</strong>
                                    <span>{{ req.submittedLabel }}</span>
                                </div>
                                <p class="staff-item__inset">
                                    {{ req.fulfillmentLabel }}
                                    <template v-if="req.requestedDays">
                                        · {{ req.requestedDays }} days requested
                                    </template>
                                </p>
                                <div class="staff-item__foot">
                                    <span
                                        class="staff-status"
                                        :class="
                                            req.isOverdue
                                                ? 'is-rose'
                                                : 'is-lavender'
                                        "
                                    >
                                        {{
                                            req.isOverdue
                                                ? 'Priority'
                                                : 'Pending review'
                                        }}
                                    </span>
                                    <Link
                                        :href="
                                            booking({
                                                query: { tab: 'medicines' },
                                            }).url
                                        "
                                        class="staff-outline-pill"
                                    >
                                        Review
                                    </Link>
                                </div>
                            </article>
                        </div>
                    </div>

                    <!-- 5. Courier Parcels -->
                    <div v-if="showParcelsSection" class="staff-group">
                        <div class="staff-group__head">
                            <h3>Courier Parcels</h3>
                            <Link
                                :href="courierParcels().url"
                                class="staff-link"
                            >
                                <span>Manage Parcels</span>
                                <ArrowRight :size="13" />
                            </Link>
                        </div>

                        <div class="staff-item-list">
                            <article
                                v-for="parcel in props.pendingWork
                                    .courierParcels"
                                :key="parcel.id"
                                class="staff-item"
                            >
                                <div class="staff-item__head">
                                    <strong>{{ parcel.patientName }}</strong>
                                    <span>{{ parcel.dateLabel }}</span>
                                </div>
                                <div class="staff-item__foot">
                                    <span
                                        class="staff-status"
                                        :class="
                                            parcel.status === 'packed'
                                                ? 'is-sky'
                                                : 'is-amber'
                                        "
                                    >
                                        {{ parcel.statusLabel }}
                                    </span>
                                    <Link
                                        :href="courierParcels().url"
                                        class="staff-outline-pill"
                                    >
                                        Dispatch
                                    </Link>
                                </div>
                            </article>
                        </div>
                    </div>

                    <!-- 6. Follow-Ups Due Today -->
                    <div v-if="showFollowUpsSection" class="staff-group">
                        <div class="staff-group__head">
                            <h3>Follow-Up Reminders Due Today</h3>
                            <Link
                                :href="followUpReminders().url"
                                class="staff-link"
                            >
                                <span>Follow-Ups</span>
                                <ArrowRight :size="13" />
                            </Link>
                        </div>

                        <div class="staff-item-list">
                            <article
                                v-for="item in props.pendingWork
                                    .followUpsDueToday"
                                :key="item.key"
                                class="staff-item"
                            >
                                <div class="staff-item__head">
                                    <strong>{{ item.patientName }}</strong>
                                    <span>{{ item.sourceLabel }}</span>
                                </div>
                                <div class="staff-item__foot">
                                    <span class="staff-status is-mint">
                                        {{ item.phone || 'Reminder due' }}
                                    </span>
                                    <Link
                                        :href="followUpReminders().url"
                                        class="staff-outline-pill"
                                    >
                                        Send SMS
                                    </Link>
                                </div>
                            </article>
                        </div>
                    </div>

                    <!-- 7. Low Stock Medicines -->
                    <div v-if="showLowStockSection" class="staff-group">
                        <div class="staff-group__head">
                            <h3>Inventory Restock Needed</h3>
                            <Link :href="medicines().url" class="staff-link">
                                <span>Inventory</span>
                                <ArrowRight :size="13" />
                            </Link>
                        </div>

                        <div class="staff-stock-grid">
                            <Link
                                v-for="med in props.pendingWork
                                    .lowStockMedicines"
                                :key="med.id"
                                :href="medicines().url"
                                class="staff-stock-chip"
                            >
                                <div>
                                    <strong>{{ med.name }}</strong>
                                    <small v-if="med.category || med.size">
                                        {{
                                            [med.category, med.size]
                                                .filter(Boolean)
                                                .join(' · ')
                                        }}
                                    </small>
                                </div>
                                <span
                                    class="staff-status"
                                    :class="
                                        med.isOutOfStock
                                            ? 'is-rose'
                                            : 'is-amber'
                                    "
                                >
                                    {{
                                        med.isOutOfStock
                                            ? 'Out of stock'
                                            : 'Low stock'
                                    }}
                                </span>
                            </Link>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Right Column: Tasks & To-Dos + Today's Clinic Hours -->
            <div class="staff-side">
                <aside class="staff-card">
                    <header class="staff-card__head">
                        <div class="staff-card__title-group">
                            <span class="staff-sq is-mint" aria-hidden="true">
                                <CheckSquare :size="17" :stroke-width="1.85" />
                            </span>
                            <div>
                                <h2 class="staff-card__title">
                                    Tasks &amp; To-Dos
                                </h2>
                                <p class="staff-card__sub">
                                    Personal &amp; team checklist
                                </p>
                            </div>
                        </div>

                        <div class="staff-feed-toggle" role="tablist">
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="activeTodoTab === 'pending'"
                                class="staff-feed-toggle__btn"
                                :class="{
                                    'is-active': activeTodoTab === 'pending',
                                }"
                                @click="activeTodoTab = 'pending'"
                            >
                                Open
                                <span
                                    v-if="hasPendingTodos"
                                    class="staff-mini-dot"
                                />
                            </button>
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="activeTodoTab === 'team'"
                                class="staff-feed-toggle__btn"
                                :class="{
                                    'is-active': activeTodoTab === 'team',
                                }"
                                @click="activeTodoTab = 'team'"
                            >
                                Team
                                <span
                                    v-if="hasTeamTodos"
                                    class="staff-mini-dot is-sky"
                                />
                            </button>
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="activeTodoTab === 'done'"
                                class="staff-feed-toggle__btn"
                                :class="{
                                    'is-active': activeTodoTab === 'done',
                                }"
                                @click="activeTodoTab = 'done'"
                            >
                                Done
                            </button>
                        </div>
                    </header>

                    <!-- Quick Add Composer -->
                    <form class="todo-form" @submit.prevent="submitTodo">
                        <div class="todo-form__row">
                            <InputText
                                v-model="todoForm.title"
                                placeholder="What needs to be done?"
                                maxlength="255"
                                class="todo-input"
                                :invalid="Boolean(todoForm.errors.title)"
                                :disabled="todoForm.processing"
                                fluid
                            />
                            <button
                                type="submit"
                                class="staff-pill-btn staff-pill-btn--dark staff-pill-btn--sm"
                                :disabled="
                                    !todoForm.title.trim() ||
                                    todoForm.processing
                                "
                            >
                                <Plus :size="14" :stroke-width="2" />
                                <span>Add</span>
                            </button>
                        </div>
                        <InputError :message="todoForm.errors.title" />

                        <InputText
                            v-if="showNoteInput"
                            v-model="todoForm.notes"
                            placeholder="Optional note (patient name, detail, etc.)..."
                            maxlength="500"
                            class="todo-input"
                            :disabled="todoForm.processing"
                            fluid
                        />

                        <div class="todo-chips">
                            <button
                                type="button"
                                class="todo-chip"
                                :class="{
                                    'is-rose': todoForm.priority === 'high',
                                }"
                                @click="
                                    todoForm.priority =
                                        todoForm.priority === 'high'
                                            ? 'normal'
                                            : 'high'
                                "
                            >
                                <Flag :size="11" />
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
                                class="todo-chip"
                                :class="{ 'is-sky': todoForm.is_shared }"
                                @click="
                                    todoForm.is_shared = !todoForm.is_shared
                                "
                            >
                                <Users v-if="todoForm.is_shared" :size="11" />
                                <Lock v-else :size="11" />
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
                                class="todo-chip"
                                :class="{
                                    'is-mint': todoForm.due_date === props.today,
                                }"
                                @click="
                                    setDuePreset(
                                        todoForm.due_date === props.today
                                            ? 'none'
                                            : 'today',
                                    )
                                "
                            >
                                <Calendar :size="11" />
                                <span>Today</span>
                            </button>
                            <button
                                type="button"
                                class="todo-chip"
                                :class="{
                                    'is-mint':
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
                                class="todo-chip"
                                :class="{ 'is-lavender': showNoteInput }"
                                @click="showNoteInput = !showNoteInput"
                            >
                                <span>
                                    {{ showNoteInput ? 'Hide Note' : '+ Note' }}
                                </span>
                            </button>
                        </div>
                    </form>

                    <!-- Checklist -->
                    <div v-if="filteredTodos.length === 0" class="staff-empty">
                        <Sparkles
                            v-if="activeTodoTab !== 'done'"
                            :size="20"
                            :stroke-width="1.7"
                        />
                        <CheckCircle2 v-else :size="20" :stroke-width="1.7" />
                        <span v-if="activeTodoTab === 'done'">
                            Completed tasks will appear here.
                        </span>
                        <span v-else-if="activeTodoTab === 'team'">
                            No shared clinic tasks right now.
                        </span>
                        <template v-else>
                            <span>Quick-add a task:</span>
                            <div class="todo-templates">
                                <button
                                    v-for="tpl in quickTodoTemplates"
                                    :key="tpl"
                                    type="button"
                                    class="todo-template-btn"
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
                            class="todo-row"
                            :class="{
                                'is-done': todo.isCompleted,
                                'is-urgent':
                                    !todo.isCompleted &&
                                    todo.priority === 'high',
                            }"
                        >
                            <button
                                type="button"
                                class="todo-check"
                                :class="{ 'is-checked': todo.isCompleted }"
                                :disabled="busyTodoIds.includes(todo.id)"
                                :aria-label="
                                    todo.isCompleted
                                        ? 'Mark task incomplete'
                                        : 'Mark task done'
                                "
                                @click="toggleTodo(todo)"
                            >
                                <Check
                                    v-if="todo.isCompleted"
                                    :size="12"
                                    :stroke-width="2.6"
                                />
                            </button>

                            <div class="todo-row__body">
                                <strong class="todo-row__title">
                                    {{ todo.title }}
                                </strong>
                                <p v-if="todo.notes" class="todo-row__note">
                                    {{ todo.notes }}
                                </p>
                                <div class="todo-row__meta">
                                    <span
                                        v-if="
                                            !todo.isCompleted &&
                                            todo.priority === 'high'
                                        "
                                        class="staff-status is-rose"
                                    >
                                        <AlertCircle :size="10" />
                                        <span>Urgent</span>
                                    </span>
                                    <span
                                        v-if="todo.isShared"
                                        class="staff-status is-sky"
                                    >
                                        <Users :size="10" />
                                        <span>Team</span>
                                    </span>
                                    <span
                                        v-if="todo.dueDateLabel"
                                        class="staff-status"
                                        :class="
                                            todo.isOverdue
                                                ? 'is-rose'
                                                : todo.isDueToday
                                                  ? 'is-amber'
                                                  : 'is-mint'
                                        "
                                    >
                                        <Clock :size="10" />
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
                                    <small
                                        v-if="
                                            todo.isCompleted &&
                                            todo.completedByName
                                        "
                                        class="todo-caption"
                                    >
                                        Done by {{ todo.completedByName }}
                                    </small>
                                    <small
                                        v-else-if="
                                            todo.isShared && !todo.isMine
                                        "
                                        class="todo-caption"
                                    >
                                        By {{ todo.ownerName }}
                                    </small>
                                </div>
                            </div>

                            <div class="todo-row__actions">
                                <button
                                    v-if="!todo.isCompleted"
                                    type="button"
                                    class="todo-icon-btn"
                                    :class="{
                                        'is-flagged': todo.priority === 'high',
                                    }"
                                    :disabled="busyTodoIds.includes(todo.id)"
                                    :aria-label="
                                        todo.priority === 'high'
                                            ? 'Remove urgent priority'
                                            : 'Mark as urgent'
                                    "
                                    @click="toggleTodoPriority(todo)"
                                >
                                    <Flag :size="13" />
                                </button>
                                <button
                                    type="button"
                                    class="todo-icon-btn is-danger"
                                    :disabled="busyTodoIds.includes(todo.id)"
                                    aria-label="Delete task"
                                    @click="deleteTodo(todo)"
                                >
                                    <Trash2 :size="13" />
                                </button>
                            </div>
                        </li>
                    </ul>
                </aside>

                <!-- Today's Clinic Hours -->
                <section class="staff-card">
                    <header class="staff-card__head">
                        <div class="staff-card__title-group">
                            <span class="staff-sq is-amber" aria-hidden="true">
                                <Clock :size="16" :stroke-width="1.85" />
                            </span>
                            <div>
                                <h3 class="staff-card__title">
                                    Today's Clinic Hours
                                </h3>
                                <p class="staff-card__sub">
                                    {{ props.todayLabel }}
                                </p>
                            </div>
                        </div>
                        <Link
                            v-if="
                                props.staff.canManagePatients ||
                                props.staff.canManageStaff
                            "
                            :href="bookingSettings().url"
                            class="staff-link"
                        >
                            <span>Manage</span>
                            <ArrowRight :size="13" />
                        </Link>
                    </header>

                    <div class="hours-grid">
                        <div
                            class="hours-card"
                            :class="{
                                'is-live':
                                    props.activeSession === 'Morning' &&
                                    !props.sessionTimings.morning.closed,
                            }"
                        >
                            <div class="hours-card__top">
                                <span class="hours-card__label">
                                    <Sun :size="14" />
                                    <span>Morning</span>
                                </span>
                                <span
                                    v-if="props.sessionTimings.morning.closed"
                                    class="staff-status is-rose"
                                >
                                    Closed
                                </span>
                                <span
                                    v-else-if="
                                        props.activeSession === 'Morning'
                                    "
                                    class="staff-status is-mint"
                                >
                                    Active
                                </span>
                            </div>
                            <strong>
                                {{
                                    props.sessionTimings.morning.closed
                                        ? 'Session closed today'
                                        : props.sessionTimings.morning.hours ||
                                          'Standard hours'
                                }}
                            </strong>
                        </div>

                        <div
                            class="hours-card"
                            :class="{
                                'is-live':
                                    props.activeSession === 'Evening' &&
                                    !props.sessionTimings.evening.closed,
                            }"
                        >
                            <div class="hours-card__top">
                                <span class="hours-card__label">
                                    <Moon :size="14" />
                                    <span>Evening</span>
                                </span>
                                <span
                                    v-if="props.sessionTimings.evening.closed"
                                    class="staff-status is-rose"
                                >
                                    Closed
                                </span>
                                <span
                                    v-else-if="
                                        props.activeSession === 'Evening'
                                    "
                                    class="staff-status is-mint"
                                >
                                    Active
                                </span>
                            </div>
                            <strong>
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
.staff-aurora {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

/* Pastel Squircles */
.staff-sq {
    width: 34px;
    height: 34px;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.staff-sq.is-sky {
    background: #e8f4fd;
    color: #0284c7;
}
.staff-sq.is-mint {
    background: #e6f7f1;
    color: #0b6e5c;
}
.staff-sq.is-rose {
    background: #feeeed;
    color: #dc2626;
}
.staff-sq.is-lavender {
    background: #f1ecfe;
    color: #7c3aed;
}
.staff-sq.is-amber {
    background: #fef6df;
    color: #b45309;
}

:global(html.app-dark .staff-sq.is-sky) {
    background: rgba(2, 132, 199, 0.16);
    color: #38bdf8;
}
:global(html.app-dark .staff-sq.is-mint) {
    background: rgba(30, 196, 165, 0.16);
    color: #2dd4bf;
}
:global(html.app-dark .staff-sq.is-rose) {
    background: rgba(220, 38, 38, 0.16);
    color: #f87171;
}
:global(html.app-dark .staff-sq.is-lavender) {
    background: rgba(124, 58, 237, 0.18);
    color: #a78bfa;
}
:global(html.app-dark .staff-sq.is-amber) {
    background: rgba(217, 119, 6, 0.18);
    color: #fbbf24;
}

/* Greeting Hero */
.staff-hero {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 18px;
    flex-wrap: wrap;
    padding: 6px 2px 4px;
}

.staff-hero__copy {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.staff-hero__eyebrow {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
    font-size: 0.85rem;
    font-weight: 500;
    color: var(--mc-ink-2, #4c5b61);
}

.staff-role-pill {
    padding: 2px 9px;
    border-radius: 999px;
    background: var(--mc-brand-soft, #e9f7f2);
    border: 1px solid var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
    font-size: 0.68rem;
    font-weight: 700;
    text-transform: capitalize;
}

.staff-hero__title {
    margin: 0;
    font-size: clamp(1.9rem, 3.1vw, 2.45rem);
    font-weight: 600;
    letter-spacing: -0.035em;
    line-height: 1.1;
    color: var(--mc-ink, #11181c);
}

.staff-hero__sub {
    margin: 2px 0 0;
    font-size: 0.92rem;
    color: var(--mc-ink-2, #4c5b61);
}

.staff-hero__actions {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.staff-pill-btn {
    height: 38px;
    padding: 0 16px;
    border-radius: 999px;
    font-family: inherit;
    font-size: 0.83rem;
    font-weight: 600;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    white-space: nowrap;
    cursor: pointer;
    transition:
        background-color 0.15s ease,
        transform 0.15s ease;
}

.staff-pill-btn--sm {
    height: 36px;
    padding: 0 14px;
    font-size: 0.8rem;
}

.staff-pill-btn:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.staff-pill-btn--ghost {
    background: var(--mc-surface-glass, rgba(255, 255, 255, 0.88));
    border: 1px solid var(--mc-line-strong, rgba(15, 23, 26, 0.12));
    color: var(--mc-ink, #11181c);
}

.staff-pill-btn--dark {
    background: var(--mc-pill-dark, #141c1f);
    border: 1px solid transparent;
    color: var(--mc-pill-dark-ink, #ffffff);
}

/* KPI Row */
.staff-kpis {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
}

.staff-kpi {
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

.staff-kpi:hover {
    transform: translateY(-2px);
    background-color: var(--mc-glass-bg-strong, rgba(255, 255, 255, 0.68));
    border-color: var(--mc-glass-border, rgba(255, 255, 255, 0.96));
    box-shadow: var(--mc-glass-shadow-hover, var(--mc-glass-shadow));
}

.staff-kpi__head {
    display: flex;
    align-items: center;
    gap: 11px;
}

.staff-kpi__label {
    font-size: 0.9rem;
    font-weight: 500;
    color: var(--mc-ink, #11181c);
}

.staff-kpi__metric {
    display: flex;
    align-items: baseline;
    gap: 10px;
}

.staff-kpi__metric strong {
    font-size: clamp(2.05rem, 2.7vw, 2.45rem);
    font-weight: 500;
    letter-spacing: -0.04em;
    line-height: 1;
    color: var(--mc-ink, #11181c);
    font-variant-numeric: tabular-nums;
}

.staff-kpi__metric span {
    font-size: 0.86rem;
    color: var(--mc-ink-2, #4c5b61);
}

.staff-kpi__foot {
    margin: 0;
    font-size: 0.81rem;
    color: var(--mc-ink-2, #4c5b61);
}

/* Shortcuts */
.staff-shortcuts {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.staff-shortcut {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 14px;
    border-radius: 999px;
    border: 1px solid var(--mc-glass-border, rgba(255, 255, 255, 0.86));
    background-color: var(--mc-glass-bg, rgba(255, 255, 255, 0.46));
    background-image: var(--mc-glass-sheen);
    color: var(--mc-ink-2, #4c5b61);
    font-size: 0.79rem;
    font-weight: 600;
    text-decoration: none;
    transition:
        background-color 0.14s ease,
        color 0.14s ease,
        border-color 0.14s ease;
}

.staff-shortcut:hover {
    background-color: var(--mc-glass-bg-strong, rgba(255, 255, 255, 0.68));
    color: var(--mc-brand, #0b6e5c);
    border-color: var(--mc-brand-border, #bfe8db);
}

/* Main Grid */
.staff-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.55fr) minmax(320px, 1fr);
    gap: 18px;
    align-items: start;
}

.staff-grid.is-single {
    grid-template-columns: 1fr;
}

.staff-side {
    display: flex;
    flex-direction: column;
    gap: 18px;
    min-width: 0;
}

.staff-card {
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

.staff-card__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}

.staff-card__title-group {
    display: flex;
    align-items: center;
    gap: 11px;
    min-width: 0;
}

.staff-card__title {
    margin: 0;
    font-size: 1rem;
    font-weight: 600;
    letter-spacing: -0.02em;
    color: var(--mc-ink, #11181c);
}

.staff-card__sub {
    margin: 1px 0 0;
    font-size: 0.76rem;
    color: var(--mc-ink-3, #7b8a90);
}

/* Segmented Pills */
.staff-seg-pill,
.staff-feed-toggle {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    padding: 3px;
    border-radius: 999px;
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    flex-wrap: wrap;
}

.staff-seg-pill__btn,
.staff-feed-toggle__btn {
    height: 29px;
    padding: 0 12px;
    border-radius: 999px;
    border: none;
    background: transparent;
    color: var(--mc-ink-2, #4c5b61);
    font-family: inherit;
    font-size: 0.76rem;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    cursor: pointer;
}

.staff-seg-pill__btn.is-active {
    background: var(--mc-surface, #ffffff);
    color: var(--mc-ink, #11181c);
    box-shadow: 0 2px 8px -3px rgba(15, 23, 26, 0.12);
}

.staff-feed-toggle__btn.is-active {
    background: var(--mc-brand, #0b6e5c);
    color: #ffffff;
}

.staff-mini-dot {
    width: 6px;
    height: 6px;
    border-radius: 999px;
    background: currentColor;
    opacity: 0.85;
}

/* Work Groups */
.staff-groups {
    display: flex;
    flex-direction: column;
    gap: 18px;
}

.staff-group {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.staff-group__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}

.staff-group__head h3 {
    margin: 0;
    font-size: 0.84rem;
    font-weight: 700;
    color: var(--mc-ink-2, #4c5b61);
}

.staff-link {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 0.78rem;
    font-weight: 600;
    color: var(--mc-brand, #0b6e5c);
    text-decoration: none;
}

.staff-item-list {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.staff-item {
    padding: 14px 16px;
    border-radius: var(--mc-radius-inner, 14px);
    border: 1px solid var(--mc-glass-border, rgba(255, 255, 255, 0.72));
    background: var(--mc-glass-bg-subtle, rgba(255, 255, 255, 0.42));
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.staff-item__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}

.staff-item__head strong {
    font-size: 0.88rem;
    font-weight: 600;
    color: var(--mc-ink, #11181c);
}

.staff-item__head span {
    font-size: 0.72rem;
    color: var(--mc-ink-3, #7b8a90);
    white-space: nowrap;
}

.staff-item__inset {
    margin: 0;
    padding: 9px 12px;
    border-radius: 10px;
    background: var(--mc-glass-bg-subtle, rgba(255, 255, 255, 0.42));
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.06));
    font-size: 0.79rem;
    line-height: 1.45;
    color: var(--mc-ink-2, #4c5b61);
}

.staff-item__foot {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
}

.staff-pill-row {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
}

.staff-status {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 3px 10px;
    border-radius: 999px;
    font-size: 0.71rem;
    font-weight: 600;
    white-space: nowrap;
}

.staff-status.is-mint {
    background: #e6f7f1;
    color: #0b6e5c;
}
.staff-status.is-amber {
    background: #fef6df;
    color: #b45309;
}
.staff-status.is-rose {
    background: #feeeed;
    color: #dc2626;
}
.staff-status.is-sky {
    background: #e8f4fd;
    color: #0284c7;
}
.staff-status.is-lavender {
    background: #f1ecfe;
    color: #7c3aed;
}

:global(html.app-dark .staff-status.is-mint) {
    background: rgba(30, 196, 165, 0.16);
    color: #2dd4bf;
}
:global(html.app-dark .staff-status.is-amber) {
    background: rgba(217, 119, 6, 0.2);
    color: #fbbf24;
}
:global(html.app-dark .staff-status.is-rose) {
    background: rgba(220, 38, 38, 0.2);
    color: #f87171;
}
:global(html.app-dark .staff-status.is-sky) {
    background: rgba(2, 132, 199, 0.2);
    color: #38bdf8;
}
:global(html.app-dark .staff-status.is-lavender) {
    background: rgba(124, 58, 237, 0.2);
    color: #c4b5fd;
}

.staff-outline-pill {
    display: inline-flex;
    align-items: center;
    height: 30px;
    padding: 0 13px;
    border-radius: 999px;
    border: 1px solid var(--mc-glass-border, rgba(255, 255, 255, 0.82));
    background: var(--mc-glass-bg-strong, rgba(255, 255, 255, 0.74));
    color: var(--mc-ink, #11181c);
    font-size: 0.75rem;
    font-weight: 600;
    text-decoration: none;
    white-space: nowrap;
}

.staff-outline-pill:hover {
    background: var(--mc-subtle, #f5f7f6);
    border-color: var(--mc-brand-border, #bfe8db);
}

.staff-more-link {
    font-size: 0.78rem;
    font-weight: 600;
    color: var(--mc-brand, #0b6e5c);
    text-decoration: none;
}

.staff-stock-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
}

.staff-stock-chip {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 10px 12px;
    border-radius: 12px;
    background: var(--mc-glass-bg-subtle, rgba(255, 255, 255, 0.42));
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.06));
    text-decoration: none;
    color: inherit;
}

.staff-stock-chip strong {
    display: block;
    font-size: 0.82rem;
    font-weight: 600;
    color: var(--mc-ink, #11181c);
}

.staff-stock-chip small {
    font-size: 0.71rem;
    color: var(--mc-ink-3, #7b8a90);
}

/* To-Do Composer & List */
.todo-form {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.todo-form__row {
    display: flex;
    align-items: center;
    gap: 8px;
}

.todo-input {
    border-radius: 12px !important;
    font-size: 0.83rem !important;
}

.todo-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
}

.todo-chip {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 4px 10px;
    border-radius: 999px;
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.09));
    background: var(--mc-subtle, #f5f7f6);
    color: var(--mc-ink-2, #4c5b61);
    font-family: inherit;
    font-size: 0.71rem;
    font-weight: 600;
    cursor: pointer;
}

.todo-chip.is-rose {
    background: #feeeed;
    border-color: rgba(220, 38, 38, 0.25);
    color: #dc2626;
}
.todo-chip.is-sky {
    background: #e8f4fd;
    border-color: rgba(2, 132, 199, 0.25);
    color: #0284c7;
}
.todo-chip.is-mint {
    background: #e6f7f1;
    border-color: rgba(11, 110, 92, 0.25);
    color: #0b6e5c;
}
.todo-chip.is-lavender {
    background: #f1ecfe;
    border-color: rgba(124, 58, 237, 0.25);
    color: #7c3aed;
}

.todo-templates {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 6px;
    margin-top: 4px;
}

.todo-template-btn {
    padding: 5px 11px;
    border-radius: 999px;
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.1));
    background: var(--mc-surface, #ffffff);
    color: var(--mc-ink-2, #4c5b61);
    font-family: inherit;
    font-size: 0.72rem;
    font-weight: 500;
    cursor: pointer;
}

.todo-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.todo-row {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 12px 13px;
    border-radius: 14px;
    border: 1px solid var(--mc-glass-border, rgba(255, 255, 255, 0.72));
    background: var(--mc-glass-bg-subtle, rgba(255, 255, 255, 0.42));
}

.todo-row.is-urgent {
    border-color: rgba(220, 38, 38, 0.24);
}

.todo-row.is-done {
    opacity: 0.68;
}

.todo-check {
    width: 20px;
    height: 20px;
    border-radius: 999px;
    border: 1.8px solid var(--mc-line-strong, rgba(15, 23, 26, 0.22));
    background: transparent;
    color: #ffffff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    flex-shrink: 0;
    margin-top: 1px;
}

.todo-check.is-checked {
    background: var(--mc-brand, #0b6e5c);
    border-color: var(--mc-brand, #0b6e5c);
}

.todo-row__body {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 5px;
}

.todo-row__title {
    font-size: 0.84rem;
    font-weight: 600;
    color: var(--mc-ink, #11181c);
}

.todo-row.is-done .todo-row__title {
    text-decoration: line-through;
}

.todo-row__note {
    margin: 0;
    padding: 6px 10px;
    border-radius: 8px;
    background: var(--mc-subtle, #f5f7f6);
    font-size: 0.75rem;
    color: var(--mc-ink-2, #4c5b61);
}

.todo-row__meta {
    display: flex;
    align-items: center;
    gap: 5px;
    flex-wrap: wrap;
}

.todo-caption {
    font-size: 0.7rem;
    color: var(--mc-ink-3, #7b8a90);
}

.todo-row__actions {
    display: inline-flex;
    align-items: center;
    gap: 2px;
    flex-shrink: 0;
}

.todo-icon-btn {
    width: 28px;
    height: 28px;
    border-radius: 999px;
    border: none;
    background: transparent;
    color: var(--mc-ink-3, #7b8a90);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
}

.todo-icon-btn:hover {
    background: var(--mc-subtle, #f5f7f6);
    color: var(--mc-ink, #11181c);
}

.todo-icon-btn.is-flagged {
    color: #dc2626;
}

.todo-icon-btn.is-danger:hover {
    color: #dc2626;
}

/* Clinic Hours */
.hours-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
}

.hours-card {
    padding: 13px 14px;
    border-radius: 14px;
    background: var(--mc-glass-bg-subtle, rgba(255, 255, 255, 0.42));
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.06));
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.hours-card.is-live {
    background: var(--mc-brand-soft, #e9f7f2);
    border-color: var(--mc-brand-border, #bfe8db);
}

.hours-card__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 6px;
}

.hours-card__label {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 0.78rem;
    font-weight: 600;
    color: var(--mc-ink-2, #4c5b61);
}

.hours-card strong {
    font-size: 0.84rem;
    font-weight: 600;
    color: var(--mc-ink, #11181c);
}

/* Empty State */
.staff-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 26px 16px;
    border-radius: 14px;
    background: var(--mc-glass-bg-subtle, rgba(255, 255, 255, 0.42));
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.06));
    color: var(--mc-ink-3, #7b8a90);
    font-size: 0.82rem;
    text-align: center;
}

.staff-empty strong {
    color: var(--mc-ink, #11181c);
}

/* Responsive */
@media (max-width: 1100px) {
    .staff-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 780px) {
    .staff-kpis,
    .staff-stock-grid,
    .hours-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 640px) {
    .staff-card,
    .staff-kpi {
        padding: 16px;
        border-radius: 18px;
    }

    .staff-hero__actions {
        width: 100%;
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
    }

    .staff-pill-btn {
        flex: 0 1 auto;
        height: 36px;
        padding: 0 0.95rem;
        font-size: 0.82rem;
        justify-content: center;
    }
}
</style>
