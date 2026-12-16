<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import Message from 'primevue/message';
import Tag from 'primevue/tag';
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

const props = defineProps<{
    appointments: AppointmentCard[];
    bookingEnabled: boolean;
    accountBookingBlocked?: boolean;
    accountBookingBlockedReason?: string | null;
    activeMedicineBookingsCount?: number;
    patientProfile?: PatientProfile;
    pastAppointments: PastAppointment[];
    billingInfo: Billing;
}>();

defineOptions({
    layout: {
        title: 'Home',
    },
});

const page = usePage();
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
</script>

<template>
    <div class="care-home">
        <Head title="Home" />

        <!-- Clean Greeting Header -->
        <header class="care-greeting">
            <h1 class="care-greeting__title">
                {{ greetingText }}{{ firstName ? `, ${firstName}` : '' }}
            </h1>
            <div
                v-if="
                    patientProfile &&
                    (patientProfile.maritalStatus ||
                        patientProfile.gender ||
                        (patientProfile.age !== null &&
                            patientProfile.age !== undefined) ||
                        patientProfile.city)
                "
                class="care-profile-pills"
            >
                <span
                    v-if="patientProfile?.maritalStatus"
                    class="care-profile-pill care-profile-pill--accent"
                >
                    <i class="pi pi-heart"></i>
                    {{ patientProfile.maritalStatus }}
                </span>
                <span v-if="patientProfile?.gender" class="care-profile-pill">
                    <i class="pi pi-user"></i>
                    {{ patientProfile.gender }}
                </span>
                <span
                    v-if="
                        patientProfile?.age !== null &&
                        patientProfile?.age !== undefined
                    "
                    class="care-profile-pill"
                >
                    <i class="pi pi-calendar"></i>
                    {{ patientProfile.age }} yrs
                </span>
                <span v-if="patientProfile?.city" class="care-profile-pill">
                    <i class="pi pi-map-marker"></i>
                    {{ patientProfile.city }}
                </span>
            </div>
        </header>

        <Message v-if="pageError" severity="error" :closable="false">
            {{ pageError }}
        </Message>

        <section
            v-if="props.accountBookingBlocked"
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
                        {{
                            props.accountBookingBlockedReason ||
                            'Online appointment and medicine booking is currently restricted for your family account. Please contact the clinic reception for assistance.'
                        }}
                    </p>
                </div>
            </div>
        </section>

        <!-- Primary Spotlight + Quick Actions (2-col on laptop, stacked on phone) -->
        <div class="care-hero-grid">
            <section v-if="nextVisit" class="visit-pass">
                <div class="visit-pass__top">
                    <span class="visit-pass__eyebrow">
                        <i class="pi pi-calendar"></i>
                        Upcoming Appointment
                    </span>
                    <span class="visit-pass__session">
                        <i
                            :class="
                                nextVisit.session === 'Morning'
                                    ? 'pi pi-sun'
                                    : 'pi pi-moon'
                            "
                        ></i>
                        {{ nextVisit.session }}
                    </span>
                </div>

                <div class="visit-pass__main">
                    <div class="visit-pass__token-box">
                        <span class="visit-pass__token-label">TOKEN</span>
                        <strong class="visit-pass__token-num">
                            {{ formatToken(nextVisit.number) }}
                        </strong>
                    </div>

                    <div class="visit-pass__details">
                        <strong class="visit-pass__date">{{
                            nextVisit.date
                        }}</strong>
                        <span
                            v-if="
                                nextVisit.patientName &&
                                nextVisit.patientName !== currentPatientName
                            "
                            class="visit-pass__for"
                        >
                            For {{ nextVisit.patientName }}
                        </span>
                        <span
                            v-if="nextVisit.reason"
                            class="visit-pass__reason"
                        >
                            {{ nextVisit.reason }}
                        </span>
                    </div>
                </div>

                <div class="visit-pass__actions">
                    <button
                        type="button"
                        class="visit-pass__btn visit-pass__btn--primary"
                        @click="router.visit(liveStatus().url)"
                    >
                        <i class="pi pi-bolt"></i>
                        <span>Live Queue</span>
                    </button>
                    <button
                        type="button"
                        class="visit-pass__btn visit-pass__btn--ghost"
                        @click="router.visit(myAppointments().url)"
                    >
                        <i class="pi pi-sliders-h"></i>
                        <span>Manage Appointment</span>
                    </button>
                </div>
            </section>

            <section v-else class="book-cta-card">
                <div class="book-cta-card__icon">
                    <i class="pi pi-calendar-plus"></i>
                </div>
                <div class="book-cta-card__copy">
                    <h2>No upcoming appointment</h2>
                    <p>Book a morning or evening token online.</p>
                </div>
                <Button
                    v-if="bookingEnabled"
                    label="Book an Appointment"
                    icon="pi pi-arrow-right"
                    icon-pos="right"
                    class="book-cta-card__btn"
                    @click="router.visit(bookAppointment().url)"
                />
                <Button
                    v-else
                    label="Booking Closed"
                    icon="pi pi-calendar-times"
                    severity="secondary"
                    disabled
                    class="book-cta-card__btn"
                />
            </section>

            <!-- 3-Tile Mobile-First Quick Actions -->
            <section class="quick-tiles" aria-label="Quick actions">
                <button
                    type="button"
                    class="quick-tile"
                    :disabled="!bookingEnabled"
                    @click="router.visit(bookAppointment().url)"
                >
                    <span class="quick-tile__icon quick-tile__icon--teal">
                        <i class="pi pi-plus-circle"></i>
                    </span>
                    <strong class="quick-tile__label">Book Appointment</strong>
                    <small class="quick-tile__hint">
                        {{ bookingEnabled ? 'Pick a slot' : 'Closed' }}
                    </small>
                </button>

                <button
                    type="button"
                    class="quick-tile"
                    @click="router.visit(myAppointments().url)"
                >
                    <span class="quick-tile__icon quick-tile__icon--amber">
                        <i class="pi pi-calendar"></i>
                        <span
                            v-if="appointments.length > 0"
                            class="quick-tile__badge"
                        >
                            {{ appointments.length }}
                        </span>
                    </span>
                    <strong class="quick-tile__label">My Appointments</strong>
                    <small class="quick-tile__hint">
                        {{
                            appointments.length > 0
                                ? `${appointments.length} upcoming`
                                : `${pastAppointments.length} past`
                        }}
                    </small>
                </button>

                <button
                    type="button"
                    class="quick-tile"
                    @click="
                        router.visit(
                            (activeMedicineBookingsCount ?? 0) > 0
                                ? myMedicineBookings().url
                                : bookMedicine().url,
                        )
                    "
                >
                    <span class="quick-tile__icon quick-tile__icon--violet">
                        <i class="pi pi-box"></i>
                        <span
                            v-if="(activeMedicineBookingsCount ?? 0) > 0"
                            class="quick-tile__badge"
                        >
                            {{ activeMedicineBookingsCount }}
                        </span>
                    </span>
                    <strong class="quick-tile__label">Book Medicine</strong>
                    <small class="quick-tile__hint">
                        {{
                            (activeMedicineBookingsCount ?? 0) > 0
                                ? `${activeMedicineBookingsCount} active`
                                : 'Order / Track'
                        }}
                    </small>
                </button>

                <button
                    type="button"
                    class="quick-tile"
                    @click="router.visit(liveStatus().url)"
                >
                    <span class="quick-tile__icon quick-tile__icon--blue">
                        <i class="pi pi-bolt"></i>
                        <span class="quick-tile__live-dot"></span>
                    </span>
                    <strong class="quick-tile__label">Live Queue</strong>
                    <small class="quick-tile__hint">Check wait</small>
                </button>
            </section>
        </div>

        <!-- Visits Content Grid (2-col on laptop when both exist) -->
        <div
            v-if="appointments.length > 0 || pastAppointments.length > 0"
            class="care-content-grid"
            :class="{
                'care-content-grid--single':
                    appointments.length === 0 || pastAppointments.length === 0,
            }"
        >
            <!-- Upcoming Visits Management List -->
            <section v-if="appointments.length > 0" class="care-section">
                <header class="care-section__header">
                    <div class="care-section__title-row">
                        <h3>Your Upcoming Appointments</h3>
                        <span class="care-count-pill">{{
                            appointments.length
                        }}</span>
                    </div>
                    <button
                        type="button"
                        class="care-text-link"
                        @click="router.visit(myAppointments().url)"
                    >
                        View all <i class="pi pi-angle-right"></i>
                    </button>
                </header>

                <div class="visit-list">
                    <article
                        v-for="visit in appointments"
                        :key="visit.id"
                        class="visit-row"
                    >
                        <div class="visit-row__top">
                            <div
                                class="visit-row__token"
                                :class="visit.session.toLowerCase()"
                            >
                                <span>#{{ formatToken(visit.number) }}</span>
                            </div>

                            <div class="visit-row__info">
                                <div class="visit-row__title-line">
                                    <strong>{{ visit.date }}</strong>
                                    <Tag
                                        :value="visit.session"
                                        :severity="
                                            visit.session === 'Morning'
                                                ? 'warn'
                                                : 'info'
                                        "
                                        class="care-tag"
                                    />
                                </div>
                                <p
                                    v-if="
                                        visit.patientName &&
                                        visit.patientName !== currentPatientName
                                    "
                                    class="visit-row__sub"
                                >
                                    For {{ visit.patientName }}
                                </p>
                                <p
                                    v-if="visit.reason"
                                    class="visit-row__reason"
                                >
                                    {{ visit.reason }}
                                </p>
                            </div>
                        </div>

                        <div v-if="visit.canCancel" class="visit-row__actions">
                            <Button
                                label="Edit / Reschedule"
                                icon="pi pi-pencil"
                                severity="secondary"
                                outlined
                                size="small"
                                class="care-btn"
                                @click="router.visit(myAppointments().url)"
                            />
                            <Button
                                label="Cancel"
                                icon="pi pi-times"
                                severity="danger"
                                outlined
                                size="small"
                                class="care-btn"
                                @click="openCancelDialog(visit, false)"
                            />
                        </div>
                        <div v-else class="visit-row__locked">
                            <i class="pi pi-lock"></i>
                            <span>
                                Session started
                                <template v-if="visit.sessionStartLabel">
                                    ({{ visit.sessionStartLabel }})
                                </template>
                            </span>
                        </div>
                    </article>
                </div>
            </section>

            <!-- Recent Completed Visits -->
            <section v-if="pastAppointments.length > 0" class="care-section">
                <header class="care-section__header">
                    <h3>Recent Appointments</h3>
                    <button
                        type="button"
                        class="care-text-link"
                        @click="router.visit(myAppointments().url)"
                    >
                        Full history <i class="pi pi-angle-right"></i>
                    </button>
                </header>

                <div class="past-list">
                    <article
                        v-for="(visit, index) in pastAppointments.slice(0, 3)"
                        :key="index"
                        class="past-row"
                    >
                        <div class="past-row__top">
                            <strong>{{ visit.date }}</strong>
                            <span
                                v-if="
                                    visit.patientName &&
                                    visit.patientName !== currentPatientName
                                "
                                class="past-row__for"
                            >
                                {{ visit.patientName }}
                            </span>
                        </div>
                        <p v-if="visit.reason" class="past-row__line">
                            {{ visit.reason }}
                        </p>
                        <p v-else class="past-row__line past-row__line--muted">
                            Appointment completed
                        </p>
                    </article>
                </div>
            </section>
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
    gap: 1.35rem;
}

.care-hero-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr);
    gap: 1.15rem;
    align-items: stretch;
}

.care-content-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 1.25rem;
    align-items: start;
}

.care-content-grid--single {
    grid-template-columns: minmax(0, 1fr);
}

@media (max-width: 900px) {
    .care-hero-grid,
    .care-content-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}

/* Greeting Header */
.care-greeting {
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
    padding: 0.25rem 0.15rem 0;
}

.care-greeting__clinic {
    font-size: 0.8rem;
    font-weight: 800;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: #0f766e;
}

.care-greeting__title {
    margin: 0;
    font-size: 1.72rem;
    font-weight: 800;
    color: #13221e;
    letter-spacing: -0.025em;
    line-height: 1.18;
}

.care-greeting__sub {
    margin: 0.12rem 0 0;
    font-size: 0.94rem;
    color: #435751;
}

.care-profile-pills {
    display: flex;
    flex-wrap: wrap;
    gap: 0.45rem;
    margin-top: 0.55rem;
}

.care-profile-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.36rem;
    padding: 0.24rem 0.65rem;
    border-radius: 999px;
    background: #ffffff;
    border: 1px solid #d7e3df;
    color: #364b46;
    font-size: 0.78rem;
    font-weight: 600;
}

.care-profile-pill i {
    font-size: 0.74rem;
    color: #0f766e;
}

.care-profile-pill--accent {
    background: #eefaf7;
    border-color: #b7e4db;
    color: #0f5f59;
}

/* Next Visit Boarding Pass */
.visit-pass {
    border-radius: 22px;
    padding: 1.45rem;
    background: linear-gradient(135deg, #0f766e 0%, #0d9488 60%, #14b8a6 100%);
    color: #ffffff;
    display: flex;
    flex-direction: column;
    gap: 1.2rem;
    box-shadow: 0 14px 32px -12px rgba(15, 118, 110, 0.5);
}

.visit-pass__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.visit-pass__eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.78rem;
    font-weight: 800;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    opacity: 0.94;
}

.visit-pass__session {
    display: inline-flex;
    align-items: center;
    gap: 0.36rem;
    padding: 0.26rem 0.72rem;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.22);
    font-size: 0.8rem;
    font-weight: 800;
}

.visit-pass__main {
    display: flex;
    align-items: center;
    gap: 1.1rem;
}

.visit-pass__token-box {
    min-width: 4.85rem;
    padding: 0.65rem 0.85rem;
    border-radius: 16px;
    background: rgba(255, 255, 255, 0.2);
    border: 1px solid rgba(255, 255, 255, 0.32);
    display: flex;
    flex-direction: column;
    align-items: center;
    line-height: 1.08;
    flex-shrink: 0;
}

.visit-pass__token-label {
    font-size: 0.7rem;
    font-weight: 800;
    letter-spacing: 0.08em;
    opacity: 0.94;
}

.visit-pass__token-num {
    font-size: 2rem;
    font-weight: 900;
    letter-spacing: -0.03em;
    font-variant-numeric: tabular-nums;
}

.visit-pass__details {
    display: flex;
    flex-direction: column;
    gap: 0.22rem;
    min-width: 0;
}

.visit-pass__date {
    font-size: 1.14rem;
    font-weight: 800;
    letter-spacing: -0.015em;
}

.visit-pass__for {
    font-size: 0.88rem;
    font-weight: 700;
    opacity: 0.96;
}

.visit-pass__reason {
    font-size: 0.85rem;
    opacity: 0.92;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.visit-pass__actions {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 0.7rem;
}

.visit-pass__btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    min-height: 2.75rem;
    padding: 0.65rem 0.9rem;
    border-radius: 13px;
    font-family: inherit;
    font-size: 0.9rem;
    font-weight: 800;
    cursor: pointer;
    border: none;
    transition:
        transform 0.14s ease,
        background 0.15s ease;
}

.visit-pass__btn:active {
    transform: scale(0.98);
}

.visit-pass__btn--primary {
    background: #ffffff;
    color: #0f766e;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
}

.visit-pass__btn--ghost {
    background: rgba(255, 255, 255, 0.18);
    color: #ffffff;
    border: 1px solid rgba(255, 255, 255, 0.28);
}

/* Empty State Book CTA Card */
.book-cta-card {
    border-radius: 22px;
    padding: 1.5rem;
    background: linear-gradient(135deg, #ffffff 0%, #eff8f3 100%);
    border: 1px solid #d5e8de;
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.9rem;
    box-shadow: 0 6px 20px rgba(15, 45, 38, 0.05);
}

.book-cta-card__icon {
    width: 3rem;
    height: 3rem;
    border-radius: 14px;
    background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%);
    color: #ffffff;
    display: grid;
    place-items: center;
    font-size: 1.35rem;
    box-shadow: 0 6px 14px rgba(15, 118, 110, 0.22);
}

.book-cta-card__copy h2 {
    margin: 0 0 0.25rem;
    font-size: 1.24rem;
    font-weight: 800;
    color: #13221e;
}

.book-cta-card__copy p {
    margin: 0;
    font-size: 0.92rem;
    line-height: 1.5;
    color: #435751;
}

.book-cta-card__btn {
    border-radius: 13px !important;
    min-height: 2.85rem;
    font-size: 0.94rem !important;
    font-weight: 700 !important;
    width: 100%;
    max-width: 17rem;
}

/* 4-Tile Quick Actions (2x2 clean grid) */
.quick-tiles {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.75rem;
}

.quick-tile {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    gap: 0.5rem;
    padding: 1.1rem 0.55rem;
    border-radius: 18px;
    background: #ffffff;
    border: 1px solid #dce8e2;
    cursor: pointer;
    font-family: inherit;
    transition:
        transform 0.14s ease,
        border-color 0.15s ease,
        box-shadow 0.15s ease;
    box-shadow: 0 2px 10px rgba(15, 45, 38, 0.03);
}

.quick-tile:hover:not(:disabled) {
    transform: translateY(-2px);
    border-color: #99f6e4;
    box-shadow: 0 8px 18px rgba(15, 118, 110, 0.08);
}

.quick-tile:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.quick-tile__icon {
    position: relative;
    width: 2.9rem;
    height: 2.9rem;
    border-radius: 13px;
    display: grid;
    place-items: center;
    font-size: 1.25rem;
}

.quick-tile__icon--teal {
    background: #e6f7f4;
    color: #0f766e;
}

.quick-tile__icon--amber {
    background: #fef3c7;
    color: #d97706;
}

.quick-tile__icon--blue {
    background: #e0f2fe;
    color: #0284c7;
}

.quick-tile__icon--violet {
    background: #ede9fe;
    color: #7c3aed;
}

.quick-tile__badge {
    position: absolute;
    top: -0.25rem;
    right: -0.25rem;
    min-width: 1.35rem;
    height: 1.35rem;
    padding: 0 0.32rem;
    border-radius: 999px;
    background: #0f766e;
    color: #ffffff;
    font-size: 0.72rem;
    font-weight: 800;
    display: grid;
    place-items: center;
    border: 2px solid #ffffff;
}

.quick-tile__live-dot {
    position: absolute;
    top: 0.25rem;
    right: 0.25rem;
    width: 0.55rem;
    height: 0.55rem;
    border-radius: 50%;
    background: #22c55e;
    box-shadow: 0 0 0 2px #ffffff;
}

.quick-tile__label {
    font-size: 0.92rem;
    font-weight: 800;
    color: #13221e;
}

.quick-tile__hint {
    font-size: 0.78rem;
    font-weight: 600;
    color: #435751;
}

/* Sections */
.care-section {
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
}

.care-section__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 0.15rem;
}

.care-section__title-row {
    display: flex;
    align-items: center;
    gap: 0.55rem;
}

.care-section__header h3 {
    margin: 0;
    font-size: 1.06rem;
    font-weight: 800;
    color: #13221e;
}

.care-count-pill {
    min-width: 1.5rem;
    height: 1.5rem;
    padding: 0 0.42rem;
    border-radius: 999px;
    background: #e2f1ea;
    color: #0f766e;
    font-size: 0.76rem;
    font-weight: 800;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.care-text-link {
    display: inline-flex;
    align-items: center;
    gap: 0.2rem;
    border: none;
    background: transparent;
    color: #0f766e;
    font-family: inherit;
    font-size: 0.88rem;
    font-weight: 800;
    cursor: pointer;
    padding: 0.3rem 0.1rem;
}

/* Visit Rows */
.visit-list,
.past-list {
    display: flex;
    flex-direction: column;
    gap: 0.8rem;
}

.visit-row,
.past-row {
    background: #ffffff;
    border: 1px solid #dce8e2;
    border-radius: 18px;
    padding: 1.15rem;
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
    box-shadow: 0 2px 10px rgba(15, 45, 38, 0.03);
}

.visit-row__top {
    display: flex;
    align-items: center;
    gap: 0.95rem;
}

.visit-row__token {
    width: 3.2rem;
    height: 3.2rem;
    border-radius: 13px;
    display: grid;
    place-items: center;
    font-size: 1rem;
    font-weight: 900;
    font-variant-numeric: tabular-nums;
    flex-shrink: 0;
}

.visit-row__token.morning {
    background: #fef3c7;
    color: #b45309;
}

.visit-row__token.evening {
    background: #e0f2fe;
    color: #0369a1;
}

.visit-row__info {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    min-width: 0;
    flex: 1;
}

.visit-row__title-line {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    flex-wrap: wrap;
}

.visit-row__title-line strong {
    font-size: 1rem;
    font-weight: 800;
    color: #13221e;
}

.care-tag {
    font-size: 0.75rem !important;
    padding: 0.16rem 0.52rem !important;
}

.visit-row__sub {
    margin: 0;
    font-size: 0.84rem;
    font-weight: 700;
    color: #0f766e;
}

.visit-row__reason {
    margin: 0;
    font-size: 0.85rem;
    color: #435751;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.visit-row__actions {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    padding-top: 0.75rem;
    border-top: 1px dashed #dce8e2;
}

.visit-row__locked {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    font-size: 0.82rem;
    font-weight: 700;
    color: #475569;
    padding-top: 0.55rem;
    border-top: 1px dashed #dce8e2;
}

.care-btn {
    width: auto !important;
    white-space: nowrap;
    border-radius: 11px !important;
    min-height: 2.55rem !important;
    font-size: 0.88rem !important;
    font-weight: 700 !important;
    padding-left: 0.88rem !important;
    padding-right: 0.88rem !important;
}

/* Past Visits */
.past-row {
    gap: 0.45rem;
}

.past-row__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.55rem;
}

.past-row__top strong {
    font-size: 0.98rem;
    font-weight: 800;
    color: #13221e;
}

.past-row__for {
    font-size: 0.78rem;
    font-weight: 700;
    color: #0f766e;
    background: #eef7f3;
    padding: 0.18rem 0.58rem;
    border-radius: 999px;
}

.past-row__line {
    margin: 0;
    font-size: 0.88rem;
    color: #1e293b;
    line-height: 1.48;
}

.past-row__line span {
    font-weight: 800;
    color: #13221e;
}

.past-row__line--muted {
    color: #475569;
}

.cancel-dialog-text {
    margin: 0;
    font-size: 0.94rem;
    line-height: 1.55;
    color: #1e293b;
}

.cancel-dialog-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.55rem;
    width: 100%;
}

@media (max-width: 640px) {
    .care-greeting__title {
        font-size: 1.46rem;
    }

    .book-cta-card__btn {
        max-width: 100%;
    }

    .visit-row__actions {
        display: grid;
        grid-template-columns: 1fr auto;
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
</style>
