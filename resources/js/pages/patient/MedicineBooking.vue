<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import {
    ArrowRight,
    Ban,
    Building2,
    CheckCircle2,
    Clock,
    Loader2,
    MapPin,
    MessageSquare,
    Package,
    Send,
    ShieldCheck,
    TrendingUp,
    Truck,
    User,
    Users,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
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
import {
    bookings as myMedicineBookings,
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

const DAY_PRESET_META: Record<number, string> = {
    4: 'Short',
    15: 'Standard',
    30: 'Monthly',
};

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

const otherOpenMembers = computed(() =>
    props.bookablePatients.filter(
        (p) =>
            p.id !== form.patient_id && !p.activeBooking && !p.bookingBlocked,
    ),
);

const disabledReason = computed<string>(() => {
    if (isAccountBookingBlocked.value) {
        return 'Online booking is restricted for this account.';
    }

    if (form.improvement_percentage === null) {
        return 'Select how much better you feel to confirm.';
    }

    if (
        form.fulfillment_type === 'courier' &&
        !form.delivery_address.trim()
    ) {
        return 'Enter your delivery address to confirm.';
    }

    return '';
});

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

const activeAlertIcon = (status: string): LucideIcon => {
    if (status === 'ready') {
        return Package;
    }

    if (status === 'dispatched') {
        return Send;
    }

    return Clock;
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
        const { data } = await http.post(
            storeMedicineBooking().url,
            {
                patient_id: form.patient_id,
                fulfillment_type: form.fulfillment_type,
                improvement_percentage: form.improvement_percentage,
                delivery_address:
                    form.fulfillment_type === 'courier'
                        ? form.delivery_address.trim()
                        : null,
                requested_days: form.requested_days,
                complaints: form.complaints.trim() || null,
            },
        );

        pushToast(toast, data.toast);
        router.visit(
            myMedicineBookings({
                query: { filter: 'active' },
            }).url,
        );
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

const stepIndex = (base: number): string =>
    String(hasMultiplePatients.value ? base : base - 1).padStart(2, '0');
</script>

<template>
    <div
        class="med-page"
        :class="{ 'has-mobile-confirm-bar': !selectedPatientActiveBooking }"
    >
        <Head title="Book Medicine" />

        <!-- Borderless Clean Header -->
        <header class="page-head">
            <div class="page-head__copy">
                <span class="page-eyebrow">Pharmacy</span>
                <h1 class="page-title">Book Medicine</h1>
                <p class="page-sub">
                    Request a refill for clinic pickup or home courier delivery.
                </p>
            </div>
        </header>

        <!-- Account Restricted Alert -->
        <section
            v-if="isAccountBookingBlocked"
            class="alert-banner alert-banner--danger"
            role="alert"
            aria-live="polite"
        >
            <span class="alert-banner__icon" aria-hidden="true">
                <Ban :size="17" />
            </span>
            <div class="alert-banner__copy">
                <span class="alert-banner__eyebrow">
                    Online Booking Restricted
                </span>
                <strong>
                    Online appointment &amp; medicine booking is disabled for
                    your family account
                </strong>
                <p>{{ accountBlockedReason }}</p>
            </div>
        </section>

        <!-- Main 2-Column Split (Single Column when Active Refill Pass Shown) -->
        <form
            class="med-grid"
            :class="{
                'med-grid--single': Boolean(selectedPatientActiveBooking),
            }"
            @submit.prevent="submit"
        >
            <div class="steps-col">
                <!-- Member Selector Card (family accounts) -->
                <section v-if="hasMultiplePatients" class="card step-card">
                    <div class="step-head">
                        <span class="step-num">01</span>
                        <h2 class="step-title">Booking For</h2>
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
                        class="member-select"
                        aria-label="Select family member"
                    >
                        <template #value>
                            <div v-if="selectedPatient" class="member-option">
                                <span class="member-option__avatar">
                                    {{ getInitials(selectedPatient.shortName) }}
                                </span>
                                <span class="member-option__name">
                                    {{ selectedPatient.name }}
                                </span>
                                <span
                                    class="member-option__status"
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
                            <span v-else class="member-placeholder">
                                Select family member
                            </span>
                        </template>

                        <template #option="{ option }">
                            <div class="member-option">
                                <span class="member-option__avatar">
                                    {{ getInitials(option.shortName) }}
                                </span>
                                <span class="member-option__name">
                                    {{ option.name }}
                                </span>
                                <span
                                    class="member-option__status"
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
                </section>

                <!-- Active Medicine Refill Pass (matches Booking.vue) -->
                <section
                    v-if="selectedPatientActiveBooking"
                    class="card active-pass-card"
                    role="status"
                    aria-live="polite"
                >
                    <div class="active-pass__top">
                        <div class="active-pass__copy">
                            <span class="active-pass__pill">
                                <component
                                    :is="
                                        activeAlertIcon(
                                            selectedPatientActiveBooking.status,
                                        )
                                    "
                                    :size="13"
                                    aria-hidden="true"
                                />
                                {{
                                    memberActiveStatusText(
                                        selectedPatientActiveBooking,
                                    )
                                }}
                            </span>
                            <h2 class="active-pass__title">
                                {{ selectedPatient?.shortName }} already has an
                                active request
                            </h2>
                            <p class="active-pass__desc">
                                Only one active refill request can be in
                                progress per family member. You can track status
                                or cancel pending requests in My Bookings.
                            </p>
                        </div>

                        <div class="active-pass__token">
                            <span>ORDER</span>
                            <strong>
                                #MB-{{ selectedPatientActiveBooking.id }}
                            </strong>
                        </div>
                    </div>

                    <div class="active-pass__meta">
                        <span class="pass-meta-pill">
                            <Truck
                                v-if="
                                    selectedPatientActiveBooking.fulfillmentType ===
                                    'courier'
                                "
                                :size="14"
                                aria-hidden="true"
                            />
                            <Building2 v-else :size="14" aria-hidden="true" />
                            {{ selectedPatientActiveBooking.fulfillmentLabel }}
                        </span>
                        <span
                            v-if="selectedPatientActiveBooking.requestedDays"
                            class="pass-meta-pill"
                        >
                            <Clock :size="14" aria-hidden="true" />
                            {{ selectedPatientActiveBooking.requestedDays }}
                            days
                        </span>
                        <span
                            v-if="
                                selectedPatientActiveBooking.improvementPercentage !==
                                null
                            "
                            class="pass-meta-pill"
                        >
                            <TrendingUp :size="14" aria-hidden="true" />
                            {{
                                selectedPatientActiveBooking.improvementPercentage
                            }}% better
                        </span>
                    </div>

                    <div class="active-pass__actions">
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
                            class="active-pass__cta"
                        >
                            <span>Track Order in My Bookings</span>
                            <ArrowRight :size="14" aria-hidden="true" />
                        </Link>
                    </div>

                    <div
                        v-if="otherOpenMembers.length > 0"
                        class="active-pass__switch"
                    >
                        <span class="active-pass__switch-label">
                            <Users :size="13" aria-hidden="true" />
                            Book for another family member:
                        </span>
                        <div class="active-pass__chips">
                            <button
                                v-for="member in otherOpenMembers"
                                :key="member.id"
                                type="button"
                                class="quick-member-btn"
                                @click="form.patient_id = member.id"
                            >
                                <span class="quick-member-btn__avatar">
                                    {{ getInitials(member.shortName) }}
                                </span>
                                <span>{{ member.shortName }}</span>
                            </button>
                        </div>
                    </div>
                </section>

                <!-- Separated Elevated Refill Request Step Cards -->
                <template v-else>
                    <!-- Step Card: Delivery Mode -->
                    <section class="card step-card">
                        <div class="step-head">
                            <span class="step-num">{{ stepIndex(2) }}</span>
                            <h2 class="step-title">Delivery Mode</h2>
                        </div>

                        <div class="mode-grid">
                            <button
                                type="button"
                                class="mode-card"
                                :class="{
                                    'is-active':
                                        form.fulfillment_type === 'pickup',
                                }"
                                @click="form.fulfillment_type = 'pickup'"
                            >
                                <span
                                    class="mode-icon mode-icon--teal"
                                    aria-hidden="true"
                                >
                                    <Building2 :size="17" />
                                </span>
                                <span class="mode-card__copy">
                                    <strong>Clinic Pickup</strong>
                                    <small>Collect at clinic counter</small>
                                </span>
                                <CheckCircle2
                                    v-if="form.fulfillment_type === 'pickup'"
                                    :size="18"
                                    class="select-check"
                                    aria-hidden="true"
                                />
                                <span
                                    v-else
                                    class="select-ring"
                                    aria-hidden="true"
                                />
                            </button>

                            <button
                                type="button"
                                class="mode-card"
                                :class="{
                                    'is-active':
                                        form.fulfillment_type === 'courier',
                                }"
                                @click="form.fulfillment_type = 'courier'"
                            >
                                <span
                                    class="mode-icon mode-icon--sky"
                                    aria-hidden="true"
                                >
                                    <Truck :size="17" />
                                </span>
                                <span class="mode-card__copy">
                                    <strong>Courier</strong>
                                    <small>Home delivery dispatch</small>
                                </span>
                                <CheckCircle2
                                    v-if="form.fulfillment_type === 'courier'"
                                    :size="18"
                                    class="select-check"
                                    aria-hidden="true"
                                />
                                <span
                                    v-else
                                    class="select-ring"
                                    aria-hidden="true"
                                />
                            </button>
                        </div>
                        <InputError :message="form.errors.fulfillment_type" />

                        <div
                            v-if="form.fulfillment_type === 'courier'"
                            class="courier-address-panel"
                        >
                            <label for="delivery_address" class="field-label">
                                <MapPin :size="14" aria-hidden="true" />
                                Delivery Address
                            </label>
                            <Textarea
                                id="delivery_address"
                                v-model="form.delivery_address"
                                rows="3"
                                fluid
                                placeholder="Full delivery address with landmark and city..."
                                :invalid="
                                    Boolean(form.errors.delivery_address)
                                "
                            />
                            <p class="courier-address-panel__hint">
                                Pre-filled from your profile — edit if
                                delivering elsewhere.
                            </p>
                            <InputError
                                :message="form.errors.delivery_address"
                            />
                        </div>
                    </section>

                    <!-- Step Card: Supply & Progress -->
                    <section class="card step-card">
                        <div class="step-head">
                            <span class="step-num">{{ stepIndex(3) }}</span>
                            <h2 class="step-title">Supply &amp; Progress</h2>
                        </div>

                        <div class="sub-block">
                            <span class="group-label">Supply Duration</span>
                            <div class="duration-grid">
                                <button
                                    v-for="days in DAY_PRESETS"
                                    :key="days"
                                    type="button"
                                    class="duration-tile"
                                    :class="{
                                        'is-active':
                                            !useCustomDays &&
                                            form.requested_days === days,
                                    }"
                                    @click="selectDayPreset(days)"
                                >
                                    <strong>{{ days }} days</strong>
                                    <small>{{ DAY_PRESET_META[days] }}</small>
                                </button>
                                <button
                                    type="button"
                                    class="duration-tile"
                                    :class="{ 'is-active': useCustomDays }"
                                    @click="enableCustomDays"
                                >
                                    <strong>Custom</strong>
                                    <small>1–180 days</small>
                                </button>
                            </div>

                            <div v-if="useCustomDays" class="custom-days-box">
                                <label
                                    for="custom_requested_days"
                                    class="custom-days-box__label"
                                >
                                    Custom duration (1–180 days)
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
                            <InputError :message="form.errors.requested_days" />
                        </div>

                        <div class="sub-block sub-block--divided">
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
                    </section>

                    <!-- Step Card: New Complaints (Optional) -->
                    <section class="card step-card">
                        <div class="step-head">
                            <span class="step-num">{{ stepIndex(4) }}</span>
                            <h2 class="step-title">New Complaints</h2>
                            <span class="optional-chip">Optional</span>
                        </div>

                        <QuickVisitReasons
                            v-model="form.complaints"
                            input-id="medicine_complaints"
                            variant="patient"
                            compact
                            placeholder="Any new symptoms to share with the doctor..."
                        />
                        <InputError :message="form.errors.complaints" />
                    </section>
                </template>
            </div>

            <!-- Right Column: Clean Sticky Order Summary -->
            <aside v-if="!selectedPatientActiveBooking" class="summary-col">
                <section class="card summary-card">
                    <div class="summary-hero">
                        <div class="summary-hero__top">
                            <span class="summary-hero__eyebrow">
                                <Package :size="13" aria-hidden="true" />
                                <span>Medicine Summary</span>
                            </span>
                            <span class="summary-hero__pill">
                                {{
                                    form.fulfillment_type === 'pickup'
                                        ? 'Pickup'
                                        : 'Courier'
                                }}
                            </span>
                        </div>
                        <div class="summary-hero__value">
                            {{
                                form.requested_days
                                    ? `${form.requested_days} Days Supply`
                                    : 'Medicine Refill'
                            }}
                        </div>
                        <div class="summary-hero__sub">
                            {{
                                form.fulfillment_type === 'pickup'
                                    ? 'Collect at clinic counter once ready'
                                    : 'Dispatched to your delivery address'
                            }}
                        </div>
                    </div>

                    <div class="summary-rows">
                        <div class="summary-row">
                            <span class="summary-row__label">
                                <User :size="14" aria-hidden="true" />
                                Member
                            </span>
                            <strong class="summary-row__value">
                                {{ selectedPatient?.shortName || 'Self' }}
                            </strong>
                        </div>

                        <div class="summary-row">
                            <span class="summary-row__label">
                                <Truck :size="14" aria-hidden="true" />
                                Mode
                            </span>
                            <strong class="summary-row__value">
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
                            class="summary-row"
                        >
                            <span class="summary-row__label">
                                <TrendingUp :size="14" aria-hidden="true" />
                                Feeling Better
                            </span>
                            <span
                                class="improvement-chip"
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

                        <div class="summary-row">
                            <span class="summary-row__label">
                                <Clock :size="14" aria-hidden="true" />
                                Duration
                            </span>
                            <strong class="summary-row__value">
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
                            class="summary-row summary-row--top"
                        >
                            <span class="summary-row__label">
                                <MapPin :size="14" aria-hidden="true" />
                                Address
                            </span>
                            <strong class="summary-row__note">
                                {{ form.delivery_address.trim() }}
                            </strong>
                        </div>

                        <div
                            v-if="form.complaints.trim()"
                            class="summary-row summary-row--top"
                        >
                            <span class="summary-row__label">
                                <MessageSquare :size="14" aria-hidden="true" />
                                Complaints
                            </span>
                            <strong class="summary-row__note">
                                {{ form.complaints.trim() }}
                            </strong>
                        </div>
                    </div>

                    <div class="summary-actions">
                        <button
                            type="submit"
                            class="primary-btn"
                            :disabled="!canSubmit || form.processing"
                        >
                            <Loader2
                                v-if="form.processing"
                                :size="15"
                                class="icon-spin"
                                aria-hidden="true"
                            />
                            <CheckCircle2
                                v-else
                                :size="15"
                                aria-hidden="true"
                            />
                            <span>{{
                                form.processing
                                    ? 'Confirming...'
                                    : 'Confirm Medicine Booking'
                            }}</span>
                        </button>

                        <p v-if="disabledReason" class="summary-hint">
                            {{ disabledReason }}
                        </p>
                        <p v-else class="reassurance">
                            <ShieldCheck :size="14" aria-hidden="true" />
                            <span>
                                Doctor reviews your history and prescribes
                                medicines before packing.
                            </span>
                        </p>
                    </div>
                </section>
            </aside>
        </form>

        <!-- Mobile Floating Confirm Bar -->
        <div
            v-if="!selectedPatientActiveBooking"
            class="mobile-confirm-bar"
            :class="{ 'is-disabled': !canSubmit }"
            aria-label="Medicine booking confirmation"
        >
            <div class="mobile-confirm-bar__info">
                <span class="mobile-confirm-bar__badge">
                    <Truck
                        v-if="form.fulfillment_type === 'courier'"
                        :size="14"
                        aria-hidden="true"
                    />
                    <Package v-else :size="14" aria-hidden="true" />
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
                <Loader2
                    v-if="form.processing"
                    :size="15"
                    class="icon-spin"
                    aria-hidden="true"
                />
                <CheckCircle2 v-else :size="15" aria-hidden="true" />
                <span>{{ form.processing ? 'Booking...' : 'Confirm' }}</span>
            </button>
        </div>
    </div>
</template>

<style scoped>
.med-page {
    display: flex;
    flex-direction: column;
    gap: 20px;
    width: 100%;
    min-width: 0;
}

/* Header */
.page-head {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
}

.page-head__copy {
    display: flex;
    flex-direction: column;
    gap: 3px;
    min-width: 0;
}

.page-eyebrow {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: var(--mc-brand, #0b6e5c);
}

.page-title {
    margin: 0;
    font-size: clamp(1.48rem, 2.2vw, 1.85rem);
    font-weight: 700;
    color: var(--mc-ink, #11181c);
    letter-spacing: -0.028em;
    line-height: 1.15;
}

.page-sub {
    margin: 2px 0 0;
    font-size: 13.5px;
    color: var(--mc-ink-2, #4c5b61);
    line-height: 1.5;
}

/* Alert Banner */
.alert-banner {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 13px 16px;
    border-radius: 12px;
}

.alert-banner--danger {
    background: var(--mc-danger-bg, #fef2f2);
    border: 1px solid var(--mc-danger-border, #fecaca);
    border-left: 3px solid var(--mc-danger-ink, #b91c1c);
}

.alert-banner__icon {
    width: 34px;
    height: 34px;
    border-radius: 8px;
    display: grid;
    place-items: center;
    background: var(--mc-surface, #ffffff);
    border: 1px solid var(--mc-danger-border, #fecaca);
    color: var(--mc-danger-ink, #b91c1c);
    flex-shrink: 0;
}

.alert-banner__copy {
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.alert-banner__eyebrow {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: var(--mc-danger-ink, #b91c1c);
}

.alert-banner__copy strong {
    font-size: 13.5px;
    font-weight: 700;
    color: var(--mc-ink, #11181c);
}

.alert-banner__copy p {
    margin: 0;
    font-size: 13px;
    color: var(--mc-ink-2, #4c5b61);
}

/* Split Layout */
.med-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.5fr) minmax(290px, 0.85fr);
    gap: 20px;
    align-items: start;
}

.med-grid--single {
    grid-template-columns: minmax(0, 1fr);
    max-width: 48rem;
}

.steps-col {
    display: flex;
    flex-direction: column;
    gap: 16px;
    min-width: 0;
}

.card {
    background-color: var(--mc-glass-bg, rgba(255, 255, 255, 0.46));
    background-image: var(--mc-glass-sheen);
    border: 1px solid var(--mc-glass-border, rgba(255, 255, 255, 0.86));
    border-radius: var(--mc-radius-card, 20px);
    box-shadow: var(--mc-glass-shadow, var(--card-shadow));
    min-width: 0;
}

.step-card {
    display: flex;
    flex-direction: column;
    gap: 14px;
    padding: 20px 22px;
    overflow: visible;
}

.step-head {
    display: flex;
    align-items: center;
    gap: 10px;
}

.step-num {
    font-size: 11px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    letter-spacing: 0.04em;
    padding: 3px 7px;
    border-radius: 6px;
    background: var(--mc-brand-soft, #e9f7f2);
    border: 1px solid var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
    flex-shrink: 0;
}

.step-title {
    margin: 0;
    font-size: 15px;
    font-weight: 700;
    color: var(--mc-ink, #11181c);
    letter-spacing: -0.015em;
}

.group-label {
    font-size: 11.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--mc-ink-3, #7b8a90);
}

.sub-block {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.sub-block--divided {
    padding-top: 14px;
    border-top: 1px dashed color-mix(in srgb, var(--mc-line, rgba(15, 23, 26, 0.08)) 80%, transparent);
}

.courier-address-panel {
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding: 14px;
    border-radius: 10px;
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
}

.courier-address-panel__hint {
    margin: 0;
    font-size: 12px;
    color: var(--mc-ink-3, #7b8a90);
}

.field-label {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 13px;
    font-weight: 600;
    color: var(--mc-ink, #11181c);
}

.field-label svg {
    color: var(--mc-brand, #0b6e5c);
}

.optional-chip {
    font-size: 11px;
    font-weight: 600;
    padding: 2px 7px;
    border-radius: 6px;
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    color: var(--mc-ink-3, #7b8a90);
}

/* Member Select */
.member-select {
    width: 100%;
    min-height: 48px;
    border-radius: 10px !important;
    border: 1px solid var(--mc-input-border, rgba(15, 23, 26, 0.16)) !important;
    background: var(--mc-input-bg, rgba(255, 255, 255, 0.9)) !important;
    align-items: center;
    transition: border-color 0.15s ease, background-color 0.15s ease;
}

.member-select:hover {
    border-color: var(--mc-input-border-hover, rgba(15, 23, 26, 0.28)) !important;
}

.member-select:focus-within {
    border-color: var(--mc-brand, #0b6e5c) !important;
    box-shadow: 0 0 0 3px rgba(11, 110, 92, 0.14) !important;
}

.member-select :deep(.p-select-label) {
    padding: 8px 12px;
    display: flex;
    align-items: center;
    flex: 1;
    min-width: 0;
}

.member-select :deep(.p-select-overlay) {
    left: 0 !important;
    right: 0 !important;
    width: 100% !important;
    border-radius: 10px;
    z-index: 1020 !important;
}

.member-option {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    min-width: 0;
}

.member-option__avatar {
    width: 30px;
    height: 30px;
    border-radius: 8px;
    background: var(--mc-brand-soft, #e9f7f2);
    border: 1px solid var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
    font-size: 11.5px;
    font-weight: 700;
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.member-option__name {
    font-size: 13.5px;
    font-weight: 600;
    color: var(--mc-ink, #11181c);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    flex: 1;
}

.member-option__status {
    font-size: 11px;
    font-weight: 600;
    padding: 2px 8px;
    border-radius: 6px;
    white-space: nowrap;
}

.member-option__status.is-open {
    background: #dcfce7;
    color: #15803d;
}

.member-option__status.is-booked {
    background: #fef3c7;
    color: #92400e;
}

.member-option__status.is-blocked {
    background: var(--mc-danger-bg, #fef2f2);
    color: var(--mc-danger-ink, #b91c1c);
}

:global(html.app-dark .member-option__status.is-open) {
    background: rgba(16, 185, 129, 0.18);
    color: #6ee7b7;
}

:global(html.app-dark .member-option__status.is-booked) {
    background: rgba(245, 158, 11, 0.18);
    color: #fcd34d;
}

.member-placeholder {
    font-size: 13.5px;
    color: var(--mc-ink-3, #7b8a90);
}

/* Active Medicine Refill Pass (Matches Booking.vue) */
.active-pass-card {
    display: flex;
    flex-direction: column;
    gap: 16px;
    padding: 22px 24px;
    border-top: 3px solid var(--mc-brand, #0b6e5c);
}

.active-pass__top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 16px;
}

.active-pass__copy {
    display: flex;
    flex-direction: column;
    gap: 6px;
    min-width: 0;
}

.active-pass__pill {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    align-self: flex-start;
    padding: 3px 9px;
    border-radius: 6px;
    background: var(--mc-warn-bg, #fefaf0);
    border: 1px solid var(--mc-warn-border, #f3d79e);
    color: var(--mc-warn-ink, #92400e);
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
}

.active-pass__title {
    margin: 2px 0 0;
    font-size: 18px;
    font-weight: 700;
    color: var(--mc-ink, #11181c);
    letter-spacing: -0.02em;
}

.active-pass__desc {
    margin: 0;
    font-size: 13.5px;
    color: var(--mc-ink-2, #4c5b61);
    line-height: 1.5;
    max-width: 34rem;
}

.active-pass__token {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    min-width: 82px;
    height: 68px;
    padding: 0 12px;
    border-radius: 12px;
    background: var(--mc-dark, #0e2420);
    color: #ffffff;
    flex-shrink: 0;
    font-variant-numeric: tabular-nums;
}

.active-pass__token span {
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.08em;
    color: #7cefd9;
}

.active-pass__token strong {
    font-size: 17px;
    font-weight: 700;
    line-height: 1.25;
}

.active-pass__meta {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.pass-meta-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 11px;
    border-radius: 8px;
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    color: var(--mc-ink, #11181c);
    font-size: 13px;
    font-weight: 600;
}

.pass-meta-pill svg {
    color: var(--mc-brand, #0b6e5c);
    flex-shrink: 0;
}

.active-pass__actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.active-pass__cta {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    height: 38px;
    padding: 0 16px;
    border-radius: 9px;
    border: 1px solid var(--mc-sidebar-active-border, #08594a);
    background: var(--mc-sidebar-active-bg, #0b6e5c);
    color: var(--mc-sidebar-active-ink, #ffffff);
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    box-shadow: 0 2px 8px -2px rgba(15, 23, 26, 0.22);
    transition: opacity 0.15s ease;
}

.active-pass__cta:hover {
    opacity: 0.9;
}

.active-pass__switch {
    display: flex;
    flex-direction: column;
    gap: 9px;
    padding-top: 14px;
    border-top: 1px solid color-mix(in srgb, var(--mc-line, rgba(15, 23, 26, 0.08)) 70%, transparent);
}

.active-pass__switch-label {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 12px;
    font-weight: 600;
    color: var(--mc-ink-3, #7b8a90);
}

.active-pass__chips {
    display: flex;
    flex-wrap: wrap;
    gap: 7px;
}

.quick-member-btn {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    height: 34px;
    padding: 0 12px 0 5px;
    border-radius: 8px;
    border: 1px solid var(--mc-line-strong, rgba(15, 23, 26, 0.13));
    background: var(--mc-surface, #ffffff);
    color: var(--mc-ink, #11181c);
    font-family: inherit;
    font-size: 12.5px;
    font-weight: 600;
    cursor: pointer;
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease,
        color 0.15s ease;
}

.quick-member-btn:hover {
    border-color: var(--mc-brand, #0b6e5c);
    background: var(--mc-brand-soft, #e9f7f2);
    color: var(--mc-brand, #0b6e5c);
}

.quick-member-btn__avatar {
    width: 24px;
    height: 24px;
    border-radius: 6px;
    background: var(--mc-brand-soft, #e9f7f2);
    color: var(--mc-brand, #0b6e5c);
    font-size: 10.5px;
    font-weight: 700;
    display: grid;
    place-items: center;
}

/* Delivery Mode Choice Cards (Twin of Booking.vue Session Cards) */
.mode-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
}

.mode-card {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 13px 14px;
    border-radius: 10px;
    border: 1.5px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    background: var(--mc-surface, #ffffff);
    color: var(--mc-ink, #11181c);
    font-family: inherit;
    text-align: left;
    cursor: pointer;
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease;
    -webkit-tap-highlight-color: transparent;
}

.mode-card:hover:not(.is-active) {
    border-color: var(--mc-brand-border, #bfe8db);
    background: var(--mc-subtle, #f5f7f6);
}

.mode-card.is-active {
    border-color: var(--mc-brand, #0b6e5c);
    background: var(--mc-brand-soft, #e9f7f2);
}

.mode-icon {
    width: 38px;
    height: 38px;
    border-radius: 9px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.mode-icon--teal {
    background: var(--mc-brand-soft, #e9f7f2);
    border: 1px solid var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
}

.mode-icon--sky {
    background: #e0f2fe;
    border: 1px solid #bae6fd;
    color: #0369a1;
}

:global(html.app-dark .mode-icon--sky) {
    background: rgba(14, 165, 233, 0.16);
    border-color: rgba(56, 189, 248, 0.3);
    color: #7dd3fc;
}

.mode-card.is-active .mode-icon {
    background: var(--mc-brand, #0b6e5c);
    border-color: var(--mc-brand, #0b6e5c);
    color: #ffffff;
}

.mode-card__copy {
    display: flex;
    flex-direction: column;
    gap: 2px;
    flex: 1;
    min-width: 0;
}

.mode-card__copy strong {
    font-size: 14px;
    font-weight: 700;
    color: var(--mc-ink, #11181c);
}

.mode-card__copy small {
    font-size: 12px;
    color: var(--mc-ink-2, #4c5b61);
}

.select-check {
    color: var(--mc-brand, #0b6e5c);
    flex-shrink: 0;
}

.select-ring {
    width: 17px;
    height: 17px;
    border-radius: 50%;
    border: 1.5px solid var(--mc-line-strong, rgba(15, 23, 26, 0.13));
    background: var(--mc-surface, #ffffff);
    flex-shrink: 0;
}

/* Architectural Supply Duration Tiles (Twin of Booking.vue Token Tiles) */
.duration-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 9px;
}

.duration-tile {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 2px;
    padding: 11px 13px;
    border-radius: 10px;
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    background: var(--mc-surface, #ffffff);
    color: var(--mc-ink, #11181c);
    font-family: inherit;
    text-align: left;
    cursor: pointer;
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease,
        color 0.15s ease,
        box-shadow 0.15s ease;
    -webkit-tap-highlight-color: transparent;
}

.duration-tile strong {
    font-size: 14px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}

.duration-tile small {
    font-size: 11px;
    font-weight: 500;
    color: var(--mc-ink-3, #7b8a90);
    white-space: nowrap;
}

.duration-tile:hover:not(.is-active) {
    border-color: var(--mc-brand, #0b6e5c);
    background: var(--mc-subtle, #f5f7f6);
}

.duration-tile.is-active {
    border-color: var(--mc-sidebar-active-border, #08594a);
    background: var(--mc-sidebar-active-bg, #0b6e5c);
    color: var(--mc-sidebar-active-ink, #ffffff);
    box-shadow: 0 5px 14px -5px rgba(15, 23, 26, 0.34);
}

.duration-tile.is-active small {
    color: color-mix(in srgb, var(--mc-sidebar-active-ink, #ffffff) 84%, transparent);
}

.custom-days-box {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    padding: 10px 14px;
    border-radius: 9px;
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
}

.custom-days-box__label {
    font-size: 12.5px;
    font-weight: 600;
    color: var(--mc-ink-2, #4c5b61);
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
    font-weight: 700;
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

/* Clean Sticky Summary Card (Twin of Booking.vue — Zero Notches) */
.summary-col {
    position: sticky;
    top: 84px;
}

.summary-card {
    overflow: hidden;
    display: flex;
    flex-direction: column;
}

.summary-hero {
    padding: 20px 22px;
    background:
        radial-gradient(
            circle at 0% 0%,
            rgba(36, 200, 168, 0.24),
            transparent 60%
        ),
        linear-gradient(155deg, #0b6e5c 0%, #0e2420 100%);
    color: #ffffff;
    display: flex;
    flex-direction: column;
    gap: 5px;
}

.summary-hero__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}

.summary-hero__eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 10.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: #7cefd9;
}

.summary-hero__pill {
    font-size: 11px;
    font-weight: 600;
    padding: 2px 8px;
    border-radius: 6px;
    background: rgba(255, 255, 255, 0.14);
    border: 1px solid rgba(255, 255, 255, 0.2);
}

.summary-hero__value {
    font-size: 24px;
    font-weight: 700;
    letter-spacing: -0.025em;
    line-height: 1.18;
    margin-top: 2px;
}

.summary-hero__sub {
    font-size: 12.5px;
    color: rgba(255, 255, 255, 0.88);
}

.summary-rows {
    display: flex;
    flex-direction: column;
    padding: 6px 22px;
}

.summary-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 11px 0;
    border-bottom: 1px solid color-mix(in srgb, var(--mc-line, rgba(15, 23, 26, 0.08)) 65%, transparent);
    font-size: 13px;
}

.summary-row:last-child {
    border-bottom: none;
}

.summary-row--top {
    align-items: flex-start;
}

.summary-row__label {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    color: var(--mc-ink-3, #7b8a90);
    font-weight: 500;
    flex-shrink: 0;
}

.summary-row__label svg {
    color: var(--mc-brand, #0b6e5c);
}

.summary-row__value {
    color: var(--mc-ink, #11181c);
    font-weight: 600;
    text-align: right;
}

.summary-row__note {
    color: var(--mc-ink, #11181c);
    font-weight: 500;
    font-size: 12.5px;
    text-align: right;
    max-width: 14rem;
    line-height: 1.4;
    overflow-wrap: anywhere;
}

.improvement-chip {
    display: inline-flex;
    align-items: center;
    padding: 2px 8px;
    border-radius: 6px;
    border: 1px solid transparent;
    font-size: 11.5px;
    font-weight: 600;
    white-space: nowrap;
}

.summary-actions {
    padding: 8px 22px 20px;
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.primary-btn {
    width: 100%;
    height: 40px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    border-radius: 9px;
    border: 1px solid var(--mc-sidebar-active-border, #08594a);
    background: var(--mc-sidebar-active-bg, #0b6e5c);
    color: var(--mc-sidebar-active-ink, #ffffff);
    font-family: inherit;
    font-size: 13.5px;
    font-weight: 600;
    cursor: pointer;
    box-shadow: 0 2px 8px -2px rgba(15, 23, 26, 0.22);
    transition: opacity 0.15s ease;
}

.primary-btn:hover:not(:disabled) {
    opacity: 0.9;
}

.primary-btn:disabled {
    opacity: 0.56;
    cursor: not-allowed;
    box-shadow: none;
}

.summary-hint {
    margin: 2px 0 0;
    font-size: 12px;
    font-weight: 500;
    color: var(--mc-ink-3, #7b8a90);
    text-align: center;
    line-height: 1.4;
}

.reassurance {
    margin: 2px 0 0;
    display: flex;
    align-items: flex-start;
    justify-content: center;
    gap: 6px;
    font-size: 11.5px;
    line-height: 1.4;
    color: var(--mc-ink-3, #7b8a90);
    text-align: center;
}

.reassurance svg {
    color: var(--mc-brand, #0b6e5c);
    flex-shrink: 0;
    margin-top: 1px;
}

.icon-spin {
    animation: med-spin 0.85s linear infinite;
}

@keyframes med-spin {
    to {
        transform: rotate(360deg);
    }
}

/* Mobile Floating Confirm Bar */
.mobile-confirm-bar {
    display: none;
}

@media (max-width: 960px) {
    .med-page.has-mobile-confirm-bar {
        padding-bottom: 84px;
    }

    .med-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .summary-col {
        display: none;
    }

    .mobile-confirm-bar {
        position: fixed;
        left: 12px;
        right: 12px;
        bottom: calc(
            var(--care-bottom-nav-height, 4.95rem) + 12px +
                env(safe-area-inset-bottom, 0px)
        );
        z-index: 1005;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 10px 12px;
        border-radius: 12px;
        background: #0e2420;
        border: 1px solid #1b3b35;
        color: #ffffff;
        box-shadow: 0 10px 24px -10px rgba(15, 23, 26, 0.35);
    }

    .mobile-confirm-bar.is-disabled {
        background: #475569;
        border-color: #334155;
    }

    .mobile-confirm-bar__info {
        display: flex;
        align-items: center;
        gap: 10px;
        min-width: 0;
        flex: 1;
    }

    .mobile-confirm-bar__badge {
        min-width: 42px;
        height: 40px;
        padding: 0 6px;
        border-radius: 9px;
        background: rgba(255, 255, 255, 0.16);
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 1px;
        flex-shrink: 0;
    }

    .mobile-confirm-bar__badge strong {
        font-size: 11.5px;
        font-weight: 700;
    }

    .mobile-confirm-bar__copy {
        display: flex;
        flex-direction: column;
        min-width: 0;
    }

    .mobile-confirm-bar__copy strong {
        font-size: 13px;
        font-weight: 700;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .mobile-confirm-bar__copy small {
        font-size: 11.5px;
        opacity: 0.88;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .mobile-confirm-bar__cta {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        height: 38px;
        padding: 0 14px;
        border-radius: 9px;
        border: none;
        background: #ffffff;
        color: #0e2420;
        font-family: inherit;
        font-size: 13px;
        font-weight: 700;
        cursor: pointer;
        flex-shrink: 0;
    }

    .mobile-confirm-bar__cta:disabled {
        opacity: 0.6;
        cursor: not-allowed;
    }
}

@media (max-width: 640px) {
    .step-card {
        padding: 16px;
    }

    .active-pass-card {
        padding: 18px;
    }

    .active-pass__top {
        flex-direction: column-reverse;
        align-items: flex-start;
    }

    .mode-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .duration-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
</style>
