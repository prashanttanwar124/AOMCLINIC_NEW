<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { echo, echoIsConfigured, useEchoPublic } from '@laravel/echo-vue';
import Avatar from 'primevue/avatar';
import Button from 'primevue/button';
import InputText from 'primevue/inputtext';
import Tag from 'primevue/tag';
import Textarea from 'primevue/textarea';
import { useToast } from 'primevue/usetoast';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AdminScroller from '@/components/AdminScroller.vue';
import InputError from '@/components/InputError.vue';
import { getInitials } from '@/composables/useInitials';
import { useSplitViewScroll } from '@/composables/useSplitViewScroll';
import { dashboard } from '@/routes';
import { vitalsTracking } from '@/routes/admin';
import { update as updateVitalsAction } from '@/routes/admin/vitals-tracking';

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
    status: string;
    hasVitals: boolean;
};

type SelectedAppointmentDetails = AppointmentListItem & {
    vitals: {
        temperature: string;
        weight: string;
        blood_pressure: string;
        pulse_rate: string;
        spo2: string;
        medical_history?: string[];
        medical_history_other?: string;
        notes: string;
    };
};

const DEFAULT_MEDICAL_HISTORY_OPTIONS = [
    'Hypertension',
    'Diabetes mellitus',
    'Rheumatism/Arthritis',
    'IBS',
    'Gastric/Acidity',
    'Cholesterol',
    'Kidney disease',
    'Liver disease',
    'Prostate',
    'Gout',
    'Paralysis',
    'Thyroid',
    'Piles/Fissure/Fistula',
    'Skin allergy',
    'Lungs disease',
    'PCOD/Hormonal disorder',
    'Others',
] as const;

const props = defineProps<{
    appointments: AppointmentListItem[];
    selectedId: number | null;
    selectedAppointment: SelectedAppointmentDetails | null;
    medicalHistoryOptions?: string[];
}>();

const medicalHistoryList = computed(
    () => props.medicalHistoryOptions ?? [...DEFAULT_MEDICAL_HISTORY_OPTIONS],
);

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Vitals Tracking', href: vitalsTracking() },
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
const searchFilter = ref('');
const sessionFilter = ref<'All' | Session>('All');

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

const pendingVitalsCount = computed(
    () => props.appointments.filter((apt) => !apt.hasVitals).length,
);

const filteredAppointments = computed(() => {
    const q = searchFilter.value.trim().toLowerCase();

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
        const appointmentNumber = (apt.appointmentNumber || '').toLowerCase();
        const session = (apt.session || '').toLowerCase();

        return (
            name.includes(q) ||
            token.includes(q) ||
            `#${token}`.includes(q) ||
            `token ${token}`.includes(q) ||
            appointmentNumber.includes(q) ||
            session.includes(q)
        );
    });
});

const form = useForm({
    temperature: '',
    weight: '',
    blood_pressure: '',
    pulse_rate: '',
    spo2: '',
    medical_history: [] as string[],
    medical_history_other: '',
    notes: '',
});

const hasOtherMedicalHistory = computed(() =>
    form.medical_history.includes('Others'),
);

function isMedicalHistorySelected(condition: string): boolean {
    return form.medical_history.includes(condition);
}

function toggleMedicalHistory(condition: string): void {
    if (form.medical_history.includes(condition)) {
        form.medical_history = form.medical_history.filter(
            (item) => item !== condition,
        );

        if (condition === 'Others') {
            form.medical_history_other = '';
        }
    } else {
        form.medical_history = [...form.medical_history, condition];
    }
}

function clearMedicalHistory(): void {
    form.medical_history = [];
    form.medical_history_other = '';
}

const selectedHasVitals = computed(() => {
    if (!props.selectedAppointment) {
        return false;
    }

    const fromQueue = props.appointments.find(
        (apt) => apt.id === props.selectedAppointment?.id,
    );

    if (fromQueue !== undefined) {
        return fromQueue.hasVitals;
    }

    const v = props.selectedAppointment.vitals;

    return Boolean(
        v.temperature ||
            v.weight ||
            v.blood_pressure ||
            v.pulse_rate ||
            v.spo2 ||
            (v.medical_history && v.medical_history.length > 0) ||
            v.notes,
    );
});

const filledVitalsCount = computed(() => {
    const readings = [
        form.temperature,
        form.weight,
        form.blood_pressure,
        form.pulse_rate,
        form.spo2,
    ];

    return readings.filter((val) => String(val ?? '').trim() !== '').length;
});

const vitalsSummaryChips = computed(() => {
    const items: string[] = [];

    if (form.temperature.trim()) {
        items.push(`Temp ${form.temperature.trim()}°F`);
    }

    if (form.weight.trim()) {
        items.push(`Wt ${form.weight.trim()} kg`);
    }

    if (form.blood_pressure.trim()) {
        items.push(`BP ${form.blood_pressure.trim()}`);
    }

    if (form.pulse_rate.trim()) {
        items.push(`Pulse ${form.pulse_rate.trim()} bpm`);
    }

    if (form.spo2.trim()) {
        items.push(`SpO2 ${form.spo2.trim()}%`);
    }

    if (form.medical_history.length > 0) {
        items.push(`History: ${form.medical_history.length}`);
    }

    return items;
});

watch(
    () => props.selectedAppointment,
    (appointment, oldAppointment) => {
        if (appointment && appointment.vitals) {
            const nextValues = {
                temperature: appointment.vitals.temperature || '',
                weight: appointment.vitals.weight || '',
                blood_pressure: appointment.vitals.blood_pressure || '',
                pulse_rate: appointment.vitals.pulse_rate || '',
                spo2: appointment.vitals.spo2 || '',
                medical_history: Array.isArray(appointment.vitals.medical_history)
                    ? [...appointment.vitals.medical_history]
                    : [],
                medical_history_other:
                    appointment.vitals.medical_history_other || '',
                notes: appointment.vitals.notes || '',
            };

            if (appointment.id === oldAppointment?.id && form.isDirty) {
                form.defaults(nextValues);

                return;
            }

            form.defaults(nextValues);
            form.reset();
        } else {
            form.defaults({
                temperature: '',
                weight: '',
                blood_pressure: '',
                pulse_rate: '',
                spo2: '',
                medical_history: [],
                medical_history_other: '',
                notes: '',
            });
            form.reset();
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
        only: ['appointments', 'selectedId', 'selectedAppointment'],
    });
});

function formatToken(sequence: number): string {
    return sequence.toString().padStart(2, '0');
}

function statusSeverity(
    status: string,
): 'success' | 'warn' | 'danger' | 'secondary' {
    if (status === 'complete') {
        return 'success';
    }

    if (status === 'cancelled') {
        return 'danger';
    }

    if (status === 'pending') {
        return 'warn';
    }

    return 'secondary';
}

function selectAppointment(id: number): void {
    scrollToDetailsOnMobile();
    router.get(vitalsTracking({ query: { selected: id } }).url, undefined, {
        preserveState: true,
        preserveScroll: true,
    });
}

function submitForm(): void {
    if (!props.selectedAppointment) {
        return;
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

    form.patch(updateVitalsAction(props.selectedAppointment.id).url, {
        headers,
        preserveScroll: true,
        onSuccess: () => {
            toast.add({
                severity: 'success',
                summary: 'Saved',
                detail: 'Patient vitals updated successfully.',
                life: 3000,
            });
        },
    });
}
</script>

<template>
    <div class="page-grid vitals-tracking-workspace">
        <Head title="Vitals & Basic Info Tracking" />

        <section class="vitals-split-view">
            <!-- Left Pane: Queue Vitals Entry (sticky on desktop, smooth mobile scroll) -->
            <article
                ref="listPaneRef"
                class="page-card queue-pane split-sticky-pane"
            >
                <div class="queue-toolbar">
                    <div class="queue-toolbar__top">
                        <div class="queue-toolbar__copy">
                            <h3 class="panel-title">Queue Vitals Entry</h3>
                            <p class="panel-subtitle">
                                Select an appointment to record basic patient
                                vitals
                            </p>
                        </div>
                        <Tag
                            :value="
                                pendingVitalsCount > 0
                                    ? `${pendingVitalsCount} pending`
                                    : 'All recorded'
                            "
                            :severity="
                                pendingVitalsCount > 0 ? 'warn' : 'success'
                            "
                        />
                    </div>

                    <div class="queue-search-row">
                        <span class="queue-search-wrapper">
                            <i class="pi pi-search queue-search-icon"></i>
                            <InputText
                                v-model="searchFilter"
                                placeholder="Search patient name or token..."
                                class="queue-search-input"
                            />
                        </span>
                        <Button
                            v-if="searchFilter"
                            type="button"
                            icon="pi pi-times"
                            severity="secondary"
                            outlined
                            size="small"
                            aria-label="Clear search"
                            @click="searchFilter = ''"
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
                    v-if="filteredAppointments.length > 0"
                    class="queue-directory-list"
                    content-class="split-scroll-content"
                    thumb-size="sm"
                >
                    <button
                        v-for="apt in filteredAppointments"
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
                                    {{ apt.session }}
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
                                :value="
                                    apt.hasVitals ? 'Recorded' : 'Needs Vitals'
                                "
                                :severity="apt.hasVitals ? 'success' : 'warn'"
                                class="queue-status-tag"
                            />
                            <span class="queue-status-meta">
                                <span
                                    class="status-dot"
                                    :class="`status-dot--${apt.status}`"
                                ></span>
                                <span class="capitalize">{{ apt.status }}</span>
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
                                ? 'No pending visits'
                                : 'No matching appointments'
                        }}
                    </h3>
                    <p>
                        {{
                            props.appointments.length === 0
                                ? 'There are currently no pending appointments in today’s queue.'
                                : 'Try a different patient name, token number, or session filter.'
                        }}
                    </p>
                </div>
            </article>

            <!-- Right Pane: Stacked Cards (matching MedicineTracking & Patients) -->
            <div
                ref="detailPaneRef"
                class="vitals-detail-stack split-detail-anchor"
            >
                <template v-if="selectedAppointment">
                    <button
                        type="button"
                        class="split-mobile-back-btn"
                        @click="scrollToListOnMobile"
                    >
                        <i class="pi pi-arrow-left"></i>
                        <span>Back to Vitals Queue</span>
                    </button>
                    <!-- Card 1: Selected Patient Summary -->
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
                                            :value="selectedAppointment.status"
                                            :severity="
                                                statusSeverity(
                                                    selectedAppointment.status,
                                                )
                                            "
                                            class="capitalize"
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

                            <div
                                class="patient-summary-status"
                                :class="{ 'is-recorded': selectedHasVitals }"
                            >
                                <span class="patient-summary-status__label">
                                    Vitals Status
                                </span>
                                <strong class="patient-summary-status__value">
                                    {{
                                        selectedHasVitals
                                            ? 'Recorded'
                                            : 'Needs Vitals'
                                    }}
                                </strong>
                                <span class="patient-summary-status__sub">
                                    {{ filledVitalsCount }} of 5 readings filled
                                </span>
                            </div>
                        </div>
                    </article>

                    <!-- Cards 2 & 3 wrapped in a single form for native submit -->
                    <form
                        class="vitals-form-stack"
                        @submit.prevent="submitForm"
                    >
                        <!-- Card 2: Vitals Measurements -->
                        <article class="page-card vitals-card">
                            <div class="vitals-card__header">
                                <div class="vitals-card__title-group">
                                    <span
                                        class="vitals-card__icon vital-icon--heart"
                                    >
                                        <i class="pi pi-heart-fill"></i>
                                    </span>
                                    <div>
                                        <h3 class="vitals-card__title">
                                            Record Patient Vitals
                                        </h3>
                                        <p class="vitals-card__subtitle">
                                            Enter basic measurements prior to
                                            consultation
                                        </p>
                                    </div>
                                </div>
                                <span class="vitals-progress-pill">
                                    {{ filledVitalsCount }} / 5 filled
                                </span>
                            </div>

                            <div class="vitals-input-grid">
                                <!-- Temperature -->
                                <div class="vitals-field">
                                    <label for="vital-temp">
                                        <span
                                            class="vital-icon vital-icon--temp"
                                        >
                                            <i class="pi pi-sun"></i>
                                        </span>
                                        <span>Temperature</span>
                                    </label>
                                    <div class="vital-input-shell">
                                        <InputText
                                            id="vital-temp"
                                            v-model="form.temperature"
                                            placeholder="e.g. 98.6"
                                            class="vital-input-shell__input"
                                        />
                                        <span class="vital-input-shell__unit">
                                            °F
                                        </span>
                                    </div>
                                    <span class="help-text">
                                        Normal: 97.8°F – 99°F
                                    </span>
                                    <InputError
                                        :message="form.errors.temperature"
                                    />
                                </div>

                                <!-- Weight -->
                                <div class="vitals-field">
                                    <label for="vital-weight">
                                        <span
                                            class="vital-icon vital-icon--weight"
                                        >
                                            <i class="pi pi-gauge"></i>
                                        </span>
                                        <span>Weight</span>
                                    </label>
                                    <div class="vital-input-shell">
                                        <InputText
                                            id="vital-weight"
                                            v-model="form.weight"
                                            placeholder="e.g. 70"
                                            class="vital-input-shell__input"
                                        />
                                        <span class="vital-input-shell__unit">
                                            kg
                                        </span>
                                    </div>
                                    <span class="help-text">
                                        Measure without heavy clothing
                                    </span>
                                    <InputError :message="form.errors.weight" />
                                </div>

                                <!-- Blood Pressure -->
                                <div class="vitals-field">
                                    <label for="vital-bp">
                                        <span class="vital-icon vital-icon--bp">
                                            <i class="pi pi-wave-pulse"></i>
                                        </span>
                                        <span>Blood Pressure</span>
                                    </label>
                                    <div class="vital-input-shell">
                                        <InputText
                                            id="vital-bp"
                                            v-model="form.blood_pressure"
                                            placeholder="e.g. 120/80"
                                            class="vital-input-shell__input"
                                        />
                                        <span class="vital-input-shell__unit">
                                            mmHg
                                        </span>
                                    </div>
                                    <span class="help-text">
                                        Normal: &lt; 120/80 mmHg
                                    </span>
                                    <InputError
                                        :message="form.errors.blood_pressure"
                                    />
                                </div>

                                <!-- Pulse Rate -->
                                <div class="vitals-field">
                                    <label for="vital-pulse">
                                        <span
                                            class="vital-icon vital-icon--pulse"
                                        >
                                            <i class="pi pi-heart-fill"></i>
                                        </span>
                                        <span>Heart / Pulse Rate</span>
                                    </label>
                                    <div class="vital-input-shell">
                                        <InputText
                                            id="vital-pulse"
                                            v-model="form.pulse_rate"
                                            placeholder="e.g. 72"
                                            class="vital-input-shell__input"
                                        />
                                        <span class="vital-input-shell__unit">
                                            bpm
                                        </span>
                                    </div>
                                    <span class="help-text">
                                        Normal: 60 – 100 bpm
                                    </span>
                                    <InputError
                                        :message="form.errors.pulse_rate"
                                    />
                                </div>

                                <!-- SpO2 -->
                                <div class="vitals-field">
                                    <label for="vital-spo2">
                                        <span
                                            class="vital-icon vital-icon--spo2"
                                        >
                                            <i class="pi pi-percentage"></i>
                                        </span>
                                        <span>Oxygen Level (SpO2)</span>
                                    </label>
                                    <div class="vital-input-shell">
                                        <InputText
                                            id="vital-spo2"
                                            v-model="form.spo2"
                                            placeholder="e.g. 98"
                                            class="vital-input-shell__input"
                                        />
                                        <span class="vital-input-shell__unit">
                                            %
                                        </span>
                                    </div>
                                    <span class="help-text">
                                        Normal: 95% – 100%
                                    </span>
                                    <InputError :message="form.errors.spo2" />
                                </div>
                            </div>
                        </article>

                        <!-- Card 3: Quick Medical History Checklist -->
                        <article class="page-card medical-history-card">
                            <div class="vitals-card__header">
                                <div class="vitals-card__title-group">
                                    <span
                                        class="vitals-card__icon vital-icon--history"
                                    >
                                        <i class="pi pi-list-check"></i>
                                    </span>
                                    <div>
                                        <h3 class="vitals-card__title">
                                            Medical History
                                        </h3>
                                        <p class="vitals-card__subtitle">
                                            Quickly select any known conditions
                                            before consultation
                                        </p>
                                    </div>
                                </div>

                                <div class="medical-history-header-actions">
                                    <span
                                        class="vitals-progress-pill"
                                        :class="{
                                            'is-highlighted':
                                                form.medical_history.length > 0,
                                        }"
                                    >
                                        {{
                                            form.medical_history.length === 0
                                                ? 'None selected'
                                                : `${form.medical_history.length} selected`
                                        }}
                                    </span>
                                    <button
                                        v-if="form.medical_history.length > 0"
                                        type="button"
                                        class="medical-history-clear-btn"
                                        @click="clearMedicalHistory"
                                    >
                                        Clear
                                    </button>
                                </div>
                            </div>

                            <div class="medical-history-grid">
                                <button
                                    v-for="condition in medicalHistoryList"
                                    :key="condition"
                                    type="button"
                                    class="medical-history-chip"
                                    :class="{
                                        'is-selected':
                                            isMedicalHistorySelected(condition),
                                    }"
                                    :aria-pressed="
                                        isMedicalHistorySelected(condition)
                                    "
                                    @click="toggleMedicalHistory(condition)"
                                >
                                    <span class="medical-history-chip__box">
                                        <i
                                            v-if="
                                                isMedicalHistorySelected(
                                                    condition,
                                                )
                                            "
                                            class="pi pi-check"
                                        ></i>
                                    </span>
                                    <span class="medical-history-chip__label">
                                        {{ condition }}
                                    </span>
                                </button>
                            </div>

                            <div
                                v-if="hasOtherMedicalHistory"
                                class="medical-history-other-field"
                            >
                                <label
                                    for="vital-medical-history-other"
                                    class="medical-history-other-label"
                                >
                                    Specify Other Medical History
                                </label>
                                <InputText
                                    id="vital-medical-history-other"
                                    v-model="form.medical_history_other"
                                    placeholder="e.g. Migraine, Surgery history, Cardiac stent..."
                                    fluid
                                />
                                <InputError
                                    :message="form.errors.medical_history_other"
                                />
                            </div>

                            <InputError :message="form.errors.medical_history" />
                        </article>

                        <!-- Card 4: Vitals Notes & Save Action -->
                        <article class="page-card notes-card">
                            <div class="vitals-card__header">
                                <div class="vitals-card__title-group">
                                    <span
                                        class="vitals-card__icon vital-icon--notes"
                                    >
                                        <i class="pi pi-comment"></i>
                                    </span>
                                    <div>
                                        <h3 class="vitals-card__title">
                                            Vitals &amp; Basic Info Notes
                                        </h3>
                                        <p class="vitals-card__subtitle">
                                            Visible to the doctor at the booking
                                            desk details view
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div class="notes-field">
                                <Textarea
                                    id="vital-notes"
                                    v-model="form.notes"
                                    rows="4"
                                    auto-resize
                                    fluid
                                    placeholder="Add comments regarding patient's general appearance, physical distress, active complaints, or special requirements..."
                                />
                                <InputError :message="form.errors.notes" />
                            </div>

                            <div class="vitals-footer">
                                <div class="vitals-summary">
                                    <template
                                        v-if="vitalsSummaryChips.length > 0"
                                    >
                                        <span
                                            v-for="(
                                                chip, idx
                                            ) in vitalsSummaryChips"
                                            :key="chip"
                                            class="vitals-summary__item"
                                        >
                                            <span v-if="idx > 0" class="sep">
                                                ·
                                            </span>
                                            <strong>{{ chip }}</strong>
                                        </span>
                                    </template>
                                    <span v-else>
                                        No vital readings entered yet
                                    </span>
                                </div>

                                <Button
                                    type="submit"
                                    icon="pi pi-save"
                                    label="Save Patient Vitals"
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
                    <i class="pi pi-heart"></i>
                    <h3>No patient selected</h3>
                    <p>
                        Choose an appointment from the queue on the left to
                        start recording or updating vitals.
                    </p>
                </article>
            </div>
        </section>
    </div>
</template>

<style scoped>
/* Split layout matching MedicineTracking.vue & Patients.vue */
.vitals-split-view {
    display: grid;
    grid-template-columns: minmax(20rem, 0.85fr) minmax(0, 1.45fr);
    gap: 1rem;
    align-items: start;
}

@media (max-width: 1080px) {
    .vitals-split-view {
        grid-template-columns: 1fr;
    }
}

/* Override global .p-button { width: 100% } from app.scss for inline controls */
.vitals-tracking-workspace :deep(.p-button) {
    width: auto;
    flex-shrink: 0;
    white-space: nowrap;
    border-radius: 6px;
}

.vitals-tracking-workspace :deep(.p-button.p-button-icon-only) {
    width: 2.25rem;
    height: 2.25rem;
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

.queue-status-meta {
    display: inline-flex;
    align-items: center;
    gap: 0.32rem;
    font-size: 0.74rem;
    font-weight: 600;
    color: var(--text-secondary-color);
}

.status-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    flex-shrink: 0;
}

.status-dot--pending {
    background-color: var(--p-amber-500);
}

.status-dot--complete {
    background-color: var(--p-green-500);
}

.status-dot--cancelled {
    background-color: var(--p-red-500);
}

.capitalize {
    text-transform: capitalize;
}

/* Right Detail Stack */
.vitals-detail-stack,
.vitals-form-stack {
    display: grid;
    gap: 1rem;
    min-width: 0;
}

/* Card 1: Selected Patient Summary */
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

.patient-summary-status {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 0.12rem;
    padding: 0.65rem 0.95rem;
    border-radius: 8px;
    border: 1px solid var(--surface-border);
    background: color-mix(in srgb, var(--surface-ground) 60%, var(--surface-card));
    flex-shrink: 0;
}

.patient-summary-status.is-recorded {
    border-color: color-mix(in srgb, var(--primary-color) 28%, var(--surface-border));
    background: color-mix(in srgb, var(--primary-color) 7%, var(--surface-card));
}

.patient-summary-status__label {
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--text-secondary-color);
}

.patient-summary-status__value {
    font-size: 1.1rem;
    font-weight: 800;
    color: var(--p-amber-600);
    line-height: 1.2;
}

.patient-summary-status.is-recorded .patient-summary-status__value {
    color: var(--primary-color);
}

.patient-summary-status__sub {
    font-size: 0.76rem;
    font-weight: 600;
    color: var(--text-secondary-color);
}

/* Cards 2 & 3: Vitals Form & Notes */
.vitals-card,
.notes-card {
    display: grid;
    gap: 1.1rem;
}

.vitals-card__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.vitals-card__title-group {
    display: flex;
    align-items: center;
    gap: 0.75rem;
}

.vitals-card__icon {
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 8px;
    display: grid;
    place-items: center;
    font-size: 0.95rem;
    flex-shrink: 0;
}

.vitals-card__title {
    margin: 0;
    font-size: 1.05rem;
    font-weight: 700;
    color: var(--text-color);
}

.vitals-card__subtitle {
    margin: 0.15rem 0 0;
    font-size: 0.82rem;
    color: var(--text-secondary-color);
}

.vitals-progress-pill {
    padding: 0.32rem 0.75rem;
    border-radius: 999px;
    border: 1px solid color-mix(in srgb, var(--primary-color) 28%, var(--surface-border));
    background: color-mix(in srgb, var(--primary-color) 8%, var(--surface-card));
    color: var(--primary-color);
    font-size: 0.82rem;
    font-weight: 700;
}

.vitals-input-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 1rem 1.15rem;
    align-items: start;
}

.vitals-field {
    display: flex;
    flex-direction: column;
    gap: 0.42rem;
}

.vitals-field label {
    font-size: 0.84rem;
    font-weight: 600;
    color: var(--text-color);
    display: inline-flex;
    align-items: center;
    gap: 0.48rem;
    cursor: pointer;
}

.vital-icon {
    width: 1.75rem;
    height: 1.75rem;
    border-radius: 6px;
    font-size: 0.85rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.vital-icon--heart {
    color: #ef4444;
    background: rgba(239, 68, 68, 0.12);
}

.vital-icon--temp {
    color: #f97316;
    background: rgba(249, 115, 22, 0.12);
}

.vital-icon--weight {
    color: #3b82f6;
    background: rgba(59, 130, 246, 0.12);
}

.vital-icon--bp {
    color: #a855f7;
    background: rgba(168, 85, 247, 0.12);
}

.vital-icon--pulse {
    color: #ef4444;
    background: rgba(239, 68, 68, 0.12);
}

.vital-icon--spo2 {
    color: #14b8a6;
    background: rgba(20, 184, 166, 0.12);
}

.vital-icon--notes {
    color: var(--primary-color);
    background: color-mix(in srgb, var(--primary-color) 12%, var(--surface-card));
}

.vital-icon--history {
    color: var(--primary-color);
    background: color-mix(in srgb, var(--primary-color) 12%, var(--surface-card));
}

.medical-history-card {
    display: grid;
    gap: 1rem;
}

.medical-history-header-actions {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    flex-shrink: 0;
}

.vitals-progress-pill.is-highlighted {
    background: color-mix(in srgb, var(--primary-color) 12%, var(--surface-card));
    border-color: color-mix(in srgb, var(--primary-color) 35%, transparent);
    color: var(--primary-color);
}

.medical-history-clear-btn {
    border: 0;
    background: transparent;
    color: var(--text-secondary-color);
    font-family: inherit;
    font-size: 0.78rem;
    font-weight: 600;
    cursor: pointer;
    padding: 0.25rem 0.45rem;
    border-radius: 6px;
    transition: color 0.15s ease, background-color 0.15s ease;
}

.medical-history-clear-btn:hover {
    color: #dc2626;
    background: color-mix(in srgb, #dc2626 8%, transparent);
}

.medical-history-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(11.5rem, 1fr));
    gap: 0.55rem;
}

.medical-history-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.55rem;
    padding: 0.58rem 0.75rem;
    border-radius: 9px;
    border: 1px solid var(--surface-border);
    background: color-mix(in srgb, var(--surface-ground) 55%, var(--surface-card));
    color: var(--text-color);
    font-family: inherit;
    font-size: 0.82rem;
    font-weight: 600;
    text-align: left;
    cursor: pointer;
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease,
        color 0.15s ease,
        box-shadow 0.15s ease;
}

.medical-history-chip:hover {
    border-color: color-mix(in srgb, var(--primary-color) 50%, var(--surface-border));
    background: var(--surface-card);
}

.medical-history-chip.is-selected {
    border-color: var(--primary-color);
    background: color-mix(in srgb, var(--primary-color) 11%, var(--surface-card));
    color: var(--primary-color);
    box-shadow: 0 1px 4px color-mix(in srgb, var(--primary-color) 14%, transparent);
}

.medical-history-chip__box {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.1rem;
    height: 1.1rem;
    border-radius: 4px;
    border: 1.5px solid var(--surface-border);
    background: var(--surface-card);
    color: #ffffff;
    font-size: 0.65rem;
    flex-shrink: 0;
    transition: all 0.15s ease;
}

.medical-history-chip.is-selected .medical-history-chip__box {
    border-color: var(--primary-color);
    background: var(--primary-color);
}

.medical-history-chip__label {
    line-height: 1.25;
}

.medical-history-other-field {
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
    padding-top: 0.55rem;
    border-top: 1px dashed var(--surface-border);
}

.medical-history-other-label {
    font-size: 0.8rem;
    font-weight: 600;
    color: var(--text-color);
}

.vital-input-shell {
    display: flex;
    align-items: center;
    width: 100%;
    border: 1px solid var(--surface-border);
    border-radius: 6px;
    background: var(--surface-card);
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
    overflow: hidden;
}

.vital-input-shell:hover {
    border-color: var(--p-form-field-hover-border-color, #94a3b8);
}

.vital-input-shell:focus-within {
    border-color: var(--primary-color);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--primary-color) 14%, transparent);
}

.vital-input-shell :deep(.vital-input-shell__input),
.vital-input-shell :deep(.p-inputtext) {
    flex: 1 1 auto;
    width: 100%;
    min-width: 0;
    border: 0 !important;
    box-shadow: none !important;
    background: transparent !important;
    border-radius: 0 !important;
    padding: 0.58rem 0.75rem !important;
    font-size: 0.92rem;
}

.vital-input-shell__unit {
    padding: 0 0.8rem 0 0.65rem;
    color: var(--text-secondary-color);
    font-size: 0.8rem;
    font-weight: 700;
    white-space: nowrap;
    user-select: none;
    border-left: 1px solid var(--surface-border);
    line-height: 1.4;
}

.help-text {
    font-size: 0.75rem;
    color: var(--text-secondary-color);
}

.notes-field {
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
}

.notes-textarea {
    width: 100%;
    resize: vertical;
    padding: 0.65rem 0.8rem;
    font-family: inherit;
    font-size: 0.9rem;
    line-height: 1.5;
    color: var(--text-color);
    border: 1px solid var(--surface-border);
    border-radius: 6px;
    background: var(--surface-card);
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.notes-textarea:hover {
    border-color: var(--p-form-field-hover-border-color, #94a3b8);
}

.notes-textarea:focus {
    outline: none;
    border-color: var(--primary-color);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--primary-color) 14%, transparent);
}

.vitals-footer {
    padding-top: 1rem;
    border-top: 1px solid var(--surface-border);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.85rem;
    flex-wrap: wrap;
}

.vitals-summary {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.3rem;
    font-size: 0.84rem;
    color: var(--text-secondary-color);
}

.vitals-summary__item {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
}

.vitals-summary strong {
    color: var(--text-color);
}

.submit-btn {
    font-weight: 700;
}

@media (max-width: 640px) {
    .vitals-input-grid {
        grid-template-columns: 1fr;
    }

    .patient-summary-status {
        width: 100%;
        align-items: flex-start;
    }

    .vitals-tracking-workspace :deep(.submit-btn) {
        width: 100%;
    }
}
</style>
