<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { echo, echoIsConfigured } from '@laravel/echo-vue';
import AutoComplete from 'primevue/autocomplete';
import Avatar from 'primevue/avatar';
import Button from 'primevue/button';
import DatePicker from 'primevue/datepicker';
import Dialog from 'primevue/dialog';
import Drawer from 'primevue/drawer';
import InputNumber from 'primevue/inputnumber';
import InputText from 'primevue/inputtext';
import Tag from 'primevue/tag';
import Textarea from 'primevue/textarea';
import { useToast } from 'primevue/usetoast';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import PatientController from '@/actions/App/Http/Controllers/Admin/PatientController';
import AdminScroller from '@/components/AdminScroller.vue';
import InputError from '@/components/InputError.vue';
import QuickVisitReasons from '@/components/QuickVisitReasons.vue';
import { useAdminHeaderTeleport } from '@/composables/useAdminHeaderTeleport';
import { useSplitViewScroll } from '@/composables/useSplitViewScroll';
import http, { pushToast } from '@/lib/http';
import { courierParcels, medicineBookings } from '@/routes/admin';
import {
    destroy as destroyBookingAction,
    receipt as receiptAction,
    sendToCourier as sendToCourierAction,
    store as storeBookingAction,
    update as updateBookingAction,
} from '@/routes/admin/medicine-bookings';

type DispensedMedicine = {
    name: string;
    category: string;
    size: string;
    quantity: number;
    isCustom?: boolean;
};

type InventoryMedicine = {
    id: number;
    medicine_id: number;
    category_id: number | null;
    size_id: number | null;
    name: string;
    category: string | null;
    size: string | null;
    quantity: number;
};

type QuickAddOption = {
    label: string;
    name: string;
    category: string;
    size: string;
    stock: number;
};

type BookingItem = {
    id: number;
    patientId: number;
    patientName: string;
    isDependent: boolean;
    parentName: string | null;
    phone: string | null;
    email: string | null;
    age: number | null;
    gender: string | null;
    maritalStatus: string | null;
    city: string | null;
    address: string | null;
    requestType: 'repeat' | 'new_complaints';
    requestTypeLabel: string;
    fulfillmentType: 'pickup' | 'courier';
    fulfillmentLabel: string;
    status: 'pending' | 'ready' | 'dispatched' | 'completed' | 'cancelled';
    statusLabel: string;
    preferredDate: string | null;
    preferredDateLabel: string | null;
    preferredSession: string | null;
    deliveryAddress: string | null;
    requestedDays: number | null;
    complaints: string | null;
    medicines: Array<{
        id: string;
        label: string;
        name: string;
        category: string;
        size: string;
        quantity: number;
    }>;
    daysPrescription: number | null;
    followUpDate: string | null;
    followUpDateLabel: string | null;
    medicationInstructions: string | null;
    staffNotes: string | null;
    amount: string | null;
    paymentType: string | null;
    paymentStatus: 'unpaid' | 'paid';
    stockDeducted: boolean;
    courierParcelId: number | null;
    courierParcelStatus: string | null;
    bookedByLabel: string;
    fulfilledByName: string | null;
    fulfilledAtLabel: string | null;
    createdAtLabel: string | null;
};

type ClinicalHistoryMedicine = {
    id: string;
    label: string;
    name: string;
    category: string;
    size: string;
    quantity: number;
};

type ClinicalHistoryEntry = {
    key: string;
    source: 'appointment' | 'medicine_booking' | 'parcel';
    badge: string;
    dateLabel: string;
    sortDate: string;
    status: string;
    complaints: Array<{ label: string; text: string }>;
    diagnosis: string | null;
    treatment: string | null;
    vitals: {
        temperature?: string | null;
        blood_pressure?: string | null;
        weight?: string | null;
        pulse_rate?: string | null;
        spo2?: string | null;
        medical_history?: string[];
    } | null;
    medicines: ClinicalHistoryMedicine[];
    daysPrescription: number | null;
    instructions: string | null;
    amount: string | null;
    paymentType: string | null;
};

type PatientSearchResult = {
    id: number;
    name: string;
    label: string;
    phone: string | null;
    city: string | null;
    address: string | null;
    delivery_address: string | null;
};

const props = defineProps<{
    bookings: BookingItem[];
    selectedId: number | null;
    selectedBooking: BookingItem | null;
    patientHistory: ClinicalHistoryEntry[];
    summary: {
        pending: number;
        ready_or_dispatched: number;
        completed_today: number;
        total_active: number;
    };
    filters: {
        search: string;
        status: string;
        fulfillment: string;
    };
    medicinesInventory: InventoryMedicine[];
    categories: string[];
    sizes: string[];
    clinicToday: string;
}>();

defineOptions({
    layout: {
        title: 'Medicine Bookings',
        subtitle:
            'Review patient medicine history & complaints, dispense medicines, and manage pickup or courier orders',
    },
});

const toast = useToast();
const canTeleportActions = useAdminHeaderTeleport();
const {
    listPaneRef,
    detailPaneRef,
    scrollToDetailsOnMobile,
    scrollToListOnMobile,
} = useSplitViewScroll();

// Queue filters
const searchInput = ref(props.filters.search ?? '');
const activeStatusFilter = ref(props.filters.status ?? 'active');
const activeFulfillmentFilter = ref(props.filters.fulfillment ?? 'all');
let searchDebounce: ReturnType<typeof setTimeout> | null = null;

// Workspace tab (Dispense & Payment | Full Clinical History) + Slide-Over History Drawer
const activeTab = ref<'dispense' | 'history'>('dispense');
const historyDrawerVisible = ref(false);

// History filters
const historyFilter = ref<
    'all' | 'appointment' | 'medicine_booking' | 'parcel'
>('all');
const historySearch = ref('');

// Dialog states
const newBookingVisible = ref(false);
const deleteDialogVisible = ref(false);
const isDeleting = ref(false);
const sendingToCourier = ref(false);

// Walk-in / Phone Booking modal state
const selectedPatientOption = ref<PatientSearchResult | null>(null);
const patientSuggestions = ref<PatientSearchResult[]>([]);

const newBookingForm = useForm({
    patient_id: null as number | null,
    request_type: 'repeat' as 'repeat' | 'new_complaints',
    fulfillment_type: 'pickup' as 'pickup' | 'courier',
    preferred_date: props.clinicToday,
    preferred_session: 'morning' as 'morning' | 'evening',
    delivery_address: '',
    requested_days: 15 as number | null,
    complaints: '',
});

const PRESET_DAYS = [7, 15, 30] as const;

const PAYMENT_METHODS = [
    'Cash',
    'UPI',
    'Net Banking',
    'Not Applicable',
    'Balance',
] as const;

const statusFilterTabs = computed(() => [
    { label: 'Active', value: 'active', count: props.summary.total_active },
    { label: 'Pending', value: 'pending', count: props.summary.pending },
    {
        label: 'Ready / Sent',
        value: 'ready_or_dispatched',
        count: props.summary.ready_or_dispatched,
    },
    { label: 'Completed', value: 'completed', count: null },
    { label: 'All', value: 'all', count: null },
]);

const FULFILLMENT_FILTER_OPTIONS = [
    { label: 'All', value: 'all' },
    { label: 'Pickup', value: 'pickup' },
    { label: 'Courier', value: 'courier' },
];

// Fulfillment form for selected booking
const dispenseForm = reactive({
    medicines: [] as DispensedMedicine[],
    days_prescription: null as number | null,
    follow_up_date: '' as string,
    medication_instructions: '',
    staff_notes: '',
    delivery_address: '',
    amount: null as number | null,
    payment_type: 'Cash' as string,
    payment_status: 'paid' as 'paid' | 'unpaid',
    processing: false,
    errors: {} as Record<string, string>,
});

const quickAddValue = ref<QuickAddOption | string | null>(null);
const medicineSuggestions = ref<QuickAddOption[]>([]);

const getInitials = (name: string): string => {
    const parts = name.trim().split(/\s+/).filter(Boolean);

    if (parts.length >= 2) {
        return `${parts[0][0]}${parts[1][0]}`.toUpperCase();
    }

    return name.slice(0, 2).toUpperCase() || 'PT';
};

const toDateModel = (value: string | null): Date | null => {
    if (!value) {
        return null;
    }

    const parsed = new Date(`${value}T00:00:00`);

    return Number.isNaN(parsed.getTime()) ? null : parsed;
};

const formatDateIso = (value: Date | null): string => {
    if (!value) {
        return '';
    }

    const year = value.getFullYear();
    const month = String(value.getMonth() + 1).padStart(2, '0');
    const day = String(value.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
};

const followUpModel = computed<Date | null>({
    get: () => toDateModel(dispenseForm.follow_up_date),
    set: (val) => {
        dispenseForm.follow_up_date = formatDateIso(val);
    },
});

const onPrescriptionDaysChange = (days: number | null): void => {
    dispenseForm.days_prescription = days;

    if (days !== null && days > 0) {
        const base = new Date(`${props.clinicToday}T00:00:00`);
        base.setDate(base.getDate() + days);
        dispenseForm.follow_up_date = formatDateIso(base);
    }
};

const selectPaymentMethod = (method: string): void => {
    if (method === 'Balance') {
        dispenseForm.payment_type = 'Balance';
        dispenseForm.payment_status = 'unpaid';

        return;
    }

    dispenseForm.payment_type = method;
    dispenseForm.payment_status = 'paid';
};

const syncFormFromSelected = (booking: BookingItem | null): void => {
    dispenseForm.errors = {};

    if (!booking) {
        dispenseForm.medicines = [];
        dispenseForm.days_prescription = null;
        dispenseForm.follow_up_date = '';
        dispenseForm.medication_instructions = '';
        dispenseForm.staff_notes = '';
        dispenseForm.delivery_address = '';
        dispenseForm.amount = null;
        dispenseForm.payment_type = 'Cash';
        dispenseForm.payment_status = 'paid';

        return;
    }

    dispenseForm.medicines = booking.medicines.map((m) => ({
        name: m.name || m.label,
        category: m.category ?? '',
        size: m.size ?? '',
        quantity: Math.max(1, m.quantity || 1),
        isCustom: false,
    }));

    const effectiveDays = booking.daysPrescription ?? booking.requestedDays;
    dispenseForm.days_prescription = effectiveDays;

    if (booking.followUpDate) {
        dispenseForm.follow_up_date = booking.followUpDate;
    } else if (effectiveDays && effectiveDays > 0) {
        const base = new Date(`${props.clinicToday}T00:00:00`);
        base.setDate(base.getDate() + effectiveDays);
        dispenseForm.follow_up_date = formatDateIso(base);
    } else {
        dispenseForm.follow_up_date = '';
    }

    dispenseForm.medication_instructions = booking.medicationInstructions ?? '';
    dispenseForm.staff_notes = booking.staffNotes ?? '';
    dispenseForm.delivery_address =
        booking.deliveryAddress ?? booking.address ?? '';
    dispenseForm.amount =
        booking.amount !== null ? Number(booking.amount) : null;

    if (booking.paymentStatus === 'paid') {
        dispenseForm.payment_status = 'paid';
        dispenseForm.payment_type = booking.paymentType || 'Cash';
    } else if (booking.status === 'pending') {
        dispenseForm.payment_status = 'paid';
        dispenseForm.payment_type = booking.paymentType || 'Cash';
    } else {
        dispenseForm.payment_status = 'unpaid';
        dispenseForm.payment_type = booking.paymentType || 'Balance';
    }
};

watch(
    () => props.selectedBooking,
    (booking) => {
        syncFormFromSelected(booking);
        historyFilter.value = 'all';
        historySearch.value = '';
    },
    { immediate: true },
);

// Queue navigation & filters
const applyFilters = (selectedId: number | null = props.selectedId): void => {
    router.get(
        medicineBookings({
            query: {
                status: activeStatusFilter.value,
                fulfillment: activeFulfillmentFilter.value,
                search: searchInput.value.trim() || undefined,
                selected: selectedId ?? undefined,
            },
        }).url,
        {},
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
};

const onSearchInput = (): void => {
    if (searchDebounce) {
        clearTimeout(searchDebounce);
    }

    searchDebounce = setTimeout(() => {
        applyFilters(null);
    }, 260);
};

const clearSearch = (): void => {
    searchInput.value = '';
    applyFilters(null);
};

const selectBooking = (booking: BookingItem): void => {
    if (booking.id === props.selectedId) {
        scrollToDetailsOnMobile();

        return;
    }

    activeTab.value = 'dispense';
    applyFilters(booking.id);
    scrollToDetailsOnMobile();
};

// Inventory Autocomplete
const inventoryOptions = computed<QuickAddOption[]>(() =>
    props.medicinesInventory.map((item) => {
        const parts = [item.name];

        if (item.category) {
            parts.push(item.category);
        }

        if (item.size) {
            parts.push(item.size);
        }

        return {
            label: parts.join(' '),
            name: item.name,
            category: item.category ?? '',
            size: item.size ?? '',
            stock: item.quantity,
        };
    }),
);

const searchMedicines = (event: { query: string }): void => {
    const query = event.query.trim().toLowerCase();

    if (!query) {
        medicineSuggestions.value = inventoryOptions.value.slice(0, 25);

        return;
    }

    const tokens = query.split(/\s+/).filter(Boolean);
    medicineSuggestions.value = inventoryOptions.value
        .filter((opt) => {
            const haystack = opt.label.toLowerCase();

            return tokens.every((token) => haystack.includes(token));
        })
        .slice(0, 30);
};

const medicineKey = (name: string, category: string, size: string): string =>
    `${name.trim().toLowerCase()}|${category.trim().toLowerCase()}|${size.trim().toLowerCase()}`;

const dispenseMedicineKeys = computed<Set<string>>(
    () =>
        new Set(
            dispenseForm.medicines.map((m) =>
                medicineKey(m.name, m.category, m.size),
            ),
        ),
);

const isHistoryMedAlreadyAdded = (med: ClinicalHistoryMedicine): boolean =>
    dispenseMedicineKeys.value.has(
        medicineKey(
            med.name || med.label || '',
            med.category || '',
            med.size || '',
        ),
    );

const onQuickMedicineSelected = (event: { value: QuickAddOption }): void => {
    const picked = event.value;

    if (!picked || !picked.name) {
        return;
    }

    const existing = dispenseForm.medicines.find(
        (m) =>
            medicineKey(m.name, m.category, m.size) ===
            medicineKey(picked.name, picked.category, picked.size),
    );

    if (existing) {
        existing.quantity += 1;
    } else {
        dispenseForm.medicines.push({
            name: picked.name,
            category: picked.category,
            size: picked.size,
            quantity: 1,
            isCustom: false,
        });
    }

    quickAddValue.value = null;
};

const addCustomMedicineRow = (): void => {
    dispenseForm.medicines.push({
        name: '',
        category: props.categories[0] ?? '',
        size: props.sizes[0] ?? '',
        quantity: 1,
        isCustom: true,
    });
};

const removeMedicineRow = (index: number): void => {
    dispenseForm.medicines.splice(index, 1);
};

const availableStockForRow = (row: DispensedMedicine): number | null => {
    if (!row.name.trim()) {
        return null;
    }

    const match = props.medicinesInventory.find(
        (inv) =>
            inv.name.toLowerCase() === row.name.trim().toLowerCase() &&
            (inv.category ?? '').toLowerCase() ===
                row.category.trim().toLowerCase() &&
            (inv.size ?? '').toLowerCase() === row.size.trim().toLowerCase(),
    );

    return match ? match.quantity : null;
};

const totalMedicineUnits = computed(() =>
    dispenseForm.medicines.reduce(
        (sum, med) => sum + Math.max(1, Number(med.quantity || 1)),
        0,
    ),
);

const formattedAmountPreview = computed(() =>
    new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency: 'INR',
        maximumFractionDigits: 0,
    }).format(Number(dispenseForm.amount || 0)),
);

const latestPrescriptionEntry = computed<ClinicalHistoryEntry | null>(
    () =>
        props.patientHistory.find((entry) => entry.medicines.length > 0) ??
        null,
);

const paymentMethodOptions = computed<string[]>(() => {
    const current = (dispenseForm.payment_type || '').trim();
    const base: string[] = [...PAYMENT_METHODS];

    if (current !== '' && !base.includes(current)) {
        return [...base, current];
    }

    return base;
});

const paymentIcon = (method: string): string => {
    switch (method) {
        case 'Cash':
            return 'pi pi-wallet';
        case 'UPI':
            return 'pi pi-qrcode';
        case 'Net Banking':
            return 'pi pi-building-columns';
        case 'Not Applicable':
            return 'pi pi-ban';
        case 'Balance':
            return 'pi pi-clock';
        default:
            return 'pi pi-indian-rupee';
    }
};

// 1-click add a single medicine from history
const addSingleMedicineFromHistory = (med: ClinicalHistoryMedicine): void => {
    const name = (med.name || med.label || '').trim();

    if (!name) {
        return;
    }

    const key = medicineKey(name, med.category || '', med.size || '');
    const existing = dispenseForm.medicines.find(
        (m) => medicineKey(m.name, m.category, m.size) === key,
    );

    if (existing) {
        existing.quantity += 1;
        pushToast(toast, {
            type: 'info',
            message: `Increased ${name} qty to ${existing.quantity}.`,
        });

        return;
    }

    dispenseForm.medicines.push({
        name,
        category: med.category || '',
        size: med.size || '',
        quantity: Math.max(1, med.quantity || 1),
        isCustom: false,
    });

    pushToast(toast, {
        type: 'success',
        message: `Added ${med.label || name}.`,
    });
};

// 1-click repeat all medicines from any history card
const repeatFromHistory = (
    entry: ClinicalHistoryEntry,
    closeHistory = true,
): void => {
    if (!entry.medicines.length) {
        return;
    }

    let addedCount = 0;

    for (const med of entry.medicines) {
        const name = (med.name || med.label || '').trim();

        if (!name) {
            continue;
        }

        const key = medicineKey(name, med.category || '', med.size || '');
        const exists = dispenseForm.medicines.some(
            (m) => medicineKey(m.name, m.category, m.size) === key,
        );

        if (!exists) {
            dispenseForm.medicines.push({
                name,
                category: med.category || '',
                size: med.size || '',
                quantity: Math.max(1, med.quantity || 1),
                isCustom: false,
            });
            addedCount++;
        }
    }

    if (entry.daysPrescription && !dispenseForm.days_prescription) {
        dispenseForm.days_prescription = entry.daysPrescription;
        onPrescriptionDaysChange(entry.daysPrescription);
    }

    if (entry.instructions && !dispenseForm.medication_instructions.trim()) {
        dispenseForm.medication_instructions = entry.instructions;
    }

    if (closeHistory) {
        activeTab.value = 'dispense';
        historyDrawerVisible.value = false;
    }

    pushToast(toast, {
        type: addedCount > 0 ? 'success' : 'info',
        message:
            addedCount > 0
                ? `Loaded ${addedCount} ${addedCount === 1 ? 'medicine' : 'medicines'} from ${entry.dateLabel}.`
                : `All medicines from ${entry.dateLabel} are already added.`,
    });
};

// Submit fulfillment update
const submitFulfillment = (targetStatus: BookingItem['status']): void => {
    if (!props.selectedBooking || dispenseForm.processing) {
        return;
    }

    const cleanedMedicines = dispenseForm.medicines
        .filter((m) => m.name.trim() !== '')
        .map((m) => ({
            name: m.name.trim(),
            category: m.category.trim(),
            size: m.size.trim(),
            quantity: Math.max(1, Number(m.quantity || 1)),
        }));

    dispenseForm.processing = true;
    dispenseForm.errors = {};

    router.patch(
        updateBookingAction(props.selectedBooking.id, {
            query: {
                status: activeStatusFilter.value,
                fulfillment: activeFulfillmentFilter.value,
                search: searchInput.value.trim() || undefined,
            },
        }).url,
        {
            status: targetStatus,
            medicines: cleanedMedicines,
            days_prescription: dispenseForm.days_prescription,
            follow_up_date: dispenseForm.follow_up_date || null,
            medication_instructions:
                dispenseForm.medication_instructions.trim() || null,
            staff_notes: dispenseForm.staff_notes.trim() || null,
            delivery_address: dispenseForm.delivery_address.trim() || null,
            amount: dispenseForm.amount,
            payment_type: dispenseForm.payment_type || null,
            payment_status: dispenseForm.payment_status,
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                dispenseForm.errors = errors as Record<string, string>;
            },
            onFinish: () => {
                dispenseForm.processing = false;
            },
        },
    );
};

// Send to Courier Parcels
const triggerSendToCourier = (): void => {
    if (!props.selectedBooking || sendingToCourier.value) {
        return;
    }

    sendingToCourier.value = true;

    router.post(
        sendToCourierAction(props.selectedBooking.id).url,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                sendingToCourier.value = false;
            },
        },
    );
};

const openReceipt = (): void => {
    if (!props.selectedBooking) {
        return;
    }

    window.open(receiptAction(props.selectedBooking.id).url, '_blank');
};

const confirmDeleteBooking = (): void => {
    if (!props.selectedBooking || isDeleting.value) {
        return;
    }

    isDeleting.value = true;

    router.delete(destroyBookingAction(props.selectedBooking.id).url, {
        preserveScroll: true,
        onSuccess: () => {
            deleteDialogVisible.value = false;
        },
        onFinish: () => {
            isDeleting.value = false;
        },
    });
};

// Walk-in / Phone Booking modal
const openNewBookingModal = (): void => {
    selectedPatientOption.value = null;
    newBookingForm.reset();
    newBookingForm.preferred_date = props.clinicToday;
    newBookingForm.clearErrors();
    newBookingVisible.value = true;
};

const searchPatients = async (event: { query: string }): Promise<void> => {
    const query = event.query.trim();

    try {
        const { data } = await http.get<PatientSearchResult[]>(
            PatientController.search({ query: { query } }).url,
        );

        patientSuggestions.value = data;
    } catch {
        patientSuggestions.value = [];
    }
};

watch(selectedPatientOption, (patient) => {
    if (patient && typeof patient === 'object' && 'id' in patient) {
        newBookingForm.patient_id = patient.id;
        newBookingForm.delivery_address =
            patient.delivery_address || patient.address || '';
    } else {
        newBookingForm.patient_id = null;
    }
});

const submitNewBooking = (): void => {
    newBookingForm.post(storeBookingAction().url, {
        preserveScroll: true,
        onSuccess: () => {
            newBookingVisible.value = false;
        },
    });
};

// History counts & filter
const historyCounts = computed(() => {
    let appointments = 0;
    let bookingsCount = 0;
    let parcels = 0;

    for (const entry of props.patientHistory) {
        if (entry.source === 'appointment') {
            appointments++;
        } else if (entry.source === 'medicine_booking') {
            bookingsCount++;
        } else {
            parcels++;
        }
    }

    return {
        all: props.patientHistory.length,
        appointment: appointments,
        medicine_booking: bookingsCount,
        parcel: parcels,
    };
});

const filteredHistory = computed(() => {
    const query = historySearch.value.trim().toLowerCase();

    return props.patientHistory.filter((entry) => {
        if (
            historyFilter.value !== 'all' &&
            entry.source !== historyFilter.value
        ) {
            return false;
        }

        if (!query) {
            return true;
        }

        const haystack = [
            entry.dateLabel,
            entry.badge,
            entry.diagnosis ?? '',
            entry.treatment ?? '',
            entry.instructions ?? '',
            ...entry.complaints.map((c) => `${c.label} ${c.text}`),
            ...entry.medicines.map((m) => m.label ?? m.name),
        ]
            .join(' ')
            .toLowerCase();

        return haystack.includes(query);
    });
});

// Real-time Reverb subscription
let subscribedChannel = false;

if (echoIsConfigured()) {
    try {
        echo()
            .private('admin.medicine-bookings')
            .listen('MedicineBookingUpdated', () => {
                router.reload({
                    only: [
                        'bookings',
                        'selectedId',
                        'selectedBooking',
                        'patientHistory',
                        'summary',
                    ],
                });
            });
        subscribedChannel = true;
    } catch {
        subscribedChannel = false;
    }
}

onBeforeUnmount(() => {
    if (searchDebounce) {
        clearTimeout(searchDebounce);
    }

    if (subscribedChannel && echoIsConfigured()) {
        try {
            echo().leave('admin.medicine-bookings');
        } catch {
            // ignore teardown errors
        }
    }
});

const statusSeverity = (
    status: string,
): 'warn' | 'success' | 'info' | 'secondary' | 'danger' => {
    switch (status) {
        case 'ready':
            return 'success';
        case 'dispatched':
            return 'info';
        case 'completed':
            return 'secondary';
        case 'cancelled':
            return 'danger';
        default:
            return 'warn';
    }
};

const formatCurrency = (amount: string | number | null): string => {
    if (amount === null || amount === '') {
        return '₹0';
    }

    return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency: 'INR',
        maximumFractionDigits: 0,
    }).format(Number(amount));
};
</script>

<template>
    <div class="page-grid medicine-bookings-workspace">
        <Head title="Medicine Bookings" />

        <!-- Primary Action + Compact KPI Pill in Admin Topbar -->
        <Teleport v-if="canTeleportActions" to="#admin-header-actions">
            <div class="header-action-group">
                <span class="header-kpi-pill">
                    <i class="pi pi-check-circle"></i>
                    Done today: <strong>{{ summary.completed_today }}</strong>
                </span>
                <Button
                    type="button"
                    label="New Medicine Booking"
                    icon="pi pi-plus"
                    severity="primary"
                    size="small"
                    @click="openNewBookingModal"
                />
            </div>
        </Teleport>

        <!-- Exact 2-Column Clinic Split View (matching MedicineTracking, VitalsTracking & Patients) -->
        <section class="medicine-split-view">
            <!-- LEFT PANE: Medicine Requests Queue -->
            <article
                ref="listPaneRef"
                class="page-card queue-pane split-sticky-pane"
            >
                <div class="queue-toolbar">
                    <div class="queue-toolbar__top">
                        <div class="queue-toolbar__copy">
                            <h3 class="panel-title">Medicine Requests</h3>
                            <p class="panel-subtitle">
                                Patient refills &amp; new medicine orders
                            </p>
                        </div>
                        <Tag
                            :value="
                                summary.pending > 0
                                    ? `${summary.pending} pending`
                                    : 'All caught up'
                            "
                            :severity="summary.pending > 0 ? 'warn' : 'success'"
                        />
                    </div>

                    <div class="queue-search-row">
                        <span class="queue-search-wrapper">
                            <i class="pi pi-search queue-search-icon"></i>
                            <InputText
                                v-model="searchInput"
                                placeholder="Search patient name, #ID, or symptoms..."
                                class="queue-search-input"
                                @input="onSearchInput"
                            />
                        </span>
                        <Button
                            v-if="searchInput"
                            type="button"
                            icon="pi pi-times"
                            severity="secondary"
                            outlined
                            size="small"
                            aria-label="Clear search"
                            @click="clearSearch"
                        />
                    </div>

                    <div class="queue-filter-pills">
                        <button
                            v-for="opt in statusFilterTabs"
                            :key="opt.value"
                            type="button"
                            class="queue-filter-pill"
                            :class="{
                                'is-active': activeStatusFilter === opt.value,
                            }"
                            @click="
                                activeStatusFilter = opt.value;
                                applyFilters(null);
                            "
                        >
                            <span>{{ opt.label }}</span>
                            <span
                                v-if="opt.count !== null && opt.count > 0"
                                class="queue-filter-pill__count"
                            >
                                {{ opt.count }}
                            </span>
                        </button>
                    </div>

                    <div class="queue-mode-row">
                        <span class="queue-mode-row__label">Mode:</span>
                        <div class="queue-filter-pills">
                            <button
                                v-for="opt in FULFILLMENT_FILTER_OPTIONS"
                                :key="opt.value"
                                type="button"
                                class="queue-filter-pill queue-filter-pill--sm"
                                :class="{
                                    'is-active':
                                        activeFulfillmentFilter === opt.value,
                                }"
                                @click="
                                    activeFulfillmentFilter = opt.value;
                                    applyFilters(null);
                                "
                            >
                                {{ opt.label }}
                            </button>
                        </div>
                    </div>
                </div>

                <AdminScroller
                    v-if="bookings.length > 0"
                    class="queue-directory-list"
                    content-class="split-scroll-content"
                    thumb-size="sm"
                >
                    <button
                        v-for="item in bookings"
                        :key="item.id"
                        type="button"
                        class="queue-directory-item"
                        :class="{ 'is-selected': selectedId === item.id }"
                        @click="selectBooking(item)"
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
                                    {{
                                        item.fulfillmentType === 'courier'
                                            ? 'Courier'
                                            : 'Pickup'
                                    }}
                                    ·
                                    {{
                                        item.requestType === 'repeat'
                                            ? 'Repeat'
                                            : 'New'
                                    }}
                                    <template
                                        v-if="
                                            item.daysPrescription ||
                                            item.requestedDays
                                        "
                                    >
                                        ·
                                        {{
                                            item.daysPrescription ||
                                            item.requestedDays
                                        }}d
                                    </template>
                                    <template v-if="item.isDependent">
                                        · Dep.
                                    </template>
                                </span>
                            </div>
                        </div>

                        <div class="queue-directory-item__right">
                            <Tag
                                :value="item.statusLabel"
                                :severity="statusSeverity(item.status)"
                                class="queue-status-tag"
                            />
                            <span class="queue-rx-meta">
                                {{
                                    item.preferredDateLabel ||
                                    item.city ||
                                    item.createdAtLabel
                                }}
                            </span>
                        </div>
                    </button>
                </AdminScroller>

                <div v-else class="admin-empty-state admin-empty-state--soft">
                    <i class="pi pi-check-circle"></i>
                    <h3>No medicine bookings</h3>
                    <p>No requests match your current filter.</p>
                </div>
            </article>

            <!-- RIGHT PANE: Spacious 2-Card Workspace (Matching MedicineTracking.vue) -->
            <div
                ref="detailPaneRef"
                class="dispatch-detail-stack split-detail-anchor"
            >
                <template v-if="selectedBooking">
                    <button
                        type="button"
                        class="split-mobile-back-btn"
                        @click="scrollToListOnMobile"
                    >
                        <i class="pi pi-arrow-left"></i>
                        <span>Back to Medicine Requests</span>
                    </button>

                    <!-- CARD 1: Selected Patient & Request Summary -->
                    <article class="page-card patient-summary-card">
                        <div class="patient-summary-top">
                            <div class="patient-summary-identity">
                                <Avatar
                                    :label="
                                        getInitials(selectedBooking.patientName)
                                    "
                                    shape="circle"
                                    class="patient-avatar"
                                />
                                <div class="patient-summary-copy">
                                    <div class="patient-summary-eyebrow-row">
                                        <span class="admin-token-chip">
                                            #MB-{{ selectedBooking.id }}
                                        </span>
                                        <Tag
                                            :value="
                                                selectedBooking.fulfillmentLabel
                                            "
                                            :severity="
                                                selectedBooking.fulfillmentType ===
                                                'courier'
                                                    ? 'info'
                                                    : 'success'
                                            "
                                        />
                                        <Tag
                                            :value="selectedBooking.statusLabel"
                                            :severity="
                                                statusSeverity(
                                                    selectedBooking.status,
                                                )
                                            "
                                        />
                                        <Tag
                                            v-if="selectedBooking.stockDeducted"
                                            value="Stock Deducted"
                                            severity="success"
                                        />
                                    </div>
                                    <h2 class="patient-summary-name">
                                        {{ selectedBooking.patientName }}
                                    </h2>
                                    <div class="patient-summary-meta">
                                        <span>
                                            ID #{{ selectedBooking.patientId }}
                                        </span>
                                        <span
                                            v-if="
                                                selectedBooking.isDependent &&
                                                selectedBooking.parentName
                                            "
                                        >
                                            <i class="pi pi-users"></i>
                                            Dep. of
                                            {{ selectedBooking.parentName }}
                                        </span>
                                        <span
                                            v-if="selectedBooking.age !== null"
                                        >
                                            {{ selectedBooking.age }} yrs
                                        </span>
                                        <span v-if="selectedBooking.gender">
                                            {{ selectedBooking.gender }}
                                        </span>
                                        <span
                                            v-if="selectedBooking.maritalStatus"
                                        >
                                            {{ selectedBooking.maritalStatus }}
                                        </span>
                                        <span v-if="selectedBooking.phone">
                                            <i class="pi pi-phone"></i>
                                            {{ selectedBooking.phone }}
                                        </span>
                                        <span v-if="selectedBooking.city">
                                            <i class="pi pi-map-marker"></i>
                                            {{ selectedBooking.city }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div class="patient-summary-right">
                                <div class="patient-summary-rx">
                                    <span class="patient-summary-rx__label">
                                        {{ selectedBooking.requestTypeLabel }}
                                    </span>
                                    <strong class="patient-summary-rx__value">
                                        {{
                                            selectedBooking.requestedDays
                                                ? `${selectedBooking.requestedDays} Days`
                                                : 'Flexible'
                                        }}
                                    </strong>
                                    <span class="patient-summary-rx__sub">
                                        {{ selectedBooking.bookedByLabel }}
                                    </span>
                                </div>

                                <div class="patient-summary-actions">
                                    <Button
                                        type="button"
                                        :label="`History (${patientHistory.length})`"
                                        icon="pi pi-history"
                                        size="small"
                                        severity="primary"
                                        outlined
                                        @click="historyDrawerVisible = true"
                                    />
                                    <Button
                                        v-if="
                                            selectedBooking.fulfillmentType ===
                                                'courier' &&
                                            !selectedBooking.courierParcelId
                                        "
                                        type="button"
                                        label="Courier Parcel"
                                        icon="pi pi-send"
                                        size="small"
                                        severity="info"
                                        outlined
                                        :loading="sendingToCourier"
                                        @click="triggerSendToCourier"
                                    />
                                    <Button
                                        v-else-if="
                                            selectedBooking.courierParcelId
                                        "
                                        type="button"
                                        :label="`Parcel #${selectedBooking.courierParcelId}`"
                                        icon="pi pi-external-link"
                                        size="small"
                                        severity="success"
                                        outlined
                                        @click="
                                            router.visit(courierParcels().url)
                                        "
                                    />
                                    <Button
                                        type="button"
                                        icon="pi pi-print"
                                        size="small"
                                        severity="secondary"
                                        outlined
                                        aria-label="Print receipt"
                                        title="Print receipt"
                                        @click="openReceipt"
                                    />
                                    <Button
                                        type="button"
                                        icon="pi pi-trash"
                                        size="small"
                                        severity="danger"
                                        outlined
                                        aria-label="Delete booking"
                                        title="Delete booking"
                                        @click="deleteDialogVisible = true"
                                    />
                                </div>
                            </div>
                        </div>

                        <!-- Clean 2-Column Clinical Request Grid (matching MedicineTracking.vue) -->
                        <div class="clinical-grid">
                            <div class="clinical-item">
                                <span class="clinical-item__icon">
                                    <i class="pi pi-comment"></i>
                                </span>
                                <div class="clinical-item__body">
                                    <span class="clinical-item__label">
                                        Patient Symptoms / Request Note
                                    </span>
                                    <p
                                        class="clinical-item__text"
                                        :class="{
                                            'is-empty':
                                                !selectedBooking.complaints,
                                        }"
                                    >
                                        {{
                                            selectedBooking.complaints ||
                                            'Repeat ongoing medicine — no new complaints mentioned'
                                        }}
                                    </p>
                                </div>
                            </div>

                            <div class="clinical-item">
                                <span class="clinical-item__icon">
                                    <i
                                        :class="
                                            selectedBooking.fulfillmentType ===
                                            'courier'
                                                ? 'pi pi-map-marker'
                                                : 'pi pi-calendar'
                                        "
                                    ></i>
                                </span>
                                <div class="clinical-item__body">
                                    <span class="clinical-item__label">
                                        {{
                                            selectedBooking.fulfillmentType ===
                                            'courier'
                                                ? 'Courier Delivery Address'
                                                : 'Preferred Clinic Pickup'
                                        }}
                                    </span>
                                    <p class="clinical-item__text">
                                        <template
                                            v-if="
                                                selectedBooking.fulfillmentType ===
                                                'pickup'
                                            "
                                        >
                                            {{
                                                selectedBooking.preferredDateLabel ||
                                                'Any day'
                                            }}
                                            <template
                                                v-if="
                                                    selectedBooking.preferredSession
                                                "
                                            >
                                                ·
                                                {{
                                                    selectedBooking.preferredSession
                                                }}
                                                Session
                                            </template>
                                        </template>
                                        <template v-else>
                                            {{
                                                selectedBooking.deliveryAddress ||
                                                'Address not specified'
                                            }}
                                        </template>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </article>

                    <!-- CARD 2: Unified Dispense & Billing / Full Clinical History Workspace -->
                    <article class="page-card workspace-card">
                        <div class="workspace-card__header">
                            <div class="workspace-tabs" role="tablist">
                                <button
                                    type="button"
                                    role="tab"
                                    :aria-selected="activeTab === 'dispense'"
                                    class="workspace-tab"
                                    :class="{
                                        'is-active': activeTab === 'dispense',
                                    }"
                                    @click="activeTab = 'dispense'"
                                >
                                    <i class="pi pi-box"></i>
                                    <span>Give Medicine &amp; Payment</span>
                                    <span class="workspace-tab__count">
                                        {{ dispenseForm.medicines.length }}
                                    </span>
                                </button>
                                <button
                                    type="button"
                                    role="tab"
                                    :aria-selected="activeTab === 'history'"
                                    class="workspace-tab"
                                    :class="{
                                        'is-active': activeTab === 'history',
                                    }"
                                    @click="activeTab = 'history'"
                                >
                                    <i class="pi pi-history"></i>
                                    <span>
                                        Past Medicines, Visits &amp; Complaints
                                    </span>
                                    <span class="workspace-tab__count">
                                        {{ patientHistory.length }}
                                    </span>
                                </button>
                            </div>

                            <Button
                                v-if="activeTab === 'dispense'"
                                type="button"
                                icon="pi pi-plus"
                                label="Custom Row"
                                size="small"
                                severity="secondary"
                                outlined
                                @click="addCustomMedicineRow"
                            />
                        </div>

                        <!-- TAB 1: GIVE MEDICINE & PAYMENT -->
                        <div
                            v-if="activeTab === 'dispense'"
                            class="workspace-pane"
                        >
                            <!-- 1-Click Repeat Last Prescription Strip -->
                            <div
                                v-if="latestPrescriptionEntry"
                                class="last-rx-strip"
                            >
                                <div class="last-rx-strip__info">
                                    <span class="last-rx-strip__label">
                                        <i class="pi pi-history"></i>
                                        Last Rx ({{
                                            latestPrescriptionEntry.dateLabel
                                        }}):
                                    </span>
                                    <span class="last-rx-strip__meds">
                                        {{
                                            latestPrescriptionEntry.medicines
                                                .map((m) => m.label || m.name)
                                                .join(', ')
                                        }}
                                    </span>
                                </div>
                                <div class="last-rx-strip__actions">
                                    <Button
                                        type="button"
                                        label="Repeat Last Rx"
                                        icon="pi pi-replay"
                                        size="small"
                                        severity="primary"
                                        outlined
                                        @click="
                                            repeatFromHistory(
                                                latestPrescriptionEntry,
                                                false,
                                            )
                                        "
                                    />
                                    <Button
                                        type="button"
                                        label="Side History"
                                        icon="pi pi-window-maximize"
                                        size="small"
                                        severity="secondary"
                                        text
                                        @click="historyDrawerVisible = true"
                                    />
                                </div>
                            </div>

                            <!-- Inventory Quick Search (Exact MedicineTracking.vue strip) -->
                            <div class="quick-add-strip">
                                <AutoComplete
                                    v-model="quickAddValue"
                                    :suggestions="medicineSuggestions"
                                    option-label="label"
                                    dropdown
                                    fluid
                                    placeholder="Search inventory by medicine name, potency (e.g. 200C), or size (e.g. 30ml)..."
                                    @complete="searchMedicines"
                                    @option-select="onQuickMedicineSelected"
                                >
                                    <template #option="slotProps">
                                        <div class="suggestion-row">
                                            <span class="suggestion-row__label">
                                                {{ slotProps.option.label }}
                                            </span>
                                            <Tag
                                                v-if="
                                                    slotProps.option.stock !==
                                                    undefined
                                                "
                                                :value="`Stock: ${slotProps.option.stock}`"
                                                :severity="
                                                    slotProps.option.stock <= 0
                                                        ? 'danger'
                                                        : slotProps.option
                                                                .stock < 10
                                                          ? 'warn'
                                                          : 'success'
                                                "
                                            />
                                        </div>
                                    </template>
                                </AutoComplete>
                                <InputError
                                    :message="dispenseForm.errors.medicines"
                                />
                            </div>

                            <!-- Spacious Medicine Table (Exact MedicineTracking.vue table & joined stepper) -->
                            <div
                                v-if="dispenseForm.medicines.length === 0"
                                class="empty-medicines-state"
                            >
                                <i class="pi pi-box"></i>
                                <p>
                                    No medicines added yet. Search inventory
                                    above, click
                                    <strong>Repeat Last Rx</strong>, or open
                                    <strong>History</strong>.
                                </p>
                            </div>

                            <div v-else class="medicine-table-wrap">
                                <table class="medicine-table">
                                    <thead>
                                        <tr>
                                            <th>Medicine</th>
                                            <th style="width: 12rem">
                                                Potency / Size
                                            </th>
                                            <th style="width: 8.5rem">Qty</th>
                                            <th style="width: 5.5rem">Stock</th>
                                            <th
                                                style="width: 3rem"
                                                class="text-center"
                                            ></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr
                                            v-for="(
                                                med, idx
                                            ) in dispenseForm.medicines"
                                            :key="idx"
                                        >
                                            <td>
                                                <div
                                                    v-if="
                                                        !med.isCustom &&
                                                        med.name
                                                    "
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
                                                <InputText
                                                    v-else
                                                    v-model="med.name"
                                                    placeholder="Medicine name"
                                                    size="small"
                                                    fluid
                                                />
                                            </td>
                                            <td>
                                                <div
                                                    v-if="!med.isCustom"
                                                    class="med-tags"
                                                >
                                                    <Tag
                                                        v-if="med.category"
                                                        :value="med.category"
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
                                                <div
                                                    v-else
                                                    class="custom-potency-pair"
                                                >
                                                    <InputText
                                                        v-model="med.category"
                                                        placeholder="Potency"
                                                        size="small"
                                                    />
                                                    <InputText
                                                        v-model="med.size"
                                                        placeholder="Size"
                                                        size="small"
                                                    />
                                                </div>
                                            </td>
                                            <td>
                                                <div class="qty-stepper">
                                                    <InputNumber
                                                        v-model="med.quantity"
                                                        :min="1"
                                                        :max="999"
                                                        :use-grouping="false"
                                                        show-buttons
                                                        button-layout="horizontal"
                                                        increment-button-icon="pi pi-plus"
                                                        decrement-button-icon="pi pi-minus"
                                                        fluid
                                                    />
                                                </div>
                                            </td>
                                            <td>
                                                <span
                                                    v-if="
                                                        availableStockForRow(
                                                            med,
                                                        ) !== null
                                                    "
                                                    class="stock-pill"
                                                    :class="{
                                                        'is-low':
                                                            (availableStockForRow(
                                                                med,
                                                            ) ?? 0) <
                                                            med.quantity,
                                                    }"
                                                >
                                                    {{
                                                        availableStockForRow(
                                                            med,
                                                        )
                                                    }}
                                                    left
                                                </span>
                                                <span v-else class="muted-dash">
                                                    Custom
                                                </span>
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
                                                        removeMedicineRow(idx)
                                                    "
                                                />
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <!-- Integrated Prescription, Notes & Payment Section (Spacious, Full Width!) -->
                            <div class="fulfillment-billing-section">
                                <!-- Row 1: Days + Follow-up + Amount -->
                                <div class="fields-3col">
                                    <div class="billing-field">
                                        <div class="field-label-with-pills">
                                            <label for="mb_days">
                                                Prescription Days
                                            </label>
                                            <div class="tiny-day-pills">
                                                <button
                                                    v-for="d in PRESET_DAYS"
                                                    :key="d"
                                                    type="button"
                                                    class="tiny-day-pill"
                                                    :class="{
                                                        'is-active':
                                                            dispenseForm.days_prescription ===
                                                            d,
                                                    }"
                                                    @click="
                                                        onPrescriptionDaysChange(
                                                            d,
                                                        )
                                                    "
                                                >
                                                    {{ d }}d
                                                </button>
                                            </div>
                                        </div>
                                        <InputNumber
                                            input-id="mb_days"
                                            v-model="
                                                dispenseForm.days_prescription
                                            "
                                            :min="0"
                                            :max="3650"
                                            suffix=" days"
                                            placeholder="e.g. 15 days"
                                            fluid
                                            @update:model-value="
                                                onPrescriptionDaysChange
                                            "
                                        />
                                    </div>

                                    <div class="billing-field">
                                        <label for="mb_followup">
                                            Follow-up Date
                                        </label>
                                        <DatePicker
                                            input-id="mb_followup"
                                            v-model="followUpModel"
                                            date-format="dd M yy"
                                            show-icon
                                            icon-display="input"
                                            fluid
                                        />
                                    </div>

                                    <div class="billing-field">
                                        <label for="payment-amount">
                                            Amount (₹)
                                        </label>
                                        <InputNumber
                                            input-id="payment-amount"
                                            v-model="dispenseForm.amount"
                                            mode="decimal"
                                            prefix="₹ "
                                            :min="0"
                                            :min-fraction-digits="0"
                                            :max-fraction-digits="2"
                                            placeholder="₹ 0"
                                            fluid
                                        />
                                    </div>
                                </div>

                                <!-- Row 2: Patient Instructions + Staff Note -->
                                <div class="fields-2col">
                                    <div class="billing-field">
                                        <label for="mb_instructions">
                                            Medication Instructions (Patient
                                            Visible)
                                        </label>
                                        <InputText
                                            id="mb_instructions"
                                            v-model="
                                                dispenseForm.medication_instructions
                                            "
                                            fluid
                                            placeholder="e.g. 4 pills twice daily before meals..."
                                        />
                                    </div>
                                    <div class="billing-field">
                                        <label for="mb_staff_notes">
                                            Staff / Dispatch Note
                                        </label>
                                        <InputText
                                            id="mb_staff_notes"
                                            v-model="dispenseForm.staff_notes"
                                            fluid
                                            placeholder="Internal note or courier tracking ID..."
                                        />
                                    </div>
                                </div>

                                <div
                                    v-if="
                                        selectedBooking.fulfillmentType ===
                                        'courier'
                                    "
                                    class="billing-field"
                                >
                                    <label for="mb_delivery_address">
                                        Courier Delivery Address
                                    </label>
                                    <InputText
                                        id="mb_delivery_address"
                                        v-model="dispenseForm.delivery_address"
                                        fluid
                                    />
                                </div>

                                <!-- Row 3: Payment Method Pills (exact MedicineTracking.vue style) -->
                                <div class="billing-field">
                                    <div class="payment-header-row">
                                        <span class="billing-field__label">
                                            Payment Method
                                        </span>
                                        <span class="billing-total-pill">
                                            {{ formattedAmountPreview }}
                                        </span>
                                    </div>
                                    <div
                                        class="payment-method-pills"
                                        role="radiogroup"
                                        aria-label="Payment method"
                                    >
                                        <button
                                            v-for="method in paymentMethodOptions"
                                            :key="method"
                                            type="button"
                                            role="radio"
                                            :aria-checked="
                                                dispenseForm.payment_type ===
                                                method
                                            "
                                            class="payment-method-pill"
                                            :class="{
                                                'is-active':
                                                    dispenseForm.payment_type ===
                                                    method,
                                            }"
                                            @click="
                                                selectPaymentMethod(method)
                                            "
                                        >
                                            <i
                                                :class="paymentIcon(method)"
                                            ></i>
                                            <span>{{ method }}</span>
                                        </button>
                                    </div>
                                </div>

                                <!-- Action Footer -->
                                <div class="billing-footer">
                                    <div class="billing-summary">
                                        <span>
                                            <strong>
                                                {{
                                                    dispenseForm.medicines
                                                        .length
                                                }}
                                            </strong>
                                            {{
                                                dispenseForm.medicines
                                                    .length === 1
                                                    ? 'medicine'
                                                    : 'medicines'
                                            }}
                                            <template
                                                v-if="totalMedicineUnits > 0"
                                            >
                                                ({{ totalMedicineUnits }} qty)
                                            </template>
                                        </span>
                                        <span
                                            v-if="
                                                dispenseForm.days_prescription
                                            "
                                        >
                                            ·
                                            {{ dispenseForm.days_prescription }}
                                            days
                                        </span>
                                        <span>
                                            ·
                                            <strong>
                                                {{
                                                    dispenseForm.payment_type ===
                                                    'Not Applicable'
                                                        ? 'Not Applicable'
                                                        : dispenseForm.payment_status ===
                                                            'paid'
                                                          ? `Paid (${dispenseForm.payment_type})`
                                                          : dispenseForm.payment_type ===
                                                              'Balance'
                                                            ? 'Balance'
                                                            : 'Unpaid'
                                                }}
                                            </strong>
                                        </span>
                                    </div>

                                    <div class="billing-actions">
                                        <Button
                                            type="button"
                                            label="Save Draft"
                                            icon="pi pi-save"
                                            size="small"
                                            severity="secondary"
                                            outlined
                                            :loading="dispenseForm.processing"
                                            @click="
                                                submitFulfillment(
                                                    selectedBooking.status,
                                                )
                                            "
                                        />
                                        <Button
                                            v-if="
                                                selectedBooking.fulfillmentType ===
                                                'pickup'
                                            "
                                            type="button"
                                            label="Mark Ready"
                                            icon="pi pi-box"
                                            size="small"
                                            severity="info"
                                            :loading="dispenseForm.processing"
                                            @click="submitFulfillment('ready')"
                                        />
                                        <Button
                                            v-else
                                            type="button"
                                            label="Mark Dispatched"
                                            icon="pi pi-send"
                                            size="small"
                                            severity="info"
                                            :loading="dispenseForm.processing"
                                            @click="
                                                submitFulfillment('dispatched')
                                            "
                                        />
                                        <Button
                                            type="button"
                                            label="Give Medicine & Complete"
                                            icon="pi pi-check-circle"
                                            size="small"
                                            severity="success"
                                            class="submit-btn"
                                            :loading="dispenseForm.processing"
                                            @click="
                                                submitFulfillment('completed')
                                            "
                                        />
                                        <Button
                                            v-if="
                                                selectedBooking.status !==
                                                'cancelled'
                                            "
                                            type="button"
                                            label="Cancel"
                                            icon="pi pi-times"
                                            size="small"
                                            severity="danger"
                                            text
                                            :loading="dispenseForm.processing"
                                            @click="
                                                submitFulfillment('cancelled')
                                            "
                                        />
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- TAB 2: COMPLETE PATIENT HISTORY (Spacious Full-Width Clinical Records) -->
                        <div v-else class="history-pane">
                            <div class="history-toolbar">
                                <div class="queue-filter-pills">
                                    <button
                                        type="button"
                                        class="queue-filter-pill queue-filter-pill--sm"
                                        :class="{
                                            'is-active':
                                                historyFilter === 'all',
                                        }"
                                        @click="historyFilter = 'all'"
                                    >
                                        All ({{ historyCounts.all }})
                                    </button>
                                    <button
                                        type="button"
                                        class="queue-filter-pill queue-filter-pill--sm"
                                        :class="{
                                            'is-active':
                                                historyFilter === 'appointment',
                                        }"
                                        @click="historyFilter = 'appointment'"
                                    >
                                        Appointments ({{
                                            historyCounts.appointment
                                        }})
                                    </button>
                                    <button
                                        type="button"
                                        class="queue-filter-pill queue-filter-pill--sm"
                                        :class="{
                                            'is-active':
                                                historyFilter ===
                                                'medicine_booking',
                                        }"
                                        @click="
                                            historyFilter = 'medicine_booking'
                                        "
                                    >
                                        Medicine Orders ({{
                                            historyCounts.medicine_booking
                                        }})
                                    </button>
                                    <button
                                        type="button"
                                        class="queue-filter-pill queue-filter-pill--sm"
                                        :class="{
                                            'is-active':
                                                historyFilter === 'parcel',
                                        }"
                                        @click="historyFilter = 'parcel'"
                                    >
                                        Parcels ({{ historyCounts.parcel }})
                                    </button>
                                </div>

                                <span class="history-search-box">
                                    <i class="pi pi-search"></i>
                                    <InputText
                                        v-model="historySearch"
                                        placeholder="Filter medicine, complaint, diagnosis..."
                                        size="small"
                                        fluid
                                    />
                                </span>
                            </div>

                            <div
                                v-if="filteredHistory.length === 0"
                                class="empty-medicines-state"
                            >
                                <i class="pi pi-history"></i>
                                <p>
                                    {{
                                        patientHistory.length === 0
                                            ? 'No prior appointments, medicine orders, or courier parcels recorded for this patient yet.'
                                            : 'No history records match your filter.'
                                    }}
                                </p>
                            </div>

                            <div v-else class="history-timeline">
                                <article
                                    v-for="entry in filteredHistory"
                                    :key="entry.key"
                                    class="history-record"
                                >
                                    <div class="history-record__header">
                                        <div class="history-record__meta">
                                            <span class="history-record__date">
                                                <i class="pi pi-calendar"></i>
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
                                                v-if="entry.daysPrescription"
                                                :value="`${entry.daysPrescription}d Rx`"
                                                severity="secondary"
                                                class="queue-status-tag"
                                            />
                                            <Tag
                                                v-if="entry.amount"
                                                :value="
                                                    formatCurrency(entry.amount)
                                                "
                                                severity="info"
                                                class="queue-status-tag"
                                            />
                                        </div>

                                        <Button
                                            v-if="entry.medicines.length > 0"
                                            type="button"
                                            icon="pi pi-copy"
                                            label="Re-prescribe All"
                                            size="small"
                                            severity="secondary"
                                            outlined
                                            @click="
                                                repeatFromHistory(entry, true)
                                            "
                                        />
                                    </div>

                                    <!-- Complaints, Diagnosis, Treatment -->
                                    <div
                                        v-if="
                                            entry.complaints.length > 0 ||
                                            entry.diagnosis ||
                                            entry.treatment ||
                                            entry.vitals
                                        "
                                        class="history-record__notes"
                                    >
                                        <span
                                            v-for="complaint in entry.complaints"
                                            :key="complaint.label"
                                        >
                                            <strong>
                                                {{ complaint.label }}:
                                            </strong>
                                            {{ complaint.text }}
                                        </span>
                                        <span v-if="entry.diagnosis">
                                            <strong>Diagnosis:</strong>
                                            {{ entry.diagnosis }}
                                        </span>
                                        <span v-if="entry.treatment">
                                            <strong>Treatment:</strong>
                                            {{ entry.treatment }}
                                        </span>

                                        <div
                                            v-if="entry.vitals"
                                            class="history-record__vitals"
                                        >
                                            <span
                                                v-if="entry.vitals.temperature"
                                            >
                                                Temp
                                                {{ entry.vitals.temperature }}
                                            </span>
                                            <span
                                                v-if="
                                                    entry.vitals.blood_pressure
                                                "
                                            >
                                                BP
                                                {{
                                                    entry.vitals.blood_pressure
                                                }}
                                            </span>
                                            <span v-if="entry.vitals.weight">
                                                Wt {{ entry.vitals.weight }}
                                            </span>
                                            <span
                                                v-if="entry.vitals.pulse_rate"
                                            >
                                                Pulse
                                                {{ entry.vitals.pulse_rate }}
                                            </span>
                                            <span v-if="entry.vitals.spo2">
                                                SpO2 {{ entry.vitals.spo2 }}
                                            </span>
                                            <span
                                                v-for="cond in entry.vitals
                                                    .medical_history ?? []"
                                                :key="cond"
                                                class="is-condition"
                                            >
                                                {{ cond }}
                                            </span>
                                        </div>
                                    </div>

                                    <!-- Medicines Table (Exact MedicineTracking.vue history-table style with individual +Add!) -->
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
                                                    <th style="width: 4.5rem">
                                                        Qty
                                                    </th>
                                                    <th
                                                        style="width: 6.5rem"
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
                                                            med.category || '—'
                                                        }}
                                                    </td>
                                                    <td>
                                                        {{ med.size || '—' }}
                                                    </td>
                                                    <td>{{ med.quantity }}</td>
                                                    <td class="text-right">
                                                        <Button
                                                            type="button"
                                                            :icon="
                                                                isHistoryMedAlreadyAdded(
                                                                    med,
                                                                )
                                                                    ? 'pi pi-check'
                                                                    : 'pi pi-plus'
                                                            "
                                                            :label="
                                                                isHistoryMedAlreadyAdded(
                                                                    med,
                                                                )
                                                                    ? 'Added'
                                                                    : 'Add'
                                                            "
                                                            :severity="
                                                                isHistoryMedAlreadyAdded(
                                                                    med,
                                                                )
                                                                    ? 'success'
                                                                    : 'primary'
                                                            "
                                                            size="small"
                                                            text
                                                            @click="
                                                                addSingleMedicineFromHistory(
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
                                        No medicines recorded for this entry.
                                    </p>

                                    <p
                                        v-if="entry.instructions"
                                        class="history-record__instructions"
                                    >
                                        <strong>Instructions:</strong>
                                        {{ entry.instructions }}
                                    </p>
                                </article>
                            </div>
                        </div>
                    </article>
                </template>

                <article
                    v-else
                    class="page-card admin-empty-state admin-empty-state--soft admin-selection-placeholder"
                >
                    <i class="pi pi-shopping-bag"></i>
                    <h3>No medicine booking selected</h3>
                    <p>
                        Choose a patient request from the left queue to view
                        their past medicines &amp; complaints and dispense
                        medicines.
                    </p>
                </article>
            </div>
        </section>

        <!-- Slide-Over Patient Clinical History Drawer (Allows inspecting History WITHOUT leaving Give Medicine!) -->
        <Drawer
            v-model:visible="historyDrawerVisible"
            position="right"
            :style="{ width: '34rem', maxWidth: '96vw' }"
        >
            <template #header>
                <div class="drawer-header-custom">
                    <div class="drawer-header-title-row">
                        <i class="pi pi-history"></i>
                        <span>Patient Clinical History</span>
                    </div>
                    <span v-if="selectedBooking" class="drawer-header-sub">
                        {{ selectedBooking.patientName }} · ID #{{
                            selectedBooking.patientId
                        }}
                    </span>
                </div>
            </template>

            <div class="drawer-history-body">
                <div class="drawer-history-filters">
                    <div class="queue-filter-pills">
                        <button
                            type="button"
                            class="queue-filter-pill queue-filter-pill--sm"
                            :class="{ 'is-active': historyFilter === 'all' }"
                            @click="historyFilter = 'all'"
                        >
                            All ({{ historyCounts.all }})
                        </button>
                        <button
                            type="button"
                            class="queue-filter-pill queue-filter-pill--sm"
                            :class="{
                                'is-active': historyFilter === 'appointment',
                            }"
                            @click="historyFilter = 'appointment'"
                        >
                            Visits ({{ historyCounts.appointment }})
                        </button>
                        <button
                            type="button"
                            class="queue-filter-pill queue-filter-pill--sm"
                            :class="{
                                'is-active':
                                    historyFilter === 'medicine_booking',
                            }"
                            @click="historyFilter = 'medicine_booking'"
                        >
                            Orders ({{ historyCounts.medicine_booking }})
                        </button>
                        <button
                            type="button"
                            class="queue-filter-pill queue-filter-pill--sm"
                            :class="{ 'is-active': historyFilter === 'parcel' }"
                            @click="historyFilter = 'parcel'"
                        >
                            Parcels ({{ historyCounts.parcel }})
                        </button>
                    </div>

                    <span class="history-search-box history-search-box--full">
                        <i class="pi pi-search"></i>
                        <InputText
                            v-model="historySearch"
                            placeholder="Search medicine, complaint, diagnosis..."
                            size="small"
                            fluid
                        />
                    </span>
                </div>

                <div
                    v-if="filteredHistory.length === 0"
                    class="empty-medicines-state"
                >
                    <i class="pi pi-history"></i>
                    <p>No history records found for this patient.</p>
                </div>

                <div v-else class="drawer-timeline">
                    <article
                        v-for="entry in filteredHistory"
                        :key="`drawer-${entry.key}`"
                        class="drawer-history-card"
                    >
                        <div class="drawer-history-card__top">
                            <div class="history-record__meta">
                                <span class="history-record__date">
                                    <i class="pi pi-calendar"></i>
                                    {{ entry.dateLabel }}
                                </span>
                                <Tag
                                    :value="entry.badge"
                                    :severity="
                                        entry.source === 'appointment'
                                            ? 'success'
                                            : entry.source === 'parcel'
                                              ? 'info'
                                              : 'secondary'
                                    "
                                    class="queue-status-tag"
                                />
                                <span
                                    v-if="entry.daysPrescription"
                                    class="drawer-meta-chip"
                                >
                                    {{ entry.daysPrescription }}d
                                </span>
                            </div>

                            <Button
                                v-if="entry.medicines.length > 0"
                                type="button"
                                icon="pi pi-replay"
                                label="Repeat All"
                                size="small"
                                severity="primary"
                                outlined
                                @click="repeatFromHistory(entry, true)"
                            />
                        </div>

                        <div
                            v-if="
                                entry.complaints.length > 0 ||
                                entry.diagnosis ||
                                entry.treatment
                            "
                            class="drawer-clinical-lines"
                        >
                            <p
                                v-for="complaint in entry.complaints"
                                :key="complaint.label"
                            >
                                <strong>{{ complaint.label }}:</strong>
                                {{ complaint.text }}
                            </p>
                            <p v-if="entry.diagnosis">
                                <strong>Diagnosis:</strong>
                                {{ entry.diagnosis }}
                            </p>
                            <p v-if="entry.treatment">
                                <strong>Treatment:</strong>
                                {{ entry.treatment }}
                            </p>
                        </div>

                        <div v-if="entry.vitals" class="history-record__vitals">
                            <span v-if="entry.vitals.temperature">
                                Temp {{ entry.vitals.temperature }}
                            </span>
                            <span v-if="entry.vitals.blood_pressure">
                                BP {{ entry.vitals.blood_pressure }}
                            </span>
                            <span v-if="entry.vitals.weight">
                                Wt {{ entry.vitals.weight }}
                            </span>
                            <span v-if="entry.vitals.pulse_rate">
                                Pulse {{ entry.vitals.pulse_rate }}
                            </span>
                            <span v-if="entry.vitals.spo2">
                                SpO2 {{ entry.vitals.spo2 }}
                            </span>
                            <span
                                v-for="cond in entry.vitals.medical_history ??
                                []"
                                :key="cond"
                                class="is-condition"
                            >
                                {{ cond }}
                            </span>
                        </div>

                        <div
                            v-if="entry.medicines.length > 0"
                            class="drawer-med-pills"
                        >
                            <button
                                v-for="(med, mIdx) in entry.medicines"
                                :key="mIdx"
                                type="button"
                                class="drawer-med-pill"
                                :class="{
                                    'is-added': isHistoryMedAlreadyAdded(med),
                                }"
                                @click="addSingleMedicineFromHistory(med)"
                            >
                                <i
                                    class="pi"
                                    :class="
                                        isHistoryMedAlreadyAdded(med)
                                            ? 'pi-check'
                                            : 'pi-plus'
                                    "
                                ></i>
                                <span>{{ med.label || med.name }}</span>
                                <strong v-if="med.quantity > 1">
                                    ×{{ med.quantity }}
                                </strong>
                            </button>
                        </div>

                        <p
                            v-if="entry.instructions"
                            class="drawer-instructions"
                        >
                            <strong>Instructions:</strong>
                            {{ entry.instructions }}
                        </p>
                    </article>
                </div>
            </div>
        </Drawer>

        <!-- Walk-in / Phone New Medicine Booking Dialog -->
        <Dialog
            v-model:visible="newBookingVisible"
            modal
            header="New Medicine Booking (Walk-in / Phone)"
            :style="{ width: '42rem', maxWidth: '95vw' }"
        >
            <form
                id="admin-new-medicine-booking-form"
                class="modal-form"
                @submit.prevent="submitNewBooking"
            >
                <div class="billing-field">
                    <label>Select Patient or Dependent</label>
                    <AutoComplete
                        v-model="selectedPatientOption"
                        :suggestions="patientSuggestions"
                        option-label="label"
                        fluid
                        placeholder="Search by name, phone, email, or #ID..."
                        @complete="searchPatients"
                    />
                    <InputError :message="newBookingForm.errors.patient_id" />
                </div>

                <div class="fields-2col">
                    <div class="billing-field">
                        <label>Request Type</label>
                        <div class="modal-pill-pair">
                            <button
                                type="button"
                                class="modal-toggle-pill"
                                :class="{
                                    'is-active':
                                        newBookingForm.request_type ===
                                        'repeat',
                                }"
                                @click="newBookingForm.request_type = 'repeat'"
                            >
                                <i class="pi pi-refresh"></i>
                                Repeat Medicine
                            </button>
                            <button
                                type="button"
                                class="modal-toggle-pill"
                                :class="{
                                    'is-active':
                                        newBookingForm.request_type ===
                                        'new_complaints',
                                }"
                                @click="
                                    newBookingForm.request_type =
                                        'new_complaints'
                                "
                            >
                                <i class="pi pi-heart"></i>
                                New Complaints
                            </button>
                        </div>
                    </div>

                    <div class="billing-field">
                        <label>Fulfillment Mode</label>
                        <div class="modal-pill-pair">
                            <button
                                type="button"
                                class="modal-toggle-pill"
                                :class="{
                                    'is-active':
                                        newBookingForm.fulfillment_type ===
                                        'pickup',
                                }"
                                @click="
                                    newBookingForm.fulfillment_type = 'pickup'
                                "
                            >
                                <i class="pi pi-building"></i>
                                Clinic Pickup
                            </button>
                            <button
                                type="button"
                                class="modal-toggle-pill"
                                :class="{
                                    'is-active':
                                        newBookingForm.fulfillment_type ===
                                        'courier',
                                }"
                                @click="
                                    newBookingForm.fulfillment_type = 'courier'
                                "
                            >
                                <i class="pi pi-send"></i>
                                Courier
                            </button>
                        </div>
                    </div>
                </div>

                <div
                    v-if="newBookingForm.fulfillment_type === 'pickup'"
                    class="fields-2col"
                >
                    <div class="billing-field">
                        <label>Preferred Pickup Date</label>
                        <InputText
                            v-model="newBookingForm.preferred_date"
                            type="date"
                            fluid
                        />
                        <InputError
                            :message="newBookingForm.errors.preferred_date"
                        />
                    </div>
                    <div class="billing-field">
                        <label>Session</label>
                        <div class="modal-pill-pair">
                            <button
                                type="button"
                                class="modal-toggle-pill"
                                :class="{
                                    'is-active':
                                        newBookingForm.preferred_session ===
                                        'morning',
                                }"
                                @click="
                                    newBookingForm.preferred_session = 'morning'
                                "
                            >
                                <i class="pi pi-sun"></i>
                                Morning
                            </button>
                            <button
                                type="button"
                                class="modal-toggle-pill"
                                :class="{
                                    'is-active':
                                        newBookingForm.preferred_session ===
                                        'evening',
                                }"
                                @click="
                                    newBookingForm.preferred_session = 'evening'
                                "
                            >
                                <i class="pi pi-moon"></i>
                                Evening
                            </button>
                        </div>
                    </div>
                </div>

                <div v-else class="billing-field">
                    <label>Delivery Address</label>
                    <Textarea
                        v-model="newBookingForm.delivery_address"
                        rows="2"
                        auto-resize
                        fluid
                        placeholder="Full delivery address..."
                    />
                    <InputError
                        :message="newBookingForm.errors.delivery_address"
                    />
                </div>

                <div class="billing-field">
                    <div class="field-label-with-pills">
                        <label>Days Needed</label>
                        <div class="tiny-day-pills">
                            <button
                                v-for="d in PRESET_DAYS"
                                :key="d"
                                type="button"
                                class="tiny-day-pill"
                                :class="{
                                    'is-active':
                                        newBookingForm.requested_days === d,
                                }"
                                @click="newBookingForm.requested_days = d"
                            >
                                {{ d }} Days
                            </button>
                        </div>
                    </div>
                    <InputNumber
                        v-model="newBookingForm.requested_days"
                        :min="1"
                        :max="180"
                        suffix=" days"
                        fluid
                    />
                </div>

                <div class="billing-field">
                    <label>Symptoms / Notes (Optional)</label>
                    <QuickVisitReasons
                        v-model="newBookingForm.complaints"
                        input-id="admin_new_mb_complaints"
                        variant="admin"
                        compact
                        placeholder="Optional symptoms or patient request details..."
                    />
                </div>
            </form>

            <template #footer>
                <div class="dialog-footer-actions">
                    <Button
                        type="button"
                        label="Cancel"
                        severity="secondary"
                        outlined
                        size="small"
                        :disabled="newBookingForm.processing"
                        @click="newBookingVisible = false"
                    />
                    <Button
                        type="submit"
                        form="admin-new-medicine-booking-form"
                        label="Create Booking"
                        icon="pi pi-check"
                        size="small"
                        :loading="newBookingForm.processing"
                        :disabled="!newBookingForm.patient_id"
                    />
                </div>
            </template>
        </Dialog>

        <!-- Delete Confirmation Dialog -->
        <Dialog
            v-model:visible="deleteDialogVisible"
            modal
            header="Delete Medicine Booking"
            :style="{ width: '26rem', maxWidth: '94vw' }"
        >
            <p class="m-0 text-sm leading-relaxed">
                Delete Medicine Booking
                <strong>#MB-{{ selectedBooking?.id }}</strong> for
                <strong>{{ selectedBooking?.patientName }}</strong
                >?
                <span v-if="selectedBooking?.stockDeducted">
                    Any deducted inventory stock will be automatically restored.
                </span>
            </p>
            <template #footer>
                <div class="dialog-footer-actions">
                    <Button
                        type="button"
                        label="Cancel"
                        severity="secondary"
                        outlined
                        size="small"
                        :disabled="isDeleting"
                        @click="deleteDialogVisible = false"
                    />
                    <Button
                        type="button"
                        label="Delete"
                        icon="pi pi-trash"
                        severity="danger"
                        size="small"
                        :loading="isDeleting"
                        @click="confirmDeleteBooking"
                    />
                </div>
            </template>
        </Dialog>
    </div>
</template>

<style scoped>
.header-action-group {
    display: inline-flex;
    align-items: center;
    gap: 0.65rem;
}

.header-kpi-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.35rem 0.72rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-50);
    font-size: 0.8rem;
    color: var(--text-secondary-color);
}

.header-kpi-pill i {
    color: #059669;
    font-size: 0.82rem;
}

.header-kpi-pill strong {
    color: var(--text-color);
}

/* EXACT 2-Column Split Layout matching MedicineTracking.vue, VitalsTracking.vue & Patients.vue */
.medicine-split-view {
    display: grid;
    grid-template-columns: minmax(20rem, 0.85fr) minmax(0, 1.45fr);
    gap: 1rem;
    align-items: start;
}

@media (max-width: 1080px) {
    .medicine-split-view {
        grid-template-columns: 1fr;
    }
}

/* Safe Button Overrides (explicitly preserves PrimeVue AutoComplete, InputNumber & DatePicker controls!) */
.medicine-bookings-workspace
    :deep(
        .p-button:not(.p-autocomplete-dropdown):not(.p-inputnumber-button):not(
                .p-datepicker-dropdown
            )
    ) {
    width: auto;
    flex-shrink: 0;
    white-space: nowrap;
    border-radius: 6px;
}

.medicine-bookings-workspace
    :deep(
        .p-button.p-button-icon-only:not(.p-autocomplete-dropdown):not(
                .p-inputnumber-button
            ):not(.p-datepicker-dropdown)
    ) {
    width: 2.25rem;
    height: 2.25rem;
}

/* Left Queue Pane (Exact MedicineTracking.vue styles) */
.queue-pane {
    padding: 0;
    overflow: hidden;
}

.queue-toolbar {
    padding: 1.05rem 1.2rem;
    display: flex;
    flex-direction: column;
    gap: 0.68rem;
    border-bottom: 1px solid var(--surface-border);
    background: var(--surface-card);
}

.queue-toolbar__top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem;
}

.queue-toolbar__copy {
    display: grid;
    gap: 0.16rem;
    min-width: 0;
}

.panel-subtitle {
    margin: 0;
    color: var(--text-secondary-color);
    font-size: 0.8rem;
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
    gap: 0.38rem;
}

.queue-filter-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.3rem;
    padding: 0.32rem 0.68rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: color-mix(
        in srgb,
        var(--surface-ground) 65%,
        var(--surface-card)
    );
    color: var(--text-secondary-color);
    font-family: inherit;
    font-size: 0.76rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s ease;
}

.queue-filter-pill--sm {
    padding: 0.24rem 0.58rem;
    font-size: 0.74rem;
}

.queue-filter-pill__count {
    font-size: 0.68rem;
    font-weight: 800;
    padding: 0.05rem 0.35rem;
    border-radius: 999px;
    background: color-mix(in srgb, var(--text-color) 10%, transparent);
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

.queue-mode-row {
    display: flex;
    align-items: center;
    gap: 0.45rem;
}

.queue-mode-row__label {
    font-size: 0.74rem;
    font-weight: 700;
    color: var(--text-secondary-color);
}

.queue-directory-list {
    max-height: calc(100vh - 18.5rem);
    background: var(--surface-card);
}

.queue-directory-item {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.9rem 1.15rem;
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
    gap: 0.72rem;
    min-width: 0;
    flex: 1 1 auto;
}

.queue-token-chip {
    flex-shrink: 0;
}

.queue-directory-item__identity {
    display: flex;
    flex-direction: column;
    gap: 0.16rem;
    min-width: 0;
}

.queue-directory-item__name {
    font-size: 0.94rem;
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

.queue-directory-item__right {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 0.25rem;
    flex-shrink: 0;
}

.queue-status-tag {
    font-size: 0.72rem;
    font-weight: 700;
}

.queue-rx-meta {
    font-size: 0.72rem;
    font-weight: 600;
    color: var(--text-secondary-color);
}

/* Right Detail Stack (Spacious 2-Card Layout matching MedicineTracking.vue) */
.dispatch-detail-stack {
    display: grid;
    gap: 0.9rem;
    min-width: 0;
}

/* Card 1: Patient & Request Summary */
.patient-summary-card {
    display: grid;
    gap: 0.85rem;
    padding: 1.05rem 1.2rem;
}

.patient-summary-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.9rem;
    flex-wrap: wrap;
}

.patient-summary-identity {
    display: flex;
    align-items: center;
    gap: 0.85rem;
    min-width: 0;
}

.patient-avatar {
    width: 2.95rem !important;
    height: 2.95rem !important;
    background: var(--primary-color) !important;
    color: var(--primary-contrast-color) !important;
    font-weight: 700;
    font-size: 0.98rem;
    flex-shrink: 0;
}

.patient-summary-copy {
    display: grid;
    gap: 0.22rem;
    min-width: 0;
}

.patient-summary-eyebrow-row {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.38rem;
}

.patient-summary-name {
    margin: 0;
    font-size: 1.25rem;
    font-weight: 700;
    color: var(--text-color);
    line-height: 1.2;
}

.patient-summary-meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.3rem 0.72rem;
    font-size: 0.82rem;
    color: var(--text-secondary-color);
}

.patient-summary-meta span {
    display: inline-flex;
    align-items: center;
    gap: 0.28rem;
}

.patient-summary-meta i {
    font-size: 0.76rem;
    color: var(--primary-color);
}

.patient-summary-right {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 0.5rem;
}

.patient-summary-rx {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 0.08rem;
    padding: 0.5rem 0.85rem;
    border-radius: 8px;
    border: 1px solid
        color-mix(in srgb, var(--primary-color) 25%, var(--surface-border));
    background: color-mix(
        in srgb,
        var(--primary-color) 7%,
        var(--surface-card)
    );
}

.patient-summary-rx__label {
    font-size: 0.68rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--text-secondary-color);
}

.patient-summary-rx__value {
    font-size: 1.08rem;
    font-weight: 800;
    color: var(--primary-color);
    line-height: 1.2;
}

.patient-summary-rx__sub {
    font-size: 0.72rem;
    font-weight: 600;
    color: var(--text-secondary-color);
}

.patient-summary-actions {
    display: flex;
    align-items: center;
    gap: 0.38rem;
    flex-wrap: wrap;
}

.clinical-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.7rem;
}

@media (max-width: 640px) {
    .clinical-grid {
        grid-template-columns: 1fr;
    }

    .patient-summary-right {
        width: 100%;
        align-items: flex-start;
    }

    .patient-summary-rx {
        width: 100%;
        align-items: flex-start;
    }
}

.clinical-item {
    display: flex;
    align-items: flex-start;
    gap: 0.65rem;
    padding: 0.68rem 0.85rem;
    border-radius: 8px;
    border: 1px solid var(--surface-border);
    background: color-mix(
        in srgb,
        var(--surface-ground) 55%,
        var(--surface-card)
    );
}

.clinical-item__icon {
    width: 1.85rem;
    height: 1.85rem;
    border-radius: 6px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--primary-color);
    display: grid;
    place-items: center;
    font-size: 0.82rem;
    flex-shrink: 0;
}

.clinical-item__body {
    display: grid;
    gap: 0.14rem;
    min-width: 0;
}

.clinical-item__label {
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--text-secondary-color);
}

.clinical-item__text {
    margin: 0;
    font-size: 0.86rem;
    line-height: 1.42;
    color: var(--text-color);
    word-break: break-word;
}

.clinical-item__text.is-empty {
    color: var(--text-secondary-color);
    font-style: italic;
}

/* Card 2: Unified Workspace Card (Exact MedicineTracking.vue styles) */
.workspace-card {
    padding: 0;
    overflow: hidden;
}

.workspace-card__header {
    padding: 0.8rem 1.2rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
    border-bottom: 1px solid var(--surface-border);
    background: var(--surface-card);
}

.workspace-tabs {
    display: inline-flex;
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
    gap: 0.45rem;
    padding: 0.44rem 0.85rem;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: var(--text-secondary-color);
    font-family: inherit;
    font-size: 0.84rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s ease;
}

.workspace-tab:hover {
    color: var(--text-color);
}

.workspace-tab.is-active {
    background: var(--surface-card);
    color: var(--primary-color);
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.08);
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

/* 1-Click Repeat Last Rx Bar */
.last-rx-strip {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
    padding: 0.65rem 1.2rem;
    border-bottom: 1px solid var(--surface-border);
    background: color-mix(
        in srgb,
        var(--primary-color) 5%,
        var(--surface-card)
    );
}

.last-rx-strip__info {
    display: flex;
    align-items: baseline;
    gap: 0.45rem;
    flex-wrap: wrap;
    min-width: 0;
    flex: 1 1 auto;
    font-size: 0.82rem;
}

.last-rx-strip__label {
    display: inline-flex;
    align-items: center;
    gap: 0.32rem;
    font-weight: 800;
    color: var(--primary-color);
    white-space: nowrap;
}

.last-rx-strip__meds {
    color: var(--text-color);
    font-weight: 600;
}

.last-rx-strip__actions {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    flex-shrink: 0;
}

/* Quick Add Strip */
.quick-add-strip {
    padding: 0.9rem 1.2rem;
    border-bottom: 1px solid var(--surface-border);
    background: color-mix(
        in srgb,
        var(--surface-ground) 45%,
        var(--surface-card)
    );
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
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
    gap: 0.45rem;
    padding: 1.5rem 1.2rem;
    text-align: center;
    color: var(--text-secondary-color);
}

.empty-medicines-state i {
    font-size: 1.5rem;
    opacity: 0.6;
}

.empty-medicines-state p {
    margin: 0;
    font-size: 0.86rem;
    max-width: 28rem;
}

/* Medicine Table (Exact MedicineTracking.vue styling) */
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
    padding: 0.68rem 1.1rem;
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
    font-size: 0.72rem;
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
    gap: 0.55rem;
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

.custom-potency-pair {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.35rem;
}

.stock-pill {
    font-size: 0.76rem;
    font-weight: 700;
    color: #059669;
    white-space: nowrap;
}

.stock-pill.is-low {
    color: #dc2626;
}

.muted-dash {
    color: var(--text-secondary-color);
    font-size: 0.8rem;
}

/* EXACT MedicineTracking.vue joined horizontal quantity stepper */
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

/* Integrated Prescription, Notes & Payment Section */
.fulfillment-billing-section {
    padding: 1rem 1.2rem 1.15rem;
    border-top: 1px solid var(--surface-border);
    background: var(--surface-card);
    display: grid;
    gap: 0.85rem;
}

.fields-3col {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.85rem;
}

.fields-2col {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.85rem;
}

@media (max-width: 780px) {
    .fields-3col,
    .fields-2col {
        grid-template-columns: 1fr;
    }
}

.billing-field {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    min-width: 0;
}

.billing-field label,
.billing-field__label {
    font-size: 0.82rem;
    font-weight: 600;
    color: var(--text-color);
}

.field-label-with-pills {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.4rem;
}

.tiny-day-pills {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
}

.tiny-day-pill {
    padding: 0.1rem 0.44rem;
    border-radius: 4px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    color: var(--text-secondary-color);
    font-family: inherit;
    font-size: 0.7rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.14s ease;
}

.tiny-day-pill:hover {
    border-color: var(--primary-color);
    color: var(--primary-color);
}

.tiny-day-pill.is-active {
    background: var(--primary-color);
    border-color: var(--primary-color);
    color: #ffffff;
}

.payment-header-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.payment-method-pills {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 0.45rem;
    width: 100%;
}

@media (max-width: 900px) {
    .payment-method-pills {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

@media (max-width: 520px) {
    .payment-method-pills {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

.payment-method-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    width: 100%;
    min-width: 0;
    min-height: 2.5rem;
    padding: 0.45rem 0.5rem;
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

.payment-method-pill i {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1rem;
    height: 1rem;
    font-size: 0.85rem;
    line-height: 1;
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

.billing-total-pill {
    padding: 0.42rem 0.9rem;
    border-radius: 999px;
    border: 1px solid
        color-mix(in srgb, var(--primary-color) 28%, var(--surface-border));
    background: color-mix(
        in srgb,
        var(--primary-color) 8%,
        var(--surface-card)
    );
    color: var(--primary-color);
    font-size: 1rem;
    font-weight: 800;
    flex-shrink: 0;
}

.billing-footer {
    padding-top: 0.85rem;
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
    gap: 0.32rem;
    font-size: 0.84rem;
    color: var(--text-secondary-color);
}

.billing-summary strong {
    color: var(--text-color);
}

.billing-actions {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
}

.submit-btn {
    font-weight: 700;
}

/* Tab 2: Spacious Full-Width History (Exact MedicineTracking.vue history-record style) */
.history-pane {
    padding: 1.05rem 1.2rem;
    display: grid;
    gap: 0.9rem;
}

.history-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.65rem;
    flex-wrap: wrap;
}

.history-search-box {
    position: relative;
    display: flex;
    align-items: center;
    width: min(17rem, 100%);
}

.history-search-box--full {
    width: 100%;
}

.history-search-box > i {
    position: absolute;
    left: 0.7rem;
    color: var(--text-secondary-color);
    font-size: 0.8rem;
    pointer-events: none;
    z-index: 1;
}

.history-search-box :deep(.p-inputtext) {
    padding-left: 2rem;
}

.history-timeline {
    display: grid;
    gap: 0.95rem;
}

.history-record {
    border: 1px solid var(--surface-border);
    border-radius: 8px;
    overflow: hidden;
    background: var(--surface-card);
}

.history-record__header {
    padding: 0.72rem 1rem;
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
    gap: 0.45rem;
}

.history-record__date {
    display: inline-flex;
    align-items: center;
    gap: 0.38rem;
    font-size: 0.86rem;
    font-weight: 700;
    color: var(--text-color);
}

.history-record__date i {
    color: var(--primary-color);
    font-size: 0.82rem;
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

.history-record__vitals {
    width: 100%;
    display: flex;
    flex-wrap: wrap;
    gap: 0.3rem;
    margin-top: 0.2rem;
}

.history-record__vitals > span {
    font-size: 0.72rem;
    font-weight: 600;
    padding: 0.12rem 0.45rem;
    border-radius: 5px;
    background: var(--surface-card);
    border: 1px solid var(--surface-border);
    color: var(--text-secondary-color);
}

.history-record__vitals > span.is-condition {
    background: color-mix(in srgb, var(--p-amber-500) 12%, var(--surface-card));
    border-color: color-mix(
        in srgb,
        var(--p-amber-500) 28%,
        var(--surface-border)
    );
    color: var(--p-amber-700, #b45309);
}

.history-table th,
.history-table td {
    padding: 0.55rem 1rem;
    font-size: 0.85rem;
}

.history-empty-meds {
    margin: 0;
    padding: 0.85rem 1rem;
    font-size: 0.84rem;
    color: var(--text-secondary-color);
}

.history-record__instructions {
    margin: 0;
    padding: 0.6rem 1rem;
    border-top: 1px solid var(--surface-border);
    font-size: 0.82rem;
    color: var(--text-secondary-color);
}

/* Slide-Over Clinical History Drawer */
.drawer-header-custom {
    display: flex;
    flex-direction: column;
    gap: 0.12rem;
}

.drawer-header-title-row {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    font-size: 1rem;
    font-weight: 700;
    color: var(--text-color);
}

.drawer-header-title-row i {
    color: var(--primary-color);
}

.drawer-header-sub {
    font-size: 0.8rem;
    color: var(--text-secondary-color);
}

.drawer-history-body {
    display: grid;
    gap: 0.85rem;
}

.drawer-history-filters {
    display: grid;
    gap: 0.55rem;
}

.drawer-timeline {
    display: grid;
    gap: 0.75rem;
}

.drawer-history-card {
    padding: 0.85rem 0.95rem;
    border-radius: 8px;
    border: 1px solid var(--surface-border);
    background: color-mix(
        in srgb,
        var(--surface-ground) 45%,
        var(--surface-card)
    );
    display: grid;
    gap: 0.5rem;
}

.drawer-history-card__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.drawer-meta-chip {
    font-size: 0.72rem;
    font-weight: 700;
    padding: 0.12rem 0.45rem;
    border-radius: 5px;
    background: var(--surface-card);
    border: 1px solid var(--surface-border);
    color: var(--text-secondary-color);
}

.drawer-clinical-lines {
    display: grid;
    gap: 0.25rem;
    font-size: 0.82rem;
    color: var(--text-color);
}

.drawer-clinical-lines p {
    margin: 0;
    line-height: 1.42;
}

.drawer-med-pills {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
}

.drawer-med-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.26rem 0.58rem;
    border-radius: 6px;
    border: 1px solid
        color-mix(in srgb, var(--primary-color) 28%, var(--surface-border));
    background: var(--surface-card);
    color: var(--primary-color);
    font-family: inherit;
    font-size: 0.76rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.14s ease;
}

.drawer-med-pill:hover {
    background: var(--primary-color);
    border-color: var(--primary-color);
    color: #ffffff;
}

.drawer-med-pill.is-added {
    background: color-mix(in srgb, #10b981 12%, var(--surface-card));
    border-color: color-mix(in srgb, #10b981 40%, var(--surface-border));
    color: #047857;
}

.drawer-med-pill i {
    font-size: 0.68rem;
}

.drawer-instructions {
    margin: 0;
    font-size: 0.78rem;
    color: var(--text-secondary-color);
}

/* Modal Styles */
.modal-form {
    display: grid;
    gap: 0.85rem;
}

.modal-pill-pair {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.45rem;
}

.modal-toggle-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.38rem;
    min-height: 2.45rem;
    padding: 0.45rem 0.7rem;
    border-radius: 6px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-secondary-color);
    font-family: inherit;
    font-size: 0.82rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s ease;
}

.modal-toggle-pill:hover {
    border-color: var(--primary-color);
    color: var(--text-color);
}

.modal-toggle-pill.is-active {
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

.dialog-footer-actions {
    display: flex;
    justify-content: flex-end;
    gap: 0.55rem;
    width: 100%;
}

.text-center {
    text-align: center;
}

.text-right {
    text-align: right;
}
</style>
