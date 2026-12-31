<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import {
    Building2,
    Calendar,
    Check,
    CheckCircle2,
    Clock,
    History,
    Inbox,
    ListFilter,
    MapPin,
    MessageSquare,
    Package,
    Pill,
    Plus,
    RotateCcw,
    Send,
    TrendingUp,
    Truck,
    Users,
    X,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import { useToast } from 'primevue/usetoast';
import { computed, onUnmounted, ref } from 'vue';
import http, { pushToast } from '@/lib/http';
import { getImprovementMeta } from '@/lib/improvement';
import {
    destroy as destroyMedicineBooking,
    index as bookMedicine,
} from '@/routes/patient/medicines';

type ActiveBookingSummary = {
    id: number;
    status: string;
    statusLabel: string;
    fulfillmentType: string;
    fulfillmentLabel: string;
    improvementPercentage: number | null;
    requestedDays: number | null;
};

type BookablePatient = {
    id: number;
    name: string;
    shortName: string;
    hasPriorHistory: boolean;
    defaultAddress: string;
    activeBooking: ActiveBookingSummary | null;
};

type DispensedMedicine = {
    id: string;
    label: string;
    name: string;
    category: string;
    size: string;
    quantity: number;
};

type MedicineBookingItem = {
    id: number;
    patientId: number;
    patientName: string;
    fulfillmentType: string;
    fulfillmentLabel: string;
    improvementPercentage: number | null;
    status: string;
    statusLabel: string;
    deliveryAddress: string | null;
    requestedDays: number | null;
    complaints: string | null;
    medicines: DispensedMedicine[];
    daysPrescription: number | null;
    followUpDate: string | null;
    medicationInstructions: string | null;
    amount: string | null;
    paidAmount?: number;
    balanceDue?: number;
    paymentStatus: string;
    paymentType: string | null;
    canCancel: boolean;
    createdAtLabel: string | null;
};


const props = defineProps<{
    bookablePatients: BookablePatient[];
    defaultPatientId: number;
    bookings: MedicineBookingItem[];
    activeBookingsCount: number;
    totalBookingsCount: number;
    familyChannelToken: string;
    initialMemberId?: number | null;
    initialFilter?: 'active' | 'past' | 'all' | null;
}>();

defineOptions({
    layout: {
        title: 'My Medicine Bookings',
    },
});

const toast = useToast();
let isPageActive = true;

onUnmounted(() => {
    isPageActive = false;
});

const isActiveStatus = (status: string): boolean =>
    ['pending', 'ready', 'dispatched'].includes(status);

const hasActiveBookings = computed(() =>
    props.bookings.some((b) => isActiveStatus(b.status)),
);

const bookingFilter = ref<'active' | 'past' | 'all'>(
    props.initialFilter ?? (hasActiveBookings.value ? 'active' : 'all'),
);
const selectedMemberFilterId = ref<number | null>(
    props.initialMemberId &&
        props.bookablePatients.some((p) => p.id === props.initialMemberId)
        ? props.initialMemberId
        : null,
);

const cancellingBooking = ref<MedicineBookingItem | null>(null);
const cancelDialogVisible = ref(false);
const cancelProcessing = ref(false);

const hasMultiplePatients = computed(() => props.bookablePatients.length > 1);

const activeBookings = computed(() =>
    props.bookings.filter((b) => isActiveStatus(b.status)),
);

const pastBookings = computed(() =>
    props.bookings.filter((b) => !isActiveStatus(b.status)),
);

const memberScopedBookings = computed(() => {
    if (selectedMemberFilterId.value === null) {
        return props.bookings;
    }

    return props.bookings.filter(
        (b) => b.patientId === selectedMemberFilterId.value,
    );
});

const memberActiveCount = computed(
    () =>
        memberScopedBookings.value.filter((b) => isActiveStatus(b.status))
            .length,
);

const memberPastCount = computed(
    () =>
        memberScopedBookings.value.filter((b) => !isActiveStatus(b.status))
            .length,
);

const visibleBookings = computed(() => {
    if (bookingFilter.value === 'active') {
        return memberScopedBookings.value.filter((b) =>
            isActiveStatus(b.status),
        );
    }

    if (bookingFilter.value === 'past') {
        return memberScopedBookings.value.filter(
            (b) => !isActiveStatus(b.status),
        );
    }

    return memberScopedBookings.value;
});

const countBookingsForMember = (memberId: number | null): number => {
    const source =
        bookingFilter.value === 'active'
            ? activeBookings.value
            : bookingFilter.value === 'past'
              ? pastBookings.value
              : props.bookings;

    if (memberId === null) {
        return source.length;
    }

    return source.filter((b) => b.patientId === memberId).length;
};

const memberHasActiveBooking = (patientId: number): boolean =>
    Boolean(
        props.bookablePatients.find((p) => p.id === patientId)?.activeBooking,
    );

const memberInitial = (name: string): string =>
    name.trim().charAt(0).toUpperCase() || '?';

const reorderFromPastBooking = (booking: MedicineBookingItem): void => {
    const days = booking.daysPrescription || booking.requestedDays || 15;
    const mode = booking.fulfillmentType === 'courier' ? 'courier' : 'pickup';

    router.visit(
        bookMedicine({
            query: {
                member: booking.patientId,
                mode,
                days,
            },
        }).url,
    );
};

const openCancelDialog = (booking: MedicineBookingItem): void => {
    cancellingBooking.value = booking;
    cancelDialogVisible.value = true;
};

const confirmCancel = async (): Promise<void> => {
    if (!cancellingBooking.value || cancelProcessing.value) {
        return;
    }

    cancelProcessing.value = true;

    try {
        const { data } = await http.delete(
            destroyMedicineBooking(cancellingBooking.value.id).url,
        );

        pushToast(toast, data.toast);
        cancelDialogVisible.value = false;
        cancellingBooking.value = null;
        router.reload({
            only: [
                'bookablePatients',
                'bookings',
                'activeBookingsCount',
                'totalBookingsCount',
            ],
        });
    } catch (error: unknown) {
        const err = error as { response?: { data?: { message?: string } } };

        pushToast(toast, {
            type: 'error',
            message:
                err.response?.data?.message ??
                'Could not cancel medicine booking. Please refresh and try again.',
        });
    } finally {
        cancelProcessing.value = false;
    }
};

useEcho(
    `patient.medicine-bookings.${props.familyChannelToken}`,
    'MedicineBookingUpdated',
    () => {
        if (!isPageActive) {
            return;
        }

        router.reload({
            only: [
                'bookablePatients',
                'bookings',
                'activeBookingsCount',
                'totalBookingsCount',
            ],
        });
    },
);

const statusTone = (
    status: string,
): 'brand' | 'info' | 'warn' | 'danger' => {
    switch (status) {
        case 'ready':
        case 'dispatched':
            return 'info';
        case 'completed':
            return 'brand';
        case 'cancelled':
            return 'danger';
        default:
            return 'warn';
    }
};

const statusGuidance = (
    booking: MedicineBookingItem,
): { icon: LucideIcon; tone: string; text: string } | null => {
    if (booking.status === 'pending') {
        return {
            icon: Clock,
            tone: 'amber',
            text: 'Request received — the doctor is reviewing your progress and prescribing your medicines.',
        };
    }

    if (booking.status === 'ready') {
        if (booking.fulfillmentType === 'courier') {
            return {
                icon: Package,
                tone: 'sky',
                text: 'Doctor has prescribed your medicines — clinic staff is packing them for courier dispatch.',
            };
        }

        return {
            icon: CheckCircle2,
            tone: 'emerald',
            text: 'Doctor has prescribed your medicines — they are at the clinic counter for packing & pickup.',
        };
    }

    if (booking.status === 'dispatched') {
        return {
            icon: Send,
            tone: 'sky',
            text: 'Your medicine parcel has been dispatched to your delivery address.',
        };
    }

    return null;
};

const progressStepsForOrder = (
    booking: MedicineBookingItem,
): Array<{ label: string; state: 'done' | 'current' | 'upcoming' }> => {
    const isCourier = booking.fulfillmentType === 'courier';
    const labels = isCourier
        ? ['Requested', 'Packing', 'Dispatched', 'Delivered']
        : ['Requested', 'Ready at Counter', 'Collected'];

    let activeIndex = 0;

    if (isCourier) {
        if (booking.status === 'ready') {
            activeIndex = 1;
        } else if (booking.status === 'dispatched') {
            activeIndex = 2;
        } else if (booking.status === 'completed') {
            activeIndex = 4;
        }
    } else {
        if (booking.status === 'ready') {
            activeIndex = 1;
        } else if (booking.status === 'completed') {
            activeIndex = 3;
        }
    }

    return labels.map((label, idx) => ({
        label,
        state:
            idx < activeIndex
                ? 'done'
                : idx === activeIndex
                  ? 'current'
                  : 'upcoming',
    }));
};

const progressPercent = (booking: MedicineBookingItem): number => {
    if (booking.status === 'completed') {
        return 100;
    }

    if (booking.fulfillmentType === 'courier') {
        if (booking.status === 'dispatched') {
            return 72;
        }

        if (booking.status === 'ready') {
            return 40;
        }

        return 12;
    }

    if (booking.status === 'ready') {
        return 55;
    }

    return 15;
};

const formatCurrency = (amount: string | number | null | undefined): string => {
    const num = Number(amount ?? 0);

    if (!Number.isFinite(num) || num <= 0) {
        return '₹0';
    }

    return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency: 'INR',
        maximumFractionDigits: num % 1 === 0 ? 0 : 2,
    }).format(num);
};
</script>

<template>
    <div class="medicine-orders-page">
        <Head title="My Medicine Bookings" />

        <!-- Borderless Clean Header -->
        <header class="medicine-hero-bar">
            <div class="care-page-header__copy">
                <span class="care-page-header__eyebrow">Pharmacy</span>
                <h1 class="care-page-header__title">My Medicine Bookings</h1>
                <p class="care-page-header__sub">
                    Track refill preparation, counter pickup status, and courier
                    dispatch.
                </p>
            </div>
        </header>

        <!-- Orders Filter Toolbar -->
        <div v-if="bookings.length > 0" class="care-card orders-toolbar">
            <div class="orders-toolbar__main">
                <div class="subfilter-pills" role="tablist">
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="bookingFilter === 'active'"
                        class="subfilter-pill"
                        :class="{ 'is-active': bookingFilter === 'active' }"
                        @click="bookingFilter = 'active'"
                    >
                        <Clock :size="14" aria-hidden="true" />
                        <span>Active</span>
                        <span class="subfilter-pill__count">
                            {{ memberActiveCount }}
                        </span>
                    </button>

                    <button
                        type="button"
                        role="tab"
                        :aria-selected="bookingFilter === 'past'"
                        class="subfilter-pill"
                        :class="{ 'is-active': bookingFilter === 'past' }"
                        @click="bookingFilter = 'past'"
                    >
                        <History :size="14" aria-hidden="true" />
                        <span>Past</span>
                        <span class="subfilter-pill__count">
                            {{ memberPastCount }}
                        </span>
                    </button>

                    <button
                        type="button"
                        role="tab"
                        :aria-selected="bookingFilter === 'all'"
                        class="subfilter-pill"
                        :class="{ 'is-active': bookingFilter === 'all' }"
                        @click="bookingFilter = 'all'"
                    >
                        <ListFilter :size="14" aria-hidden="true" />
                        <span>All</span>
                        <span class="subfilter-pill__count">
                            {{ memberScopedBookings.length }}
                        </span>
                    </button>
                </div>

                <div class="orders-toolbar__right">
                    <span class="orders-live-pill">
                        <span class="orders-live-pill__dot"></span>
                        Live Updates
                    </span>
                </div>
            </div>

            <!-- Family Member Chips -->
            <div
                v-if="hasMultiplePatients"
                class="orders-toolbar__family"
                aria-label="Filter medicine bookings by family member"
            >
                <span class="family-filter-label">
                    <Users :size="13" aria-hidden="true" />
                    Member
                </span>
                <div class="family-filter-chips">
                    <button
                        type="button"
                        class="family-chip"
                        :class="{
                            'is-active': selectedMemberFilterId === null,
                        }"
                        @click="selectedMemberFilterId = null"
                    >
                        <span>All Family</span>
                        <span class="family-chip__count">
                            {{ countBookingsForMember(null) }}
                        </span>
                    </button>

                    <button
                        v-for="member in bookablePatients"
                        :key="member.id"
                        type="button"
                        class="family-chip family-chip--member"
                        :class="{
                            'is-active': selectedMemberFilterId === member.id,
                        }"
                        @click="selectedMemberFilterId = member.id"
                    >
                        <span class="family-chip__avatar">
                            {{ memberInitial(member.shortName) }}
                        </span>
                        <span
                            class="family-chip__name"
                            :title="member.shortName"
                        >
                            {{ member.shortName }}
                        </span>
                        <span class="family-chip__count">
                            {{ countBookingsForMember(member.id) }}
                        </span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Empty State: No bookings at all -->
        <div v-if="bookings.length === 0" class="care-card orders-empty">
            <span class="orders-empty__icon">
                <Package :size="22" aria-hidden="true" />
            </span>
            <strong>No medicine bookings yet</strong>
            <p>
                Order a medicine refill or share new complaints — for clinic
                pickup or courier delivery.
            </p>
            <Link
                :href="bookMedicine()"
                class="order-action-btn order-action-btn--primary"
            >
                <Plus :size="15" aria-hidden="true" />
                <span>Book Medicine Now</span>
            </Link>
        </div>

        <!-- Empty State: None matching current filter -->
        <div
            v-else-if="visibleBookings.length === 0"
            class="care-card orders-empty"
        >
            <span class="orders-empty__icon">
                <Inbox :size="22" aria-hidden="true" />
            </span>
            <strong>
                No
                {{
                    bookingFilter === 'active'
                        ? 'active'
                        : bookingFilter === 'past'
                          ? 'past'
                          : ''
                }}
                medicine bookings
            </strong>
            <p>
                {{
                    bookingFilter === 'active'
                        ? 'You have no active medicine requests right now.'
                        : 'Try viewing all orders or place a new medicine refill.'
                }}
            </p>
            <div class="orders-empty__actions">
                <button
                    v-if="bookingFilter !== 'all'"
                    type="button"
                    class="order-action-btn order-action-btn--outline"
                    @click="
                        bookingFilter = 'all';
                        selectedMemberFilterId = null;
                    "
                >
                    <span>Show All Orders</span>
                </button>
                <Link
                    :href="bookMedicine()"
                    class="order-action-btn order-action-btn--primary"
                >
                    <Plus :size="15" aria-hidden="true" />
                    <span>Book Medicine</span>
                </Link>
            </div>
        </div>

        <!-- Bookings Grid -->
        <div
            v-else
            class="orders-grid"
            :class="{ 'orders-grid--single': visibleBookings.length === 1 }"
        >
            <article
                v-for="item in visibleBookings"
                :key="item.id"
                class="care-card order-card"
                :class="{
                    'order-card--active': isActiveStatus(item.status),
                    'order-card--cancelled': item.status === 'cancelled',
                }"
            >
                <div class="order-card__top">
                    <div class="order-card__identity">
                        <span
                            class="order-card__avatar"
                            :class="{
                                'is-active': isActiveStatus(item.status),
                            }"
                        >
                            {{ memberInitial(item.patientName) }}
                        </span>
                        <div class="order-card__who">
                            <strong>{{ item.patientName }}</strong>
                            <span class="order-card__meta">
                                Order #MB-{{ item.id }} ·
                                {{ item.createdAtLabel }}
                            </span>
                        </div>
                    </div>
                    <span
                        class="order-status-chip"
                        :class="`is-${statusTone(item.status)}`"
                    >
                        {{ item.statusLabel }}
                    </span>
                </div>

                <!-- Connected Visual Progress Tracker -->
                <div
                    v-if="item.status !== 'cancelled'"
                    class="order-tracker"
                    aria-label="Order progress"
                >
                    <div class="order-tracker__bar">
                        <div
                            class="order-tracker__fill"
                            :style="{ width: `${progressPercent(item)}%` }"
                        ></div>
                    </div>
                    <div
                        class="order-tracker__steps"
                        :class="{
                            'order-tracker__steps--four':
                                item.fulfillmentType === 'courier',
                        }"
                    >
                        <div
                            v-for="(step, idx) in progressStepsForOrder(item)"
                            :key="step.label"
                            class="order-step"
                            :class="`is-${step.state}`"
                        >
                            <span class="order-step__dot">
                                <Check
                                    v-if="step.state === 'done'"
                                    :size="12"
                                    :stroke-width="2.5"
                                    aria-hidden="true"
                                />
                                <span v-else>{{ idx + 1 }}</span>
                            </span>
                            <span class="order-step__label">
                                {{ step.label }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Plain-English Status Callout for Active Orders -->
                <div
                    v-if="statusGuidance(item)"
                    class="order-guidance"
                    :class="`order-guidance--${statusGuidance(item)?.tone}`"
                >
                    <component
                        :is="statusGuidance(item)!.icon"
                        :size="16"
                        class="order-guidance__icon"
                        aria-hidden="true"
                    />
                    <span>{{ statusGuidance(item)?.text }}</span>
                </div>

                <!-- Quick Metadata Badges -->
                <div class="order-card__badges">
                    <span class="order-pill">
                        <Truck
                            v-if="item.fulfillmentType === 'courier'"
                            :size="12"
                            aria-hidden="true"
                        />
                        <Building2 v-else :size="12" aria-hidden="true" />
                        {{ item.fulfillmentLabel }}
                    </span>
                    <span
                        v-if="
                            item.improvementPercentage !== null &&
                            getImprovementMeta(item.improvementPercentage)
                        "
                        class="order-pill"
                        :style="{
                            background: getImprovementMeta(
                                item.improvementPercentage,
                            )?.bg,
                            color: getImprovementMeta(
                                item.improvementPercentage,
                            )?.text,
                        }"
                    >
                        <TrendingUp :size="12" aria-hidden="true" />
                        {{ item.improvementPercentage }}% better
                    </span>
                    <span
                        v-if="item.daysPrescription || item.requestedDays"
                        class="order-pill"
                    >
                        <Clock :size="12" aria-hidden="true" />
                        {{ item.daysPrescription || item.requestedDays }}
                        days
                    </span>
                    <span
                        v-if="item.followUpDate"
                        class="order-pill order-pill--teal"
                    >
                        <Calendar :size="12" aria-hidden="true" />
                        Follow-up: {{ item.followUpDate }}
                    </span>
                </div>

                <!-- Delivery Address & New Complaints -->
                <div
                    v-if="item.deliveryAddress || item.complaints"
                    class="order-card__details"
                >
                    <p v-if="item.deliveryAddress" class="order-card__line">
                        <span
                            ><MapPin :size="12" aria-hidden="true" />
                            Address:</span
                        >
                        {{ item.deliveryAddress }}
                    </p>
                    <p v-if="item.complaints" class="order-card__line">
                        <span
                            ><MessageSquare :size="12" aria-hidden="true" />
                            Complaints:</span
                        >
                        {{ item.complaints }}
                    </p>
                </div>

                <!-- Dispensed Medicines, Doctor Instructions & Billing -->
                <div
                    v-if="
                        item.medicines.length > 0 ||
                        item.medicationInstructions ||
                        item.amount
                    "
                    class="order-dispensed-box"
                >
                    <div class="order-dispensed-box__header">
                        <span class="order-dispensed-box__title">
                            <CheckCircle2 :size="14" aria-hidden="true" />
                            Dispensed Medicines
                        </span>
                        <span
                            v-if="item.medicines.length > 0"
                            class="order-dispensed-box__count"
                        >
                            {{ item.medicines.length }}
                            {{
                                item.medicines.length === 1
                                    ? 'medicine'
                                    : 'medicines'
                            }}
                        </span>
                    </div>

                    <div
                        v-if="item.medicines.length > 0"
                        class="order-med-chips"
                    >
                        <span
                            v-for="med in item.medicines"
                            :key="med.id"
                            class="order-med-chip"
                        >
                            <Pill :size="12" aria-hidden="true" />
                            {{ med.label }}
                            <small v-if="med.quantity > 1">
                                ×{{ med.quantity }}
                            </small>
                        </span>
                    </div>

                    <p
                        v-if="item.medicationInstructions"
                        class="order-instruction-box"
                    >
                        <strong>Instructions:</strong>
                        {{ item.medicationInstructions }}
                    </p>

                    <div v-if="item.amount" class="order-card__fee">
                        <span>
                            Total Fee:
                            <b>{{ formatCurrency(item.amount) }}</b>
                        </span>
                        <span
                            class="order-status-chip"
                            :class="
                                item.paymentStatus === 'paid'
                                    ? 'is-brand'
                                    : 'is-warn'
                            "
                        >
                            {{
                                item.paymentStatus === 'paid'
                                    ? `Paid (${item.paymentType || 'Clinic'})`
                                    : item.paymentStatus === 'partial'
                                      ? `Paid ${formatCurrency(item.paidAmount ?? 0)} · ${formatCurrency(item.balanceDue ?? 0)} Due`
                                      : `Balance Due (${formatCurrency(item.balanceDue ?? item.amount)})`
                            }}
                        </span>
                    </div>
                </div>

                <!-- Card Actions Footer -->
                <div
                    v-if="
                        item.canCancel ||
                        (item.status === 'completed' &&
                            !memberHasActiveBooking(item.patientId))
                    "
                    class="order-card__actions"
                >
                    <button
                        v-if="item.canCancel"
                        type="button"
                        class="order-row-btn order-row-btn--danger"
                        @click="openCancelDialog(item)"
                    >
                        <X :size="13" aria-hidden="true" />
                        <span>Cancel Request</span>
                    </button>
                    <button
                        v-if="
                            item.status === 'completed' &&
                            !memberHasActiveBooking(item.patientId)
                        "
                        type="button"
                        class="order-row-btn order-row-btn--brand"
                        @click="reorderFromPastBooking(item)"
                    >
                        <RotateCcw :size="13" aria-hidden="true" />
                        <span>Order Refill Again</span>
                    </button>
                </div>
            </article>
        </div>

        <!-- Cancel Confirmation Dialog -->
        <Dialog
            v-model:visible="cancelDialogVisible"
            modal
            dismissable-mask
            header="Cancel Medicine Booking"
            :style="{ width: '420px', maxWidth: '95vw' }"
        >
            <p class="cancel-dialog-copy">
                Are you sure you want to cancel medicine booking
                <strong>#MB-{{ cancellingBooking?.id }}</strong> for
                <strong>{{ cancellingBooking?.patientName }}</strong
                >?
            </p>
            <template #footer>
                <div class="cancel-dialog-actions">
                    <Button
                        type="button"
                        label="Keep Request"
                        severity="secondary"
                        outlined
                        class="btn-auto"
                        :disabled="cancelProcessing"
                        @click="cancelDialogVisible = false"
                    />
                    <Button
                        type="button"
                        label="Yes, Cancel"
                        severity="danger"
                        icon="pi pi-times"
                        class="btn-auto"
                        :loading="cancelProcessing"
                        @click="confirmCancel"
                    />
                </div>
            </template>
        </Dialog>
    </div>
</template>

<style scoped>
.medicine-orders-page {
    display: flex;
    flex-direction: column;
    gap: 1.05rem;
}

.medicine-orders-page :deep(.p-button:not(.w-full)) {
    width: auto;
    flex-shrink: 0;
    white-space: nowrap;
}

.btn-auto {
    width: auto !important;
    white-space: nowrap !important;
    min-height: 2.65rem !important;
    border-radius: 12px !important;
}

/* Hero Bar */
.medicine-hero-bar {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
}

.care-page-header__copy {
    display: flex;
    flex-direction: column;
    gap: 0.22rem;
}

.care-page-header__eyebrow {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: var(--mc-brand, #0b6e5c);
}

.care-page-header__sub {
    margin: 0;
    font-size: 13.5px;
    color: var(--mc-ink-2, #4c5b61);
    line-height: 1.5;
}

.care-page-header__title {
    margin: 0;
    font-size: clamp(1.48rem, 2.2vw, 1.85rem);
    font-weight: 700;
    letter-spacing: -0.028em;
    color: var(--mc-ink, #11181c);
    line-height: 1.15;
}

.care-card {
    background-color: var(--mc-glass-bg, rgba(255, 255, 255, 0.46));
    background-image: var(--mc-glass-sheen);
    border: 1px solid var(--mc-glass-border, rgba(255, 255, 255, 0.86));
    border-radius: var(--mc-radius-card, 20px);
    box-shadow: var(--mc-glass-shadow, var(--card-shadow));
}

/* Toolbar */
.orders-toolbar {
    padding: 0.95rem 1.2rem;
    display: flex;
    flex-direction: column;
    gap: 0.72rem;
}

.orders-toolbar__main {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.subfilter-pills {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    padding: 4px;
    border-radius: 999px;
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    flex-wrap: wrap;
}

.subfilter-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 32px;
    padding: 0 14px;
    border-radius: 999px;
    border: none;
    background: transparent;
    color: var(--mc-ink-2, #4c5b61);
    font-family: inherit;
    font-size: 13px;
    font-weight: 600;
    white-space: nowrap;
    flex-shrink: 0;
    cursor: pointer;
    transition: color 0.15s ease, background-color 0.15s ease;
}

.subfilter-pill:hover {
    color: var(--mc-ink, #11181c);
}

.subfilter-pill.is-active {
    background: var(--mc-pill-dark, #141c1f);
    color: var(--mc-pill-dark-ink, #ffffff);
}

.subfilter-pill__count {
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

.subfilter-pill.is-active .subfilter-pill__count {
    background: rgba(255, 255, 255, 0.22);
    color: #ffffff;
}

.orders-toolbar__right {
    display: inline-flex;
    align-items: center;
    gap: 0.65rem;
    flex-wrap: wrap;
}

.orders-live-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.38rem;
    padding: 0.28rem 0.68rem;
    border-radius: 999px;
    background: var(--mc-brand-soft, #e9f7f2);
    border: 1px solid var(--mc-brand-border, #bfe8db);
    font-size: 0.76rem;
    font-weight: 800;
    color: var(--mc-brand, #0b6e5c);
    white-space: nowrap;
    flex-shrink: 0;
}

.orders-live-pill__dot {
    width: 0.44rem;
    height: 0.44rem;
    border-radius: 999px;
    background: #10b981;
    box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.22);
}

.orders-toolbar__family {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    flex-wrap: wrap;
    padding-top: 0.65rem;
    border-top: 1px solid var(--mc-line, #e4ebe8);
}

.family-filter-label {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    font-size: 0.8rem;
    font-weight: 800;
    color: var(--mc-ink-2, #4b5c62);
}

.family-filter-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
}

.family-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    max-width: 100%;
    overflow: hidden;
    height: 32px;
    padding: 0 10px;
    border-radius: 8px;
    border: 1px solid var(--mc-line-strong, rgba(15, 23, 26, 0.13));
    background: var(--mc-surface, #ffffff);
    color: var(--mc-ink, #11181c);
    font-family: inherit;
    font-size: 12.5px;
    font-weight: 600;
    white-space: nowrap;
    flex-shrink: 0;
    cursor: pointer;
    transition: all 0.15s ease;
}

.family-chip--member {
    padding-left: 5px;
}

.family-chip__name {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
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
    width: 1.45rem;
    height: 1.45rem;
    border-radius: 999px;
    background: var(--mc-brand-soft, #e9f7f2);
    color: var(--mc-brand, #0b6e5c);
    font-size: 0.72rem;
    font-weight: 800;
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.family-chip.is-active .family-chip__avatar {
    background: #0b6e5c;
    color: #ffffff;
}

.family-chip__count {
    font-size: 0.72rem;
    font-weight: 800;
    padding: 0.06rem 0.38rem;
    border-radius: 999px;
    background: var(--mc-surface, #ffffff);
    color: var(--mc-ink-2, #4c5b61);
    flex-shrink: 0;
}

.family-chip.is-active .family-chip__count {
    background: #0b6e5c;
    color: #ffffff;
}

/* Empty State */
.orders-empty {
    padding: 2.75rem 1.5rem;
    text-align: center;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.55rem;
    color: var(--mc-ink-2, #4b5c62);
}

.orders-empty__icon {
    width: 3.5rem;
    height: 3.5rem;
    border-radius: 16px;
    background: var(--mc-brand-soft, #e9f7f2);
    color: var(--mc-brand, #0b6e5c);
    display: grid;
    place-items: center;
    font-size: 1.5rem;
}

.orders-empty strong {
    font-size: 1.1rem;
    color: var(--mc-ink, #11181c);
}

.orders-empty p {
    margin: 0;
    font-size: 0.92rem;
    max-width: 26rem;
}

.orders-empty__actions {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.55rem;
    margin-top: 0.4rem;
    flex-wrap: wrap;
}

/* Orders Grid */
.orders-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 1rem;
    align-items: start;
}

.orders-grid--single {
    grid-template-columns: minmax(0, 1fr);
}

.order-card {
    padding: 1.15rem 1.25rem;
    display: flex;
    flex-direction: column;
    gap: 0.82rem;
    transition: border-color 0.15s ease;
}

.order-card:hover {
    border-color: var(--mc-brand-border, #bfe8db);
}

.order-card--active {
    border-color: var(--mc-brand-border, #bfe8db);
    border-top: 3px solid var(--mc-brand, #0b6e5c);
    background: var(--mc-surface, #ffffff);
}

.order-status-chip {
    display: inline-flex;
    align-items: center;
    padding: 3px 9px;
    border-radius: 6px;
    font-size: 11.5px;
    font-weight: 600;
    white-space: nowrap;
    flex-shrink: 0;
}

.order-status-chip.is-brand {
    background: var(--mc-brand-soft, #e9f7f2);
    border: 1px solid var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
}

.order-status-chip.is-warn {
    background: var(--mc-warn-bg, #fefaf0);
    border: 1px solid var(--mc-warn-border, #f3d79e);
    color: var(--mc-warn-ink, #92400e);
}

.order-status-chip.is-danger {
    background: var(--mc-danger-bg, #fef2f2);
    border: 1px solid var(--mc-danger-border, #fecaca);
    color: var(--mc-danger-ink, #b91c1c);
}

.order-status-chip.is-info {
    background: #e0f2fe;
    border: 1px solid #bae6fd;
    color: #075985;
}

:global(html.app-dark .order-status-chip.is-info) {
    background: rgba(14, 165, 233, 0.18);
    border-color: rgba(56, 189, 248, 0.32);
    color: #7dd3fc;
}

.order-action-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    height: 36px;
    padding: 0 15px;
    border-radius: 9px;
    border: 1px solid transparent;
    font-family: inherit;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
    margin-top: 4px;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}

.order-action-btn--primary {
    background: var(--mc-sidebar-active-bg, #0b6e5c);
    border-color: var(--mc-sidebar-active-border, #08594a);
    color: var(--mc-sidebar-active-ink, #ffffff);
    box-shadow: 0 2px 8px -2px rgba(15, 23, 26, 0.22);
}

.order-action-btn--primary:hover {
    opacity: 0.9;
}

.order-action-btn--outline {
    background: var(--mc-surface, #ffffff);
    border-color: var(--mc-line-strong, rgba(15, 23, 26, 0.13));
    color: var(--mc-ink, #11181c);
}

.order-action-btn--outline:hover {
    background: var(--mc-subtle, #f5f7f6);
    border-color: var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
}

.order-row-btn {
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
    transition: background-color 0.14s ease, border-color 0.14s ease, color 0.14s ease;
}

.order-row-btn--brand {
    color: var(--mc-brand, #0b6e5c);
    border-color: var(--mc-brand-border, #bfe8db);
    background: var(--mc-brand-soft, #e9f7f2);
}

.order-row-btn--brand:hover {
    background: var(--mc-brand, #0b6e5c);
    border-color: var(--mc-brand, #0b6e5c);
    color: #ffffff;
}

.order-row-btn--danger {
    color: var(--mc-danger-ink, #b91c1c);
    border-color: var(--mc-danger-border, #fecaca);
}

.order-row-btn--danger:hover {
    background: var(--mc-danger-bg, #fef2f2);
    border-color: var(--mc-danger-ink, #b91c1c);
    color: var(--mc-danger-ink, #b91c1c);
}

.order-guidance__icon {
    margin-top: 2px;
    flex-shrink: 0;
}

.order-card--cancelled {
    opacity: 0.84;
}

.order-card__top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.65rem;
    flex-wrap: wrap;
}

.order-card__identity {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    flex: 1 1 0%;
    min-width: 0;
}

.order-card__avatar {
    width: 2.35rem;
    height: 2.35rem;
    border-radius: 9px;
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, #e4ebe8);
    color: var(--mc-ink, #11181c);
    font-size: 0.92rem;
    font-weight: 700;
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.order-card__avatar.is-active {
    background: #0e2420;
    border-color: #0e2420;
    color: #ffffff;
}

.order-card__who {
    display: flex;
    flex-direction: column;
    gap: 0.12rem;
    flex: 1 1 0%;
    min-width: 0;
}

.order-card__who strong {
    font-size: 1.04rem;
    font-weight: 800;
    color: var(--mc-ink, #11181c);
    overflow-wrap: anywhere;
    word-break: break-word;
}

.order-card__meta {
    font-size: 0.8rem;
    color: var(--mc-ink-2, #4b5c62);
}

/* Progress Tracker */
.order-tracker {
    display: flex;
    flex-direction: column;
    gap: 0.52rem;
    padding: 0.72rem 0.82rem;
    border-radius: 10px;
    background: var(--mc-subtle, #f7f9f8);
    border: 1px solid var(--mc-line, #e4ebe8);
}

.order-tracker__bar {
    width: 100%;
    height: 5px;
    border-radius: 999px;
    background: var(--mc-line, #e4ebe8);
    overflow: hidden;
}

.order-tracker__fill {
    height: 100%;
    border-radius: 999px;
    background: #0b6e5c;
    transition: width 0.3s ease;
}

.order-tracker__steps {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.35rem;
}

.order-tracker__steps--four {
    grid-template-columns: repeat(4, minmax(0, 1fr));
}

.order-step {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    gap: 0.28rem;
    min-width: 0;
}

.order-step__dot {
    width: 1.45rem;
    height: 1.45rem;
    border-radius: 999px;
    display: grid;
    place-items: center;
    font-size: 0.68rem;
    font-weight: 800;
    flex-shrink: 0;
    background: var(--mc-subtle, #f5f7f6);
    color: var(--mc-ink-2, #4c5b61);
}

.order-step.is-done .order-step__dot {
    background: #0b6e5c;
    color: #ffffff;
}

.order-step.is-current .order-step__dot {
    background: #fef3c7;
    color: #b45309;
    box-shadow: 0 0 0 2px #f59e0b;
}

.order-step__label {
    font-size: 0.72rem;
    font-weight: 700;
    color: var(--mc-ink-2, #4b5c62);
    line-height: 1.25;
}

.order-step.is-done .order-step__label {
    color: var(--mc-brand, #0b6e5c);
}

.order-step.is-current .order-step__label {
    color: var(--mc-ink, #11181c);
    font-weight: 800;
}

/* Status Guidance */
.order-guidance {
    display: flex;
    align-items: flex-start;
    gap: 0.48rem;
    padding: 0.62rem 0.8rem;
    border-radius: 11px;
    font-size: 0.84rem;
    font-weight: 600;
    line-height: 1.42;
}

.order-guidance--amber {
    background: var(--mc-warn-bg, #fefaf0);
    border: 1px solid var(--mc-warn-border, #f3d79e);
    color: var(--mc-warn-ink, #92400e);
}

.order-guidance--emerald {
    background: var(--mc-brand-soft, #e9f7f2);
    border: 1px solid var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
}

.order-guidance--sky {
    background: #f0f9ff;
    border: 1px solid #bae6fd;
    color: #075985;
}

:global(html.app-dark .order-guidance--sky) {
    background: rgba(14, 165, 233, 0.14);
    border-color: rgba(56, 189, 248, 0.32);
    color: #7dd3fc;
}

.order-card__badges {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
}

.order-pill {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 8px;
    border-radius: 6px;
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    color: var(--mc-ink, #11181c);
    font-size: 11.5px;
    font-weight: 600;
    line-height: 1.2;
    white-space: nowrap;
    flex-shrink: 0;
}

.order-pill--teal {
    background: var(--mc-brand-soft, #e9f7f2);
    color: var(--mc-brand, #0b6e5c);
}

.order-card__details {
    display: flex;
    flex-direction: column;
    gap: 0.28rem;
}

.order-card__line {
    margin: 0;
    font-size: 0.88rem;
    color: var(--mc-ink, #11181c);
    line-height: 1.45;
}

.order-card__line span {
    font-weight: 800;
    color: var(--mc-ink, #11181c);
    display: inline-flex;
    align-items: center;
    gap: 0.28rem;
    margin-right: 0.22rem;
}

.order-card__line span svg {
    color: var(--mc-brand, #0b6e5c);
    flex-shrink: 0;
}

/* Dispensed Medicines Box */
.order-dispensed-box {
    padding: 0.85rem 0.95rem;
    border-radius: 13px;
    background: var(--mc-brand-soft, #e9f7f2);
    border: 1px solid var(--mc-brand-border, #bfe8db);
    display: flex;
    flex-direction: column;
    gap: 0.58rem;
}

.order-dispensed-box__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.order-dispensed-box__title {
    display: inline-flex;
    align-items: center;
    gap: 0.36rem;
    font-size: 0.84rem;
    font-weight: 800;
    color: var(--mc-brand, #0b6e5c);
}

.order-dispensed-box__count {
    font-size: 0.74rem;
    font-weight: 800;
    color: var(--mc-brand, #0b6e5c);
    background: var(--mc-surface, #ffffff);
    padding: 0.14rem 0.52rem;
    border-radius: 999px;
    border: 1px solid var(--mc-brand-border, #bfe8db);
}

.order-med-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 0.38rem;
}

.order-med-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    max-width: 100%;
    padding: 0.28rem 0.62rem;
    border-radius: 9px;
    background: var(--mc-surface, #ffffff);
    border: 1px solid var(--mc-brand-border, #bfe8db);
    font-size: 0.81rem;
    font-weight: 700;
    color: var(--mc-ink, #11181c);
    overflow-wrap: anywhere;
}

.order-med-chip svg {
    color: var(--mc-brand, #0b6e5c);
    flex-shrink: 0;
}

.order-med-chip small {
    color: var(--mc-brand, #0b6e5c);
    font-weight: 800;
}

.order-instruction-box {
    margin: 0;
    padding: 0.52rem 0.72rem;
    border-radius: 9px;
    background: var(--mc-surface, #ffffff);
    border-left: 3px solid var(--mc-brand, #0b6e5c);
    font-size: 0.85rem;
    color: var(--mc-ink, #11181c);
    line-height: 1.45;
}

.order-card__fee {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    flex-wrap: wrap;
    padding-top: 0.45rem;
    border-top: 1px dashed var(--mc-brand-border, #bfe8db);
    font-size: 0.9rem;
    color: var(--mc-ink, #11181c);
}

.order-card__actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.5rem;
    padding-top: 0.45rem;
    border-top: 1px dashed var(--mc-line, #e4ebe8);
}

.cancel-dialog-copy {
    margin: 0;
    font-size: 0.96rem;
    line-height: 1.55;
    color: var(--mc-ink, #11181c);
}

.cancel-dialog-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.65rem;
    width: 100%;
}

@media (max-width: 900px) {
    .orders-grid,
.orders-grid--single {
        grid-template-columns: minmax(0, 1fr);
    }
}

@media (max-width: 640px) {
    .care-page-header__title {
        font-size: 1.46rem;
    }

    .orders-toolbar {
        padding: 0.75rem 0.9rem;
        gap: 0.6rem;
    }

    .orders-toolbar__main {
        flex-direction: column;
        align-items: stretch;
        gap: 0.55rem;
    }

    .subfilter-pills {
        flex-wrap: nowrap;
        overflow-x: auto;
        max-width: 100%;
        scrollbar-width: none;
        -webkit-overflow-scrolling: touch;
    }

    .subfilter-pills::-webkit-scrollbar {
        display: none;
    }

    .subfilter-pill {
        height: 30px;
        padding: 0 11px;
        font-size: 12.5px;
    }

    .orders-toolbar__family {
        flex-direction: column;
        align-items: stretch;
        gap: 0.45rem;
        padding-top: 0.55rem;
    }

    .family-filter-chips {
        flex-wrap: nowrap;
        overflow-x: auto;
        max-width: 100%;
        padding-bottom: 2px;
        scrollbar-width: none;
        -webkit-overflow-scrolling: touch;
    }

    .family-filter-chips::-webkit-scrollbar {
        display: none;
    }

    .order-step__label {
        font-size: 0.66rem;
    }
}
</style>
