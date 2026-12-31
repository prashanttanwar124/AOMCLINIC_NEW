<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    ArrowUpRight,
    Ban,
    CalendarDays,
    CalendarPlus,
    CalendarX2,
    CheckCircle2,
    Clock,
    Heart,
    Lock,
    MapPin,
    Moon,
    Pencil,
    Phone,
    Pill,
    Radio,
    ReceiptText,
    SlidersHorizontal,
    Sun,
    Ticket,
    User,
    X,
} from '@lucide/vue';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import Message from 'primevue/message';
import { computed, ref } from 'vue';
import {
    create as bookAppointment,
    destroy as destroyAppointment,
    index as myAppointments,
} from '@/actions/App/Http/Controllers/Patient/PatientAppointmentController';
import { getIstHour } from '@/lib/ist';
import { liveStatus } from '@/routes/patient';
import {
    bookings as myMedicineBookings,
    index as bookMedicine,
} from '@/routes/patient/medicines';

type AppointmentCard = {
    id: number;
    date: string | null;
    number: string | null;
    patientName?: string | null;
    reason: string | null;
    session: string;
    sessionStartLabel?: string | null;
    status: string;
    type: string;
    canCancel: boolean;
};

type PastAppointment = {
    date: string | null;
    patientName?: string | null;
    type: string;
    reason: string | null;
};

type Billing = {
    hasDue: boolean;
    amount: string | null;
    paymentType: string | null;
    date: string | null;
};

type PatientProfile = {
    maritalStatus: string | null;
    gender: string | null;
    age: number | null;
    city: string | null;
};

type StaffMember = {
    name: string;
    role: string;
};

const props = withDefaults(
    defineProps<{
        appointments: AppointmentCard[];
        bookingEnabled: boolean;
        accountBookingBlocked?: boolean;
        accountBookingBlockedReason?: string | null;
        activeMedicineBookingsCount?: number;
        patientProfile?: PatientProfile;
        pastAppointments: PastAppointment[];
        billingInfo: Billing;
    }>(),
    {
        activeMedicineBookingsCount: 0,
    },
);

defineOptions({
    layout: {
        title: 'Home',
    },
});

const page = usePage();
const clinic = computed(
    () =>
        (page.props.clinic as
            | {
                  name?: string;
                  tagline?: string | null;
                  doctorName?: string | null;
                  specialty?: string | null;
                  phone?: string | null;
              }
            | undefined) ?? {},
);
const clinicPhoneHref = computed(() =>
    clinic.value.phone
        ? `tel:${clinic.value.phone.replace(/[^\d+]/g, '')}`
        : null,
);
const currentPatientName = computed(() => page.props.auth.patient?.name ?? '');
const firstName = computed(() => {
    const full = currentPatientName.value.trim();

    return full.split(/\s+/)[0] || '';
});

const greetingText = computed(() => {
    const hour = getIstHour();

    if (hour < 12) {
        return 'Good morning';
    }

    if (hour < 17) {
        return 'Good afternoon';
    }

    return 'Good evening';
});

const pageError = computed(
    () =>
        (page.props.errors as Record<string, string> | undefined)
            ?.appointment ?? null,
);

const nextVisit = computed(() => props.appointments[0] ?? null);

const hasPendingBalance = computed(() =>
    Boolean(props.billingInfo?.hasDue && props.billingInfo?.amount),
);

const careTeam = computed<StaffMember[]>(() => {
    if (clinic.value.doctorName) {
        return [
            {
                name: clinic.value.doctorName,
                role: clinic.value.specialty || 'Consulting Doctor',
            },
        ];
    }

    return [];
});

const hasProfileMeta = computed(() => {
    const p = props.patientProfile;

    if (!p) {
        return false;
    }

    return Boolean(
        p.gender ||
            (p.age !== null && p.age !== undefined) ||
            p.city ||
            p.maritalStatus,
    );
});

const medicineHref = computed(() =>
    props.activeMedicineBookingsCount > 0
        ? myMedicineBookings().url
        : bookMedicine().url,
);

const cancelDialogVisible = ref(false);
const cancellingVisit = ref<AppointmentCard | null>(null);
const shouldRebookAfterCancel = ref(false);
const isCancelling = ref(false);

function openCancelDialog(visit: AppointmentCard, rebook = false): void {
    cancellingVisit.value = visit;
    shouldRebookAfterCancel.value = rebook;
    cancelDialogVisible.value = true;
}

function confirmCancel(): void {
    if (!cancellingVisit.value) {
        return;
    }

    isCancelling.value = true;

    router.delete(
        destroyAppointment(cancellingVisit.value.id, {
            query: shouldRebookAfterCancel.value ? { rebook: 1 } : undefined,
        }).url,
        {
            preserveScroll: true,
            onFinish: () => {
                isCancelling.value = false;
                cancelDialogVisible.value = false;
                cancellingVisit.value = null;
            },
        },
    );
}

function formatToken(token: string | null): string {
    if (!token) {
        return '--';
    }

    return token.padStart(2, '0');
}

function getInitials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);

    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase();
    }

    return (parts[0]?.slice(0, 2) || 'DR').toUpperCase();
}

function parseShortDate(
    dateLabel: string | null,
): { day: string; month: string } | null {
    if (!dateLabel) {
        return null;
    }

    const match = dateLabel.trim().match(/^(\d{1,2})\s+([A-Za-z]{3})/);

    if (!match) {
        return null;
    }

    return {
        day: match[1].padStart(2, '0'),
        month: match[2].toUpperCase(),
    };
}
</script>

<template>
    <div class="care-home">
        <Head title="Home" />

        <!-- Borderless Airy Greeting Header (Matches Option A Admin Overview) -->
        <header class="care-header">
            <div class="care-header__copy">
                <span class="care-eyebrow">Patient Care Space</span>
                <h1 class="care-title">
                    {{ greetingText }}{{ firstName ? `, ${firstName}` : '' }}
                </h1>
                <p class="care-subtitle">
                    Manage your appointments, watch the live queue, and request
                    medicine refills.
                </p>
                <div v-if="hasProfileMeta" class="care-meta-inline">
                    <span
                        v-if="patientProfile?.gender"
                        class="care-meta-inline__item"
                    >
                        <User :size="13" aria-hidden="true" />
                        <span>{{ patientProfile.gender }}</span>
                    </span>
                    <span
                        v-if="
                            patientProfile?.age !== null &&
                            patientProfile?.age !== undefined
                        "
                        class="care-meta-inline__item"
                    >
                        <CalendarDays :size="13" aria-hidden="true" />
                        <span>{{ patientProfile.age }} yrs</span>
                    </span>
                    <span
                        v-if="patientProfile?.city"
                        class="care-meta-inline__item"
                    >
                        <MapPin :size="13" aria-hidden="true" />
                        <span>{{ patientProfile.city }}</span>
                    </span>
                    <span
                        v-if="patientProfile?.maritalStatus"
                        class="care-meta-inline__item"
                    >
                        <Heart :size="13" aria-hidden="true" />
                        <span>{{ patientProfile.maritalStatus }}</span>
                    </span>
                </div>
            </div>

            <div class="care-header__actions">
                <Link
                    :href="liveStatus()"
                    class="care-action-btn care-action-btn--live"
                >
                    <span class="care-live-dot" aria-hidden="true"></span>
                    <span>Live Queue</span>
                </Link>

                <Link
                    :href="bookMedicine()"
                    class="care-action-btn care-action-btn--outline"
                >
                    <Pill :size="14" aria-hidden="true" />
                    <span>Book Medicine</span>
                </Link>

                <button
                    type="button"
                    class="care-action-btn care-action-btn--primary"
                    :disabled="!bookingEnabled"
                    @click="router.visit(bookAppointment().url)"
                >
                    <CalendarPlus
                        v-if="bookingEnabled"
                        :size="14"
                        aria-hidden="true"
                    />
                    <CalendarX2 v-else :size="14" aria-hidden="true" />
                    <span>{{
                        bookingEnabled ? 'Book Appointment' : 'Booking Closed'
                    }}</span>
                </button>
            </div>
        </header>

        <Message v-if="pageError" severity="error" :closable="false">
            {{ pageError }}
        </Message>

        <section
            v-if="props.accountBookingBlocked"
            class="care-alert care-alert--danger"
            role="alert"
            aria-live="polite"
        >
            <span class="care-alert__icon" aria-hidden="true">
                <Ban :size="17" />
            </span>
            <div class="care-alert__copy">
                <strong>Online booking is restricted for your account</strong>
                <p>
                    {{
                        props.accountBookingBlockedReason ||
                        'Online appointment and medicine booking is currently restricted for your family account. Please contact the clinic reception for assistance.'
                    }}
                </p>
            </div>
        </section>

        <!-- Interactive Unified 4-Cell Summary KPI Strip -->
        <section class="care-kpi-strip" aria-label="Care summary">
            <Link
                :href="
                    nextVisit
                        ? liveStatus()
                        : bookAppointment()
                "
                class="care-kpi-cell"
            >
                <div class="care-kpi-cell__head">
                    <span class="care-kpi-cell__label">Next Token</span>
                    <span class="care-kpi-cell__icon-wrap">
                        <Ticket :size="14" aria-hidden="true" />
                    </span>
                </div>
                <div class="care-kpi-cell__val-row">
                    <strong
                        class="care-kpi-cell__value"
                        :class="{
                            'is-brand': Boolean(nextVisit),
                            'is-muted': !nextVisit,
                        }"
                    >
                        {{
                            nextVisit
                                ? `#${formatToken(nextVisit.number)}`
                                : 'None'
                        }}
                    </strong>
                    <ArrowUpRight
                        :size="15"
                        class="care-kpi-cell__arrow"
                        aria-hidden="true"
                    />
                </div>
                <span
                    class="care-pill"
                    :class="nextVisit ? 'care-pill--brand' : 'care-pill--neutral'"
                >
                    {{
                        nextVisit
                            ? `${nextVisit.session} OPD`
                            : bookingEnabled
                              ? 'Ready to book'
                              : 'Booking paused'
                    }}
                </span>
                <span class="care-kpi-cell__meta">
                    {{
                        nextVisit?.date ||
                        'Morning & evening tokens available online'
                    }}
                </span>
            </Link>

            <Link :href="myAppointments()" class="care-kpi-cell">
                <div class="care-kpi-cell__head">
                    <span class="care-kpi-cell__label">Upcoming Visits</span>
                    <span class="care-kpi-cell__icon-wrap">
                        <CalendarDays :size="14" aria-hidden="true" />
                    </span>
                </div>
                <div class="care-kpi-cell__val-row">
                    <strong class="care-kpi-cell__value">{{
                        appointments.length
                    }}</strong>
                    <ArrowUpRight
                        :size="15"
                        class="care-kpi-cell__arrow"
                        aria-hidden="true"
                    />
                </div>
                <span
                    class="care-pill"
                    :class="
                        appointments.length > 0
                            ? 'care-pill--brand'
                            : 'care-pill--neutral'
                    "
                >
                    {{
                        appointments.length > 0
                            ? 'Scheduled'
                            : 'No visits booked'
                    }}
                </span>
                <span class="care-kpi-cell__meta">
                    {{
                        nextVisit?.sessionStartLabel
                            ? `Next starts ${nextVisit.sessionStartLabel}`
                            : 'Reschedule before session starts'
                    }}
                </span>
            </Link>

            <Link
                :href="medicineHref"
                class="care-kpi-cell"
            >
                <div class="care-kpi-cell__head">
                    <span class="care-kpi-cell__label">Medicine Refills</span>
                    <span class="care-kpi-cell__icon-wrap">
                        <Pill :size="14" aria-hidden="true" />
                    </span>
                </div>
                <div class="care-kpi-cell__val-row">
                    <strong class="care-kpi-cell__value">{{
                        activeMedicineBookingsCount
                    }}</strong>
                    <ArrowUpRight
                        :size="15"
                        class="care-kpi-cell__arrow"
                        aria-hidden="true"
                    />
                </div>
                <span
                    class="care-pill"
                    :class="
                        activeMedicineBookingsCount > 0
                            ? 'care-pill--brand'
                            : 'care-pill--neutral'
                    "
                >
                    {{
                        activeMedicineBookingsCount > 0
                            ? 'In progress'
                            : 'No active orders'
                    }}
                </span>
                <span class="care-kpi-cell__meta">
                    {{
                        activeMedicineBookingsCount > 0
                            ? 'Tap to track refill status'
                            : 'Pickup or home courier delivery'
                    }}
                </span>
            </Link>

            <Link
                v-if="hasPendingBalance"
                :href="myAppointments()"
                class="care-kpi-cell"
            >
                <div class="care-kpi-cell__head">
                    <span class="care-kpi-cell__label">Pending Balance</span>
                    <span class="care-kpi-cell__icon-wrap is-warn">
                        <ReceiptText :size="14" aria-hidden="true" />
                    </span>
                </div>
                <div class="care-kpi-cell__val-row">
                    <strong class="care-kpi-cell__value is-warn">
                        ₹{{ billingInfo.amount }}
                    </strong>
                    <ArrowUpRight
                        :size="15"
                        class="care-kpi-cell__arrow"
                        aria-hidden="true"
                    />
                </div>
                <span class="care-pill care-pill--warn">Due</span>
                <span class="care-kpi-cell__meta">
                    {{ billingInfo.paymentType || 'Pending' }}
                    <template v-if="billingInfo.date">
                        · {{ billingInfo.date }}
                    </template>
                </span>
            </Link>

            <Link
                v-else
                :href="myAppointments()"
                class="care-kpi-cell"
            >
                <div class="care-kpi-cell__head">
                    <span class="care-kpi-cell__label">Past Visits</span>
                    <span class="care-kpi-cell__icon-wrap">
                        <Clock :size="14" aria-hidden="true" />
                    </span>
                </div>
                <div class="care-kpi-cell__val-row">
                    <strong class="care-kpi-cell__value">{{
                        pastAppointments.length
                    }}</strong>
                    <ArrowUpRight
                        :size="15"
                        class="care-kpi-cell__arrow"
                        aria-hidden="true"
                    />
                </div>
                <span class="care-pill care-pill--brand">Visit history</span>
                <span class="care-kpi-cell__meta">
                    Saved in your care record
                </span>
            </Link>
        </section>

        <!-- 2-Column Main Workspace -->
        <div class="care-workspace-grid">
            <!-- Left Primary Column -->
            <div class="care-col-main">
                <!-- Elevated Boarding-Pass Next Visit Card -->
                <section v-if="nextVisit" class="care-card care-pass-card">
                    <div class="care-pass-card__token">
                        <span class="care-pass-card__token-label">TOKEN</span>
                        <strong class="care-pass-card__token-num">
                            {{ formatToken(nextVisit.number) }}
                        </strong>
                        <span class="care-pass-card__session">
                            <Sun
                                v-if="nextVisit.session === 'Morning'"
                                :size="12"
                                aria-hidden="true"
                            />
                            <Moon v-else :size="12" aria-hidden="true" />
                            <span>{{ nextVisit.session }}</span>
                        </span>
                    </div>

                    <div class="care-pass-card__body">
                        <div class="care-pass-card__top">
                            <span class="care-pass-card__eyebrow">
                                <span
                                    class="care-pass-card__eyebrow-dot"
                                    aria-hidden="true"
                                />
                                <span>Confirmed Visit</span>
                            </span>
                            <span
                                v-if="
                                    nextVisit.patientName &&
                                    nextVisit.patientName !== currentPatientName
                                "
                                class="care-pill care-pill--brand"
                            >
                                For {{ nextVisit.patientName }}
                            </span>
                        </div>

                        <h2 class="care-pass-card__date">
                            {{ nextVisit.date }}
                        </h2>

                        <div class="care-pass-card__meta">
                            <span v-if="nextVisit.sessionStartLabel">
                                <Clock :size="13" aria-hidden="true" />
                                Starts {{ nextVisit.sessionStartLabel }}
                            </span>
                            <span
                                v-if="nextVisit.type"
                                class="care-pill care-pill--neutral"
                            >
                                {{ nextVisit.type }}
                            </span>
                        </div>

                        <p
                            v-if="nextVisit.reason"
                            class="care-pass-card__reason"
                        >
                            {{ nextVisit.reason }}
                        </p>

                        <div class="care-pass-card__actions">
                            <Link
                                :href="liveStatus()"
                                class="care-action-btn care-action-btn--primary"
                            >
                                <Radio :size="14" aria-hidden="true" />
                                <span>Track Live Queue</span>
                            </Link>
                            <Link
                                :href="myAppointments()"
                                class="care-action-btn care-action-btn--outline"
                            >
                                <SlidersHorizontal
                                    :size="14"
                                    aria-hidden="true"
                                />
                                <span>Manage Appointment</span>
                            </Link>
                            <button
                                v-if="nextVisit.canCancel"
                                type="button"
                                class="care-row-btn care-row-btn--danger"
                                @click="openCancelDialog(nextVisit, false)"
                            >
                                <X :size="13" aria-hidden="true" />
                                <span>Cancel</span>
                            </button>
                        </div>
                    </div>
                </section>

                <!-- Balanced Horizontal Empty-State Welcome Card -->
                <section v-else class="care-card care-empty-hero">
                    <div class="care-empty-hero__left">
                        <div class="care-empty-hero__icon" aria-hidden="true">
                            <CalendarPlus :size="22" />
                        </div>
                        <div class="care-empty-hero__copy">
                            <h2>Ready for your next visit?</h2>
                            <p>
                                Reserve a morning or evening OPD token online
                                and arrive right when your turn nears.
                            </p>
                            <div class="care-trust-chips">
                                <span class="care-trust-chip">
                                    <CheckCircle2 :size="12" aria-hidden="true" />
                                    Instant token
                                </span>
                                <span class="care-trust-chip">
                                    <CheckCircle2 :size="12" aria-hidden="true" />
                                    Live queue sync
                                </span>
                                <span class="care-trust-chip">
                                    <CheckCircle2 :size="12" aria-hidden="true" />
                                    Easy reschedule
                                </span>
                            </div>
                        </div>
                    </div>

                    <button
                        type="button"
                        class="care-action-btn care-action-btn--primary care-empty-hero__cta"
                        :disabled="!bookingEnabled"
                        @click="router.visit(bookAppointment().url)"
                    >
                        <span>{{
                            bookingEnabled
                                ? 'Book an Appointment'
                                : 'Booking Closed'
                        }}</span>
                        <ArrowRight
                            v-if="bookingEnabled"
                            :size="14"
                            aria-hidden="true"
                        />
                    </button>
                </section>

                <!-- Upcoming Appointments List -->
                <section
                    v-if="appointments.length > 0"
                    class="care-card care-panel"
                >
                    <header class="care-panel__head">
                        <div>
                            <div class="care-panel__title-row">
                                <h3>Upcoming Appointments</h3>
                                <span class="care-count-badge">{{
                                    appointments.length
                                }}</span>
                            </div>
                            <p>
                                Reschedule or cancel before your session starts
                            </p>
                        </div>
                        <Link
                            :href="myAppointments()"
                            class="care-text-link"
                        >
                            <span>View all</span>
                            <ArrowRight :size="13" aria-hidden="true" />
                        </Link>
                    </header>

                    <div class="care-list">
                        <article
                            v-for="visit in appointments"
                            :key="visit.id"
                            class="care-visit-row"
                        >
                            <div
                                class="care-visit-row__token"
                                :class="visit.session.toLowerCase()"
                            >
                                #{{ formatToken(visit.number) }}
                            </div>

                            <div class="care-visit-row__info">
                                <div class="care-visit-row__title-line">
                                    <strong>{{ visit.date }}</strong>
                                    <span
                                        class="care-session-chip"
                                        :class="
                                            visit.session === 'Morning'
                                                ? 'is-morning'
                                                : 'is-evening'
                                        "
                                    >
                                        <Sun
                                            v-if="visit.session === 'Morning'"
                                            :size="11"
                                            aria-hidden="true"
                                        />
                                        <Moon
                                            v-else
                                            :size="11"
                                            aria-hidden="true"
                                        />
                                        {{ visit.session }}
                                    </span>
                                    <span
                                        v-if="
                                            visit.patientName &&
                                            visit.patientName !==
                                                currentPatientName
                                        "
                                        class="care-pill care-pill--brand"
                                    >
                                        {{ visit.patientName }}
                                    </span>
                                </div>
                                <p
                                    v-if="visit.reason"
                                    class="care-visit-row__reason"
                                >
                                    {{ visit.reason }}
                                </p>
                            </div>

                            <div
                                v-if="visit.canCancel"
                                class="care-visit-row__actions"
                            >
                                <button
                                    type="button"
                                    class="care-row-btn"
                                    @click="
                                        router.visit(
                                            myAppointments().url,
                                        )
                                    "
                                >
                                    <Pencil :size="13" aria-hidden="true" />
                                    <span>Reschedule</span>
                                </button>
                                <button
                                    type="button"
                                    class="care-row-btn care-row-btn--danger"
                                    @click="openCancelDialog(visit, false)"
                                >
                                    <X :size="13" aria-hidden="true" />
                                    <span>Cancel</span>
                                </button>
                            </div>
                            <span v-else class="care-visit-row__locked">
                                <Lock :size="12" aria-hidden="true" />
                                <span>
                                    Started
                                    <template v-if="visit.sessionStartLabel">
                                        {{ visit.sessionStartLabel }}
                                    </template>
                                </span>
                            </span>
                        </article>
                    </div>
                </section>
            </div>

            <!-- Right Secondary Column -->
            <div class="care-col-side">
                <!-- Recent Completed Visits with Mini Date Tiles -->
                <section class="care-card care-panel">
                    <header class="care-panel__head">
                        <div>
                            <h3>Recent Visits</h3>
                            <p>Your latest completed consultations</p>
                        </div>
                        <Link
                            :href="myAppointments()"
                            class="care-text-link"
                        >
                            <span>History</span>
                            <ArrowRight :size="13" aria-hidden="true" />
                        </Link>
                    </header>

                    <div v-if="pastAppointments.length > 0" class="care-list">
                        <article
                            v-for="(visit, index) in pastAppointments.slice(
                                0,
                                4,
                            )"
                            :key="index"
                            class="care-past-row"
                        >
                            <div class="care-date-tile" aria-hidden="true">
                                <template v-if="parseShortDate(visit.date)">
                                    <strong>{{
                                        parseShortDate(visit.date)!.day
                                    }}</strong>
                                    <span>{{
                                        parseShortDate(visit.date)!.month
                                    }}</span>
                                </template>
                                <CalendarDays v-else :size="16" />
                            </div>

                            <div class="care-past-row__body">
                                <div class="care-past-row__top">
                                    <strong>{{ visit.date }}</strong>
                                    <div class="care-past-row__badges">
                                        <span
                                            v-if="visit.type"
                                            class="care-pill care-pill--neutral"
                                        >
                                            {{ visit.type }}
                                        </span>
                                        <span
                                            v-if="
                                                visit.patientName &&
                                                visit.patientName !==
                                                    currentPatientName
                                            "
                                            class="care-pill care-pill--brand"
                                        >
                                            {{ visit.patientName }}
                                        </span>
                                    </div>
                                </div>
                                <p
                                    class="care-past-row__line"
                                    :class="{ 'is-muted': !visit.reason }"
                                >
                                    {{
                                        visit.reason || 'Appointment completed'
                                    }}
                                </p>
                            </div>
                        </article>
                    </div>

                    <div v-else class="care-panel-empty">
                        <CalendarDays :size="20" aria-hidden="true" />
                        <strong>No completed visits yet</strong>
                        <p>
                            Completed consultations and visit summaries will
                            appear here.
                        </p>
                    </div>
                </section>

                <!-- Clinic Care Desk & Team -->
                <section class="care-card care-panel">
                    <header class="care-panel__head">
                        <div>
                            <h3>Clinic Care Desk</h3>
                            <p>
                                {{
                                    clinic.tagline ||
                                    clinic.specialty ||
                                    clinic.name ||
                                    'Direct clinic support'
                                }}
                            </p>
                        </div>
                        <span
                            class="care-pill"
                            :class="
                                bookingEnabled
                                    ? 'care-pill--brand'
                                    : 'care-pill--neutral'
                            "
                        >
                            {{ bookingEnabled ? 'Open' : 'Paused' }}
                        </span>
                    </header>

                    <div v-if="careTeam.length > 0" class="care-team-list">
                        <div
                            v-for="(member, idx) in careTeam"
                            :key="`${member.name}-${idx}`"
                            class="care-team-row"
                        >
                            <span class="care-team-avatar" aria-hidden="true">
                                {{ getInitials(member.name) }}
                            </span>
                            <div class="care-team-copy">
                                <strong>{{ member.name }}</strong>
                                <span>{{ member.role }}</span>
                            </div>
                        </div>
                    </div>

                    <a
                        v-if="clinicPhoneHref && clinic.phone"
                        :href="clinicPhoneHref"
                        class="care-desk-phone"
                    >
                        <span class="care-desk-phone__left">
                            <Phone :size="14" aria-hidden="true" />
                            <span>{{ clinic.phone }}</span>
                        </span>
                        <span class="care-pill care-pill--brand">Call</span>
                    </a>

                    <div class="care-desk-shortcuts">
                        <Link
                            :href="liveStatus()"
                            class="care-desk-link"
                        >
                            <Radio :size="14" aria-hidden="true" />
                            <span>Live Queue</span>
                        </Link>
                        <Link
                            :href="myMedicineBookings()"
                            class="care-desk-link"
                        >
                            <Pill :size="14" aria-hidden="true" />
                            <span>Medicine Orders</span>
                        </Link>
                    </div>
                </section>
            </div>
        </div>

        <!-- Cancel Confirmation Dialog -->
        <Dialog
            v-model:visible="cancelDialogVisible"
            modal
            dismissable-mask
            header="Cancel Appointment"
            :style="{ width: '420px', maxWidth: '94vw' }"
        >
            <p class="cancel-dialog-text">
                Are you sure you want to cancel your
                <strong>{{ cancellingVisit?.session }}</strong> appointment (<strong
                    >Token #{{
                        formatToken(cancellingVisit?.number ?? null)
                    }}</strong
                >) on <strong>{{ cancellingVisit?.date }}</strong
                >?
            </p>

            <template #footer>
                <div class="cancel-dialog-actions">
                    <Button
                        type="button"
                        label="Keep Appointment"
                        severity="secondary"
                        outlined
                        class="care-btn"
                        :disabled="isCancelling"
                        @click="cancelDialogVisible = false"
                    />
                    <Button
                        type="button"
                        label="Yes, Cancel"
                        icon="pi pi-times"
                        severity="danger"
                        class="care-btn"
                        :loading="isCancelling"
                        @click="confirmCancel"
                    />
                </div>
            </template>
        </Dialog>
    </div>
</template>

<style scoped>
.care-home {
    display: flex;
    flex-direction: column;
    gap: 20px;
    min-width: 0;
}

/* =========================================================================
   Borderless Airy Greeting Header
   ========================================================================= */
.care-header {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 18px;
    flex-wrap: wrap;
}

.care-header__copy {
    display: flex;
    flex-direction: column;
    gap: 3px;
    min-width: 0;
}

.care-eyebrow {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: var(--mc-brand, #0b6e5c);
}

.care-title {
    margin: 0;
    font-size: clamp(1.5rem, 2.3vw, 1.9rem);
    font-weight: 700;
    letter-spacing: -0.028em;
    line-height: 1.15;
    color: var(--mc-ink, #11181c);
}

.care-subtitle {
    margin: 2px 0 0;
    font-size: 13.5px;
    line-height: 1.5;
    color: var(--mc-ink-2, #4c5b61);
}

.care-meta-inline {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px 14px;
    margin-top: 6px;
}

.care-meta-inline__item {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 12.5px;
    font-weight: 500;
    color: var(--mc-ink-3, #7b8a90);
}

.care-meta-inline__item svg {
    color: var(--mc-brand, #0b6e5c);
    flex-shrink: 0;
}

.care-header__actions {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
    flex-shrink: 0;
}

.care-action-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    height: 38px;
    padding: 0 16px;
    border-radius: 999px;
    border: 1px solid transparent;
    font-family: inherit;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    white-space: nowrap;
    cursor: pointer;
    transition:
        background-color 0.15s ease,
        border-color 0.15s ease,
        color 0.15s ease,
        opacity 0.15s ease;
}

.care-action-btn--live {
    background: var(--mc-brand-soft, #e9f7f2);
    border-color: var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
}

.care-action-btn--live:hover {
    background: var(--mc-surface, #ffffff);
}

.care-action-btn--outline {
    background: var(--mc-surface, #ffffff);
    border-color: var(--mc-line-strong, rgba(15, 23, 26, 0.13));
    color: var(--mc-ink, #11181c);
    box-shadow: var(--card-shadow);
}

.care-action-btn--outline:hover {
    background: var(--mc-subtle, #f5f7f6);
    border-color: var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
}

.care-action-btn--primary {
    background: var(--mc-pill-dark, #141c1f);
    border-color: var(--mc-pill-dark, #141c1f);
    color: var(--mc-pill-dark-ink, #ffffff);
}

.care-action-btn--primary:hover:not(:disabled) {
    opacity: 0.9;
}

.care-action-btn:disabled {
    opacity: 0.56;
    cursor: not-allowed;
    box-shadow: none;
}

.care-live-dot {
    width: 7px;
    height: 7px;
    border-radius: 999px;
    background: #10b981;
    box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.5);
    animation: care-pulse 2s infinite;
    flex-shrink: 0;
}

@keyframes care-pulse {
    0% {
        box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.5);
    }
    70% {
        box-shadow: 0 0 0 6px rgba(16, 185, 129, 0);
    }
    100% {
        box-shadow: 0 0 0 0 rgba(16, 185, 129, 0);
    }
}

/* =========================================================================
   Alert Banner
   ========================================================================= */
.care-alert {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 13px 16px;
    border-radius: 12px;
}

.care-alert--danger {
    background: var(--mc-danger-bg, #fef2f2);
    border: 1px solid var(--mc-danger-border, #fecaca);
    border-left: 3px solid var(--mc-danger-ink, #b91c1c);
}

.care-alert__icon {
    width: 34px;
    height: 34px;
    border-radius: 8px;
    background: var(--mc-surface, #ffffff);
    border: 1px solid var(--mc-danger-border, #fecaca);
    color: var(--mc-danger-ink, #b91c1c);
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.care-alert__copy strong {
    display: block;
    font-size: 13.5px;
    font-weight: 700;
    color: var(--mc-ink, #11181c);
}

.care-alert__copy p {
    margin: 2px 0 0;
    font-size: 13px;
    line-height: 1.48;
    color: var(--mc-ink-2, #4c5b61);
}

/* =========================================================================
   Interactive Unified 4-Cell Summary KPI Strip
   ========================================================================= */
.care-kpi-strip {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    background-color: var(--mc-glass-bg, rgba(255, 255, 255, 0.46));
    background-image: var(--mc-glass-sheen);
    border: 1px solid var(--mc-glass-border, rgba(255, 255, 255, 0.86));
    border-radius: var(--mc-radius-card, 20px);
    box-shadow: var(--mc-glass-shadow, var(--card-shadow));
    overflow: hidden;
}

.care-kpi-cell {
    padding: 20px 22px;
    border-right: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 6px;
    min-width: 0;
    text-decoration: none;
    color: inherit;
    transition: background-color 0.15s ease;
}

.care-kpi-cell:last-child {
    border-right: none;
}

.care-kpi-cell:hover {
    background: var(--mc-subtle, #f5f7f6);
}

.care-kpi-cell__head {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}

.care-kpi-cell__label {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: var(--mc-ink-3, #7b8a90);
}

.care-kpi-cell__icon-wrap {
    width: 34px;
    height: 34px;
    border-radius: 11px;
    background: var(--mc-badge-sky-bg, #e8f4fd);
    border: none;
    color: var(--mc-badge-sky-ink, #0284c7);
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.care-kpi-cell:nth-child(2) .care-kpi-cell__icon-wrap {
    background: var(--mc-badge-mint-bg, #e6f7f1);
    color: var(--mc-badge-mint-ink, #0b6e5c);
}

.care-kpi-cell:nth-child(3) .care-kpi-cell__icon-wrap {
    background: var(--mc-badge-lavender-bg, #f1ecfe);
    color: var(--mc-badge-lavender-ink, #7c3aed);
}

.care-kpi-cell:nth-child(4) .care-kpi-cell__icon-wrap {
    background: var(--mc-badge-rose-bg, #feeeed);
    color: var(--mc-badge-rose-ink, #dc2626);
}

.care-kpi-cell__icon-wrap.is-warn {
    background: var(--mc-badge-amber-bg, #fef6df) !important;
    border: none;
    color: var(--mc-badge-amber-ink, #b45309) !important;
}

.care-kpi-cell__val-row {
    width: 100%;
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 8px;
}

.care-kpi-cell__value {
    font-size: 28px;
    font-weight: 700;
    letter-spacing: -0.03em;
    line-height: 1.12;
    color: var(--mc-ink, #11181c);
    font-variant-numeric: tabular-nums;
}

.care-kpi-cell__value.is-brand {
    color: var(--mc-brand, #0b6e5c);
}

.care-kpi-cell__value.is-warn {
    color: var(--mc-warn-ink, #92400e);
}

.care-kpi-cell__value.is-muted {
    color: var(--mc-ink-3, #7b8a90);
    font-size: 23px;
}

.care-kpi-cell__arrow {
    color: var(--mc-ink-3, #7b8a90);
    opacity: 0.55;
    transition: transform 0.15s ease, color 0.15s ease, opacity 0.15s ease;
    flex-shrink: 0;
}

.care-kpi-cell:hover .care-kpi-cell__arrow {
    color: var(--mc-brand, #0b6e5c);
    opacity: 1;
    transform: translate(2px, -2px);
}

.care-kpi-cell__meta {
    font-size: 12px;
    color: var(--mc-ink-2, #4c5b61);
    line-height: 1.35;
}

/* Shared Micro Pills */
.care-pill {
    display: inline-flex;
    align-items: center;
    padding: 2px 8px;
    border-radius: 6px;
    font-size: 11.5px;
    font-weight: 600;
    white-space: nowrap;
}

.care-pill--brand {
    background: var(--mc-brand-soft, #e9f7f2);
    border: 1px solid var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
}

.care-pill--neutral {
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    color: var(--mc-ink-2, #4c5b61);
}

.care-pill--warn {
    background: var(--mc-warn-bg, #fefaf0);
    border: 1px solid var(--mc-warn-border, #f3d79e);
    color: var(--mc-warn-ink, #92400e);
}

/* Custom Dark-Mode-Safe Session Chips */
.care-session-chip {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 2px 7px;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 600;
    white-space: nowrap;
}

.care-session-chip.is-morning {
    background: #fef3c7;
    color: #92400e;
    border: 1px solid #fde68a;
}

.care-session-chip.is-evening {
    background: #e0f2fe;
    color: #075985;
    border: 1px solid #bae6fd;
}

:global(html.app-dark .care-session-chip.is-morning) {
    background: rgba(245, 158, 11, 0.16);
    border-color: rgba(251, 191, 36, 0.3);
    color: #fcd34d;
}

:global(html.app-dark .care-session-chip.is-evening) {
    background: rgba(14, 165, 233, 0.16);
    border-color: rgba(56, 189, 248, 0.3);
    color: #7dd3fc;
}

/* =========================================================================
   2-Column Main Workspace Grid
   ========================================================================= */
.care-workspace-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.42fr) minmax(0, 1fr);
    gap: 20px;
    align-items: start;
}

.care-col-main,
.care-col-side {
    display: flex;
    flex-direction: column;
    gap: 20px;
    min-width: 0;
}

.care-card {
    background-color: var(--mc-glass-bg, rgba(255, 255, 255, 0.46));
    background-image: var(--mc-glass-sheen);
    border: 1px solid var(--mc-glass-border, rgba(255, 255, 255, 0.86));
    border-radius: var(--mc-radius-card, 20px);
    box-shadow: var(--mc-glass-shadow, var(--card-shadow));
    overflow: hidden;
    min-width: 0;
}

/* Horizontal Boarding-Pass Next Visit Card */
.care-pass-card {
    display: grid;
    grid-template-columns: 158px minmax(0, 1fr);
}

.care-pass-card__token {
    padding: 24px 16px;
    background:
        radial-gradient(
            circle at 0% 0%,
            rgba(36, 200, 168, 0.28),
            transparent 60%
        ),
        linear-gradient(160deg, #0b6e5c 0%, #0e2420 100%);
    color: #ffffff;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 6px;
    text-align: center;
}

.care-pass-card__token-label {
    font-size: 10.5px;
    font-weight: 700;
    letter-spacing: 0.1em;
    color: #7cefd9;
}

.care-pass-card__token-num {
    font-size: 42px;
    font-weight: 700;
    line-height: 1;
    letter-spacing: -0.04em;
    font-variant-numeric: tabular-nums;
}

.care-pass-card__session {
    margin-top: 4px;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 9px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.14);
    border: 1px solid rgba(255, 255, 255, 0.22);
    font-size: 11.5px;
    font-weight: 600;
}

.care-pass-card__body {
    padding: 22px 24px;
    display: flex;
    flex-direction: column;
    justify-content: center;
    gap: 8px;
    min-width: 0;
}

.care-pass-card__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    flex-wrap: wrap;
}

.care-pass-card__eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: var(--mc-brand, #0b6e5c);
}

.care-pass-card__eyebrow-dot {
    width: 6px;
    height: 6px;
    border-radius: 999px;
    background: #10b981;
}

.care-pass-card__date {
    margin: 0;
    font-size: 20px;
    font-weight: 700;
    letter-spacing: -0.025em;
    color: var(--mc-ink, #11181c);
}

.care-pass-card__meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px 12px;
    font-size: 12.5px;
    font-weight: 500;
    color: var(--mc-ink-2, #4c5b61);
}

.care-pass-card__meta > span:first-child {
    display: inline-flex;
    align-items: center;
    gap: 5px;
}

.care-pass-card__meta svg {
    color: var(--mc-brand, #0b6e5c);
}

.care-pass-card__reason {
    margin: 0;
    font-size: 13px;
    color: var(--mc-ink-2, #4c5b61);
    line-height: 1.45;
}

.care-pass-card__actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 8px;
}

/* Balanced Horizontal Empty-State Card */
.care-empty-hero {
    padding: 24px 24px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    flex-wrap: wrap;
}

.care-empty-hero__left {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    flex: 1 1 18rem;
    min-width: 0;
}

.care-empty-hero__icon {
    width: 44px;
    height: 44px;
    border-radius: 11px;
    background: var(--mc-brand-soft, #e9f7f2);
    border: 1px solid var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.care-empty-hero__copy h2 {
    margin: 0 0 4px;
    font-size: 17px;
    font-weight: 700;
    letter-spacing: -0.02em;
    color: var(--mc-ink, #11181c);
}

.care-empty-hero__copy p {
    margin: 0;
    font-size: 13px;
    line-height: 1.5;
    color: var(--mc-ink-2, #4c5b61);
    max-width: 28rem;
}

.care-trust-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 6px 12px;
    margin-top: 10px;
}

.care-trust-chip {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 11.5px;
    font-weight: 600;
    color: var(--mc-ink-2, #4c5b61);
}

.care-trust-chip svg {
    color: var(--mc-brand, #0b6e5c);
}

.care-empty-hero__cta {
    flex-shrink: 0;
}

/* Shared Panel Chrome */
.care-panel__head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    padding: 16px 20px;
    border-bottom: 1px solid color-mix(in srgb, var(--mc-line, rgba(15, 23, 26, 0.08)) 72%, transparent);
}

.care-panel__title-row {
    display: flex;
    align-items: center;
    gap: 8px;
}

.care-panel__head h3 {
    margin: 0;
    font-size: 15px;
    font-weight: 700;
    letter-spacing: -0.015em;
    color: var(--mc-ink, #11181c);
}

.care-panel__head p {
    margin: 2px 0 0;
    font-size: 12.5px;
    color: var(--mc-ink-3, #7b8a90);
}

.care-count-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 22px;
    height: 20px;
    padding: 0 6px;
    border-radius: 6px;
    background: var(--mc-brand-soft, #e9f7f2);
    border: 1px solid var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
    font-size: 11.5px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}

.care-text-link {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 12.5px;
    font-weight: 600;
    color: var(--mc-brand, #0b6e5c);
    text-decoration: none;
    white-space: nowrap;
    margin-top: 2px;
}

.care-text-link:hover {
    text-decoration: underline;
    text-underline-offset: 3px;
}

/* List Rows with Emerald Hover Accent */
.care-list {
    display: flex;
    flex-direction: column;
}

.care-visit-row {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 14px 20px 14px 17px;
    border-left: 3px solid transparent;
    border-bottom: 1px solid color-mix(in srgb, var(--mc-line, rgba(15, 23, 26, 0.08)) 68%, transparent);
    transition: background-color 0.14s ease, border-left-color 0.14s ease;
    flex-wrap: wrap;
}

.care-visit-row:last-child {
    border-bottom: none;
}

.care-visit-row:hover {
    background: var(--mc-subtle, #f5f7f6);
    border-left-color: var(--mc-brand, #0b6e5c);
}

.care-visit-row__token {
    width: 44px;
    height: 44px;
    border-radius: 10px;
    display: grid;
    place-items: center;
    font-size: 13.5px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    flex-shrink: 0;
    background: var(--mc-brand-soft, #e9f7f2);
    border: 1px solid var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
}

.care-visit-row__token.evening {
    background: var(--mc-subtle, #f5f7f6);
    border-color: var(--mc-line-strong, rgba(15, 23, 26, 0.13));
    color: var(--mc-ink, #11181c);
}

.care-visit-row__info {
    flex: 1 1 12rem;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 3px;
}

.care-visit-row__title-line {
    display: flex;
    align-items: center;
    gap: 7px;
    flex-wrap: wrap;
}

.care-visit-row__title-line strong {
    font-size: 14px;
    font-weight: 700;
    color: var(--mc-ink, #11181c);
}

.care-visit-row__reason {
    margin: 0;
    font-size: 12.5px;
    color: var(--mc-ink-2, #4c5b61);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.care-visit-row__actions {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    flex-shrink: 0;
}

.care-row-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
    height: 32px;
    padding: 0 11px;
    border-radius: 8px;
    border: 1px solid var(--mc-line-strong, rgba(15, 23, 26, 0.13));
    background: var(--mc-surface, #ffffff);
    color: var(--mc-ink, #11181c);
    font-family: inherit;
    font-size: 12.5px;
    font-weight: 600;
    cursor: pointer;
    white-space: nowrap;
    transition:
        background-color 0.14s ease,
        border-color 0.14s ease,
        color 0.14s ease;
}

.care-row-btn:hover {
    background: var(--mc-subtle, #f5f7f6);
    border-color: var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
}

.care-row-btn--danger {
    color: var(--mc-danger-ink, #b91c1c);
    border-color: var(--mc-danger-border, #fecaca);
    background: var(--mc-surface, #ffffff);
}

.care-row-btn--danger:hover {
    background: var(--mc-danger-bg, #fef2f2);
    border-color: var(--mc-danger-ink, #b91c1c);
    color: var(--mc-danger-ink, #b91c1c);
}

.care-visit-row__locked {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 9px;
    border-radius: 7px;
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    font-size: 11.5px;
    font-weight: 600;
    color: var(--mc-ink-2, #4c5b61);
    white-space: nowrap;
}

.care-btn {
    width: auto !important;
    white-space: nowrap;
    border-radius: 8px !important;
    min-height: 34px !important;
    font-size: 12.5px !important;
    font-weight: 600 !important;
    padding-left: 11px !important;
    padding-right: 11px !important;
}

/* Recent Visits with Mini Calendar Date Tiles */
.care-past-row {
    padding: 13px 20px;
    border-bottom: 1px solid color-mix(in srgb, var(--mc-line, rgba(15, 23, 26, 0.08)) 68%, transparent);
    display: flex;
    align-items: center;
    gap: 12px;
    transition: background-color 0.14s ease;
}

.care-past-row:last-child {
    border-bottom: none;
}

.care-past-row:hover {
    background: var(--mc-subtle, #f5f7f6);
}

.care-date-tile {
    width: 42px;
    height: 42px;
    border-radius: 10px;
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    color: var(--mc-ink-2, #4c5b61);
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    line-height: 1.05;
    flex-shrink: 0;
}

.care-date-tile strong {
    font-size: 14px;
    font-weight: 700;
    color: var(--mc-ink, #11181c);
    font-variant-numeric: tabular-nums;
}

.care-date-tile span {
    font-size: 9.5px;
    font-weight: 700;
    letter-spacing: 0.04em;
    color: var(--mc-brand, #0b6e5c);
}

.care-past-row__body {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 3px;
}

.care-past-row__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    flex-wrap: wrap;
}

.care-past-row__top strong {
    font-size: 13.5px;
    font-weight: 700;
    color: var(--mc-ink, #11181c);
}

.care-past-row__badges {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    flex-wrap: wrap;
}

.care-past-row__line {
    margin: 0;
    font-size: 12.5px;
    line-height: 1.45;
    color: var(--mc-ink-2, #4c5b61);
}

.care-past-row__line.is-muted {
    color: var(--mc-ink-3, #7b8a90);
}

.care-panel-empty {
    padding: 32px 20px;
    text-align: center;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 5px;
    color: var(--mc-ink-3, #7b8a90);
}

.care-panel-empty strong {
    font-size: 13.5px;
    font-weight: 600;
    color: var(--mc-ink, #11181c);
    margin-top: 2px;
}

.care-panel-empty p {
    margin: 0;
    font-size: 12.5px;
    line-height: 1.45;
    max-width: 18rem;
}

/* Clinic Care Desk */
.care-team-list {
    display: flex;
    flex-direction: column;
}

.care-team-row {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 12px 20px;
    border-bottom: 1px solid color-mix(in srgb, var(--mc-line, rgba(15, 23, 26, 0.08)) 68%, transparent);
}

.care-team-avatar {
    width: 34px;
    height: 34px;
    border-radius: 9px;
    background: var(--mc-brand-soft, #e9f7f2);
    border: 1px solid var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
    font-size: 12px;
    font-weight: 700;
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.care-team-copy {
    display: flex;
    flex-direction: column;
    min-width: 0;
    line-height: 1.3;
}

.care-team-copy strong {
    font-size: 13.5px;
    font-weight: 600;
    color: var(--mc-ink, #11181c);
}

.care-team-copy span {
    font-size: 12px;
    color: var(--mc-ink-3, #7b8a90);
}

.care-desk-phone {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 12px 20px;
    border-bottom: 1px solid color-mix(in srgb, var(--mc-line, rgba(15, 23, 26, 0.08)) 68%, transparent);
    text-decoration: none;
    color: var(--mc-ink, #11181c);
    font-size: 13.5px;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    transition: background-color 0.14s ease;
}

.care-desk-phone:hover {
    background: var(--mc-subtle, #f5f7f6);
}

.care-desk-phone__left {
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.care-desk-phone__left svg {
    color: var(--mc-brand, #0b6e5c);
}

.care-desk-shortcuts {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    background: var(--mc-subtle, #f5f7f6);
}

.care-desk-link {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 12px 10px;
    font-size: 12.5px;
    font-weight: 600;
    color: var(--mc-ink-2, #4c5b61);
    text-decoration: none;
    border-right: 1px solid color-mix(in srgb, var(--mc-line, rgba(15, 23, 26, 0.08)) 68%, transparent);
    transition:
        background-color 0.14s ease,
        color 0.14s ease;
}

.care-desk-link:last-child {
    border-right: none;
}

.care-desk-link:hover {
    background: var(--mc-surface, #ffffff);
    color: var(--mc-brand, #0b6e5c);
}

/* Cancel Dialog */
.cancel-dialog-text {
    margin: 0;
    font-size: 0.92rem;
    line-height: 1.55;
    color: var(--mc-ink, #11181c);
}

.cancel-dialog-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.65rem;
    width: 100%;
}

/* Responsive */
@media (max-width: 1024px) {
    .care-workspace-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}

@media (max-width: 960px) {
    .care-kpi-strip {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .care-kpi-cell:nth-child(2n) {
        border-right: none;
    }

    .care-kpi-cell:nth-child(-n + 2) {
        border-bottom: 1px solid color-mix(in srgb, var(--mc-line, rgba(15, 23, 26, 0.08)) 68%, transparent);
    }
}

@media (max-width: 640px) {
    .care-header {
        align-items: stretch;
        gap: 0.75rem;
    }

    .care-header__actions {
        width: 100%;
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 6px;
    }

    .care-action-btn {
        height: 36px;
        padding: 0 12px;
        font-size: 12.5px;
    }

    .care-action-btn--primary {
        grid-column: 1 / -1;
    }

    .care-kpi-cell {
        padding: 14px 12px;
        gap: 6px;
    }

    .care-kpi-cell__value {
        font-size: 21px;
    }

    .care-kpi-cell__meta {
        font-size: 11px;
        line-height: 1.3;
    }

    .care-pass-card {
        grid-template-columns: minmax(0, 1fr);
    }

    .care-pass-card__token {
        flex-direction: row;
        justify-content: space-between;
        padding: 14px 18px;
    }

    .care-pass-card__token-num {
        font-size: 26px;
    }

    .care-empty-hero {
        flex-direction: column;
        align-items: stretch;
    }

    .care-visit-row__actions {
        width: 100%;
        display: grid;
        grid-template-columns: 1fr auto;
    }
}

@media (max-width: 340px) {
    .care-kpi-strip {
        grid-template-columns: minmax(0, 1fr);
    }

    .care-kpi-cell {
        border-right: none;
        border-bottom: 1px solid color-mix(in srgb, var(--mc-line, rgba(15, 23, 26, 0.08)) 68%, transparent);
    }

    .care-kpi-cell:last-child {
        border-bottom: none;
    }
}
</style>
