<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import Button from 'primevue/button';
import InputNumber from 'primevue/inputnumber';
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
};

const props = defineProps<{
    bookablePatients: BookablePatient[];
    defaultPatientId: number;
    activeBookingsCount: number;
    totalBookingsCount: number;
    familyChannelToken: string;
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

const improvementPreviewMeta = computed(() =>
    getImprovementMeta(form.improvement_percentage),
);

const memberInitial = (name: string): string =>
    name.trim().charAt(0).toUpperCase() || '?';

const memberActiveStatusText = (active: ActiveBookingSummary): string => {
    if (active.status === 'pending') {
        return 'Active · Pending Review';
    }

    if (active.status === 'ready') {
        return active.fulfillmentType === 'courier'
            ? 'Active · Packing Courier'
            : 'Active · Ready at Counter';
    }

    if (active.status === 'dispatched') {
        return 'Active · Dispatched';
    }

    return `Active · ${active.statusLabel}`;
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

const canSubmit = computed(() => {
    if (
        form.processing ||
        !form.patient_id ||
        selectedPatientActiveBooking.value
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
    <div class="medicine-booking-page has-mobile-confirm-bar">
        <Head title="Book Medicine" />

        <!-- Page Header + Real 2-Page Care Space Switcher -->
        <header class="medicine-hero-bar">
            <div class="medicine-hero-bar__copy">
                <span class="care-page-header__eyebrow">
                    <i class="pi pi-box"></i>
                    Medicine Refill &amp; Orders
                </span>
                <h1 class="care-page-header__title">Book Medicine</h1>
                <p class="care-page-header__sub">
                    Request medicines for clinic pickup or courier delivery in
                    three simple steps.
                </p>
            </div>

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

        <!-- Polished Care Space Top Alert Banner (Active Medicine Order) -->
        <section
            v-if="selectedPatientActiveBooking"
            class="care-alert-banner care-alert-banner--amber"
            role="status"
            aria-live="polite"
        >
            <div class="care-alert-banner__lead">
                <span class="care-alert-banner__icon" aria-hidden="true">
                    <i
                        :class="
                            activeAlertIcon(selectedPatientActiveBooking.status)
                        "
                    ></i>
                </span>
                <div class="care-alert-banner__copy">
                    <div class="care-alert-banner__eyebrow-row">
                        <span class="care-alert-banner__eyebrow">
                            <span class="care-alert-banner__dot"></span>
                            Active Medicine Order #MB-{{
                                selectedPatientActiveBooking.id
                            }}
                        </span>
                        <span class="care-alert-banner__status-pill">
                            {{ selectedPatientActiveBooking.statusLabel }}
                        </span>
                    </div>
                    <strong class="care-alert-banner__title">
                        {{ selectedPatient?.shortName }} already has a medicine
                        request in progress
                    </strong>
                    <div class="care-alert-banner__meta">
                        <span>
                            <i
                                :class="
                                    selectedPatientActiveBooking.fulfillmentType ===
                                    'courier'
                                        ? 'pi pi-send'
                                        : 'pi pi-building'
                                "
                            ></i>
                            {{ selectedPatientActiveBooking.fulfillmentLabel }}
                        </span>
                        <span v-if="selectedPatientActiveBooking.requestedDays">
                            <i class="pi pi-clock"></i>
                            {{ selectedPatientActiveBooking.requestedDays }}
                            Days Supply
                        </span>
                        <span
                            v-if="
                                selectedPatientActiveBooking.improvementPercentage !==
                                null
                            "
                        >
                            <i class="pi pi-chart-line"></i>
                            {{
                                selectedPatientActiveBooking.improvementPercentage
                            }}% better
                        </span>
                    </div>
                </div>
            </div>

            <Link
                :href="
                    myMedicineBookings({
                        query: {
                            member: selectedPatient?.id ?? undefined,
                            filter: 'active',
                        },
                    })
                "
                class="care-alert-banner__cta"
            >
                <span>Track Order</span>
                <i class="pi pi-arrow-right"></i>
            </Link>
        </section>

        <form class="booking-split-layout" @submit.prevent="submit">
            <!-- Left Column: Guided 3-Step Medicine Booking Card -->
            <section class="care-card booking-form-card">
                <!-- Step 1: Who needs medicine? (when dependents exist) -->
                <div v-if="hasMultiplePatients" class="booking-step">
                    <div class="step-heading">
                        <span class="step-badge">1</span>
                        <div class="step-heading__copy">
                            <h3 class="step-title">Who needs medicine?</h3>
                            <p class="step-sub">
                                Select yourself or a linked family member
                            </p>
                        </div>
                    </div>

                    <div class="member-cards-grid">
                        <button
                            v-for="member in bookablePatients"
                            :key="member.id"
                            type="button"
                            class="member-card"
                            :class="{
                                'is-active': form.patient_id === member.id,
                            }"
                            @click="form.patient_id = member.id"
                        >
                            <span class="member-card__avatar">
                                {{ memberInitial(member.shortName) }}
                            </span>
                            <span class="member-card__copy">
                                <strong :title="member.name">
                                    {{ member.name }}
                                </strong>
                                <span
                                    class="member-card__status"
                                    :class="
                                        member.activeBooking
                                            ? 'is-booked'
                                            : 'is-open'
                                    "
                                    :title="
                                        member.activeBooking?.statusLabel ||
                                        'Ready to book'
                                    "
                                >
                                    {{
                                        member.activeBooking
                                            ? memberActiveStatusText(
                                                  member.activeBooking,
                                              )
                                            : 'Ready to book'
                                    }}
                                </span>
                            </span>
                            <i
                                v-if="form.patient_id === member.id"
                                class="pi pi-check-circle member-card__check"
                            ></i>
                        </button>
                    </div>
                    <InputError :message="form.errors.patient_id" />
                </div>

                <!-- Step 2: Pickup or Courier Delivery -->
                <div class="booking-step">
                    <div class="step-heading">
                        <span class="step-badge">{{ stepNumber(2) }}</span>
                        <div class="step-heading__copy">
                            <h3 class="step-title">
                                Pickup or Courier Delivery
                            </h3>
                            <p class="step-sub">
                                Choose how you would like to receive your
                                medicines
                            </p>
                        </div>
                        <span class="step-selected-chip">
                            {{
                                form.fulfillment_type === 'pickup'
                                    ? 'Clinic Pickup'
                                    : 'Courier'
                            }}
                        </span>
                    </div>

                    <div class="choice-cards-grid">
                        <button
                            type="button"
                            class="choice-card"
                            :class="{
                                'is-active': form.fulfillment_type === 'pickup',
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
                                <small>
                                    Collect packed medicines at the clinic
                                    counter
                                </small>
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
                                <strong>Courier Delivery</strong>
                                <small>Delivered to your home address</small>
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
                            <div class="field-label-row">
                                <label
                                    for="delivery_address"
                                    class="field-label"
                                >
                                    Delivery Address
                                </label>
                                <span class="field-hint">
                                    Auto-filled from profile — edit if needed
                                </span>
                            </div>
                            <Textarea
                                id="delivery_address"
                                v-model="form.delivery_address"
                                rows="2"
                                auto-resize
                                fluid
                                placeholder="Enter full delivery address with landmark and city..."
                                :invalid="Boolean(form.errors.delivery_address)"
                            />
                            <InputError
                                :message="form.errors.delivery_address"
                            />
                        </div>
                    </div>
                </div>

                <!-- Step 3: Medicine Request & Supply Days -->
                <div class="booking-step booking-step--last">
                    <div class="step-heading">
                        <span class="step-badge">{{ stepNumber(3) }}</span>
                        <div class="step-heading__copy">
                            <h3 class="step-title">
                                Medicine Request &amp; Supply Days
                            </h3>
                            <p class="step-sub">
                                Share your progress with ongoing medicine, any
                                new complaints, and supply duration
                            </p>
                        </div>
                        <span
                            v-if="form.requested_days"
                            class="step-selected-chip"
                        >
                            {{ form.requested_days }} Days
                        </span>
                    </div>

                    <!-- 3a. Repeat Ongoing Medicine & Feeling Better % Bar -->
                    <div class="request-block">
                        <ImprovementBar
                            v-model="form.improvement_percentage"
                            label="How much better are you feeling?"
                            subtitle="For ongoing medicine — slide the bar or tap a quick percentage"
                            variant="patient"
                        />
                        <InputError
                            :message="form.errors.improvement_percentage"
                        />
                    </div>

                    <!-- 3b. New Complaints (if any) -->
                    <div class="request-block">
                        <div class="field-label-row">
                            <label
                                for="medicine_complaints"
                                class="field-label"
                            >
                                New Complaints (if any)
                                <span class="optional-tag">Optional</span>
                            </label>
                            <span class="field-hint">
                                Tap quick symptoms or type below
                            </span>
                        </div>
                        <QuickVisitReasons
                            v-model="form.complaints"
                            input-id="medicine_complaints"
                            variant="patient"
                            compact
                            placeholder="Any new or changed symptoms to share with the doctor (optional)..."
                        />
                        <InputError :message="form.errors.complaints" />
                    </div>

                    <!-- 3c. Supply Duration (4 days, 15 days, 30 days, Custom) -->
                    <div class="request-block request-block--duration">
                        <div class="field-label-row">
                            <span class="days-picker__label">
                                Supply Duration
                            </span>
                            <span class="field-hint">
                                Choose 4, 15, 30 days or enter custom
                            </span>
                        </div>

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
                                    {{ days }} Days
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

                            <div v-if="useCustomDays" class="custom-days-box">
                                <label
                                    for="custom_requested_days"
                                    class="custom-days-box__label"
                                >
                                    Custom supply days (1–180)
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
                </div>
            </section>

            <!-- Right Column: Signature Boarding-Pass Order Ticket -->
            <aside class="booking-summary-column">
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

        <!-- Mobile Branded Floating Confirm Bar -->
        <div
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
                        {{ selectedPatient?.shortName || 'Self' }}
                        <template v-if="form.improvement_percentage !== null">
                            · {{ form.improvement_percentage }}% better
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

/* Polished Care Space Top Alert Banner */
.care-alert-banner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
    padding: 0.95rem 1.15rem;
    border-radius: 16px;
    border: 1.5px solid #f6d58e;
    border-left: 4px solid #d97706;
    background: linear-gradient(135deg, #fffdf5 0%, #fff7e1 100%);
    box-shadow: 0 6px 20px -10px rgba(180, 83, 9, 0.24);
}

.care-alert-banner__lead {
    display: flex;
    align-items: flex-start;
    gap: 0.85rem;
    flex: 1 1 20rem;
    min-width: 0;
}

.care-alert-banner__icon {
    width: 2.6rem;
    height: 2.6rem;
    border-radius: 12px;
    background: #fef0c7;
    border: 1px solid #fbd38d;
    color: #b45309;
    display: grid;
    place-items: center;
    font-size: 1.05rem;
    flex-shrink: 0;
}

.care-alert-banner__copy {
    display: flex;
    flex-direction: column;
    gap: 0.26rem;
    min-width: 0;
    flex: 1 1 auto;
}

.care-alert-banner__eyebrow-row {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
}

.care-alert-banner__eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    font-size: 0.72rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: #b45309;
}

.care-alert-banner__dot {
    width: 0.44rem;
    height: 0.44rem;
    border-radius: 999px;
    background: #f59e0b;
    box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.22);
}

.care-alert-banner__status-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.12rem 0.55rem;
    border-radius: 999px;
    background: #ffffff;
    border: 1px solid #f5d08c;
    font-size: 0.72rem;
    font-weight: 800;
    color: #92400e;
    white-space: nowrap;
}

.care-alert-banner__title {
    font-size: 0.98rem;
    font-weight: 800;
    color: #451a03;
    line-height: 1.32;
}

.care-alert-banner__meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.35rem 0.75rem;
    font-size: 0.8rem;
    font-weight: 700;
    color: #78350f;
}

.care-alert-banner__meta span {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
}

.care-alert-banner__meta i {
    font-size: 0.74rem;
    color: #b45309;
}

.care-alert-banner__cta {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    padding: 0.56rem 1.05rem;
    border-radius: 11px;
    background: #b45309;
    color: #ffffff;
    font-size: 0.84rem;
    font-weight: 800;
    text-decoration: none;
    white-space: nowrap;
    flex-shrink: 0;
    box-shadow: 0 4px 12px -4px rgba(180, 83, 9, 0.45);
    transition:
        background-color 0.15s ease,
        transform 0.15s ease;
}

.care-alert-banner__cta:hover {
    background: #92400e;
    transform: translateY(-1px);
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

.request-block--duration {
    padding-top: 0.3rem;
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
        padding-bottom: 5.5rem;
    }

    .booking-split-layout {
        grid-template-columns: minmax(0, 1fr);
    }

    .booking-summary-column {
        position: static;
    }

    .mobile-confirm-bar {
        position: fixed;
        left: 0.75rem;
        right: 0.75rem;
        bottom: calc(4.75rem + env(safe-area-inset-bottom, 0px));
        z-index: 880;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        padding: 0.62rem 0.72rem 0.62rem 0.82rem;
        border-radius: 16px;
        background: linear-gradient(135deg, #0f766e 0%, #0d9488 100%);
        color: #ffffff;
        box-shadow: 0 12px 28px -8px rgba(15, 118, 110, 0.55);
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

    .care-alert-banner {
        padding: 0.85rem 0.95rem;
    }

    .care-alert-banner__cta {
        width: 100%;
    }

    .choice-cards-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .booking-step {
        padding: 0.95rem;
    }
}
</style>
