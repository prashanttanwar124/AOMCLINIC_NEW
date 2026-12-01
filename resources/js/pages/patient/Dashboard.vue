<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import Message from 'primevue/message';
import Tag from 'primevue/tag';
import {
    create as bookAppointment,
    destroy as destroyAppointment,
    index as myAppointments,
} from '@/actions/App/Http/Controllers/Patient/PatientAppointmentController';
import { liveStatus } from '@/routes/patient';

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
    diagnosis: string | null;
    treatment: string | null;
    medicines: unknown;
};

type Prescription = {
    date: string;
    treatment: string;
    days: number;
    medicines: unknown;
};

type Billing = {
    hasDue: boolean;
    amount: string | null;
    paymentType: string | null;
    date: string | null;
};

const props = defineProps<{
    appointments: AppointmentCard[];
    bookingEnabled: boolean;
    pastAppointments: PastAppointment[];
    latestPrescription: Prescription | null;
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
    const hour = new Date().getHours();
    if (hour < 12) return 'Good morning';
    if (hour < 17) return 'Good afternoon';
    return 'Good evening';
});
const pageError = computed(
    () => (page.props.errors as Record<string, string> | undefined)?.appointment ?? null,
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
    <div class="page-grid patient-dash">
        <Head title="Home" />

        <!-- Warm Wellness Welcome Hero -->
        <section class="page-card dash-hero">
            <div class="dash-hero__copy">
                <span class="dash-eyebrow">
                    <i class="pi pi-sparkles"></i> Your Care Space
                </span>
                <h2 class="panel-title dash-hero__title">
                    {{ greetingText }}{{ firstName ? `, ${firstName}` : '' }}
                </h2>
                <p class="dash-hero__subtitle">
                    Wishing you a calm, healthy day ahead. Book a visit in seconds or check live wait times from anywhere.
                </p>

                <div class="dash-hero__actions">
                    <Button
                        v-if="bookingEnabled"
                        label="Book a Visit"
                        icon="pi pi-calendar-plus"
                        class="dash-btn dash-btn--primary"
                        @click="router.visit(bookAppointment().url)"
                    />
                    <Button
                        v-else
                        label="Booking Closed"
                        icon="pi pi-calendar-times"
                        severity="secondary"
                        disabled
                        class="dash-btn"
                    />

                    <Button
                        label="My Visits"
                        icon="pi pi-calendar"
                        severity="secondary"
                        outlined
                        class="dash-btn"
                        @click="router.visit(myAppointments().url)"
                    />

                    <Button
                        label="Live Queue"
                        icon="pi pi-bolt"
                        severity="secondary"
                        text
                        class="dash-btn"
                        @click="router.visit(liveStatus().url)"
                    />
                </div>
            </div>

            <div v-if="nextVisit" class="hero-ticket" @click="router.visit(liveStatus().url)">
                <div class="hero-ticket__top">
                    <span class="hero-ticket__label">UPCOMING VISIT</span>
                    <span class="hero-ticket__session">{{ nextVisit.session }}</span>
                </div>
                <div class="hero-ticket__token">
                    #{{ formatToken(nextVisit.number) }}
                </div>
                <div class="hero-ticket__date">{{ nextVisit.date }}</div>
                <div class="hero-ticket__cta">
                    <span>Check live queue</span>
                    <i class="pi pi-arrow-right"></i>
                </div>
            </div>
        </section>

        <!-- Quick Care Tiles (Thumb-friendly on mobile) -->
        <section class="dash-stats">
            <button
                type="button"
                class="page-card dash-stat dash-stat--interactive"
                @click="router.visit(myAppointments().url)"
            >
                <span class="dash-stat__icon dash-stat__icon--teal">
                    <i class="pi pi-calendar-clock"></i>
                </span>
                <div>
                    <span class="dash-stat__label">Upcoming Visits</span>
                    <strong class="dash-stat__value">{{ appointments.length }}</strong>
                </div>
            </button>

            <button
                type="button"
                class="page-card dash-stat dash-stat--interactive"
                @click="router.visit(myAppointments().url)"
            >
                <span class="dash-stat__icon dash-stat__icon--green">
                    <i class="pi pi-heart"></i>
                </span>
                <div>
                    <span class="dash-stat__label">Completed Visits</span>
                    <strong class="dash-stat__value">{{ pastAppointments.length }}</strong>
                </div>
            </button>

            <button
                type="button"
                class="page-card dash-stat dash-stat--interactive"
                @click="router.visit(liveStatus().url)"
            >
                <span class="dash-stat__icon dash-stat__icon--blue">
                    <i class="pi pi-bolt"></i>
                </span>
                <div>
                    <span class="dash-stat__label">Live Queue</span>
                    <strong class="dash-stat__value">Check Now</strong>
                </div>
            </button>
        </section>

        <Message v-if="pageError" severity="error" :closable="false">
            {{ pageError }}
        </Message>

        <!-- Upcoming Appointments -->
        <section class="page-card dash-section">
            <header class="dash-section__header">
                <div class="dash-section__title-group">
                    <h3 class="panel-title">Upcoming Appointments</h3>
                    <Tag
                        :value="`${appointments.length}`"
                        :severity="appointments.length > 0 ? 'info' : 'secondary'"
                        rounded
                    />
                </div>

                <Button
                    label="Manage All"
                    icon="pi pi-arrow-right"
                    icon-pos="right"
                    text
                    size="small"
                    class="dash-btn"
                    @click="router.visit(myAppointments().url)"
                />
            </header>

            <div v-if="appointments.length > 0" class="upcoming-list">
                <article
                    v-for="visit in appointments"
                    :key="visit.id"
                    class="visit-row"
                >
                    <div
                        class="visit-row__token"
                        :class="visit.session.toLowerCase()"
                    >
                        <span class="visit-row__token-label">TOKEN</span>
                        <strong>{{ formatToken(visit.number) }}</strong>
                    </div>

                    <div class="visit-row__body">
                        <div class="visit-row__title-line">
                            <h4>{{ visit.date }}</h4>
                            <Tag
                                :value="visit.session"
                                :severity="visit.session === 'Morning' ? 'warn' : 'info'"
                                class="dash-tag"
                            />
                            <Tag
                                :value="visit.type"
                                severity="secondary"
                                class="dash-tag"
                            />
                        </div>

                        <p class="visit-row__meta">
                            <span
                                v-if="
                                    visit.patientName &&
                                    visit.patientName !== currentPatientName
                                "
                            >
                                For <strong>{{ visit.patientName }}</strong> ·
                            </span>
                            Status: <span class="capitalize">{{ visit.status }}</span>
                            <span v-if="visit.sessionStartLabel">
                                · Starts {{ visit.sessionStartLabel }}
                            </span>
                        </p>

                        <p v-if="visit.reason" class="visit-row__reason">
                            {{ visit.reason }}
                        </p>
                    </div>

                    <div class="visit-row__actions">
                        <template v-if="visit.canCancel">
                            <Button
                                v-if="bookingEnabled"
                                label="Cancel & Rebook"
                                icon="pi pi-refresh"
                                severity="secondary"
                                outlined
                                size="small"
                                class="dash-btn"
                                @click="openCancelDialog(visit, true)"
                            />
                            <Button
                                label="Cancel"
                                icon="pi pi-trash"
                                severity="danger"
                                text
                                size="small"
                                class="dash-btn"
                                @click="openCancelDialog(visit, false)"
                            />
                        </template>
                        <span v-else class="visit-locked-note">
                            <i class="pi pi-lock"></i>
                            Session started
                        </span>
                    </div>
                </article>
            </div>

            <div v-else class="dash-empty">
                <i class="pi pi-calendar"></i>
                <strong>No upcoming appointments</strong>
                <p>Book a morning or evening token whenever you're ready to visit.</p>
                <Button
                    v-if="bookingEnabled"
                    label="Book Appointment"
                    icon="pi pi-calendar-plus"
                    size="small"
                    class="dash-btn mt-2"
                    @click="router.visit(bookAppointment().url)"
                />
            </div>
        </section>

        <!-- Bottom Grid: Recent Visits + Prescription / Billing -->
        <section class="dash-bottom-grid">
            <article class="page-card dash-section">
                <header class="dash-section__header">
                    <h3 class="panel-title">Recent Visits</h3>
                </header>

                <div v-if="pastAppointments.length > 0" class="past-list">
                    <div
                        v-for="(visit, idx) in pastAppointments"
                        :key="`${visit.date}-${idx}`"
                        class="past-row"
                    >
                        <div class="past-row__top">
                            <strong>{{ visit.date }}</strong>
                            <Tag :value="visit.type" severity="success" class="dash-tag" />
                        </div>
                        <p v-if="visit.diagnosis" class="past-row__detail">
                            <span>Diagnosis:</span> {{ visit.diagnosis }}
                        </p>
                        <p v-if="visit.treatment" class="past-row__detail">
                            <span>Treatment:</span> {{ visit.treatment }}
                        </p>
                        <p
                            v-if="!visit.diagnosis && !visit.treatment"
                            class="past-row__detail past-row__detail--muted"
                        >
                            Consultation completed.
                        </p>
                    </div>
                </div>

                <div v-else class="dash-empty dash-empty--compact">
                    <i class="pi pi-history"></i>
                    <p>No completed visits yet.</p>
                </div>
            </article>

            <div class="dash-side-stack">
                <article v-if="latestPrescription" class="page-card dash-section">
                    <header class="dash-section__header">
                        <h3 class="panel-title">Latest Treatment</h3>
                        <Tag
                            v-if="latestPrescription.days > 0"
                            :value="`${latestPrescription.days} days`"
                            severity="info"
                            class="dash-tag"
                        />
                    </header>

                    <p class="prescription-text">
                        {{ latestPrescription.treatment }}
                    </p>
                    <span class="prescription-date">
                        Prescribed on {{ latestPrescription.date }}
                    </span>
                </article>

                <article
                    class="page-card dash-billing"
                    :class="{ 'is-due': billingInfo.hasDue }"
                >
                    <span class="dash-eyebrow">Billing Status</span>
                    <h3 class="dash-billing__title">
                        {{
                            billingInfo.hasDue
                                ? `Pending: ₹${billingInfo.amount}`
                                : 'No Pending Balance'
                        }}
                    </h3>
                    <p class="dash-billing__note">
                        {{
                            billingInfo.hasDue
                                ? `${billingInfo.paymentType} · Visit on ${billingInfo.date}`
                                : 'All consultation & pharmacy bills are settled.'
                        }}
                    </p>
                </article>
            </div>
        </section>

        <!-- Cancel Confirmation Dialog -->
        <Dialog
            v-model:visible="cancelDialogVisible"
            modal
            :header="
                shouldRebookAfterCancel
                    ? 'Cancel & Book Another Appointment'
                    : 'Cancel Appointment'
            "
            :style="{ width: '430px', maxWidth: '95vw' }"
        >
            <p class="cancel-dialog-text">
                Are you sure you want to cancel your
                <strong>{{ cancellingVisit?.session }}</strong> appointment
                (<strong>Token #{{ formatToken(cancellingVisit?.number ?? null) }}</strong>)
                on <strong>{{ cancellingVisit?.date }}</strong>?
                <template v-if="shouldRebookAfterCancel">
                    You will be taken directly to the booking page to choose a new slot.
                </template>
            </p>

            <template #footer>
                <div class="cancel-dialog-actions">
                    <Button
                        type="button"
                        label="Keep Appointment"
                        severity="secondary"
                        outlined
                        size="small"
                        class="dash-btn"
                        :disabled="isCancelling"
                        @click="cancelDialogVisible = false"
                    />
                    <Button
                        type="button"
                        :label="
                            shouldRebookAfterCancel
                                ? 'Cancel & Rebook'
                                : 'Yes, Cancel'
                        "
                        icon="pi pi-trash"
                        severity="danger"
                        size="small"
                        class="dash-btn"
                        :loading="isCancelling"
                        @click="confirmCancel"
                    />
                </div>
            </template>
        </Dialog>
    </div>
</template>

<style scoped>
.patient-dash {
    gap: 1rem;
}

.dash-link-reset {
    text-decoration: none;
}

.dash-btn {
    width: auto !important;
    white-space: nowrap;
}

.dash-eyebrow {
    font-size: 0.72rem;
    font-weight: 800;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--p-primary-600);
}

/* Hero Bar */
.dash-hero {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1.25rem;
    flex-wrap: wrap;
    border-radius: 20px !important;
    border: 1px solid #dcebe3 !important;
    background: linear-gradient(135deg, #ffffff 0%, #f1f8f4 100%) !important;
}

.dash-hero__copy {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    min-width: 0;
    flex: 1;
}

.dash-hero__title {
    font-size: 1.45rem;
    letter-spacing: -0.02em;
}

.dash-hero__subtitle {
    margin: 0;
    font-size: 0.9rem;
    line-height: 1.5;
    color: var(--text-color-secondary);
}

.dash-hero__actions {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    flex-wrap: wrap;
    margin-top: 0.65rem;
}

.hero-ticket {
    min-width: 13.5rem;
    padding: 1rem 1.2rem;
    border-radius: 16px;
    background: linear-gradient(135deg, #0f766e 0%, #0d9488 55%, #14b8a6 100%);
    color: #ffffff;
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    box-shadow: 0 10px 24px -10px rgba(15, 118, 110, 0.45);
    cursor: pointer;
    transition: transform 0.15s ease, box-shadow 0.15s ease;
}

.hero-ticket:hover {
    transform: translateY(-2px);
}

.hero-ticket__cta {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    margin-top: 0.55rem;
    font-size: 0.76rem;
    font-weight: 700;
    opacity: 0.92;
}

.dash-stat--interactive {
    cursor: pointer;
    text-align: left;
    font-family: inherit;
    border-radius: 16px !important;
    transition: transform 0.15s ease, border-color 0.15s ease;
}

.dash-stat--interactive:hover {
    transform: translateY(-2px);
    border-color: #99f6e4 !important;
}

.hero-ticket__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    font-size: 0.68rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    opacity: 0.88;
}

.hero-ticket__session {
    padding: 0.12rem 0.45rem;
    border-radius: 9999px;
    background: rgba(255, 255, 255, 0.2);
}

.hero-ticket__token {
    font-size: 1.4rem;
    font-weight: 800;
    line-height: 1.15;
    font-variant-numeric: tabular-nums;
}

.hero-ticket__date {
    font-size: 0.8rem;
    opacity: 0.92;
}

/* Compact Stats */
.dash-stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.85rem;
}

.dash-stat {
    display: flex;
    align-items: center;
    gap: 0.85rem;
    padding: 0.95rem 1.1rem;
}

.dash-stat__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.5rem;
    height: 2.5rem;
    border-radius: 10px;
    font-size: 1.05rem;
    flex-shrink: 0;
}

.dash-stat__icon--teal {
    background: color-mix(in srgb, var(--p-primary-500) 14%, transparent);
    color: var(--p-primary-600);
}

.dash-stat__icon--green {
    background: rgba(34, 197, 94, 0.14);
    color: #16a34a;
}

.dash-stat__icon--blue {
    background: rgba(59, 130, 246, 0.14);
    color: #2563eb;
}

.dash-stat__icon--red {
    background: rgba(239, 68, 68, 0.14);
    color: #dc2626;
}

.dash-stat__label {
    display: block;
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: var(--text-color-secondary);
}

.dash-stat__value {
    display: block;
    margin-top: 0.1rem;
    font-size: 1.3rem;
    font-weight: 800;
    color: var(--text-color);
    line-height: 1.2;
    font-variant-numeric: tabular-nums;
}

/* Sections */
.dash-section {
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
}

.dash-section__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding-bottom: 0.65rem;
    border-bottom: 1px solid var(--surface-border);
}

.dash-section__title-group {
    display: inline-flex;
    align-items: center;
    gap: 0.55rem;
}

/* Upcoming Visit Rows */
.upcoming-list {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
}

.visit-row {
    display: flex;
    align-items: center;
    gap: 0.9rem;
    padding: 0.85rem 1rem;
    border: 1px solid var(--surface-border);
    border-radius: 10px;
    background: var(--surface-card);
}

.visit-row__token {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    width: 3.35rem;
    height: 3.35rem;
    flex-shrink: 0;
    border-radius: 10px;
    background: color-mix(in srgb, var(--p-primary-500) 12%, transparent);
    color: var(--p-primary-700);
}

.visit-row__token.morning {
    background: rgba(245, 158, 11, 0.14);
    color: #b45309;
}

.visit-row__token.evening {
    background: rgba(59, 130, 246, 0.14);
    color: #1d4ed8;
}

.visit-row__token-label {
    font-size: 0.55rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    opacity: 0.8;
}

.visit-row__token strong {
    font-size: 1.15rem;
    font-weight: 800;
    line-height: 1.05;
    font-variant-numeric: tabular-nums;
}

.visit-row__body {
    min-width: 0;
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
}

.visit-row__title-line {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
}

.visit-row__title-line h4 {
    margin: 0;
    font-size: 0.98rem;
    font-weight: 700;
    color: var(--text-color);
}

.dash-tag {
    font-size: 0.7rem !important;
    padding: 0.15rem 0.45rem !important;
}

.visit-row__meta {
    margin: 0;
    font-size: 0.82rem;
    color: var(--text-color-secondary);
}

.visit-row__reason {
    margin: 0.1rem 0 0;
    font-size: 0.83rem;
    color: var(--text-color);
    opacity: 0.88;
}

.visit-row__actions {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    flex-shrink: 0;
}

.visit-locked-note {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.35rem 0.65rem;
    border-radius: 8px;
    background: var(--surface-100);
    color: var(--text-color-secondary);
    font-size: 0.76rem;
    font-weight: 600;
    white-space: nowrap;
}

/* Bottom Grid */
.dash-bottom-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.35fr) minmax(18rem, 0.85fr);
    gap: 1rem;
    align-items: start;
}

.dash-side-stack {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.past-list {
    display: flex;
    flex-direction: column;
    gap: 0.6rem;
}

.past-row {
    padding: 0.75rem 0.9rem;
    border: 1px solid var(--surface-border);
    border-radius: 8px;
    background: var(--surface-ground);
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}

.past-row__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.past-row__detail {
    margin: 0;
    font-size: 0.83rem;
    color: var(--text-color);
    line-height: 1.4;
}

.past-row__detail span {
    font-weight: 700;
    color: var(--text-color-secondary);
}

.past-row__detail--muted {
    color: var(--text-color-secondary);
}

.prescription-text {
    margin: 0;
    font-size: 0.9rem;
    line-height: 1.5;
    color: var(--text-color);
}

.prescription-date {
    font-size: 0.78rem;
    color: var(--text-color-secondary);
}

.dash-billing {
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
    border-left: 4px solid #22c55e;
}

.dash-billing.is-due {
    border-left-color: #ef4444;
    background: color-mix(in srgb, #ef4444 5%, var(--surface-card));
}

.dash-billing__title {
    margin: 0;
    font-size: 1.15rem;
    font-weight: 800;
    color: var(--text-color);
}

.dash-billing__note {
    margin: 0;
    font-size: 0.82rem;
    color: var(--text-color-secondary);
}

/* Empty State */
.dash-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    padding: 1.75rem 1rem;
    text-align: center;
    color: var(--text-color-secondary);
}

.dash-empty--compact {
    padding: 1.25rem 1rem;
}

.dash-empty i {
    font-size: 1.4rem;
    opacity: 0.6;
}

.dash-empty strong {
    color: var(--text-color);
    font-size: 0.95rem;
}

.dash-empty p {
    margin: 0;
    font-size: 0.84rem;
}

/* Cancel Dialog */
.cancel-dialog-text {
    margin: 0;
    font-size: 0.92rem;
    line-height: 1.55;
    color: var(--text-color);
}

.cancel-dialog-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.5rem;
    width: 100%;
}

@media (max-width: 960px) {
    .dash-stats,
    .dash-bottom-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 640px) {
    .dash-hero {
        flex-direction: column;
        align-items: stretch;
    }

    .dash-hero__actions {
        width: 100%;
    }

    .dash-hero__actions > *,
    .dash-hero__actions .dash-btn {
        flex: 1;
        justify-content: center;
    }

    .visit-row {
        flex-wrap: wrap;
        align-items: flex-start;
        padding: 0.8rem;
    }

    .visit-row__actions {
        width: 100%;
        padding-top: 0.55rem;
        border-top: 1px solid var(--surface-border);
    }

    .visit-row__actions .dash-btn {
        flex: 1;
        justify-content: center;
    }

    .cancel-dialog-actions {
        flex-direction: column-reverse;
        align-items: stretch;
    }

    .cancel-dialog-actions .dash-btn {
        width: 100% !important;
        justify-content: center;
    }
}
</style>
