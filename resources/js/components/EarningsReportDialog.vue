<script setup lang="ts">
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import DatePicker from 'primevue/datepicker';
import Dialog from 'primevue/dialog';
import Select from 'primevue/select';
import { computed, ref, watch } from 'vue';
import { getIstDateString } from '@/lib/ist';

export type EarningsReportGeneratePayload = {
    dateFrom: string;
    dateTo: string;
    session: string | null;
    fulfillment: string | null;
    includeActiveFilters: boolean;
};

type Props = {
    visible: boolean;
    reportTitle: string;
    reportSubtitle?: string;
    initialDateFrom?: string | null;
    initialDateTo?: string | null;
    initialDatePreset?: string | null;
    showSessionFilter?: boolean;
    initialSession?: string | null;
    showFulfillmentFilter?: boolean;
    initialFulfillment?: string | null;
    activeFilterLabels?: string[];
};

const props = withDefaults(defineProps<Props>(), {
    reportSubtitle:
        'Select a date range to open a print-ready A4 earnings report that you can print or save as PDF.',
    initialDateFrom: null,
    initialDateTo: null,
    initialDatePreset: null,
    showSessionFilter: false,
    initialSession: null,
    showFulfillmentFilter: false,
    initialFulfillment: null,
    activeFilterLabels: () => [],
});

const emit = defineEmits<{
    (event: 'update:visible', value: boolean): void;
    (event: 'generate', payload: EarningsReportGeneratePayload): void;
}>();

const dateFrom = ref<Date | null>(null);
const dateTo = ref<Date | null>(null);
const activePreset = ref<string | null>(null);
const selectedSession = ref<string | null>(null);
const selectedFulfillment = ref<string | null>(null);
const includeActiveFilters = ref<boolean>(true);

const sessionOptions = [
    { label: 'All Sessions (Morning + Evening)', value: null },
    { label: 'Morning Session Only', value: 'Morning' },
    { label: 'Evening Session Only', value: 'Evening' },
];

const fulfillmentOptions = [
    { label: 'All Modes (Pickup + Courier)', value: null },
    { label: 'Clinic Pickup Only', value: 'pickup' },
    { label: 'Courier Delivery Only', value: 'courier' },
];

const presets = [
    { label: 'Today', value: 'today' },
    { label: 'Yesterday', value: 'yesterday' },
    { label: 'This Week', value: 'this_week' },
    { label: 'Last 7 Days', value: 'last_7_days' },
    { label: 'This Month', value: 'this_month' },
    { label: 'Last 30 Days', value: 'last_30_days' },
];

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

function toIsoDate(date: Date | null): string {
    if (!date) {
        return getIstDateString();
    }

    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
}

function resolvePresetDates(preset: string): { from: Date; to: Date } {
    const today = parseIsoDate(getIstDateString()) ?? new Date();
    const start = new Date(today.getTime());
    const end = new Date(today.getTime());

    if (preset === 'yesterday') {
        start.setDate(start.getDate() - 1);
        end.setDate(end.getDate() - 1);
    } else if (preset === 'this_week') {
        const dayOfWeek = start.getDay();
        const diffToMonday = dayOfWeek === 0 ? 6 : dayOfWeek - 1;
        start.setDate(start.getDate() - diffToMonday);
        end.setTime(start.getTime());
        end.setDate(end.getDate() + 6);
    } else if (preset === 'last_7_days') {
        start.setDate(start.getDate() - 6);
    } else if (preset === 'this_month') {
        start.setDate(1);
        end.setMonth(end.getMonth() + 1, 0);
    } else if (preset === 'last_30_days') {
        start.setDate(start.getDate() - 29);
    }

    return { from: start, to: end };
}

function applyPreset(preset: string): void {
    const { from, to } = resolvePresetDates(preset);
    dateFrom.value = from;
    dateTo.value = to;
    activePreset.value = preset;
}

function handleManualDateChange(): void {
    activePreset.value = null;

    if (dateFrom.value && dateTo.value && dateTo.value < dateFrom.value) {
        dateTo.value = new Date(dateFrom.value.getTime());
    }
}

function initializeFromProps(): void {
    const parsedFrom = parseIsoDate(props.initialDateFrom);
    const parsedTo = parseIsoDate(props.initialDateTo);

    if (parsedFrom && parsedTo) {
        dateFrom.value = parsedFrom;
        dateTo.value = parsedTo;
        activePreset.value = null;
    } else if (parsedFrom) {
        dateFrom.value = parsedFrom;
        dateTo.value = new Date(parsedFrom.getTime());
        activePreset.value = null;
    } else if (parsedTo) {
        dateFrom.value = new Date(parsedTo.getTime());
        dateTo.value = parsedTo;
        activePreset.value = null;
    } else if (
        props.initialDatePreset &&
        presets.some((item) => item.value === props.initialDatePreset)
    ) {
        applyPreset(props.initialDatePreset);
    } else {
        applyPreset('this_month');
    }

    selectedSession.value = props.initialSession ?? null;
    selectedFulfillment.value = props.initialFulfillment ?? null;
    includeActiveFilters.value = props.activeFilterLabels.length > 0;
}

watch(
    () => props.visible,
    (isVisible) => {
        if (isVisible) {
            initializeFromProps();
        }
    },
    { immediate: true },
);

const canGenerate = computed<boolean>(() =>
    Boolean(dateFrom.value && dateTo.value),
);

function handleClose(): void {
    emit('update:visible', false);
}

function handleSubmit(): void {
    if (!dateFrom.value || !dateTo.value) {
        return;
    }

    let fromIso = toIsoDate(dateFrom.value);
    let toIso = toIsoDate(dateTo.value);

    if (fromIso > toIso) {
        [fromIso, toIso] = [toIso, fromIso];
    }

    emit('generate', {
        dateFrom: fromIso,
        dateTo: toIso,
        session: props.showSessionFilter ? selectedSession.value : null,
        fulfillment: props.showFulfillmentFilter
            ? selectedFulfillment.value
            : null,
        includeActiveFilters: includeActiveFilters.value,
    });
    emit('update:visible', false);
}
</script>

<template>
    <Dialog
        :visible="props.visible"
        modal
        :draggable="false"
        :header="props.reportTitle"
        :style="{ width: '34rem', maxWidth: '94vw' }"
        @update:visible="(val: boolean) => emit('update:visible', val)"
    >
        <div class="report-dialog-body">
            <p class="report-dialog-subtitle">
                {{ props.reportSubtitle }}
            </p>

            <div class="report-presets">
                <span class="report-section-label">Quick Date Range</span>
                <div class="report-preset-pills">
                    <button
                        v-for="preset in presets"
                        :key="preset.value"
                        type="button"
                        class="report-preset-pill"
                        :class="{ 'is-active': activePreset === preset.value }"
                        @click="applyPreset(preset.value)"
                    >
                        {{ preset.label }}
                    </button>
                </div>
            </div>

            <div class="report-date-grid">
                <div class="report-field">
                    <label for="earnings-report-from" class="report-field-label"
                        >From Date</label
                    >
                    <DatePicker
                        v-model="dateFrom"
                        input-id="earnings-report-from"
                        date-format="dd M yy"
                        show-icon
                        fluid
                        placeholder="Select start date"
                        @update:model-value="handleManualDateChange"
                    />
                </div>

                <div class="report-field">
                    <label for="earnings-report-to" class="report-field-label"
                        >To Date</label
                    >
                    <DatePicker
                        v-model="dateTo"
                        input-id="earnings-report-to"
                        date-format="dd M yy"
                        show-icon
                        fluid
                        :min-date="dateFrom ?? undefined"
                        placeholder="Select end date"
                        @update:model-value="handleManualDateChange"
                    />
                </div>
            </div>

            <div v-if="props.showSessionFilter" class="report-field">
                <label for="earnings-report-session" class="report-field-label"
                    >Session</label
                >
                <Select
                    v-model="selectedSession"
                    input-id="earnings-report-session"
                    :options="sessionOptions"
                    option-label="label"
                    option-value="value"
                    fluid
                />
            </div>

            <div v-if="props.showFulfillmentFilter" class="report-field">
                <label
                    for="earnings-report-fulfillment"
                    class="report-field-label"
                    >Fulfillment Mode</label
                >
                <Select
                    v-model="selectedFulfillment"
                    input-id="earnings-report-fulfillment"
                    :options="fulfillmentOptions"
                    option-label="label"
                    option-value="value"
                    fluid
                />
            </div>

            <div
                v-if="props.activeFilterLabels.length > 0"
                class="report-filter-box"
            >
                <label class="report-checkbox-row">
                    <Checkbox v-model="includeActiveFilters" binary />
                    <span>Include current table filters in report</span>
                </label>
                <div class="report-filter-chips">
                    <span
                        v-for="label in props.activeFilterLabels"
                        :key="label"
                        class="report-filter-chip"
                    >
                        {{ label }}
                    </span>
                </div>
            </div>

            <div class="report-tip">
                <i class="pi pi-file-pdf"></i>
                <span>
                    Opens a clean A4 earnings summary with patient list and
                    totals. Click <strong>Print / Save PDF</strong> on the next
                    screen to print or save as PDF.
                </span>
            </div>
        </div>

        <template #footer>
            <div class="report-dialog-footer">
                <Button
                    label="Cancel"
                    severity="secondary"
                    outlined
                    size="small"
                    @click="handleClose"
                />
                <Button
                    label="Open Print / PDF Report"
                    icon="pi pi-print"
                    severity="primary"
                    size="small"
                    :disabled="!canGenerate"
                    @click="handleSubmit"
                />
            </div>
        </template>
    </Dialog>
</template>

<style scoped>
.report-dialog-body {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.report-dialog-subtitle {
    margin: 0;
    font-size: 0.86rem;
    line-height: 1.5;
    color: var(--text-color-secondary);
}

.report-presets {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
}

.report-section-label,
.report-field-label {
    font-size: 0.78rem;
    font-weight: 700;
    color: var(--text-color);
}

.report-preset-pills {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
}

.report-preset-pill {
    padding: 0.34rem 0.72rem;
    border-radius: 9999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    color: var(--text-color-secondary);
    font-family: inherit;
    font-size: 0.78rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s ease;
}

.report-preset-pill:hover {
    border-color: var(--p-primary-400);
    color: var(--p-primary-700);
}

.report-preset-pill.is-active {
    background: color-mix(in srgb, var(--p-primary-500) 14%, transparent);
    border-color: var(--p-primary-500);
    color: var(--p-primary-700);
}

.report-date-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.75rem;
}

.report-field {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
}

.report-filter-box {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    padding: 0.75rem 0.85rem;
    border-radius: 8px;
    background: var(--surface-ground);
    border: 1px solid var(--surface-border);
}

.report-checkbox-row {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.83rem;
    font-weight: 600;
    color: var(--text-color);
    cursor: pointer;
}

.report-filter-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
}

.report-filter-chip {
    padding: 0.16rem 0.55rem;
    border-radius: 9999px;
    background: var(--surface-card);
    border: 1px solid var(--surface-border);
    font-size: 0.74rem;
    font-weight: 600;
    color: var(--text-color-secondary);
}

.report-tip {
    display: flex;
    align-items: flex-start;
    gap: 0.55rem;
    padding: 0.7rem 0.85rem;
    border-radius: 8px;
    background: color-mix(in srgb, var(--p-primary-500) 8%, transparent);
    border: 1px solid color-mix(in srgb, var(--p-primary-500) 20%, transparent);
    font-size: 0.8rem;
    line-height: 1.45;
    color: var(--p-primary-800);
}

.report-tip i {
    margin-top: 0.12rem;
    color: var(--p-primary-600);
    font-size: 0.95rem;
}

.report-dialog-footer {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.5rem;
}

@media (max-width: 520px) {
    .report-date-grid {
        grid-template-columns: 1fr;
    }
}
</style>
