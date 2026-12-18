<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { useEchoPublic } from '@laravel/echo-vue';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import Message from 'primevue/message';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import {
    create as bookAppointment,
    destroy as destroyAppointment,
    update as updateAppointment,
} from '@/actions/App/Http/Controllers/Patient/PatientAppointmentController';
import InputError from '@/components/InputError.vue';
import QuickVisitReasons from '@/components/QuickVisitReasons.vue';
import { isIstSessionCutoffPassed } from '@/lib/ist';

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
        const maxToken = Math.max(...availableTokens);
        const groupEnd = groupStart + 4;

        return {
            groupStart,
            label:
                minToken === maxToken
                    ? `${minToken}`
                    : `${groupStart}-${groupEnd}`,
            token: hasOwnToken ? (ownSequence as number) : minToken,
            isCurrent: hasOwnToken,
        };
    });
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

        editForm.appointment_number = null;
    },
);

watch(
    [
        () => editForm.appointment_date,
        () => editForm.appointment_session,
        editTokenGroupOptions,
    ],
    ([, , groups]) => {
        if (!editDialogVisible.value) {
            return;
        }

        if (isEditingOriginalSlot.value && editingVisit.value) {
            const matchingGroup = groups.find(
                (g) => g.token === editForm.appointment_number,
            );

            if (!matchingGroup) {
                if (editForm.appointment_number !== null) {
                    const selectedGroupStart =
                        Math.floor((editForm.appointment_number - 1) / 5) * 5 +
                        1;
                    const sameGroup = groups.find(
                        (g) => g.groupStart === selectedGroupStart,
                    );

                    if (sameGroup) {
                        editForm.appointment_number = sameGroup.token;

                        return;
                    }
                }

                const ownGroup = groups.find((g) => g.isCurrent);
                editForm.appointment_number =
                    ownGroup?.token ?? groups[0]?.token ?? null;
            }

            return;
        }

        const stillValid = groups.some(
            (g) => g.token === editForm.appointment_number,
        );

        if (!stillValid) {
            if (editForm.appointment_number !== null) {
                const selectedGroupStart =
                    Math.floor((editForm.appointment_number - 1) / 5) * 5 + 1;
                const sameGroup = groups.find(
                    (g) => g.groupStart === selectedGroupStart,
                );

                if (sameGroup) {
                    editForm.appointment_number = sameGroup.token;

                    return;
                }
            }

            editForm.appointment_number = groups[0]?.token ?? null;
        }
    },
);

function selectEditSession(sessionValue: string): void {
    if (editForm.appointment_session === sessionValue) {
        return;
    }

    editForm.appointment_session = sessionValue;
    // Reset token so watcher assigns the first available group token (or current token if back on original slot)
    editForm.appointment_number = null;
}

function openEditDialog(visit: UpcomingAppointment): void {
    editingVisit.value = visit;
    editForm.clearErrors();
    editForm.appointment_date =
        visit.dateValue ?? editDateOptions.value[0]?.value ?? '';
    editForm.appointment_session = visit.sessionValue;
    editForm.appointment_number = visit.sequence;
    editForm.reason_for_visit = visit.reason ?? '';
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
</script>

<template>
    <div class="page-grid my-appointments-page">
        <Head title="My Appointments" />

        <header class="care-page-header">
            <h1 class="care-page-header__title">My Appointments</h1>
        </header>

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
                    <i class="pi pi-history"></i>
                    <span>Past</span>
                    <span class="appt-tab__count">
                        {{ filteredPastAppointments.length }}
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

        <!-- Family Member / Dependent Filter Bar -->
        <section
            v-if="familyMemberList.length > 1"
            class="page-card family-filter-bar"
            aria-label="Filter appointments by family member"
        >
            <div class="family-filter-bar__label">
                <i class="pi pi-users"></i>
                <span>Filter by member</span>
            </div>
            <div class="family-filter-chips">
                <button
                    type="button"
                    class="family-chip"
                    :class="{ 'is-active': selectedMemberId === null }"
                    @click="selectedMemberId = null"
                >
                    <span class="family-chip__avatar family-chip__avatar--all">
                        <i class="pi pi-users"></i>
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
                    @click="selectedMemberId = member.id"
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
            </div>
        </section>

        <Message v-if="pageError" severity="error" :closable="false">
            {{ pageError }}
        </Message>

        <!-- Upcoming Tab -->
        <section v-if="activeTab === 'upcoming'" class="page-card appt-panel">
            <div
                v-if="filteredUpcomingAppointments.length > 0"
                class="appt-list"
            >
                <article
                    v-for="visit in filteredUpcomingAppointments"
                    :key="visit.id"
                    class="appt-card"
                >
                    <div class="appt-card__token" :class="visit.sessionValue">
                        <span class="appt-card__token-label">TOKEN</span>
                        <strong>{{ formatToken(visit.number) }}</strong>
                    </div>

                    <div class="appt-card__body">
                        <div class="appt-card__title-row">
                            <h4>{{ visit.date }}</h4>
                            <Tag
                                :value="visit.session"
                                :severity="
                                    visit.session === 'Morning'
                                        ? 'warn'
                                        : 'info'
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
                                icon="pi pi-times"
                                severity="danger"
                                outlined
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
                    <Button
                        v-if="selectedMember"
                        label="Show All Family"
                        icon="pi pi-users"
                        severity="secondary"
                        outlined
                        size="small"
                        class="appt-btn"
                        @click="selectedMemberId = null"
                    />
                    <Button
                        v-if="bookingEnabled"
                        label="Book Appointment"
                        icon="pi pi-calendar-plus"
                        size="small"
                        class="appt-btn"
                        @click="router.visit(bookAppointment().url)"
                    />
                </div>
            </div>
        </section>

        <!-- Past Tab -->
        <section v-else class="page-card appt-panel">
            <div v-if="filteredPastAppointments.length > 0" class="past-list">
                <article
                    v-for="visit in filteredPastAppointments"
                    :key="visit.id"
                    class="past-card"
                >
                    <div class="past-card__header">
                        <div class="past-card__title-group">
                            <strong>{{ visit.date }}</strong>
                            <Tag
                                :value="visit.session"
                                :severity="
                                    visit.session === 'Morning'
                                        ? 'warn'
                                        : 'info'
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
                        <p v-if="visit.reason" class="past-card__line">
                            {{ visit.reason }}
                        </p>
                        <p
                            v-else
                            class="past-card__line past-card__line--muted"
                        >
                            Appointment completed.
                        </p>
                    </div>
                </article>
            </div>

            <div v-else class="appt-empty">
                <i class="pi pi-history"></i>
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
                <Button
                    v-if="selectedMember"
                    label="Show All Family"
                    icon="pi pi-users"
                    severity="secondary"
                    outlined
                    size="small"
                    class="appt-btn mt-2"
                    @click="selectedMemberId = null"
                />
            </div>
        </section>

        <!-- Edit / Reschedule Appointment Dialog -->
        <Dialog
            v-model:visible="editDialogVisible"
            modal
            dismissable-mask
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
                            :options="editDateOptions"
                            option-label="label"
                            option-value="value"
                            option-disabled="disabled"
                            placeholder="Select date"
                            fluid
                            :invalid="!!editForm.errors.appointment_date"
                            @update:model-value="
                                editForm.appointment_number = null
                            "
                        />
                        <InputError
                            :message="editForm.errors.appointment_date"
                        />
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
                            @click="selectEditSession(session.value)"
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
                    <InputError
                        :message="editForm.errors.appointment_session"
                    />
                </div>

                <div class="field">
                    <label class="field-label">
                        Token Group <span class="required">*</span>
                    </label>
                    <div
                        v-if="editTokenGroupOptions.length > 0"
                        class="edit-token-grid"
                    >
                        <button
                            v-for="group in editTokenGroupOptions"
                            :key="group.label"
                            type="button"
                            class="edit-token-pill"
                            :class="{
                                'is-active':
                                    editForm.appointment_number === group.token,
                            }"
                            @click="editForm.appointment_number = group.token"
                        >
                            <span class="edit-token-pill__range">
                                {{ group.label }}
                            </span>
                            <small class="edit-token-pill__meta">
                                #{{ formatToken(group.token)
                                }}{{ group.isCurrent ? ' (Current)' : '' }}
                            </small>
                        </button>
                    </div>
                    <p v-else class="edit-empty-note">
                        No tokens available for this session.
                    </p>
                    <InputError :message="editForm.errors.appointment_number" />
                </div>

                <div class="field">
                    <label for="edit_reason" class="field-label">
                        Reason for Appointment
                        <span class="optional-label">(Optional)</span>
                    </label>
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
                <div class="dialog-actions">
                    <Button
                        type="button"
                        label="Cancel"
                        severity="secondary"
                        outlined
                        class="appt-btn"
                        :disabled="editForm.processing"
                        @click="editDialogVisible = false"
                    />
                    <Button
                        type="submit"
                        form="edit-patient-appointment-form"
                        label="Save Changes"
                        icon="pi pi-check"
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
            dismissable-mask
            header="Cancel Appointment"
            :style="{ width: '420px', maxWidth: '95vw' }"
        >
            <p class="cancel-text">
                Are you sure you want to cancel your
                <strong>{{ cancellingVisit?.session }}</strong> appointment
                (<strong
                    >Token #{{
                        formatToken(cancellingVisit?.number ?? null)
                    }}</strong
                >) on <strong>{{ cancellingVisit?.date }}</strong
                >?
            </p>

            <template #footer>
                <div class="dialog-actions">
                    <Button
                        type="button"
                        label="Keep Appointment"
                        severity="secondary"
                        outlined
                        class="appt-btn"
                        :disabled="isCancelling"
                        @click="cancelDialogVisible = false"
                    />
                    <Button
                        type="button"
                        label="Yes, Cancel"
                        icon="pi pi-times"
                        severity="danger"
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
    grid-template-columns: minmax(0, 1fr);
    min-width: 0;
    max-width: 100%;
}

.appt-btn {
    width: auto !important;
    white-space: nowrap;
    min-height: 2.6rem !important;
    font-size: 0.88rem !important;
    font-weight: 700 !important;
    border-radius: 11px !important;
}

.appt-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.9rem;
    flex-wrap: wrap;
    padding: 0.9rem 1.1rem;
}

.appt-tabs {
    display: inline-flex;
    align-items: center;
    gap: 0.28rem;
    padding: 0.28rem;
    border-radius: 12px;
    background: var(--surface-ground);
    border: 1px solid var(--surface-border);
}

.appt-tab {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    min-height: 2.65rem;
    padding: 0.45rem 0.95rem;
    border: none;
    border-radius: 10px;
    background: transparent;
    color: #435751;
    font-family: inherit;
    font-size: 0.92rem;
    font-weight: 800;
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
    min-width: 1.45rem;
    height: 1.45rem;
    padding: 0 0.38rem;
    border-radius: 9999px;
    background: var(--surface-100);
    font-size: 0.74rem;
    font-weight: 800;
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
    gap: 1rem;
    padding: 1.05rem 1.15rem;
    border: 1px solid var(--surface-border);
    border-radius: 14px;
    background: var(--surface-card);
}

.appt-card__token {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    width: 3.55rem;
    height: 3.55rem;
    flex-shrink: 0;
    border-radius: 12px;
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
    font-size: 0.66rem;
    font-weight: 800;
    letter-spacing: 0.06em;
    opacity: 0.9;
}

.appt-card__token strong {
    font-size: 1.2rem;
    font-weight: 900;
    line-height: 1.05;
    font-variant-numeric: tabular-nums;
}

.appt-card__body {
    min-width: 0;
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}

.appt-card__title-row {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.appt-card__title-row h4 {
    margin: 0;
    font-size: 1.02rem;
    font-weight: 800;
    color: #13221e;
}

.appt-tag {
    font-size: 0.75rem !important;
    padding: 0.16rem 0.52rem !important;
}

.appt-card__meta {
    margin: 0;
    font-size: 0.84rem;
    color: #435751;
    line-height: 1.45;
}

.appt-card__reason {
    margin: 0.12rem 0 0;
    font-size: 0.88rem;
    color: #1e293b;
    line-height: 1.45;
}

.appt-card__actions {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    flex-shrink: 0;
}

.appt-locked {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.4rem 0.72rem;
    border-radius: 10px;
    background: var(--surface-100);
    color: #475569;
    font-size: 0.82rem;
    font-weight: 700;
    white-space: nowrap;
}

/* Past Cards */
.past-card {
    padding: 1rem 1.15rem;
    border: 1px solid var(--surface-border);
    border-radius: 14px;
    background: var(--surface-ground);
    display: flex;
    flex-direction: column;
    gap: 0.55rem;
}

.past-card__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.55rem;
    flex-wrap: wrap;
}

.past-card__title-group {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
    font-size: 1rem;
}

.past-card__patient {
    font-size: 0.82rem;
    font-weight: 700;
    color: #0f766e;
}

.past-card__details {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
}

.past-card__line {
    margin: 0;
    font-size: 0.88rem;
    color: #1e293b;
    line-height: 1.48;
}

.past-card__line span {
    font-weight: 800;
    color: #13221e;
}

.past-card__line--muted {
    color: #475569;
}

/* Empty State */
.appt-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.55rem;
    padding: 2.2rem 1.15rem;
    text-align: center;
    color: #435751;
}

.appt-empty i {
    font-size: 1.65rem;
    opacity: 0.7;
}

.appt-empty strong {
    font-size: 1.06rem;
    color: #13221e;
}

.appt-empty p {
    margin: 0;
    font-size: 0.9rem;
    line-height: 1.48;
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
    font-size: 0.86rem;
    font-weight: 800;
    color: #13221e;
}

.optional-label {
    margin-left: 0.3rem;
    font-size: 0.76rem;
    font-weight: 600;
    color: #5b716a;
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
    background: color-mix(
        in srgb,
        var(--p-primary-500) 8%,
        var(--surface-card)
    );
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
    grid-template-columns: repeat(auto-fill, minmax(5.6rem, 1fr));
    gap: 0.5rem;
    max-height: 11rem;
    overflow-y: auto;
    padding: 0.15rem;
}

.edit-token-pill {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.16rem;
    padding: 0.6rem 0.5rem;
    border-radius: 10px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-color);
    font-family: inherit;
    font-size: 0.88rem;
    font-weight: 700;
    cursor: pointer;
    font-variant-numeric: tabular-nums;
}

.edit-token-pill__range {
    font-size: 0.92rem;
    font-weight: 800;
}

.edit-token-pill__meta {
    font-size: 0.74rem;
    font-weight: 600;
    opacity: 0.86;
}

.edit-token-pill.is-active {
    border-color: var(--p-primary-500);
    background: var(--p-primary-500);
    color: #ffffff;
}

.edit-token-pill.is-active .edit-token-pill__meta {
    opacity: 0.96;
}

.edit-empty-note {
    margin: 0;
    font-size: 0.86rem;
    color: #435751;
}

.cancel-text {
    margin: 0;
    font-size: 0.94rem;
    line-height: 1.55;
    color: #1e293b;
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
        padding: 0.45rem 0.65rem;
        font-size: 0.84rem;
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

.family-filter-bar {
    display: flex;
    align-items: center;
    gap: 0.85rem;
    padding: 0.75rem 1rem !important;
    flex-wrap: wrap;
    min-width: 0;
    max-width: 100%;
    box-sizing: border-box;
}

.family-filter-bar__label {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    font-size: 0.8rem;
    font-weight: 800;
    color: #435751;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    white-space: nowrap;
}

.family-filter-chips {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
    flex: 1;
    min-width: 0;
}

.family-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    min-height: 2.35rem;
    padding: 0.3rem 0.72rem 0.3rem 0.38rem;
    border-radius: 999px;
    border: 1.5px solid var(--surface-border);
    background: var(--surface-card);
    color: #13221e;
    font-family: inherit;
    font-size: 0.84rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.15s ease;
    white-space: nowrap;
    flex-shrink: 0;
}

.family-chip:hover {
    border-color: color-mix(
        in srgb,
        var(--p-primary-500) 45%,
        var(--surface-border)
    );
    background: color-mix(
        in srgb,
        var(--p-primary-500) 4%,
        var(--surface-card)
    );
}

.family-chip.is-active {
    border-color: var(--p-primary-500);
    background: color-mix(
        in srgb,
        var(--p-primary-500) 10%,
        var(--surface-card)
    );
    color: var(--p-primary-700);
}

.family-chip__avatar {
    width: 1.5rem;
    height: 1.5rem;
    border-radius: 999px;
    display: grid;
    place-items: center;
    background: var(--surface-100);
    color: #435751;
    font-size: 0.74rem;
    font-weight: 800;
    flex-shrink: 0;
}

.family-chip.is-active .family-chip__avatar {
    background: var(--p-primary-500);
    color: #ffffff;
}

.family-chip__self {
    font-style: normal;
    font-size: 0.76rem;
    font-weight: 600;
    opacity: 0.82;
    margin-left: 0.12rem;
}

.family-chip__count {
    min-width: 1.35rem;
    height: 1.35rem;
    padding: 0 0.36rem;
    border-radius: 999px;
    background: var(--surface-100);
    color: #334155;
    font-size: 0.74rem;
    font-weight: 800;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-variant-numeric: tabular-nums;
}

.family-chip.is-active .family-chip__count {
    background: var(--p-primary-500);
    color: #ffffff;
}

.appt-empty__actions {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    flex-wrap: wrap;
    margin-top: 0.5rem;
}

@media (max-width: 640px) {
    .family-filter-bar {
        flex-direction: column;
        flex-wrap: nowrap;
        align-items: stretch;
        gap: 0.55rem;
    }

    .family-filter-chips {
        flex: 0 0 auto;
        width: 100%;
        min-width: 0;
        flex-wrap: nowrap;
        overflow-x: auto;
        overflow-y: hidden;
        padding-bottom: 0.25rem;
        -webkit-overflow-scrolling: touch;
    }
}

.my-appointments-page :deep(.page-card) {
    border-radius: 20px !important;
    border: 1px solid #e2ece7 !important;
    box-shadow: 0 4px 18px rgba(15, 45, 38, 0.04) !important;
}

.care-page-header {
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
    padding: 0.15rem 0.1rem 0;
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
    line-height: 1.45;
    color: #435751;
}

@media (max-width: 640px) {
    .care-page-header__title {
        font-size: 1.46rem;
    }
}

@media (min-width: 901px) {
    .past-list {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.9rem;
    }
}
</style>
