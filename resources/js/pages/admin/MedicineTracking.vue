<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { echo, echoIsConfigured, useEchoPublic } from '@laravel/echo-vue';
import AutoComplete from 'primevue/autocomplete';
import Avatar from 'primevue/avatar';
import Button from 'primevue/button';
import InputNumber from 'primevue/inputnumber';
import InputText from 'primevue/inputtext';
import Tag from 'primevue/tag';
import { useToast } from 'primevue/usetoast';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AdminScroller from '@/components/AdminScroller.vue';
import InputError from '@/components/InputError.vue';
import { getInitials } from '@/composables/useInitials';
import { useSplitViewScroll } from '@/composables/useSplitViewScroll';
import http from '@/lib/http';
import { dashboard } from '@/routes';
import { medicineTracking } from '@/routes/admin';
import { update as updateMedicineAction } from '@/routes/admin/medicine-tracking';
import { search as searchMedicinesAction } from '@/routes/admin/medicines';

type Session = 'Morning' | 'Evening';

type AppointmentListItem = {
    id: number;
    patientId: number | null;
    patientName: string;
    gender: string | null;
    age: number | null;
    phone: string | null;
    session: Session;
    appointmentNumber: string | null;
    appointmentSequence: number;
    appointmentType: string;
    status: string;
    medicineStatus: boolean;
    amount: string | null;
    paymentType: string | null;
    daysPrescription: number | null;
    followUpDate: string | null;
    diagnosis: string | null;
    treatment: string | null;
    medicationInstructions: string | null;
};

type PrescribedMedicine = {
    name: string;
    category: string;
    size: string;
    quantity: number;
};

type SelectedAppointmentDetails = AppointmentListItem & {
    medicines: PrescribedMedicine[];
};

type PreviousPrescription = {
    id: number;
    date: string;
    dateLabel: string;
    medicines: PrescribedMedicine[];
    treatment: string | null;
    diagnosis: string | null;
    daysPrescription: number | null;
    amount: string | null;
    paymentType: string | null;
};

type MedicineInventoryItem = {
    id: number;
    medicine_id?: number;
    category_id?: number;
    size_id?: number;
    name: string;
    category: string | null;
    size: string | null;
    quantity: number;
};

type QuickFillOption = {
    label: string;
    name?: string;
    category?: string;
    size?: string;
    sizeName?: string;
    stock?: number;
};

const props = defineProps<{
    appointments: AppointmentListItem[];
    selectedId: number | null;
    selectedAppointment: SelectedAppointmentDetails | null;
    previousMedicines: PreviousPrescription[];
    medicinesInventory: MedicineInventoryItem[];
    categories: string[];
    sizes: string[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Medicine Tracking', href: medicineTracking() },
        ],
    },
});

const toast = useToast();
const {
    listPaneRef,
    detailPaneRef,
    scrollToDetailsOnMobile,
    scrollToListOnMobile,
} = useSplitViewScroll();
const activeTab = ref<'current' | 'history'>('current');
const queueSearchQuery = ref('');
const sessionFilter = ref<'All' | Session>('All');
const quickAddMedicine = ref<QuickFillOption | string | null>(null);
const quickFillSelected = ref<Array<QuickFillOption | null>>([]);
const quickFillSuggestions = ref<QuickFillOption[]>([]);

const basePaymentTypes = [
    'Cash',
    'UPI',
    'Net Banking',
    'Not Applicable',
    'Balance',
];

const form = useForm({
    medicines: [] as PrescribedMedicine[],
    amount: 0,
    payment_type: 'Cash',
});

const paymentTypeOptions = computed(() => {
    const current = (form.payment_type || '').trim();

    if (current !== '' && !basePaymentTypes.includes(current)) {
        return [...basePaymentTypes, current];
    }

    return basePaymentTypes;
});

const sessionCounts = computed(() => {
    let morning = 0;
    let evening = 0;

    props.appointments.forEach((apt) => {
        if (apt.session === 'Morning') {
            morning += 1;
        } else if (apt.session === 'Evening') {
            evening += 1;
        }
    });

    return {
        all: props.appointments.length,
        morning,
        evening,
    };
});

const filteredDispatchQueue = computed(() => {
    const q = queueSearchQuery.value.trim().toLowerCase();

    return props.appointments.filter((apt) => {
        if (
            sessionFilter.value !== 'All' &&
            apt.session !== sessionFilter.value
        ) {
            return false;
        }

        if (!q) {
            return true;
        }

        const name = (apt.patientName || '').toLowerCase();
        const token = formatToken(apt.appointmentSequence).toLowerCase();
        const session = (apt.session || '').toLowerCase();

        return (
            name.includes(q) ||
            token.includes(q) ||
            `#${token}`.includes(q) ||
            `token ${token}`.includes(q) ||
            session.includes(q)
        );
    });
});

const totalMedicineUnits = computed(() =>
    form.medicines.reduce((sum, med) => sum + (Number(med.quantity) || 0), 0),
);

const formattedAmountPreview = computed(() => {
    const val = Number(form.amount);
    const safe = Number.isNaN(val) ? 0 : val;

    return `₹${safe.toLocaleString('en-IN', {
        minimumFractionDigits: safe % 1 === 0 ? 0 : 2,
        maximumFractionDigits: 2,
    })}`;
});

function formatDaysLabel(days: number | null | undefined): string {
    if (!days || days <= 0) {
        return 'Not set';
    }

    return days === 1 ? '1 Day' : `${days} Days`;
}

function paymentIcon(type: string): string {
    switch (type) {
        case 'Cash':
            return 'pi pi-wallet';
        case 'UPI':
            return 'pi pi-qrcode';
        case 'Net Banking':
            return 'pi pi-building-columns';
        case 'Not Applicable':
            return 'pi pi-ban';
        case 'Balance':
            return 'pi pi-clock';
        default:
            return 'pi pi-indian-rupee';
    }
}

function resolveMedicineEntry(med: Record<string, any>): PrescribedMedicine {
    if (med && med.id) {
        const parts = String(med.id)
            .split('|')
            .map((s: string) => s.trim());
        const medicineId = parseInt(parts[0], 10);
        const categoryId = parts[1] ? parseInt(parts[1], 10) : null;
        const sizeId = parts[2] ? parseInt(parts[2], 10) : null;
        const found = props.medicinesInventory.find((m) => {
            if (
                m.medicine_id !== undefined &&
                m.category_id !== undefined &&
                m.size_id !== undefined
            ) {
                return (
                    m.medicine_id === medicineId &&
                    m.category_id === categoryId &&
                    m.size_id === sizeId
                );
            }

            return m.id === medicineId;
        });

        if (found) {
            return {
                name: found.name,
                category: found.category || '',
                size: found.size || '',
                quantity: Number(med.quantity) || 1,
            };
        }

        const labelParts = String(med.label || '')
            .split('|')
            .map((s: string) => s.trim());

        return {
            name: labelParts[0] || med.label || '',
            category: labelParts[1] || '',
            size: labelParts[2] || '',
            quantity: Number(med.quantity) || 1,
        };
    }

    return {
        name: med?.name || '',
        category: med?.category || '',
        size: med?.size || '',
        quantity: Number(med?.quantity) || 1,
    };
}

watch(
    () => props.selectedAppointment,
    (appointment, oldAppointment) => {
        if (appointment) {
            const nextMedicines = (appointment.medicines || []).map((med) =>
                resolveMedicineEntry(med as Record<string, any>),
            );

            const nextValues = {
                medicines: nextMedicines,
                amount: appointment.amount ? Number(appointment.amount) : 0,
                payment_type: appointment.paymentType || 'Cash',
            };

            if (appointment.id === oldAppointment?.id && form.isDirty) {
                form.defaults(nextValues);

                return;
            }

            form.defaults(nextValues);
            form.reset();
            quickFillSelected.value = nextMedicines.map((med) => ({
                label: [
                    med.name.toUpperCase(),
                    med.category?.toUpperCase(),
                    med.size?.toUpperCase(),
                ]
                    .filter(Boolean)
                    .join(' | '),
            }));

            if (appointment.id !== oldAppointment?.id) {
                activeTab.value = 'current';
            }
        } else {
            form.defaults({
                medicines: [],
                amount: 0,
                payment_type: 'Cash',
            });
            form.reset();
            quickFillSelected.value = [];
        }
    },
    { immediate: true },
);

let isPageActive = true;

onBeforeUnmount(() => {
    isPageActive = false;
});

useEchoPublic('live-queue', 'QueueUpdated', () => {
    if (!isPageActive) {
        return;
    }

    router.reload({
        only: [
            'appointments',
            'selectedId',
            'selectedAppointment',
            'previousMedicines',
            'medicinesInventory',
        ],
    });
});

const parsedPreviousMedicines = computed(() => {
    return (props.previousMedicines || []).map((historyItem) => ({
        ...historyItem,
        medicines: (historyItem.medicines || []).map((med) =>
            resolveMedicineEntry(med as Record<string, any>),
        ),
    }));
});

function formatToken(sequence: number): string {
    return sequence.toString().padStart(2, '0');
}

function selectAppointment(id: number): void {
    scrollToDetailsOnMobile();
    router.get(medicineTracking({ query: { selected: id } }).url, undefined, {
        preserveState: true,
        preserveScroll: true,
    });
}

async function searchQuickFill(event: { query: string }): Promise<void> {
    const query = event.query.trim();

    try {
        const { data } = await http.get(
            searchMedicinesAction({ query: { query } }).url,
        );
        quickFillSuggestions.value = data;
    } catch {
        quickFillSuggestions.value = [];
    }
}

function appendOrIncrementMedicine(
    med: PrescribedMedicine,
    optionLabel?: string,
): void {
    const normalizedKey = `${med.name.trim().toLowerCase()}|${med.category.trim().toLowerCase()}|${med.size.trim().toLowerCase()}`;
    const existingIndex = form.medicines.findIndex(
        (item) =>
            `${item.name.trim().toLowerCase()}|${item.category.trim().toLowerCase()}|${item.size.trim().toLowerCase()}` ===
            normalizedKey,
    );

    if (existingIndex !== -1 && med.name.trim() !== '') {
        form.medicines[existingIndex].quantity += med.quantity || 1;

        return;
    }

    form.medicines.push({ ...med });
    quickFillSelected.value.push({
        label:
            optionLabel ||
            [
                med.name.toUpperCase(),
                med.category?.toUpperCase(),
                med.size?.toUpperCase(),
            ]
                .filter(Boolean)
                .join(' | '),
    });
}

function onQuickAddMedicineSelected(event: { value: QuickFillOption }): void {
    const option = event.value;

    if (!option || typeof option !== 'object') {
        return;
    }

    const parts = (option.label || '').split('|').map((s: string) => s.trim());

    appendOrIncrementMedicine(
        {
            name: parts[0] || option.name || '',
            category: parts[1] || option.category || '',
            size: parts[2] || option.sizeName || option.size || '',
            quantity: 1,
        },
        option.label,
    );
    quickAddMedicine.value = null;
}

function addMedicineRow(): void {
    form.medicines.push({
        name: '',
        category: '',
        size: '',
        quantity: 1,
    });
    quickFillSelected.value.push(null);
}

function removeMedicineRow(index: number): void {
    form.medicines.splice(index, 1);
    quickFillSelected.value.splice(index, 1);
}

function onInventoryMedSelected(option: QuickFillOption, index: number): void {
    if (!option) {
        return;
    }

    const parts = (option.label || '').split('|').map((s: string) => s.trim());

    form.medicines[index] = {
        name: parts[0] || option.name || '',
        category: parts[1] || option.category || '',
        size: parts[2] || option.sizeName || option.size || '',
        quantity: form.medicines[index]?.quantity || 1,
    };
}

function handleAmountInput(event: { value: string | number | null }): void {
    const parsed = Number(event.value);

    if (!Number.isNaN(parsed) && parsed >= 0) {
        form.amount = parsed;
    }
}

function handleQuantityInput(
    index: number,
    event: { value: string | number | null },
): void {
    const parsed = Number(event.value);

    if (!Number.isNaN(parsed) && parsed >= 1 && form.medicines[index]) {
        form.medicines[index].quantity = Math.max(1, Math.trunc(parsed));
    }
}

function copyPastPrescription(medicines: PrescribedMedicine[]): void {
    if (!medicines || medicines.length === 0) {
        toast.add({
            severity: 'warn',
            summary: 'Prescription History',
            detail: 'No medicines to copy.',
            life: 3000,
        });

        return;
    }

    medicines.forEach((med) => {
        appendOrIncrementMedicine({
            name: med.name,
            category: med.category,
            size: med.size,
            quantity: med.quantity,
        });
    });

    activeTab.value = 'current';
    toast.add({
        severity: 'success',
        summary: 'Copied',
        detail: `Added ${medicines.length} medicine(s) to current prescription.`,
        life: 3000,
    });
}

function copyPastMedicine(med: PrescribedMedicine): void {
    appendOrIncrementMedicine({
        name: med.name,
        category: med.category,
        size: med.size,
        quantity: med.quantity,
    });

    toast.add({
        severity: 'success',
        summary: 'Copied',
        detail: `Added ${med.name} to current prescription.`,
        life: 3000,
    });
}

function submitForm(): void {
    if (!props.selectedAppointment) {
        return;
    }

    if (document.activeElement instanceof HTMLElement) {
        document.activeElement.blur();
    }

    const headers: Record<string, string> = {};

    if (echoIsConfigured()) {
        try {
            const socketId = echo().socketId();

            if (socketId) {
                headers['X-Socket-Id'] = socketId;
            }
        } catch {
            // Ignore when Echo is not active
        }
    }

    form.patch(updateMedicineAction(props.selectedAppointment.id).url, {
        preserveScroll: true,
        headers,
        onSuccess: () => {
            toast.add({
                severity: 'success',
                summary: 'Completed',
                detail: 'Prescription & payment updated successfully.',
                life: 3500,
            });
        },
    });
}
</script>

<template>
    <div class="page-grid medicine-tracking-workspace">
        <Head title="Medicine Tracking & Billing" />

        <section class="medicine-split-view">
            <!-- Left Pane: Dispatch Queue (sticky on desktop, smooth mobile scroll) -->
            <article
                ref="listPaneRef"
                class="page-card queue-pane split-sticky-pane"
            >
                <div class="queue-toolbar">
                    <div class="queue-toolbar__top">
                        <div class="queue-toolbar__copy">
                            <h3 class="panel-title">Dispatch Queue</h3>
                            <p class="panel-subtitle">
                                Completed visits awaiting medicine &amp; billing
                            </p>
                        </div>
                        <Tag
                            :value="`${props.appointments.length} pending`"
                            :severity="
                                props.appointments.length > 0
                                    ? 'warn'
                                    : 'success'
                            "
                        />
                    </div>

                    <div class="queue-search-row">
                        <span class="queue-search-wrapper">
                            <i class="pi pi-search queue-search-icon"></i>
                            <InputText
                                v-model="queueSearchQuery"
                                placeholder="Search patient name or token..."
                                class="queue-search-input"
                            />
                        </span>
                        <Button
                            v-if="queueSearchQuery"
                            type="button"
                            icon="pi pi-times"
                            severity="secondary"
                            outlined
                            size="small"
                            aria-label="Clear search"
                            @click="queueSearchQuery = ''"
                        />
                    </div>

                    <div class="queue-filter-pills">
                        <button
                            type="button"
                            class="queue-filter-pill"
                            :class="{ 'is-active': sessionFilter === 'All' }"
                            @click="sessionFilter = 'All'"
                        >
                            All ({{ sessionCounts.all }})
                        </button>
                        <button
                            type="button"
                            class="queue-filter-pill"
                            :class="{
                                'is-active': sessionFilter === 'Morning',
                            }"
                            @click="sessionFilter = 'Morning'"
                        >
                            Morning ({{ sessionCounts.morning }})
                        </button>
                        <button
                            type="button"
                            class="queue-filter-pill"
                            :class="{
                                'is-active': sessionFilter === 'Evening',
                            }"
                            @click="sessionFilter = 'Evening'"
                        >
                            Evening ({{ sessionCounts.evening }})
                        </button>
                    </div>
                </div>

                <AdminScroller
                    v-if="filteredDispatchQueue.length > 0"
                    class="queue-directory-list"
                    content-class="split-scroll-content"
                    thumb-size="sm"
                >
                    <button
                        v-for="apt in filteredDispatchQueue"
                        :key="apt.id"
                        type="button"
                        class="queue-directory-item"
                        :class="{ 'is-selected': selectedId === apt.id }"
                        @click="selectAppointment(apt.id)"
                    >
                        <div class="queue-directory-item__left">
                            <span class="admin-token-chip queue-token-chip">
                                #{{ formatToken(apt.appointmentSequence) }}
                            </span>
                            <div class="queue-directory-item__identity">
                                <span class="queue-directory-item__name">
                                    {{ apt.patientName }}
                                </span>
                                <span class="queue-directory-item__meta">
                                    {{ apt.session }} · {{ apt.appointmentType }}
                                    <template v-if="apt.age">
                                        · {{ apt.age }}y
                                    </template>
                                    <template v-if="apt.gender">
                                        · {{ apt.gender }}
                                    </template>
                                </span>
                            </div>
                        </div>

                        <div class="queue-directory-item__right">
                            <Tag
                                v-if="apt.amount"
                                :value="`₹${apt.amount}${apt.paymentType ? ` · ${apt.paymentType}` : ''}`"
                                severity="info"
                                class="queue-status-tag"
                            />
                            <Tag
                                v-else
                                value="Unpaid"
                                severity="danger"
                                class="queue-status-tag"
                            />
                            <span
                                v-if="apt.daysPrescription"
                                class="queue-rx-meta"
                            >
                                <i class="pi pi-calendar"></i>
                                {{ apt.daysPrescription }}d Rx
                            </span>
                        </div>
                    </button>
                </AdminScroller>

                <div v-else class="admin-empty-state admin-empty-state--soft">
                    <i
                        :class="
                            props.appointments.length === 0
                                ? 'pi pi-check-circle'
                                : 'pi pi-search'
                        "
                    ></i>
                    <h3>
                        {{
                            props.appointments.length === 0
                                ? 'All caught up'
                                : 'No matching visits'
                        }}
                    </h3>
                    <p>
                        {{
                            props.appointments.length === 0
                                ? "All medicines have been dispatched for today's queue."
                                : 'Try a different patient name, token number, or session filter.'
                        }}
                    </p>
                </div>
            </article>

            <!-- Right Pane: Stacked Cards (matching Patients.vue patient-detail-stack) -->
            <div
                ref="detailPaneRef"
                class="dispatch-detail-stack split-detail-anchor"
            >
                <template v-if="selectedAppointment">
                    <button
                        type="button"
                        class="split-mobile-back-btn"
                        @click="scrollToListOnMobile"
                    >
                        <i class="pi pi-arrow-left"></i>
                        <span>Back to Dispatch Queue</span>
                    </button>
                    <!-- Card 1: Selected Patient & Clinical Summary -->
                    <article class="page-card patient-summary-card">
                        <div class="patient-summary-top">
                            <div class="patient-summary-identity">
                                <Avatar
                                    :label="
                                        getInitials(
                                            selectedAppointment.patientName,
                                        )
                                    "
                                    shape="circle"
                                    class="patient-avatar"
                                />
                                <div class="patient-summary-copy">
                                    <div class="patient-summary-eyebrow-row">
                                        <span class="admin-token-chip">
                                            Token #{{
                                                formatToken(
                                                    selectedAppointment.appointmentSequence,
                                                )
                                            }}
                                        </span>
                                        <Tag
                                            :value="selectedAppointment.session"
                                            :severity="
                                                selectedAppointment.session ===
                                                'Morning'
                                                    ? 'warn'
                                                    : 'info'
                                            "
                                        />
                                        <Tag
                                            :value="
                                                selectedAppointment.appointmentType
                                            "
                                            severity="secondary"
                                        />
                                    </div>
                                    <h2 class="patient-summary-name">
                                        {{ selectedAppointment.patientName }}
                                    </h2>
                                    <div class="patient-summary-meta">
                                        <span v-if="selectedAppointment.age">
                                            {{ selectedAppointment.age }} yrs
                                        </span>
                                        <span v-if="selectedAppointment.gender">
                                            {{ selectedAppointment.gender }}
                                        </span>
                                        <span v-if="selectedAppointment.phone">
                                            <i class="pi pi-phone"></i>
                                            {{ selectedAppointment.phone }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div class="patient-summary-rx">
                                <span class="patient-summary-rx__label">
                                    Prescription Days
                                </span>
                                <strong class="patient-summary-rx__value">
                                    {{
                                        formatDaysLabel(
                                            selectedAppointment.daysPrescription,
                                        )
                                    }}
                                </strong>
                                <span class="patient-summary-rx__sub">
                                    Follow-up:
                                    {{
                                        selectedAppointment.followUpDate ||
                                        'Not scheduled'
                                    }}
                                </span>
                            </div>
                        </div>

                        <div class="clinical-grid">
                            <div class="clinical-item">
                                <span class="clinical-item__icon">
                                    <i class="pi pi-heart"></i>
                                </span>
                                <div class="clinical-item__body">
                                    <span class="clinical-item__label">
                                        Diagnosis
                                    </span>
                                    <p
                                        class="clinical-item__text"
                                        :class="{
                                            'is-empty':
                                                !selectedAppointment.diagnosis,
                                        }"
                                    >
                                        {{
                                            selectedAppointment.diagnosis ||
                                            'Not specified'
                                        }}
                                    </p>
                                </div>
                            </div>

                            <div class="clinical-item">
                                <span class="clinical-item__icon">
                                    <i class="pi pi-file-edit"></i>
                                </span>
                                <div class="clinical-item__body">
                                    <span class="clinical-item__label">
                                        Treatment Plan
                                    </span>
                                    <p
                                        class="clinical-item__text"
                                        :class="{
                                            'is-empty':
                                                !selectedAppointment.treatment,
                                        }"
                                    >
                                        {{
                                            selectedAppointment.treatment ||
                                            'Not specified'
                                        }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="selectedAppointment.medicationInstructions"
                            class="instructions-callout"
                        >
                            <span class="instructions-callout__label">
                                <i class="pi pi-info-circle"></i>
                                Medication Instructions
                            </span>
                            <p class="instructions-callout__text">
                                {{ selectedAppointment.medicationInstructions }}
                            </p>
                        </div>
                    </article>

                    <!-- Cards 2 & 3 wrapped in a single form for native submit -->
                    <form
                        class="dispatch-form-stack"
                        @submit.prevent="submitForm"
                    >
                        <!-- Card 2: Prescribed Medicines / Previous Prescriptions -->
                        <article class="page-card workspace-card">
                            <div class="workspace-card__header">
                                <div class="workspace-tabs">
                                    <button
                                        type="button"
                                        class="workspace-tab"
                                        :class="{
                                            'is-active':
                                                activeTab === 'current',
                                        }"
                                        @click="activeTab = 'current'"
                                    >
                                        <i class="pi pi-box"></i>
                                        <span>Dispense Medicines</span>
                                        <span class="workspace-tab__count">
                                            {{ form.medicines.length }}
                                        </span>
                                    </button>
                                    <button
                                        type="button"
                                        class="workspace-tab"
                                        :class="{
                                            'is-active':
                                                activeTab === 'history',
                                        }"
                                        @click="activeTab = 'history'"
                                    >
                                        <i class="pi pi-history"></i>
                                        <span>Previous Prescriptions</span>
                                        <span class="workspace-tab__count">
                                            {{ parsedPreviousMedicines.length }}
                                        </span>
                                    </button>
                                </div>

                                <Button
                                    v-if="activeTab === 'current'"
                                    type="button"
                                    icon="pi pi-plus"
                                    label="Add Row"
                                    size="small"
                                    severity="secondary"
                                    outlined
                                    @click="addMedicineRow"
                                />
                            </div>

                            <!-- Tab 1: Current Prescription Editor -->
                            <div
                                v-show="activeTab === 'current'"
                                class="workspace-pane"
                            >
                                <div class="quick-add-strip">
                                    <AutoComplete
                                        v-model="quickAddMedicine"
                                        :suggestions="quickFillSuggestions"
                                        option-label="label"
                                        dropdown
                                        fluid
                                        placeholder="Search inventory by medicine name, potency (e.g. 200C), or size (e.g. 30ml)..."
                                        @complete="searchQuickFill"
                                        @option-select="
                                            onQuickAddMedicineSelected
                                        "
                                    >
                                        <template #option="slotProps">
                                            <div class="suggestion-row">
                                                <span
                                                    class="suggestion-row__label"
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
                                    <InputError
                                        :message="form.errors.medicines"
                                    />
                                </div>

                                <div
                                    v-if="form.medicines.length === 0"
                                    class="empty-medicines-state"
                                >
                                    <i class="pi pi-box"></i>
                                    <p>
                                        No medicines added yet. Search above to
                                        add from inventory or copy from Previous
                                        Prescriptions.
                                    </p>
                                </div>

                                <div v-else class="medicine-table-wrap">
                                    <table class="medicine-table">
                                        <thead>
                                            <tr>
                                                <th>Medicine</th>
                                                <th style="width: 11.5rem">
                                                    Potency / Size
                                                </th>
                                                <th style="width: 8.5rem">
                                                    Qty
                                                </th>
                                                <th
                                                    style="width: 3.25rem"
                                                    class="text-center"
                                                ></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr
                                                v-for="(
                                                    med, idx
                                                ) in form.medicines"
                                                :key="idx"
                                            >
                                                <td>
                                                    <div
                                                        v-if="med.name"
                                                        class="med-name-row"
                                                    >
                                                        <span class="med-index">
                                                            {{ idx + 1 }}
                                                        </span>
                                                        <strong
                                                            class="med-name-text"
                                                        >
                                                            {{ med.name }}
                                                        </strong>
                                                    </div>
                                                    <AutoComplete
                                                        v-else
                                                        v-model="
                                                            quickFillSelected[
                                                                idx
                                                            ]
                                                        "
                                                        :suggestions="
                                                            quickFillSuggestions
                                                        "
                                                        option-label="label"
                                                        placeholder="Select medicine from inventory..."
                                                        force-selection
                                                        fluid
                                                        @complete="
                                                            searchQuickFill
                                                        "
                                                        @option-select="
                                                            (e) =>
                                                                onInventoryMedSelected(
                                                                    e.value,
                                                                    idx,
                                                                )
                                                        "
                                                    />
                                                </td>
                                                <td>
                                                    <div class="med-tags">
                                                        <Tag
                                                            v-if="med.category"
                                                            :value="
                                                                med.category
                                                            "
                                                            severity="secondary"
                                                            class="med-tag"
                                                        />
                                                        <Tag
                                                            v-if="med.size"
                                                            :value="med.size"
                                                            severity="contrast"
                                                            class="med-tag"
                                                        />
                                                        <span
                                                            v-if="
                                                                !med.category &&
                                                                !med.size
                                                            "
                                                            class="muted-dash"
                                                        >
                                                            —
                                                        </span>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="qty-stepper">
                                                        <InputNumber
                                                            v-model="
                                                                med.quantity
                                                            "
                                                            :min="1"
                                                            :use-grouping="
                                                                false
                                                            "
                                                            show-buttons
                                                            button-layout="horizontal"
                                                            increment-button-icon="pi pi-plus"
                                                            decrement-button-icon="pi pi-minus"
                                                            fluid
                                                            @input="
                                                                (event) =>
                                                                    handleQuantityInput(
                                                                        idx,
                                                                        event,
                                                                    )
                                                            "
                                                        />
                                                    </div>
                                                </td>
                                                <td class="text-center">
                                                    <Button
                                                        type="button"
                                                        icon="pi pi-trash"
                                                        severity="danger"
                                                        text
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

                            <!-- Tab 2: Previous Prescription History -->
                            <div
                                v-show="activeTab === 'history'"
                                class="workspace-pane history-pane"
                            >
                                <div
                                    v-if="parsedPreviousMedicines.length === 0"
                                    class="empty-medicines-state"
                                >
                                    <i class="pi pi-history"></i>
                                    <p>
                                        No completed past appointments found for
                                        this patient.
                                    </p>
                                </div>

                                <div v-else class="history-timeline">
                                    <div
                                        v-for="historyItem in parsedPreviousMedicines"
                                        :key="historyItem.id"
                                        class="history-record"
                                    >
                                        <div class="history-record__header">
                                            <div class="history-record__meta">
                                                <span
                                                    class="history-record__date"
                                                >
                                                    <i
                                                        class="pi pi-calendar"
                                                    ></i>
                                                    {{ historyItem.dateLabel }}
                                                </span>
                                                <Tag
                                                    v-if="
                                                        historyItem.daysPrescription
                                                    "
                                                    :value="`${formatDaysLabel(historyItem.daysPrescription)} Rx`"
                                                    severity="success"
                                                    class="queue-status-tag"
                                                />
                                                <Tag
                                                    v-if="historyItem.amount"
                                                    :value="`₹${historyItem.amount}${historyItem.paymentType ? ` · ${historyItem.paymentType}` : ''}`"
                                                    severity="info"
                                                    class="queue-status-tag"
                                                />
                                            </div>
                                            <Button
                                                type="button"
                                                icon="pi pi-copy"
                                                label="Re-prescribe All"
                                                size="small"
                                                severity="secondary"
                                                outlined
                                                @click="
                                                    copyPastPrescription(
                                                        historyItem.medicines,
                                                    )
                                                "
                                            />
                                        </div>

                                        <div
                                            v-if="
                                                historyItem.diagnosis ||
                                                historyItem.treatment
                                            "
                                            class="history-record__notes"
                                        >
                                            <span v-if="historyItem.diagnosis">
                                                <strong>Diagnosis:</strong>
                                                {{ historyItem.diagnosis }}
                                            </span>
                                            <span v-if="historyItem.treatment">
                                                <strong>Treatment:</strong>
                                                {{ historyItem.treatment }}
                                            </span>
                                        </div>

                                        <div
                                            v-if="
                                                historyItem.medicines.length > 0
                                            "
                                            class="medicine-table-wrap"
                                        >
                                            <table
                                                class="medicine-table history-table"
                                            >
                                                <thead>
                                                    <tr>
                                                        <th>Medicine</th>
                                                        <th style="width: 8rem">
                                                            Potency
                                                        </th>
                                                        <th style="width: 7rem">
                                                            Size
                                                        </th>
                                                        <th
                                                            style="
                                                                width: 4.5rem;
                                                            "
                                                        >
                                                            Qty
                                                        </th>
                                                        <th
                                                            style="
                                                                width: 5.5rem;
                                                            "
                                                            class="text-right"
                                                        ></th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <tr
                                                        v-for="(
                                                            med, mIdx
                                                        ) in historyItem.medicines"
                                                        :key="mIdx"
                                                    >
                                                        <td>
                                                            <strong>{{
                                                                med.name
                                                            }}</strong>
                                                        </td>
                                                        <td>
                                                            {{
                                                                med.category ||
                                                                '—'
                                                            }}
                                                        </td>
                                                        <td>
                                                            {{
                                                                med.size || '—'
                                                            }}
                                                        </td>
                                                        <td>
                                                            {{ med.quantity }}
                                                        </td>
                                                        <td class="text-right">
                                                            <Button
                                                                type="button"
                                                                icon="pi pi-plus"
                                                                label="Add"
                                                                size="small"
                                                                text
                                                                @click="
                                                                    copyPastMedicine(
                                                                        med,
                                                                    )
                                                                "
                                                            />
                                                        </td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>
                                        <p
                                            v-else
                                            class="history-empty-meds"
                                        >
                                            No medicines recorded for this
                                            visit.
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </article>

                        <!-- Card 3: Payment Details & Complete Dispatch -->
                        <article
                            v-show="activeTab === 'current'"
                            class="page-card billing-card"
                        >
                            <div class="billing-card__header">
                                <div class="billing-card__title-group">
                                    <span class="billing-card__icon">
                                        <i class="pi pi-indian-rupee"></i>
                                    </span>
                                    <div>
                                        <h3 class="billing-card__title">
                                            Payment Details
                                        </h3>
                                        <p class="billing-card__subtitle">
                                            Record consultation &amp; medicine
                                            charges before dispatch
                                        </p>
                                    </div>
                                </div>
                                <span class="billing-total-pill">
                                    {{ formattedAmountPreview }}
                                </span>
                            </div>

                            <div class="billing-grid">
                                <div class="billing-field billing-field--amount">
                                    <label for="payment-amount">
                                        Amount Due (₹)
                                        <span class="required">*</span>
                                    </label>
                                    <InputNumber
                                        input-id="payment-amount"
                                        v-model="form.amount"
                                        mode="decimal"
                                        prefix="₹ "
                                        :min="0"
                                        :min-fraction-digits="0"
                                        :max-fraction-digits="2"
                                        placeholder="₹ 0.00"
                                        fluid
                                        @input="handleAmountInput"
                                    />
                                    <InputError :message="form.errors.amount" />
                                </div>

                                <div class="billing-field">
                                    <span class="billing-field__label">
                                        Payment Method
                                        <span class="required">*</span>
                                    </span>
                                    <div
                                        class="payment-method-pills"
                                        role="radiogroup"
                                        aria-label="Payment method"
                                    >
                                        <button
                                            v-for="method in paymentTypeOptions"
                                            :key="method"
                                            type="button"
                                            role="radio"
                                            :aria-checked="
                                                form.payment_type === method
                                            "
                                            class="payment-method-pill"
                                            :class="{
                                                'is-active':
                                                    form.payment_type ===
                                                    method,
                                            }"
                                            @click="form.payment_type = method"
                                        >
                                            <i :class="paymentIcon(method)"></i>
                                            <span>{{ method }}</span>
                                        </button>
                                    </div>
                                    <InputError
                                        :message="form.errors.payment_type"
                                    />
                                </div>
                            </div>

                            <div class="billing-footer">
                                <div class="billing-summary">
                                    <span>
                                        <strong>
                                            {{ form.medicines.length }}
                                        </strong>
                                        {{
                                            form.medicines.length === 1
                                                ? 'medicine'
                                                : 'medicines'
                                        }}
                                        <template v-if="totalMedicineUnits > 0">
                                            ({{ totalMedicineUnits }} qty)
                                        </template>
                                    </span>
                                    <span
                                        v-if="
                                            selectedAppointment.daysPrescription
                                        "
                                    >
                                        ·
                                        {{
                                            formatDaysLabel(
                                                selectedAppointment.daysPrescription,
                                            )
                                        }}
                                        Rx
                                    </span>
                                    <span>
                                        ·
                                        <strong>
                                            {{ formattedAmountPreview }}
                                        </strong>
                                        ({{ form.payment_type }})
                                    </span>
                                </div>

                                <Button
                                    type="submit"
                                    icon="pi pi-check-circle"
                                    label="Complete Dispatch & Save Payment"
                                    severity="success"
                                    :loading="form.processing"
                                    class="submit-btn"
                                />
                            </div>
                        </article>
                    </form>
                </template>

                <article
                    v-else
                    class="page-card admin-empty-state admin-empty-state--soft admin-selection-placeholder"
                >
                    <i class="pi pi-inbox"></i>
                    <h3>No patient selected</h3>
                    <p>
                        Choose a completed appointment from the dispatch queue
                        on the left to dispense medicines and record payment
                        details.
                    </p>
                </article>
            </div>
        </section>
    </div>
</template>

<style scoped>
/* Split layout matching Patients.vue */
.medicine-split-view {
    display: grid;
    grid-template-columns: minmax(20rem, 0.85fr) minmax(0, 1.45fr);
    gap: 1rem;
    align-items: start;
}

@media (max-width: 1080px) {
    .medicine-split-view {
        grid-template-columns: 1fr;
    }
}

/* Override global .p-button { width: 100% } from app.scss for inline controls */
.medicine-tracking-workspace :deep(.p-button:not(.p-autocomplete-dropdown)) {
    width: auto;
    flex-shrink: 0;
    white-space: nowrap;
    border-radius: 6px;
}

.medicine-tracking-workspace :deep(.p-button.p-button-icon-only:not(.p-autocomplete-dropdown)) {
    width: 2.25rem;
    height: 2.25rem;
}

.billing-card :deep(.p-inputnumber-input),
.billing-card :deep(.p-select) {
    border-radius: 6px;
}

/* Left Queue Pane */
.queue-pane {
    padding: 0;
    overflow: hidden;
}

.queue-toolbar {
    padding: 1.15rem 1.25rem;
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    border-bottom: 1px solid var(--surface-border);
    background: var(--surface-card);
}

.queue-toolbar__top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem;
}

.queue-toolbar__copy {
    display: grid;
    gap: 0.2rem;
    min-width: 0;
}

.panel-subtitle {
    margin: 0;
    color: var(--text-secondary-color);
    font-size: 0.82rem;
    line-height: 1.35;
}

.queue-search-row {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.queue-search-wrapper {
    position: relative;
    display: flex;
    align-items: center;
    flex: 1 1 auto;
    min-width: 0;
}

.queue-search-icon {
    position: absolute;
    left: 0.85rem;
    top: 50%;
    transform: translateY(-50%);
    color: var(--text-secondary-color);
    font-size: 0.85rem;
    z-index: 1;
    pointer-events: none;
}

:deep(.queue-search-input) {
    padding-left: 2.35rem !important;
    width: 100%;
    border-radius: 6px;
}

.queue-filter-pills {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
}

.queue-filter-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0.35rem 0.75rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: color-mix(in srgb, var(--surface-ground) 65%, var(--surface-card));
    color: var(--text-secondary-color);
    font-family: inherit;
    font-size: 0.78rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s ease;
}

.queue-filter-pill:hover {
    border-color: var(--primary-color);
    color: var(--text-color);
}

.queue-filter-pill.is-active {
    background: var(--primary-color);
    border-color: var(--primary-color);
    color: var(--primary-contrast-color);
}

.queue-directory-list {
    max-height: calc(100vh - 18rem);
    background: var(--surface-card);
}

.queue-directory-item {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.95rem 1.2rem;
    border: 0;
    border-bottom: 1px solid var(--surface-border);
    border-left: 3px solid transparent;
    background: transparent;
    text-align: left;
    font-family: inherit;
    cursor: pointer;
    transition: background-color 0.15s ease, border-color 0.15s ease;
}

.queue-directory-item:last-child {
    border-bottom: 0;
}

.queue-directory-item:hover {
    background: var(--surface-hover);
}

.queue-directory-item.is-selected {
    background: color-mix(in srgb, var(--primary-color) 7%, var(--surface-card));
    border-left-color: var(--primary-color);
}

.queue-directory-item__left {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    min-width: 0;
    flex: 1 1 auto;
}

.queue-token-chip {
    flex-shrink: 0;
}

.queue-directory-item__identity {
    display: flex;
    flex-direction: column;
    gap: 0.18rem;
    min-width: 0;
}

.queue-directory-item__name {
    font-size: 0.95rem;
    font-weight: 700;
    color: var(--text-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.queue-directory-item__meta {
    font-size: 0.78rem;
    color: var(--text-secondary-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.queue-directory-item__right {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 0.28rem;
    flex-shrink: 0;
}

.queue-status-tag {
    font-size: 0.72rem;
    font-weight: 700;
}

.queue-rx-meta {
    display: inline-flex;
    align-items: center;
    gap: 0.28rem;
    font-size: 0.74rem;
    font-weight: 600;
    color: var(--primary-color);
}

.queue-rx-meta i {
    font-size: 0.7rem;
}

/* Right Detail Stack */
.dispatch-detail-stack,
.dispatch-form-stack {
    display: grid;
    gap: 1rem;
    min-width: 0;
}

/* Card 1: Selected Patient & Clinical Summary */
.patient-summary-card {
    display: grid;
    gap: 1rem;
}

.patient-summary-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
}

.patient-summary-identity {
    display: flex;
    align-items: center;
    gap: 0.9rem;
    min-width: 0;
}

.patient-avatar {
    width: 3rem !important;
    height: 3rem !important;
    background: var(--primary-color) !important;
    color: var(--primary-contrast-color) !important;
    font-weight: 700;
    font-size: 1rem;
    flex-shrink: 0;
}

.patient-summary-copy {
    display: grid;
    gap: 0.25rem;
    min-width: 0;
}

.patient-summary-eyebrow-row {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.4rem;
}

.patient-summary-name {
    margin: 0;
    font-size: 1.3rem;
    font-weight: 700;
    color: var(--text-color);
    line-height: 1.2;
}

.patient-summary-meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.35rem 0.75rem;
    font-size: 0.83rem;
    color: var(--text-secondary-color);
}

.patient-summary-meta span {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
}

.patient-summary-meta i {
    font-size: 0.78rem;
    color: var(--primary-color);
}

.patient-summary-rx {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 0.12rem;
    padding: 0.65rem 0.95rem;
    border-radius: 8px;
    border: 1px solid color-mix(in srgb, var(--primary-color) 25%, var(--surface-border));
    background: color-mix(in srgb, var(--primary-color) 7%, var(--surface-card));
    flex-shrink: 0;
}

.patient-summary-rx__label {
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--text-secondary-color);
}

.patient-summary-rx__value {
    font-size: 1.15rem;
    font-weight: 800;
    color: var(--primary-color);
    line-height: 1.2;
}

.patient-summary-rx__sub {
    font-size: 0.76rem;
    font-weight: 600;
    color: var(--text-secondary-color);
}

.clinical-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.75rem;
}

@media (max-width: 640px) {
    .clinical-grid {
        grid-template-columns: 1fr;
    }

    .patient-summary-rx {
        width: 100%;
        align-items: flex-start;
    }
}

.clinical-item {
    display: flex;
    align-items: flex-start;
    gap: 0.7rem;
    padding: 0.8rem 0.95rem;
    border-radius: 8px;
    border: 1px solid var(--surface-border);
    background: color-mix(in srgb, var(--surface-ground) 55%, var(--surface-card));
}

.clinical-item__icon {
    width: 1.9rem;
    height: 1.9rem;
    border-radius: 6px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--primary-color);
    display: grid;
    place-items: center;
    font-size: 0.85rem;
    flex-shrink: 0;
}

.clinical-item__body {
    display: grid;
    gap: 0.18rem;
    min-width: 0;
}

.clinical-item__label {
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--text-secondary-color);
}

.clinical-item__text {
    margin: 0;
    font-size: 0.88rem;
    line-height: 1.45;
    color: var(--text-color);
    white-space: pre-line;
    word-break: break-word;
}

.clinical-item__text.is-empty {
    color: var(--text-secondary-color);
    font-style: italic;
}

.instructions-callout {
    padding: 0.8rem 1rem;
    border-radius: 8px;
    border: 1px solid var(--surface-border);
    border-left: 3px solid var(--primary-color);
    background: color-mix(in srgb, var(--primary-color) 5%, var(--surface-card));
}

.instructions-callout__label {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.73rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--primary-color);
}

.instructions-callout__text {
    margin: 0.3rem 0 0;
    font-size: 0.88rem;
    line-height: 1.45;
    color: var(--text-color);
    white-space: pre-line;
}

/* Card 2: Medicines & History Workspace */
.workspace-card {
    padding: 0;
    overflow: hidden;
}

.workspace-card__header {
    padding: 0.9rem 1.25rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
    border-bottom: 1px solid var(--surface-border);
    background: var(--surface-card);
}

.workspace-tabs {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.25rem;
    border-radius: 8px;
    border: 1px solid var(--surface-border);
    background: color-mix(in srgb, var(--surface-ground) 70%, var(--surface-card));
}

.workspace-tab {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.45rem 0.85rem;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: var(--text-secondary-color);
    font-family: inherit;
    font-size: 0.84rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s ease;
}

.workspace-tab:hover {
    color: var(--text-color);
}

.workspace-tab.is-active {
    background: var(--surface-card);
    color: var(--primary-color);
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.08);
}

.workspace-tab__count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.35rem;
    height: 1.35rem;
    padding: 0 0.35rem;
    border-radius: 999px;
    background: color-mix(in srgb, var(--surface-ground) 85%, var(--surface-card));
    font-size: 0.72rem;
    font-weight: 700;
    color: var(--text-secondary-color);
}

.workspace-tab.is-active .workspace-tab__count {
    background: color-mix(in srgb, var(--primary-color) 14%, var(--surface-card));
    color: var(--primary-color);
}

.quick-add-strip {
    padding: 1rem 1.25rem;
    border-bottom: 1px solid var(--surface-border);
    background: color-mix(in srgb, var(--surface-ground) 45%, var(--surface-card));
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
}

.suggestion-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    width: 100%;
    gap: 0.75rem;
}

.suggestion-row__label {
    font-weight: 700;
    font-size: 0.85rem;
}

.empty-medicines-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    padding: 2.25rem 1.25rem;
    text-align: center;
    color: var(--text-secondary-color);
}

.empty-medicines-state i {
    font-size: 1.75rem;
    opacity: 0.6;
}

.empty-medicines-state p {
    margin: 0;
    font-size: 0.88rem;
    max-width: 28rem;
}

.medicine-table-wrap {
    overflow-x: auto;
    background: var(--surface-card);
}

.medicine-table {
    width: 100%;
    border-collapse: collapse;
}

.medicine-table th,
.medicine-table td {
    padding: 0.8rem 1.15rem;
    text-align: left;
    border-bottom: 1px solid var(--surface-border);
    vertical-align: middle;
}

.medicine-table th {
    background: color-mix(in srgb, var(--surface-ground) 65%, var(--surface-card));
    color: var(--text-secondary-color);
    font-size: 0.73rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    white-space: nowrap;
}

.medicine-table tbody tr:last-child td {
    border-bottom: 0;
}

.medicine-table tbody tr:hover {
    background: var(--surface-hover);
}

.med-name-row {
    display: flex;
    align-items: center;
    gap: 0.6rem;
}

.med-index {
    width: 1.5rem;
    height: 1.5rem;
    border-radius: 999px;
    background: var(--surface-ground);
    color: var(--text-secondary-color);
    font-size: 0.74rem;
    font-weight: 700;
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.med-name-text {
    font-size: 0.9rem;
    color: var(--text-color);
}

.med-tags {
    display: flex;
    align-items: center;
    gap: 0.35rem;
    flex-wrap: wrap;
}

.med-tag {
    font-size: 0.72rem;
    font-weight: 700;
}

.muted-dash {
    color: var(--text-secondary-color);
}

/* Joined horizontal quantity stepper immune to global width:100% rules */
.qty-stepper {
    width: 7.25rem;
}

.qty-stepper :deep(.p-inputnumber) {
    width: 100%;
    display: flex;
}

.qty-stepper :deep(.p-inputnumber-input) {
    width: 1%;
    min-width: 0;
    flex: 1 1 auto;
    text-align: center;
    font-weight: 700;
    border-radius: 0 !important;
    padding: 0.42rem 0.2rem;
}

.qty-stepper :deep(.p-inputnumber-decrement-button) {
    flex: 0 0 2rem;
    width: 2rem;
    border-radius: 6px 0 0 6px !important;
}

.qty-stepper :deep(.p-inputnumber-increment-button) {
    flex: 0 0 2rem;
    width: 2rem;
    border-radius: 0 6px 6px 0 !important;
}

/* History Tab */
.history-pane {
    padding: 1.15rem 1.25rem;
}

.history-timeline {
    display: grid;
    gap: 1rem;
}

.history-record {
    border: 1px solid var(--surface-border);
    border-radius: 8px;
    overflow: hidden;
    background: var(--surface-card);
}

.history-record__header {
    padding: 0.75rem 1rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
    background: color-mix(in srgb, var(--surface-ground) 65%, var(--surface-card));
    border-bottom: 1px solid var(--surface-border);
}

.history-record__meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.5rem;
}

.history-record__date {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.88rem;
    font-weight: 700;
    color: var(--text-color);
}

.history-record__date i {
    color: var(--primary-color);
    font-size: 0.85rem;
}

.history-record__notes {
    padding: 0.65rem 1rem;
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem 1.25rem;
    font-size: 0.83rem;
    color: var(--text-secondary-color);
    border-bottom: 1px solid var(--surface-border);
    background: color-mix(in srgb, var(--surface-ground) 35%, var(--surface-card));
}

.history-record__notes strong {
    color: var(--text-color);
}

.history-table th,
.history-table td {
    padding: 0.6rem 1rem;
    font-size: 0.86rem;
}

.history-empty-meds {
    margin: 0;
    padding: 0.9rem 1rem;
    font-size: 0.85rem;
    color: var(--text-secondary-color);
}

/* Card 3: Payment Details */
.billing-card {
    display: grid;
    gap: 1.1rem;
}

.billing-card__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.billing-card__title-group {
    display: flex;
    align-items: center;
    gap: 0.75rem;
}

.billing-card__icon {
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 8px;
    background: color-mix(in srgb, var(--primary-color) 12%, var(--surface-card));
    color: var(--primary-color);
    display: grid;
    place-items: center;
    font-size: 0.95rem;
    flex-shrink: 0;
}

.billing-card__title {
    margin: 0;
    font-size: 1.05rem;
    font-weight: 700;
    color: var(--text-color);
}

.billing-card__subtitle {
    margin: 0.15rem 0 0;
    font-size: 0.82rem;
    color: var(--text-secondary-color);
}

.billing-total-pill {
    padding: 0.35rem 0.8rem;
    border-radius: 999px;
    border: 1px solid color-mix(in srgb, var(--primary-color) 28%, var(--surface-border));
    background: color-mix(in srgb, var(--primary-color) 8%, var(--surface-card));
    color: var(--primary-color);
    font-size: 1rem;
    font-weight: 800;
}

.billing-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 0.9rem;
    align-items: start;
}

.billing-field--amount {
    max-width: 18rem;
}

@media (max-width: 640px) {
    .billing-field--amount {
        max-width: none;
    }
}

.billing-field {
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
}

.billing-field label,
.billing-field__label {
    font-size: 0.84rem;
    font-weight: 600;
    color: var(--text-color);
}

.required {
    color: #ef4444;
}

.payment-method-pills {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 0.45rem;
    width: 100%;
}

@media (max-width: 900px) {
    .payment-method-pills {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

@media (max-width: 520px) {
    .payment-method-pills {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

.payment-method-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    width: 100%;
    min-width: 0;
    min-height: 2.55rem;
    padding: 0.45rem 0.5rem;
    border-radius: 6px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-secondary-color);
    font-family: inherit;
    font-size: 0.8rem;
    font-weight: 600;
    cursor: pointer;
    white-space: nowrap;
    transition: border-color 0.15s ease, background-color 0.15s ease, color 0.15s ease, box-shadow 0.15s ease;
}

.payment-method-pill i {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1rem;
    height: 1rem;
    font-size: 0.85rem;
    line-height: 1;
    flex-shrink: 0;
}

.payment-method-pill:hover {
    border-color: var(--primary-color);
    color: var(--text-color);
}

.payment-method-pill.is-active {
    background: color-mix(in srgb, var(--primary-color) 11%, var(--surface-card));
    border-color: var(--primary-color);
    color: var(--primary-color);
    font-weight: 700;
    box-shadow: inset 0 0 0 1px var(--primary-color);
}

.billing-footer {
    padding-top: 1rem;
    border-top: 1px solid var(--surface-border);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.85rem;
    flex-wrap: wrap;
}

.billing-summary {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.35rem;
    font-size: 0.86rem;
    color: var(--text-secondary-color);
}

.billing-summary strong {
    color: var(--text-color);
}

.submit-btn {
    font-weight: 700;
}

@media (max-width: 640px) {
    .medicine-tracking-workspace :deep(.submit-btn) {
        width: 100%;
    }
}

.text-center {
    text-align: center;
}

.text-right {
    text-align: right;
}
</style>
