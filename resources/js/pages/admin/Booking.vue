<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { useEchoPublic } from '@laravel/echo-vue';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import InputText from 'primevue/inputtext';
import Tag from 'primevue/tag';
import { useToast } from 'primevue/usetoast';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import {
    toggleHold as toggleHoldAction,
} from '@/actions/App/Http/Controllers/Admin/CurrentAppointmentController';
import AppointmentDetailsDialog from '@/components/AppointmentDetailsDialog.vue';
import { useAdminHeaderTeleport } from '@/composables/useAdminHeaderTeleport';
import http, { pushToast } from '@/lib/http';
import { booking, dashboard } from '@/routes';
import {
    book as bookAppointmentRoute,
    destroy as destroyAppointmentRoute,
} from '@/routes/admin/appointments';

type Session = 'Morning' | 'Evening';

const SESSIONS: readonly Session[] = ['Morning', 'Evening'];

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Current Appointments', href: booking() },
        ],
    },
});

type AppointmentDetails = {
    associatedComplaint: string | null;
    chiefComplaint: string | null;
    presentingComplaint: string | null;
    medicalHistory: string | null;
    paternalFamilyHistory: string | null;
    maternalFamilyHistory: string | null;
    vaccinationHistory: string | null;
    addictionHistory: string | null;
    dietaryHabits: string | null;
    occupation: string | null;
    childrenCount: number | null;
    currentMedications: string | null;
    appetite: string | null;
    thirst: string | null;
    sleepPattern: string | null;
    urination: string | null;
    bowelMovements: string | null;
    physicalExamination: string | null;
    personalityNotes: string | null;
    temperament: string | null;
    anxietyNotes: string | null;
    fearNotes: string | null;
    generalNature: string | null;
    dreamNotes: string | null;
    desires: string | null;
    cravings: string | null;
    followUpDate: string | null;
    prescriptionDays: number | null;
    medicationInstructions: string | null;
    diagnosisNotes: string | null;
    treatmentNotes: string | null;
};

type EditableAppointment = {
    purpose_of_appointment: string | null;
    chief_complaint: string | null;
    present_complaint: string | null;
    associated_complaint: string | null;
    past_history: string | null;
    family_history_father_side: string | null;
    family_history_mother_side: string | null;
    history_of_vaccination: string | null;
    addiction: string | null;
    diet: string | null;
    occupation: string | null;
    number_of_children: string | null;
    medicine_taking: string | null;
    appetite: string | null;
    thirst: string | null;
    sleep: string | null;
    urine: string | null;
    stool: string | null;
    pysical_examination: string | null;
    as_a_person: string | null;
    nature_of_person: string | null;
    anxiety: string | null;
    fear: string | null;
    nature: string | null;
    dreams: string | null;
    desire: string | null;
    craving: string | null;
    diagnosis: string | null;
    treatment: string | null;
    medication_instructions: string | null;
    follow_up_day: string | null;
    days_prescription: number | null;
    amount: string | null;
    medicines: any[] | null;
};

type AppointmentHistoryItem = {
    id: number;
    appointmentDate: string;
    appointmentDateLabel: string;
    appointmentType: string;
    session: string;
    status: string;
    editable: EditableAppointment;
};

type AppointmentCard = {
    id: number;
    history: AppointmentHistoryItem[];
    appointmentDate: string;
    appointmentNumber: string | null;
    appointmentSequence: number;
    appointmentType: string;
    isNewPatient?: boolean;
    amount: string | null;
    patientName: string;
    patientNumber: string | null;
    patientId?: number | null;
    familyGroupId?: number | null;
    gender: string | null;
    maritalStatus?: string | null;
    age: number | null;
    dateOfBirth?: string | null;
    address?: string | null;
    phone: string | null;
    email: string | null;
    city: string | null;
    session: Session;
    onHold: boolean;
    holdOrder: number | null;
    queueStatus: 'running' | 'pending' | 'on_hold' | 'complete';
    status: string;
    reasonForVisit: string | null;
    details: AppointmentDetails;
    editable: EditableAppointment;
};

type Summary = {
    total: number;
    running: number;
    pending: number;
    onHold: number;
    complete: number;
};

const props = defineProps<{
    appointmentDate: string;
    today: string;
    currentSession?: Session;
    appointments: AppointmentCard[];
    currentAppointmentIds: Record<string, number | null>;
    summary: Summary;
}>();

function defaultSession(): Session {
    if (props.currentSession === 'Morning' || props.currentSession === 'Evening') {
        return props.currentSession;
    }

    return (
        SESSIONS.find((session) =>
            props.appointments.some(
                (appointment) => appointment.session === session,
            ),
        ) ?? 'Morning'
    );
}

const canTeleportActions = useAdminHeaderTeleport();
let isPageActive = true;

onBeforeUnmount(() => {
    isPageActive = false;
});

const activeSession = ref<Session>(defaultSession());

watch(
    () => props.currentSession,
    (newSession) => {
        if (newSession === 'Morning' || newSession === 'Evening') {
            activeSession.value = newSession;
        }
    },
);
const searchQuery = ref('');

const localAppointments = ref<AppointmentCard[]>(
    props.appointments.map((appointment) => ({ ...appointment })),
);

const sessionOptions = computed(() =>
    SESSIONS.map((session) => ({
        value: session,
        icon: session === 'Morning' ? 'pi pi-sun' : 'pi pi-moon',
        count: localAppointments.value.filter(
            (appointment) =>
                appointment.session === session &&
                appointment.queueStatus !== 'complete',
        ).length,
    })),
);

const sessionAppointments = computed<AppointmentCard[]>(() =>
    localAppointments.value.filter(
        (appointment) => appointment.session === activeSession.value,
    ),
);

function matchesSearch(appointment: AppointmentCard): boolean {
    const q = searchQuery.value.trim().toLowerCase();

    if (!q) {
        return true;
    }

    return (
        appointment.patientName.toLowerCase().includes(q) ||
        formatToken(appointment.appointmentSequence).includes(q) ||
        String(appointment.appointmentSequence).includes(q) ||
        (appointment.phone ?? '').toLowerCase().includes(q) ||
        (appointment.reasonForVisit ?? '').toLowerCase().includes(q)
    );
}

const queueAppointments = computed<AppointmentCard[]>(() =>
    sessionAppointments.value.filter(
        (appointment) =>
            !appointment.onHold &&
            appointment.queueStatus !== 'complete' &&
            matchesSearch(appointment),
    ),
);

const waitingAppointments = computed<AppointmentCard[]>(() =>
    queueAppointments.value.filter(
        (appointment) => appointment.id !== currentAppointment.value?.id,
    ),
);

const heldAppointments = computed<AppointmentCard[]>(() =>
    sessionAppointments.value
        .filter(
            (appointment) =>
                appointment.onHold &&
                appointment.queueStatus !== 'complete' &&
                matchesSearch(appointment),
        )
        .slice()
        .sort((a, b) => (a.holdOrder ?? 0) - (b.holdOrder ?? 0)),
);

const selectedAppointmentId = ref<number | null>(null);
const detailDialogVisible = ref(false);

const currentAppointment = computed<AppointmentCard | null>(() => {
    const activeInSession = sessionAppointments.value.filter(
        (appointment) =>
            !appointment.onHold && appointment.queueStatus !== 'complete',
    );

    const currentId = props.currentAppointmentIds[activeSession.value] ?? null;

    if (currentId !== null) {
        const matched = activeInSession.find(
            (appointment) => appointment.id === currentId,
        );

        if (matched) {
            return matched;
        }
    }

    return activeInSession[0] ?? null;
});

watch(
    () => props.appointments,
    (appointments) => {
        localAppointments.value = appointments.map((appointment) => ({
            ...appointment,
        }));

        if (!appointments.some((a) => a.session === activeSession.value)) {
            activeSession.value = defaultSession();
        }

        if (
            selectedAppointmentId.value !== null &&
            !appointments.some((a) => a.id === selectedAppointmentId.value)
        ) {
            selectedAppointmentId.value = null;
            detailDialogVisible.value = false;
        }
    },
    { deep: true }
);

const selectedAppointment = computed<AppointmentCard | null>(() => {
    if (selectedAppointmentId.value === null) {
        return currentAppointment.value;
    }

    return (
        localAppointments.value.find(
            (appointment) => appointment.id === selectedAppointmentId.value,
        ) ?? currentAppointment.value
    );
});

function parseDate(value: string): Date {
    const [year, month, day] = value.split('-').map(Number);

    return new Date(year, month - 1, day);
}

const appointmentDateLabel = computed(() =>
    new Intl.DateTimeFormat('en-US', {
        day: 'numeric',
        month: 'long',
        weekday: 'long',
    }).format(parseDate(props.appointmentDate)),
);

const toast = useToast();

const summaryCards = computed(() => [
    {
        label: 'Total',
        value: props.summary.total,
        dot: '#0f766e',
    },
    {
        label: 'Waiting',
        value: props.summary.pending,
        dot: '#f59e0b',
    },
    {
        label: 'On Hold',
        value: props.summary.onHold,
        dot: '#ef4444',
    },
    {
        label: 'Done',
        value: props.summary.complete,
        dot: '#22c55e',
    },
]);

const openDetails = (appointment: AppointmentCard): void => {
    selectedAppointmentId.value = appointment.id;
    detailDialogVisible.value = true;
};

const deleteDialogVisible = ref(false);
const deletingAppointment = ref<AppointmentCard | null>(null);
const isDeleting = ref(false);

const openDeleteDialog = (appointment: AppointmentCard): void => {
    deletingAppointment.value = appointment;
    deleteDialogVisible.value = true;
};

const confirmDelete = (): void => {
    if (!deletingAppointment.value) {
        return;
    }

    isDeleting.value = true;
    router.delete(destroyAppointmentRoute(deletingAppointment.value.id).url, {
        preserveScroll: true,
        onFinish: () => {
            isDeleting.value = false;
            deleteDialogVisible.value = false;
            deletingAppointment.value = null;
        },
    });
};

const toggleHold = async (appointment: AppointmentCard): Promise<void> => {
    const nextOnHold = !appointment.onHold;
    const targetFamilyGroupId = appointment.familyGroupId ?? null;

    // Optimistic Update: toggle the clicked appointment and any active same-session family members
    const affectedLocalApps = localAppointments.value.filter((candidate) => {
        if (candidate.id === appointment.id) {
            return true;
        }

        return (
            targetFamilyGroupId !== null &&
            candidate.familyGroupId === targetFamilyGroupId &&
            candidate.session === appointment.session &&
            candidate.queueStatus !== 'complete' &&
            candidate.onHold !== nextOnHold
        );
    });

    const snapshots = affectedLocalApps.map((item) => ({
        item,
        onHold: item.onHold,
        holdOrder: item.holdOrder,
    }));

    let nextHoldOrder =
        heldAppointments.value.length > 0
            ? Math.max(...heldAppointments.value.map((h) => h.holdOrder ?? 0))
            : 0;

    affectedLocalApps.forEach((item) => {
        item.onHold = nextOnHold;

        if (nextOnHold) {
            nextHoldOrder += 1;
            item.holdOrder = nextHoldOrder;
        } else {
            item.holdOrder = null;
        }
    });

    try {
        const { data } = await http.patch(
            toggleHoldAction(appointment.id).url,
            {
                on_hold: nextOnHold,
            },
        );

        pushToast(toast, data.toast);
        router.reload({
            only: ['appointments', 'summary', 'currentAppointmentIds'],
        });
    } catch {
        // Rollback local state if request fails
        snapshots.forEach(({ item, onHold, holdOrder }) => {
            item.onHold = onHold;
            item.holdOrder = holdOrder;
        });
        pushToast(toast, {
            type: 'error',
            message: 'Could not update hold status. Please try again.',
        });
    }
};

function formatToken(sequence: number): string {
    return sequence.toString().padStart(2, '0');
}

function patientMetaLine(appointment: AppointmentCard): string {
    return [
        appointment.age !== null ? `${appointment.age}y` : null,
        appointment.gender,
        appointment.maritalStatus,
    ]
        .filter(Boolean)
        .join(' · ');
}

function onDialogSaved(): void {
    router.reload({
        only: ['appointments', 'summary', 'currentAppointmentIds'],
    });
}

useEchoPublic('live-queue', 'QueueUpdated', () => {
    if (!isPageActive) {
        return;
    }

    router.reload({
        only: ['appointments', 'summary', 'currentAppointmentIds'],
    });
});
</script>

<template>
    <div class="page-grid appointment-desk">
        <Head title="Booking Desk" />

        <Teleport v-if="canTeleportActions" to="#admin-header-actions">
            <div class="header-action-group">
                <Button
                    label="Book Appointment"
                    icon="pi pi-plus"
                    size="small"
                    class="desk-header-btn"
                    @click="router.visit(bookAppointmentRoute().url)"
                />
            </div>
        </Teleport>

        <!-- Top Bar: Date + Session Switcher + Compact KPI Strip -->
        <section class="desk-bar page-card">
            <div class="desk-bar__left">
                <div class="desk-date-chip">
                    <span class="desk-date-chip__icon">
                        <i class="pi pi-calendar"></i>
                    </span>
                    <span class="desk-date-chip__text">{{ appointmentDateLabel }}</span>
                </div>

                <div class="desk-session-tabs" role="tablist" aria-label="Session">
                    <button
                        v-for="opt in sessionOptions"
                        :key="opt.value"
                        type="button"
                        role="tab"
                        :aria-selected="activeSession === opt.value"
                        class="desk-session-tab"
                        :class="{ 'is-active': activeSession === opt.value }"
                        @click="activeSession = opt.value"
                    >
                        <i :class="opt.icon"></i>
                        <span>{{ opt.value }}</span>
                        <span class="desk-session-tab__count">{{ opt.count }}</span>
                    </button>
                </div>
            </div>

            <div class="desk-kpis">
                <div
                    v-for="card in summaryCards"
                    :key="card.label"
                    class="desk-kpi"
                >
                    <span class="desk-kpi__dot" :style="{ backgroundColor: card.dot }"></span>
                    <span class="desk-kpi__value">{{ card.value }}</span>
                    <span class="desk-kpi__label">{{ card.label }}</span>
                </div>
            </div>
        </section>

        <!-- Main 2-Column Workspace -->
        <section class="desk-grid">
            <div class="desk-primary">
                <!-- Now Consulting Spotlight (only when there is an active running case & not filtered out) -->
                <article
                    v-if="currentAppointment && matchesSearch(currentAppointment)"
                    class="page-card spotlight-card"
                    @click="openDetails(currentAppointment)"
                >
                    <div class="spotlight-card__header">
                        <div class="spotlight-status">
                            <span class="pulse-ring">
                                <span class="pulse-ring__dot"></span>
                            </span>
                            <span>Now Consulting</span>
                        </div>

                        <div class="spotlight-badges">
                            <Tag
                                v-if="currentAppointment.isNewPatient"
                                value="New"
                                severity="info"
                                class="desk-tag"
                            />
                            <Tag
                                v-else-if="
                                    currentAppointment.appointmentType.toLowerCase() !==
                                    'new'
                                "
                                :value="currentAppointment.appointmentType"
                                severity="secondary"
                                class="desk-tag"
                            />
                        </div>
                    </div>

                    <div class="spotlight-card__main">
                        <div class="spotlight-token">
                            <span class="spotlight-token__label">TOKEN</span>
                            <strong class="spotlight-token__num">
                                {{ formatToken(currentAppointment.appointmentSequence) }}
                            </strong>
                        </div>

                        <div class="spotlight-info">
                            <h3>{{ currentAppointment.patientName }}</h3>
                            <p
                                v-if="patientMetaLine(currentAppointment)"
                                class="spotlight-info__meta"
                            >
                                {{ patientMetaLine(currentAppointment) }}
                            </p>
                            <p
                                v-if="currentAppointment.reasonForVisit"
                                class="spotlight-info__reason"
                            >
                                <i class="pi pi-comment"></i>
                                <span>{{ currentAppointment.reasonForVisit }}</span>
                            </p>
                        </div>

                        <div class="spotlight-actions" @click.stop>
                            <Button
                                label="Open Case"
                                icon="pi pi-arrow-up-right"
                                size="small"
                                class="desk-btn"
                                @click="openDetails(currentAppointment)"
                            />
                            <Button
                                label="Hold"
                                icon="pi pi-pause"
                                severity="secondary"
                                outlined
                                size="small"
                                class="desk-btn"
                                @click="toggleHold(currentAppointment)"
                            />
                            <Button
                                icon="pi pi-trash"
                                severity="danger"
                                text
                                rounded
                                size="small"
                                aria-label="Delete Appointment"
                                title="Delete Appointment"
                                @click="openDeleteDialog(currentAppointment)"
                            />
                        </div>
                    </div>
                </article>

                <!-- Waiting Queue -->
                <article class="page-card desk-panel">
                    <header class="desk-panel__header">
                        <div class="desk-panel__title-group">
                            <h3 class="panel-title">
                                {{ currentAppointment ? 'Up Next' : `${activeSession} Queue` }}
                            </h3>
                            <span class="desk-count-pill">
                                {{ waitingAppointments.length }}
                            </span>
                        </div>

                        <div class="desk-search">
                            <i class="pi pi-search"></i>
                            <InputText
                                v-model="searchQuery"
                                placeholder="Search name, token, phone..."
                                size="small"
                                class="desk-search__input"
                            />
                            <button
                                v-if="searchQuery"
                                type="button"
                                class="desk-search__clear"
                                aria-label="Clear search"
                                @click="searchQuery = ''"
                            >
                                <i class="pi pi-times"></i>
                            </button>
                        </div>
                    </header>

                    <div v-if="waitingAppointments.length" class="desk-list">
                        <article
                            v-for="appointment in waitingAppointments"
                            :key="appointment.id"
                            class="queue-row"
                            :class="{
                                'is-selected':
                                    selectedAppointment?.id === appointment.id,
                            }"
                            @click="openDetails(appointment)"
                        >
                            <div class="queue-row__token">
                                {{ formatToken(appointment.appointmentSequence) }}
                            </div>

                            <div class="queue-row__body">
                                <div class="queue-row__title-line">
                                    <h4>{{ appointment.patientName }}</h4>
                                    <Tag
                                        v-if="appointment.isNewPatient"
                                        value="New"
                                        severity="info"
                                        class="desk-tag"
                                    />
                                </div>

                                <p
                                    v-if="patientMetaLine(appointment)"
                                    class="queue-row__meta"
                                >
                                    {{ patientMetaLine(appointment) }}
                                </p>

                                <p
                                    v-if="appointment.reasonForVisit"
                                    class="queue-row__reason"
                                >
                                    {{ appointment.reasonForVisit }}
                                </p>
                            </div>

                            <div class="queue-row__actions" @click.stop>
                                <Button
                                    outlined
                                    severity="secondary"
                                    size="small"
                                    icon="pi pi-eye"
                                    label="Open"
                                    class="desk-btn"
                                    @click="openDetails(appointment)"
                                />
                                <Button
                                    text
                                    severity="secondary"
                                    size="small"
                                    icon="pi pi-pause"
                                    label="Hold"
                                    class="desk-btn"
                                    @click="toggleHold(appointment)"
                                />
                                <Button
                                    text
                                    rounded
                                    severity="danger"
                                    size="small"
                                    icon="pi pi-trash"
                                    aria-label="Delete Appointment"
                                    title="Delete Appointment"
                                    @click="openDeleteDialog(appointment)"
                                />
                            </div>
                        </article>
                    </div>

                    <div v-else class="desk-empty">
                        <span class="desk-empty__icon">
                            <i
                                :class="
                                    searchQuery
                                        ? 'pi pi-search'
                                        : currentAppointment
                                          ? 'pi pi-check-circle'
                                          : 'pi pi-calendar'
                                "
                            ></i>
                        </span>
                        <strong>
                            {{
                                searchQuery
                                    ? 'No matching patients'
                                    : currentAppointment
                                      ? 'No one else waiting'
                                      : `No ${activeSession.toLowerCase()} appointments`
                            }}
                        </strong>
                        <p v-if="searchQuery">Try another name, token, or phone number.</p>
                    </div>
                </article>
            </div>

            <!-- On Hold Sidebar -->
            <article class="page-card desk-panel desk-panel--hold">
                <header class="desk-panel__header">
                    <div class="desk-panel__title-group">
                        <h3 class="panel-title">On Hold</h3>
                        <span class="desk-count-pill desk-count-pill--danger">
                            {{ heldAppointments.length }}
                        </span>
                    </div>
                </header>

                <div v-if="heldAppointments.length" class="desk-list">
                    <article
                        v-for="appointment in heldAppointments"
                        :key="appointment.id"
                        class="queue-row queue-row--hold"
                        :class="{
                            'is-selected':
                                selectedAppointment?.id === appointment.id,
                        }"
                        @click="openDetails(appointment)"
                    >
                        <div class="queue-row__token queue-row__token--hold">
                            {{ formatToken(appointment.appointmentSequence) }}
                        </div>

                        <div class="queue-row__body">
                            <div class="queue-row__title-line">
                                <h4>{{ appointment.patientName }}</h4>
                                <Tag
                                    v-if="appointment.isNewPatient"
                                    value="New"
                                    severity="info"
                                    class="desk-tag"
                                />
                            </div>

                            <p
                                v-if="patientMetaLine(appointment)"
                                class="queue-row__meta"
                            >
                                {{ patientMetaLine(appointment) }}
                            </p>
                        </div>

                        <div class="queue-row__actions" @click.stop>
                            <Button
                                outlined
                                severity="danger"
                                size="small"
                                icon="pi pi-play"
                                label="Resume"
                                class="desk-btn"
                                @click="toggleHold(appointment)"
                            />
                            <Button
                                text
                                rounded
                                severity="danger"
                                size="small"
                                icon="pi pi-trash"
                                aria-label="Delete Appointment"
                                title="Delete Appointment"
                                @click="openDeleteDialog(appointment)"
                            />
                        </div>
                    </article>
                </div>

                <div v-else class="desk-empty desk-empty--compact">
                    <span class="desk-empty__icon desk-empty__icon--soft">
                        <i class="pi pi-pause-circle"></i>
                    </span>
                    <strong>Nothing on hold</strong>
                </div>
            </article>
        </section>

        <AppointmentDetailsDialog
            v-model:visible="detailDialogVisible"
            :appointment="selectedAppointment"
            save-to-current-appointment
            @saved="onDialogSaved"
        />

        <Dialog
            v-model:visible="deleteDialogVisible"
            modal
            header="Delete Appointment"
            :style="{ width: '420px', maxWidth: '95vw' }"
        >
            <p class="m-0 text-sm leading-relaxed text-slate-600">
                Are you sure you want to permanently delete
                <strong>{{ deletingAppointment?.patientName }}</strong>'s
                <strong>{{ deletingAppointment?.session }}</strong> appointment
                (<strong>Token #{{ deletingAppointment?.appointmentNumber }}</strong>)?
                This action cannot be undone.
            </p>
            <template #footer>
                <div class="flex items-center justify-end gap-2">
                    <Button
                        type="button"
                        label="Cancel"
                        severity="secondary"
                        outlined
                        size="small"
                        class="desk-btn"
                        :disabled="isDeleting"
                        @click="deleteDialogVisible = false"
                    />
                    <Button
                        type="button"
                        label="Delete Appointment"
                        icon="pi pi-trash"
                        severity="danger"
                        size="small"
                        class="desk-btn"
                        :loading="isDeleting"
                        @click="confirmDelete"
                    />
                </div>
            </template>
        </Dialog>
    </div>
</template>

<style scoped>
.appointment-desk {
    gap: 1rem;
}

.desk-book-link {
    text-decoration: none;
}

.desk-header-btn,
.desk-btn {
    width: auto !important;
    white-space: nowrap;
}

/* Top Control Bar */
.desk-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
    padding: 0.85rem 1.1rem;
}

.desk-bar__left {
    display: flex;
    align-items: center;
    gap: 0.9rem;
    flex-wrap: wrap;
}

.desk-date-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.55rem;
}

.desk-date-chip__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2rem;
    height: 2rem;
    border-radius: 8px;
    background: color-mix(in srgb, var(--p-primary-500) 12%, transparent);
    color: var(--p-primary-600);
    font-size: 0.9rem;
}

.desk-date-chip__text {
    font-size: 0.96rem;
    font-weight: 700;
    color: var(--text-color);
    white-space: nowrap;
}

.desk-session-tabs {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.22rem;
    border-radius: 10px;
    background: var(--surface-ground);
    border: 1px solid var(--surface-border);
}

.desk-session-tab {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    padding: 0.42rem 0.8rem;
    border: none;
    border-radius: 8px;
    background: transparent;
    color: var(--text-color-secondary);
    font-family: inherit;
    font-size: 0.84rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.16s ease;
}

.desk-session-tab:hover {
    color: var(--text-color);
}

.desk-session-tab.is-active {
    background: var(--surface-card);
    color: var(--p-primary-700);
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.08);
}

.desk-session-tab__count {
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

.desk-session-tab.is-active .desk-session-tab__count {
    background: color-mix(in srgb, var(--p-primary-500) 14%, transparent);
    color: var(--p-primary-700);
}

.desk-kpis {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
}

.desk-kpi {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.38rem 0.7rem;
    border-radius: 8px;
    background: var(--surface-ground);
    border: 1px solid var(--surface-border);
}

.desk-kpi__dot {
    width: 0.45rem;
    height: 0.45rem;
    border-radius: 50%;
    flex-shrink: 0;
}

.desk-kpi__value {
    font-size: 0.94rem;
    font-weight: 800;
    color: var(--text-color);
    font-variant-numeric: tabular-nums;
}

.desk-kpi__label {
    font-size: 0.75rem;
    font-weight: 600;
    color: var(--text-color-secondary);
}

/* Main Grid */
.desk-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.55fr) minmax(19rem, 0.85fr);
    gap: 1rem;
    align-items: start;
}

.desk-primary {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    min-width: 0;
}

/* Now Consulting Spotlight */
.spotlight-card {
    display: flex;
    flex-direction: column;
    gap: 0.9rem;
    padding: 1.15rem 1.25rem;
    border-left: 4px solid var(--p-primary-500);
    background: linear-gradient(
        135deg,
        color-mix(in srgb, var(--p-primary-500) 7%, var(--surface-card)) 0%,
        var(--surface-card) 60%
    );
    cursor: pointer;
    transition:
        border-color 0.16s ease,
        box-shadow 0.16s ease;
}

.spotlight-card:hover {
    box-shadow: 0 10px 24px -18px color-mix(in srgb, var(--p-primary-500) 45%, transparent);
}

.spotlight-card__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.spotlight-status {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.74rem;
    font-weight: 800;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #15803d;
}

.pulse-ring {
    position: relative;
    display: inline-flex;
    width: 0.65rem;
    height: 0.65rem;
}

.pulse-ring::before {
    content: '';
    position: absolute;
    inset: -3px;
    border-radius: 50%;
    background: rgba(34, 197, 94, 0.35);
    animation: pulse-live 1.8s ease-out infinite;
}

.pulse-ring__dot {
    position: relative;
    width: 0.65rem;
    height: 0.65rem;
    border-radius: 50%;
    background: #22c55e;
}

@keyframes pulse-live {
    0% {
        transform: scale(0.85);
        opacity: 0.9;
    }
    100% {
        transform: scale(1.9);
        opacity: 0;
    }
}

.spotlight-badges {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    flex-wrap: wrap;
}

.spotlight-card__main {
    display: flex;
    align-items: center;
    gap: 1rem;
}

.spotlight-token {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    width: 3.8rem;
    height: 3.8rem;
    flex-shrink: 0;
    border-radius: 12px;
    background: var(--p-primary-500);
    color: #ffffff;
    box-shadow: 0 6px 14px -8px color-mix(in srgb, var(--p-primary-500) 70%, transparent);
}

.spotlight-token__label {
    font-size: 0.58rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    opacity: 0.85;
}

.spotlight-token__num {
    font-size: 1.35rem;
    font-weight: 800;
    line-height: 1.05;
    font-variant-numeric: tabular-nums;
}

.spotlight-info {
    min-width: 0;
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
}

.spotlight-info h3 {
    margin: 0;
    font-size: 1.2rem;
    font-weight: 800;
    color: var(--text-color);
    line-height: 1.25;
    word-break: break-word;
}

.spotlight-info__meta {
    margin: 0;
    font-size: 0.85rem;
    color: var(--text-color-secondary);
}

.spotlight-info__reason {
    margin: 0.25rem 0 0;
    display: inline-flex;
    align-items: flex-start;
    gap: 0.4rem;
    font-size: 0.84rem;
    color: var(--text-color);
    opacity: 0.9;
    line-height: 1.4;
}

.spotlight-info__reason i {
    margin-top: 0.15rem;
    font-size: 0.78rem;
    color: var(--p-primary-500);
}

.spotlight-actions {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    flex-shrink: 0;
}

/* Queue & Hold Panels */
.desk-panel {
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
}

.desk-panel--hold {
    position: sticky;
    top: 1.25rem;
}

.desk-panel__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
    padding-bottom: 0.7rem;
    border-bottom: 1px solid var(--surface-border);
}

.desk-panel__title-group {
    display: inline-flex;
    align-items: center;
    gap: 0.55rem;
}

.desk-count-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.6rem;
    height: 1.45rem;
    padding: 0 0.45rem;
    border-radius: 9999px;
    background: color-mix(in srgb, var(--p-primary-500) 12%, transparent);
    color: var(--p-primary-700);
    font-size: 0.76rem;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
}

.desk-count-pill--danger {
    background: color-mix(in srgb, var(--p-red-500) 12%, transparent);
    color: var(--p-red-600);
}

/* Quick Search */
.desk-search {
    position: relative;
    display: inline-flex;
    align-items: center;
    width: min(16.5rem, 100%);
}

.desk-search > i {
    position: absolute;
    left: 0.7rem;
    font-size: 0.82rem;
    color: var(--text-color-secondary);
    pointer-events: none;
}

.desk-search__input {
    width: 100% !important;
    padding-left: 2.1rem !important;
    padding-right: 1.9rem !important;
    border-radius: 8px !important;
    font-size: 0.84rem !important;
}

.desk-search__clear {
    position: absolute;
    right: 0.45rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.35rem;
    height: 1.35rem;
    border: none;
    border-radius: 50%;
    background: transparent;
    color: var(--text-color-secondary);
    cursor: pointer;
}

.desk-search__clear:hover {
    background: var(--surface-hover);
    color: var(--text-color);
}

/* Queue Rows */
.desk-list {
    display: flex;
    flex-direction: column;
    gap: 0.6rem;
}

.queue-row {
    display: flex;
    align-items: center;
    gap: 0.85rem;
    padding: 0.8rem 0.95rem;
    border: 1px solid var(--surface-border);
    border-radius: 10px;
    background: var(--surface-card);
    cursor: pointer;
    transition:
        border-color 0.16s ease,
        background-color 0.16s ease,
        transform 0.14s ease,
        box-shadow 0.16s ease;
}

.queue-row:hover {
    border-color: color-mix(in srgb, var(--p-primary-500) 45%, var(--surface-border));
    background: color-mix(in srgb, var(--p-primary-50) 20%, var(--surface-card));
    box-shadow: 0 6px 16px -14px rgba(15, 23, 42, 0.3);
}

.queue-row--hold {
    border-style: dashed;
    border-color: color-mix(in srgb, var(--p-red-400) 45%, var(--surface-border));
    background: color-mix(in srgb, var(--p-red-50) 30%, var(--surface-card));
}

.queue-row--hold:hover {
    border-color: var(--p-red-400);
    background: color-mix(in srgb, var(--p-red-50) 50%, var(--surface-card));
}

.queue-row.is-selected {
    outline: 2px solid color-mix(in srgb, var(--p-primary-500) 35%, transparent);
    outline-offset: 1px;
}

.queue-row__token {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 2.65rem;
    height: 2.65rem;
    flex-shrink: 0;
    border-radius: 9px;
    background: var(--surface-100);
    color: var(--text-color);
    font-weight: 800;
    font-size: 0.96rem;
    font-variant-numeric: tabular-nums;
}

.queue-row__token--hold {
    background: color-mix(in srgb, var(--p-red-500) 14%, transparent);
    color: var(--p-red-600);
}

.queue-row__body {
    min-width: 0;
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
}

.queue-row__title-line {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
}

.queue-row__title-line h4 {
    margin: 0;
    font-size: 0.98rem;
    font-weight: 700;
    color: var(--text-color);
    line-height: 1.3;
    word-break: break-word;
}

.desk-tag {
    font-size: 0.7rem !important;
    padding: 0.15rem 0.45rem !important;
}

.queue-row__meta {
    margin: 0;
    font-size: 0.81rem;
    color: var(--text-color-secondary);
    line-height: 1.35;
}

.queue-row__reason {
    margin: 0.1rem 0 0;
    font-size: 0.81rem;
    color: var(--text-color);
    opacity: 0.82;
    line-height: 1.35;
    display: -webkit-box;
    -webkit-line-clamp: 1;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.queue-row__actions {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    flex-shrink: 0;
}

/* Empty States */
.desk-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    padding: 2rem 1rem;
    text-align: center;
}

.desk-empty--compact {
    padding: 1.5rem 1rem;
}

.desk-empty__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.75rem;
    height: 2.75rem;
    border-radius: 50%;
    background: var(--surface-100);
    color: var(--text-color-secondary);
    font-size: 1.15rem;
}

.desk-empty__icon--soft {
    background: color-mix(in srgb, var(--p-red-500) 8%, transparent);
    color: var(--p-red-400);
}

.desk-empty strong {
    font-size: 0.92rem;
    color: var(--text-color);
}

.desk-empty p {
    margin: 0;
    font-size: 0.82rem;
    color: var(--text-color-secondary);
}

@media (max-width: 1024px) {
    .desk-grid {
        grid-template-columns: 1fr;
    }

    .desk-panel--hold {
        position: static;
    }
}

@media (max-width: 640px) {
    .desk-bar {
        flex-direction: column;
        align-items: stretch;
        gap: 0.7rem;
        padding: 0.8rem;
    }

    .desk-bar__left {
        flex-direction: column;
        align-items: stretch;
        gap: 0.65rem;
    }

    .desk-session-tabs {
        width: 100%;
    }

    .desk-session-tab {
        flex: 1;
    }

    .desk-kpis {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 0.35rem;
    }

    .desk-kpi {
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 0.15rem;
        padding: 0.45rem 0.25rem;
        text-align: center;
    }

    .desk-kpi__dot {
        display: none;
    }

    .desk-kpi__label {
        font-size: 0.68rem;
    }

    .spotlight-card {
        padding: 0.95rem;
    }

    .spotlight-card__main {
        flex-wrap: wrap;
        align-items: flex-start;
    }

    .spotlight-token {
        width: 3.1rem;
        height: 3.1rem;
    }

    .spotlight-token__num {
        font-size: 1.15rem;
    }

    .spotlight-actions {
        width: 100%;
        padding-top: 0.65rem;
        border-top: 1px solid var(--surface-border);
    }

    .spotlight-actions .desk-btn {
        flex: 1;
        justify-content: center;
    }

    .desk-search {
        width: 100%;
    }

    .queue-row {
        flex-wrap: wrap;
        align-items: flex-start;
        gap: 0.65rem;
        padding: 0.75rem;
    }

    .queue-row__token {
        width: 2.35rem;
        height: 2.35rem;
        font-size: 0.88rem;
    }

    .queue-row__actions {
        width: 100%;
        padding-top: 0.5rem;
        border-top: 1px solid var(--surface-border);
    }

    .queue-row__actions .desk-btn {
        flex: 1;
        justify-content: center;
    }
}
</style>
