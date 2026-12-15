<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import Tag from 'primevue/tag';
import { useToast } from 'primevue/usetoast';
import { computed, onUnmounted, ref } from 'vue';
import http, { pushToast } from '@/lib/http';
import { getImprovementMeta } from '@/lib/improvement';
import {
    bookings as myMedicineBookings,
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

const statusSeverity = (
    status: string,
): 'warn' | 'success' | 'info' | 'secondary' | 'danger' => {
    switch (status) {
        case 'ready':
        case 'dispatched':
            return 'info';
        case 'completed':
            return 'success';
        case 'cancelled':
            return 'danger';
        default:
            return 'warn';
    }
};

const statusGuidance = (
    booking: MedicineBookingItem,
): { icon: string; tone: string; text: string } | null => {
    if (booking.status === 'pending') {
        return {
            icon: 'pi pi-clock',
            tone: 'amber',
            text: 'Request received — the doctor is reviewing your progress and prescribing your medicines.',
        };
    }

    if (booking.status === 'ready') {
        if (booking.fulfillmentType === 'courier') {
            return {
                icon: 'pi pi-box',
                tone: 'sky',
                text: 'Doctor has prescribed your medicines — clinic staff is packing them for courier dispatch.',
            };
        }

        return {
            icon: 'pi pi-check-circle',
            tone: 'emerald',
            text: 'Doctor has prescribed your medicines — they are at the clinic counter for packing & pickup.',
        };
    }

    if (booking.status === 'dispatched') {
        return {
            icon: 'pi pi-send',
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

        <!-- Page Header + Real 2-Page Care Space Switcher -->
        <header class="medicine-hero-bar">
            <div class="medicine-hero-bar__copy">
                <span class="care-page-header__eyebrow">
                    <i class="pi pi-list-check"></i>
                    Medicine Orders &amp; History
                </span>
                <h1 class="care-page-header__title">My Medicine Bookings</h1>
                <p class="care-page-header__sub">
                    Track live order progress, dispensed medicines, dosage
                    instructions, and past refills.
                </p>
            </div>

            <nav
                class="medicine-segmented-switcher"
                aria-label="Medicine pages"
            >
                <Link :href="bookMedicine()" class="segmented-tab">
                    <i class="pi pi-plus-circle"></i>
                    <span>Book Medicine</span>
                </Link>

                <Link
                    :href="myMedicineBookings()"
                    class="segmented-tab is-active"
                    aria-current="page"
                >
                    <i class="pi pi-list-check"></i>
                    <span>My Bookings</span>
                    <span
                        class="segmented-tab__badge"
                        :class="{ 'is-live': activeBookings.length > 0 }"
                    >
                        <span
                            v-if="activeBookings.length > 0"
                            class="segmented-tab__dot"
                        ></span>
                        {{
                            activeBookings.length > 0
                                ? `${activeBookings.length} active`
                                : bookings.length
                        }}
                    </span>
                </Link>
            </nav>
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
                        <i class="pi pi-clock"></i>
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
                        <i class="pi pi-history"></i>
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
                        <i class="pi pi-list"></i>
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
                    <i class="pi pi-users"></i>
                    Family:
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
                <i class="pi pi-box"></i>
            </span>
            <strong>No medicine bookings yet</strong>
            <p>
                Order a medicine refill or share new complaints — for clinic
                pickup or courier delivery.
            </p>
            <Button
                type="button"
                label="Book Medicine Now"
                icon="pi pi-plus-circle"
                size="small"
                class="empty-cta-btn"
                @click="router.visit(bookMedicine().url)"
            />
        </div>

        <!-- Empty State: None matching current filter -->
        <div
            v-else-if="visibleBookings.length === 0"
            class="care-card orders-empty"
        >
            <span class="orders-empty__icon">
                <i class="pi pi-inbox"></i>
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
                <Button
                    v-if="bookingFilter !== 'all'"
                    type="button"
                    label="Show All Orders"
                    severity="secondary"
                    outlined
                    size="small"
                    @click="
                        bookingFilter = 'all';
                        selectedMemberFilterId = null;
                    "
                />
                <Button
                    type="button"
                    label="Book Medicine"
                    icon="pi pi-plus"
                    size="small"
                    @click="router.visit(bookMedicine().url)"
                />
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
                    <Tag
                        :value="item.statusLabel"
                        :severity="statusSeverity(item.status)"
                        rounded
                    />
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
                                <i
                                    v-if="step.state === 'done'"
                                    class="pi pi-check"
                                ></i>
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
                    <i :class="statusGuidance(item)?.icon"></i>
                    <span>{{ statusGuidance(item)?.text }}</span>
                </div>

                <!-- Quick Metadata Badges -->
                <div class="order-card__badges">
                    <span class="order-pill">
                        <i
                            :class="
                                item.fulfillmentType === 'courier'
                                    ? 'pi pi-send'
                                    : 'pi pi-building'
                            "
                        ></i>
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
                        <i class="pi pi-chart-line"></i>
                        {{ item.improvementPercentage }}% better
                    </span>
                    <span
                        v-if="item.daysPrescription || item.requestedDays"
                        class="order-pill"
                    >
                        <i class="pi pi-clock"></i>
                        {{ item.daysPrescription || item.requestedDays }}
                        days
                    </span>
                    <span
                        v-if="item.followUpDate"
                        class="order-pill order-pill--teal"
                    >
                        <i class="pi pi-calendar"></i>
                        Follow-up: {{ item.followUpDate }}
                    </span>
                </div>

                <!-- Delivery Address & New Complaints -->
                <div
                    v-if="item.deliveryAddress || item.complaints"
                    class="order-card__details"
                >
                    <p v-if="item.deliveryAddress" class="order-card__line">
                        <span><i class="pi pi-map-marker"></i> Address:</span>
                        {{ item.deliveryAddress }}
                    </p>
                    <p v-if="item.complaints" class="order-card__line">
                        <span><i class="pi pi-comment"></i> Complaints:</span>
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
                            <i class="pi pi-check-circle"></i>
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
                            <i class="pi pi-box"></i>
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
                        <Tag
                            :value="
                                item.paymentStatus === 'paid'
                                    ? `Paid (${item.paymentType || 'Clinic'})`
                                    : item.paymentStatus === 'partial'
                                      ? `Paid ${formatCurrency(item.paidAmount ?? 0)} · ${formatCurrency(item.balanceDue ?? 0)} Due`
                                      : `Balance Due (${formatCurrency(item.balanceDue ?? item.amount)})`
                            "
                            :severity="
                                item.paymentStatus === 'paid'
                                    ? 'success'
                                    : 'warn'
                            "
                            rounded
                        />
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
                    <Button
                        v-if="item.canCancel"
                        type="button"
                        label="Cancel Request"
                        icon="pi pi-times"
                        severity="danger"
                        outlined
                        size="small"
                        @click="openCancelDialog(item)"
                    />
                    <Button
                        v-if="
                            item.status === 'completed' &&
                            !memberHasActiveBooking(item.patientId)
                        "
                        type="button"
                        label="Order Refill Again"
                        icon="pi pi-replay"
                        severity="primary"
                        outlined
                        size="small"
                        @click="reorderFromPastBooking(item)"
                    />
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

/* Hero Bar & 2-Page Switcher */
.medicine-hero-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
}

.medicine-hero-bar__copy {
    display: flex;
    flex-direction: column;
    gap: 0.12rem;
}

.care-page-header__eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 0.38rem;
    font-size: 0.8rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: #0f766e;
}

.care-page-header__title {
    margin: 0;
    font-size: 1.72rem;
    font-weight: 800;
    letter-spacing: -0.025em;
    color: #13221e;
    line-height: 1.18;
}

.care-page-header__sub {
    margin: 0.12rem 0 0;
    font-size: 0.94rem;
    color: #435751;
}

.medicine-segmented-switcher {
    display: inline-flex;
    align-items: center;
    gap: 0.28rem;
    padding: 0.3rem;
    border-radius: 14px;
    background: #ffffff;
    border: 1.5px solid #d5e6df;
    box-shadow: 0 3px 12px rgba(15, 45, 38, 0.05);
}

.segmented-tab {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    min-height: 2.65rem;
    padding: 0.45rem 1.05rem;
    border: none;
    border-radius: 10px;
    background: transparent;
    color: #435751;
    font-family: inherit;
    font-size: 0.92rem;
    font-weight: 800;
    text-decoration: none;
    white-space: nowrap;
    flex-shrink: 0;
    cursor: pointer;
    transition: all 0.16s ease;
}

.segmented-tab:hover {
    color: #0f766e;
}

.segmented-tab.is-active {
    background: linear-gradient(135deg, #0f766e 0%, #0d9488 100%);
    color: #ffffff;
    box-shadow: 0 4px 12px -4px rgba(15, 118, 110, 0.48);
}

.segmented-tab__badge {
    display: inline-flex;
    align-items: center;
    gap: 0.28rem;
    padding: 0.12rem 0.5rem;
    border-radius: 999px;
    background: #eaf4ef;
    color: #0f766e;
    font-size: 0.74rem;
    font-weight: 800;
    white-space: nowrap;
}

.segmented-tab__badge.is-live {
    background: #dcfce7;
    color: #047857;
}

.segmented-tab.is-active .segmented-tab__badge {
    background: rgba(255, 255, 255, 0.22);
    color: #ffffff;
}

.segmented-tab__dot {
    width: 0.42rem;
    height: 0.42rem;
    border-radius: 999px;
    background: #10b981;
}

.segmented-tab.is-active .segmented-tab__dot {
    background: #a7f3d0;
}

.care-card {
    background: var(--surface-card, #ffffff);
    border: 1px solid var(--surface-border, #dce8e2);
    border-radius: 12px;
    box-shadow: var(--card-shadow, 0 4px 16px rgba(15, 45, 38, 0.04));
}

/* Toolbar */
.orders-toolbar {
    padding: 0.85rem 1.05rem;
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
    display: flex;
    align-items: center;
    gap: 0.4rem;
    flex-wrap: wrap;
}

.subfilter-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.44rem 0.88rem;
    border-radius: 999px;
    border: 1.5px solid #dce8e2;
    background: #f8fbf9;
    color: #435751;
    font-family: inherit;
    font-size: 0.86rem;
    font-weight: 700;
    white-space: nowrap;
    flex-shrink: 0;
    cursor: pointer;
    transition: all 0.15s ease;
}

.subfilter-pill:hover {
    border-color: #0f766e;
    color: #0f766e;
}

.subfilter-pill.is-active {
    border-color: #0f766e;
    background: #0f766e;
    color: #ffffff;
}

.subfilter-pill__count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.32rem;
    height: 1.32rem;
    padding: 0 0.34rem;
    border-radius: 999px;
    background: #e2eee8;
    color: #214038;
    font-size: 0.74rem;
    font-weight: 800;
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
    background: #eefaf6;
    border: 1px solid #c6ece0;
    font-size: 0.76rem;
    font-weight: 800;
    color: #047857;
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

.nav-cta-btn {
    border-radius: 10px !important;
    font-weight: 700 !important;
}

.orders-toolbar__family {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    flex-wrap: wrap;
    padding-top: 0.65rem;
    border-top: 1px solid #e7f0ec;
}

.family-filter-label {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    font-size: 0.8rem;
    font-weight: 800;
    color: #435751;
}

.family-filter-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
}

.family-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.38rem;
    max-width: 100%;
    overflow: hidden;
    padding: 0.3rem 0.72rem;
    border-radius: 999px;
    border: 1.5px solid #dce8e2;
    background: #f8fbf9;
    color: #13221e;
    font-family: inherit;
    font-size: 0.82rem;
    font-weight: 700;
    white-space: nowrap;
    flex-shrink: 0;
    cursor: pointer;
    transition: all 0.15s ease;
}

.family-chip--member {
    padding-left: 0.36rem;
}

.family-chip__name {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.family-chip:hover {
    border-color: #0f766e;
}

.family-chip.is-active {
    border-color: #0f766e;
    background: #e5f5f0;
    color: #0f766e;
}

.family-chip__avatar {
    width: 1.45rem;
    height: 1.45rem;
    border-radius: 999px;
    background: #e2f1ea;
    color: #0f766e;
    font-size: 0.72rem;
    font-weight: 800;
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.family-chip.is-active .family-chip__avatar {
    background: #0f766e;
    color: #ffffff;
}

.family-chip__count {
    font-size: 0.72rem;
    font-weight: 800;
    padding: 0.06rem 0.38rem;
    border-radius: 999px;
    background: #ffffff;
    color: #435751;
    flex-shrink: 0;
}

.family-chip.is-active .family-chip__count {
    background: #0f766e;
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
    color: #435751;
}

.orders-empty__icon {
    width: 3.5rem;
    height: 3.5rem;
    border-radius: 16px;
    background: #e5f5f0;
    color: #0f766e;
    display: grid;
    place-items: center;
    font-size: 1.5rem;
}

.orders-empty strong {
    font-size: 1.1rem;
    color: #13221e;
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

.empty-cta-btn {
    margin-top: 0.4rem;
    border-radius: 10px !important;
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
}

.order-card--active {
    border-color: #99f6e4;
    background: linear-gradient(180deg, #ffffff 0%, #f8fdfb 100%);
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
    width: 2.45rem;
    height: 2.45rem;
    border-radius: 12px;
    background: #edf5f1;
    color: #214038;
    font-size: 0.98rem;
    font-weight: 800;
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.order-card__avatar.is-active {
    background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%);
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
    color: #13221e;
    overflow-wrap: anywhere;
    word-break: break-word;
}

.order-card__meta {
    font-size: 0.8rem;
    color: #5b716a;
}

/* Progress Tracker */
.order-tracker {
    display: flex;
    flex-direction: column;
    gap: 0.52rem;
    padding: 0.72rem 0.82rem;
    border-radius: 13px;
    background: #f5faf8;
    border: 1px solid #e1efe9;
}

.order-tracker__bar {
    width: 100%;
    height: 5px;
    border-radius: 999px;
    background: #dfece6;
    overflow: hidden;
}

.order-tracker__fill {
    height: 100%;
    border-radius: 999px;
    background: linear-gradient(90deg, #0f766e 0%, #14b8a6 100%);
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
    background: #e2e8f0;
    color: #64748b;
}

.order-step.is-done .order-step__dot {
    background: #0f766e;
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
    color: #64748b;
    line-height: 1.25;
}

.order-step.is-done .order-step__label {
    color: #0f766e;
}

.order-step.is-current .order-step__label {
    color: #13221e;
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

.order-guidance i {
    margin-top: 0.14rem;
    flex-shrink: 0;
}

.order-guidance--amber {
    background: #fffbeb;
    border: 1px solid #fde68a;
    color: #92400e;
}

.order-guidance--emerald {
    background: #ecfdf5;
    border: 1px solid #a7f3d0;
    color: #065f46;
}

.order-guidance--sky {
    background: #f0f9ff;
    border: 1px solid #bae6fd;
    color: #075985;
}

.order-card__badges {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
}

.order-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.26rem 0.65rem;
    border-radius: 999px;
    background: #f1f7f4;
    color: #214038;
    font-size: 0.79rem;
    font-weight: 700;
    line-height: 1.2;
    white-space: nowrap;
    flex-shrink: 0;
}

.order-pill--teal {
    background: #dff4ee;
    color: #0f766e;
}

.order-card__details {
    display: flex;
    flex-direction: column;
    gap: 0.28rem;
}

.order-card__line {
    margin: 0;
    font-size: 0.88rem;
    color: #334155;
    line-height: 1.45;
}

.order-card__line span {
    font-weight: 800;
    color: #13221e;
    display: inline-flex;
    align-items: center;
    gap: 0.28rem;
    margin-right: 0.22rem;
}

.order-card__line span i {
    color: #0f766e;
    font-size: 0.78rem;
}

/* Dispensed Medicines Box */
.order-dispensed-box {
    padding: 0.85rem 0.95rem;
    border-radius: 13px;
    background: #eff9f5;
    border: 1px solid #cce9de;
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
    color: #0f766e;
}

.order-dispensed-box__count {
    font-size: 0.74rem;
    font-weight: 800;
    color: #0f766e;
    background: #ffffff;
    padding: 0.14rem 0.52rem;
    border-radius: 999px;
    border: 1px solid #cde5db;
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
    background: #ffffff;
    border: 1px solid #cde5db;
    font-size: 0.81rem;
    font-weight: 700;
    color: #13221e;
    overflow-wrap: anywhere;
}

.order-med-chip i {
    color: #0f766e;
    font-size: 0.72rem;
}

.order-med-chip small {
    color: #0f766e;
    font-weight: 800;
}

.order-instruction-box {
    margin: 0;
    padding: 0.52rem 0.72rem;
    border-radius: 9px;
    background: #ffffff;
    border-left: 3px solid #0f766e;
    font-size: 0.85rem;
    color: #1e293b;
    line-height: 1.45;
}

.order-card__fee {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    flex-wrap: wrap;
    padding-top: 0.45rem;
    border-top: 1px dashed #c4e0d5;
    font-size: 0.9rem;
    color: #13221e;
}

.order-card__actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.5rem;
    padding-top: 0.45rem;
    border-top: 1px dashed #dce8e2;
}

.cancel-dialog-copy {
    margin: 0;
    font-size: 0.96rem;
    line-height: 1.55;
    color: #334155;
}

.cancel-dialog-actions {
    display: flex;
    justify-content: flex-end;
    gap: 0.55rem;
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

    .medicine-segmented-switcher {
        width: 100%;
        display: flex;
        flex-wrap: wrap;
    }

    .segmented-tab {
        flex: 1 0 auto;
        padding: 0.45rem 0.65rem;
        font-size: 0.84rem;
    }

    .order-step__label {
        font-size: 0.66rem;
    }
}
</style>
