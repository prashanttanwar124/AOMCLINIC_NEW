<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { useEchoPublic } from '@laravel/echo-vue';
import AutoComplete from 'primevue/autocomplete';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import { useToast } from 'primevue/usetoast';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import AppointmentBookingController from '@/actions/App/Http/Controllers/Admin/AppointmentBookingController';
import PatientController from '@/actions/App/Http/Controllers/Admin/PatientController';
import InputError from '@/components/InputError.vue';
import PhoneNumberInput from '@/components/PhoneNumberInput.vue';
import QuickVisitReasons from '@/components/QuickVisitReasons.vue';
import http, { extractErrors } from '@/lib/http';
import { booking, dashboard } from '@/routes';
import { appointments as appointmentsRoute } from '@/routes/admin';
import {
    privacy as privacyRoute,
    terms as termsRoute,
} from '@/routes/legal';

type ActiveAppointmentNotice = {
    id: number;
    date: string | null;
    date_value?: string | null;
    session: string;
    token: string | null;
    status: string;
};

type SessionOption = {
    availableTokens: number[];
    closed: boolean;
    disabled: boolean;
    label: string;
    remaining: number;
    value: string;
};

type DateOption = {
    label: string;
    sessions: SessionOption[];
    value: string;
    disabled: boolean;
};

type AppointmentTypeOption = {
    label: string;
    value: string;
};

type TokenGroupOption = {
    label: string;
    token: number;
};

const props = defineProps<{
    appointmentTypes: AppointmentTypeOption[];
    today?: string;
    currentSession?: 'morning' | 'evening';
    dateOptions: DateOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Booking Desk', href: booking() },
            { title: 'Book Appointment', href: '#' },
        ],
    },
});

const toast = useToast();
const selectedPatient = ref<any>(null);
const patientSuggestions = ref<any[]>([]);
let isPageActive = true;

onBeforeUnmount(() => {
    isPageActive = false;
});

const refreshSelectedPatientStatus = async (): Promise<void> => {
    const current = selectedPatient.value;

    if (!current || typeof current !== 'object' || !('id' in current)) {
        return;
    }

    try {
        const { data } = await http.get(PatientController.search().url, {
            params: { query: String(current.id) },
        });

        if (!isPageActive || !Array.isArray(data)) {
            return;
        }

        const matched = data.find((item: any) => item.id === current.id);

        if (matched && selectedPatient.value?.id === current.id) {
            selectedPatient.value = {
                ...current,
                active_appointment: matched.active_appointment ?? null,
                children: matched.children ?? current.children ?? [],
            };
        }
    } catch {
        // Keep current selection if background refresh fails
    }
};

useEchoPublic('live-queue', 'QueueUpdated', () => {
    if (!isPageActive) {
        return;
    }

    router.reload({
        only: ['dateOptions'],
    });
    void refreshSelectedPatientStatus();
});

const form = useForm({
    patient_id: null as number | null,
    appointment_date: props.dateOptions.find((option) => !option.disabled)?.value ?? props.dateOptions[0]?.value ?? '',
    appointment_session: '',
    appointment_number: null as number | null,
    reason_for_visit: '',
});

const selectedDate = computed(() => {
    return (
        props.dateOptions.find(
            (option) => option.value === form.appointment_date,
        ) ?? null
    );
});

watch(
    () => props.dateOptions,
    (options) => {
        const activeDate = options.find(
            (option) =>
                option.value === form.appointment_date && !option.disabled,
        );

        if (activeDate) {
            return;
        }

        const nextOpenDate = options.find((option) => !option.disabled);

        if (nextOpenDate) {
            form.appointment_date = nextOpenDate.value;
        }
    },
);

const sessionOptions = computed(() => selectedDate.value?.sessions ?? []);

watch(
    sessionOptions,
    (options) => {
        const activeSession = options.find(
            (option) =>
                option.value === form.appointment_session && !option.disabled,
        );

        if (activeSession) {
            return;
        }

        if (props.today && form.appointment_date === props.today && props.currentSession) {
            const preferred = options.find(
                (option) => option.value === props.currentSession && !option.disabled,
            );

            if (preferred) {
                form.appointment_session = preferred.value;

                return;
            }
        }

        form.appointment_session =
            options.find((option) => !option.disabled)?.value ?? '';
    },
    { immediate: true },
);

const selectedSession = computed(() => {
    return (
        sessionOptions.value.find(
            (option) => option.value === form.appointment_session,
        ) ?? null
    );
});

const availableTokens = computed<number[]>(() => {
    return selectedSession.value?.availableTokens ?? [];
});

const selectedTokenLabel = computed(() => {
    if (!form.appointment_number) {
        return 'Not selected';
    }

    return `Token ${form.appointment_number}`;
});

watch(
    [() => form.appointment_date, () => form.appointment_session],
    () => {
        form.appointment_number = availableTokens.value[0] ?? null;
    },
);

watch(
    availableTokens,
    (tokens) => {
        if (!tokens.includes(form.appointment_number ?? -1)) {
            form.appointment_number = tokens[0] ?? null;
        }
    },
    { immediate: true },
);

const selectedPatientActiveAppointment =
    computed<ActiveAppointmentNotice | null>(() => {
        if (
            selectedPatient.value &&
            typeof selectedPatient.value === 'object' &&
            selectedPatient.value.active_appointment
        ) {
            return selectedPatient.value.active_appointment as ActiveAppointmentNotice;
        }

        return null;
    });

watch(selectedPatient, (val) => {
    form.clearErrors('patient_id', 'appointment_number');

    if (val && typeof val === 'object' && 'id' in val) {
        form.patient_id = val.id;
    } else {
        form.patient_id = null;
    }
});

const searchPatients = async (event: { query: string }) => {
    try {
        const { data } = await http.get(PatientController.search().url, {
            params: { query: event.query },
        });
        patientSuggestions.value = data;
    } catch (e) {
        console.error(e);
    }
};

const selectDependentForBooking = (child: any) => {
    selectedPatient.value = {
        ...child,
        label: `${child.name} (#${child.id}) [Dependent of ${selectedPatient.value?.name ?? 'Parent'}]`,
        children: [],
    };
};

// Quick Create Patient Modal
const createPatientDialogVisible = ref(false);
const createPatientSubmitting = ref(false);
const createPatientErrors = ref<Record<string, string>>({});
const isNewPatientDependent = ref(false);
const selectedParentForDependent = ref<any>(null);
const parentPatientSuggestions = ref<any[]>([]);

const newPatientForm = reactive({
    name: '',
    phone: '',
    country_code: 'IN',
    country_calling_code: '91',
    gender: '' as string | null,
    marital_status: '' as string | null,
    date_of_birth: '',
    city: '',
    address: '',
    parent_id: null as number | null,
});

const genderOptions = [
    { label: 'Male', value: 'male' },
    { label: 'Female', value: 'female' },
    { label: 'Other', value: 'other' },
];

const maritalStatusOptions = [
    { label: 'Single', value: 'single' },
    { label: 'Married', value: 'married' },
];

const searchParentPatients = async (event: { query: string }) => {
    try {
        const { data } = await http.get(PatientController.search().url, {
            params: { query: event.query },
        });
        parentPatientSuggestions.value = (data || []).filter((p: any) => !p.parent_id);
    } catch (e) {
        console.error(e);
    }
};

const setNewPatientDependentMode = (asDependent: boolean): void => {
    isNewPatientDependent.value = asDependent;
    createPatientErrors.value = {};
    selectedParentForDependent.value = null;
    newPatientForm.parent_id = null;

    if (asDependent) {
        newPatientForm.phone = '';
        newPatientForm.city = '';
        newPatientForm.address = '';
    }
};

watch(selectedParentForDependent, (val) => {
    if (!isNewPatientDependent.value) {
        return;
    }

    if (val && typeof val === 'object' && 'id' in val) {
        newPatientForm.parent_id = val.id;
    } else {
        newPatientForm.parent_id = null;
    }
});

const openCreatePatientModal = (): void => {
    newPatientForm.name = '';
    newPatientForm.phone = '';
    newPatientForm.country_code = 'IN';
    newPatientForm.country_calling_code = '91';
    newPatientForm.gender = null;
    newPatientForm.marital_status = null;
    newPatientForm.date_of_birth = '';
    newPatientForm.city = '';
    newPatientForm.address = '';
    newPatientForm.parent_id = null;
    isNewPatientDependent.value = false;
    selectedParentForDependent.value = null;
    createPatientErrors.value = {};
    createPatientDialogVisible.value = true;
};

const submitNewPatient = async (): Promise<void> => {
    if (isNewPatientDependent.value && !newPatientForm.parent_id) {
        createPatientErrors.value = {
            parent_id: 'Please select a primary account holder for this dependent.',
        };

        return;
    }

    createPatientSubmitting.value = true;
    createPatientErrors.value = {};

    try {
        const { data } = await http.post(PatientController.store().url, {
            ...newPatientForm,
        });

        if (data?.patient) {
            selectedPatient.value = data.patient;
            form.patient_id = data.patient.id;
        }

        createPatientDialogVisible.value = false;
        toast.add({
            severity: 'success',
            summary: 'Patient Added',
            detail: data?.message ?? 'New patient created and selected for booking.',
            life: 3500,
        });
    } catch (err) {
        createPatientErrors.value = extractErrors(err);
    } finally {
        createPatientSubmitting.value = false;
    }
};

const chooseDate = (dateOption: DateOption): void => {
    if (dateOption.disabled) {
        return;
    }

    form.appointment_date = dateOption.value;
};

const chooseSession = (session: SessionOption): void => {
    if (session.disabled) {
        return;
    }

    form.appointment_session = session.value;
};

const chooseToken = (token: number): void => {
    form.appointment_number = token;
};

const formatToken = (token: number | null): string => {
    if (!token) {
        return '--';
    }

    return String(token).padStart(2, '0');
};

const canSubmit = computed(
    () =>
        Boolean(form.patient_id) &&
        !selectedPatientActiveAppointment.value &&
        Boolean(form.appointment_date) &&
        Boolean(form.appointment_session) &&
        Boolean(form.appointment_number),
);

const submit = (): void => {
    if (!canSubmit.value || form.processing) {
        return;
    }

    form.post(AppointmentBookingController.store().url, {
        preserveScroll: true,
        onError: () => {
            void refreshSelectedPatientStatus();
        },
    });
};
</script>

<template>
    <div class="booking-page">
        <Head title="Book Appointment" />

        <form @submit.prevent="submit" class="booking-split-layout">
            <!-- Left Column: Guided 4-Step Admin Booking Form -->
            <section class="page-card booking-form-card">
                <!-- Step 1: Select Patient -->
                <div class="booking-step">
                    <div class="step-header-row">
                        <div class="step-heading">
                            <span class="step-badge">1</span>
                            <div>
                                <h3 class="step-title">Select Patient</h3>
                                <p class="step-sub">
                                    Search existing patients or dependents by name, phone, email, or ID
                                </p>
                            </div>
                        </div>

                        <Button
                            type="button"
                            label="New Patient"
                            icon="pi pi-user-plus"
                            size="small"
                            severity="secondary"
                            outlined
                            class="admin-book-btn"
                            @click="openCreatePatientModal"
                        />
                    </div>

                    <div class="field">
                        <AutoComplete
                            v-model="selectedPatient"
                            :suggestions="patientSuggestions"
                            option-label="label"
                            placeholder="Search by name, phone, email, or #ID..."
                            fluid
                            @complete="searchPatients"
                        >
                            <template #option="{ option }">
                                <div class="patient-suggestion-row">
                                    <span class="patient-suggestion-row__label">
                                        {{ option.label }}
                                    </span>
                                    <Tag
                                        v-if="option.active_appointment"
                                        :value="`Already Booked · #${option.active_appointment.token}`"
                                        severity="warn"
                                        class="book-tag"
                                    />
                                </div>
                            </template>
                        </AutoComplete>
                        <InputError :message="form.errors.patient_id" />
                    </div>

                    <!-- Selected Patient Info Card -->
                    <div
                        v-if="selectedPatient && typeof selectedPatient === 'object' && selectedPatient.id"
                        class="patient-details-card"
                        :class="{ 'patient-details-card--booked': Boolean(selectedPatientActiveAppointment) }"
                    >
                        <div class="patient-details-header">
                            <div class="patient-details-header__left">
                                <i class="pi pi-verified"></i>
                                <strong>{{ selectedPatient.name }}</strong>
                                <span class="patient-id-pill">#{{ selectedPatient.id }}</span>
                                <Tag
                                    v-if="selectedPatient.parent_name"
                                    :value="`Dependent of ${selectedPatient.parent_name}`"
                                    severity="info"
                                    class="book-tag"
                                />
                                <Tag
                                    v-if="selectedPatientActiveAppointment"
                                    :value="`Already Booked · #${selectedPatientActiveAppointment.token}`"
                                    severity="warn"
                                    class="book-tag"
                                />
                            </div>
                            <button
                                type="button"
                                class="clear-patient-btn"
                                title="Clear selection"
                                @click="selectedPatient = null"
                            >
                                <i class="pi pi-times"></i>
                            </button>
                        </div>

                        <div class="patient-details-meta">
                            <span v-if="selectedPatient.phone">
                                <i class="pi pi-phone"></i>
                                {{ selectedPatient.phone }}
                            </span>
                            <span v-if="selectedPatient.email">
                                <i class="pi pi-envelope"></i>
                                {{ selectedPatient.email }}
                            </span>
                        </div>

                        <Message
                            v-if="selectedPatientActiveAppointment"
                            severity="warn"
                            :closable="false"
                            class="already-booked-banner"
                        >
                            <div class="already-booked-banner__body">
                                <div class="already-booked-banner__copy">
                                    <strong>Already Booked — Double booking is not allowed</strong>
                                    <span>
                                        <strong>{{ selectedPatient.name }}</strong> already has an active appointment on
                                        <strong>{{ selectedPatientActiveAppointment.date }}</strong>
                                        ({{ selectedPatientActiveAppointment.session }}, Token #{{ selectedPatientActiveAppointment.token }}).
                                        Complete or cancel it before scheduling a new visit.
                                    </span>
                                </div>
                                <div class="already-booked-banner__actions">
                                    <Button
                                        type="button"
                                        label="Booking Desk"
                                        icon="pi pi-desktop"
                                        size="small"
                                        severity="secondary"
                                        outlined
                                        @click="router.visit(booking().url)"
                                    />
                                    <Button
                                        type="button"
                                        label="All Appointments"
                                        icon="pi pi-calendar"
                                        size="small"
                                        severity="secondary"
                                        outlined
                                        @click="router.visit(appointmentsRoute().url)"
                                    />
                                </div>
                            </div>
                        </Message>

                        <div v-if="selectedPatient.children?.length" class="patient-dependents-switcher">
                            <span class="patient-dependents-switcher__label">
                                Switch to a dependent:
                            </span>
                            <div class="patient-dependents-switcher__chips">
                                <button
                                    v-for="child in selectedPatient.children"
                                    :key="child.id"
                                    type="button"
                                    class="dependent-switch-chip"
                                    :class="{ 'dependent-switch-chip--booked': Boolean(child.active_appointment) }"
                                    @click="selectDependentForBooking(child)"
                                >
                                    <i class="pi pi-user"></i>
                                    {{ child.name }} (#{{ child.id }})
                                    <span
                                        v-if="child.active_appointment"
                                        class="dependent-switch-chip__badge"
                                    >
                                        Booked · #{{ child.active_appointment.token }}
                                    </span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Step 2: Date & Session -->
                <div class="booking-step">
                    <div class="step-heading">
                        <span class="step-badge">2</span>
                        <div>
                            <h3 class="step-title">Date &amp; Session</h3>
                            <p class="step-sub">
                                Choose booking day and morning or evening slot
                            </p>
                        </div>
                    </div>

                    <div class="date-cards-grid">
                        <button
                            v-for="(option, index) in dateOptions"
                            :key="option.value"
                            type="button"
                            class="date-card-btn"
                            :class="{
                                'date-card-btn--active': option.value === form.appointment_date,
                                'date-card-btn--disabled': option.disabled,
                            }"
                            :disabled="option.disabled"
                            @click="chooseDate(option)"
                        >
                            <span class="date-card-btn__weekday">
                                {{
                                    index === 0
                                        ? 'Today'
                                        : index === 1
                                          ? 'Tomorrow'
                                          : option.label.split(',')[0]
                                }}
                            </span>
                            <strong class="date-card-btn__day">
                                {{
                                    option.label
                                        .replace(/^[^,]+,\s*/, '')
                                        .replace(/\s+\d{4}$/, '')
                                }}
                            </strong>
                            <span
                                class="date-card-btn__status"
                                :class="{ 'is-closed': option.disabled }"
                            >
                                {{ option.disabled ? 'Closed' : 'Open' }}
                            </span>
                        </button>
                    </div>
                    <InputError :message="form.errors.appointment_date" />

                    <div class="session-grid">
                        <button
                            v-for="option in sessionOptions"
                            :key="option.value"
                            type="button"
                            class="session-card"
                            :class="{
                                'session-card--selected': option.value === form.appointment_session,
                                'session-card--disabled': option.disabled,
                            }"
                            :disabled="option.disabled"
                            @click="chooseSession(option)"
                        >
                            <div class="session-card__top">
                                <div class="session-card__title">
                                    <span class="session-icon-box" :class="option.value">
                                        <i :class="option.value === 'morning' ? 'pi pi-sun' : 'pi pi-moon'"></i>
                                    </span>
                                    <div>
                                        <strong>{{ option.label }}</strong>
                                        <p class="session-card__copy">
                                            {{
                                                option.disabled
                                                    ? 'Closed or full'
                                                    : `Next open: #${formatToken(option.availableTokens[0] ?? null)}`
                                            }}
                                        </p>
                                    </div>
                                </div>
                                <Tag
                                    :severity="option.disabled ? 'danger' : 'success'"
                                    :value="option.disabled ? 'Closed' : `${option.remaining} left`"
                                    rounded
                                />
                            </div>
                        </button>
                    </div>
                    <InputError :message="form.errors.appointment_session" />
                </div>

                <!-- Step 3: Pick Token -->
                <div class="booking-step">
                    <div class="step-header-row">
                        <div class="step-heading">
                            <span class="step-badge">3</span>
                            <div>
                                <h3 class="step-title">Pick Token Number</h3>
                                <p class="step-sub">
                                    Select an exact available token for this queue slot
                                </p>
                            </div>
                        </div>

                        <Tag
                            v-if="availableTokens.length > 0"
                            :value="`${availableTokens.length} open`"
                            severity="info"
                            rounded
                        />
                    </div>

                    <div v-if="availableTokens.length > 0" class="token-grid">
                        <button
                            v-for="token in availableTokens"
                            :key="token"
                            type="button"
                            class="token-pill"
                            :class="{
                                'token-pill--selected': token === form.appointment_number,
                            }"
                            @click="chooseToken(token)"
                        >
                            #{{ formatToken(token) }}
                        </button>
                    </div>

                    <div v-else class="token-empty">
                        <i class="pi pi-info-circle"></i>
                        <span>Select an available session above to view open tokens.</span>
                    </div>

                    <InputError :message="form.errors.appointment_number" />
                </div>

                <!-- Step 4: Reason for Visit (Optional, always clearly visible) -->
                <div class="booking-step booking-step--last">
                    <div class="step-heading">
                        <span class="step-badge">4</span>
                        <div>
                            <h3 class="step-title">
                                Reason for Visit
                                <span class="optional-tag">Optional</span>
                            </h3>
                            <p class="step-sub">
                                Select one or more symptom groups, or enter a
                                brief note for the doctor
                            </p>
                        </div>
                    </div>

                    <QuickVisitReasons
                        v-model="form.reason_for_visit"
                        variant="admin"
                        :invalid="!!form.errors.reason_for_visit"
                        placeholder="Add extra symptoms or reason for visit (optional)..."
                    />
                    <InputError :message="form.errors.reason_for_visit" />
                </div>
            </section>

            <!-- Right Column: Sticky Boarding-Pass Summary Ticket -->
            <aside class="booking-summary-column">
                <section class="page-card summary-ticket-card">
                    <div class="ticket-hero">
                        <div class="ticket-hero__top">
                            <span class="ticket-hero__eyebrow">Queue Assignment</span>
                            <span v-if="selectedSession" class="ticket-hero__pill">
                                {{ selectedSession.label }}
                            </span>
                        </div>
                        <div class="ticket-hero__token">
                            {{ form.appointment_number ? `Token #${formatToken(form.appointment_number)}` : 'Pick Token' }}
                        </div>
                        <div class="ticket-hero__sub">
                            {{ selectedDate?.label || 'Choose a booking date' }}
                        </div>
                    </div>

                    <div class="ticket-perforation" aria-hidden="true"></div>

                    <div class="ticket-details-list">
                        <div class="ticket-detail-row">
                            <span class="ticket-detail-row__label">
                                <i class="pi pi-user"></i> Patient
                            </span>
                            <strong class="ticket-detail-row__value">
                                {{ selectedPatient?.name || 'Not selected' }}
                            </strong>
                        </div>

                        <div class="ticket-detail-row">
                            <span class="ticket-detail-row__label">
                                <i class="pi pi-calendar"></i> Date
                            </span>
                            <strong class="ticket-detail-row__value">
                                {{ selectedDate?.label || 'Not selected' }}
                            </strong>
                        </div>

                        <div class="ticket-detail-row">
                            <span class="ticket-detail-row__label">
                                <i class="pi pi-clock"></i> Session
                            </span>
                            <strong class="ticket-detail-row__value">
                                {{
                                    selectedSession
                                        ? `${selectedSession.label} (${selectedSession.remaining} open)`
                                        : 'Not selected'
                                }}
                            </strong>
                        </div>

                        <div
                            v-if="form.reason_for_visit.trim()"
                            class="ticket-detail-row ticket-detail-row--note"
                        >
                            <span class="ticket-detail-row__label">
                                <i class="pi pi-comment"></i> Reason
                            </span>
                            <strong class="ticket-detail-row__value ticket-detail-row__note">
                                {{ form.reason_for_visit.trim() }}
                            </strong>
                        </div>
                    </div>

                    <div class="ticket-actions">
                        <Message
                            v-if="form.errors.appointment_number"
                            severity="error"
                            :closable="false"
                        >
                            {{ form.errors.appointment_number }}
                        </Message>

                        <Button
                            type="submit"
                            :label="
                                selectedPatientActiveAppointment
                                    ? 'Already Booked'
                                    : 'Schedule Appointment'
                            "
                            :icon="
                                selectedPatientActiveAppointment
                                    ? 'pi pi-ban'
                                    : 'pi pi-check-circle'
                            "
                            :severity="
                                selectedPatientActiveAppointment
                                    ? 'warn'
                                    : undefined
                            "
                            class="w-full"
                            :loading="form.processing"
                            :disabled="!canSubmit"
                        />

                        <Button
                            type="button"
                            label="Back to Booking Desk"
                            icon="pi pi-arrow-left"
                            severity="secondary"
                            outlined
                            class="w-full"
                            @click="router.visit(booking().url)"
                        />
                    </div>
                </section>
            </aside>
        </form>

        <!-- Quick Create Patient Dialog -->
        <Dialog
            v-model:visible="createPatientDialogVisible"
            :header="isNewPatientDependent ? 'Add Dependent Patient' : 'Add New Patient'"
            modal
            :style="{ width: '32rem', maxWidth: '95vw' }"
        >
            <form class="quick-patient-form" @submit.prevent="submitNewPatient">
                <div class="patient-mode-switcher">
                    <button
                        type="button"
                        class="patient-mode-switcher__btn"
                        :class="{ 'is-active': !isNewPatientDependent }"
                        @click="setNewPatientDependentMode(false)"
                    >
                        <i class="pi pi-user"></i>
                        <span>Primary Patient</span>
                    </button>
                    <button
                        type="button"
                        class="patient-mode-switcher__btn"
                        :class="{ 'is-active': isNewPatientDependent }"
                        @click="setNewPatientDependentMode(true)"
                    >
                        <i class="pi pi-users"></i>
                        <span>Add as Dependent</span>
                    </button>
                </div>

                <div v-if="isNewPatientDependent" class="dependent-parent-box">
                    <div class="field">
                        <label for="qp_parent">Primary Account Holder (Parent) *</label>
                        <AutoComplete
                            id="qp_parent"
                            v-model="selectedParentForDependent"
                            :suggestions="parentPatientSuggestions"
                            option-label="label"
                            placeholder="Search parent by name, phone, or ID..."
                            fluid
                            @complete="searchParentPatients"
                        />
                        <InputError :message="createPatientErrors.parent_id" />
                    </div>
                    <p class="dependent-parent-box__hint">
                        <i class="pi pi-info-circle"></i>
                        Phone number, city, and address will be inherited automatically from the parent account.
                    </p>
                </div>

                <div
                    class="booking-form-grid"
                    :class="{ 'booking-form-grid--single': isNewPatientDependent }"
                >
                    <div class="field">
                        <label for="qp_name">
                            {{ isNewPatientDependent ? 'Dependent Full Name *' : 'Full Name *' }}
                        </label>
                        <InputText
                            id="qp_name"
                            v-model="newPatientForm.name"
                            required
                            fluid
                            placeholder="e.g., Aarav Sharma"
                        />
                        <InputError :message="createPatientErrors.name" />
                    </div>
                    <div v-if="!isNewPatientDependent" class="field">
                        <label for="qp_phone">Phone Number *</label>
                        <PhoneNumberInput
                            id="qp_phone"
                            v-model:phone="newPatientForm.phone"
                            v-model:country-code="newPatientForm.country_code"
                            v-model:calling-code="newPatientForm.country_calling_code"
                            required
                            placeholder="9876543210"
                            :invalid="
                                !!createPatientErrors.phone ||
                                !!createPatientErrors.country_calling_code
                            "
                        />
                        <InputError
                            :message="
                                createPatientErrors.phone ||
                                createPatientErrors.country_calling_code
                            "
                        />
                    </div>
                </div>
                <div class="booking-form-grid">
                    <div class="field">
                        <label for="qp_gender">Gender</label>
                        <Select
                            id="qp_gender"
                            v-model="newPatientForm.gender"
                            :options="genderOptions"
                            option-label="label"
                            option-value="value"
                            placeholder="Select gender"
                            show-clear
                            fluid
                        />
                    </div>
                    <div class="field">
                        <label for="qp_dob">Date of Birth</label>
                        <InputText
                            id="qp_dob"
                            v-model="newPatientForm.date_of_birth"
                            type="date"
                            fluid
                        />
                    </div>
                </div>
                <div class="field">
                    <label for="qp_marital_status">Marital Status</label>
                    <Select
                        id="qp_marital_status"
                        v-model="newPatientForm.marital_status"
                        :options="maritalStatusOptions"
                        option-label="label"
                        option-value="value"
                        placeholder="Select marital status"
                        show-clear
                        fluid
                    />
                    <InputError :message="createPatientErrors.marital_status" />
                </div>
                <div v-if="!isNewPatientDependent" class="booking-form-grid">
                    <div class="field">
                        <label for="qp_city">City *</label>
                        <InputText
                            id="qp_city"
                            v-model="newPatientForm.city"
                            required
                            fluid
                            placeholder="e.g., Toronto"
                            :invalid="!!createPatientErrors.city"
                        />
                        <InputError :message="createPatientErrors.city" />
                    </div>
                    <div class="field">
                        <label for="qp_address">Address *</label>
                        <InputText
                            id="qp_address"
                            v-model="newPatientForm.address"
                            required
                            fluid
                            placeholder="Street or landmark"
                            :invalid="!!createPatientErrors.address"
                        />
                        <InputError :message="createPatientErrors.address" />
                    </div>
                </div>
                <p class="registration-legal-note">
                    <i class="pi pi-shield"></i>
                    <span>
                        By registering, the patient accepts the clinic's
                        <Link :href="termsRoute()">
                            Terms &amp; Conditions
                        </Link>
                        and
                        <Link :href="privacyRoute()">
                            Privacy Policy</Link
                        >.
                    </span>
                </p>
                <div class="quick-patient-actions">
                    <Button
                        type="button"
                        label="Cancel"
                        severity="secondary"
                        outlined
                        @click="createPatientDialogVisible = false"
                    />
                    <Button
                        type="submit"
                        :label="isNewPatientDependent ? 'Create & Select Dependent' : 'Create & Select Patient'"
                        icon="pi pi-check"
                        :loading="createPatientSubmitting"
                    />
                </div>
            </form>
        </Dialog>
    </div>
</template>

<style scoped>
.booking-page {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.admin-book-btn {
    width: auto !important;
    white-space: nowrap;
}

.booking-split-layout {
    display: grid;
    grid-template-columns: minmax(0, 1.45fr) minmax(20rem, 0.85fr);
    gap: 1.25rem;
    align-items: start;
}

.booking-form-card {
    display: flex;
    flex-direction: column;
    padding: 0;
    overflow: hidden;
}

.booking-step {
    display: flex;
    flex-direction: column;
    gap: 0.9rem;
    padding: 1.25rem 1.35rem;
    border-bottom: 1px solid var(--surface-border);
}

.booking-step--last {
    border-bottom: none;
}

.step-header-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.step-heading {
    display: flex;
    align-items: center;
    gap: 0.75rem;
}

.step-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.85rem;
    height: 1.85rem;
    flex-shrink: 0;
    border-radius: 9999px;
    background: color-mix(in srgb, var(--p-primary-500) 14%, transparent);
    color: var(--p-primary-700);
    font-size: 0.82rem;
    font-weight: 800;
}

.step-title {
    margin: 0;
    font-size: 1rem;
    font-weight: 800;
    color: var(--text-color);
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
}

.optional-tag {
    font-size: 0.7rem;
    font-weight: 700;
    padding: 0.14rem 0.5rem;
    border-radius: 999px;
    background: var(--surface-ground);
    border: 1px solid var(--surface-border);
    color: var(--text-color-secondary);
}

.step-sub {
    margin: 0.15rem 0 0;
    font-size: 0.8rem;
    color: var(--text-color-secondary);
}

.field {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
}

.field-label {
    font-size: 0.82rem;
    font-weight: 700;
    color: var(--text-color);
}

.book-tag {
    font-size: 0.7rem !important;
    padding: 0.15rem 0.45rem !important;
}

/* Selected Patient Card */
.patient-details-card {
    padding: 0.9rem 1rem;
    border-radius: 10px;
    background: color-mix(in srgb, var(--p-primary-500) 6%, var(--surface-card));
    border: 1px solid color-mix(in srgb, var(--p-primary-500) 24%, var(--surface-border));
    display: flex;
    flex-direction: column;
    gap: 0.55rem;
}

.patient-details-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.patient-details-header__left {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
    font-size: 0.94rem;
    color: var(--text-color);
}

.patient-details-header__left i {
    color: var(--p-primary-600);
}

.patient-id-pill {
    font-size: 0.75rem;
    font-weight: 700;
    color: var(--text-color-secondary);
}

.clear-patient-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.7rem;
    height: 1.7rem;
    border: none;
    border-radius: 50%;
    background: transparent;
    color: var(--text-color-secondary);
    cursor: pointer;
    flex-shrink: 0;
}

.clear-patient-btn:hover {
    background: var(--surface-hover);
    color: var(--text-color);
}

.patient-details-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 0.85rem;
    font-size: 0.82rem;
    color: var(--text-color-secondary);
}

.patient-details-meta span {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
}

.patient-details-meta i {
    font-size: 0.78rem;
    color: var(--p-primary-500);
}

.patient-dependents-switcher {
    padding-top: 0.6rem;
    border-top: 1px dashed color-mix(in srgb, var(--p-primary-500) 25%, var(--surface-border));
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
}

.patient-dependents-switcher__label {
    font-size: 0.76rem;
    font-weight: 700;
    color: var(--p-primary-700);
}

.patient-dependents-switcher__chips {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
}

.dependent-switch-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.28rem 0.65rem;
    border-radius: 9999px;
    font-family: inherit;
    font-size: 0.78rem;
    font-weight: 700;
    background: var(--surface-card);
    color: var(--p-primary-700);
    border: 1px solid color-mix(in srgb, var(--p-primary-500) 35%, var(--surface-border));
    cursor: pointer;
    transition: all 0.15s ease;
}

.dependent-switch-chip:hover {
    background: var(--p-primary-500);
    border-color: var(--p-primary-500);
    color: #ffffff;
}

/* Date Cards */
.date-cards-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(7.2rem, 1fr));
    gap: 0.6rem;
}

.date-card-btn {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.2rem;
    padding: 0.75rem 0.6rem;
    border-radius: 10px;
    border: 1.5px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-color);
    font-family: inherit;
    cursor: pointer;
    transition: all 0.16s ease;
}

.date-card-btn:hover:not(:disabled) {
    border-color: var(--p-primary-400);
    transform: translateY(-1px);
}

.date-card-btn--active {
    border-color: var(--p-primary-500);
    background: color-mix(in srgb, var(--p-primary-500) 10%, var(--surface-card));
    box-shadow: 0 4px 12px -8px color-mix(in srgb, var(--p-primary-500) 55%, transparent);
}

.date-card-btn--disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.date-card-btn__weekday {
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--text-color-secondary);
}

.date-card-btn--active .date-card-btn__weekday {
    color: var(--p-primary-600);
}

.date-card-btn__day {
    font-size: 0.98rem;
    font-weight: 800;
}

.date-card-btn__status {
    font-size: 0.7rem;
    font-weight: 700;
    color: #16a34a;
}

.date-card-btn__status.is-closed {
    color: #ef4444;
}

/* Session Cards */
.session-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.7rem;
}

.session-card {
    padding: 0.85rem 0.95rem;
    border-radius: 10px;
    border: 1.5px solid var(--surface-border);
    background: var(--surface-card);
    text-align: left;
    font-family: inherit;
    cursor: pointer;
    transition: all 0.16s ease;
}

.session-card:hover:not(:disabled) {
    border-color: var(--p-primary-400);
    transform: translateY(-1px);
}

.session-card--selected {
    border-color: var(--p-primary-500);
    background: color-mix(in srgb, var(--p-primary-500) 8%, var(--surface-card));
}

.session-card--disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.session-card__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.6rem;
}

.session-card__title {
    display: flex;
    align-items: center;
    gap: 0.7rem;
}

.session-icon-box {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.3rem;
    height: 2.3rem;
    border-radius: 9px;
    font-size: 1rem;
    flex-shrink: 0;
}

.session-icon-box.morning {
    background: rgba(245, 158, 11, 0.14);
    color: #d97706;
}

.session-icon-box.evening {
    background: rgba(59, 130, 246, 0.14);
    color: #2563eb;
}

.session-card__title strong {
    display: block;
    font-size: 0.94rem;
    color: var(--text-color);
}

.session-card__copy {
    margin: 0.15rem 0 0;
    font-size: 0.78rem;
    color: var(--text-color-secondary);
}

/* Visit Type Toggle */
.type-toggle-row {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.55rem;
}

.type-option-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    padding: 0.65rem 0.85rem;
    border-radius: 10px;
    border: 1.5px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-color);
    font-family: inherit;
    font-size: 0.86rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.16s ease;
}

.type-option-btn:hover {
    border-color: var(--p-primary-400);
}

.type-option-btn--active {
    border-color: var(--p-primary-500);
    background: color-mix(in srgb, var(--p-primary-500) 10%, var(--surface-card));
    color: var(--p-primary-700);
}

/* Token Grid */
.token-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(4.2rem, 1fr));
    gap: 0.5rem;
    max-height: 14rem;
    overflow-y: auto;
    padding: 0.15rem;
}

.token-pill {
    padding: 0.55rem 0.4rem;
    border-radius: 8px;
    background: var(--surface-card);
    border: 1.5px solid var(--surface-border);
    color: var(--text-color);
    font-family: inherit;
    font-weight: 800;
    font-size: 0.86rem;
    font-variant-numeric: tabular-nums;
    text-align: center;
    cursor: pointer;
    transition: all 0.15s ease;
}

.token-pill:hover {
    border-color: var(--p-primary-400);
}

.token-pill--selected {
    border-color: var(--p-primary-500);
    background: var(--p-primary-500);
    color: #ffffff;
    box-shadow: 0 4px 10px -6px color-mix(in srgb, var(--p-primary-500) 70%, transparent);
}

.token-empty {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.9rem 1rem;
    border-radius: 10px;
    border: 1px dashed var(--surface-border);
    background: var(--surface-ground);
    color: var(--text-color-secondary);
    font-size: 0.85rem;
}

/* Sticky Ticket Summary */
.booking-summary-column {
    position: sticky;
    top: 5.5rem;
}

.summary-ticket-card {
    padding: 0;
    overflow: hidden;
    display: flex;
    flex-direction: column;
}

.ticket-hero {
    padding: 1.25rem 1.3rem;
    background: linear-gradient(135deg, #0f766e 0%, #0d9488 55%, #0284c7 100%);
    color: #ffffff;
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
}

.ticket-hero__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.ticket-hero__eyebrow {
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    opacity: 0.88;
}

.ticket-hero__pill {
    font-size: 0.72rem;
    font-weight: 700;
    padding: 0.18rem 0.55rem;
    border-radius: 9999px;
    background: rgba(255, 255, 255, 0.2);
}

.ticket-hero__token {
    font-size: 1.95rem;
    font-weight: 800;
    line-height: 1.15;
    font-variant-numeric: tabular-nums;
}

.ticket-hero__sub {
    font-size: 0.84rem;
    opacity: 0.9;
}

.ticket-perforation {
    border-top: 2px dashed var(--surface-border);
}

.ticket-details-list {
    display: flex;
    flex-direction: column;
    gap: 0.7rem;
    padding: 1.15rem 1.3rem;
}

.ticket-detail-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    font-size: 0.85rem;
}

.ticket-detail-row__label {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    color: var(--text-color-secondary);
}

.ticket-detail-row__label i {
    font-size: 0.82rem;
    color: var(--p-primary-500);
}

.ticket-detail-row__value {
    color: var(--text-color);
    text-align: right;
}

.ticket-detail-row--note {
    align-items: flex-start;
}

.ticket-detail-row__note {
    max-width: 65%;
    font-weight: 600;
    font-size: 0.8rem;
    line-height: 1.35;
    word-break: break-word;
}

.ticket-actions {
    display: flex;
    flex-direction: column;
    gap: 0.55rem;
    padding: 0 1.3rem 1.25rem;
}

/* Quick Create Patient Dialog */
.booking-form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 1rem;
}

.booking-form-grid--single {
    grid-template-columns: 1fr !important;
}

.quick-patient-form {
    display: grid;
    gap: 1rem;
}

.quick-patient-actions {
    display: flex;
    justify-content: flex-end;
    gap: 0.6rem;
    padding-top: 0.75rem;
    border-top: 1px solid var(--surface-border);
}

.patient-mode-switcher {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.4rem;
    padding: 0.25rem;
    background: var(--surface-ground);
    border: 1px solid var(--surface-border);
    border-radius: 0.6rem;
}

.patient-mode-switcher__btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    padding: 0.55rem 0.85rem;
    border-radius: 0.45rem;
    border: none;
    background: transparent;
    color: var(--text-secondary-color);
    font-size: 0.84rem;
    font-weight: 700;
    cursor: pointer;
    font-family: inherit;
    transition: all 0.15s ease;
}

.patient-mode-switcher__btn:hover {
    color: var(--text-color);
}

.patient-mode-switcher__btn.is-active {
    background: var(--p-primary-500);
    color: #ffffff;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.2);
}

.dependent-parent-box {
    display: grid;
    gap: 0.5rem;
    padding: 0.85rem 1rem;
    border-radius: 0.65rem;
    border: 1px solid color-mix(in srgb, var(--p-primary-500) 28%, var(--surface-border));
    background: color-mix(in srgb, var(--p-primary-500) 4%, var(--surface-card));
}

.dependent-parent-box__hint {
    margin: 0;
    display: flex;
    align-items: flex-start;
    gap: 0.4rem;
    font-size: 0.76rem;
    font-weight: 600;
    color: var(--p-primary-700);
    line-height: 1.4;
}

.patient-suggestion-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.65rem;
    width: 100%;
    min-width: 0;
}

.patient-suggestion-row__label {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
}

.patient-details-card--booked {
    border-color: rgba(217, 119, 6, 0.45) !important;
    background: rgba(254, 243, 199, 0.28) !important;
}

.already-booked-banner {
    margin-top: 0.65rem;
}

.already-booked-banner__body {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
    width: 100%;
}

.already-booked-banner__copy {
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
    font-size: 0.85rem;
    line-height: 1.45;
}

.already-booked-banner__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
}

.dependent-switch-chip--booked {
    border-color: rgba(217, 119, 6, 0.45) !important;
    background: rgba(254, 243, 199, 0.45) !important;
}

.dependent-switch-chip__badge {
    font-size: 0.7rem;
    font-weight: 700;
    padding: 0.08rem 0.4rem;
    border-radius: 999px;
    background: #fef3c7;
    color: #b45309;
}

@media (max-width: 1024px) {
    .booking-split-layout {
        grid-template-columns: 1fr;
    }

    .booking-summary-column {
        position: static;
    }
}

@media (max-width: 640px) {
    .booking-step {
        padding: 1rem;
    }

    .booking-form-grid,
    .session-grid {
        grid-template-columns: 1fr;
    }

    .date-cards-grid {
        grid-template-columns: repeat(auto-fill, minmax(5.8rem, 1fr));
    }

    .token-grid {
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 0.45rem;
    }

    .patient-mode-switcher {
        grid-template-columns: 1fr;
    }

    .quick-patient-actions {
        flex-direction: column-reverse;
        align-items: stretch;
    }

    .quick-patient-actions :deep(.p-button) {
        width: 100%;
    }
}

.registration-legal-note {
    margin: 0;
    display: flex;
    align-items: flex-start;
    gap: 0.45rem;
    padding: 0.65rem 0.8rem;
    border-radius: 7px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    font-size: 0.78rem;
    line-height: 1.45;
    color: var(--text-secondary-color);
}

.registration-legal-note i {
    color: var(--primary-color);
    margin-top: 0.14rem;
    flex-shrink: 0;
}

.registration-legal-note a {
    color: var(--primary-color);
    font-weight: 700;
    text-decoration: underline;
    text-underline-offset: 2px;
}
</style>
