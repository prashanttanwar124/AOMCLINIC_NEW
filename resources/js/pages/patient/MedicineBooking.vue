<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import Button from 'primevue/button';
import InputNumber from 'primevue/inputnumber';
import Select from 'primevue/select';
import Textarea from 'primevue/textarea';
import { useToast } from 'primevue/usetoast';
import { computed, onUnmounted, reactive, ref, watch } from 'vue';
import ImprovementBar from '@/components/ImprovementBar.vue';
import InputError from '@/components/InputError.vue';
import QuickVisitReasons from '@/components/QuickVisitReasons.vue';
import http, { extractErrors, pushToast } from '@/lib/http';
import { getImprovementMeta } from '@/lib/improvement';
import { dashboard } from '@/routes/patient';
import {
    bookings as myMedicineBookings,
    index as bookMedicine,
    store as storeMedicineBooking,
} from '@/routes/patient/medicines';

type ActiveBookingSummary = {
    id: number;
    status: string;
    statusLabel: string;
    fulfillmentType: string;
    fulfillmentLabel: string;
    improvementPercentage: number | null;
    requestedDays: number | null;
};

type BookablePatient = {
    id: number;
    name: string;
    shortName: string;
    hasPriorHistory: boolean;
    defaultAddress: string;
    activeBooking: ActiveBookingSummary | null;
    bookingBlocked?: boolean;
    bookingBlockedReason?: string | null;
};

const props = defineProps<{
    bookablePatients: BookablePatient[];
    defaultPatientId: number;
    activeBookingsCount: number;
    totalBookingsCount: number;
    familyChannelToken: string;
    accountBookingBlocked?: boolean;
    accountBookingBlockedReason?: string | null;
}>();

defineOptions({
    layout: {
        title: 'Book Medicine',
    },
});

const toast = useToast();
let isPageActive = true;

onUnmounted(() => {
    isPageActive = false;
});

const DAY_PRESETS = [4, 15, 30] as const;

const readPrefillParams = (): {
    memberId: number | null;
    mode: 'pickup' | 'courier' | null;
    days: number | null;
} => {
    if (typeof window === 'undefined') {
        return { memberId: null, mode: null, days: null };
    }

    const params = new URLSearchParams(window.location.search);
    const memberRaw = Number(params.get('member'));
    const modeRaw = params.get('mode');
    const daysRaw = Number(params.get('days'));

    return {
        memberId:
            Number.isInteger(memberRaw) &&
            props.bookablePatients.some((p) => p.id === memberRaw)
                ? memberRaw
                : null,
        mode: modeRaw === 'courier' || modeRaw === 'pickup' ? modeRaw : null,
        days:
            Number.isInteger(daysRaw) && daysRaw >= 1 && daysRaw <= 180
                ? daysRaw
                : null,
    };
};

const prefill = readPrefillParams();

const initialPatient =
    props.bookablePatients.find(
        (p) => p.id === (prefill.memberId ?? props.defaultPatientId),
    ) ??
    props.bookablePatients[0] ??
    null;

const initialDays = prefill.days ?? 15;

const form = reactive({
    patient_id: initialPatient?.id ?? props.defaultPatientId,
    fulfillment_type: (prefill.mode ?? 'pickup') as 'pickup' | 'courier',
    improvement_percentage: null as number | null,
    delivery_address: initialPatient?.defaultAddress ?? '',
    requested_days: initialDays as number | null,
    complaints: '',
    errors: {} as Record<string, string>,
    processing: false,
});

const useCustomDays = ref(
    !DAY_PRESETS.includes(initialDays as (typeof DAY_PRESETS)[number]),
);

const hasMultiplePatients = computed(() => props.bookablePatients.length > 1);

const selectedPatient = computed<BookablePatient | null>(
    () =>
        props.bookablePatients.find((p) => p.id === form.patient_id) ??
        props.bookablePatients[0] ??
        null,
);

const selectedPatientActiveBooking = computed<ActiveBookingSummary | null>(
    () => selectedPatient.value?.activeBooking ?? null,
);

const isAccountBookingBlocked = computed<boolean>(() =>
    Boolean(
        props.accountBookingBlocked || selectedPatient.value?.bookingBlocked,
    ),
);

const accountBlockedReason = computed<string>(
    () =>
        selectedPatient.value?.bookingBlockedReason?.trim() ||
        props.accountBookingBlockedReason?.trim() ||
        'Online appointment and medicine booking is currently restricted for your family account. Please contact the clinic reception for assistance.',
);

const hasOtherOpenMember = computed(() =>
    props.bookablePatients.some(
        (p) => p.id !== form.patient_id && !p.activeBooking,
    ),
);

const improvementPreviewMeta = computed(() =>
    getImprovementMeta(form.improvement_percentage),
);

const getInitials = (name: string): string =>
    name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part.charAt(0).toUpperCase())
        .join('') || 'PT';

const memberActiveStatusText = (active: ActiveBookingSummary): string => {
    if (active.status === 'pending') {
        return 'Pending review';
    }

    if (active.status === 'ready') {
        return active.fulfillmentType === 'courier'
            ? 'Packing courier'
            : 'Ready at counter';
    }

    if (active.status === 'dispatched') {
        return 'Dispatched';
    }

    return active.statusLabel;
};

const activeAlertIcon = (status: string): string => {
    if (status === 'ready') {
        return 'pi pi-box';
    }

    if (status === 'dispatched') {
        return 'pi pi-send';
    }

    return 'pi pi-clock';
};

watch(
    () => form.patient_id,
    (newPatientId) => {
        const member = props.bookablePatients.find(
            (p) => p.id === newPatientId,
        );

        if (!member) {
            return;
        }

        form.delivery_address = member.defaultAddress;
        delete form.errors.patient_id;
    },
);

const selectDayPreset = (days: number): void => {
    useCustomDays.value = false;
    form.requested_days = days;
};

const enableCustomDays = (): void => {
    useCustomDays.value = true;
};

watch(
    () => form.improvement_percentage,
    (value) => {
        if (value !== null) {
            delete form.errors.improvement_percentage;
        }
    },
);

const canSubmit = computed(() => {
    if (
        form.processing ||
        !form.patient_id ||
        isAccountBookingBlocked.value ||
        selectedPatientActiveBooking.value ||
        form.improvement_percentage === null
    ) {
        return false;
    }

    if (form.fulfillment_type === 'courier') {
        return form.delivery_address.trim().length > 0;
    }

    return true;
});

const submit = async (): Promise<void> => {
    if (!canSubmit.value) {
        return;
    }

    form.processing = true;
    form.errors = {};

    try {
        const { data } = await http.post(storeMedicineBooking().url, {
            patient_id: form.patient_id,
            fulfillment_type: form.fulfillment_type,
            improvement_percentage: form.improvement_percentage,
            delivery_address:
                form.fulfillment_type === 'courier'
                    ? form.delivery_address.trim()
                    : null,
            requested_days: form.requested_days,
            complaints: form.complaints.trim() || null,
        });

        pushToast(toast, data.toast);
        router.visit(myMedicineBookings({ query: { filter: 'active' } }).url);
    } catch (error) {
        form.errors = extractErrors(error);
        const firstError = Object.values(form.errors)[0];

        if (firstError) {
            pushToast(toast, {
                type: 'warning',
                message: firstError,
            });
        }
    } finally {
        form.processing = false;
    }
};

useEcho(
    `patient.medicine-bookings.${props.familyChannelToken}`,
    'MedicineBookingUpdated',
    () => {
        if (!isPageActive) {
            return;
        }

        router.reload({
            only: [
                'bookablePatients',
                'activeBookingsCount',
                'totalBookingsCount',
            ],
        });
    },
);

const stepNumber = (base: number): number =>
    hasMultiplePatients.value ? base : base - 1;
</script>

<template>
    <div
        class="medicine-booking-page"
        :class="{ 'has-mobile-confirm-bar': !selectedPatientActiveBooking }"
    >
        <Head title="Book Medicine" />

        <!-- Compact Page Header + 2-Page Switcher -->
        <header class="medicine-hero-bar">
            <h1 class="care-page-header__title">Book Medicine</h1>

            <nav
                class="medicine-segmented-switcher"
                aria-label="Medicine pages"
            >
                <Link
                    :href="bookMedicine()"
                    class="segmented-tab is-active"
                    aria-current="page"
                >
                    <i class="pi pi-plus-circle"></i>
                    <span>Book Medicine</span>
                </Link>

                <Link :href="myMedicineBookings()" class="segmented-tab">
                    <i class="pi pi-list-check"></i>
                    <span>My Bookings</span>
                    <span
                        v-if="activeBookingsCount > 0 || totalBookingsCount > 0"
                        class="segmented-tab__badge"
                        :class="{ 'is-live': activeBookingsCount > 0 }"
                    >
                        <span
                            v-if="activeBookingsCount > 0"
                            class="segmented-tab__dot"
                        ></span>
                        {{
                            activeBookingsCount > 0
                                ? `${activeBookingsCount} active`
                                : totalBookingsCount
                        }}
                    </span>
                </Link>
            </nav>
        </header>

        <!-- Exact same rose alert banner as patient Book Appointment -->
        <section
            v-if="isAccountBookingBlocked"
            class="care-alert-banner care-alert-banner--rose"
            role="alert"
            aria-live="polite"
        >
            <div class="care-alert-banner__lead">
                <span class="care-alert-banner__icon" aria-hidden="true">
                    <i class="pi pi-ban"></i>
                </span>
                <div class="care-alert-banner__copy">
                    <span class="care-alert-banner__eyebrow">
                        Online Booking Restricted
                    </span>
                    <strong class="care-alert-banner__title">
                        Online appointment &amp; medicine booking is disabled
                        for your family account
                    </strong>
                    <p class="care-alert-banner__text">
                        {{ accountBlockedReason }}
                    </p>
                </div>
            </div>
        </section>

        <form
            class="booking-split-layout"
            :class="{
                'booking-split-layout--single': Boolean(
                    selectedPatientActiveBooking,
                ),
            }"
            @submit.prevent="submit"
        >
            <!-- Left Column: Guided Medicine Booking Card -->
            <section class="care-card booking-form-card">
                <!-- Step 1: Member selector (only when family members exist) -->
                <div
                    v-if="hasMultiplePatients"
                    class="booking-step"
                    :class="{
                        'booking-step--compact': Boolean(
                            selectedPatientActiveBooking,
                        ),
                    }"
                >
                    <div class="step-heading">
                        <span class="step-badge">1</span>
                        <h3 class="step-title">Booking For</h3>
                    </div>

                    <Select
                        v-model="form.patient_id"
                        :options="bookablePatients"
                        option-label="name"
                        option-value="id"
                        placeholder="Select family member"
                        :invalid="Boolean(form.errors.patient_id)"
                        append-to="self"
                        fluid
                        class="patient-select"
                        aria-label="Select family member"
                    >
                        <template #value>
                            <div
                                v-if="selectedPatient"
                                class="patient-select-item"
                            >
                                <span class="patient-select-item__avatar">
                                    {{ getInitials(selectedPatient.shortName) }}
                                </span>
                                <span class="patient-select-item__name">
                                    {{ selectedPatient.name }}
                                </span>
                                <span
                                    class="patient-select-item__status"
                                    :class="
                                        selectedPatient.bookingBlocked ||
                                        isAccountBookingBlocked
                                            ? 'is-blocked'
                                            : selectedPatient.activeBooking
                                              ? 'is-booked'
                                              : 'is-open'
                                    "
                                >
                                    {{
                                        selectedPatient.bookingBlocked ||
                                        isAccountBookingBlocked
                                            ? 'Restricted'
                                            : selectedPatient.activeBooking
                                              ? memberActiveStatusText(
                                                    selectedPatient.activeBooking,
                                                )
                                              : 'Available'
                                    }}
                                </span>
                            </div>
                            <span v-else class="patient-select-placeholder">
                                Select family member
                            </span>
                        </template>

                        <template #option="{ option }">
                            <div class="patient-select-item">
                                <span class="patient-select-item__avatar">
                                    {{ getInitials(option.shortName) }}
                                </span>
                                <span class="patient-select-item__name">
                                    {{ option.name }}
                                </span>
                                <span
                                    class="patient-select-item__status"
                                    :class="
                                        option.bookingBlocked ||
                                        isAccountBookingBlocked
                                            ? 'is-blocked'
                                            : option.activeBooking
                                              ? 'is-booked'
                                              : 'is-open'
                                    "
                                >
                                    {{
                                        option.bookingBlocked ||
                                        isAccountBookingBlocked
                                            ? 'Restricted'
                                            : option.activeBooking
                                              ? memberActiveStatusText(
                                                    option.activeBooking,
                                                )
                                              : 'Available'
                                    }}
                                </span>
                            </div>
                        </template>
                    </Select>
                    <InputError :message="form.errors.patient_id" />
                </div>

                <!-- Calm Active Order State (replaces Steps 2 & 3 when selected member already has an active request) -->
                <div
                    v-if="selectedPatientActiveBooking"
                    class="active-order-panel"
                    role="status"
                    aria-live="polite"
                >
                    <div class="active-order-panel__top">
                        <span class="active-order-panel__icon">
                            <i
                                :class="
                                    activeAlertIcon(
                                        selectedPatientActiveBooking.status,
                                    )
                                "
                            ></i>
                        </span>
                        <div class="active-order-panel__copy">
                            <div class="active-order-panel__badges">
                                <span class="active-order-panel__id">
                                    Order #MB-{{
                                        selectedPatientActiveBooking.id
                                    }}
                                </span>
                                <span class="active-order-panel__status">
                                    {{
                                        memberActiveStatusText(
                                            selectedPatientActiveBooking,
                                        )
                                    }}
                                </span>
                            </div>
                            <strong class="active-order-panel__title">
                                {{ selectedPatient?.shortName }} already has an
                                active request
                            </strong>
                            <p class="active-order-panel__meta">
                                {{
                                    selectedPatientActiveBooking.fulfillmentLabel
                                }}
                                <template
                                    v-if="
                                        selectedPatientActiveBooking.requestedDays
                                    "
                                >
                                    ·
                                    {{
                                        selectedPatientActiveBooking.requestedDays
                                    }}
                                    days
                                </template>
                                <template
                                    v-if="
                                        selectedPatientActiveBooking.improvementPercentage !==
                                        null
                                    "
                                >
                                    ·
                                    {{
                                        selectedPatientActiveBooking.improvementPercentage
                                    }}% better
                                </template>
                            </p>
                        </div>
                    </div>

                    <div class="active-order-panel__actions">
                        <Link
                            :href="
                                myMedicineBookings({
                                    query: {
                                        member:
                                            selectedPatient?.id ?? undefined,
                                        filter: 'active',
                                    },
                                })
                            "
                            class="active-order-panel__cta"
                        >
                            <span>Track Order</span>
                            <i class="pi pi-arrow-right"></i>
                        </Link>
                        <span
                            v-if="hasOtherOpenMember"
                            class="active-order-panel__hint"
                        >
                            Or select another member above to book.
                        </span>
                    </div>
                </div>

                <!-- Steps 2 & 3: Only shown when selected member can place a new booking -->
                <template v-else>
                    <!-- Step 2: Delivery Mode -->
                    <div class="booking-step">
                        <div class="step-heading">
                            <span class="step-badge">{{ stepNumber(2) }}</span>
                            <h3 class="step-title">Delivery Mode</h3>
                        </div>

                        <div class="choice-cards-grid">
                            <button
                                type="button"
                                class="choice-card"
                                :class="{
                                    'is-active':
                                        form.fulfillment_type === 'pickup',
                                }"
                                @click="form.fulfillment_type = 'pickup'"
                            >
                                <i
                                    v-if="form.fulfillment_type === 'pickup'"
                                    class="pi pi-check-circle choice-card__check"
                                ></i>
                                <span
                                    class="choice-card__icon choice-card__icon--teal"
                                >
                                    <i class="pi pi-building"></i>
                                </span>
                                <span class="choice-card__copy">
                                    <strong>Clinic Pickup</strong>
                                    <small>At clinic counter</small>
                                </span>
                            </button>

                            <button
                                type="button"
                                class="choice-card"
                                :class="{
                                    'is-active':
                                        form.fulfillment_type === 'courier',
                                }"
                                @click="form.fulfillment_type = 'courier'"
                            >
                                <i
                                    v-if="form.fulfillment_type === 'courier'"
                                    class="pi pi-check-circle choice-card__check"
                                ></i>
                                <span
                                    class="choice-card__icon choice-card__icon--blue"
                                >
                                    <i class="pi pi-send"></i>
                                </span>
                                <span class="choice-card__copy">
                                    <strong>Courier</strong>
                                    <small>Home delivery</small>
                                </span>
                            </button>
                        </div>
                        <InputError :message="form.errors.fulfillment_type" />

                        <!-- Courier Delivery Address (only shown for Courier) -->
                        <div
                            v-if="form.fulfillment_type === 'courier'"
                            class="fulfillment-details"
                        >
                            <div class="field-group">
                                <label
                                    for="delivery_address"
                                    class="field-label"
                                >
                                    Delivery Address
                                </label>
                                <Textarea
                                    id="delivery_address"
                                    v-model="form.delivery_address"
                                    rows="2"
                                    auto-resize
                                    fluid
                                    placeholder="Full delivery address with landmark and city..."
                                    :invalid="
                                        Boolean(form.errors.delivery_address)
                                    "
                                />
                                <InputError
                                    :message="form.errors.delivery_address"
                                />
                            </div>
                        </div>
                    </div>

                    <!-- Step 3: Supply & Progress -->
                    <div class="booking-step booking-step--last">
                        <div class="step-heading">
                            <span class="step-badge">{{ stepNumber(3) }}</span>
                            <h3 class="step-title">Supply &amp; Progress</h3>
                        </div>

                        <!-- 3a. Supply Duration -->
                        <div class="request-block">
                            <span class="days-picker__label">
                                Supply Duration
                            </span>

                            <div class="days-controls-row">
                                <div class="days-pills-row">
                                    <button
                                        v-for="days in DAY_PRESETS"
                                        :key="days"
                                        type="button"
                                        class="days-pill"
                                        :class="{
                                            'is-active':
                                                !useCustomDays &&
                                                form.requested_days === days,
                                        }"
                                        @click="selectDayPreset(days)"
                                    >
                                        {{ days }}d
                                    </button>
                                    <button
                                        type="button"
                                        class="days-pill"
                                        :class="{ 'is-active': useCustomDays }"
                                        @click="enableCustomDays"
                                    >
                                        Custom
                                    </button>
                                </div>

                                <div
                                    v-if="useCustomDays"
                                    class="custom-days-box"
                                >
                                    <label
                                        for="custom_requested_days"
                                        class="custom-days-box__label"
                                    >
                                        Days (1–180)
                                    </label>
                                    <div class="custom-days-input">
                                        <InputNumber
                                            input-id="custom_requested_days"
                                            v-model="form.requested_days"
                                            :min="1"
                                            :max="180"
                                            suffix=" days"
                                            show-buttons
                                            button-layout="horizontal"
                                            increment-button-icon="pi pi-plus"
                                            decrement-button-icon="pi pi-minus"
                                            placeholder="e.g. 10"
                                            fluid
                                        />
                                    </div>
                                </div>
                            </div>
                            <InputError :message="form.errors.requested_days" />
                        </div>

                        <!-- 3b. Feeling Better % Bar -->
                        <div class="request-block request-block--divided">
                            <ImprovementBar
                                v-model="form.improvement_percentage"
                                label="How much better are you feeling?"
                                subtitle=""
                                variant="patient"
                                required
                                :invalid="
                                    Boolean(form.errors.improvement_percentage)
                                "
                            />
                            <InputError
                                :message="form.errors.improvement_percentage"
                            />
                        </div>

                        <!-- 3c. New Complaints (Optional) -->
                        <div class="request-block request-block--divided">
                            <label
                                for="medicine_complaints"
                                class="field-label"
                            >
                                New Complaints
                                <span class="optional-tag">Optional</span>
                            </label>
                            <QuickVisitReasons
                                v-model="form.complaints"
                                input-id="medicine_complaints"
                                variant="patient"
                                compact
                                placeholder="Any new symptoms to share with the doctor..."
                            />
                            <InputError :message="form.errors.complaints" />
                        </div>
                    </div>
                </template>
            </section>

            <!-- Right Column: Desktop Boarding-Pass Order Ticket (hidden when active order blocks booking & hidden on mobile) -->
            <aside
                v-if="!selectedPatientActiveBooking"
                class="booking-summary-column"
            >
                <section class="care-card summary-ticket-card">
                    <div class="ticket-hero">
                        <div class="ticket-hero__top">
                            <span class="ticket-hero__eyebrow">
                                <i class="pi pi-box"></i>
                                Medicine Order
                            </span>
                            <span class="ticket-hero__pill">
                                {{
                                    form.fulfillment_type === 'pickup'
                                        ? 'Pickup'
                                        : 'Courier'
                                }}
                            </span>
                        </div>
                        <div class="ticket-hero__title">
                            {{
                                form.requested_days
                                    ? `${form.requested_days} Days Supply`
                                    : 'Medicine Refill'
                            }}
                        </div>
                        <div class="ticket-hero__sub">
                            {{
                                form.fulfillment_type === 'pickup'
                                    ? 'Collect at clinic counter once ready'
                                    : 'Dispatched to your delivery address'
                            }}
                        </div>
                    </div>

                    <div class="ticket-perforation" aria-hidden="true">
                        <span class="ticket-notch ticket-notch--left"></span>
                        <span class="ticket-notch ticket-notch--right"></span>
                    </div>

                    <div class="ticket-details-list">
                        <div class="ticket-detail-row">
                            <span class="ticket-detail-row__label">
                                <i class="pi pi-user"></i> Member
                            </span>
                            <strong class="ticket-detail-row__value">
                                {{ selectedPatient?.shortName || 'Self' }}
                            </strong>
                        </div>

                        <div class="ticket-detail-row">
                            <span class="ticket-detail-row__label">
                                <i class="pi pi-truck"></i> Mode
                            </span>
                            <strong class="ticket-detail-row__value">
                                {{
                                    form.fulfillment_type === 'pickup'
                                        ? 'Clinic Pickup'
                                        : 'Courier Delivery'
                                }}
                            </strong>
                        </div>

                        <div
                            v-if="
                                form.improvement_percentage !== null &&
                                improvementPreviewMeta
                            "
                            class="ticket-detail-row"
                        >
                            <span class="ticket-detail-row__label">
                                <i class="pi pi-chart-line"></i> Feeling Better
                            </span>
                            <span
                                class="ticket-improvement-pill"
                                :style="{
                                    background: improvementPreviewMeta.bg,
                                    borderColor: improvementPreviewMeta.border,
                                    color: improvementPreviewMeta.text,
                                }"
                            >
                                {{ form.improvement_percentage }}% ·
                                {{ improvementPreviewMeta.shortLabel }}
                            </span>
                        </div>

                        <div class="ticket-detail-row">
                            <span class="ticket-detail-row__label">
                                <i class="pi pi-clock"></i> Duration
                            </span>
                            <strong class="ticket-detail-row__value">
                                {{
                                    form.requested_days
                                        ? `${form.requested_days} Days`
                                        : 'Doctor will decide'
                                }}
                            </strong>
                        </div>

                        <div
                            v-if="
                                form.fulfillment_type === 'courier' &&
                                form.delivery_address.trim()
                            "
                            class="ticket-detail-row ticket-detail-row--top"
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
                            v-if="form.complaints.trim()"
                            class="ticket-detail-row ticket-detail-row--top"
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
                        <Button
                            type="submit"
                            label="Confirm Medicine Booking"
                            icon="pi pi-check-circle"
                            class="confirm-medicine-btn w-full"
                            :loading="form.processing"
                            :disabled="!canSubmit"
                        />
                        <Button
                            type="button"
                            label="Back to Home"
                            icon="pi pi-arrow-left"
                            severity="secondary"
                            outlined
                            class="w-full"
                            @click="router.visit(dashboard().url)"
                        />
                        <p class="ticket-reassurance">
                            <i class="pi pi-shield"></i>
                            Doctor reviews your history and prescribes medicines
                            before packing
                        </p>
                    </div>
                </section>
            </aside>
        </form>

        <!-- Mobile Branded Floating Confirm Bar (only when ready to place a new booking) -->
        <div
            v-if="!selectedPatientActiveBooking"
            class="mobile-confirm-bar"
            :class="{ 'is-disabled': !canSubmit }"
            aria-label="Medicine booking confirmation"
        >
            <div class="mobile-confirm-bar__info">
                <span class="mobile-confirm-bar__badge">
                    <i
                        :class="
                            form.fulfillment_type === 'courier'
                                ? 'pi pi-send'
                                : 'pi pi-box'
                        "
                    ></i>
                    <strong>{{ form.requested_days || 'Rx' }}d</strong>
                </span>
                <div class="mobile-confirm-bar__copy">
                    <strong>
                        {{
                            form.fulfillment_type === 'pickup'
                                ? 'Clinic Pickup'
                                : 'Courier Delivery'
                        }}
                    </strong>
                    <small>
                        <template v-if="form.improvement_percentage === null">
                            Select % feeling better
                        </template>
                        <template
                            v-else-if="
                                form.fulfillment_type === 'courier' &&
                                !form.delivery_address.trim()
                            "
                        >
                            Enter delivery address
                        </template>
                        <template v-else>
                            {{ selectedPatient?.shortName || 'Self' }} ·
                            {{ form.improvement_percentage }}% better
                        </template>
                    </small>
                </div>
            </div>
            <button
                type="button"
                class="mobile-confirm-bar__cta"
                :disabled="!canSubmit || form.processing"
                @click="submit"
            >
                <i
                    class="pi"
                    :class="
                        form.processing
                            ? 'pi-spin pi-spinner'
                            : 'pi-check-circle'
                    "
                ></i>
                <span>{{ form.processing ? 'Booking...' : 'Confirm' }}</span>
            </button>
        </div>
    </div>
</template>

<style scoped>
.medicine-booking-page {
    display: flex;
    flex-direction: column;
    gap: 1.05rem;
}

.medicine-booking-page
    :deep(.p-button:not(.w-full):not(.p-inputnumber-button)) {
    width: auto;
    flex-shrink: 0;
    white-space: nowrap;
}

/* Merged Hero + Prominent 2-Page Switcher */
.medicine-hero-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
}

.medicine-hero-bar__copy {
    display: flex;
    flex-direction: column;
    gap: 0.12rem;
}

.care-page-header__eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 0.38rem;
    font-size: 0.8rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: #0f766e;
}

.care-page-header__title {
    margin: 0;
    font-size: 1.72rem;
    font-weight: 800;
    letter-spacing: -0.025em;
    color: #13221e;
    line-height: 1.18;
}

.care-page-header__sub {
    margin: 0.12rem 0 0;
    font-size: 0.94rem;
    color: #435751;
}

.medicine-segmented-switcher {
    display: inline-flex;
    align-items: center;
    gap: 0.28rem;
    padding: 0.3rem;
    border-radius: 14px;
    background: #ffffff;
    border: 1.5px solid #d5e6df;
    box-shadow: 0 3px 12px rgba(15, 45, 38, 0.05);
}

.segmented-tab {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    min-height: 2.65rem;
    padding: 0.45rem 1.05rem;
    border: none;
    border-radius: 10px;
    background: transparent;
    color: #435751;
    font-family: inherit;
    font-size: 0.92rem;
    font-weight: 800;
    text-decoration: none;
    white-space: nowrap;
    flex-shrink: 0;
    cursor: pointer;
    transition: all 0.16s ease;
}

.segmented-tab:hover {
    color: #0f766e;
}

.segmented-tab.is-active {
    background: linear-gradient(135deg, #0f766e 0%, #0d9488 100%);
    color: #ffffff;
    box-shadow: 0 4px 12px -4px rgba(15, 118, 110, 0.48);
}

.segmented-tab__badge {
    display: inline-flex;
    align-items: center;
    gap: 0.28rem;
    padding: 0.12rem 0.5rem;
    border-radius: 999px;
    background: #eaf4ef;
    color: #0f766e;
    font-size: 0.74rem;
    font-weight: 800;
    white-space: nowrap;
}

.segmented-tab__badge.is-live {
    background: #dcfce7;
    color: #047857;
}

.segmented-tab.is-active .segmented-tab__badge {
    background: rgba(255, 255, 255, 0.22);
    color: #ffffff;
}

.segmented-tab__dot {
    width: 0.42rem;
    height: 0.42rem;
    border-radius: 999px;
    background: #10b981;
}

.segmented-tab.is-active .segmented-tab__dot {
    background: #a7f3d0;
}

.care-card {
    background: var(--surface-card, #ffffff);
    border: 1px solid var(--surface-border, #dce8e2);
    border-radius: 12px;
    box-shadow: var(--card-shadow, 0 4px 16px rgba(15, 45, 38, 0.04));
}

/* Book Medicine Split Layout */
.booking-split-layout {
    display: grid;
    grid-template-columns: minmax(0, 1.45fr) minmax(20rem, 0.85fr);
    gap: 1.2rem;
    align-items: start;
}

.booking-split-layout--single {
    grid-template-columns: minmax(0, 1fr);
    max-width: 44rem;
}

/* Calm Active Order Panel (inline inside card when selected member has an open request) */
.active-order-panel {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    padding: 1.25rem 1.3rem;
    background: linear-gradient(135deg, #fffdf6 0%, #fff8e6 100%);
}

.active-order-panel__top {
    display: flex;
    align-items: flex-start;
    gap: 0.85rem;
}

.active-order-panel__icon {
    width: 2.65rem;
    height: 2.65rem;
    border-radius: 12px;
    background: #fef0c7;
    border: 1px solid #fbd38d;
    color: #b45309;
    display: grid;
    place-items: center;
    font-size: 1.1rem;
    flex-shrink: 0;
}

.active-order-panel__copy {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    min-width: 0;
    flex: 1;
}

.active-order-panel__badges {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.45rem;
}

.active-order-panel__id {
    font-size: 0.74rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: #b45309;
}

.active-order-panel__status {
    display: inline-flex;
    align-items: center;
    padding: 0.1rem 0.55rem;
    border-radius: 999px;
    background: #ffffff;
    border: 1px solid #f5d08c;
    font-size: 0.74rem;
    font-weight: 800;
    color: #92400e;
}

.active-order-panel__title {
    font-size: 1rem;
    font-weight: 800;
    color: #451a03;
    line-height: 1.3;
}

.active-order-panel__meta {
    margin: 0;
    font-size: 0.84rem;
    font-weight: 600;
    color: #78350f;
}

.active-order-panel__actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.65rem 1rem;
}

.active-order-panel__cta {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    padding: 0.62rem 1.2rem;
    border-radius: 11px;
    background: #b45309;
    color: #ffffff;
    font-size: 0.88rem;
    font-weight: 800;
    text-decoration: none;
    white-space: nowrap;
    box-shadow: 0 4px 12px -4px rgba(180, 83, 9, 0.45);
    transition: background-color 0.15s ease;
}

.active-order-panel__cta:hover {
    background: #92400e;
}

.active-order-panel__hint {
    font-size: 0.8rem;
    font-weight: 600;
    color: #78350f;
}

.booking-form-card {
    overflow: hidden;
}

.booking-step {
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
    padding: 1.15rem 1.3rem;
    border-bottom: 1px solid #e7f0ec;
}

.booking-step--last {
    border-bottom: none;
}

.step-heading {
    display: flex;
    align-items: center;
    gap: 0.68rem;
}

.step-heading__copy {
    flex: 1;
    min-width: 0;
}

.step-badge {
    width: 1.85rem;
    height: 1.85rem;
    border-radius: 999px;
    background: #e2f1ea;
    color: #0f766e;
    font-size: 0.88rem;
    font-weight: 800;
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.step-title {
    margin: 0;
    font-size: 1.06rem;
    font-weight: 800;
    color: #13221e;
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
}

.step-selected-chip {
    font-size: 0.8rem;
    font-weight: 800;
    padding: 0.2rem 0.65rem;
    border-radius: 999px;
    background: #f0fdfa;
    border: 1px solid #b5e6d8;
    color: #0f766e;
    white-space: nowrap;
    flex-shrink: 0;
}

.optional-tag {
    font-size: 0.72rem;
    font-weight: 700;
    padding: 0.12rem 0.5rem;
    border-radius: 999px;
    background: #eef4f1;
    color: #475569;
    margin-left: 0.35rem;
    white-space: nowrap;
    flex-shrink: 0;
    line-height: 1.2;
}

.step-sub {
    margin: 0.12rem 0 0;
    font-size: 0.85rem;
    color: #435751;
}

.request-block {
    display: flex;
    flex-direction: column;
    gap: 0.48rem;
}

.request-block--divided {
    padding-top: 0.7rem;
    border-top: 1px dashed #e2eee8;
}

/* Tactile Member Cards */
.member-cards-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 15.5rem), 1fr));
    gap: 0.6rem;
}

.member-card {
    position: relative;
    display: flex;
    align-items: center;
    gap: 0.65rem;
    width: 100%;
    min-width: 0;
    box-sizing: border-box;
    overflow: hidden;
    padding: 0.7rem 0.85rem;
    border-radius: 14px;
    border: 1.5px solid #d4e6de;
    background: #f9fcfa;
    color: #13221e;
    font-family: inherit;
    text-align: left;
    cursor: pointer;
    transition: all 0.15s ease;
}

.member-card:hover {
    border-color: #0f766e;
}

.member-card.is-active {
    border-color: #0f766e;
    background: #e7f6f1;
    box-shadow: 0 4px 12px -8px rgba(15, 118, 110, 0.45);
}

.member-card__avatar {
    width: 2.15rem;
    height: 2.15rem;
    border-radius: 10px;
    background: #e2f1ea;
    color: #0f766e;
    font-size: 0.88rem;
    font-weight: 800;
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.member-card.is-active .member-card__avatar {
    background: #0f766e;
    color: #ffffff;
}

.member-card__copy {
    display: flex;
    flex-direction: column;
    gap: 0.14rem;
    flex: 1 1 0%;
    min-width: 0;
    overflow: hidden;
}

.member-card__copy strong {
    display: block;
    max-width: 100%;
    font-size: 0.9rem;
    font-weight: 800;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.member-card__status {
    display: block;
    max-width: 100%;
    font-size: 0.72rem;
    font-weight: 700;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.member-card__status.is-open {
    color: #059669;
}

.member-card__status.is-booked {
    color: #d97706;
}

.member-card__check {
    flex-shrink: 0;
    margin-left: auto;
    color: #0f766e;
    font-size: 0.95rem;
}

/* Choice Cards */
.choice-cards-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.7rem;
}

.choice-card {
    position: relative;
    display: flex;
    align-items: center;
    gap: 0.72rem;
    width: 100%;
    min-width: 0;
    box-sizing: border-box;
    overflow: hidden;
    padding: 0.85rem 0.95rem;
    border-radius: 14px;
    border: 1.5px solid #d4e6de;
    background: #f9fcfa;
    color: #13221e;
    font-family: inherit;
    text-align: left;
    cursor: pointer;
    transition: all 0.15s ease;
}

.choice-card:hover {
    border-color: #0f766e;
}

.choice-card.is-active {
    border-color: #0f766e;
    background: #e6f6f1;
    box-shadow: 0 5px 14px -8px rgba(15, 118, 110, 0.45);
}

.choice-card__check {
    position: absolute;
    top: 0.55rem;
    right: 0.6rem;
    color: #0f766e;
    font-size: 0.92rem;
}

.choice-card__icon {
    width: 2.35rem;
    height: 2.35rem;
    border-radius: 11px;
    display: grid;
    place-items: center;
    font-size: 1.04rem;
    flex-shrink: 0;
}

.choice-card__icon--teal {
    background: #dff4ee;
    color: #0f766e;
}

.choice-card__icon--blue {
    background: #e0f2fe;
    color: #0284c7;
}

.choice-card.is-active .choice-card__icon {
    background: #0f766e;
    color: #ffffff;
}

.choice-card__copy {
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
    flex: 1 1 0%;
    min-width: 0;
    padding-right: 1.15rem;
}

.choice-card__copy strong {
    font-size: 0.95rem;
    font-weight: 800;
}

.choice-card__copy small {
    font-size: 0.8rem;
    color: #435751;
}

.days-controls-row {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
    width: 100%;
}

.days-picker__label,
.field-label {
    font-size: 0.86rem;
    font-weight: 800;
    color: #13221e;
    display: inline-flex;
    align-items: center;
}

.field-label-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.field-hint {
    font-size: 0.76rem;
    font-weight: 600;
    color: #5b716a;
}

.days-pills-row {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    width: 100%;
}

.days-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 1 0 6.25rem;
    width: auto;
    min-height: 2.65rem;
    padding: 0.48rem 0.85rem;
    border-radius: 12px;
    border: 1.5px solid #d4e6de;
    background: #ffffff;
    color: #13221e;
    font-family: inherit;
    font-size: 0.88rem;
    font-weight: 800;
    line-height: 1.2;
    white-space: nowrap;
    cursor: pointer;
    transition: all 0.15s ease;
}

.days-pill:hover {
    border-color: #0f766e;
    color: #0f766e;
}

.days-pill.is-active {
    border-color: #0f766e;
    background: #0f766e;
    color: #ffffff;
    box-shadow: 0 4px 10px -6px rgba(15, 118, 110, 0.6);
}

.custom-days-box {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
    padding: 0.65rem 0.85rem;
    border-radius: 12px;
    background: #f5faf8;
    border: 1px solid #d4e6de;
}

.custom-days-box__label {
    font-size: 0.82rem;
    font-weight: 700;
    color: #214038;
}

.custom-days-input {
    width: 11.5rem;
}

.custom-days-input :deep(.p-inputnumber) {
    width: 100%;
    display: flex;
}

.custom-days-input :deep(.p-inputnumber-input) {
    width: 1%;
    min-width: 0;
    flex: 1 1 auto;
    text-align: center;
    font-weight: 800;
    border-radius: 0 !important;
}

.custom-days-input :deep(.p-inputnumber-decrement-button) {
    flex: 0 0 2.25rem;
    width: 2.25rem;
    border-radius: 8px 0 0 8px !important;
}

.custom-days-input :deep(.p-inputnumber-increment-button) {
    flex: 0 0 2.25rem;
    width: 2.25rem;
    border-radius: 0 8px 8px 0 !important;
}

.fulfillment-details {
    display: flex;
    flex-direction: column;
    gap: 0.8rem;
    padding-top: 0.1rem;
}

.field-group {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
}

/* Signature Boarding-Pass Order Ticket */
.booking-summary-column {
    position: sticky;
    top: 5.25rem;
}

.summary-ticket-card {
    overflow: hidden;
    display: flex;
    flex-direction: column;
}

.ticket-hero {
    padding: 1.2rem 1.3rem;
    background: linear-gradient(135deg, #0f766e 0%, #0d9488 60%, #14b8a6 100%);
    color: #ffffff;
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
}

.ticket-hero__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.ticket-hero__eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    font-size: 0.76rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    opacity: 0.92;
}

.ticket-hero__pill {
    font-size: 0.74rem;
    font-weight: 800;
    padding: 0.18rem 0.62rem;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.22);
    white-space: nowrap;
    flex-shrink: 0;
}

.ticket-hero__title {
    font-size: 1.42rem;
    font-weight: 800;
    line-height: 1.2;
}

.ticket-hero__sub {
    font-size: 0.86rem;
    opacity: 0.94;
}

.ticket-perforation {
    position: relative;
    height: 1px;
    border-top: 2px dashed #dce8e2;
    margin: 0;
}

.ticket-notch {
    position: absolute;
    top: -0.58rem;
    width: 1.15rem;
    height: 1.15rem;
    border-radius: 999px;
    background: #f4f8f6;
    border: 1px solid #dce8e2;
}

.ticket-notch--left {
    left: -0.62rem;
}

.ticket-notch--right {
    right: -0.62rem;
}

.ticket-details-list {
    display: flex;
    flex-direction: column;
    gap: 0.68rem;
    padding: 1.1rem 1.25rem;
}

.ticket-detail-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.65rem;
    font-size: 0.9rem;
}

.ticket-detail-row--top {
    align-items: flex-start;
}

.ticket-detail-row__label {
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    color: #435751;
    flex-shrink: 0;
}

.ticket-detail-row__label i {
    color: #0f766e;
}

.ticket-detail-row__value {
    color: #13221e;
    text-align: right;
    min-width: 0;
    overflow-wrap: anywhere;
}

.ticket-detail-row__note {
    max-width: 65%;
    font-weight: 600;
    font-size: 0.82rem;
    line-height: 1.38;
    word-break: break-word;
}

.ticket-improvement-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.16rem 0.56rem;
    border-radius: 999px;
    border: 1px solid transparent;
    font-size: 0.78rem;
    font-weight: 800;
    white-space: nowrap;
}

.ticket-actions {
    padding: 0 1.25rem 1.2rem;
    display: flex;
    flex-direction: column;
    gap: 0.58rem;
}

.confirm-medicine-btn {
    padding-top: 0.82rem !important;
    padding-bottom: 0.82rem !important;
    font-size: 0.98rem !important;
    font-weight: 800 !important;
    border-radius: 13px !important;
}

.ticket-reassurance {
    margin: 0;
    font-size: 0.8rem;
    color: #435751;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.35rem;
    text-align: center;
}

.ticket-reassurance i {
    color: #0f766e;
}

/* Mobile Floating Teal Confirm Bar */
.mobile-confirm-bar {
    display: none;
}

@media (max-width: 900px) {
    .medicine-booking-page.has-mobile-confirm-bar {
        padding-bottom: 6.2rem;
    }

    .booking-split-layout {
        grid-template-columns: minmax(0, 1fr);
    }

    .booking-summary-column {
        display: none;
    }

    .mobile-confirm-bar {
        position: fixed;
        left: 0.85rem;
        right: 0.85rem;
        max-width: calc(100vw - 1.7rem);
        box-sizing: border-box;
        bottom: calc(
            var(--care-bottom-nav-height, 5.15rem) + 0.95rem +
                env(safe-area-inset-bottom, 0px)
        );
        z-index: 1005;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.7rem;
        padding: 0.65rem 0.72rem;
        border-radius: 17px;
        background: linear-gradient(135deg, #0f766e 0%, #0d9488 100%);
        color: #ffffff;
        box-shadow:
            0 6px 16px -4px rgba(15, 118, 110, 0.34),
            0 2px 6px rgba(15, 45, 38, 0.1);
    }

    .mobile-confirm-bar.is-disabled {
        background: #64748b;
    }

    .mobile-confirm-bar__info {
        display: flex;
        align-items: center;
        gap: 0.6rem;
        min-width: 0;
    }

    .mobile-confirm-bar__badge {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        width: 2.65rem;
        height: 2.65rem;
        border-radius: 11px;
        background: rgba(255, 255, 255, 0.18);
        font-size: 0.75rem;
        flex-shrink: 0;
    }

    .mobile-confirm-bar__badge strong {
        font-size: 0.82rem;
        font-weight: 800;
    }

    .mobile-confirm-bar__copy {
        display: flex;
        flex-direction: column;
        min-width: 0;
    }

    .mobile-confirm-bar__copy strong {
        font-size: 0.9rem;
        font-weight: 800;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .mobile-confirm-bar__copy small {
        font-size: 0.76rem;
        opacity: 0.9;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .mobile-confirm-bar__cta {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.65rem 1rem;
        border-radius: 12px;
        border: none;
        background: #ffffff;
        color: #0f766e;
        font-family: inherit;
        font-size: 0.9rem;
        font-weight: 800;
        cursor: pointer;
        flex-shrink: 0;
    }

    .mobile-confirm-bar__cta:disabled {
        opacity: 0.6;
        cursor: not-allowed;
    }
}

@media (max-width: 640px) {
    .care-page-header__title {
        font-size: 1.46rem;
    }

    .medicine-segmented-switcher {
        width: 100%;
        display: flex;
        flex-wrap: wrap;
    }

    .segmented-tab {
        flex: 1 0 auto;
        padding: 0.45rem 0.65rem;
        font-size: 0.84rem;
    }

    .active-order-panel {
        padding: 1.05rem;
    }

    .active-order-panel__cta {
        width: 100%;
    }

    .choice-cards-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.55rem;
    }

    .choice-card {
        flex-direction: column;
        align-items: flex-start;
        gap: 0.45rem;
        padding: 0.72rem 0.78rem;
    }

    .choice-card__copy {
        padding-right: 0;
    }

    .choice-card__copy strong {
        font-size: 0.88rem;
    }

    .choice-card__copy small {
        font-size: 0.74rem;
    }

    .days-pills-row {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 0.4rem;
    }

    .days-pill {
        flex: none;
        min-height: 2.45rem;
        padding: 0.4rem 0.35rem;
        font-size: 0.84rem;
    }

    .booking-step {
        padding: 0.95rem;
        gap: 0.7rem;
    }
}

.care-alert-banner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
    padding: 0.92rem 1.15rem;
    border-radius: 16px;
}

.care-alert-banner--rose {
    border: 1.5px solid #fecaca;
    border-left: 4px solid #dc2626;
    background: linear-gradient(135deg, #fffafa 0%, #fef2f2 100%);
    box-shadow: 0 6px 20px -10px rgba(185, 28, 28, 0.22);
}

.care-alert-banner__lead {
    display: flex;
    align-items: flex-start;
    gap: 0.85rem;
    flex: 1 1 20rem;
    min-width: 0;
}

.care-alert-banner__icon {
    width: 2.55rem;
    height: 2.55rem;
    border-radius: 12px;
    display: grid;
    place-items: center;
    font-size: 1.05rem;
    flex-shrink: 0;
    background: #fee2e2;
    border: 1px solid #fca5a5;
    color: #b91c1c;
}

.care-alert-banner__copy {
    display: flex;
    flex-direction: column;
    gap: 0.24rem;
    min-width: 0;
    flex: 1 1 auto;
}

.care-alert-banner__eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    font-size: 0.72rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: #b91c1c;
}

.care-alert-banner__title {
    font-size: 0.98rem;
    font-weight: 800;
    color: #7f1d1d;
    line-height: 1.32;
}

.care-alert-banner__text {
    margin: 0;
    font-size: 0.88rem;
    font-weight: 600;
    color: #991b1b;
    line-height: 1.45;
}

.patient-select {
    position: relative;
    width: 100%;
    max-width: 100%;
    min-width: 0;
    min-height: 3rem;
    box-sizing: border-box;
    border-radius: 14px !important;
    border: 1.5px solid #d4e6de !important;
    background: #ffffff !important;
    align-items: center;
}

.patient-select:hover {
    border-color: #7cc9ba !important;
}

.patient-select:focus-within {
    border-color: #0f766e !important;
    box-shadow: 0 0 0 2px rgba(15, 118, 110, 0.14) !important;
}

.patient-select :deep(.p-select-label) {
    padding: 0.55rem 0.75rem;
    display: flex;
    align-items: center;
    flex: 1;
    min-width: 0;
    overflow: hidden;
}

.patient-select :deep(.p-select-overlay) {
    left: 0 !important;
    right: 0 !important;
    width: 100% !important;
    min-width: 0 !important;
    max-width: 100% !important;
    box-sizing: border-box;
    border-radius: 14px;
    z-index: 1020 !important;
    overflow: hidden;
}

.patient-select :deep(.p-select-list) {
    padding: 0.35rem;
    max-width: 100%;
}

.patient-select :deep(.p-select-option) {
    width: 100%;
    max-width: 100%;
    min-width: 0;
    box-sizing: border-box;
    padding: 0.6rem 0.65rem;
    border-radius: 10px;
    overflow: hidden;
}

.patient-select-item {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    width: 100%;
    min-width: 0;
}

.patient-select-item__avatar {
    width: 2.15rem;
    height: 2.15rem;
    border-radius: 10px;
    background: #e2f1ea;
    color: #0f766e;
    font-size: 0.88rem;
    font-weight: 800;
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.patient-select-item__name {
    font-size: 0.9rem;
    font-weight: 800;
    color: #13221e;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    flex: 1;
    min-width: 0;
}

.patient-select-item__status {
    font-size: 0.72rem;
    font-weight: 800;
    padding: 0.16rem 0.52rem;
    border-radius: 999px;
    white-space: nowrap;
    flex-shrink: 0;
}

.patient-select-item__status.is-open {
    background: #dcfce7;
    color: #15803d;
}

.patient-select-item__status.is-booked {
    background: #fef3c7;
    color: #b45309;
}

.patient-select-item__status.is-blocked {
    background: #fee2e2;
    color: #991b1b;
}

.patient-select-placeholder {
    font-size: 0.88rem;
    color: #435751;
}
</style>
