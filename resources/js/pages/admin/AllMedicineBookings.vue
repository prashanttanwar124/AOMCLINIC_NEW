<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { echo, echoIsConfigured } from '@laravel/echo-vue';
import Avatar from 'primevue/avatar';
import Button from 'primevue/button';
import Column from 'primevue/column';
import DataTable from 'primevue/datatable';
import DatePicker from 'primevue/datepicker';
import Dialog from 'primevue/dialog';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AdminSearchInput from '@/components/AdminSearchInput.vue';
import MedicineBookingDetailsDialog from '@/components/booking-desk/MedicineBookingDetailsDialog.vue';
import type { DeskMedicineBooking } from '@/components/booking-desk/types';
import type { BalanceTargetItem } from '@/components/CollectBalanceDialog.vue';
import CollectBalanceDialog from '@/components/CollectBalanceDialog.vue';
import type { EarningsReportGeneratePayload } from '@/components/EarningsReportDialog.vue';
import EarningsReportDialog from '@/components/EarningsReportDialog.vue';
import PatientHistorySidebar from '@/components/PatientHistorySidebar.vue';
import { useAdminHeaderTeleport } from '@/composables/useAdminHeaderTeleport';
import { getImprovementMeta } from '@/lib/improvement';
import { booking, dashboard } from '@/routes';
import { medicineTracking } from '@/routes/admin';
import {
    all as allMedicineBookingsRoute,
    book as bookMedicineRoute,
    destroy as destroyBookingAction,
    receipt as receiptAction,
    report as medicineBookingsReportRoute,
} from '@/routes/admin/medicine-bookings';

type BookingRow = DeskMedicineBooking;

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type PaginatedBookings = {
    data: BookingRow[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    links: PaginationLink[];
    total: number;
    from: number | null;
    to: number | null;
    per_page: number;
};

type BookingsSummary = {
    total: number;
    today: number;
    pending: number;
    in_tracking: number;
    dispatched: number;
    completed: number;
    cancelled: number;
    revenue: number | null;
    pending_balance?: number | null;
    pending_balance_count?: number;
};

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            {
                title: 'All Medicine Bookings',
                href: allMedicineBookingsRoute(),
            },
        ],
    },
});

const props = defineProps<{
    bookings: PaginatedBookings;
    summary: BookingsSummary;
    filters: {
        search: string | null;
        status?: string | null;
        fulfillment?: string | null;
        payment_type?: string | null;
        date_preset?: string | null;
        date_from?: string | null;
        date_to?: string | null;
        perPage: number;
    };
    perPageOptions: number[];
    clinicToday: string;
}>();

const canTeleportActions = useAdminHeaderTeleport();
const viewMode = ref<'date_wise' | 'list'>('date_wise');

// Filter state
const searchQuery = ref(props.filters.search ?? '');
const statusFilter = ref<string | null>(props.filters.status ?? null);
const fulfillmentFilter = ref<string | null>(props.filters.fulfillment ?? null);
const paymentTypeFilter = ref<string | null>(
    props.filters.payment_type ?? null,
);
const datePresetFilter = ref<string | null>(props.filters.date_preset ?? null);
const dateFromFilter = ref<Date | null>(parseIsoDate(props.filters.date_from));
const dateToFilter = ref<Date | null>(parseIsoDate(props.filters.date_to));
const perPage = ref<number>(props.filters.perPage || 15);

let searchTimer: ReturnType<typeof setTimeout> | null = null;

// Dialogs & sidebars
const detailDialogVisible = ref(false);
const selectedBooking = ref<BookingRow | null>(null);
const deleteDialogVisible = ref(false);
const bookingToDelete = ref<BookingRow | null>(null);
const isDeleting = ref(false);
const historySidebarVisible = ref(false);
const historyPatientId = ref<number | null>(null);
const collectDialogVisible = ref(false);
const collectPatientId = ref<number | null>(null);
const collectPatientName = ref<string>('');
const collectInitialTarget = ref<BalanceTargetItem | null>(null);

function openCollectDialog(row: BookingRow): void {
    collectPatientId.value = row.patientId ?? null;
    collectPatientName.value = row.patientName;
    collectInitialTarget.value = {
        source: 'medicine_booking',
        sourceLabel: 'Medicine Booking',
        recordId: row.id,
        title: `Request #MB-${row.id}`,
        subtitle: `${row.fulfillmentLabel} · ${row.statusLabel}`,
        dateLabel: row.createdDateLabel || '—',
        totalAmount: Number(row.amount ?? 0),
        paidAmount: Number(row.paidAmount ?? 0),
        balanceDue: Number(row.balanceDue ?? 0),
        paymentStatus: row.paymentStatus ?? 'unpaid',
    };
    collectDialogVisible.value = true;
}

function toggleBalanceFilter(): void {
    paymentTypeFilter.value =
        paymentTypeFilter.value === 'Balance' ? null : 'Balance';
    applyFilters();
}

const datePresets = [
    { label: 'All Dates', value: null },
    { label: 'Today', value: 'today' },
    { label: 'Yesterday', value: 'yesterday' },
    { label: 'This Week', value: 'this_week' },
    { label: 'Last 7 Days', value: 'last_7_days' },
    { label: 'This Month', value: 'this_month' },
    { label: 'Last 30 Days', value: 'last_30_days' },
];

const fulfillmentOptions = [
    { label: 'Clinic Pickup', value: 'pickup' },
    { label: 'Courier Delivery', value: 'courier' },
];

const paymentTypeOptions = [
    { label: 'Cash', value: 'Cash' },
    { label: 'UPI', value: 'UPI' },
    { label: 'Net Banking', value: 'Net Banking' },
    { label: 'Not Applicable', value: 'Not Applicable' },
    { label: 'Balance', value: 'Balance' },
    { label: 'Unpaid / Unbilled', value: 'unpaid' },
];

function parseIsoDate(value?: string | null): Date | null {
    if (!value) {
        return null;
    }

    const parsed = new Date(`${value}T00:00:00`);

    return Number.isNaN(parsed.getTime()) ? null : parsed;
}

function formatDateIso(date: Date | null): string | null {
    if (!date) {
        return null;
    }

    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
}

function formatFullWeekdayDate(iso: string | null): string {
    if (!iso) {
        return 'Unknown Date';
    }

    const parsed = new Date(`${iso}T00:00:00`);

    if (Number.isNaN(parsed.getTime())) {
        return iso;
    }

    return parsed.toLocaleDateString('en-IN', {
        weekday: 'long',
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
}

function formatCurrency(amount: string | number | null | undefined): string {
    const num = Number(amount ?? 0);

    return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency: 'INR',
        maximumFractionDigits: 0,
    }).format(Number.isNaN(num) ? 0 : num);
}

function getInitials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);

    if (parts.length >= 2) {
        return `${parts[0][0]}${parts[1][0]}`.toUpperCase();
    }

    return name.slice(0, 2).toUpperCase() || 'PT';
}

function statusSeverity(
    status: string,
): 'warn' | 'info' | 'success' | 'danger' | 'secondary' {
    switch (status) {
        case 'pending':
            return 'warn';
        case 'ready':
        case 'dispatched':
            return 'info';
        case 'completed':
            return 'success';
        case 'cancelled':
            return 'danger';
        default:
            return 'secondary';
    }
}

function compactStatusLabel(status: string): string {
    switch (status) {
        case 'pending':
            return 'Pending';
        case 'ready':
            return 'In Tracking';
        case 'dispatched':
            return 'Dispatched';
        case 'completed':
            return 'Completed';
        case 'cancelled':
            return 'Cancelled';
        default:
            return status;
    }
}

const buildFilterQuery = (): Record<string, string | number | undefined> => ({
    search: searchQuery.value.trim() || undefined,
    status: statusFilter.value || undefined,
    fulfillment: fulfillmentFilter.value || undefined,
    payment_type: paymentTypeFilter.value || undefined,
    date_preset: datePresetFilter.value || undefined,
    date_from: formatDateIso(dateFromFilter.value) || undefined,
    date_to: formatDateIso(dateToFilter.value) || undefined,
    perPage: perPage.value !== 15 ? perPage.value : undefined,
});

const applyFilters = (): void => {
    if (searchTimer) {
        clearTimeout(searchTimer);
        searchTimer = null;
    }

    router.cancelAll();
    router.get(
        allMedicineBookingsRoute({ query: buildFilterQuery() }).url,
        {},
        {
            only: ['bookings', 'summary', 'filters'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
};

watch(searchQuery, (val) => {
    if (val.trim() === (props.filters?.search ?? '').trim()) {
        return;
    }

    if (searchTimer) {
        clearTimeout(searchTimer);
    }

    searchTimer = setTimeout(() => {
        applyFilters();
    }, 400);
});

const selectDatePreset = (preset: string | null): void => {
    datePresetFilter.value = preset;
    dateFromFilter.value = null;
    dateToFilter.value = null;
    applyFilters();
};

const onCustomDateChange = (): void => {
    datePresetFilter.value = null;
    applyFilters();
};

const toggleStatusFilter = (status: string | null): void => {
    statusFilter.value = statusFilter.value === status ? null : status;
    applyFilters();
};

const handlePerPageChange = (): void => {
    applyFilters();
};

const resetAllFilters = (): void => {
    searchQuery.value = '';
    statusFilter.value = null;
    fulfillmentFilter.value = null;
    paymentTypeFilter.value = null;
    datePresetFilter.value = null;
    dateFromFilter.value = null;
    dateToFilter.value = null;
    applyFilters();
};

const hasActiveFilters = computed(() =>
    Boolean(
        searchQuery.value.trim() ||
        statusFilter.value ||
        fulfillmentFilter.value ||
        paymentTypeFilter.value ||
        datePresetFilter.value ||
        dateFromFilter.value ||
        dateToFilter.value,
    ),
);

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

    if (statusFilter.value) {
        const labels: Record<string, string> = {
            pending: 'Pending Review',
            in_tracking: 'In Tracking',
            ready: 'In Tracking',
            dispatched: 'Dispatched',
            completed: 'Completed',
            cancelled: 'Cancelled',
        };
        chips.push({
            key: 'status',
            label: `Status: ${labels[statusFilter.value] ?? statusFilter.value}`,
            clear: () => {
                statusFilter.value = null;
                applyFilters();
            },
        });
    }

    if (fulfillmentFilter.value) {
        chips.push({
            key: 'fulfillment',
            label: `Mode: ${fulfillmentFilter.value === 'courier' ? 'Courier Delivery' : 'Clinic Pickup'}`,
            clear: () => {
                fulfillmentFilter.value = null;
                applyFilters();
            },
        });
    }

    if (paymentTypeFilter.value) {
        chips.push({
            key: 'payment',
            label: `Payment: ${paymentTypeFilter.value === 'unpaid' ? 'Unpaid / Unbilled' : paymentTypeFilter.value}`,
            clear: () => {
                paymentTypeFilter.value = null;
                applyFilters();
            },
        });
    }

    if (datePresetFilter.value) {
        const found = datePresets.find(
            (p) => p.value === datePresetFilter.value,
        );
        chips.push({
            key: 'date_preset',
            label: `Date: ${found?.label ?? datePresetFilter.value}`,
            clear: () => {
                datePresetFilter.value = null;
                applyFilters();
            },
        });
    } else if (dateFromFilter.value || dateToFilter.value) {
        const from = formatDateIso(dateFromFilter.value) ?? '...';
        const to = formatDateIso(dateToFilter.value) ?? '...';
        chips.push({
            key: 'date_range',
            label: `Date: ${from} → ${to}`,
            clear: () => {
                dateFromFilter.value = null;
                dateToFilter.value = null;
                applyFilters();
            },
        });
    }

    return chips;
});

const getDateGroupStats = (dateIso: string | null) => {
    const items = props.bookings.data.filter(
        (row) => row.createdDateIso === dateIso,
    );

    return {
        total: items.length,
        pickup: items.filter((r) => r.fulfillmentType === 'pickup').length,
        courier: items.filter((r) => r.fulfillmentType === 'courier').length,
        pending: items.filter((r) => r.status === 'pending').length,
        completed: items.filter((r) => r.status === 'completed').length,
    };
};

const goToPage = (url: string | null): void => {
    if (!url) {
        return;
    }

    router.visit(url, { preserveState: true, preserveScroll: true });
};

const openDetails = (row: BookingRow): void => {
    selectedBooking.value = row;
    detailDialogVisible.value = true;
};

const viewPatientHistory = (patientId: number | null): void => {
    if (!patientId) {
        return;
    }

    historyPatientId.value = patientId;
    historySidebarVisible.value = true;
};

const printReceipt = (id: number): void => {
    window.open(receiptAction(id).url, '_blank');
};

const page = usePage();
const isAdmin = computed<boolean>(() => Boolean(page.props.auth?.isAdmin));

const reportDialogVisible = ref(false);

const activeReportFilterLabels = computed<string[]>(() => {
    const labels: string[] = [];

    if (statusFilter.value) {
        labels.push(`Status: ${compactStatusLabel(statusFilter.value)}`);
    }

    if (paymentTypeFilter.value) {
        labels.push(`Payment: ${paymentTypeFilter.value}`);
    }

    if (searchQuery.value.trim()) {
        labels.push(`Search: ${searchQuery.value.trim()}`);
    }

    return labels;
});

const handleGenerateEarningsReport = (
    payload: EarningsReportGeneratePayload,
): void => {
    const query: Record<string, string | undefined> = {
        date_from: payload.dateFrom,
        date_to: payload.dateTo,
        fulfillment: payload.fulfillment || undefined,
    };

    if (payload.includeActiveFilters) {
        query.status = statusFilter.value || undefined;
        query.payment_type = paymentTypeFilter.value || undefined;
        query.search = searchQuery.value.trim() || undefined;
    }

    window.open(medicineBookingsReportRoute({ query }).url, '_blank');
};

const openDeleteDialog = (row: BookingRow): void => {
    bookingToDelete.value = row;
    deleteDialogVisible.value = true;
};

const confirmDelete = (): void => {
    if (!bookingToDelete.value || isDeleting.value) {
        return;
    }

    isDeleting.value = true;
    const deletingId = bookingToDelete.value.id;

    router.delete(
        destroyBookingAction(deletingId, { query: { from: 'all' } }).url,
        {
            preserveScroll: true,
            onSuccess: () => {
                deleteDialogVisible.value = false;
                bookingToDelete.value = null;

                if (selectedBooking.value?.id === deletingId) {
                    detailDialogVisible.value = false;
                    selectedBooking.value = null;
                }
            },
            onFinish: () => {
                isDeleting.value = false;
            },
        },
    );
};

const onDialogSaved = (): void => {
    router.reload({ only: ['bookings', 'summary'] });
};

// Real-time Reverb subscription
let subscribed = false;

if (echoIsConfigured()) {
    try {
        echo()
            .private('admin.medicine-bookings')
            .listen('MedicineBookingUpdated', () => {
                router.reload({ only: ['bookings', 'summary'] });
            });
        subscribed = true;
    } catch {
        subscribed = false;
    }
}

onBeforeUnmount(() => {
    if (searchTimer) {
        clearTimeout(searchTimer);
    }

    if (subscribed && echoIsConfigured()) {
        try {
            echo().leave('admin.medicine-bookings');
        } catch {
            // ignore
        }
    }
});
</script>

<template>
    <div class="page-grid all-appointments-workspace">
        <Head title="All Medicine Bookings" />

        <!-- Primary Actions in Admin Topbar (exact match to All Appointments) -->
        <Teleport v-if="canTeleportActions" to="#admin-header-actions">
            <div class="header-action-group">
                <Button
                    v-if="isAdmin"
                    label="Print / PDF Report"
                    icon="pi pi-print"
                    severity="secondary"
                    outlined
                    size="small"
                    class="btn-auto"
                    @click="reportDialogVisible = true"
                />
                <Button
                    label="Pending Queue"
                    icon="pi pi-desktop"
                    severity="secondary"
                    outlined
                    size="small"
                    class="btn-auto"
                    @click="
                        router.visit(
                            booking({ query: { tab: 'medicines' } }).url,
                        )
                    "
                />
                <Button
                    label="Medicine Tracking"
                    icon="pi pi-check-square"
                    severity="secondary"
                    outlined
                    size="small"
                    class="btn-auto"
                    @click="
                        router.visit(
                            medicineTracking({ query: { tab: 'bookings' } })
                                .url,
                        )
                    "
                />
                <Button
                    label="Book Medicine"
                    icon="pi pi-shopping-bag"
                    severity="primary"
                    size="small"
                    class="btn-auto"
                    @click="router.visit(bookMedicineRoute().url)"
                />
            </div>
        </Teleport>

        <!-- 4 Interactive KPI Summary Cards (exact match to All Appointments) -->
        <section class="summary-grid" aria-label="Medicine bookings overview">
            <button
                type="button"
                class="summary-card"
                :class="{
                    'is-active':
                        !statusFilter &&
                        !datePresetFilter &&
                        !dateFromFilter &&
                        !dateToFilter,
                }"
                @click="toggleStatusFilter(null)"
            >
                <div class="summary-card__icon summary-card__icon--blue">
                    <i class="pi pi-list"></i>
                </div>
                <div class="summary-card__content">
                    <span class="summary-card__label">Filtered Total</span>
                    <strong class="summary-card__value">{{
                        summary.total
                    }}</strong>
                    <span class="summary-card__sub"
                        >{{ summary.today }} booked today</span
                    >
                </div>
            </button>

            <button
                type="button"
                class="summary-card"
                :class="{ 'is-active': statusFilter === 'pending' }"
                @click="toggleStatusFilter('pending')"
            >
                <div class="summary-card__icon summary-card__icon--amber">
                    <i class="pi pi-clock"></i>
                </div>
                <div class="summary-card__content">
                    <span class="summary-card__label">Pending Review</span>
                    <strong class="summary-card__value">{{
                        summary.pending
                    }}</strong>
                    <span class="summary-card__sub"
                        >Awaiting doctor prescription</span
                    >
                </div>
            </button>

            <button
                type="button"
                class="summary-card"
                :class="{
                    'is-active':
                        statusFilter === 'in_tracking' ||
                        statusFilter === 'ready',
                }"
                @click="toggleStatusFilter('in_tracking')"
            >
                <div class="summary-card__icon summary-card__icon--sky">
                    <i class="pi pi-box"></i>
                </div>
                <div class="summary-card__content">
                    <span class="summary-card__label"
                        >Tracking &amp; Transit</span
                    >
                    <strong class="summary-card__value">{{
                        summary.in_tracking + summary.dispatched
                    }}</strong>
                    <span class="summary-card__sub"
                        >{{ summary.in_tracking }} at counter ·
                        {{ summary.dispatched }} dispatched</span
                    >
                </div>
            </button>

            <button
                type="button"
                class="summary-card"
                :class="{ 'is-active': statusFilter === 'completed' }"
                @click="toggleStatusFilter('completed')"
            >
                <div class="summary-card__icon summary-card__icon--green">
                    <i class="pi pi-check-circle"></i>
                </div>
                <div class="summary-card__content">
                    <span class="summary-card__label">{{
                        isAdmin ? 'Completed & Billed' : 'Completed'
                    }}</span>
                    <strong class="summary-card__value">{{
                        summary.completed
                    }}</strong>
                    <span class="summary-card__sub">
                        <template v-if="isAdmin">
                            <template v-if="summary.revenue !== null">
                                Collected: {{ formatCurrency(summary.revenue) }}
                            </template>
                            <template v-if="(summary.pending_balance ?? 0) > 0">
                                <template v-if="summary.revenue !== null">
                                    ·
                                </template>
                                <span
                                    class="summary-due-link"
                                    @click.stop="toggleBalanceFilter"
                                >
                                    Due:
                                    {{
                                        formatCurrency(
                                            summary.pending_balance ?? 0,
                                        )
                                    }}
                                    ({{ summary.pending_balance_count ?? 0 }})
                                </span>
                            </template>
                        </template>
                        <template v-else>
                            <span
                                v-if="(summary.pending_balance_count ?? 0) > 0"
                                class="summary-due-link"
                                @click.stop="toggleBalanceFilter"
                            >
                                {{ summary.pending_balance_count ?? 0 }} pending
                                balance order(s)
                            </span>
                            <template v-else>
                                Click to filter completed orders
                            </template>
                        </template>
                    </span>
                </div>
            </button>
        </section>

        <!-- Unified Table Workspace Card -->
        <section class="page-card admin-table-card">
            <!-- Row 1: Quick Date Presets & Status Segments -->
            <div class="workspace-header">
                <div
                    class="date-preset-segments"
                    role="group"
                    aria-label="Date range presets"
                >
                    <span class="segment-group-label">
                        <i class="pi pi-calendar"></i> Date:
                    </span>
                    <button
                        v-for="preset in datePresets"
                        :key="preset.label"
                        type="button"
                        class="segment-pill"
                        :class="{
                            'is-selected':
                                preset.value === null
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
                    class="status-segments"
                    role="group"
                    aria-label="Filter medicine bookings by status"
                >
                    <button
                        type="button"
                        class="segment-pill"
                        :class="{ 'is-selected': !statusFilter }"
                        @click="toggleStatusFilter(null)"
                    >
                        All ({{ summary.total }})
                    </button>
                    <button
                        type="button"
                        class="segment-pill"
                        :class="{ 'is-selected': statusFilter === 'pending' }"
                        @click="toggleStatusFilter('pending')"
                    >
                        Pending ({{ summary.pending }})
                    </button>
                    <button
                        type="button"
                        class="segment-pill"
                        :class="{
                            'is-selected':
                                statusFilter === 'in_tracking' ||
                                statusFilter === 'ready',
                        }"
                        @click="toggleStatusFilter('in_tracking')"
                    >
                        In Tracking ({{ summary.in_tracking }})
                    </button>
                    <button
                        type="button"
                        class="segment-pill"
                        :class="{
                            'is-selected': statusFilter === 'dispatched',
                        }"
                        @click="toggleStatusFilter('dispatched')"
                    >
                        Dispatched ({{ summary.dispatched }})
                    </button>
                    <button
                        type="button"
                        class="segment-pill"
                        :class="{ 'is-selected': statusFilter === 'completed' }"
                        @click="toggleStatusFilter('completed')"
                    >
                        Completed ({{ summary.completed }})
                    </button>
                    <button
                        type="button"
                        class="segment-pill segment-pill--warn"
                        :class="{ 'is-selected': statusFilter === 'cancelled' }"
                        @click="toggleStatusFilter('cancelled')"
                    >
                        Cancelled ({{ summary.cancelled }})
                    </button>
                </div>
            </div>

            <!-- Row 2: Search, Date Range, Dropdowns & View Mode -->
            <div class="filter-bar">
                <div class="filter-bar__primary-row">
                    <div class="filter-bar__search">
                        <AdminSearchInput
                            v-model="searchQuery"
                            placeholder="Search patient name, phone, #MB-ID, complaints, or address..."
                            @submit="applyFilters"
                            @clear="applyFilters"
                        />
                    </div>

                    <div class="filter-bar__date-range">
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

                <div class="filter-bar__secondary-row">
                    <div class="filter-bar__dropdowns">
                        <Select
                            v-model="fulfillmentFilter"
                            :options="fulfillmentOptions"
                            option-label="label"
                            option-value="value"
                            placeholder="All Delivery Modes"
                            show-clear
                            class="filter-select"
                            @change="applyFilters"
                        />

                        <Select
                            v-model="paymentTypeFilter"
                            :options="paymentTypeOptions"
                            option-label="label"
                            option-value="value"
                            placeholder="All Payment Modes"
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

            <!-- Compact 6-Column DataTable (fits laptop viewport cleanly) -->
            <DataTable
                v-if="props.bookings.data.length"
                :value="props.bookings.data"
                :row-group-mode="
                    viewMode === 'date_wise' ? 'subheader' : undefined
                "
                :group-rows-by="
                    viewMode === 'date_wise' ? 'createdDateIso' : undefined
                "
                class="admin-appointments-table"
                responsive-layout="scroll"
                striped-rows
                row-hover
                data-key="id"
                @row-click="(e) => openDetails(e.data)"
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
                                            data.createdDateIso,
                                        )
                                    }}
                                </strong>
                                <span
                                    v-if="data.createdDateIso === clinicToday"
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
                                <i class="pi pi-building"></i>
                                Pickup:
                                {{
                                    getDateGroupStats(data.createdDateIso)
                                        .pickup
                                }}
                            </span>
                            <span
                                class="date-stat-pill date-stat-pill--evening"
                            >
                                <i class="pi pi-send"></i>
                                Courier:
                                {{
                                    getDateGroupStats(data.createdDateIso)
                                        .courier
                                }}
                            </span>
                            <span
                                class="date-stat-pill date-stat-pill--complete"
                            >
                                <i class="pi pi-check-circle"></i>
                                Completed:
                                {{
                                    getDateGroupStats(data.createdDateIso)
                                        .completed
                                }}
                            </span>
                            <span
                                class="date-stat-pill date-stat-pill--pending"
                            >
                                <i class="pi pi-clock"></i>
                                Pending:
                                {{
                                    getDateGroupStats(data.createdDateIso)
                                        .pending
                                }}
                            </span>
                            <span class="date-stat-pill date-stat-pill--total">
                                Total:
                                {{
                                    getDateGroupStats(data.createdDateIso).total
                                }}
                            </span>
                        </div>
                    </div>
                </template>

                <Column header="Order" style="min-width: 5.5rem">
                    <template #body="{ data }">
                        <div class="token-cell">
                            <span class="admin-token-chip">
                                #MB-{{ data.id }}
                            </span>
                            <span class="appointment-muted-copy">
                                {{ data.createdTimeLabel }}
                            </span>
                        </div>
                    </template>
                </Column>

                <Column
                    field="createdDateIso"
                    header="Date"
                    sortable
                    style="min-width: 6.5rem"
                >
                    <template #body="{ data }">
                        <div class="date-cell">
                            <span class="date-cell__text">
                                <i class="pi pi-calendar"></i>
                                {{ data.createdDateLabel }}
                            </span>
                            <span
                                v-if="data.createdDateIso === clinicToday"
                                class="today-pill"
                            >
                                Today
                            </span>
                        </div>
                    </template>
                </Column>

                <Column
                    field="patientName"
                    header="Patient"
                    sortable
                    style="min-width: 9rem"
                >
                    <template #body="{ data }">
                        <div class="admin-person-cell">
                            <Avatar
                                :label="getInitials(data.patientName)"
                                shape="circle"
                                class="admin-person-cell__avatar appointment-avatar"
                            />
                            <div class="patient-identity-col">
                                <button
                                    type="button"
                                    class="appointment-patient-name-btn"
                                    title="View patient clinical timeline"
                                    @click.stop="
                                        viewPatientHistory(data.patientId)
                                    "
                                >
                                    {{ data.patientName }}
                                </button>
                                <div class="appointment-muted-copy">
                                    ID #{{ data.patientId }}
                                    <template v-if="data.age">
                                        · {{ data.age }}y
                                    </template>
                                    <template v-if="data.gender">
                                        · {{ data.gender }}
                                    </template>
                                    <template v-if="data.phone">
                                        · {{ data.phone }}
                                    </template>
                                </div>
                            </div>
                        </div>
                    </template>
                </Column>

                <Column header="Mode & Relief" style="min-width: 9rem">
                    <template #body="{ data }">
                        <div class="clinical-cell">
                            <div class="mode-relief-row">
                                <span
                                    class="mode-pill"
                                    :class="
                                        data.fulfillmentType === 'courier'
                                            ? 'mode-pill--courier'
                                            : 'mode-pill--pickup'
                                    "
                                >
                                    <i
                                        :class="
                                            data.fulfillmentType === 'courier'
                                                ? 'pi pi-send'
                                                : 'pi pi-building'
                                        "
                                    ></i>
                                    {{
                                        data.fulfillmentType === 'courier'
                                            ? 'Courier'
                                            : 'Pickup'
                                    }}
                                </span>
                                <span
                                    v-if="
                                        data.improvementPercentage !== null &&
                                        getImprovementMeta(
                                            data.improvementPercentage,
                                        )
                                    "
                                    class="relief-chip"
                                    :style="{
                                        background: getImprovementMeta(
                                            data.improvementPercentage,
                                        )?.bg,
                                        borderColor: getImprovementMeta(
                                            data.improvementPercentage,
                                        )?.border,
                                        color: getImprovementMeta(
                                            data.improvementPercentage,
                                        )?.text,
                                    }"
                                >
                                    {{ data.improvementPercentage }}% better
                                </span>
                            </div>
                            <strong
                                v-if="data.chiefComplaint"
                                class="clinical-cell__chief"
                                :title="data.chiefComplaint"
                            >
                                {{ data.chiefComplaint }}
                            </strong>
                            <span
                                v-if="data.complaints"
                                class="clinical-cell__complaint"
                                :title="data.complaints"
                            >
                                {{ data.complaints }}
                            </span>
                            <span
                                v-if="!data.chiefComplaint && !data.complaints"
                                class="text-muted-italic"
                            >
                                Repeat ongoing medicine
                            </span>
                        </div>
                    </template>
                </Column>

                <Column
                    header="Rx & Billing"
                    style="min-width: 7.5rem"
                >
                    <template #body="{ data }">
                        <div class="visit-fee-cell">
                            <span class="appointment-muted-copy">
                                <template v-if="data.medicinesCount > 0">
                                    <strong>{{ data.medicinesCount }}</strong>
                                    med{{
                                        data.medicinesCount === 1 ? '' : 's'
                                    }}
                                </template>
                                <template v-else>Pending Rx</template>
                                <template
                                    v-if="
                                        data.daysPrescription ||
                                        data.requestedDays
                                    "
                                >
                                    ·
                                    {{
                                        data.daysPrescription ||
                                        data.requestedDays
                                    }}d
                                </template>
                            </span>
                            <div
                                v-if="data.amount !== null"
                                class="billing-meta-row"
                            >
                                <strong class="appointment-fee">
                                    {{ formatCurrency(data.amount) }}
                                </strong>
                                <span
                                    v-if="(data.balanceDue ?? 0) > 0"
                                    class="payment-mode-pill payment-mode-pill--due"
                                >
                                    <template v-if="(data.paidAmount ?? 0) > 0">
                                        Paid ₹{{ data.paidAmount }} · Due ₹{{
                                            data.balanceDue
                                        }}
                                    </template>
                                    <template v-else>
                                        Balance · ₹{{ data.balanceDue }} Due
                                    </template>
                                </span>
                                <span
                                    v-else-if="data.paymentType"
                                    class="payment-mode-pill"
                                >
                                    {{ data.paymentType }}
                                </span>
                            </div>
                            <span v-else class="text-muted-italic"
                                >Unbilled</span
                            >
                        </div>
                    </template>
                </Column>

                <Column
                    field="status"
                    header="Status"
                    sortable
                    style="min-width: 6.5rem"
                >
                    <template #body="{ data }">
                        <div class="status-pharmacy-cell">
                            <Tag
                                :value="compactStatusLabel(data.status)"
                                :severity="statusSeverity(data.status)"
                                rounded
                            />
                            <span
                                v-if="data.courierParcelId"
                                class="pharmacy-sub pharmacy-sub--done"
                            >
                                <i class="pi pi-send"></i>
                                Parcel #{{ data.courierParcelId }}
                            </span>
                        </div>
                    </template>
                </Column>

                <Column
                    header="Actions"
                    class="text-right"
                    header-class="text-right"
                    style="min-width: 8rem"
                >
                    <template #body="{ data }">
                        <div class="row-actions" @click.stop>
                            <Button
                                v-tooltip.top="'Inspect Booking Details'"
                                icon="pi pi-folder-open"
                                label="Inspect"
                                size="small"
                                outlined
                                class="btn-auto"
                                @click="openDetails(data)"
                            />
                            <Button
                                v-if="(data.balanceDue ?? 0) > 0"
                                v-tooltip.top="
                                    `Collect Balance (₹${data.balanceDue} due)`
                                "
                                icon="pi pi-wallet"
                                severity="warn"
                                text
                                rounded
                                size="small"
                                class="action-icon-btn"
                                @click="openCollectDialog(data)"
                            />
                            <Button
                                v-tooltip.top="'Patient Clinical History'"
                                icon="pi pi-history"
                                severity="info"
                                text
                                rounded
                                size="small"
                                class="action-icon-btn"
                                :disabled="!data.patientId"
                                @click="viewPatientHistory(data.patientId)"
                            />
                            <Link
                                v-if="data.status === 'pending'"
                                class="row-action-link"
                                :href="
                                    booking({
                                        query: {
                                            tab: 'medicines',
                                            selected: data.id,
                                        },
                                    }).url
                                "
                            >
                                <Button
                                    v-tooltip.top="'Prescribe in Queue'"
                                    icon="pi pi-pencil"
                                    severity="warn"
                                    text
                                    rounded
                                    size="small"
                                    class="action-icon-btn"
                                />
                            </Link>
                            <Link
                                v-else-if="data.status === 'ready'"
                                class="row-action-link"
                                :href="
                                    medicineTracking({
                                        query: {
                                            tab: 'bookings',
                                            booking: data.id,
                                        },
                                    }).url
                                "
                            >
                                <Button
                                    v-tooltip.top="'Dispense & Bill'"
                                    icon="pi pi-box"
                                    severity="success"
                                    text
                                    rounded
                                    size="small"
                                    class="action-icon-btn"
                                />
                            </Link>
                            <Button
                                v-tooltip.top="'Print Medicine Receipt'"
                                icon="pi pi-print"
                                severity="secondary"
                                text
                                rounded
                                size="small"
                                class="action-icon-btn"
                                @click="printReceipt(data.id)"
                            />
                            <Button
                                v-tooltip.top="'Delete Booking'"
                                icon="pi pi-trash"
                                severity="danger"
                                text
                                rounded
                                size="small"
                                class="action-icon-btn"
                                @click="openDeleteDialog(data)"
                            />
                        </div>
                    </template>
                </Column>
            </DataTable>

            <div v-else class="admin-empty-state admin-empty-state--soft">
                <i class="pi pi-box"></i>
                <h3>No matching medicine bookings found</h3>
                <p v-if="hasActiveFilters">
                    No medicine bookings match your selected date range, status,
                    or search criteria.
                </p>
                <p v-else>
                    Medicine bookings submitted by patients or staff will appear
                    here.
                </p>
                <Button
                    v-if="hasActiveFilters"
                    label="Reset All Filters"
                    icon="pi pi-filter-slash"
                    severity="secondary"
                    outlined
                    size="small"
                    class="btn-auto"
                    @click="resetAllFilters"
                />
            </div>

            <!-- Pagination Footer (exact match to All Appointments) -->
            <div
                v-if="props.bookings.data.length"
                class="admin-pagination-container"
            >
                <div class="admin-pagination-meta">
                    <span class="admin-pagination-summary">
                        Showing
                        <strong>{{ props.bookings.from ?? 0 }}</strong
                        >–<strong>{{ props.bookings.to ?? 0 }}</strong> of
                        <strong>{{ props.bookings.total }}</strong> bookings
                    </span>

                    <label class="admin-pagination-perpage">
                        <span>Rows:</span>
                        <Select
                            v-model="perPage"
                            :options="props.perPageOptions"
                            class="admin-pagination-perpage__select"
                            @change="handlePerPageChange"
                        />
                    </label>
                </div>

                <div
                    v-if="
                        props.bookings.links && props.bookings.links.length > 3
                    "
                    class="admin-pagination"
                >
                    <button
                        v-for="link in props.bookings.links"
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

        <!-- Unified Medicine Booking Details Dialog (Matching Appointments.vue -> AppointmentDetailsDialog) -->
        <MedicineBookingDetailsDialog
            v-model:visible="detailDialogVisible"
            :booking="selectedBooking"
            :clinic-today="props.clinicToday"
            @saved="onDialogSaved"
            @balance-settled="onDialogSaved"
        />

        <!-- Delete Confirmation Dialog -->
        <Dialog
            v-model:visible="deleteDialogVisible"
            modal
            dismissable-mask
            header="Delete Medicine Booking"
            :style="{ width: '420px', maxWidth: '95vw' }"
        >
            <p class="delete-confirm-copy">
                Delete Medicine Booking
                <strong>#MB-{{ bookingToDelete?.id }}</strong> for
                <strong>{{ bookingToDelete?.patientName }}</strong
                >?
                <span v-if="bookingToDelete?.stockDeducted">
                    Any deducted inventory stock will be restored automatically.
                </span>
            </p>
            <template #footer>
                <div class="delete-modal-footer">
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
                        label="Delete Booking"
                        icon="pi pi-trash"
                        severity="danger"
                        class="btn-auto"
                        :loading="isDeleting"
                        @click="confirmDelete"
                    />
                </div>
            </template>
        </Dialog>

        <PatientHistorySidebar
            v-model:visible="historySidebarVisible"
            :patient-id="historyPatientId"
            @balance-settled="onDialogSaved"
        />

        <CollectBalanceDialog
            v-model:visible="collectDialogVisible"
            :patient-id="collectPatientId"
            :patient-name="collectPatientName"
            :initial-target="collectInitialTarget"
            @settled="onDialogSaved"
        />

        <EarningsReportDialog
            v-if="isAdmin"
            v-model:visible="reportDialogVisible"
            report-title="Medicine Bookings Earnings Report (Print / PDF)"
            report-subtitle="Choose a From–To date range and optional fulfillment mode to print or save a PDF earnings report."
            :initial-date-from="formatDateIso(dateFromFilter)"
            :initial-date-to="formatDateIso(dateToFilter)"
            :initial-date-preset="datePresetFilter"
            show-fulfillment-filter
            :initial-fulfillment="fulfillmentFilter"
            :active-filter-labels="activeReportFilterLabels"
            @generate="handleGenerateEarningsReport"
        />
    </div>
</template>

<style scoped>
.all-appointments-workspace {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
    width: 100%;
    min-width: 0;
    max-width: 100%;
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

/* KPI Summary Cards (full-width 4-column grid matching Appointments.vue) */
.summary-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 1rem;
    width: 100%;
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
    width: 100%;
    min-width: 0;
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

.summary-card__icon--sky {
    background: var(--mc-badge-lavender-bg, #f1ecfe);
    color: var(--mc-badge-lavender-ink, #7c3aed);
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
}

.summary-card__sub {
    font-size: 0.76rem;
    font-weight: 500;
    color: var(--text-secondary-color);
}

/* Unified Workspace Header & Pill Segments (Exact Match to Appointments.vue) */
.workspace-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.85rem;
    flex-wrap: wrap;
    width: 100%;
    padding: 0.95rem 1.3rem;
    border-bottom: 1px solid var(--mc-line);
    background: var(--mc-subtle);
}

.date-preset-segments,
.status-segments {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    flex-wrap: wrap;
}

.segment-group-label {
    font-size: 0.75rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--text-secondary-color);
    margin-right: 0.2rem;
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    white-space: nowrap;
    flex-shrink: 0;
}

.segment-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.3rem;
    padding: 0.34rem 0.72rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-secondary-color);
    font-size: 0.78rem;
    font-weight: 600;
    line-height: 1.2;
    white-space: nowrap;
    flex-shrink: 0;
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
    grid-template-columns: repeat(2, minmax(11.5rem, 15rem));
    gap: 0.65rem;
}

@media (max-width: 640px) {
    .filter-bar__dropdowns {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.5rem;
        width: 100%;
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
    flex-wrap: wrap;
}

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
    background: color-mix(
        in srgb,
        var(--primary-color) 10%,
        var(--surface-card)
    );
    border: 1px solid color-mix(in srgb, var(--primary-color) 28%, transparent);
    color: var(--primary-color);
    font-size: 0.74rem;
    font-weight: 700;
    white-space: nowrap;
    flex-shrink: 0;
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

/* Table Cells (exact match to Appointments.vue) */
.admin-appointments-table :deep(.p-datatable-tbody > tr) {
    cursor: pointer;
}

.token-cell {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.2rem;
}

.date-cell {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.25rem;
}

.date-cell__text {
    display: inline-flex;
    align-items: center;
    gap: 0.38rem;
    font-weight: 700;
    font-size: 0.84rem;
    color: var(--text-color);
    white-space: nowrap;
}

.date-cell__text i {
    color: var(--text-secondary-color);
    font-size: 0.78rem;
}

.today-pill {
    font-size: 0.66rem;
    font-weight: 800;
    text-transform: uppercase;
    padding: 0.08rem 0.45rem;
    border-radius: 999px;
    background: color-mix(in srgb, #10b981 15%, var(--surface-card));
    color: #059669;
    white-space: nowrap;
    flex-shrink: 0;
}

.appointment-avatar {
    width: 2.35rem !important;
    height: 2.35rem !important;
}

.patient-identity-col {
    display: flex;
    flex-direction: column;
    gap: 0.12rem;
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

.appointment-muted-copy {
    color: var(--text-secondary-color);
    font-size: 0.76rem;
    font-weight: 500;
}

.clinical-cell {
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
    max-width: 14rem;
}

.mode-relief-row {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    flex-wrap: wrap;
}

.mode-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.14rem 0.52rem;
    border-radius: 999px;
    font-size: 0.71rem;
    font-weight: 700;
    line-height: 1.2;
    white-space: nowrap;
    flex-shrink: 0;
}

.mode-pill i {
    font-size: 0.66rem;
}

.mode-pill--pickup {
    background: color-mix(in srgb, #10b981 14%, var(--surface-card));
    color: #047857;
}

.mode-pill--courier {
    background: color-mix(in srgb, #0284c7 14%, var(--surface-card));
    color: #0369a1;
}

.relief-chip {
    display: inline-flex;
    align-items: center;
    padding: 0.14rem 0.5rem;
    border-radius: 999px;
    border: 1px solid transparent;
    font-size: 0.71rem;
    font-weight: 800;
    line-height: 1.2;
    white-space: nowrap;
    flex-shrink: 0;
}

.clinical-cell__chief {
    font-size: 0.78rem;
    font-weight: 700;
    color: var(--text-color);
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    line-height: 1.35;
}

.clinical-cell__complaint {
    font-size: 0.76rem;
    color: var(--text-secondary-color);
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    line-height: 1.35;
}

.visit-fee-cell {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.22rem;
}

.billing-meta-row {
    display: inline-flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.35rem;
}

.appointment-fee {
    font-size: 0.86rem;
    font-weight: 800;
    color: var(--text-color);
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}

.payment-mode-pill {
    font-size: 0.69rem;
    font-weight: 700;
    padding: 0.1rem 0.45rem;
    border-radius: 4px;
    background: var(--surface-100);
    border: 1px solid var(--surface-border);
    color: var(--text-secondary-color);
    white-space: nowrap;
    flex-shrink: 0;
    line-height: 1.2;
}

.status-pharmacy-cell {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.25rem;
}

.pharmacy-sub {
    font-size: 0.7rem;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    white-space: nowrap;
    flex-shrink: 0;
}

.pharmacy-sub--done {
    color: #0284c7;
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
    gap: 0.28rem;
    flex-wrap: nowrap;
}

.row-action-link {
    display: inline-flex;
    align-items: center;
    text-decoration: none;
    line-height: 1;
}

.action-icon-btn {
    width: 2rem !important;
    height: 2rem !important;
    padding: 0 !important;
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    flex-shrink: 0;
}

/* Pagination Footer (exact match to Appointments.vue) */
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
    width: 4.85rem !important;
    min-width: 4.85rem;
}

/* View Mode Toggle & Date Group Subheader (exact match to Appointments.vue) */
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
    font-family: inherit;
    font-size: 0.78rem;
    font-weight: 700;
    white-space: nowrap;
    flex-shrink: 0;
    cursor: pointer;
    transition: all 0.15s ease;
}

.view-mode-btn.is-active {
    background: var(--primary-color);
    color: #ffffff;
    box-shadow: 0 1px 3px
        color-mix(in srgb, var(--primary-color) 28%, transparent);
}

.date-group-subheader {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 0.5rem 0.75rem;
    width: 100%;
    max-width: 100%;
    white-space: normal;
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
    padding: 0.24rem 0.62rem;
    border-radius: 999px;
    font-size: 0.74rem;
    font-weight: 700;
    line-height: 1.2;
    white-space: nowrap;
    flex-shrink: 0;
    background: var(--surface-card);
    border: 1px solid var(--surface-border);
    color: var(--text-color);
}

.date-stat-pill--morning {
    color: var(--p-primary-700);
    border-color: color-mix(in srgb, var(--primary-color) 30%, transparent);
    background: color-mix(
        in srgb,
        var(--primary-color) 10%,
        var(--surface-card)
    );
}

.date-stat-pill--evening {
    color: #1d4ed8;
    border-color: rgba(59, 130, 246, 0.3);
    background: color-mix(in srgb, #3b82f6 10%, var(--surface-card));
}

.date-stat-pill--complete {
    color: #15803d;
    border-color: rgba(34, 197, 94, 0.3);
    background: color-mix(in srgb, #22c55e 10%, var(--surface-card));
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

.delete-confirm-copy {
    margin: 0;
    font-size: 0.88rem;
    line-height: 1.55;
    color: var(--text-color-secondary);
}

.delete-confirm-copy strong {
    color: var(--text-color);
}

.delete-modal-footer {
    display: inline-flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.summary-due-link {
    color: #b45309;
    font-weight: 700;
    text-decoration: underline;
    cursor: pointer;
}

.payment-mode-pill--due {
    background: color-mix(in srgb, #f59e0b 15%, var(--surface-card)) !important;
    border-color: color-mix(in srgb, #f59e0b 38%, transparent) !important;
    color: #b45309 !important;
    font-weight: 700 !important;
}
@media (min-width: 1025px) and (max-width: 1360px) {
    .all-appointments-workspace :deep(.p-datatable-thead > tr > th),
    .all-appointments-workspace :deep(.p-datatable-tbody > tr > td) {
        padding: 0.65rem 0.48rem !important;
    }

    .all-appointments-workspace :deep(.p-datatable-tbody > tr > td:first-child),
    .all-appointments-workspace :deep(.p-datatable-thead > tr > th:first-child) {
        padding-left: 0.9rem !important;
    }

    .all-appointments-workspace :deep(.p-datatable-tbody > tr > td:last-child),
    .all-appointments-workspace :deep(.p-datatable-thead > tr > th:last-child) {
        padding-right: 0.9rem !important;
    }

    .all-appointments-workspace :deep(.p-datatable-thead > tr > th) {
        white-space: normal;
        line-height: 1.25;
    }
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

</style>
