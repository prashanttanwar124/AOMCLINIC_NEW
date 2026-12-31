<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { useEchoPublic } from '@laravel/echo-vue';
import {
    ArrowRight,
    Ban,
    Calendar,
    CheckCircle2,
    Clock,
    Hash,
    Info,
    Loader2,
    Lock,
    Megaphone,
    MessageSquare,
    Moon,
    ShieldCheck,
    Sun,
    Ticket,
    User,
    Users,
} from '@lucide/vue';
import Select from 'primevue/select';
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

        return {
            groupStart,
            label: `${groupStart}–${groupEnd}`,
            token: minToken,
            count: availableTokens.length,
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

const stepIndex = (base: number): string =>
    String(hasMultiplePatients.value ? base : base - 1).padStart(2, '0');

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

const otherOpenMembers = computed(() =>
    props.bookablePatients.filter(
        (p) =>
            p.id !== form.patient_id &&
            !p.active_appointment &&
            !p.booking_blocked,
    ),
);

const disabledReason = computed<string>(() => {
    if (!props.bookingEnabled) {
        return 'Online booking is currently paused.';
    }

    if (selectedPatientBookingBlocked.value) {
        return 'Online booking is restricted for this account.';
    }

    if (!selectedDate.value || selectedDate.value.disabled) {
        return 'No open dates are available right now.';
    }

    if (!selectedSession.value || selectedSession.value.disabled) {
        return 'Select an available OPD session to continue.';
    }

    if (!form.appointment_number) {
        return 'Choose an available token group to continue.';
    }

    return '';
});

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
    <div
        class="booking-page"
        :class="{ 'has-mobile-confirm-bar': !selectedPatientActiveAppointment }"
    >
        <Head title="Book Appointment" />

        <!-- Borderless Clean Header -->
        <header class="page-head">
            <div class="page-head__copy">
                <span class="page-eyebrow">Appointments</span>
                <h1 class="page-title">Book Appointment</h1>
                <p class="page-sub">
                    Choose a date, OPD session, and available token window.
                </p>
            </div>

            <span
                v-if="!selectedPatientActiveAppointment"
                class="mobile-status-pill"
                :class="{ 'is-ready': canSubmit }"
            >
                <Ticket v-if="canSubmit" :size="13" aria-hidden="true" />
                <Clock v-else :size="13" aria-hidden="true" />
                <template v-if="canSubmit">
                    {{ selectedTokenShort }} · {{ selectedSession?.label }}
                </template>
                <template v-else>Select slot</template>
            </span>
        </header>

        <!-- Contextual Alerts -->
        <section
            v-if="selectedPatientBookingBlocked"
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
                <p>{{ selectedPatientBlockedReason }}</p>
            </div>
        </section>

        <section
            v-if="noticeEnabled && noticeText"
            class="alert-banner alert-banner--brand"
            role="status"
        >
            <span class="alert-banner__icon" aria-hidden="true">
                <Megaphone :size="17" />
            </span>
            <div class="alert-banner__copy">
                <span class="alert-banner__eyebrow">Clinic Notice</span>
                <p>{{ noticeText }}</p>
            </div>
        </section>

        <section
            v-if="!bookingEnabled"
            class="alert-banner alert-banner--warn"
            role="alert"
        >
            <span class="alert-banner__icon" aria-hidden="true">
                <Lock :size="17" />
            </span>
            <div class="alert-banner__copy">
                <span class="alert-banner__eyebrow">
                    Booking Temporarily Closed
                </span>
                <strong>Online appointment booking is currently paused</strong>
                <p>
                    Please contact the clinic directly to schedule your
                    appointment.
                </p>
            </div>
        </section>

        <!-- Main 2-Column Split (Single Column when Active Pass Shown) -->
        <form
            class="booking-grid"
            :class="{
                'booking-grid--single': Boolean(
                    selectedPatientActiveAppointment,
                ),
            }"
            @submit.prevent="submit"
        >
            <div class="steps-col">
                <!-- Member Selector Card (only for family accounts) -->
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
                        :disabled="!bookingEnabled"
                        :invalid="Boolean(form.errors.patient_id)"
                        append-to="self"
                        fluid
                        class="member-select"
                        aria-label="Select family member"
                    >
                        <template #value>
                            <div v-if="selectedPatient" class="member-option">
                                <span class="member-option__avatar">
                                    {{ getInitials(selectedPatient.name) }}
                                </span>
                                <span class="member-option__name">
                                    {{ selectedPatient.name }}
                                </span>
                                <span
                                    class="member-option__status"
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
                            <span v-else class="member-placeholder">
                                Select family member
                            </span>
                        </template>

                        <template #option="{ option }">
                            <div class="member-option">
                                <span class="member-option__avatar">
                                    {{ getInitials(option.name) }}
                                </span>
                                <span class="member-option__name">
                                    {{ option.name }}
                                </span>
                                <span
                                    class="member-option__status"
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
                </section>

                <!-- Active Appointment Pass (replaces dead form) -->
                <section
                    v-if="selectedPatientActiveAppointment"
                    class="card active-pass-card"
                    role="status"
                    aria-live="polite"
                >
                    <div class="active-pass__top">
                        <div class="active-pass__copy">
                            <span class="active-pass__pill">
                                <CheckCircle2 :size="13" aria-hidden="true" />
                                Active Appointment
                            </span>
                            <h2 class="active-pass__title">
                                {{ selectedPatientName }} is already booked
                            </h2>
                            <p class="active-pass__desc">
                                Each family member can hold one upcoming
                                appointment at a time. Reschedule or cancel it
                                anytime before the session starts.
                            </p>
                        </div>

                        <div class="active-pass__token">
                            <span>TOKEN</span>
                            <strong>
                                #{{ selectedPatientActiveAppointment.token }}
                            </strong>
                        </div>
                    </div>

                    <div class="active-pass__meta">
                        <span class="pass-meta-pill">
                            <Calendar :size="14" aria-hidden="true" />
                            {{ selectedPatientActiveAppointment.date }}
                        </span>
                        <span class="pass-meta-pill">
                            <Sun
                                v-if="
                                    selectedPatientActiveAppointment.session
                                        .toLowerCase()
                                        .includes('morning')
                                "
                                :size="14"
                                aria-hidden="true"
                            />
                            <Moon v-else :size="14" aria-hidden="true" />
                            {{ selectedPatientActiveAppointment.session }}
                            Session
                        </span>
                    </div>

                    <div class="active-pass__actions">
                        <Link
                            :href="myAppointments()"
                            class="active-pass__cta"
                        >
                            <span>Manage in My Appointments</span>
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
                                    {{ getInitials(member.name) }}
                                </span>
                                <span>{{ member.name }}</span>
                            </button>
                        </div>
                    </div>
                </section>

                <!-- Booking Steps (only when selected member has no active appointment) -->
                <template v-else>
                    <!-- Step Card: Date & Session -->
                    <section class="card step-card">
                        <div class="step-head">
                            <span class="step-num">{{ stepIndex(2) }}</span>
                            <h2 class="step-title">Date &amp; Session</h2>
                        </div>

                        <div class="step-group">
                            <span class="group-label">Select Date</span>
                            <div
                                class="date-rail"
                                role="radiogroup"
                                aria-label="Appointment date"
                            >
                                <button
                                    v-for="(
                                        option, index
                                    ) in effectiveDateOptions"
                                    :key="option.value"
                                    type="button"
                                    role="radio"
                                    :aria-checked="
                                        option.value === form.appointment_date
                                    "
                                    class="date-tab"
                                    :class="{
                                        'is-active':
                                            option.value ===
                                            form.appointment_date,
                                        'is-disabled': option.disabled,
                                    }"
                                    :disabled="
                                        !bookingEnabled || option.disabled
                                    "
                                    @click="chooseDate(option)"
                                >
                                    <span class="date-tab__copy">
                                        <span class="date-tab__weekday">
                                            {{
                                                index === 0
                                                    ? 'Today'
                                                    : index === 1
                                                      ? 'Tomorrow'
                                                      : option.label.split(
                                                            ',',
                                                        )[0]
                                            }}
                                        </span>
                                        <strong class="date-tab__day">
                                            {{
                                                option.label
                                                    .replace(/^[^,]+,\s*/, '')
                                                    .replace(/\s+\d{4}$/, '')
                                            }}
                                        </strong>
                                    </span>
                                    <span
                                        v-if="option.disabled"
                                        class="status-chip status-chip--danger"
                                    >
                                        Closed
                                    </span>
                                    <span
                                        v-else-if="
                                            option.value ===
                                            form.appointment_date
                                        "
                                        class="date-tab__dot"
                                        aria-hidden="true"
                                    />
                                </button>
                            </div>
                            <InputError :message="form.errors.appointment_date" />
                        </div>

                        <div class="step-group">
                            <span class="group-label">OPD Session</span>
                            <div class="session-grid">
                                <button
                                    v-for="option in sessionOptions"
                                    :key="option.value"
                                    type="button"
                                    class="session-card"
                                    :class="{
                                        'is-active':
                                            option.value ===
                                            form.appointment_session,
                                        'is-disabled': option.disabled,
                                    }"
                                    :disabled="option.disabled"
                                    @click="chooseSession(option)"
                                >
                                    <span
                                        class="session-icon"
                                        :class="option.value"
                                        aria-hidden="true"
                                    >
                                        <Sun
                                            v-if="option.value === 'morning'"
                                            :size="17"
                                        />
                                        <Moon v-else :size="17" />
                                    </span>

                                    <div class="session-card__copy">
                                        <strong>{{ option.label }}</strong>
                                        <span>
                                            {{
                                                option.closed
                                                    ? 'Closed for today'
                                                    : option.disabled
                                                      ? 'All tokens booked'
                                                      : `${option.remaining} open · Next #${String(option.availableTokens[0] ?? '-').padStart(2, '0')}`
                                            }}
                                        </span>
                                    </div>

                                    <span
                                        v-if="option.disabled"
                                        class="status-chip status-chip--danger"
                                    >
                                        {{ option.closed ? 'Closed' : 'Full' }}
                                    </span>
                                    <CheckCircle2
                                        v-else-if="
                                            option.value ===
                                            form.appointment_session
                                        "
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
                            <InputError
                                :message="form.errors.appointment_session"
                            />
                        </div>
                    </section>

                    <!-- Step Card: Token Group -->
                    <section class="card step-card">
                        <div class="step-head">
                            <span class="step-num">{{ stepIndex(3) }}</span>
                            <h2 class="step-title">Token Group</h2>
                            <span class="step-caption">
                                5 tokens per window
                            </span>
                        </div>

                        <div
                            v-if="tokenGroupOptions.length > 0"
                            class="token-grid"
                        >
                            <button
                                v-for="tokenGroup in tokenGroupOptions"
                                :key="tokenGroup.label"
                                type="button"
                                class="token-card"
                                :class="{
                                    'is-active':
                                        tokenGroup.token ===
                                        form.appointment_number,
                                }"
                                @click="chooseTokenGroup(tokenGroup)"
                            >
                                <div class="token-card__top">
                                    <strong class="token-card__range">
                                        {{ tokenGroup.label }}
                                    </strong>
                                    <span class="token-card__badge">
                                        #{{
                                            String(tokenGroup.token).padStart(
                                                2,
                                                '0',
                                            )
                                        }}
                                    </span>
                                </div>
                                <div class="token-card__bottom">
                                    <span
                                        class="token-ticks"
                                        aria-hidden="true"
                                    >
                                        <span
                                            v-for="n in 5"
                                            :key="n"
                                            class="token-tick"
                                            :class="{
                                                'is-open':
                                                    n <= tokenGroup.count,
                                            }"
                                        />
                                    </span>
                                    <small
                                        class="token-card__left"
                                        :class="{
                                            'is-low':
                                                tokenGroup.count <= 2 &&
                                                tokenGroup.token !==
                                                    form.appointment_number,
                                        }"
                                    >
                                        {{ tokenGroup.count }} left
                                    </small>
                                </div>
                            </button>
                        </div>

                        <div v-else class="token-empty">
                            <Info :size="15" aria-hidden="true" />
                            <span>
                                Select an available session above to view open
                                token groups.
                            </span>
                        </div>
                        <InputError :message="form.errors.appointment_number" />
                    </section>

                    <!-- Step Card: Reason for Appointment -->
                    <section class="card step-card">
                        <div class="step-head">
                            <span class="step-num">{{ stepIndex(4) }}</span>
                            <h2 class="step-title">Reason for Appointment</h2>
                            <span class="optional-chip">Optional</span>
                        </div>

                        <QuickVisitReasons
                            v-model="form.reason_for_visit"
                            variant="patient"
                            :disabled="!bookingEnabled"
                            placeholder="Share extra symptoms or reason for your appointment (optional)..."
                        />
                        <InputError :message="form.errors.reason_for_visit" />
                    </section>
                </template>
            </div>

            <!-- Right Column: Clean Sticky Summary Panel -->
            <aside v-if="!selectedPatientActiveAppointment" class="summary-col">
                <section class="card summary-card">
                    <div class="summary-hero">
                        <div class="summary-hero__top">
                            <span class="summary-hero__eyebrow">
                                <Ticket :size="13" aria-hidden="true" />
                                <span>Appointment Summary</span>
                            </span>
                            <span class="summary-hero__pill">
                                Group {{ selectedTokenGroupLabel }}
                            </span>
                        </div>
                        <div class="summary-hero__value">
                            {{ selectedTokenLabel }}
                        </div>
                        <div class="summary-hero__sub">
                            {{
                                selectedDate
                                    ? `${selectedDate.label} · ${selectedSession?.label ?? 'Select session'}`
                                    : 'Choose a date and session'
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
                                {{ selectedPatientName }}
                            </strong>
                        </div>

                        <div class="summary-row">
                            <span class="summary-row__label">
                                <Calendar :size="14" aria-hidden="true" />
                                Date
                            </span>
                            <strong class="summary-row__value">
                                {{ selectedDate?.label ?? 'Not selected' }}
                            </strong>
                        </div>

                        <div class="summary-row">
                            <span class="summary-row__label">
                                <Clock :size="14" aria-hidden="true" />
                                Session
                            </span>
                            <strong class="summary-row__value">
                                {{
                                    selectedSession
                                        ? `${selectedSession.label} (${selectedSession.remaining} open)`
                                        : 'Not selected'
                                }}
                            </strong>
                        </div>

                        <div class="summary-row">
                            <span class="summary-row__label">
                                <Hash :size="14" aria-hidden="true" />
                                Token Group
                            </span>
                            <strong class="summary-row__value">
                                {{
                                    form.appointment_number
                                        ? `Group ${selectedTokenGroupLabel} · ${selectedTokenShort}`
                                        : 'Not selected'
                                }}
                            </strong>
                        </div>

                        <div
                            v-if="form.reason_for_visit.trim()"
                            class="summary-row summary-row--top"
                        >
                            <span class="summary-row__label">
                                <MessageSquare :size="14" aria-hidden="true" />
                                Note
                            </span>
                            <strong class="summary-row__note">
                                {{ form.reason_for_visit.trim() }}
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
                                    : 'Confirm Appointment'
                            }}</span>
                        </button>

                        <p v-if="disabledReason" class="summary-hint">
                            {{ disabledReason }}
                        </p>
                        <p v-else class="reassurance">
                            <ShieldCheck :size="14" aria-hidden="true" />
                            <span>
                                Free to reschedule or cancel before OPD session
                                starts.
                            </span>
                        </p>
                    </div>
                </section>
            </aside>
        </form>

        <!-- Mobile Floating Confirm Bar -->
        <div
            v-if="!selectedPatientActiveAppointment"
            class="mobile-confirm-bar"
            :class="{ 'is-disabled': !canSubmit }"
            aria-label="Booking confirmation"
        >
            <div class="mobile-confirm-bar__info">
                <span class="mobile-confirm-bar__badge">
                    <span class="mobile-confirm-bar__lbl">TKN</span>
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
.booking-page {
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

.mobile-status-pill {
    display: none;
}

/* Alert Banners */
.alert-banner {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 13px 16px;
    border-radius: 12px;
    flex-wrap: wrap;
}

.alert-banner--danger {
    background: var(--mc-danger-bg, #fef2f2);
    border: 1px solid var(--mc-danger-border, #fecaca);
    border-left: 3px solid var(--mc-danger-ink, #b91c1c);
}

.alert-banner--warn {
    background: var(--mc-warn-bg, #fefaf0);
    border: 1px solid var(--mc-warn-border, #f3d79e);
    border-left: 3px solid var(--mc-warn-ink, #92400e);
}

.alert-banner--brand {
    background: var(--mc-brand-soft, #e9f7f2);
    border: 1px solid var(--mc-brand-border, #bfe8db);
    border-left: 3px solid var(--mc-brand, #0b6e5c);
}

.alert-banner__icon {
    width: 34px;
    height: 34px;
    border-radius: 8px;
    display: grid;
    place-items: center;
    background: var(--mc-surface, #ffffff);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    flex-shrink: 0;
}

.alert-banner--danger .alert-banner__icon {
    border-color: var(--mc-danger-border, #fecaca);
    color: var(--mc-danger-ink, #b91c1c);
}

.alert-banner--warn .alert-banner__icon {
    border-color: var(--mc-warn-border, #f3d79e);
    color: var(--mc-warn-ink, #92400e);
}

.alert-banner--brand .alert-banner__icon {
    border-color: var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
}

.alert-banner__copy {
    display: flex;
    flex-direction: column;
    gap: 2px;
    flex: 1 1 16rem;
    min-width: 0;
}

.alert-banner__eyebrow {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
}

.alert-banner--danger .alert-banner__eyebrow {
    color: var(--mc-danger-ink, #b91c1c);
}

.alert-banner--warn .alert-banner__eyebrow {
    color: var(--mc-warn-ink, #92400e);
}

.alert-banner--brand .alert-banner__eyebrow {
    color: var(--mc-brand, #0b6e5c);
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
    line-height: 1.45;
}

/* Split Layout */
.booking-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.5fr) minmax(290px, 0.85fr);
    gap: 20px;
    align-items: start;
}

.booking-grid--single {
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
    padding: 22px 24px;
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
    padding: 4px 9px;
    border-radius: 999px;
    background: var(--mc-badge-mint-bg, #e6f7f1);
    border: none;
    color: var(--mc-badge-mint-ink, #0b6e5c);
    flex-shrink: 0;
}

.step-title {
    margin: 0;
    font-size: 15px;
    font-weight: 700;
    color: var(--mc-ink, #11181c);
    letter-spacing: -0.015em;
}

.step-caption {
    margin-left: auto;
    font-size: 12px;
    font-weight: 500;
    color: var(--mc-ink-3, #7b8a90);
    white-space: nowrap;
}

.step-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.group-label {
    font-size: 11.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--mc-ink-3, #7b8a90);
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

/* Status Chip */
.status-chip {
    display: inline-flex;
    align-items: center;
    padding: 2px 8px;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 600;
    white-space: nowrap;
    flex-shrink: 0;
}

.status-chip--danger {
    background: var(--mc-danger-bg, #fef2f2);
    border: 1px solid var(--mc-danger-border, #fecaca);
    color: var(--mc-danger-ink, #b91c1c);
}

/* Active Appointment Pass */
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
    background: var(--mc-brand-soft, #e9f7f2);
    border: 1px solid var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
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
    min-width: 72px;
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
    font-size: 24px;
    font-weight: 700;
    line-height: 1.1;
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

/* Tactile Date Card Grid */
.date-rail {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(100px, 1fr));
    gap: 10px;
}

.date-tab {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 11px 13px;
    border-radius: 14px;
    border: 1.5px solid var(--mc-line-strong, rgba(15, 23, 26, 0.13));
    background: var(--mc-surface, #ffffff);
    color: var(--mc-ink-2, #4c5b61);
    box-shadow: 0 1px 2px rgba(15, 23, 26, 0.04);
    font-family: inherit;
    text-align: left;
    cursor: pointer;
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease,
        color 0.15s ease,
        box-shadow 0.15s ease,
        transform 0.14s ease;
    -webkit-tap-highlight-color: transparent;
}

.date-tab:hover:not(:disabled):not(.is-active) {
    border-color: var(--mc-brand-border, #bfe8db);
    color: var(--mc-ink, #11181c);
    transform: translateY(-1px);
}

.date-tab.is-active {
    background: var(--mc-brand-soft, #e9f7f2);
    border-color: var(--mc-brand, #0b6e5c);
    color: var(--mc-ink, #11181c);
    box-shadow:
        0 4px 14px -6px color-mix(in srgb, var(--mc-brand, #0b6e5c) 28%, transparent),
        0 0 0 3px color-mix(in srgb, var(--mc-brand, #0b6e5c) 12%, transparent);
}

:global(html.app-dark .date-tab) {
    background: var(--mc-glass-bg-subtle, rgba(255, 255, 255, 0.045));
    border-color: var(--mc-line-strong, rgba(237, 244, 242, 0.14));
}

:global(html.app-dark .date-tab.is-active) {
    background: var(--mc-brand-soft, rgba(30, 196, 165, 0.14));
    border-color: var(--mc-brand, #1ec4a5);
}

.date-tab.is-disabled {
    opacity: 0.56;
    cursor: not-allowed;
}

.date-tab__copy {
    display: flex;
    flex-direction: column;
    gap: 1px;
    min-width: 0;
}

.date-tab__weekday {
    font-size: 10.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--mc-ink-3, #7b8a90);
}

.date-tab.is-active .date-tab__weekday {
    color: var(--mc-brand, #0b6e5c);
}

.date-tab__day {
    font-size: 14.5px;
    font-weight: 700;
    color: var(--mc-ink, #11181c);
    font-variant-numeric: tabular-nums;
    letter-spacing: -0.015em;
}

.date-tab__dot {
    width: 7px;
    height: 7px;
    border-radius: 999px;
    background: var(--mc-brand, #0b6e5c);
    flex-shrink: 0;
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

/* Horizontal Session Cards */
.session-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
}

.session-card {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 13px 14px;
    border-radius: 14px;
    border: 1.5px solid var(--mc-line-strong, rgba(15, 23, 26, 0.13));
    background: var(--mc-surface, #ffffff);
    text-align: left;
    font-family: inherit;
    cursor: pointer;
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease;
    -webkit-tap-highlight-color: transparent;
}

.session-card:hover:not(:disabled):not(.is-active) {
    border-color: var(--mc-brand-border, #bfe8db);
    background: var(--mc-subtle, #f5f7f6);
}

.session-card.is-active {
    border-color: var(--mc-brand, #0b6e5c);
    background: var(--mc-brand-soft, #e9f7f2);
}

.session-card.is-disabled {
    opacity: 0.56;
    cursor: not-allowed;
    background: var(--mc-subtle, #f5f7f6);
}

.session-icon {
    width: 38px;
    height: 38px;
    border-radius: 9px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.session-icon.morning {
    background: #fef3c7;
    border: 1px solid #fde68a;
    color: #b45309;
}

.session-icon.evening {
    background: #e0f2fe;
    border: 1px solid #bae6fd;
    color: #0369a1;
}

:global(html.app-dark .session-icon.morning) {
    background: rgba(245, 158, 11, 0.16);
    border-color: rgba(251, 191, 36, 0.3);
    color: #fcd34d;
}

:global(html.app-dark .session-icon.evening) {
    background: rgba(14, 165, 233, 0.16);
    border-color: rgba(56, 189, 248, 0.3);
    color: #7dd3fc;
}

.session-card__copy {
    display: flex;
    flex-direction: column;
    gap: 2px;
    flex: 1;
    min-width: 0;
}

.session-card__copy strong {
    font-size: 14px;
    font-weight: 700;
    color: var(--mc-ink, #11181c);
}

.session-card__copy span {
    font-size: 12px;
    font-weight: 500;
    color: var(--mc-ink-2, #4c5b61);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* Balanced 4-Column Token Window Grid */
.token-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 9px;
}

.token-card {
    display: flex;
    flex-direction: column;
    gap: 10px;
    padding: 11px 12px;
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

.token-card:hover:not(.is-active) {
    border-color: var(--mc-brand, #0b6e5c);
    background: var(--mc-subtle, #f5f7f6);
}

.token-card.is-active {
    border-color: var(--mc-sidebar-active-border, #08594a);
    background: var(--mc-sidebar-active-bg, #0b6e5c);
    color: var(--mc-sidebar-active-ink, #ffffff);
    box-shadow: 0 5px 14px -5px rgba(15, 23, 26, 0.34);
}

.token-card__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 6px;
}

.token-card__range {
    font-size: 14px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}

.token-card__badge {
    font-size: 11px;
    font-weight: 600;
    padding: 1px 6px;
    border-radius: 5px;
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    color: var(--mc-ink-2, #4c5b61);
    font-variant-numeric: tabular-nums;
}

.token-card.is-active .token-card__badge {
    background: color-mix(in srgb, var(--mc-sidebar-active-ink, #ffffff) 14%, transparent);
    border-color: color-mix(in srgb, var(--mc-sidebar-active-ink, #ffffff) 26%, transparent);
    color: var(--mc-sidebar-active-ink, #ffffff);
}

.token-card__bottom {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 6px;
}

.token-ticks {
    display: inline-flex;
    align-items: center;
    gap: 3px;
}

.token-tick {
    width: 10px;
    height: 4px;
    border-radius: 999px;
    background: var(--mc-line, rgba(15, 23, 26, 0.08));
}

.token-tick.is-open {
    background: color-mix(in srgb, var(--mc-brand, #0b6e5c) 45%, transparent);
}

.token-card.is-active .token-tick {
    background: color-mix(in srgb, var(--mc-sidebar-active-ink, #ffffff) 28%, transparent);
}

.token-card.is-active .token-tick.is-open {
    background: var(--mc-sidebar-active-ink, #ffffff);
}

.token-card__left {
    font-size: 11px;
    font-weight: 600;
    color: var(--mc-ink-3, #7b8a90);
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}

.token-card__left.is-low {
    color: var(--mc-warn-ink, #92400e);
}

.token-card.is-active .token-card__left {
    color: color-mix(in srgb, var(--mc-sidebar-active-ink, #ffffff) 86%, transparent);
}

.token-empty {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 14px 16px;
    border-radius: 10px;
    border: 1px dashed var(--mc-line-strong, rgba(15, 23, 26, 0.13));
    background: var(--mc-subtle, #f5f7f6);
    color: var(--mc-ink-2, #4c5b61);
    font-size: 13px;
}

/* Clean Sticky Summary Card (Zero Broken Notches) */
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
    font-size: 30px;
    font-weight: 700;
    letter-spacing: -0.03em;
    line-height: 1.12;
    font-variant-numeric: tabular-nums;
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
    animation: booking-spin 0.85s linear infinite;
}

@keyframes booking-spin {
    to {
        transform: rotate(360deg);
    }
}

/* Mobile Floating Confirm Bar */
.mobile-confirm-bar {
    display: none;
}

@media (max-width: 960px) {
    .booking-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .summary-col {
        display: none;
    }

    .mobile-status-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 4px 10px;
        border-radius: 7px;
        background: var(--mc-subtle, #f5f7f6);
        border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
        color: var(--mc-ink-2, #4c5b61);
        font-size: 12px;
        font-weight: 600;
        font-variant-numeric: tabular-nums;
    }

    .mobile-status-pill.is-ready {
        background: var(--mc-brand-soft, #e9f7f2);
        border-color: var(--mc-brand-border, #bfe8db);
        color: var(--mc-brand, #0b6e5c);
    }

    .booking-page.has-mobile-confirm-bar {
        padding-bottom: 84px;
    }

    .mobile-confirm-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        position: fixed;
        left: 12px;
        right: 12px;
        bottom: calc(
            var(--care-bottom-nav-height, 4.95rem) + 12px +
                env(safe-area-inset-bottom, 0px)
        );
        z-index: 1005;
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
        line-height: 1.05;
        flex-shrink: 0;
        font-variant-numeric: tabular-nums;
    }

    .mobile-confirm-bar__lbl {
        font-size: 9px;
        font-weight: 700;
        letter-spacing: 0.06em;
        opacity: 0.9;
    }

    .mobile-confirm-bar__badge strong {
        font-size: 13px;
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

@media (max-width: 720px) {
    .token-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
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

    .date-rail {
        grid-template-columns: repeat(auto-fit, minmax(92px, 1fr));
        gap: 8px;
    }

    .session-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}

@media (max-width: 420px) {
    .token-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
</style>
