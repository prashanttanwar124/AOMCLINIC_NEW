<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import Button from 'primevue/button';
import DatePicker from 'primevue/datepicker';
import Select from 'primevue/select';
import { computed, ref, watch } from 'vue';
import { report as appointmentsReportRoute } from '@/routes/admin/appointments';
import { report as courierParcelsReportRoute } from '@/routes/admin/courier-parcels';
import { report as medicineBookingsReportRoute } from '@/routes/admin/medicine-bookings';

type ClinicInfo = {
    clinic_name: string | null;
    doctor_name: string | null;
    doctor_qualifications: string | null;
    doctor_title: string | null;
    doctor_registration_no: string | null;
    clinic_registration_no: string | null;
    address: string | null;
    phone: string | null;
    email: string | null;
    logo_url: string | null;
};

type BreakdownRow = {
    key: string;
    label: string;
    recordsCount: number;
    uniquePatients: number;
    completedCount: number;
    totalBilled: number;
    totalEarned: number;
    totalBalanceDue: number;
};

type PaymentBucket = {
    key: string;
    label: string;
    count: number;
    amount: number;
};

type ReportRow = {
    id: number;
    dateIso: string;
    dateLabel: string;
    reference: string;
    groupLabel: string;
    groupKey: string;
    patientId: number | null;
    patientName: string;
    patientPhone: string | null;
    typeLabel: string;
    statusLabel: string;
    statusKey: string;
    paymentMethod: string;
    paymentStatus: string;
    billedAmount: number;
    earnedAmount: number;
    balanceDue: number;
    metaNote: string | null;
};

type ReportPayload = {
    reportType: 'appointments' | 'courier_parcels' | 'medicine_bookings';
    title: string;
    badge: string;
    subtitle: string;
    recordSingular: string;
    recordPlural: string;
    referenceColumnLabel: string;
    detailColumnLabel: string;
    completedLabel: string;
    pendingLabel: string;
    secondaryLabel: string;
    dateRange: {
        dateFrom: string;
        dateTo: string;
        label: string;
    };
    generatedAtLabel: string;
    clinic: ClinicInfo;
    summary: {
        totalRecords: number;
        uniquePatients: number;
        completedCount: number;
        pendingCount: number;
        secondaryCount: number;
        totalBilled: number;
        totalEarned: number;
        totalBalanceDue: number;
        pendingBalanceCount: number;
        waivedCount: number;
    };
    breakdownTitle: string;
    breakdownColumnLabel: string;
    breakdownCompletedLabel: string;
    breakdowns: BreakdownRow[];
    paymentBreakdown: PaymentBucket[];
    rows: ReportRow[];
    activeFilters: Array<{ label: string; value: string }>;
    filters: {
        date_from: string;
        date_to: string;
        session?: string | null;
        fulfillment?: string | null;
        status?: string | null;
        appointment_type?: string | null;
        payment_type?: string | null;
        payment_status?: string | null;
        medicine_status?: string | null;
        search?: string | null;
    };
};

const props = defineProps<{
    report: ReportPayload;
}>();

const logoLoadError = ref(false);

function parseIsoDate(iso?: string | null): Date | null {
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

const filterDateFrom = ref<Date | null>(
    parseIsoDate(props.report.filters.date_from),
);
const filterDateTo = ref<Date | null>(
    parseIsoDate(props.report.filters.date_to),
);
const filterSession = ref<string | null>(props.report.filters.session ?? null);
const filterFulfillment = ref<string | null>(
    props.report.filters.fulfillment ?? null,
);
const isUpdating = ref(false);

watch(
    () => props.report.filters,
    (next) => {
        filterDateFrom.value = parseIsoDate(next.date_from);
        filterDateTo.value = parseIsoDate(next.date_to);
        filterSession.value = next.session ?? null;
        filterFulfillment.value = next.fulfillment ?? null;
    },
);

const sessionOptions = [
    { label: 'All Sessions', value: null },
    { label: 'Morning', value: 'Morning' },
    { label: 'Evening', value: 'Evening' },
];

const fulfillmentOptions = [
    { label: 'All Modes', value: null },
    { label: 'Clinic Pickup', value: 'pickup' },
    { label: 'Courier Delivery', value: 'courier' },
];

const resolvedLogoUrl = computed<string | null>(() => {
    const raw = props.report.clinic.logo_url;

    if (!raw || logoLoadError.value) {
        return null;
    }

    const storageIdx = raw.indexOf('/storage/');

    if (storageIdx !== -1) {
        return raw.slice(storageIdx);
    }

    return raw;
});

const doctorQualificationsLine = computed<string>(() => {
    return [
        props.report.clinic.doctor_qualifications,
        props.report.clinic.doctor_title,
    ]
        .map((item) => item?.trim())
        .filter(Boolean)
        .join(' • ');
});

const registrationLine = computed<string>(() => {
    const parts: string[] = [];

    if (props.report.clinic.doctor_registration_no?.trim()) {
        const raw = props.report.clinic.doctor_registration_no.trim();
        parts.push(/reg/i.test(raw) ? raw : `Reg. No.: ${raw}`);
    }

    if (props.report.clinic.clinic_registration_no?.trim()) {
        const raw = props.report.clinic.clinic_registration_no.trim();
        parts.push(/reg/i.test(raw) ? raw : `Clinic Reg.: ${raw}`);
    }

    return parts.join(' • ');
});

const pageTitle = computed<string>(
    () => `${props.report.title} (${props.report.dateRange.label})`,
);

function formatCurrency(amount: number | null | undefined): string {
    const value = Number(amount ?? 0);
    const hasDecimals = Math.abs(value - Math.round(value)) > 0.005;

    return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency: 'INR',
        minimumFractionDigits: hasDecimals ? 2 : 0,
        maximumFractionDigits: 2,
    }).format(Number.isNaN(value) ? 0 : value);
}

function paymentStatusLabel(status: string): string {
    switch (status) {
        case 'paid':
            return 'Paid';
        case 'partial':
            return 'Partial';
        case 'waived':
            return 'Waived';
        case 'cancelled':
            return 'Cancelled';
        default:
            return 'Unpaid';
    }
}

function resolveReportRouteUrl(
    query: Record<string, string | null | undefined>,
): string {
    if (props.report.reportType === 'appointments') {
        return appointmentsReportRoute({ query }).url;
    }

    if (props.report.reportType === 'courier_parcels') {
        return courierParcelsReportRoute({ query }).url;
    }

    return medicineBookingsReportRoute({ query }).url;
}

function applyReportFilters(): void {
    const query: Record<string, string | null | undefined> = {
        date_from: toIsoDate(filterDateFrom.value),
        date_to: toIsoDate(filterDateTo.value),
        status: props.report.filters.status || undefined,
        appointment_type: props.report.filters.appointment_type || undefined,
        payment_type: props.report.filters.payment_type || undefined,
        payment_status: props.report.filters.payment_status || undefined,
        medicine_status: props.report.filters.medicine_status || undefined,
        search: props.report.filters.search || undefined,
    };

    if (props.report.reportType === 'appointments') {
        query.session = filterSession.value || undefined;
    }

    if (props.report.reportType === 'medicine_bookings') {
        query.fulfillment = filterFulfillment.value || undefined;
    }

    isUpdating.value = true;
    router.get(
        resolveReportRouteUrl(query),
        {},
        {
            preserveScroll: false,
            replace: true,
            onFinish: () => {
                isUpdating.value = false;
            },
        },
    );
}

function handlePrint(): void {
    window.print();
}

function handleClose(): void {
    if (window.opener || window.history.length <= 1) {
        window.close();
    } else {
        window.history.back();
    }
}
</script>

<template>
    <div class="earnings-print-page">
        <Head :title="pageTitle" />

        <!-- Interactive Screen-Only Toolbar -->
        <div class="print-control-bar no-print">
            <div class="print-control-bar__inner">
                <div class="print-control-bar__filters">
                    <span class="print-control-bar__title">
                        <i class="pi pi-chart-bar"></i>
                        <span>{{ props.report.title }}</span>
                    </span>

                    <div class="print-filter-controls">
                        <div class="print-filter-item">
                            <label for="report-from">From</label>
                            <DatePicker
                                v-model="filterDateFrom"
                                input-id="report-from"
                                date-format="dd M yy"
                                size="small"
                                class="print-datepicker"
                            />
                        </div>

                        <div class="print-filter-item">
                            <label for="report-to">To</label>
                            <DatePicker
                                v-model="filterDateTo"
                                input-id="report-to"
                                date-format="dd M yy"
                                size="small"
                                :min-date="filterDateFrom ?? undefined"
                                class="print-datepicker"
                            />
                        </div>

                        <div
                            v-if="props.report.reportType === 'appointments'"
                            class="print-filter-item"
                        >
                            <label for="report-session">Session</label>
                            <Select
                                v-model="filterSession"
                                input-id="report-session"
                                :options="sessionOptions"
                                option-label="label"
                                option-value="value"
                                size="small"
                                class="print-select"
                            />
                        </div>

                        <div
                            v-if="
                                props.report.reportType === 'medicine_bookings'
                            "
                            class="print-filter-item"
                        >
                            <label for="report-fulfillment">Mode</label>
                            <Select
                                v-model="filterFulfillment"
                                input-id="report-fulfillment"
                                :options="fulfillmentOptions"
                                option-label="label"
                                option-value="value"
                                size="small"
                                class="print-select"
                            />
                        </div>

                        <Button
                            label="Update"
                            icon="pi pi-refresh"
                            severity="secondary"
                            outlined
                            size="small"
                            :loading="isUpdating"
                            class="toolbar-btn"
                            @click="applyReportFilters"
                        />
                    </div>
                </div>

                <div class="print-control-bar__actions">
                    <Button
                        label="Print / Save PDF"
                        icon="pi pi-print"
                        severity="primary"
                        size="small"
                        class="toolbar-btn"
                        @click="handlePrint"
                    />
                    <Button
                        label="Close"
                        icon="pi pi-times"
                        severity="secondary"
                        outlined
                        size="small"
                        class="toolbar-btn"
                        @click="handleClose"
                    />
                </div>
            </div>

            <div class="print-control-bar__hint">
                <i class="pi pi-info-circle"></i>
                <span>
                    Tip: Click <strong>Print / Save PDF</strong> and choose
                    <strong>Save as PDF</strong> in your print dialog to export
                    a clean A4 PDF.
                </span>
            </div>
        </div>

        <!-- Printable A4 Report Sheet -->
        <div class="report-outer">
            <article class="report-sheet">
                <!-- Clinic Letterhead & Report Meta -->
                <header class="report-header">
                    <div class="report-header__left">
                        <div class="clinic-brand-lockup">
                            <img
                                v-if="resolvedLogoUrl"
                                :src="resolvedLogoUrl"
                                alt="Clinic Logo"
                                class="clinic-logo-banner"
                                @error="logoLoadError = true"
                            />
                            <div v-else class="clinic-brand-row">
                                <div class="clinic-logo-placeholder">
                                    <i class="pi pi-building"></i>
                                </div>
                                <div>
                                    <h1 class="clinic-title">
                                        {{
                                            props.report.clinic.clinic_name &&
                                            props.report.clinic.clinic_name
                                                .length > 2
                                                ? props.report.clinic
                                                      .clinic_name
                                                : 'AOM CLINIC'
                                        }}
                                    </h1>
                                    <span class="clinic-tagline"
                                        >HEALING CONSCIOUSLY</span
                                    >
                                </div>
                            </div>
                        </div>

                        <div class="doctor-details">
                            <h2 class="doctor-name">
                                {{
                                    props.report.clinic.doctor_name ||
                                    'Dr. Appasaheb S. Waghmare'
                                }}
                            </h2>
                            <div class="doctor-meta">
                                <span v-if="doctorQualificationsLine">
                                    {{ doctorQualificationsLine }}
                                </span>
                                <span v-if="registrationLine">
                                    {{ registrationLine }}
                                </span>
                                <span v-if="props.report.clinic.address">
                                    {{ props.report.clinic.address }}
                                </span>
                                <span v-if="props.report.clinic.phone">
                                    Phone: {{ props.report.clinic.phone }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="report-header__right">
                        <div class="report-badge">
                            {{ props.report.badge }}
                        </div>

                        <div class="report-meta-box">
                            <div class="report-meta-row">
                                <span class="report-meta-label">PERIOD</span>
                                <strong class="report-meta-value">
                                    {{ props.report.dateRange.label }}
                                </strong>
                            </div>
                            <div class="report-meta-row">
                                <span class="report-meta-label">GENERATED</span>
                                <span class="report-meta-value">
                                    {{ props.report.generatedAtLabel }}
                                </span>
                            </div>
                            <div class="report-meta-row">
                                <span class="report-meta-label">RECORDS</span>
                                <span class="report-meta-value">
                                    {{ props.report.summary.totalRecords }}
                                    {{ props.report.recordPlural }} ·
                                    {{ props.report.summary.uniquePatients }}
                                    Patients
                                </span>
                            </div>
                        </div>
                    </div>
                </header>

                <!-- Active Filters Strip -->
                <div
                    v-if="props.report.activeFilters.length > 0"
                    class="active-filters-strip"
                >
                    <span class="active-filters-label">Applied Filters:</span>
                    <span
                        v-for="item in props.report.activeFilters"
                        :key="`${item.label}-${item.value}`"
                        class="active-filter-tag"
                    >
                        <strong>{{ item.label }}:</strong> {{ item.value }}
                    </span>
                </div>

                <!-- Summary KPI Cards -->
                <section class="kpi-grid" aria-label="Earnings summary">
                    <div class="kpi-card kpi-card--earned">
                        <span class="kpi-card__label"
                            >TOTAL EARNED (COLLECTED)</span
                        >
                        <strong class="kpi-card__value">
                            {{
                                formatCurrency(props.report.summary.totalEarned)
                            }}
                        </strong>
                        <span class="kpi-card__sub">
                            Verified collected revenue
                        </span>
                    </div>

                    <div class="kpi-card">
                        <span class="kpi-card__label">TOTAL BILLED</span>
                        <strong class="kpi-card__value">
                            {{
                                formatCurrency(props.report.summary.totalBilled)
                            }}
                        </strong>
                        <span class="kpi-card__sub">
                            <template v-if="props.report.summary.waivedCount">
                                Excludes
                                {{ props.report.summary.waivedCount }} waived
                                (N/A)
                            </template>
                            <template v-else>
                                Across {{ props.report.summary.totalRecords }}
                                {{ props.report.recordPlural.toLowerCase() }}
                            </template>
                        </span>
                    </div>

                    <div
                        class="kpi-card"
                        :class="{
                            'kpi-card--due':
                                props.report.summary.totalBalanceDue > 0,
                        }"
                    >
                        <span class="kpi-card__label">PENDING BALANCE DUE</span>
                        <strong class="kpi-card__value">
                            {{
                                formatCurrency(
                                    props.report.summary.totalBalanceDue,
                                )
                            }}
                        </strong>
                        <span class="kpi-card__sub">
                            {{ props.report.summary.pendingBalanceCount }}
                            pending
                            {{
                                props.report.summary.pendingBalanceCount === 1
                                    ? 'bill'
                                    : 'bills'
                            }}
                        </span>
                    </div>

                    <div class="kpi-card">
                        <span class="kpi-card__label">PATIENTS & STATUS</span>
                        <strong class="kpi-card__value">
                            {{ props.report.summary.uniquePatients }}
                            <small>Patients</small>
                        </strong>
                        <span class="kpi-card__sub">
                            {{ props.report.summary.completedCount }}
                            {{ props.report.completedLabel }} ·
                            {{ props.report.summary.pendingCount }}
                            {{ props.report.pendingLabel }}
                            <template
                                v-if="props.report.summary.secondaryCount > 0"
                            >
                                · {{ props.report.summary.secondaryCount }}
                                {{ props.report.secondaryLabel }}
                            </template>
                        </span>
                    </div>
                </section>

                <!-- Session / Mode Breakdown & Payment Method Breakdown -->
                <section class="breakdown-grid">
                    <div class="breakdown-card">
                        <h3 class="section-heading">
                            {{ props.report.breakdownTitle }}
                        </h3>

                        <table class="mini-table">
                            <thead>
                                <tr>
                                    <th>
                                        {{ props.report.breakdownColumnLabel }}
                                    </th>
                                    <th class="num">Count</th>
                                    <th class="num">Patients</th>
                                    <th class="num">
                                        {{
                                            props.report.breakdownCompletedLabel
                                        }}
                                    </th>
                                    <th class="num">Billed</th>
                                    <th class="num">Earned</th>
                                    <th class="num">Balance</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="item in props.report.breakdowns"
                                    :key="item.key"
                                >
                                    <td class="font-semibold">
                                        {{ item.label }}
                                    </td>
                                    <td class="num">{{ item.recordsCount }}</td>
                                    <td class="num">
                                        {{ item.uniquePatients }}
                                    </td>
                                    <td class="num">
                                        {{ item.completedCount }}
                                    </td>
                                    <td class="num">
                                        {{ formatCurrency(item.totalBilled) }}
                                    </td>
                                    <td class="num text-earned">
                                        {{ formatCurrency(item.totalEarned) }}
                                    </td>
                                    <td
                                        class="num"
                                        :class="{
                                            'text-due':
                                                item.totalBalanceDue > 0,
                                        }"
                                    >
                                        {{
                                            formatCurrency(item.totalBalanceDue)
                                        }}
                                    </td>
                                </tr>
                                <tr class="mini-total-row">
                                    <td>Total</td>
                                    <td class="num">
                                        {{ props.report.summary.totalRecords }}
                                    </td>
                                    <td class="num">
                                        {{
                                            props.report.summary.uniquePatients
                                        }}
                                    </td>
                                    <td class="num">
                                        {{
                                            props.report.summary.completedCount
                                        }}
                                    </td>
                                    <td class="num">
                                        {{
                                            formatCurrency(
                                                props.report.summary
                                                    .totalBilled,
                                            )
                                        }}
                                    </td>
                                    <td class="num text-earned">
                                        {{
                                            formatCurrency(
                                                props.report.summary
                                                    .totalEarned,
                                            )
                                        }}
                                    </td>
                                    <td
                                        class="num"
                                        :class="{
                                            'text-due':
                                                props.report.summary
                                                    .totalBalanceDue > 0,
                                        }"
                                    >
                                        {{
                                            formatCurrency(
                                                props.report.summary
                                                    .totalBalanceDue,
                                            )
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="breakdown-card">
                        <h3 class="section-heading">
                            Payment Mode Collections
                        </h3>

                        <table class="mini-table">
                            <thead>
                                <tr>
                                    <th>Mode</th>
                                    <th class="num">Bills</th>
                                    <th class="num">Collected</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="bucket in props.report
                                        .paymentBreakdown"
                                    :key="bucket.key"
                                >
                                    <td class="font-semibold">
                                        {{ bucket.label }}
                                    </td>
                                    <td class="num">{{ bucket.count }}</td>
                                    <td class="num text-earned">
                                        {{ formatCurrency(bucket.amount) }}
                                    </td>
                                </tr>
                                <tr class="mini-total-row">
                                    <td>Total Collected</td>
                                    <td class="num">—</td>
                                    <td class="num text-earned">
                                        {{
                                            formatCurrency(
                                                props.report.summary
                                                    .totalEarned,
                                            )
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>

                        <div class="payment-meta-note">
                            <span>
                                Pending Balance:
                                <strong>
                                    {{
                                        formatCurrency(
                                            props.report.summary
                                                .totalBalanceDue,
                                        )
                                    }}
                                </strong>
                                ({{ props.report.summary.pendingBalanceCount }})
                            </span>
                            <span v-if="props.report.summary.waivedCount > 0">
                                Waived (N/A):
                                <strong>{{
                                    props.report.summary.waivedCount
                                }}</strong>
                            </span>
                        </div>
                    </div>
                </section>

                <!-- Patient-Wise Detailed Earnings Ledger -->
                <section class="ledger-section">
                    <div class="ledger-header">
                        <h3 class="section-heading">
                            Patient-Wise Earnings Ledger
                        </h3>
                        <span class="ledger-count">
                            {{ props.report.rows.length }}
                            {{
                                props.report.rows.length === 1
                                    ? props.report.recordSingular
                                    : props.report.recordPlural
                            }}
                        </span>
                    </div>

                    <div v-if="props.report.rows.length === 0" class="empty-box">
                        <i class="pi pi-inbox"></i>
                        <p>
                            No
                            {{ props.report.recordPlural.toLowerCase() }} found
                            for <strong>{{ props.report.dateRange.label }}</strong
                            >. Try choosing another date range above.
                        </p>
                    </div>

                    <div v-else class="table-scroll">
                        <table class="ledger-table">
                            <thead>
                                <tr>
                                    <th class="col-sn">#</th>
                                    <th class="col-date">Date</th>
                                    <th>
                                        {{ props.report.referenceColumnLabel }}
                                    </th>
                                    <th>Patient</th>
                                    <th>
                                        {{ props.report.detailColumnLabel }}
                                    </th>
                                    <th>Payment</th>
                                    <th class="num">Billed</th>
                                    <th class="num">Earned</th>
                                    <th class="num">Balance</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(row, idx) in props.report.rows"
                                    :key="row.id"
                                >
                                    <td class="col-sn">{{ idx + 1 }}</td>
                                    <td class="col-date">{{ row.dateLabel }}</td>
                                    <td>
                                        <div class="cell-stack">
                                            <strong class="ref-code">{{
                                                row.reference
                                            }}</strong>
                                            <span
                                                class="group-pill"
                                                :class="`group-pill--${row.groupKey}`"
                                            >
                                                {{ row.groupLabel }}
                                            </span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="cell-stack">
                                            <strong class="patient-name">{{
                                                row.patientName
                                            }}</strong>
                                            <span
                                                v-if="row.patientPhone"
                                                class="patient-phone"
                                            >
                                                {{ row.patientPhone }}
                                            </span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="cell-stack">
                                            <span class="status-line">
                                                <span>{{ row.typeLabel }}</span>
                                                <span
                                                    class="status-pill"
                                                    :class="`status-pill--${row.statusKey}`"
                                                >
                                                    {{ row.statusLabel }}
                                                </span>
                                            </span>
                                            <span
                                                v-if="row.metaNote"
                                                class="cell-sub"
                                            >
                                                {{ row.metaNote }}
                                            </span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="cell-stack">
                                            <span class="payment-method">{{
                                                row.paymentMethod
                                            }}</span>
                                            <span
                                                class="pay-badge"
                                                :class="`pay-badge--${row.paymentStatus}`"
                                            >
                                                {{
                                                    paymentStatusLabel(
                                                        row.paymentStatus,
                                                    )
                                                }}
                                            </span>
                                        </div>
                                    </td>
                                    <td class="num">
                                        {{ formatCurrency(row.billedAmount) }}
                                    </td>
                                    <td class="num text-earned">
                                        {{ formatCurrency(row.earnedAmount) }}
                                    </td>
                                    <td
                                        class="num"
                                        :class="{
                                            'text-due': row.balanceDue > 0,
                                        }"
                                    >
                                        {{
                                            row.balanceDue > 0
                                                ? formatCurrency(row.balanceDue)
                                                : '—'
                                        }}
                                    </td>
                                </tr>

                                <tr class="ledger-total-row">
                                    <td colspan="6">
                                        Grand Total ({{
                                            props.report.summary.totalRecords
                                        }}
                                        {{ props.report.recordPlural }} ·
                                        {{
                                            props.report.summary.uniquePatients
                                        }}
                                        Unique Patients)
                                    </td>
                                    <td class="num">
                                        {{
                                            formatCurrency(
                                                props.report.summary
                                                    .totalBilled,
                                            )
                                        }}
                                    </td>
                                    <td class="num text-earned">
                                        {{
                                            formatCurrency(
                                                props.report.summary
                                                    .totalEarned,
                                            )
                                        }}
                                    </td>
                                    <td
                                        class="num"
                                        :class="{
                                            'text-due':
                                                props.report.summary
                                                    .totalBalanceDue > 0,
                                        }"
                                    >
                                        {{
                                            formatCurrency(
                                                props.report.summary
                                                    .totalBalanceDue,
                                            )
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <!-- Footer / Signatory -->
                <footer class="report-footer">
                    <div class="report-footer__left">
                        <p class="footer-note">
                            Computer-generated clinic earnings report for period
                            <strong>{{ props.report.dateRange.label }}</strong
                            >.
                        </p>
                        <p class="footer-sub">
                            Generated on {{ props.report.generatedAtLabel }}
                        </p>
                    </div>
                    <div class="report-footer__right">
                        <div class="signatory-line"></div>
                        <span class="signatory-label">
                            {{
                                props.report.clinic.doctor_name ||
                                'Authorized Signatory'
                            }}
                        </span>
                    </div>
                </footer>
            </article>
        </div>
    </div>
</template>

<style scoped>
.earnings-print-page {
    min-height: 100vh;
    background: transparent;
    font-family:
        'Plus Jakarta Sans',
        system-ui,
        -apple-system,
        BlinkMacSystemFont,
        'Segoe UI',
        sans-serif;
    color: #11181c;
}

/* Sticky Screen-Only Control Bar */
.print-control-bar {
    background-color: #ffffff;
    background-image: none;
    backdrop-filter: none;
    -webkit-backdrop-filter: none;
    border-bottom: 1px solid rgba(15, 23, 26, 0.1);
    position: sticky;
    top: 0;
    z-index: 30;
    box-shadow: var(--mc-glass-shadow);
}

.print-control-bar__inner {
    max-width: 1120px;
    margin: 0 auto;
    padding: 0.75rem 1.25rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
}

.print-control-bar__filters {
    display: flex;
    align-items: center;
    gap: 0.9rem;
    flex-wrap: wrap;
}

.print-control-bar__title {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    font-weight: 700;
    font-size: 0.95rem;
    color: #0f172a;
}

.print-control-bar__title i {
    color: #0b6e5c;
}

.print-filter-controls {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    flex-wrap: wrap;
}

.print-filter-item {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
}

.print-filter-item label {
    font-size: 0.78rem;
    font-weight: 600;
    color: #64748b;
}

.print-datepicker {
    width: 8.6rem;
}

.print-select {
    min-width: 8.8rem;
}

.print-control-bar__actions {
    display: flex;
    align-items: center;
    gap: 0.55rem;
}

.toolbar-btn {
    white-space: nowrap !important;
    width: auto !important;
}

.print-control-bar__hint {
    max-width: 1120px;
    margin: 0 auto;
    padding: 0.4rem 1.25rem 0.6rem;
    display: flex;
    align-items: center;
    gap: 0.45rem;
    font-size: 0.78rem;
    color: #475569;
    border-top: 1px solid #f1f5f9;
}

.print-control-bar__hint i {
    color: #0b6e5c;
}

/* Report Sheet */
.report-outer {
    max-width: 1080px;
    margin: 1.75rem auto 2.5rem;
    padding: 0 1rem;
}

.report-sheet {
    background: #ffffff;
    border: 1px solid rgba(15, 23, 26, 0.08);
    border-radius: 20px;
    padding: 2.2rem 2.4rem;
    box-shadow:
        0 2px 12px -4px rgba(15, 23, 26, 0.04),
        0 16px 40px -20px rgba(15, 23, 26, 0.12);
    display: flex;
    flex-direction: column;
    gap: 1.35rem;
}

/* Header */
.report-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 1.5rem;
    padding-bottom: 1.15rem;
    border-bottom: 2px solid #0b6e5c;
}

.report-header__left {
    display: flex;
    flex-direction: column;
    gap: 0.7rem;
    max-width: 60%;
}

.clinic-brand-lockup {
    display: flex;
    align-items: center;
}

.clinic-logo-banner {
    max-height: 52px;
    max-width: 240px;
    width: auto;
    height: auto;
    object-fit: contain;
}

.clinic-brand-row {
    display: flex;
    align-items: center;
    gap: 0.7rem;
}

.clinic-logo-placeholder {
    width: 42px;
    height: 42px;
    border-radius: 8px;
    background: #f0fdfa;
    border: 1px solid #99f6e4;
    color: #0b6e5c;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.2rem;
}

.clinic-title {
    margin: 0;
    font-size: 1.35rem;
    font-weight: 800;
    color: #0f172a;
    letter-spacing: 0.02em;
}

.clinic-tagline {
    font-size: 0.7rem;
    font-weight: 700;
    letter-spacing: 0.14em;
    color: #0b6e5c;
}

.doctor-details {
    display: flex;
    flex-direction: column;
    gap: 0.18rem;
}

.doctor-name {
    margin: 0;
    font-size: 1rem;
    font-weight: 700;
    color: #1e293b;
}

.doctor-meta {
    display: flex;
    flex-direction: column;
    gap: 0.12rem;
    font-size: 0.8rem;
    color: #475569;
    line-height: 1.4;
}

.report-header__right {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 0.65rem;
    min-width: 230px;
}

.report-badge {
    display: inline-block;
    padding: 0.35rem 0.75rem;
    border-radius: 6px;
    background: #f0fdfa;
    border: 1px solid #99f6e4;
    color: #0b6e5c;
    font-size: 0.72rem;
    font-weight: 800;
    letter-spacing: 0.07em;
    text-align: right;
}

.report-meta-box {
    width: 100%;
    border: 1px solid #e2e8f0;
    border-radius: 6px;
    background: #f8fafc;
    padding: 0.55rem 0.8rem;
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
}

.report-meta-row {
    display: flex;
    justify-content: space-between;
    align-items: baseline;
    gap: 0.75rem;
    font-size: 0.78rem;
}

.report-meta-label {
    font-size: 0.68rem;
    font-weight: 700;
    color: #64748b;
    letter-spacing: 0.05em;
}

.report-meta-value {
    color: #0f172a;
    text-align: right;
}

/* Active Filters */
.active-filters-strip {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.45rem;
    padding: 0.55rem 0.8rem;
    border-radius: 6px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    font-size: 0.78rem;
}

.active-filters-label {
    font-weight: 700;
    color: #475569;
}

.active-filter-tag {
    padding: 0.16rem 0.55rem;
    border-radius: 9999px;
    background: #ffffff;
    border: 1px solid #cbd5e1;
    color: #1e293b;
}

/* KPI Grid */
.kpi-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 0.85rem;
}

.kpi-card {
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 0.9rem 1rem;
    background: #f8fafc;
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}

.kpi-card--earned {
    background: #f0fdfa;
    border-color: #99f6e4;
}

.kpi-card--due {
    background: #fffbeb;
    border-color: #fde68a;
}

.kpi-card__label {
    font-size: 0.68rem;
    font-weight: 800;
    letter-spacing: 0.05em;
    color: #64748b;
}

.kpi-card--earned .kpi-card__label {
    color: #0b6e5c;
}

.kpi-card--due .kpi-card__label {
    color: #b45309;
}

.kpi-card__value {
    font-size: 1.45rem;
    font-weight: 800;
    color: #0f172a;
    font-variant-numeric: tabular-nums;
    line-height: 1.2;
}

.kpi-card__value small {
    font-size: 0.8rem;
    font-weight: 600;
    color: #475569;
}

.kpi-card--earned .kpi-card__value {
    color: #0b6e5c;
}

.kpi-card--due .kpi-card__value {
    color: #b45309;
}

.kpi-card__sub {
    font-size: 0.74rem;
    color: #64748b;
}

/* Breakdown Grid */
.breakdown-grid {
    display: grid;
    grid-template-columns: 1.55fr 1fr;
    gap: 1rem;
}

.breakdown-card {
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 0.9rem 1rem;
    background: #ffffff;
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
}

.section-heading {
    margin: 0;
    font-size: 0.84rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: #0f172a;
}

.mini-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.8rem;
}

.mini-table th {
    text-align: left;
    padding: 0.42rem 0.45rem;
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #64748b;
    border-bottom: 1px solid #e2e8f0;
    background: #f8fafc;
}

.mini-table td {
    padding: 0.45rem 0.45rem;
    border-bottom: 1px solid #f1f5f9;
    color: #1e293b;
}

.mini-total-row td {
    font-weight: 800;
    background: #f8fafc;
    border-top: 1.5px solid #cbd5e1;
    border-bottom: none;
}

.payment-meta-note {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 0.5rem;
    padding-top: 0.4rem;
    border-top: 1px dashed #e2e8f0;
    font-size: 0.76rem;
    color: #475569;
}

/* Ledger Section */
.ledger-section {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
}

.ledger-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}

.ledger-count {
    font-size: 0.78rem;
    font-weight: 700;
    color: #0b6e5c;
    background: #f0fdfa;
    border: 1px solid #ccfbf1;
    border-radius: 9999px;
    padding: 0.18rem 0.65rem;
}

.empty-box {
    border: 1px dashed #cbd5e1;
    border-radius: 8px;
    padding: 2rem 1rem;
    text-align: center;
    color: #64748b;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.5rem;
}

.empty-box i {
    font-size: 1.6rem;
    color: #94a3b8;
}

.empty-box p {
    margin: 0;
    font-size: 0.88rem;
}

.table-scroll {
    width: 100%;
    overflow-x: auto;
}

.ledger-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.8rem;
}

.ledger-table thead th {
    text-align: left;
    padding: 0.55rem 0.5rem;
    background: #0f172a;
    color: #ffffff;
    font-size: 0.69rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    white-space: nowrap;
}

.ledger-table tbody td {
    padding: 0.52rem 0.5rem;
    border-bottom: 1px solid #e2e8f0;
    vertical-align: top;
    color: #1e293b;
}

.ledger-table tbody tr:nth-child(even):not(.ledger-total-row) {
    background: #f8fafc;
}

.ledger-total-row td {
    padding: 0.68rem 0.5rem;
    font-weight: 800;
    font-size: 0.84rem;
    background: #f0fdfa !important;
    border-top: 2px solid #0b6e5c;
    border-bottom: 2px solid #0b6e5c;
    color: #0f172a;
}

.col-sn {
    width: 2rem;
    color: #64748b;
    font-variant-numeric: tabular-nums;
}

.col-date {
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
}

.num {
    text-align: right !important;
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
}

.font-semibold {
    font-weight: 600;
}

.text-earned {
    color: #0b6e5c !important;
    font-weight: 700;
}

.text-due {
    color: #b45309 !important;
    font-weight: 700;
}

.cell-stack {
    display: flex;
    flex-direction: column;
    gap: 0.16rem;
}

.ref-code {
    font-size: 0.8rem;
    color: #0f172a;
    font-variant-numeric: tabular-nums;
}

.patient-name {
    font-size: 0.82rem;
    color: #0f172a;
}

.patient-phone,
.cell-sub {
    font-size: 0.72rem;
    color: #64748b;
}

.status-line {
    display: inline-flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.35rem;
}

.group-pill,
.status-pill,
.pay-badge {
    display: inline-block;
    width: fit-content;
    padding: 0.1rem 0.42rem;
    border-radius: 4px;
    font-size: 0.67rem;
    font-weight: 700;
    line-height: 1.3;
}

.group-pill--morning {
    background: #fef3c7;
    color: #92400e;
}

.group-pill--evening {
    background: #e0e7ff;
    color: #3730a3;
}

.group-pill--pickup {
    background: #ccfbf1;
    color: #08594a;
}

.group-pill--courier {
    background: #dbeafe;
    color: #1e40af;
}

.group-pill--delivered {
    background: #dcfce7;
    color: #166534;
}

.group-pill--dispatched,
.group-pill--in_transit,
.group-pill--packed,
.group-pill--order_received {
    background: #fef3c7;
    color: #92400e;
}

.group-pill--returned {
    background: #fee2e2;
    color: #991b1b;
}

.status-pill--complete {
    background: #dcfce7;
    color: #166534;
}

.status-pill--pending {
    background: #fef3c7;
    color: #92400e;
}

.status-pill--on_hold {
    background: #fee2e2;
    color: #991b1b;
}

.payment-method {
    font-size: 0.76rem;
    font-weight: 600;
    color: #1e293b;
}

.pay-badge--paid {
    background: #dcfce7;
    color: #166534;
}

.pay-badge--partial {
    background: #fef3c7;
    color: #92400e;
}

.pay-badge--unpaid {
    background: #fee2e2;
    color: #991b1b;
}

.pay-badge--waived,
.pay-badge--cancelled {
    background: #f1f5f9;
    color: #475569;
}

/* Footer */
.report-footer {
    margin-top: 0.5rem;
    padding-top: 1rem;
    border-top: 1px solid #e2e8f0;
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 1.5rem;
}

.footer-note {
    margin: 0;
    font-size: 0.78rem;
    color: #475569;
}

.footer-sub {
    margin: 0.2rem 0 0;
    font-size: 0.72rem;
    color: #94a3b8;
}

.report-footer__right {
    display: flex;
    flex-direction: column;
    align-items: center;
    min-width: 180px;
}

.signatory-line {
    width: 100%;
    height: 1px;
    background: #94a3b8;
    margin-bottom: 0.35rem;
}

.signatory-label {
    font-size: 0.75rem;
    font-weight: 600;
    color: #475569;
}

/* Responsive Screen Layout */
@media (max-width: 900px) {
    .report-sheet {
        padding: 1.25rem;
    }

    .report-header {
        flex-direction: column;
    }

    .report-header__left,
.report-header__right {
        max-width: 100%;
        width: 100%;
        align-items: flex-start;
    }

    .kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .breakdown-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 540px) {
    .kpi-grid {
        grid-template-columns: 1fr;
    }

    .report-footer {
        flex-direction: column;
        align-items: flex-start;
    }
}

/* Print / Save-as-PDF A4 Styling */
@page {
    size: A4 portrait;
    margin: 10mm;
}

@media print {
    .no-print {
        display: none !important;
    }

    .earnings-print-page,
.report-outer {
        background: #ffffff !important;
        margin: 0 !important;
        padding: 0 !important;
        max-width: 100% !important;
        min-height: auto !important;
    }

    .report-sheet {
        background: #ffffff !important;
        background-image: none !important;
        backdrop-filter: none !important;
        -webkit-backdrop-filter: none !important;
        border: none !important;
        border-radius: 0 !important;
        box-shadow: none !important;
        padding: 0 !important;
        gap: 0.9rem !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    .report-header {
        flex-direction: row !important;
        padding-bottom: 0.75rem !important;
    }

    .report-header__left {
        max-width: 58% !important;
    }

    .report-header__right {
        width: auto !important;
        align-items: flex-end !important;
    }

    .clinic-logo-banner {
        max-height: 44px !important;
    }

    .kpi-grid {
        grid-template-columns: repeat(4, minmax(0, 1fr)) !important;
        gap: 0.55rem !important;
        break-inside: avoid;
        page-break-inside: avoid;
    }

    .kpi-card {
        padding: 0.6rem 0.7rem !important;
    }

    .kpi-card__value {
        font-size: 1.15rem !important;
    }

    .breakdown-grid {
        grid-template-columns: 1.55fr 1fr !important;
        gap: 0.65rem !important;
        break-inside: avoid;
        page-break-inside: avoid;
    }

    .breakdown-card {
        padding: 0.65rem 0.75rem !important;
    }

    .mini-table {
        font-size: 0.72rem !important;
    }

    .table-scroll {
        overflow: visible !important;
    }

    .ledger-table {
        font-size: 0.71rem !important;
    }

    .ledger-table thead {
        display: table-header-group;
    }

    .ledger-table thead th {
        padding: 0.42rem 0.35rem !important;
        font-size: 0.63rem !important;
    }

    .ledger-table tbody td {
        padding: 0.38rem 0.35rem !important;
    }

    .ledger-table tr {
        break-inside: avoid;
        page-break-inside: avoid;
    }

    .report-footer {
        flex-direction: row !important;
        break-inside: avoid;
        page-break-inside: avoid;
    }
}
</style>
