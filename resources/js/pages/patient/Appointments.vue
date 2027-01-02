<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { useEchoPublic } from '@laravel/echo-vue';
import {
    AlertTriangle,
    Calendar,
    CalendarDays,
    CalendarPlus,
    Check,
    CheckCircle2,
    Clock,
    History,
    Info,
    Loader2,
    Lock,
    Moon,
    Pencil,
    Radio,
    Sun,
    Ticket,
    Users,
    X,
} from '@lucide/vue';
import Dialog from 'primevue/dialog';
import Message from 'primevue/message';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import {
    create as bookAppointment,
    destroy as destroyAppointment,
    update as updateAppointment,
} from '@/actions/App/Http/Controllers/Patient/PatientAppointmentController';
import AdminScroller from '@/components/AdminScroller.vue';
import InputError from '@/components/InputError.vue';
import QuickVisitReasons from '@/components/QuickVisitReasons.vue';
import { isIstSessionCutoffPassed } from '@/lib/ist';
import { liveStatus } from '@/routes/patient';

type UpcomingAppointment = {
    id: number;
    date: string | null;
    dateValue: string | null;
    number: string | null;
    sequence: number;
    patientId?: number | null;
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
    patientId?: number | null;
    patientName: string;
    type: string;
    reason: string | null;
};

type FamilyMember = {
    id: number;
    name: string;
    isSelf: boolean;
};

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

const props = defineProps<{
    upcomingAppointments: UpcomingAppointment[];
    pastAppointments: PastAppointment[];
    familyMembers?: FamilyMember[];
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
    () =>
        (page.props.errors as Record<string, string> | undefined)
            ?.appointment ?? null,
);

const activeTab = ref<'upcoming' | 'past'>('upcoming');
const selectedMemberId = ref<number | null>(null);

const familyMemberList = computed<FamilyMember[]>(
    () => props.familyMembers ?? [],
);

const selectedMember = computed<FamilyMember | null>(() => {
    if (selectedMemberId.value === null) {
        return null;
    }

    return (
        familyMemberList.value.find((m) => m.id === selectedMemberId.value) ??
        null
    );
});

const filteredUpcomingAppointments = computed<UpcomingAppointment[]>(() => {
    if (selectedMemberId.value === null) {
        return props.upcomingAppointments;
    }

    return props.upcomingAppointments.filter(
        (apt) => apt.patientId === selectedMemberId.value,
    );
});

const filteredPastAppointments = computed<PastAppointment[]>(() => {
    if (selectedMemberId.value === null) {
        return props.pastAppointments;
    }

    return props.pastAppointments.filter(
        (apt) => apt.patientId === selectedMemberId.value,
    );
});

function countForMemberInActiveTab(memberId: number | null): number {
    const list =
        activeTab.value === 'upcoming'
            ? props.upcomingAppointments
            : props.pastAppointments;

    if (memberId === null) {
        return list.length;
    }

    return list.filter((apt) => apt.patientId === memberId).length;
}

function memberInitial(name: string): string {
    return name.trim().charAt(0).toUpperCase() || '?';
}

let isPageActive = true;
let lastAppointmentsReloadAt = 0;
let echoReloadTimer: ReturnType<typeof setTimeout> | null = null;

const reloadAppointmentsData = (force = false): void => {
    if (!isPageActive || editForm.processing) {
        return;
    }

    const now = Date.now();

    if (!force && now - lastAppointmentsReloadAt < 3000) {
        return;
    }

    lastAppointmentsReloadAt = now;

    router.reload({
        only: [
            'upcomingAppointments',
            'pastAppointments',
            'dateOptions',
            'bookingEnabled',
        ],
    });
};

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
                reloadAppointmentsData(true);
            }
        }, jitterMs);
    },
);

// Edit / Reschedule Dialog State
const editDialogVisible = ref(false);
const editingVisit = ref<UpcomingAppointment | null>(null);
const nowMs = ref(Date.now());
let istTimer: ReturnType<typeof setInterval> | null = null;

const handleVisibilityChange = (): void => {
    if (document.visibilityState === 'visible') {
        nowMs.value = Date.now();
        reloadAppointmentsData();
    }
};

onMounted(() => {
    istTimer = setInterval(() => {
        nowMs.value = Date.now();
    }, 15000);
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

    document.removeEventListener('visibilitychange', handleVisibilityChange);
});

type TokenGroupOption = {
    groupStart: number;
    label: string;
    token: number;
    count: number;
    isCurrent: boolean;
};

type EditAppointmentForm = {
    appointment_date: string;
    appointment_session: string;
    appointment_number: number | null;
    reason_for_visit: string;
    appointment?: string;
};

const editForm = useForm<EditAppointmentForm>({
    appointment_date: '',
    appointment_session: '',
    appointment_number: null,
    reason_for_visit: '',
});

const editDateOptions = computed<DateOption[]>(() => {
    return props.dateOptions.map((dateOpt) => {
        const sessions = dateOpt.sessions.map((session) => {
            const cutoffPassed = isIstSessionCutoffPassed(
                dateOpt.value,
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

        const baseDateOpt: DateOption = {
            ...dateOpt,
            sessions,
            disabled: dateOpt.disabled || sessions.every((s) => s.disabled),
        };

        if (
            editingVisit.value !== null &&
            baseDateOpt.value === editingVisit.value.dateValue
        ) {
            const hasOwnOpenSession = baseDateOpt.sessions.some(
                (s) =>
                    s.value === editingVisit.value?.sessionValue && !s.closed,
            );

            if (hasOwnOpenSession) {
                return {
                    ...baseDateOpt,
                    disabled: false,
                };
            }
        }

        return baseDateOpt;
    });
});

const selectedEditDate = computed<DateOption | null>(() => {
    return (
        editDateOptions.value.find(
            (opt) => opt.value === editForm.appointment_date,
        ) ?? null
    );
});

const selectedEditDateShort = computed<string>(() => {
    if (!selectedEditDate.value) {
        return '';
    }

    return selectedEditDate.value.label
        .replace(/^[^,]+,\s*/, '')
        .replace(/\s+\d{4}$/, '');
});

const hasSlotChanged = computed<boolean>(() => {
    if (!editingVisit.value) {
        return false;
    }

    return (
        editForm.appointment_date !== editingVisit.value.dateValue ||
        editForm.appointment_session !== editingVisit.value.sessionValue ||
        editForm.appointment_number !== editingVisit.value.sequence
    );
});

const isEditingOriginalSlot = computed<boolean>(() => {
    return (
        editingVisit.value !== null &&
        editForm.appointment_date === editingVisit.value.dateValue &&
        editForm.appointment_session === editingVisit.value.sessionValue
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

const editTokenGroupOptions = computed<TokenGroupOption[]>(() => {
    const groups = new Map<number, number[]>();

    for (const token of selectedEditSession.value?.availableTokens ?? []) {
        const groupStart = Math.floor((token - 1) / 5) * 5 + 1;
        const availableTokens = groups.get(groupStart) ?? [];
        availableTokens.push(token);
        groups.set(groupStart, availableTokens);
    }

    const ownSequence = isEditingOriginalSlot.value
        ? (editingVisit.value?.sequence ?? null)
        : null;

    return [...groups.entries()].map(([groupStart, availableTokens]) => {
        const hasOwnToken =
            ownSequence !== null && availableTokens.includes(ownSequence);
        const minToken = Math.min(...availableTokens);
        const groupEnd = groupStart + 4;

        return {
            groupStart,
            label: `${groupStart}–${groupEnd}`,
            token: hasOwnToken ? (ownSequence as number) : minToken,
            count: availableTokens.length,
            isCurrent: hasOwnToken,
        };
    });
});

function syncEditTokenSelection(preferCurrent = false): void {
    const groups = editTokenGroupOptions.value;

    if (groups.length === 0) {
        editForm.appointment_number = null;

        return;
    }

    if (preferCurrent && isEditingOriginalSlot.value) {
        const ownGroup = groups.find((g) => g.isCurrent);
        editForm.appointment_number = ownGroup?.token ?? groups[0].token;

        return;
    }

    const currentToken = editForm.appointment_number;

    if (currentToken !== null && groups.some((g) => g.token === currentToken)) {
        return;
    }

    if (currentToken !== null) {
        const selectedGroupStart =
            Math.floor((currentToken - 1) / 5) * 5 + 1;
        const sameGroup = groups.find(
            (g) => g.groupStart === selectedGroupStart,
        );

        if (sameGroup) {
            editForm.appointment_number = sameGroup.token;

            return;
        }
    }

    const ownGroup = isEditingOriginalSlot.value
        ? groups.find((g) => g.isCurrent)
        : null;
    editForm.appointment_number = ownGroup?.token ?? groups[0].token;
}

watch(editTokenGroupOptions, () => {
    if (!editDialogVisible.value) {
        return;
    }

    syncEditTokenSelection(false);
});

function selectEditDate(dateOption: DateOption): void {
    if (dateOption.disabled || editForm.appointment_date === dateOption.value) {
        return;
    }

    editForm.appointment_date = dateOption.value;

    const currentSessionOpt = editSessionOptions.value.find(
        (s) => s.value === editForm.appointment_session && !s.disabled,
    );

    if (!currentSessionOpt) {
        const firstOpen = editSessionOptions.value.find((s) => !s.disabled);
        editForm.appointment_session = firstOpen?.value ?? '';
    }

    editForm.appointment_number = null;
    syncEditTokenSelection(true);
}

function selectEditSession(session: SessionOption): void {
    if (session.disabled || editForm.appointment_session === session.value) {
        return;
    }

    editForm.appointment_session = session.value;
    editForm.appointment_number = null;
    syncEditTokenSelection(true);
}

function openEditDialog(visit: UpcomingAppointment): void {
    editingVisit.value = visit;
    editForm.clearErrors();
    editForm.appointment_date =
        visit.dateValue ?? editDateOptions.value[0]?.value ?? '';
    editForm.appointment_session = visit.sessionValue;
    editForm.appointment_number = visit.sequence;
    editForm.reason_for_visit = visit.reason ?? '';
    syncEditTokenSelection(true);
    editDialogVisible.value = true;
    reloadAppointmentsData(true);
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
        onError: () => {
            reloadAppointmentsData(true);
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

function parseShortDate(
    dateLabel: string | null,
): { day: string; month: string } | null {
    if (!dateLabel) {
        return null;
    }

    const match = dateLabel
        .trim()
        .match(/^(?:[A-Za-z]+,\s*)?(\d{1,2})\s+([A-Za-z]{3})/);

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
    <div class="page-grid my-appointments-page">
        <Head title="My Appointments" />

        <header class="care-page-header">
            <div class="care-page-header__copy">
                <span class="care-page-header__eyebrow">Appointments</span>
                <h1 class="care-page-header__title">My Appointments</h1>
                <p class="care-page-header__sub">
                    View upcoming tokens, reschedule before session start, or
                    review past visits.
                </p>
            </div>
        </header>

        <Message v-if="pageError" severity="error" :closable="false">
            {{ pageError }}
        </Message>

        <!-- Single Unified Workspace Card (Zero Card-Inside-Card Clutter) -->
        <section class="appt-workspace-card">
            <div class="appt-toolbar">
                <div
                    class="appt-tabs"
                    role="tablist"
                    aria-label="Appointments"
                >
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === 'upcoming'"
                        class="appt-tab"
                        :class="{ 'is-active': activeTab === 'upcoming' }"
                        @click="activeTab = 'upcoming'"
                    >
                        <CalendarDays :size="15" aria-hidden="true" />
                        <span>Upcoming</span>
                        <span class="appt-tab__count">
                            {{ filteredUpcomingAppointments.length }}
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
                        <History :size="15" aria-hidden="true" />
                        <span>Past</span>
                        <span class="appt-tab__count">
                            {{ filteredPastAppointments.length }}
                        </span>
                    </button>
                </div>

                <span class="appt-toolbar__summary">
                    {{
                        activeTab === 'upcoming'
                            ? `${filteredUpcomingAppointments.length} scheduled`
                            : `${filteredPastAppointments.length} completed`
                    }}
                    <template v-if="selectedMember">
                        · {{ selectedMember.name }}
                    </template>
                </span>
            </div>

            <!-- Integrated Family Member Filter Strip -->
            <div
                v-if="familyMemberList.length > 1"
                class="appt-family-strip"
                aria-label="Filter appointments by family member"
            >
                <div class="family-filter-bar__label">
                    <Users :size="13" aria-hidden="true" />
                    <span>Member</span>
                </div>
                <AdminScroller
                    direction="horizontal"
                    thumb-size="sm"
                    class="family-filter-scroller"
                    content-class="family-filter-chips"
                >
                    <button
                        type="button"
                        class="family-chip"
                        :class="{ 'is-active': selectedMemberId === null }"
                        @click="
                            selectedMemberId = null;
                            ($event.currentTarget as HTMLElement)?.scrollIntoView({
                                behavior: 'smooth',
                                inline: 'nearest',
                                block: 'nearest',
                            });
                        "
                    >
                        <span
                            class="family-chip__avatar family-chip__avatar--all"
                        >
                            <Users :size="12" aria-hidden="true" />
                        </span>
                        <span class="family-chip__name">All Family</span>
                        <span class="family-chip__count">
                            {{ countForMemberInActiveTab(null) }}
                        </span>
                    </button>

                    <button
                        v-for="member in familyMemberList"
                        :key="member.id"
                        type="button"
                        class="family-chip"
                        :class="{ 'is-active': selectedMemberId === member.id }"
                        @click="
                            selectedMemberId = member.id;
                            ($event.currentTarget as HTMLElement)?.scrollIntoView({
                                behavior: 'smooth',
                                inline: 'nearest',
                                block: 'nearest',
                            });
                        "
                    >
                        <span class="family-chip__avatar">
                            {{ memberInitial(member.name) }}
                        </span>
                        <span class="family-chip__name">
                            {{ member.name }}
                            <em v-if="member.isSelf" class="family-chip__self"
                                >(Self)</em
                            >
                        </span>
                        <span class="family-chip__count">
                            {{ countForMemberInActiveTab(member.id) }}
                        </span>
                    </button>
                </AdminScroller>
            </div>

            <!-- Upcoming Tab: Hairline-Divided Rows -->
            <template v-if="activeTab === 'upcoming'">
                <div
                    v-if="filteredUpcomingAppointments.length > 0"
                    class="appt-list"
                >
                    <article
                        v-for="visit in filteredUpcomingAppointments"
                        :key="visit.id"
                        class="appt-row"
                    >
                        <div
                            class="appt-row__token"
                            :class="visit.sessionValue"
                        >
                            <span class="appt-row__token-label">TOKEN</span>
                            <strong>{{ formatToken(visit.number) }}</strong>
                        </div>

                        <div class="appt-row__body">
                            <div class="appt-row__title-row">
                                <h4>{{ visit.date }}</h4>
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
                                    <Moon v-else :size="11" aria-hidden="true" />
                                    {{ visit.session }}
                                </span>
                                <span
                                    v-if="visit.type"
                                    class="care-meta-chip"
                                >
                                    {{ visit.type }}
                                </span>
                                <span
                                    v-if="
                                        visit.patientName &&
                                        visit.patientName !== currentPatientName
                                    "
                                    class="care-meta-chip care-meta-chip--brand"
                                >
                                    For {{ visit.patientName }}
                                </span>
                            </div>

                            <p class="appt-row__meta">
                                <span
                                    v-if="visit.sessionStartLabel"
                                    class="appt-row__meta-item"
                                >
                                    <Clock :size="12" aria-hidden="true" />
                                    Starts {{ visit.sessionStartLabel }}
                                </span>
                                <span class="capitalize">{{
                                    visit.status
                                }}</span>
                            </p>

                            <p v-if="visit.reason" class="appt-row__reason">
                                {{ visit.reason }}
                            </p>
                        </div>

                        <div class="appt-row__actions">
                            <template v-if="visit.canModify">
                                <button
                                    type="button"
                                    class="appt-row-btn"
                                    @click="openEditDialog(visit)"
                                >
                                    <Pencil :size="13" aria-hidden="true" />
                                    <span>Edit</span>
                                </button>
                                <button
                                    type="button"
                                    class="appt-row-btn appt-row-btn--danger"
                                    @click="openCancelDialog(visit)"
                                >
                                    <X :size="13" aria-hidden="true" />
                                    <span>Cancel</span>
                                </button>
                            </template>
                            <span v-else class="appt-locked">
                                <Lock :size="12" aria-hidden="true" />
                                <span>Session started</span>
                            </span>
                        </div>
                    </article>
                </div>

                <div v-else class="appt-empty">
                    <span class="appt-empty__icon" aria-hidden="true">
                        <CalendarDays :size="22" />
                    </span>
                    <strong>
                        {{
                            selectedMember
                                ? `No upcoming appointments for ${selectedMember.name}`
                                : 'No upcoming appointments'
                        }}
                    </strong>
                    <p>
                        {{
                            selectedMember
                                ? 'Switch back to All Family or book a new appointment.'
                                : 'Book a morning or evening token when you need an appointment.'
                        }}
                    </p>
                    <div class="appt-empty__actions">
                        <button
                            v-if="selectedMember"
                            type="button"
                            class="appt-action-btn appt-action-btn--outline"
                            @click="selectedMemberId = null"
                        >
                            <Users :size="14" aria-hidden="true" />
                            <span>Show All Family</span>
                        </button>
                        <button
                            v-if="bookingEnabled"
                            type="button"
                            class="appt-action-btn appt-action-btn--primary"
                            @click="
                                router.visit(bookAppointment().url)
                            "
                        >
                            <CalendarPlus :size="14" aria-hidden="true" />
                            <span>Book Appointment</span>
                        </button>
                        <Link
                            v-else
                            :href="liveStatus()"
                            class="appt-action-btn appt-action-btn--outline"
                        >
                            <Radio :size="14" aria-hidden="true" />
                            <span>Check Live Queue</span>
                        </Link>
                    </div>
                </div>
            </template>

            <!-- Past Tab: Hairline-Divided Rows with Mini Calendar Date Tiles -->
            <template v-else>
                <div
                    v-if="filteredPastAppointments.length > 0"
                    class="past-list"
                >
                    <article
                        v-for="visit in filteredPastAppointments"
                        :key="visit.id"
                        class="past-row"
                    >
                        <div class="past-date-tile" aria-hidden="true">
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

                        <div class="past-row__body">
                            <div class="past-row__header">
                                <div class="past-row__title-group">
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
                                        v-if="visit.type"
                                        class="care-meta-chip"
                                    >
                                        {{ visit.type }}
                                    </span>
                                </div>
                                <span
                                    v-if="
                                        visit.patientName &&
                                        visit.patientName !== currentPatientName
                                    "
                                    class="care-meta-chip care-meta-chip--brand"
                                >
                                    For {{ visit.patientName }}
                                </span>
                            </div>

                            <p
                                class="past-row__line"
                                :class="{
                                    'past-row__line--muted': !visit.reason,
                                }"
                            >
                                {{ visit.reason || 'Appointment completed.' }}
                            </p>
                        </div>
                    </article>
                </div>

                <div v-else class="appt-empty">
                    <span class="appt-empty__icon" aria-hidden="true">
                        <History :size="22" />
                    </span>
                    <strong>
                        {{
                            selectedMember
                                ? `No past appointments for ${selectedMember.name}`
                                : 'No past appointments'
                        }}
                    </strong>
                    <p>
                        {{
                            selectedMember
                                ? 'Switch back to All Family to view completed appointments for everyone.'
                                : 'Your completed clinic appointments will appear here.'
                        }}
                    </p>
                    <button
                        v-if="selectedMember"
                        type="button"
                        class="appt-action-btn appt-action-btn--outline"
                        @click="selectedMemberId = null"
                    >
                        <Users :size="14" aria-hidden="true" />
                        <span>Show All Family</span>
                    </button>
                </div>
            </template>
        </section>

        <!-- Edit / Reschedule Appointment Dialog -->
        <Dialog
            v-model:visible="editDialogVisible"
            modal
            dismissable-mask
            :draggable="false"
            :style="{ width: '610px', maxWidth: '94vw' }"
        >
            <template #header>
                <div class="dialog-head">
                    <span class="dialog-eyebrow">Reschedule &amp; Edit</span>
                    <h3 class="dialog-title">Edit Appointment</h3>
                    <div v-if="editingVisit" class="dialog-current-pill">
                        <Ticket :size="12" aria-hidden="true" />
                        <span>
                            Current: #{{ formatToken(editingVisit.number) }} ·
                            {{ editingVisit.date }} · {{ editingVisit.session }}
                        </span>
                        <span
                            v-if="
                                editingVisit.patientName &&
                                editingVisit.patientName !== currentPatientName
                            "
                            class="dialog-current-pill__member"
                        >
                            · {{ editingVisit.patientName }}
                        </span>
                    </div>
                </div>
            </template>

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

                <!-- Select Date: Sunken Segmented Calendar Rail -->
                <div class="edit-section">
                    <span class="edit-group-label">Select Date</span>
                    <div
                        class="edit-date-rail"
                        role="radiogroup"
                        aria-label="Appointment date"
                    >
                        <button
                            v-for="option in editDateOptions"
                            :key="option.value"
                            type="button"
                            role="radio"
                            :aria-checked="
                                option.value === editForm.appointment_date
                            "
                            class="edit-date-tab"
                            :class="{
                                'is-active':
                                    option.value === editForm.appointment_date,
                                'is-disabled': option.disabled,
                            }"
                            :disabled="option.disabled"
                            @click="selectEditDate(option)"
                        >
                            <span class="edit-date-tab__copy">
                                <span class="edit-date-tab__weekday">
                                    {{ option.label.split(',')[0] }}
                                </span>
                                <strong class="edit-date-tab__day">
                                    {{
                                        option.label
                                            .replace(/^[^,]+,\s*/, '')
                                            .replace(/\s+\d{4}$/, '')
                                    }}
                                </strong>
                            </span>
                            <span
                                v-if="option.disabled"
                                class="edit-status-chip edit-status-chip--danger"
                            >
                                Closed
                            </span>
                            <span
                                v-else-if="
                                    option.value === editForm.appointment_date
                                "
                                class="edit-date-tab__dot"
                                aria-hidden="true"
                            />
                        </button>
                    </div>
                    <InputError :message="editForm.errors.appointment_date" />
                </div>

                <!-- OPD Session Cards -->
                <div class="edit-section">
                    <span class="edit-group-label">OPD Session</span>
                    <div class="edit-session-grid">
                        <button
                            v-for="session in editSessionOptions"
                            :key="session.value"
                            type="button"
                            class="edit-session-card"
                            :class="{
                                'is-active':
                                    editForm.appointment_session ===
                                    session.value,
                                'is-disabled': session.disabled,
                            }"
                            :disabled="session.disabled"
                            @click="selectEditSession(session)"
                        >
                            <span
                                class="edit-session-icon"
                                :class="session.value"
                                aria-hidden="true"
                            >
                                <Sun
                                    v-if="session.value === 'morning'"
                                    :size="16"
                                />
                                <Moon v-else :size="16" />
                            </span>

                            <span class="edit-session-card__copy">
                                <strong>{{ session.label }}</strong>
                                <span>
                                    {{
                                        session.closed
                                            ? 'Closed for today'
                                            : session.disabled
                                              ? 'All tokens booked'
                                              : `${session.remaining} open · Next #${String(session.availableTokens[0] ?? '-').padStart(2, '0')}`
                                    }}
                                </span>
                            </span>

                            <span
                                v-if="session.disabled"
                                class="edit-status-chip edit-status-chip--danger"
                            >
                                {{ session.closed ? 'Closed' : 'Full' }}
                            </span>
                            <CheckCircle2
                                v-else-if="
                                    editForm.appointment_session ===
                                    session.value
                                "
                                :size="17"
                                class="edit-select-check"
                                aria-hidden="true"
                            />
                            <span
                                v-else
                                class="edit-select-ring"
                                aria-hidden="true"
                            />
                        </button>
                    </div>
                    <InputError
                        :message="editForm.errors.appointment_session"
                    />
                </div>

                <!-- Balanced 4-Column Token Group Grid -->
                <div class="edit-section">
                    <div class="edit-section__head">
                        <span class="edit-group-label">Token Group</span>
                        <span class="edit-section__caption">
                            5 tokens per window
                        </span>
                    </div>

                    <div
                        v-if="editTokenGroupOptions.length > 0"
                        class="edit-token-grid"
                    >
                        <button
                            v-for="group in editTokenGroupOptions"
                            :key="group.label"
                            type="button"
                            class="edit-token-card"
                            :class="{
                                'is-active':
                                    editForm.appointment_number === group.token,
                            }"
                            @click="editForm.appointment_number = group.token"
                        >
                            <div class="edit-token-card__top">
                                <strong class="edit-token-card__range">
                                    {{ group.label }}
                                </strong>
                                <span class="edit-token-card__badge">
                                    #{{ formatToken(group.token) }}
                                </span>
                            </div>

                            <div class="edit-token-card__bottom">
                                <span class="token-ticks" aria-hidden="true">
                                    <span
                                        v-for="n in 5"
                                        :key="n"
                                        class="token-tick"
                                        :class="{ 'is-open': n <= group.count }"
                                    />
                                </span>
                                <small
                                    v-if="group.isCurrent"
                                    class="edit-token-card__current"
                                >
                                    Current
                                </small>
                                <small
                                    v-else
                                    class="edit-token-card__left"
                                    :class="{
                                        'is-low':
                                            group.count <= 2 &&
                                            editForm.appointment_number !==
                                                group.token,
                                    }"
                                >
                                    {{ group.count }} left
                                </small>
                            </div>
                        </button>
                    </div>
                    <div v-else class="edit-token-empty">
                        <Info :size="15" aria-hidden="true" />
                        <span>No open tokens available for this session.</span>
                    </div>
                    <InputError :message="editForm.errors.appointment_number" />
                </div>

                <!-- Reason for Appointment -->
                <div class="edit-section edit-section--divided">
                    <div class="edit-section__head">
                        <label for="edit_reason" class="edit-group-label">
                            Reason for Appointment
                        </label>
                        <span class="edit-optional-chip">Optional</span>
                    </div>
                    <QuickVisitReasons
                        v-model="editForm.reason_for_visit"
                        input-id="edit_reason"
                        variant="patient"
                        compact
                        :invalid="!!editForm.errors.reason_for_visit"
                        placeholder="Optional symptoms or reason for appointment..."
                    />
                    <InputError :message="editForm.errors.reason_for_visit" />
                </div>
            </form>

            <template #footer>
                <div class="edit-dialog-footer">
                    <div
                        v-if="editForm.appointment_number"
                        class="edit-footer-preview"
                        :class="{ 'is-changed': hasSlotChanged }"
                    >
                        <Ticket :size="13" aria-hidden="true" />
                        <span>
                            <strong>
                                #{{ formatToken(editForm.appointment_number) }}
                            </strong>
                            · {{ selectedEditDateShort || 'Date' }} ·
                            {{ selectedEditSession?.label || 'Session' }}
                        </span>
                    </div>
                    <div class="dialog-actions">
                        <button
                            type="button"
                            class="dialog-btn dialog-btn--outline"
                            :disabled="editForm.processing"
                            @click="editDialogVisible = false"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            form="edit-patient-appointment-form"
                            class="dialog-btn dialog-btn--primary"
                            :disabled="
                                editForm.processing ||
                                !editForm.appointment_number
                            "
                        >
                            <Loader2
                                v-if="editForm.processing"
                                :size="14"
                                class="dialog-spin"
                                aria-hidden="true"
                            />
                            <Check v-else :size="14" aria-hidden="true" />
                            <span>{{
                                editForm.processing
                                    ? 'Saving...'
                                    : 'Save Changes'
                            }}</span>
                        </button>
                    </div>
                </div>
            </template>
        </Dialog>

        <!-- Cancel Confirmation Dialog -->
        <Dialog
            v-model:visible="cancelDialogVisible"
            modal
            dismissable-mask
            :draggable="false"
            :style="{ width: '440px', maxWidth: '94vw' }"
        >
            <template #header>
                <div class="dialog-head dialog-head--row">
                    <span class="cancel-dialog-icon" aria-hidden="true">
                        <AlertTriangle :size="18" />
                    </span>
                    <div class="dialog-head__copy">
                        <span class="dialog-eyebrow dialog-eyebrow--danger">
                            Confirm Cancellation
                        </span>
                        <h3 class="dialog-title">Cancel Appointment</h3>
                    </div>
                </div>
            </template>

            <div class="cancel-body">
                <div v-if="cancellingVisit" class="cancel-summary-box">
                    <span class="cancel-summary-box__token">
                        <Ticket :size="13" aria-hidden="true" />
                        Token #{{ formatToken(cancellingVisit.number) }}
                    </span>
                    <span class="cancel-summary-box__meta">
                        <Calendar :size="13" aria-hidden="true" />
                        {{ cancellingVisit.date }} ·
                        {{ cancellingVisit.session }} Session
                    </span>
                </div>
                <p class="cancel-text">
                    This will release your token immediately. You can book a new
                    appointment anytime if slots remain open.
                </p>
            </div>

            <template #footer>
                <div class="dialog-actions dialog-actions--full">
                    <button
                        type="button"
                        class="dialog-btn dialog-btn--outline"
                        :disabled="isCancelling"
                        @click="cancelDialogVisible = false"
                    >
                        Keep Appointment
                    </button>
                    <button
                        type="button"
                        class="dialog-btn dialog-btn--danger"
                        :disabled="isCancelling"
                        @click="confirmCancel"
                    >
                        <Loader2
                            v-if="isCancelling"
                            :size="14"
                            class="dialog-spin"
                            aria-hidden="true"
                        />
                        <X v-else :size="14" aria-hidden="true" />
                        <span>{{
                            isCancelling ? 'Cancelling...' : 'Yes, Cancel'
                        }}</span>
                    </button>
                </div>
            </template>
        </Dialog>
    </div>
</template>

<style scoped>
.my-appointments-page {
    display: flex;
    flex-direction: column;
    gap: 20px;
    min-width: 0;
    max-width: 100%;
}

.care-page-header {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
    padding: 0;
}

.care-page-header__copy {
    display: flex;
    flex-direction: column;
    gap: 3px;
    min-width: 0;
}

.care-page-header__eyebrow {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: var(--mc-brand, #0b6e5c);
}

.care-page-header__title {
    margin: 0;
    font-size: clamp(1.48rem, 2.2vw, 1.85rem);
    font-weight: 700;
    color: var(--mc-ink, #11181c);
    letter-spacing: -0.028em;
    line-height: 1.15;
}

.care-page-header__sub {
    margin: 2px 0 0;
    font-size: 13.5px;
    color: var(--mc-ink-2, #4c5b61);
    line-height: 1.5;
}

.appt-action-btn {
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

.appt-action-btn--outline {
    background: var(--mc-surface, #ffffff);
    border-color: var(--mc-line-strong, rgba(15, 23, 26, 0.13));
    color: var(--mc-ink, #11181c);
}

.appt-action-btn--outline:hover {
    background: var(--mc-subtle, #f5f7f6);
    border-color: var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
}

.appt-action-btn--primary {
    background: var(--mc-pill-dark, #141c1f);
    border-color: var(--mc-pill-dark, #141c1f);
    color: var(--mc-pill-dark-ink, #ffffff);
}

.appt-action-btn--primary:hover:not(:disabled) {
    opacity: 0.9;
}

.appt-action-btn:disabled {
    opacity: 0.56;
    cursor: not-allowed;
    box-shadow: none;
}

/* Single Unified Workspace Card */
.appt-workspace-card {
    background-color: var(--mc-glass-bg, rgba(255, 255, 255, 0.46));
    background-image: var(--mc-glass-sheen);
    border: 1px solid var(--mc-glass-border, rgba(255, 255, 255, 0.86));
    border-radius: var(--mc-radius-card, 20px);
    box-shadow: var(--mc-glass-shadow, var(--card-shadow));
    overflow: hidden;
    min-width: 0;
}

.appt-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    padding: 16px 22px;
    border-bottom: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
}

.appt-tabs {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    padding: 4px;
    border-radius: 999px;
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
}

.appt-tab {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    height: 34px;
    padding: 0 15px;
    border: none;
    border-radius: 999px;
    background: transparent;
    color: var(--mc-ink-2, #4c5b61);
    font-family: inherit;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    white-space: nowrap;
    transition: background-color 0.15s ease, color 0.15s ease;
}

.appt-tab:hover {
    color: var(--mc-ink, #11181c);
}

.appt-tab.is-active {
    background: var(--mc-pill-dark, #141c1f);
    color: var(--mc-pill-dark-ink, #ffffff);
}

.appt-tab__count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 20px;
    height: 19px;
    padding: 0 6px;
    border-radius: 999px;
    background: var(--mc-surface, #ffffff);
    color: var(--mc-ink-2, #4c5b61);
    font-size: 11px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}

.appt-tab.is-active .appt-tab__count {
    background: rgba(255, 255, 255, 0.22);
    color: #ffffff;
}

.appt-toolbar__summary {
    font-size: 12.5px;
    font-weight: 500;
    color: var(--mc-ink-3, #7b8a90);
}

.appt-family-strip {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 11px 20px;
    background: var(--mc-subtle, #f5f7f6);
    border-bottom: 1px solid color-mix(in srgb, var(--mc-line, rgba(15, 23, 26, 0.08)) 72%, transparent);
    flex-wrap: nowrap;
    min-width: 0;
    max-width: 100%;
}

.family-filter-bar__label {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 11px;
    font-weight: 700;
    color: var(--mc-ink-3, #7b8a90);
    text-transform: uppercase;
    letter-spacing: 0.06em;
    white-space: nowrap;
    flex-shrink: 0;
}

.family-filter-scroller {
    flex: 1 1 0%;
    min-width: 0;
    width: 100%;
}

.family-filter-scroller :deep(.family-filter-chips) {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    flex-wrap: nowrap;
    padding-right: 4px;
}

.family-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 32px;
    padding: 0 10px 0 5px;
    border-radius: 8px;
    border: 1px solid var(--mc-line-strong, rgba(15, 23, 26, 0.13));
    background: var(--mc-surface, #ffffff);
    color: var(--mc-ink, #11181c);
    font-family: inherit;
    font-size: 12.5px;
    font-weight: 600;
    cursor: pointer;
    transition: border-color 0.15s ease, background-color 0.15s ease;
    white-space: nowrap;
    flex-shrink: 0;
}

.family-chip:hover {
    border-color: var(--mc-brand, #0b6e5c);
}

.family-chip.is-active {
    border-color: var(--mc-brand, #0b6e5c);
    background: var(--mc-brand-soft, #e9f7f2);
    color: var(--mc-brand, #0b6e5c);
}

.family-chip__avatar {
    width: 22px;
    height: 22px;
    border-radius: 6px;
    display: grid;
    place-items: center;
    background: var(--mc-subtle, #f5f7f6);
    color: var(--mc-ink-2, #4c5b61);
    font-size: 11px;
    font-weight: 700;
    flex-shrink: 0;
}

.family-chip.is-active .family-chip__avatar {
    background: var(--mc-brand, #0b6e5c);
    color: #ffffff;
}

.family-chip__self {
    font-style: normal;
    font-size: 11px;
    font-weight: 500;
    opacity: 0.78;
    margin-left: 2px;
}

.family-chip__count {
    min-width: 19px;
    height: 19px;
    padding: 0 5px;
    border-radius: 5px;
    background: var(--mc-subtle, #f5f7f6);
    color: var(--mc-ink-2, #4c5b61);
    font-size: 11px;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-variant-numeric: tabular-nums;
}

.family-chip.is-active .family-chip__count {
    background: var(--mc-brand, #0b6e5c);
    color: #ffffff;
}

/* Hairline-Divided Rows (Zero Nested Boxes) */
.appt-list,
.past-list {
    display: flex;
    flex-direction: column;
}

.appt-row {
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 16px 20px 16px 17px;
    border-left: 3px solid transparent;
    border-bottom: 1px solid color-mix(in srgb, var(--mc-line, rgba(15, 23, 26, 0.08)) 68%, transparent);
    transition: background-color 0.14s ease, border-left-color 0.14s ease;
}

.appt-row:last-child {
    border-bottom: none;
}

.appt-row:hover {
    background: var(--mc-subtle, #f5f7f6);
    border-left-color: var(--mc-brand, #0b6e5c);
}

.appt-row__token {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    width: 52px;
    height: 52px;
    flex-shrink: 0;
    border-radius: 10px;
    background: var(--mc-brand-soft, #e9f7f2);
    border: 1px solid var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
}

.appt-row__token.evening {
    background: var(--mc-subtle, #f5f7f6);
    border-color: var(--mc-line-strong, rgba(15, 23, 26, 0.13));
    color: var(--mc-ink, #11181c);
}

.appt-row__token-label {
    font-size: 9px;
    font-weight: 700;
    letter-spacing: 0.08em;
    opacity: 0.85;
}

.appt-row__token strong {
    font-size: 18px;
    font-weight: 700;
    line-height: 1.08;
    font-variant-numeric: tabular-nums;
}

.appt-row__body {
    min-width: 0;
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.appt-row__title-row {
    display: flex;
    align-items: center;
    gap: 7px;
    flex-wrap: wrap;
}

.appt-row__title-row h4 {
    margin: 0;
    font-size: 15px;
    font-weight: 700;
    color: var(--mc-ink, #11181c);
    letter-spacing: -0.015em;
}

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

.care-meta-chip {
    display: inline-flex;
    align-items: center;
    padding: 2px 7px;
    border-radius: 6px;
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    color: var(--mc-ink-2, #4c5b61);
    font-size: 11px;
    font-weight: 600;
    white-space: nowrap;
}

.care-meta-chip--brand {
    background: var(--mc-brand-soft, #e9f7f2);
    border-color: var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
}

.appt-row__meta {
    margin: 0;
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 4px 12px;
    font-size: 12.5px;
    color: var(--mc-ink-3, #7b8a90);
}

.appt-row__meta-item {
    display: inline-flex;
    align-items: center;
    gap: 4px;
}

.appt-row__reason {
    margin: 1px 0 0;
    font-size: 13px;
    color: var(--mc-ink-2, #4c5b61);
    line-height: 1.45;
}

.appt-row__actions {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    flex-shrink: 0;
}

.appt-row-btn {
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

.appt-row-btn:hover {
    background: var(--mc-subtle, #f5f7f6);
    border-color: var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
}

.appt-row-btn--danger {
    color: var(--mc-danger-ink, #b91c1c);
    border-color: var(--mc-danger-border, #fecaca);
}

.appt-row-btn--danger:hover {
    background: var(--mc-danger-bg, #fef2f2);
    border-color: var(--mc-danger-ink, #b91c1c);
    color: var(--mc-danger-ink, #b91c1c);
}

.appt-locked {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 5px 10px;
    border-radius: 7px;
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    color: var(--mc-ink-2, #4c5b61);
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}

/* Past Rows with Mini Calendar Date Tiles */
.past-row {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 15px 20px;
    border-bottom: 1px solid color-mix(in srgb, var(--mc-line, rgba(15, 23, 26, 0.08)) 68%, transparent);
    transition: background-color 0.14s ease;
}

.past-row:last-child {
    border-bottom: none;
}

.past-row:hover {
    background: var(--mc-subtle, #f5f7f6);
}

.past-date-tile {
    width: 44px;
    height: 44px;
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

.past-date-tile strong {
    font-size: 14.5px;
    font-weight: 700;
    color: var(--mc-ink, #11181c);
    font-variant-numeric: tabular-nums;
}

.past-date-tile span {
    font-size: 9.5px;
    font-weight: 700;
    letter-spacing: 0.04em;
    color: var(--mc-brand, #0b6e5c);
}

.past-row__body {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.past-row__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    flex-wrap: wrap;
}

.past-row__title-group {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    flex-wrap: wrap;
    font-size: 14px;
    color: var(--mc-ink, #11181c);
}

.past-row__line {
    margin: 0;
    font-size: 13px;
    color: var(--mc-ink-2, #4c5b61);
    line-height: 1.45;
}

.past-row__line--muted {
    color: var(--mc-ink-3, #7b8a90);
}

/* Empty State */
.appt-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 46px 20px;
    text-align: center;
    color: var(--mc-ink-2, #4c5b61);
}

.appt-empty__icon {
    width: 48px;
    height: 48px;
    border-radius: 12px;
    background: var(--mc-brand-soft, #e9f7f2);
    border: 1px solid var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
    display: grid;
    place-items: center;
    margin-bottom: 2px;
}

.appt-empty strong {
    font-size: 15.5px;
    font-weight: 700;
    color: var(--mc-ink, #11181c);
}

.appt-empty p {
    margin: 0;
    font-size: 13px;
    max-width: 24rem;
    line-height: 1.5;
}

.appt-empty__actions {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    flex-wrap: wrap;
    margin-top: 8px;
}

/* Option A Dialog Styles (Tokenized for Teleported PrimeVue Dialog) */
.dialog-head {
    display: flex;
    flex-direction: column;
    gap: 3px;
    min-width: 0;
}

.dialog-head--row {
    flex-direction: row;
    align-items: center;
    gap: 12px;
}

.dialog-head__copy {
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.dialog-eyebrow {
    font-size: 10.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: var(--mc-brand, #0b6e5c);
}

.dialog-eyebrow--danger {
    color: var(--mc-danger-ink, #b91c1c);
}

.dialog-title {
    margin: 0;
    font-size: 18px;
    font-weight: 700;
    color: var(--mc-ink, #11181c);
    letter-spacing: -0.02em;
    line-height: 1.2;
}

.dialog-current-pill {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    flex-wrap: wrap;
    align-self: flex-start;
    margin-top: 5px;
    padding: 4px 9px;
    border-radius: 7px;
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    color: var(--mc-ink-2, #4c5b61);
    font-size: 12px;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}

.dialog-current-pill svg {
    color: var(--mc-brand, #0b6e5c);
    flex-shrink: 0;
}

.dialog-current-pill__member {
    color: var(--mc-brand, #0b6e5c);
}

.edit-form {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.edit-section {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.edit-section--divided {
    padding-top: 14px;
    border-top: 1px solid color-mix(in srgb, var(--mc-line, rgba(15, 23, 26, 0.08)) 72%, transparent);
}

.edit-section__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}

.edit-group-label {
    font-size: 11.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--mc-ink-3, #7b8a90);
}

.edit-section__caption {
    font-size: 11.5px;
    font-weight: 500;
    color: var(--mc-ink-3, #7b8a90);
}

.edit-optional-chip {
    font-size: 11px;
    font-weight: 600;
    padding: 2px 7px;
    border-radius: 6px;
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    color: var(--mc-ink-3, #7b8a90);
}

/* Tactile Date Card Grid */
.edit-date-rail {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(100px, 1fr));
    gap: 10px;
}

.edit-date-tab {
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

.edit-date-tab:hover:not(:disabled):not(.is-active) {
    border-color: var(--mc-brand-border, #bfe8db);
    color: var(--mc-ink, #11181c);
    transform: translateY(-1px);
}

.edit-date-tab.is-active {
    background: var(--mc-brand-soft, #e9f7f2);
    border-color: var(--mc-brand, #0b6e5c);
    color: var(--mc-ink, #11181c);
    box-shadow:
        0 4px 14px -6px color-mix(in srgb, var(--mc-brand, #0b6e5c) 28%, transparent),
        0 0 0 3px color-mix(in srgb, var(--mc-brand, #0b6e5c) 12%, transparent);
}

:global(html.app-dark .edit-date-tab) {
    background: var(--mc-glass-bg-subtle, rgba(255, 255, 255, 0.045));
    border-color: var(--mc-line-strong, rgba(237, 244, 242, 0.14));
}

:global(html.app-dark .edit-date-tab.is-active) {
    background: var(--mc-brand-soft, rgba(30, 196, 165, 0.14));
    border-color: var(--mc-brand, #1ec4a5);
}

.edit-date-tab.is-disabled {
    opacity: 0.56;
    cursor: not-allowed;
}

.edit-date-tab__copy {
    display: flex;
    flex-direction: column;
    gap: 1px;
    min-width: 0;
}

.edit-date-tab__weekday {
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--mc-ink-3, #7b8a90);
}

.edit-date-tab.is-active .edit-date-tab__weekday {
    color: var(--mc-brand, #0b6e5c);
}

.edit-date-tab__day {
    font-size: 14px;
    font-weight: 700;
    color: var(--mc-ink, #11181c);
    font-variant-numeric: tabular-nums;
}

.edit-date-tab__dot {
    width: 7px;
    height: 7px;
    border-radius: 999px;
    background: var(--mc-brand, #0b6e5c);
    flex-shrink: 0;
}

.edit-status-chip {
    display: inline-flex;
    align-items: center;
    padding: 2px 7px;
    border-radius: 6px;
    font-size: 10.5px;
    font-weight: 600;
    white-space: nowrap;
    flex-shrink: 0;
}

.edit-status-chip--danger {
    background: var(--mc-danger-bg, #fef2f2);
    border: 1px solid var(--mc-danger-border, #fecaca);
    color: var(--mc-danger-ink, #b91c1c);
}

/* Horizontal Session Cards */
.edit-session-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 9px;
}

.edit-session-card {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 11px 12px;
    border-radius: 14px;
    border: 1.5px solid var(--mc-line-strong, rgba(15, 23, 26, 0.13));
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

.edit-session-card:hover:not(:disabled):not(.is-active) {
    border-color: var(--mc-brand-border, #bfe8db);
    background: var(--mc-subtle, #f5f7f6);
}

.edit-session-card.is-active {
    border-color: var(--mc-brand, #0b6e5c);
    background: var(--mc-brand-soft, #e9f7f2);
}

.edit-session-card.is-disabled {
    opacity: 0.56;
    cursor: not-allowed;
    background: var(--mc-subtle, #f5f7f6);
}

.edit-session-icon {
    width: 34px;
    height: 34px;
    border-radius: 8px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.edit-session-icon.morning {
    background: #fef3c7;
    border: 1px solid #fde68a;
    color: #b45309;
}

.edit-session-icon.evening {
    background: #e0f2fe;
    border: 1px solid #bae6fd;
    color: #0369a1;
}

:global(html.app-dark .edit-session-icon.morning) {
    background: rgba(245, 158, 11, 0.16);
    border-color: rgba(251, 191, 36, 0.3);
    color: #fcd34d;
}

:global(html.app-dark .edit-session-icon.evening) {
    background: rgba(14, 165, 233, 0.16);
    border-color: rgba(56, 189, 248, 0.3);
    color: #7dd3fc;
}

.edit-session-card__copy {
    display: flex;
    flex-direction: column;
    gap: 1px;
    flex: 1;
    min-width: 0;
}

.edit-session-card__copy strong {
    font-size: 13.5px;
    font-weight: 700;
    color: var(--mc-ink, #11181c);
}

.edit-session-card__copy span {
    font-size: 11.5px;
    font-weight: 500;
    color: var(--mc-ink-2, #4c5b61);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.edit-select-check {
    color: var(--mc-brand, #0b6e5c);
    flex-shrink: 0;
}

.edit-select-ring {
    width: 16px;
    height: 16px;
    border-radius: 50%;
    border: 1.5px solid var(--mc-line-strong, rgba(15, 23, 26, 0.13));
    background: var(--mc-surface, #ffffff);
    flex-shrink: 0;
}

/* Balanced 4-Column Token Group Grid */
.edit-token-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 8px;
    max-height: 15.5rem;
    overflow-y: auto;
    padding: 2px;
}

.edit-token-card {
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding: 9px 10px;
    border-radius: 9px;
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

.edit-token-card:hover:not(.is-active) {
    border-color: var(--mc-brand, #0b6e5c);
    background: var(--mc-subtle, #f5f7f6);
}

.edit-token-card.is-active {
    border-color: var(--mc-sidebar-active-border, #08594a);
    background: var(--mc-sidebar-active-bg, #0b6e5c);
    color: var(--mc-sidebar-active-ink, #ffffff);
    box-shadow: 0 4px 12px -4px rgba(15, 23, 26, 0.34);
}

.edit-token-card__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 4px;
}

.edit-token-card__range {
    font-size: 13px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}

.edit-token-card__badge {
    font-size: 10.5px;
    font-weight: 600;
    padding: 1px 5px;
    border-radius: 5px;
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    color: var(--mc-ink-2, #4c5b61);
    font-variant-numeric: tabular-nums;
}

.edit-token-card.is-active .edit-token-card__badge {
    background: color-mix(in srgb, var(--mc-sidebar-active-ink, #ffffff) 14%, transparent);
    border-color: color-mix(in srgb, var(--mc-sidebar-active-ink, #ffffff) 26%, transparent);
    color: var(--mc-sidebar-active-ink, #ffffff);
}

.edit-token-card__bottom {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 4px;
}

.token-ticks {
    display: inline-flex;
    align-items: center;
    gap: 2.5px;
}

.token-tick {
    width: 8px;
    height: 3.5px;
    border-radius: 999px;
    background: var(--mc-line, rgba(15, 23, 26, 0.08));
}

.token-tick.is-open {
    background: color-mix(in srgb, var(--mc-brand, #0b6e5c) 45%, transparent);
}

.edit-token-card.is-active .token-tick {
    background: color-mix(in srgb, var(--mc-sidebar-active-ink, #ffffff) 28%, transparent);
}

.edit-token-card.is-active .token-tick.is-open {
    background: var(--mc-sidebar-active-ink, #ffffff);
}

.edit-token-card__left {
    font-size: 10.5px;
    font-weight: 600;
    color: var(--mc-ink-3, #7b8a90);
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}

.edit-token-card__left.is-low {
    color: var(--mc-warn-ink, #92400e);
}

.edit-token-card__current {
    font-size: 10.5px;
    font-weight: 700;
    color: var(--mc-brand, #0b6e5c);
    white-space: nowrap;
}

.edit-token-card.is-active .edit-token-card__left,
.edit-token-card.is-active .edit-token-card__current {
    color: color-mix(in srgb, var(--mc-sidebar-active-ink, #ffffff) 88%, transparent);
}

.edit-token-empty {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 12px 14px;
    border-radius: 9px;
    border: 1px dashed var(--mc-line-strong, rgba(15, 23, 26, 0.13));
    background: var(--mc-subtle, #f5f7f6);
    color: var(--mc-ink-2, #4c5b61);
    font-size: 13px;
}

/* Edit & Cancel Dialog Footers */
.edit-dialog-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    width: 100%;
    flex-wrap: wrap;
}

.edit-footer-preview {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    border-radius: 10px;
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    color: var(--mc-ink-2, #4c5b61);
    font-size: 12px;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}

.edit-footer-preview svg {
    color: var(--mc-brand, #0b6e5c);
    flex-shrink: 0;
}

.edit-footer-preview strong {
    color: var(--mc-ink, #11181c);
}

.edit-footer-preview.is-changed {
    background: var(--mc-brand-soft, #e9f7f2);
    border-color: var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
}

.edit-footer-preview.is-changed strong {
    color: var(--mc-brand, #0b6e5c);
}

.dialog-actions {
    display: inline-flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.65rem;
    margin-left: auto;
}

.dialog-actions--full {
    width: 100%;
}

.dialog-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    height: 38px;
    padding: 0 16px;
    border-radius: 999px;
    border: 1px solid transparent;
    font-family: inherit;
    font-size: 13px;
    font-weight: 600;
    white-space: nowrap;
    cursor: pointer;
    transition:
        background-color 0.15s ease,
        border-color 0.15s ease,
        color 0.15s ease;
}

.dialog-btn:disabled {
    opacity: 0.56;
    cursor: not-allowed;
}

.dialog-btn--outline {
    background: var(--mc-surface, #ffffff);
    border-color: var(--mc-line-strong, rgba(15, 23, 26, 0.13));
    color: var(--mc-ink, #11181c);
}

.dialog-btn--outline:hover:not(:disabled) {
    background: var(--mc-subtle, #f5f7f6);
    border-color: var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
}

.dialog-btn--primary {
    background: var(--mc-sidebar-active-bg, #0b6e5c);
    border-color: var(--mc-sidebar-active-border, #08594a);
    color: var(--mc-sidebar-active-ink, #ffffff);
    box-shadow: 0 2px 8px -2px rgba(15, 23, 26, 0.22);
}

.dialog-btn--primary:hover:not(:disabled) {
    opacity: 0.9;
}

.dialog-btn--danger {
    background: #dc2626;
    border-color: #b91c1c;
    color: #ffffff;
}

.dialog-btn--danger:hover:not(:disabled) {
    background: #b91c1c;
}

.dialog-spin {
    animation: dialog-spin 0.85s linear infinite;
}

@keyframes dialog-spin {
    to {
        transform: rotate(360deg);
    }
}

/* Cancel Dialog Body */
.cancel-dialog-icon {
    width: 38px;
    height: 38px;
    border-radius: 10px;
    background: var(--mc-danger-bg, #fef2f2);
    border: 1px solid var(--mc-danger-border, #fecaca);
    color: var(--mc-danger-ink, #b91c1c);
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.cancel-body {
    display: flex;
    flex-direction: column;
    gap: 12px;
    padding-top: 2px;
}

.cancel-summary-box {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    flex-wrap: wrap;
    padding: 11px 13px;
    border-radius: 10px;
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
}

.cancel-summary-box__token {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 13px;
    font-weight: 700;
    color: var(--mc-ink, #11181c);
    font-variant-numeric: tabular-nums;
}

.cancel-summary-box__token svg,
.cancel-summary-box__meta svg {
    color: var(--mc-brand, #0b6e5c);
    flex-shrink: 0;
}

.cancel-summary-box__meta {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 12.5px;
    font-weight: 600;
    color: var(--mc-ink-2, #4c5b61);
}

.cancel-text {
    margin: 0;
    font-size: 13.5px;
    line-height: 1.55;
    color: var(--mc-ink-2, #4c5b61);
}

@media (max-width: 640px) {
    .care-page-header {
        align-items: stretch;
    }

    .appt-toolbar {
        padding: 12px 14px;
    }

    .appt-tabs {
        width: 100%;
        display: grid;
        grid-template-columns: 1fr 1fr;
    }

    .appt-toolbar__summary {
        display: none;
    }

    .appt-family-strip {
        padding: 10px 14px;
        flex-direction: column;
        align-items: stretch;
        gap: 8px;
    }

    .appt-row {
        flex-wrap: wrap;
        align-items: flex-start;
        padding: 14px;
    }

    .appt-row__actions {
        width: 100%;
        display: grid;
        grid-template-columns: 1fr 1fr;
        padding-top: 8px;
        border-top: 1px solid color-mix(in srgb, var(--mc-line, rgba(15, 23, 26, 0.08)) 60%, transparent);
    }

    .past-row {
        padding: 13px 14px;
    }

    .edit-date-rail {
        grid-template-columns: repeat(auto-fit, minmax(92px, 1fr));
        gap: 8px;
    }

    .edit-session-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .edit-token-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .edit-dialog-footer {
        flex-direction: column;
        align-items: stretch;
    }

    .edit-footer-preview {
        justify-content: center;
    }

    .dialog-actions {
        width: 100%;
        flex-direction: column-reverse;
        align-items: stretch;
        margin-left: 0;
    }

    .dialog-btn {
        width: 100%;
    }
}

@media (max-width: 420px) {
    .edit-token-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
</style>
