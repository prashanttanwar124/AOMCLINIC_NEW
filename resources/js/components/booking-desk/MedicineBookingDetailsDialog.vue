<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import AutoComplete from 'primevue/autocomplete';
import Avatar from 'primevue/avatar';
import Button from 'primevue/button';
import DatePicker from 'primevue/datepicker';
import Dialog from 'primevue/dialog';
import Divider from 'primevue/divider';
import InputNumber from 'primevue/inputnumber';
import InputText from 'primevue/inputtext';
import Tag from 'primevue/tag';
import Textarea from 'primevue/textarea';
import { useToast } from 'primevue/usetoast';
import { computed, nextTick, reactive, ref, watch } from 'vue';
import AdminScroller from '@/components/AdminScroller.vue';
import type {
    ClinicalHistoryEntry,
    ClinicalHistoryMedicine,
    DeskMedicineBooking,
} from '@/components/booking-desk/types';
import CollectBalanceDialog from '@/components/CollectBalanceDialog.vue';
import http, { pushToast } from '@/lib/http';
import { getImprovementMeta } from '@/lib/improvement';
import { courierParcels, medicineTracking } from '@/routes/admin';
import {
    details as detailsBookingAction,
    receipt as receiptBookingAction,
    update as updateBookingAction,
} from '@/routes/admin/medicine-bookings';
import { search as searchMedicinesRoute } from '@/routes/admin/medicines';

type DispensedMedicine = {
    name: string;
    category: string;
    size: string;
    quantity: number;
};

type MedicineSearchOption = {
    id: string;
    label: string;
    name: string;
    category: string;
    sizeName: string;
    stock: number;
};

type SectionKey = 'prescription' | 'request' | 'delivery';

type FormSection = {
    key: SectionKey;
    title: string;
    icon: string;
    errorKeys: string[];
};

const FORM_SECTIONS: FormSection[] = [
    {
        key: 'prescription',
        title: 'Prescription & Plan',
        icon: 'pi pi-clipboard',
        errorKeys: [
            'medicines',
            'days_prescription',
            'follow_up_date',
            'amount',
            'medication_instructions',
        ],
    },
    {
        key: 'request',
        title: 'Request & Progress',
        icon: 'pi pi-comment',
        errorKeys: [],
    },
    {
        key: 'delivery',
        title: 'Delivery & Notes',
        icon: 'pi pi-truck',
        errorKeys: ['delivery_address', 'staff_notes'],
    },
];

const PRESET_DAYS = [4, 15, 30];

const props = defineProps<{
    visible: boolean;
    booking: DeskMedicineBooking | null;
    clinicToday: string;
    hasTodayAppointment?: boolean;
}>();

const emit = defineEmits<{
    (event: 'update:visible', value: boolean): void;
    (event: 'saved'): void;
    (event: 'balance-settled'): void;
}>();

const balanceDialogVisible = ref(false);

const toast = useToast();

const dialogVisible = computed({
    get: () => props.visible,
    set: (value: boolean) => emit('update:visible', value),
});

const formScrollerRef = ref<InstanceType<typeof AdminScroller> | null>(null);
const historyScrollerRef = ref<InstanceType<typeof AdminScroller> | null>(null);
const activeSectionIndex = ref(0);
const activeSection = computed<FormSection>(
    () => FORM_SECTIONS[activeSectionIndex.value] ?? FORM_SECTIONS[0],
);

const isLoadingDetails = ref(false);
const loadError = ref<string | null>(null);
const detailedBooking = ref<DeskMedicineBooking | null>(null);
const patientHistory = ref<ClinicalHistoryEntry[]>([]);
const effectiveToday = ref(props.clinicToday);
const historyOpen = ref(true);
const historySearch = ref('');
const historyFilter = ref<
    'all' | 'appointment' | 'medicine_booking' | 'parcel'
>('all');
const confirmCancelStep = ref(false);

let fetchToken = 0;

const quickAddValue = ref<MedicineSearchOption | string | null>(null);
const medicineSuggestions = ref<MedicineSearchOption[]>([]);

const dispenseForm = reactive<{
    medicines: DispensedMedicine[];
    days_prescription: number | null;
    follow_up_date: string;
    follow_up_reminder_blocked: boolean;
    amount: number | null;
    medication_instructions: string;
    delivery_address: string;
    staff_notes: string;
    processing: boolean;
    errors: Record<string, string>;
}>({
    medicines: [],
    days_prescription: null,
    follow_up_date: '',
    follow_up_reminder_blocked: false,
    amount: null,
    medication_instructions: '',
    delivery_address: '',
    staff_notes: '',
    processing: false,
    errors: {},
});

const activeBooking = computed<DeskMedicineBooking | null>(
    () => detailedBooking.value ?? props.booking,
);

const effectiveDueAmount = computed<number>(() =>
    Math.max(
        Number(activeBooking.value?.patientBalanceDue ?? 0),
        Number(activeBooking.value?.balanceDue ?? 0),
    ),
);

function formatDueCurrency(amount: number): string {
    return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency: 'INR',
        maximumFractionDigits: amount % 1 === 0 ? 0 : 2,
    }).format(amount);
}

function onBalanceSettled(): void {
    if (activeBooking.value?.id) {
        void loadBookingDetails(activeBooking.value.id);
    }

    emit('balance-settled');
}

const improvementMeta = computed(() =>
    getImprovementMeta(activeBooking.value?.improvementPercentage),
);

const latestPrescriptionEntry = computed<ClinicalHistoryEntry | null>(
    () =>
        patientHistory.value.find((entry) => entry.medicines.length > 0) ??
        null,
);

const historyCounts = computed(() => {
    let appointment = 0;
    let medicineBooking = 0;
    let parcel = 0;

    for (const entry of patientHistory.value) {
        if (entry.source === 'appointment') {
            appointment += 1;
        } else if (entry.source === 'medicine_booking') {
            medicineBooking += 1;
        } else if (entry.source === 'parcel') {
            parcel += 1;
        }
    }

    return {
        all: patientHistory.value.length,
        appointment,
        medicine_booking: medicineBooking,
        parcel,
    };
});

const filteredHistory = computed(() => {
    const query = historySearch.value.trim().toLowerCase();

    return patientHistory.value.filter((entry) => {
        if (
            historyFilter.value !== 'all' &&
            entry.source !== historyFilter.value
        ) {
            return false;
        }

        if (!query) {
            return true;
        }

        const haystack = [
            entry.dateLabel,
            entry.badge,
            entry.diagnosis ?? '',
            entry.treatment ?? '',
            entry.instructions ?? '',
            ...entry.complaints.map((c) => `${c.label} ${c.text}`),
            ...entry.medicines.map((m) => m.label),
        ]
            .join(' ')
            .toLowerCase();

        return haystack.includes(query);
    });
});

const totalMedicineUnits = computed(() =>
    dispenseForm.medicines.reduce(
        (sum, med) => sum + Math.max(1, Number(med.quantity || 1)),
        0,
    ),
);

function formatDate(dateStr: string): string {
    const parsed = parseIsoDate(dateStr);

    if (!parsed) {
        return dateStr;
    }

    return new Intl.DateTimeFormat('en-US', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }).format(parsed);
}

function formatValue(value: string | number | null | undefined): string {
    if (value === null || value === undefined || value === '') {
        return 'Not recorded';
    }

    return String(value);
}

function formatCurrency(val: string | number | null | undefined): string {
    if (val === null || val === undefined || val === '') {
        return 'Not set';
    }

    const num = Number(val);

    return Number.isNaN(num) ? `₹${val}` : `₹${num.toLocaleString('en-IN')}`;
}

const patientSummary = computed(() => {
    const current = activeBooking.value;

    if (!current) {
        return [];
    }

    const idValue = current.patientId
        ? current.isDependent && current.parentName
            ? `#${current.patientId} · Dep. of ${current.parentName}`
            : `#${current.patientId}`
        : null;

    const amountValue =
        dispenseForm.amount !== null
            ? formatCurrency(dispenseForm.amount)
            : current.amount !== null && current.amount !== ''
              ? formatCurrency(current.amount)
              : null;

    return [
        {
            label: 'Patient ID',
            value: idValue,
            icon: 'pi pi-id-card',
        },
        { label: 'Gender', value: current.gender, icon: 'pi pi-user' },
        {
            label: 'Marital Status',
            value: current.maritalStatus,
            icon: 'pi pi-heart',
        },
        {
            label: 'Age',
            value: current.age !== null ? `${current.age}y` : null,
            icon: 'pi pi-calendar',
        },
        {
            label: 'Date of Birth',
            value: current.dateOfBirth ? formatDate(current.dateOfBirth) : null,
            icon: 'pi pi-calendar-plus',
        },
        { label: 'Phone', value: current.phone, icon: 'pi pi-phone' },
        { label: 'Email', value: current.email, icon: 'pi pi-envelope' },
        { label: 'City', value: current.city, icon: 'pi pi-map' },
        {
            label: 'Amount',
            value: amountValue,
            icon: 'pi pi-money-bill',
        },
    ];
});

function fieldError(key: string): string | undefined {
    const direct = dispenseForm.errors[key];

    if (direct) {
        return direct;
    }

    const nestedKey = Object.keys(dispenseForm.errors).find((errKey) =>
        errKey.startsWith(`${key}.`),
    );

    return nestedKey ? dispenseForm.errors[nestedKey] : undefined;
}

function clearFieldError(key: string): void {
    if (key in dispenseForm.errors) {
        delete dispenseForm.errors[key];
    }

    for (const errKey of Object.keys(dispenseForm.errors)) {
        if (errKey.startsWith(`${key}.`)) {
            delete dispenseForm.errors[errKey];
        }
    }
}

function sectionErrorCount(section: FormSection): number {
    return section.errorKeys.filter((key) => Boolean(fieldError(key))).length;
}

function sectionHasError(section: FormSection): boolean {
    return sectionErrorCount(section) > 0;
}

const totalErrorCount = computed(() => Object.keys(dispenseForm.errors).length);

function sectionHasData(section: FormSection): boolean {
    const current = activeBooking.value;

    if (section.key === 'prescription') {
        return (
            dispenseForm.medicines.length > 0 ||
            Boolean(dispenseForm.days_prescription) ||
            dispenseForm.amount !== null ||
            Boolean(dispenseForm.medication_instructions.trim())
        );
    }

    if (section.key === 'request') {
        return Boolean(
            current?.complaints ||
                current?.improvementPercentage !== null ||
                current?.requestedDays,
        );
    }

    if (section.key === 'delivery') {
        return Boolean(
            dispenseForm.delivery_address.trim() ||
                dispenseForm.staff_notes.trim() ||
                current?.courierParcelId,
        );
    }

    return false;
}

function selectSection(index: number): void {
    activeSectionIndex.value = index;
    void nextTick(() => {
        formScrollerRef.value?.scrollToTop();
        formScrollerRef.value?.update();
    });
}

function parseIsoDate(iso: string | null | undefined): Date | null {
    if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) {
        return null;
    }

    const [y, m, d] = iso.split('-').map(Number);

    return new Date(y, m - 1, d);
}

function formatDateToIso(date: Date | null): string {
    if (!date || Number.isNaN(date.getTime())) {
        return '';
    }

    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');

    return `${y}-${m}-${d}`;
}

function addDaysToIso(baseIso: string, days: number): string {
    const base = parseIsoDate(baseIso) ?? new Date();
    const next = new Date(base.getFullYear(), base.getMonth(), base.getDate());
    next.setDate(next.getDate() + days);

    return formatDateToIso(next);
}

const followUpModel = computed<Date | null>({
    get: () => parseIsoDate(dispenseForm.follow_up_date),
    set: (val: Date | null) => {
        dispenseForm.follow_up_date = formatDateToIso(val);
        clearFieldError('follow_up_date');
    },
});

function onPrescriptionDaysChange(value: number | null): void {
    dispenseForm.days_prescription = value;
    clearFieldError('days_prescription');

    if (value !== null && value > 0) {
        dispenseForm.follow_up_date = addDaysToIso(
            effectiveToday.value || props.clinicToday,
            Math.trunc(value),
        );
        clearFieldError('follow_up_date');
    } else {
        dispenseForm.follow_up_date = '';
    }
}

function handleAmountInput(event: {
    value: string | number | null | undefined;
}): void {
    clearFieldError('amount');
    const val = event.value;

    if (val === null || val === undefined || val === '') {
        dispenseForm.amount = null;

        return;
    }

    const parsed = Number(val);
    dispenseForm.amount = Number.isNaN(parsed) ? null : parsed;
}

function hydrateForm(booking: DeskMedicineBooking): void {
    dispenseForm.medicines = (booking.medicines ?? []).map((med) => ({
        name: med.name || med.label,
        category: med.category || '',
        size: med.size || '',
        quantity: Math.max(1, Number(med.quantity || 1)),
    }));
    const defaultDays = booking.daysPrescription ?? booking.requestedDays ?? null;
    dispenseForm.days_prescription = defaultDays;
    dispenseForm.follow_up_date =
        booking.followUpDate ||
        (defaultDays && defaultDays > 0
            ? addDaysToIso(
                  effectiveToday.value || props.clinicToday,
                  defaultDays,
              )
            : '');
    dispenseForm.follow_up_reminder_blocked = Boolean(
        booking.followUpReminderBlocked,
    );
    dispenseForm.amount =
        booking.amount !== null && booking.amount !== ''
            ? Number(booking.amount)
            : null;
    dispenseForm.medication_instructions =
        booking.medicationInstructions ?? '';
    dispenseForm.delivery_address = booking.deliveryAddress ?? '';
    dispenseForm.staff_notes = booking.staffNotes ?? '';
    dispenseForm.errors = {};
    confirmCancelStep.value = false;
    quickAddValue.value = null;
}

async function loadBookingDetails(bookingId: number): Promise<void> {
    const requestToken = ++fetchToken;
    isLoadingDetails.value = true;
    loadError.value = null;

    try {
        const { data } = await http.get<{
            booking: DeskMedicineBooking;
            patientHistory: ClinicalHistoryEntry[];
            clinicToday: string;
        }>(detailsBookingAction(bookingId).url);

        if (requestToken !== fetchToken) {
            return;
        }

        detailedBooking.value = data.booking;
        patientHistory.value = Array.isArray(data.patientHistory)
            ? data.patientHistory
            : [];
        effectiveToday.value = data.clinicToday || props.clinicToday;
        hydrateForm(data.booking);
    } catch {
        if (requestToken !== fetchToken) {
            return;
        }

        loadError.value =
            'Could not load full medicine booking details. Please retry.';
    } finally {
        if (requestToken === fetchToken) {
            isLoadingDetails.value = false;
        }
    }
}

watch(
    [() => props.visible, () => props.booking?.id],
    ([visible, bookingId]) => {
        if (!visible || !bookingId) {
            if (!visible) {
                confirmCancelStep.value = false;
                historySearch.value = '';
                historyFilter.value = 'all';
            }

            return;
        }

        detailedBooking.value = props.booking;
        patientHistory.value = [];
        activeSectionIndex.value = 0;

        if (props.booking) {
            hydrateForm(props.booking);
        }

        void loadBookingDetails(bookingId);
        void nextTick(() => {
            formScrollerRef.value?.scrollToTop(false);
            formScrollerRef.value?.update();
            historyScrollerRef.value?.scrollToTop(false);
            historyScrollerRef.value?.update();
        });
    },
    { immediate: true },
);

watch([historyFilter, historySearch], () => {
    void nextTick(() => {
        historyScrollerRef.value?.scrollToTop(false);
        historyScrollerRef.value?.update();
    });
});

watch([historyOpen, isLoadingDetails], () => {
    void nextTick(() => {
        formScrollerRef.value?.update();
        historyScrollerRef.value?.update();
    });
});

function medicineKey(name: string, category: string, size: string): string {
    return `${name.trim().toLowerCase()}|${category.trim().toLowerCase()}|${size.trim().toLowerCase()}`;
}

async function searchMedicines(event: { query: string }): Promise<void> {
    const query = event.query.trim();

    try {
        const { data } = await http.get<MedicineSearchOption[]>(
            searchMedicinesRoute({ query: { query } }).url,
        );
        medicineSuggestions.value = Array.isArray(data) ? data : [];
    } catch {
        medicineSuggestions.value = [];
    }
}

function onQuickMedicineSelected(event: {
    value: MedicineSearchOption;
}): void {
    const picked = event.value;

    if (!picked || !picked.name) {
        return;
    }

    const key = medicineKey(
        picked.name,
        picked.category || '',
        picked.sizeName || '',
    );
    const existing = dispenseForm.medicines.find(
        (m) => medicineKey(m.name, m.category, m.size) === key,
    );

    if (existing) {
        existing.quantity += 1;
    } else {
        dispenseForm.medicines.push({
            name: picked.name,
            category: picked.category || '',
            size: picked.sizeName || '',
            quantity: 1,
        });
    }

    clearFieldError('medicines');
    quickAddValue.value = null;
}

function removeMedicineRow(index: number): void {
    dispenseForm.medicines.splice(index, 1);
    clearFieldError('medicines');
}

function addSingleMedicineFromHistory(med: ClinicalHistoryMedicine): void {
    const name = (med.name || med.label || '').trim();

    if (!name) {
        return;
    }

    const key = medicineKey(name, med.category || '', med.size || '');
    const existing = dispenseForm.medicines.find(
        (m) => medicineKey(m.name, m.category, m.size) === key,
    );

    if (existing) {
        existing.quantity += 1;
        pushToast(toast, {
            type: 'info',
            message: `Increased ${name} qty to ${existing.quantity}.`,
        });

        return;
    }

    dispenseForm.medicines.push({
        name,
        category: med.category || '',
        size: med.size || '',
        quantity: Math.max(1, med.quantity || 1),
    });
    clearFieldError('medicines');
    activeSectionIndex.value = 0;

    pushToast(toast, {
        type: 'success',
        message: `Added ${med.label || name}.`,
    });
}

function repeatFromHistory(entry: ClinicalHistoryEntry): void {
    if (!entry.medicines.length) {
        return;
    }

    let addedCount = 0;

    for (const med of entry.medicines) {
        const name = (med.name || med.label || '').trim();

        if (!name) {
            continue;
        }

        const key = medicineKey(name, med.category || '', med.size || '');
        const exists = dispenseForm.medicines.some(
            (m) => medicineKey(m.name, m.category, m.size) === key,
        );

        if (!exists) {
            dispenseForm.medicines.push({
                name,
                category: med.category || '',
                size: med.size || '',
                quantity: Math.max(1, med.quantity || 1),
            });
            addedCount += 1;
        }
    }

    if (entry.daysPrescription && !dispenseForm.days_prescription) {
        onPrescriptionDaysChange(entry.daysPrescription);
    }

    if (entry.instructions && !dispenseForm.medication_instructions.trim()) {
        dispenseForm.medication_instructions = entry.instructions;
    }

    clearFieldError('medicines');
    activeSectionIndex.value = 0;

    pushToast(toast, {
        type: addedCount > 0 ? 'success' : 'info',
        message:
            addedCount > 0
                ? `Loaded ${addedCount} ${addedCount === 1 ? 'medicine' : 'medicines'} from ${entry.dateLabel}.`
                : `All medicines from ${entry.dateLabel} are already added.`,
    });
}

function submitBooking(
    targetStatus: DeskMedicineBooking['status'],
    closeOnSuccess = false,
): void {
    const current = activeBooking.value;

    if (!current || dispenseForm.processing) {
        return;
    }

    if (
        targetStatus === 'cancelled' &&
        current.status !== 'cancelled' &&
        !confirmCancelStep.value
    ) {
        confirmCancelStep.value = true;

        return;
    }

    const cleanedMedicines = dispenseForm.medicines
        .filter((m) => m.name.trim() !== '')
        .map((m) => ({
            name: m.name.trim(),
            category: m.category.trim(),
            size: m.size.trim(),
            quantity: Math.max(1, Number(m.quantity || 1)),
        }));

    if (document.activeElement instanceof HTMLElement) {
        document.activeElement.blur();
    }

    if (targetStatus !== 'cancelled') {
        const clientErrors: Record<string, string> = {};

        if (targetStatus === 'ready' && cleanedMedicines.length === 0) {
            clientErrors.medicines =
                'Please add at least one medicine before sending to Medicine Tracking.';
        }

        if (
            dispenseForm.amount === null ||
            Number.isNaN(Number(dispenseForm.amount))
        ) {
            clientErrors.amount = 'Please enter the medicine amount.';
        }

        if (Object.keys(clientErrors).length > 0) {
            dispenseForm.errors = clientErrors;
            activeSectionIndex.value = 0;

            pushToast(toast, {
                type: 'error',
                message:
                    clientErrors.amount && !clientErrors.medicines
                        ? clientErrors.amount
                        : 'Please fill in all required fields before saving.',
            });

            void nextTick(() => {
                formScrollerRef.value?.update();

                if (clientErrors.amount && !clientErrors.medicines) {
                    const amountInput =
                        document.getElementById('mb_dialog_amount');
                    amountInput?.focus();
                    amountInput?.scrollIntoView({
                        behavior: 'smooth',
                        block: 'center',
                    });
                }
            });

            return;
        }
    }

    dispenseForm.processing = true;
    dispenseForm.errors = {};

    router.patch(
        updateBookingAction(current.id).url,
        {
            status: targetStatus,
            medicines: cleanedMedicines,
            days_prescription: dispenseForm.days_prescription,
            follow_up_date: dispenseForm.follow_up_date || null,
            follow_up_reminder_blocked: dispenseForm.follow_up_reminder_blocked,
            amount: dispenseForm.amount,
            medication_instructions:
                dispenseForm.medication_instructions.trim() || null,
            delivery_address: dispenseForm.delivery_address.trim() || null,
            staff_notes: dispenseForm.staff_notes.trim() || null,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                confirmCancelStep.value = false;
                emit('saved');

                if (closeOnSuccess) {
                    dialogVisible.value = false;
                } else {
                    void loadBookingDetails(current.id);
                }
            },
            onError: (errors) => {
                dispenseForm.errors = errors as Record<string, string>;

                const firstErrorIdx = FORM_SECTIONS.findIndex((sec) =>
                    sectionHasError(sec),
                );

                if (firstErrorIdx >= 0) {
                    activeSectionIndex.value = firstErrorIdx;
                }

                const errorCount = Object.keys(dispenseForm.errors).length;

                if (errorCount > 0) {
                    pushToast(toast, {
                        type: 'error',
                        message:
                            dispenseForm.errors.amount && errorCount === 1
                                ? dispenseForm.errors.amount
                                : `Please review ${errorCount} required ${errorCount === 1 ? 'field' : 'fields'}.`,
                    });
                }
            },
            onFinish: () => {
                dispenseForm.processing = false;
            },
        },
    );
}

function printReceipt(): void {
    if (!activeBooking.value) {
        return;
    }

    window.open(receiptBookingAction(activeBooking.value.id).url, '_blank');
}

function statusSeverity(
    status: DeskMedicineBooking['status'],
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

function sourceLabel(source: ClinicalHistoryEntry['source']): string {
    if (source === 'appointment') {
        return 'Visit';
    }

    if (source === 'parcel') {
        return 'Parcel';
    }

    return 'Order';
}

function sourceIcon(source: ClinicalHistoryEntry['source']): string {
    if (source === 'appointment') {
        return 'pi pi-calendar';
    }

    if (source === 'parcel') {
        return 'pi pi-box';
    }

    return 'pi pi-shopping-bag';
}
</script>

<template>
    <Dialog
        v-model:visible="dialogVisible"
        modal
        dismissable-mask
        header="Medicine Booking Details"
        class="booking-detail-dialog"
        :style="{
            width: historyOpen ? '86rem' : '68rem',
            maxWidth: '96vw',
            maxHeight: '94vh',
        }"
        :breakpoints="{ '1024px': '95vw', '640px': '98vw' }"
    >
        <template v-if="activeBooking">
            <!-- Top Identity Header (1:1 Design Match with AppointmentDetailsDialog) -->
            <div class="booking-detail-identity">
                <div class="booking-detail-identity__profile">
                    <Avatar
                        :label="activeBooking.patientName.charAt(0).toUpperCase()"
                        shape="circle"
                        size="large"
                        class="booking-detail-avatar"
                    />
                    <div>
                        <div class="booking-token-line">
                            Request #MB-{{ activeBooking.id }}
                        </div>
                        <h3>{{ activeBooking.patientName }}</h3>
                        <p>
                            {{ activeBooking.fulfillmentLabel }}
                            · {{ activeBooking.statusLabel }}
                            <template v-if="activeBooking.requestedDays">
                                · {{ activeBooking.requestedDays }}d Requested
                            </template>
                            <template
                                v-if="
                                    activeBooking.status === 'pending' &&
                                    activeBooking.waitingLabel
                                "
                            >
                                · {{ activeBooking.waitingLabel }}
                            </template>
                        </p>
                    </div>
                </div>

                <div class="booking-detail-identity__actions">
                    <button
                        v-if="
                            activeBooking.patientId && effectiveDueAmount > 0
                        "
                        type="button"
                        class="balance-due-toggle-btn"
                        :title="`${activeBooking.patientBalanceCount ?? 1} pending balance bill(s) — click to collect`"
                        @click="balanceDialogVisible = true"
                    >
                        <i class="pi pi-wallet"></i>
                        <span>
                            Due {{ formatDueCurrency(effectiveDueAmount) }}
                        </span>
                    </button>
                    <Tag
                        v-if="props.hasTodayAppointment"
                        value="Also in today's queue"
                        severity="warn"
                        rounded
                    />
                    <button
                        type="button"
                        class="med-history-toggle-btn"
                        :class="{ 'is-active': historyOpen }"
                        :aria-expanded="historyOpen"
                        @click="historyOpen = !historyOpen"
                    >
                        <i class="pi pi-history"></i>
                        <span>Medicine History</span>
                        <span class="med-history-toggle-btn__count">
                            {{ patientHistory.length }}
                        </span>
                        <i
                            :class="
                                historyOpen
                                    ? 'pi pi-chevron-right'
                                    : 'pi pi-chevron-left'
                            "
                        ></i>
                    </button>
                </div>
            </div>

            <!-- Patient Summary Grid Card (1:1 Design Match with AppointmentDetailsDialog) -->
            <div class="booking-patient-summary">
                <div
                    v-for="item in patientSummary"
                    :key="item.label"
                    class="booking-patient-summary__item"
                >
                    <div class="booking-patient-summary__icon-container">
                        <i :class="item.icon"></i>
                    </div>
                    <div class="booking-patient-summary__content">
                        <span>{{ item.label }}</span>
                        <strong>{{ formatValue(item.value) }}</strong>
                    </div>
                </div>
            </div>

            <Divider class="booking-detail-divider" />

            <!-- 3-Pane Split Workspace (Left Tabs + Center Borderless Form + Right History) -->
            <div
                class="booking-modal-workspace"
                :class="{ 'has-medicine-history': historyOpen }"
            >
                <aside class="booking-modal-sidebar">
                    <button
                        v-for="(section, index) in FORM_SECTIONS"
                        :key="section.key"
                        type="button"
                        class="booking-modal-tab"
                        :class="{
                            'is-active': activeSectionIndex === index,
                            'has-error': sectionHasError(section),
                        }"
                        @click="selectSection(index)"
                    >
                        <i
                            :class="
                                sectionHasError(section)
                                    ? 'pi pi-exclamation-circle'
                                    : section.icon
                            "
                        ></i>
                        <span class="booking-modal-tab__label">
                            {{ section.title }}
                        </span>
                        <span
                            v-if="sectionHasError(section)"
                            class="booking-modal-tab__error-badge"
                            :title="`${sectionErrorCount(section)} validation ${sectionErrorCount(section) === 1 ? 'error' : 'errors'}`"
                        >
                            {{ sectionErrorCount(section) }}
                        </span>
                        <span
                            v-else-if="
                                section.key === 'prescription' &&
                                dispenseForm.medicines.length > 0
                            "
                            class="booking-modal-tab__count-badge"
                            :title="`${dispenseForm.medicines.length} prescribed ${dispenseForm.medicines.length === 1 ? 'medicine' : 'medicines'}`"
                        >
                            {{ dispenseForm.medicines.length }}
                        </span>
                        <span
                            v-else-if="sectionHasData(section)"
                            class="booking-modal-tab__indicator"
                        ></span>
                    </button>
                </aside>

                <AdminScroller
                    ref="formScrollerRef"
                    :contain-overscroll="false"
                    class="booking-modal-form-pane"
                >
                    <div
                        v-if="loadError"
                        class="mb-error-banner"
                        role="alert"
                    >
                        <span>{{ loadError }}</span>
                        <Button
                            type="button"
                            label="Retry"
                            size="small"
                            text
                            @click="loadBookingDetails(activeBooking.id)"
                        />
                    </div>

                    <form
                        class="booking-modal-form"
                        @submit.prevent="
                            submitBooking(
                                activeBooking.status === 'pending'
                                    ? 'ready'
                                    : activeBooking.status,
                                activeBooking.status === 'pending',
                            )
                        "
                    >
                        <!-- TAB 1: PRESCRIPTION & PLAN -->
                        <div
                            v-if="activeSection.key === 'prescription'"
                            class="booking-form-card"
                        >
                            <header class="booking-form-card__header">
                                <h4>Prescription &amp; Plan</h4>
                                <div class="booking-form-card__header-actions">
                                    <span
                                        v-if="sectionHasError(activeSection)"
                                        class="booking-form-card__error-pill"
                                    >
                                        <i
                                            class="pi pi-exclamation-triangle"
                                        ></i>
                                        {{ sectionErrorCount(activeSection) }}
                                        {{
                                            sectionErrorCount(activeSection) ===
                                            1
                                                ? 'field needs'
                                                : 'fields need'
                                        }}
                                        attention
                                    </span>
                                    <Button
                                        v-if="latestPrescriptionEntry"
                                        type="button"
                                        :label="`Repeat Last Rx (${latestPrescriptionEntry.dateLabel})`"
                                        icon="pi pi-replay"
                                        size="small"
                                        severity="secondary"
                                        outlined
                                        @click="
                                            repeatFromHistory(
                                                latestPrescriptionEntry,
                                            )
                                        "
                                    />
                                </div>
                            </header>

                            <!-- Subtle Inline Patient Context Strip -->
                            <div class="request-context-strip">
                                <div class="request-context-strip__row">
                                    <span class="request-context-strip__label">
                                        <i class="pi pi-chart-line"></i>
                                        Feeling Better:
                                    </span>
                                    <template
                                        v-if="
                                            activeBooking.improvementPercentage !==
                                                null && improvementMeta
                                        "
                                    >
                                        <span
                                            class="mb-improvement-pill"
                                            :style="{
                                                background: improvementMeta.bg,
                                                borderColor:
                                                    improvementMeta.border,
                                                color: improvementMeta.text,
                                            }"
                                        >
                                            {{
                                                activeBooking.improvementPercentage
                                            }}% · {{ improvementMeta.label }}
                                        </span>
                                        <div class="mb-improvement-track">
                                            <div
                                                class="mb-improvement-fill"
                                                :style="{
                                                    width: `${activeBooking.improvementPercentage}%`,
                                                    background:
                                                        improvementMeta.color,
                                                }"
                                            ></div>
                                        </div>
                                    </template>
                                    <span v-else class="mb-muted-inline">
                                        Not reported
                                    </span>
                                </div>

                                <div class="request-context-strip__complaint">
                                    <i class="pi pi-comment"></i>
                                    <span
                                        :class="{
                                            'is-empty':
                                                !activeBooking.complaints,
                                        }"
                                    >
                                        {{
                                            activeBooking.complaints ||
                                            'No new complaints — repeat ongoing medicine'
                                        }}
                                    </span>
                                </div>
                            </div>

                            <div class="booking-form-grid">
                                <!-- Medicines Picker + Table -->
                                <div
                                    class="booking-field booking-field--wide"
                                    :class="{
                                        'booking-field--error': Boolean(
                                            fieldError('medicines'),
                                        ),
                                    }"
                                >
                                    <div class="booking-field__label-row">
                                        <label for="mb_dialog_medicines">
                                            Medicines
                                        </label>
                                    </div>

                                    <AutoComplete
                                        input-id="mb_dialog_medicines"
                                        v-model="quickAddValue"
                                        :suggestions="medicineSuggestions"
                                        option-label="label"
                                        dropdown
                                        fluid
                                        :invalid="
                                            Boolean(fieldError('medicines'))
                                        "
                                        placeholder="Search medicine name, potency (200C), or size (30ml)..."
                                        @complete="searchMedicines"
                                        @option-select="onQuickMedicineSelected"
                                    >
                                        <template #option="slotProps">
                                            <div class="mb-suggestion-row">
                                                <span
                                                    class="mb-suggestion-row__label"
                                                >
                                                    {{ slotProps.option.label }}
                                                </span>
                                                <Tag
                                                    v-if="
                                                        slotProps.option
                                                            .stock !== undefined
                                                    "
                                                    :value="`Stock: ${slotProps.option.stock}`"
                                                    :severity="
                                                        slotProps.option
                                                            .stock <= 0
                                                            ? 'danger'
                                                            : slotProps.option
                                                                    .stock < 10
                                                              ? 'warn'
                                                              : 'success'
                                                    "
                                                />
                                            </div>
                                        </template>
                                    </AutoComplete>

                                    <small
                                        v-if="fieldError('medicines')"
                                        class="booking-field__error"
                                    >
                                        <i class="pi pi-exclamation-circle"></i>
                                        {{ fieldError('medicines') }}
                                    </small>

                                    <div
                                        v-if="
                                            dispenseForm.medicines.length === 0
                                        "
                                        class="mb-empty-meds"
                                    >
                                        <i class="pi pi-inbox"></i>
                                        <span>
                                            No medicines added yet — search
                                            above or click
                                            <strong>Repeat Rx</strong> from
                                            Medicine History.
                                        </span>
                                    </div>

                                    <div v-else class="mb-med-table-wrap">
                                        <table class="mb-med-table">
                                            <thead>
                                                <tr>
                                                    <th>Medicine</th>
                                                    <th style="width: 10rem">
                                                        Potency / Size
                                                    </th>
                                                    <th style="width: 7.5rem">
                                                        Qty
                                                    </th>
                                                    <th
                                                        style="width: 2.5rem"
                                                        class="text-center"
                                                    ></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr
                                                    v-for="(
                                                        med, idx
                                                    ) in dispenseForm.medicines"
                                                    :key="idx"
                                                >
                                                    <td>
                                                        <div
                                                            class="mb-med-name-row"
                                                        >
                                                            <span
                                                                class="mb-med-index"
                                                            >
                                                                {{ idx + 1 }}
                                                            </span>
                                                            <strong
                                                                class="mb-med-name"
                                                            >
                                                                {{ med.name }}
                                                            </strong>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div
                                                            class="mb-med-tags"
                                                        >
                                                            <Tag
                                                                v-if="
                                                                    med.category
                                                                "
                                                                :value="
                                                                    med.category
                                                                "
                                                                severity="secondary"
                                                                class="mb-tag"
                                                            />
                                                            <Tag
                                                                v-if="med.size"
                                                                :value="
                                                                    med.size
                                                                "
                                                                severity="contrast"
                                                                class="mb-tag"
                                                            />
                                                            <span
                                                                v-if="
                                                                    !med.category &&
                                                                    !med.size
                                                                "
                                                                class="mb-muted-inline"
                                                            >
                                                                —
                                                            </span>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div
                                                            class="mb-qty-stepper"
                                                        >
                                                            <InputNumber
                                                                v-model="
                                                                    med.quantity
                                                                "
                                                                :min="1"
                                                                :max="999"
                                                                :use-grouping="
                                                                    false
                                                                "
                                                                show-buttons
                                                                button-layout="horizontal"
                                                                increment-button-icon="pi pi-plus"
                                                                decrement-button-icon="pi pi-minus"
                                                                fluid
                                                            />
                                                        </div>
                                                    </td>
                                                    <td class="text-center">
                                                        <Button
                                                            type="button"
                                                            icon="pi pi-trash"
                                                            severity="danger"
                                                            text
                                                            rounded
                                                            size="small"
                                                            aria-label="Remove medicine"
                                                            @click="
                                                                removeMedicineRow(
                                                                    idx,
                                                                )
                                                            "
                                                        />
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                <!-- Prescription Days -->
                                <div
                                    class="booking-field"
                                    :class="{
                                        'booking-field--error': Boolean(
                                            fieldError('days_prescription'),
                                        ),
                                    }"
                                >
                                    <div class="booking-field__label-row">
                                        <label for="mb_dialog_days">
                                            Prescription Days
                                        </label>
                                        <div class="mb-day-pills">
                                            <button
                                                v-for="d in PRESET_DAYS"
                                                :key="d"
                                                type="button"
                                                class="mb-day-pill"
                                                :class="{
                                                    'is-active':
                                                        dispenseForm.days_prescription ===
                                                        d,
                                                }"
                                                @click="
                                                    onPrescriptionDaysChange(d)
                                                "
                                            >
                                                {{ d }}d
                                            </button>
                                        </div>
                                    </div>
                                    <InputNumber
                                        input-id="mb_dialog_days"
                                        v-model="dispenseForm.days_prescription"
                                        :min="0"
                                        :max="3650"
                                        show-buttons
                                        :invalid="
                                            Boolean(
                                                fieldError('days_prescription'),
                                            )
                                        "
                                        @update:model-value="
                                            onPrescriptionDaysChange
                                        "
                                    />
                                    <small
                                        v-if="fieldError('days_prescription')"
                                        class="booking-field__error"
                                    >
                                        <i class="pi pi-exclamation-circle"></i>
                                        {{ fieldError('days_prescription') }}
                                    </small>
                                </div>

                                <!-- Follow-up Date -->
                                <div
                                    class="booking-field"
                                    :class="{
                                        'booking-field--error': Boolean(
                                            fieldError('follow_up_date'),
                                        ),
                                    }"
                                >
                                    <div class="booking-field__label-row">
                                        <label for="mb_dialog_followup">
                                            Follow-up Date
                                        </label>
                                        <button
                                            type="button"
                                            class="followup-sms-toggle"
                                            :class="{
                                                'is-blocked':
                                                    dispenseForm.follow_up_reminder_blocked,
                                            }"
                                            :aria-pressed="
                                                dispenseForm.follow_up_reminder_blocked
                                            "
                                            :title="
                                                dispenseForm.follow_up_reminder_blocked
                                                    ? 'Follow-up SMS reminder is blocked — click to allow'
                                                    : 'Follow-up SMS reminder is active — click to block'
                                            "
                                            @click="
                                                dispenseForm.follow_up_reminder_blocked =
                                                    !dispenseForm.follow_up_reminder_blocked
                                            "
                                        >
                                            <i
                                                :class="
                                                    dispenseForm.follow_up_reminder_blocked
                                                        ? 'pi pi-ban'
                                                        : 'pi pi-bell'
                                                "
                                            ></i>
                                            <span>
                                                {{
                                                    dispenseForm.follow_up_reminder_blocked
                                                        ? 'SMS Blocked'
                                                        : 'SMS Active'
                                                }}
                                            </span>
                                        </button>
                                    </div>
                                    <DatePicker
                                        input-id="mb_dialog_followup"
                                        v-model="followUpModel"
                                        date-format="dd M yy"
                                        show-icon
                                        show-clear
                                        icon-display="input"
                                        :invalid="
                                            Boolean(
                                                fieldError('follow_up_date'),
                                            )
                                        "
                                    />
                                    <small
                                        v-if="fieldError('follow_up_date')"
                                        class="booking-field__error"
                                    >
                                        <i class="pi pi-exclamation-circle"></i>
                                        {{ fieldError('follow_up_date') }}
                                    </small>
                                </div>

                                <!-- Amount -->
                                <div
                                    class="booking-field"
                                    :class="{
                                        'booking-field--error': Boolean(
                                            fieldError('amount'),
                                        ),
                                    }"
                                >
                                    <div class="booking-field__label-row">
                                        <label for="mb_dialog_amount">
                                            Amount (₹)
                                            <span class="booking-field__required">*</span>
                                        </label>
                                    </div>
                                    <InputNumber
                                        input-id="mb_dialog_amount"
                                        v-model="dispenseForm.amount"
                                        mode="decimal"
                                        prefix="₹ "
                                        :min="0"
                                        :max="999999.99"
                                        :min-fraction-digits="0"
                                        :max-fraction-digits="2"
                                        placeholder="Enter amount (₹)"
                                        :invalid="Boolean(fieldError('amount'))"
                                        @input="handleAmountInput"
                                        @update:model-value="
                                            clearFieldError('amount')
                                        "
                                    />
                                    <small
                                        v-if="fieldError('amount')"
                                        class="booking-field__error"
                                    >
                                        <i class="pi pi-exclamation-circle"></i>
                                        {{ fieldError('amount') }}
                                    </small>
                                </div>

                                <!-- Internal Counter Note (Quick Access) -->
                                <div class="booking-field">
                                    <div class="booking-field__label-row">
                                        <label for="mb_dialog_quick_staff_note">
                                            Internal Counter Note
                                        </label>
                                    </div>
                                    <InputText
                                        id="mb_dialog_quick_staff_note"
                                        v-model="dispenseForm.staff_notes"
                                        placeholder="Handoff note for counter / pharmacy..."
                                        @update:model-value="
                                            clearFieldError('staff_notes')
                                        "
                                    />
                                </div>

                                <!-- Medication Instructions -->
                                <div
                                    class="booking-field booking-field--wide"
                                    :class="{
                                        'booking-field--error': Boolean(
                                            fieldError(
                                                'medication_instructions',
                                            ),
                                        ),
                                    }"
                                >
                                    <div class="booking-field__label-row">
                                        <label for="mb_dialog_instructions">
                                            Medication Instructions
                                        </label>
                                    </div>
                                    <Textarea
                                        id="mb_dialog_instructions"
                                        v-model="
                                            dispenseForm.medication_instructions
                                        "
                                        rows="3"
                                        auto-resize
                                        :invalid="
                                            Boolean(
                                                fieldError(
                                                    'medication_instructions',
                                                ),
                                            )
                                        "
                                        placeholder="e.g. 4 pills twice daily before meals..."
                                        @update:model-value="
                                            clearFieldError(
                                                'medication_instructions',
                                            )
                                        "
                                    />
                                    <small
                                        v-if="
                                            fieldError(
                                                'medication_instructions',
                                            )
                                        "
                                        class="booking-field__error"
                                    >
                                        <i class="pi pi-exclamation-circle"></i>
                                        {{
                                            fieldError(
                                                'medication_instructions',
                                            )
                                        }}
                                    </small>
                                </div>
                            </div>
                        </div>

                        <!-- TAB 2: REQUEST & PROGRESS -->
                        <div
                            v-else-if="activeSection.key === 'request'"
                            class="booking-form-card"
                        >
                            <header class="booking-form-card__header">
                                <h4>Request &amp; Progress</h4>
                                <Tag
                                    :value="activeBooking.statusLabel"
                                    :severity="
                                        statusSeverity(activeBooking.status)
                                    "
                                    rounded
                                />
                            </header>

                            <div class="booking-form-grid">
                                <div class="booking-field booking-field--wide">
                                    <label>Feeling Better Progress</label>
                                    <div class="readonly-detail-box">
                                        <template
                                            v-if="
                                                activeBooking.improvementPercentage !==
                                                    null && improvementMeta
                                            "
                                        >
                                            <div class="mb-progress-expanded">
                                                <div
                                                    class="mb-progress-expanded__head"
                                                >
                                                    <span
                                                        class="mb-improvement-pill"
                                                        :style="{
                                                            background:
                                                                improvementMeta.bg,
                                                            borderColor:
                                                                improvementMeta.border,
                                                            color: improvementMeta.text,
                                                        }"
                                                    >
                                                        {{
                                                            activeBooking.improvementPercentage
                                                        }}% ·
                                                        {{
                                                            improvementMeta.label
                                                        }}
                                                    </span>
                                                </div>
                                                <div
                                                    class="mb-improvement-track mb-improvement-track--wide"
                                                >
                                                    <div
                                                        class="mb-improvement-fill"
                                                        :style="{
                                                            width: `${activeBooking.improvementPercentage}%`,
                                                            background:
                                                                improvementMeta.color,
                                                        }"
                                                    ></div>
                                                </div>
                                            </div>
                                        </template>
                                        <span v-else class="mb-muted-inline">
                                            Patient did not report an
                                            improvement percentage.
                                        </span>
                                    </div>
                                </div>

                                <div class="booking-field booking-field--wide">
                                    <label>New Complaints / Notes</label>
                                    <div class="readonly-detail-box">
                                        <p
                                            class="readonly-detail-box__copy"
                                            :class="{
                                                'is-empty':
                                                    !activeBooking.complaints,
                                            }"
                                        >
                                            {{
                                                activeBooking.complaints ||
                                                'No new complaints — patient requested repeat ongoing medicine.'
                                            }}
                                        </p>
                                    </div>
                                </div>

                                <div class="booking-field">
                                    <label>Requested Supply Duration</label>
                                    <div class="readonly-detail-box">
                                        <strong>
                                            {{
                                                activeBooking.requestedDays
                                                    ? `${activeBooking.requestedDays} Days`
                                                    : 'Flexible Supply'
                                            }}
                                        </strong>
                                    </div>
                                </div>

                                <div class="booking-field">
                                    <label>Booked On &amp; Source</label>
                                    <div class="readonly-detail-box">
                                        <strong>
                                            {{
                                                activeBooking.createdAtLabel ||
                                                'Not recorded'
                                            }}
                                        </strong>
                                        <small class="readonly-detail-box__sub">
                                            {{ activeBooking.bookedByLabel }}
                                        </small>
                                    </div>
                                </div>

                                <div class="booking-field">
                                    <label>Billing &amp; Payment</label>
                                    <div class="readonly-detail-box">
                                        <strong>
                                            {{
                                                formatCurrency(
                                                    activeBooking.amount,
                                                )
                                            }}
                                        </strong>
                                        <small class="readonly-detail-box__sub">
                                            <template
                                                v-if="
                                                    activeBooking.paymentStatus ===
                                                    'partial'
                                                "
                                            >
                                                Partial · Paid
                                                {{
                                                    formatDueCurrency(
                                                        activeBooking.paidAmount ??
                                                            0,
                                                    )
                                                }}
                                                · Due
                                                {{
                                                    formatDueCurrency(
                                                        activeBooking.balanceDue ??
                                                            0,
                                                    )
                                                }}
                                            </template>
                                            <template
                                                v-else-if="
                                                    activeBooking.paymentType
                                                "
                                            >
                                                {{ activeBooking.paymentType }}
                                                ·
                                                {{
                                                    activeBooking.paymentStatus ===
                                                    'paid'
                                                        ? 'Paid'
                                                        : 'Unpaid'
                                                }}
                                            </template>
                                            <template v-else>
                                                Not settled yet
                                            </template>
                                        </small>
                                    </div>
                                </div>

                                <div class="booking-field">
                                    <label>Fulfillment</label>
                                    <div class="readonly-detail-box">
                                        <strong>
                                            {{
                                                activeBooking.fulfilledAtLabel ||
                                                'Pending counter dispensing'
                                            }}
                                        </strong>
                                        <small
                                            v-if="activeBooking.fulfilledByName"
                                            class="readonly-detail-box__sub"
                                        >
                                            By
                                            {{ activeBooking.fulfilledByName }}
                                        </small>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- TAB 3: DELIVERY & NOTES -->
                        <div v-else class="booking-form-card">
                            <header class="booking-form-card__header">
                                <h4>Delivery &amp; Notes</h4>
                                <Tag
                                    :value="activeBooking.fulfillmentLabel"
                                    :severity="
                                        activeBooking.fulfillmentType ===
                                        'courier'
                                            ? 'info'
                                            : 'success'
                                    "
                                    rounded
                                />
                            </header>

                            <div class="booking-form-grid">
                                <div class="booking-field">
                                    <label>Delivery Mode</label>
                                    <div class="readonly-detail-box">
                                        <strong>
                                            {{ activeBooking.fulfillmentLabel }}
                                        </strong>
                                    </div>
                                </div>

                                <div class="booking-field">
                                    <label>Linked Courier Parcel</label>
                                    <div
                                        class="readonly-detail-box readonly-detail-box--row"
                                    >
                                        <template
                                            v-if="activeBooking.courierParcelId"
                                        >
                                            <strong>
                                                Parcel #{{
                                                    activeBooking.courierParcelId
                                                }}
                                                <template
                                                    v-if="
                                                        activeBooking.courierParcelStatus
                                                    "
                                                >
                                                    ·
                                                    {{
                                                        activeBooking.courierParcelStatus
                                                    }}
                                                </template>
                                            </strong>
                                            <Button
                                                type="button"
                                                label="Open Parcels"
                                                icon="pi pi-external-link"
                                                size="small"
                                                severity="info"
                                                outlined
                                                @click="
                                                    router.visit(
                                                        courierParcels().url,
                                                    )
                                                "
                                            />
                                        </template>
                                        <span v-else class="mb-muted-inline">
                                            {{
                                                activeBooking.fulfillmentType ===
                                                'courier'
                                                    ? 'Created automatically when dispatched from Medicine Tracking'
                                                    : 'Clinic pickup — no courier parcel'
                                            }}
                                        </span>
                                    </div>
                                </div>

                                <div
                                    class="booking-field booking-field--wide"
                                    :class="{
                                        'booking-field--error': Boolean(
                                            fieldError('delivery_address'),
                                        ),
                                    }"
                                >
                                    <div class="booking-field__label-row">
                                        <label for="mb_dialog_delivery_address">
                                            Courier Delivery Address
                                        </label>
                                    </div>
                                    <Textarea
                                        id="mb_dialog_delivery_address"
                                        v-model="dispenseForm.delivery_address"
                                        rows="3"
                                        auto-resize
                                        :invalid="
                                            Boolean(
                                                fieldError('delivery_address'),
                                            )
                                        "
                                        placeholder="House / flat no, street, landmark, city, pincode..."
                                        @update:model-value="
                                            clearFieldError('delivery_address')
                                        "
                                    />
                                    <small
                                        v-if="fieldError('delivery_address')"
                                        class="booking-field__error"
                                    >
                                        <i class="pi pi-exclamation-circle"></i>
                                        {{ fieldError('delivery_address') }}
                                    </small>
                                </div>

                                <div
                                    class="booking-field booking-field--wide"
                                    :class="{
                                        'booking-field--error': Boolean(
                                            fieldError('staff_notes'),
                                        ),
                                    }"
                                >
                                    <div class="booking-field__label-row">
                                        <label for="mb_dialog_staff_notes">
                                            Internal Note for Counter / Pharmacy
                                        </label>
                                    </div>
                                    <Textarea
                                        id="mb_dialog_staff_notes"
                                        v-model="dispenseForm.staff_notes"
                                        rows="3"
                                        auto-resize
                                        :invalid="
                                            Boolean(fieldError('staff_notes'))
                                        "
                                        placeholder="Internal handoff note (not shown to patient)..."
                                        @update:model-value="
                                            clearFieldError('staff_notes')
                                        "
                                    />
                                    <small
                                        v-if="fieldError('staff_notes')"
                                        class="booking-field__error"
                                    >
                                        <i class="pi pi-exclamation-circle"></i>
                                        {{ fieldError('staff_notes') }}
                                    </small>
                                </div>
                            </div>
                        </div>
                    </form>
                </AdminScroller>

                <!-- Right Medicine History Panel (1:1 Design Match with AppointmentDetailsDialog) -->
                <aside
                    v-if="historyOpen"
                    class="medicine-history-panel"
                    aria-label="Patient medicine history"
                >
                    <header class="medicine-history-panel__header">
                        <div class="medicine-history-panel__title-row">
                            <span class="medicine-history-panel__title">
                                <i class="pi pi-history"></i>
                                <span>All Medicine History</span>
                            </span>
                            <span class="medicine-history-panel__count">
                                {{ filteredHistory.length }}
                            </span>
                        </div>
                        <div class="medicine-history-panel__header-actions">
                            <button
                                type="button"
                                class="medicine-history-panel__icon-btn"
                                title="Refresh medicine history"
                                :disabled="isLoadingDetails"
                                @click="loadBookingDetails(activeBooking.id)"
                            >
                                <i
                                    class="pi pi-refresh"
                                    :class="{ 'pi-spin': isLoadingDetails }"
                                ></i>
                            </button>
                            <button
                                type="button"
                                class="medicine-history-panel__icon-btn"
                                title="Collapse medicine history"
                                @click="historyOpen = false"
                            >
                                <i class="pi pi-times"></i>
                            </button>
                        </div>
                    </header>

                    <div class="medicine-history-panel__controls">
                        <div class="medicine-history-search">
                            <i class="pi pi-search"></i>
                            <input
                                v-model="historySearch"
                                type="text"
                                placeholder="Filter medicine, note, date..."
                                class="medicine-history-search__input"
                            />
                            <button
                                v-if="historySearch"
                                type="button"
                                class="medicine-history-search__clear"
                                aria-label="Clear search"
                                @click="historySearch = ''"
                            >
                                <i class="pi pi-times"></i>
                            </button>
                        </div>

                        <div class="medicine-history-filters">
                            <button
                                type="button"
                                class="medicine-history-filter-pill"
                                :class="{
                                    'is-active': historyFilter === 'all',
                                }"
                                @click="historyFilter = 'all'"
                            >
                                All ({{ historyCounts.all }})
                            </button>
                            <button
                                type="button"
                                class="medicine-history-filter-pill"
                                :class="{
                                    'is-active':
                                        historyFilter === 'appointment',
                                }"
                                @click="historyFilter = 'appointment'"
                            >
                                Visits ({{ historyCounts.appointment }})
                            </button>
                            <button
                                v-if="historyCounts.medicine_booking > 0"
                                type="button"
                                class="medicine-history-filter-pill"
                                :class="{
                                    'is-active':
                                        historyFilter === 'medicine_booking',
                                }"
                                @click="historyFilter = 'medicine_booking'"
                            >
                                Orders ({{ historyCounts.medicine_booking }})
                            </button>
                            <button
                                type="button"
                                class="medicine-history-filter-pill"
                                :class="{
                                    'is-active': historyFilter === 'parcel',
                                }"
                                @click="historyFilter = 'parcel'"
                            >
                                Parcels ({{ historyCounts.parcel }})
                            </button>
                        </div>
                    </div>

                    <AdminScroller
                        ref="historyScrollerRef"
                        :contain-overscroll="false"
                        class="medicine-history-panel__scroller"
                        content-class="medicine-history-panel__list"
                    >
                        <div
                            v-if="isLoadingDetails"
                            class="med-history-skeleton-list"
                        >
                            <div
                                v-for="n in 3"
                                :key="n"
                                class="med-history-skeleton"
                            >
                                <div
                                    class="med-history-skeleton__bar med-history-skeleton__bar--short"
                                ></div>
                                <div class="med-history-skeleton__bar"></div>
                                <div
                                    class="med-history-skeleton__bar med-history-skeleton__bar--med"
                                ></div>
                            </div>
                        </div>

                        <div
                            v-else-if="filteredHistory.length === 0"
                            class="med-history-empty"
                        >
                            <i class="pi pi-inbox"></i>
                            <p>
                                {{
                                    patientHistory.length === 0
                                        ? 'No past medicine history recorded for this patient yet.'
                                        : 'No entries match your filter.'
                                }}
                            </p>
                        </div>

                        <article
                            v-for="entry in filteredHistory"
                            v-else
                            :key="entry.key"
                            class="med-history-card"
                            :class="{
                                'is-parcel': entry.source === 'parcel',
                                'is-order': entry.source === 'medicine_booking',
                            }"
                        >
                            <div class="med-history-card__top">
                                <div class="med-history-card__date-group">
                                    <span class="med-history-card__date">
                                        {{ entry.dateLabel }}
                                    </span>
                                </div>
                                <span
                                    class="med-history-card__source"
                                    :class="`is-${entry.source}`"
                                >
                                    <i :class="sourceIcon(entry.source)"></i>
                                    {{ sourceLabel(entry.source) }}
                                </span>
                            </div>

                            <div class="med-history-card__subrow">
                                <span class="med-history-card__badge">
                                    {{ entry.badge }}
                                </span>
                                <span
                                    v-if="entry.daysPrescription"
                                    class="med-history-card__days"
                                >
                                    {{ entry.daysPrescription }}d
                                </span>
                            </div>

                            <div
                                v-if="
                                    entry.vitals &&
                                    (entry.vitals.blood_pressure ||
                                        entry.vitals.temperature ||
                                        entry.vitals.weight ||
                                        entry.vitals.spo2)
                                "
                                class="med-history-vitals"
                            >
                                <span v-if="entry.vitals.blood_pressure">
                                    BP {{ entry.vitals.blood_pressure }}
                                </span>
                                <span v-if="entry.vitals.temperature">
                                    Temp {{ entry.vitals.temperature }}
                                </span>
                                <span v-if="entry.vitals.weight">
                                    Wt {{ entry.vitals.weight }}
                                </span>
                                <span v-if="entry.vitals.spo2">
                                    SpO2 {{ entry.vitals.spo2 }}
                                </span>
                            </div>

                            <div
                                v-if="entry.medicines.length > 0"
                                class="med-history-card__medicines"
                            >
                                <button
                                    v-for="(med, mIdx) in entry.medicines"
                                    :key="`${entry.key}-${mIdx}`"
                                    type="button"
                                    class="med-history-chip med-history-chip--clickable"
                                    title="Click to add this medicine"
                                    @click="addSingleMedicineFromHistory(med)"
                                >
                                    <span>{{ med.label || med.name }}</span>
                                    <em v-if="med.quantity > 1">
                                        ×{{ med.quantity }}
                                    </em>
                                </button>
                            </div>

                            <div
                                v-if="
                                    entry.complaints.length > 0 ||
                                    entry.diagnosis ||
                                    entry.treatment ||
                                    entry.instructions
                                "
                                class="med-history-card__notes"
                            >
                                <p v-for="c in entry.complaints" :key="c.label">
                                    <strong>{{ c.label }}:</strong>
                                    {{ c.text }}
                                </p>
                                <p v-if="entry.diagnosis">
                                    <strong>Diagnosis:</strong>
                                    {{ entry.diagnosis }}
                                </p>
                                <p v-if="entry.treatment">
                                    <strong>
                                        {{
                                            entry.source === 'appointment'
                                                ? 'Rubric Chart Data:'
                                                : 'Doctor Note:'
                                        }}
                                    </strong>
                                    {{ entry.treatment }}
                                </p>
                                <p v-if="entry.instructions">
                                    <strong>Instructions:</strong>
                                    {{ entry.instructions }}
                                </p>
                            </div>

                            <div
                                v-if="entry.medicines.length > 0"
                                class="med-history-card__footer"
                            >
                                <button
                                    type="button"
                                    class="med-history-repeat-btn"
                                    @click="repeatFromHistory(entry)"
                                >
                                    <i class="pi pi-copy"></i>
                                    <span>Repeat Rx</span>
                                </button>
                            </div>
                        </article>
                    </AdminScroller>
                </aside>
            </div>
        </template>

        <div v-else class="booking-empty-state booking-empty-state--soft">
            <i class="pi pi-eye"></i>
            <h3>Pick a medicine booking to inspect</h3>
            <p>
                Select any medicine request to review progress and prescribe
                medicines here.
            </p>
        </div>

        <template v-if="activeBooking" #footer>
            <div class="booking-form-footer">
                <div class="booking-form-footer__status">
                    <span
                        v-if="totalErrorCount > 0"
                        class="booking-form-footer__error"
                    >
                        <i class="pi pi-exclamation-circle"></i>
                        {{ totalErrorCount }}
                        {{ totalErrorCount === 1 ? 'error' : 'errors' }} — check
                        red tabs
                    </span>
                    <span v-else class="booking-form-footer__summary">
                        <strong>{{ dispenseForm.medicines.length }}</strong>
                        {{
                            dispenseForm.medicines.length === 1
                                ? 'medicine'
                                : 'medicines'
                        }}
                        <template v-if="totalMedicineUnits > 0">
                            ({{ totalMedicineUnits }} qty)
                        </template>
                        <template v-if="dispenseForm.days_prescription">
                            · {{ dispenseForm.days_prescription }} days
                        </template>
                        <template v-if="dispenseForm.amount !== null">
                            ·
                            <strong>{{
                                formatCurrency(dispenseForm.amount)
                            }}</strong>
                        </template>
                    </span>
                </div>

                <div class="booking-form-footer__actions">
                    <template v-if="confirmCancelStep">
                        <span class="booking-form-footer__error">
                            Cancel this medicine request?
                        </span>
                        <Button
                            type="button"
                            label="Keep"
                            severity="secondary"
                            outlined
                            :disabled="dispenseForm.processing"
                            @click="confirmCancelStep = false"
                        />
                        <Button
                            type="button"
                            label="Yes, Cancel"
                            icon="pi pi-times"
                            severity="danger"
                            :loading="dispenseForm.processing"
                            @click="submitBooking('cancelled', true)"
                        />
                    </template>
                    <template v-else>
                        <Button
                            type="button"
                            outlined
                            icon="pi pi-print"
                            label="Print Receipt"
                            severity="secondary"
                            @click="printReceipt"
                        />

                        <template v-if="activeBooking.status === 'pending'">
                            <Button
                                type="button"
                                outlined
                                icon="pi pi-times"
                                label="Cancel Request"
                                severity="danger"
                                :disabled="dispenseForm.processing"
                                @click="confirmCancelStep = true"
                            />
                            <Button
                                type="button"
                                outlined
                                icon="pi pi-save"
                                label="Save Draft"
                                :loading="dispenseForm.processing"
                                @click="submitBooking('pending', false)"
                            />
                            <Button
                                type="button"
                                icon="pi pi-check"
                                label="Send to Medicine Tracking"
                                severity="success"
                                :loading="dispenseForm.processing"
                                @click="submitBooking('ready', true)"
                            />
                        </template>

                        <template v-else-if="activeBooking.status === 'ready'">
                            <Button
                                type="button"
                                outlined
                                icon="pi pi-external-link"
                                label="Open in Tracking"
                                severity="info"
                                @click="
                                    router.visit(
                                        medicineTracking({
                                            query: {
                                                tab: 'bookings',
                                                booking: activeBooking.id,
                                            },
                                        }).url,
                                    )
                                "
                            />
                            <Button
                                type="button"
                                outlined
                                icon="pi pi-save"
                                label="Save changes"
                                :loading="dispenseForm.processing"
                                @click="submitBooking('ready', false)"
                            />
                        </template>

                        <template
                            v-else-if="activeBooking.status === 'dispatched'"
                        >
                            <Button
                                type="button"
                                outlined
                                icon="pi pi-save"
                                label="Save changes"
                                :loading="dispenseForm.processing"
                                @click="submitBooking('dispatched', false)"
                            />
                            <Button
                                type="button"
                                icon="pi pi-check-circle"
                                label="Mark Delivered"
                                severity="success"
                                :loading="dispenseForm.processing"
                                @click="submitBooking('completed', true)"
                            />
                        </template>

                        <template v-else>
                            <Button
                                type="button"
                                outlined
                                icon="pi pi-save"
                                label="Save changes"
                                :loading="dispenseForm.processing"
                                @click="
                                    submitBooking(activeBooking.status, false)
                                "
                            />
                            <Button
                                type="button"
                                outlined
                                severity="secondary"
                                label="Close"
                                @click="dialogVisible = false"
                            />
                        </template>
                    </template>
                </div>
            </div>
        </template>

        <CollectBalanceDialog
            v-model:visible="balanceDialogVisible"
            :patient-id="activeBooking?.patientId ?? null"
            :patient-name="activeBooking?.patientName ?? null"
            @settled="onBalanceSettled"
        />
    </Dialog>
</template>

<style>
/* Teleport-safe layout shell for PrimeVue Dialog (Matches AppointmentDetailsDialog) */
.booking-detail-dialog.p-dialog {
    display: flex;
    flex-direction: column;
}

@media (min-width: 1025px) {
    .booking-detail-dialog.p-dialog {
        height: min(58rem, 94vh);
    }
}

.booking-detail-dialog .p-dialog-header {
    flex-shrink: 0;
    padding-bottom: 0.85rem;
}

.booking-detail-dialog .p-dialog-content {
    display: flex;
    flex-direction: column;
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
    padding-bottom: 0.9rem;
}

.booking-detail-dialog .p-dialog-footer {
    flex-shrink: 0;
    border-top: 1px solid var(--surface-border);
    padding: 0.9rem 1.25rem 1rem;
}

@media (max-width: 640px) {
    .booking-detail-dialog .p-dialog-footer {
        padding: 0.8rem 1rem 0.9rem;
    }
}
</style>

<style scoped>
.booking-detail-identity {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1rem;
    flex-shrink: 0;
}

.booking-token-line {
    color: var(--text-color-secondary);
    font-size: 0.83rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
}

.booking-detail-identity__profile {
    display: flex;
    align-items: center;
    gap: 1rem;
}

.booking-detail-identity__profile h3 {
    margin: 0.15rem 0 0.1rem;
    font-size: 1.55rem;
    font-weight: 700;
    line-height: 1.2;
}

.booking-detail-identity__profile p {
    margin: 0;
    color: var(--text-color-secondary);
    font-size: 0.9rem;
}

.booking-detail-avatar {
    background: var(--p-primary-500) !important;
    color: white !important;
    font-weight: 700;
    width: 3rem !important;
    height: 3rem !important;
    flex-shrink: 0 !important;
}

.booking-detail-identity__actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 0.5rem;
    flex-shrink: 0;
}

.balance-due-toggle-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.45rem 0.85rem;
    border: 1px solid color-mix(in srgb, var(--p-amber-500) 45%, transparent);
    border-radius: 999px;
    background: color-mix(in srgb, var(--p-amber-500) 14%, transparent);
    color: var(--p-amber-700);
    font-family: inherit;
    font-size: 0.82rem;
    font-weight: 700;
    cursor: pointer;
    white-space: nowrap;
    transition: all 0.15s ease;
}

.balance-due-toggle-btn:hover {
    background: color-mix(in srgb, var(--p-amber-500) 22%, transparent);
    border-color: var(--p-amber-500);
}

:global(.app-dark) .balance-due-toggle-btn,
:global(.dark) .balance-due-toggle-btn {
    color: var(--p-amber-300);
}

.med-history-toggle-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.45rem 0.85rem;
    border: 1px solid var(--surface-border);
    border-radius: 999px;
    background: var(--surface-50);
    color: var(--text-color);
    font-family: inherit;
    font-size: 0.82rem;
    font-weight: 600;
    cursor: pointer;
    white-space: nowrap;
    transition: all 0.15s ease;
}

.med-history-toggle-btn:hover {
    border-color: var(--p-primary-400);
    color: var(--p-primary-700);
}

.med-history-toggle-btn.is-active {
    background: color-mix(
        in srgb,
        var(--p-primary-500) 11%,
        var(--surface-card)
    );
    border-color: var(--p-primary-400);
    color: var(--p-primary-700);
}

.med-history-toggle-btn__count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.35rem;
    height: 1.35rem;
    padding: 0 0.35rem;
    border-radius: 999px;
    background: var(--p-primary-500);
    color: #ffffff;
    font-size: 0.72rem;
    font-weight: 700;
    line-height: 1;
}

.booking-patient-summary {
    display: grid;
    gap: 0.75rem 1.15rem;
    grid-template-columns: repeat(auto-fill, minmax(13rem, 1fr));
    margin-top: 0.75rem;
    padding: 0.95rem 1.15rem;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.02);
    flex-shrink: 0;
}

.booking-patient-summary__item {
    display: flex;
    align-items: flex-start;
    gap: 0.75rem;
}

.booking-patient-summary__icon-container {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 2.25rem;
    height: 2.25rem;
    background: var(--surface-100);
    border-radius: 6px;
    color: var(--p-primary-500);
    flex-shrink: 0;
}

.booking-patient-summary__icon-container i {
    font-size: 1rem;
}

.booking-patient-summary__content {
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
    min-width: 0;
}

.booking-patient-summary__content span {
    color: var(--text-color-secondary);
    font-size: 0.72rem;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    font-weight: 700;
}

.booking-patient-summary__content strong {
    font-size: 0.9rem;
    font-weight: 600;
    color: var(--text-color);
    word-break: break-word;
}

.booking-detail-divider {
    margin: 0.75rem 0 !important;
    flex-shrink: 0;
}

/* Modal Split Navigation Workspace */
.booking-modal-workspace {
    display: grid;
    grid-template-columns: 15.5rem minmax(0, 1fr);
    gap: 1.25rem;
    margin-top: 0.25rem;
    align-items: stretch;
    min-height: 0;
}

.booking-modal-workspace.has-medicine-history {
    grid-template-columns: 14.5rem minmax(0, 1fr) 23rem;
}

/* Left Clinical Section Sidebar */
.booking-modal-sidebar {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    border-right: 1px solid var(--surface-border);
    padding-right: 1rem;
}

.booking-modal-tab {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    width: 100%;
    padding: 0.8rem 1rem;
    border: 1px solid transparent;
    border-radius: 6px;
    background: transparent;
    color: var(--text-color-secondary);
    font-family: inherit;
    font-size: 0.92rem;
    font-weight: 600;
    text-align: left;
    cursor: pointer;
    position: relative;
    transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
}

.booking-modal-tab:hover {
    background: var(--surface-hover);
    color: var(--p-primary-600);
}

.booking-modal-tab.is-active {
    background: color-mix(
        in srgb,
        var(--p-primary-500) 10%,
        var(--surface-card)
    );
    border-color: color-mix(
        in srgb,
        var(--p-primary-500) 28%,
        var(--surface-border)
    );
    border-left: 3.5px solid var(--p-primary-500);
    color: var(--p-primary-700);
}

.booking-modal-tab i {
    font-size: 0.96rem;
    color: var(--text-color-secondary);
    flex-shrink: 0;
}

.booking-modal-tab.is-active i {
    color: var(--p-primary-600);
}

.booking-modal-tab__label {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
}

.booking-modal-tab.has-error {
    background: color-mix(in srgb, var(--p-red-500) 8%, var(--surface-card));
    border-color: color-mix(
        in srgb,
        var(--p-red-500) 28%,
        var(--surface-border)
    );
    color: var(--p-red-600);
}

.booking-modal-tab.has-error:hover {
    background: color-mix(in srgb, var(--p-red-500) 14%, var(--surface-card));
    color: var(--p-red-700);
}

.booking-modal-tab.has-error i {
    color: var(--p-red-500);
}

.booking-modal-tab.has-error.is-active {
    background: color-mix(in srgb, var(--p-red-500) 15%, var(--surface-card));
    border-color: color-mix(
        in srgb,
        var(--p-red-500) 45%,
        var(--surface-border)
    );
    border-left: 3.5px solid var(--p-red-500);
    color: var(--p-red-700);
}

.booking-modal-tab.has-error.is-active i {
    color: var(--p-red-600);
}

.booking-modal-tab__error-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.25rem;
    height: 1.25rem;
    padding: 0 0.35rem;
    border-radius: 999px;
    background: var(--p-red-500);
    color: #ffffff;
    font-size: 0.7rem;
    font-weight: 700;
    line-height: 1;
    flex-shrink: 0;
}

.booking-modal-tab__count-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.25rem;
    height: 1.25rem;
    padding: 0 0.35rem;
    border-radius: 999px;
    background: color-mix(
        in srgb,
        var(--p-primary-500) 16%,
        var(--surface-card)
    );
    color: var(--p-primary-700);
    font-size: 0.7rem;
    font-weight: 700;
    line-height: 1;
    flex-shrink: 0;
}

.booking-modal-tab.is-active .booking-modal-tab__count-badge {
    background: var(--p-primary-500);
    color: #ffffff;
}

.booking-modal-tab__indicator {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: var(--p-green-500);
    flex-shrink: 0;
}

/* Center Clinical Form Pane */
.booking-modal-form-pane {
    min-width: 0;
    padding: 0 0.35rem 0 0.15rem;
}

.booking-modal-form-pane .booking-form-card {
    border: none;
    padding: 0 0 1.25rem;
    background: transparent;
}

.booking-modal-form-pane .booking-form-card__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
    border-bottom: 1px solid var(--surface-border);
    padding-bottom: 0.6rem;
    margin-bottom: 1rem;
}

.booking-modal-form-pane .booking-form-card__header h4 {
    margin: 0;
    font-size: 1.08rem;
    font-weight: 700;
    color: var(--text-color);
}

.booking-form-card__header-actions {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.booking-form-card__error-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.22rem 0.6rem;
    border-radius: 999px;
    background: color-mix(in srgb, var(--p-red-500) 12%, var(--surface-card));
    border: 1px solid color-mix(in srgb, var(--p-red-500) 30%, transparent);
    color: var(--p-red-600);
    font-size: 0.74rem;
    font-weight: 700;
}

.mb-error-banner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    margin-bottom: 0.85rem;
    padding: 0.6rem 0.85rem;
    border-radius: 8px;
    border: 1px solid var(--p-red-300);
    background: var(--p-red-50);
    color: var(--p-red-700);
    font-size: 0.84rem;
}

/* Understated Inline Request Context Strip */
.request-context-strip {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
    margin-bottom: 1rem;
    padding: 0.7rem 0.9rem;
    border: 1px solid var(--surface-border);
    border-radius: 8px;
    background: var(--surface-50);
}

.request-context-strip__row {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.request-context-strip__label {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    font-size: 0.74rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--text-color-secondary);
}

.request-context-strip__label i {
    color: var(--p-primary-500);
}

.request-context-strip__complaint {
    display: flex;
    align-items: flex-start;
    gap: 0.45rem;
    font-size: 0.84rem;
    color: var(--text-color);
    line-height: 1.4;
}

.request-context-strip__complaint i {
    margin-top: 0.16rem;
    font-size: 0.78rem;
    color: var(--p-primary-500);
    flex-shrink: 0;
}

.request-context-strip__complaint span.is-empty {
    color: var(--text-color-secondary);
    font-style: italic;
}

.mb-improvement-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.12rem 0.5rem;
    border: 1px solid transparent;
    border-radius: 999px;
    font-size: 0.72rem;
    font-weight: 700;
    white-space: nowrap;
}

.mb-improvement-track {
    width: 6.5rem;
    height: 0.42rem;
    border-radius: 999px;
    background: var(--surface-200);
    overflow: hidden;
}

.mb-improvement-track--wide {
    width: 100%;
    height: 0.5rem;
}

.mb-improvement-fill {
    height: 100%;
    border-radius: 999px;
}

.mb-progress-expanded {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    width: 100%;
}

.mb-progress-expanded__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.mb-muted-inline {
    font-size: 0.82rem;
    color: var(--text-color-secondary);
}

/* Flat Form Grid & Fields (1:1 Match with AppointmentDetailsDialog) */
.booking-field {
    display: grid;
    gap: 0.35rem;
    align-content: start;
}

.booking-field--wide {
    grid-column: 1 / -1;
}

.booking-field label {
    color: var(--text-color);
    font-size: 0.82rem;
    font-weight: 600;
}

.booking-field__required {
    color: var(--p-red-500);
    font-weight: 700;
    margin-left: 0.12rem;
}

.booking-field--error label {
    color: var(--p-red-600);
}

.booking-field__label-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.45rem;
    min-height: 1.45rem;
}

.booking-form-grid {
    display: grid;
    gap: 0.9rem;
    grid-template-columns: repeat(2, minmax(0, 1fr));
}

.booking-modal-workspace :deep(.p-inputtext),
.booking-modal-workspace :deep(.p-textarea),
.booking-modal-workspace :deep(.p-datepicker),
.booking-modal-workspace :deep(.p-inputnumber) {
    width: 100%;
}

.booking-modal-workspace :deep(.p-textarea) {
    resize: vertical;
}

.booking-field__error {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    color: var(--p-red-500);
    font-size: 0.76rem;
    font-weight: 600;
}

.booking-field__error i {
    font-size: 0.8rem;
}

.readonly-detail-box {
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
    padding: 0.7rem 0.85rem;
    border: 1px solid var(--surface-border);
    border-radius: 8px;
    background: var(--surface-50);
    font-size: 0.88rem;
    color: var(--text-color);
}

.readonly-detail-box--row {
    flex-direction: row;
    align-items: center;
    justify-content: space-between;
    gap: 0.65rem;
    flex-wrap: wrap;
}

.readonly-detail-box__copy {
    margin: 0;
    line-height: 1.48;
}

.readonly-detail-box__copy.is-empty {
    color: var(--text-color-secondary);
    font-style: italic;
}

.readonly-detail-box__sub {
    font-size: 0.76rem;
    color: var(--text-color-secondary);
}

/* Medicines Picker & Table */
.mb-suggestion-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    width: 100%;
    gap: 0.75rem;
}

.mb-suggestion-row__label {
    font-weight: 700;
    font-size: 0.85rem;
}

.mb-empty-meds {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.55rem;
    padding: 1rem 0.9rem;
    border: 1px dashed var(--surface-border);
    border-radius: 8px;
    background: var(--surface-50);
    color: var(--text-color-secondary);
    font-size: 0.84rem;
}

.mb-med-table-wrap {
    border: 1px solid var(--surface-border);
    border-radius: 8px;
    overflow-x: auto;
    background: var(--surface-card);
}

.mb-med-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.85rem;
}

.mb-med-table th {
    padding: 0.5rem 0.75rem;
    text-align: left;
    font-size: 0.71rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--text-color-secondary);
    background: var(--surface-50);
    border-bottom: 1px solid var(--surface-border);
}

.mb-med-table td {
    padding: 0.5rem 0.75rem;
    border-bottom: 1px solid var(--surface-border);
    vertical-align: middle;
}

.mb-med-table tbody tr:last-child td {
    border-bottom: none;
}

.mb-med-name-row {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.mb-med-index {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.4rem;
    height: 1.4rem;
    border-radius: 999px;
    background: var(--surface-100);
    color: var(--text-color-secondary);
    font-size: 0.74rem;
    font-weight: 700;
    flex-shrink: 0;
}

.mb-med-name {
    font-weight: 700;
    color: var(--text-color);
}

.mb-med-tags {
    display: flex;
    align-items: center;
    gap: 0.3rem;
    flex-wrap: wrap;
}

.mb-tag {
    font-size: 0.7rem !important;
    padding: 0.14rem 0.45rem !important;
    white-space: nowrap;
}

.mb-qty-stepper :deep(.p-inputnumber-input) {
    text-align: center;
    padding: 0.35rem 0.25rem;
    font-size: 0.84rem;
    width: 2.5rem;
}

.mb-qty-stepper :deep(.p-inputnumber-button) {
    width: 1.85rem;
    padding: 0;
}

.mb-day-pills {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
}

.mb-day-pill {
    padding: 0.12rem 0.46rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    color: var(--text-color-secondary);
    font-family: inherit;
    font-size: 0.7rem;
    font-weight: 700;
    line-height: 1.25;
    cursor: pointer;
    transition: all 0.15s ease;
}

.mb-day-pill.is-active,
.mb-day-pill:hover {
    border-color: var(--p-primary-500);
    background: var(--p-primary-500);
    color: #ffffff;
}

/* Follow-up SMS Toggle (Exact Match with AppointmentDetailsDialog) */
.followup-sms-toggle {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.14rem 0.52rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    color: var(--text-color-secondary);
    font-family: inherit;
    font-size: 0.7rem;
    font-weight: 700;
    line-height: 1.25;
    white-space: nowrap;
    flex-shrink: 0;
    cursor: pointer;
    transition: all 0.15s ease;
}

.followup-sms-toggle i {
    font-size: 0.66rem;
}

.followup-sms-toggle:hover {
    border-color: var(--p-primary-500);
    color: var(--p-primary-600);
}

.followup-sms-toggle.is-blocked {
    border-color: color-mix(in srgb, #dc2626 35%, var(--surface-border));
    background: color-mix(in srgb, #dc2626 10%, var(--surface-card));
    color: #b91c1c;
}

.followup-sms-toggle.is-blocked:hover {
    border-color: #dc2626;
    background: color-mix(in srgb, #dc2626 15%, var(--surface-card));
}

/* Right-Side Full-Height Scrollable Medicine History Panel (1:1 Match with AppointmentDetailsDialog) */
.medicine-history-panel {
    display: flex;
    flex-direction: column;
    height: 100%;
    min-height: 0;
    overflow: hidden;
    border: 1px solid var(--surface-border);
    border-radius: 12px;
    background: color-mix(in srgb, var(--surface-50) 75%, var(--surface-card));
    padding: 0.85rem;
    gap: 0.65rem;
}

.medicine-history-panel__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    flex-shrink: 0;
    padding-bottom: 0.45rem;
    border-bottom: 1px solid
        color-mix(in srgb, var(--surface-border) 75%, transparent);
}

.medicine-history-panel__title-row {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    min-width: 0;
}

.medicine-history-panel__title {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.92rem;
    font-weight: 700;
    color: var(--text-color);
}

.medicine-history-panel__title i {
    color: var(--p-primary-600);
    font-size: 0.95rem;
}

.medicine-history-panel__count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.35rem;
    height: 1.35rem;
    padding: 0 0.4rem;
    border-radius: 999px;
    background: color-mix(
        in srgb,
        var(--p-primary-500) 14%,
        var(--surface-card)
    );
    color: var(--p-primary-700);
    font-size: 0.72rem;
    font-weight: 700;
}

.medicine-history-panel__header-actions {
    display: inline-flex;
    align-items: center;
    gap: 0.2rem;
    flex-shrink: 0;
}

.medicine-history-panel__icon-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.8rem;
    height: 1.8rem;
    border: 1px solid transparent;
    border-radius: 7px;
    background: transparent;
    color: var(--text-color-secondary);
    cursor: pointer;
    transition: all 0.15s ease;
}

.medicine-history-panel__icon-btn:hover:not(:disabled) {
    background: var(--surface-card);
    border-color: var(--surface-border);
    color: var(--text-color);
}

.medicine-history-panel__icon-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.medicine-history-panel__controls {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
    flex-shrink: 0;
}

.medicine-history-search {
    position: relative;
    display: flex;
    align-items: center;
}

.medicine-history-search > i {
    position: absolute;
    left: 0.7rem;
    font-size: 0.8rem;
    color: var(--text-color-secondary);
    pointer-events: none;
}

.medicine-history-search__input {
    width: 100%;
    padding: 0.46rem 1.85rem 0.46rem 2rem;
    border: 1px solid var(--surface-border);
    border-radius: 8px;
    background: var(--surface-card);
    color: var(--text-color);
    font-family: inherit;
    font-size: 0.8rem;
    outline: none;
    transition:
        border-color 0.15s ease,
        box-shadow 0.15s ease;
}

.medicine-history-search__input:focus {
    border-color: var(--p-primary-500);
    box-shadow: 0 0 0 2px
        color-mix(in srgb, var(--p-primary-500) 15%, transparent);
}

.medicine-history-search__clear {
    position: absolute;
    right: 0.35rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.4rem;
    height: 1.4rem;
    border: none;
    border-radius: 999px;
    background: transparent;
    color: var(--text-color-secondary);
    cursor: pointer;
}

.medicine-history-search__clear:hover {
    background: var(--surface-hover);
    color: var(--text-color);
}

.medicine-history-filters {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(0, 1fr));
    gap: 0.25rem;
    padding: 0.2rem;
    border-radius: 8px;
    background: var(--surface-card);
    border: 1px solid var(--surface-border);
}

.medicine-history-filter-pill {
    padding: 0.28rem 0.35rem;
    border: none;
    border-radius: 6px;
    background: transparent;
    color: var(--text-color-secondary);
    font-family: inherit;
    font-size: 0.71rem;
    font-weight: 600;
    cursor: pointer;
    text-align: center;
    white-space: nowrap;
    transition: all 0.15s ease;
}

.medicine-history-filter-pill:hover {
    color: var(--text-color);
    background: var(--surface-50);
}

.medicine-history-filter-pill.is-active {
    background: var(--p-primary-500);
    color: #ffffff;
    box-shadow: 0 1px 3px rgba(15, 118, 110, 0.22);
}

.medicine-history-panel__scroller {
    flex: 1 1 0;
    min-height: 0;
}

.medicine-history-panel__scroller :deep(.medicine-history-panel__list) {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
    padding: 0.1rem 0 0.25rem;
}

.med-history-skeleton-list {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
}

.med-history-skeleton {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    padding: 0.85rem;
    border-radius: 10px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
}

.med-history-skeleton__bar {
    height: 0.72rem;
    border-radius: 4px;
    background: color-mix(
        in srgb,
        var(--surface-border) 70%,
        var(--surface-card)
    );
    animation: medHistoryPulse 1.4s ease-in-out infinite;
}

.med-history-skeleton__bar--short {
    width: 45%;
}

.med-history-skeleton__bar--med {
    width: 75%;
}

@keyframes medHistoryPulse {
    0%,
    100% {
        opacity: 0.45;
    }
    50% {
        opacity: 0.9;
    }
}

.med-history-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    padding: 2.25rem 1rem;
    text-align: center;
    color: var(--text-color-secondary);
    border: 1px dashed var(--surface-border);
    border-radius: 10px;
    background: var(--surface-card);
}

.med-history-empty i {
    font-size: 1.5rem;
    opacity: 0.65;
}

.med-history-empty p {
    margin: 0;
    font-size: 0.82rem;
    line-height: 1.45;
}

.med-history-card {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    padding: 0.8rem 0.85rem;
    border: 1px solid var(--surface-border);
    border-left: 3px solid var(--p-primary-500);
    border-radius: 10px;
    background: var(--surface-card);
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
    transition:
        border-color 0.15s ease,
        box-shadow 0.15s ease;
    flex-shrink: 0;
}

.med-history-card:hover {
    border-color: color-mix(
        in srgb,
        var(--p-primary-400) 60%,
        var(--surface-border)
    );
    border-left-color: var(--p-primary-500);
    box-shadow: 0 3px 10px rgba(15, 23, 42, 0.06);
}

.med-history-card.is-parcel {
    border-left: 3px solid #f59e0b;
}

.med-history-card.is-parcel:hover {
    border-left-color: #d97706;
}

.med-history-card.is-order {
    border-left: 3px solid #0284c7;
}

.med-history-card.is-order:hover {
    border-left-color: #0369a1;
}

.med-history-card__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.4rem;
}

.med-history-card__date-group {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    min-width: 0;
}

.med-history-card__date {
    font-size: 0.86rem;
    font-weight: 700;
    color: var(--text-color);
}

.med-history-card__source {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.16rem 0.5rem;
    border-radius: 999px;
    font-size: 0.68rem;
    font-weight: 700;
    flex-shrink: 0;
}

.med-history-card__source.is-appointment {
    background: color-mix(
        in srgb,
        var(--p-primary-500) 12%,
        var(--surface-card)
    );
    color: var(--p-primary-700);
}

.med-history-card__source.is-parcel {
    background: color-mix(in srgb, #f59e0b 15%, var(--surface-card));
    color: #b45309;
}

.med-history-card__source.is-medicine_booking {
    background: color-mix(in srgb, #0284c7 14%, var(--surface-card));
    color: #0369a1;
}

.med-history-card__subrow {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.4rem;
    font-size: 0.74rem;
    color: var(--text-color-secondary);
}

.med-history-card__badge {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.med-history-card__days {
    padding: 0.12rem 0.45rem;
    border-radius: 6px;
    background: var(--surface-100);
    color: var(--text-color);
    font-weight: 700;
    font-size: 0.7rem;
    flex-shrink: 0;
}

.med-history-vitals {
    display: flex;
    flex-wrap: wrap;
    gap: 0.28rem;
}

.med-history-vitals span {
    padding: 0.12rem 0.42rem;
    border-radius: 5px;
    background: var(--surface-100);
    color: var(--text-color-secondary);
    font-size: 0.7rem;
    font-weight: 700;
}

.med-history-card__medicines {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
}

.med-history-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.24rem 0.55rem;
    border-radius: 6px;
    background: color-mix(
        in srgb,
        var(--p-primary-500) 9%,
        var(--surface-card)
    );
    border: 1px solid
        color-mix(in srgb, var(--p-primary-500) 24%, var(--surface-border));
    color: var(--text-color);
    font-family: inherit;
    font-size: 0.73rem;
    font-weight: 700;
    line-height: 1.28;
    word-break: break-word;
}

.med-history-chip--clickable {
    cursor: pointer;
    transition: all 0.15s ease;
}

.med-history-chip--clickable:hover {
    border-color: var(--p-primary-500);
    background: color-mix(
        in srgb,
        var(--p-primary-500) 16%,
        var(--surface-card)
    );
    color: var(--p-primary-700);
}

.med-history-chip em {
    font-style: normal;
    color: var(--p-primary-700);
}

.med-history-card__notes {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    padding: 0.42rem 0.55rem;
    border-radius: 7px;
    background: var(--surface-50);
    font-size: 0.75rem;
    line-height: 1.4;
    color: var(--text-color-secondary);
}

.med-history-card__notes p {
    margin: 0;
    word-break: break-word;
}

.med-history-card__notes strong {
    color: var(--text-color);
    font-weight: 600;
}

.med-history-card__footer {
    display: flex;
    justify-content: flex-end;
    padding-top: 0.15rem;
}

.med-history-repeat-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.3rem 0.7rem;
    border: 1px solid var(--p-primary-400);
    border-radius: 7px;
    background: color-mix(
        in srgb,
        var(--p-primary-500) 8%,
        var(--surface-card)
    );
    color: var(--p-primary-700);
    font-family: inherit;
    font-size: 0.74rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.15s ease;
}

.med-history-repeat-btn:hover {
    background: var(--p-primary-500);
    border-color: var(--p-primary-500);
    color: #ffffff;
}

/* Modal Footer (1:1 Match with AppointmentDetailsDialog) */
.booking-form-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    width: 100%;
    flex-wrap: wrap;
}

.booking-form-footer__status {
    display: flex;
    align-items: center;
    gap: 0.75rem;
}

.booking-form-footer__error {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    color: var(--p-red-600);
    font-size: 0.84rem;
    font-weight: 700;
}

.booking-form-footer__summary {
    color: var(--text-color-secondary);
    font-size: 0.84rem;
    font-weight: 500;
}

.booking-form-footer__summary strong {
    color: var(--text-color);
    font-weight: 700;
}

.booking-form-footer__actions {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    margin-left: auto;
    flex-wrap: wrap;
}

.booking-form-footer__actions :deep(.p-button) {
    width: auto !important;
    white-space: nowrap !important;
    flex-shrink: 0 !important;
}

.booking-empty-state {
    display: grid;
    place-items: center;
    gap: 0.75rem;
    padding: 2.2rem 1.2rem;
    text-align: center;
}

.booking-empty-state--soft {
    min-height: 15rem;
}

.booking-empty-state i {
    font-size: 1.5rem;
    color: var(--text-color-secondary);
}

.booking-empty-state h3 {
    margin: 0;
}

/* Viewport-fitted scrollable workspace on Desktop (Exact Match with AppointmentDetailsDialog) */
@media (min-width: 1025px) {
    .booking-modal-workspace {
        flex: 1 1 0 !important;
        height: auto !important;
        min-height: 17.5rem !important;
        grid-template-rows: minmax(0, 1fr) !important;
        overflow: hidden !important;
    }

    .booking-modal-sidebar {
        overflow-y: auto !important;
        height: 100% !important;
        min-height: 0 !important;
    }

    .booking-modal-form-pane {
        height: 100% !important;
        min-height: 0 !important;
    }

    .medicine-history-panel {
        height: 100% !important;
        min-height: 0 !important;
        overflow: hidden !important;
    }
}

@media (max-width: 1024px) {
    .booking-modal-workspace,
    .booking-modal-workspace.has-medicine-history {
        grid-template-columns: 1fr;
        height: auto;
        max-height: none;
        min-height: auto;
    }

    .medicine-history-panel {
        height: 28rem;
        max-height: 28rem;
        margin-top: 0.25rem;
    }

    .booking-modal-sidebar {
        flex-direction: row;
        overflow-x: auto;
        border-right: none;
        border-bottom: 1px solid var(--surface-border);
        padding-right: 0;
        padding-bottom: 0.65rem;
        gap: 0.45rem;
        white-space: nowrap;
    }

    .booking-modal-tab {
        width: auto;
        padding: 0.55rem 0.85rem;
    }

    .booking-modal-tab.is-active {
        border-left-width: 1px;
        border-bottom: 3px solid var(--p-primary-500);
    }

    .booking-modal-tab.has-error.is-active {
        border-left-color: color-mix(
            in srgb,
            var(--p-red-500) 45%,
            var(--surface-border)
        );
        border-bottom: 3px solid var(--p-red-500);
    }
}

@media (max-width: 640px) {
    .booking-form-grid {
        grid-template-columns: 1fr;
    }

    .booking-detail-identity,
    .booking-form-footer__actions {
        flex-direction: column;
        align-items: stretch;
    }

    .booking-detail-identity__actions {
        justify-content: flex-start;
        flex-wrap: wrap;
    }

    .booking-form-footer__actions {
        gap: 0.5rem;
    }

    .booking-form-footer__actions :deep(.p-button) {
        width: 100% !important;
    }
}

/* Modal dialog button hover animations (Exact Match with AppointmentDetailsDialog) */
.booking-detail-dialog :deep(.p-button) {
    transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
}

.booking-detail-dialog :deep(.p-button:not(:disabled)):hover {
    transform: translateY(-1px);
}

.booking-form-footer__actions :deep(.p-button-success:not(:disabled)):hover {
    box-shadow: 0 4px 12px rgba(34, 197, 94, 0.24);
}

.booking-form-footer__actions :deep(.p-button-outlined:not(:disabled)):hover {
    box-shadow: 0 4px 12px rgba(15, 118, 110, 0.08);
}
</style>
