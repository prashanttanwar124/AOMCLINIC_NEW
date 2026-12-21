<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import Skeleton from 'primevue/skeleton';
import Tag from 'primevue/tag';
import { computed, ref } from 'vue';
import AdminSearchInput from '@/components/AdminSearchInput.vue';
import type { DeskMedicineBooking } from '@/components/booking-desk/types';
import { getImprovementMeta } from '@/lib/improvement';
import { destroy as destroyMedicineBookingRoute } from '@/routes/admin/medicine-bookings';

const props = defineProps<{
    bookings: DeskMedicineBooking[] | undefined;
    selectedBookingId?: number | null;
    todayAppointmentPatientIds: number[];
}>();

const emit = defineEmits<{
    (event: 'open-booking', booking: DeskMedicineBooking): void;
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
const deletingBooking = ref<DeskMedicineBooking | null>(null);
const isDeleting = ref(false);

const todayPatientIdSet = computed(
    () => new Set<number>(props.todayAppointmentPatientIds),
);

const isLoading = computed(() => props.bookings === undefined);

const allBookings = computed<DeskMedicineBooking[]>(() => props.bookings ?? []);

function matchesSearch(item: DeskMedicineBooking): boolean {
    const query = searchQuery.value.trim().toLowerCase();

    if (!query) {
        return true;
    }

    const haystack = [
        `#mb-${item.id}`,
        String(item.id),
        item.patientName,
        item.parentName ?? '',
        item.phone ?? '',
        item.city ?? '',
        item.chiefComplaint ?? '',
        item.complaints ?? '',
        item.deliveryAddress ?? '',
        item.fulfillmentLabel,
    ]
        .join(' ')
        .toLowerCase();

    return haystack.includes(query);
}

const matchingBookings = computed<DeskMedicineBooking[]>(() =>
    allBookings.value.filter(matchesSearch),
);

const spotlightBooking = computed<DeskMedicineBooking | null>(
    () => matchingBookings.value[0] ?? null,
);

const spotlightImprovementMeta = computed(() =>
    getImprovementMeta(spotlightBooking.value?.improvementPercentage),
);

const pickupWaitingBookings = computed<DeskMedicineBooking[]>(() =>
    matchingBookings.value.filter(
        (item) =>
            item.fulfillmentType === 'pickup' &&
            item.id !== spotlightBooking.value?.id,
    ),
);

const courierWaitingBookings = computed<DeskMedicineBooking[]>(() =>
    matchingBookings.value.filter(
        (item) =>
            item.fulfillmentType === 'courier' &&
            item.id !== spotlightBooking.value?.id,
    ),
);

function patientMetaLine(booking: DeskMedicineBooking): string {
    return [
        booking.isDependent && booking.parentName
            ? `Dep. of ${booking.parentName}`
            : null,
        booking.age !== null ? `${booking.age}y` : null,
        booking.gender,
        booking.maritalStatus,
        booking.requestedDays ? `${booking.requestedDays}d supply` : null,
    ]
        .filter(Boolean)
        .join(' · ');
}

function openDeleteDialog(booking: DeskMedicineBooking): void {
    deletingBooking.value = booking;
    deleteDialogVisible.value = true;
}

function confirmDelete(): void {
    if (!deletingBooking.value || isDeleting.value) {
        return;
    }

    isDeleting.value = true;
    router.delete(destroyMedicineBookingRoute(deletingBooking.value.id).url, {
        preserveScroll: true,
        onSuccess: () => {
            emit('deleted');
        },
        onFinish: () => {
            isDeleting.value = false;
            deleteDialogVisible.value = false;
            deletingBooking.value = null;
        },
    });
}
</script>

<template>
    <section class="mb-desk-root">
        <!-- Loading State -->
        <div v-if="isLoading" class="mb-desk-grid">
            <div class="mb-desk-primary">
                <Skeleton height="9.5rem" border-radius="12px" />
                <Skeleton height="14rem" border-radius="12px" />
            </div>
            <Skeleton height="18rem" border-radius="12px" />
        </div>

        <!-- 2-Column Booking Desk Workspace (Mirroring Morning/Evening Grid) -->
        <div v-else class="mb-desk-grid">
            <!-- Left Primary Column: Next Request Spotlight + Clinic Pickup Queue -->
            <div class="mb-desk-primary">
                <!-- Priority Spotlight Card (Oldest Pending Request) -->
                <article
                    v-if="spotlightBooking"
                    class="page-card mb-spotlight"
                    :class="{
                        'mb-spotlight--courier':
                            spotlightBooking.fulfillmentType === 'courier',
                    }"
                    @click="emit('open-booking', spotlightBooking)"
                >
                    <div class="mb-spotlight__header">
                        <div class="mb-spotlight__status">
                            <span class="mb-pulse-ring">
                                <span class="mb-pulse-ring__dot"></span>
                            </span>
                            <span>Next Pending Request</span>
                            <span
                                v-if="spotlightBooking.waitingLabel"
                                class="mb-spotlight__age"
                                :class="{
                                    'is-overdue': spotlightBooking.isOverdue24h,
                                }"
                            >
                                · {{ spotlightBooking.waitingLabel }}
                            </span>
                        </div>

                        <div class="mb-spotlight__badges">
                            <button
                                v-if="
                                    spotlightBooking.patientId &&
                                    (spotlightBooking.patientBalanceDue ?? 0) >
                                        0
                                "
                                type="button"
                                class="mb-due-chip"
                                :title="`${spotlightBooking.patientBalanceCount ?? 1} pending balance bill(s) — click to collect`"
                                @click.stop="
                                    emit(
                                        'collect-balance',
                                        spotlightBooking.patientId,
                                        spotlightBooking.patientName,
                                    )
                                "
                            >
                                <i class="pi pi-wallet"></i>
                                <span>
                                    Due
                                    {{
                                        formatDueCurrency(
                                            spotlightBooking.patientBalanceDue ??
                                                0,
                                        )
                                    }}
                                </span>
                            </button>
                            <Tag
                                :value="spotlightBooking.fulfillmentLabel"
                                :severity="
                                    spotlightBooking.fulfillmentType ===
                                    'courier'
                                        ? 'info'
                                        : 'success'
                                "
                                class="mb-desk-tag"
                            />
                            <Tag
                                v-if="
                                    spotlightBooking.patientId !== null &&
                                    todayPatientIdSet.has(
                                        spotlightBooking.patientId,
                                    )
                                "
                                value="Also in today's queue"
                                severity="warn"
                                class="mb-desk-tag"
                            />
                            <Tag
                                v-if="spotlightBooking.medicinesCount > 0"
                                :value="`${spotlightBooking.medicinesCount} draft Rx`"
                                severity="secondary"
                                class="mb-desk-tag"
                            />
                        </div>
                    </div>

                    <div class="mb-spotlight__main">
                        <div
                            class="mb-spotlight__token"
                            :class="{
                                'mb-spotlight__token--courier':
                                    spotlightBooking.fulfillmentType ===
                                    'courier',
                            }"
                        >
                            <span class="mb-spotlight__token-label">REQ</span>
                            <strong class="mb-spotlight__token-num">
                                #{{ spotlightBooking.id }}
                            </strong>
                        </div>

                        <div class="mb-spotlight__info">
                            <h3>{{ spotlightBooking.patientName }}</h3>
                            <p
                                v-if="patientMetaLine(spotlightBooking)"
                                class="mb-spotlight__meta"
                            >
                                {{ patientMetaLine(spotlightBooking) }}
                                <template v-if="spotlightBooking.city">
                                    · {{ spotlightBooking.city }}
                                </template>
                            </p>

                            <div
                                v-if="
                                    spotlightBooking.improvementPercentage !==
                                        null && spotlightImprovementMeta
                                "
                                class="mb-spotlight__meter"
                            >
                                <span
                                    class="mb-improvement-chip"
                                    :style="{
                                        background: spotlightImprovementMeta.bg,
                                        borderColor:
                                            spotlightImprovementMeta.border,
                                        color: spotlightImprovementMeta.text,
                                    }"
                                >
                                    {{
                                        spotlightBooking.improvementPercentage
                                    }}% better ·
                                    {{ spotlightImprovementMeta.label }}
                                </span>
                                <div class="mb-mini-track">
                                    <div
                                        class="mb-mini-track__fill"
                                        :style="{
                                            width: `${spotlightBooking.improvementPercentage}%`,
                                            background:
                                                spotlightImprovementMeta.color,
                                        }"
                                    ></div>
                                </div>
                            </div>

                            <p class="mb-spotlight__reason">
                                <i class="pi pi-comment"></i>
                                <span>
                                    <template
                                        v-if="spotlightBooking.chiefComplaint"
                                    >
                                        <strong>Chief Complaint:</strong>
                                        {{ spotlightBooking.chiefComplaint }}
                                        <template
                                            v-if="spotlightBooking.complaints"
                                        >
                                            · {{ spotlightBooking.complaints }}
                                        </template>
                                    </template>
                                    <template v-else>
                                        {{
                                            spotlightBooking.complaints ||
                                            'No new complaints — repeat ongoing medicine'
                                        }}
                                    </template>
                                </span>
                            </p>

                            <p
                                v-if="
                                    spotlightBooking.fulfillmentType ===
                                        'courier' &&
                                    spotlightBooking.deliveryAddress
                                "
                                class="mb-spotlight__address"
                            >
                                <i class="pi pi-map-marker"></i>
                                <span>{{
                                    spotlightBooking.deliveryAddress
                                }}</span>
                            </p>
                        </div>

                        <div class="mb-spotlight__actions" @click.stop>
                            <Button
                                label="Prescribe"
                                icon="pi pi-arrow-up-right"
                                size="small"
                                class="mb-btn"
                                @click="emit('open-booking', spotlightBooking)"
                            />
                            <Button
                                icon="pi pi-trash"
                                severity="danger"
                                text
                                rounded
                                size="small"
                                aria-label="Delete Medicine Request"
                                title="Delete Medicine Request"
                                @click="openDeleteDialog(spotlightBooking)"
                            />
                        </div>
                    </div>
                </article>

                <!-- Clinic Pickup Queue Panel -->
                <article class="page-card mb-panel">
                    <header class="mb-panel__header">
                        <div class="mb-panel__title-group">
                            <h3 class="panel-title">Clinic Pickup Queue</h3>
                            <span class="mb-count-pill">
                                {{ pickupWaitingBookings.length }}
                            </span>
                        </div>

                        <div class="mb-search">
                            <AdminSearchInput
                                v-model="searchQuery"
                                size="sm"
                                placeholder="Search name, phone, city, #ID..."
                            />
                        </div>
                    </header>

                    <div v-if="pickupWaitingBookings.length" class="mb-list">
                        <article
                            v-for="item in pickupWaitingBookings"
                            :key="item.id"
                            class="mb-queue-row"
                            :class="{
                                'is-overdue': item.isOverdue24h,
                                'is-selected':
                                    props.selectedBookingId === item.id,
                            }"
                            @click="emit('open-booking', item)"
                        >
                            <div class="mb-queue-row__token">#{{ item.id }}</div>

                            <div class="mb-queue-row__body">
                                <div class="mb-queue-row__title-line">
                                    <h4>{{ item.patientName }}</h4>
                                    <button
                                        v-if="
                                            item.patientId &&
                                            (item.patientBalanceDue ?? 0) > 0
                                        "
                                        type="button"
                                        class="mb-due-chip"
                                        :title="`${item.patientBalanceCount ?? 1} pending balance bill(s) — click to collect`"
                                        @click.stop="
                                            emit(
                                                'collect-balance',
                                                item.patientId,
                                                item.patientName,
                                            )
                                        "
                                    >
                                        <i class="pi pi-wallet"></i>
                                        <span>
                                            Due
                                            {{
                                                formatDueCurrency(
                                                    item.patientBalanceDue ?? 0,
                                                )
                                            }}
                                        </span>
                                    </button>
                                    <span
                                        v-if="
                                            item.improvementPercentage !==
                                                null &&
                                            getImprovementMeta(
                                                item.improvementPercentage,
                                            )
                                        "
                                        class="mb-improvement-chip"
                                        :style="{
                                            background: getImprovementMeta(
                                                item.improvementPercentage,
                                            )?.bg,
                                            borderColor: getImprovementMeta(
                                                item.improvementPercentage,
                                            )?.border,
                                            color: getImprovementMeta(
                                                item.improvementPercentage,
                                            )?.text,
                                        }"
                                    >
                                        {{ item.improvementPercentage }}% better
                                    </span>
                                    <Tag
                                        v-if="
                                            item.patientId !== null &&
                                            todayPatientIdSet.has(
                                                item.patientId,
                                            )
                                        "
                                        value="In today's queue"
                                        severity="warn"
                                        class="mb-desk-tag"
                                    />
                                </div>

                                <p class="mb-queue-row__meta">
                                    {{ patientMetaLine(item) }}
                                    <span
                                        v-if="item.waitingLabel"
                                        class="mb-age-text"
                                        :class="{
                                            'is-overdue': item.isOverdue24h,
                                        }"
                                    >
                                        <template v-if="patientMetaLine(item)">
                                            ·
                                        </template>
                                        {{ item.waitingLabel }}
                                    </span>
                                </p>

                                <p class="mb-queue-row__reason">
                                    {{
                                        item.chiefComplaint ||
                                        item.complaints ||
                                        'Repeat ongoing medicine'
                                    }}
                                </p>
                            </div>

                            <div class="mb-queue-row__actions" @click.stop>
                                <Button
                                    outlined
                                    severity="secondary"
                                    size="small"
                                    icon="pi pi-eye"
                                    :label="
                                        item.medicinesCount > 0
                                            ? `Open (${item.medicinesCount})`
                                            : 'Open'
                                    "
                                    class="mb-btn"
                                    @click="emit('open-booking', item)"
                                />
                                <Button
                                    text
                                    rounded
                                    severity="danger"
                                    size="small"
                                    icon="pi pi-trash"
                                    aria-label="Delete Medicine Request"
                                    title="Delete Medicine Request"
                                    @click="openDeleteDialog(item)"
                                />
                            </div>
                        </article>
                    </div>

                    <div v-else class="mb-empty-inline">
                        <span class="mb-empty-inline__icon">
                            <i
                                :class="
                                    searchQuery
                                        ? 'pi pi-search'
                                        : 'pi pi-check-circle'
                                "
                            ></i>
                        </span>
                        <strong>
                            {{
                                searchQuery
                                    ? 'No matching pickup requests'
                                    : spotlightBooking?.fulfillmentType ===
                                        'pickup'
                                      ? 'No other pickup requests waiting'
                                      : 'No clinic pickup requests pending'
                            }}
                        </strong>
                    </div>
                </article>
            </div>

            <!-- Right Sticky Column: Courier Delivery Queue (Mirroring On Hold Panel) -->
            <article class="page-card mb-panel mb-panel--courier">
                <header class="mb-panel__header">
                    <div class="mb-panel__title-group">
                        <h3 class="panel-title">Courier Requests</h3>
                        <span class="mb-count-pill mb-count-pill--courier">
                            {{ courierWaitingBookings.length }}
                        </span>
                    </div>
                </header>

                <div v-if="courierWaitingBookings.length" class="mb-list">
                    <article
                        v-for="item in courierWaitingBookings"
                        :key="item.id"
                        class="mb-queue-row mb-queue-row--courier"
                        :class="{
                            'is-overdue': item.isOverdue24h,
                            'is-selected': props.selectedBookingId === item.id,
                        }"
                        @click="emit('open-booking', item)"
                    >
                        <div
                            class="mb-queue-row__token mb-queue-row__token--courier"
                        >
                            #{{ item.id }}
                        </div>

                        <div class="mb-queue-row__body">
                            <div class="mb-queue-row__title-line">
                                <h4>{{ item.patientName }}</h4>
                                <button
                                    v-if="
                                        item.patientId &&
                                        (item.patientBalanceDue ?? 0) > 0
                                    "
                                    type="button"
                                    class="mb-due-chip"
                                    :title="`${item.patientBalanceCount ?? 1} pending balance bill(s) — click to collect`"
                                    @click.stop="
                                        emit(
                                            'collect-balance',
                                            item.patientId,
                                            item.patientName,
                                        )
                                    "
                                >
                                    <i class="pi pi-wallet"></i>
                                    <span>
                                        Due
                                        {{
                                            formatDueCurrency(
                                                item.patientBalanceDue ?? 0,
                                            )
                                        }}
                                    </span>
                                </button>
                                <span
                                    v-if="
                                        item.improvementPercentage !== null &&
                                        getImprovementMeta(
                                            item.improvementPercentage,
                                        )
                                    "
                                    class="mb-improvement-chip"
                                    :style="{
                                        background: getImprovementMeta(
                                            item.improvementPercentage,
                                        )?.bg,
                                        borderColor: getImprovementMeta(
                                            item.improvementPercentage,
                                        )?.border,
                                        color: getImprovementMeta(
                                            item.improvementPercentage,
                                        )?.text,
                                    }"
                                >
                                    {{ item.improvementPercentage }}%
                                </span>
                            </div>

                            <p class="mb-queue-row__meta">
                                <template v-if="item.requestedDays">
                                    {{ item.requestedDays }}d supply
                                </template>
                                <span
                                    v-if="item.waitingLabel"
                                    class="mb-age-text"
                                    :class="{ 'is-overdue': item.isOverdue24h }"
                                >
                                    <template v-if="item.requestedDays">
                                        ·
                                    </template>
                                    {{ item.waitingLabel }}
                                </span>
                            </p>

                            <p
                                v-if="item.chiefComplaint"
                                class="mb-queue-row__reason"
                            >
                                {{ item.chiefComplaint }}
                            </p>

                            <p
                                v-if="item.deliveryAddress || item.city"
                                class="mb-queue-row__address"
                            >
                                <i class="pi pi-map-marker"></i>
                                <span>{{
                                    item.deliveryAddress || item.city
                                }}</span>
                            </p>
                        </div>

                        <div class="mb-queue-row__actions" @click.stop>
                            <Button
                                outlined
                                severity="info"
                                size="small"
                                icon="pi pi-eye"
                                :label="
                                    item.medicinesCount > 0
                                        ? `Open (${item.medicinesCount})`
                                        : 'Open'
                                "
                                class="mb-btn"
                                @click="emit('open-booking', item)"
                            />
                            <Button
                                text
                                rounded
                                severity="danger"
                                size="small"
                                icon="pi pi-trash"
                                aria-label="Delete Medicine Request"
                                title="Delete Medicine Request"
                                @click="openDeleteDialog(item)"
                            />
                        </div>
                    </article>
                </div>

                <div v-else class="mb-empty-inline mb-empty-inline--compact">
                    <span
                        class="mb-empty-inline__icon mb-empty-inline__icon--soft"
                    >
                        <i class="pi pi-truck"></i>
                    </span>
                    <strong>
                        {{
                            spotlightBooking?.fulfillmentType === 'courier'
                                ? 'No other courier requests'
                                : 'No courier requests'
                        }}
                    </strong>
                </div>
            </article>
        </div>

        <!-- Delete Confirmation Dialog -->
        <Dialog
            v-model:visible="deleteDialogVisible"
            modal
            dismissable-mask
            header="Delete Medicine Request"
            :style="{ width: '420px', maxWidth: '95vw' }"
        >
            <p class="mb-delete-copy">
                Are you sure you want to permanently delete
                <strong>{{ deletingBooking?.patientName }}</strong
                >'s medicine request (<strong>#MB-{{ deletingBooking?.id }}</strong
                >)? This action cannot be undone.
            </p>

            <template #footer>
                <div class="mb-delete-footer">
                    <Button
                        type="button"
                        label="Cancel"
                        severity="secondary"
                        outlined
                        class="mb-btn"
                        :disabled="isDeleting"
                        @click="deleteDialogVisible = false"
                    />
                    <Button
                        type="button"
                        label="Delete Request"
                        icon="pi pi-trash"
                        severity="danger"
                        class="mb-btn"
                        :loading="isDeleting"
                        @click="confirmDelete"
                    />
                </div>
            </template>
        </Dialog>
    </section>
</template>

<style scoped>
.mb-desk-root {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.mb-btn {
    width: auto !important;
    white-space: nowrap;
}

.mb-desk-tag {
    font-size: 0.7rem !important;
    padding: 0.15rem 0.45rem !important;
    white-space: nowrap;
}

/* 2-Column Workspace mirroring Booking.vue .desk-grid */
.mb-desk-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.55fr) minmax(19rem, 0.85fr);
    gap: 1rem;
    align-items: start;
}

.mb-desk-primary {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    min-width: 0;
}

/* Priority Spotlight Card (mirroring Booking.vue .spotlight-card) */
.mb-spotlight {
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

.mb-spotlight--courier {
    border-left-color: var(--p-sky-500);
    background: linear-gradient(
        135deg,
        color-mix(in srgb, var(--p-sky-500) 7%, var(--surface-card)) 0%,
        var(--surface-card) 60%
    );
}

.mb-spotlight:hover {
    box-shadow: 0 10px 24px -18px
        color-mix(in srgb, var(--p-primary-500) 45%, transparent);
}

.mb-spotlight__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.mb-spotlight__status {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    font-size: 0.74rem;
    font-weight: 800;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #b45309;
}

.mb-spotlight__age {
    letter-spacing: 0.02em;
    text-transform: none;
    font-weight: 700;
    color: var(--text-color-secondary);
}

.mb-spotlight__age.is-overdue {
    color: #d97706;
}

.mb-pulse-ring {
    position: relative;
    display: inline-flex;
    width: 0.65rem;
    height: 0.65rem;
}

.mb-pulse-ring::before {
    content: '';
    position: absolute;
    inset: -3px;
    border-radius: 50%;
    background: rgba(245, 158, 11, 0.35);
    animation: mb-pulse-live 1.8s ease-out infinite;
}

.mb-pulse-ring__dot {
    position: relative;
    width: 0.65rem;
    height: 0.65rem;
    border-radius: 50%;
    background: #f59e0b;
}

@keyframes mb-pulse-live {
    0% {
        transform: scale(0.85);
        opacity: 0.9;
    }
    100% {
        transform: scale(1.9);
        opacity: 0;
    }
}

.mb-spotlight__badges {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    flex-wrap: wrap;
}

.mb-spotlight__main {
    display: flex;
    align-items: center;
    gap: 1rem;
}

.mb-spotlight__token {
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

.mb-spotlight__token--courier {
    background: var(--p-sky-600);
    box-shadow: 0 6px 14px -8px
        color-mix(in srgb, var(--p-sky-600) 70%, transparent);
}

.mb-spotlight__token-label {
    font-size: 0.58rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    opacity: 0.85;
}

.mb-spotlight__token-num {
    font-size: 1.25rem;
    font-weight: 800;
    line-height: 1.05;
    font-variant-numeric: tabular-nums;
}

.mb-spotlight__info {
    min-width: 0;
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 0.22rem;
}

.mb-spotlight__info h3 {
    margin: 0;
    font-size: 1.2rem;
    font-weight: 800;
    color: var(--text-color);
    line-height: 1.25;
    word-break: break-word;
}

.mb-spotlight__meta {
    margin: 0;
    font-size: 0.85rem;
    color: var(--text-color-secondary);
}

.mb-spotlight__meter {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    margin-top: 0.2rem;
    flex-wrap: wrap;
}

.mb-mini-track {
    width: 6.5rem;
    height: 0.4rem;
    border-radius: 999px;
    background: var(--surface-200);
    overflow: hidden;
}

.mb-mini-track__fill {
    height: 100%;
    border-radius: 999px;
}

.mb-spotlight__reason,
.mb-spotlight__address {
    margin: 0.2rem 0 0;
    display: inline-flex;
    align-items: flex-start;
    gap: 0.4rem;
    font-size: 0.84rem;
    color: var(--text-color);
    opacity: 0.9;
    line-height: 1.4;
}

.mb-spotlight__reason i {
    margin-top: 0.15rem;
    font-size: 0.78rem;
    color: var(--p-primary-500);
}

.mb-spotlight__address {
    font-size: 0.8rem;
    color: var(--text-color-secondary);
}

.mb-spotlight__address i {
    margin-top: 0.12rem;
    font-size: 0.78rem;
    color: var(--p-sky-600);
}

.mb-spotlight__actions {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    flex-shrink: 0;
}

/* Panels (mirroring Booking.vue .desk-panel) */
.mb-panel {
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
}

.mb-panel--courier {
    position: sticky;
    top: 1.25rem;
}

.mb-panel__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
    padding-bottom: 0.7rem;
    border-bottom: 1px solid var(--surface-border);
}

.mb-panel__title-group {
    display: inline-flex;
    align-items: center;
    gap: 0.55rem;
}

.mb-count-pill {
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

.mb-count-pill--courier {
    background: color-mix(in srgb, var(--p-sky-500) 14%, transparent);
    color: var(--p-sky-700);
}

/* Search (mirroring Booking.vue .desk-search) */
.mb-search {
    position: relative;
    display: inline-flex;
    align-items: center;
    width: min(16.5rem, 100%);
}

.mb-search > i {
    position: absolute;
    left: 0.7rem;
    font-size: 0.82rem;
    color: var(--text-color-secondary);
    pointer-events: none;
}

.mb-search__input {
    width: 100% !important;
    padding-left: 2.1rem !important;
    padding-right: 1.9rem !important;
    border-radius: 8px !important;
    font-size: 0.84rem !important;
}

.mb-search__clear {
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

.mb-search__clear:hover {
    background: var(--surface-hover);
    color: var(--text-color);
}

/* Queue Rows (mirroring Booking.vue .queue-row) */
.mb-list {
    display: flex;
    flex-direction: column;
    gap: 0.6rem;
}

.mb-queue-row {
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
        box-shadow 0.16s ease;
}

.mb-queue-row:hover {
    border-color: color-mix(
        in srgb,
        var(--p-primary-500) 45%,
        var(--surface-border)
    );
    background: color-mix(in srgb, var(--p-primary-50) 20%, var(--surface-card));
    box-shadow: 0 6px 16px -14px rgba(15, 23, 42, 0.3);
}

.mb-queue-row--courier {
    border-color: color-mix(
        in srgb,
        var(--p-sky-400) 40%,
        var(--surface-border)
    );
    background: color-mix(in srgb, var(--p-sky-50) 26%, var(--surface-card));
}

.mb-queue-row--courier:hover {
    border-color: var(--p-sky-500);
    background: color-mix(in srgb, var(--p-sky-50) 50%, var(--surface-card));
}

.mb-queue-row.is-overdue {
    border-left: 3px solid var(--p-amber-500);
}

.mb-queue-row.is-selected {
    outline: 2px solid color-mix(in srgb, var(--p-primary-500) 35%, transparent);
    outline-offset: 1px;
}

.mb-queue-row__token {
    display: flex;
    align-items: center;
    justify-content: center;
    min-width: 2.65rem;
    height: 2.65rem;
    padding: 0 0.35rem;
    flex-shrink: 0;
    border-radius: 9px;
    background: var(--surface-100);
    color: var(--text-color);
    font-weight: 800;
    font-size: 0.9rem;
    font-variant-numeric: tabular-nums;
}

.mb-queue-row__token--courier {
    background: color-mix(in srgb, var(--p-sky-500) 14%, transparent);
    color: var(--p-sky-700);
}

.mb-queue-row__body {
    min-width: 0;
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
}

.mb-queue-row__title-line {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
}

.mb-queue-row__title-line h4 {
    margin: 0;
    font-size: 0.98rem;
    font-weight: 700;
    color: var(--text-color);
    line-height: 1.3;
    word-break: break-word;
}

.mb-improvement-chip {
    display: inline-flex;
    align-items: center;
    padding: 0.12rem 0.45rem;
    border: 1px solid transparent;
    border-radius: 999px;
    font-size: 0.7rem;
    font-weight: 700;
    white-space: nowrap;
}

.mb-queue-row__meta {
    margin: 0;
    font-size: 0.8rem;
    color: var(--text-color-secondary);
    line-height: 1.35;
}

.mb-age-text.is-overdue {
    color: #d97706;
    font-weight: 700;
}

.mb-queue-row__reason {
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

.mb-queue-row__address {
    margin: 0.12rem 0 0;
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    font-size: 0.77rem;
    color: var(--text-color-secondary);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.mb-queue-row__address i {
    font-size: 0.74rem;
    color: var(--p-sky-600);
    flex-shrink: 0;
}

.mb-queue-row__actions {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    flex-shrink: 0;
}

/* Empty States */
.mb-empty-card {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.55rem;
    padding: 3rem 1.5rem;
    text-align: center;
}

.mb-empty-card h3 {
    margin: 0;
    font-size: 1.05rem;
    font-weight: 700;
    color: var(--text-color);
}

.mb-empty-card p {
    margin: 0 0 0.35rem;
    max-width: 28rem;
    font-size: 0.86rem;
    color: var(--text-color-secondary);
    line-height: 1.5;
}

.mb-empty__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 3.1rem;
    height: 3.1rem;
    border-radius: 50%;
    background: color-mix(in srgb, var(--p-primary-500) 12%, transparent);
    color: var(--p-primary-600);
    font-size: 1.35rem;
}

.mb-empty-inline {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    padding: 1.75rem 1rem;
    text-align: center;
    color: var(--text-color-secondary);
}

.mb-empty-inline--compact {
    padding: 1.5rem 0.75rem;
}

.mb-empty-inline__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.5rem;
    height: 2.5rem;
    border-radius: 50%;
    background: var(--surface-100);
    color: var(--p-primary-500);
    font-size: 1.05rem;
}

.mb-empty-inline__icon--soft {
    color: var(--p-sky-500);
}

.mb-empty-inline strong {
    font-size: 0.88rem;
    font-weight: 700;
    color: var(--text-color);
}

.mb-delete-copy {
    margin: 0;
    font-size: 0.9rem;
    line-height: 1.55;
    color: var(--text-color-secondary);
}

.mb-delete-copy strong {
    color: var(--text-color);
}

.mb-delete-footer {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.5rem;
}

.mb-due-chip {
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

.mb-due-chip:hover {
    background: color-mix(in srgb, var(--p-amber-500) 22%, transparent);
    border-color: var(--p-amber-500);
}

.mb-due-chip i {
    font-size: 0.7rem;
}

:global(.app-dark) .mb-due-chip,
:global(.dark) .mb-due-chip {
    color: var(--p-amber-300);
}

@media (max-width: 1024px) {
    .mb-desk-grid {
        grid-template-columns: 1fr;
    }

    .mb-panel--courier {
        position: static;
    }
}

@media (max-width: 640px) {
    .mb-spotlight {
        padding: 0.95rem;
    }

    .mb-spotlight__main {
        flex-wrap: wrap;
        align-items: flex-start;
    }

    .mb-spotlight__token {
        width: 3.1rem;
        height: 3.1rem;
    }

    .mb-spotlight__token-num {
        font-size: 1.05rem;
    }

    .mb-spotlight__actions {
        width: 100%;
        padding-top: 0.65rem;
        border-top: 1px solid var(--surface-border);
    }

    .mb-spotlight__actions .mb-btn {
        flex: 1;
        justify-content: center;
    }

    .mb-search {
        width: 100%;
    }

    .mb-queue-row {
        flex-wrap: wrap;
        align-items: flex-start;
        gap: 0.65rem;
        padding: 0.75rem;
    }

    .mb-queue-row__token {
        min-width: 2.35rem;
        height: 2.35rem;
        font-size: 0.84rem;
    }

    .mb-queue-row__actions {
        width: 100%;
        padding-top: 0.5rem;
        border-top: 1px solid var(--surface-border);
    }

    .mb-queue-row__actions .mb-btn {
        flex: 1;
        justify-content: center;
    }
}
</style>
