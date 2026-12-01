<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { useEchoPublic } from '@laravel/echo-vue';
import Button from 'primevue/button';
import Message from 'primevue/message';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import Textarea from 'primevue/textarea';
import { useToast } from 'primevue/usetoast';
import { computed, reactive, watch } from 'vue';
import {
    index as myAppointments,
    store,
} from '@/actions/App/Http/Controllers/Patient/PatientAppointmentController';
import InputError from '@/components/InputError.vue';
import http, { extractErrors, pushToast } from '@/lib/http';
import { dashboard } from '@/routes/patient';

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

type ActiveAppointmentNotice = {
    id: number;
    date: string | null;
    session: string;
    token: string | null;
};

const props = defineProps<{
    appointmentTypes: AppointmentTypeOption[];
    bookablePatients: Array<{
        id: number;
        name: string;
        has_prior_appointments?: boolean;
        active_appointment?: ActiveAppointmentNotice | null;
    }>;
    defaultPatientId: number;
    dateOptions: DateOption[];
    bookingEnabled: boolean;
    noticeEnabled: boolean;
    noticeText: string | null;
}>();

defineOptions({
    layout: {
        title: 'Book Visit',
    },
});

const toast = useToast();

useEchoPublic('live-queue', 'QueueUpdated', () => {
    router.reload({
        only: ['dateOptions', 'bookingEnabled', 'noticeEnabled', 'noticeText'],
    });
});

const form = reactive({
    patient_id: props.defaultPatientId,
    appointment_date:
        props.dateOptions.find((option) => !option.disabled)?.value ??
        props.dateOptions[0]?.value ??
        '',
    appointment_session: '',
    appointment_number: null as number | null,
    reason_for_visit: '',
    errors: {} as Record<string, string>,
    processing: false,
});

const selectedPatientName = computed(() => {
    const found = props.bookablePatients.find((p) => p.id === form.patient_id);
    return found ? found.name : 'Selected Patient';
});

const selectedDate = computed(() => {
    return (
        props.dateOptions.find(
            (option) => option.value === form.appointment_date,
        ) ?? null
    );
});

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

const tokenGroupOptions = computed<TokenGroupOption[]>(() => {
    const groups = new Map<number, number[]>();

    for (const token of selectedSession.value?.availableTokens ?? []) {
        const groupStart = Math.floor((token - 1) / 5) * 5 + 1;
        const availableTokens = groups.get(groupStart) ?? [];

        availableTokens.push(token);
        groups.set(groupStart, availableTokens);
    }

    return [...groups.entries()].map(([, availableTokens]) => {
        const minToken = Math.min(...availableTokens);
        const maxToken = Math.max(...availableTokens);
        const label =
            minToken === maxToken ? `${minToken}` : `${minToken}-${maxToken}`;
        return {
            label,
            token: minToken,
        };
    });
});

const selectedTokenLabel = computed(() => {
    if (!form.appointment_number) {
        return 'Not selected';
    }

    return `Token #${String(form.appointment_number).padStart(2, '0')}`;
});

const selectedTokenGroupLabel = computed(() => {
    if (!form.appointment_number) {
        return 'None';
    }

    const start = Math.floor((form.appointment_number - 1) / 5) * 5 + 1;

    return `${start}–${start + 4}`;
});

watch(
    [tokenGroupOptions, () => form.appointment_number],
    ([options]) => {
        const available = selectedSession.value?.availableTokens ?? [];
        if (!available.includes(form.appointment_number ?? -1)) {
            form.appointment_number = options[0]?.token ?? null;
        }
    },
    { immediate: true },
);

const chooseDate = (dateOption: DateOption): void => {
    if (!props.bookingEnabled || dateOption.disabled) {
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

const chooseTokenGroup = (tokenGroup: TokenGroupOption): void => {
    form.appointment_number = tokenGroup.token;
};

const selectedPatientActiveAppointment = computed<ActiveAppointmentNotice | null>(() => {
    const found = props.bookablePatients.find((p) => p.id === form.patient_id);
    return found?.active_appointment ?? null;
});

const canSubmit = computed(
    () =>
        props.bookingEnabled &&
        !selectedPatientActiveAppointment.value &&
        Boolean(form.appointment_date) &&
        Boolean(form.appointment_session) &&
        Boolean(form.appointment_number),
);

const submit = async (): Promise<void> => {
    if (!canSubmit.value || form.processing) {
        return;
    }

    form.processing = true;
    form.errors = {};

    try {
        const { data } = await http.post(store().url, {
            patient_id: form.patient_id,
            appointment_date: form.appointment_date,
            appointment_session: form.appointment_session,
            appointment_number: form.appointment_number,
            reason_for_visit: form.reason_for_visit,
        });

        pushToast(toast, data.toast);
        router.visit(data.redirect ?? dashboard().url);
    } catch (error) {
        form.errors = extractErrors(error);
    } finally {
        form.processing = false;
    }
};
</script>

<template>
    <div class="booking-page">
        <Head title="Book Visit" />

        <header class="care-page-header">
            <span class="care-page-header__eyebrow">Schedule a Visit</span>
            <h1 class="care-page-header__title">Book Your Visit</h1>
            <p class="care-page-header__sub">
                Pick a convenient day, session, and queue slot in just a few taps.
            </p>
        </header>

        <Message
            v-if="noticeEnabled && noticeText"
            severity="info"
            class="w-full"
            :closable="false"
        >
            {{ noticeText }}
        </Message>

        <Message
            v-if="!bookingEnabled"
            severity="warn"
            class="w-full"
            :closable="false"
        >
            Online appointment booking is currently closed. Please contact the
            clinic directly to schedule an appointment.
        </Message>

        <Message
            v-if="selectedPatientActiveAppointment"
            severity="warn"
            class="w-full"
            :closable="false"
        >
            <div class="active-booking-warning">
                <span>
                    <strong>{{ selectedPatientName }}</strong> already has an active appointment on
                    <strong>{{ selectedPatientActiveAppointment.date }}</strong>
                    ({{ selectedPatientActiveAppointment.session }}, Token #{{ selectedPatientActiveAppointment.token }}).
                    Please edit or cancel it before booking a new one.
                </span>
                <Button
                    type="button"
                    label="My Appointments"
                    icon="pi pi-calendar"
                    size="small"
                    severity="secondary"
                    outlined
                    class="active-booking-warning__btn"
                    @click="router.visit(myAppointments().url)"
                />
            </div>
        </Message>

        <form @submit.prevent="submit" class="booking-split-layout">
            <!-- Left Column: Guided Booking Steps -->
            <section class="page-card booking-form-card">
                <!-- Step 1: Consultation Details -->
                <div v-if="bookablePatients.length > 1" class="booking-step">
                    <div class="step-heading">
                        <span class="step-badge">1</span>
                        <div>
                            <h3 class="step-title">Select Patient</h3>
                            <p class="step-sub">
                                Choose which family member this appointment is for
                            </p>
                        </div>
                    </div>

                    <div class="form-two-col form-two-col--single">
                        <div class="field-group">
                            <label for="patient_id" class="field-title">
                                Book For
                            </label>
                            <Select
                                id="patient_id"
                                v-model="form.patient_id"
                                :options="bookablePatients"
                                option-label="name"
                                option-value="id"
                                :disabled="!bookingEnabled"
                                placeholder="Select patient"
                                fluid
                            />
                            <InputError :message="form.errors.patient_id" />
                        </div>
                    </div>
                </div>

                <!-- Step 2: Date & Session -->
                <div class="booking-step">
                    <div class="step-heading">
                        <span class="step-badge">{{ bookablePatients.length > 1 ? 2 : 1 }}</span>
                        <div>
                            <h3 class="step-title">Date &amp; Session</h3>
                            <p class="step-sub">
                                Pick an open clinic day and morning or evening slot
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
                                'date-card-btn--active':
                                    option.value === form.appointment_date,
                                'date-card-btn--disabled': option.disabled,
                            }"
                            :disabled="!bookingEnabled || option.disabled"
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
                                {{ option.disabled ? 'Closed' : 'Available' }}
                            </span>
                        </button>
                    </div>
                    <InputError :message="form.errors.appointment_date" />

                    <div class="session-cards-grid">
                        <button
                            v-for="option in sessionOptions"
                            :key="option.value"
                            type="button"
                            class="session-card-btn"
                            :class="{
                                'session-card-btn--active':
                                    option.value === form.appointment_session,
                                'session-card-btn--disabled': option.disabled,
                            }"
                            :disabled="option.disabled"
                            @click="chooseSession(option)"
                        >
                            <div class="session-card-btn__header">
                                <div class="session-card-btn__title">
                                    <span
                                        class="session-icon-box"
                                        :class="option.value"
                                    >
                                        <i
                                            :class="
                                                option.value === 'morning'
                                                    ? 'pi pi-sun'
                                                    : 'pi pi-moon'
                                            "
                                        />
                                    </span>
                                    <div>
                                        <strong>{{ option.label }}</strong>
                                        <p class="session-card-btn__sub">
                                            {{
                                                option.disabled
                                                    ? 'Unavailable'
                                                    : `Next open: #${option.availableTokens[0] ?? '-'}`
                                            }}
                                        </p>
                                    </div>
                                </div>

                                <Tag
                                    :severity="
                                        option.disabled ? 'danger' : 'success'
                                    "
                                    :value="
                                        option.disabled
                                            ? 'Closed'
                                            : `${option.remaining} left`
                                    "
                                    rounded
                                />
                            </div>
                        </button>
                    </div>
                    <InputError :message="form.errors.appointment_session" />
                </div>

                <!-- Step 3: Token Group -->
                <div class="booking-step">
                    <div class="step-heading">
                        <span class="step-badge">{{ bookablePatients.length > 1 ? 3 : 2 }}</span>
                        <div>
                            <h3 class="step-title">Select Token Group</h3>
                            <p class="step-sub">
                                First available token in your chosen group of 5 will be reserved
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="tokenGroupOptions.length > 0"
                        class="token-pills-grid"
                    >
                        <button
                            v-for="tokenGroup in tokenGroupOptions"
                            :key="tokenGroup.label"
                            type="button"
                            class="token-group-pill"
                            :class="{
                                'token-group-pill--active':
                                    tokenGroup.token ===
                                    form.appointment_number,
                            }"
                            @click="chooseTokenGroup(tokenGroup)"
                        >
                            <span class="token-group-pill__range">
                                {{ tokenGroup.label }}
                            </span>
                            <small class="token-group-pill__meta">
                                Token #{{ tokenGroup.token }}
                            </small>
                        </button>
                    </div>

                    <div v-else class="token-empty-notice">
                        <i class="pi pi-info-circle"></i>
                        <span>Select an available session above to see open token groups.</span>
                    </div>
                    <InputError :message="form.errors.appointment_number" />
                </div>

                <!-- Step 4: Optional Note -->
                <div class="booking-step booking-step--last">
                    <div class="step-heading">
                        <span class="step-badge">{{ bookablePatients.length > 1 ? 4 : 3 }}</span>
                        <div>
                            <h3 class="step-title">Reason for Visit</h3>
                            <p class="step-sub">Optional brief note for the doctor</p>
                        </div>
                    </div>

                    <Textarea
                        id="reason_for_visit"
                        v-model="form.reason_for_visit"
                        rows="2"
                        placeholder="Share symptoms or reason for your visit (optional)..."
                        :disabled="!bookingEnabled"
                        auto-resize
                        fluid
                    />
                    <InputError :message="form.errors.reason_for_visit" />
                </div>
            </section>

            <!-- Right Column: Boarding-Pass Ticket Summary -->
            <aside class="booking-summary-column">
                <section class="page-card summary-ticket-card">
                    <div class="ticket-hero">
                        <div class="ticket-hero__top">
                            <span class="ticket-hero__eyebrow">
                                Appointment Ticket
                            </span>
                            <span class="ticket-hero__group">
                                Group {{ selectedTokenGroupLabel }}
                            </span>
                        </div>
                        <div class="ticket-hero__token">
                            {{ selectedTokenLabel }}
                        </div>
                        <div class="ticket-hero__sub">
                            {{
                                selectedDate
                                    ? `${selectedDate.label} · ${selectedSession?.label ?? 'Select session'}`
                                    : 'Choose a date and session'
                            }}
                        </div>
                    </div>

                    <div class="ticket-perforation" aria-hidden="true"></div>

                    <div class="ticket-details-list">
                        <div class="ticket-detail-row">
                            <span class="ticket-detail-row__label">
                                <i class="pi pi-user" /> Patient
                            </span>
                            <strong class="ticket-detail-row__value">
                                {{ selectedPatientName }}
                            </strong>
                        </div>

                        <div class="ticket-detail-row">
                            <span class="ticket-detail-row__label">
                                <i class="pi pi-calendar" /> Visit Date
                            </span>
                            <strong class="ticket-detail-row__value">
                                {{ selectedDate?.label ?? 'Not selected' }}
                            </strong>
                        </div>

                        <div class="ticket-detail-row">
                            <span class="ticket-detail-row__label">
                                <i class="pi pi-clock" /> Session
                            </span>
                            <strong class="ticket-detail-row__value">
                                {{
                                    selectedSession
                                        ? `${selectedSession.label} (${selectedSession.remaining} open)`
                                        : 'Not selected'
                                }}
                            </strong>
                        </div>
                    </div>

                    <div class="ticket-actions">
                        <Button
                            type="submit"
                            label="Confirm Visit"
                            icon="pi pi-check-circle"
                            class="w-full"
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
                    </div>
                </section>
            </aside>
        </form>

        <!-- Mobile Sticky Bottom Confirm Bar -->
        <div class="mobile-confirm-bar" aria-label="Booking summary">
            <div class="mobile-confirm-bar__info">
                <span class="mobile-confirm-bar__token">
                    {{
                        form.appointment_number
                            ? `#${String(form.appointment_number).padStart(2, '0')}`
                            : '--'
                    }}
                </span>
                <div class="mobile-confirm-bar__copy">
                    <strong>
                        {{ selectedSession?.label ?? 'Pick session' }}
                        <template v-if="selectedDate">
                            · {{ selectedDate.label.replace(/\s+\d{4}$/, '') }}
                        </template>
                    </strong>
                    <small>{{ selectedPatientName }}</small>
                </div>
            </div>
            <Button
                type="button"
                label="Confirm Visit"
                icon="pi pi-check"
                class="mobile-confirm-bar__btn"
                :loading="form.processing"
                :disabled="!canSubmit"
                @click="submit"
            />
        </div>
    </div>
</template>

<style scoped>
.booking-page {
    display: flex;
    flex-direction: column;
    gap: 1.15rem;
}

.care-page-header {
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
    padding: 0.15rem 0.1rem 0;
}

.care-page-header__eyebrow {
    font-size: 0.74rem;
    font-weight: 800;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #0f766e;
}

.care-page-header__title {
    margin: 0;
    font-size: 1.55rem;
    font-weight: 800;
    color: #172521;
    letter-spacing: -0.025em;
    line-height: 1.2;
}

.care-page-header__sub {
    margin: 0.1rem 0 0;
    font-size: 0.9rem;
    color: #5c706a;
}

.booking-page :deep(.page-card) {
    border-radius: 20px !important;
    border: 1px solid #e2ece7 !important;
    box-shadow: 0 4px 18px rgba(15, 45, 38, 0.04) !important;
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
    gap: 0;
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
}

.step-sub {
    margin: 0.15rem 0 0;
    font-size: 0.8rem;
    color: var(--text-color-secondary);
}

.form-two-col {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 1rem;
}

.form-two-col--single {
    grid-template-columns: 1fr;
}

.field-group {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
}

.field-title {
    font-size: 0.82rem;
    font-weight: 700;
    color: var(--text-color);
}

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

.type-option-btn:hover:not(:disabled) {
    border-color: var(--p-primary-400);
}

.type-option-btn--active {
    border-color: var(--p-primary-500);
    background: color-mix(in srgb, var(--p-primary-500) 10%, var(--surface-card));
    color: var(--p-primary-700);
}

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

.session-cards-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.7rem;
}

.session-card-btn {
    padding: 0.85rem 0.95rem;
    border-radius: 10px;
    border: 1.5px solid var(--surface-border);
    background: var(--surface-card);
    text-align: left;
    font-family: inherit;
    cursor: pointer;
    transition: all 0.16s ease;
}

.session-card-btn:hover:not(:disabled) {
    border-color: var(--p-primary-400);
    transform: translateY(-1px);
}

.session-card-btn--active {
    border-color: var(--p-primary-500);
    background: color-mix(in srgb, var(--p-primary-500) 8%, var(--surface-card));
}

.session-card-btn--disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.session-card-btn__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.6rem;
}

.session-card-btn__title {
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

.session-card-btn__title strong {
    display: block;
    font-size: 0.94rem;
    color: var(--text-color);
}

.session-card-btn__sub {
    margin: 0.15rem 0 0;
    font-size: 0.78rem;
    color: var(--text-color-secondary);
}

.token-pills-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(6.2rem, 1fr));
    gap: 0.55rem;
}

.token-group-pill {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.15rem;
    padding: 0.65rem 0.5rem;
    border-radius: 10px;
    border: 1.5px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-color);
    font-family: inherit;
    cursor: pointer;
    transition: all 0.15s ease;
}

.token-group-pill:hover {
    border-color: var(--p-primary-400);
}

.token-group-pill--active {
    border-color: var(--p-primary-500);
    background: var(--p-primary-500);
    color: #ffffff;
    box-shadow: 0 4px 12px -6px color-mix(in srgb, var(--p-primary-500) 65%, transparent);
}

.token-group-pill__range {
    font-size: 0.92rem;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
}

.token-group-pill__meta {
    font-size: 0.72rem;
    font-weight: 600;
    opacity: 0.8;
}

.token-empty-notice {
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

/* Ticket Summary Column */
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

.ticket-hero__group {
    font-size: 0.72rem;
    font-weight: 700;
    padding: 0.18rem 0.55rem;
    border-radius: 9999px;
    background: rgba(255, 255, 255, 0.18);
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

    .form-two-col,
    .session-cards-grid {
        grid-template-columns: 1fr;
    }

    .date-cards-grid {
        grid-template-columns: repeat(auto-fill, minmax(5.8rem, 1fr));
    }

    .token-pills-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

.active-booking-warning {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
    width: 100%;
}

.active-booking-warning__btn {
    width: auto !important;
    white-space: nowrap;
}

.mobile-confirm-bar {
    display: none;
}

@media (max-width: 991px) {
    .booking-page {
        padding-bottom: 5.5rem;
    }

    .booking-summary-column {
        display: none;
    }

    .mobile-confirm-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        position: fixed;
        left: 0.75rem;
        right: 0.75rem;
        bottom: calc(4.55rem + env(safe-area-inset-bottom, 0px));
        z-index: 990;
        padding: 0.65rem 0.75rem;
        border-radius: 18px;
        background: rgba(255, 255, 255, 0.96);
        backdrop-filter: blur(14px);
        -webkit-backdrop-filter: blur(14px);
        border: 1px solid #cce3d8;
        box-shadow: 0 10px 30px rgba(15, 76, 68, 0.16);
    }

    .mobile-confirm-bar__info {
        display: flex;
        align-items: center;
        gap: 0.65rem;
        min-width: 0;
        flex: 1;
    }

    .mobile-confirm-bar__token {
        width: 2.55rem;
        height: 2.55rem;
        border-radius: 12px;
        background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%);
        color: #ffffff;
        font-size: 0.92rem;
        font-weight: 800;
        display: grid;
        place-items: center;
        flex-shrink: 0;
        font-variant-numeric: tabular-nums;
    }

    .mobile-confirm-bar__copy {
        display: flex;
        flex-direction: column;
        min-width: 0;
    }

    .mobile-confirm-bar__copy strong {
        font-size: 0.85rem;
        font-weight: 700;
        color: #172521;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .mobile-confirm-bar__copy small {
        font-size: 0.74rem;
        color: #5c706a;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .mobile-confirm-bar__btn {
        width: auto !important;
        white-space: nowrap;
        border-radius: 12px !important;
        padding: 0.65rem 1rem !important;
    }
}
</style>
