<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { echo, echoIsConfigured, useEchoPublic } from '@laravel/echo-vue';
import Button from 'primevue/button';
import { useToast } from 'primevue/usetoast';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { toggleHold as toggleHoldAction } from '@/actions/App/Http/Controllers/Admin/CurrentAppointmentController';
import AppointmentDetailsDialog from '@/components/AppointmentDetailsDialog.vue';
import AppointmentsQueueTab from '@/components/booking-desk/AppointmentsQueueTab.vue';
import MedicineBookingDetailsDialog from '@/components/booking-desk/MedicineBookingDetailsDialog.vue';
import MedicineRequestsTab from '@/components/booking-desk/MedicineRequestsTab.vue';
import type {
    AppointmentCard,
    AppointmentSummary,
    DeskMedicineBooking,
    DeskSession,
    DeskTab,
} from '@/components/booking-desk/types';
import CollectBalanceDialog from '@/components/CollectBalanceDialog.vue';
import { useAdminHeaderTeleport } from '@/composables/useAdminHeaderTeleport';
import http, { pushToast } from '@/lib/http';
import { booking, dashboard } from '@/routes';
import { book as bookAppointmentRoute } from '@/routes/admin/appointments';
import { book as bookMedicineRoute } from '@/routes/admin/medicine-bookings';

const SESSIONS: readonly DeskSession[] = ['Morning', 'Evening'];

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Current Appointments', href: booking() },
        ],
    },
});

const props = defineProps<{
    appointmentDate: string;
    today: string;
    currentSession?: DeskSession;
    initialTab?: 'medicines' | null;
    appointments: AppointmentCard[];
    currentAppointmentIds: Record<string, number | null>;
    summary: AppointmentSummary;
    pendingMedicineBookingsCount?: number;
    pendingMedicineBookingPatientIds?: number[];
    medicineBookings?: DeskMedicineBooking[];
}>();

function defaultSession(): DeskSession {
    if (
        props.currentSession === 'Morning' ||
        props.currentSession === 'Evening'
    ) {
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
const toast = useToast();
let isPageActive = true;
let subscribedMedicineChannel = false;

onBeforeUnmount(() => {
    isPageActive = false;

    if (subscribedMedicineChannel) {
        try {
            echo().leave('admin.medicine-bookings');
        } catch {
            // Ignore cleanup errors when Echo is disconnected
        }
    }
});

const activeSession = ref<DeskSession>(defaultSession());
const activeDeskTab = ref<DeskTab>(
    props.initialTab === 'medicines' ? 'Medicines' : activeSession.value,
);

const isMedicinesTab = computed(() => activeDeskTab.value === 'Medicines');

watch(
    () => props.currentSession,
    (newSession) => {
        if (newSession === 'Morning' || newSession === 'Evening') {
            activeSession.value = newSession;

            if (!isMedicinesTab.value) {
                activeDeskTab.value = newSession;
            }
        }
    },
);

watch(
    () => props.initialTab,
    (nextTab) => {
        if (nextTab === 'medicines') {
            activeDeskTab.value = 'Medicines';
        }
    },
);

function selectDeskTab(tab: DeskTab): void {
    activeDeskTab.value = tab;

    if (tab === 'Morning' || tab === 'Evening') {
        activeSession.value = tab;
    } else if (props.medicineBookings === undefined) {
        reloadMedicineRequests();
    }

    if (typeof window !== 'undefined') {
        const url = new URL(window.location.href);

        if (tab === 'Medicines') {
            url.searchParams.set('tab', 'medicines');
        } else {
            url.searchParams.delete('tab');
            url.searchParams.delete('selected');
        }

        window.history.replaceState(
            window.history.state,
            '',
            `${url.pathname}${url.search}${url.hash}`,
        );
    }
}

const localAppointments = ref<AppointmentCard[]>(
    props.appointments.map((appointment) => ({ ...appointment })),
);

const selectedAppointmentId = ref<number | null>(null);
const detailDialogVisible = ref(false);

const selectedMedicineBooking = ref<DeskMedicineBooking | null>(null);
const medicineDialogVisible = ref(false);

const balanceDialogVisible = ref(false);
const balancePatientId = ref<number | null>(null);
const balancePatientName = ref<string | null>(null);

const initialSelectedMedicineId = ref<number | null>(
    typeof window !== 'undefined'
        ? (() => {
              const raw = new URLSearchParams(window.location.search).get(
                  'selected',
              );

              return raw && /^\d+$/.test(raw) ? Number(raw) : null;
          })()
        : null,
);

watch(
    () => props.medicineBookings,
    (bookings) => {
        if (
            !isMedicinesTab.value ||
            initialSelectedMedicineId.value === null ||
            !bookings?.length
        ) {
            return;
        }

        const matched = bookings.find(
            (b) => b.id === initialSelectedMedicineId.value,
        );

        if (matched) {
            selectedMedicineBooking.value = matched;
            medicineDialogVisible.value = true;
            initialSelectedMedicineId.value = null;
        }
    },
    { immediate: true },
);

watch(
    () => props.appointments,
    (appointments) => {
        localAppointments.value = appointments.map((appointment) => ({
            ...appointment,
        }));

        if (!appointments.some((a) => a.session === activeSession.value)) {
            activeSession.value = defaultSession();

            if (!isMedicinesTab.value) {
                activeDeskTab.value = activeSession.value;
            }
        }

        if (
            selectedAppointmentId.value !== null &&
            !appointments.some((a) => a.id === selectedAppointmentId.value)
        ) {
            selectedAppointmentId.value = null;
            detailDialogVisible.value = false;
        }
    },
    { deep: true },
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

const currentAppointment = computed<AppointmentCard | null>(() => {
    const activeInSession = localAppointments.value.filter(
        (appointment) =>
            appointment.session === activeSession.value &&
            !appointment.onHold &&
            appointment.queueStatus !== 'complete',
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

const pendingMedicineCount = computed<number>(
    () =>
        props.medicineBookings?.length ??
        props.pendingMedicineBookingsCount ??
        0,
);

const todayAppointmentPatientIds = computed<number[]>(() =>
    localAppointments.value
        .filter(
            (appointment) =>
                appointment.queueStatus !== 'complete' &&
                appointment.patientId !== null &&
                appointment.patientId !== undefined,
        )
        .map((appointment) => appointment.patientId as number),
);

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

const summaryCards = computed(() => [
    { label: 'Total', value: props.summary.total, dot: '#0f766e' },
    { label: 'Waiting', value: props.summary.pending, dot: '#f59e0b' },
    { label: 'On Hold', value: props.summary.onHold, dot: '#ef4444' },
    { label: 'Done', value: props.summary.complete, dot: '#22c55e' },
]);

const medicineSummaryCards = computed(() => {
    const items = props.medicineBookings ?? [];
    const pickup = items.filter((b) => b.fulfillmentType === 'pickup').length;
    const courier = items.filter((b) => b.fulfillmentType === 'courier').length;
    const overdue = items.filter((b) => b.isOverdue24h).length;

    return [
        { label: 'Pending', value: pendingMedicineCount.value, dot: '#f59e0b' },
        { label: 'Pickup', value: pickup, dot: '#10b981' },
        { label: 'Courier', value: courier, dot: '#0ea5e9' },
        { label: '>24h', value: overdue, dot: '#ef4444' },
    ];
});

function openDetails(appointment: AppointmentCard): void {
    selectedAppointmentId.value = appointment.id;
    detailDialogVisible.value = true;
}

function openMedicineDetails(bookingItem: DeskMedicineBooking): void {
    selectedMedicineBooking.value = bookingItem;
    medicineDialogVisible.value = true;
}

function openCollectBalance(patientId: number, patientName: string): void {
    balancePatientId.value = patientId;
    balancePatientName.value = patientName;
    balanceDialogVisible.value = true;
}

function onBalanceSettled(): void {
    reloadAppointments();

    if (props.medicineBookings !== undefined) {
        reloadMedicineRequests();
    }
}

function reloadAppointments(): void {
    router.reload({
        only: ['appointments', 'summary', 'currentAppointmentIds'],
    });
}

function reloadMedicineRequests(): void {
    router.reload({
        only: [
            'medicineBookings',
            'pendingMedicineBookingsCount',
            'pendingMedicineBookingPatientIds',
        ],
    });
}

async function toggleHold(appointment: AppointmentCard): Promise<void> {
    const nextOnHold = !appointment.onHold;
    const targetFamilyGroupId = appointment.familyGroupId ?? null;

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

    const heldInSession = localAppointments.value.filter(
        (a) =>
            a.session === appointment.session &&
            a.onHold &&
            a.queueStatus !== 'complete',
    );
    let nextHoldOrder =
        heldInSession.length > 0
            ? Math.max(...heldInSession.map((h) => h.holdOrder ?? 0))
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
        const { data } = await http.patch(toggleHoldAction(appointment.id).url, {
            on_hold: nextOnHold,
        });

        pushToast(toast, data.toast);
        reloadAppointments();
    } catch {
        snapshots.forEach(({ item, onHold, holdOrder }) => {
            item.onHold = onHold;
            item.holdOrder = holdOrder;
        });
        pushToast(toast, {
            type: 'error',
            message: 'Could not update hold status. Please try again.',
        });
    }
}

useEchoPublic('live-queue', 'QueueUpdated', () => {
    if (!isPageActive) {
        return;
    }

    reloadAppointments();
});

if (echoIsConfigured()) {
    try {
        echo()
            .private('admin.medicine-bookings')
            .listen('MedicineBookingUpdated', () => {
                if (!isPageActive) {
                    return;
                }

                reloadMedicineRequests();
            });
        subscribedMedicineChannel = true;
    } catch {
        subscribedMedicineChannel = false;
    }
}
</script>

<template>
    <div class="page-grid appointment-desk">
        <Head title="Booking Desk" />

        <Teleport v-if="canTeleportActions" to="#admin-header-actions">
            <div class="header-action-group">
                <Button
                    label="Book Medicine"
                    icon="pi pi-shopping-bag"
                    :severity="isMedicinesTab ? 'primary' : 'secondary'"
                    :outlined="!isMedicinesTab"
                    size="small"
                    class="desk-header-btn"
                    @click="router.visit(bookMedicineRoute().url)"
                />
                <Button
                    label="Book Appointment"
                    icon="pi pi-plus"
                    :severity="isMedicinesTab ? 'secondary' : 'primary'"
                    :outlined="isMedicinesTab"
                    size="small"
                    class="desk-header-btn"
                    @click="router.visit(bookAppointmentRoute().url)"
                />
            </div>
        </Teleport>

        <!-- Top Bar: Date/Mode + Session/Medicine Tabs + Compact KPI Strip -->
        <section class="desk-bar page-card">
            <div class="desk-bar__left">
                <div class="desk-date-chip">
                    <span
                        class="desk-date-chip__icon"
                        :class="{
                            'desk-date-chip__icon--medicine': isMedicinesTab,
                        }"
                    >
                        <i
                            :class="
                                isMedicinesTab
                                    ? 'pi pi-shopping-bag'
                                    : 'pi pi-calendar'
                            "
                        ></i>
                    </span>
                    <span class="desk-date-chip__text">
                        {{
                            isMedicinesTab
                                ? 'All Pending Requests'
                                : appointmentDateLabel
                        }}
                    </span>
                </div>

                <div
                    class="desk-session-tabs"
                    role="tablist"
                    aria-label="Desk View"
                >
                    <button
                        v-for="opt in sessionOptions"
                        :key="opt.value"
                        type="button"
                        role="tab"
                        :aria-selected="activeDeskTab === opt.value"
                        class="desk-session-tab"
                        :class="{ 'is-active': activeDeskTab === opt.value }"
                        @click="selectDeskTab(opt.value)"
                    >
                        <i :class="opt.icon"></i>
                        <span>{{ opt.value }}</span>
                        <span class="desk-session-tab__count">
                            {{ opt.count }}
                        </span>
                    </button>

                    <button
                        type="button"
                        role="tab"
                        :aria-selected="isMedicinesTab"
                        class="desk-session-tab desk-session-tab--medicine"
                        :class="{ 'is-active': isMedicinesTab }"
                        @click="selectDeskTab('Medicines')"
                    >
                        <i class="pi pi-shopping-bag"></i>
                        <span>Medicine Requests</span>
                        <span
                            class="desk-session-tab__count"
                            :class="{
                                'desk-session-tab__count--alert':
                                    pendingMedicineCount > 0,
                            }"
                        >
                            {{ pendingMedicineCount }}
                        </span>
                    </button>
                </div>
            </div>

            <div class="desk-kpis">
                <div
                    v-for="card in isMedicinesTab
                        ? medicineSummaryCards
                        : summaryCards"
                    :key="card.label"
                    class="desk-kpi"
                >
                    <span
                        class="desk-kpi__dot"
                        :style="{ backgroundColor: card.dot }"
                    ></span>
                    <span class="desk-kpi__value">{{ card.value }}</span>
                    <span class="desk-kpi__label">{{ card.label }}</span>
                </div>
            </div>
        </section>

        <!-- Medicine Requests Tab (Continuous Non-Daily Queue) -->
        <MedicineRequestsTab
            v-if="isMedicinesTab"
            :bookings="props.medicineBookings"
            :selected-booking-id="selectedMedicineBooking?.id ?? null"
            :today-appointment-patient-ids="todayAppointmentPatientIds"
            @open-booking="openMedicineDetails"
            @collect-balance="openCollectBalance"
            @deleted="reloadMedicineRequests"
        />

        <!-- Morning / Evening Appointments Queue Tab -->
        <AppointmentsQueueTab
            v-else
            :active-session="activeSession"
            :appointments="localAppointments"
            :current-appointment="currentAppointment"
            :selected-appointment-id="selectedAppointment?.id ?? null"
            :pending-medicine-patient-ids="
                props.pendingMedicineBookingPatientIds ?? []
            "
            @open-details="openDetails"
            @toggle-hold="toggleHold"
            @open-medicines-tab="selectDeskTab('Medicines')"
            @collect-balance="openCollectBalance"
            @deleted="reloadAppointments"
        />

        <!-- Case / Prescription Popups -->
        <AppointmentDetailsDialog
            v-model:visible="detailDialogVisible"
            :appointment="selectedAppointment"
            save-to-current-appointment
            @saved="reloadAppointments"
            @balance-settled="onBalanceSettled"
        />

        <MedicineBookingDetailsDialog
            v-model:visible="medicineDialogVisible"
            :booking="selectedMedicineBooking"
            :clinic-today="props.today"
            :has-today-appointment="
                Boolean(
                    selectedMedicineBooking?.patientId &&
                        todayAppointmentPatientIds.includes(
                            selectedMedicineBooking.patientId,
                        ),
                )
            "
            @saved="reloadMedicineRequests"
            @balance-settled="onBalanceSettled"
        />

        <CollectBalanceDialog
            v-model:visible="balanceDialogVisible"
            :patient-id="balancePatientId"
            :patient-name="balancePatientName"
            @settled="onBalanceSettled"
        />
    </div>
</template>

<style scoped>
.appointment-desk {
    gap: 1rem;
}

.header-action-group {
    display: inline-flex;
    align-items: center;
    gap: 0.65rem;
    flex-wrap: wrap;
}

.desk-header-btn {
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
    padding: 0.95rem 1.25rem;
    border-radius: var(--mc-radius-card, 20px);
    background-color: var(--mc-glass-bg);
    background-image: var(--mc-glass-sheen);
    border: 1px solid var(--mc-glass-border);
    box-shadow: var(--mc-glass-shadow);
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
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 11px;
    background: var(--mc-badge-sky-bg, #e8f4fd);
    color: var(--mc-badge-sky-ink, #0284c7);
    font-size: 0.92rem;
}

.desk-date-chip__icon--medicine {
    background: var(--mc-badge-amber-bg, #fef6df);
    color: var(--mc-badge-amber-ink, #b45309);
}

.desk-date-chip__text {
    font-size: 0.96rem;
    font-weight: 700;
    color: var(--mc-ink);
    white-space: nowrap;
}

.desk-session-tabs {
    display: inline-flex;
    align-items: center;
    flex-wrap: wrap;
    max-width: 100%;
    gap: 0.25rem;
    padding: 0.26rem;
    border-radius: 999px;
    background: var(--mc-subtle);
    border: 1px solid var(--mc-line);
}

.desk-session-tab {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    padding: 0.44rem 0.95rem;
    border: none;
    border-radius: 999px;
    background: transparent;
    color: var(--mc-ink-2);
    font-family: inherit;
    font-size: 0.84rem;
    font-weight: 700;
    cursor: pointer;
    white-space: nowrap;
    transition: all 0.16s ease;
}

.desk-session-tab:hover {
    color: var(--mc-ink);
}

.desk-session-tab.is-active {
    background: var(--mc-pill-dark, #141c1f);
    color: var(--mc-pill-dark-ink, #ffffff);
    box-shadow: 0 2px 8px -4px rgba(15, 23, 26, 0.28);
}

.desk-session-tab__count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.35rem;
    height: 1.35rem;
    padding: 0 0.38rem;
    border-radius: 9999px;
    background: var(--mc-surface);
    color: var(--mc-ink-2);
    font-size: 0.72rem;
    font-variant-numeric: tabular-nums;
}

.desk-session-tab.is-active .desk-session-tab__count {
    background: color-mix(in srgb, var(--mc-pill-dark-ink, #ffffff) 20%, transparent);
    color: var(--mc-pill-dark-ink, #ffffff);
}

.desk-session-tab__count--alert {
    background: color-mix(in srgb, var(--p-amber-500) 18%, transparent);
    color: var(--p-amber-700);
}

.desk-session-tab.is-active .desk-session-tab__count--alert {
    background: var(--p-amber-500);
    color: #ffffff;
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
    padding: 0.4rem 0.85rem;
    border-radius: 999px;
    background: var(--mc-subtle);
    border: 1px solid var(--mc-line);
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

    .desk-date-chip__text {
        white-space: normal;
        line-height: 1.25;
    }

    .desk-session-tabs {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.25rem;
        width: 100%;
    }

    .desk-session-tab {
        width: 100%;
        min-width: 0;
        padding: 0.5rem 0.55rem;
        font-size: 0.82rem;
    }

    .desk-session-tab--medicine {
        grid-column: 1 / -1;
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
}
</style>
