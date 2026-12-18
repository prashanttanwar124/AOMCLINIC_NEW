<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { useEchoPublic } from '@laravel/echo-vue';
import Button from 'primevue/button';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import { useToast } from 'primevue/usetoast';
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import {
    index as myAppointments,
    store,
} from '@/actions/App/Http/Controllers/Patient/PatientAppointmentController';
import InputError from '@/components/InputError.vue';
import QuickVisitReasons from '@/components/QuickVisitReasons.vue';
import http, { extractErrors, pushToast } from '@/lib/http';
import { isIstSessionCutoffPassed } from '@/lib/ist';
import { dashboard } from '@/routes/patient';

type SessionOption = {
    availableTokens: number[];
    closed: boolean;
    closingTime?: string | null;
    cutoffAt?: string | null;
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
    groupStart: number;
    label: string;
    token: number;
    count: number;
    slots: boolean[];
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
        booking_blocked?: boolean;
        booking_blocked_reason?: string | null;
    }>;
    defaultPatientId: number;
    dateOptions: DateOption[];
    bookingEnabled: boolean;
    accountBookingBlocked?: boolean;
    accountBookingBlockedReason?: string | null;
    noticeEnabled: boolean;
    noticeText: string | null;
}>();

defineOptions({
    layout: {
        title: 'Book Appointment',
    },
});

const toast = useToast();
const nowMs = ref(Date.now());
let istTimer: ReturnType<typeof setInterval> | null = null;
let availabilityPollTimer: ReturnType<typeof setInterval> | null = null;
let echoReloadTimer: ReturnType<typeof setTimeout> | null = null;
let isPageActive = true;
let lastAvailabilityReloadAt = 0;

const refreshIstClock = (): void => {
    nowMs.value = Date.now();
};

const reloadAvailability = (force = false): void => {
    if (!isPageActive || form.processing) {
        return;
    }

    const now = Date.now();

    if (!force && now - lastAvailabilityReloadAt < 3000) {
        return;
    }

    lastAvailabilityReloadAt = now;

    router.reload({
        only: [
            'bookablePatients',
            'dateOptions',
            'bookingEnabled',
            'noticeEnabled',
            'noticeText',
        ],
    });
};

const handleWindowFocus = (): void => {
    refreshIstClock();
    reloadAvailability();
};

const handleVisibilityChange = (): void => {
    if (document.visibilityState === 'visible') {
        refreshIstClock();
        reloadAvailability();
    }
};

onMounted(() => {
    istTimer = setInterval(refreshIstClock, 15000);
    availabilityPollTimer = setInterval(() => {
        if (document.visibilityState === 'visible') {
            reloadAvailability();
        }
    }, 20000);
    window.addEventListener('focus', handleWindowFocus);
    document.addEventListener('visibilitychange', handleVisibilityChange);
});

onUnmounted(() => {
    isPageActive = false;

    if (echoReloadTimer) {
        clearTimeout(echoReloadTimer);
        echoReloadTimer = null;
    }

    if (istTimer) {
        clearInterval(istTimer);
    }

    if (availabilityPollTimer) {
        clearInterval(availabilityPollTimer);
    }

    window.removeEventListener('focus', handleWindowFocus);
    document.removeEventListener('visibilitychange', handleVisibilityChange);
});

const effectiveDateOptions = computed<DateOption[]>(() => {
    return props.dateOptions.map((dateOption) => {
        const sessions = dateOption.sessions.map((session) => {
            const cutoffPassed = isIstSessionCutoffPassed(
                dateOption.value,
                session.closingTime,
                session.cutoffAt,
                nowMs.value,
            );

            if (!cutoffPassed) {
                return session;
            }

            return {
                ...session,
                availableTokens: [],
                closed: true,
                disabled: true,
                remaining: 0,
            };
        });

        const disabled =
            dateOption.disabled ||
            sessions.every((session) => session.disabled);

        return {
            ...dateOption,
            sessions,
            disabled,
        };
    });
});

useEchoPublic<{ affectsBooking?: boolean; affectsPublicQueue?: boolean }>(
    'live-queue',
    'QueueUpdated',
    (event) => {
        if (!isPageActive || document.visibilityState !== 'visible') {
            return;
        }

        if (
            event &&
            event.affectsBooking === false &&
            event.affectsPublicQueue === false
        ) {
            return;
        }

        if (echoReloadTimer) {
            return;
        }

        const jitterMs = 300 + Math.floor(Math.random() * 900);
        echoReloadTimer = setTimeout(() => {
            echoReloadTimer = null;

            if (isPageActive && document.visibilityState === 'visible') {
                reloadAvailability(true);
            }
        }, jitterMs);
    },
);

const form = reactive({
    patient_id: props.defaultPatientId,
    appointment_date:
        effectiveDateOptions.value.find((option) => !option.disabled)?.value ??
        effectiveDateOptions.value[0]?.value ??
        '',
    appointment_session: '',
    appointment_number: null as number | null,
    reason_for_visit: '',
    errors: {} as Record<string, string>,
    processing: false,
});

let lastReloadedRolloverDate = '';

watch(
    effectiveDateOptions,
    (options) => {
        const activeDate = options.find(
            (option) =>
                option.value === form.appointment_date && !option.disabled,
        );

        if (activeDate) {
            return;
        }

        const nextOpenDate = options.find((option) => !option.disabled);

        if (nextOpenDate) {
            form.appointment_date = nextOpenDate.value;
            form.appointment_session =
                nextOpenDate.sessions.find((session) => !session.disabled)
                    ?.value ?? '';

            return;
        }

        const firstDateValue = options[0]?.value ?? '';

        if (
            props.bookingEnabled &&
            options.length === 1 &&
            firstDateValue !== '' &&
            lastReloadedRolloverDate !== firstDateValue &&
            isPageActive
        ) {
            lastReloadedRolloverDate = firstDateValue;
            router.reload({ only: ['dateOptions'] });
        }
    },
    { immediate: true },
);

const hasMultiplePatients = computed(() => props.bookablePatients.length > 1);

const selectedPatient = computed(
    () => props.bookablePatients.find((p) => p.id === form.patient_id) ?? null,
);

const selectedPatientName = computed(
    () => selectedPatient.value?.name ?? 'Selected Member',
);

const selectedDate = computed(() => {
    return (
        effectiveDateOptions.value.find(
            (option) => option.value === form.appointment_date,
        ) ?? null
    );
});

const selectedDateShort = computed(() => {
    if (!selectedDate.value) {
        return '';
    }

    return selectedDate.value.label
        .replace(/^[^,]+,\s*/, '')
        .replace(/\s+\d{4}$/, '');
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

    return [...groups.entries()].map(([groupStart, availableTokens]) => {
        const minToken = Math.min(...availableTokens);
        const groupEnd = groupStart + 4;
        const availableSet = new Set(availableTokens);
        const slots = Array.from({ length: 5 }, (_, idx) =>
            availableSet.has(groupStart + idx),
        );

        return {
            groupStart,
            label: `${groupStart}–${groupEnd}`,
            token: minToken,
            count: availableTokens.length,
            slots,
        };
    });
});

const selectedTokenLabel = computed(() => {
    if (!form.appointment_number) {
        return 'Not selected';
    }

    return `Token #${String(form.appointment_number).padStart(2, '0')}`;
});

const selectedTokenShort = computed(() => {
    if (!form.appointment_number) {
        return '--';
    }

    return `#${String(form.appointment_number).padStart(2, '0')}`;
});

const selectedTokenGroupLabel = computed(() => {
    if (!form.appointment_number) {
        return 'None';
    }

    const start = Math.floor((form.appointment_number - 1) / 5) * 5 + 1;

    return `${start}–${start + 4}`;
});

watch([() => form.appointment_date, () => form.appointment_session], () => {
    form.appointment_number = tokenGroupOptions.value[0]?.token ?? null;
});

watch(
    tokenGroupOptions,
    (options) => {
        const currentToken = form.appointment_number;
        const validGroupTokens = options.map((option) => option.token);

        if (currentToken !== null && validGroupTokens.includes(currentToken)) {
            return;
        }

        if (currentToken !== null) {
            const currentGroupStart = Math.floor((currentToken - 1) / 5) * 5 + 1;
            const sameGroup = options.find(
                (option) => option.groupStart === currentGroupStart,
            );

            if (sameGroup) {
                form.appointment_number = sameGroup.token;

                return;
            }
        }

        form.appointment_number = options[0]?.token ?? null;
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

function getInitials(name: string): string {
    return (
        name
            .split(' ')
            .filter(Boolean)
            .slice(0, 2)
            .map((part) => part.charAt(0).toUpperCase())
            .join('') || 'PT'
    );
}

function getSessionAvailabilityTone(
    session: SessionOption,
): 'closed' | 'low' | 'open' {
    if (session.disabled) {
        return 'closed';
    }

    if (session.remaining <= 5) {
        return 'low';
    }

    return 'open';
}

const selectedPatientActiveAppointment =
    computed<ActiveAppointmentNotice | null>(() => {
        const found = props.bookablePatients.find(
            (p) => p.id === form.patient_id,
        );

        return found?.active_appointment ?? null;
    });

const selectedPatientBookingBlocked = computed<boolean>(() =>
    Boolean(
        props.accountBookingBlocked || selectedPatient.value?.booking_blocked,
    ),
);

const selectedPatientBlockedReason = computed<string>(
    () =>
        selectedPatient.value?.booking_blocked_reason?.trim() ||
        props.accountBookingBlockedReason?.trim() ||
        'Online appointment and medicine booking is currently restricted for your family account. Please contact the clinic reception for assistance.',
);

const canSubmit = computed(
    () =>
        props.bookingEnabled &&
        !selectedPatientBookingBlocked.value &&
        !selectedPatientActiveAppointment.value &&
        Boolean(selectedDate.value && !selectedDate.value.disabled) &&
        Boolean(selectedSession.value && !selectedSession.value.disabled) &&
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
        const firstError = Object.values(form.errors)[0];

        if (firstError) {
            pushToast(toast, {
                type: 'warning',
                message: firstError,
            });
        }

        form.processing = false;
        reloadAvailability(true);

        return;
    } finally {
        form.processing = false;
    }
};
</script>

<template>
    <div class="booking-page">
        <Head title="Book Appointment" />

        <!-- Page Header -->
        <header class="care-page-header">
            <div class="care-page-header__row">
                <h1 class="care-page-header__title">Book Appointment</h1>
                <span
                    class="mobile-status-pill"
                    :class="{ 'is-ready': canSubmit }"
                >
                    <i
                        class="pi"
                        :class="canSubmit ? 'pi-ticket' : 'pi-clock'"
                    ></i>
                    <template v-if="canSubmit">
                        {{ selectedTokenShort }} ·
                        {{ selectedSession?.label }}
                    </template>
                    <template v-else>Select slot</template>
                </span>
            </div>
        </header>

        <section
            v-if="selectedPatientBookingBlocked"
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
                        {{ selectedPatientBlockedReason }}
                    </p>
                </div>
            </div>
        </section>

        <!-- Polished Care Space Top Alerts -->
        <section
            v-if="noticeEnabled && noticeText"
            class="care-alert-banner care-alert-banner--teal"
            role="status"
        >
            <div class="care-alert-banner__lead">
                <span class="care-alert-banner__icon" aria-hidden="true">
                    <i class="pi pi-megaphone"></i>
                </span>
                <div class="care-alert-banner__copy">
                    <span class="care-alert-banner__eyebrow"
                        >Clinic Notice</span
                    >
                    <p class="care-alert-banner__text">{{ noticeText }}</p>
                </div>
            </div>
        </section>

        <section
            v-if="!bookingEnabled"
            class="care-alert-banner care-alert-banner--amber"
            role="alert"
        >
            <div class="care-alert-banner__lead">
                <span class="care-alert-banner__icon" aria-hidden="true">
                    <i class="pi pi-lock"></i>
                </span>
                <div class="care-alert-banner__copy">
                    <span class="care-alert-banner__eyebrow">
                        Booking Temporarily Closed
                    </span>
                    <strong class="care-alert-banner__title">
                        Online appointment booking is currently paused
                    </strong>
                    <p class="care-alert-banner__text">
                        Please contact the clinic directly to schedule your
                        appointment.
                    </p>
                </div>
            </div>
        </section>

        <section
            v-if="selectedPatientActiveAppointment"
            class="care-alert-banner care-alert-banner--amber"
            role="status"
            aria-live="polite"
        >
            <div class="care-alert-banner__lead">
                <span class="care-alert-banner__icon" aria-hidden="true">
                    <i class="pi pi-calendar-clock"></i>
                </span>
                <div class="care-alert-banner__copy">
                    <div class="care-alert-banner__eyebrow-row">
                        <span class="care-alert-banner__eyebrow">
                            <span class="care-alert-banner__dot"></span>
                            Active Appointment Booked
                        </span>
                        <span class="care-alert-banner__status-pill">
                            Token #{{ selectedPatientActiveAppointment.token }}
                        </span>
                    </div>
                    <strong class="care-alert-banner__title">
                        {{ selectedPatientName }} already has an upcoming
                        appointment
                    </strong>
                    <div class="care-alert-banner__meta">
                        <span>
                            <i class="pi pi-calendar"></i>
                            {{ selectedPatientActiveAppointment.date }}
                        </span>
                        <span>
                            <i class="pi pi-clock"></i>
                            {{ selectedPatientActiveAppointment.session }}
                            Session
                        </span>
                    </div>
                </div>
            </div>

            <Link :href="myAppointments()" class="care-alert-banner__cta">
                <span>View My Appointments</span>
                <i class="pi pi-arrow-right"></i>
            </Link>
        </section>

        <form class="booking-split-layout" @submit.prevent="submit">
            <!-- Left Column: Guided Booking Steps -->
            <section class="page-card booking-form-card">
                <!-- Step 1 (optional): Select Family Member -->
                <div v-if="hasMultiplePatients" class="booking-step">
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
                        :disabled="!bookingEnabled"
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
                                    {{ getInitials(selectedPatient.name) }}
                                </span>
                                <span class="patient-select-item__name">
                                    {{ selectedPatient.name }}
                                </span>
                                <span
                                    class="patient-select-item__status"
                                    :class="
                                        selectedPatient.booking_blocked
                                            ? 'is-blocked'
                                            : selectedPatient.active_appointment
                                              ? 'is-booked'
                                              : 'is-open'
                                    "
                                >
                                    {{
                                        selectedPatient.booking_blocked
                                            ? 'Restricted'
                                            : selectedPatient.active_appointment
                                              ? `Booked · #${selectedPatient.active_appointment.token}`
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
                                    {{ getInitials(option.name) }}
                                </span>
                                <span class="patient-select-item__name">
                                    {{ option.name }}
                                </span>
                                <span
                                    class="patient-select-item__status"
                                    :class="
                                        option.booking_blocked
                                            ? 'is-blocked'
                                            : option.active_appointment
                                              ? 'is-booked'
                                              : 'is-open'
                                    "
                                >
                                    {{
                                        option.booking_blocked
                                            ? 'Restricted'
                                            : option.active_appointment
                                              ? `Booked · #${option.active_appointment.token}`
                                              : 'Available'
                                    }}
                                </span>
                            </div>
                        </template>
                    </Select>
                    <InputError :message="form.errors.patient_id" />
                </div>

                <!-- Step 2: Date & Session -->
                <div class="booking-step">
                    <div class="step-heading">
                        <span class="step-badge">{{
                            hasMultiplePatients ? 2 : 1
                        }}</span>
                        <h3 class="step-title">Date &amp; Session</h3>
                        <span
                            v-if="selectedDateShort"
                            class="step-selected-chip"
                        >
                            {{ selectedDateShort }}
                        </span>
                    </div>

                    <div class="date-cards-grid">
                        <button
                            v-for="(option, index) in effectiveDateOptions"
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
                            <i
                                v-if="option.value === form.appointment_date"
                                class="pi pi-check-circle date-card-btn__check"
                            ></i>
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
                                {{ option.disabled ? 'Closed' : 'Open' }}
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
                                    <div class="session-card-btn__text">
                                        <div class="session-card-btn__name-row">
                                            <strong>{{ option.label }}</strong>
                                            <span
                                                class="avail-dot"
                                                :class="`avail-dot--${getSessionAvailabilityTone(option)}`"
                                            ></span>
                                        </div>
                                        <p class="session-card-btn__sub">
                                            {{
                                                option.closed
                                                    ? 'Closed'
                                                    : option.disabled
                                                      ? 'Full'
                                                      : `${option.remaining} left · Next #${String(option.availableTokens[0] ?? '-').padStart(2, '0')}`
                                            }}
                                        </p>
                                    </div>
                                </div>

                                <Tag
                                    class="session-card-btn__tag"
                                    :severity="
                                        option.disabled
                                            ? 'danger'
                                            : option.remaining <= 5
                                              ? 'warn'
                                              : 'success'
                                    "
                                    :value="
                                        option.closed
                                            ? 'Closed'
                                            : option.disabled
                                              ? 'Full'
                                              : `${option.remaining} open`
                                    "
                                    rounded
                                />
                            </div>
                        </button>
                    </div>
                    <InputError :message="form.errors.appointment_session" />
                </div>

                <!-- Step 3: Token Group (Groups of 5 with 5-slot availability dots) -->
                <div class="booking-step">
                    <div class="step-heading">
                        <span class="step-badge">{{
                            hasMultiplePatients ? 3 : 2
                        }}</span>
                        <h3 class="step-title">Token Group</h3>
                        <span
                            v-if="form.appointment_number"
                            class="step-selected-chip"
                        >
                            Assigns {{ selectedTokenShort }}
                        </span>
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
                                #{{ String(tokenGroup.token).padStart(2, '0') }}
                            </small>
                            <span
                                class="token-group-dots"
                                :aria-label="`${tokenGroup.count} of 5 open`"
                            >
                                <span
                                    v-for="(isOpen, dotIdx) in tokenGroup.slots"
                                    :key="dotIdx"
                                    class="token-group-dot"
                                    :class="{ 'is-open': isOpen }"
                                ></span>
                            </span>
                        </button>
                    </div>

                    <div v-else class="token-empty-notice">
                        <i class="pi pi-info-circle"></i>
                        <span>
                            Select an available session above to view open token
                            groups.
                        </span>
                    </div>
                    <InputError :message="form.errors.appointment_number" />
                </div>

                <!-- Step 4: Reason for Visit (Optional, always clearly visible) -->
                <div class="booking-step booking-step--last booking-step--note">
                    <div class="step-heading">
                        <span class="step-badge">{{
                            hasMultiplePatients ? 4 : 3
                        }}</span>
                        <h3 class="step-title">
                            Reason for Appointment
                            <span class="optional-tag">Optional</span>
                        </h3>
                    </div>

                    <div class="note-body">
                        <QuickVisitReasons
                            v-model="form.reason_for_visit"
                            variant="patient"
                            :disabled="!bookingEnabled"
                            placeholder="Share extra symptoms or reason for your appointment (optional)..."
                        />
                        <InputError :message="form.errors.reason_for_visit" />
                    </div>
                </div>
            </section>

            <!-- Right Column: Desktop Boarding-Pass Ticket Summary -->
            <aside class="booking-summary-column">
                <section class="page-card summary-ticket-card">
                    <div class="ticket-hero">
                        <div class="ticket-hero__top">
                            <span class="ticket-hero__eyebrow">
                                <i class="pi pi-ticket"></i>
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

                    <div class="ticket-perforation" aria-hidden="true">
                        <span class="ticket-notch ticket-notch--left"></span>
                        <span class="ticket-notch ticket-notch--right"></span>
                    </div>

                    <div class="ticket-details-list">
                        <div class="ticket-detail-row">
                            <span class="ticket-detail-row__label">
                                <i class="pi pi-user" /> Member
                            </span>
                            <strong class="ticket-detail-row__value">
                                {{ selectedPatientName }}
                            </strong>
                        </div>

                        <div class="ticket-detail-row">
                            <span class="ticket-detail-row__label">
                                <i class="pi pi-calendar" /> Appointment Date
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

                        <div class="ticket-detail-row">
                            <span class="ticket-detail-row__label">
                                <i class="pi pi-hashtag" /> Token Group
                            </span>
                            <strong class="ticket-detail-row__value">
                                {{
                                    form.appointment_number
                                        ? `Group ${selectedTokenGroupLabel} · ${selectedTokenShort}`
                                        : 'Not selected'
                                }}
                            </strong>
                        </div>

                        <div
                            v-if="form.reason_for_visit.trim()"
                            class="ticket-detail-row"
                        >
                            <span class="ticket-detail-row__label">
                                <i class="pi pi-comment" /> Note
                            </span>
                            <strong
                                class="ticket-detail-row__value ticket-detail-row__note"
                            >
                                {{ form.reason_for_visit.trim() }}
                            </strong>
                        </div>
                    </div>

                    <div class="ticket-actions">
                        <Button
                            type="submit"
                            label="Confirm Appointment"
                            icon="pi pi-check-circle"
                            class="confirm-visit-btn w-full"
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

        <!-- Mobile Branded Floating Confirm Bar (rich teal contrast + clean 15px gap above white bottom nav) -->
        <div
            class="mobile-confirm-bar"
            :class="{ 'is-disabled': !canSubmit }"
            aria-label="Booking confirmation"
        >
            <div class="mobile-confirm-bar__info">
                <span class="mobile-confirm-bar__token">
                    <span class="mobile-confirm-bar__token-lbl">TKN</span>
                    <strong>{{ selectedTokenShort }}</strong>
                </span>
                <div class="mobile-confirm-bar__copy">
                    <strong>
                        {{ selectedSession?.label ?? 'Pick session' }}
                        <template v-if="selectedDateShort">
                            · {{ selectedDateShort }}
                        </template>
                    </strong>
                    <small>
                        Group {{ selectedTokenGroupLabel }} ·
                        {{ selectedPatientName }}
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
.booking-page {
    display: flex;
    flex-direction: column;
    gap: 1.05rem;
    width: 100%;
    max-width: 100%;
    min-width: 0;
}

.care-page-header {
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
    padding: 0.1rem 0.05rem 0;
}

.care-page-header__row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}

.care-page-header__eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 0.38rem;
    font-size: 0.8rem;
    font-weight: 800;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: #0f766e;
}

.care-page-header__title {
    margin: 0;
    font-size: 1.72rem;
    font-weight: 800;
    color: #13221e;
    letter-spacing: -0.025em;
    line-height: 1.18;
}

.care-page-header__sub {
    margin: 0.12rem 0 0;
    font-size: 0.94rem;
    color: #435751;
}

.mobile-status-pill {
    display: none;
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
    overflow: visible !important;
    min-width: 0;
    width: 100%;
    max-width: 100%;
    box-sizing: border-box;
}

.booking-step {
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
    padding: 1.15rem 1.3rem;
    border-bottom: 1px solid #e7f0ec;
    min-width: 0;
    max-width: 100%;
    box-sizing: border-box;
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
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.85rem;
    height: 1.85rem;
    flex-shrink: 0;
    border-radius: 9999px;
    background: #e2f1ea;
    color: #0f766e;
    font-size: 0.88rem;
    font-weight: 800;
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
    margin-left: auto;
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
    white-space: nowrap;
    flex-shrink: 0;
    line-height: 1.2;
}

.step-sub {
    margin: 0.12rem 0 0;
    font-size: 0.85rem;
    color: #435751;
}

/* Family Member Select */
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

.patient-select-placeholder {
    font-size: 0.88rem;
    color: #435751;
}

/* Date Cards */
.date-cards-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(6.8rem, 1fr));
    gap: 0.55rem;
}

.date-card-btn {
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.2rem;
    padding: 0.72rem 0.55rem;
    border-radius: 13px;
    border: 1.5px solid #e2ece7;
    background: #ffffff;
    color: #172521;
    font-family: inherit;
    cursor: pointer;
    transition: all 0.15s ease;
    -webkit-tap-highlight-color: transparent;
}

.date-card-btn:hover:not(:disabled) {
    border-color: #7cc9ba;
    transform: translateY(-1px);
}

.date-card-btn:active:not(:disabled) {
    transform: scale(0.97);
}

.date-card-btn--active {
    border-color: #0f766e;
    background: #f0fdfa;
    box-shadow: 0 0 0 2px rgba(15, 118, 110, 0.12);
}

.date-card-btn--disabled {
    opacity: 0.5;
    cursor: not-allowed;
    background: #f8fafc;
}

.date-card-btn__check {
    position: absolute;
    top: 0.35rem;
    right: 0.35rem;
    font-size: 0.72rem;
    color: #0f766e;
}

.date-card-btn__weekday {
    font-size: 0.74rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #435751;
}

.date-card-btn--active .date-card-btn__weekday {
    color: #0f766e;
}

.date-card-btn__day {
    font-size: 0.94rem;
    font-weight: 800;
}

.date-card-btn__status {
    font-size: 0.72rem;
    font-weight: 800;
    padding: 0.1rem 0.48rem;
    border-radius: 999px;
    background: #dcfce7;
    color: #15803d;
}

.date-card-btn__status.is-closed {
    background: #fee2e2;
    color: #b91c1c;
}

/* Session Cards */
.session-cards-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.65rem;
}

.session-card-btn {
    padding: 0.8rem 0.9rem;
    border-radius: 13px;
    border: 1.5px solid #e2ece7;
    background: #ffffff;
    text-align: left;
    font-family: inherit;
    cursor: pointer;
    transition: all 0.15s ease;
    -webkit-tap-highlight-color: transparent;
}

.session-card-btn:hover:not(:disabled) {
    border-color: #7cc9ba;
    transform: translateY(-1px);
}

.session-card-btn:active:not(:disabled) {
    transform: scale(0.985);
}

.session-card-btn--active {
    border-color: #0f766e;
    background: #f0fdfa;
    box-shadow: 0 0 0 2px rgba(15, 118, 110, 0.12);
}

.session-card-btn--disabled {
    opacity: 0.55;
    cursor: not-allowed;
    background: #f8fafc;
}

.session-card-btn__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.session-card-btn__title {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    min-width: 0;
}

.session-card-btn__text {
    min-width: 0;
}

.session-card-btn__name-row {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
}

.avail-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    flex-shrink: 0;
}

.avail-dot--open {
    background: #10b981;
}

.avail-dot--low {
    background: #f59e0b;
}

.avail-dot--closed {
    background: #ef4444;
}

.session-icon-box {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 10px;
    font-size: 0.95rem;
    flex-shrink: 0;
}

.session-icon-box.morning {
    background: rgba(245, 158, 11, 0.14);
    color: #d97706;
}

.session-icon-box.evening {
    background: rgba(15, 118, 110, 0.12);
    color: #0f766e;
}

.session-card-btn__title strong {
    display: block;
    font-size: 0.95rem;
    font-weight: 800;
    color: #13221e;
}

.session-card-btn__sub {
    margin: 0.1rem 0 0;
    font-size: 0.8rem;
    font-weight: 600;
    color: #435751;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.session-card-btn__tag {
    font-size: 0.74rem !important;
    padding: 0.18rem 0.55rem !important;
}

/* Token Groups with 5-slot availability dots */
.token-pills-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(6.8rem, 1fr));
    gap: 0.6rem;
}

.token-group-pill {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.22rem;
    padding: 0.72rem 0.55rem;
    border-radius: 13px;
    border: 1.5px solid #dce8e2;
    background: #ffffff;
    color: #13221e;
    font-family: inherit;
    cursor: pointer;
    transition: all 0.15s ease;
    -webkit-tap-highlight-color: transparent;
}

.token-group-pill:hover {
    border-color: #7cc9ba;
}

.token-group-pill:active {
    transform: scale(0.97);
}

.token-group-pill--active {
    border-color: #0f766e;
    background: linear-gradient(135deg, #0f766e 0%, #0d9488 100%);
    color: #ffffff;
    box-shadow: 0 8px 18px -10px rgba(15, 118, 110, 0.65);
}

.token-group-pill__range {
    font-size: 0.94rem;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
    line-height: 1.15;
}

.token-group-pill__meta {
    font-size: 0.76rem;
    font-weight: 700;
    opacity: 0.92;
}

.token-group-dots {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    margin-top: 0.14rem;
}

.token-group-dot {
    width: 6px;
    height: 6px;
    border-radius: 999px;
    background: #dce7e2;
}

.token-group-dot.is-open {
    background: #14b8a6;
}

.token-group-pill--active .token-group-dot {
    background: rgba(255, 255, 255, 0.28);
}

.token-group-pill--active .token-group-dot.is-open {
    background: #ffffff;
}

.token-empty-notice {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    padding: 0.85rem 1rem;
    border-radius: 12px;
    border: 1px dashed #cbd5e1;
    background: #f8fbfa;
    color: #435751;
    font-size: 0.86rem;
    font-weight: 600;
}

/* Note Section */
.note-body {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

/* Desktop Sticky Summary Ticket */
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

.ticket-hero__group {
    font-size: 0.74rem;
    font-weight: 800;
    padding: 0.18rem 0.62rem;
    border-radius: 9999px;
    background: rgba(255, 255, 255, 0.22);
    white-space: nowrap;
}

.ticket-hero__token {
    font-size: 2rem;
    font-weight: 900;
    line-height: 1.1;
    letter-spacing: -0.03em;
    font-variant-numeric: tabular-nums;
}

.ticket-hero__sub {
    font-size: 0.86rem;
    font-weight: 600;
    opacity: 0.94;
}

.ticket-perforation {
    position: relative;
    border-top: 2px dashed #d7e7e0;
}

.ticket-notch {
    position: absolute;
    top: -9px;
    width: 16px;
    height: 16px;
    border-radius: 50%;
    background: #f5f9f6;
    border: 1px solid #e2ece7;
}

.ticket-notch--left {
    left: -9px;
}

.ticket-notch--right {
    right: -9px;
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

.ticket-detail-row__label {
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    color: #435751;
    font-weight: 600;
    flex-shrink: 0;
}

.ticket-detail-row__label i {
    font-size: 0.86rem;
    color: #0f766e;
}

.ticket-detail-row__value {
    color: #13221e;
    text-align: right;
}

.ticket-detail-row__note {
    max-width: 12rem;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.ticket-actions {
    display: flex;
    flex-direction: column;
    gap: 0.58rem;
    padding: 0 1.25rem 1.2rem;
}

.confirm-visit-btn {
    padding-top: 0.82rem !important;
    padding-bottom: 0.82rem !important;
    font-size: 0.98rem !important;
    font-weight: 800 !important;
    border-radius: 13px !important;
}

.ticket-reassurance {
    margin: 0;
    font-size: 0.8rem;
    font-weight: 600;
    color: #435751;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.35rem;
    text-align: center;
}

.ticket-reassurance i {
    color: #0f766e;
    font-size: 0.75rem;
}

/* Polished Care Space Top Alert Banners */
.care-alert-banner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
    padding: 0.92rem 1.15rem;
    border-radius: 16px;
}

.care-alert-banner--amber {
    border: 1.5px solid #f6d58e;
    border-left: 4px solid #d97706;
    background: linear-gradient(135deg, #fffdf5 0%, #fff7e1 100%);
    box-shadow: 0 6px 20px -10px rgba(180, 83, 9, 0.24);
}

.care-alert-banner--rose {
    border: 1.5px solid #fecaca;
    border-left: 4px solid #dc2626;
    background: linear-gradient(135deg, #fffafa 0%, #fef2f2 100%);
    box-shadow: 0 6px 20px -10px rgba(185, 28, 28, 0.22);
}

.care-alert-banner--rose .care-alert-banner__icon {
    background: #fee2e2;
    border: 1px solid #fca5a5;
    color: #b91c1c;
}

.care-alert-banner--rose .care-alert-banner__eyebrow {
    color: #b91c1c;
}

.care-alert-banner--rose .care-alert-banner__title {
    color: #7f1d1d;
}

.care-alert-banner--rose .care-alert-banner__text {
    color: #991b1b;
}

.patient-select-item__status.is-blocked {
    background: #fee2e2;
    color: #991b1b;
}

.care-alert-banner--teal {
    border: 1.5px solid #b5e6d8;
    border-left: 4px solid #0f766e;
    background: linear-gradient(135deg, #f6fdfb 0%, #eaf8f3 100%);
    box-shadow: 0 6px 20px -10px rgba(15, 118, 110, 0.18);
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
}

.care-alert-banner--amber .care-alert-banner__icon {
    background: #fef0c7;
    border: 1px solid #fbd38d;
    color: #b45309;
}

.care-alert-banner--teal .care-alert-banner__icon {
    background: #d7f3ea;
    border: 1px solid #99e2cf;
    color: #0f766e;
}

.care-alert-banner__copy {
    display: flex;
    flex-direction: column;
    gap: 0.24rem;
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
}

.care-alert-banner--amber .care-alert-banner__eyebrow {
    color: #b45309;
}

.care-alert-banner--teal .care-alert-banner__eyebrow {
    color: #0f766e;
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

.care-alert-banner__text {
    margin: 0;
    font-size: 0.88rem;
    font-weight: 600;
    color: #1e3a34;
    line-height: 1.45;
}

.care-alert-banner--amber .care-alert-banner__text {
    color: #78350f;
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

@media (max-width: 640px) {
    .care-alert-banner {
        padding: 0.85rem 0.95rem;
    }

    .care-alert-banner__cta {
        width: 100%;
    }
}

/* Mobile Floating Confirm Bar — Hidden on Desktop (> 900px) */
.mobile-confirm-bar {
    display: none;
}

/* Mobile Zero-Scroll Compact Layout (matches PortalLayout's 900px bottom-nav breakpoint) */
@media (max-width: 900px) {
    .booking-page {
        gap: 0.85rem;
        padding-bottom: 6.2rem;
    }

    .booking-summary-column,
    .session-card-btn__tag {
        display: none;
    }

    .care-page-header__row {
        flex-wrap: wrap;
        align-items: flex-end;
        gap: 0.45rem 0.75rem;
    }

    .mobile-status-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        padding: 0.26rem 0.68rem;
        border-radius: 999px;
        background: #f1f5f9;
        color: #334155;
        font-size: 0.76rem;
        font-weight: 800;
        flex-shrink: 0;
        font-variant-numeric: tabular-nums;
    }

    .mobile-status-pill.is-ready {
        background: #e2f1ea;
        color: #0f766e;
    }

    .booking-split-layout {
        grid-template-columns: minmax(0, 1fr);
        width: 100%;
        max-width: 100%;
    }

    .booking-step {
        padding: 0.95rem;
        gap: 0.7rem;
    }

    .step-heading {
        gap: 0.62rem;
    }

    .step-selected-chip {
        font-size: 0.76rem;
        padding: 0.18rem 0.56rem;
    }

    /* Compact single-row date strip */
    .date-cards-grid {
        display: flex;
        overflow-x: auto;
        gap: 0.5rem;
        padding: 0.25rem 0.15rem;
        margin: -0.25rem 0;
        max-width: 100%;
        min-width: 0;
        scrollbar-width: none;
    }

    .date-cards-grid::-webkit-scrollbar {
        display: none;
    }

    .date-card-btn {
        flex: 1 0 5.65rem;
        padding: 0.56rem 0.45rem;
        gap: 0.14rem;
        border-radius: 12px;
    }

    .date-card-btn__check {
        top: 0.3rem;
        right: 0.3rem;
        font-size: 0.7rem;
    }

    .date-card-btn__weekday {
        font-size: 0.7rem;
    }

    .date-card-btn__day {
        font-size: 0.88rem;
    }

    .date-card-btn__status {
        font-size: 0.68rem;
    }

    /* Side-by-side Morning & Evening cards on phone */
    .session-cards-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.52rem;
        width: 100%;
    }

    .session-card-btn {
        padding: 0.66rem 0.68rem;
        border-radius: 12px;
        min-width: 0;
        overflow: hidden;
    }

    .session-card-btn__title {
        gap: 0.5rem;
    }

    .session-icon-box {
        width: 2rem;
        height: 2rem;
        font-size: 0.88rem;
        border-radius: 10px;
    }

    .session-card-btn__title strong {
        font-size: 0.88rem;
    }

    .session-card-btn__sub {
        font-size: 0.74rem;
    }

    /* Senior-friendly 3-column token groups with 5-slot dots */
    .token-pills-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 0.46rem;
    }

    .token-group-pill {
        padding: 0.56rem 0.35rem;
        border-radius: 12px;
        gap: 0.14rem;
    }

    .token-group-pill__range {
        font-size: 0.88rem;
    }

    .token-group-pill__meta {
        font-size: 0.72rem;
    }

    .token-group-dot {
        width: 5px;
        height: 5px;
    }

    /* Reason for Visit always clearly visible on phone */
    .booking-step--note {
        padding: 0.95rem;
    }

    .note-body {
        display: flex;
    }

    /* Branded Teal Floating Confirm Card — Clearly Distinct & Spaced Above White Bottom Nav */
    .mobile-confirm-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.7rem;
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
        padding: 0.65rem 0.72rem;
        border-radius: 17px;
        background: linear-gradient(135deg, #0f766e 0%, #0d9488 100%);
        color: #ffffff;
        box-shadow:
            0 6px 16px -4px rgba(15, 118, 110, 0.34),
            0 2px 6px rgba(15, 45, 38, 0.1);
    }

    .mobile-confirm-bar.is-disabled {
        background: #475569;
        box-shadow:
            0 6px 16px -4px rgba(15, 23, 42, 0.25),
            0 2px 6px rgba(15, 23, 42, 0.08);
    }

    .mobile-confirm-bar__info {
        display: flex;
        align-items: center;
        gap: 0.6rem;
        min-width: 0;
        flex: 1;
    }

    .mobile-confirm-bar__token {
        min-width: 2.7rem;
        height: 2.65rem;
        padding: 0 0.35rem;
        border-radius: 11px;
        background: rgba(255, 255, 255, 0.18);
        border: 1px solid rgba(255, 255, 255, 0.24);
        color: #ffffff;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        line-height: 1.05;
        flex-shrink: 0;
        font-variant-numeric: tabular-nums;
    }

    .mobile-confirm-bar__token-lbl {
        font-size: 0.62rem;
        font-weight: 800;
        letter-spacing: 0.06em;
        opacity: 0.92;
    }

    .mobile-confirm-bar__token strong {
        font-size: 0.88rem;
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
        color: #ffffff;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .mobile-confirm-bar__copy small {
        font-size: 0.76rem;
        font-weight: 600;
        color: rgba(255, 255, 255, 0.9);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .mobile-confirm-bar__cta {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.4rem;
        min-height: 2.55rem;
        padding: 0.65rem 1rem;
        border-radius: 12px;
        border: none;
        background: #ffffff;
        color: #0f766e;
        font-family: inherit;
        font-size: 0.9rem;
        font-weight: 800;
        cursor: pointer;
        white-space: nowrap;
        flex-shrink: 0;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.12);
        transition:
            transform 0.12s ease,
            opacity 0.15s ease;
        -webkit-tap-highlight-color: transparent;
    }

    .mobile-confirm-bar__cta:active:not(:disabled) {
        transform: scale(0.96);
    }

    .mobile-confirm-bar__cta:disabled {
        opacity: 0.6;
        cursor: not-allowed;
        color: #475569;
    }
}

@media (max-width: 640px) {
    .care-page-header__title {
        font-size: 1.46rem;
    }
}
</style>
