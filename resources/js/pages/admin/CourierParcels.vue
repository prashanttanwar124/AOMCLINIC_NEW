<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import AutoComplete from 'primevue/autocomplete';
import Avatar from 'primevue/avatar';
import Button from 'primevue/button';
import DatePicker from 'primevue/datepicker';
import Dialog from 'primevue/dialog';
import InputNumber from 'primevue/inputnumber';
import type { InputNumberInputEvent } from 'primevue/inputnumber';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import Textarea from 'primevue/textarea';
import { useConfirm } from 'primevue/useconfirm';
import { useToast } from 'primevue/usetoast';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import PatientController from '@/actions/App/Http/Controllers/Admin/PatientController';
import AdminScroller from '@/components/AdminScroller.vue';
import AdminSearchInput from '@/components/AdminSearchInput.vue';
import type { EarningsReportGeneratePayload } from '@/components/EarningsReportDialog.vue';
import EarningsReportDialog from '@/components/EarningsReportDialog.vue';
import InputError from '@/components/InputError.vue';
import type { MedicineSearchOption } from '@/components/MedicineSelector.vue';
import MedicineSelector from '@/components/MedicineSelector.vue';
import PatientHistorySidebar from '@/components/PatientHistorySidebar.vue';
import { useAdminHeaderTeleport } from '@/composables/useAdminHeaderTeleport';
import { useSplitViewScroll } from '@/composables/useSplitViewScroll';
import http from '@/lib/http';
import { getIstDateString } from '@/lib/ist';
import { formatMedicineDisplayLabel } from '@/lib/medicineFormat';
import { dashboard } from '@/routes';
import { courierParcels } from '@/routes/admin';
import courierParcelsRoute, {
    report as courierParcelsReportRoute,
} from '@/routes/admin/courier-parcels';

type PatientDetails = {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    address: string | null;
    delivery_address?: string | null;
    parent_name?: string | null;
    children?: Array<{
        id: number;
        name: string;
        phone: string | null;
        address: string | null;
        parent_id: number;
        parent_name: string;
    }>;
    label: string;
};

type CourierParcelItem = {
    id: number;
    patient_id: number;
    patient_name: string;
    patient_phone: string | null;
    patient_email: string | null;
    parcel_status: string;
    parcel_date: string;
    amount: string | number;
    payment_status: string;
    medicines: string[];
    address: string | null;
    complaints: string | null;
    days_prescription: number | null;
    notes: string | null;
    delivered_date: string | null;
    instructions_given: boolean;
    instruction_note: string | null;
};

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type PaginatedParcels = {
    data: CourierParcelItem[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    links: PaginationLink[];
    total: number;
    from?: number | null;
    to?: number | null;
};

type ParcelsSummary = {
    total: number;
    delivered: number;
    in_progress: number;
    unpaid_count: number;
    unpaid_amount: number | null;
    paid_amount: number | null;
};

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Courier Parcels', href: courierParcels() },
        ],
    },
});

const props = defineProps<{
    parcels: PaginatedParcels;
    summary?: ParcelsSummary;
    filters: {
        search: string | null;
        status: string | null;
        payment_status: string | null;
    };
    medicinesInventory: string[];
}>();

const canTeleportActions = useAdminHeaderTeleport();

// Filter values
const searchFilter = ref(props.filters.search ?? '');
const statusFilter = ref<string | null>(props.filters.status || null);
const paymentStatusFilter = ref<string | null>(
    props.filters.payment_status || null,
);

// Dialog state
const showDialog = ref(false);
const isEditMode = ref(false);
const editingParcelId = ref<number | null>(null);

const showHistorySidebar = ref(false);
const historyPatientId = ref<number | null>(null);
const page = usePage();
const isAdmin = computed<boolean>(() => Boolean(page.props.auth?.isAdmin));

const reportDialogVisible = ref(false);

const activeReportFilterLabels = computed<string[]>(() => {
    const labels: string[] = [];

    if (statusFilter.value) {
        labels.push(`Status: ${getStatusLabel(statusFilter.value)}`);
    }

    if (paymentStatusFilter.value) {
        labels.push(
            `Payment: ${getPaymentStatusLabel(paymentStatusFilter.value)}`,
        );
    }

    if (searchFilter.value.trim()) {
        labels.push(`Search: ${searchFilter.value.trim()}`);
    }

    return labels;
});

function handleGenerateEarningsReport(
    payload: EarningsReportGeneratePayload,
): void {
    const query: Record<string, string | undefined> = {
        date_from: payload.dateFrom,
        date_to: payload.dateTo,
    };

    if (payload.includeActiveFilters) {
        query.status = statusFilter.value || undefined;
        query.payment_status = paymentStatusFilter.value || undefined;
        query.search = searchFilter.value.trim() || undefined;
    }

    window.open(courierParcelsReportRoute({ query }).url, '_blank');
}

const selectedParcelId = ref<number | null>(props.parcels.data[0]?.id ?? null);

watch(
    () => props.parcels.data,
    (list) => {
        if (!list.length) {
            selectedParcelId.value = null;

            return;
        }

        if (!list.some((item) => item.id === selectedParcelId.value)) {
            selectedParcelId.value = list[0].id;
        }
    },
    { immediate: true },
);

const selectedParcel = computed<CourierParcelItem | null>(() => {
    if (!props.parcels.data.length) {
        return null;
    }

    return (
        props.parcels.data.find((item) => item.id === selectedParcelId.value) ??
        props.parcels.data[0] ??
        null
    );
});

const {
    listPaneRef,
    detailPaneRef,
    scrollToDetailsOnMobile,
    scrollToListOnMobile,
} = useSplitViewScroll();

function selectParcel(parcel: CourierParcelItem): void {
    selectedParcelId.value = parcel.id;
    scrollToDetailsOnMobile();
}

const quickUpdatingId = ref<number | null>(null);

function quickUpdateParcel(
    parcel: CourierParcelItem,
    overrides: Partial<{
        parcel_status: string;
        payment_status: string;
        delivered_date: string | null;
    }>,
): void {
    if (quickUpdatingId.value === parcel.id) {
        return;
    }

    const nextStatus = overrides.parcel_status ?? parcel.parcel_status;
    const nextDeliveredDate =
        overrides.delivered_date !== undefined
            ? overrides.delivered_date
            : nextStatus === 'delivered' && !parcel.delivered_date
              ? getIstDateString()
              : parcel.delivered_date;

    quickUpdatingId.value = parcel.id;
    router.patch(
        courierParcelsRoute.update(parcel.id).url,
        {
            patient_id: parcel.patient_id,
            parcel_status: nextStatus,
            parcel_date: parcel.parcel_date,
            amount: Number(parcel.amount) || 0,
            payment_status: overrides.payment_status ?? parcel.payment_status,
            medicines: parcel.medicines ?? [],
            address: parcel.address ?? '',
            complaints: parcel.complaints ?? '',
            days_prescription: parcel.days_prescription ?? null,
            notes: parcel.notes ?? '',
            delivered_date: nextDeliveredDate || null,
            instructions_given: Boolean(parcel.instructions_given),
            instruction_note: parcel.instruction_note ?? '',
        },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                quickUpdatingId.value = null;
            },
        },
    );
}

function toggleParcelPaymentStatus(parcel: CourierParcelItem): void {
    quickUpdateParcel(parcel, {
        payment_status: parcel.payment_status === 'paid' ? 'unpaid' : 'paid',
    });
}

function setParcelDispatchStatus(
    parcel: CourierParcelItem,
    nextStatus: string,
): void {
    if (parcel.parcel_status === nextStatus) {
        return;
    }

    quickUpdateParcel(parcel, { parcel_status: nextStatus });
}

function handleParcelAmountInput(event: InputNumberInputEvent): void {
    const parsed = Number(event.value);

    if (!Number.isNaN(parsed) && parsed >= 0) {
        form.amount = parsed;
    }
}

const dispatchPipelineSteps = [
    { value: 'order_received', label: 'Received', icon: 'pi pi-inbox' },
    { value: 'packed', label: 'Packed', icon: 'pi pi-box' },
    { value: 'dispatched', label: 'Dispatched', icon: 'pi pi-send' },
    { value: 'in_transit', label: 'In Transit', icon: 'pi pi-truck' },
    { value: 'delivered', label: 'Delivered', icon: 'pi pi-check-circle' },
];

function getPipelineIndex(status: string): number {
    return dispatchPipelineSteps.findIndex((step) => step.value === status);
}

// Selected patient for autocomplete
const selectedPatient = ref<PatientDetails | null>(null);
const patientSuggestions = ref<PatientDetails[]>([]);

function viewPatientHistory(patientId: number | null): void {
    if (!patientId) {
        return;
    }

    historyPatientId.value = patientId;
    showHistorySidebar.value = true;
}

// Form setup
const form = useForm({
    patient_id: null as number | null,
    parcel_status: 'order_received',
    parcel_date: new Date() as Date | null,
    amount: 0,
    payment_status: 'unpaid',
    medicines: [] as string[],
    address: '',
    complaints: '',
    days_prescription: null as number | null,
    notes: '',
    delivered_date: null as Date | null,
    instructions_given: false,
    instruction_note: '',
});

// Dropdown options
const statusOptions = [
    { label: 'Order Received', value: 'order_received' },
    { label: 'Packed', value: 'packed' },
    { label: 'Dispatched', value: 'dispatched' },
    { label: 'In Transit', value: 'in_transit' },
    { label: 'Delivered', value: 'delivered' },
    { label: 'Returned', value: 'returned' },
];

const paymentStatusOptions = [
    { label: 'Unpaid', value: 'unpaid' },
    { label: 'Paid', value: 'paid' },
];

const instructionsOptions = [
    { label: 'No', value: false },
    { label: 'Yes', value: true },
];

const hasActiveFilters = computed(() => {
    return Boolean(
        searchFilter.value.trim() ||
        statusFilter.value ||
        paymentStatusFilter.value,
    );
});

const computedSummary = computed<ParcelsSummary>(() => {
    if (props.summary) {
        return props.summary;
    }

    const rows = props.parcels.data;

    return {
        total: props.parcels.total,
        delivered: rows.filter((r) => r.parcel_status === 'delivered').length,
        in_progress: rows.filter((r) =>
            ['order_received', 'packed', 'dispatched', 'in_transit'].includes(
                r.parcel_status,
            ),
        ).length,
        unpaid_count: rows.filter((r) => r.payment_status === 'unpaid').length,
        unpaid_amount: rows
            .filter((r) => r.payment_status === 'unpaid')
            .reduce((sum, r) => sum + Number(r.amount || 0), 0),
        paid_amount: isAdmin.value
            ? rows
                  .filter((r) => r.payment_status === 'paid')
                  .reduce((sum, r) => sum + Number(r.amount || 0), 0)
            : null,
    };
});

// Local Date Parsing (avoids UTC midnight off-by-one bug)
function parseLocalDate(dateStr: string | null | undefined): Date | null {
    if (!dateStr) {
        return null;
    }

    const clean = dateStr.split('T')[0];
    const parts = clean.split('-').map(Number);

    if (parts.length === 3 && !parts.some(Number.isNaN)) {
        return new Date(parts[0], parts[1] - 1, parts[2]);
    }

    const fallback = new Date(dateStr);

    return Number.isNaN(fallback.getTime()) ? null : fallback;
}

function toDateString(date: Date): string {
    const year = date.getFullYear();
    const month = `${date.getMonth() + 1}`.padStart(2, '0');
    const day = `${date.getDate()}`.padStart(2, '0');

    return `${year}-${month}-${day}`;
}

function formatDisplayDate(dateStr: string | null | undefined): string {
    const parsed = parseLocalDate(dateStr);

    if (!parsed) {
        return dateStr || '—';
    }

    return new Intl.DateTimeFormat('en-IN', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    }).format(parsed);
}

function getInitials(name: string | null | undefined): string {
    if (!name) {
        return 'PT';
    }

    return (
        name
            .split(' ')
            .filter(Boolean)
            .slice(0, 2)
            .map((part) => part.charAt(0).toUpperCase())
            .join('') || 'PT'
    );
}

// Search patients logic
const searchPatients = async (event: { query: string }) => {
    try {
        const { data } = await http.get(PatientController.search().url, {
            params: { query: event.query },
        });
        patientSuggestions.value = data;
    } catch (e) {
        console.error(e);
    }
};

// Prefill address automatically whenever a patient is selected or changed
watch(selectedPatient, (newVal, oldVal) => {
    if (newVal && typeof newVal === 'object' && newVal.id) {
        const isChangedPatient = !oldVal || oldVal.id !== newVal.id;
        form.patient_id = newVal.id;
        const autoAddress = newVal.delivery_address || newVal.address || '';

        if (!isEditMode.value || !form.address || isChangedPatient) {
            if (autoAddress || !isEditMode.value) {
                form.address = autoAddress;
            }
        }
    } else {
        form.patient_id = null;
    }
});

function selectDependentForParcel(child: {
    id: number;
    name: string;
    phone: string | null;
    address: string | null;
    parent_name: string;
}): void {
    selectedPatient.value = {
        id: child.id,
        name: child.name,
        email: selectedPatient.value?.email ?? null,
        phone: child.phone ?? selectedPatient.value?.phone ?? null,
        address: child.address ?? selectedPatient.value?.address ?? null,
        delivery_address:
            child.address ??
            selectedPatient.value?.delivery_address ??
            selectedPatient.value?.address ??
            null,
        parent_name: child.parent_name,
        children: [],
        label: `${child.name} (#${child.id}) [Dependent of ${child.parent_name}]`,
    };
}

// Open dialog for new parcel
function openNewParcel(): void {
    isEditMode.value = false;
    editingParcelId.value = null;
    selectedPatient.value = null;
    form.reset();
    form.clearErrors();
    form.parcel_date = new Date();
    form.parcel_status = 'order_received';
    form.payment_status = 'unpaid';
    form.amount = 0;
    form.address = '';
    form.complaints = '';
    form.days_prescription = null;
    form.delivered_date = null;
    form.instructions_given = false;
    form.instruction_note = '';
    showDialog.value = true;
}

// Open dialog for editing parcel
function openEditParcel(parcel: CourierParcelItem): void {
    isEditMode.value = true;
    editingParcelId.value = parcel.id;
    form.clearErrors();

    form.patient_id = parcel.patient_id;
    form.parcel_status = parcel.parcel_status;
    form.parcel_date = parseLocalDate(parcel.parcel_date) ?? new Date();
    form.amount =
        typeof parcel.amount === 'string'
            ? parseFloat(parcel.amount)
            : parcel.amount;
    form.payment_status = parcel.payment_status;
    form.medicines = [...(parcel.medicines || [])];
    form.address = parcel.address || '';
    form.complaints = parcel.complaints || '';
    form.days_prescription = parcel.days_prescription ?? null;
    form.notes = parcel.notes || '';
    form.delivered_date = parseLocalDate(parcel.delivered_date);
    form.instructions_given = parcel.instructions_given || false;
    form.instruction_note = parcel.instruction_note || '';

    selectedPatient.value = {
        id: parcel.patient_id,
        name: parcel.patient_name,
        email: parcel.patient_email,
        phone: parcel.patient_phone,
        address: parcel.address,
        delivery_address: parcel.address,
        label: `${parcel.patient_name} (#${parcel.patient_id})`,
    };

    showDialog.value = true;
}

// Debounced search & filter application
let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null;

function applyFilters(): void {
    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer);
        searchDebounceTimer = null;
    }

    router.cancelAll();
    router.get(
        courierParcels().url,
        {
            search: searchFilter.value.trim() || undefined,
            status: statusFilter.value || undefined,
            payment_status: paymentStatusFilter.value || undefined,
        },
        {
            only: ['parcels', 'summary', 'filters'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

watch(searchFilter, (val) => {
    if (val.trim() === (props.filters.search ?? '').trim()) {
        return;
    }

    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer);
    }

    searchDebounceTimer = setTimeout(() => {
        applyFilters();
    }, 400);
});

onBeforeUnmount(() => {
    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer);
    }
});

function clearFilters(): void {
    searchFilter.value = '';
    statusFilter.value = null;
    paymentStatusFilter.value = null;
    applyFilters();
}

function quickFilterBy(
    type:
        | 'all'
        | 'order_received'
        | 'dispatched'
        | 'in_transit'
        | 'delivered'
        | 'unpaid',
): void {
    if (type === 'all') {
        statusFilter.value = null;
        paymentStatusFilter.value = null;
    } else if (type === 'unpaid') {
        statusFilter.value = null;
        paymentStatusFilter.value =
            paymentStatusFilter.value === 'unpaid' ? null : 'unpaid';
    } else {
        paymentStatusFilter.value = null;
        statusFilter.value = statusFilter.value === type ? null : type;
    }

    applyFilters();
}

const activeQuickSegment = computed(() => {
    if (paymentStatusFilter.value === 'unpaid' && !statusFilter.value) {
        return 'unpaid';
    }

    if (statusFilter.value && !paymentStatusFilter.value) {
        return statusFilter.value;
    }

    if (!statusFilter.value && !paymentStatusFilter.value) {
        return 'all';
    }

    return '';
});

// Navigate pages
function goToPage(url: string | null): void {
    if (!url) {
        return;
    }

    router.cancelAll();
    router.get(
        url,
        {
            search: searchFilter.value.trim() || undefined,
            status: statusFilter.value || undefined,
            payment_status: paymentStatusFilter.value || undefined,
        },
        {
            only: ['parcels', 'summary', 'filters'],
            preserveScroll: true,
            preserveState: true,
        },
    );
}

// Submit Form
function submitForm(): void {
    form.transform((data) => ({
        ...data,
        parcel_date:
            data.parcel_date instanceof Date
                ? toDateString(data.parcel_date)
                : data.parcel_date,
        delivered_date:
            data.delivered_date instanceof Date
                ? toDateString(data.delivered_date)
                : data.delivered_date,
    }));

    if (isEditMode.value && editingParcelId.value !== null) {
        form.patch(courierParcelsRoute.update(editingParcelId.value).url, {
            preserveScroll: true,
            onSuccess: () => {
                showDialog.value = false;
                form.reset();
                selectedPatient.value = null;
            },
        });
    } else {
        form.post(courierParcelsRoute.store().url, {
            preserveScroll: true,
            onSuccess: () => {
                showDialog.value = false;
                form.reset();
                selectedPatient.value = null;
            },
        });
    }
}

const confirm = useConfirm();
const toast = useToast();

function handleParcelMedicineSelect(option: MedicineSearchOption): void {
    const label = String(option.label || option.name || '').trim();

    if (!label) {
        return;
    }

    const exists = form.medicines.some(
        (existing) => existing.trim().toLowerCase() === label.toLowerCase(),
    );

    if (exists) {
        toast.add({
            severity: 'info',
            summary: 'Already Added',
            detail: `${option.name || label} is already in the list.`,
            life: 2500,
        });

        return;
    }

    form.medicines = [...form.medicines, label];
}

function handleParcelMedicineRemove(index: number): void {
    form.medicines = form.medicines.filter((_item, idx) => idx !== index);
}

// Delete parcel record
function deleteParcel(parcel: CourierParcelItem): void {
    confirm.require({
        header: 'Delete Courier Parcel',
        message: `Are you sure you want to delete the courier parcel for "${parcel.patient_name}"?`,
        icon: 'pi pi-exclamation-triangle',
        rejectProps: {
            label: 'Cancel',
            severity: 'secondary',
            outlined: true,
        },
        acceptProps: {
            label: 'Delete Parcel',
            severity: 'danger',
        },
        accept: () => {
            router.delete(courierParcelsRoute.destroy(parcel.id).url, {
                preserveScroll: true,
            });
        },
    });
}

// Formatters for status labels & severity colors
function getStatusLabel(status: string): string {
    const found = statusOptions.find((o) => o.value === status);

    return found ? found.label : status;
}

function getStatusSeverity(
    status: string,
): 'success' | 'info' | 'warn' | 'danger' | 'secondary' {
    switch (status) {
        case 'delivered':
            return 'success';
        case 'order_received':
            return 'info';
        case 'packed':
        case 'dispatched':
        case 'in_transit':
            return 'warn';
        case 'returned':
            return 'danger';
        default:
            return 'secondary';
    }
}

function getPaymentStatusLabel(status: string): string {
    const found = paymentStatusOptions.find((o) => o.value === status);

    return found ? found.label : status;
}

function formatCurrency(amount: string | number): string {
    const num = typeof amount === 'string' ? parseFloat(amount) : amount;

    return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency: 'INR',
    }).format(Number.isNaN(num) ? 0 : num);
}
</script>

<template>
    <div class="page-grid courier-workspace">
        <Head title="Courier Parcels Management" />

        <!-- Teleport Primary Action into Layout Header -->
        <Teleport v-if="canTeleportActions" to="#admin-header-actions">
            <div class="header-action-group">
                <Button
                    v-if="isAdmin"
                    label="Print / PDF Report"
                    icon="pi pi-print"
                    severity="secondary"
                    outlined
                    size="small"
                    class="btn-auto"
                    @click="reportDialogVisible = true"
                />
                <Button
                    label="Add Courier Parcel"
                    icon="pi pi-plus"
                    severity="primary"
                    size="small"
                    class="btn-auto"
                    @click="openNewParcel"
                />
            </div>
        </Teleport>

        <!-- Interactive KPI Summary Strip -->
        <section class="summary-grid" aria-label="Courier parcels summary">
            <button
                type="button"
                class="summary-card"
                :class="{ 'is-active': activeQuickSegment === 'all' }"
                @click="quickFilterBy('all')"
            >
                <div class="summary-card__icon summary-card__icon--blue">
                    <i class="pi pi-box"></i>
                </div>
                <div class="summary-card__content">
                    <span class="summary-card__label">Total Parcels</span>
                    <strong class="summary-card__value">{{
                        computedSummary.total
                    }}</strong>
                    <span class="summary-card__sub"
                        >{{ computedSummary.in_progress }} active in
                        pipeline</span
                    >
                </div>
            </button>

            <button
                type="button"
                class="summary-card"
                :class="{ 'is-active': activeQuickSegment === 'in_transit' }"
                @click="quickFilterBy('in_transit')"
            >
                <div class="summary-card__icon summary-card__icon--amber">
                    <i class="pi pi-truck"></i>
                </div>
                <div class="summary-card__content">
                    <span class="summary-card__label">Active / In Transit</span>
                    <strong class="summary-card__value">{{
                        computedSummary.in_progress
                    }}</strong>
                    <span class="summary-card__sub"
                        >Click to filter in-transit</span
                    >
                </div>
            </button>

            <button
                type="button"
                class="summary-card"
                :class="{ 'is-active': activeQuickSegment === 'delivered' }"
                @click="quickFilterBy('delivered')"
            >
                <div class="summary-card__icon summary-card__icon--green">
                    <i class="pi pi-check-circle"></i>
                </div>
                <div class="summary-card__content">
                    <span class="summary-card__label">Delivered Parcels</span>
                    <strong class="summary-card__value">{{
                        computedSummary.delivered
                    }}</strong>
                    <span class="summary-card__sub">
                        <template
                            v-if="isAdmin && computedSummary.paid_amount !== null"
                        >
                            Collected:
                            {{ formatCurrency(computedSummary.paid_amount) }}
                        </template>
                        <template v-else>Click to filter delivered</template>
                    </span>
                </div>
            </button>

            <button
                type="button"
                class="summary-card"
                :class="{ 'is-active': activeQuickSegment === 'unpaid' }"
                @click="quickFilterBy('unpaid')"
            >
                <div class="summary-card__icon summary-card__icon--rose">
                    <i class="pi pi-clock"></i>
                </div>
                <div class="summary-card__content">
                    <span class="summary-card__label">Pending Unpaid</span>
                    <strong class="summary-card__value">{{
                        isAdmin && computedSummary.unpaid_amount !== null
                            ? formatCurrency(computedSummary.unpaid_amount)
                            : computedSummary.unpaid_count
                    }}</strong>
                    <span class="summary-card__sub">{{
                        isAdmin
                            ? `${computedSummary.unpaid_count} unpaid parcel(s)`
                            : 'Click to filter unpaid parcels'
                    }}</span>
                </div>
            </button>
        </section>

        <!-- Split View Workspace matching MedicineTracking, VitalsTracking, Patients & Medicines -->
        <section class="courier-split-view">
            <!-- Left Pane: Parcels Queue -->
            <article
                ref="listPaneRef"
                class="page-card queue-pane split-sticky-pane"
            >
                <div class="queue-toolbar">
                    <div class="queue-toolbar__top">
                        <div class="queue-toolbar__copy">
                            <h3 class="panel-title">Courier Parcels</h3>
                            <p class="panel-subtitle">
                                Select a parcel to view dispatch status &amp;
                                delivery details
                            </p>
                        </div>
                        <div class="queue-toolbar__right">
                            <Tag
                                :value="`${props.parcels.total} total`"
                                severity="secondary"
                            />
                            <Button
                                v-if="!canTeleportActions"
                                type="button"
                                label="Add Parcel"
                                icon="pi pi-plus"
                                severity="primary"
                                size="small"
                                @click="openNewParcel"
                            />
                        </div>
                    </div>

                    <div class="queue-search-row">
                        <AdminSearchInput
                            id="search-input"
                            v-model="searchFilter"
                            placeholder="Search patient name, phone, or email..."
                            @submit="applyFilters"
                            @clear="applyFilters"
                        />
                    </div>

                    <div class="catalog-select-row">
                        <Select
                            id="status-filter"
                            v-model="statusFilter"
                            :options="statusOptions"
                            option-label="label"
                            option-value="value"
                            placeholder="All Statuses"
                            show-clear
                            class="filter-dropdown"
                            @change="applyFilters"
                        />

                        <Select
                            id="payment-filter"
                            v-model="paymentStatusFilter"
                            :options="paymentStatusOptions"
                            option-label="label"
                            option-value="value"
                            placeholder="All Payments"
                            show-clear
                            class="filter-dropdown"
                            @change="applyFilters"
                        />

                        <Button
                            v-if="hasActiveFilters"
                            v-tooltip.top="'Reset filters'"
                            type="button"
                            icon="pi pi-filter-slash"
                            severity="secondary"
                            outlined
                            size="small"
                            class="action-icon-btn"
                            aria-label="Reset filters"
                            @click="clearFilters"
                        />
                    </div>

                    <div
                        class="queue-filter-pills"
                        role="group"
                        aria-label="Quick status filter"
                    >
                        <button
                            type="button"
                            class="queue-filter-pill"
                            :class="{
                                'is-active': activeQuickSegment === 'all',
                            }"
                            @click="quickFilterBy('all')"
                        >
                            All ({{ computedSummary.total }})
                        </button>
                        <button
                            type="button"
                            class="queue-filter-pill"
                            :class="{
                                'is-active':
                                    activeQuickSegment === 'order_received',
                            }"
                            @click="quickFilterBy('order_received')"
                        >
                            Received
                        </button>
                        <button
                            type="button"
                            class="queue-filter-pill"
                            :class="{
                                'is-active':
                                    activeQuickSegment === 'dispatched',
                            }"
                            @click="quickFilterBy('dispatched')"
                        >
                            Dispatched
                        </button>
                        <button
                            type="button"
                            class="queue-filter-pill"
                            :class="{
                                'is-active':
                                    activeQuickSegment === 'in_transit',
                            }"
                            @click="quickFilterBy('in_transit')"
                        >
                            In Transit
                        </button>
                        <button
                            type="button"
                            class="queue-filter-pill"
                            :class="{
                                'is-active': activeQuickSegment === 'delivered',
                            }"
                            @click="quickFilterBy('delivered')"
                        >
                            Delivered
                        </button>
                        <button
                            type="button"
                            class="queue-filter-pill queue-filter-pill--warn"
                            :class="{
                                'is-active': activeQuickSegment === 'unpaid',
                            }"
                            @click="quickFilterBy('unpaid')"
                        >
                            Unpaid ({{ computedSummary.unpaid_count }})
                        </button>
                    </div>
                </div>

                <!-- Flush Directory List -->
                <AdminScroller
                    v-if="props.parcels.data.length > 0"
                    class="parcel-directory-list"
                    content-class="split-scroll-content"
                    thumb-size="sm"
                >
                    <button
                        v-for="parcel in props.parcels.data"
                        :key="parcel.id"
                        type="button"
                        class="parcel-directory-item"
                        :class="{
                            'is-selected': selectedParcel?.id === parcel.id,
                        }"
                        @click="selectParcel(parcel)"
                    >
                        <div class="parcel-directory-item__left">
                            <span class="admin-token-chip parcel-id-chip">
                                #CP-{{ String(parcel.id).padStart(4, '0') }}
                            </span>
                            <div class="parcel-directory-item__identity">
                                <span class="parcel-directory-item__name">
                                    {{ parcel.patient_name }}
                                </span>
                                <span class="parcel-directory-item__meta">
                                    {{ formatDisplayDate(parcel.parcel_date) }}
                                    <template v-if="parcel.medicines?.length">
                                        · {{ parcel.medicines.length }}
                                        {{
                                            parcel.medicines.length === 1
                                                ? 'med'
                                                : 'meds'
                                        }}
                                    </template>
                                    <template v-if="parcel.days_prescription">
                                        · {{ parcel.days_prescription }}d Rx
                                    </template>
                                </span>
                            </div>
                        </div>

                        <div class="parcel-directory-item__right">
                            <Tag
                                :value="getStatusLabel(parcel.parcel_status)"
                                :severity="
                                    getStatusSeverity(parcel.parcel_status)
                                "
                                rounded
                                class="parcel-list-tag"
                            />
                            <span class="parcel-directory-item__fee">
                                <strong>{{
                                    formatCurrency(parcel.amount)
                                }}</strong>
                                <span
                                    class="parcel-pay-dot"
                                    :class="
                                        parcel.payment_status === 'paid'
                                            ? 'is-paid'
                                            : 'is-unpaid'
                                    "
                                >
                                    {{
                                        getPaymentStatusLabel(
                                            parcel.payment_status,
                                        )
                                    }}
                                </span>
                            </span>
                        </div>
                    </button>
                </AdminScroller>

                <!-- Empty State -->
                <div v-else class="admin-empty-state admin-empty-state--soft">
                    <div class="empty-state__icon-ring">
                        <i class="pi pi-truck"></i>
                    </div>
                    <h3>No courier parcels found</h3>
                    <p v-if="hasActiveFilters">
                        No parcel records match your active search or filter
                        criteria.
                    </p>
                    <p v-else>
                        Start logging medicine dispatches and tracking courier
                        deliveries for your patients.
                    </p>
                    <div class="empty-state__actions">
                        <Button
                            v-if="hasActiveFilters"
                            type="button"
                            label="Reset Filters"
                            icon="pi pi-filter-slash"
                            severity="secondary"
                            outlined
                            size="small"
                            @click="clearFilters"
                        />
                        <Button
                            type="button"
                            label="Add First Parcel"
                            icon="pi pi-plus"
                            severity="primary"
                            size="small"
                            @click="openNewParcel"
                        />
                    </div>
                </div>

                <!-- Pagination Footer -->
                <div
                    v-if="props.parcels.data.length > 0"
                    class="admin-pagination-container parcel-pagination-bar"
                >
                    <span class="pagination-summary">
                        Showing
                        <strong>{{ props.parcels.from ?? 1 }}</strong
                        >–<strong>{{
                            props.parcels.to ?? props.parcels.data.length
                        }}</strong>
                        of <strong>{{ props.parcels.total }}</strong>
                    </span>

                    <div
                        v-if="
                            props.parcels.links &&
                            props.parcels.links.length > 3
                        "
                        class="admin-pagination"
                    >
                        <button
                            v-for="link in props.parcels.links"
                            :key="link.label"
                            type="button"
                            class="pagination-btn"
                            :class="{
                                'is-active': link.active,
                                'is-disabled': !link.url,
                            }"
                            :disabled="!link.url"
                            @click="goToPage(link.url)"
                            v-html="link.label"
                        />
                    </div>
                </div>
            </article>

            <!-- Right Pane: 3 Stacked Detail Cards -->
            <div
                ref="detailPaneRef"
                class="courier-detail-stack split-detail-anchor"
            >
                <template v-if="selectedParcel">
                    <button
                        type="button"
                        class="split-mobile-back-btn"
                        @click="scrollToListOnMobile"
                    >
                        <i class="pi pi-arrow-left"></i>
                        <span>Back to Parcels</span>
                    </button>
                    <!-- Card 1: Parcel & Patient Summary -->
                    <article class="page-card parcel-summary-card">
                        <div class="parcel-summary-top">
                            <div class="parcel-summary-identity">
                                <Avatar
                                    :label="
                                        getInitials(selectedParcel.patient_name)
                                    "
                                    shape="circle"
                                    class="parcel-profile-avatar"
                                />
                                <div class="parcel-summary-copy">
                                    <div class="parcel-summary-badges">
                                        <span class="admin-token-chip">
                                            #CP-{{
                                                String(
                                                    selectedParcel.id,
                                                ).padStart(4, '0')
                                            }}
                                        </span>
                                        <Tag
                                            :value="
                                                getStatusLabel(
                                                    selectedParcel.parcel_status,
                                                )
                                            "
                                            :severity="
                                                getStatusSeverity(
                                                    selectedParcel.parcel_status,
                                                )
                                            "
                                            rounded
                                        />
                                        <Tag
                                            v-if="
                                                selectedParcel.days_prescription
                                            "
                                            :value="`${selectedParcel.days_prescription} ${selectedParcel.days_prescription === 1 ? 'Day' : 'Days'} Rx`"
                                            severity="info"
                                            rounded
                                        />
                                    </div>
                                    <button
                                        type="button"
                                        class="parcel-patient-title-btn"
                                        title="Open patient clinical history"
                                        @click="
                                            viewPatientHistory(
                                                selectedParcel.patient_id,
                                            )
                                        "
                                    >
                                        {{ selectedParcel.patient_name }}
                                    </button>
                                    <div class="parcel-summary-meta">
                                        <span>
                                            ID #{{ selectedParcel.patient_id }}
                                        </span>
                                        <span
                                            v-if="selectedParcel.patient_phone"
                                        >
                                            <i class="pi pi-phone"></i>
                                            {{ selectedParcel.patient_phone }}
                                        </span>
                                        <span
                                            v-if="selectedParcel.patient_email"
                                        >
                                            <i class="pi pi-envelope"></i>
                                            {{ selectedParcel.patient_email }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div
                                class="parcel-fee-highlight"
                                :class="{
                                    'is-paid':
                                        selectedParcel.payment_status ===
                                        'paid',
                                }"
                            >
                                <span class="parcel-fee-highlight__label">
                                    Parcel Fee
                                </span>
                                <strong class="parcel-fee-highlight__value">
                                    {{ formatCurrency(selectedParcel.amount) }}
                                </strong>
                                <button
                                    type="button"
                                    class="payment-toggle-btn"
                                    :class="
                                        selectedParcel.payment_status === 'paid'
                                            ? 'payment-toggle-btn--paid'
                                            : 'payment-toggle-btn--unpaid'
                                    "
                                    :disabled="
                                        quickUpdatingId === selectedParcel.id
                                    "
                                    v-tooltip.top="
                                        'Click to toggle Paid / Unpaid'
                                    "
                                    title="Click to toggle Paid / Unpaid"
                                    @click="
                                        toggleParcelPaymentStatus(
                                            selectedParcel,
                                        )
                                    "
                                >
                                    <i
                                        :class="
                                            selectedParcel.payment_status ===
                                            'paid'
                                                ? 'pi pi-check-circle'
                                                : 'pi pi-clock'
                                        "
                                    ></i>
                                    <span>{{
                                        getPaymentStatusLabel(
                                            selectedParcel.payment_status,
                                        ).toUpperCase()
                                    }}</span>
                                </button>
                            </div>
                        </div>

                        <div class="parcel-summary-actions">
                            <Button
                                type="button"
                                icon="pi pi-history"
                                label="Patient History"
                                severity="secondary"
                                outlined
                                size="small"
                                @click="
                                    viewPatientHistory(
                                        selectedParcel.patient_id,
                                    )
                                "
                            />
                            <Button
                                type="button"
                                icon="pi pi-pencil"
                                label="Edit Parcel"
                                outlined
                                size="small"
                                @click="openEditParcel(selectedParcel)"
                            />
                            <Button
                                type="button"
                                icon="pi pi-trash"
                                label="Delete"
                                severity="danger"
                                outlined
                                size="small"
                                @click="deleteParcel(selectedParcel)"
                            />
                        </div>
                    </article>

                    <!-- Card 2: Dispatch Timeline & Delivery Details -->
                    <article class="page-card parcel-section-card">
                        <div class="section-card-header">
                            <div class="section-card-header__left">
                                <span class="section-card-icon">
                                    <i class="pi pi-truck"></i>
                                </span>
                                <div>
                                    <h3 class="section-card-title">
                                        Dispatch &amp; Delivery Details
                                    </h3>
                                    <p class="section-card-subtitle">
                                        Click any stage below to update dispatch
                                        progress in 1 click
                                    </p>
                                </div>
                            </div>

                            <Button
                                v-if="
                                    selectedParcel.parcel_status !== 'returned'
                                "
                                type="button"
                                icon="pi pi-replay"
                                label="Mark Returned"
                                severity="secondary"
                                outlined
                                size="small"
                                :disabled="
                                    quickUpdatingId === selectedParcel.id
                                "
                                @click="
                                    setParcelDispatchStatus(
                                        selectedParcel,
                                        'returned',
                                    )
                                "
                            />
                            <Button
                                v-else
                                type="button"
                                icon="pi pi-refresh"
                                label="Reopen Shipment"
                                severity="secondary"
                                outlined
                                size="small"
                                :disabled="
                                    quickUpdatingId === selectedParcel.id
                                "
                                @click="
                                    setParcelDispatchStatus(
                                        selectedParcel,
                                        'order_received',
                                    )
                                "
                            />
                        </div>

                        <div
                            v-if="selectedParcel.parcel_status === 'returned'"
                            class="returned-alert"
                        >
                            <i class="pi pi-exclamation-triangle"></i>
                            <span>
                                This parcel was marked as
                                <strong>Returned</strong>.
                            </span>
                        </div>
                        <div
                            v-else
                            class="dispatch-stepper"
                            role="group"
                            aria-label="Update dispatch status"
                        >
                            <button
                                v-for="(step, idx) in dispatchPipelineSteps"
                                :key="step.value"
                                type="button"
                                class="dispatch-step"
                                :class="{
                                    'is-done':
                                        getPipelineIndex(
                                            selectedParcel.parcel_status,
                                        ) > idx,
                                    'is-current':
                                        getPipelineIndex(
                                            selectedParcel.parcel_status,
                                        ) === idx,
                                }"
                                :disabled="
                                    quickUpdatingId === selectedParcel.id
                                "
                                :title="`Set status to ${step.label}`"
                                @click="
                                    setParcelDispatchStatus(
                                        selectedParcel,
                                        step.value,
                                    )
                                "
                            >
                                <span class="dispatch-step__dot">
                                    <i
                                        :class="
                                            getPipelineIndex(
                                                selectedParcel.parcel_status,
                                            ) > idx
                                                ? 'pi pi-check'
                                                : step.icon
                                        "
                                    ></i>
                                </span>
                                <span class="dispatch-step__label">
                                    {{ step.label }}
                                </span>
                            </button>
                        </div>

                        <div class="detail-info-grid">
                            <div class="detail-info-tile">
                                <span class="detail-info-tile__icon">
                                    <i class="pi pi-calendar"></i>
                                </span>
                                <div class="detail-info-tile__body">
                                    <span class="detail-info-tile__label">
                                        Parcel Date
                                    </span>
                                    <strong class="detail-info-tile__value">
                                        {{
                                            formatDisplayDate(
                                                selectedParcel.parcel_date,
                                            )
                                        }}
                                    </strong>
                                </div>
                            </div>

                            <div class="detail-info-tile">
                                <span class="detail-info-tile__icon">
                                    <i class="pi pi-check-circle"></i>
                                </span>
                                <div class="detail-info-tile__body">
                                    <span class="detail-info-tile__label">
                                        Delivered Date
                                    </span>
                                    <strong
                                        class="detail-info-tile__value"
                                        :class="{
                                            'is-empty':
                                                !selectedParcel.delivered_date,
                                        }"
                                    >
                                        {{
                                            selectedParcel.delivered_date
                                                ? formatDisplayDate(
                                                      selectedParcel.delivered_date,
                                                  )
                                                : 'Not delivered yet'
                                        }}
                                    </strong>
                                </div>
                            </div>

                            <div
                                class="detail-info-tile detail-info-tile--full"
                            >
                                <span class="detail-info-tile__icon">
                                    <i class="pi pi-map-marker"></i>
                                </span>
                                <div class="detail-info-tile__body">
                                    <span class="detail-info-tile__label">
                                        Delivery Address
                                    </span>
                                    <p
                                        class="detail-info-tile__text"
                                        :class="{
                                            'is-empty': !selectedParcel.address,
                                        }"
                                    >
                                        {{
                                            selectedParcel.address ||
                                            'Not specified'
                                        }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="selectedParcel.notes"
                            class="parcel-callout parcel-callout--neutral"
                        >
                            <span class="parcel-callout__label">
                                <i class="pi pi-comment"></i>
                                Shipping Notes / Tracking ID
                            </span>
                            <p class="parcel-callout__text">
                                {{ selectedParcel.notes }}
                            </p>
                        </div>
                    </article>

                    <!-- Card 3: Packed Medicines & Clinical Details -->
                    <article class="page-card parcel-section-card">
                        <div class="section-card-header">
                            <div class="section-card-header__left">
                                <span class="section-card-icon">
                                    <i class="pi pi-box"></i>
                                </span>
                                <div>
                                    <div class="section-card-header__title-row">
                                        <h3 class="section-card-title">
                                            Medicines &amp; Prescription
                                        </h3>
                                        <Tag
                                            :value="`${selectedParcel.medicines?.length ?? 0} items`"
                                            severity="secondary"
                                        />
                                    </div>
                                    <p class="section-card-subtitle">
                                        Full list of packed remedies and
                                        clinical notes
                                    </p>
                                </div>
                            </div>

                            <Tag
                                v-if="selectedParcel.days_prescription"
                                :value="`${selectedParcel.days_prescription} ${selectedParcel.days_prescription === 1 ? 'Day' : 'Days'} Supply`"
                                severity="success"
                                icon="pi pi-calendar"
                            />
                        </div>

                        <div
                            v-if="
                                selectedParcel.medicines &&
                                selectedParcel.medicines.length
                            "
                            class="packed-medicines-grid"
                        >
                            <span
                                v-for="(med, idx) in selectedParcel.medicines"
                                :key="`${med}-${idx}`"
                                class="packed-med-chip"
                            >
                                <span class="packed-med-chip__idx">
                                    {{ idx + 1 }}
                                </span>
                                <span>{{
                                    formatMedicineDisplayLabel(med)
                                }}</span>
                            </span>
                        </div>
                        <p v-else class="text-muted-italic mb-0">
                            No medicines listed for this parcel.
                        </p>

                        <div
                            v-if="selectedParcel.complaints"
                            class="parcel-callout parcel-callout--neutral"
                        >
                            <span class="parcel-callout__label">
                                <i class="pi pi-heart"></i>
                                Patient Complaints
                            </span>
                            <p class="parcel-callout__text">
                                {{ selectedParcel.complaints }}
                            </p>
                        </div>

                        <div
                            v-if="
                                selectedParcel.instructions_given ||
                                selectedParcel.instruction_note
                            "
                            class="parcel-callout parcel-callout--primary"
                        >
                            <span class="parcel-callout__label">
                                <i class="pi pi-info-circle"></i>
                                Dosage Instructions
                                {{
                                    selectedParcel.instructions_given
                                        ? '(Shared with patient)'
                                        : ''
                                }}
                            </span>
                            <p
                                v-if="selectedParcel.instruction_note"
                                class="parcel-callout__text"
                            >
                                {{ selectedParcel.instruction_note }}
                            </p>
                        </div>
                    </article>
                </template>

                <article
                    v-else
                    class="page-card admin-empty-state admin-empty-state--soft admin-selection-placeholder"
                >
                    <div class="empty-state__icon-ring">
                        <i class="pi pi-truck"></i>
                    </div>
                    <h3>No parcel selected</h3>
                    <p>
                        Choose a courier parcel from the list on the left to
                        inspect dispatch progress, address, and packed
                        medicines.
                    </p>
                </article>
            </div>
        </section>

        <!-- CRUD Dialog Form -->
        <Dialog
            v-model:visible="showDialog"
            :header="isEditMode ? 'Edit Courier Parcel' : 'Add Courier Parcel'"
            :modal="true"
            :draggable="false"
            dismissable-mask
            class="courier-dialog"
            :style="{ width: '680px', maxWidth: '95vw' }"
        >
            <form
                id="courier-parcel-form"
                class="dialog-form"
                @submit.prevent="submitForm"
            >
                <div class="dialog-body">
                    <!-- Patient Autocomplete Lookup -->
                    <div class="field">
                        <div class="field-header-inline">
                            <label for="patient-search" class="form-label">
                                Select Patient <span class="required">*</span>
                            </label>
                            <button
                                v-if="
                                    selectedPatient &&
                                    typeof selectedPatient === 'object' &&
                                    selectedPatient.id
                                "
                                type="button"
                                class="inline-link-btn"
                                @click="viewPatientHistory(selectedPatient.id)"
                            >
                                <i class="pi pi-history"></i> Clinical History
                            </button>
                        </div>

                        <AutoComplete
                            v-if="
                                !selectedPatient ||
                                typeof selectedPatient !== 'object' ||
                                !selectedPatient.id
                            "
                            id="patient-search"
                            v-model="selectedPatient"
                            :suggestions="patientSuggestions"
                            option-label="label"
                            placeholder="Search by patient name, email, or phone..."
                            fluid
                            :disabled="isEditMode"
                            @complete="searchPatients"
                        >
                            <template #option="{ option }">
                                <div class="ac-patient-option">
                                    <div class="ac-patient-option__top">
                                        <div
                                            class="ac-patient-option__identity"
                                        >
                                            <span
                                                class="ac-patient-option__name"
                                                >{{ option.name }}</span
                                            >
                                            <span class="ac-patient-option__id"
                                                >#{{ option.id }}</span
                                            >
                                        </div>
                                    </div>
                                    <div class="ac-patient-option__meta">
                                        <span v-if="option.phone">{{
                                            option.phone
                                        }}</span>
                                        <span
                                            v-if="option.parent_name"
                                            class="ac-patient-option__dep"
                                        >
                                            Dependent of
                                            {{ option.parent_name }}
                                        </span>
                                    </div>
                                </div>
                            </template>
                        </AutoComplete>

                        <!-- Selected Patient Banner -->
                        <div v-else class="selected-patient-banner">
                            <div class="selected-patient-banner__left">
                                <Avatar
                                    :label="getInitials(selectedPatient.name)"
                                    shape="circle"
                                    class="selected-patient-banner__avatar"
                                />
                                <div class="selected-patient-banner__info">
                                    <div class="selected-patient-banner__title">
                                        <strong>{{
                                            selectedPatient.name
                                        }}</strong>
                                        <span class="patient-id-badge"
                                            >#{{ selectedPatient.id }}</span
                                        >
                                        <Tag
                                            v-if="selectedPatient.parent_name"
                                            :value="`Dependent of ${selectedPatient.parent_name}`"
                                            severity="info"
                                        />
                                    </div>
                                    <div class="selected-patient-banner__meta">
                                        <span v-if="selectedPatient.phone">
                                            <i class="pi pi-phone"></i>
                                            {{ selectedPatient.phone }}
                                        </span>
                                        <span v-if="selectedPatient.email">
                                            <i class="pi pi-envelope"></i>
                                            {{ selectedPatient.email }}
                                        </span>
                                    </div>
                                    <div
                                        v-if="
                                            !isEditMode &&
                                            selectedPatient.children &&
                                            selectedPatient.children.length > 0
                                        "
                                        class="parcel-dependents-row"
                                    >
                                        <span class="parcel-dep-label"
                                            >Switch to dependent:</span
                                        >
                                        <button
                                            v-for="child in selectedPatient.children"
                                            :key="child.id"
                                            type="button"
                                            class="parcel-dep-chip"
                                            @click="
                                                selectDependentForParcel(child)
                                            "
                                        >
                                            <i class="pi pi-user"></i>
                                            {{ child.name }}
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div class="selected-patient-banner__actions">
                                <Button
                                    v-if="!isEditMode"
                                    type="button"
                                    label="Change"
                                    icon="pi pi-refresh"
                                    severity="secondary"
                                    text
                                    size="small"
                                    class="btn-auto"
                                    @click="selectedPatient = null"
                                />
                            </div>
                        </div>
                        <InputError :message="form.errors.patient_id" />
                    </div>

                    <!-- Dispatch & Billing Group (Matches MedicalCertificates design flow) -->
                    <div class="dispatch-group">
                        <div class="dispatch-group__header">
                            <span class="dispatch-group__title">
                                <i class="pi pi-truck"></i>
                                Dispatch &amp; Billing
                            </span>
                        </div>

                        <div class="dialog-grid-3">
                            <div class="field">
                                <label for="parcel-status" class="form-label">
                                    Dispatch Status
                                    <span class="required">*</span>
                                </label>
                                <Select
                                    id="parcel-status"
                                    v-model="form.parcel_status"
                                    :options="statusOptions"
                                    option-label="label"
                                    option-value="value"
                                    placeholder="Select Status"
                                    fluid
                                />
                                <InputError
                                    :message="form.errors.parcel_status"
                                />
                            </div>

                            <div class="field">
                                <label for="parcel-date" class="form-label">
                                    Parcel Date <span class="required">*</span>
                                </label>
                                <DatePicker
                                    id="parcel-date"
                                    v-model="form.parcel_date"
                                    date-format="yy-mm-dd"
                                    placeholder="Select Date"
                                    show-icon
                                    icon-display="input"
                                    fluid
                                />
                                <InputError
                                    :message="form.errors.parcel_date"
                                />
                            </div>

                            <div class="field">
                                <label
                                    for="parcel-days-prescription"
                                    class="form-label"
                                >
                                    Prescription Days
                                </label>
                                <InputNumber
                                    id="parcel-days-prescription"
                                    v-model="form.days_prescription"
                                    :min="1"
                                    :max="365"
                                    suffix=" days"
                                    show-buttons
                                    placeholder="e.g., 15 days"
                                    fluid
                                />
                                <InputError
                                    :message="form.errors.days_prescription"
                                />
                            </div>
                        </div>

                        <div class="dialog-grid-2">
                            <div class="field">
                                <label for="parcel-amount" class="form-label">
                                    Amount (₹) <span class="required">*</span>
                                </label>
                                <InputNumber
                                    input-id="parcel-amount"
                                    v-model="form.amount"
                                    mode="decimal"
                                    prefix="₹ "
                                    :min-fraction-digits="0"
                                    :max-fraction-digits="2"
                                    :min="0"
                                    placeholder="₹ 0.00"
                                    fluid
                                    @input="handleParcelAmountInput"
                                />
                                <InputError :message="form.errors.amount" />
                            </div>

                            <div class="field">
                                <label for="payment-status" class="form-label">
                                    Payment Status
                                    <span class="required">*</span>
                                </label>
                                <Select
                                    id="payment-status"
                                    v-model="form.payment_status"
                                    :options="paymentStatusOptions"
                                    option-label="label"
                                    option-value="value"
                                    placeholder="Select Payment Status"
                                    fluid
                                />
                                <InputError
                                    :message="form.errors.payment_status"
                                />
                            </div>
                        </div>
                    </div>

                    <!-- Dispatched Medicines -->
                    <div class="field">
                        <div class="field-header-inline">
                            <label for="parcel-medicines" class="form-label">
                                Dispatched Medicines
                            </label>
                            <span
                                v-if="form.medicines.length > 0"
                                class="parcel-med-count"
                            >
                                {{ form.medicines.length }}
                                {{
                                    form.medicines.length === 1
                                        ? 'medicine'
                                        : 'medicines'
                                }}
                            </span>
                        </div>
                        <MedicineSelector
                            input-id="parcel-medicines"
                            :items="form.medicines"
                            variant="field"
                            :invalid="Boolean(form.errors.medicines)"
                            placeholder="Search & add medicine from inventory..."
                            empty-text="No medicines added yet. Search above to add from inventory."
                            @select="handleParcelMedicineSelect"
                            @remove="handleParcelMedicineRemove"
                        />
                        <InputError :message="form.errors.medicines" />
                    </div>

                    <!-- Complaints / Symptoms -->
                    <div class="field">
                        <label for="parcel-complaints" class="form-label">
                            Patient Complaints / Symptoms
                        </label>
                        <Textarea
                            id="parcel-complaints"
                            v-model="form.complaints"
                            rows="2"
                            placeholder="Write patient complaints, symptoms, or reason for medicine parcel..."
                            fluid
                        />
                        <InputError :message="form.errors.complaints" />
                    </div>

                    <!-- Delivery Address & Shipping Notes -->
                    <div class="dialog-grid-2">
                        <div class="field">
                            <div class="field-header-inline">
                                <label for="parcel-address" class="form-label">
                                    Delivery Address
                                </label>
                                <span class="address-auto-badge">
                                    Auto-filled
                                </span>
                            </div>
                            <Textarea
                                id="parcel-address"
                                v-model="form.address"
                                rows="2"
                                placeholder="Automatically populated when a patient is selected..."
                                fluid
                            />
                            <InputError :message="form.errors.address" />
                        </div>

                        <div class="field">
                            <label for="parcel-notes" class="form-label">
                                Internal Shipping Notes / Tracking ID
                            </label>
                            <Textarea
                                id="parcel-notes"
                                v-model="form.notes"
                                rows="2"
                                placeholder="Courier name, AWB tracking number, or handling instructions..."
                                fluid
                            />
                            <InputError :message="form.errors.notes" />
                        </div>
                    </div>

                    <!-- Delivery Completion Section -->
                    <div
                        v-if="form.parcel_status === 'delivered'"
                        class="delivery-completion-section"
                    >
                        <div class="section-divider-title">
                            <i class="pi pi-check-circle"></i> Delivery
                            Completion Details
                        </div>
                        <div class="dialog-grid-2">
                            <div class="field">
                                <label for="delivered-date" class="form-label">
                                    Delivered Date
                                </label>
                                <DatePicker
                                    id="delivered-date"
                                    v-model="form.delivered_date"
                                    date-format="yy-mm-dd"
                                    placeholder="yyyy-mm-dd"
                                    show-icon
                                    icon-display="input"
                                    fluid
                                />
                                <InputError
                                    :message="form.errors.delivered_date"
                                />
                            </div>

                            <div class="field">
                                <label
                                    for="instructions-given"
                                    class="form-label"
                                >
                                    Instructions Given
                                </label>
                                <Select
                                    id="instructions-given"
                                    v-model="form.instructions_given"
                                    :options="instructionsOptions"
                                    option-label="label"
                                    option-value="value"
                                    placeholder="Select"
                                    fluid
                                />
                                <InputError
                                    :message="form.errors.instructions_given"
                                />
                            </div>
                        </div>

                        <div class="field mt-2">
                            <label for="instruction-note" class="form-label">
                                Medication Instruction Note
                            </label>
                            <Textarea
                                id="instruction-note"
                                v-model="form.instruction_note"
                                rows="2"
                                placeholder="Dosage instructions communicated to the patient..."
                                fluid
                            />
                            <InputError
                                :message="form.errors.instruction_note"
                            />
                        </div>
                    </div>
                </div>
            </form>

            <template #footer>
                <div class="dialog-footer">
                    <Button
                        type="button"
                        label="Cancel"
                        severity="secondary"
                        outlined
                        class="btn-auto"
                        @click="showDialog = false"
                    />
                    <Button
                        type="submit"
                        form="courier-parcel-form"
                        :label="isEditMode ? 'Update Parcel' : 'Save Parcel'"
                        icon="pi pi-check"
                        :loading="form.processing"
                        severity="primary"
                        class="btn-auto"
                    />
                </div>
            </template>
        </Dialog>

        <!-- Patient History Timeline Sidebar -->
        <PatientHistorySidebar
            v-model:visible="showHistorySidebar"
            :patient-id="historyPatientId"
        />

        <EarningsReportDialog
            v-if="isAdmin"
            v-model:visible="reportDialogVisible"
            report-title="Courier Parcels Earnings Report (Print / PDF)"
            report-subtitle="Choose a From–To date range to print or save a PDF report of courier parcel earnings and patients."
            :active-filter-labels="activeReportFilterLabels"
            @generate="handleGenerateEarningsReport"
        />
    </div>
</template>

<style scoped>
.courier-workspace {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

/* Override global .p-button { width: 100% } from app.scss for inline controls */
.courier-workspace :deep(.p-button:not(.p-autocomplete-dropdown)) {
    width: auto;
    flex-shrink: 0;
    white-space: nowrap;
    border-radius: 6px;
}

.courier-workspace :deep(.p-inputtext),
.courier-workspace :deep(.p-select),
.courier-workspace :deep(.p-inputnumber-input) {
    border-radius: 6px;
}

.header-action-group {
    display: flex;
    align-items: center;
    gap: 0.65rem;
}

.btn-auto {
    width: auto !important;
    white-space: nowrap !important;
    border-radius: 6px;
}

/* KPI Summary Cards */
.summary-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 1rem;
}

@media (max-width: 1100px) {
    .summary-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 600px) {
    .summary-grid {
        grid-template-columns: 1fr;
    }
}

.summary-card {
    display: flex;
    align-items: center;
    gap: 0.9rem;
    padding: 1.05rem 1.2rem;
    background: var(--surface-card);
    border: 1px solid var(--surface-border);
    border-radius: 12px;
    box-shadow: var(--card-shadow);
    text-align: left;
    cursor: pointer;
    transition:
        border-color 0.15s ease,
        transform 0.15s ease,
        box-shadow 0.15s ease;
    font-family: inherit;
}

.summary-card:hover {
    border-color: color-mix(
        in srgb,
        var(--primary-color) 50%,
        var(--surface-border)
    );
    transform: translateY(-1px);
}

.summary-card.is-active {
    border-color: var(--primary-color);
    box-shadow: 0 0 0 2px
        color-mix(in srgb, var(--primary-color) 18%, transparent);
}

.summary-card__icon {
    width: 2.85rem;
    height: 2.85rem;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.2rem;
    flex-shrink: 0;
}

.summary-card__icon--blue {
    background: color-mix(in srgb, #3b82f6 14%, var(--surface-card));
    color: #2563eb;
}

.summary-card__icon--amber {
    background: color-mix(in srgb, #f59e0b 14%, var(--surface-card));
    color: #d97706;
}

.summary-card__icon--green {
    background: color-mix(in srgb, #10b981 14%, var(--surface-card));
    color: #059669;
}

.summary-card__icon--rose {
    background: color-mix(in srgb, #f43f5e 14%, var(--surface-card));
    color: #e11d48;
}

.summary-card__content {
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
    min-width: 0;
}

.summary-card__label {
    font-size: 0.76rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--text-secondary-color);
}

.summary-card__value {
    font-size: 1.45rem;
    font-weight: 800;
    color: var(--text-color);
    line-height: 1.2;
}

.summary-card__sub {
    font-size: 0.76rem;
    font-weight: 500;
    color: var(--text-secondary-color);
}

/* Split View matching MedicineTracking, VitalsTracking, Patients & Medicines */
.courier-split-view {
    display: grid;
    grid-template-columns: minmax(21rem, 0.88fr) minmax(0, 1.42fr);
    gap: 1rem;
    align-items: start;
}

@media (max-width: 1080px) {
    .courier-split-view {
        grid-template-columns: 1fr;
    }
}

.queue-pane {
    padding: 0;
    overflow: hidden;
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
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem;
}

.queue-toolbar__copy {
    display: grid;
    gap: 0.2rem;
    min-width: 0;
}

.queue-toolbar__right {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-shrink: 0;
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

.filter-bar__search {
    position: relative;
    flex: 1 1 auto;
    min-width: 0;
    display: flex;
    align-items: center;
}

.filter-bar__search-icon {
    position: absolute;
    left: 0.85rem;
    color: var(--text-secondary-color);
    font-size: 0.85rem;
    pointer-events: none;
    z-index: 1;
}

.filter-bar__search-input {
    width: 100%;
    padding-left: 2.35rem !important;
    padding-right: 2.2rem !important;
}

.filter-bar__clear-input {
    position: absolute;
    right: 0.55rem;
    width: 1.55rem;
    height: 1.55rem;
    border-radius: 50%;
    border: none;
    background: transparent;
    color: var(--text-secondary-color);
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.filter-bar__clear-input:hover {
    background: var(--surface-hover);
    color: var(--text-color);
}

.catalog-select-row {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.catalog-select-row .filter-dropdown {
    flex: 1 1 0;
    min-width: 0;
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
    padding: 0.32rem 0.7rem;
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

.queue-filter-pill:hover {
    border-color: var(--primary-color);
    color: var(--text-color);
}

.queue-filter-pill.is-active {
    background: var(--primary-color);
    border-color: var(--primary-color);
    color: var(--primary-contrast-color);
}

.queue-filter-pill--warn.is-active {
    background: #e11d48;
    border-color: #e11d48;
    color: #ffffff;
}

/* Flush Left Directory List */
.parcel-directory-list {
    max-height: calc(100vh - 22rem);
    background: var(--surface-card);
}

.parcel-directory-item {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.92rem 1.15rem;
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

.parcel-directory-item:last-child {
    border-bottom: 0;
}

.parcel-directory-item:hover {
    background: var(--surface-hover);
}

.parcel-directory-item.is-selected {
    background: color-mix(
        in srgb,
        var(--primary-color) 7%,
        var(--surface-card)
    );
    border-left-color: var(--primary-color);
}

.parcel-directory-item__left {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    min-width: 0;
    flex: 1 1 auto;
}

.parcel-id-chip {
    flex-shrink: 0;
}

.parcel-directory-item__identity {
    display: flex;
    flex-direction: column;
    gap: 0.16rem;
    min-width: 0;
}

.parcel-directory-item__name {
    font-size: 0.94rem;
    font-weight: 700;
    color: var(--text-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.parcel-directory-item__meta {
    font-size: 0.77rem;
    color: var(--text-secondary-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.parcel-directory-item__right {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 0.25rem;
    flex-shrink: 0;
}

.parcel-list-tag {
    font-size: 0.7rem !important;
    padding: 0.14rem 0.5rem !important;
}

.parcel-directory-item__fee {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    font-size: 0.78rem;
    color: var(--text-color);
}

.parcel-pay-dot {
    font-size: 0.68rem;
    font-weight: 700;
    padding: 0.08rem 0.4rem;
    border-radius: 999px;
}

.parcel-pay-dot.is-paid {
    background: color-mix(in srgb, #10b981 14%, var(--surface-card));
    color: #059669;
}

.parcel-pay-dot.is-unpaid {
    background: color-mix(in srgb, #ef4444 12%, var(--surface-card));
    color: #dc2626;
}

.parcel-pagination-bar {
    background: color-mix(
        in srgb,
        var(--surface-ground) 45%,
        var(--surface-card)
    );
}

.action-icon-btn {
    width: 2.1rem !important;
    height: 2.1rem !important;
    padding: 0 !important;
}

.empty-state__icon-ring {
    width: 3.5rem;
    height: 3.5rem;
    border-radius: 50%;
    background: color-mix(
        in srgb,
        var(--primary-color) 10%,
        var(--surface-card)
    );
    color: var(--primary-color);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 0.25rem;
}

.empty-state__icon-ring i {
    font-size: 1.5rem;
    color: var(--primary-color);
    opacity: 1;
}

.empty-state__actions {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    margin-top: 0.5rem;
}

.pagination-summary {
    font-size: 0.82rem;
    color: var(--text-secondary-color);
}

.pagination-summary strong {
    color: var(--text-color);
}

/* Right Stacked Detail Cards */
.courier-detail-stack {
    display: grid;
    gap: 1rem;
    min-width: 0;
}

.parcel-summary-card,
.parcel-section-card {
    display: grid;
    gap: 1rem;
}

.parcel-summary-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
}

.parcel-summary-identity {
    display: flex;
    align-items: center;
    gap: 0.9rem;
    min-width: 0;
}

.parcel-profile-avatar {
    width: 3rem !important;
    height: 3rem !important;
    background: var(--primary-color) !important;
    color: var(--primary-contrast-color) !important;
    font-weight: 700;
    font-size: 1rem;
    flex-shrink: 0;
}

.parcel-summary-copy {
    display: grid;
    gap: 0.25rem;
    min-width: 0;
}

.parcel-summary-badges {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.4rem;
}

.parcel-patient-title-btn {
    border: 0;
    background: transparent;
    padding: 0;
    margin: 0;
    text-align: left;
    font-family: inherit;
    font-size: 1.3rem;
    font-weight: 700;
    color: var(--text-color);
    line-height: 1.2;
    cursor: pointer;
    transition: color 0.15s ease;
}

.parcel-patient-title-btn:hover {
    color: var(--primary-color);
}

.parcel-summary-meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.35rem 0.75rem;
    font-size: 0.82rem;
    color: var(--text-secondary-color);
}

.parcel-summary-meta span {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
}

.parcel-summary-meta i {
    font-size: 0.76rem;
    color: var(--primary-color);
}

.parcel-fee-highlight {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 0.22rem;
    padding: 0.65rem 0.95rem;
    border-radius: 8px;
    border: 1px solid color-mix(in srgb, #ef4444 30%, var(--surface-border));
    background: color-mix(in srgb, #ef4444 6%, var(--surface-card));
    flex-shrink: 0;
}

.parcel-fee-highlight.is-paid {
    border-color: color-mix(
        in srgb,
        var(--primary-color) 25%,
        var(--surface-border)
    );
    background: color-mix(
        in srgb,
        var(--primary-color) 7%,
        var(--surface-card)
    );
}

.parcel-fee-highlight__label {
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--text-secondary-color);
}

.parcel-fee-highlight__value {
    font-size: 1.25rem;
    font-weight: 800;
    color: var(--text-color);
    line-height: 1.15;
}

.parcel-summary-actions {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    flex-wrap: wrap;
    padding-top: 0.85rem;
    border-top: 1px solid var(--surface-border);
}

/* Section Card Headers */
.section-card-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.section-card-header__left {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    min-width: 0;
}

.section-card-icon {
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

.section-card-header__title-row {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.section-card-title {
    margin: 0;
    font-size: 1.05rem;
    font-weight: 700;
    color: var(--text-color);
}

.section-card-subtitle {
    margin: 0.15rem 0 0;
    font-size: 0.82rem;
    color: var(--text-secondary-color);
}

/* 5-Step Dispatch Progress Strip */
.dispatch-stepper {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 0.45rem;
    padding: 0.75rem;
    border-radius: 8px;
    border: 1px solid var(--surface-border);
    background: color-mix(
        in srgb,
        var(--surface-ground) 55%,
        var(--surface-card)
    );
}

.dispatch-step {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.35rem;
    text-align: center;
    padding: 0.45rem 0.25rem;
    border: 1px solid transparent;
    border-radius: 8px;
    background: transparent;
    font-family: inherit;
    cursor: pointer;
    transition:
        background-color 0.15s ease,
        border-color 0.15s ease,
        transform 0.12s ease;
}

.dispatch-step:hover:not(:disabled) {
    background: var(--surface-card);
    border-color: color-mix(
        in srgb,
        var(--primary-color) 35%,
        var(--surface-border)
    );
    transform: translateY(-1px);
}

.dispatch-step:disabled {
    opacity: 0.6;
    cursor: wait;
}

.payment-toggle-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    width: fit-content;
    font-size: 0.68rem;
    font-weight: 800;
    padding: 0.22rem 0.6rem;
    border-radius: 999px;
    border: 1px solid transparent;
    font-family: inherit;
    cursor: pointer;
    transition: all 0.15s ease;
}

.payment-toggle-btn:hover:not(:disabled) {
    transform: scale(1.03);
}

.payment-toggle-btn:disabled {
    opacity: 0.6;
    cursor: wait;
}

.payment-toggle-btn--paid {
    background: color-mix(in srgb, #16a34a 14%, var(--surface-card));
    color: #15803d;
    border-color: color-mix(in srgb, #16a34a 35%, transparent);
}

.payment-toggle-btn--unpaid {
    background: color-mix(in srgb, #ef4444 12%, var(--surface-card));
    color: #dc2626;
    border-color: color-mix(in srgb, #ef4444 35%, transparent);
}

.dispatch-step__dot {
    width: 2rem;
    height: 2rem;
    border-radius: 50%;
    display: grid;
    place-items: center;
    font-size: 0.8rem;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-secondary-color);
}

.dispatch-step.is-done .dispatch-step__dot {
    background: color-mix(in srgb, #10b981 14%, var(--surface-card));
    border-color: #10b981;
    color: #059669;
}

.dispatch-step.is-current .dispatch-step__dot {
    background: var(--primary-color);
    border-color: var(--primary-color);
    color: var(--primary-contrast-color);
}

.dispatch-step__label {
    font-size: 0.72rem;
    font-weight: 600;
    color: var(--text-secondary-color);
}

.dispatch-step.is-current .dispatch-step__label,
.dispatch-step.is-done .dispatch-step__label {
    color: var(--text-color);
    font-weight: 700;
}

.returned-alert {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    padding: 0.75rem 0.95rem;
    border-radius: 8px;
    border: 1px solid color-mix(in srgb, #ef4444 35%, var(--surface-border));
    background: color-mix(in srgb, #ef4444 8%, var(--surface-card));
    color: #dc2626;
    font-size: 0.86rem;
}

/* Detail Info Grid (matching MedicineTracking & Patients) */
.detail-info-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.75rem;
}

.detail-info-tile {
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

.detail-info-tile--full {
    grid-column: 1 / -1;
}

.detail-info-tile__icon {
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

.detail-info-tile__body {
    display: grid;
    gap: 0.16rem;
    min-width: 0;
}

.detail-info-tile__label {
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--text-secondary-color);
}

.detail-info-tile__value {
    font-size: 0.9rem;
    font-weight: 700;
    color: var(--text-color);
}

.detail-info-tile__text {
    margin: 0;
    font-size: 0.88rem;
    line-height: 1.45;
    color: var(--text-color);
    white-space: pre-line;
    word-break: break-word;
}

.detail-info-tile__value.is-empty,
.detail-info-tile__text.is-empty {
    color: var(--text-secondary-color);
    font-weight: 500;
    font-style: italic;
}

/* Packed Medicines Chips */
.packed-medicines-grid {
    display: flex;
    flex-wrap: wrap;
    gap: 0.45rem;
}

.packed-med-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.38rem 0.72rem;
    border-radius: 6px;
    border: 1px solid var(--surface-border);
    background: color-mix(
        in srgb,
        var(--surface-ground) 55%,
        var(--surface-card)
    );
    color: var(--text-color);
    font-size: 0.84rem;
    font-weight: 600;
}

.packed-med-chip__idx {
    width: 1.3rem;
    height: 1.3rem;
    border-radius: 999px;
    background: var(--surface-card);
    border: 1px solid var(--surface-border);
    color: var(--text-secondary-color);
    font-size: 0.7rem;
    font-weight: 700;
    display: grid;
    place-items: center;
}

.parcel-callout {
    padding: 0.8rem 1rem;
    border-radius: 8px;
    border: 1px solid var(--surface-border);
}

.parcel-callout--neutral {
    background: color-mix(
        in srgb,
        var(--surface-ground) 45%,
        var(--surface-card)
    );
}

.parcel-callout--primary {
    border-left: 3px solid var(--primary-color);
    background: color-mix(
        in srgb,
        var(--primary-color) 5%,
        var(--surface-card)
    );
}

.parcel-callout__label {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--primary-color);
}

.parcel-callout__text {
    margin: 0.28rem 0 0;
    font-size: 0.88rem;
    line-height: 1.45;
    color: var(--text-color);
    white-space: pre-line;
}

.text-muted-italic {
    font-size: 0.84rem;
    font-style: italic;
    color: var(--text-secondary-color);
}

.mb-0 {
    margin-bottom: 0;
}

@media (max-width: 640px) {
    .detail-info-grid {
        grid-template-columns: 1fr;
    }

    .dispatch-stepper {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .parcel-fee-highlight {
        width: 100%;
        align-items: flex-start;
    }
}

/* Dialog Styles (Consistent with MedicalCertificates & standard admin dialogs) */
.dialog-form {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.dialog-body {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.field {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    min-width: 0;
}

.field-header-inline {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.inline-link-btn {
    border: none;
    background: transparent;
    color: var(--primary-color);
    font-size: 0.76rem;
    font-weight: 700;
    padding: 0;
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    cursor: pointer;
}

.inline-link-btn:hover {
    text-decoration: underline;
}

.form-label {
    font-size: 0.82rem;
    font-weight: 700;
    color: var(--text-color);
}

.required {
    color: #e11d48;
}

.dispatch-group {
    background: var(--surface-ground);
    border: 1px solid var(--surface-border);
    border-radius: 10px;
    padding: 0.85rem 0.95rem;
    display: flex;
    flex-direction: column;
    gap: 0.8rem;
}

.dispatch-group__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.dispatch-group__title {
    font-size: 0.8rem;
    font-weight: 700;
    color: var(--text-color);
    display: inline-flex;
    align-items: center;
    gap: 0.38rem;
}

.dispatch-group__title i {
    color: var(--primary-color);
}

.parcel-med-count {
    font-size: 0.72rem;
    font-weight: 700;
    color: var(--primary-color);
    background: color-mix(
        in srgb,
        var(--primary-color) 10%,
        var(--surface-card)
    );
    border: 1px solid
        color-mix(in srgb, var(--primary-color) 24%, var(--surface-border));
    border-radius: 999px;
    padding: 0.1rem 0.5rem;
}

.dialog-grid-2 {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.85rem;
}

.dialog-grid-3 {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.75rem;
}

@media (max-width: 640px) {
    .dialog-grid-2,
    .dialog-grid-3 {
        grid-template-columns: 1fr;
    }
}

.selected-patient-banner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    padding: 0.85rem 1rem;
    border-radius: 10px;
    background: color-mix(
        in srgb,
        var(--primary-color) 7%,
        var(--surface-card)
    );
    border: 1px solid
        color-mix(in srgb, var(--primary-color) 28%, var(--surface-border));
    flex-wrap: wrap;
}

.selected-patient-banner__left {
    display: flex;
    align-items: center;
    gap: 0.75rem;
}

.selected-patient-banner__avatar {
    width: 2.5rem !important;
    height: 2.5rem !important;
    background: var(--primary-color) !important;
    color: var(--primary-contrast-color) !important;
    font-weight: 700;
}

.selected-patient-banner__title {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    font-size: 0.95rem;
    color: var(--text-color);
}

.patient-id-badge {
    font-size: 0.72rem;
    font-weight: 700;
    padding: 0.1rem 0.45rem;
    border-radius: 999px;
    background: var(--surface-card);
    border: 1px solid var(--surface-border);
    color: var(--text-secondary-color);
}

.selected-patient-banner__meta {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    flex-wrap: wrap;
    font-size: 0.76rem;
    color: var(--text-secondary-color);
    margin-top: 0.15rem;
}

.selected-patient-banner__actions {
    display: flex;
    align-items: center;
    gap: 0.4rem;
}

.delivery-completion-section {
    padding: 1rem;
    border: 1px solid color-mix(in srgb, #10b981 30%, var(--surface-border));
    border-radius: 10px;
    background: color-mix(in srgb, #10b981 5%, var(--surface-card));
}

.section-divider-title {
    font-size: 0.84rem;
    font-weight: 700;
    color: #059669;
    margin-bottom: 0.75rem;
    display: flex;
    align-items: center;
    gap: 0.4rem;
}

.mt-2 {
    margin-top: 0.5rem;
}

.dialog-footer {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.65rem;
    width: 100%;
}

.parcel-clinical-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.35rem;
    margin-bottom: 0.35rem;
}

.rx-days-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    font-size: 0.72rem;
    font-weight: 700;
    color: #0369a1;
    background: #e0f2fe;
    border: 1px solid #bae6fd;
    padding: 0.14rem 0.45rem;
    border-radius: 6px;
}

.parcel-complaint-preview {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    font-size: 0.73rem;
    font-weight: 500;
    color: #475569;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    padding: 0.14rem 0.45rem;
    border-radius: 6px;
    max-width: 220px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.parcel-dependents-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.35rem;
    padding: 0.45rem 0.65rem;
    background: #eff6ff;
    border: 1px solid #bfdbfe;
    border-radius: 8px;
}

.parcel-dep-label {
    font-size: 0.72rem;
    font-weight: 700;
    color: #1e40af;
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
}

.parcel-dep-chip {
    border: 1px solid #93c5fd;
    background: #ffffff;
    color: #1d4ed8;
    font-size: 0.72rem;
    font-weight: 600;
    padding: 0.18rem 0.5rem;
    border-radius: 999px;
    cursor: pointer;
    transition: all 0.15s ease;
}

.parcel-dep-chip:hover {
    background: #dbeafe;
}

.address-label-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.address-auto-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    font-size: 0.7rem;
    font-weight: 700;
    color: #047857;
    background: #ecfdf5;
    border: 1px solid #a7f3d0;
    padding: 0.12rem 0.45rem;
    border-radius: 999px;
}
</style>
