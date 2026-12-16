<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import InputText from 'primevue/inputtext';
import Tag from 'primevue/tag';
import { computed, ref } from 'vue';
import type {
    AppointmentCard,
    DeskSession,
} from '@/components/booking-desk/types';
import { destroy as destroyAppointmentRoute } from '@/routes/admin/appointments';

const props = defineProps<{
    activeSession: DeskSession;
    appointments: AppointmentCard[];
    currentAppointment: AppointmentCard | null;
    selectedAppointmentId: number | null;
    pendingMedicinePatientIds: number[];
}>();

const emit = defineEmits<{
    (event: 'open-details', appointment: AppointmentCard): void;
    (event: 'toggle-hold', appointment: AppointmentCard): void;
    (event: 'open-medicines-tab'): void;
    (event: 'collect-balance', patientId: number, patientName: string): void;
    (event: 'deleted'): void;
}>();

function formatDueCurrency(amount: number): string {
    return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency: 'INR',
        maximumFractionDigits: amount % 1 === 0 ? 0 : 2,
    }).format(amount);
}

const searchQuery = ref('');
const deleteDialogVisible = ref(false);
const deletingAppointment = ref<AppointmentCard | null>(null);
const isDeleting = ref(false);

const pendingMedicinePatientIdSet = computed(
    () => new Set<number>(props.pendingMedicinePatientIds),
);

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

const sessionAppointments = computed<AppointmentCard[]>(() =>
    props.appointments.filter(
        (appointment) => appointment.session === props.activeSession,
    ),
);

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
        (appointment) => appointment.id !== props.currentAppointment?.id,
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

function openDeleteDialog(appointment: AppointmentCard): void {
    deletingAppointment.value = appointment;
    deleteDialogVisible.value = true;
}

function confirmDelete(): void {
    if (!deletingAppointment.value || isDeleting.value) {
        return;
    }

    isDeleting.value = true;
    router.delete(destroyAppointmentRoute(deletingAppointment.value.id).url, {
        preserveScroll: true,
        onSuccess: () => {
            emit('deleted');
        },
        onFinish: () => {
            isDeleting.value = false;
            deleteDialogVisible.value = false;
            deletingAppointment.value = null;
        },
    });
}
</script>

<template>
    <section class="desk-appointments-root">
        <div class="desk-grid">
            <div class="desk-primary">
                <!-- Now Consulting Spotlight -->
                <article
                    v-if="
                        props.currentAppointment &&
                        matchesSearch(props.currentAppointment)
                    "
                    class="page-card spotlight-card"
                    @click="emit('open-details', props.currentAppointment)"
                >
                    <div class="spotlight-card__header">
                        <div class="spotlight-status">
                            <span class="pulse-ring">
                                <span class="pulse-ring__dot"></span>
                            </span>
                            <span>Now Consulting</span>
                        </div>

                        <div class="spotlight-badges">
                            <button
                                v-if="
                                    props.currentAppointment.patientId &&
                                    (props.currentAppointment
                                        .patientBalanceDue ?? 0) > 0
                                "
                                type="button"
                                class="desk-due-chip"
                                :title="`${props.currentAppointment.patientBalanceCount ?? 1} pending balance bill(s) — click to collect`"
                                @click.stop="
                                    emit(
                                        'collect-balance',
                                        props.currentAppointment.patientId,
                                        props.currentAppointment.patientName,
                                    )
                                "
                            >
                                <i class="pi pi-wallet"></i>
                                <span>
                                    Due
                                    {{
                                        formatDueCurrency(
                                            props.currentAppointment
                                                .patientBalanceDue ?? 0,
                                        )
                                    }}
                                </span>
                            </button>
                            <span
                                v-if="props.currentAppointment.noShowFlagged"
                                class="desk-red-flag-chip"
                                :title="
                                    props.currentAppointment
                                        .missedAppointmentsCount
                                        ? `${props.currentAppointment.missedAppointmentsCount} missed appointment(s)`
                                        : 'Flagged for missed appointments'
                                "
                            >
                                <i class="pi pi-exclamation-triangle"></i>
                                <span>
                                    Red Flag
                                    <template
                                        v-if="
                                            (props.currentAppointment
                                                .missedAppointmentsCount ?? 0) >
                                            0
                                        "
                                    >
                                        ({{
                                            props.currentAppointment
                                                .missedAppointmentsCount
                                        }})
                                    </template>
                                </span>
                            </span>
                            <span
                                v-if="props.currentAppointment.bookingBlocked"
                                class="desk-blocked-chip"
                                title="Online self-booking is blocked for this patient"
                            >
                                <i class="pi pi-ban"></i>
                                <span>Blocked</span>
                            </span>
                            <button
                                v-if="
                                    props.currentAppointment.patientId &&
                                    pendingMedicinePatientIdSet.has(
                                        props.currentAppointment.patientId,
                                    )
                                "
                                type="button"
                                class="desk-med-req-chip"
                                title="This patient also has a pending medicine request — click to view"
                                @click.stop="emit('open-medicines-tab')"
                            >
                                <i class="pi pi-shopping-bag"></i>
                                <span>Medicine Req</span>
                            </button>
                            <Tag
                                v-if="props.currentAppointment.isNewPatient"
                                value="New"
                                severity="info"
                                class="desk-tag"
                            />
                            <Tag
                                v-else-if="
                                    props.currentAppointment.appointmentType.toLowerCase() !==
                                    'new'
                                "
                                :value="props.currentAppointment.appointmentType"
                                severity="secondary"
                                class="desk-tag"
                            />
                        </div>
                    </div>

                    <div class="spotlight-card__main">
                        <div class="spotlight-token">
                            <span class="spotlight-token__label">TOKEN</span>
                            <strong class="spotlight-token__num">
                                {{
                                    formatToken(
                                        props.currentAppointment
                                            .appointmentSequence,
                                    )
                                }}
                            </strong>
                        </div>

                        <div class="spotlight-info">
                            <h3>{{ props.currentAppointment.patientName }}</h3>
                            <p
                                v-if="patientMetaLine(props.currentAppointment)"
                                class="spotlight-info__meta"
                            >
                                {{ patientMetaLine(props.currentAppointment) }}
                            </p>
                            <p
                                v-if="props.currentAppointment.reasonForVisit"
                                class="spotlight-info__reason"
                            >
                                <i class="pi pi-comment"></i>
                                <span>{{
                                    props.currentAppointment.reasonForVisit
                                }}</span>
                            </p>
                        </div>

                        <div class="spotlight-actions" @click.stop>
                            <Button
                                label="Open Case"
                                icon="pi pi-arrow-up-right"
                                size="small"
                                class="desk-btn"
                                @click="
                                    emit(
                                        'open-details',
                                        props.currentAppointment,
                                    )
                                "
                            />
                            <Button
                                label="Hold"
                                icon="pi pi-pause"
                                severity="secondary"
                                outlined
                                size="small"
                                class="desk-btn"
                                @click="
                                    emit(
                                        'toggle-hold',
                                        props.currentAppointment,
                                    )
                                "
                            />
                            <Button
                                icon="pi pi-trash"
                                severity="danger"
                                text
                                rounded
                                size="small"
                                aria-label="Delete Appointment"
                                title="Delete Appointment"
                                @click="
                                    openDeleteDialog(props.currentAppointment)
                                "
                            />
                        </div>
                    </div>
                </article>

                <!-- Waiting Queue -->
                <article class="page-card desk-panel">
                    <header class="desk-panel__header">
                        <div class="desk-panel__title-group">
                            <h3 class="panel-title">
                                {{
                                    props.currentAppointment
                                        ? 'Up Next'
                                        : `${props.activeSession} Queue`
                                }}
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
                                    props.selectedAppointmentId ===
                                    appointment.id,
                            }"
                            @click="emit('open-details', appointment)"
                        >
                            <div class="queue-row__token">
                                {{
                                    formatToken(appointment.appointmentSequence)
                                }}
                            </div>

                            <div class="queue-row__body">
                                <div class="queue-row__title-line">
                                    <h4>{{ appointment.patientName }}</h4>
                                    <span
                                        v-if="appointment.noShowFlagged"
                                        class="desk-red-flag-chip"
                                        :title="
                                            appointment.missedAppointmentsCount
                                                ? `${appointment.missedAppointmentsCount} missed appointment(s)`
                                                : 'Flagged for missed appointments'
                                        "
                                    >
                                        <i
                                            class="pi pi-exclamation-triangle"
                                        ></i>
                                        <span>
                                            Red Flag
                                            <template
                                                v-if="
                                                    (appointment.missedAppointmentsCount ??
                                                        0) > 0
                                                "
                                            >
                                                ({{
                                                    appointment.missedAppointmentsCount
                                                }})
                                            </template>
                                        </span>
                                    </span>
                                    <span
                                        v-if="appointment.bookingBlocked"
                                        class="desk-blocked-chip"
                                        title="Online self-booking is blocked for this patient"
                                    >
                                        <i class="pi pi-ban"></i>
                                        <span>Blocked</span>
                                    </span>
                                    <button
                                        v-if="
                                            appointment.patientId &&
                                            (appointment.patientBalanceDue ??
                                                0) > 0
                                        "
                                        type="button"
                                        class="desk-due-chip"
                                        :title="`${appointment.patientBalanceCount ?? 1} pending balance bill(s) — click to collect`"
                                        @click.stop="
                                            emit(
                                                'collect-balance',
                                                appointment.patientId,
                                                appointment.patientName,
                                            )
                                        "
                                    >
                                        <i class="pi pi-wallet"></i>
                                        <span>
                                            Due
                                            {{
                                                formatDueCurrency(
                                                    appointment.patientBalanceDue ??
                                                        0,
                                                )
                                            }}
                                        </span>
                                    </button>
                                    <button
                                        v-if="
                                            appointment.patientId &&
                                            pendingMedicinePatientIdSet.has(
                                                appointment.patientId,
                                            )
                                        "
                                        type="button"
                                        class="desk-med-req-chip"
                                        title="This patient also has a pending medicine request — click to view"
                                        @click.stop="emit('open-medicines-tab')"
                                    >
                                        <i class="pi pi-shopping-bag"></i>
                                        <span>Medicine Req</span>
                                    </button>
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
                                    @click="emit('open-details', appointment)"
                                />
                                <Button
                                    text
                                    severity="secondary"
                                    size="small"
                                    icon="pi pi-pause"
                                    label="Hold"
                                    class="desk-btn"
                                    @click="emit('toggle-hold', appointment)"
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
                                        : props.currentAppointment
                                          ? 'pi pi-check-circle'
                                          : 'pi pi-calendar'
                                "
                            ></i>
                        </span>
                        <strong>
                            {{
                                searchQuery
                                    ? 'No matching patients'
                                    : props.currentAppointment
                                      ? 'No one else waiting'
                                      : `No ${props.activeSession.toLowerCase()} appointments`
                            }}
                        </strong>
                        <p v-if="searchQuery">
                            Try another name, token, or phone number.
                        </p>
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
                                props.selectedAppointmentId === appointment.id,
                        }"
                        @click="emit('open-details', appointment)"
                    >
                        <div class="queue-row__token queue-row__token--hold">
                            {{ formatToken(appointment.appointmentSequence) }}
                        </div>

                        <div class="queue-row__body">
                            <div class="queue-row__title-line">
                                <h4>{{ appointment.patientName }}</h4>
                                <span
                                    v-if="appointment.noShowFlagged"
                                    class="desk-red-flag-chip"
                                    :title="
                                        appointment.missedAppointmentsCount
                                            ? `${appointment.missedAppointmentsCount} missed appointment(s)`
                                            : 'Flagged for missed appointments'
                                    "
                                >
                                    <i class="pi pi-exclamation-triangle"></i>
                                    <span>
                                        Red Flag
                                        <template
                                            v-if="
                                                (appointment.missedAppointmentsCount ??
                                                    0) > 0
                                            "
                                        >
                                            ({{
                                                appointment.missedAppointmentsCount
                                            }})
                                        </template>
                                    </span>
                                </span>
                                <span
                                    v-if="appointment.bookingBlocked"
                                    class="desk-blocked-chip"
                                    title="Online self-booking is blocked for this patient"
                                >
                                    <i class="pi pi-ban"></i>
                                    <span>Blocked</span>
                                </span>
                                <button
                                    v-if="
                                        appointment.patientId &&
                                        (appointment.patientBalanceDue ?? 0) > 0
                                    "
                                    type="button"
                                    class="desk-due-chip"
                                    :title="`${appointment.patientBalanceCount ?? 1} pending balance bill(s) — click to collect`"
                                    @click.stop="
                                        emit(
                                            'collect-balance',
                                            appointment.patientId,
                                            appointment.patientName,
                                        )
                                    "
                                >
                                    <i class="pi pi-wallet"></i>
                                    <span>
                                        Due
                                        {{
                                            formatDueCurrency(
                                                appointment.patientBalanceDue ??
                                                    0,
                                            )
                                        }}
                                    </span>
                                </button>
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
                                @click="emit('toggle-hold', appointment)"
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
        </div>

        <Dialog
            v-model:visible="deleteDialogVisible"
            modal
            dismissable-mask
            header="Delete Appointment"
            :style="{ width: '420px', maxWidth: '95vw' }"
        >
            <p class="desk-delete-copy">
                Are you sure you want to permanently delete
                <strong>{{ deletingAppointment?.patientName }}</strong
                >'s <strong>{{ deletingAppointment?.session }}</strong>
                appointment (<strong>
                    Token #{{ deletingAppointment?.appointmentNumber }} </strong
                >)? This action cannot be undone.
            </p>
            <template #footer>
                <div class="flex items-center justify-end gap-2">
                    <Button
                        type="button"
                        label="Cancel"
                        severity="secondary"
                        outlined
                        class="desk-btn"
                        :disabled="isDeleting"
                        @click="deleteDialogVisible = false"
                    />
                    <Button
                        type="button"
                        label="Delete Appointment"
                        icon="pi pi-trash"
                        severity="danger"
                        class="desk-btn"
                        :loading="isDeleting"
                        @click="confirmDelete"
                    />
                </div>
            </template>
        </Dialog>
    </section>
</template>

<style scoped>
.desk-appointments-root {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.desk-btn {
    width: auto !important;
    white-space: nowrap;
}

.desk-med-req-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.14rem 0.5rem;
    border-radius: 999px;
    border: 1px solid color-mix(in srgb, var(--p-amber-500) 38%, transparent);
    background: color-mix(in srgb, var(--p-amber-500) 12%, var(--surface-card));
    color: var(--p-amber-700);
    font-family: inherit;
    font-size: 0.7rem;
    font-weight: 700;
    cursor: pointer;
    white-space: nowrap;
    transition: all 0.15s ease;
}

.desk-med-req-chip:hover {
    background: var(--p-amber-500);
    color: #ffffff;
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
    box-shadow: 0 10px 24px -18px
        color-mix(in srgb, var(--p-primary-500) 45%, transparent);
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
    box-shadow: 0 6px 14px -8px
        color-mix(in srgb, var(--p-primary-500) 70%, transparent);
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
    border-color: color-mix(
        in srgb,
        var(--p-primary-500) 45%,
        var(--surface-border)
    );
    background: color-mix(in srgb, var(--p-primary-50) 20%, var(--surface-card));
    box-shadow: 0 6px 16px -14px rgba(15, 23, 42, 0.3);
}

.queue-row--hold {
    border-style: dashed;
    border-color: color-mix(
        in srgb,
        var(--p-red-400) 45%,
        var(--surface-border)
    );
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

.desk-delete-copy {
    margin: 0;
    font-size: 0.9rem;
    line-height: 1.55;
    color: var(--text-color-secondary);
}

.desk-delete-copy strong {
    color: var(--text-color);
}

.desk-red-flag-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.24rem;
    padding: 0.14rem 0.48rem;
    border-radius: 9999px;
    background: #dc2626;
    color: #ffffff;
    font-size: 0.69rem;
    font-weight: 700;
    line-height: 1.25;
    white-space: nowrap;
}

.desk-blocked-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.22rem;
    padding: 0.14rem 0.46rem;
    border-radius: 9999px;
    background: #fef2f2;
    border: 1px solid #fca5a5;
    color: #991b1b;
    font-size: 0.69rem;
    font-weight: 700;
    line-height: 1.25;
    white-space: nowrap;
}

.desk-due-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.16rem 0.52rem;
    border-radius: 999px;
    border: 1px solid color-mix(in srgb, var(--p-amber-500) 40%, transparent);
    background: color-mix(in srgb, var(--p-amber-500) 14%, transparent);
    color: var(--p-amber-700);
    font-size: 0.72rem;
    font-weight: 700;
    line-height: 1.25;
    white-space: nowrap;
    cursor: pointer;
    transition:
        background-color 0.15s ease,
        border-color 0.15s ease;
}

.desk-due-chip:hover {
    background: color-mix(in srgb, var(--p-amber-500) 22%, transparent);
    border-color: var(--p-amber-500);
}

.desk-due-chip i {
    font-size: 0.7rem;
}

:global(.app-dark) .desk-due-chip,
:global(.dark) .desk-due-chip {
    color: var(--p-amber-300);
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
