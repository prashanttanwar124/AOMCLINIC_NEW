<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import Avatar from 'primevue/avatar';
import Button from 'primevue/button';
import Column from 'primevue/column';
import DataTable from 'primevue/datatable';
import DatePicker from 'primevue/datepicker';
import Dialog from 'primevue/dialog';
import Message from 'primevue/message';
import Skeleton from 'primevue/skeleton';
import Tag from 'primevue/tag';
import { useConfirm } from 'primevue/useconfirm';
import { computed, ref, watch } from 'vue';
import AdminSearchInput from '@/components/AdminSearchInput.vue';
import InputError from '@/components/InputError.vue';
import PatientHistorySidebar from '@/components/PatientHistorySidebar.vue';
import { useAdminHeaderTeleport } from '@/composables/useAdminHeaderTeleport';
import { dashboard } from '@/routes';
import { followUpReminders } from '@/routes/admin';
import {
    send as sendFollowUpReminders,
    toggleBlock as toggleReminderBlock,
} from '@/routes/admin/follow-up-reminders';

type SmsBalance = {
    configured: boolean;
    available: boolean;
    balance: string | null;
    expiry_date: string | null;
    sender_id: string;
    error: string | null;
    checked_at: string;
};

type FollowUpAppointmentRow = {
    row_key: string;
    id: number;
    source: 'appointment' | 'medicine_booking';
    source_label: string;
    patient_id: number;
    patient_name: string;
    phone: string | null;
    sms_mobile: string | null;
    appointment_date: string | null;
    follow_up_day: string | null;
    follow_up_day_formatted: string | null;
    follow_up_message_sent: boolean;
    follow_up_reminder_blocked: boolean;
    sms_preview: string | null;
};

type StatusSegment = 'all' | 'pending' | 'sent' | 'blocked' | 'missing_phone';

type Props = {
    filters: {
        from_date: string;
        to_date: string;
    };
    appointments: FollowUpAppointmentRow[];
    summary: {
        total: number;
        pending: number;
        pending_recipients: number;
        sent: number;
        blocked: number;
        missing_phone: number;
    };
    smsGatewayConfigured: boolean;
    scheduleTime: string;
    smsBalance?: SmsBalance;
};

const props = defineProps<Props>();

defineOptions({
    inheritAttrs: false,
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard().url },
            { title: 'Follow-up Reminders', href: followUpReminders().url },
        ],
    },
});

const confirm = useConfirm();
const mounted = useAdminHeaderTeleport();
const loadingRange = ref(false);
const refreshingBalance = ref(false);
const searchQuery = ref('');
const statusSegment = ref<StatusSegment>('all');
const showTemplatePreview = ref(false);
const showHistorySidebar = ref(false);
const historyPatientId = ref<number | null>(null);
const previewRow = ref<FollowUpAppointmentRow | null>(null);
const copiedRowKey = ref<string | null>(null);
const togglingRowKey = ref<string | null>(null);

function parseDate(value: string | null): Date | null {
    if (!value) {
        return null;
    }

    const parts = value.split('-').map((part) => Number.parseInt(part, 10));

    if (parts.length !== 3 || parts.some((part) => Number.isNaN(part))) {
        return null;
    }

    return new Date(parts[0], parts[1] - 1, parts[2]);
}

function toDateString(date: Date | null): string {
    if (!date) {
        return '';
    }

    const year = date.getFullYear();
    const month = `${date.getMonth() + 1}`.padStart(2, '0');
    const day = `${date.getDate()}`.padStart(2, '0');

    return `${year}-${month}-${day}`;
}

function offsetDateString(offsetDays: number): string {
    const date = new Date();
    date.setHours(0, 0, 0, 0);
    date.setDate(date.getDate() + offsetDays);

    return toDateString(date);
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

function getRelativeDayInfo(dateStr: string | null): {
    label: string;
    tone: 'today' | 'tomorrow' | 'upcoming' | 'past';
} | null {
    const parsed = parseDate(dateStr);

    if (!parsed) {
        return null;
    }

    const todayDate = new Date();
    todayDate.setHours(0, 0, 0, 0);

    const diffDays = Math.round(
        (parsed.getTime() - todayDate.getTime()) / (1000 * 60 * 60 * 24),
    );

    if (diffDays === 0) {
        return { label: 'Today', tone: 'today' };
    }

    if (diffDays === 1) {
        return { label: 'Tomorrow', tone: 'tomorrow' };
    }

    if (diffDays === -1) {
        return { label: 'Yesterday', tone: 'past' };
    }

    if (diffDays > 1) {
        return { label: `In ${diffDays} days`, tone: 'upcoming' };
    }

    return { label: `${Math.abs(diffDays)} days ago`, tone: 'past' };
}

const form = useForm({
    from_date: props.filters.from_date,
    to_date: props.filters.to_date,
});

const dateFromFilter = ref<Date | null>(parseDate(props.filters.from_date));
const dateToFilter = ref<Date | null>(parseDate(props.filters.to_date));

watch(
    () => [props.filters.from_date, props.filters.to_date],
    ([fromDate, toDate]) => {
        form.from_date = fromDate;
        form.to_date = toDate;
        dateFromFilter.value = parseDate(fromDate);
        dateToFilter.value = parseDate(toDate);
    },
);

function onCustomDateChange(): void {
    if (!dateFromFilter.value && !dateToFilter.value) {
        const tomorrow = offsetDateString(1);
        form.from_date = tomorrow;
        form.to_date = tomorrow;
        applyRange(tomorrow, tomorrow);

        return;
    }

    const fromDate = toDateString(dateFromFilter.value ?? dateToFilter.value);
    let toDate = toDateString(dateToFilter.value ?? dateFromFilter.value);

    if (toDate < fromDate) {
        toDate = fromDate;
        dateToFilter.value = parseDate(toDate);
    }

    form.from_date = fromDate;
    form.to_date = toDate;
    applyRange(fromDate, toDate);
}

const datePresets = computed(() => [
    {
        id: 'today',
        label: 'Today',
        from: offsetDateString(0),
        to: offsetDateString(0),
    },
    {
        id: 'tomorrow',
        label: 'Tomorrow',
        from: offsetDateString(1),
        to: offsetDateString(1),
    },
    {
        id: 'next_3',
        label: 'Next 3 Days',
        from: offsetDateString(1),
        to: offsetDateString(3),
    },
    {
        id: 'next_7',
        label: 'Next 7 Days',
        from: offsetDateString(1),
        to: offsetDateString(7),
    },
    {
        id: 'next_30',
        label: 'Next 30 Days',
        from: offsetDateString(1),
        to: offsetDateString(30),
    },
]);

const activePresetId = computed(() => {
    const matched = datePresets.value.find(
        (preset) =>
            preset.from === props.filters.from_date &&
            preset.to === props.filters.to_date,
    );

    return matched?.id ?? null;
});

const numericBalance = computed<number | null>(() => {
    if (!props.smsBalance?.available || props.smsBalance.balance === null) {
        return null;
    }

    const parsed = Number.parseFloat(
        props.smsBalance.balance.replace(/,/g, ''),
    );

    return Number.isNaN(parsed) ? null : parsed;
});

const isBalanceLow = computed(
    () =>
        numericBalance.value !== null &&
        props.summary.pending_recipients > 0 &&
        numericBalance.value < props.summary.pending_recipients,
);

const formattedBalance = computed(() => {
    if (numericBalance.value === null) {
        return props.smsBalance?.balance ?? '—';
    }

    return new Intl.NumberFormat('en-IN').format(numericBalance.value);
});

const estimatedRemainingBalance = computed<string | null>(() => {
    if (numericBalance.value === null) {
        return null;
    }

    const remaining = Math.max(
        0,
        numericBalance.value - props.summary.pending_recipients,
    );

    return new Intl.NumberFormat('en-IN').format(remaining);
});

const filteredAppointments = computed(() => {
    const query = searchQuery.value.trim().toLowerCase();

    return props.appointments.filter((row) => {
        if (
            statusSegment.value === 'pending' &&
            (row.follow_up_message_sent ||
                row.follow_up_reminder_blocked ||
                !row.sms_mobile)
        ) {
            return false;
        }

        if (statusSegment.value === 'sent' && !row.follow_up_message_sent) {
            return false;
        }

        if (
            statusSegment.value === 'blocked' &&
            (row.follow_up_message_sent || !row.follow_up_reminder_blocked)
        ) {
            return false;
        }

        if (
            statusSegment.value === 'missing_phone' &&
            (row.follow_up_message_sent ||
                row.follow_up_reminder_blocked ||
                row.sms_mobile !== null)
        ) {
            return false;
        }

        if (!query) {
            return true;
        }

        const haystacks = [
            row.patient_name,
            row.source_label,
            row.phone ?? '',
            row.sms_mobile ?? '',
            `#${row.patient_id}`,
            row.follow_up_day_formatted ?? '',
        ];

        return haystacks.some((item) => item.toLowerCase().includes(query));
    });
});

const hasActiveClientFilters = computed(
    () => statusSegment.value !== 'all' || searchQuery.value.trim() !== '',
);

const statusSegmentLabel = computed(() => {
    switch (statusSegment.value) {
        case 'pending':
            return 'Pending';
        case 'sent':
            return 'Sent';
        case 'blocked':
            return 'Blocked';
        case 'missing_phone':
            return 'Missing Phone';
        default:
            return 'All';
    }
});

const sampleSmsText = computed(() => {
    const sampleRow =
        props.appointments.find(
            (row) =>
                !row.follow_up_message_sent &&
                !row.follow_up_reminder_blocked &&
                row.sms_preview,
        ) ?? props.appointments[0];

    if (sampleRow?.sms_preview) {
        return sampleRow.sms_preview;
    }

    return 'Dear Patient follow-up for Aom Clinic is schedule on 2nd December 2026. Kindly take appointment on aomclinic.in - Regards Dr. Appasaheb Waghmare.';
});

const canSendReminders = computed(
    () =>
        props.smsGatewayConfigured &&
        props.summary.pending_recipients > 0 &&
        !form.processing,
);

function applyRange(fromDate = form.from_date, toDate = form.to_date): void {
    if (!fromDate || !toDate) {
        return;
    }

    loadingRange.value = true;
    router.get(
        followUpReminders.url({
            query: {
                from_date: fromDate,
                to_date: toDate,
            },
        }),
        {},
        {
            preserveState: true,
            preserveScroll: true,
            only: ['filters', 'appointments', 'summary'],
            onFinish: () => {
                loadingRange.value = false;
            },
        },
    );
}

function selectPreset(fromDate: string, toDate: string): void {
    form.from_date = fromDate;
    form.to_date = toDate;
    dateFromFilter.value = parseDate(fromDate);
    dateToFilter.value = parseDate(toDate);
    applyRange(fromDate, toDate);
}

function toggleSegment(segment: StatusSegment): void {
    statusSegment.value = statusSegment.value === segment ? 'all' : segment;
}

function clearClientFilters(): void {
    statusSegment.value = 'all';
    searchQuery.value = '';
}

function refreshBalance(): void {
    refreshingBalance.value = true;
    router.reload({
        only: ['smsBalance'],
        onFinish: () => {
            refreshingBalance.value = false;
        },
    });
}

function openPatientHistory(patientId: number): void {
    historyPatientId.value = patientId;
    showHistorySidebar.value = true;
}

function openSmsPreview(row: FollowUpAppointmentRow): void {
    previewRow.value = row;
}

function toggleRowBlock(row: FollowUpAppointmentRow): void {
    if (row.follow_up_message_sent || togglingRowKey.value !== null) {
        return;
    }

    togglingRowKey.value = row.row_key;
    router.patch(
        toggleReminderBlock({
            source: row.source,
            recordId: row.id,
        }).url,
        {
            blocked: !row.follow_up_reminder_blocked,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                togglingRowKey.value = null;
            },
        },
    );
}

async function copyPhone(row: FollowUpAppointmentRow): Promise<void> {
    if (
        !row.phone ||
        typeof navigator === 'undefined' ||
        !navigator.clipboard
    ) {
        return;
    }

    try {
        await navigator.clipboard.writeText(row.phone);
        copiedRowKey.value = row.row_key;
        window.setTimeout(() => {
            if (copiedRowKey.value === row.row_key) {
                copiedRowKey.value = null;
            }
        }, 1600);
    } catch {
        // Clipboard access may be unavailable in non-secure contexts
    }
}

function confirmAndSend(): void {
    const rangeLabel =
        form.from_date === form.to_date
            ? form.from_date
            : `${form.from_date} to ${form.to_date}`;

    const creditWarning = isBalanceLow.value
        ? ` Warning: Current SMS balance (${formattedBalance.value}) is lower than ${props.summary.pending_recipients} recipients.`
        : '';

    confirm.require({
        header: 'Send Follow-up SMS Reminders',
        message: `Send SMS reminders to ${props.summary.pending_recipients} pending patient(s) scheduled for ${rangeLabel}?${creditWarning}`,
        icon: 'pi pi-send',
        rejectProps: {
            label: 'Cancel',
            severity: 'secondary',
            outlined: true,
        },
        acceptProps: {
            label: `Send ${props.summary.pending_recipients} SMS`,
            severity: 'primary',
            icon: 'pi pi-send',
        },
        accept: () => {
            form.post(sendFollowUpReminders().url, {
                preserveScroll: true,
            });
        },
    });
}
</script>

<template>
    <div class="page-grid reminders-workspace">
        <Head title="Follow-up Reminders" />

        <!-- Teleported Layout Header Actions -->
        <Teleport v-if="mounted" to="#admin-header-actions">
            <div class="header-action-group">
                <Button
                    label="Refresh Balance"
                    icon="pi pi-refresh"
                    severity="secondary"
                    outlined
                    size="small"
                    class="btn-auto"
                    :loading="refreshingBalance"
                    @click="refreshBalance"
                />
                <Button
                    :label="
                        summary.pending_recipients > 0
                            ? `Send Reminders (${summary.pending_recipients})`
                            : 'Send Reminders'
                    "
                    icon="pi pi-send"
                    severity="primary"
                    size="small"
                    class="btn-auto"
                    :loading="form.processing"
                    :disabled="!canSendReminders"
                    @click="confirmAndSend"
                />
            </div>
        </Teleport>

        <!-- Interactive KPI Summary Strip -->
        <section class="summary-grid" aria-label="Follow-up reminders summary">
            <div class="summary-card summary-card--static">
                <div class="summary-card__icon summary-card__icon--blue">
                    <i class="pi pi-wallet"></i>
                </div>
                <div class="summary-card__content">
                    <div class="summary-card__top-row">
                        <span class="summary-card__label">SMS Credits</span>
                        <button
                            type="button"
                            class="inline-refresh-btn"
                            title="Refresh SMS balance"
                            :disabled="refreshingBalance"
                            @click="refreshBalance"
                        >
                            <i
                                class="pi pi-refresh"
                                :class="{ 'pi-spin': refreshingBalance }"
                            ></i>
                        </button>
                    </div>

                    <div v-if="!smsBalance" class="mt-1">
                        <Skeleton width="5.5rem" height="1.55rem" />
                        <Skeleton
                            width="8.5rem"
                            height="0.75rem"
                            class="mt-2"
                        />
                    </div>
                    <template v-else>
                        <strong class="summary-card__value">
                            {{ smsBalance.available ? formattedBalance : '—' }}
                        </strong>
                        <span
                            v-if="smsBalance.available"
                            class="summary-card__sub"
                        >
                            Sender: {{ smsBalance.sender_id }}
                            <template v-if="smsBalance.expiry_date">
                                · Exp {{ smsBalance.expiry_date }}
                            </template>
                        </span>
                        <span
                            v-else
                            class="summary-card__sub summary-card__sub--danger"
                        >
                            {{ smsBalance.error ?? 'Unavailable' }}
                        </span>
                    </template>
                </div>
            </div>

            <button
                type="button"
                class="summary-card"
                :class="{ 'is-active': statusSegment === 'pending' }"
                @click="toggleSegment('pending')"
            >
                <div class="summary-card__icon summary-card__icon--amber">
                    <i class="pi pi-bell"></i>
                </div>
                <div class="summary-card__content">
                    <span class="summary-card__label">Pending SMS</span>
                    <strong class="summary-card__value">{{
                        summary.pending_recipients
                    }}</strong>
                    <span class="summary-card__sub">
                        {{ summary.pending }} appointment(s) · Click to filter
                    </span>
                </div>
            </button>

            <button
                type="button"
                class="summary-card"
                :class="{ 'is-active': statusSegment === 'sent' }"
                @click="toggleSegment('sent')"
            >
                <div class="summary-card__icon summary-card__icon--green">
                    <i class="pi pi-check-circle"></i>
                </div>
                <div class="summary-card__content">
                    <span class="summary-card__label">Sent Reminders</span>
                    <strong class="summary-card__value">{{
                        summary.sent
                    }}</strong>
                    <span class="summary-card__sub">
                        Delivered in range · Click to filter
                    </span>
                </div>
            </button>

            <button
                v-if="summary.missing_phone > 0"
                type="button"
                class="summary-card"
                :class="{ 'is-active': statusSegment === 'missing_phone' }"
                @click="toggleSegment('missing_phone')"
            >
                <div class="summary-card__icon summary-card__icon--rose">
                    <i class="pi pi-exclamation-triangle"></i>
                </div>
                <div class="summary-card__content">
                    <span class="summary-card__label">Missing Phone</span>
                    <strong class="summary-card__value">{{
                        summary.missing_phone
                    }}</strong>
                    <span class="summary-card__sub">
                        Needs phone number · Click to filter
                    </span>
                </div>
            </button>

            <div v-else class="summary-card summary-card--static">
                <div class="summary-card__icon summary-card__icon--violet">
                    <i class="pi pi-clock"></i>
                </div>
                <div class="summary-card__content">
                    <span class="summary-card__label">Auto Daily Cron</span>
                    <strong class="summary-card__value">{{
                        scheduleTime
                    }}</strong>
                    <span class="summary-card__sub">
                        Auto-sends next-day follow-up SMS
                    </span>
                </div>
            </div>
        </section>

        <!-- Contextual Alerts -->
        <Message v-if="!smsGatewayConfigured" severity="warn" :closable="false">
            SMS Gateway credentials are not configured in <code>.env</code>. Set
            <code>SMS_GATEWAY_USER_ID</code> and
            <code>SMS_GATEWAY_PASSWORD</code> to enable sending follow-up
            reminders.
        </Message>

        <Message v-else-if="isBalanceLow" severity="warn" :closable="false">
            Current SMS balance (<strong>{{ formattedBalance }}</strong
            >) is lower than the
            <strong>{{ summary.pending_recipients }}</strong>
            pending recipient(s) in this range. Recharge credits before sending
            all reminders.
        </Message>

        <!-- Unified Table Workspace Card (matches Appointments.vue) -->
        <section class="page-card admin-table-card workspace-card">
            <!-- Row 1: Date Range Presets (left) + Status Segment Pills (right) -->
            <div class="workspace-header">
                <div
                    class="date-preset-segments"
                    role="group"
                    aria-label="Follow-up date range presets"
                >
                    <span class="segment-group-label">
                        <i class="pi pi-calendar"></i> Date:
                    </span>
                    <button
                        v-for="preset in datePresets"
                        :key="preset.id"
                        type="button"
                        class="segment-pill"
                        :class="{ 'is-selected': activePresetId === preset.id }"
                        @click="selectPreset(preset.from, preset.to)"
                    >
                        <span>{{ preset.label }}</span>
                    </button>
                </div>

                <div
                    class="status-segments"
                    role="group"
                    aria-label="Filter reminders by status"
                >
                    <button
                        type="button"
                        class="segment-pill"
                        :class="{ 'is-selected': statusSegment === 'all' }"
                        @click="statusSegment = 'all'"
                    >
                        All ({{ summary.total }})
                    </button>
                    <button
                        type="button"
                        class="segment-pill"
                        :class="{ 'is-selected': statusSegment === 'pending' }"
                        @click="statusSegment = 'pending'"
                    >
                        Pending ({{ summary.pending }})
                    </button>
                    <button
                        type="button"
                        class="segment-pill"
                        :class="{ 'is-selected': statusSegment === 'sent' }"
                        @click="statusSegment = 'sent'"
                    >
                        Sent ({{ summary.sent }})
                    </button>
                    <button
                        v-if="summary.blocked > 0"
                        type="button"
                        class="segment-pill segment-pill--warn"
                        :class="{
                            'is-selected': statusSegment === 'blocked',
                        }"
                        @click="statusSegment = 'blocked'"
                    >
                        Blocked ({{ summary.blocked }})
                    </button>
                    <button
                        v-if="summary.missing_phone > 0"
                        type="button"
                        class="segment-pill segment-pill--warn"
                        :class="{
                            'is-selected': statusSegment === 'missing_phone',
                        }"
                        @click="statusSegment = 'missing_phone'"
                    >
                        Missing Phone ({{ summary.missing_phone }})
                    </button>
                </div>
            </div>

            <!-- Row 2: Search + Custom From → To Date Pickers + Action Strip -->
            <div class="filter-bar">
                <div class="filter-bar__primary-row">
                    <!-- Search Input -->
                    <div class="filter-bar__search">
                        <AdminSearchInput
                            id="reminders-search"
                            v-model="searchQuery"
                            placeholder="Search patient name, ID, mobile, or follow-up date..."
                        />
                    </div>

                    <!-- Custom Date Range Pickers (exact Appointments.vue style) -->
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

                <!-- Secondary Action & Schedule Strip -->
                <div class="filter-bar__secondary-row">
                    <div class="filter-bar__meta">
                        <span class="schedule-badge">
                            <span class="schedule-badge__dot"></span>
                            Auto-sends daily at
                            <strong>{{ scheduleTime }}</strong>
                        </span>
                        <span class="range-count-meta">
                            Showing
                            <strong>{{ filteredAppointments.length }}</strong>
                            of <strong>{{ summary.total }}</strong> follow-up(s)
                        </span>
                    </div>

                    <div class="filter-bar__actions">
                        <Button
                            :label="
                                showTemplatePreview
                                    ? 'Hide SMS Preview'
                                    : 'Preview SMS'
                            "
                            icon="pi pi-comment"
                            severity="secondary"
                            outlined
                            size="small"
                            class="btn-auto"
                            @click="showTemplatePreview = !showTemplatePreview"
                        />
                        <Button
                            :label="
                                summary.pending_recipients > 0
                                    ? `Send ${summary.pending_recipients} Reminder${summary.pending_recipients === 1 ? '' : 's'}`
                                    : 'Send Reminders'
                            "
                            icon="pi pi-send"
                            severity="primary"
                            size="small"
                            class="btn-auto"
                            :loading="form.processing"
                            :disabled="!canSendReminders"
                            @click="confirmAndSend"
                        />
                    </div>
                </div>

                <!-- Active Client Filters Strip -->
                <div v-if="hasActiveClientFilters" class="active-filters-strip">
                    <span class="active-filters-strip__title"
                        >Active filters:</span
                    >
                    <button
                        v-if="statusSegment !== 'all'"
                        type="button"
                        class="active-filter-chip"
                        @click="statusSegment = 'all'"
                    >
                        Status: {{ statusSegmentLabel }}
                        <i class="pi pi-times"></i>
                    </button>
                    <button
                        v-if="searchQuery.trim()"
                        type="button"
                        class="active-filter-chip"
                        @click="searchQuery = ''"
                    >
                        Search: "{{ searchQuery.trim() }}"
                        <i class="pi pi-times"></i>
                    </button>
                    <button
                        type="button"
                        class="active-filter-clear-all"
                        @click="clearClientFilters"
                    >
                        Clear all
                    </button>
                </div>
            </div>

            <div
                v-if="form.errors.from_date || form.errors.to_date"
                class="validation-banner"
            >
                <InputError :message="form.errors.from_date" />
                <InputError :message="form.errors.to_date" />
            </div>

            <!-- Collapsible DLT SMS Template & Credit Estimate Drawer -->
            <div v-if="showTemplatePreview" class="sms-template-drawer">
                <div class="sms-template-drawer__meta">
                    <span class="sms-template-badge">
                        <i class="pi pi-verified"></i>
                        DLT Approved Follow-up SMS
                    </span>
                    <div class="sms-template-stats">
                        <span>
                            Sender ID:
                            <strong>{{
                                smsBalance?.sender_id ?? 'AOMCLI'
                            }}</strong>
                        </span>
                        <span>{{ sampleSmsText.length }} chars</span>
                        <span v-if="summary.pending_recipients > 0">
                            Est. credits:
                            <strong>{{ summary.pending_recipients }}</strong>
                        </span>
                        <span v-if="estimatedRemainingBalance !== null">
                            After send:
                            <strong>{{ estimatedRemainingBalance }}</strong>
                        </span>
                    </div>
                </div>
                <div class="sms-bubble">
                    {{ sampleSmsText }}
                </div>
            </div>

            <!-- Recipients DataTable -->
            <DataTable
                :value="filteredAppointments"
                data-key="row_key"
                :loading="loadingRange"
                striped-rows
                responsive-layout="scroll"
                paginator
                :rows="15"
                :rows-per-page-options="[15, 30, 50]"
                class="reminders-table"
            >
                <template #empty>
                    <div class="empty-state">
                        <div class="empty-state__icon-ring">
                            <i
                                class="pi"
                                :class="
                                    hasActiveClientFilters
                                        ? 'pi-filter-slash'
                                        : 'pi-calendar-times'
                                "
                            ></i>
                        </div>
                        <p class="empty-state__title">
                            {{
                                hasActiveClientFilters
                                    ? 'No matching reminders found'
                                    : 'No follow-ups in this date range'
                            }}
                        </p>
                        <p class="empty-state__subtitle">
                            {{
                                hasActiveClientFilters
                                    ? 'Try clearing your search query or switching the status filter.'
                                    : `No appointments or medicine bookings have a follow-up date between ${filters.from_date} and ${filters.to_date}.`
                            }}
                        </p>
                        <div class="empty-state__actions">
                            <Button
                                v-if="hasActiveClientFilters"
                                label="Clear Filters"
                                icon="pi pi-filter-slash"
                                size="small"
                                outlined
                                @click="clearClientFilters"
                            />
                            <Button
                                v-else
                                label="Check Next 7 Days"
                                icon="pi pi-calendar"
                                size="small"
                                outlined
                                @click="
                                    selectPreset(
                                        offsetDateString(1),
                                        offsetDateString(7),
                                    )
                                "
                            />
                        </div>
                    </div>
                </template>

                <Column field="patient_name" header="Patient" sortable>
                    <template #body="{ data }">
                        <div class="patient-cell">
                            <Avatar
                                :label="getInitials(data.patient_name)"
                                shape="circle"
                                class="patient-avatar"
                            />
                            <div class="patient-cell__info">
                                <button
                                    type="button"
                                    class="patient-cell__name-btn"
                                    @click="openPatientHistory(data.patient_id)"
                                >
                                    {{ data.patient_name }}
                                </button>
                                <span class="patient-cell__sub">
                                    <span>Patient #{{ data.patient_id }}</span>
                                    <span
                                        class="source-chip"
                                        :class="
                                            data.source === 'medicine_booking'
                                                ? 'source-chip--medicine'
                                                : 'source-chip--appointment'
                                        "
                                    >
                                        <i
                                            :class="
                                                data.source ===
                                                'medicine_booking'
                                                    ? 'pi pi-box'
                                                    : 'pi pi-calendar'
                                            "
                                        ></i>
                                        {{ data.source_label }}
                                    </span>
                                </span>
                            </div>
                        </div>
                    </template>
                </Column>

                <Column field="phone" header="Mobile">
                    <template #body="{ data }">
                        <div v-if="data.phone" class="mobile-cell">
                            <i class="pi pi-phone mobile-cell__icon"></i>
                            <span class="mobile-cell__number">{{
                                data.phone
                            }}</span>
                            <button
                                type="button"
                                class="copy-phone-btn"
                                :title="
                                    copiedRowKey === data.row_key
                                        ? 'Copied!'
                                        : 'Copy phone number'
                                "
                                @click="copyPhone(data)"
                            >
                                <i
                                    class="pi"
                                    :class="
                                        copiedRowKey === data.row_key
                                            ? 'pi-check text-green-600'
                                            : 'pi-copy'
                                    "
                                ></i>
                            </button>
                        </div>
                        <span v-else class="missing-phone-chip">
                            <i class="pi pi-exclamation-circle"></i>
                            No phone on file
                        </span>
                    </template>
                </Column>

                <Column field="follow_up_day" header="Follow-up Date" sortable>
                    <template #body="{ data }">
                        <div class="date-cell">
                            <span class="date-cell__primary">
                                {{ data.follow_up_day_formatted ?? '—' }}
                            </span>
                            <span
                                v-if="getRelativeDayInfo(data.follow_up_day)"
                                class="date-cell__pill"
                                :class="`date-cell__pill--${getRelativeDayInfo(data.follow_up_day)?.tone}`"
                            >
                                {{
                                    getRelativeDayInfo(data.follow_up_day)
                                        ?.label
                                }}
                            </span>
                        </div>
                    </template>
                </Column>

                <Column field="appointment_date" header="Visit / Order Date">
                    <template #body="{ data }">
                        <span class="visit-date-text">
                            {{ data.appointment_date ?? '—' }}
                        </span>
                    </template>
                </Column>

                <Column header="Status">
                    <template #body="{ data }">
                        <Tag
                            v-if="data.follow_up_message_sent"
                            value="Sent"
                            icon="pi pi-check"
                            severity="success"
                            rounded
                        />
                        <Tag
                            v-else-if="data.follow_up_reminder_blocked"
                            value="Blocked"
                            icon="pi pi-ban"
                            severity="danger"
                            rounded
                        />
                        <Tag
                            v-else-if="!data.sms_mobile"
                            value="Missing Phone"
                            icon="pi pi-exclamation-triangle"
                            severity="warn"
                            rounded
                        />
                        <Tag
                            v-else
                            value="Pending"
                            icon="pi pi-clock"
                            severity="info"
                            rounded
                        />
                    </template>
                </Column>

                <Column
                    header="Actions"
                    header-class="text-right"
                    body-class="text-right"
                >
                    <template #body="{ data }">
                        <div class="row-actions">
                            <Button
                                v-if="!data.follow_up_message_sent"
                                :icon="
                                    data.follow_up_reminder_blocked
                                        ? 'pi pi-replay'
                                        : 'pi pi-ban'
                                "
                                :severity="
                                    data.follow_up_reminder_blocked
                                        ? 'success'
                                        : 'danger'
                                "
                                text
                                rounded
                                size="small"
                                class="action-icon-btn"
                                :loading="togglingRowKey === data.row_key"
                                :disabled="
                                    togglingRowKey !== null &&
                                    togglingRowKey !== data.row_key
                                "
                                :title="
                                    data.follow_up_reminder_blocked
                                        ? 'Unblock follow-up SMS'
                                        : 'Block follow-up SMS'
                                "
                                @click="toggleRowBlock(data)"
                            />
                            <Button
                                v-if="data.sms_preview"
                                icon="pi pi-comment"
                                severity="secondary"
                                text
                                rounded
                                size="small"
                                class="action-icon-btn"
                                title="Preview SMS message"
                                @click="openSmsPreview(data)"
                            />
                            <Button
                                icon="pi pi-history"
                                severity="secondary"
                                text
                                rounded
                                size="small"
                                class="action-icon-btn"
                                title="View patient history"
                                @click="openPatientHistory(data.patient_id)"
                            />
                        </div>
                    </template>
                </Column>
            </DataTable>
        </section>

        <!-- Per-Patient SMS Preview Dialog -->
        <Dialog
            :visible="previewRow !== null"
            modal
            header="SMS Reminder Preview"
            :style="{ width: '32rem', maxWidth: '94vw' }"
            @update:visible="(val) => !val && (previewRow = null)"
        >
            <div v-if="previewRow" class="preview-dialog-body">
                <div class="preview-recipient-row">
                    <div>
                        <span class="preview-label">Recipient</span>
                        <div class="preview-value">
                            {{ previewRow.patient_name }}
                        </div>
                    </div>
                    <div>
                        <span class="preview-label">Mobile</span>
                        <div class="preview-value">
                            {{ previewRow.phone ?? 'Missing phone' }}
                        </div>
                    </div>
                    <div>
                        <span class="preview-label">Follow-up</span>
                        <div class="preview-value">
                            {{ previewRow.follow_up_day_formatted }}
                        </div>
                    </div>
                </div>

                <div class="sms-bubble">
                    {{ previewRow.sms_preview }}
                </div>

                <div class="preview-footer-meta">
                    <span>
                        Sender ID:
                        <strong>{{ smsBalance?.sender_id ?? 'AOMCLI' }}</strong>
                    </span>
                    <span>
                        {{ previewRow.sms_preview?.length ?? 0 }} characters
                    </span>
                </div>
            </div>
        </Dialog>

        <!-- Patient History Slide-Over -->
        <PatientHistorySidebar
            v-model:visible="showHistorySidebar"
            :patient-id="historyPatientId"
        />
    </div>
</template>

<style scoped>
.reminders-workspace {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
}

.header-action-group {
    display: flex;
    align-items: center;
    gap: 0.65rem;
}

.btn-auto {
    width: auto !important;
    white-space: nowrap !important;
}

/* Interactive KPI Summary Strip */
.summary-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 1rem;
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

.summary-card--static {
    cursor: default;
}

.summary-card:not(.summary-card--static):hover {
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

.summary-card__icon--green {
    background: var(--mc-badge-mint-bg, #e6f7f1);
    color: var(--mc-badge-mint-ink, #0b6e5c);
}

.summary-card__icon--rose {
    background: var(--mc-badge-rose-bg, #feeeed);
    color: var(--mc-badge-rose-ink, #dc2626);
}

.summary-card__icon--violet {
    background: var(--mc-badge-lavender-bg, #f1ecfe);
    color: var(--mc-badge-lavender-ink, #7c3aed);
}

.summary-card__content {
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
    min-width: 0;
    flex: 1;
}

.summary-card__top-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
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

.summary-card__sub--danger {
    color: #e11d48;
}

.inline-refresh-btn {
    border: none;
    background: transparent;
    color: var(--text-secondary-color);
    cursor: pointer;
    width: 1.6rem;
    height: 1.6rem;
    border-radius: 6px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transition: all 0.15s ease;
}

.inline-refresh-btn:hover {
    background: var(--surface-hover);
    color: var(--primary-color);
}

/* Unified Flush Workspace Card (matching Appointments.vue) */
.workspace-card {
    padding: 0 !important;
    overflow: hidden;
}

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
    gap: 0.3rem;
    padding: 0.36rem 0.78rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-color, #1e293b);
    font-size: 0.78rem;
    font-weight: 600;
    line-height: 1.25;
    white-space: nowrap;
    cursor: pointer;
    transition: all 0.15s ease;
    font-family: inherit;
}

.segment-pill:hover {
    color: var(--primary-color);
    border-color: color-mix(
        in srgb,
        var(--primary-color) 45%,
        var(--surface-border)
    );
}

.segment-pill.is-selected,
.segment-pill.is-selected:hover {
    background: var(--mc-pill-dark, #141c1f);
    border-color: var(--mc-pill-dark, #141c1f);
    color: var(--mc-pill-dark-ink, #ffffff) !important;
}

.segment-pill.is-selected span {
    color: inherit;
}

.segment-pill--warn.is-selected,
.segment-pill--warn.is-selected:hover {
    background: #e11d48;
    border-color: #e11d48;
    color: #ffffff !important;
}

/* Integrated Filter Bar (exact Appointments.vue date range picker style) */
.filter-bar {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    padding: 1rem 1.25rem;
    border-bottom: 1px solid var(--surface-border);
    background: var(--surface-card);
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

.filter-bar__meta {
    display: flex;
    align-items: center;
    gap: 0.85rem;
    flex-wrap: wrap;
}

.schedule-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.28rem 0.65rem;
    border-radius: 999px;
    background: color-mix(in srgb, #10b981 10%, var(--surface-card));
    border: 1px solid color-mix(in srgb, #10b981 26%, transparent);
    color: var(--text-secondary-color);
    font-size: 0.76rem;
    font-weight: 500;
}

.schedule-badge strong {
    color: var(--text-color);
}

.schedule-badge__dot {
    width: 0.45rem;
    height: 0.45rem;
    border-radius: 50%;
    background: #10b981;
}

.range-count-meta {
    font-size: 0.8rem;
    color: var(--text-secondary-color);
}

.range-count-meta strong {
    color: var(--text-color);
}

.filter-bar__actions {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    flex-wrap: wrap;
}

/* Active Filters Strip */
.active-filters-strip {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
    padding-top: 0.5rem;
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
    padding: 0.22rem 0.6rem;
    border-radius: 999px;
    border: 1px solid color-mix(in srgb, var(--primary-color) 28%, transparent);
    background: color-mix(
        in srgb,
        var(--primary-color) 10%,
        var(--surface-card)
    );
    color: var(--primary-color);
    font-size: 0.74rem;
    font-weight: 600;
    cursor: pointer;
    font-family: inherit;
}

.active-filter-chip i {
    font-size: 0.65rem;
}

.active-filter-clear-all {
    border: none;
    background: transparent;
    color: var(--text-secondary-color);
    font-size: 0.74rem;
    font-weight: 600;
    cursor: pointer;
    text-decoration: underline;
    font-family: inherit;
}

.active-filter-clear-all:hover {
    color: var(--text-color);
}

.validation-banner {
    padding: 0.65rem 1.25rem;
    border-bottom: 1px solid var(--surface-border);
    background: color-mix(in srgb, #ef4444 6%, var(--surface-card));
}

/* SMS Template Preview Drawer */
.sms-template-drawer {
    padding: 1rem 1.25rem;
    border-bottom: 1px solid var(--surface-border);
    background: color-mix(in srgb, #3b82f6 5%, var(--surface-card));
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
}

.sms-template-drawer__meta {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.sms-template-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    font-size: 0.76rem;
    font-weight: 700;
    color: #2563eb;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}

.sms-template-stats {
    display: inline-flex;
    align-items: center;
    gap: 0.85rem;
    flex-wrap: wrap;
    font-size: 0.78rem;
    color: var(--text-secondary-color);
}

.sms-template-stats strong {
    color: var(--text-color);
}

.sms-bubble {
    padding: 0.85rem 1rem;
    border-radius: 10px;
    background: var(--surface-card);
    border: 1px solid var(--surface-border);
    color: var(--text-color);
    font-size: 0.88rem;
    line-height: 1.5;
    box-shadow: var(--card-shadow);
}

/* Table Cells */
.patient-cell {
    display: flex;
    align-items: center;
    gap: 0.75rem;
}

.patient-avatar {
    background: color-mix(
        in srgb,
        var(--primary-color) 14%,
        var(--surface-card)
    ) !important;
    color: var(--primary-color) !important;
    font-size: 0.78rem !important;
    font-weight: 800 !important;
    flex-shrink: 0;
}

.patient-cell__info {
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
    min-width: 0;
}

.patient-cell__name-btn {
    border: none;
    background: none;
    padding: 0;
    margin: 0;
    text-align: left;
    font-family: inherit;
    font-size: 0.9rem;
    font-weight: 700;
    color: var(--text-color);
    cursor: pointer;
    transition: color 0.15s ease;
}

.patient-cell__name-btn:hover {
    color: var(--primary-color);
    text-decoration: underline;
}

.patient-cell__sub {
    display: inline-flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.4rem;
    font-size: 0.74rem;
    color: var(--text-secondary-color);
}

.source-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.24rem;
    padding: 0.08rem 0.42rem;
    border-radius: 999px;
    font-size: 0.68rem;
    font-weight: 700;
    white-space: nowrap;
}

.source-chip i {
    font-size: 0.64rem;
}

.source-chip--appointment {
    background: color-mix(in srgb, var(--surface-border) 55%, transparent);
    color: var(--text-secondary-color);
}

.source-chip--medicine {
    background: color-mix(in srgb, var(--primary-color) 12%, transparent);
    color: var(--primary-color);
}

.mobile-cell {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    font-variant-numeric: tabular-nums;
}

.mobile-cell__icon {
    font-size: 0.78rem;
    color: var(--text-secondary-color);
}

.mobile-cell__number {
    font-weight: 600;
    color: var(--text-color);
}

.copy-phone-btn {
    border: none;
    background: transparent;
    color: var(--text-secondary-color);
    cursor: pointer;
    width: 1.6rem;
    height: 1.6rem;
    border-radius: 6px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    opacity: 0.65;
    transition: all 0.15s ease;
}

.copy-phone-btn:hover {
    opacity: 1;
    background: var(--surface-hover);
    color: var(--primary-color);
}

.missing-phone-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.22rem 0.6rem;
    border-radius: 6px;
    background: color-mix(in srgb, #f59e0b 14%, var(--surface-card));
    color: #b45309;
    font-size: 0.76rem;
    font-weight: 600;
}

.date-cell {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.date-cell__primary {
    font-weight: 700;
    color: var(--text-color);
}

.date-cell__pill {
    display: inline-flex;
    align-items: center;
    padding: 0.14rem 0.5rem;
    border-radius: 999px;
    font-size: 0.7rem;
    font-weight: 700;
}

.date-cell__pill--today {
    background: color-mix(in srgb, #10b981 14%, var(--surface-card));
    color: #059669;
}

.date-cell__pill--tomorrow {
    background: color-mix(in srgb, #3b82f6 14%, var(--surface-card));
    color: #2563eb;
}

.date-cell__pill--upcoming {
    background: color-mix(
        in srgb,
        var(--p-surface-200, #e2e8f0) 75%,
        var(--surface-card)
    );
    color: var(--text-secondary-color);
}

.date-cell__pill--past {
    background: color-mix(in srgb, #f59e0b 14%, var(--surface-card));
    color: #b45309;
}

.visit-date-text {
    font-size: 0.86rem;
    color: var(--text-secondary-color);
}

.row-actions {
    display: inline-flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.2rem;
}

.action-icon-btn {
    width: 2rem !important;
    height: 2rem !important;
    padding: 0 !important;
}

.text-right {
    text-align: right !important;
}

/* Empty State */
.empty-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 3rem 1.25rem;
    text-align: center;
}

.empty-state__icon-ring {
    width: 3.75rem;
    height: 3.75rem;
    border-radius: 50%;
    background: color-mix(
        in srgb,
        var(--primary-color) 10%,
        var(--surface-card)
    );
    color: var(--primary-color);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    margin-bottom: 0.9rem;
}

.empty-state__title {
    margin: 0;
    font-size: 1rem;
    font-weight: 700;
    color: var(--text-color);
}

.empty-state__subtitle {
    margin: 0.3rem 0 0;
    font-size: 0.85rem;
    color: var(--text-secondary-color);
    max-width: 28rem;
}

.empty-state__actions {
    margin-top: 1rem;
}

/* Preview Dialog */
.preview-dialog-body {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.preview-recipient-row {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.75rem;
    padding: 0.75rem;
    border-radius: 8px;
    background: var(--surface-ground);
    border: 1px solid var(--surface-border);
}

.preview-label {
    display: block;
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--text-secondary-color);
}

.preview-value {
    margin-top: 0.2rem;
    font-size: 0.86rem;
    font-weight: 700;
    color: var(--text-color);
}

.preview-footer-meta {
    display: flex;
    align-items: center;
    justify-content: space-between;
    font-size: 0.78rem;
    color: var(--text-secondary-color);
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

    .filter-bar__date-range {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.5rem;
        width: 100%;
    }

    .date-input-wrap {
        flex: 1 1 9rem;
    }

    .date-range-picker {
        width: 100%;
    }

    .preview-recipient-row {
        grid-template-columns: 1fr;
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


/* AOM Clinic preserved selectors */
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
