<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import Message from 'primevue/message';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import Textarea from 'primevue/textarea';
import InputError from '@/components/InputError.vue';
import {
    create as bookAppointment,
    destroy as destroyAppointment,
    update as updateAppointment,
} from '@/actions/App/Http/Controllers/Patient/PatientAppointmentController';

type UpcomingAppointment = {
    id: number;
    date: string | null;
    dateValue: string | null;
    number: string | null;
    sequence: number;
    patientName: string;
    reason: string | null;
    session: string;
    sessionValue: string;
    sessionStartLabel: string | null;
    status: string;
    type: string;
    typeValue: string;
    canModify: boolean;
};

type PastAppointment = {
    id: number;
    date: string | null;
    session: string;
    patientName: string;
    type: string;
    diagnosis: string | null;
    treatment: string | null;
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

const props = defineProps<{
    upcomingAppointments: UpcomingAppointment[];
    pastAppointments: PastAppointment[];
    appointmentTypes: AppointmentTypeOption[];
    dateOptions: DateOption[];
    bookingEnabled: boolean;
}>();

defineOptions({
    layout: {
        title: 'My Appointments',
    },
});

const page = usePage();
const currentPatientName = computed(() => page.props.auth.patient?.name ?? '');
const pageError = computed(
    () => (page.props.errors as Record<string, string> | undefined)?.appointment ?? null,
);

const activeTab = ref<'upcoming' | 'past'>('upcoming');

// Edit / Reschedule Dialog State
const editDialogVisible = ref(false);
const editingVisit = ref<UpcomingAppointment | null>(null);

const editForm = useForm({
    appointment_date: '',
    appointment_session: '',
    appointment_number: null as number | null,
    reason_for_visit: '',
});

const selectedEditDate = computed<DateOption | null>(() => {
    return (
        props.dateOptions.find(
            (opt) => opt.value === editForm.appointment_date,
        ) ?? null
    );
});

const editSessionOptions = computed<SessionOption[]>(() => {
    const sessions = selectedEditDate.value?.sessions ?? [];

    return sessions.map((session) => {
        const isCurrentSlot =
            editingVisit.value !== null &&
            editForm.appointment_date === editingVisit.value.dateValue &&
            session.value === editingVisit.value.sessionValue;

        if (!isCurrentSlot || !editingVisit.value) {
            return session;
        }

        const tokens = session.availableTokens.includes(
            editingVisit.value.sequence,
        )
            ? session.availableTokens
            : [...session.availableTokens, editingVisit.value.sequence].sort(
                  (a, b) => a - b,
              );

        return {
            ...session,
            availableTokens: tokens,
            remaining: tokens.length,
            disabled: session.closed || tokens.length < 1,
        };
    });
});

const selectedEditSession = computed<SessionOption | null>(() => {
    return (
        editSessionOptions.value.find(
            (session) => session.value === editForm.appointment_session,
        ) ?? null
    );
});

const editAvailableTokens = computed<number[]>(() => {
    return selectedEditSession.value?.availableTokens ?? [];
});

watch(
    () => editForm.appointment_date,
    () => {
        if (!editDialogVisible.value) {
            return;
        }
        const currentSessionOpt = editSessionOptions.value.find(
            (s) => s.value === editForm.appointment_session && !s.disabled,
        );
        if (!currentSessionOpt) {
            const firstOpen = editSessionOptions.value.find((s) => !s.disabled);
            editForm.appointment_session = firstOpen?.value ?? '';
        }
    },
);

watch(editAvailableTokens, (tokens) => {
    if (!editDialogVisible.value) {
        return;
    }
    if (!tokens.includes(editForm.appointment_number ?? -1)) {
        editForm.appointment_number = tokens[0] ?? null;
    }
});

function openEditDialog(visit: UpcomingAppointment): void {
    editingVisit.value = visit;
    editForm.clearErrors();
    editForm.appointment_date =
        visit.dateValue ?? props.dateOptions[0]?.value ?? '';
    editForm.appointment_session = visit.sessionValue;
    editForm.appointment_number = visit.sequence;
    editForm.reason_for_visit = visit.reason ?? '';
    editDialogVisible.value = true;
}

function submitEdit(): void {
    if (!editingVisit.value) {
        return;
    }

    editForm.patch(updateAppointment(editingVisit.value.id).url, {
        preserveScroll: true,
        onSuccess: () => {
            editDialogVisible.value = false;
            editingVisit.value = null;
        },
    });
}

// Cancel Dialog State
const cancelDialogVisible = ref(false);
const cancellingVisit = ref<UpcomingAppointment | null>(null);
const isCancelling = ref(false);

function openCancelDialog(visit: UpcomingAppointment): void {
    cancellingVisit.value = visit;
    cancelDialogVisible.value = true;
}

function confirmCancel(): void {
    if (!cancellingVisit.value) {
        return;
    }

    isCancelling.value = true;

    router.delete(destroyAppointment(cancellingVisit.value.id).url, {
        preserveScroll: true,
        onFinish: () => {
            isCancelling.value = false;
            cancelDialogVisible.value = false;
            cancellingVisit.value = null;
        },
    });
}

function formatToken(token: string | number | null): string {
    if (token === null || token === undefined || token === '') {
        return '--';
    }

    return String(token).padStart(2, '0');
}
</script>

<template>
    <div class="page-grid my-appointments-page">
        <Head title="My Appointments" />

        <!-- Top Bar -->
        <section class="page-card appt-bar">
            <div class="appt-tabs" role="tablist" aria-label="Appointments">
                <button
                    type="button"
                    role="tab"
                    :aria-selected="activeTab === 'upcoming'"
                    class="appt-tab"
                    :class="{ 'is-active': activeTab === 'upcoming' }"
                    @click="activeTab = 'upcoming'"
                >
                    <i class="pi pi-calendar"></i>
                    <span>Upcoming</span>
                    <span class="appt-tab__count">
                        {{ upcomingAppointments.length }}
                    </span>
                </button>

                <button
                    type="button"
                    role="tab"
                    :aria-selected="activeTab === 'past'"
                    class="appt-tab"
                    :class="{ 'is-active': activeTab === 'past' }"
                    @click="activeTab = 'past'"
                >
                    <i class="pi pi-history"></i>
                    <span>Past</span>
                    <span class="appt-tab__count">
                        {{ pastAppointments.length }}
                    </span>
                </button>
            </div>

            <Button
                v-if="bookingEnabled"
                label="Book Appointment"
                icon="pi pi-calendar-plus"
                size="small"
                class="appt-btn"
                @click="router.visit(bookAppointment().url)"
            />
            <Button
                v-else
                label="Booking Closed"
                icon="pi pi-calendar-times"
                size="small"
                severity="secondary"
                disabled
                class="appt-btn"
            />
        </section>

        <Message v-if="pageError" severity="error" :closable="false">
            {{ pageError }}
        </Message>

        <!-- Upcoming Tab -->
        <section v-if="activeTab === 'upcoming'" class="page-card appt-panel">
            <div v-if="upcomingAppointments.length > 0" class="appt-list">
                <article
                    v-for="visit in upcomingAppointments"
                    :key="visit.id"
                    class="appt-card"
                >
                    <div
                        class="appt-card__token"
                        :class="visit.sessionValue"
                    >
                        <span class="appt-card__token-label">TOKEN</span>
                        <strong>{{ formatToken(visit.number) }}</strong>
                    </div>

                    <div class="appt-card__body">
                        <div class="appt-card__title-row">
                            <h4>{{ visit.date }}</h4>
                            <Tag
                                :value="visit.session"
                                :severity="
                                    visit.session === 'Morning' ? 'warn' : 'info'
                                "
                                class="appt-tag"
                            />
                            <Tag
                                :value="visit.type"
                                severity="secondary"
                                class="appt-tag"
                            />
                        </div>

                        <p class="appt-card__meta">
                            <span
                                v-if="
                                    visit.patientName &&
                                    visit.patientName !== currentPatientName
                                "
                            >
                                For <strong>{{ visit.patientName }}</strong> ·
                            </span>
                            Status:
                            <span class="capitalize">{{ visit.status }}</span>
                            <span v-if="visit.sessionStartLabel">
                                · Session starts {{ visit.sessionStartLabel }}
                            </span>
                        </p>

                        <p v-if="visit.reason" class="appt-card__reason">
                            {{ visit.reason }}
                        </p>
                    </div>

                    <div class="appt-card__actions">
                        <template v-if="visit.canModify">
                            <Button
                                label="Edit"
                                icon="pi pi-pencil"
                                severity="secondary"
                                outlined
                                size="small"
                                class="appt-btn"
                                @click="openEditDialog(visit)"
                            />
                            <Button
                                label="Cancel"
                                icon="pi pi-trash"
                                severity="danger"
                                text
                                size="small"
                                class="appt-btn"
                                @click="openCancelDialog(visit)"
                            />
                        </template>
                        <span v-else class="appt-locked">
                            <i class="pi pi-lock"></i>
                            Session started
                        </span>
                    </div>
                </article>
            </div>

            <div v-else class="appt-empty">
                <i class="pi pi-calendar"></i>
                <strong>No upcoming appointments</strong>
                <p>Book a morning or evening token when you need a visit.</p>
                <Button
                    v-if="bookingEnabled"
                    label="Book Appointment"
                    icon="pi pi-calendar-plus"
                    size="small"
                    class="appt-btn mt-2"
                    @click="router.visit(bookAppointment().url)"
                />
            </div>
        </section>

        <!-- Past Tab -->
        <section v-else class="page-card appt-panel">
            <div v-if="pastAppointments.length > 0" class="past-list">
                <article
                    v-for="visit in pastAppointments"
                    :key="visit.id"
                    class="past-card"
                >
                    <div class="past-card__header">
                        <div class="past-card__title-group">
                            <strong>{{ visit.date }}</strong>
                            <Tag
                                :value="visit.session"
                                :severity="
                                    visit.session === 'Morning' ? 'warn' : 'info'
                                "
                                class="appt-tag"
                            />
                            <Tag
                                :value="visit.type"
                                severity="success"
                                class="appt-tag"
                            />
                        </div>
                        <span
                            v-if="
                                visit.patientName &&
                                visit.patientName !== currentPatientName
                            "
                            class="past-card__patient"
                        >
                            For {{ visit.patientName }}
                        </span>
                    </div>

                    <div class="past-card__details">
                        <p v-if="visit.diagnosis" class="past-card__line">
                            <span>Diagnosis:</span> {{ visit.diagnosis }}
                        </p>
                        <p v-if="visit.treatment" class="past-card__line">
                            <span>Treatment:</span> {{ visit.treatment }}
                        </p>
                        <p
                            v-if="!visit.diagnosis && !visit.treatment"
                            class="past-card__line past-card__line--muted"
                        >
                            Consultation completed.
                        </p>
                    </div>
                </article>
            </div>

            <div v-else class="appt-empty">
                <i class="pi pi-history"></i>
                <strong>No past appointments</strong>
                <p>Your completed clinic visits will appear here.</p>
            </div>
        </section>

        <!-- Edit / Reschedule Appointment Dialog -->
        <Dialog
            v-model:visible="editDialogVisible"
            modal
            header="Edit Appointment"
            :style="{ width: '540px', maxWidth: '95vw' }"
        >
            <form
                id="edit-patient-appointment-form"
                class="edit-form"
                @submit.prevent="submitEdit"
            >
                <Message
                    v-if="editForm.errors.appointment"
                    severity="error"
                    :closable="false"
                >
                    {{ editForm.errors.appointment }}
                </Message>

                <div class="edit-row">
                    <div class="field">
                        <label for="edit_date" class="field-label">
                            Date <span class="required">*</span>
                        </label>
                        <Select
                            id="edit_date"
                            v-model="editForm.appointment_date"
                            :options="dateOptions"
                            option-label="label"
                            option-value="value"
                            option-disabled="disabled"
                            placeholder="Select date"
                            fluid
                            :invalid="!!editForm.errors.appointment_date"
                        />
                        <InputError :message="editForm.errors.appointment_date" />
                    </div>
                </div>

                <div class="field">
                    <label class="field-label">
                        Session <span class="required">*</span>
                    </label>
                    <div class="edit-session-grid">
                        <button
                            v-for="session in editSessionOptions"
                            :key="session.value"
                            type="button"
                            class="edit-session-btn"
                            :class="{
                                'is-active':
                                    editForm.appointment_session ===
                                    session.value,
                            }"
                            :disabled="session.disabled"
                            @click="editForm.appointment_session = session.value"
                        >
                            <span class="edit-session-btn__top">
                                <strong>{{ session.label }}</strong>
                                <Tag
                                    :value="
                                        session.disabled
                                            ? 'Closed'
                                            : `${session.remaining} left`
                                    "
                                    :severity="
                                        session.disabled ? 'danger' : 'success'
                                    "
                                    class="appt-tag"
                                />
                            </span>
                        </button>
                    </div>
                    <InputError :message="editForm.errors.appointment_session" />
                </div>

                <div class="field">
                    <label class="field-label">
                        Token Number <span class="required">*</span>
                    </label>
                    <div
                        v-if="editAvailableTokens.length > 0"
                        class="edit-token-grid"
                    >
                        <button
                            v-for="token in editAvailableTokens"
                            :key="token"
                            type="button"
                            class="edit-token-pill"
                            :class="{
                                'is-active':
                                    editForm.appointment_number === token,
                            }"
                            @click="editForm.appointment_number = token"
                        >
                            #{{ formatToken(token) }}
                        </button>
                    </div>
                    <p v-else class="edit-empty-note">
                        No tokens available for this session.
                    </p>
                    <InputError :message="editForm.errors.appointment_number" />
                </div>

                <div class="field">
                    <label for="edit_reason" class="field-label">
                        Reason for Visit
                    </label>
                    <Textarea
                        id="edit_reason"
                        v-model="editForm.reason_for_visit"
                        rows="2"
                        auto-resize
                        fluid
                        placeholder="Optional symptoms or reason for visit..."
                        :invalid="!!editForm.errors.reason_for_visit"
                    />
                    <InputError :message="editForm.errors.reason_for_visit" />
                </div>
            </form>

            <template #footer>
                <div class="dialog-actions">
                    <Button
                        type="button"
                        label="Cancel"
                        severity="secondary"
                        outlined
                        size="small"
                        class="appt-btn"
                        :disabled="editForm.processing"
                        @click="editDialogVisible = false"
                    />
                    <Button
                        type="submit"
                        form="edit-patient-appointment-form"
                        label="Save Changes"
                        icon="pi pi-check"
                        size="small"
                        class="appt-btn"
                        :loading="editForm.processing"
                        :disabled="!editForm.appointment_number"
                    />
                </div>
            </template>
        </Dialog>

        <!-- Cancel Confirmation Dialog -->
        <Dialog
            v-model:visible="cancelDialogVisible"
            modal
            header="Cancel Appointment"
            :style="{ width: '420px', maxWidth: '95vw' }"
        >
            <p class="cancel-text">
                Are you sure you want to cancel your
                <strong>{{ cancellingVisit?.session }}</strong> appointment
                (<strong>Token #{{ formatToken(cancellingVisit?.number ?? null) }}</strong>)
                on <strong>{{ cancellingVisit?.date }}</strong>?
            </p>

            <template #footer>
                <div class="dialog-actions">
                    <Button
                        type="button"
                        label="Keep Appointment"
                        severity="secondary"
                        outlined
                        size="small"
                        class="appt-btn"
                        :disabled="isCancelling"
                        @click="cancelDialogVisible = false"
                    />
                    <Button
                        type="button"
                        label="Yes, Cancel"
                        icon="pi pi-trash"
                        severity="danger"
                        size="small"
                        class="appt-btn"
                        :loading="isCancelling"
                        @click="confirmCancel"
                    />
                </div>
            </template>
        </Dialog>
    </div>
</template>

<style scoped>
.my-appointments-page {
    gap: 1rem;
}

.appt-btn {
    width: auto !important;
    white-space: nowrap;
}

.appt-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.85rem;
    flex-wrap: wrap;
    padding: 0.85rem 1.1rem;
}

.appt-tabs {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.22rem;
    border-radius: 10px;
    background: var(--surface-ground);
    border: 1px solid var(--surface-border);
}

.appt-tab {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    padding: 0.45rem 0.9rem;
    border: none;
    border-radius: 8px;
    background: transparent;
    color: var(--text-color-secondary);
    font-family: inherit;
    font-size: 0.86rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.15s ease;
}

.appt-tab.is-active {
    background: var(--surface-card);
    color: var(--p-primary-700);
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.08);
}

.appt-tab__count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.35rem;
    height: 1.35rem;
    padding: 0 0.35rem;
    border-radius: 9999px;
    background: var(--surface-100);
    font-size: 0.72rem;
    font-variant-numeric: tabular-nums;
}

.appt-tab.is-active .appt-tab__count {
    background: color-mix(in srgb, var(--p-primary-500) 14%, transparent);
    color: var(--p-primary-700);
}

.appt-panel {
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
}

.appt-list,
.past-list {
    display: flex;
    flex-direction: column;
    gap: 0.7rem;
}

.appt-card {
    display: flex;
    align-items: center;
    gap: 0.9rem;
    padding: 0.9rem 1rem;
    border: 1px solid var(--surface-border);
    border-radius: 10px;
    background: var(--surface-card);
}

.appt-card__token {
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

.appt-card__token.morning {
    background: rgba(245, 158, 11, 0.14);
    color: #b45309;
}

.appt-card__token.evening {
    background: rgba(59, 130, 246, 0.14);
    color: #1d4ed8;
}

.appt-card__token-label {
    font-size: 0.55rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    opacity: 0.8;
}

.appt-card__token strong {
    font-size: 1.15rem;
    font-weight: 800;
    line-height: 1.05;
    font-variant-numeric: tabular-nums;
}

.appt-card__body {
    min-width: 0;
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
}

.appt-card__title-row {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
}

.appt-card__title-row h4 {
    margin: 0;
    font-size: 0.98rem;
    font-weight: 700;
    color: var(--text-color);
}

.appt-tag {
    font-size: 0.7rem !important;
    padding: 0.15rem 0.45rem !important;
}

.appt-card__meta {
    margin: 0;
    font-size: 0.82rem;
    color: var(--text-color-secondary);
}

.appt-card__reason {
    margin: 0.1rem 0 0;
    font-size: 0.83rem;
    color: var(--text-color);
    opacity: 0.88;
}

.appt-card__actions {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    flex-shrink: 0;
}

.appt-locked {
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

/* Past Cards */
.past-card {
    padding: 0.9rem 1rem;
    border: 1px solid var(--surface-border);
    border-radius: 10px;
    background: var(--surface-ground);
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

.past-card__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.past-card__title-group {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
}

.past-card__patient {
    font-size: 0.8rem;
    font-weight: 600;
    color: var(--text-color-secondary);
}

.past-card__details {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}

.past-card__line {
    margin: 0;
    font-size: 0.86rem;
    color: var(--text-color);
    line-height: 1.45;
}

.past-card__line span {
    font-weight: 700;
    color: var(--text-color-secondary);
}

.past-card__line--muted {
    color: var(--text-color-secondary);
}

/* Empty State */
.appt-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    padding: 2rem 1rem;
    text-align: center;
    color: var(--text-color-secondary);
}

.appt-empty i {
    font-size: 1.5rem;
    opacity: 0.6;
}

.appt-empty strong {
    font-size: 0.96rem;
    color: var(--text-color);
}

.appt-empty p {
    margin: 0;
    font-size: 0.84rem;
}

/* Edit Form */
.edit-form {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    padding-top: 0.25rem;
}

.edit-row {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.85rem;
}

.field {
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
}

.field-label {
    font-size: 0.84rem;
    font-weight: 700;
    color: var(--text-color);
}

.required {
    color: #ef4444;
}

.edit-session-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.6rem;
}

.edit-session-btn {
    padding: 0.7rem 0.85rem;
    border-radius: 8px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-color);
    cursor: pointer;
    text-align: left;
    font-family: inherit;
    transition: all 0.15s ease;
}

.edit-session-btn.is-active {
    border-color: var(--p-primary-500);
    background: color-mix(in srgb, var(--p-primary-500) 8%, var(--surface-card));
}

.edit-session-btn:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.edit-session-btn__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.edit-token-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(3.8rem, 1fr));
    gap: 0.45rem;
    max-height: 10rem;
    overflow-y: auto;
    padding: 0.15rem;
}

.edit-token-pill {
    padding: 0.45rem 0.35rem;
    border-radius: 8px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-color);
    font-family: inherit;
    font-size: 0.82rem;
    font-weight: 700;
    cursor: pointer;
    font-variant-numeric: tabular-nums;
}

.edit-token-pill.is-active {
    border-color: var(--p-primary-500);
    background: var(--p-primary-500);
    color: #ffffff;
}

.edit-empty-note {
    margin: 0;
    font-size: 0.84rem;
    color: var(--text-color-secondary);
}

.cancel-text {
    margin: 0;
    font-size: 0.92rem;
    line-height: 1.55;
    color: var(--text-color);
}

.dialog-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.5rem;
    width: 100%;
}

@media (max-width: 640px) {
    .appt-bar {
        flex-direction: column;
        align-items: stretch;
    }

    .appt-tabs {
        width: 100%;
    }

    .appt-tab {
        flex: 1;
    }

    .appt-bar .appt-btn {
        width: 100% !important;
        justify-content: center;
    }

    .appt-card {
        flex-wrap: wrap;
        align-items: flex-start;
        padding: 0.8rem;
    }

    .appt-card__actions {
        width: 100%;
        padding-top: 0.55rem;
        border-top: 1px solid var(--surface-border);
    }

    .appt-card__actions .appt-btn {
        flex: 1;
        justify-content: center;
    }

    .edit-row,
    .edit-session-grid {
        grid-template-columns: 1fr;
    }

    .dialog-actions {
        flex-direction: column-reverse;
        align-items: stretch;
    }

    .dialog-actions .appt-btn {
        width: 100% !important;
        justify-content: center;
    }
}
</style>
