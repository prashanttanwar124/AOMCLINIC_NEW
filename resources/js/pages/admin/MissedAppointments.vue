<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import Avatar from 'primevue/avatar';
import Button from 'primevue/button';
import Column from 'primevue/column';
import DataTable from 'primevue/datatable';
import DatePicker from 'primevue/datepicker';
import Dialog from 'primevue/dialog';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import ToggleSwitch from 'primevue/toggleswitch';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AdminSearchInput from '@/components/AdminSearchInput.vue';
import PatientHistorySidebar from '@/components/PatientHistorySidebar.vue';
import { useAdminHeaderTeleport } from '@/composables/useAdminHeaderTeleport';
import { booking, dashboard } from '@/routes';
import {
    appointments as appointmentsRoute,
    missedAppointments as missedAppointmentsRoute,
    patients as patientsRoute,
} from '@/routes/admin';
import {
    destroy as destroyMissedLogRoute,
    patientControls as updatePatientControlsRoute,
} from '@/routes/admin/missed-appointments';

type MissedRecord = {
    id: number;
    patientId: number | null;
    patientName: string;
    patientPhone: string | null;
    appointmentDate: string | null;
    appointmentDateLabel: string;
    session: string;
    tokenNumber: string | null;
    appointmentType: string;
    lastStatus: 'pending' | 'on_hold' | 'complete';
    lastStatusLabel: string;
    source: 'nightly_cleanup' | 'staff_deleted';
    sourceLabel: string;
    deletedByName: string | null;
    purpose: string | null;
    archivedAtLabel: string;
    totalMissedCount: number;
    noShowFlagged: boolean;
    bookingBlocked: boolean;
    bookingBlockedReason: string | null;
};

type MissedPatientRow = {
    id: number;
    name: string;
    phone: string | null;
    totalMissedCount: number;
    recentMissedCount: number;
    lastMissedDateLabel: string | null;
    noShowFlagged: boolean;
    bookingBlocked: boolean;
    bookingBlockedReason: string | null;
    noShowFlaggedAtLabel: string | null;
    bookingBlockedAtLabel: string | null;
};

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    links: PaginationLink[];
    total: number;
    from: number | null;
    to: number | null;
    per_page: number;
};

type Summary = {
    total: number;
    today: number;
    nightlyCleanup: number;
    staffDeleted: number;
    flaggedPatients: number;
    blockedPatients: number;
    patientsCount: number;
};

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Missed Appointments', href: missedAppointmentsRoute() },
        ],
    },
});

const props = defineProps<{
    tab: 'log' | 'patients';
    records: Paginated<MissedRecord>;
    patients: Paginated<MissedPatientRow>;
    summary: Summary;
    filters: {
        search: string | null;
        source: string | null;
        last_status: string | null;
        session: string | null;
        date_preset?: string | null;
        date_from: string | null;
        date_to: string | null;
        patient_filter: string;
        perPage?: number;
    };
    perPageOptions?: number[];
    clinicToday?: string;
}>();

const canTeleportActions = useAdminHeaderTeleport();
const viewMode = ref<'date_wise' | 'list'>('date_wise');

function parseLocalDate(iso: string | null | undefined): Date | null {
    if (!iso) {
        return null;
    }

    const parts = iso.split('T')[0].split('-').map(Number);

    if (parts.length === 3 && !parts.some(Number.isNaN)) {
        return new Date(parts[0], parts[1] - 1, parts[2]);
    }

    return null;
}

function toIsoDate(date: Date | null): string | undefined {
    if (!date) {
        return undefined;
    }

    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
}

const todayIso = computed(
    () => props.clinicToday ?? toIsoDate(new Date()) ?? '',
);

const activeTab = ref<'log' | 'patients'>(props.tab);
const searchQuery = ref(props.filters.search ?? '');
const sourceFilter = ref<string | null>(props.filters.source ?? null);
const statusFilter = ref<string | null>(props.filters.last_status ?? null);
const sessionFilter = ref<string | null>(props.filters.session ?? null);
const datePresetFilter = ref<string | null>(props.filters.date_preset ?? null);
const dateFromFilter = ref<Date | null>(parseLocalDate(props.filters.date_from));
const dateToFilter = ref<Date | null>(parseLocalDate(props.filters.date_to));
const patientFilter = ref<string>(props.filters.patient_filter || 'all');
const perPage = ref<number>(props.filters.perPage ?? 15);
const allowedPerPageOptions = computed(
    () => props.perPageOptions ?? [15, 25, 50, 100],
);

watch(
    () => props.tab,
    (next) => {
        activeTab.value = next;
    },
);

const datePresets = [
    { label: 'All Dates', value: 'all' },
    { label: 'Today', value: 'today' },
    { label: 'Yesterday', value: 'yesterday' },
    { label: 'This Week', value: 'this_week' },
    { label: 'Last 7 Days', value: 'last_7_days' },
    { label: 'This Month', value: 'this_month' },
    { label: 'Last 30 Days', value: 'last_30_days' },
];

const sourceOptions = [
    { label: '11:55 PM Cleanup', value: 'nightly_cleanup' },
    { label: 'Deleted by Staff', value: 'staff_deleted' },
];

const statusOptions = [
    { label: 'Pending', value: 'pending' },
    { label: 'On Hold', value: 'on_hold' },
    { label: 'Completed', value: 'complete' },
];

const sessionOptions = [
    { label: 'Morning Session', value: 'Morning' },
    { label: 'Evening Session', value: 'Evening' },
];

const patientFilterSegments = [
    { label: 'All Missed', value: 'all' },
    { label: 'Repeat (2+)', value: 'repeat' },
    { label: 'Red Badge ON', value: 'flagged' },
    { label: 'Online Blocked', value: 'blocked' },
];

let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null;

function applyFilters(): void {
    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer);
        searchDebounceTimer = null;
    }

    router.cancelAll();
    router.get(
        missedAppointmentsRoute({
            query: {
                tab: activeTab.value,
                search: searchQuery.value.trim() || undefined,
                source: sourceFilter.value || undefined,
                last_status: statusFilter.value || undefined,
                session: sessionFilter.value || undefined,
                date_preset: datePresetFilter.value || undefined,
                date_from: toIsoDate(dateFromFilter.value),
                date_to: toIsoDate(dateToFilter.value),
                patient_filter:
                    patientFilter.value !== 'all'
                        ? patientFilter.value
                        : undefined,
                perPage: perPage.value !== 15 ? perPage.value : undefined,
            },
        }).url,
        {},
        {
            only: ['records', 'patients', 'summary', 'filters', 'tab'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

watch(searchQuery, (val) => {
    if (val.trim() === (props.filters.search ?? '').trim()) {
        return;
    }

    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer);
    }

    searchDebounceTimer = setTimeout(() => {
        applyFilters();
    }, 400);
});

onBeforeUnmount(() => {
    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer);
    }
});

function switchTab(nextTab: 'log' | 'patients'): void {
    if (activeTab.value === nextTab) {
        return;
    }

    activeTab.value = nextTab;
    applyFilters();
}

function selectDatePreset(preset: string): void {
    if (datePresetFilter.value === preset && preset !== 'all') {
        datePresetFilter.value = 'all';
    } else {
        datePresetFilter.value = preset === 'all' ? null : preset;
    }

    dateFromFilter.value = null;
    dateToFilter.value = null;
    applyFilters();
}

function onCustomDateChange(): void {
    datePresetFilter.value = null;

    if (
        dateFromFilter.value &&
        dateToFilter.value &&
        dateToFilter.value < dateFromFilter.value
    ) {
        dateToFilter.value = new Date(dateFromFilter.value.getTime());
    }

    applyFilters();
}

function quickFilterSource(
    source: 'nightly_cleanup' | 'staff_deleted' | null,
): void {
    activeTab.value = 'log';
    sourceFilter.value = sourceFilter.value === source ? null : source;
    applyFilters();
}

function openFlaggedOrBlockedPatients(): void {
    activeTab.value = 'patients';
    patientFilter.value =
        props.summary.blockedPatients > 0 ? 'blocked' : 'flagged';
    applyFilters();
}

function selectPatientFilter(filter: string): void {
    patientFilter.value = filter;
    applyFilters();
}

const activeFilterChips = computed(() => {
    const chips: Array<{ key: string; label: string; clear: () => void }> = [];

    if (searchQuery.value.trim()) {
        chips.push({
            key: 'search',
            label: `Search: "${searchQuery.value.trim()}"`,
            clear: () => {
                searchQuery.value = '';
                applyFilters();
            },
        });
    }

    if (activeTab.value === 'log') {
        if (sourceFilter.value) {
            const label =
                sourceOptions.find((o) => o.value === sourceFilter.value)
                    ?.label ?? sourceFilter.value;
            chips.push({
                key: 'source',
                label: `Source: ${label}`,
                clear: () => {
                    sourceFilter.value = null;
                    applyFilters();
                },
            });
        }

        if (statusFilter.value) {
            const label =
                statusOptions.find((o) => o.value === statusFilter.value)
                    ?.label ?? statusFilter.value;
            chips.push({
                key: 'last_status',
                label: `Last Status: ${label}`,
                clear: () => {
                    statusFilter.value = null;
                    applyFilters();
                },
            });
        }

        if (sessionFilter.value) {
            chips.push({
                key: 'session',
                label: `Session: ${sessionFilter.value}`,
                clear: () => {
                    sessionFilter.value = null;
                    applyFilters();
                },
            });
        }

        if (datePresetFilter.value && datePresetFilter.value !== 'all') {
            const label =
                datePresets.find((p) => p.value === datePresetFilter.value)
                    ?.label ?? datePresetFilter.value;
            chips.push({
                key: 'date_preset',
                label: `Date: ${label}`,
                clear: () => {
                    datePresetFilter.value = null;
                    applyFilters();
                },
            });
        }

        if (dateFromFilter.value || dateToFilter.value) {
            chips.push({
                key: 'date_range',
                label: `Range: ${toIsoDate(dateFromFilter.value) ?? '...'} → ${toIsoDate(dateToFilter.value) ?? '...'}`,
                clear: () => {
                    dateFromFilter.value = null;
                    dateToFilter.value = null;
                    applyFilters();
                },
            });
        }
    } else if (patientFilter.value !== 'all') {
        const label =
            patientFilterSegments.find((p) => p.value === patientFilter.value)
                ?.label ?? patientFilter.value;
        chips.push({
            key: 'patient_filter',
            label: `Filter: ${label}`,
            clear: () => {
                patientFilter.value = 'all';
                applyFilters();
            },
        });
    }

    return chips;
});

const hasActiveFilters = computed<boolean>(
    () => activeFilterChips.value.length > 0,
);

function resetAllFilters(): void {
    searchQuery.value = '';
    sourceFilter.value = null;
    statusFilter.value = null;
    sessionFilter.value = null;
    datePresetFilter.value = null;
    dateFromFilter.value = null;
    dateToFilter.value = null;
    patientFilter.value = 'all';
    applyFilters();
}

function goToPage(url: string | null): void {
    if (!url) {
        return;
    }

    router.get(
        url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
        },
    );
}

function formatFullWeekdayDate(dateStr: string | null): string {
    if (!dateStr) {
        return 'Unknown Date';
    }

    const parsed = parseLocalDate(dateStr);

    if (!parsed) {
        return dateStr;
    }

    return new Intl.DateTimeFormat('en-IN', {
        weekday: 'long',
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    }).format(parsed);
}

function getDateGroupStats(dateStr: string | null) {
    const rows = props.records.data.filter(
        (r) => r.appointmentDate === dateStr,
    );

    return {
        total: rows.length,
        morning: rows.filter((r) => r.session === 'Morning').length,
        evening: rows.filter((r) => r.session === 'Evening').length,
        nightly: rows.filter((r) => r.source === 'nightly_cleanup').length,
        staff: rows.filter((r) => r.source === 'staff_deleted').length,
    };
}

// Per-patient ON/OFF toggle state
const updatingPatientIds = ref<Set<number>>(new Set());

function isUpdatingPatient(patientId: number | null): boolean {
    return patientId !== null && updatingPatientIds.value.has(patientId);
}

function togglePatientFlag(patientId: number | null, nextValue: boolean): void {
    if (!patientId || isUpdatingPatient(patientId)) {
        return;
    }

    updatingPatientIds.value = new Set(updatingPatientIds.value).add(patientId);

    router.patch(
        updatePatientControlsRoute(patientId).url,
        { no_show_flagged: nextValue },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                const next = new Set(updatingPatientIds.value);
                next.delete(patientId);
                updatingPatientIds.value = next;
            },
        },
    );
}

function togglePatientBlock(
    patientId: number | null,
    nextValue: boolean,
): void {
    if (!patientId || isUpdatingPatient(patientId)) {
        return;
    }

    updatingPatientIds.value = new Set(updatingPatientIds.value).add(patientId);

    router.patch(
        updatePatientControlsRoute(patientId).url,
        { booking_blocked: nextValue },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                const next = new Set(updatingPatientIds.value);
                next.delete(patientId);
                updatingPatientIds.value = next;
            },
        },
    );
}

// Patient History Sidebar
const historySidebarVisible = ref(false);
const historyPatientId = ref<number | null>(null);

function openPatientHistory(patientId: number | null): void {
    if (!patientId) {
        return;
    }

    historyPatientId.value = patientId;
    historySidebarVisible.value = true;
}

function openPatientProfile(patientId: number | null): void {
    if (!patientId) {
        return;
    }

    router.visit(patientsRoute({ query: { id: patientId } }).url);
}

// Delete single log entry confirmation
const deleteDialogVisible = ref(false);
const deletingRecord = ref<MissedRecord | null>(null);
const isDeleting = ref(false);

function openDeleteDialog(record: MissedRecord): void {
    deletingRecord.value = record;
    deleteDialogVisible.value = true;
}

function confirmDeleteRecord(): void {
    if (!deletingRecord.value || isDeleting.value) {
        return;
    }

    isDeleting.value = true;
    router.delete(destroyMissedLogRoute(deletingRecord.value.id).url, {
        preserveScroll: true,
        onFinish: () => {
            isDeleting.value = false;
            deleteDialogVisible.value = false;
            deletingRecord.value = null;
        },
    });
}

function getInitials(name: string): string {
    return (
        name
            .split(' ')
            .filter(Boolean)
            .slice(0, 2)
            .map((part) => part.charAt(0).toUpperCase())
            .join('') || 'PT'
    );
}

function statusSeverity(
    status: MissedRecord['lastStatus'],
): 'warn' | 'danger' | 'success' {
    if (status === 'on_hold') {
        return 'danger';
    }

    if (status === 'complete') {
        return 'success';
    }

    return 'warn';
}

const activePagination = computed(() =>
    activeTab.value === 'log' ? props.records : props.patients,
);
</script>

<template>
    <div class="page-grid all-appointments-workspace">
        <Head title="Missed Appointments" />

        <!-- Teleported Primary Header Actions (matches All Appointments) -->
        <Teleport v-if="canTeleportActions" to="#admin-header-actions">
            <div class="header-action-group">
                <Button
                    label="Booking Desk"
                    icon="pi pi-desktop"
                    severity="secondary"
                    outlined
                    size="small"
                    class="btn-auto"
                    @click="router.visit(booking().url)"
                />
                <Button
                    label="All Appointments"
                    icon="pi pi-calendar"
                    severity="primary"
                    size="small"
                    class="btn-auto"
                    @click="router.visit(appointmentsRoute().url)"
                />
            </div>
        </Teleport>

        <!-- 4 Interactive KPI Summary Cards (exact match to All Appointments) -->
        <section class="summary-grid" aria-label="Missed appointments overview">
            <button
                type="button"
                class="summary-card"
                :class="{
                    'is-active': activeTab === 'log' && !sourceFilter,
                }"
                @click="quickFilterSource(null)"
            >
                <div class="summary-card__icon summary-card__icon--blue">
                    <i class="pi pi-user-minus"></i>
                </div>
                <div class="summary-card__content">
                    <span class="summary-card__label"
                        >Total Missed / Deleted</span
                    >
                    <strong class="summary-card__value">{{
                        props.summary.total
                    }}</strong>
                    <span class="summary-card__sub">
                        {{ props.summary.today }} archived today
                    </span>
                </div>
            </button>

            <button
                type="button"
                class="summary-card"
                :class="{
                    'is-active':
                        activeTab === 'log' &&
                        sourceFilter === 'nightly_cleanup',
                }"
                @click="quickFilterSource('nightly_cleanup')"
            >
                <div class="summary-card__icon summary-card__icon--amber">
                    <i class="pi pi-moon"></i>
                </div>
                <div class="summary-card__content">
                    <span class="summary-card__label">11:55 PM No-Shows</span>
                    <strong class="summary-card__value">{{
                        props.summary.nightlyCleanup
                    }}</strong>
                    <span class="summary-card__sub">
                        Click to filter nightly cleanups
                    </span>
                </div>
            </button>

            <button
                type="button"
                class="summary-card"
                :class="{
                    'is-active':
                        activeTab === 'log' && sourceFilter === 'staff_deleted',
                }"
                @click="quickFilterSource('staff_deleted')"
            >
                <div class="summary-card__icon summary-card__icon--green">
                    <i class="pi pi-trash"></i>
                </div>
                <div class="summary-card__content">
                    <span class="summary-card__label">Deleted by Staff</span>
                    <strong class="summary-card__value">{{
                        props.summary.staffDeleted
                    }}</strong>
                    <span class="summary-card__sub">
                        Manual deletion audit trail
                    </span>
                </div>
            </button>

            <button
                type="button"
                class="summary-card"
                :class="{ 'is-active': activeTab === 'patients' }"
                @click="openFlaggedOrBlockedPatients"
            >
                <div class="summary-card__icon summary-card__icon--rose">
                    <i class="pi pi-ban"></i>
                </div>
                <div class="summary-card__content">
                    <span class="summary-card__label"
                        >Red Badge &amp; Blocked</span
                    >
                    <strong class="summary-card__value">
                        {{ props.summary.flaggedPatients }} /
                        {{ props.summary.blockedPatients }}
                    </strong>
                    <span class="summary-card__sub">
                        {{ props.summary.flaggedPatients }} Red Badge ·
                        {{ props.summary.blockedPatients }} Online Blocked
                    </span>
                </div>
            </button>
        </section>

        <!-- Unified Table Workspace Card (exact match to All Appointments) -->
        <section class="page-card admin-table-card">
            <!-- Row 1: Date Presets / Patient Filters (Left) + Tab Switcher Pills (Right) -->
            <div class="workspace-header">
                <div
                    v-if="activeTab === 'log'"
                    class="date-preset-segments"
                    role="group"
                    aria-label="Date range presets"
                >
                    <span class="segment-group-label">
                        <i class="pi pi-calendar"></i> Date:
                    </span>
                    <button
                        v-for="preset in datePresets"
                        :key="preset.value"
                        type="button"
                        class="segment-pill"
                        :class="{
                            'is-selected':
                                preset.value === 'all'
                                    ? !datePresetFilter &&
                                      !dateFromFilter &&
                                      !dateToFilter
                                    : datePresetFilter === preset.value,
                        }"
                        @click="selectDatePreset(preset.value)"
                    >
                        <span>{{ preset.label }}</span>
                    </button>
                </div>

                <div
                    v-else
                    class="date-preset-segments"
                    role="group"
                    aria-label="Filter patients"
                >
                    <span class="segment-group-label">
                        <i class="pi pi-filter"></i> Show:
                    </span>
                    <button
                        v-for="seg in patientFilterSegments"
                        :key="seg.value"
                        type="button"
                        class="segment-pill"
                        :class="{
                            'is-selected': patientFilter === seg.value,
                            'segment-pill--warn':
                                seg.value === 'flagged' ||
                                seg.value === 'blocked',
                        }"
                        @click="selectPatientFilter(seg.value)"
                    >
                        <span>{{ seg.label }}</span>
                    </button>
                </div>

                <div
                    class="status-segments"
                    role="tablist"
                    aria-label="Missed appointments view"
                >
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === 'log'"
                        class="segment-pill"
                        :class="{ 'is-selected': activeTab === 'log' }"
                        @click="switchTab('log')"
                    >
                        <i class="pi pi-history"></i>
                        <span>Missed Log ({{ props.summary.total }})</span>
                    </button>
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === 'patients'"
                        class="segment-pill segment-pill--warn"
                        :class="{ 'is-selected': activeTab === 'patients' }"
                        @click="switchTab('patients')"
                    >
                        <i class="pi pi-shield"></i>
                        <span>
                            Patients &amp; Controls ({{
                                props.summary.patientsCount
                            }})
                        </span>
                    </button>
                </div>
            </div>

            <!-- Row 2: Search, Date Range Pickers, Dropdowns & View Mode -->
            <div class="filter-bar">
                <div class="filter-bar__primary-row">
                    <div class="filter-bar__search">
                        <AdminSearchInput
                            v-model="searchQuery"
                            placeholder="Search patient name, phone, token #, or booking message..."
                            @submit="applyFilters"
                            @clear="applyFilters"
                        />
                    </div>

                    <div
                        v-if="activeTab === 'log'"
                        class="filter-bar__date-range"
                    >
                        <div class="date-input-wrap">
                            <span class="date-input-label">From</span>
                            <DatePicker
                                v-model="dateFromFilter"
                                date-format="yy-mm-dd"
                                placeholder="yyyy-mm-dd"
                                show-icon
                                icon-display="input"
                                show-clear
                                class="date-range-picker"
                                @update:model-value="onCustomDateChange"
                            />
                        </div>
                        <span class="date-range-sep">→</span>
                        <div class="date-input-wrap">
                            <span class="date-input-label">To</span>
                            <DatePicker
                                v-model="dateToFilter"
                                date-format="yy-mm-dd"
                                placeholder="yyyy-mm-dd"
                                :min-date="dateFromFilter ?? undefined"
                                show-icon
                                icon-display="input"
                                show-clear
                                class="date-range-picker"
                                @update:model-value="onCustomDateChange"
                            />
                        </div>
                    </div>
                </div>

                <div
                    v-if="activeTab === 'log'"
                    class="filter-bar__secondary-row"
                >
                    <div class="filter-bar__dropdowns">
                        <Select
                            v-model="sourceFilter"
                            :options="sourceOptions"
                            option-label="label"
                            option-value="value"
                            placeholder="All Sources"
                            show-clear
                            class="filter-select"
                            @change="applyFilters"
                        />

                        <Select
                            v-model="statusFilter"
                            :options="statusOptions"
                            option-label="label"
                            option-value="value"
                            placeholder="All Last Statuses"
                            show-clear
                            class="filter-select"
                            @change="applyFilters"
                        />

                        <Select
                            v-model="sessionFilter"
                            :options="sessionOptions"
                            option-label="label"
                            option-value="value"
                            placeholder="All Sessions"
                            show-clear
                            class="filter-select"
                            @change="applyFilters"
                        />
                    </div>

                    <div class="filter-bar__actions">
                        <div
                            class="view-mode-toggle"
                            role="group"
                            aria-label="View mode"
                        >
                            <button
                                type="button"
                                class="view-mode-btn"
                                :class="{
                                    'is-active': viewMode === 'date_wise',
                                }"
                                @click="viewMode = 'date_wise'"
                            >
                                <i class="pi pi-calendar-clock"></i>
                                <span>Date-Wise View</span>
                            </button>
                            <button
                                type="button"
                                class="view-mode-btn"
                                :class="{ 'is-active': viewMode === 'list' }"
                                @click="viewMode = 'list'"
                            >
                                <i class="pi pi-list"></i>
                                <span>Flat List</span>
                            </button>
                        </div>

                        <Button
                            v-if="hasActiveFilters"
                            icon="pi pi-filter-slash"
                            label="Reset All"
                            severity="secondary"
                            outlined
                            size="small"
                            class="btn-auto"
                            @click="resetAllFilters"
                        />
                    </div>
                </div>

                <div
                    v-if="activeFilterChips.length > 0"
                    class="active-filters-strip"
                >
                    <span class="active-filters-strip__title"
                        >Active filters:</span
                    >
                    <span
                        v-for="chip in activeFilterChips"
                        :key="chip.key"
                        class="active-filter-chip"
                    >
                        <span>{{ chip.label }}</span>
                        <button
                            type="button"
                            class="active-filter-chip__remove"
                            title="Remove filter"
                            @click="chip.clear()"
                        >
                            <i class="pi pi-times"></i>
                        </button>
                    </span>
                </div>
            </div>

            <!-- TAB 1: Missed & Deleted Log DataTable -->
            <template v-if="activeTab === 'log'">
                <DataTable
                    v-if="props.records.data.length"
                    :value="props.records.data"
                    :row-group-mode="
                        viewMode === 'date_wise' ? 'subheader' : undefined
                    "
                    :group-rows-by="
                        viewMode === 'date_wise' ? 'appointmentDate' : undefined
                    "
                    class="admin-appointments-table"
                    responsive-layout="scroll"
                    striped-rows
                    row-hover
                    data-key="id"
                >
                    <template #groupheader="{ data }">
                        <div class="date-group-subheader">
                            <div class="date-group-subheader__left">
                                <span class="date-group-subheader__icon">
                                    <i class="pi pi-calendar"></i>
                                </span>
                                <div>
                                    <strong class="date-group-subheader__title">
                                        {{
                                            formatFullWeekdayDate(
                                                data.appointmentDate,
                                            )
                                        }}
                                    </strong>
                                    <span
                                        v-if="data.appointmentDate === todayIso"
                                        class="today-pill"
                                    >
                                        Today
                                    </span>
                                </div>
                            </div>

                            <div class="date-group-subheader__stats">
                                <span
                                    class="date-stat-pill date-stat-pill--morning"
                                >
                                    <i class="pi pi-sun"></i>
                                    Morning:
                                    {{
                                        getDateGroupStats(data.appointmentDate)
                                            .morning
                                    }}
                                </span>
                                <span
                                    class="date-stat-pill date-stat-pill--evening"
                                >
                                    <i class="pi pi-moon"></i>
                                    Evening:
                                    {{
                                        getDateGroupStats(data.appointmentDate)
                                            .evening
                                    }}
                                </span>
                                <span
                                    class="date-stat-pill date-stat-pill--pending"
                                >
                                    <i class="pi pi-clock"></i>
                                    11:55 PM:
                                    {{
                                        getDateGroupStats(data.appointmentDate)
                                            .nightly
                                    }}
                                </span>
                                <span
                                    v-if="
                                        getDateGroupStats(data.appointmentDate)
                                            .staff > 0
                                    "
                                    class="date-stat-pill"
                                >
                                    <i class="pi pi-trash"></i>
                                    Staff:
                                    {{
                                        getDateGroupStats(data.appointmentDate)
                                            .staff
                                    }}
                                </span>
                                <span
                                    class="date-stat-pill date-stat-pill--total"
                                >
                                    Total:
                                    {{
                                        getDateGroupStats(data.appointmentDate)
                                            .total
                                    }}
                                </span>
                            </div>
                        </div>
                    </template>

                    <Column header="Token & Session" style="min-width: 7.5rem">
                        <template #body="{ data }">
                            <div class="token-cell">
                                <div class="token-top-row">
                                    <span class="admin-token-chip">
                                        {{ data.tokenNumber || '—' }}
                                    </span>
                                    <span
                                        class="admin-session-badge"
                                        :class="`admin-session-badge--${data.session.toLowerCase()}`"
                                    >
                                        <i
                                            :class="
                                                data.session.toLowerCase() ===
                                                'morning'
                                                    ? 'pi pi-sun'
                                                    : 'pi pi-moon'
                                            "
                                        ></i>
                                        {{ data.session }}
                                    </span>
                                </div>
                                <span class="appointment-muted-copy">
                                    {{ data.appointmentType }}
                                </span>
                            </div>
                        </template>
                    </Column>

                    <Column
                        field="appointmentDate"
                        header="Date"
                        sortable
                        style="width: 7.5rem; min-width: 7.5rem"
                    >
                        <template #body="{ data }">
                            <div class="appointment-date-cell">
                                <i class="pi pi-calendar"></i>
                                <span>{{ data.appointmentDateLabel }}</span>
                                <span
                                    v-if="data.appointmentDate === todayIso"
                                    class="today-pill"
                                >
                                    Today
                                </span>
                            </div>
                        </template>
                    </Column>

                    <Column header="Patient" style="min-width: 12.5rem">
                        <template #body="{ data }">
                            <div class="admin-person-cell">
                                <Avatar
                                    :label="getInitials(data.patientName)"
                                    shape="circle"
                                    class="admin-person-cell__avatar appointment-avatar"
                                    :class="{
                                        'avatar--danger':
                                            data.noShowFlagged ||
                                            data.bookingBlocked,
                                    }"
                                />
                                <div class="patient-identity-col">
                                    <div class="patient-name-row">
                                        <button
                                            v-if="data.patientId"
                                            type="button"
                                            class="appointment-patient-name-btn"
                                            title="Open patient profile"
                                            @click.stop="
                                                openPatientProfile(
                                                    data.patientId,
                                                )
                                            "
                                        >
                                            {{ data.patientName }}
                                        </button>
                                        <strong v-else>{{
                                            data.patientName
                                        }}</strong>

                                        <span
                                            v-if="data.noShowFlagged"
                                            class="apt-red-flag-chip"
                                        >
                                            <i
                                                class="pi pi-exclamation-triangle"
                                            ></i>
                                            Red Flag
                                        </span>
                                        <span
                                            v-if="data.bookingBlocked"
                                            class="apt-blocked-chip"
                                        >
                                            <i class="pi pi-ban"></i>
                                            Blocked
                                        </span>
                                    </div>
                                    <div class="appointment-muted-copy">
                                        <template v-if="data.patientId">
                                            ID #{{ data.patientId }}
                                        </template>
                                        <template v-if="data.patientPhone">
                                            · {{ data.patientPhone }}
                                        </template>
                                        ·
                                        <span class="missed-inline-count">
                                            {{ data.totalMissedCount }}x Missed
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </Column>

                    <Column header="Status & Source" style="min-width: 10.5rem">
                        <template #body="{ data }">
                            <div class="status-pharmacy-cell">
                                <div class="status-tag-row">
                                    <Tag
                                        :value="data.lastStatusLabel"
                                        :severity="
                                            statusSeverity(data.lastStatus)
                                        "
                                    />
                                    <Tag
                                        :value="
                                            data.source === 'staff_deleted' &&
                                            data.deletedByName
                                                ? `By ${data.deletedByName}`
                                                : data.sourceLabel
                                        "
                                        :severity="
                                            data.source === 'staff_deleted'
                                                ? 'secondary'
                                                : 'info'
                                        "
                                    />
                                </div>
                                <span
                                    v-if="data.purpose"
                                    class="clinical-cell__complaint"
                                    :title="data.purpose"
                                >
                                    {{ data.purpose }}
                                </span>
                                <span class="appointment-muted-copy">
                                    Archived {{ data.archivedAtLabel }}
                                </span>
                            </div>
                        </template>
                    </Column>

                    <Column header="Controls" style="min-width: 11rem">
                        <template #body="{ data }">
                            <div
                                v-if="data.patientId"
                                class="table-toggle-stack"
                                @click.stop
                            >
                                <label
                                    class="control-toggle-pill"
                                    :class="{
                                        'is-active': data.noShowFlagged,
                                    }"
                                >
                                    <span class="control-toggle-pill__label">
                                        <i class="pi pi-flag"></i>
                                        <span>Red Badge</span>
                                    </span>
                                    <ToggleSwitch
                                        :model-value="data.noShowFlagged"
                                        :disabled="
                                            isUpdatingPatient(data.patientId)
                                        "
                                        class="danger-toggle-switch"
                                        @update:model-value="
                                            (val: boolean) =>
                                                togglePatientFlag(
                                                    data.patientId,
                                                    val,
                                                )
                                        "
                                    />
                                </label>
                                <label
                                    class="control-toggle-pill"
                                    :class="{
                                        'is-active': data.bookingBlocked,
                                    }"
                                    title="Blocks online appointments & medicine bookings for the full family account (including all linked dependents)"
                                >
                                    <span class="control-toggle-pill__label">
                                        <i class="pi pi-ban"></i>
                                        <span>Block Account</span>
                                    </span>
                                    <ToggleSwitch
                                        :model-value="data.bookingBlocked"
                                        :disabled="
                                            isUpdatingPatient(data.patientId)
                                        "
                                        class="danger-toggle-switch"
                                        @update:model-value="
                                            (val: boolean) =>
                                                togglePatientBlock(
                                                    data.patientId,
                                                    val,
                                                )
                                        "
                                    />
                                </label>
                            </div>
                            <span v-else class="text-muted-italic">—</span>
                        </template>
                    </Column>

                    <Column
                        header="Actions"
                        header-class="text-right"
                        style="min-width: 6.5rem"
                    >
                        <template #body="{ data }">
                            <div class="row-actions" @click.stop>
                                <Button
                                    v-if="data.patientId"
                                    icon="pi pi-history"
                                    severity="secondary"
                                    text
                                    rounded
                                    size="small"
                                    class="action-icon-btn"
                                    title="Patient Clinical History"
                                    @click="openPatientHistory(data.patientId)"
                                />
                                <Button
                                    v-if="data.patientId"
                                    icon="pi pi-user"
                                    severity="secondary"
                                    text
                                    rounded
                                    size="small"
                                    class="action-icon-btn"
                                    title="Open Patient Profile"
                                    @click="openPatientProfile(data.patientId)"
                                />
                                <Button
                                    icon="pi pi-trash"
                                    severity="danger"
                                    text
                                    rounded
                                    size="small"
                                    class="action-icon-btn"
                                    title="Remove Log Entry"
                                    @click="openDeleteDialog(data)"
                                />
                            </div>
                        </template>
                    </Column>
                </DataTable>

                <div v-else class="admin-empty-state">
                    <i class="pi pi-check-circle"></i>
                    <h3>No missed or deleted appointments found</h3>
                    <p>
                        Pending &amp; On-Hold visits cleaned up at 11:55 PM and
                        any appointments deleted by staff will appear here
                        automatically.
                    </p>
                </div>
            </template>

            <!-- TAB 2: Patients & Controls DataTable -->
            <template v-else>
                <DataTable
                    v-if="props.patients.data.length"
                    :value="props.patients.data"
                    class="admin-appointments-table"
                    responsive-layout="scroll"
                    striped-rows
                    row-hover
                    data-key="id"
                >
                    <Column header="Patient" style="min-width: 12.5rem">
                        <template #body="{ data }">
                            <div class="admin-person-cell">
                                <Avatar
                                    :label="getInitials(data.name)"
                                    shape="circle"
                                    class="admin-person-cell__avatar appointment-avatar"
                                    :class="{
                                        'avatar--danger':
                                            data.noShowFlagged ||
                                            data.bookingBlocked,
                                    }"
                                />
                                <div class="patient-identity-col">
                                    <div class="patient-name-row">
                                        <button
                                            type="button"
                                            class="appointment-patient-name-btn"
                                            @click.stop="
                                                openPatientProfile(data.id)
                                            "
                                        >
                                            {{ data.name }}
                                        </button>
                                        <span
                                            v-if="data.noShowFlagged"
                                            class="apt-red-flag-chip"
                                        >
                                            <i
                                                class="pi pi-exclamation-triangle"
                                            ></i>
                                            Red Flag
                                        </span>
                                        <span
                                            v-if="data.bookingBlocked"
                                            class="apt-blocked-chip"
                                        >
                                            <i class="pi pi-ban"></i>
                                            Online Blocked
                                        </span>
                                    </div>
                                    <div class="appointment-muted-copy">
                                        ID #{{ data.id }}
                                        <template v-if="data.phone">
                                            · {{ data.phone }}
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </Column>

                    <Column header="Missed Visits" style="min-width: 9rem">
                        <template #body="{ data }">
                            <div class="visit-fee-cell">
                                <div class="billing-meta-row">
                                    <span class="appointment-fee">
                                        {{ data.totalMissedCount }} Total
                                    </span>
                                    <span class="payment-mode-pill">
                                        {{ data.recentMissedCount }} in 30d
                                    </span>
                                </div>
                                <span
                                    v-if="data.lastMissedDateLabel"
                                    class="appointment-muted-copy"
                                >
                                    Last: {{ data.lastMissedDateLabel }}
                                </span>
                            </div>
                        </template>
                    </Column>

                    <Column header="Red Badge" style="min-width: 9rem">
                        <template #body="{ data }">
                            <div class="control-cell" @click.stop>
                                <label
                                    class="control-toggle-pill control-toggle-pill--compact"
                                    :class="{
                                        'is-active': data.noShowFlagged,
                                    }"
                                >
                                    <span class="control-toggle-pill__label">
                                        <i class="pi pi-flag"></i>
                                        <span
                                            :class="
                                                data.noShowFlagged
                                                    ? 'toggle-state-on'
                                                    : 'toggle-state-off'
                                            "
                                        >
                                            {{
                                                data.noShowFlagged
                                                    ? 'ON'
                                                    : 'OFF'
                                            }}
                                        </span>
                                    </span>
                                    <ToggleSwitch
                                        :model-value="data.noShowFlagged"
                                        :disabled="isUpdatingPatient(data.id)"
                                        class="danger-toggle-switch"
                                        @update:model-value="
                                            (val: boolean) =>
                                                togglePatientFlag(data.id, val)
                                        "
                                    />
                                </label>
                                <span
                                    v-if="data.noShowFlaggedAtLabel"
                                    class="appointment-muted-copy"
                                >
                                    Since {{ data.noShowFlaggedAtLabel }}
                                </span>
                            </div>
                        </template>
                    </Column>

                    <Column
                        header="Block Full Account"
                        style="min-width: 10.5rem"
                    >
                        <template #body="{ data }">
                            <div class="control-cell" @click.stop>
                                <label
                                    class="control-toggle-pill control-toggle-pill--compact"
                                    :class="{
                                        'is-active': data.bookingBlocked,
                                    }"
                                    title="Blocks online appointments & medicine bookings for the full family account (including all linked dependents)"
                                >
                                    <span class="control-toggle-pill__label">
                                        <i class="pi pi-ban"></i>
                                        <span
                                            :class="
                                                data.bookingBlocked
                                                    ? 'toggle-state-on'
                                                    : 'toggle-state-off'
                                            "
                                        >
                                            {{
                                                data.bookingBlocked
                                                    ? 'Blocked'
                                                    : 'Allowed'
                                            }}
                                        </span>
                                    </span>
                                    <ToggleSwitch
                                        :model-value="data.bookingBlocked"
                                        :disabled="isUpdatingPatient(data.id)"
                                        class="danger-toggle-switch"
                                        @update:model-value="
                                            (val: boolean) =>
                                                togglePatientBlock(data.id, val)
                                        "
                                    />
                                </label>
                                <span
                                    v-if="data.bookingBlockedAtLabel"
                                    class="appointment-muted-copy"
                                >
                                    All family · Since
                                    {{ data.bookingBlockedAtLabel }}
                                </span>
                            </div>
                        </template>
                    </Column>

                    <Column
                        header="Actions"
                        header-class="text-right"
                        style="min-width: 6rem"
                    >
                        <template #body="{ data }">
                            <div class="row-actions" @click.stop>
                                <Button
                                    icon="pi pi-history"
                                    severity="secondary"
                                    text
                                    rounded
                                    size="small"
                                    class="action-icon-btn"
                                    title="Patient Clinical History"
                                    @click="openPatientHistory(data.id)"
                                />
                                <Button
                                    icon="pi pi-user"
                                    severity="secondary"
                                    text
                                    rounded
                                    size="small"
                                    class="action-icon-btn"
                                    title="Open Patient Profile"
                                    @click="openPatientProfile(data.id)"
                                />
                            </div>
                        </template>
                    </Column>
                </DataTable>

                <div v-else class="admin-empty-state">
                    <i class="pi pi-users"></i>
                    <h3>No patients match this filter</h3>
                    <p>
                        Patients who miss appointments or have Red Badge /
                        Online Booking Block turned ON appear here.
                    </p>
                </div>
            </template>

            <!-- Unified Pagination Footer (exact match to All Appointments) -->
            <div
                v-if="activePagination.total > 0"
                class="admin-pagination-container"
            >
                <div class="admin-pagination-meta">
                    <span class="admin-pagination-summary">
                        Showing
                        <strong>{{ activePagination.from ?? 0 }}</strong> to
                        <strong>{{ activePagination.to ?? 0 }}</strong> of
                        <strong>{{ activePagination.total }}</strong>
                        {{ activeTab === 'log' ? 'records' : 'patients' }}
                    </span>

                    <div class="admin-pagination-perpage">
                        <span>Rows per page:</span>
                        <Select
                            v-model="perPage"
                            :options="allowedPerPageOptions"
                            size="small"
                            class="admin-pagination-perpage__select"
                            @change="applyFilters"
                        />
                    </div>
                </div>

                <div
                    v-if="
                        activePagination.links &&
                        activePagination.links.length > 3
                    "
                    class="admin-pagination"
                >
                    <button
                        v-for="link in activePagination.links"
                        :key="link.label"
                        type="button"
                        class="pagination-btn"
                        :class="{
                            'is-active': link.active,
                            'is-disabled': !link.url,
                        }"
                        :disabled="!link.url"
                        @click="goToPage(link.url)"
                        v-html="link.label"
                    />
                </div>
            </div>
        </section>

        <!-- Delete Single Log Entry Confirmation Dialog -->
        <Dialog
            v-model:visible="deleteDialogVisible"
            modal
            dismissable-mask
            header="Remove Missed Log Entry"
            :style="{ width: '420px', maxWidth: '95vw' }"
        >
            <p class="delete-confirm-copy">
                Are you sure you want to remove the archived missed appointment
                entry for <strong>{{ deletingRecord?.patientName }}</strong> on
                <strong>{{ deletingRecord?.appointmentDateLabel }}</strong>?
            </p>
            <template #footer>
                <div class="flex items-center justify-end gap-2">
                    <Button
                        type="button"
                        label="Cancel"
                        severity="secondary"
                        outlined
                        class="btn-auto"
                        :disabled="isDeleting"
                        @click="deleteDialogVisible = false"
                    />
                    <Button
                        type="button"
                        label="Remove Entry"
                        icon="pi pi-trash"
                        severity="danger"
                        class="btn-auto"
                        :loading="isDeleting"
                        @click="confirmDeleteRecord"
                    />
                </div>
            </template>
        </Dialog>

        <!-- Patient History Timeline Sidebar -->
        <PatientHistorySidebar
            v-model:visible="historySidebarVisible"
            :patient-id="historyPatientId"
        />
    </div>
</template>

<style scoped>
.all-appointments-workspace {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
}

.header-action-group {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    flex-wrap: wrap;
}

.btn-auto {
    width: auto !important;
    white-space: nowrap !important;
}

/* KPI Summary Cards (matches All Appointments) */
.summary-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 1rem;
}

@media (max-width: 1100px) {
    .summary-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 640px) {
    .summary-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.65rem;
    }

    .summary-card {
        padding: 0.85rem 0.9rem;
        gap: 0.6rem;
        border-radius: 16px;
    }

    .summary-card__icon {
        width: 2.2rem;
        height: 2.2rem;
        border-radius: 10px;
        font-size: 0.95rem;
    }

    .summary-card__value {
        font-size: 1.2rem;
    }

    .summary-card__sub {
        display: none;
    }

    .date-preset-segments,
    .status-segments {
        flex-wrap: nowrap;
        overflow-x: auto;
        max-width: 100%;
        width: 100%;
        padding-bottom: 2px;
        scrollbar-width: none;
        -webkit-overflow-scrolling: touch;
    }

    .date-preset-segments::-webkit-scrollbar,
    .status-segments::-webkit-scrollbar {
        display: none;
    }
}

.summary-card {
    display: flex;
    align-items: flex-start;
    gap: 1rem;
    padding: 1.25rem 1.35rem;
    background-color: var(--mc-glass-bg);
    background-image: var(--mc-glass-sheen);
    border: 1px solid var(--mc-glass-border);
    border-radius: var(--mc-radius-card, 20px);
    box-shadow: var(--mc-glass-shadow);
    text-align: left;
    cursor: pointer;
    transition:
        border-color 0.15s ease,
        transform 0.15s ease,
        box-shadow 0.15s ease;
    font-family: inherit;
}

.summary-card:hover {
    border-color: var(--mc-line-strong);
    transform: translateY(-1px);
}

.summary-card.is-active {
    border-color: var(--mc-brand);
    box-shadow: 0 0 0 2px color-mix(in srgb, var(--mc-brand) 18%, transparent);
}

.summary-card__icon {
    width: 2.75rem;
    height: 2.75rem;
    border-radius: 12px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.15rem;
    flex-shrink: 0;
}

.summary-card__icon--blue {
    background: var(--mc-badge-sky-bg, #e8f4fd);
    color: var(--mc-badge-sky-ink, #0284c7);
}

.summary-card__icon--amber {
    background: var(--mc-badge-amber-bg, #fef6df);
    color: var(--mc-badge-amber-ink, #b45309);
}

.summary-card__icon--rose {
    background: var(--mc-badge-rose-bg, #feeeed);
    color: var(--mc-badge-rose-ink, #dc2626);
}

.summary-card__icon--green {
    background: var(--mc-badge-mint-bg, #e6f7f1);
    color: var(--mc-badge-mint-ink, #0b6e5c);
}

.summary-card__content {
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
    min-width: 0;
}

.summary-card__label {
    font-size: 0.76rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--text-secondary-color);
}

.summary-card__value {
    font-size: 1.45rem;
    font-weight: 800;
    color: var(--text-color);
    line-height: 1.2;
    font-variant-numeric: tabular-nums;
}

.summary-card__sub {
    font-size: 0.76rem;
    font-weight: 500;
    color: var(--text-secondary-color);
}

/* Unified Workspace Header & Filter Bar */
.workspace-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.85rem;
    padding: 0.95rem 1.3rem;
    border-bottom: 1px solid var(--mc-line);
    background: var(--mc-subtle);
    flex-wrap: wrap;
}

.date-preset-segments,
.status-segments {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    flex-wrap: wrap;
}

.segment-group-label {
    font-size: 0.75rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--text-secondary-color);
    margin-right: 0.25rem;
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
}

.segment-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.34rem 0.72rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-secondary-color);
    font-size: 0.76rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s ease;
    font-family: inherit;
}

.segment-pill:hover {
    color: var(--text-color);
    border-color: color-mix(
        in srgb,
        var(--primary-color) 40%,
        var(--surface-border)
    );
}

.segment-pill.is-selected {
    background: var(--mc-pill-dark, #141c1f);
    border-color: var(--mc-pill-dark, #141c1f);
    color: var(--mc-pill-dark-ink, #ffffff);
}

.segment-pill--warn.is-selected {
    background: #e11d48;
    border-color: #e11d48;
    color: #fff;
}

.filter-bar {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    padding: 1rem 1.25rem;
    border-bottom: 1px solid var(--mc-line);
    background: var(--mc-glass-bg-subtle);
}

.filter-bar__primary-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.85rem;
    flex-wrap: wrap;
}

.filter-bar__search {
    position: relative;
    flex: 1 1 20rem;
    min-width: 15rem;
    display: flex;
    align-items: center;
}

.filter-bar__date-range {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.date-input-wrap {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
}

.date-input-label {
    font-size: 0.75rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--text-secondary-color);
    white-space: nowrap;
}

.date-range-picker {
    width: 11rem;
}

.date-range-picker :deep(.p-datepicker-input) {
    padding-right: 3.6rem !important;
}

.date-range-picker :deep(.p-datepicker-clear-icon) {
    right: 2.15rem !important;
}

.date-range-sep {
    color: var(--text-secondary-color);
    font-weight: 700;
    font-size: 0.85rem;
}

.filter-bar__secondary-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.filter-bar__dropdowns {
    display: grid;
    grid-template-columns: repeat(3, minmax(11rem, 1fr));
    gap: 0.65rem;
    flex: 1 1 auto;
}

@media (max-width: 900px) {
    .filter-bar__dropdowns {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 640px) {
    .filter-bar__dropdowns {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.5rem;
    }

    .filter-bar__date-range {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.5rem;
        width: 100%;
    }

    .date-range-picker {
        width: 100%;
    }

    .date-range-sep {
        display: none;
    }
}

.filter-select {
    width: 100%;
}

.filter-bar__actions {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

/* Active Filters Strip */
.active-filters-strip {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
    padding-top: 0.35rem;
    border-top: 1px dashed var(--surface-border);
}

.active-filters-strip__title {
    font-size: 0.75rem;
    font-weight: 700;
    color: var(--text-secondary-color);
}

.active-filter-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.2rem 0.55rem;
    border-radius: 999px;
    background: color-mix(in srgb, var(--primary-color) 10%, var(--surface-card));
    border: 1px solid color-mix(in srgb, var(--primary-color) 28%, transparent);
    color: var(--primary-color);
    font-size: 0.74rem;
    font-weight: 700;
}

.active-filter-chip__remove {
    border: none;
    background: none;
    padding: 0;
    color: inherit;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    font-size: 0.68rem;
    opacity: 0.75;
}

.active-filter-chip__remove:hover {
    opacity: 1;
}

/* Table Cells */
.token-cell,
.visit-fee-cell,
.status-pharmacy-cell,
.control-cell {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.25rem;
}

.token-top-row {
    display: inline-flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.35rem;
}

.appointment-date-cell {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-weight: 700;
    font-size: 0.85rem;
    color: var(--text-color);
}

.appointment-date-cell i {
    color: var(--text-secondary-color);
    font-size: 0.8rem;
}

.today-pill {
    font-size: 0.66rem;
    font-weight: 800;
    text-transform: uppercase;
    padding: 0.08rem 0.4rem;
    border-radius: 999px;
    background: color-mix(in srgb, #10b981 15%, var(--surface-card));
    color: #059669;
}

.appointment-avatar {
    width: 2.35rem !important;
    height: 2.35rem !important;
}

.avatar--danger {
    background: #fee2e2 !important;
    color: #b91c1c !important;
}

.patient-identity-col {
    display: flex;
    flex-direction: column;
    gap: 0.14rem;
}

.patient-name-row {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.35rem;
}

.appointment-patient-name-btn {
    border: none;
    background: none;
    padding: 0;
    margin: 0;
    text-align: left;
    font-family: inherit;
    font-size: 0.92rem;
    color: var(--text-color);
    font-weight: 700;
    cursor: pointer;
    text-transform: capitalize;
}

.appointment-patient-name-btn:hover {
    color: var(--primary-color);
    text-decoration: underline;
}

.apt-red-flag-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.22rem;
    padding: 0.12rem 0.46rem;
    border-radius: 9999px;
    background: #dc2626;
    color: #ffffff;
    font-size: 0.68rem;
    font-weight: 700;
    line-height: 1.25;
    white-space: nowrap;
}

.apt-blocked-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.2rem;
    padding: 0.12rem 0.45rem;
    border-radius: 9999px;
    background: #fef2f2;
    border: 1px solid #fca5a5;
    color: #991b1b;
    font-size: 0.68rem;
    font-weight: 700;
    line-height: 1.25;
    white-space: nowrap;
}

.appointment-muted-copy {
    color: var(--text-secondary-color);
    font-size: 0.76rem;
    font-weight: 500;
}

.missed-inline-count {
    font-weight: 700;
    color: #b45309;
}

.status-tag-row {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.35rem;
}

.clinical-cell__complaint {
    font-size: 0.76rem;
    color: var(--text-secondary-color);
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    line-height: 1.3;
    max-width: 16rem;
}

.billing-meta-row {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
}

.appointment-fee {
    font-size: 0.86rem;
    font-weight: 800;
    color: var(--text-color);
    font-variant-numeric: tabular-nums;
}

.payment-mode-pill {
    font-size: 0.68rem;
    font-weight: 700;
    padding: 0.08rem 0.4rem;
    border-radius: 4px;
    background: var(--surface-100);
    border: 1px solid var(--surface-border);
    color: var(--text-secondary-color);
}

.table-toggle-stack {
    display: flex;
    flex-direction: column;
    gap: 0.42rem;
    width: 12.25rem;
}

.control-cell {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.34rem;
}

.control-toggle-pill {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.7rem;
    width: 100%;
    padding: 0.34rem 0.5rem 0.34rem 0.65rem;
    border-radius: 8px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    color: var(--text-color);
    font-size: 0.77rem;
    font-weight: 700;
    line-height: 1;
    cursor: pointer;
    user-select: none;
    white-space: nowrap;
    transition:
        border-color 0.16s ease,
        background-color 0.16s ease,
        color 0.16s ease;
}

.control-toggle-pill:hover {
    border-color: color-mix(in srgb, var(--primary-color) 40%, var(--surface-border));
}

.control-toggle-pill--compact {
    width: auto;
    min-width: 7.75rem;
}

.control-toggle-pill.is-active {
    border-color: rgba(220, 38, 38, 0.36);
    background: color-mix(in srgb, #dc2626 7%, var(--surface-card));
    color: #b91c1c;
}

.control-toggle-pill__label {
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    line-height: 1.2;
}

.control-toggle-pill__label i {
    font-size: 0.72rem;
    color: var(--text-secondary-color);
}

.control-toggle-pill.is-active .control-toggle-pill__label i {
    color: #dc2626;
}

.danger-toggle-switch {
    display: inline-flex !important;
    align-items: center;
    flex-shrink: 0;
    width: 2.35rem !important;
    height: 1.32rem !important;
}

.danger-toggle-switch :deep(.p-toggleswitch-slider) {
    border-radius: 999px;
}

.danger-toggle-switch :deep(.p-toggleswitch-handle) {
    width: 0.92rem !important;
    height: 0.92rem !important;
    margin-block-start: -0.46rem !important;
    inset-inline-start: 0.2rem !important;
}

.danger-toggle-switch.p-toggleswitch-checked :deep(.p-toggleswitch-slider) {
    background: #dc2626 !important;
    border-color: #dc2626 !important;
}

.danger-toggle-switch.p-toggleswitch-checked :deep(.p-toggleswitch-handle) {
    inset-inline-start: calc(2.35rem - 0.92rem - 0.2rem) !important;
    background: #ffffff !important;
}

.toggle-state-on {
    color: #b91c1c;
    font-weight: 800;
}

.toggle-state-off {
    color: var(--text-secondary-color);
    font-weight: 700;
}

.text-muted-italic {
    font-size: 0.76rem;
    font-style: italic;
    color: var(--text-secondary-color);
}

.text-right {
    text-align: right !important;
}

.row-actions {
    display: inline-flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.25rem;
}

.action-icon-btn {
    width: 2rem !important;
    height: 2rem !important;
    padding: 0 !important;
}

/* View Mode Toggle & Date Group Subheader (exact match to All Appointments) */
.view-mode-toggle {
    display: inline-flex;
    align-items: center;
    background: var(--surface-ground);
    border: 1px solid var(--surface-border);
    border-radius: 0.55rem;
    padding: 0.18rem;
    gap: 0.15rem;
}

.view-mode-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.35rem 0.68rem;
    border-radius: 0.42rem;
    border: none;
    background: transparent;
    color: var(--text-secondary-color);
    font-size: 0.78rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.15s ease;
    font-family: inherit;
}

.view-mode-btn.is-active {
    background: var(--primary-color);
    color: #ffffff;
    box-shadow: 0 1px 3px
        color-mix(in srgb, var(--primary-color) 28%, transparent);
}

.date-group-subheader {
    width: 100%;
    max-width: 100%;
    white-space: normal;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 0.5rem 0.75rem;
    padding: 0.6rem 0.85rem;
    background: color-mix(in srgb, var(--primary-color) 6%, var(--surface-card));
    border-left: 4px solid var(--primary-color);
    border-radius: 0.35rem;
}

.date-group-subheader__left {
    display: flex;
    align-items: center;
    gap: 0.6rem;
}

.date-group-subheader__icon {
    width: 1.9rem;
    height: 1.9rem;
    border-radius: 0.45rem;
    background: var(--primary-color);
    color: #ffffff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.88rem;
}

.date-group-subheader__title {
    font-size: 0.95rem;
    font-weight: 800;
    color: var(--text-color);
    margin-right: 0.45rem;
}

.date-group-subheader__stats {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.45rem;
}

.date-stat-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.22rem 0.58rem;
    border-radius: 999px;
    font-size: 0.74rem;
    font-weight: 700;
    background: var(--surface-card);
    border: 1px solid var(--surface-border);
    color: var(--text-color);
}

.date-stat-pill--morning {
    color: #b45309;
    border-color: rgba(245, 158, 11, 0.3);
    background: color-mix(in srgb, #f59e0b 12%, var(--surface-card));
}

.date-stat-pill--evening {
    color: #1d4ed8;
    border-color: rgba(59, 130, 246, 0.3);
    background: color-mix(in srgb, #3b82f6 10%, var(--surface-card));
}

.date-stat-pill--pending {
    color: #92400e;
    border-color: rgba(217, 119, 6, 0.3);
    background: color-mix(in srgb, #f59e0b 14%, var(--surface-card));
}

.date-stat-pill--total {
    background: var(--primary-color);
    border-color: var(--primary-color);
    color: #ffffff;
}

/* Pagination Footer */
.admin-pagination-meta {
    display: flex;
    align-items: center;
    gap: 1.25rem;
    flex-wrap: wrap;
}

.admin-pagination-summary {
    color: var(--text-secondary-color);
    font-size: 0.82rem;
    font-weight: 500;
}

.admin-pagination-summary strong {
    color: var(--text-color);
}

.admin-pagination-perpage {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    color: var(--text-secondary-color);
    font-size: 0.82rem;
    font-weight: 600;
}

.admin-pagination-perpage__select {
    min-width: 4.75rem;
}

.delete-confirm-copy {
    margin: 0;
    font-size: 0.88rem;
    line-height: 1.55;
    color: var(--text-color-secondary);
}

.delete-confirm-copy strong {
    color: var(--text-color);
}
@media (max-width: 640px) {
    .date-preset-segments,
    .status-segments {
        display: flex;
        flex-wrap: nowrap;
        overflow-x: auto;
        max-width: 100%;
        width: 100%;
        padding-bottom: 2px;
        scrollbar-width: none;
        -webkit-overflow-scrolling: touch;
    }

    .date-preset-segments > *,
    .status-segments > * {
        flex: 0 0 auto;
        white-space: nowrap;
    }

    .date-preset-segments::-webkit-scrollbar,
    .status-segments::-webkit-scrollbar {
        display: none;
    }
}


/* AOM Clinic preserved selectors */
.date-session-cell {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.25rem;
}

.filter-bar__search-icon {
    position: absolute;
    left: 0.85rem;
    color: var(--mc-ink-3, var(--text-secondary-color));
    font-size: 0.88rem;
    pointer-events: none;
    z-index: 1;
}

.filter-bar__search-input {
    width: 100%;
    padding-left: 2.35rem !important;
    padding-right: 2.2rem !important;
    border-radius: 12px !important;
}

.filter-bar__clear-input {
    position: absolute;
    right: 0.6rem;
    width: 1.5rem;
    height: 1.5rem;
    border-radius: 50%;
    border: none;
    background: transparent;
    color: var(--mc-ink-3, var(--text-secondary-color));
    display: grid;
    place-items: center;
    cursor: pointer;
}

.filter-bar__clear-input:hover {
    background: var(--mc-subtle);
    color: var(--mc-ink);
}
</style>
