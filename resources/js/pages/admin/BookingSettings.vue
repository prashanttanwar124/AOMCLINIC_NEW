<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Column from 'primevue/column';
import DataTable from 'primevue/datatable';
import DatePicker from 'primevue/datepicker';
import Divider from 'primevue/divider';
import InputNumber from 'primevue/inputnumber';
import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import Textarea from 'primevue/textarea';
import { useToast } from 'primevue/usetoast';
import { ref, computed, watch } from 'vue';
import {
    destroyClosureHistory,
    regenerateDeletePin,
    update as updateBookingSettings,
} from '@/actions/App/Http/Controllers/Admin/BookingSettingController';
import AdminSearchInput from '@/components/AdminSearchInput.vue';
import InputError from '@/components/InputError.vue';
import { useAdminHeaderTeleport } from '@/composables/useAdminHeaderTeleport';
import { dashboard } from '@/routes';

const canTeleportActions = useAdminHeaderTeleport();
const toast = useToast();

defineOptions({
    inheritAttrs: false,
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Booking Settings', href: '/booking-settings' },
        ],
    },
});

type ClosureItem = {
    date: string;
    slot: string[];
    reason?: string | null;
};

type ClosureHistoryItem = {
    id: number;
    closure_date: string;
    date_label: string;
    day_name: string;
    year: number | null;
    slots: string[];
    is_full_day: boolean;
    closure_type: 'scheduled_date' | 'booking_paused' | string;
    status: string;
    effective_status: 'upcoming' | 'active_today' | 'completed' | 'cancelled';
    reason: string | null;
    recorded_by: string | null;
    recorded_at_label: string | null;
    cancelled_at_label: string | null;
};

type SettingsData = {
    morning_slot_capacity: number;
    evening_slot_capacity: number;
    booking_enabled: boolean;
    booking_open_days: number;
    morning_opening_time: string | null;
    morning_closing_time: string | null;
    evening_opening_time: string | null;
    evening_closing_time: string | null;
    clinic_closures: ClosureItem[];
    closed_days: number[];
    notice_enabled: boolean;
    notice_text: string | null;
};

type CompletedDeletePinData = {
    pin: string;
    walkInPin: string;
    generatedDate: string | null;
    generatedDateLabel: string | null;
};

const props = withDefaults(
    defineProps<{
        today?: string;
        settings: SettingsData;
        closureHistory?: ClosureHistoryItem[];
        completedDeletePin?: CompletedDeletePinData | null;
    }>(),
    {
        today: '',
        closureHistory: () => [],
        completedDeletePin: null,
    },
);

const isPinHidden = ref(true);
const isRegeneratingPin = ref(false);

const pinDigits = computed<string[]>(() => {
    const raw = (props.completedDeletePin?.pin ?? '').trim();

    if (raw.length === 4) {
        return raw.split('');
    }

    return ['-', '-', '-', '-'];
});

async function copyDeletePin(): Promise<void> {
    const pin = props.completedDeletePin?.pin;

    if (!pin) {
        return;
    }

    try {
        await navigator.clipboard.writeText(pin);
        toast.add({
            severity: 'success',
            summary: 'PIN Copied',
            detail: "Today's 4-digit delete PIN has been copied to clipboard.",
            life: 2500,
        });
    } catch {
        toast.add({
            severity: 'warn',
            summary: 'Copy Failed',
            detail: 'Could not copy automatically. Please copy the 4 digits manually.',
            life: 3000,
        });
    }
}

function handleRegenerateDeletePin(): void {
    if (isRegeneratingPin.value) {
        return;
    }

    isRegeneratingPin.value = true;
    router.post(
        regenerateDeletePin().url,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                isRegeneratingPin.value = false;
            },
        },
    );
}

const form = useForm<SettingsData>({
    morning_slot_capacity: props.settings.morning_slot_capacity,
    evening_slot_capacity: props.settings.evening_slot_capacity,
    booking_enabled: props.settings.booking_enabled,
    booking_open_days: props.settings.booking_open_days,
    morning_opening_time: props.settings.morning_opening_time,
    morning_closing_time: props.settings.morning_closing_time,
    evening_opening_time: props.settings.evening_opening_time,
    evening_closing_time: props.settings.evening_closing_time,
    clinic_closures: [...props.settings.clinic_closures],
    closed_days: props.settings.closed_days ? [...props.settings.closed_days] : [],
    notice_enabled: props.settings.notice_enabled,
    notice_text: props.settings.notice_text,
});

watch(
    () => props.settings,
    (next) => {
        form.morning_slot_capacity = next.morning_slot_capacity;
        form.evening_slot_capacity = next.evening_slot_capacity;
        form.booking_enabled = next.booking_enabled;
        form.booking_open_days = next.booking_open_days;
        form.morning_opening_time = next.morning_opening_time;
        form.morning_closing_time = next.morning_closing_time;
        form.evening_opening_time = next.evening_opening_time;
        form.evening_closing_time = next.evening_closing_time;
        form.clinic_closures = [...next.clinic_closures];
        form.closed_days = next.closed_days ? [...next.closed_days] : [];
        form.notice_enabled = next.notice_enabled;
        form.notice_text = next.notice_text;
    },
    { deep: true },
);

const bookingRangeSummary = computed(() => {
    const days = Math.max(Number(form.booking_open_days) || 1, 1);

    if (days === 1) {
        return "Active booking range: Today only (1 day). Tomorrow opens automatically 15 min before today's evening close.";
    }

    if (days === 2) {
        return 'Active booking range: Today & Tomorrow (2 days).';
    }

    return `Active booking range: Today + next ${days - 1} days (${days} days total).`;
});

function handleBookingDaysInput(event: { value: string | number | string[] | null | undefined }): void {
    const parsed = Number(event.value);

    if (!Number.isNaN(parsed) && parsed >= 1) {
        form.booking_open_days = Math.min(30, Math.max(1, Math.trunc(parsed)));
    }
}

function handleCapacityInput(
    field: 'morning_slot_capacity' | 'evening_slot_capacity',
    event: { value: string | number | string[] | null | undefined },
): void {
    const parsed = Number(event.value);

    if (!Number.isNaN(parsed) && parsed >= 0) {
        form[field] = Math.max(0, Math.trunc(parsed));
    }
}

const daysOfWeek = [
    { label: 'Sun', value: 0 },
    { label: 'Mon', value: 1 },
    { label: 'Tue', value: 2 },
    { label: 'Wed', value: 3 },
    { label: 'Thu', value: 4 },
    { label: 'Fri', value: 5 },
    { label: 'Sat', value: 6 },
];

function toggleClosedDay(dayValue: number) {
    const index = form.closed_days.indexOf(dayValue);

    if (index > -1) {
        form.closed_days.splice(index, 1);
    } else {
        form.closed_days.push(dayValue);
    }
}

const newClosureDate = ref<Date | null>(null);
const newClosureSlots = ref<string[]>(['Morning', 'Evening']);
const newClosureReason = ref('');

// Closure history filters & safe inline delete state
const historySearch = ref('');
const historyStatusFilter = ref<'all' | 'upcoming' | 'completed' | 'cancelled'>('all');
const historyYearFilter = ref<number | 'all'>('all');
const confirmingHistoryDeleteId = ref<number | null>(null);
const deletingHistoryId = ref<number | null>(null);

const todayStr = computed(() => props.today || toDateString(new Date()));

const currentYear = computed(() => {
    const parsed = Number(todayStr.value.slice(0, 4));

    return Number.isNaN(parsed) ? new Date().getFullYear() : parsed;
});

const historyYearOptions = computed(() => {
    const years = Array.from(
        new Set(
            props.closureHistory
                .map((item) => item.year)
                .filter((year): year is number => year !== null),
        ),
    ).sort((a, b) => b - a);

    return [
        { label: 'All Years', value: 'all' as const },
        ...years.map((year) => ({ label: String(year), value: year })),
    ];
});

const historySummary = computed(() => {
    const nonCancelled = props.closureHistory.filter(
        (item) => item.effective_status !== 'cancelled',
    );

    return {
        total: nonCancelled.length,
        thisYear: nonCancelled.filter((item) => item.year === currentYear.value).length,
        upcoming: nonCancelled.filter(
            (item) =>
                item.effective_status === 'upcoming' ||
                item.effective_status === 'active_today',
        ).length,
        fullDay: nonCancelled.filter((item) => item.is_full_day).length,
    };
});

const filteredClosureHistory = computed(() => {
    const query = historySearch.value.trim().toLowerCase();

    return props.closureHistory.filter((item) => {
        if (historyStatusFilter.value === 'upcoming') {
            if (
                item.effective_status !== 'upcoming' &&
                item.effective_status !== 'active_today'
            ) {
                return false;
            }
        } else if (
            historyStatusFilter.value !== 'all' &&
            item.effective_status !== historyStatusFilter.value
        ) {
            return false;
        }

        if (
            historyYearFilter.value !== 'all' &&
            item.year !== historyYearFilter.value
        ) {
            return false;
        }

        if (!query) {
            return true;
        }

        const haystack = [
            item.closure_date,
            item.date_label,
            item.day_name,
            item.reason ?? '',
            item.recorded_by ?? '',
            ...item.slots,
        ]
            .join(' ')
            .toLowerCase();

        return haystack.includes(query);
    });
});

function formatClosureDateLabel(dateStr: string): string {
    const parts = dateStr.split('-').map(Number);

    if (parts.length !== 3 || parts.some((n) => Number.isNaN(n))) {
        return dateStr;
    }

    return new Intl.DateTimeFormat('en-GB', {
        weekday: 'short',
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    }).format(new Date(parts[0], parts[1] - 1, parts[2]));
}

function historyStatusLabel(status: ClosureHistoryItem['effective_status']): string {
    switch (status) {
        case 'active_today':
            return 'Closed Today';
        case 'upcoming':
            return 'Upcoming';
        case 'completed':
            return 'Closed (Past)';
        case 'cancelled':
            return 'Reopened';
    }
}

function historyStatusSeverity(
    status: ClosureHistoryItem['effective_status'],
): 'danger' | 'warn' | 'secondary' | 'info' {
    switch (status) {
        case 'active_today':
            return 'danger';
        case 'upcoming':
            return 'warn';
        case 'completed':
            return 'secondary';
        case 'cancelled':
            return 'info';
    }
}

function deleteClosureHistoryEntry(id: number): void {
    if (deletingHistoryId.value !== null) {
        return;
    }

    deletingHistoryId.value = id;
    router.delete(destroyClosureHistory(id).url, {
        preserveScroll: true,
        onFinish: () => {
            deletingHistoryId.value = null;
            confirmingHistoryDeleteId.value = null;
        },
    });
}

function parseTimeToDate(timeStr: string | null): Date | null {
    if (!timeStr) {
        return null;
    }

    const parts = timeStr.split(':');

    if (parts.length < 2) {
        return null;
    }

    const hours = parseInt(parts[0], 10);
    const minutes = parseInt(parts[1], 10);

    if (isNaN(hours) || isNaN(minutes)) {
        return null;
    }

    const date = new Date();
    date.setHours(hours, minutes, 0, 0);

    return date;
}

function formatTimeToStr(date: Date | null): string | null {
    if (!date) {
        return null;
    }

    const hours = `${date.getHours()}`.padStart(2, '0');
    const minutes = `${date.getMinutes()}`.padStart(2, '0');

    return `${hours}:${minutes}`;
}

function toDateString(date: Date): string {
    const year = date.getFullYear();
    const month = `${date.getMonth() + 1}`.padStart(2, '0');
    const day = `${date.getDate()}`.padStart(2, '0');

    return `${year}-${month}-${day}`;
}

const morningOpeningTimeModel = computed<Date | null>({
    get: () => parseTimeToDate(form.morning_opening_time),
    set: (val) => {
        form.morning_opening_time = formatTimeToStr(val);
    },
});

const morningClosingTimeModel = computed<Date | null>({
    get: () => parseTimeToDate(form.morning_closing_time),
    set: (val) => {
        form.morning_closing_time = formatTimeToStr(val);
    },
});

const eveningOpeningTimeModel = computed<Date | null>({
    get: () => parseTimeToDate(form.evening_opening_time),
    set: (val) => {
        form.evening_opening_time = formatTimeToStr(val);
    },
});

const eveningClosingTimeModel = computed<Date | null>({
    get: () => parseTimeToDate(form.evening_closing_time),
    set: (val) => {
        form.evening_closing_time = formatTimeToStr(val);
    },
});

function toggleNewClosureSlot(slotName: string) {
    const index = newClosureSlots.value.indexOf(slotName);

    if (index > -1) {
        newClosureSlots.value.splice(index, 1);
    } else {
        newClosureSlots.value.push(slotName);
    }
}

function normalizeClosureDateInput(value: Date | string | null): string | null {
    if (!value) {
        return null;
    }

    if (value instanceof Date && !Number.isNaN(value.getTime())) {
        return toDateString(value);
    }

    const raw = String(value).trim();

    if (/^\d{4}-\d{2}-\d{2}$/.test(raw)) {
        return raw;
    }

    const parsed = new Date(raw);

    if (!Number.isNaN(parsed.getTime())) {
        return toDateString(parsed);
    }

    return null;
}

function appendDraftClosureToForm(): boolean {
    if (!newClosureDate.value || newClosureSlots.value.length === 0) {
        return false;
    }

    const dateStr = normalizeClosureDateInput(newClosureDate.value);

    if (!dateStr) {
        toast.add({
            severity: 'error',
            summary: 'Invalid Date',
            detail: 'Please choose a valid closure date from the calendar.',
            life: 3500,
        });

        return false;
    }

    const existingIndex = form.clinic_closures.findIndex(
        (c) => c.date === dateStr,
    );

    const closures = [...form.clinic_closures];
    const trimmedReason = newClosureReason.value.trim() || null;

    if (existingIndex > -1) {
        const merged = Array.from(
            new Set([
                ...closures[existingIndex].slot,
                ...newClosureSlots.value,
            ]),
        );
        closures[existingIndex] = {
            ...closures[existingIndex],
            slot: merged,
            reason: trimmedReason ?? closures[existingIndex].reason ?? null,
        };
    } else {
        closures.push({
            date: dateStr,
            slot: [...newClosureSlots.value],
            reason: trimmedReason,
        });
    }

    closures.sort((a, b) => a.date.localeCompare(b.date));
    form.clinic_closures = closures;

    newClosureDate.value = null;
    newClosureSlots.value = ['Morning', 'Evening'];
    newClosureReason.value = '';

    return true;
}

function persistSettings(previousClosures?: ClosureItem[]): void {
    if (document.activeElement instanceof HTMLElement) {
        document.activeElement.blur();
    }

    form.booking_open_days = Math.min(
        30,
        Math.max(1, Math.trunc(Number(form.booking_open_days) || 1)),
    );
    form.morning_slot_capacity = Math.max(
        0,
        Math.trunc(Number(form.morning_slot_capacity) || 0),
    );
    form.evening_slot_capacity = Math.max(
        0,
        Math.trunc(Number(form.evening_slot_capacity) || 0),
    );

    form.patch(updateBookingSettings().url, {
        preserveScroll: true,
        onError: (errors) => {
            if (previousClosures) {
                form.clinic_closures = previousClosures;
            }

            const firstError = Object.values(errors)[0];
            toast.add({
                severity: 'error',
                summary: 'Could Not Save',
                detail:
                    typeof firstError === 'string' && firstError
                        ? firstError
                        : 'Please check the highlighted booking settings fields.',
                life: 4000,
            });
        },
    });
}

function addClosure(): void {
    const previousClosures = form.clinic_closures.map((c) => ({
        ...c,
        slot: [...c.slot],
    }));

    if (!appendDraftClosureToForm()) {
        return;
    }

    persistSettings(previousClosures);
}

function removeClosure(index: number): void {
    const previousClosures = form.clinic_closures.map((c) => ({
        ...c,
        slot: [...c.slot],
    }));
    form.clinic_closures = form.clinic_closures.filter((_, i) => i !== index);
    persistSettings(previousClosures);
}

function submitSettings(): void {
    if (newClosureDate.value) {
        if (newClosureSlots.value.length === 0) {
            newClosureSlots.value = ['Morning', 'Evening'];
        }

        appendDraftClosureToForm();
    }

    persistSettings();
}
</script>

<template>
    <div class="page-grid booking-settings-page">
        <Head title="Booking Settings" />

        <Teleport v-if="canTeleportActions" to="#admin-header-actions">
            <Button
                label="Save Settings"
                icon="pi pi-save"
                severity="primary"
                size="small"
                class="font-semibold px-4"
                :loading="form.processing"
                @click="submitSettings"
            />
        </Teleport>

        <!-- Admin-Only Daily Delete PIN Card -->
        <article
            v-if="props.completedDeletePin"
            class="page-card delete-pin-card"
        >
            <div class="delete-pin-card__info">
                <div class="delete-pin-card__icon" aria-hidden="true">
                    <i class="pi pi-shield"></i>
                </div>
                <div class="delete-pin-card__copy">
                    <div class="delete-pin-card__title-row">
                        <h3 class="delete-pin-card__title">
                            Completed Appointment Delete PIN
                        </h3>
                        <div class="delete-pin-card__badges">
                            <span class="delete-pin-badge delete-pin-badge--admin">
                                <i class="pi pi-lock"></i>
                                <span>Admin Only</span>
                            </span>
                            <span
                                v-if="
                                    props.completedDeletePin.generatedDateLabel
                                "
                                class="delete-pin-badge delete-pin-badge--date"
                            >
                                <i class="pi pi-calendar"></i>
                                <span>
                                    Valid for
                                    {{
                                        props.completedDeletePin
                                            .generatedDateLabel
                                    }}
                                </span>
                            </span>
                        </div>
                    </div>
                    <p class="delete-pin-card__subtitle">
                        Required whenever deleting a completed appointment.
                        Auto-rotates daily at <strong>12:00 AM IST</strong>.
                    </p>
                    <div
                        v-if="props.completedDeletePin.walkInPin"
                        class="walkin-pin-derived-row"
                    >
                        <i class="pi pi-qrcode"></i>
                        <span>
                            Waiting-Room TV QR PIN (+1):
                            <strong>
                                {{
                                    isPinHidden
                                        ? '••••'
                                        : props.completedDeletePin.walkInPin
                                }}
                            </strong>
                            <small>· Syncs live to TV when regenerated</small>
                        </span>
                    </div>
                </div>
            </div>

            <div class="delete-pin-card__controls">
                <div class="delete-pin-vault" :class="{ 'is-revealed': !isPinHidden }">
                    <div
                        class="delete-pin-digits"
                        :aria-label="
                            isPinHidden
                                ? 'Delete PIN hidden. Click eye icon to reveal.'
                                : `Today's delete PIN is ${props.completedDeletePin.pin}`
                        "
                    >
                        <span
                            v-for="(digit, idx) in pinDigits"
                            :key="idx"
                            class="delete-pin-digit"
                            :class="{ 'is-masked': isPinHidden }"
                        >
                            {{ isPinHidden ? '•' : digit }}
                        </span>
                    </div>

                    <button
                        type="button"
                        class="delete-pin-eye-btn"
                        :class="{ 'is-active': !isPinHidden }"
                        :title="isPinHidden ? 'Show PIN' : 'Hide PIN'"
                        :aria-label="isPinHidden ? 'Show PIN' : 'Hide PIN'"
                        :aria-pressed="!isPinHidden"
                        @click="isPinHidden = !isPinHidden"
                    >
                        <i
                            :class="
                                isPinHidden ? 'pi pi-eye' : 'pi pi-eye-slash'
                            "
                        ></i>
                    </button>
                </div>

                <div class="delete-pin-actions">
                    <Button
                        type="button"
                        icon="pi pi-copy"
                        label="Copy"
                        severity="secondary"
                        outlined
                        size="small"
                        class="delete-pin-action-btn"
                        @click="copyDeletePin"
                    />
                    <Button
                        type="button"
                        icon="pi pi-refresh"
                        label="Regenerate"
                        severity="warn"
                        outlined
                        size="small"
                        class="delete-pin-action-btn"
                        :loading="isRegeneratingPin"
                        @click="handleRegenerateDeletePin"
                    />
                </div>
            </div>
        </article>

        <!-- Main Form Grid -->
        <div class="settings-grid">
            <!-- Left Column: Settings Cards -->
            <div class="settings-column">
                <!-- General Parameters -->
                <article class="page-card form-section-card">
                    <h3 class="card-title">General Scheduling Rules</h3>
                    <p class="card-subtitle">Control the status and window of appointment bookings.</p>
                    <Divider class="my-3" />

                    <div class="flex flex-col gap-4">
                        <!-- Toggle Card for Booking Enabled -->
                        <div>
                            <div
                                class="premium-toggle-card"
                                :class="{ 'premium-toggle-card--active': form.booking_enabled }"
                                @click="form.booking_enabled = !form.booking_enabled"
                            >
                                <div class="flex items-center justify-between w-full">
                                    <div class="flex flex-col gap-1 pr-4">
                                        <span class="toggle-card-label">Enable Online Booking</span>
                                        <span class="toggle-card-description">
                                            Allow patients to search for tokens and complete bookings. If disabled, new online appointments cannot be registered.
                                        </span>
                                    </div>
                                    <div class="custom-switch">
                                        <span class="custom-switch-slider"></span>
                                    </div>
                                </div>
                            </div>
                            <InputError :message="form.errors.booking_enabled" class="mt-1" />
                        </div>

                        <!-- Toggle Card for Notice Banner -->
                        <div>
                            <div
                                class="premium-toggle-card"
                                :class="{ 'premium-toggle-card--active': form.notice_enabled }"
                                @click="form.notice_enabled = !form.notice_enabled"
                            >
                                <div class="flex items-center justify-between w-full">
                                    <div class="flex flex-col gap-1 pr-4">
                                        <span class="toggle-card-label">Show Special Notice Banner</span>
                                        <span class="toggle-card-description">
                                            Display an announcement or important message to patients during checkout.
                                        </span>
                                    </div>
                                    <div class="custom-switch">
                                        <span class="custom-switch-slider"></span>
                                    </div>
                                </div>
                            </div>
                            <InputError :message="form.errors.notice_enabled" class="mt-1" />

                            <!-- Dynamic Notice Message -->
                            <div v-if="form.notice_enabled" class="flex flex-col gap-2 p-4 rounded-xl border border-surface-border bg-surface-card mt-2">
                                <label for="notice_text" class="text-sm font-bold text-color">
                                    Notice Message
                                </label>
                                <span class="text-xs text-secondary-color -mt-1">
                                    This message will be shown to patients on the booking page.
                                </span>
                                <Textarea
                                    id="notice_text"
                                    v-model="form.notice_text"
                                    rows="3"
                                    placeholder="e.g. Clinic closed on Sunday due to weekly maintenance."
                                    class="w-full mt-2 text-sm"
                                    fluid
                                />
                                <InputError :message="form.errors.notice_text" class="mt-1" />
                            </div>
                        </div>

                        <!-- Weekly Closed Days -->
                        <div class="flex flex-col gap-2 p-4 rounded-xl border border-surface-border bg-surface-card mt-1">
                            <label class="text-sm font-bold text-color">
                                Weekly Closed Days
                            </label>
                            <span class="text-xs text-secondary-color -mt-1">
                                Select the days of the week when the clinic is closed.
                            </span>
                            <div class="flex flex-wrap gap-2 mt-2">
                                <button
                                    v-for="day in daysOfWeek"
                                    :key="day.value"
                                    type="button"
                                    class="day-toggle-btn"
                                    :class="{ 'day-toggle-btn--active': form.closed_days.includes(day.value) }"
                                    @click="toggleClosedDay(day.value)"
                                >
                                    {{ day.label }}
                                </button>
                            </div>
                            <InputError :message="form.errors.closed_days" class="mt-1" />
                        </div>

                        <!-- Booking Open Days -->
                        <div class="flex flex-col gap-2 p-4 rounded-xl border border-surface-border bg-surface-card mt-1">
                            <label for="booking_open_days" class="text-sm font-bold text-color">
                                Booking Window (Days)
                            </label>
                            <span class="text-xs text-secondary-color -mt-1">
                                Total number of days (starting from today) patients can select for bookings.
                            </span>
                            <div class="flex flex-wrap items-center gap-4 mt-2">
                                <div class="booking-window-input">
                                    <InputNumber
                                        input-id="booking_open_days"
                                        v-model="form.booking_open_days"
                                        :min="1"
                                        :max="30"
                                        :use-grouping="false"
                                        show-buttons
                                        button-layout="horizontal"
                                        increment-button-icon="pi pi-plus"
                                        decrement-button-icon="pi pi-minus"
                                        fluid
                                        @input="handleBookingDaysInput"
                                    />
                                </div>
                                <div class="text-xs font-semibold text-secondary-color flex items-center gap-1.5">
                                    <i class="pi pi-info-circle"></i>
                                    <span>{{ bookingRangeSummary }}</span>
                                </div>
                            </div>
                            <InputError :message="form.errors.booking_open_days" class="mt-1" />
                        </div>
                    </div>
                </article>

                <!-- Session capacities & timings -->
                <article class="page-card form-section-card">
                    <h3 class="card-title">Session Constraints & Timings</h3>
                    <p class="card-subtitle">Manage token capacities and active hours for morning/evening slots.</p>
                    <Divider class="my-3" />

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <!-- Morning Slot -->
                        <div class="session-card session-card--morning border border-surface-border">
                            <div class="session-card-header">
                                <h4 class="text-sm font-bold text-color flex items-center gap-2">
                                    <i class="pi pi-sun text-amber-500 text-lg"></i> Morning Session
                                </h4>
                            </div>
                            <div class="session-card-body flex flex-col gap-4">
                                <div class="flex flex-col gap-1.5">
                                    <label for="morning_slot_capacity" class="text-xs font-bold text-color">
                                        Token Slot Capacity
                                    </label>
                                    <InputNumber
                                        input-id="morning_slot_capacity"
                                        v-model="form.morning_slot_capacity"
                                        :min="0"
                                        :use-grouping="false"
                                        fluid
                                        @input="(event) => handleCapacityInput('morning_slot_capacity', event)"
                                    />
                                    <InputError :message="form.errors.morning_slot_capacity" />
                                    <span class="text-xxs text-secondary-color">Maximum tokens issues per morning.</span>
                                </div>

                                <div class="flex flex-col gap-1.5">
                                    <label for="morning_opening_time" class="text-xs font-bold text-color">
                                        Opening Time
                                    </label>
                                    <DatePicker
                                        id="morning_opening_time"
                                        v-model="morningOpeningTimeModel"
                                        timeOnly
                                        hourFormat="12"
                                        placeholder="hh:mm AM/PM"
                                        fluid
                                    />
                                    <InputError :message="form.errors.morning_opening_time" />
                                </div>

                                <div class="flex flex-col gap-1.5">
                                    <label for="morning_closing_time" class="text-xs font-bold text-color">
                                        Closing Time
                                    </label>
                                    <DatePicker
                                        id="morning_closing_time"
                                        v-model="morningClosingTimeModel"
                                        timeOnly
                                        hourFormat="12"
                                        placeholder="hh:mm AM/PM"
                                        fluid
                                    />
                                    <InputError :message="form.errors.morning_closing_time" />
                                </div>
                            </div>
                        </div>

                        <!-- Evening Slot -->
                        <div class="session-card session-card--evening border border-surface-border">
                            <div class="session-card-header">
                                <h4 class="text-sm font-bold text-color flex items-center gap-2">
                                    <i class="pi pi-moon text-indigo-500 text-lg"></i> Evening Session
                                </h4>
                            </div>
                            <div class="session-card-body flex flex-col gap-4">
                                <div class="flex flex-col gap-1.5">
                                    <label for="evening_slot_capacity" class="text-xs font-bold text-color">
                                        Token Slot Capacity
                                    </label>
                                    <InputNumber
                                        input-id="evening_slot_capacity"
                                        v-model="form.evening_slot_capacity"
                                        :min="0"
                                        :use-grouping="false"
                                        fluid
                                        @input="(event) => handleCapacityInput('evening_slot_capacity', event)"
                                    />
                                    <InputError :message="form.errors.evening_slot_capacity" />
                                    <span class="text-xxs text-secondary-color">Maximum tokens issues per evening.</span>
                                </div>

                                <div class="flex flex-col gap-1.5">
                                    <label for="evening_opening_time" class="text-xs font-bold text-color">
                                        Opening Time
                                    </label>
                                    <DatePicker
                                        id="evening_opening_time"
                                        v-model="eveningOpeningTimeModel"
                                        timeOnly
                                        hourFormat="12"
                                        placeholder="hh:mm AM/PM"
                                        fluid
                                    />
                                    <InputError :message="form.errors.evening_opening_time" />
                                </div>

                                <div class="flex flex-col gap-1.5">
                                    <label for="evening_closing_time" class="text-xs font-bold text-color">
                                        Closing Time
                                    </label>
                                    <DatePicker
                                        id="evening_closing_time"
                                        v-model="eveningClosingTimeModel"
                                        timeOnly
                                        hourFormat="12"
                                        placeholder="hh:mm AM/PM"
                                        fluid
                                    />
                                    <InputError :message="form.errors.evening_closing_time" />
                                </div>
                            </div>
                        </div>
                    </div>
                </article>
            </div>

            <!-- Right Column: Clinic Closures -->
            <div class="settings-column">
                <article class="page-card form-section-card height-matching-card">
                    <h3 class="card-title">Clinic Closures</h3>
                    <p class="card-subtitle">Block specific dates and sessions from patient booking.</p>
                    <Divider class="my-3" />

                    <!-- Add Closure -->
                    <div class="p-4 rounded-xl border border-surface-border bg-surface-hover mb-4">
                        <h4 class="text-xs font-bold mb-3 uppercase tracking-wider text-secondary-color">
                            Block Slot Date
                        </h4>

                        <div class="flex flex-col gap-4">
                            <div class="flex flex-col gap-1.5">
                                <label class="text-xs font-bold text-color">Closure Date</label>
                                <DatePicker
                                    v-model="newClosureDate"
                                    dateFormat="yy-mm-dd"
                                    placeholder="Select Date"
                                    fluid
                                />
                            </div>

                            <div class="flex flex-col gap-1.5">
                                <label class="text-xs font-bold text-color">Closed Sessions</label>
                                <div class="flex gap-2 py-1">
                                    <button
                                        type="button"
                                        class="session-toggle-btn"
                                        :class="{ 'session-toggle-btn--active session-toggle-btn--morning': newClosureSlots.includes('Morning') }"
                                        @click="toggleNewClosureSlot('Morning')"
                                    >
                                        <i class="pi pi-sun"></i>
                                        <span>Morning</span>
                                    </button>
                                    <button
                                        type="button"
                                        class="session-toggle-btn"
                                        :class="{ 'session-toggle-btn--active session-toggle-btn--evening': newClosureSlots.includes('Evening') }"
                                        @click="toggleNewClosureSlot('Evening')"
                                    >
                                        <i class="pi pi-moon"></i>
                                        <span>Evening</span>
                                    </button>
                                </div>
                            </div>

                            <div class="flex flex-col gap-1.5">
                                <label for="closure_reason" class="text-xs font-bold text-color">
                                    Reason / Note <span class="text-secondary-color font-normal">(Optional)</span>
                                </label>
                                <InputText
                                    id="closure_reason"
                                    v-model="newClosureReason"
                                    placeholder="e.g., Diwali holiday, doctor out of town"
                                    maxlength="255"
                                    fluid
                                />
                            </div>

                            <Button
                                label="Add Closure Rule"
                                icon="pi pi-plus"
                                size="small"
                                severity="secondary"
                                class="mt-2 w-full font-semibold"
                                :loading="form.processing"
                                :disabled="!newClosureDate || newClosureSlots.length === 0 || form.processing"
                                @click="addClosure"
                            />
                        </div>
                    </div>
                    <InputError :message="form.errors.clinic_closures" class="mb-3" />

                    <!-- Closure List -->
                    <div class="closures-list-container">
                        <h4 class="text-xs font-bold mb-3 uppercase tracking-wider text-secondary-color">
                            Scheduled Closure Rules
                        </h4>

                        <ul v-if="form.clinic_closures.length > 0" class="closures-list">
                            <li
                                v-for="(closure, index) in form.clinic_closures"
                                :key="closure.date"
                                class="closure-item"
                            >
                                <div class="flex flex-col gap-0.5 min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="font-bold text-sm text-color">{{ formatClosureDateLabel(closure.date) }}</span>
                                        <Tag
                                            v-if="closure.date < todayStr"
                                            value="Past"
                                            severity="secondary"
                                            rounded
                                            class="text-xxs px-2 py-0.5 font-bold"
                                        />
                                    </div>
                                    <span v-if="closure.reason" class="text-xs text-secondary-color">
                                        {{ closure.reason }}
                                    </span>
                                    <div class="flex gap-1 mt-1">
                                        <Tag
                                            v-for="s in closure.slot"
                                            :key="s"
                                            :value="s"
                                            :severity="s === 'Morning' ? 'warn' : 'info'"
                                            rounded
                                            class="text-xxs px-2 py-0.5 font-bold"
                                        />
                                    </div>
                                    <!-- Nested Validation Error Display -->
                                    <InputError :message="form.errors[`clinic_closures.${index}.date`]" />
                                    <InputError :message="form.errors[`clinic_closures.${index}.slot`]" />
                                    <InputError :message="form.errors[`clinic_closures.${index}.reason`]" />
                                </div>
                                <Button
                                    icon="pi pi-trash"
                                    severity="danger"
                                    text
                                    rounded
                                    size="small"
                                    title="Remove active rule (kept in Closure History below)"
                                    @click="removeClosure(index)"
                                />
                            </li>
                        </ul>

                        <div v-else class="closures-empty">
                            <i class="pi pi-calendar-minus text-4xl text-secondary-color opacity-50 mb-2"></i>
                            <p class="text-sm text-secondary-color italic font-medium">No closure dates set</p>
                            <p class="text-xxs text-secondary-color opacity-70 mt-1 max-w-xs">
                                Add closure rules above to block specific calendar days or slots from booking list.
                            </p>
                        </div>
                    </div>
                </article>
            </div>
        </div>

        <!-- Submit Bar for Settings Above -->
        <section class="page-card settings-save-bar">
            <span class="text-xs text-secondary-color">
                Saving updates scheduling rules, session timings, and logs closure changes in history below.
            </span>
            <Button
                label="Save Settings"
                icon="pi pi-save"
                severity="primary"
                class="font-semibold px-4"
                :loading="form.processing"
                @click="submitSettings"
            />
        </section>

        <!-- Clinic Closure History (Permanent Log for Future Reference) -->
        <article class="page-card closure-history-card">
            <div class="closure-history-header">
                <div>
                    <div class="flex items-center gap-2">
                        <h3 class="card-title">Clinic Closure History</h3>
                        <Tag
                            :value="`${props.closureHistory.length} records`"
                            severity="secondary"
                            rounded
                            class="text-xxs px-2 py-0.5 font-bold"
                        />
                    </div>
                    <p class="card-subtitle">
                        Saved log of past, active, and reopened clinic closures for future reference.
                    </p>
                </div>

                <div class="closure-history-stats">
                    <div class="closure-stat-chip">
                        <span>Total Closed</span>
                        <strong>{{ historySummary.total }}</strong>
                    </div>
                    <div class="closure-stat-chip">
                        <span>{{ currentYear }}</span>
                        <strong>{{ historySummary.thisYear }}</strong>
                    </div>
                    <div class="closure-stat-chip">
                        <span>Upcoming</span>
                        <strong>{{ historySummary.upcoming }}</strong>
                    </div>
                    <div class="closure-stat-chip">
                        <span>Full Day</span>
                        <strong>{{ historySummary.fullDay }}</strong>
                    </div>
                </div>
            </div>

            <Divider class="my-3" />

            <div class="closure-history-toolbar">
                <div class="closure-history-pills">
                    <button
                        type="button"
                        class="closure-filter-pill"
                        :class="{ 'is-active': historyStatusFilter === 'all' }"
                        @click="historyStatusFilter = 'all'"
                    >
                        All
                    </button>
                    <button
                        type="button"
                        class="closure-filter-pill"
                        :class="{ 'is-active': historyStatusFilter === 'upcoming' }"
                        @click="historyStatusFilter = 'upcoming'"
                    >
                        Upcoming &amp; Today
                    </button>
                    <button
                        type="button"
                        class="closure-filter-pill"
                        :class="{ 'is-active': historyStatusFilter === 'completed' }"
                        @click="historyStatusFilter = 'completed'"
                    >
                        Past / Closed
                    </button>
                    <button
                        type="button"
                        class="closure-filter-pill"
                        :class="{ 'is-active': historyStatusFilter === 'cancelled' }"
                        @click="historyStatusFilter = 'cancelled'"
                    >
                        Reopened
                    </button>
                </div>

                <div class="closure-history-search-group">
                    <Select
                        v-model="historyYearFilter"
                        :options="historyYearOptions"
                        option-label="label"
                        option-value="value"
                        class="closure-year-select"
                    />
                    <div class="closure-search-field">
                        <AdminSearchInput
                            v-model="historySearch"
                            size="sm"
                            placeholder="Search date or reason..."
                        />
                    </div>
                </div>
            </div>

            <DataTable
                v-if="filteredClosureHistory.length > 0"
                :value="filteredClosureHistory"
                data-key="id"
                :paginator="filteredClosureHistory.length > 10"
                :rows="10"
                striped-rows
                responsive-layout="scroll"
                class="closure-history-datatable"
            >
                <Column header="Closure Date" style="min-width: 8.5rem">
                    <template #body="{ data }">
                        <div class="closure-cell-date">
                            <strong>{{ data.date_label }}</strong>
                            <span>{{ data.day_name }}</span>
                        </div>
                    </template>
                </Column>

                <Column header="Sessions Closed" style="min-width: 7.5rem">
                    <template #body="{ data }">
                        <div class="flex flex-wrap gap-1">
                            <Tag
                                v-if="data.is_full_day"
                                value="Full Day"
                                severity="danger"
                                rounded
                                class="text-xxs px-2 py-0.5 font-bold"
                            />
                            <template v-else>
                                <Tag
                                    v-for="slot in data.slots"
                                    :key="slot"
                                    :value="slot"
                                    :severity="slot === 'Morning' ? 'warn' : 'info'"
                                    rounded
                                    class="text-xxs px-2 py-0.5 font-bold"
                                />
                            </template>
                        </div>
                    </template>
                </Column>

                <Column header="Reason & Type" style="min-width: 10.5rem">
                    <template #body="{ data }">
                        <div class="closure-cell-reason">
                            <span class="closure-type-label">
                                {{
                                    data.closure_type === 'booking_paused'
                                        ? 'Booking Paused'
                                        : 'Scheduled Closure'
                                }}
                            </span>
                            <p v-if="data.reason">{{ data.reason }}</p>
                            <p v-else class="is-muted">No note added</p>
                        </div>
                    </template>
                </Column>

                <Column header="Status" style="min-width: 7rem">
                    <template #body="{ data }">
                        <Tag
                            :value="historyStatusLabel(data.effective_status)"
                            :severity="historyStatusSeverity(data.effective_status)"
                            rounded
                            class="text-xxs px-2 py-0.5 font-bold"
                        />
                    </template>
                </Column>

                <Column header="Recorded" style="min-width: 8.5rem">
                    <template #body="{ data }">
                        <div class="closure-cell-audit">
                            <span>{{ data.recorded_by || 'System' }}</span>
                            <small v-if="data.recorded_at_label">{{
                                data.recorded_at_label
                            }}</small>
                        </div>
                    </template>
                </Column>

                <Column header="Action" style="width: 7rem; text-align: right">
                    <template #body="{ data }">
                        <div
                            v-if="confirmingHistoryDeleteId === data.id"
                            class="closure-inline-confirm"
                        >
                            <span>Delete?</span>
                            <button
                                type="button"
                                class="closure-inline-confirm__yes"
                                :disabled="deletingHistoryId === data.id"
                                @click="deleteClosureHistoryEntry(data.id)"
                            >
                                {{ deletingHistoryId === data.id ? '…' : 'Yes' }}
                            </button>
                            <button
                                type="button"
                                class="closure-inline-confirm__no"
                                :disabled="deletingHistoryId === data.id"
                                @click="confirmingHistoryDeleteId = null"
                            >
                                No
                            </button>
                        </div>
                        <Button
                            v-else
                            icon="pi pi-trash"
                            severity="danger"
                            text
                            rounded
                            size="small"
                            title="Delete from history"
                            @click="confirmingHistoryDeleteId = data.id"
                        />
                    </template>
                </Column>
            </DataTable>

            <div v-else class="closures-empty mt-2">
                <i class="pi pi-history text-4xl text-secondary-color opacity-50 mb-2"></i>
                <p class="text-sm text-secondary-color italic font-medium">
                    {{
                        props.closureHistory.length === 0
                            ? 'No clinic closure history recorded yet'
                            : 'No closure records match your filter'
                    }}
                </p>
                <p class="text-xxs text-secondary-color opacity-70 mt-1 max-w-xs">
                    Whenever you schedule a closure date or pause online booking and save settings, it is stored here automatically.
                </p>
            </div>
        </article>
    </div>
</template>

<style scoped>
.booking-settings-page {
    gap: 1.25rem;
}

.booking-settings-page :deep(.page-card) {
    border-radius: var(--mc-radius-card, 20px);
    background-color: var(--mc-glass-bg);
    background-image: var(--mc-glass-sheen);
    border: 1px solid var(--mc-glass-border);
    box-shadow: var(--mc-glass-shadow);
}

.settings-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 1.25rem;
}

@media (min-width: 1024px) {
    .settings-grid {
        grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr);
    }
}

.settings-column {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
    min-width: 0;
}

.card-title {
    font-size: 1.05rem;
    font-weight: 700;
    letter-spacing: -0.015em;
    color: var(--mc-ink, var(--text-color));
}

.card-subtitle {
    font-size: 0.82rem;
    color: var(--mc-ink-2, var(--text-secondary-color));
    margin-top: 0.22rem;
    line-height: 1.42;
}

/* Premium Settings Toggle Cards */
.premium-toggle-card {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 1.05rem 1.15rem;
    border: 1px solid var(--mc-line, var(--surface-border));
    border-radius: 14px;
    background: var(--mc-glass-bg-subtle, var(--surface-card));
    cursor: pointer;
    transition: border-color 0.18s ease, background-color 0.18s ease;
}

.premium-toggle-card:hover {
    border-color: var(--mc-brand, var(--primary-color));
    background: var(--mc-subtle, var(--surface-hover));
}

.premium-toggle-card--active {
    border-color: var(--mc-brand-border, var(--primary-color));
    background: color-mix(in srgb, var(--mc-brand) 6%, var(--mc-surface));
}

.toggle-card-label {
    font-size: 0.92rem;
    font-weight: 700;
    color: var(--mc-ink, var(--text-color));
}

.toggle-card-description {
    font-size: 0.78rem;
    color: var(--mc-ink-2, var(--text-secondary-color));
    line-height: 1.42;
    margin-top: 0.15rem;
}

/* Custom Switch styling */
.custom-switch {
    width: 44px;
    height: 24px;
    background: var(--surface-border);
    border-radius: 99px;
    position: relative;
    flex-shrink: 0;
    transition: background-color 0.25s ease;
}

.premium-toggle-card--active .custom-switch {
    background: var(--primary-color);
}

.custom-switch-slider {
    width: 18px;
    height: 18px;
    background: #fff;
    border-radius: 50%;
    position: absolute;
    top: 3px;
    left: 3px;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.15);
    transition: transform 0.25s cubic-bezier(0.4, 0, 0.2, 1);
}

.premium-toggle-card--active .custom-switch-slider {
    transform: translateX(20px);
}

/* Custom Session Cards */
.session-card {
    border-radius: 14px;
    overflow: hidden;
    border-color: var(--mc-line, var(--surface-border));
    background: var(--mc-glass-bg-subtle, var(--surface-card));
}

.session-card-header {
    padding: 0.85rem 1rem;
    background: var(--mc-subtle, var(--surface-hover));
    border-bottom: 1px solid var(--mc-line, var(--surface-border));
}

.session-card--morning {
    border-top: 4px solid #f59e0b;
}

.session-card--evening {
    border-top: 4px solid #6366f1;
}

.session-card-body {
    padding: 1.25rem 1rem;
}

/* Text & Date Inputs */
.custom-time-input,
.custom-date-input {
    width: 100%;
    padding: 0.58rem 0.88rem;
    font-size: 0.875rem;
    font-weight: 500;
    background: var(--mc-input-bg, var(--surface-input));
    border: 1px solid var(--mc-input-border, var(--surface-border));
    border-radius: 12px;
    color: var(--mc-ink, var(--text-color));
    outline: none;
    box-shadow: 0 1px 2px rgba(15, 23, 26, 0.04);
    transition: border-color 0.16s ease, box-shadow 0.16s ease;
}

.custom-time-input:focus,
.custom-date-input:focus {
    border-color: var(--mc-brand, var(--primary-color));
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--mc-brand) 16%, transparent);
}

/* Custom Session Toggle Buttons in closures */
.session-toggle-btn {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.52rem 1.1rem;
    border: 1px solid var(--mc-input-border, var(--surface-border));
    border-radius: 999px;
    background: var(--mc-input-bg, var(--surface-card));
    font-size: 0.84rem;
    font-weight: 700;
    cursor: pointer;
    color: var(--mc-ink, var(--text-color)) !important;
    transition: all 0.18s ease;
}

.session-toggle-btn i,
.session-toggle-btn span {
    color: var(--text-color) !important;
}

.session-toggle-btn:hover {
    background: var(--surface-hover);
    border-color: var(--primary-color);
}

.session-toggle-btn--active {
    color: #fff !important;
}

.session-toggle-btn--active.session-toggle-btn--morning {
    background: #f59e0b !important;
    border-color: #f59e0b !important;
}

.session-toggle-btn--active.session-toggle-btn--evening {
    background: #6366f1 !important;
    border-color: #6366f1 !important;
}

.session-toggle-btn--active i,
.session-toggle-btn--active span {
    color: #fff !important;
}

.text-amber-500 {
    color: #f59e0b !important;
}

.text-indigo-500 {
    color: #6366f1 !important;
}

/* Closures list styling */
.closures-list-container {
    flex: 1;
    display: flex;
    flex-direction: column;
    margin-top: 0.5rem;
}

.closures-list {
    list-style: none;
    padding: 0;
    margin: 0;
    display: grid;
    gap: 0.5rem;
    max-height: 260px;
    overflow-y: auto;
}

.closure-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0.8rem 1rem;
    background: var(--mc-glass-bg-subtle, var(--surface-hover));
    border: 1px solid var(--mc-line, var(--surface-border));
    border-radius: 14px;
    transition: background-color 0.15s;
}

.closure-item:hover {
    background: color-mix(in srgb, var(--mc-brand) 4%, var(--mc-subtle));
}

.closures-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 3rem 1.5rem;
    border: 1.5px dashed var(--mc-line-strong, var(--surface-border));
    border-radius: 14px;
    text-align: center;
}

.height-matching-card {
    height: 100%;
    display: flex;
    flex-direction: column;
}

.text-xxs {
    font-size: 0.7rem;
}

/* Custom Spacing & Flexbox Utilities */
.flex {
    display: flex;
}

.flex-col {
    display: flex;
    flex-direction: column;
}

.flex-wrap {
    flex-wrap: wrap;
}

.items-center {
    align-items: center;
}

.justify-between {
    justify-content: space-between;
}

.justify-end {
    justify-content: flex-end;
}

.w-full {
    width: 100%;
}

.w-48 {
    width: 12rem;
}

.booking-window-input {
    width: 11rem;
    flex-shrink: 0;
}

.booking-window-input :deep(.p-inputnumber-input) {
    text-align: center;
    font-weight: 700;
    border-radius: 0;
}

.booking-window-input :deep(.p-inputnumber-button) {
    width: 2.5rem;
}

.gap-0\.5 {
    gap: 0.125rem;
}

.gap-1 {
    gap: 0.25rem;
}

.gap-1\.5 {
    gap: 0.375rem;
}

.gap-2 {
    gap: 0.5rem;
}

.gap-3 {
    gap: 0.75rem;
}

.gap-4 {
    gap: 1rem;
}

.gap-6 {
    gap: 1.5rem;
}

.mt-1 {
    margin-top: 0.25rem;
}

.mt-2 {
    margin-top: 0.5rem;
}

.mt-4 {
    margin-top: 1rem;
}

.mb-3 {
    margin-bottom: 0.75rem;
}

.mb-4 {
    margin-bottom: 1rem;
}

.my-3 {
    margin-top: 0.75rem;
    margin-bottom: 0.75rem;
}

.-mt-1 {
    margin-top: -0.25rem;
}

.pr-4 {
    padding-right: 1rem;
}

.py-1 {
    padding-top: 0.25rem;
    padding-bottom: 0.25rem;
}

.p-4 {
    padding: 1rem;
}

.grid {
    display: grid;
}

.grid-cols-1 {
    grid-template-columns: 1fr;
}

.rounded-xl {
    border-radius: 0.75rem;
}

.border {
    border-width: 1px;
}

.border-surface-border {
    border-color: var(--surface-border);
}

.bg-surface-card {
    background-color: var(--surface-card);
}

.bg-surface-hover {
    background-color: var(--surface-hover);
}

.text-sm {
    font-size: 0.875rem;
}

.text-xs {
    font-size: 0.75rem;
}

.font-semibold {
    font-weight: 600;
}

.font-bold {
    font-weight: 700;
}

.text-color {
    color: var(--text-color);
}

.text-secondary-color {
    color: var(--text-secondary-color);
}

.uppercase {
    text-transform: uppercase;
}

.tracking-wider {
    letter-spacing: 0.05em;
}

.italic {
    font-style: italic;
}

.opacity-50 {
    opacity: 0.5;
}

.opacity-70 {
    opacity: 0.7;
}

.max-w-xs {
    max-width: 20rem;
}

@media (min-width: 768px) {
    .md\:grid-cols-2 {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

.day-toggle-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 38px;
    height: 38px;
    border-radius: 50%;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-color);
    font-size: 0.85rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.2s ease;
}

.day-toggle-btn:hover {
    border-color: var(--primary-color);
    background: var(--surface-hover);
}

.day-toggle-btn--active {
    background: var(--primary-color) !important;
    border-color: var(--primary-color) !important;
    color: #fff !important;
}

/* Clinic Closure History Card */
.settings-save-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
}

.closure-history-card {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.closure-history-datatable :deep(.p-datatable-table-container) {
    border: 1px solid var(--surface-border);
    border-radius: 8px;
}

.closure-search-field {
    width: 14rem;
}

.closure-search-field :deep(.p-inputtext) {
    width: 100%;
}

.closure-history-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
}

.closure-history-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.5rem;
    height: 1.5rem;
    padding: 0 0.45rem;
    border-radius: 999px;
    background: color-mix(in srgb, var(--primary-color) 14%, var(--surface-card));
    color: var(--primary-color);
    font-size: 0.76rem;
    font-weight: 700;
}

.closure-history-stats {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    flex-wrap: wrap;
}

.closure-stat-chip {
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
    min-width: 5.5rem;
    padding: 0.45rem 0.75rem;
    border: 1px solid var(--surface-border);
    border-radius: 10px;
    background: var(--surface-hover);
}

.closure-stat-chip span {
    font-size: 0.68rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--text-secondary-color);
}

.closure-stat-chip strong {
    font-size: 1rem;
    font-weight: 800;
    color: var(--text-color);
    font-variant-numeric: tabular-nums;
}

.closure-history-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.closure-history-pills {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    flex-wrap: wrap;
}

.closure-filter-pill {
    padding: 0.38rem 0.78rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-secondary-color);
    font-family: inherit;
    font-size: 0.78rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s ease;
}

.closure-filter-pill:hover {
    border-color: var(--primary-color);
    color: var(--text-color);
}

.closure-filter-pill.is-active {
    background: var(--primary-color);
    border-color: var(--primary-color);
    color: #ffffff;
}

.closure-history-search-group {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.closure-year-select {
    width: 8.5rem;
}

.closure-search-input {
    width: 14rem;
}

.closure-history-table-wrap {
    width: 100%;
    overflow-x: auto;
    border: 1px solid var(--surface-border);
    border-radius: 10px;
}

.closure-history-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.84rem;
}

.closure-history-table th {
    text-align: left;
    padding: 0.7rem 0.9rem;
    background: var(--surface-hover);
    border-bottom: 1px solid var(--surface-border);
    color: var(--text-secondary-color);
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    white-space: nowrap;
}

.closure-history-table td {
    padding: 0.75rem 0.9rem;
    border-bottom: 1px solid color-mix(in srgb, var(--surface-border) 65%, transparent);
    vertical-align: middle;
}

.closure-history-table tbody tr:last-child td {
    border-bottom: none;
}

.closure-history-table tbody tr.is-cancelled {
    opacity: 0.72;
}

.closure-cell-date {
    display: flex;
    flex-direction: column;
    gap: 0.08rem;
    white-space: nowrap;
}

.closure-cell-date strong {
    color: var(--text-color);
    font-weight: 700;
}

.closure-cell-date span {
    font-size: 0.74rem;
    color: var(--text-secondary-color);
}

.closure-cell-reason {
    display: flex;
    flex-direction: column;
    gap: 0.12rem;
    min-width: 11rem;
}

.closure-type-label {
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--text-secondary-color);
}

.closure-cell-reason p {
    margin: 0;
    color: var(--text-color);
    font-size: 0.82rem;
}

.closure-cell-reason p.is-muted {
    color: var(--text-secondary-color);
    font-style: italic;
}

.closure-cell-audit {
    display: flex;
    flex-direction: column;
    gap: 0.08rem;
    white-space: nowrap;
}

.closure-cell-audit span {
    font-weight: 600;
    color: var(--text-color);
    font-size: 0.8rem;
}

.closure-cell-audit small {
    color: var(--text-secondary-color);
    font-size: 0.72rem;
}

.closure-inline-confirm {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    font-size: 0.74rem;
    font-weight: 700;
    color: var(--p-red-600);
}

.closure-inline-confirm__yes,
.closure-inline-confirm__no {
    border: none;
    border-radius: 5px;
    padding: 0.22rem 0.5rem;
    font-family: inherit;
    font-size: 0.72rem;
    font-weight: 700;
    cursor: pointer;
}

.closure-inline-confirm__yes {
    background: var(--p-red-500);
    color: #ffffff;
}

.closure-inline-confirm__no {
    background: var(--surface-hover);
    color: var(--text-color);
}

.text-right {
    text-align: right;
}

.min-w-0 {
    min-width: 0;
}

.font-normal {
    font-weight: 400;
}

/* Admin-Only Completed Appointment Delete PIN Card */
.delete-pin-card {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1.25rem 1.5rem;
    flex-wrap: wrap;
    padding: 1.15rem 1.35rem;
    border-left: 4px solid var(--p-red-500, #ef4444);
}

.delete-pin-card__info {
    display: flex;
    align-items: center;
    gap: 0.9rem;
    flex: 1 1 24rem;
    min-width: 0;
}

.delete-pin-card__icon {
    width: 2.75rem;
    height: 2.75rem;
    border-radius: 10px;
    background: color-mix(in srgb, #ef4444 12%, var(--surface-card));
    border: 1px solid color-mix(in srgb, #ef4444 22%, var(--surface-border));
    color: #dc2626;
    display: grid;
    place-items: center;
    font-size: 1.15rem;
    flex-shrink: 0;
}

.delete-pin-card__copy {
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
    min-width: 0;
}

.delete-pin-card__title-row {
    display: flex;
    align-items: center;
    gap: 0.5rem 0.65rem;
    flex-wrap: wrap;
}

.delete-pin-card__title {
    margin: 0;
    font-size: 1.05rem;
    font-weight: 700;
    line-height: 1.25;
    color: var(--text-color);
}

.delete-pin-card__badges {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    flex-wrap: wrap;
}

.delete-pin-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    height: 1.5rem;
    padding: 0 0.6rem;
    border-radius: 999px;
    font-size: 0.7rem;
    font-weight: 700;
    line-height: 1;
    white-space: nowrap;
}

.delete-pin-badge i {
    font-size: 0.68rem;
}

.delete-pin-badge--admin {
    background: color-mix(in srgb, #ef4444 12%, var(--surface-card));
    border: 1px solid color-mix(in srgb, #ef4444 26%, transparent);
    color: #dc2626;
}

.delete-pin-badge--date {
    background: color-mix(in srgb, var(--primary-color) 11%, var(--surface-card));
    border: 1px solid color-mix(in srgb, var(--primary-color) 24%, transparent);
    color: var(--primary-color);
}

.delete-pin-card__subtitle {
    margin: 0;
    font-size: 0.82rem;
    line-height: 1.45;
    color: var(--text-secondary-color);
}

.walkin-pin-derived-row {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    margin-top: 0.2rem;
    padding: 0.25rem 0.6rem;
    border-radius: 8px;
    align-self: flex-start;
    background: color-mix(in srgb, var(--primary-color) 8%, var(--surface-card));
    border: 1px solid color-mix(in srgb, var(--primary-color) 20%, transparent);
    color: var(--primary-color);
    font-size: 0.76rem;
    font-weight: 600;
    line-height: 1.3;
}

.walkin-pin-derived-row i {
    font-size: 0.78rem;
}

.walkin-pin-derived-row strong {
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-weight: 800;
    letter-spacing: 0.08em;
    margin-left: 0.15rem;
}

.walkin-pin-derived-row small {
    color: var(--text-secondary-color);
    font-weight: 500;
    font-size: 0.72rem;
}

.delete-pin-card__controls {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.delete-pin-vault {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.3rem;
    border-radius: 11px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    transition:
        border-color 0.18s ease,
        background-color 0.18s ease;
}

.delete-pin-vault.is-revealed {
    border-color: color-mix(in srgb, var(--primary-color) 42%, var(--surface-border));
    background: color-mix(in srgb, var(--primary-color) 4%, var(--surface-ground));
}

.delete-pin-digits {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
}

.delete-pin-digit {
    width: 2.15rem;
    height: 2.25rem;
    border-radius: 7px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    display: grid;
    place-items: center;
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 1.15rem;
    font-weight: 800;
    color: var(--text-color);
    line-height: 1;
    user-select: none;
}

.delete-pin-digit.is-masked {
    font-size: 1.35rem;
    color: var(--text-secondary-color);
}

.delete-pin-eye-btn {
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 7px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-secondary-color);
    display: grid;
    place-items: center;
    font-size: 0.95rem;
    cursor: pointer;
    transition:
        color 0.15s ease,
        border-color 0.15s ease,
        background-color 0.15s ease;
}

.delete-pin-eye-btn:hover {
    color: var(--text-color);
    border-color: var(--primary-color);
}

.delete-pin-eye-btn.is-active {
    color: var(--primary-color);
    border-color: color-mix(in srgb, var(--primary-color) 45%, var(--surface-border));
    background: color-mix(in srgb, var(--primary-color) 10%, var(--surface-card));
}

.delete-pin-actions {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
}

.delete-pin-action-btn {
    width: auto !important;
    white-space: nowrap;
}

@media (max-width: 768px) {
    .delete-pin-card {
        padding: 1rem;
        align-items: flex-start;
    }

    .delete-pin-card__info {
        align-items: flex-start;
    }

    .delete-pin-card__controls {
        width: 100%;
        justify-content: space-between;
    }

    .closure-history-stats {
        width: 100%;
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .closure-history-search-group {
        width: 100%;
    }

    .closure-year-select,
    .closure-search-field,
    .closure-search-input {
        width: 100%;
        flex: 1 1 100%;
    }

    .settings-save-bar {
        flex-direction: column;
        align-items: stretch;
        gap: 0.75rem;
    }
}

</style>
