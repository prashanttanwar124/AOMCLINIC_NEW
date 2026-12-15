<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { echo, echoIsConfigured, useEchoPublic } from '@laravel/echo-vue';
import { Ban, Clock, IndianRupee, Landmark, QrCode, Wallet } from '@lucide/vue';
import AutoComplete from 'primevue/autocomplete';
import Avatar from 'primevue/avatar';
import Button from 'primevue/button';
import InputNumber from 'primevue/inputnumber';
import InputText from 'primevue/inputtext';
import Tag from 'primevue/tag';
import { useToast } from 'primevue/usetoast';
import type { Component } from 'vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AdminScroller from '@/components/AdminScroller.vue';
import CollectBalanceDialog from '@/components/CollectBalanceDialog.vue';
import InputError from '@/components/InputError.vue';
import { getInitials } from '@/composables/useInitials';
import { useSplitViewScroll } from '@/composables/useSplitViewScroll';
import http from '@/lib/http';
import { getImprovementMeta } from '@/lib/improvement';
import { dashboard } from '@/routes';
import { medicineTracking } from '@/routes/admin';
import { update as updateMedicineAction } from '@/routes/admin/medicine-tracking';
import { update as updateTrackingBookingAction } from '@/routes/admin/medicine-tracking/bookings';
import { search as searchMedicinesAction } from '@/routes/admin/medicines';

type Session = 'Morning' | 'Evening';
type QueueTab = 'appointments' | 'bookings';

type AppointmentListItem = {
    id: number;
    patientId: number | null;
    patientName: string;
    gender: string | null;
    age: number | null;
    phone: string | null;
    session: Session;
    appointmentNumber: string | null;
    appointmentSequence: number;
    appointmentType: string;
    status: string;
    medicineStatus: boolean;
    amount: string | null;
    paidAmount?: number;
    balanceDue?: number;
    paymentType: string | null;
    paymentStatus?: string;
    patientBalanceDue?: number;
    patientBalanceCount?: number;
    daysPrescription: number | null;
    followUpDate: string | null;
    diagnosis: string | null;
    treatment: string | null;
    medicationInstructions: string | null;
};

type PrescribedMedicine = {
    name: string;
    category: string;
    size: string;
    quantity: number;
};

type SelectedAppointmentDetails = AppointmentListItem & {
    medicines: PrescribedMedicine[];
};

type PreviousPrescription = {
    id: number;
    date: string;
    dateLabel: string;
    medicines: PrescribedMedicine[];
    treatment: string | null;
    diagnosis: string | null;
    daysPrescription: number | null;
    amount: string | null;
    paymentType: string | null;
};

type TrackingBookingItem = {
    id: number;
    patientId: number | null;
    patientName: string;
    parentName: string | null;
    isDependent: boolean;
    gender: string | null;
    maritalStatus: string | null;
    age: number | null;
    phone: string | null;
    city: string | null;
    fulfillmentType: 'pickup' | 'courier';
    fulfillmentLabel: string;
    improvementPercentage: number | null;
    status: string;
    statusLabel: string;
    deliveryAddress: string | null;
    requestedDays: number | null;
    daysPrescription: number | null;
    followUpDate: string | null;
    complaints: string | null;
    medicationInstructions: string | null;
    staffNotes: string | null;
    amount: string | null;
    paidAmount?: number;
    balanceDue?: number;
    paymentType: string | null;
    paymentStatus: string;
    patientBalanceDue?: number;
    patientBalanceCount?: number;
    courierParcelId: number | null;
    medicinesCount: number;
    bookedByLabel: string;
    createdAtLabel: string | null;
};

type SelectedTrackingBookingDetails = TrackingBookingItem & {
    medicines: Array<{
        id: string;
        label: string;
        name: string;
        category: string;
        size: string;
        quantity: number;
    }>;
};

type BookingHistoryEntry = {
    key: string;
    source: 'appointment' | 'medicine_booking' | 'parcel';
    badge: string;
    dateLabel: string;
    status: string;
    complaints: Array<{ label: string; text: string }>;
    diagnosis: string | null;
    treatment: string | null;
    medicines: Array<{
        id: string;
        label: string;
        name: string;
        category: string;
        size: string;
        quantity: number;
    }>;
    daysPrescription: number | null;
    instructions: string | null;
    amount: string | null;
    paymentType: string | null;
};

type MedicineInventoryItem = {
    id: number;
    medicine_id?: number;
    category_id?: number;
    size_id?: number;
    name: string;
    category: string | null;
    size: string | null;
    quantity: number;
};

type QuickFillOption = {
    label: string;
    name?: string;
    category?: string;
    size?: string;
    sizeName?: string;
    stock?: number;
};

const props = defineProps<{
    activeQueueTab: QueueTab;
    appointments: AppointmentListItem[];
    selectedId: number | null;
    selectedAppointment: SelectedAppointmentDetails | null;
    previousMedicines: PreviousPrescription[];
    medicineBookings: TrackingBookingItem[];
    selectedBookingId: number | null;
    selectedMedicineBooking: SelectedTrackingBookingDetails | null;
    bookingPatientHistory: BookingHistoryEntry[];
    medicinesInventory: MedicineInventoryItem[];
    categories: string[];
    sizes: string[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Medicine Tracking', href: medicineTracking() },
        ],
    },
});

const toast = useToast();
const {
    listPaneRef,
    detailPaneRef,
    scrollToDetailsOnMobile,
    scrollToListOnMobile,
} = useSplitViewScroll();

// Top-level queue tab: Appointments vs Medicine Bookings
const currentQueueTab = ref<QueueTab>(props.activeQueueTab || 'appointments');

watch(
    () => props.activeQueueTab,
    (nextTab) => {
        if (nextTab === 'appointments' || nextTab === 'bookings') {
            currentQueueTab.value = nextTab;
        }
    },
);

const switchQueueTab = (tab: QueueTab): void => {
    currentQueueTab.value = tab;

    if (typeof window !== 'undefined') {
        const url = new URL(window.location.href);
        url.searchParams.set('tab', tab);
        window.history.replaceState(window.history.state, '', url.toString());
    }
};

// Shared payment methods & medicine autocomplete state
const basePaymentTypes = [
    'Cash',
    'UPI',
    'Net Banking',
    'Not Applicable',
    'Balance',
];

const partialPaymentMethods = ['Cash', 'UPI', 'Net Banking'] as const;

const balanceDialogVisible = ref(false);
const balanceDialogPatientId = ref<number | null>(null);
const balanceDialogPatientName = ref<string>('');

function openPatientBalanceDialog(
    patientId: number | null | undefined,
    patientName: string,
): void {
    if (!patientId) {
        return;
    }

    balanceDialogPatientId.value = patientId;
    balanceDialogPatientName.value = patientName;
    balanceDialogVisible.value = true;
}

function reloadAfterBalanceSettled(): void {
    router.reload({
        only: [
            'appointments',
            'selectedAppointment',
            'medicineBookings',
            'selectedMedicineBooking',
        ],
    });
}

const quickFillSuggestions = ref<QuickFillOption[]>([]);

// ================================================================
// APPOINTMENTS TAB STATE
// ================================================================
const activeTab = ref<'current' | 'history'>('current');
const queueSearchQuery = ref('');
const sessionFilter = ref<'All' | Session>('All');
const quickAddMedicine = ref<QuickFillOption | string | null>(null);
const quickFillSelected = ref<Array<QuickFillOption | null>>([]);

const form = useForm({
    medicines: [] as PrescribedMedicine[],
    amount: 0,
    payment_type: 'Cash',
    paid_amount: 0,
    paid_payment_method: 'Cash',
});

const isAppointmentBalanceMode = computed(
    () => form.payment_type.trim().toLowerCase() === 'balance',
);

const appointmentRemainingBalance = computed(() => {
    if (!isAppointmentBalanceMode.value) {
        return 0;
    }

    const total = Math.max(0, Number(form.amount) || 0);
    const paid = Math.max(0, Number(form.paid_amount) || 0);

    return Math.max(0, Math.round((total - paid) * 100) / 100);
});

const paymentTypeOptions = computed(() => {
    const current = (form.payment_type || '').trim();

    if (current !== '' && !basePaymentTypes.includes(current)) {
        return [...basePaymentTypes, current];
    }

    return basePaymentTypes;
});

const sessionCounts = computed(() => {
    let morning = 0;
    let evening = 0;

    props.appointments.forEach((apt) => {
        if (apt.session === 'Morning') {
            morning += 1;
        } else if (apt.session === 'Evening') {
            evening += 1;
        }
    });

    return {
        all: props.appointments.length,
        morning,
        evening,
    };
});

const filteredDispatchQueue = computed(() => {
    const q = queueSearchQuery.value.trim().toLowerCase();

    return props.appointments.filter((apt) => {
        if (
            sessionFilter.value !== 'All' &&
            apt.session !== sessionFilter.value
        ) {
            return false;
        }

        if (!q) {
            return true;
        }

        const name = (apt.patientName || '').toLowerCase();
        const token = formatToken(apt.appointmentSequence).toLowerCase();
        const session = (apt.session || '').toLowerCase();

        return (
            name.includes(q) ||
            token.includes(q) ||
            `#${token}`.includes(q) ||
            `token ${token}`.includes(q) ||
            session.includes(q)
        );
    });
});

const totalMedicineUnits = computed(() =>
    form.medicines.reduce((sum, med) => sum + (Number(med.quantity) || 0), 0),
);

const formattedAmountPreview = computed(() => formatCurrencyValue(form.amount));

// ================================================================
// MEDICINE BOOKINGS TAB STATE
// ================================================================
const bookingActiveTab = ref<'current' | 'history'>('current');
const bookingSearchQuery = ref('');
const bookingFulfillmentFilter = ref<'all' | 'pickup' | 'courier'>('all');
const bookingQuickAddMedicine = ref<QuickFillOption | string | null>(null);
const bookingQuickFillSelected = ref<Array<QuickFillOption | null>>([]);

const bookingForm = useForm({
    medicines: [] as PrescribedMedicine[],
    amount: 0,
    payment_type: 'Cash',
    paid_amount: 0,
    paid_payment_method: 'Cash',
    delivery_address: '',
    staff_notes: '',
});

const isBookingBalanceMode = computed(
    () => bookingForm.payment_type.trim().toLowerCase() === 'balance',
);

const bookingRemainingBalance = computed(() => {
    if (!isBookingBalanceMode.value) {
        return 0;
    }

    const total = Math.max(0, Number(bookingForm.amount) || 0);
    const paid = Math.max(0, Number(bookingForm.paid_amount) || 0);

    return Math.max(0, Math.round((total - paid) * 100) / 100);
});

const bookingPaymentTypeOptions = computed(() => {
    const current = (bookingForm.payment_type || '').trim();

    if (current !== '' && !basePaymentTypes.includes(current)) {
        return [...basePaymentTypes, current];
    }

    return basePaymentTypes;
});

const bookingModeCounts = computed(() => {
    let pickup = 0;
    let courier = 0;

    props.medicineBookings.forEach((item) => {
        if (item.fulfillmentType === 'courier') {
            courier += 1;
        } else {
            pickup += 1;
        }
    });

    return {
        all: props.medicineBookings.length,
        pickup,
        courier,
    };
});

const filteredMedicineBookings = computed(() => {
    const q = bookingSearchQuery.value.trim().toLowerCase();

    return props.medicineBookings.filter((item) => {
        if (
            bookingFulfillmentFilter.value !== 'all' &&
            item.fulfillmentType !== bookingFulfillmentFilter.value
        ) {
            return false;
        }

        if (!q) {
            return true;
        }

        const haystack = [
            item.patientName,
            `#${item.id}`,
            `#mb-${item.id}`,
            item.city ?? '',
            item.complaints ?? '',
            item.fulfillmentLabel,
        ]
            .join(' ')
            .toLowerCase();

        return haystack.includes(q);
    });
});

const bookingTotalMedicineUnits = computed(() =>
    bookingForm.medicines.reduce(
        (sum, med) => sum + (Number(med.quantity) || 0),
        0,
    ),
);

const bookingAmountPreview = computed(() =>
    formatCurrencyValue(bookingForm.amount),
);

const selectedBookingImprovementMeta = computed(() =>
    getImprovementMeta(props.selectedMedicineBooking?.improvementPercentage),
);

// ================================================================
// SHARED HELPERS
// ================================================================
function formatCurrencyValue(val: unknown): string {
    const num = Number(val);
    const safe = Number.isNaN(num) ? 0 : num;

    return `₹${safe.toLocaleString('en-IN', {
        minimumFractionDigits: safe % 1 === 0 ? 0 : 2,
        maximumFractionDigits: 2,
    })}`;
}

function formatDaysLabel(days: number | null | undefined): string {
    if (!days || days <= 0) {
        return 'Not set';
    }

    return days === 1 ? '1 Day' : `${days} Days`;
}

function paymentIcon(type: string): Component {
    switch (type) {
        case 'Cash':
            return Wallet;
        case 'UPI':
            return QrCode;
        case 'Net Banking':
            return Landmark;
        case 'Not Applicable':
            return Ban;
        case 'Balance':
            return Clock;
        default:
            return IndianRupee;
    }
}

function resolveMedicineEntry(med: Record<string, any>): PrescribedMedicine {
    if (med && med.id) {
        const parts = String(med.id)
            .split('|')
            .map((s: string) => s.trim());
        const medicineId = parseInt(parts[0], 10);
        const categoryId = parts[1] ? parseInt(parts[1], 10) : null;
        const sizeId = parts[2] ? parseInt(parts[2], 10) : null;
        const found = props.medicinesInventory.find((m) => {
            if (
                m.medicine_id !== undefined &&
                m.category_id !== undefined &&
                m.size_id !== undefined
            ) {
                return (
                    m.medicine_id === medicineId &&
                    m.category_id === categoryId &&
                    m.size_id === sizeId
                );
            }

            return m.id === medicineId;
        });

        if (found) {
            return {
                name: found.name,
                category: found.category || '',
                size: found.size || '',
                quantity: Number(med.quantity) || 1,
            };
        }

        const labelParts = String(med.label || '')
            .split('|')
            .map((s: string) => s.trim());

        return {
            name: med.name || labelParts[0] || med.label || '',
            category: med.category || labelParts[1] || '',
            size: med.size || labelParts[2] || '',
            quantity: Number(med.quantity) || 1,
        };
    }

    return {
        name: med?.name || '',
        category: med?.category || '',
        size: med?.size || '',
        quantity: Number(med?.quantity) || 1,
    };
}

// Sync Appointment form on selection change
watch(
    () => props.selectedAppointment,
    (appointment, oldAppointment) => {
        if (appointment) {
            const nextMedicines = (appointment.medicines || []).map((med) =>
                resolveMedicineEntry(med as Record<string, any>),
            );

            const nextValues = {
                medicines: nextMedicines,
                amount: appointment.amount ? Number(appointment.amount) : 0,
                payment_type: appointment.paymentType || 'Cash',
                paid_amount: 0,
                paid_payment_method: 'Cash',
            };

            if (appointment.id === oldAppointment?.id && form.isDirty) {
                form.defaults(nextValues);

                return;
            }

            form.defaults(nextValues);
            form.reset();
            quickFillSelected.value = nextMedicines.map((med) => ({
                label: [
                    med.name.toUpperCase(),
                    med.category?.toUpperCase(),
                    med.size?.toUpperCase(),
                ]
                    .filter(Boolean)
                    .join(' | '),
            }));

            if (appointment.id !== oldAppointment?.id) {
                activeTab.value = 'current';
            }
        } else {
            form.defaults({
                medicines: [],
                amount: 0,
                payment_type: 'Cash',
                paid_amount: 0,
                paid_payment_method: 'Cash',
            });
            form.reset();
            quickFillSelected.value = [];
        }
    },
    { immediate: true },
);

// Sync Medicine Booking form on selection change
watch(
    () => props.selectedMedicineBooking,
    (booking, oldBooking) => {
        if (booking) {
            const nextMedicines = (booking.medicines || []).map((med) =>
                resolveMedicineEntry(med as Record<string, any>),
            );

            const nextValues = {
                medicines: nextMedicines,
                amount: booking.amount ? Number(booking.amount) : 0,
                payment_type: booking.paymentType || 'Cash',
                paid_amount: 0,
                paid_payment_method: 'Cash',
                delivery_address: booking.deliveryAddress || '',
                staff_notes: booking.staffNotes || '',
            };

            if (booking.id === oldBooking?.id && bookingForm.isDirty) {
                bookingForm.defaults(nextValues);

                return;
            }

            bookingForm.defaults(nextValues);
            bookingForm.reset();
            bookingQuickFillSelected.value = nextMedicines.map((med) => ({
                label: [
                    med.name.toUpperCase(),
                    med.category?.toUpperCase(),
                    med.size?.toUpperCase(),
                ]
                    .filter(Boolean)
                    .join(' | '),
            }));

            if (booking.id !== oldBooking?.id) {
                bookingActiveTab.value = 'current';
            }
        } else {
            bookingForm.defaults({
                medicines: [],
                amount: 0,
                payment_type: 'Cash',
                paid_amount: 0,
                paid_payment_method: 'Cash',
                delivery_address: '',
                staff_notes: '',
            });
            bookingForm.reset();
            bookingQuickFillSelected.value = [];
        }
    },
    { immediate: true },
);

// Real-time Reverb subscriptions (both Appointments queue AND Medicine Bookings queue)
let isPageActive = true;
let subscribedBookingsChannel = false;

if (echoIsConfigured()) {
    try {
        echo()
            .private('admin.medicine-bookings')
            .listen('MedicineBookingUpdated', () => {
                if (!isPageActive) {
                    return;
                }

                router.reload({
                    only: [
                        'medicineBookings',
                        'selectedBookingId',
                        'selectedMedicineBooking',
                        'bookingPatientHistory',
                        'medicinesInventory',
                    ],
                });
            });
        subscribedBookingsChannel = true;
    } catch {
        subscribedBookingsChannel = false;
    }
}

onBeforeUnmount(() => {
    isPageActive = false;

    if (subscribedBookingsChannel && echoIsConfigured()) {
        try {
            echo().leave('admin.medicine-bookings');
        } catch {
            // ignore teardown errors
        }
    }
});

useEchoPublic('live-queue', 'QueueUpdated', () => {
    if (!isPageActive) {
        return;
    }

    router.reload({
        only: [
            'appointments',
            'selectedId',
            'selectedAppointment',
            'previousMedicines',
            'medicinesInventory',
        ],
    });
});

const parsedPreviousMedicines = computed(() => {
    return (props.previousMedicines || []).map((historyItem) => ({
        ...historyItem,
        medicines: (historyItem.medicines || []).map((med) =>
            resolveMedicineEntry(med as Record<string, any>),
        ),
    }));
});

function formatToken(sequence: number): string {
    return sequence.toString().padStart(2, '0');
}

function selectAppointment(id: number): void {
    scrollToDetailsOnMobile();
    router.get(
        medicineTracking({
            query: {
                tab: 'appointments',
                selected: id,
                booking: props.selectedBookingId ?? undefined,
            },
        }).url,
        undefined,
        {
            preserveState: true,
            preserveScroll: true,
        },
    );
}

function selectMedicineBooking(id: number): void {
    scrollToDetailsOnMobile();
    router.get(
        medicineTracking({
            query: {
                tab: 'bookings',
                booking: id,
                selected: props.selectedId ?? undefined,
            },
        }).url,
        undefined,
        {
            preserveState: true,
            preserveScroll: true,
        },
    );
}

async function searchQuickFill(event: { query: string }): Promise<void> {
    const query = event.query.trim();

    try {
        const { data } = await http.get(
            searchMedicinesAction({ query: { query } }).url,
        );
        quickFillSuggestions.value = data;
    } catch {
        quickFillSuggestions.value = [];
    }
}

// Appointment Medicine Row helpers
function appendOrIncrementMedicine(
    med: PrescribedMedicine,
    optionLabel?: string,
): void {
    const normalizedKey = `${med.name.trim().toLowerCase()}|${med.category.trim().toLowerCase()}|${med.size.trim().toLowerCase()}`;
    const existingIndex = form.medicines.findIndex(
        (item) =>
            `${item.name.trim().toLowerCase()}|${item.category.trim().toLowerCase()}|${item.size.trim().toLowerCase()}` ===
            normalizedKey,
    );

    if (existingIndex !== -1 && med.name.trim() !== '') {
        form.medicines[existingIndex].quantity += med.quantity || 1;

        return;
    }

    form.medicines.push({ ...med });
    quickFillSelected.value.push({
        label:
            optionLabel ||
            [
                med.name.toUpperCase(),
                med.category?.toUpperCase(),
                med.size?.toUpperCase(),
            ]
                .filter(Boolean)
                .join(' | '),
    });
}

function onQuickAddMedicineSelected(event: { value: QuickFillOption }): void {
    const option = event.value;

    if (!option || typeof option !== 'object') {
        return;
    }

    const parts = (option.label || '').split('|').map((s: string) => s.trim());

    appendOrIncrementMedicine(
        {
            name: parts[0] || option.name || '',
            category: parts[1] || option.category || '',
            size: parts[2] || option.sizeName || option.size || '',
            quantity: 1,
        },
        option.label,
    );
    quickAddMedicine.value = null;
}

function addMedicineRow(): void {
    form.medicines.push({
        name: '',
        category: '',
        size: '',
        quantity: 1,
    });
    quickFillSelected.value.push(null);
}

function removeMedicineRow(index: number): void {
    form.medicines.splice(index, 1);
    quickFillSelected.value.splice(index, 1);
}

function onInventoryMedSelected(option: QuickFillOption, index: number): void {
    if (!option) {
        return;
    }

    const parts = (option.label || '').split('|').map((s: string) => s.trim());

    form.medicines[index] = {
        name: parts[0] || option.name || '',
        category: parts[1] || option.category || '',
        size: parts[2] || option.sizeName || option.size || '',
        quantity: form.medicines[index]?.quantity || 1,
    };
}

function handleAmountInput(event: {
    value: string | number | null | undefined;
}): void {
    const parsed = Number(event.value);

    if (!Number.isNaN(parsed) && parsed >= 0) {
        form.amount = parsed;
    }
}

function handlePartialPaidInput(event: {
    value: string | number | null | undefined;
}): void {
    const parsed = Number(event.value);

    form.paid_amount = !Number.isNaN(parsed) && parsed >= 0 ? parsed : 0;
}

function handleBookingPartialPaidInput(event: {
    value: string | number | null | undefined;
}): void {
    const parsed = Number(event.value);

    bookingForm.paid_amount = !Number.isNaN(parsed) && parsed >= 0 ? parsed : 0;
}

function handleQuantityInput(
    index: number,
    event: { value: string | number | null | undefined },
): void {
    const parsed = Number(event.value);

    if (!Number.isNaN(parsed) && parsed >= 1 && form.medicines[index]) {
        form.medicines[index].quantity = Math.max(1, Math.trunc(parsed));
    }
}

function copyPastPrescription(medicines: PrescribedMedicine[]): void {
    if (!medicines || medicines.length === 0) {
        toast.add({
            severity: 'warn',
            summary: 'Prescription History',
            detail: 'No medicines to copy.',
            life: 3000,
        });

        return;
    }

    medicines.forEach((med) => {
        appendOrIncrementMedicine({
            name: med.name,
            category: med.category,
            size: med.size,
            quantity: med.quantity,
        });
    });

    activeTab.value = 'current';
    toast.add({
        severity: 'success',
        summary: 'Copied',
        detail: `Added ${medicines.length} medicine(s) to current prescription.`,
        life: 3000,
    });
}

function copyPastMedicine(med: PrescribedMedicine): void {
    appendOrIncrementMedicine({
        name: med.name,
        category: med.category,
        size: med.size,
        quantity: med.quantity,
    });

    toast.add({
        severity: 'success',
        summary: 'Copied',
        detail: `Added ${med.name} to current prescription.`,
        life: 3000,
    });
}

// Medicine Booking Row helpers
function appendOrIncrementBookingMedicine(
    med: PrescribedMedicine,
    optionLabel?: string,
): void {
    const normalizedKey = `${med.name.trim().toLowerCase()}|${med.category.trim().toLowerCase()}|${med.size.trim().toLowerCase()}`;
    const existingIndex = bookingForm.medicines.findIndex(
        (item) =>
            `${item.name.trim().toLowerCase()}|${item.category.trim().toLowerCase()}|${item.size.trim().toLowerCase()}` ===
            normalizedKey,
    );

    if (existingIndex !== -1 && med.name.trim() !== '') {
        bookingForm.medicines[existingIndex].quantity += med.quantity || 1;

        return;
    }

    bookingForm.medicines.push({ ...med });
    bookingQuickFillSelected.value.push({
        label:
            optionLabel ||
            [
                med.name.toUpperCase(),
                med.category?.toUpperCase(),
                med.size?.toUpperCase(),
            ]
                .filter(Boolean)
                .join(' | '),
    });
}

function onBookingQuickAddMedicineSelected(event: {
    value: QuickFillOption;
}): void {
    const option = event.value;

    if (!option || typeof option !== 'object') {
        return;
    }

    const parts = (option.label || '').split('|').map((s: string) => s.trim());

    appendOrIncrementBookingMedicine(
        {
            name: parts[0] || option.name || '',
            category: parts[1] || option.category || '',
            size: parts[2] || option.sizeName || option.size || '',
            quantity: 1,
        },
        option.label,
    );
    bookingQuickAddMedicine.value = null;
}

function addBookingMedicineRow(): void {
    bookingForm.medicines.push({
        name: '',
        category: '',
        size: '',
        quantity: 1,
    });
    bookingQuickFillSelected.value.push(null);
}

function removeBookingMedicineRow(index: number): void {
    bookingForm.medicines.splice(index, 1);
    bookingQuickFillSelected.value.splice(index, 1);
}

function onBookingInventoryMedSelected(
    option: QuickFillOption,
    index: number,
): void {
    if (!option) {
        return;
    }

    const parts = (option.label || '').split('|').map((s: string) => s.trim());

    bookingForm.medicines[index] = {
        name: parts[0] || option.name || '',
        category: parts[1] || option.category || '',
        size: parts[2] || option.sizeName || option.size || '',
        quantity: bookingForm.medicines[index]?.quantity || 1,
    };
}

function handleBookingAmountInput(event: {
    value: string | number | null | undefined;
}): void {
    const parsed = Number(event.value);

    if (!Number.isNaN(parsed) && parsed >= 0) {
        bookingForm.amount = parsed;
    }
}

function handleBookingQuantityInput(
    index: number,
    event: { value: string | number | null | undefined },
): void {
    const parsed = Number(event.value);

    if (!Number.isNaN(parsed) && parsed >= 1 && bookingForm.medicines[index]) {
        bookingForm.medicines[index].quantity = Math.max(1, Math.trunc(parsed));
    }
}

function copyBookingHistoryEntry(entry: BookingHistoryEntry): void {
    if (!entry.medicines || entry.medicines.length === 0) {
        return;
    }

    entry.medicines.forEach((med) => {
        appendOrIncrementBookingMedicine({
            name: med.name || med.label,
            category: med.category || '',
            size: med.size || '',
            quantity: med.quantity || 1,
        });
    });

    bookingActiveTab.value = 'current';
    toast.add({
        severity: 'success',
        summary: 'Copied',
        detail: `Added ${entry.medicines.length} medicine(s) from ${entry.dateLabel}.`,
        life: 3000,
    });
}

function copyBookingHistoryMedicine(med: {
    name: string;
    label: string;
    category: string;
    size: string;
    quantity: number;
}): void {
    appendOrIncrementBookingMedicine({
        name: med.name || med.label,
        category: med.category || '',
        size: med.size || '',
        quantity: med.quantity || 1,
    });

    toast.add({
        severity: 'success',
        summary: 'Copied',
        detail: `Added ${med.name || med.label} to dispensing list.`,
        life: 3000,
    });
}

function getEchoHeaders(): Record<string, string> {
    const headers: Record<string, string> = {};

    if (echoIsConfigured()) {
        try {
            const socketId = echo().socketId();

            if (socketId) {
                headers['X-Socket-Id'] = socketId;
            }
        } catch {
            // Ignore when Echo is not active
        }
    }

    return headers;
}

function submitForm(): void {
    if (!props.selectedAppointment) {
        return;
    }

    if (document.activeElement instanceof HTMLElement) {
        document.activeElement.blur();
    }

    form.transform((data) => ({
        medicines: data.medicines,
        amount: data.amount,
        payment_type: data.payment_type,
        ...(data.payment_type.trim().toLowerCase() === 'balance' &&
        Number(data.paid_amount) > 0
            ? {
                  paid_amount: Number(data.paid_amount),
                  paid_payment_method: data.paid_payment_method || 'Cash',
              }
            : {}),
    })).patch(updateMedicineAction(props.selectedAppointment.id).url, {
        preserveScroll: true,
        headers: getEchoHeaders(),
        onSuccess: () => {
            toast.add({
                severity: 'success',
                summary: 'Completed',
                detail: 'Prescription & payment updated successfully.',
                life: 3500,
            });
        },
    });
}

function submitBookingForm(): void {
    if (!props.selectedMedicineBooking) {
        return;
    }

    if (document.activeElement instanceof HTMLElement) {
        document.activeElement.blur();
    }

    const isCourier =
        props.selectedMedicineBooking.fulfillmentType === 'courier';

    bookingForm
        .transform((data) => ({
            medicines: data.medicines.filter((m) => m.name.trim() !== ''),
            amount: data.amount,
            payment_type: data.payment_type,
            delivery_address: data.delivery_address,
            staff_notes: data.staff_notes,
            ...(data.payment_type.trim().toLowerCase() === 'balance' &&
            Number(data.paid_amount) > 0
                ? {
                      paid_amount: Number(data.paid_amount),
                      paid_payment_method: data.paid_payment_method || 'Cash',
                  }
                : {}),
        }))
        .patch(
            updateTrackingBookingAction(props.selectedMedicineBooking.id).url,
            {
                preserveScroll: true,
                headers: getEchoHeaders(),
                onSuccess: () => {
                    toast.add({
                        severity: 'success',
                        summary: isCourier
                            ? 'Dispatched & Parcel Created'
                            : 'Dispensed & Paid',
                        detail: isCourier
                            ? 'Medicines dispensed, payment saved, and Courier Parcel created.'
                            : 'Medicine booking dispensed & payment saved.',
                        life: 3500,
                    });
                },
            },
        );
}
</script>

<template>
    <div class="page-grid medicine-tracking-workspace">
        <Head title="Medicine Tracking & Billing" />

        <!-- Full-Width Queue Mode Switcher: Appointments | Medicine Bookings -->
        <div class="tracking-mode-bar page-card">
            <div
                class="tracking-mode-tabs"
                role="tablist"
                aria-label="Medicine tracking queues"
            >
                <button
                    type="button"
                    role="tab"
                    :aria-selected="currentQueueTab === 'appointments'"
                    class="tracking-mode-tab"
                    :class="{ 'is-active': currentQueueTab === 'appointments' }"
                    @click="switchQueueTab('appointments')"
                >
                    <i class="pi pi-calendar-clock"></i>
                    <span>Appointments</span>
                    <span
                        class="tracking-mode-tab__badge"
                        :class="{
                            'has-pending': props.appointments.length > 0,
                        }"
                    >
                        {{ props.appointments.length }}
                    </span>
                </button>

                <button
                    type="button"
                    role="tab"
                    :aria-selected="currentQueueTab === 'bookings'"
                    class="tracking-mode-tab"
                    :class="{ 'is-active': currentQueueTab === 'bookings' }"
                    @click="switchQueueTab('bookings')"
                >
                    <i class="pi pi-box"></i>
                    <span>Medicine Bookings</span>
                    <span
                        class="tracking-mode-tab__badge"
                        :class="{
                            'has-pending': props.medicineBookings.length > 0,
                        }"
                    >
                        {{ props.medicineBookings.length }}
                    </span>
                </button>
            </div>
        </div>

        <!-- ================================================================ -->
        <!-- TAB 1: APPOINTMENTS MEDICINE TRACKING                            -->
        <!-- ================================================================ -->
        <section
            v-if="currentQueueTab === 'appointments'"
            class="medicine-split-view"
        >
            <!-- Left Pane: Dispatch Queue -->
            <article
                ref="listPaneRef"
                class="page-card queue-pane split-sticky-pane"
            >
                <div class="queue-toolbar">
                    <div class="queue-toolbar__top">
                        <div class="queue-toolbar__copy">
                            <h3 class="panel-title">Dispatch Queue</h3>
                            <p class="panel-subtitle">
                                Completed visits awaiting medicine &amp; billing
                            </p>
                        </div>
                        <Tag
                            :value="`${props.appointments.length} pending`"
                            :severity="
                                props.appointments.length > 0
                                    ? 'warn'
                                    : 'success'
                            "
                        />
                    </div>

                    <div class="queue-search-row">
                        <span class="queue-search-wrapper">
                            <i class="pi pi-search queue-search-icon"></i>
                            <InputText
                                v-model="queueSearchQuery"
                                placeholder="Search patient name or token..."
                                class="queue-search-input"
                            />
                        </span>
                        <Button
                            v-if="queueSearchQuery"
                            type="button"
                            icon="pi pi-times"
                            severity="secondary"
                            outlined
                            size="small"
                            aria-label="Clear search"
                            @click="queueSearchQuery = ''"
                        />
                    </div>

                    <div class="queue-filter-pills">
                        <button
                            type="button"
                            class="queue-filter-pill"
                            :class="{ 'is-active': sessionFilter === 'All' }"
                            @click="sessionFilter = 'All'"
                        >
                            <span>All</span>
                            <span class="queue-filter-pill__count">
                                {{ sessionCounts.all }}
                            </span>
                        </button>
                        <button
                            type="button"
                            class="queue-filter-pill"
                            :class="{
                                'is-active': sessionFilter === 'Morning',
                            }"
                            @click="sessionFilter = 'Morning'"
                        >
                            <span>Morning</span>
                            <span class="queue-filter-pill__count">
                                {{ sessionCounts.morning }}
                            </span>
                        </button>
                        <button
                            type="button"
                            class="queue-filter-pill"
                            :class="{
                                'is-active': sessionFilter === 'Evening',
                            }"
                            @click="sessionFilter = 'Evening'"
                        >
                            <span>Evening</span>
                            <span class="queue-filter-pill__count">
                                {{ sessionCounts.evening }}
                            </span>
                        </button>
                    </div>
                </div>

                <AdminScroller
                    v-if="filteredDispatchQueue.length > 0"
                    class="queue-directory-list"
                    content-class="split-scroll-content"
                    thumb-size="sm"
                >
                    <button
                        v-for="apt in filteredDispatchQueue"
                        :key="apt.id"
                        type="button"
                        class="queue-directory-item"
                        :class="{ 'is-selected': selectedId === apt.id }"
                        @click="selectAppointment(apt.id)"
                    >
                        <div class="queue-directory-item__left">
                            <span class="admin-token-chip queue-token-chip">
                                #{{ formatToken(apt.appointmentSequence) }}
                            </span>
                            <div class="queue-directory-item__identity">
                                <span class="queue-directory-item__name">
                                    {{ apt.patientName }}
                                </span>
                                <span class="queue-directory-item__meta">
                                    {{ apt.session }} ·
                                    {{ apt.appointmentType }}
                                    <template v-if="apt.age">
                                        · {{ apt.age }}y
                                    </template>
                                    <template v-if="apt.gender">
                                        · {{ apt.gender }}
                                    </template>
                                </span>
                            </div>
                        </div>

                        <div class="queue-directory-item__right">
                            <Tag
                                v-if="apt.amount"
                                :value="`₹${apt.amount}${apt.paymentType ? ` · ${apt.paymentType}` : ''}`"
                                severity="info"
                                class="queue-status-tag"
                            />
                            <Tag
                                v-else
                                value="Unpaid"
                                severity="danger"
                                class="queue-status-tag"
                            />
                            <span
                                v-if="apt.daysPrescription"
                                class="queue-rx-meta"
                            >
                                <i class="pi pi-calendar"></i>
                                {{ apt.daysPrescription }}d Rx
                            </span>
                        </div>
                    </button>
                </AdminScroller>

                <div v-else class="admin-empty-state admin-empty-state--soft">
                    <i
                        :class="
                            props.appointments.length === 0
                                ? 'pi pi-check-circle'
                                : 'pi pi-search'
                        "
                    ></i>
                    <h3>
                        {{
                            props.appointments.length === 0
                                ? 'All caught up'
                                : 'No matching visits'
                        }}
                    </h3>
                    <p>
                        {{
                            props.appointments.length === 0
                                ? "All medicines have been dispatched for today's queue."
                                : 'Try a different patient name, token number, or session filter.'
                        }}
                    </p>
                </div>
            </article>

            <!-- Right Pane: Appointment Dispense & Billing -->
            <div
                ref="detailPaneRef"
                class="dispatch-detail-stack split-detail-anchor"
            >
                <template v-if="selectedAppointment">
                    <button
                        type="button"
                        class="split-mobile-back-btn"
                        @click="scrollToListOnMobile"
                    >
                        <i class="pi pi-arrow-left"></i>
                        <span>Back to Dispatch Queue</span>
                    </button>

                    <!-- Card 1: Selected Patient & Clinical Summary -->
                    <article class="page-card patient-summary-card">
                        <div class="patient-summary-top">
                            <div class="patient-summary-identity">
                                <Avatar
                                    :label="
                                        getInitials(
                                            selectedAppointment.patientName,
                                        )
                                    "
                                    shape="circle"
                                    class="patient-avatar"
                                />
                                <div class="patient-summary-copy">
                                    <div class="patient-summary-eyebrow-row">
                                        <span class="admin-token-chip">
                                            Token #{{
                                                formatToken(
                                                    selectedAppointment.appointmentSequence,
                                                )
                                            }}
                                        </span>
                                        <Tag
                                            :value="selectedAppointment.session"
                                            :severity="
                                                selectedAppointment.session ===
                                                'Morning'
                                                    ? 'warn'
                                                    : 'info'
                                            "
                                        />
                                        <Tag
                                            :value="
                                                selectedAppointment.appointmentType
                                            "
                                            severity="secondary"
                                        />
                                    </div>
                                    <h2 class="patient-summary-name">
                                        {{ selectedAppointment.patientName }}
                                    </h2>
                                    <div class="patient-summary-meta">
                                        <span v-if="selectedAppointment.age">
                                            {{ selectedAppointment.age }} yrs
                                        </span>
                                        <span v-if="selectedAppointment.gender">
                                            {{ selectedAppointment.gender }}
                                        </span>
                                        <span v-if="selectedAppointment.phone">
                                            <i class="pi pi-phone"></i>
                                            {{ selectedAppointment.phone }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div class="patient-summary-rx">
                                <span class="patient-summary-rx__label">
                                    Prescription Days
                                </span>
                                <strong class="patient-summary-rx__value">
                                    {{
                                        formatDaysLabel(
                                            selectedAppointment.daysPrescription,
                                        )
                                    }}
                                </strong>
                                <span class="patient-summary-rx__sub">
                                    Follow-up:
                                    {{
                                        selectedAppointment.followUpDate ||
                                        'Not scheduled'
                                    }}
                                </span>
                            </div>
                        </div>

                        <!-- Previous Pending Balance Banner for Selected Appointment Patient -->
                        <div
                            v-if="
                                (selectedAppointment.patientBalanceDue ?? 0) > 0
                            "
                            class="past-balance-banner"
                        >
                            <div class="past-balance-banner__copy">
                                <i class="pi pi-wallet"></i>
                                <span>
                                    Previous pending balance:
                                    <strong>
                                        {{
                                            formatCurrencyValue(
                                                selectedAppointment.patientBalanceDue ??
                                                    0,
                                            )
                                        }}
                                    </strong>
                                    ({{
                                        selectedAppointment.patientBalanceCount ??
                                        1
                                    }}
                                    {{
                                        (selectedAppointment.patientBalanceCount ??
                                            1) === 1
                                            ? 'bill'
                                            : 'bills'
                                    }})
                                </span>
                            </div>
                            <Button
                                type="button"
                                label="Collect Balance"
                                icon="pi pi-wallet"
                                size="small"
                                severity="warn"
                                outlined
                                @click="
                                    openPatientBalanceDialog(
                                        selectedAppointment.patientId,
                                        selectedAppointment.patientName,
                                    )
                                "
                            />
                        </div>

                        <div class="clinical-grid">
                            <div class="clinical-item">
                                <span class="clinical-item__icon">
                                    <i class="pi pi-heart"></i>
                                </span>
                                <div class="clinical-item__body">
                                    <span class="clinical-item__label">
                                        Diagnosis
                                    </span>
                                    <p
                                        class="clinical-item__text"
                                        :class="{
                                            'is-empty':
                                                !selectedAppointment.diagnosis,
                                        }"
                                    >
                                        {{
                                            selectedAppointment.diagnosis ||
                                            'Not specified'
                                        }}
                                    </p>
                                </div>
                            </div>

                            <div class="clinical-item">
                                <span class="clinical-item__icon">
                                    <i class="pi pi-file-edit"></i>
                                </span>
                                <div class="clinical-item__body">
                                    <span class="clinical-item__label">
                                        Treatment Plan
                                    </span>
                                    <p
                                        class="clinical-item__text"
                                        :class="{
                                            'is-empty':
                                                !selectedAppointment.treatment,
                                        }"
                                    >
                                        {{
                                            selectedAppointment.treatment ||
                                            'Not specified'
                                        }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="selectedAppointment.medicationInstructions"
                            class="instructions-callout"
                        >
                            <span class="instructions-callout__label">
                                <i class="pi pi-info-circle"></i>
                                Medication Instructions
                            </span>
                            <p class="instructions-callout__text">
                                {{ selectedAppointment.medicationInstructions }}
                            </p>
                        </div>
                    </article>

                    <!-- Cards 2 & 3 wrapped in a single form -->
                    <form
                        class="dispatch-form-stack"
                        @submit.prevent="submitForm"
                    >
                        <article class="page-card workspace-card">
                            <div class="workspace-card__header">
                                <div class="workspace-tabs" role="tablist">
                                    <button
                                        type="button"
                                        role="tab"
                                        :aria-selected="activeTab === 'current'"
                                        class="workspace-tab"
                                        :class="{
                                            'is-active':
                                                activeTab === 'current',
                                        }"
                                        @click="activeTab = 'current'"
                                    >
                                        <i class="pi pi-box"></i>
                                        <span>Dispense Medicines</span>
                                        <span class="workspace-tab__count">
                                            {{ form.medicines.length }}
                                        </span>
                                    </button>
                                    <button
                                        type="button"
                                        role="tab"
                                        :aria-selected="activeTab === 'history'"
                                        class="workspace-tab"
                                        :class="{
                                            'is-active':
                                                activeTab === 'history',
                                        }"
                                        @click="activeTab = 'history'"
                                    >
                                        <i class="pi pi-history"></i>
                                        <span>Previous Prescriptions</span>
                                        <span class="workspace-tab__count">
                                            {{ parsedPreviousMedicines.length }}
                                        </span>
                                    </button>
                                </div>
                            </div>

                            <!-- Tab 1: Current Prescription Editor -->
                            <div
                                v-show="activeTab === 'current'"
                                class="workspace-pane"
                            >
                                <div class="quick-add-strip">
                                    <div class="quick-add-row">
                                        <div class="quick-add-autocomplete">
                                            <AutoComplete
                                                v-model="quickAddMedicine"
                                                :suggestions="
                                                    quickFillSuggestions
                                                "
                                                option-label="label"
                                                dropdown
                                                fluid
                                                placeholder="Search inventory by medicine name, potency (e.g. 200C), or size (e.g. 30ml)..."
                                                @complete="searchQuickFill"
                                                @option-select="
                                                    onQuickAddMedicineSelected
                                                "
                                            >
                                                <template #option="slotProps">
                                                    <div class="suggestion-row">
                                                        <span
                                                            class="suggestion-row__label"
                                                        >
                                                            {{
                                                                slotProps.option
                                                                    .label
                                                            }}
                                                        </span>
                                                        <Tag
                                                            v-if="
                                                                slotProps.option
                                                                    .stock !==
                                                                undefined
                                                            "
                                                            :value="`Stock: ${slotProps.option.stock}`"
                                                            :severity="
                                                                slotProps.option
                                                                    .stock <= 0
                                                                    ? 'danger'
                                                                    : slotProps
                                                                            .option
                                                                            .stock <
                                                                        10
                                                                      ? 'warn'
                                                                      : 'success'
                                                            "
                                                        />
                                                    </div>
                                                </template>
                                            </AutoComplete>
                                        </div>
                                        <Button
                                            type="button"
                                            icon="pi pi-plus"
                                            label="Add Row"
                                            size="small"
                                            severity="secondary"
                                            outlined
                                            @click="addMedicineRow"
                                        />
                                    </div>
                                    <InputError
                                        :message="form.errors.medicines"
                                    />
                                </div>

                                <div
                                    v-if="form.medicines.length === 0"
                                    class="empty-medicines-state"
                                >
                                    <i class="pi pi-box"></i>
                                    <p>
                                        No medicines added yet. Search above to
                                        add from inventory or copy from Previous
                                        Prescriptions.
                                    </p>
                                </div>

                                <div v-else class="medicine-table-wrap">
                                    <table class="medicine-table">
                                        <thead>
                                            <tr>
                                                <th>Medicine</th>
                                                <th style="width: 10rem">
                                                    Potency / Size
                                                </th>
                                                <th style="width: 7.75rem">
                                                    Qty
                                                </th>
                                                <th
                                                    style="width: 2.75rem"
                                                    class="text-center"
                                                ></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr
                                                v-for="(
                                                    med, idx
                                                ) in form.medicines"
                                                :key="idx"
                                            >
                                                <td>
                                                    <div
                                                        v-if="med.name"
                                                        class="med-name-row"
                                                    >
                                                        <span class="med-index">
                                                            {{ idx + 1 }}
                                                        </span>
                                                        <strong
                                                            class="med-name-text"
                                                        >
                                                            {{ med.name }}
                                                        </strong>
                                                    </div>
                                                    <AutoComplete
                                                        v-else
                                                        v-model="
                                                            quickFillSelected[
                                                                idx
                                                            ]
                                                        "
                                                        :suggestions="
                                                            quickFillSuggestions
                                                        "
                                                        option-label="label"
                                                        placeholder="Select medicine from inventory..."
                                                        force-selection
                                                        fluid
                                                        @complete="
                                                            searchQuickFill
                                                        "
                                                        @option-select="
                                                            (e) =>
                                                                onInventoryMedSelected(
                                                                    e.value,
                                                                    idx,
                                                                )
                                                        "
                                                    />
                                                </td>
                                                <td>
                                                    <div class="med-tags">
                                                        <Tag
                                                            v-if="med.category"
                                                            :value="
                                                                med.category
                                                            "
                                                            severity="secondary"
                                                            class="med-tag"
                                                        />
                                                        <Tag
                                                            v-if="med.size"
                                                            :value="med.size"
                                                            severity="contrast"
                                                            class="med-tag"
                                                        />
                                                        <span
                                                            v-if="
                                                                !med.category &&
                                                                !med.size
                                                            "
                                                            class="muted-dash"
                                                        >
                                                            —
                                                        </span>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="qty-stepper">
                                                        <InputNumber
                                                            v-model="
                                                                med.quantity
                                                            "
                                                            :min="1"
                                                            :use-grouping="
                                                                false
                                                            "
                                                            show-buttons
                                                            button-layout="horizontal"
                                                            increment-button-icon="pi pi-plus"
                                                            decrement-button-icon="pi pi-minus"
                                                            fluid
                                                            @input="
                                                                (event) =>
                                                                    handleQuantityInput(
                                                                        idx,
                                                                        event,
                                                                    )
                                                            "
                                                        />
                                                    </div>
                                                </td>
                                                <td class="text-center">
                                                    <Button
                                                        type="button"
                                                        icon="pi pi-trash"
                                                        severity="danger"
                                                        text
                                                        size="small"
                                                        aria-label="Remove medicine"
                                                        @click="
                                                            removeMedicineRow(
                                                                idx,
                                                            )
                                                        "
                                                    />
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- Tab 2: Previous Prescription History -->
                            <div
                                v-show="activeTab === 'history'"
                                class="workspace-pane history-pane"
                            >
                                <div
                                    v-if="parsedPreviousMedicines.length === 0"
                                    class="empty-medicines-state"
                                >
                                    <i class="pi pi-history"></i>
                                    <p>
                                        No completed past appointments found for
                                        this patient.
                                    </p>
                                </div>

                                <div v-else class="history-timeline">
                                    <div
                                        v-for="historyItem in parsedPreviousMedicines"
                                        :key="historyItem.id"
                                        class="history-record"
                                    >
                                        <div class="history-record__header">
                                            <div class="history-record__meta">
                                                <span
                                                    class="history-record__date"
                                                >
                                                    <i
                                                        class="pi pi-calendar"
                                                    ></i>
                                                    {{ historyItem.dateLabel }}
                                                </span>
                                                <Tag
                                                    v-if="
                                                        historyItem.daysPrescription
                                                    "
                                                    :value="`${formatDaysLabel(historyItem.daysPrescription)} Rx`"
                                                    severity="success"
                                                    class="queue-status-tag"
                                                />
                                                <Tag
                                                    v-if="historyItem.amount"
                                                    :value="`₹${historyItem.amount}${historyItem.paymentType ? ` · ${historyItem.paymentType}` : ''}`"
                                                    severity="info"
                                                    class="queue-status-tag"
                                                />
                                            </div>
                                            <Button
                                                type="button"
                                                icon="pi pi-copy"
                                                label="Re-prescribe All"
                                                size="small"
                                                severity="secondary"
                                                outlined
                                                @click="
                                                    copyPastPrescription(
                                                        historyItem.medicines,
                                                    )
                                                "
                                            />
                                        </div>

                                        <div
                                            v-if="
                                                historyItem.diagnosis ||
                                                historyItem.treatment
                                            "
                                            class="history-record__notes"
                                        >
                                            <span v-if="historyItem.diagnosis">
                                                <strong>Diagnosis:</strong>
                                                {{ historyItem.diagnosis }}
                                            </span>
                                            <span v-if="historyItem.treatment">
                                                <strong>Treatment:</strong>
                                                {{ historyItem.treatment }}
                                            </span>
                                        </div>

                                        <div
                                            v-if="
                                                historyItem.medicines.length > 0
                                            "
                                            class="medicine-table-wrap"
                                        >
                                            <table
                                                class="medicine-table history-table"
                                            >
                                                <thead>
                                                    <tr>
                                                        <th>Medicine</th>
                                                        <th style="width: 8rem">
                                                            Potency
                                                        </th>
                                                        <th style="width: 7rem">
                                                            Size
                                                        </th>
                                                        <th
                                                            style="
                                                                width: 4.5rem;
                                                            "
                                                        >
                                                            Qty
                                                        </th>
                                                        <th
                                                            style="
                                                                width: 5.5rem;
                                                            "
                                                            class="text-right"
                                                        ></th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <tr
                                                        v-for="(
                                                            med, mIdx
                                                        ) in historyItem.medicines"
                                                        :key="mIdx"
                                                    >
                                                        <td>
                                                            <strong>{{
                                                                med.name
                                                            }}</strong>
                                                        </td>
                                                        <td>
                                                            {{
                                                                med.category ||
                                                                '—'
                                                            }}
                                                        </td>
                                                        <td>
                                                            {{
                                                                med.size || '—'
                                                            }}
                                                        </td>
                                                        <td>
                                                            {{ med.quantity }}
                                                        </td>
                                                        <td class="text-right">
                                                            <Button
                                                                type="button"
                                                                icon="pi pi-plus"
                                                                label="Add"
                                                                size="small"
                                                                text
                                                                @click="
                                                                    copyPastMedicine(
                                                                        med,
                                                                    )
                                                                "
                                                            />
                                                        </td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>
                                        <p v-else class="history-empty-meds">
                                            No medicines recorded for this
                                            visit.
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </article>

                        <!-- Card 3: Payment Details & Complete Dispatch -->
                        <article
                            v-show="activeTab === 'current'"
                            class="page-card billing-card"
                        >
                            <div class="billing-card__header">
                                <div class="billing-card__title-group">
                                    <span class="billing-card__icon">
                                        <IndianRupee
                                            :size="17"
                                            :stroke-width="2.2"
                                            aria-hidden="true"
                                        />
                                    </span>
                                    <div>
                                        <h3 class="billing-card__title">
                                            Payment Details
                                        </h3>
                                        <p class="billing-card__subtitle">
                                            Record consultation &amp; medicine
                                            charges before dispatch
                                        </p>
                                    </div>
                                </div>
                                <span class="billing-total-pill">
                                    {{ formattedAmountPreview }}
                                </span>
                            </div>

                            <div class="billing-grid">
                                <div
                                    class="billing-field billing-field--amount"
                                >
                                    <label for="payment-amount">
                                        Amount Due (₹)
                                        <span class="required">*</span>
                                    </label>
                                    <InputNumber
                                        input-id="payment-amount"
                                        v-model="form.amount"
                                        mode="decimal"
                                        prefix="₹ "
                                        :min="0"
                                        :min-fraction-digits="0"
                                        :max-fraction-digits="2"
                                        placeholder="₹ 0.00"
                                        fluid
                                        @input="handleAmountInput"
                                    />
                                    <InputError :message="form.errors.amount" />
                                </div>

                                <div class="billing-field">
                                    <span class="billing-field__label">
                                        Payment Method
                                        <span class="required">*</span>
                                    </span>
                                    <div
                                        class="payment-method-pills"
                                        role="radiogroup"
                                        aria-label="Payment method"
                                    >
                                        <button
                                            v-for="method in paymentTypeOptions"
                                            :key="method"
                                            type="button"
                                            role="radio"
                                            :aria-checked="
                                                form.payment_type === method
                                            "
                                            class="payment-method-pill"
                                            :class="{
                                                'is-active':
                                                    form.payment_type ===
                                                    method,
                                            }"
                                            @click="form.payment_type = method"
                                        >
                                            <component
                                                :is="paymentIcon(method)"
                                                :size="15"
                                                :stroke-width="2"
                                                class="payment-method-pill__icon"
                                                aria-hidden="true"
                                            />
                                            <span>{{ method }}</span>
                                        </button>
                                    </div>
                                    <InputError
                                        :message="form.errors.payment_type"
                                    />
                                </div>

                                <!-- Optional Upfront Partial Payment When Balance Selected -->
                                <div
                                    v-if="isAppointmentBalanceMode"
                                    class="partial-balance-box"
                                >
                                    <div class="partial-balance-box__head">
                                        <span
                                            class="partial-balance-box__title"
                                        >
                                            <i class="pi pi-wallet"></i>
                                            Partial Payment Received Now
                                            (Optional)
                                        </span>
                                        <span class="partial-balance-box__due">
                                            Remaining Balance:
                                            <strong>
                                                {{
                                                    formatCurrencyValue(
                                                        appointmentRemainingBalance,
                                                    )
                                                }}
                                            </strong>
                                        </span>
                                    </div>
                                    <div class="partial-balance-box__grid">
                                        <div class="billing-field">
                                            <div class="partial-label-row">
                                                <label
                                                    for="appointment-paid-now"
                                                >
                                                    Paid Now (₹)
                                                </label>
                                                <div class="partial-quick-btns">
                                                    <button
                                                        type="button"
                                                        class="partial-quick-btn"
                                                        :class="{
                                                            'is-active':
                                                                Number(
                                                                    form.paid_amount,
                                                                ) === 0,
                                                        }"
                                                        @click="
                                                            form.paid_amount = 0
                                                        "
                                                    >
                                                        ₹0 Full Balance
                                                    </button>
                                                    <button
                                                        v-if="form.amount >= 2"
                                                        type="button"
                                                        class="partial-quick-btn"
                                                        @click="
                                                            form.paid_amount =
                                                                Math.floor(
                                                                    form.amount /
                                                                        2,
                                                                )
                                                        "
                                                    >
                                                        50%
                                                    </button>
                                                </div>
                                            </div>
                                            <InputNumber
                                                input-id="appointment-paid-now"
                                                v-model="form.paid_amount"
                                                mode="decimal"
                                                prefix="₹ "
                                                :min="0"
                                                :max="
                                                    Math.max(
                                                        0,
                                                        form.amount - 0.01,
                                                    )
                                                "
                                                :min-fraction-digits="0"
                                                :max-fraction-digits="2"
                                                placeholder="₹ 0"
                                                fluid
                                                @input="handlePartialPaidInput"
                                            />
                                            <InputError
                                                :message="
                                                    form.errors.paid_amount
                                                "
                                            />
                                        </div>

                                        <div
                                            v-if="Number(form.paid_amount) > 0"
                                            class="billing-field"
                                        >
                                            <span class="billing-field__label">
                                                Received Via
                                                <span class="required">*</span>
                                            </span>
                                            <div
                                                class="payment-method-pills payment-method-pills--compact"
                                            >
                                                <button
                                                    v-for="method in partialPaymentMethods"
                                                    :key="method"
                                                    type="button"
                                                    class="payment-method-pill"
                                                    :class="{
                                                        'is-active':
                                                            form.paid_payment_method ===
                                                            method,
                                                    }"
                                                    @click="
                                                        form.paid_payment_method =
                                                            method
                                                    "
                                                >
                                                    <component
                                                        :is="
                                                            paymentIcon(method)
                                                        "
                                                        :size="14"
                                                        :stroke-width="2"
                                                        class="payment-method-pill__icon"
                                                        aria-hidden="true"
                                                    />
                                                    <span>{{ method }}</span>
                                                </button>
                                            </div>
                                            <InputError
                                                :message="
                                                    form.errors
                                                        .paid_payment_method
                                                "
                                            />
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="billing-footer">
                                <div class="billing-summary">
                                    <span>
                                        <strong>
                                            {{ form.medicines.length }}
                                        </strong>
                                        {{
                                            form.medicines.length === 1
                                                ? 'medicine'
                                                : 'medicines'
                                        }}
                                        <template v-if="totalMedicineUnits > 0">
                                            ({{ totalMedicineUnits }} qty)
                                        </template>
                                    </span>
                                    <span
                                        v-if="
                                            selectedAppointment.daysPrescription
                                        "
                                    >
                                        ·
                                        {{
                                            formatDaysLabel(
                                                selectedAppointment.daysPrescription,
                                            )
                                        }}
                                        Rx
                                    </span>
                                    <span>
                                        ·
                                        <strong>
                                            {{ formattedAmountPreview }}
                                        </strong>
                                        ({{ form.payment_type }})
                                    </span>
                                </div>

                                <Button
                                    type="submit"
                                    icon="pi pi-check-circle"
                                    label="Complete Dispatch & Save Payment"
                                    severity="success"
                                    :loading="form.processing"
                                    class="submit-btn"
                                />
                            </div>
                        </article>
                    </form>
                </template>

                <article
                    v-else
                    class="page-card admin-empty-state admin-empty-state--soft admin-selection-placeholder"
                >
                    <i class="pi pi-inbox"></i>
                    <h3>No patient selected</h3>
                    <p>
                        Choose a completed appointment from the dispatch queue
                        on the left to dispense medicines and record payment
                        details.
                    </p>
                </article>
            </div>
        </section>

        <!-- ================================================================ -->
        <!-- TAB 2: MEDICINE BOOKINGS TRACKING & BILLING                      -->
        <!-- ================================================================ -->
        <section v-else class="medicine-split-view">
            <!-- Left Pane: Prescribed Medicine Bookings Queue -->
            <article
                ref="listPaneRef"
                class="page-card queue-pane split-sticky-pane"
            >
                <div class="queue-toolbar">
                    <div class="queue-toolbar__top">
                        <div class="queue-toolbar__copy">
                            <h3 class="panel-title">Medicine Bookings Queue</h3>
                            <p class="panel-subtitle">
                                Prescribed refills awaiting packing &amp;
                                billing
                            </p>
                        </div>
                        <Tag
                            :value="`${props.medicineBookings.length} pending`"
                            :severity="
                                props.medicineBookings.length > 0
                                    ? 'warn'
                                    : 'success'
                            "
                        />
                    </div>

                    <div class="queue-search-row">
                        <span class="queue-search-wrapper">
                            <i class="pi pi-search queue-search-icon"></i>
                            <InputText
                                v-model="bookingSearchQuery"
                                placeholder="Search patient name, #ID, or city..."
                                class="queue-search-input"
                            />
                        </span>
                        <Button
                            v-if="bookingSearchQuery"
                            type="button"
                            icon="pi pi-times"
                            severity="secondary"
                            outlined
                            size="small"
                            aria-label="Clear search"
                            @click="bookingSearchQuery = ''"
                        />
                    </div>

                    <div class="queue-filter-pills">
                        <button
                            type="button"
                            class="queue-filter-pill"
                            :class="{
                                'is-active': bookingFulfillmentFilter === 'all',
                            }"
                            @click="bookingFulfillmentFilter = 'all'"
                        >
                            <span>All</span>
                            <span class="queue-filter-pill__count">
                                {{ bookingModeCounts.all }}
                            </span>
                        </button>
                        <button
                            type="button"
                            class="queue-filter-pill"
                            :class="{
                                'is-active':
                                    bookingFulfillmentFilter === 'pickup',
                            }"
                            @click="bookingFulfillmentFilter = 'pickup'"
                        >
                            <span>Pickup</span>
                            <span class="queue-filter-pill__count">
                                {{ bookingModeCounts.pickup }}
                            </span>
                        </button>
                        <button
                            type="button"
                            class="queue-filter-pill"
                            :class="{
                                'is-active':
                                    bookingFulfillmentFilter === 'courier',
                            }"
                            @click="bookingFulfillmentFilter = 'courier'"
                        >
                            <span>Courier</span>
                            <span class="queue-filter-pill__count">
                                {{ bookingModeCounts.courier }}
                            </span>
                        </button>
                    </div>
                </div>

                <AdminScroller
                    v-if="filteredMedicineBookings.length > 0"
                    class="queue-directory-list"
                    content-class="split-scroll-content"
                    thumb-size="sm"
                >
                    <button
                        v-for="item in filteredMedicineBookings"
                        :key="item.id"
                        type="button"
                        class="queue-directory-item"
                        :class="{
                            'is-selected': selectedBookingId === item.id,
                        }"
                        @click="selectMedicineBooking(item.id)"
                    >
                        <div class="queue-directory-item__left">
                            <span class="admin-token-chip queue-token-chip">
                                #{{ item.id }}
                            </span>
                            <div class="queue-directory-item__identity">
                                <span class="queue-directory-item__name">
                                    {{ item.patientName }}
                                </span>
                                <span class="queue-directory-item__meta">
                                    <template
                                        v-if="
                                            item.improvementPercentage !== null
                                        "
                                    >
                                        <span
                                            class="queue-better-text"
                                            :style="{
                                                color: getImprovementMeta(
                                                    item.improvementPercentage,
                                                )?.text,
                                            }"
                                        >
                                            {{ item.improvementPercentage }}%
                                            better
                                        </span>
                                    </template>
                                    <template v-if="item.age">
                                        <template
                                            v-if="
                                                item.improvementPercentage !==
                                                null
                                            "
                                        >
                                            ·
                                        </template>
                                        {{ item.age }}y
                                    </template>
                                    <template v-if="item.isDependent">
                                        · Dep.
                                    </template>
                                    <template
                                        v-if="
                                            item.improvementPercentage ===
                                                null &&
                                            !item.age &&
                                            !item.isDependent
                                        "
                                    >
                                        {{ item.createdAtLabel }}
                                    </template>
                                </span>
                            </div>
                        </div>

                        <div class="queue-directory-item__right">
                            <Tag
                                :value="
                                    item.fulfillmentType === 'courier'
                                        ? 'Courier'
                                        : 'Pickup'
                                "
                                :severity="
                                    item.fulfillmentType === 'courier'
                                        ? 'info'
                                        : 'success'
                                "
                                class="queue-status-tag"
                            />
                            <span class="queue-rx-meta">
                                <i class="pi pi-box"></i>
                                {{ item.medicinesCount }} med
                                <template v-if="item.daysPrescription">
                                    · {{ item.daysPrescription }}d
                                </template>
                                <template v-if="item.amount !== null">
                                    · {{ formatCurrencyValue(item.amount) }}
                                </template>
                            </span>
                        </div>
                    </button>
                </AdminScroller>

                <div v-else class="admin-empty-state admin-empty-state--soft">
                    <i
                        :class="
                            props.medicineBookings.length === 0
                                ? 'pi pi-check-circle'
                                : 'pi pi-search'
                        "
                    ></i>
                    <h3>
                        {{
                            props.medicineBookings.length === 0
                                ? 'All caught up'
                                : 'No matching medicine bookings'
                        }}
                    </h3>
                    <p>
                        {{
                            props.medicineBookings.length === 0
                                ? 'No doctor-prescribed medicine bookings are waiting at the counter.'
                                : 'Try a different patient name, booking ID, or pickup/courier filter.'
                        }}
                    </p>
                </div>
            </article>

            <!-- Right Pane: Medicine Booking Dispense & Payment -->
            <div
                ref="detailPaneRef"
                class="dispatch-detail-stack split-detail-anchor"
            >
                <template v-if="selectedMedicineBooking">
                    <button
                        type="button"
                        class="split-mobile-back-btn"
                        @click="scrollToListOnMobile"
                    >
                        <i class="pi pi-arrow-left"></i>
                        <span>Back to Medicine Bookings Queue</span>
                    </button>

                    <!-- Card 1: Selected Patient & Booking Summary -->
                    <article class="page-card patient-summary-card">
                        <div class="patient-summary-top">
                            <div class="patient-summary-identity">
                                <Avatar
                                    :label="
                                        getInitials(
                                            selectedMedicineBooking.patientName,
                                        )
                                    "
                                    shape="circle"
                                    class="patient-avatar"
                                />
                                <div class="patient-summary-copy">
                                    <div class="patient-summary-eyebrow-row">
                                        <span class="admin-token-chip">
                                            #MB-{{ selectedMedicineBooking.id }}
                                        </span>
                                        <Tag
                                            :value="
                                                selectedMedicineBooking.fulfillmentLabel
                                            "
                                            :severity="
                                                selectedMedicineBooking.fulfillmentType ===
                                                'courier'
                                                    ? 'info'
                                                    : 'success'
                                            "
                                        />
                                        <Tag
                                            value="Prescribed by Doctor"
                                            severity="warn"
                                        />
                                    </div>
                                    <h2 class="patient-summary-name">
                                        {{
                                            selectedMedicineBooking.patientName
                                        }}
                                    </h2>
                                    <div class="patient-summary-meta">
                                        <span
                                            v-if="
                                                selectedMedicineBooking.isDependent &&
                                                selectedMedicineBooking.parentName
                                            "
                                        >
                                            <i class="pi pi-users"></i>
                                            Dep. of
                                            {{
                                                selectedMedicineBooking.parentName
                                            }}
                                        </span>
                                        <span
                                            v-if="
                                                selectedMedicineBooking.age !==
                                                null
                                            "
                                        >
                                            {{ selectedMedicineBooking.age }}
                                            yrs
                                        </span>
                                        <span
                                            v-if="
                                                selectedMedicineBooking.gender
                                            "
                                        >
                                            {{ selectedMedicineBooking.gender }}
                                        </span>
                                        <span
                                            v-if="selectedMedicineBooking.phone"
                                        >
                                            <i class="pi pi-phone"></i>
                                            {{ selectedMedicineBooking.phone }}
                                        </span>
                                        <span
                                            v-if="selectedMedicineBooking.city"
                                        >
                                            <i class="pi pi-map-marker"></i>
                                            {{ selectedMedicineBooking.city }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div class="patient-summary-rx">
                                <span class="patient-summary-rx__label">
                                    Prescription Days
                                </span>
                                <strong class="patient-summary-rx__value">
                                    {{
                                        formatDaysLabel(
                                            selectedMedicineBooking.daysPrescription,
                                        )
                                    }}
                                </strong>
                                <span class="patient-summary-rx__sub">
                                    Follow-up:
                                    {{
                                        selectedMedicineBooking.followUpDate ||
                                        'Not scheduled'
                                    }}
                                </span>
                            </div>
                        </div>

                        <!-- Previous Pending Balance Banner for Selected Booking Patient -->
                        <div
                            v-if="
                                (selectedMedicineBooking.patientBalanceDue ??
                                    0) > 0
                            "
                            class="past-balance-banner"
                        >
                            <div class="past-balance-banner__copy">
                                <i class="pi pi-wallet"></i>
                                <span>
                                    Previous pending balance:
                                    <strong>
                                        {{
                                            formatCurrencyValue(
                                                selectedMedicineBooking.patientBalanceDue ??
                                                    0,
                                            )
                                        }}
                                    </strong>
                                    ({{
                                        selectedMedicineBooking.patientBalanceCount ??
                                        1
                                    }}
                                    {{
                                        (selectedMedicineBooking.patientBalanceCount ??
                                            1) === 1
                                            ? 'bill'
                                            : 'bills'
                                    }})
                                </span>
                            </div>
                            <Button
                                type="button"
                                label="Collect Balance"
                                icon="pi pi-wallet"
                                size="small"
                                severity="warn"
                                outlined
                                @click="
                                    openPatientBalanceDialog(
                                        selectedMedicineBooking.patientId,
                                        selectedMedicineBooking.patientName,
                                    )
                                "
                            />
                        </div>

                        <div class="clinical-grid">
                            <div class="clinical-item">
                                <span class="clinical-item__icon">
                                    <i class="pi pi-chart-line"></i>
                                </span>
                                <div class="clinical-item__body">
                                    <div class="improvement-meter__top">
                                        <span class="clinical-item__label">
                                            Feeling Better
                                        </span>
                                        <span
                                            v-if="
                                                selectedMedicineBooking.improvementPercentage !==
                                                    null &&
                                                selectedBookingImprovementMeta
                                            "
                                            class="improvement-meter__pill"
                                            :style="{
                                                background:
                                                    selectedBookingImprovementMeta.bg,
                                                borderColor:
                                                    selectedBookingImprovementMeta.border,
                                                color: selectedBookingImprovementMeta.text,
                                            }"
                                        >
                                            {{
                                                selectedMedicineBooking.improvementPercentage
                                            }}% ·
                                            {{
                                                selectedBookingImprovementMeta.label
                                            }}
                                        </span>
                                    </div>
                                    <div
                                        v-if="
                                            selectedMedicineBooking.improvementPercentage !==
                                                null &&
                                            selectedBookingImprovementMeta
                                        "
                                        class="improvement-meter__track"
                                    >
                                        <div
                                            class="improvement-meter__fill"
                                            :style="{
                                                width: `${selectedMedicineBooking.improvementPercentage}%`,
                                                background:
                                                    selectedBookingImprovementMeta.color,
                                            }"
                                        ></div>
                                    </div>
                                    <p
                                        v-else
                                        class="clinical-item__text is-empty"
                                    >
                                        Not reported
                                    </p>
                                </div>
                            </div>

                            <div class="clinical-item">
                                <span class="clinical-item__icon">
                                    <i class="pi pi-comment"></i>
                                </span>
                                <div class="clinical-item__body">
                                    <span class="clinical-item__label">
                                        New Complaints (if any)
                                    </span>
                                    <p
                                        class="clinical-item__text"
                                        :class="{
                                            'is-empty':
                                                !selectedMedicineBooking.complaints,
                                        }"
                                    >
                                        {{
                                            selectedMedicineBooking.complaints ||
                                            'No new complaints — repeat ongoing medicine'
                                        }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="
                                selectedMedicineBooking.medicationInstructions
                            "
                            class="instructions-callout"
                        >
                            <span class="instructions-callout__label">
                                <i class="pi pi-info-circle"></i>
                                Medication Instructions
                            </span>
                            <p class="instructions-callout__text">
                                {{
                                    selectedMedicineBooking.medicationInstructions
                                }}
                            </p>
                        </div>

                        <div
                            v-if="selectedMedicineBooking.staffNotes"
                            class="staff-note-callout"
                        >
                            <span class="staff-note-callout__label">
                                <i class="pi pi-bookmark"></i>
                                Doctor / Counter Note
                            </span>
                            <p class="staff-note-callout__text">
                                {{ selectedMedicineBooking.staffNotes }}
                            </p>
                        </div>
                    </article>

                    <!-- Cards 2 & 3 wrapped in single counter dispense + payment form -->
                    <form
                        class="dispatch-form-stack"
                        @submit.prevent="submitBookingForm"
                    >
                        <article class="page-card workspace-card">
                            <div class="workspace-card__header">
                                <div class="workspace-tabs" role="tablist">
                                    <button
                                        type="button"
                                        role="tab"
                                        :aria-selected="
                                            bookingActiveTab === 'current'
                                        "
                                        class="workspace-tab"
                                        :class="{
                                            'is-active':
                                                bookingActiveTab === 'current',
                                        }"
                                        @click="bookingActiveTab = 'current'"
                                    >
                                        <i class="pi pi-box"></i>
                                        <span>Dispense Medicines</span>
                                        <span class="workspace-tab__count">
                                            {{ bookingForm.medicines.length }}
                                        </span>
                                    </button>
                                    <button
                                        type="button"
                                        role="tab"
                                        :aria-selected="
                                            bookingActiveTab === 'history'
                                        "
                                        class="workspace-tab"
                                        :class="{
                                            'is-active':
                                                bookingActiveTab === 'history',
                                        }"
                                        @click="bookingActiveTab = 'history'"
                                    >
                                        <i class="pi pi-history"></i>
                                        <span>Previous Prescriptions</span>
                                        <span class="workspace-tab__count">
                                            {{ bookingPatientHistory.length }}
                                        </span>
                                    </button>
                                </div>
                            </div>

                            <!-- Tab 1: Current Prescribed Medicines Editor -->
                            <div
                                v-show="bookingActiveTab === 'current'"
                                class="workspace-pane"
                            >
                                <div class="quick-add-strip">
                                    <div class="quick-add-row">
                                        <div class="quick-add-autocomplete">
                                            <AutoComplete
                                                v-model="
                                                    bookingQuickAddMedicine
                                                "
                                                :suggestions="
                                                    quickFillSuggestions
                                                "
                                                option-label="label"
                                                dropdown
                                                fluid
                                                placeholder="Search inventory by medicine name, potency (e.g. 200C), or size (e.g. 30ml)..."
                                                @complete="searchQuickFill"
                                                @option-select="
                                                    onBookingQuickAddMedicineSelected
                                                "
                                            >
                                                <template #option="slotProps">
                                                    <div class="suggestion-row">
                                                        <span
                                                            class="suggestion-row__label"
                                                        >
                                                            {{
                                                                slotProps.option
                                                                    .label
                                                            }}
                                                        </span>
                                                        <Tag
                                                            v-if="
                                                                slotProps.option
                                                                    .stock !==
                                                                undefined
                                                            "
                                                            :value="`Stock: ${slotProps.option.stock}`"
                                                            :severity="
                                                                slotProps.option
                                                                    .stock <= 0
                                                                    ? 'danger'
                                                                    : slotProps
                                                                            .option
                                                                            .stock <
                                                                        10
                                                                      ? 'warn'
                                                                      : 'success'
                                                            "
                                                        />
                                                    </div>
                                                </template>
                                            </AutoComplete>
                                        </div>
                                        <Button
                                            type="button"
                                            icon="pi pi-plus"
                                            label="Add Row"
                                            size="small"
                                            severity="secondary"
                                            outlined
                                            @click="addBookingMedicineRow"
                                        />
                                    </div>
                                    <InputError
                                        :message="bookingForm.errors.medicines"
                                    />
                                </div>

                                <div
                                    v-if="bookingForm.medicines.length === 0"
                                    class="empty-medicines-state"
                                >
                                    <i class="pi pi-box"></i>
                                    <p>
                                        No medicines in list yet. Search
                                        inventory above or copy from Previous
                                        Prescriptions.
                                    </p>
                                </div>

                                <div v-else class="medicine-table-wrap">
                                    <table class="medicine-table">
                                        <thead>
                                            <tr>
                                                <th>Medicine</th>
                                                <th style="width: 10rem">
                                                    Potency / Size
                                                </th>
                                                <th style="width: 7.75rem">
                                                    Qty
                                                </th>
                                                <th
                                                    style="width: 2.75rem"
                                                    class="text-center"
                                                ></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr
                                                v-for="(
                                                    med, idx
                                                ) in bookingForm.medicines"
                                                :key="idx"
                                            >
                                                <td>
                                                    <div
                                                        v-if="med.name"
                                                        class="med-name-row"
                                                    >
                                                        <span class="med-index">
                                                            {{ idx + 1 }}
                                                        </span>
                                                        <strong
                                                            class="med-name-text"
                                                        >
                                                            {{ med.name }}
                                                        </strong>
                                                    </div>
                                                    <AutoComplete
                                                        v-else
                                                        v-model="
                                                            bookingQuickFillSelected[
                                                                idx
                                                            ]
                                                        "
                                                        :suggestions="
                                                            quickFillSuggestions
                                                        "
                                                        option-label="label"
                                                        placeholder="Select medicine from inventory..."
                                                        force-selection
                                                        fluid
                                                        @complete="
                                                            searchQuickFill
                                                        "
                                                        @option-select="
                                                            (e) =>
                                                                onBookingInventoryMedSelected(
                                                                    e.value,
                                                                    idx,
                                                                )
                                                        "
                                                    />
                                                </td>
                                                <td>
                                                    <div class="med-tags">
                                                        <Tag
                                                            v-if="med.category"
                                                            :value="
                                                                med.category
                                                            "
                                                            severity="secondary"
                                                            class="med-tag"
                                                        />
                                                        <Tag
                                                            v-if="med.size"
                                                            :value="med.size"
                                                            severity="contrast"
                                                            class="med-tag"
                                                        />
                                                        <span
                                                            v-if="
                                                                !med.category &&
                                                                !med.size
                                                            "
                                                            class="muted-dash"
                                                        >
                                                            —
                                                        </span>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="qty-stepper">
                                                        <InputNumber
                                                            v-model="
                                                                med.quantity
                                                            "
                                                            :min="1"
                                                            :use-grouping="
                                                                false
                                                            "
                                                            show-buttons
                                                            button-layout="horizontal"
                                                            increment-button-icon="pi pi-plus"
                                                            decrement-button-icon="pi pi-minus"
                                                            fluid
                                                            @input="
                                                                (event) =>
                                                                    handleBookingQuantityInput(
                                                                        idx,
                                                                        event,
                                                                    )
                                                            "
                                                        />
                                                    </div>
                                                </td>
                                                <td class="text-center">
                                                    <Button
                                                        type="button"
                                                        icon="pi pi-trash"
                                                        severity="danger"
                                                        text
                                                        size="small"
                                                        aria-label="Remove medicine"
                                                        @click="
                                                            removeBookingMedicineRow(
                                                                idx,
                                                            )
                                                        "
                                                    />
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- Tab 2: Patient History -->
                            <div
                                v-show="bookingActiveTab === 'history'"
                                class="workspace-pane history-pane"
                            >
                                <div
                                    v-if="bookingPatientHistory.length === 0"
                                    class="empty-medicines-state"
                                >
                                    <i class="pi pi-history"></i>
                                    <p>
                                        No prior visits, medicine orders, or
                                        parcels found for this patient.
                                    </p>
                                </div>

                                <div v-else class="history-timeline">
                                    <div
                                        v-for="entry in bookingPatientHistory"
                                        :key="entry.key"
                                        class="history-record"
                                    >
                                        <div class="history-record__header">
                                            <div class="history-record__meta">
                                                <span
                                                    class="history-record__date"
                                                >
                                                    <i
                                                        class="pi pi-calendar"
                                                    ></i>
                                                    {{ entry.dateLabel }}
                                                </span>
                                                <Tag
                                                    :value="entry.badge"
                                                    :severity="
                                                        entry.source ===
                                                        'appointment'
                                                            ? 'success'
                                                            : entry.source ===
                                                                'parcel'
                                                              ? 'info'
                                                              : 'secondary'
                                                    "
                                                    class="queue-status-tag"
                                                />
                                                <Tag
                                                    v-if="
                                                        entry.daysPrescription
                                                    "
                                                    :value="`${formatDaysLabel(entry.daysPrescription)} Rx`"
                                                    severity="success"
                                                    class="queue-status-tag"
                                                />
                                                <Tag
                                                    v-if="entry.amount"
                                                    :value="`₹${entry.amount}${entry.paymentType ? ` · ${entry.paymentType}` : ''}`"
                                                    severity="info"
                                                    class="queue-status-tag"
                                                />
                                            </div>
                                            <Button
                                                v-if="
                                                    entry.medicines.length > 0
                                                "
                                                type="button"
                                                icon="pi pi-copy"
                                                label="Re-prescribe All"
                                                size="small"
                                                severity="secondary"
                                                outlined
                                                @click="
                                                    copyBookingHistoryEntry(
                                                        entry,
                                                    )
                                                "
                                            />
                                        </div>

                                        <div
                                            v-if="
                                                entry.complaints.length > 0 ||
                                                entry.diagnosis ||
                                                entry.treatment ||
                                                entry.instructions
                                            "
                                            class="history-record__notes"
                                        >
                                            <span
                                                v-for="c in entry.complaints"
                                                :key="c.label"
                                            >
                                                <strong>{{ c.label }}:</strong>
                                                {{ c.text }}
                                            </span>
                                            <span v-if="entry.diagnosis">
                                                <strong>Diagnosis:</strong>
                                                {{ entry.diagnosis }}
                                            </span>
                                            <span v-if="entry.treatment">
                                                <strong>Treatment:</strong>
                                                {{ entry.treatment }}
                                            </span>
                                            <span v-if="entry.instructions">
                                                <strong>Instructions:</strong>
                                                {{ entry.instructions }}
                                            </span>
                                        </div>

                                        <div
                                            v-if="entry.medicines.length > 0"
                                            class="medicine-table-wrap"
                                        >
                                            <table
                                                class="medicine-table history-table"
                                            >
                                                <thead>
                                                    <tr>
                                                        <th>Medicine</th>
                                                        <th style="width: 8rem">
                                                            Potency
                                                        </th>
                                                        <th style="width: 7rem">
                                                            Size
                                                        </th>
                                                        <th
                                                            style="
                                                                width: 4.5rem;
                                                            "
                                                        >
                                                            Qty
                                                        </th>
                                                        <th
                                                            style="
                                                                width: 5.5rem;
                                                            "
                                                            class="text-right"
                                                        ></th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <tr
                                                        v-for="(
                                                            med, mIdx
                                                        ) in entry.medicines"
                                                        :key="mIdx"
                                                    >
                                                        <td>
                                                            <strong>{{
                                                                med.name ||
                                                                med.label
                                                            }}</strong>
                                                        </td>
                                                        <td>
                                                            {{
                                                                med.category ||
                                                                '—'
                                                            }}
                                                        </td>
                                                        <td>
                                                            {{
                                                                med.size || '—'
                                                            }}
                                                        </td>
                                                        <td>
                                                            {{ med.quantity }}
                                                        </td>
                                                        <td class="text-right">
                                                            <Button
                                                                type="button"
                                                                icon="pi pi-plus"
                                                                label="Add"
                                                                size="small"
                                                                text
                                                                @click="
                                                                    copyBookingHistoryMedicine(
                                                                        med,
                                                                    )
                                                                "
                                                            />
                                                        </td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>
                                        <p v-else class="history-empty-meds">
                                            No medicines recorded for this
                                            entry.
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </article>

                        <!-- Card 3: Payment Details & Complete / Dispatch to Courier -->
                        <article
                            v-show="bookingActiveTab === 'current'"
                            class="page-card billing-card"
                        >
                            <div class="billing-card__header">
                                <div class="billing-card__title-group">
                                    <span class="billing-card__icon">
                                        <IndianRupee
                                            :size="17"
                                            :stroke-width="2.2"
                                            aria-hidden="true"
                                        />
                                    </span>
                                    <div>
                                        <h3 class="billing-card__title">
                                            Payment Details
                                        </h3>
                                        <p class="billing-card__subtitle">
                                            {{
                                                selectedMedicineBooking.fulfillmentType ===
                                                'courier'
                                                    ? 'Deduct stock, log payment, and automatically create a Courier Parcel'
                                                    : 'Deduct stock and log medicine charges for clinic pickup'
                                            }}
                                        </p>
                                    </div>
                                </div>
                                <span class="billing-total-pill">
                                    {{ bookingAmountPreview }}
                                </span>
                            </div>

                            <div class="billing-grid">
                                <div
                                    v-if="
                                        selectedMedicineBooking.fulfillmentType ===
                                        'courier'
                                    "
                                    class="billing-field"
                                >
                                    <label for="booking-delivery-address">
                                        Courier Delivery Address
                                    </label>
                                    <InputText
                                        id="booking-delivery-address"
                                        v-model="bookingForm.delivery_address"
                                        placeholder="Verify delivery address before dispatching..."
                                        fluid
                                    />
                                    <InputError
                                        :message="
                                            bookingForm.errors.delivery_address
                                        "
                                    />
                                </div>

                                <div
                                    class="billing-field billing-field--amount"
                                >
                                    <label for="booking-payment-amount">
                                        Amount Due (₹)
                                        <span class="required">*</span>
                                    </label>
                                    <InputNumber
                                        input-id="booking-payment-amount"
                                        v-model="bookingForm.amount"
                                        mode="decimal"
                                        prefix="₹ "
                                        :min="0"
                                        :min-fraction-digits="0"
                                        :max-fraction-digits="2"
                                        placeholder="₹ 0.00"
                                        fluid
                                        @input="handleBookingAmountInput"
                                    />
                                    <InputError
                                        :message="bookingForm.errors.amount"
                                    />
                                </div>

                                <div class="billing-field">
                                    <span class="billing-field__label">
                                        Payment Method
                                        <span class="required">*</span>
                                    </span>
                                    <div
                                        class="payment-method-pills"
                                        role="radiogroup"
                                        aria-label="Booking payment method"
                                    >
                                        <button
                                            v-for="method in bookingPaymentTypeOptions"
                                            :key="method"
                                            type="button"
                                            role="radio"
                                            :aria-checked="
                                                bookingForm.payment_type ===
                                                method
                                            "
                                            class="payment-method-pill"
                                            :class="{
                                                'is-active':
                                                    bookingForm.payment_type ===
                                                    method,
                                            }"
                                            @click="
                                                bookingForm.payment_type =
                                                    method
                                            "
                                        >
                                            <component
                                                :is="paymentIcon(method)"
                                                :size="15"
                                                :stroke-width="2"
                                                class="payment-method-pill__icon"
                                                aria-hidden="true"
                                            />
                                            <span>{{ method }}</span>
                                        </button>
                                    </div>
                                    <InputError
                                        :message="
                                            bookingForm.errors.payment_type
                                        "
                                    />
                                </div>

                                <!-- Optional Upfront Partial Payment When Balance Selected -->
                                <div
                                    v-if="isBookingBalanceMode"
                                    class="partial-balance-box"
                                >
                                    <div class="partial-balance-box__head">
                                        <span
                                            class="partial-balance-box__title"
                                        >
                                            <i class="pi pi-wallet"></i>
                                            Partial Payment Received Now
                                            (Optional)
                                        </span>
                                        <span class="partial-balance-box__due">
                                            Remaining Balance:
                                            <strong>
                                                {{
                                                    formatCurrencyValue(
                                                        bookingRemainingBalance,
                                                    )
                                                }}
                                            </strong>
                                        </span>
                                    </div>
                                    <div class="partial-balance-box__grid">
                                        <div class="billing-field">
                                            <div class="partial-label-row">
                                                <label for="booking-paid-now">
                                                    Paid Now (₹)
                                                </label>
                                                <div class="partial-quick-btns">
                                                    <button
                                                        type="button"
                                                        class="partial-quick-btn"
                                                        :class="{
                                                            'is-active':
                                                                Number(
                                                                    bookingForm.paid_amount,
                                                                ) === 0,
                                                        }"
                                                        @click="
                                                            bookingForm.paid_amount = 0
                                                        "
                                                    >
                                                        ₹0 Full Balance
                                                    </button>
                                                    <button
                                                        v-if="
                                                            bookingForm.amount >=
                                                            2
                                                        "
                                                        type="button"
                                                        class="partial-quick-btn"
                                                        @click="
                                                            bookingForm.paid_amount =
                                                                Math.floor(
                                                                    bookingForm.amount /
                                                                        2,
                                                                )
                                                        "
                                                    >
                                                        50%
                                                    </button>
                                                </div>
                                            </div>
                                            <InputNumber
                                                input-id="booking-paid-now"
                                                v-model="
                                                    bookingForm.paid_amount
                                                "
                                                mode="decimal"
                                                prefix="₹ "
                                                :min="0"
                                                :max="
                                                    Math.max(
                                                        0,
                                                        bookingForm.amount -
                                                            0.01,
                                                    )
                                                "
                                                :min-fraction-digits="0"
                                                :max-fraction-digits="2"
                                                placeholder="₹ 0"
                                                fluid
                                                @input="
                                                    handleBookingPartialPaidInput
                                                "
                                            />
                                            <InputError
                                                :message="
                                                    bookingForm.errors
                                                        .paid_amount
                                                "
                                            />
                                        </div>

                                        <div
                                            v-if="
                                                Number(
                                                    bookingForm.paid_amount,
                                                ) > 0
                                            "
                                            class="billing-field"
                                        >
                                            <span class="billing-field__label">
                                                Received Via
                                                <span class="required">*</span>
                                            </span>
                                            <div
                                                class="payment-method-pills payment-method-pills--compact"
                                            >
                                                <button
                                                    v-for="method in partialPaymentMethods"
                                                    :key="method"
                                                    type="button"
                                                    class="payment-method-pill"
                                                    :class="{
                                                        'is-active':
                                                            bookingForm.paid_payment_method ===
                                                            method,
                                                    }"
                                                    @click="
                                                        bookingForm.paid_payment_method =
                                                            method
                                                    "
                                                >
                                                    <component
                                                        :is="
                                                            paymentIcon(method)
                                                        "
                                                        :size="14"
                                                        :stroke-width="2"
                                                        class="payment-method-pill__icon"
                                                        aria-hidden="true"
                                                    />
                                                    <span>{{ method }}</span>
                                                </button>
                                            </div>
                                            <InputError
                                                :message="
                                                    bookingForm.errors
                                                        .paid_payment_method
                                                "
                                            />
                                        </div>
                                    </div>
                                </div>

                                <div class="billing-field">
                                    <label for="booking-staff-notes">
                                        Internal Counter Note
                                    </label>
                                    <InputText
                                        id="booking-staff-notes"
                                        v-model="bookingForm.staff_notes"
                                        placeholder="Optional counter or packing handoff note..."
                                        fluid
                                    />
                                    <InputError
                                        :message="
                                            bookingForm.errors.staff_notes
                                        "
                                    />
                                </div>
                            </div>

                            <div class="billing-footer">
                                <div class="billing-summary">
                                    <span>
                                        <strong>
                                            {{ bookingForm.medicines.length }}
                                        </strong>
                                        {{
                                            bookingForm.medicines.length === 1
                                                ? 'medicine'
                                                : 'medicines'
                                        }}
                                        <template
                                            v-if="bookingTotalMedicineUnits > 0"
                                        >
                                            ({{ bookingTotalMedicineUnits }}
                                            qty)
                                        </template>
                                    </span>
                                    <span
                                        v-if="
                                            selectedMedicineBooking.daysPrescription
                                        "
                                    >
                                        ·
                                        {{
                                            formatDaysLabel(
                                                selectedMedicineBooking.daysPrescription,
                                            )
                                        }}
                                        Rx
                                    </span>
                                    <span>
                                        ·
                                        <strong>
                                            {{ bookingAmountPreview }}
                                        </strong>
                                        ({{ bookingForm.payment_type }})
                                    </span>
                                </div>

                                <Button
                                    type="submit"
                                    :icon="
                                        selectedMedicineBooking.fulfillmentType ===
                                        'courier'
                                            ? 'pi pi-send'
                                            : 'pi pi-check-circle'
                                    "
                                    :label="
                                        selectedMedicineBooking.fulfillmentType ===
                                        'courier'
                                            ? 'Dispense & Send to Courier'
                                            : 'Dispense & Save Payment'
                                    "
                                    :severity="
                                        selectedMedicineBooking.fulfillmentType ===
                                        'courier'
                                            ? 'info'
                                            : 'success'
                                    "
                                    :loading="bookingForm.processing"
                                    class="submit-btn"
                                />
                            </div>
                        </article>
                    </form>
                </template>

                <article
                    v-else
                    class="page-card admin-empty-state admin-empty-state--soft admin-selection-placeholder"
                >
                    <i class="pi pi-box"></i>
                    <h3>No medicine booking selected</h3>
                    <p>
                        Once the doctor prescribes medicines in Medicine
                        Bookings and sends them to Medicine Tracking, they will
                        appear here for dispensing and payment collection.
                    </p>
                </article>
            </div>
        </section>

        <CollectBalanceDialog
            v-model:visible="balanceDialogVisible"
            :patient-id="balanceDialogPatientId"
            :patient-name="balanceDialogPatientName"
            @settled="reloadAfterBalanceSettled"
        />
    </div>
</template>

<style scoped>
.medicine-tracking-workspace {
    min-width: 0;
    max-width: 100%;
}

/* Top-Level Queue Switcher Bar */
.tracking-mode-bar {
    display: flex;
    align-items: center;
    width: 100%;
    padding: 0.5rem 0.65rem !important;
    min-width: 0;
    max-width: 100%;
}

.tracking-mode-tabs {
    width: 100%;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.35rem;
    padding: 0.25rem;
    border-radius: 8px;
    background: color-mix(
        in srgb,
        var(--surface-ground) 72%,
        var(--surface-card)
    );
}

.tracking-mode-tab {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    flex: 1 0 auto;
    padding: 0.55rem 0.95rem;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: var(--text-secondary-color);
    font-family: inherit;
    font-size: 0.86rem;
    font-weight: 700;
    white-space: nowrap;
    cursor: pointer;
    transition: all 0.15s ease;
}

.tracking-mode-tab:hover {
    color: var(--text-color);
}

.tracking-mode-tab.is-active {
    background: var(--primary-color);
    color: var(--primary-contrast-color);
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.12);
}

.tracking-mode-tab__badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.4rem;
    height: 1.4rem;
    padding: 0 0.42rem;
    border-radius: 999px;
    background: color-mix(in srgb, var(--text-color) 10%, transparent);
    font-size: 0.74rem;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
    flex-shrink: 0;
}

.tracking-mode-tab__badge.has-pending {
    background: #fef3c7;
    color: #b45309;
}

.tracking-mode-tab.is-active .tracking-mode-tab__badge {
    background: rgba(255, 255, 255, 0.22);
    color: #ffffff;
}

@media (max-width: 640px) {
    .tracking-mode-tab {
        padding: 0.52rem 0.5rem;
        font-size: 0.82rem;
    }
}

/* Split layout matching VitalsTracking.vue, CourierParcels.vue & Patients.vue */
.medicine-split-view {
    display: grid;
    grid-template-columns: minmax(20rem, 0.85fr) minmax(0, 1.45fr);
    gap: 1rem;
    align-items: start;
    min-width: 0;
    max-width: 100%;
}

@media (max-width: 1080px) {
    .medicine-split-view {
        grid-template-columns: 1fr;
    }
}

/* Override global .p-button { width: 100% } from app.scss for inline controls */
.medicine-tracking-workspace
    :deep(.p-button:not(.p-autocomplete-dropdown):not(.p-inputnumber-button)) {
    width: auto;
    flex-shrink: 0;
    white-space: nowrap;
    border-radius: 6px;
}

.medicine-tracking-workspace
    :deep(
        .p-button.p-button-icon-only:not(.p-autocomplete-dropdown):not(
                .p-inputnumber-button
            )
    ) {
    width: 2.25rem;
    height: 2.25rem;
}

.billing-card :deep(.p-inputnumber-input),
.billing-card :deep(.p-select) {
    border-radius: 6px;
}

/* Left Queue Pane */
.queue-pane {
    padding: 0;
    overflow: hidden;
    min-width: 0;
}

.queue-toolbar {
    padding: 1.15rem 1.25rem;
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    border-bottom: 1px solid var(--surface-border);
    background: var(--surface-card);
}

.queue-toolbar__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}

.queue-toolbar__copy {
    display: grid;
    gap: 0.2rem;
    min-width: 0;
}

.panel-subtitle {
    margin: 0;
    color: var(--text-secondary-color);
    font-size: 0.82rem;
    line-height: 1.35;
}

.queue-search-row {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.queue-search-wrapper {
    position: relative;
    display: flex;
    align-items: center;
    flex: 1 1 auto;
    min-width: 0;
}

.queue-search-icon {
    position: absolute;
    left: 0.85rem;
    top: 50%;
    transform: translateY(-50%);
    color: var(--text-secondary-color);
    font-size: 0.85rem;
    z-index: 1;
    pointer-events: none;
}

:deep(.queue-search-input) {
    padding-left: 2.35rem !important;
    width: 100%;
    border-radius: 6px;
}

.queue-filter-pills {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
}

.queue-filter-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.32rem;
    padding: 0.35rem 0.75rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: color-mix(
        in srgb,
        var(--surface-ground) 65%,
        var(--surface-card)
    );
    color: var(--text-secondary-color);
    font-family: inherit;
    font-size: 0.78rem;
    font-weight: 600;
    line-height: 1.2;
    white-space: nowrap;
    flex-shrink: 0;
    cursor: pointer;
    transition: all 0.15s ease;
}

.queue-filter-pill__count {
    font-size: 0.68rem;
    font-weight: 800;
    padding: 0.05rem 0.38rem;
    border-radius: 999px;
    background: color-mix(in srgb, var(--text-color) 10%, transparent);
    font-variant-numeric: tabular-nums;
}

.queue-filter-pill:hover {
    border-color: var(--primary-color);
    color: var(--text-color);
}

.queue-filter-pill.is-active {
    background: var(--primary-color);
    border-color: var(--primary-color);
    color: var(--primary-contrast-color);
}

.queue-filter-pill.is-active .queue-filter-pill__count {
    background: rgba(255, 255, 255, 0.22);
    color: #ffffff;
}

.queue-directory-list {
    max-height: calc(100vh - 21rem);
    background: var(--surface-card);
}

.queue-directory-item {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.95rem 1.2rem;
    border: 0;
    border-bottom: 1px solid var(--surface-border);
    border-left: 3px solid transparent;
    background: transparent;
    text-align: left;
    font-family: inherit;
    cursor: pointer;
    transition:
        background-color 0.15s ease,
        border-color 0.15s ease;
}

.queue-directory-item:last-child {
    border-bottom: 0;
}

.queue-directory-item:hover {
    background: var(--surface-hover);
}

.queue-directory-item.is-selected {
    background: color-mix(
        in srgb,
        var(--primary-color) 7%,
        var(--surface-card)
    );
    border-left-color: var(--primary-color);
}

.queue-directory-item__left {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    min-width: 0;
    flex: 1 1 auto;
}

.queue-token-chip {
    flex-shrink: 0;
}

.queue-directory-item__identity {
    display: flex;
    flex-direction: column;
    gap: 0.18rem;
    min-width: 0;
}

.queue-directory-item__name {
    font-size: 0.95rem;
    font-weight: 700;
    color: var(--text-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.queue-directory-item__meta {
    font-size: 0.78rem;
    color: var(--text-secondary-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.queue-better-text {
    font-weight: 700;
}

.queue-directory-item__right {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 0.28rem;
    flex-shrink: 0;
}

.queue-status-tag {
    font-size: 0.72rem;
    font-weight: 700;
}

.queue-rx-meta {
    display: inline-flex;
    align-items: center;
    gap: 0.28rem;
    font-size: 0.74rem;
    font-weight: 600;
    color: var(--primary-color);
}

.queue-rx-meta i {
    font-size: 0.7rem;
}

/* Right Detail Stack */
.dispatch-detail-stack,
.dispatch-form-stack {
    display: grid;
    gap: 1rem;
    min-width: 0;
    max-width: 100%;
}

/* Card 1: Selected Patient & Clinical Summary */
.patient-summary-card {
    display: grid;
    gap: 1rem;
    min-width: 0;
    max-width: 100%;
}

.patient-summary-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
}

.patient-summary-identity {
    display: flex;
    align-items: center;
    gap: 0.9rem;
    min-width: 0;
    flex: 1 1 18rem;
}

.patient-avatar {
    width: 3rem !important;
    height: 3rem !important;
    background: var(--primary-color) !important;
    color: var(--primary-contrast-color) !important;
    font-weight: 700;
    font-size: 1rem;
    flex-shrink: 0;
}

.patient-summary-copy {
    display: grid;
    gap: 0.25rem;
    min-width: 0;
}

.patient-summary-eyebrow-row {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.4rem;
}

.patient-summary-name {
    margin: 0;
    font-size: 1.3rem;
    font-weight: 700;
    color: var(--text-color);
    line-height: 1.2;
}

.patient-summary-meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.35rem 0.75rem;
    font-size: 0.83rem;
    color: var(--text-secondary-color);
}

.patient-summary-meta span {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
}

.patient-summary-meta i {
    font-size: 0.78rem;
    color: var(--primary-color);
}

.patient-summary-rx {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 0.12rem;
    padding: 0.65rem 0.95rem;
    border-radius: 8px;
    border: 1px solid
        color-mix(in srgb, var(--primary-color) 25%, var(--surface-border));
    background: color-mix(
        in srgb,
        var(--primary-color) 7%,
        var(--surface-card)
    );
    flex-shrink: 0;
}

.patient-summary-rx__label {
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--text-secondary-color);
}

.patient-summary-rx__value {
    font-size: 1.15rem;
    font-weight: 800;
    color: var(--primary-color);
    line-height: 1.2;
}

.patient-summary-rx__sub {
    font-size: 0.76rem;
    font-weight: 600;
    color: var(--text-secondary-color);
}

.clinical-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.75rem;
}

@media (max-width: 640px) {
    .clinical-grid {
        grid-template-columns: 1fr;
    }

    .patient-summary-rx {
        width: 100%;
        align-items: flex-start;
    }
}

.clinical-item {
    display: flex;
    align-items: flex-start;
    gap: 0.7rem;
    padding: 0.8rem 0.95rem;
    border-radius: 8px;
    border: 1px solid var(--surface-border);
    background: color-mix(
        in srgb,
        var(--surface-ground) 55%,
        var(--surface-card)
    );
}

.clinical-item__icon {
    width: 1.9rem;
    height: 1.9rem;
    border-radius: 6px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--primary-color);
    display: grid;
    place-items: center;
    font-size: 0.85rem;
    flex-shrink: 0;
}

.clinical-item__body {
    display: grid;
    gap: 0.18rem;
    min-width: 0;
    flex: 1 1 auto;
    width: 100%;
}

.clinical-item__label {
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--text-secondary-color);
}

.clinical-item__text {
    margin: 0;
    font-size: 0.88rem;
    line-height: 1.45;
    color: var(--text-color);
    white-space: pre-line;
    word-break: break-word;
}

.clinical-item__text.is-empty {
    color: var(--text-secondary-color);
    font-style: italic;
}

.improvement-meter__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.45rem;
    flex-wrap: wrap;
}

.improvement-meter__pill {
    display: inline-flex;
    align-items: center;
    padding: 0.12rem 0.5rem;
    border-radius: 999px;
    border: 1px solid transparent;
    font-size: 0.72rem;
    font-weight: 800;
    white-space: nowrap;
}

.improvement-meter__track {
    margin-top: 0.38rem;
    width: 100%;
    height: 0.44rem;
    border-radius: 999px;
    background: color-mix(in srgb, var(--surface-border) 80%, transparent);
    overflow: hidden;
}

.improvement-meter__fill {
    height: 100%;
    border-radius: 999px;
    transition: width 0.25s ease;
}

.instructions-callout {
    padding: 0.8rem 1rem;
    border-radius: 8px;
    border: 1px solid var(--surface-border);
    border-left: 3px solid var(--primary-color);
    background: color-mix(
        in srgb,
        var(--primary-color) 5%,
        var(--surface-card)
    );
}

.instructions-callout__label {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.73rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--primary-color);
}

.instructions-callout__text {
    margin: 0.3rem 0 0;
    font-size: 0.88rem;
    line-height: 1.45;
    color: var(--text-color);
    white-space: pre-line;
}

.staff-note-callout {
    padding: 0.7rem 1rem;
    border-radius: 8px;
    border: 1px solid var(--surface-border);
    border-left: 3px solid #f59e0b;
    background: color-mix(in srgb, #f59e0b 6%, var(--surface-card));
}

.staff-note-callout__label {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: #b45309;
}

.staff-note-callout__text {
    margin: 0.25rem 0 0;
    font-size: 0.86rem;
    line-height: 1.4;
    color: var(--text-color);
}

/* Card 2: Medicines & History Workspace */
.workspace-card {
    padding: 0;
    overflow: hidden;
    min-width: 0;
    max-width: 100%;
}

.workspace-card__header {
    padding: 0.65rem 1.25rem;
    display: flex;
    align-items: center;
    width: 100%;
    border-bottom: 1px solid var(--surface-border);
    background: var(--surface-card);
}

.workspace-tabs {
    width: 100%;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.35rem;
    padding: 0.25rem;
    border-radius: 8px;
    border: 1px solid var(--surface-border);
    background: color-mix(
        in srgb,
        var(--surface-ground) 70%,
        var(--surface-card)
    );
}

.workspace-tab {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 1 0 auto;
    gap: 0.45rem;
    padding: 0.52rem 0.95rem;
    border: 1px solid transparent;
    border-radius: 6px;
    background: transparent;
    color: var(--text-secondary-color);
    font-family: inherit;
    font-size: 0.85rem;
    font-weight: 600;
    white-space: nowrap;
    cursor: pointer;
    transition: all 0.15s ease;
}

.workspace-tab:hover {
    color: var(--text-color);
}

.workspace-tab.is-active {
    background: var(--surface-card);
    border-color: color-mix(
        in srgb,
        var(--primary-color) 28%,
        var(--surface-border)
    );
    color: var(--primary-color);
    font-weight: 700;
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.06);
}

.workspace-tab__count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.35rem;
    height: 1.35rem;
    padding: 0 0.35rem;
    border-radius: 999px;
    background: color-mix(
        in srgb,
        var(--surface-ground) 85%,
        var(--surface-card)
    );
    font-size: 0.72rem;
    font-weight: 700;
    color: var(--text-secondary-color);
}

.workspace-tab.is-active .workspace-tab__count {
    background: color-mix(
        in srgb,
        var(--primary-color) 14%,
        var(--surface-card)
    );
    color: var(--primary-color);
}

.quick-add-strip {
    padding: 1rem 1.25rem;
    border-bottom: 1px solid var(--surface-border);
    background: color-mix(
        in srgb,
        var(--surface-ground) 45%,
        var(--surface-card)
    );
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
}

.quick-add-row {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    flex-wrap: wrap;
    width: 100%;
}

.quick-add-autocomplete {
    flex: 1 1 16rem;
    min-width: 0;
}

.suggestion-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    width: 100%;
    gap: 0.75rem;
}

.suggestion-row__label {
    font-weight: 700;
    font-size: 0.85rem;
}

.empty-medicines-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    padding: 2.25rem 1.25rem;
    text-align: center;
    color: var(--text-secondary-color);
}

.empty-medicines-state i {
    font-size: 1.75rem;
    opacity: 0.6;
}

.empty-medicines-state p {
    margin: 0;
    font-size: 0.88rem;
    max-width: 28rem;
}

.medicine-table-wrap {
    overflow-x: auto;
    background: var(--surface-card);
}

.medicine-table {
    width: 100%;
    border-collapse: collapse;
}

.medicine-table th,
.medicine-table td {
    padding: 0.68rem 0.9rem;
    text-align: left;
    border-bottom: 1px solid var(--surface-border);
    vertical-align: middle;
}

.medicine-table th {
    background: color-mix(
        in srgb,
        var(--surface-ground) 65%,
        var(--surface-card)
    );
    color: var(--text-secondary-color);
    font-size: 0.73rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    white-space: nowrap;
}

.medicine-table tbody tr:last-child td {
    border-bottom: 0;
}

.medicine-table tbody tr:hover {
    background: var(--surface-hover);
}

.med-name-row {
    display: flex;
    align-items: center;
    gap: 0.6rem;
}

.med-index {
    width: 1.5rem;
    height: 1.5rem;
    border-radius: 999px;
    background: var(--surface-ground);
    color: var(--text-secondary-color);
    font-size: 0.74rem;
    font-weight: 700;
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.med-name-text {
    font-size: 0.9rem;
    color: var(--text-color);
}

.med-tags {
    display: flex;
    align-items: center;
    gap: 0.35rem;
    flex-wrap: wrap;
}

.med-tag {
    font-size: 0.72rem;
    font-weight: 700;
}

.muted-dash {
    color: var(--text-secondary-color);
}

/* Joined horizontal quantity stepper */
.qty-stepper {
    width: 7.25rem;
}

.qty-stepper :deep(.p-inputnumber) {
    width: 100%;
    display: flex;
}

.qty-stepper :deep(.p-inputnumber-input) {
    width: 1%;
    min-width: 0;
    flex: 1 1 auto;
    text-align: center;
    font-weight: 700;
    border-radius: 0 !important;
    padding: 0.42rem 0.2rem;
}

.qty-stepper :deep(.p-inputnumber-decrement-button) {
    flex: 0 0 2rem;
    width: 2rem;
    border-radius: 6px 0 0 6px !important;
}

.qty-stepper :deep(.p-inputnumber-increment-button) {
    flex: 0 0 2rem;
    width: 2rem;
    border-radius: 0 6px 6px 0 !important;
}

/* History Tab */
.history-pane {
    padding: 1.15rem 1.25rem;
}

.history-timeline {
    display: grid;
    gap: 1rem;
}

.history-record {
    border: 1px solid var(--surface-border);
    border-radius: 8px;
    overflow: hidden;
    background: var(--surface-card);
}

.history-record__header {
    padding: 0.75rem 1rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
    background: color-mix(
        in srgb,
        var(--surface-ground) 65%,
        var(--surface-card)
    );
    border-bottom: 1px solid var(--surface-border);
}

.history-record__meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.5rem;
}

.history-record__date {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.88rem;
    font-weight: 700;
    color: var(--text-color);
}

.history-record__date i {
    color: var(--primary-color);
    font-size: 0.85rem;
}

.history-record__notes {
    padding: 0.65rem 1rem;
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem 1.25rem;
    font-size: 0.83rem;
    color: var(--text-secondary-color);
    border-bottom: 1px solid var(--surface-border);
    background: color-mix(
        in srgb,
        var(--surface-ground) 35%,
        var(--surface-card)
    );
}

.history-record__notes strong {
    color: var(--text-color);
}

.history-table th,
.history-table td {
    padding: 0.6rem 1rem;
    font-size: 0.86rem;
}

.history-empty-meds {
    margin: 0;
    padding: 0.9rem 1rem;
    font-size: 0.85rem;
    color: var(--text-secondary-color);
}

/* Card 3: Payment Details */
.billing-card {
    display: grid;
    gap: 1.1rem;
    min-width: 0;
    max-width: 100%;
}

.billing-card__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.billing-card__title-group {
    display: flex;
    align-items: center;
    gap: 0.75rem;
}

.billing-card__icon {
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 8px;
    background: color-mix(
        in srgb,
        var(--primary-color) 12%,
        var(--surface-card)
    );
    color: var(--primary-color);
    display: grid;
    place-items: center;
    font-size: 0.95rem;
    flex-shrink: 0;
}

.billing-card__title {
    margin: 0;
    font-size: 1.05rem;
    font-weight: 700;
    color: var(--text-color);
}

.billing-card__subtitle {
    margin: 0.15rem 0 0;
    font-size: 0.82rem;
    color: var(--text-secondary-color);
}

.billing-total-pill {
    padding: 0.35rem 0.85rem;
    border-radius: 999px;
    border: 1px solid
        color-mix(in srgb, var(--primary-color) 28%, var(--surface-border));
    background: color-mix(
        in srgb,
        var(--primary-color) 9%,
        var(--surface-card)
    );
    color: var(--primary-color);
    font-size: 1.02rem;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
    flex-shrink: 0;
}

.billing-field--amount :deep(.p-inputnumber-input) {
    font-size: 1rem;
    font-weight: 700;
}

.billing-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 0.9rem;
    align-items: start;
}

.billing-field--amount {
    max-width: 18rem;
}

@media (max-width: 640px) {
    .billing-field--amount {
        max-width: none;
    }
}

.billing-field {
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
}

.billing-field label,
.billing-field__label {
    font-size: 0.84rem;
    font-weight: 600;
    color: var(--text-color);
}

.required {
    color: #ef4444;
}

.payment-method-pills {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(8.2rem, 1fr));
    gap: 0.45rem;
    width: 100%;
}

.payment-method-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    width: 100%;
    min-width: 0;
    min-height: 2.5rem;
    padding: 0.45rem 0.65rem;
    border-radius: 6px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-secondary-color);
    font-family: inherit;
    font-size: 0.8rem;
    font-weight: 600;
    cursor: pointer;
    white-space: nowrap;
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease,
        color 0.15s ease,
        box-shadow 0.15s ease;
}

.payment-method-pill__icon {
    width: 15px;
    height: 15px;
    flex-shrink: 0;
}

.payment-method-pill:hover {
    border-color: var(--primary-color);
    color: var(--text-color);
}

.payment-method-pill.is-active {
    background: color-mix(
        in srgb,
        var(--primary-color) 11%,
        var(--surface-card)
    );
    border-color: var(--primary-color);
    color: var(--primary-color);
    font-weight: 700;
    box-shadow: inset 0 0 0 1px var(--primary-color);
}

.billing-footer {
    padding-top: 1rem;
    border-top: 1px solid var(--surface-border);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.85rem;
    flex-wrap: wrap;
}

.billing-summary {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.35rem;
    font-size: 0.86rem;
    color: var(--text-secondary-color);
}

.billing-summary strong {
    color: var(--text-color);
}

.submit-btn {
    font-weight: 700;
}

@media (max-width: 640px) {
    .medicine-tracking-workspace :deep(.submit-btn) {
        width: 100%;
    }
}

.text-center {
    text-align: center;
}

.text-right {
    text-align: right;
}

.past-balance-banner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
    padding: 0.65rem 0.9rem;
    border-radius: 10px;
    border: 1px solid color-mix(in srgb, #f59e0b 36%, var(--surface-border));
    background: color-mix(in srgb, #f59e0b 10%, var(--surface-card));
}

.past-balance-banner__copy {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.84rem;
    color: #b45309;
}

.past-balance-banner__copy strong {
    color: #92400e;
    font-weight: 800;
}

.partial-balance-box {
    grid-column: 1 / -1;
    display: flex;
    flex-direction: column;
    gap: 0.7rem;
    padding: 0.85rem 0.95rem;
    border-radius: 10px;
    border: 1px dashed color-mix(in srgb, #f59e0b 45%, var(--surface-border));
    background: color-mix(in srgb, #f59e0b 7%, var(--surface-card));
}

.partial-balance-box__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.6rem;
    flex-wrap: wrap;
}

.partial-balance-box__title {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.8rem;
    font-weight: 700;
    color: #b45309;
}

.partial-balance-box__due {
    font-size: 0.8rem;
    color: var(--text-color-secondary);
}

.partial-balance-box__due strong {
    color: #b45309;
    font-weight: 800;
}

.partial-balance-box__grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.85rem;
}

.partial-label-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.45rem;
    flex-wrap: wrap;
}

.partial-quick-btns {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
}

.partial-quick-btn {
    padding: 0.14rem 0.48rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-color-secondary);
    font-family: inherit;
    font-size: 0.69rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.15s ease;
}

.partial-quick-btn:hover,
.partial-quick-btn.is-active {
    border-color: #d97706;
    background: #d97706;
    color: #ffffff;
}

.payment-method-pills--compact {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
}

@media (max-width: 768px) {
    .partial-balance-box__grid,
    .payment-method-pills--compact {
        grid-template-columns: 1fr;
    }
}
</style>
