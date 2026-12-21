<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { echo, echoIsConfigured } from '@laravel/echo-vue';
import AutoComplete from 'primevue/autocomplete';
import Button from 'primevue/button';
import InputNumber from 'primevue/inputnumber';
import Message from 'primevue/message';
import Tag from 'primevue/tag';
import Textarea from 'primevue/textarea';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import PatientController from '@/actions/App/Http/Controllers/Admin/PatientController';
import ImprovementBar from '@/components/ImprovementBar.vue';
import InputError from '@/components/InputError.vue';
import QuickCreatePatientDialog from '@/components/QuickCreatePatientDialog.vue';
import type { QuickCreatedPatient } from '@/components/QuickCreatePatientDialog.vue';
import QuickVisitReasons from '@/components/QuickVisitReasons.vue';
import http from '@/lib/http';
import { getImprovementMeta } from '@/lib/improvement';
import { booking, dashboard } from '@/routes';
import { missedAppointments as missedAppointmentsRoute } from '@/routes/admin';
import {
    all as allMedicineBookingsRoute,
    book as bookMedicineRoute,
} from '@/routes/admin/medicine-bookings';
import { store as storeBookMedicineAction } from '@/routes/admin/medicine-bookings/book';

type ActiveMedicineBookingNotice = {
    id: number;
    status: string;
    statusLabel: string;
    fulfillmentType: string;
    fulfillmentLabel: string;
    improvementPercentage: number | null;
    requestedDays: number | null;
};

type SearchChildPatient = {
    id: number;
    name: string;
    phone: string | null;
    address: string | null;
    delivery_address?: string | null;
    parent_id: number;
    parent_name: string;
    has_prior_appointments: boolean;
    no_show_flagged?: boolean;
    booking_blocked?: boolean;
    booking_blocked_reason?: string | null;
    missed_appointments_count?: number;
    active_medicine_booking?: ActiveMedicineBookingNotice | null;
};

type SearchPatientOption = {
    id: number;
    name: string;
    email?: string | null;
    phone: string | null;
    address: string | null;
    city?: string | null;
    delivery_address?: string | null;
    parent_id: number | null;
    parent_name: string | null;
    has_prior_appointments?: boolean;
    no_show_flagged?: boolean;
    booking_blocked?: boolean;
    booking_blocked_reason?: string | null;
    missed_appointments_count?: number;
    active_medicine_booking?: ActiveMedicineBookingNotice | null;
    children?: SearchChildPatient[];
    label: string;
};

const PRESET_SUPPLY_DAYS = [4, 15, 30] as const;

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Booking Desk', href: booking() },
            { title: 'Book Medicine', href: bookMedicineRoute() },
        ],
    },
});

const selectedPatient = ref<SearchPatientOption | string | null>(null);
const patientSuggestions = ref<SearchPatientOption[]>([]);
const isCustomDays = ref(false);
let isPageActive = true;
let subscribedMedicineChannel = false;

onBeforeUnmount(() => {
    isPageActive = false;

    if (subscribedMedicineChannel) {
        try {
            echo().leave('admin.medicine-bookings');
        } catch {
            // Ignore Echo disconnect cleanup errors
        }
    }
});

const selectedPatientRecord = computed<SearchPatientOption | null>(() => {
    if (
        selectedPatient.value &&
        typeof selectedPatient.value === 'object' &&
        'id' in selectedPatient.value
    ) {
        return selectedPatient.value;
    }

    return null;
});

const selectedPatientActiveMedicine =
    computed<ActiveMedicineBookingNotice | null>(
        () => selectedPatientRecord.value?.active_medicine_booking ?? null,
    );

const form = useForm({
    patient_id: null as number | null,
    fulfillment_type: 'pickup' as 'pickup' | 'courier',
    improvement_percentage: null as number | null,
    requested_days: 15 as number | null,
    delivery_address: '',
    chief_complaint: '',
    complaints: '',
});

const improvementMeta = computed(() =>
    getImprovementMeta(form.improvement_percentage),
);

const refreshSelectedPatientStatus = async (): Promise<void> => {
    const current = selectedPatientRecord.value;

    if (!current) {
        return;
    }

    try {
        const { data } = await http.get<SearchPatientOption[]>(
            PatientController.search().url,
            {
                params: { query: String(current.id) },
            },
        );

        if (!isPageActive || !Array.isArray(data)) {
            return;
        }

        const matched = data.find((item) => item.id === current.id);

        if (matched && selectedPatientRecord.value?.id === current.id) {
            selectedPatient.value = {
                ...current,
                no_show_flagged: Boolean(matched.no_show_flagged),
                booking_blocked: Boolean(matched.booking_blocked),
                booking_blocked_reason: matched.booking_blocked_reason ?? null,
                missed_appointments_count:
                    matched.missed_appointments_count ?? 0,
                active_medicine_booking:
                    matched.active_medicine_booking ?? null,
                children: matched.children ?? current.children ?? [],
            };
        }
    } catch {
        // Keep current selection if background refresh fails
    }
};

if (echoIsConfigured()) {
    try {
        echo()
            .private('admin.medicine-bookings')
            .listen('MedicineBookingUpdated', () => {
                if (!isPageActive) {
                    return;
                }

                void refreshSelectedPatientStatus();
            });
        subscribedMedicineChannel = true;
    } catch {
        subscribedMedicineChannel = false;
    }
}

watch(selectedPatientRecord, (val) => {
    form.clearErrors('patient_id', 'delivery_address');

    if (val) {
        form.patient_id = val.id;
        form.delivery_address = val.delivery_address || val.address || '';
    } else {
        form.patient_id = null;
        form.delivery_address = '';
    }
});

const searchPatients = async (event: { query: string }): Promise<void> => {
    try {
        const { data } = await http.get<SearchPatientOption[]>(
            PatientController.search().url,
            {
                params: { query: event.query },
            },
        );
        patientSuggestions.value = Array.isArray(data) ? data : [];
    } catch {
        patientSuggestions.value = [];
    }
};

const selectDependentForBooking = (child: SearchChildPatient): void => {
    selectedPatient.value = {
        ...child,
        label: `${child.name} (#${child.id}) [Dependent of ${selectedPatientRecord.value?.name ?? child.parent_name}]`,
        children: [],
    };
};

const selectPresetDays = (days: number): void => {
    isCustomDays.value = false;
    form.requested_days = days;
};

const enableCustomDays = (): void => {
    isCustomDays.value = true;
};

// Quick Create Patient Modal (shared with BookAppointment.vue)
const createPatientDialogVisible = ref(false);

const openCreatePatientModal = (): void => {
    createPatientDialogVisible.value = true;
};

const onPatientCreated = (patient: QuickCreatedPatient): void => {
    selectedPatient.value = patient as SearchPatientOption;
    form.patient_id = patient.id;
    form.delivery_address = patient.delivery_address || patient.address || '';
};

watch(
    () => form.improvement_percentage,
    (val) => {
        if (val !== null) {
            form.clearErrors('improvement_percentage');
        }
    },
);

const canSubmit = computed(
    () =>
        Boolean(form.patient_id) &&
        form.improvement_percentage !== null &&
        !selectedPatientActiveMedicine.value &&
        (form.fulfillment_type !== 'courier' ||
            form.delivery_address.trim().length > 0),
);

const submit = (): void => {
    if (!canSubmit.value || form.processing) {
        return;
    }

    form.post(storeBookMedicineAction().url, {
        preserveScroll: true,
        onError: () => {
            void refreshSelectedPatientStatus();
        },
    });
};
</script>

<template>
    <div class="booking-page">
        <Head title="Book Medicine" />

        <form class="booking-split-layout" @submit.prevent="submit">
            <!-- Left Column: Guided 4-Step Admin Medicine Booking Form -->
            <section class="page-card booking-form-card">
                <!-- Step 1: Select Patient -->
                <div class="booking-step">
                    <div class="step-header-row">
                        <div class="step-heading">
                            <span class="step-badge">1</span>
                            <div>
                                <h3 class="step-title">Select Patient</h3>
                                <p class="step-sub">
                                    Search existing patients or dependents by
                                    name, phone, email, or ID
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
                                        v-if="option.booking_blocked"
                                        value="Account Blocked"
                                        severity="danger"
                                        class="book-tag"
                                    />
                                    <Tag
                                        v-else-if="option.no_show_flagged"
                                        value="Red Flag"
                                        severity="danger"
                                        class="book-tag"
                                    />
                                    <Tag
                                        v-if="option.active_medicine_booking"
                                        :value="`Active Request · #MB-${option.active_medicine_booking.id}`"
                                        severity="warn"
                                        class="book-tag"
                                    />
                                </div>
                            </template>
                        </AutoComplete>
                        <InputError :message="form.errors.patient_id" />
                    </div>

                    <!-- Selected Patient Card -->
                    <div
                        v-if="selectedPatientRecord"
                        class="patient-details-card"
                        :class="{
                            'patient-details-card--booked': Boolean(
                                selectedPatientActiveMedicine,
                            ),
                        }"
                    >
                        <div class="patient-details-header">
                            <div class="patient-details-header__left">
                                <i class="pi pi-verified"></i>
                                <strong>{{ selectedPatientRecord.name }}</strong>
                                <span class="patient-id-pill">
                                    #{{ selectedPatientRecord.id }}
                                </span>
                                <Tag
                                    v-if="selectedPatientRecord.parent_name"
                                    :value="`Dependent of ${selectedPatientRecord.parent_name}`"
                                    severity="info"
                                    class="book-tag"
                                />
                                <Tag
                                    v-if="selectedPatientRecord.booking_blocked"
                                    value="Online Account Blocked"
                                    severity="danger"
                                    class="book-tag"
                                />
                                <Tag
                                    v-if="selectedPatientRecord.no_show_flagged"
                                    value="Red Flag"
                                    severity="danger"
                                    class="book-tag"
                                />
                                <Tag
                                    v-if="selectedPatientActiveMedicine"
                                    :value="`Active · #MB-${selectedPatientActiveMedicine.id}`"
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
                            <span v-if="selectedPatientRecord.phone">
                                <i class="pi pi-phone"></i>
                                {{ selectedPatientRecord.phone }}
                            </span>
                            <span v-if="selectedPatientRecord.email">
                                <i class="pi pi-envelope"></i>
                                {{ selectedPatientRecord.email }}
                            </span>
                            <span
                                v-if="
                                    selectedPatientRecord.city ||
                                    selectedPatientRecord.address
                                "
                            >
                                <i class="pi pi-map-marker"></i>
                                {{
                                    selectedPatientRecord.city ||
                                    selectedPatientRecord.address
                                }}
                            </span>
                        </div>

                        <Message
                            v-if="
                                selectedPatientRecord.booking_blocked ||
                                selectedPatientRecord.no_show_flagged
                            "
                            severity="error"
                            :closable="false"
                            class="already-booked-banner"
                        >
                            <div class="already-booked-banner__body">
                                <div class="already-booked-banner__copy">
                                    <strong>
                                        {{
                                            selectedPatientRecord.booking_blocked
                                                ? 'Online Booking Blocked (Full Family Account) — Desk Booking Allowed'
                                                : 'No-Show Red Flag Alert'
                                        }}
                                    </strong>
                                    <span>
                                        <template
                                            v-if="
                                                (selectedPatientRecord.missed_appointments_count ??
                                                    0) > 0
                                            "
                                        >
                                            <strong>
                                                {{
                                                    selectedPatientRecord.missed_appointments_count
                                                }}
                                                missed
                                                {{
                                                    selectedPatientRecord.missed_appointments_count ===
                                                    1
                                                        ? 'appointment'
                                                        : 'appointments'
                                                }}
                                            </strong>
                                            recorded for this patient.
                                        </template>
                                        <template
                                            v-if="
                                                selectedPatientRecord.booking_blocked_reason
                                            "
                                        >
                                            {{
                                                selectedPatientRecord.booking_blocked_reason
                                            }}
                                        </template>
                                        <template
                                            v-else-if="
                                                selectedPatientRecord.booking_blocked
                                            "
                                        >
                                            Self-booking is restricted online
                                            for this family account, but clinic
                                            staff can still create a medicine
                                            booking here after confirming.
                                        </template>
                                        <template v-else>
                                            This patient is marked with a Red
                                            Badge for previous missed visits.
                                            Please confirm before placing a
                                            medicine booking.
                                        </template>
                                    </span>
                                </div>
                                <div class="already-booked-banner__actions">
                                    <Button
                                        type="button"
                                        label="Missed Log"
                                        icon="pi pi-user-minus"
                                        size="small"
                                        severity="danger"
                                        outlined
                                        class="admin-book-btn"
                                        @click="
                                            router.visit(
                                                missedAppointmentsRoute({
                                                    query: {
                                                        tab: 'patients',
                                                        search: selectedPatientRecord.name,
                                                    },
                                                }).url,
                                            )
                                        "
                                    />
                                </div>
                            </div>
                        </Message>

                        <Message
                            v-if="selectedPatientActiveMedicine"
                            severity="warn"
                            :closable="false"
                            class="already-booked-banner"
                        >
                            <div class="already-booked-banner__body">
                                <div class="already-booked-banner__copy">
                                    <strong>
                                        Active Medicine Request Exists
                                    </strong>
                                    <span>
                                        <strong>
                                            {{ selectedPatientRecord.name }}
                                        </strong>
                                        already has an active medicine request (
                                        <strong>
                                            #MB-{{
                                                selectedPatientActiveMedicine.id
                                            }}
                                        </strong>
                                        ·
                                        {{
                                            selectedPatientActiveMedicine.statusLabel
                                        }}). Complete or cancel it before
                                        creating another.
                                    </span>
                                </div>
                                <div class="already-booked-banner__actions">
                                    <Button
                                        type="button"
                                        label="Open in Booking Desk"
                                        icon="pi pi-desktop"
                                        size="small"
                                        severity="secondary"
                                        outlined
                                        class="admin-book-btn"
                                        @click="
                                            router.visit(
                                                booking({
                                                    query: {
                                                        tab: 'medicines',
                                                        selected:
                                                            selectedPatientActiveMedicine.id,
                                                    },
                                                }).url,
                                            )
                                        "
                                    />
                                    <Button
                                        type="button"
                                        label="All Medicine Bookings"
                                        icon="pi pi-list"
                                        size="small"
                                        severity="secondary"
                                        outlined
                                        class="admin-book-btn"
                                        @click="
                                            router.visit(
                                                allMedicineBookingsRoute().url,
                                            )
                                        "
                                    />
                                </div>
                            </div>
                        </Message>

                        <div
                            v-if="selectedPatientRecord.children?.length"
                            class="patient-dependents-switcher"
                        >
                            <span class="patient-dependents-switcher__label">
                                Switch to a dependent:
                            </span>
                            <div class="patient-dependents-switcher__chips">
                                <button
                                    v-for="child in selectedPatientRecord.children"
                                    :key="child.id"
                                    type="button"
                                    class="dependent-switch-chip"
                                    :class="{
                                        'dependent-switch-chip--booked':
                                            Boolean(
                                                child.active_medicine_booking,
                                            ),
                                    }"
                                    @click="selectDependentForBooking(child)"
                                >
                                    <i class="pi pi-user"></i>
                                    {{ child.name }} (#{{ child.id }})
                                    <span
                                        v-if="child.active_medicine_booking"
                                        class="dependent-switch-chip__badge"
                                    >
                                        Active · #MB-{{
                                            child.active_medicine_booking.id
                                        }}
                                    </span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Step 2: Delivery Mode -->
                <div class="booking-step">
                    <div class="step-heading">
                        <span class="step-badge">2</span>
                        <div>
                            <h3 class="step-title">Pickup or Courier</h3>
                            <p class="step-sub">
                                Choose whether the patient will collect at the
                                clinic or needs courier dispatch
                            </p>
                        </div>
                    </div>

                    <div class="session-grid">
                        <button
                            type="button"
                            class="session-card"
                            :class="{
                                'session-card--selected':
                                    form.fulfillment_type === 'pickup',
                            }"
                            @click="form.fulfillment_type = 'pickup'"
                        >
                            <div class="session-card__top">
                                <div class="session-card__title">
                                    <span class="session-icon-box pickup">
                                        <i class="pi pi-shopping-bag"></i>
                                    </span>
                                    <div>
                                        <strong>Clinic Pickup</strong>
                                        <p class="session-card__copy">
                                            Collect from pharmacy counter
                                        </p>
                                    </div>
                                </div>
                                <Tag
                                    v-if="form.fulfillment_type === 'pickup'"
                                    value="Selected"
                                    severity="success"
                                    rounded
                                />
                            </div>
                        </button>

                        <button
                            type="button"
                            class="session-card"
                            :class="{
                                'session-card--selected':
                                    form.fulfillment_type === 'courier',
                            }"
                            @click="form.fulfillment_type = 'courier'"
                        >
                            <div class="session-card__top">
                                <div class="session-card__title">
                                    <span class="session-icon-box courier">
                                        <i class="pi pi-truck"></i>
                                    </span>
                                    <div>
                                        <strong>Courier Delivery</strong>
                                        <p class="session-card__copy">
                                            Pack &amp; ship to patient address
                                        </p>
                                    </div>
                                </div>
                                <Tag
                                    v-if="form.fulfillment_type === 'courier'"
                                    value="Selected"
                                    severity="info"
                                    rounded
                                />
                            </div>
                        </button>
                    </div>
                    <InputError :message="form.errors.fulfillment_type" />

                    <div
                        v-if="form.fulfillment_type === 'courier'"
                        class="field"
                    >
                        <label for="bm_delivery_address" class="field-label">
                            Courier Delivery Address *
                        </label>
                        <Textarea
                            id="bm_delivery_address"
                            v-model="form.delivery_address"
                            rows="2"
                            fluid
                            :invalid="!!form.errors.delivery_address"
                            placeholder="House / flat no, street, landmark, city, pincode..."
                        />
                        <InputError :message="form.errors.delivery_address" />
                    </div>
                </div>

                <!-- Step 3: Feeling Better & Supply Duration -->
                <div class="booking-step">
                    <div class="step-heading">
                        <span class="step-badge">3</span>
                        <div>
                            <h3 class="step-title">
                                Progress &amp; Supply Duration
                            </h3>
                            <p class="step-sub">
                                Record how much better the patient feels and how
                                many days of medicine they need
                            </p>
                        </div>
                    </div>

                    <ImprovementBar
                        v-model="form.improvement_percentage"
                        variant="admin"
                        label="Patient Relief Percentage (%)"
                        subtitle="Required — slide or tap how much relief the patient reports"
                        input-id="admin_book_medicine_improvement"
                        required
                        :invalid="Boolean(form.errors.improvement_percentage)"
                    />
                    <InputError :message="form.errors.improvement_percentage" />

                    <div class="field">
                        <label class="field-label">Supply Duration</label>
                        <div class="duration-pills-grid">
                            <button
                                v-for="days in PRESET_SUPPLY_DAYS"
                                :key="days"
                                type="button"
                                class="duration-pill"
                                :class="{
                                    'duration-pill--selected':
                                        !isCustomDays &&
                                        form.requested_days === days,
                                }"
                                @click="selectPresetDays(days)"
                            >
                                <strong>{{ days }} Days</strong>
                                <span>
                                    {{
                                        days === 4
                                            ? 'Short trial'
                                            : days === 15
                                              ? 'Standard'
                                              : 'Full month'
                                    }}
                                </span>
                            </button>

                            <button
                                type="button"
                                class="duration-pill"
                                :class="{
                                    'duration-pill--selected': isCustomDays,
                                }"
                                @click="enableCustomDays"
                            >
                                <strong>Custom</strong>
                                <span>Any days</span>
                            </button>
                        </div>

                        <div v-if="isCustomDays" class="custom-days-wrap">
                            <InputNumber
                                input-id="bm_custom_days"
                                v-model="form.requested_days"
                                :min="1"
                                :max="365"
                                suffix=" days"
                                placeholder="Enter number of days"
                                fluid
                            />
                        </div>
                        <InputError :message="form.errors.requested_days" />
                    </div>
                </div>

                <!-- Step 4: Chief Complaint & New Complaints (Optional) -->
                <div class="booking-step booking-step--last">
                    <div class="step-heading">
                        <span class="step-badge">4</span>
                        <div>
                            <h3 class="step-title">
                                Chief Complaint &amp; New Complaints
                                <span class="optional-tag">Optional</span>
                            </h3>
                            <p class="step-sub">
                                Record the chief complaint or tap symptom groups
                                for any new symptoms (leave blank for standard
                                repeat medicine)
                            </p>
                        </div>
                    </div>

                    <div class="field">
                        <label for="bm_chief_complaint" class="field-label">
                            Chief Complaint
                        </label>
                        <Textarea
                            id="bm_chief_complaint"
                            v-model="form.chief_complaint"
                            rows="3"
                            fluid
                            :invalid="!!form.errors.chief_complaint"
                            placeholder="Enter chief complaint..."
                        />
                        <InputError :message="form.errors.chief_complaint" />
                    </div>

                    <div class="field">
                        <label class="field-label">
                            New Complaints / Quick Symptoms
                        </label>
                        <QuickVisitReasons
                            v-model="form.complaints"
                            variant="admin"
                            :invalid="!!form.errors.complaints"
                            placeholder="Add new complaints or leave blank for repeat ongoing medicine..."
                        />
                        <InputError :message="form.errors.complaints" />
                    </div>
                </div>
            </section>

            <!-- Right Column: Sticky Ticket Summary (Matches BookAppointment.vue) -->
            <aside class="booking-summary-column">
                <section class="page-card summary-ticket-card">
                    <div
                        class="ticket-hero"
                        :class="{
                            'ticket-hero--courier':
                                form.fulfillment_type === 'courier',
                        }"
                    >
                        <div class="ticket-hero__top">
                            <span class="ticket-hero__eyebrow">
                                Medicine Request
                            </span>
                            <span class="ticket-hero__pill">
                                {{
                                    form.fulfillment_type === 'courier'
                                        ? 'Courier'
                                        : 'Clinic Pickup'
                                }}
                            </span>
                        </div>
                        <div class="ticket-hero__token">
                            {{
                                form.requested_days
                                    ? `${form.requested_days} Days Supply`
                                    : 'Flexible Supply'
                            }}
                        </div>
                        <div class="ticket-hero__sub">
                            Queued in Booking Desk → Medicine Requests
                        </div>
                    </div>

                    <div class="ticket-perforation" aria-hidden="true"></div>

                    <div class="ticket-details-list">
                        <div class="ticket-detail-row">
                            <span class="ticket-detail-row__label">
                                <i class="pi pi-user"></i> Patient
                            </span>
                            <strong class="ticket-detail-row__value">
                                {{
                                    selectedPatientRecord?.name ||
                                    'Not selected'
                                }}
                            </strong>
                        </div>

                        <div class="ticket-detail-row">
                            <span class="ticket-detail-row__label">
                                <i
                                    :class="
                                        form.fulfillment_type === 'courier'
                                            ? 'pi pi-truck'
                                            : 'pi pi-shopping-bag'
                                    "
                                ></i>
                                Delivery
                            </span>
                            <strong class="ticket-detail-row__value">
                                {{
                                    form.fulfillment_type === 'courier'
                                        ? 'Courier Delivery'
                                        : 'Clinic Pickup'
                                }}
                            </strong>
                        </div>

                        <div class="ticket-detail-row">
                            <span class="ticket-detail-row__label">
                                <i class="pi pi-chart-line"></i> Patient
                                Relief
                            </span>
                            <strong
                                v-if="
                                    form.improvement_percentage !== null &&
                                    improvementMeta
                                "
                                class="ticket-detail-row__value"
                                :style="{ color: improvementMeta.text }"
                            >
                                {{ form.improvement_percentage }}% ·
                                {{ improvementMeta.label }}
                            </strong>
                            <strong
                                v-else
                                class="ticket-detail-row__value"
                                style="color: var(--p-amber-600)"
                            >
                                Select % (Required)
                            </strong>
                        </div>

                        <div
                            v-if="
                                form.fulfillment_type === 'courier' &&
                                form.delivery_address.trim()
                            "
                            class="ticket-detail-row ticket-detail-row--note"
                        >
                            <span class="ticket-detail-row__label">
                                <i class="pi pi-map-marker"></i> Address
                            </span>
                            <strong
                                class="ticket-detail-row__value ticket-detail-row__note"
                            >
                                {{ form.delivery_address.trim() }}
                            </strong>
                        </div>

                        <div
                            v-if="form.chief_complaint.trim()"
                            class="ticket-detail-row ticket-detail-row--note"
                        >
                            <span class="ticket-detail-row__label">
                                <i class="pi pi-info-circle"></i> Chief
                                Complaint
                            </span>
                            <strong
                                class="ticket-detail-row__value ticket-detail-row__note"
                            >
                                {{ form.chief_complaint.trim() }}
                            </strong>
                        </div>

                        <div
                            v-if="form.complaints.trim()"
                            class="ticket-detail-row ticket-detail-row--note"
                        >
                            <span class="ticket-detail-row__label">
                                <i class="pi pi-comment"></i> Complaints
                            </span>
                            <strong
                                class="ticket-detail-row__value ticket-detail-row__note"
                            >
                                {{ form.complaints.trim() }}
                            </strong>
                        </div>
                    </div>

                    <div class="ticket-actions">
                        <Message
                            v-if="form.errors.patient_id"
                            severity="error"
                            :closable="false"
                        >
                            {{ form.errors.patient_id }}
                        </Message>

                        <Button
                            type="submit"
                            :label="
                                selectedPatientActiveMedicine
                                    ? 'Active Request Exists'
                                    : 'Book Medicine Request'
                            "
                            :icon="
                                selectedPatientActiveMedicine
                                    ? 'pi pi-ban'
                                    : 'pi pi-check-circle'
                            "
                            :severity="
                                selectedPatientActiveMedicine
                                    ? 'warn'
                                    : undefined
                            "
                            class="w-full"
                            :loading="form.processing"
                            :disabled="!canSubmit"
                        />

                        <Button
                            type="button"
                            label="Open Medicine Requests"
                            icon="pi pi-arrow-left"
                            severity="secondary"
                            outlined
                            class="w-full"
                            @click="
                                router.visit(
                                    booking({ query: { tab: 'medicines' } })
                                        .url,
                                )
                            "
                        />
                    </div>
                </section>
            </aside>
        </form>

        <!-- Quick Create Patient Dialog (Shared with BookAppointment.vue) -->
        <QuickCreatePatientDialog
            v-model:visible="createPatientDialogVisible"
            @created="onPatientCreated"
        />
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

.patient-suggestion-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.65rem;
    width: 100%;
}

.patient-suggestion-row__label {
    font-size: 0.88rem;
}

/* Selected Patient Card */
.patient-details-card {
    padding: 0.9rem 1rem;
    border-radius: 10px;
    background: color-mix(
        in srgb,
        var(--p-primary-500) 6%,
        var(--surface-card)
    );
    border: 1px solid
        color-mix(in srgb, var(--p-primary-500) 24%, var(--surface-border));
    display: flex;
    flex-direction: column;
    gap: 0.55rem;
}

.patient-details-card--booked {
    background: color-mix(in srgb, var(--p-amber-500) 6%, var(--surface-card));
    border-color: color-mix(
        in srgb,
        var(--p-amber-500) 32%,
        var(--surface-border)
    );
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

.already-booked-banner__body {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
}

.already-booked-banner__copy {
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
    font-size: 0.82rem;
    line-height: 1.45;
}

.already-booked-banner__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.45rem;
}

.patient-dependents-switcher {
    padding-top: 0.6rem;
    border-top: 1px dashed
        color-mix(in srgb, var(--p-primary-500) 25%, var(--surface-border));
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
    border: 1px solid
        color-mix(in srgb, var(--p-primary-500) 35%, var(--surface-border));
    cursor: pointer;
    transition: all 0.15s ease;
}

.dependent-switch-chip:hover {
    background: var(--p-primary-500);
    border-color: var(--p-primary-500);
    color: #ffffff;
}

.dependent-switch-chip--booked {
    border-color: color-mix(in srgb, var(--p-amber-500) 45%, var(--surface-border));
    color: var(--p-amber-700);
}

.dependent-switch-chip__badge {
    font-size: 0.68rem;
    padding: 0.08rem 0.4rem;
    border-radius: 999px;
    background: color-mix(in srgb, var(--p-amber-500) 16%, transparent);
}

/* Delivery Mode Cards (Matches Session Cards) */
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

.session-card:hover {
    border-color: var(--p-primary-400);
    transform: translateY(-1px);
}

.session-card--selected {
    border-color: var(--p-primary-500);
    background: color-mix(
        in srgb,
        var(--p-primary-500) 8%,
        var(--surface-card)
    );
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

.session-icon-box.pickup {
    background: rgba(16, 185, 129, 0.14);
    color: #059669;
}

.session-icon-box.courier {
    background: rgba(14, 165, 233, 0.14);
    color: #0284c7;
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

/* Supply Duration Pills */
.duration-pills-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 0.6rem;
}

.duration-pill {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.15rem;
    padding: 0.7rem 0.5rem;
    border-radius: 10px;
    border: 1.5px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-color);
    font-family: inherit;
    cursor: pointer;
    transition: all 0.15s ease;
}

.duration-pill strong {
    font-size: 0.92rem;
    font-weight: 800;
}

.duration-pill span {
    font-size: 0.72rem;
    color: var(--text-color-secondary);
}

.duration-pill:hover {
    border-color: var(--p-primary-400);
}

.duration-pill--selected {
    border-color: var(--p-primary-500);
    background: var(--p-primary-500);
    color: #ffffff;
    box-shadow: 0 4px 10px -6px
        color-mix(in srgb, var(--p-primary-500) 70%, transparent);
}

.duration-pill--selected span {
    color: rgba(255, 255, 255, 0.88);
}

.custom-days-wrap {
    margin-top: 0.35rem;
    max-width: 14rem;
}

/* Sticky Ticket Summary (Matches BookAppointment.vue) */
.booking-summary-column {
    position: sticky;
    top: 1.5rem;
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

.ticket-hero--courier {
    background: linear-gradient(135deg, #0369a1 0%, #0284c7 55%, #0d9488 100%);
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

    .session-grid {
        grid-template-columns: 1fr;
    }

    .duration-pills-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
</style>
