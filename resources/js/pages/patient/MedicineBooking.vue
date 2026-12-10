<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { useEchoPublic } from '@laravel/echo-vue';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import InputNumber from 'primevue/inputnumber';
import Message from 'primevue/message';
import Tag from 'primevue/tag';
import Textarea from 'primevue/textarea';
import { useToast } from 'primevue/usetoast';
import { computed, onUnmounted, reactive, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import QuickVisitReasons from '@/components/QuickVisitReasons.vue';
import http, { extractErrors, pushToast } from '@/lib/http';
import {
    destroy as destroyMedicineBooking,
    store as storeMedicineBooking,
} from '@/routes/patient/medicines';

type ActiveBookingSummary = {
    id: number;
    status: string;
    statusLabel: string;
    fulfillmentType: string;
    fulfillmentLabel: string;
    requestType: string;
    requestTypeLabel: string;
    preferredDate: string | null;
    preferredSession: string | null;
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

type PickupDateOption = {
    label: string;
    shortLabel: string;
    dayLabel: string;
    value: string;
};

type DispensedMedicine = {
    id: string;
    label: string;
    name: string;
    category: string;
    size: string;
    quantity: number;
};

type MedicineBookingItem = {
    id: number;
    patientId: number;
    patientName: string;
    requestType: string;
    requestTypeLabel: string;
    fulfillmentType: string;
    fulfillmentLabel: string;
    status: string;
    statusLabel: string;
    preferredDate: string | null;
    preferredSession: string | null;
    deliveryAddress: string | null;
    requestedDays: number | null;
    complaints: string | null;
    medicines: DispensedMedicine[];
    daysPrescription: number | null;
    followUpDate: string | null;
    medicationInstructions: string | null;
    amount: string | null;
    paymentStatus: string;
    paymentType: string | null;
    canCancel: boolean;
    createdAtLabel: string | null;
};

const props = defineProps<{
    bookablePatients: BookablePatient[];
    defaultPatientId: number;
    pickupDateOptions: PickupDateOption[];
    bookings: MedicineBookingItem[];
    familyChannelToken: string;
}>();

defineOptions({
    layout: {
        title: 'Medicines',
    },
});

const toast = useToast();
let isPageActive = true;

onUnmounted(() => {
    isPageActive = false;
});

const DAY_PRESETS = [7, 15, 30] as const;

const isActiveStatus = (status: string): boolean =>
    ['pending', 'ready', 'dispatched'].includes(status);

const getInitialView = (): 'book' | 'bookings' => {
    if (typeof window !== 'undefined') {
        const tabParam = new URLSearchParams(window.location.search).get('tab');

        if (tabParam === 'bookings') {
            return 'bookings';
        }
    }

    return 'book';
};

const activeView = ref<'book' | 'bookings'>(getInitialView());
const bookingFilter = ref<'active' | 'past' | 'all'>(
    props.bookings.some((b) => isActiveStatus(b.status)) ? 'active' : 'all',
);
const selectedMemberFilterId = ref<number | null>(null);

const initialPatient =
    props.bookablePatients.find((p) => p.id === props.defaultPatientId) ??
    props.bookablePatients[0] ??
    null;

const form = reactive({
    patient_id: initialPatient?.id ?? props.defaultPatientId,
    request_type: initialPatient?.hasPriorHistory ? 'repeat' : 'new_complaints',
    fulfillment_type: 'pickup' as 'pickup' | 'courier',
    preferred_date: props.pickupDateOptions[0]?.value ?? '',
    preferred_session: 'morning' as 'morning' | 'evening',
    delivery_address: initialPatient?.defaultAddress ?? '',
    requested_days: 15 as number | null,
    complaints: '',
    errors: {} as Record<string, string>,
    processing: false,
});

const useCustomDays = ref(false);
const cancellingBooking = ref<MedicineBookingItem | null>(null);
const cancelDialogVisible = ref(false);
const cancelProcessing = ref(false);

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

const selectedPickupDateOption = computed<PickupDateOption | null>(
    () =>
        props.pickupDateOptions.find(
            (opt) => opt.value === form.preferred_date,
        ) ?? null,
);

const activeBookings = computed(() =>
    props.bookings.filter((b) => isActiveStatus(b.status)),
);

const pastBookings = computed(() =>
    props.bookings.filter((b) => !isActiveStatus(b.status)),
);

const memberScopedBookings = computed(() => {
    if (selectedMemberFilterId.value === null) {
        return props.bookings;
    }

    return props.bookings.filter(
        (b) => b.patientId === selectedMemberFilterId.value,
    );
});

const memberActiveCount = computed(
    () =>
        memberScopedBookings.value.filter((b) => isActiveStatus(b.status))
            .length,
);

const memberPastCount = computed(
    () =>
        memberScopedBookings.value.filter((b) => !isActiveStatus(b.status))
            .length,
);

const visibleBookings = computed(() => {
    if (bookingFilter.value === 'active') {
        return memberScopedBookings.value.filter((b) =>
            isActiveStatus(b.status),
        );
    }

    if (bookingFilter.value === 'past') {
        return memberScopedBookings.value.filter(
            (b) => !isActiveStatus(b.status),
        );
    }

    return memberScopedBookings.value;
});

const countBookingsForMember = (memberId: number | null): number => {
    const source =
        bookingFilter.value === 'active'
            ? activeBookings.value
            : bookingFilter.value === 'past'
              ? pastBookings.value
              : props.bookings;

    if (memberId === null) {
        return source.length;
    }

    return source.filter((b) => b.patientId === memberId).length;
};

const memberHasActiveBooking = (patientId: number): boolean =>
    Boolean(
        props.bookablePatients.find((p) => p.id === patientId)?.activeBooking,
    );

const memberInitial = (name: string): string =>
    name.trim().charAt(0).toUpperCase() || '?';

watch(
    () => form.patient_id,
    (newPatientId) => {
        const member = props.bookablePatients.find(
            (p) => p.id === newPatientId,
        );

        if (!member) {
            return;
        }

        form.request_type = member.hasPriorHistory
            ? 'repeat'
            : 'new_complaints';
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

    if (form.fulfillment_type === 'pickup') {
        return Boolean(form.preferred_date && form.preferred_session);
    }

    return form.delivery_address.trim().length > 0;
});

const openBookingsView = (
    memberId: number | null = null,
    filter: 'active' | 'past' | 'all' = 'active',
): void => {
    selectedMemberFilterId.value = memberId;
    bookingFilter.value =
        filter === 'active' && activeBookings.value.length === 0
            ? 'all'
            : filter;
    activeView.value = 'bookings';

    if (typeof window !== 'undefined') {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
};

const openBookMedicineView = (): void => {
    activeView.value = 'book';

    if (typeof window !== 'undefined') {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
};

const reorderFromPastBooking = (booking: MedicineBookingItem): void => {
    const member = props.bookablePatients.find(
        (p) => p.id === booking.patientId,
    );

    if (member) {
        form.patient_id = member.id;
    }

    form.request_type = 'repeat';
    form.fulfillment_type =
        booking.fulfillmentType === 'courier' ? 'courier' : 'pickup';

    if (booking.deliveryAddress && booking.fulfillmentType === 'courier') {
        form.delivery_address = booking.deliveryAddress;
    }

    const days = booking.daysPrescription || booking.requestedDays || 15;

    if (DAY_PRESETS.includes(days as (typeof DAY_PRESETS)[number])) {
        useCustomDays.value = false;
        form.requested_days = days;
    } else {
        useCustomDays.value = true;
        form.requested_days = days;
    }

    form.complaints = '';
    openBookMedicineView();
};

const submit = async (): Promise<void> => {
    if (!canSubmit.value) {
        return;
    }

    form.processing = true;
    form.errors = {};

    try {
        const { data } = await http.post(storeMedicineBooking().url, {
            patient_id: form.patient_id,
            request_type: form.request_type,
            fulfillment_type: form.fulfillment_type,
            preferred_date:
                form.fulfillment_type === 'pickup' ? form.preferred_date : null,
            preferred_session:
                form.fulfillment_type === 'pickup'
                    ? form.preferred_session
                    : null,
            delivery_address:
                form.fulfillment_type === 'courier'
                    ? form.delivery_address.trim()
                    : null,
            requested_days: form.requested_days,
            complaints: form.complaints.trim() || null,
        });

        pushToast(toast, data.toast);
        form.complaints = '';
        selectedMemberFilterId.value = null;
        bookingFilter.value = 'active';
        activeView.value = 'bookings';

        router.reload({
            only: ['bookablePatients', 'bookings'],
        });

        if (typeof window !== 'undefined') {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    } catch (error) {
        form.errors = extractErrors(error);
    } finally {
        form.processing = false;
    }
};

const openCancelDialog = (booking: MedicineBookingItem): void => {
    cancellingBooking.value = booking;
    cancelDialogVisible.value = true;
};

const confirmCancel = async (): Promise<void> => {
    if (!cancellingBooking.value || cancelProcessing.value) {
        return;
    }

    cancelProcessing.value = true;

    try {
        const { data } = await http.delete(
            destroyMedicineBooking(cancellingBooking.value.id).url,
        );

        pushToast(toast, data.toast);
        cancelDialogVisible.value = false;
        cancellingBooking.value = null;
        router.reload({
            only: ['bookablePatients', 'bookings'],
        });
    } catch (error: unknown) {
        const err = error as { response?: { data?: { message?: string } } };

        pushToast(toast, {
            type: 'error',
            message:
                err.response?.data?.message ??
                'Could not cancel medicine booking. Please refresh and try again.',
        });
    } finally {
        cancelProcessing.value = false;
    }
};

useEchoPublic(
    'medicine-booking-updates',
    'MedicineBookingUpdated',
    (payload: { familyToken?: string }) => {
        if (!isPageActive) {
            return;
        }

        if (
            payload?.familyToken &&
            payload.familyToken !== props.familyChannelToken
        ) {
            return;
        }

        router.reload({
            only: ['bookablePatients', 'bookings'],
        });
    },
);

const statusSeverity = (
    status: string,
): 'warn' | 'success' | 'info' | 'secondary' | 'danger' => {
    switch (status) {
        case 'ready':
            return 'success';
        case 'dispatched':
            return 'info';
        case 'completed':
            return 'secondary';
        case 'cancelled':
            return 'danger';
        default:
            return 'warn';
    }
};

const statusGuidance = (
    booking: MedicineBookingItem,
): { icon: string; tone: string; text: string } | null => {
    if (booking.status === 'pending') {
        return {
            icon: 'pi pi-clock',
            tone: 'amber',
            text: 'Request received — the clinic doctor is reviewing your history and preparing your medicines.',
        };
    }

    if (booking.status === 'ready') {
        return {
            icon: 'pi pi-check-circle',
            tone: 'emerald',
            text: 'Your medicines are packed and ready for pickup at the clinic counter!',
        };
    }

    if (booking.status === 'dispatched') {
        return {
            icon: 'pi pi-send',
            tone: 'sky',
            text: 'Your medicine parcel has been dispatched to your delivery address.',
        };
    }

    return null;
};

const progressStepsForOrder = (
    booking: MedicineBookingItem,
): Array<{ label: string; state: 'done' | 'current' | 'upcoming' }> => {
    const isCourier = booking.fulfillmentType === 'courier';
    const labels = isCourier
        ? ['Requested', 'Dispatched', 'Delivered']
        : ['Requested', 'Ready at Clinic', 'Collected'];

    let activeIndex = 0;

    if (booking.status === 'ready' || booking.status === 'dispatched') {
        activeIndex = 1;
    } else if (booking.status === 'completed') {
        activeIndex = 3;
    }

    return labels.map((label, idx) => ({
        label,
        state:
            idx < activeIndex
                ? 'done'
                : idx === activeIndex
                  ? 'current'
                  : 'upcoming',
    }));
};

const progressPercent = (booking: MedicineBookingItem): number => {
    if (booking.status === 'completed') {
        return 100;
    }

    if (booking.status === 'ready' || booking.status === 'dispatched') {
        return 55;
    }

    return 15;
};

const formatCurrency = (amount: string | null): string => {
    if (!amount) {
        return '₹0';
    }

    return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency: 'INR',
        maximumFractionDigits: 0,
    }).format(Number(amount));
};

const stepNumber = (base: number): number =>
    hasMultiplePatients.value ? base : base - 1;
</script>

<template>
    <div
        class="medicine-booking-page"
        :class="{ 'has-mobile-confirm-bar': activeView === 'book' }"
    >
        <Head
            :title="
                activeView === 'book' ? 'Book Medicine' : 'My Medicine Bookings'
            "
        />

        <!-- Clean Merged Header + Prominent 2-Way Segmented Switcher -->
        <header class="medicine-hero-bar">
            <div class="medicine-hero-bar__copy">
                <span class="care-page-header__eyebrow">
                    <i class="pi pi-box"></i>
                    Medicine Refill &amp; Orders
                </span>
                <h1 class="care-page-header__title">
                    {{
                        activeView === 'book'
                            ? 'Book Medicine'
                            : 'My Medicine Bookings'
                    }}
                </h1>
                <p class="care-page-header__sub">
                    {{
                        activeView === 'book'
                            ? 'Order medicines for clinic pickup or courier delivery — for yourself or family.'
                            : 'Track live order status, prepared medicines, instructions, and past refills.'
                    }}
                </p>
            </div>

            <div
                class="medicine-segmented-switcher"
                role="tablist"
                aria-label="Medicine sections"
            >
                <button
                    type="button"
                    role="tab"
                    :aria-selected="activeView === 'book'"
                    class="segmented-tab"
                    :class="{ 'is-active': activeView === 'book' }"
                    @click="openBookMedicineView"
                >
                    <i class="pi pi-plus-circle"></i>
                    <span>Book Medicine</span>
                </button>

                <button
                    type="button"
                    role="tab"
                    :aria-selected="activeView === 'bookings'"
                    class="segmented-tab"
                    :class="{ 'is-active': activeView === 'bookings' }"
                    @click="openBookingsView(null, 'active')"
                >
                    <i class="pi pi-list-check"></i>
                    <span>My Bookings</span>
                    <span
                        class="segmented-tab__badge"
                        :class="{ 'is-live': activeBookings.length > 0 }"
                    >
                        <span
                            v-if="activeBookings.length > 0"
                            class="segmented-tab__dot"
                        ></span>
                        {{
                            activeBookings.length > 0
                                ? `${activeBookings.length} active`
                                : bookings.length
                        }}
                    </span>
                </button>
            </div>
        </header>

        <!-- ================================================================ -->
        <!-- VIEW 1: BOOK MEDICINE (Flagship Booking.vue Polish & Ticket UI)  -->
        <!-- ================================================================ -->
        <template v-if="activeView === 'book'">
            <!-- Active Booking Lock Banner (if selected member already has active request) -->
            <Message
                v-if="selectedPatientActiveBooking"
                severity="warn"
                :closable="false"
                class="w-full"
            >
                <div class="active-order-banner__body">
                    <div>
                        <strong>
                            {{ selectedPatient?.shortName }} already has an
                            active medicine booking ({{
                                selectedPatientActiveBooking.statusLabel
                            }})
                        </strong>
                        <p>
                            {{ selectedPatientActiveBooking.fulfillmentLabel }}
                            <span
                                v-if="
                                    selectedPatientActiveBooking.preferredDate
                                "
                            >
                                ·
                                {{ selectedPatientActiveBooking.preferredDate }}
                                ({{
                                    selectedPatientActiveBooking.preferredSession
                                }})
                            </span>
                        </p>
                    </div>
                    <Button
                        type="button"
                        label="Track My Order"
                        icon="pi pi-arrow-right"
                        icon-pos="right"
                        size="small"
                        severity="secondary"
                        outlined
                        @click="
                            openBookingsView(
                                selectedPatient?.id ?? null,
                                'active',
                            )
                        "
                    />
                </div>
            </Message>

            <form class="booking-split-layout" @submit.prevent="submit">
                <!-- Left Column: Guided Medicine Booking Card -->
                <section class="care-card booking-form-card">
                    <!-- Step 1: Who needs medicine? (only when dependents exist) -->
                    <div v-if="hasMultiplePatients" class="booking-step">
                        <div class="step-heading">
                            <span class="step-badge">1</span>
                            <div class="step-heading__copy">
                                <h3 class="step-title">Who needs medicine?</h3>
                                <p class="step-sub">
                                    Select yourself or a linked dependent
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
                                    <strong>{{ member.name }}</strong>
                                    <span
                                        class="member-card__status"
                                        :class="
                                            member.activeBooking
                                                ? 'is-booked'
                                                : 'is-open'
                                        "
                                    >
                                        {{
                                            member.activeBooking
                                                ? `Active · ${member.activeBooking.statusLabel}`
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

                    <!-- Step 2: Request Type & Supply Days -->
                    <div class="booking-step">
                        <div class="step-heading">
                            <span class="step-badge">{{ stepNumber(2) }}</span>
                            <div class="step-heading__copy">
                                <h3 class="step-title">
                                    Medicine Request &amp; Supply Days
                                </h3>
                            </div>
                            <span
                                v-if="form.requested_days"
                                class="step-selected-chip"
                            >
                                {{ form.requested_days }} Days
                            </span>
                        </div>

                        <div class="choice-cards-grid">
                            <button
                                type="button"
                                class="choice-card"
                                :class="{
                                    'is-active': form.request_type === 'repeat',
                                }"
                                @click="form.request_type = 'repeat'"
                            >
                                <i
                                    v-if="form.request_type === 'repeat'"
                                    class="pi pi-check-circle choice-card__check"
                                ></i>
                                <span
                                    class="choice-card__icon choice-card__icon--teal"
                                >
                                    <i class="pi pi-refresh"></i>
                                </span>
                                <span class="choice-card__copy">
                                    <strong>Repeat Ongoing Medicine</strong>
                                    <small>
                                        Refill your regular prescription
                                    </small>
                                </span>
                            </button>

                            <button
                                type="button"
                                class="choice-card"
                                :class="{
                                    'is-active':
                                        form.request_type === 'new_complaints',
                                }"
                                @click="form.request_type = 'new_complaints'"
                            >
                                <i
                                    v-if="
                                        form.request_type === 'new_complaints'
                                    "
                                    class="pi pi-check-circle choice-card__check"
                                ></i>
                                <span
                                    class="choice-card__icon choice-card__icon--amber"
                                >
                                    <i class="pi pi-heart"></i>
                                </span>
                                <span class="choice-card__copy">
                                    <strong>New Complaints</strong>
                                    <small>
                                        Share new or changed symptoms
                                    </small>
                                </span>
                            </button>
                        </div>
                        <InputError :message="form.errors.request_type" />

                        <div class="days-inline-row">
                            <span class="days-picker__label">
                                Supply Duration:
                            </span>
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

                            <div v-if="useCustomDays" class="custom-days-input">
                                <InputNumber
                                    v-model="form.requested_days"
                                    :min="1"
                                    :max="180"
                                    suffix=" days"
                                    show-buttons
                                    size="small"
                                    placeholder="e.g. 10"
                                />
                            </div>
                        </div>
                        <InputError :message="form.errors.requested_days" />
                    </div>

                    <!-- Step 3: Pickup or Courier Delivery -->
                    <div class="booking-step">
                        <div class="step-heading">
                            <span class="step-badge">{{ stepNumber(3) }}</span>
                            <div class="step-heading__copy">
                                <h3 class="step-title">
                                    Pickup or Courier Delivery
                                </h3>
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
                                    <small>
                                        Collect packed medicines at desk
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
                                    <small>
                                        Delivered to your home address
                                    </small>
                                </span>
                            </button>
                        </div>
                        <InputError :message="form.errors.fulfillment_type" />

                        <!-- Pickup Date & Session (Matching Booking.vue visual craft) -->
                        <div
                            v-if="form.fulfillment_type === 'pickup'"
                            class="fulfillment-details"
                        >
                            <div class="field-group">
                                <span class="field-label">
                                    Preferred Pickup Day
                                </span>
                                <div class="pickup-dates-grid">
                                    <button
                                        v-for="option in pickupDateOptions"
                                        :key="option.value"
                                        type="button"
                                        class="pickup-date-btn"
                                        :class="{
                                            'is-active':
                                                form.preferred_date ===
                                                option.value,
                                        }"
                                        @click="
                                            form.preferred_date = option.value
                                        "
                                    >
                                        <i
                                            v-if="
                                                form.preferred_date ===
                                                option.value
                                            "
                                            class="pi pi-check-circle pickup-date-btn__check"
                                        ></i>
                                        <span class="pickup-date-btn__short">
                                            {{ option.shortLabel }}
                                        </span>
                                        <strong class="pickup-date-btn__day">
                                            {{ option.dayLabel }}
                                        </strong>
                                    </button>
                                </div>
                                <InputError
                                    :message="form.errors.preferred_date"
                                />
                            </div>

                            <div class="field-group">
                                <span class="field-label">
                                    Preferred Session
                                </span>
                                <div class="session-toggle-grid">
                                    <button
                                        type="button"
                                        class="session-card-btn"
                                        :class="{
                                            'is-active':
                                                form.preferred_session ===
                                                'morning',
                                        }"
                                        @click="
                                            form.preferred_session = 'morning'
                                        "
                                    >
                                        <span
                                            class="session-icon-box session-icon-box--morning"
                                        >
                                            <i class="pi pi-sun"></i>
                                        </span>
                                        <span class="session-card-btn__copy">
                                            <strong>Morning</strong>
                                            <small>Morning clinic hours</small>
                                        </span>
                                    </button>
                                    <button
                                        type="button"
                                        class="session-card-btn"
                                        :class="{
                                            'is-active':
                                                form.preferred_session ===
                                                'evening',
                                        }"
                                        @click="
                                            form.preferred_session = 'evening'
                                        "
                                    >
                                        <span
                                            class="session-icon-box session-icon-box--evening"
                                        >
                                            <i class="pi pi-moon"></i>
                                        </span>
                                        <span class="session-card-btn__copy">
                                            <strong>Evening</strong>
                                            <small>Evening clinic hours</small>
                                        </span>
                                    </button>
                                </div>
                                <InputError
                                    :message="form.errors.preferred_session"
                                />
                            </div>
                        </div>

                        <!-- Courier Delivery Address -->
                        <div v-else class="fulfillment-details">
                            <div class="field-group">
                                <div class="field-label-row">
                                    <label
                                        for="delivery_address"
                                        class="field-label"
                                    >
                                        Delivery Address
                                    </label>
                                    <span class="field-hint">
                                        Auto-filled from profile — edit if
                                        needed
                                    </span>
                                </div>
                                <Textarea
                                    id="delivery_address"
                                    v-model="form.delivery_address"
                                    rows="2"
                                    auto-resize
                                    fluid
                                    placeholder="Enter full delivery address with landmark and city..."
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

                    <!-- Step 4: Symptoms / Notes (Optional, Compact & Always Visible) -->
                    <div class="booking-step booking-step--last">
                        <div class="step-heading">
                            <span class="step-badge">{{ stepNumber(4) }}</span>
                            <div class="step-heading__copy">
                                <h3 class="step-title">
                                    Symptoms or Notes
                                    <span class="optional-tag">Optional</span>
                                </h3>
                                <p class="step-sub">
                                    Tap quick symptoms or share anything for the
                                    doctor before packing
                                </p>
                            </div>
                        </div>

                        <QuickVisitReasons
                            v-model="form.complaints"
                            input-id="medicine_complaints"
                            variant="patient"
                            compact
                            placeholder="Share symptoms, progress since last visit, or special requests (optional)..."
                        />
                        <InputError :message="form.errors.complaints" />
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
                                    form.request_type === 'repeat'
                                        ? 'Repeat Medicine'
                                        : 'New Complaints'
                                }}
                            </div>
                            <div class="ticket-hero__sub">
                                {{
                                    form.requested_days
                                        ? `${form.requested_days} days supply requested`
                                        : 'Doctor will set supply duration'
                                }}
                            </div>
                        </div>

                        <div class="ticket-perforation" aria-hidden="true">
                            <span
                                class="ticket-notch ticket-notch--left"
                            ></span>
                            <span
                                class="ticket-notch ticket-notch--right"
                            ></span>
                        </div>

                        <div class="ticket-details-list">
                            <div class="ticket-detail-row">
                                <span class="ticket-detail-row__label">
                                    <i class="pi pi-user"></i> Patient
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
                                v-if="form.fulfillment_type === 'pickup'"
                                class="ticket-detail-row"
                            >
                                <span class="ticket-detail-row__label">
                                    <i class="pi pi-calendar"></i> Pickup
                                </span>
                                <strong class="ticket-detail-row__value">
                                    {{ selectedPickupDateOption?.label }} ·
                                    {{
                                        form.preferred_session === 'evening'
                                            ? 'Evening'
                                            : 'Morning'
                                    }}
                                </strong>
                            </div>

                            <div
                                v-else-if="form.delivery_address.trim()"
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
                                    <i class="pi pi-comment"></i> Symptoms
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
                            <p class="ticket-reassurance">
                                <i class="pi pi-shield"></i>
                                Doctor reviews your history before packing
                                medicines
                            </p>
                        </div>
                    </section>
                </aside>
            </form>

            <!-- Mobile Branded Floating Confirm Bar (matching Booking.vue) -->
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
                                    ? `Pickup · ${selectedPickupDateOption?.shortLabel || ''}`
                                    : 'Courier Delivery'
                            }}
                        </strong>
                        <small>
                            {{ selectedPatient?.shortName || 'Self' }} ·
                            {{
                                form.request_type === 'repeat'
                                    ? 'Repeat'
                                    : 'New'
                            }}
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
                    <span>{{
                        form.processing ? 'Booking...' : 'Confirm'
                    }}</span>
                </button>
            </div>
        </template>

        <!-- ================================================================ -->
        <!-- VIEW 2: MY MEDICINE BOOKINGS (Clean Tracker & Prepared Medicines)-->
        <!-- ================================================================ -->
        <section v-else class="orders-section">
            <!-- ONE Unified Clean Filter Card (Zero Stacked Bar Clutter!) -->
            <div v-if="bookings.length > 0" class="care-card orders-toolbar">
                <div class="orders-toolbar__main">
                    <div class="subfilter-pills" role="tablist">
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="bookingFilter === 'active'"
                            class="subfilter-pill"
                            :class="{ 'is-active': bookingFilter === 'active' }"
                            @click="bookingFilter = 'active'"
                        >
                            <i class="pi pi-clock"></i>
                            <span>Active</span>
                            <span class="subfilter-pill__count">
                                {{ memberActiveCount }}
                            </span>
                        </button>

                        <button
                            type="button"
                            role="tab"
                            :aria-selected="bookingFilter === 'past'"
                            class="subfilter-pill"
                            :class="{ 'is-active': bookingFilter === 'past' }"
                            @click="bookingFilter = 'past'"
                        >
                            <i class="pi pi-history"></i>
                            <span>Past</span>
                            <span class="subfilter-pill__count">
                                {{ memberPastCount }}
                            </span>
                        </button>

                        <button
                            type="button"
                            role="tab"
                            :aria-selected="bookingFilter === 'all'"
                            class="subfilter-pill"
                            :class="{ 'is-active': bookingFilter === 'all' }"
                            @click="bookingFilter = 'all'"
                        >
                            <i class="pi pi-list"></i>
                            <span>All</span>
                            <span class="subfilter-pill__count">
                                {{ memberScopedBookings.length }}
                            </span>
                        </button>
                    </div>

                    <div class="orders-toolbar__right">
                        <span class="orders-live-pill">
                            <span class="orders-live-pill__dot"></span>
                            Live
                        </span>
                        <Button
                            type="button"
                            label="Book Medicine"
                            icon="pi pi-plus"
                            size="small"
                            class="nav-cta-btn"
                            @click="openBookMedicineView"
                        />
                    </div>
                </div>

                <!-- Optional Family Member Chips (only when dependents exist) -->
                <div
                    v-if="hasMultiplePatients"
                    class="orders-toolbar__family"
                    aria-label="Filter medicine bookings by family member"
                >
                    <span class="family-filter-label">
                        <i class="pi pi-users"></i>
                        Family:
                    </span>
                    <div class="family-filter-chips">
                        <button
                            type="button"
                            class="family-chip"
                            :class="{
                                'is-active': selectedMemberFilterId === null,
                            }"
                            @click="selectedMemberFilterId = null"
                        >
                            <span>All Family</span>
                            <span class="family-chip__count">
                                {{ countBookingsForMember(null) }}
                            </span>
                        </button>

                        <button
                            v-for="member in bookablePatients"
                            :key="member.id"
                            type="button"
                            class="family-chip"
                            :class="{
                                'is-active':
                                    selectedMemberFilterId === member.id,
                            }"
                            @click="selectedMemberFilterId = member.id"
                        >
                            <span class="family-chip__avatar">
                                {{ memberInitial(member.shortName) }}
                            </span>
                            <span>{{ member.shortName }}</span>
                            <span class="family-chip__count">
                                {{ countBookingsForMember(member.id) }}
                            </span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Empty State: No bookings at all -->
            <div v-if="bookings.length === 0" class="care-card orders-empty">
                <span class="orders-empty__icon">
                    <i class="pi pi-box"></i>
                </span>
                <strong>No medicine bookings yet</strong>
                <p>
                    Order a repeat refill or request medicines for new symptoms
                    — for clinic pickup or courier delivery.
                </p>
                <Button
                    type="button"
                    label="Book Medicine Now"
                    icon="pi pi-plus-circle"
                    size="small"
                    class="empty-cta-btn"
                    @click="openBookMedicineView"
                />
            </div>

            <!-- Empty State: None matching current filter -->
            <div
                v-else-if="visibleBookings.length === 0"
                class="care-card orders-empty"
            >
                <span class="orders-empty__icon">
                    <i class="pi pi-inbox"></i>
                </span>
                <strong>
                    No
                    {{
                        bookingFilter === 'active'
                            ? 'active'
                            : bookingFilter === 'past'
                              ? 'past'
                              : ''
                    }}
                    medicine bookings
                </strong>
                <p>
                    {{
                        bookingFilter === 'active'
                            ? 'You have no active medicine requests right now.'
                            : 'Try viewing all orders or book a new medicine refill.'
                    }}
                </p>
                <div class="orders-empty__actions">
                    <Button
                        v-if="bookingFilter !== 'all'"
                        type="button"
                        label="Show All Orders"
                        severity="secondary"
                        outlined
                        size="small"
                        @click="
                            bookingFilter = 'all';
                            selectedMemberFilterId = null;
                        "
                    />
                    <Button
                        type="button"
                        label="Book Medicine"
                        icon="pi pi-plus"
                        size="small"
                        @click="openBookMedicineView"
                    />
                </div>
            </div>

            <!-- Bookings Grid (Full Spotlight when 1 order, Clean 2-Col Grid when 2+) -->
            <div
                v-else
                class="orders-grid"
                :class="{ 'orders-grid--single': visibleBookings.length === 1 }"
            >
                <article
                    v-for="item in visibleBookings"
                    :key="item.id"
                    class="care-card order-card"
                    :class="{
                        'order-card--active': isActiveStatus(item.status),
                        'order-card--cancelled': item.status === 'cancelled',
                    }"
                >
                    <!-- Card Header -->
                    <div class="order-card__top">
                        <div class="order-card__identity">
                            <span
                                class="order-card__avatar"
                                :class="{
                                    'is-active': isActiveStatus(item.status),
                                }"
                            >
                                {{ memberInitial(item.patientName) }}
                            </span>
                            <div class="order-card__who">
                                <strong>{{ item.patientName }}</strong>
                                <span class="order-card__meta">
                                    Order #MB-{{ item.id }} ·
                                    {{ item.createdAtLabel }}
                                </span>
                            </div>
                        </div>
                        <Tag
                            :value="item.statusLabel"
                            :severity="statusSeverity(item.status)"
                            rounded
                        />
                    </div>

                    <!-- Connected 3-Step Visual Progress Tracker -->
                    <div
                        v-if="item.status !== 'cancelled'"
                        class="order-tracker"
                        aria-label="Order progress"
                    >
                        <div class="order-tracker__bar">
                            <div
                                class="order-tracker__fill"
                                :style="{
                                    width: `${progressPercent(item)}%`,
                                }"
                            ></div>
                        </div>
                        <div class="order-tracker__steps">
                            <div
                                v-for="(step, idx) in progressStepsForOrder(
                                    item,
                                )"
                                :key="step.label"
                                class="order-step"
                                :class="`is-${step.state}`"
                            >
                                <span class="order-step__dot">
                                    <i
                                        v-if="step.state === 'done'"
                                        class="pi pi-check"
                                    ></i>
                                    <span v-else>{{ idx + 1 }}</span>
                                </span>
                                <span class="order-step__label">
                                    {{ step.label }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Plain-English Status Callout for Active Orders -->
                    <div
                        v-if="statusGuidance(item)"
                        class="order-guidance"
                        :class="`order-guidance--${statusGuidance(item)?.tone}`"
                    >
                        <i :class="statusGuidance(item)?.icon"></i>
                        <span>{{ statusGuidance(item)?.text }}</span>
                    </div>

                    <!-- Quick Metadata Badges -->
                    <div class="order-card__badges">
                        <span class="order-pill">
                            <i
                                :class="
                                    item.fulfillmentType === 'courier'
                                        ? 'pi pi-send'
                                        : 'pi pi-building'
                                "
                            ></i>
                            {{ item.fulfillmentLabel }}
                        </span>
                        <span class="order-pill">
                            <i class="pi pi-refresh"></i>
                            {{ item.requestTypeLabel }}
                        </span>
                        <span
                            v-if="item.daysPrescription || item.requestedDays"
                            class="order-pill"
                        >
                            <i class="pi pi-clock"></i>
                            {{ item.daysPrescription || item.requestedDays }}
                            days
                        </span>
                        <span
                            v-if="item.followUpDate"
                            class="order-pill order-pill--teal"
                        >
                            <i class="pi pi-calendar"></i>
                            Follow-up: {{ item.followUpDate }}
                        </span>
                    </div>

                    <!-- Pickup / Delivery & Patient Notes -->
                    <div
                        v-if="
                            item.preferredDate ||
                            item.deliveryAddress ||
                            item.complaints
                        "
                        class="order-card__details"
                    >
                        <p v-if="item.preferredDate" class="order-card__line">
                            <span><i class="pi pi-calendar"></i> Pickup:</span>
                            {{ item.preferredDate }} ·
                            {{ item.preferredSession }}
                        </p>
                        <p v-if="item.deliveryAddress" class="order-card__line">
                            <span
                                ><i class="pi pi-map-marker"></i> Address:</span
                            >
                            {{ item.deliveryAddress }}
                        </p>
                        <p v-if="item.complaints" class="order-card__line">
                            <span><i class="pi pi-comment"></i> Notes:</span>
                            {{ item.complaints }}
                        </p>
                    </div>

                    <!-- Prepared Medicines, Doctor Instructions & Billing -->
                    <div
                        v-if="
                            item.medicines.length > 0 ||
                            item.medicationInstructions ||
                            item.amount
                        "
                        class="order-dispensed-box"
                    >
                        <div class="order-dispensed-box__header">
                            <span class="order-dispensed-box__title">
                                <i class="pi pi-check-circle"></i>
                                Prepared Medicines
                            </span>
                            <span
                                v-if="item.medicines.length > 0"
                                class="order-dispensed-box__count"
                            >
                                {{ item.medicines.length }}
                                {{
                                    item.medicines.length === 1
                                        ? 'medicine'
                                        : 'medicines'
                                }}
                            </span>
                        </div>

                        <div
                            v-if="item.medicines.length > 0"
                            class="order-med-chips"
                        >
                            <span
                                v-for="med in item.medicines"
                                :key="med.id"
                                class="order-med-chip"
                            >
                                <i class="pi pi-box"></i>
                                {{ med.label }}
                                <small v-if="med.quantity > 1">
                                    ×{{ med.quantity }}
                                </small>
                            </span>
                        </div>

                        <p
                            v-if="item.medicationInstructions"
                            class="order-instruction-box"
                        >
                            <strong>Instructions:</strong>
                            {{ item.medicationInstructions }}
                        </p>

                        <div v-if="item.amount" class="order-card__fee">
                            <span>
                                Total Fee:
                                <b>{{ formatCurrency(item.amount) }}</b>
                            </span>
                            <Tag
                                :value="
                                    item.paymentStatus === 'paid'
                                        ? `Paid (${item.paymentType || 'Clinic'})`
                                        : 'Pay at Pickup / Delivery'
                                "
                                :severity="
                                    item.paymentStatus === 'paid'
                                        ? 'success'
                                        : 'warn'
                                "
                                rounded
                            />
                        </div>
                    </div>

                    <!-- Card Actions Footer -->
                    <div
                        v-if="
                            item.canCancel ||
                            (item.status === 'completed' &&
                                !memberHasActiveBooking(item.patientId))
                        "
                        class="order-card__actions"
                    >
                        <Button
                            v-if="item.canCancel"
                            type="button"
                            label="Cancel Request"
                            icon="pi pi-times"
                            severity="danger"
                            outlined
                            size="small"
                            @click="openCancelDialog(item)"
                        />
                        <Button
                            v-if="
                                item.status === 'completed' &&
                                !memberHasActiveBooking(item.patientId)
                            "
                            type="button"
                            label="Order Refill Again"
                            icon="pi pi-replay"
                            severity="primary"
                            outlined
                            size="small"
                            @click="reorderFromPastBooking(item)"
                        />
                    </div>
                </article>
            </div>
        </section>

        <!-- Cancel Confirmation Dialog -->
        <Dialog
            v-model:visible="cancelDialogVisible"
            modal
            header="Cancel Medicine Booking"
            :style="{ width: '28rem', maxWidth: '94vw' }"
        >
            <p class="cancel-dialog-copy">
                Are you sure you want to cancel medicine booking
                <strong>#MB-{{ cancellingBooking?.id }}</strong> for
                <strong>{{ cancellingBooking?.patientName }}</strong
                >?
            </p>
            <template #footer>
                <div class="cancel-dialog-actions">
                    <Button
                        type="button"
                        label="Keep Request"
                        severity="secondary"
                        outlined
                        :disabled="cancelProcessing"
                        @click="cancelDialogVisible = false"
                    />
                    <Button
                        type="button"
                        label="Yes, Cancel"
                        severity="danger"
                        icon="pi pi-times"
                        :loading="cancelProcessing"
                        @click="confirmCancel"
                    />
                </div>
            </template>
        </Dialog>
    </div>
</template>

<style scoped>
.medicine-booking-page {
    display: flex;
    flex-direction: column;
    gap: 1.05rem;
}

.medicine-booking-page :deep(.p-button:not(.w-full)) {
    width: auto;
    flex-shrink: 0;
    white-space: nowrap;
}

/* Merged Hero + Prominent 2-Way Segmented Switcher */
.medicine-hero-bar {
    display: flex;
    align-items: flex-end;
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
    background: #ffffff;
    border: 1px solid #dce8e2;
    border-radius: 20px;
    box-shadow: 0 4px 16px rgba(15, 45, 38, 0.04);
}

.active-order-banner__body {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.8rem;
    flex-wrap: wrap;
    width: 100%;
}

.active-order-banner__body p {
    margin: 0.18rem 0 0;
    font-size: 0.88rem;
}

/* ============================================================ */
/* VIEW 1: BOOK MEDICINE (Flagship Booking.vue Polish)          */
/* ============================================================ */
.booking-split-layout {
    display: grid;
    grid-template-columns: minmax(0, 1.5fr) minmax(19.5rem, 0.88fr);
    gap: 1.2rem;
    align-items: start;
}

.booking-form-card {
    overflow: hidden;
}

.booking-step {
    display: flex;
    flex-direction: column;
    gap: 0.78rem;
    padding: 1.05rem 1.25rem;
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
    font-size: 0.74rem;
    font-weight: 700;
    padding: 0.12rem 0.52rem;
    border-radius: 999px;
    background: #f1f5f9;
    color: #475569;
}

.step-sub {
    margin: 0.12rem 0 0;
    font-size: 0.86rem;
    color: #435751;
}

/* Tactile Member Cards */
.member-cards-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(13rem, 1fr));
    gap: 0.55rem;
}

.member-card {
    position: relative;
    display: flex;
    align-items: center;
    gap: 0.62rem;
    padding: 0.68rem 0.8rem;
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
    min-width: 0;
    padding-right: 1.2rem;
}

.member-card__copy strong {
    font-size: 0.9rem;
    font-weight: 800;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.member-card__status {
    font-size: 0.72rem;
    font-weight: 700;
}

.member-card__status.is-open {
    color: #059669;
}

.member-card__status.is-booked {
    color: #d97706;
}

.member-card__check {
    position: absolute;
    top: 0.55rem;
    right: 0.6rem;
    color: #0f766e;
    font-size: 0.92rem;
}

/* Tactile Choice Cards with Active Checkmarks */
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
    padding: 0.82rem 0.95rem;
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

.choice-card__icon--amber {
    background: #fef3c7;
    color: #d97706;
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
    padding-right: 1rem;
}

.choice-card__copy strong {
    font-size: 0.95rem;
    font-weight: 800;
}

.choice-card__copy small {
    font-size: 0.8rem;
    color: #435751;
}

.days-inline-row {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.5rem 0.65rem;
}

.days-picker__label,
.field-label {
    font-size: 0.84rem;
    font-weight: 800;
    color: #13221e;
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
    gap: 0.42rem;
}

.days-pill {
    padding: 0.42rem 0.88rem;
    border-radius: 999px;
    border: 1.5px solid #d4e6de;
    background: #ffffff;
    color: #13221e;
    font-family: inherit;
    font-size: 0.86rem;
    font-weight: 800;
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
}

.custom-days-input {
    width: 10.5rem;
}

.fulfillment-details {
    display: flex;
    flex-direction: column;
    gap: 0.8rem;
    padding-top: 0.15rem;
}

.field-group {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
}

/* Date Cards (matching Booking.vue) */
.pickup-dates-grid {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    gap: 0.45rem;
}

.pickup-date-btn {
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.12rem;
    padding: 0.58rem 0.3rem;
    border-radius: 13px;
    border: 1.5px solid #d4e6de;
    background: #ffffff;
    color: #13221e;
    font-family: inherit;
    cursor: pointer;
    transition: all 0.15s ease;
}

.pickup-date-btn:hover {
    border-color: #0f766e;
}

.pickup-date-btn.is-active {
    border-color: #0f766e;
    background: linear-gradient(180deg, #0f766e 0%, #115e59 100%);
    color: #ffffff;
    box-shadow: 0 5px 14px -8px rgba(15, 118, 110, 0.55);
}

.pickup-date-btn__check {
    position: absolute;
    top: 0.28rem;
    right: 0.3rem;
    font-size: 0.65rem;
    opacity: 0.9;
}

.pickup-date-btn__short {
    font-size: 0.72rem;
    font-weight: 700;
    opacity: 0.85;
}

.pickup-date-btn__day {
    font-size: 0.9rem;
    font-weight: 800;
}

/* Rich Morning / Evening Session Cards (matching Booking.vue) */
.session-toggle-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.65rem;
}

.session-card-btn {
    display: flex;
    align-items: center;
    gap: 0.68rem;
    padding: 0.68rem 0.85rem;
    border-radius: 13px;
    border: 1.5px solid #d4e6de;
    background: #ffffff;
    color: #13221e;
    font-family: inherit;
    text-align: left;
    cursor: pointer;
    transition: all 0.15s ease;
}

.session-card-btn:hover {
    border-color: #0f766e;
}

.session-card-btn.is-active {
    border-color: #0f766e;
    background: #e6f6f1;
    box-shadow: 0 4px 12px -8px rgba(15, 118, 110, 0.45);
}

.session-icon-box {
    width: 2.15rem;
    height: 2.15rem;
    border-radius: 10px;
    display: grid;
    place-items: center;
    font-size: 0.98rem;
    flex-shrink: 0;
}

.session-icon-box--morning {
    background: #fef3c7;
    color: #d97706;
}

.session-icon-box--evening {
    background: #e0e7ff;
    color: #4338ca;
}

.session-card-btn__copy {
    display: flex;
    flex-direction: column;
    gap: 0.08rem;
}

.session-card-btn__copy strong {
    font-size: 0.94rem;
    font-weight: 800;
}

.session-card-btn__copy small {
    font-size: 0.78rem;
    color: #435751;
}

/* Signature Boarding-Pass Order Ticket (matching Booking.vue with cut-out notches) */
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
}

.ticket-hero__title {
    font-size: 1.42rem;
    font-weight: 800;
    line-height: 1.2;
}

.ticket-hero__sub {
    font-size: 0.88rem;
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
}

.ticket-detail-row__note {
    max-width: 65%;
    font-weight: 600;
    font-size: 0.82rem;
    line-height: 1.38;
    word-break: break-word;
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

/* Mobile Floating Teal Confirm Bar (matching Booking.vue) */
.mobile-confirm-bar {
    display: none;
}

@media (max-width: 900px) {
    .medicine-booking-page.has-mobile-confirm-bar {
        padding-bottom: 5.5rem;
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

/* ============================================================ */
/* VIEW 2: MY MEDICINE BOOKINGS (Clean Tracker & Medicine Show) */
/* ============================================================ */
.orders-section {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.orders-toolbar {
    padding: 0.75rem 1rem;
    display: flex;
    flex-direction: column;
    gap: 0.7rem;
}

.orders-toolbar__main {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.subfilter-pills {
    display: flex;
    align-items: center;
    gap: 0.38rem;
    flex-wrap: wrap;
}

.subfilter-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.42rem 0.85rem;
    border-radius: 999px;
    border: 1.5px solid #dce8e2;
    background: #f8fbf9;
    color: #435751;
    font-family: inherit;
    font-size: 0.86rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.15s ease;
}

.subfilter-pill:hover {
    border-color: #0f766e;
    color: #0f766e;
}

.subfilter-pill.is-active {
    border-color: #0f766e;
    background: #0f766e;
    color: #ffffff;
}

.subfilter-pill__count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.32rem;
    height: 1.32rem;
    padding: 0 0.34rem;
    border-radius: 999px;
    background: #e2eee8;
    color: #214038;
    font-size: 0.74rem;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
}

.subfilter-pill.is-active .subfilter-pill__count {
    background: rgba(255, 255, 255, 0.22);
    color: #ffffff;
}

.orders-toolbar__right {
    display: inline-flex;
    align-items: center;
    gap: 0.65rem;
}

.orders-live-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.26rem 0.62rem;
    border-radius: 999px;
    background: #eefaf6;
    border: 1px solid #c6ece0;
    font-size: 0.76rem;
    font-weight: 800;
    color: #047857;
}

.orders-live-pill__dot {
    width: 0.44rem;
    height: 0.44rem;
    border-radius: 999px;
    background: #10b981;
    box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.22);
}

.nav-cta-btn {
    border-radius: 10px !important;
    font-weight: 700 !important;
}

.orders-toolbar__family {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    flex-wrap: wrap;
    padding-top: 0.62rem;
    border-top: 1px solid #e7f0ec;
}

.family-filter-label {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    font-size: 0.8rem;
    font-weight: 800;
    color: #435751;
}

.family-filter-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
}

.family-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.38rem;
    padding: 0.3rem 0.68rem 0.3rem 0.4rem;
    border-radius: 999px;
    border: 1.5px solid #dce8e2;
    background: #f8fbf9;
    color: #13221e;
    font-family: inherit;
    font-size: 0.82rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.15s ease;
}

.family-chip:hover {
    border-color: #0f766e;
}

.family-chip.is-active {
    border-color: #0f766e;
    background: #e5f5f0;
    color: #0f766e;
}

.family-chip__avatar {
    width: 1.45rem;
    height: 1.45rem;
    border-radius: 999px;
    background: #e2f1ea;
    color: #0f766e;
    font-size: 0.72rem;
    font-weight: 800;
    display: grid;
    place-items: center;
}

.family-chip.is-active .family-chip__avatar {
    background: #0f766e;
    color: #ffffff;
}

.family-chip__count {
    font-size: 0.72rem;
    font-weight: 800;
    padding: 0.06rem 0.38rem;
    border-radius: 999px;
    background: #ffffff;
    color: #435751;
}

.family-chip.is-active .family-chip__count {
    background: #0f766e;
    color: #ffffff;
}

/* Empty State */
.orders-empty {
    padding: 2.75rem 1.5rem;
    text-align: center;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.55rem;
    color: #435751;
}

.orders-empty__icon {
    width: 3.5rem;
    height: 3.5rem;
    border-radius: 16px;
    background: #e5f5f0;
    color: #0f766e;
    display: grid;
    place-items: center;
    font-size: 1.5rem;
}

.orders-empty strong {
    font-size: 1.1rem;
    color: #13221e;
}

.orders-empty p {
    margin: 0;
    font-size: 0.92rem;
    max-width: 26rem;
}

.orders-empty__actions {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.55rem;
    margin-top: 0.4rem;
    flex-wrap: wrap;
}

.empty-cta-btn {
    margin-top: 0.4rem;
    border-radius: 10px !important;
}

/* Orders Grid (Full Spotlight when 1 order, Clean 2-Col Grid when 2+) */
.orders-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 1rem;
    align-items: start;
}

.orders-grid--single {
    grid-template-columns: minmax(0, 44rem);
}

.order-card {
    padding: 1.15rem 1.25rem;
    display: flex;
    flex-direction: column;
    gap: 0.8rem;
}

.order-card--active {
    border-color: #99f6e4;
    background: linear-gradient(180deg, #ffffff 0%, #f8fdfb 100%);
}

.order-card--cancelled {
    opacity: 0.84;
}

.order-card__top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.65rem;
}

.order-card__identity {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    min-width: 0;
}

.order-card__avatar {
    width: 2.45rem;
    height: 2.45rem;
    border-radius: 12px;
    background: #edf5f1;
    color: #214038;
    font-size: 0.98rem;
    font-weight: 800;
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.order-card__avatar.is-active {
    background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%);
    color: #ffffff;
}

.order-card__who {
    display: flex;
    flex-direction: column;
    gap: 0.12rem;
    min-width: 0;
}

.order-card__who strong {
    font-size: 1.04rem;
    font-weight: 800;
    color: #13221e;
}

.order-card__meta {
    font-size: 0.8rem;
    color: #5b716a;
}

/* Connected 3-Step Visual Progress Tracker */
.order-tracker {
    display: flex;
    flex-direction: column;
    gap: 0.52rem;
    padding: 0.72rem 0.82rem;
    border-radius: 13px;
    background: #f5faf8;
    border: 1px solid #e1efe9;
}

.order-tracker__bar {
    width: 100%;
    height: 5px;
    border-radius: 999px;
    background: #dfece6;
    overflow: hidden;
}

.order-tracker__fill {
    height: 100%;
    border-radius: 999px;
    background: linear-gradient(90deg, #0f766e 0%, #14b8a6 100%);
    transition: width 0.3s ease;
}

.order-tracker__steps {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.35rem;
}

.order-step {
    display: flex;
    align-items: center;
    gap: 0.38rem;
    min-width: 0;
}

.order-step__dot {
    width: 1.38rem;
    height: 1.38rem;
    border-radius: 999px;
    display: grid;
    place-items: center;
    font-size: 0.68rem;
    font-weight: 800;
    flex-shrink: 0;
    background: #e2e8f0;
    color: #64748b;
}

.order-step.is-done .order-step__dot {
    background: #0f766e;
    color: #ffffff;
}

.order-step.is-current .order-step__dot {
    background: #fef3c7;
    color: #b45309;
    box-shadow: 0 0 0 2px #f59e0b;
}

.order-step__label {
    font-size: 0.75rem;
    font-weight: 700;
    color: #64748b;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.order-step.is-done .order-step__label {
    color: #0f766e;
}

.order-step.is-current .order-step__label {
    color: #13221e;
    font-weight: 800;
}

/* Plain-English Active Status Callout */
.order-guidance {
    display: flex;
    align-items: flex-start;
    gap: 0.48rem;
    padding: 0.62rem 0.8rem;
    border-radius: 11px;
    font-size: 0.84rem;
    font-weight: 600;
    line-height: 1.42;
}

.order-guidance i {
    margin-top: 0.14rem;
    flex-shrink: 0;
}

.order-guidance--amber {
    background: #fffbeb;
    border: 1px solid #fde68a;
    color: #92400e;
}

.order-guidance--emerald {
    background: #ecfdf5;
    border: 1px solid #a7f3d0;
    color: #065f46;
}

.order-guidance--sky {
    background: #f0f9ff;
    border: 1px solid #bae6fd;
    color: #075985;
}

.order-card__badges {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
}

.order-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.24rem 0.62rem;
    border-radius: 999px;
    background: #f1f7f4;
    color: #214038;
    font-size: 0.79rem;
    font-weight: 700;
}

.order-pill--teal {
    background: #dff4ee;
    color: #0f766e;
}

.order-card__details {
    display: flex;
    flex-direction: column;
    gap: 0.28rem;
}

.order-card__line {
    margin: 0;
    font-size: 0.88rem;
    color: #334155;
    line-height: 1.45;
}

.order-card__line span {
    font-weight: 800;
    color: #13221e;
    display: inline-flex;
    align-items: center;
    gap: 0.28rem;
    margin-right: 0.22rem;
}

.order-card__line span i {
    color: #0f766e;
    font-size: 0.78rem;
}

/* Prepared Medicines Box */
.order-dispensed-box {
    padding: 0.85rem 0.95rem;
    border-radius: 13px;
    background: #eff9f5;
    border: 1px solid #cce9de;
    display: flex;
    flex-direction: column;
    gap: 0.58rem;
}

.order-dispensed-box__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.order-dispensed-box__title {
    display: inline-flex;
    align-items: center;
    gap: 0.36rem;
    font-size: 0.84rem;
    font-weight: 800;
    color: #0f766e;
}

.order-dispensed-box__count {
    font-size: 0.74rem;
    font-weight: 800;
    color: #0f766e;
    background: #ffffff;
    padding: 0.14rem 0.52rem;
    border-radius: 999px;
    border: 1px solid #cde5db;
}

.order-med-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 0.38rem;
}

.order-med-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.28rem 0.62rem;
    border-radius: 9px;
    background: #ffffff;
    border: 1px solid #cde5db;
    font-size: 0.81rem;
    font-weight: 700;
    color: #13221e;
}

.order-med-chip i {
    color: #0f766e;
    font-size: 0.72rem;
}

.order-med-chip small {
    color: #0f766e;
    font-weight: 800;
}

.order-instruction-box {
    margin: 0;
    padding: 0.52rem 0.72rem;
    border-radius: 9px;
    background: #ffffff;
    border-left: 3px solid #0f766e;
    font-size: 0.85rem;
    color: #1e293b;
    line-height: 1.45;
}

.order-card__fee {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    flex-wrap: wrap;
    padding-top: 0.45rem;
    border-top: 1px dashed #c4e0d5;
    font-size: 0.9rem;
    color: #13221e;
}

.order-card__actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.5rem;
    padding-top: 0.45rem;
    border-top: 1px dashed #dce8e2;
}

.cancel-dialog-copy {
    margin: 0;
    font-size: 0.96rem;
    line-height: 1.55;
    color: #334155;
}

.cancel-dialog-actions {
    display: flex;
    justify-content: flex-end;
    gap: 0.55rem;
    width: 100%;
}

@media (max-width: 900px) {
    .booking-split-layout {
        grid-template-columns: minmax(0, 1fr);
    }

    .booking-summary-column {
        position: static;
    }

    .orders-grid,
    .orders-grid--single {
        grid-template-columns: minmax(0, 1fr);
    }
}

@media (max-width: 640px) {
    .care-page-header__title {
        font-size: 1.46rem;
    }

    .medicine-segmented-switcher {
        width: 100%;
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .segmented-tab {
        padding: 0.45rem 0.5rem;
        font-size: 0.84rem;
    }

    .choice-cards-grid,
    .session-toggle-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .pickup-dates-grid {
        grid-template-columns: repeat(auto-fill, minmax(4.6rem, 1fr));
    }

    .booking-step {
        padding: 0.95rem;
    }

    .order-step__label {
        font-size: 0.69rem;
    }
}
</style>
