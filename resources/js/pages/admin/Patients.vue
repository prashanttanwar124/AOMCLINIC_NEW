<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AutoComplete from 'primevue/autocomplete';
import Avatar from 'primevue/avatar';
import Button from 'primevue/button';
import Column from 'primevue/column';
import DataTable from 'primevue/datatable';
import Dialog from 'primevue/dialog';
import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import Textarea from 'primevue/textarea';
import ToggleSwitch from 'primevue/toggleswitch';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import PatientController from '@/actions/App/Http/Controllers/Admin/PatientController';
import AdminScroller from '@/components/AdminScroller.vue';
import AdminSearchInput from '@/components/AdminSearchInput.vue';
import AppointmentDetailsDialog from '@/components/AppointmentDetailsDialog.vue';
import CollectBalanceDialog from '@/components/CollectBalanceDialog.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import PhoneNumberInput from '@/components/PhoneNumberInput.vue';
import { useAdminHeaderTeleport } from '@/composables/useAdminHeaderTeleport';
import { useSplitViewScroll } from '@/composables/useSplitViewScroll';
import http from '@/lib/http';
import {
    maritalStatusOptions,
    normalizeMaritalStatusValue,
} from '@/lib/maritalStatus';
import { dashboard } from '@/routes';
import { patients as patientsRoute } from '@/routes/admin';
import { patientControls as updatePatientNoShowControlsRoute } from '@/routes/admin/missed-appointments';
import { privacy as privacyRoute, terms as termsRoute } from '@/routes/legal';

type Session = 'Morning' | 'Evening';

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
    staffNotes?: string | null;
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
    staff_notes?: string | null;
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
    rubricChartsCount?: number;
    history?: AppointmentHistoryItem[];
    appointmentDate: string;
    appointmentNumber: string | null;
    appointmentSequence: number;
    appointmentType: string;
    amount: string | null;
    patientName: string;
    patientNumber: string | null;
    patientId?: number | null;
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
    details?: AppointmentDetails;
    editable?: EditableAppointment;
};

type PatientCard = {
    id: number;
    patientNumber: string | null;
    name: string;
    email: string | null;
    phone: string | null;
    rawPhone?: string | null;
    ownPhone?: string | null;
    countryCode?: string | null;
    countryCallingCode?: string | null;
    gender: string | null;
    genderValue?: string | null;
    maritalStatus?: string | null;
    maritalStatusValue?: string | null;
    age: number | null;
    city: string | null;
    dateOfBirth: string | null;
    address: string | null;
    balanceDue?: number;
    balanceCount?: number;
    noShowFlagged?: boolean;
    bookingBlocked?: boolean;
    bookingBlockedReason?: string | null;
    missedAppointmentsCount?: number;
    appointments: AppointmentCard[];
    children?: {
        id: number;
        name: string;
        email: string | null;
        phone: string | null;
        ownPhone?: string | null;
        countryCode?: string | null;
        countryCallingCode?: string | null;
        city?: string | null;
        address?: string | null;
        gender?: string | null;
        maritalStatus?: string | null;
        age?: number | null;
    }[];
    parent?: {
        id: number;
        name: string;
        email: string | null;
        phone: string | null;
    } | null;
};

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type PaginatedPatients = {
    data: PatientCard[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    links: PaginationLink[];
    total: number;
};

defineOptions({
    inheritAttrs: false,
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Patients Registry', href: patientsRoute() },
        ],
    },
});

type PatientFilter =
    | 'all'
    | 'dependents'
    | 'account_holders'
    | 'with_balance';

const props = defineProps<{
    patients: PaginatedPatients;
    balanceSummary?: {
        totalDue: number;
        dueCount: number;
        patientsWithBalance: number;
    };
    filters: {
        id?: string | number | null;
        search: string | null;
        filter?: PatientFilter | null;
    };
}>();

const canTeleportActions = useAdminHeaderTeleport();

const searchQuery = ref(props.filters.search ?? '');
const activeFilter = ref<PatientFilter>(
    (props.filters.filter as PatientFilter) ?? 'all',
);
const selectedPatientId = ref<number | null>(null);

const balanceDialogVisible = ref(false);
const balancePatientId = ref<number | null>(null);
const balancePatientName = ref<string | null>(null);

const selectedPatient = computed<PatientCard | null>(() => {
    return (
        props.patients.data.find((p) => p.id === selectedPatientId.value) ??
        null
    );
});

const selectedAppointment = ref<AppointmentCard | null>(null);
const detailDialogVisible = ref(false);

const filteredPatients = computed<PatientCard[]>(() => {
    return props.patients.data;
});

// Reset selected patient selection if it gets paginated out
watch(
    filteredPatients,
    (data) => {
        if (!data.length) {
            selectedPatientId.value = null;

            return;
        }

        if (
            props.filters.id &&
            data.some((patient) => patient.id === Number(props.filters.id))
        ) {
            selectedPatientId.value = Number(props.filters.id);

            return;
        }

        if (!data.some((patient) => patient.id === selectedPatientId.value)) {
            selectedPatientId.value = data[0].id;
        }
    },
    { immediate: true },
);

const {
    listPaneRef,
    detailPaneRef,
    scrollToDetailsOnMobile,
    scrollToListOnMobile,
} = useSplitViewScroll();

function selectPatient(patient: PatientCard): void {
    selectedPatientId.value = patient.id;
    scrollToDetailsOnMobile();
}

function selectFamilyMember(child: { id: number; name: string }): void {
    const inCurrentList = props.patients.data.find((p) => p.id === child.id);

    if (inCurrentList) {
        selectedPatientId.value = child.id;
        scrollToDetailsOnMobile();

        return;
    }

    router.get(
        patientsRoute().url,
        {
            id: child.id,
            search: searchQuery.value.trim() || undefined,
            filter:
                activeFilter.value !== 'all' ? activeFilter.value : undefined,
        },
        {
            preserveState: false,
            preserveScroll: true,
            onSuccess: () => {
                selectedPatientId.value = child.id;
            },
        },
    );
}

function setPatientFilter(filter: PatientFilter): void {
    activeFilter.value = filter;
    handleSearch();
}

function formatDueCurrency(amount: number): string {
    return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency: 'INR',
        maximumFractionDigits: amount % 1 === 0 ? 0 : 2,
    }).format(amount);
}

function openPatientBalanceDialog(patient: PatientCard): void {
    balancePatientId.value = patient.id;
    balancePatientName.value = patient.name;
    balanceDialogVisible.value = true;
}

function onBalanceSettled(): void {
    router.reload({
        only: ['patients', 'balanceSummary'],
    });
}

function openDetails(appointment: AppointmentCard): void {
    selectedAppointment.value = appointment;
    detailDialogVisible.value = true;
}

let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null;

function handleSearch(): void {
    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer);
        searchDebounceTimer = null;
    }

    router.cancelAll();
    router.get(
        patientsRoute().url,
        {
            search: searchQuery.value.trim() || undefined,
            filter:
                activeFilter.value !== 'all' ? activeFilter.value : undefined,
        },
        {
            only: ['patients', 'filters'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

watch(searchQuery, (newVal) => {
    if (newVal.trim() === (props.filters.search ?? '').trim()) {
        return;
    }

    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer);
    }

    searchDebounceTimer = setTimeout(() => {
        handleSearch();
    }, 400);
});

onBeforeUnmount(() => {
    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer);
    }
});

function handleClearSearch(): void {
    searchQuery.value = '';
    handleSearch();
}

function goToPage(url: string | null): void {
    if (!url) {
        return;
    }

    router.cancelAll();
    router.get(
        url,
        {},
        {
            only: ['patients', 'filters'],
            preserveScroll: true,
            preserveState: true,
        },
    );
}

function onDialogSaved(): void {
    router.reload({
        only: ['patients'],
    });
}

function getInitials(name: string): string {
    return name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part.charAt(0).toUpperCase())
        .join('');
}

function formatDate(dateStr: string): string {
    const [year, month, day] = dateStr.split('-').map(Number);

    return new Intl.DateTimeFormat('en-US', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }).format(new Date(year, month - 1, day));
}

function formatShortDate(dateStr: string): string {
    const [year, month, day] = dateStr.split('-').map(Number);

    return new Intl.DateTimeFormat('en-US', {
        day: 'numeric',
        month: 'short',
    }).format(new Date(year, month - 1, day));
}

function formatToken(sequence: number): string {
    return sequence.toString().padStart(2, '0');
}

function getLatestAppointment(patient: PatientCard): AppointmentCard | null {
    if (!patient.appointments.length) {
        return null;
    }

    return patient.appointments.reduce((latest, appointment) => {
        return appointment.appointmentDate > latest.appointmentDate
            ? appointment
            : latest;
    });
}

function queueStatusLabel(status: AppointmentCard['queueStatus']): string {
    return {
        complete: 'Completed',
        on_hold: 'On Hold',
        pending: 'Waiting',
        running: 'Running Now',
    }[status];
}

function queueStatusSeverity(
    status: AppointmentCard['queueStatus'],
): 'success' | 'warn' | 'danger' | 'contrast' {
    switch (status) {
        case 'complete':
            return 'success';
        case 'on_hold':
            return 'danger';
        case 'pending':
            return 'warn';
        case 'running':
            return 'contrast';
    }
}

function openPhone(phone: string | null): void {
    if (!phone) {
        return;
    }

    window.location.href = `tel:${phone.replace(/\s+/g, '')}`;
}

function openEmail(email: string | null): void {
    if (!email) {
        return;
    }

    window.location.href = `mailto:${email}`;
}

// Join / Unlink Account state and methods
const joinDialogVisible = ref(false);
const selectedDependentPatient = ref<any>(null);
const dependentSuggestions = ref<any[]>([]);
const isSubmittingJoin = ref(false);
const joinError = ref<string | null>(null);

const selectedDependentBlockReason = computed<string | null>(() => {
    const dep = selectedDependentPatient.value;

    if (!dep || typeof dep !== 'object' || !dep.id || !selectedPatient.value) {
        return null;
    }

    if (dep.id === selectedPatient.value.id) {
        return 'A patient cannot be linked to themselves.';
    }

    if (dep.parent_id && dep.parent_id === selectedPatient.value.id) {
        return 'This patient is already linked as a dependent under this account.';
    }

    if (dep.has_dependents) {
        return `${dep.name} is an account holder with their own dependents and cannot be linked under another account.`;
    }

    return null;
});

const selectedDependentIsMoving = computed<boolean>(() => {
    const dep = selectedDependentPatient.value;

    return Boolean(
        dep &&
            typeof dep === 'object' &&
            dep.id &&
            selectedPatient.value &&
            dep.parent_id &&
            dep.parent_id !== selectedPatient.value.id &&
            !dep.has_dependents,
    );
});

watch(selectedDependentPatient, () => {
    joinError.value = null;
});

function openJoinDialog(): void {
    selectedDependentPatient.value = null;
    dependentSuggestions.value = [];
    joinError.value = null;
    joinDialogVisible.value = true;
}

const searchDependents = async (event: { query: string }) => {
    try {
        const { data } = await http.get(PatientController.search().url, {
            params: { query: event.query },
        });
        dependentSuggestions.value = data;
    } catch (e) {
        console.error(e);
    }
};

function submitJoin(): void {
    if (
        !selectedDependentPatient.value ||
        typeof selectedDependentPatient.value !== 'object' ||
        !selectedDependentPatient.value.id
    ) {
        joinError.value = 'Please select a valid dependent patient.';

        return;
    }

    if (selectedDependentBlockReason.value) {
        joinError.value = selectedDependentBlockReason.value;

        return;
    }

    if (!selectedPatient.value) {
        return;
    }

    isSubmittingJoin.value = true;
    joinError.value = null;

    router.post(
        PatientController.join(selectedPatient.value.id).url,
        {
            dependent_id: selectedDependentPatient.value.id,
        },
        {
            onSuccess: () => {
                joinDialogVisible.value = false;
                selectedDependentPatient.value = null;
            },
            onError: (errors) => {
                if (errors.dependent_id) {
                    joinError.value = errors.dependent_id;
                } else {
                    joinError.value =
                        'An error occurred while linking the accounts.';
                }
            },
            onFinish: () => {
                isSubmittingJoin.value = false;
            },
        },
    );
}

// Change Account Holder (direct move for sub-dependents without unlinking first)
const moveParentDialogVisible = ref(false);
const selectedNewParent = ref<any>(null);
const newParentSuggestions = ref<any[]>([]);
const isSubmittingMoveParent = ref(false);
const moveParentError = ref<string | null>(null);

watch(selectedNewParent, () => {
    moveParentError.value = null;
});

function openMoveParentDialog(): void {
    if (!selectedPatient.value?.parent) {
        return;
    }

    selectedNewParent.value = null;
    newParentSuggestions.value = [];
    moveParentError.value = null;
    moveParentDialogVisible.value = true;
}

const searchNewParentHolders = async (event: { query: string }) => {
    try {
        const { data } = await http.get(PatientController.search().url, {
            params: { query: event.query },
        });
        const currentDependentId = selectedPatient.value?.id;
        const currentParentId = selectedPatient.value?.parent?.id;
        newParentSuggestions.value = (Array.isArray(data) ? data : []).filter(
            (candidate: { id?: number; parent_id?: number | null }) =>
                candidate.parent_id == null &&
                candidate.id !== currentDependentId &&
                candidate.id !== currentParentId,
        );
    } catch (e) {
        console.error(e);
    }
};

function submitMoveParent(): void {
    if (
        !selectedPatient.value?.parent ||
        !selectedNewParent.value ||
        typeof selectedNewParent.value !== 'object' ||
        !selectedNewParent.value.id
    ) {
        moveParentError.value = 'Please select a valid primary account holder.';

        return;
    }

    isSubmittingMoveParent.value = true;
    moveParentError.value = null;

    router.post(
        PatientController.join(selectedNewParent.value.id).url,
        {
            dependent_id: selectedPatient.value.id,
        },
        {
            onSuccess: () => {
                moveParentDialogVisible.value = false;
                selectedNewParent.value = null;
            },
            onError: (errors) => {
                if (errors.dependent_id) {
                    moveParentError.value = errors.dependent_id;
                } else {
                    moveParentError.value =
                        'An error occurred while moving the dependent.';
                }
            },
            onFinish: () => {
                isSubmittingMoveParent.value = false;
            },
        },
    );
}

const unlinkDialogVisible = ref(false);
const unlinkingPatient = ref<{
    id: number;
    name: string;
    ownPhone?: string | null;
    countryCode?: string | null;
    countryCallingCode?: string | null;
    city?: string | null;
    address?: string | null;
} | null>(null);

const unlinkForm = useForm({
    phone: '',
    country_code: 'IN',
    country_calling_code: '91',
    city: '',
    address: '',
});

function unlinkAccount(patient: {
    id: number;
    name: string;
    ownPhone?: string | null;
    countryCode?: string | null;
    countryCallingCode?: string | null;
    city?: string | null;
    address?: string | null;
}): void {
    unlinkingPatient.value = patient;
    unlinkForm.clearErrors();
    unlinkForm.phone = patient.ownPhone ?? '';
    unlinkForm.country_code = patient.countryCode ?? 'IN';
    unlinkForm.country_calling_code = patient.countryCallingCode ?? '91';
    unlinkForm.city = patient.city ?? '';
    unlinkForm.address = patient.address ?? '';
    unlinkDialogVisible.value = true;
}

function submitUnlink(): void {
    if (!unlinkingPatient.value) {
        return;
    }

    unlinkForm.post(PatientController.unlink(unlinkingPatient.value.id).url, {
        preserveScroll: true,
        onSuccess: () => {
            unlinkDialogVisible.value = false;
            unlinkingPatient.value = null;
            unlinkForm.reset();
        },
    });
}

// Create / Edit Patient Modal State
const patientDialogVisible = ref(false);
const isEditingPatient = ref(false);
const editingPatientId = ref<number | null>(null);
const editingPatientDependentCount = ref(0);

const genderOptions = [
    { label: 'Male', value: 'male' },
    { label: 'Female', value: 'female' },
    { label: 'Other', value: 'other' },
    { label: 'Prefer not to say', value: 'prefer_not_to_say' },
];

const patientForm = useForm({
    name: '',
    phone: '',
    country_code: 'IN',
    country_calling_code: '91',
    email: '',
    password: '',
    gender: '' as string | null,
    marital_status: '' as string | null,
    date_of_birth: '',
    city: '',
    address: '',
    parent_id: null as number | null,
});

const creatingDependentForParent = ref<PatientCard | null>(null);
const isAddingAsDependent = ref(false);
const selectedParentForDependent = ref<any>(null);
const parentSuggestions = ref<any[]>([]);

const searchParentPatients = async (event: { query: string }) => {
    try {
        const { data } = await http.get(PatientController.search().url, {
            params: { query: event.query },
        });
        parentSuggestions.value = (data || []).filter((p: any) => !p.parent_id);
    } catch (e) {
        console.error(e);
    }
};

function setDependentMode(asDependent: boolean): void {
    isAddingAsDependent.value = asDependent;
    patientForm.clearErrors();
    creatingDependentForParent.value = null;
    selectedParentForDependent.value = null;
    patientForm.parent_id = null;

    if (asDependent) {
        patientForm.phone = '';
        patientForm.email = '';
        patientForm.password = '';
        patientForm.city = '';
        patientForm.address = '';
    }
}

watch(selectedParentForDependent, (val) => {
    if (!isAddingAsDependent.value) {
        return;
    }

    if (val && typeof val === 'object' && 'id' in val) {
        patientForm.parent_id = val.id;
    } else {
        patientForm.parent_id = null;
    }
});

function openCreatePatientDialog(): void {
    isEditingPatient.value = false;
    editingPatientId.value = null;
    editingPatientDependentCount.value = 0;
    creatingDependentForParent.value = null;
    isAddingAsDependent.value = false;
    selectedParentForDependent.value = null;
    patientForm.reset();
    patientForm.parent_id = null;
    patientForm.clearErrors();
    patientDialogVisible.value = true;
}

function openCreateDependentDialog(parent: PatientCard): void {
    isEditingPatient.value = false;
    editingPatientId.value = null;
    editingPatientDependentCount.value = 0;
    creatingDependentForParent.value = parent;
    isAddingAsDependent.value = true;
    selectedParentForDependent.value = {
        id: parent.id,
        name: parent.name,
        phone: parent.phone,
        city: parent.city,
        address: parent.address,
        label: `${parent.name} (#${parent.id})${parent.phone ? ` - ${parent.phone}` : ''}`,
    };
    patientForm.reset();
    patientForm.clearErrors();
    patientForm.parent_id = parent.id;
    patientDialogVisible.value = true;
}

function normalizeGenderValue(raw?: string | null): string | null {
    const cleaned = (raw ?? '')
        .trim()
        .toLowerCase()
        .replace(/[\s-]+/g, '_');

    if (!cleaned) {
        return null;
    }

    if (cleaned === 'm') {
        return 'male';
    }

    if (cleaned === 'f') {
        return 'female';
    }

    return cleaned;
}

function openEditPatientDialog(patient: PatientCard): void {
    isEditingPatient.value = true;
    editingPatientId.value = patient.id;
    editingPatientDependentCount.value = patient.children?.length ?? 0;
    creatingDependentForParent.value = null;
    isAddingAsDependent.value = Boolean(patient.parent?.id);
    selectedParentForDependent.value = patient.parent
        ? {
              id: patient.parent.id,
              name: patient.parent.name,
              label: `${patient.parent.name} (#${patient.parent.id})`,
          }
        : null;
    patientForm.clearErrors();
    patientForm.parent_id = patient.parent?.id ?? null;
    patientForm.name = patient.name;
    patientForm.phone = Boolean(patient.parent?.id)
        ? (patient.rawPhone ?? '')
        : (patient.rawPhone ??
          (patient.phone ? patient.phone.replace(/^\+\d+\s*/, '') : ''));
    patientForm.country_code = patient.countryCode ?? 'IN';
    patientForm.country_calling_code = patient.countryCallingCode ?? '91';
    patientForm.email = patient.email ?? '';
    patientForm.password = '';
    patientForm.gender = normalizeGenderValue(
        patient.genderValue || patient.gender,
    );
    patientForm.marital_status = normalizeMaritalStatusValue(
        patient.maritalStatusValue || patient.maritalStatus,
    );
    patientForm.date_of_birth = patient.dateOfBirth ?? '';
    patientForm.city = patient.city ?? '';
    patientForm.address = patient.address ?? '';
    patientDialogVisible.value = true;
}

const updatingNoShowPatientId = ref<number | null>(null);

function togglePatientNoShowControl(
    patient: PatientCard | null,
    field: 'no_show_flagged' | 'booking_blocked',
    nextValue: boolean,
): void {
    if (!patient || updatingNoShowPatientId.value === patient.id) {
        return;
    }

    updatingNoShowPatientId.value = patient.id;
    router.patch(
        updatePatientNoShowControlsRoute(patient.id).url,
        { [field]: nextValue },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                updatingNoShowPatientId.value = null;
            },
        },
    );
}

function submitPatientForm(): void {
    if (
        !isEditingPatient.value &&
        isAddingAsDependent.value &&
        !patientForm.parent_id
    ) {
        patientForm.setError(
            'parent_id',
            'Please select a primary account holder for this dependent.',
        );

        return;
    }

    if (isEditingPatient.value && editingPatientId.value) {
        patientForm.patch(
            PatientController.update(editingPatientId.value).url,
            {
                preserveScroll: true,
                onSuccess: () => {
                    patientDialogVisible.value = false;
                    patientForm.reset();
                },
            },
        );
    } else {
        patientForm.post(PatientController.store().url, {
            preserveScroll: true,
            onSuccess: () => {
                patientDialogVisible.value = false;
                patientForm.reset();
            },
        });
    }
}
</script>

<template>
    <div class="page-grid patients-workspace">
        <Head title="Patients Registry" />

        <!-- Teleport Primary Action into Header -->
        <Teleport v-if="canTeleportActions" to="#admin-header-actions">
            <div class="header-action-group">
                <Button
                    label="Add Patient"
                    icon="pi pi-user-plus"
                    severity="primary"
                    size="small"
                    class="flat-btn"
                    @click="openCreatePatientDialog"
                />
            </div>
        </Teleport>

        <section class="patients-split-view">
            <article
                ref="listPaneRef"
                class="page-card queue-pane patients-list-pane split-sticky-pane"
            >
                <div class="queue-toolbar">
                    <div class="queue-toolbar__top">
                        <div class="queue-toolbar__copy">
                            <h3 class="panel-title">Patients</h3>
                            <p class="panel-subtitle">
                                Select a patient to view profile, family &amp;
                                visits
                            </p>
                        </div>

                        <div class="queue-toolbar__right">
                            <Tag
                                :value="`${props.patients.total} total`"
                                severity="secondary"
                            />
                            <Button
                                v-if="!canTeleportActions"
                                label="Add Patient"
                                icon="pi pi-user-plus"
                                severity="primary"
                                size="small"
                                class="flat-btn"
                                @click="openCreatePatientDialog"
                            />
                        </div>
                    </div>

                    <div class="queue-search-row">
                        <AdminSearchInput
                            v-model="searchQuery"
                            placeholder="Search name, dependent, phone, or ID..."
                            @submit="handleSearch"
                            @clear="handleClearSearch"
                        />
                    </div>

                    <div class="patient-filter-pills">
                        <button
                            type="button"
                            class="patient-filter-pill"
                            :class="{ 'is-active': activeFilter === 'all' }"
                            @click="setPatientFilter('all')"
                        >
                            All Patients
                        </button>
                        <button
                            type="button"
                            class="patient-filter-pill"
                            :class="{
                                'is-active': activeFilter === 'dependents',
                            }"
                            @click="setPatientFilter('dependents')"
                        >
                            Dependents
                        </button>
                        <button
                            type="button"
                            class="patient-filter-pill"
                            :class="{
                                'is-active': activeFilter === 'account_holders',
                            }"
                            @click="setPatientFilter('account_holders')"
                        >
                            Account Holders
                        </button>
                        <button
                            type="button"
                            class="patient-filter-pill patient-filter-pill--balance"
                            :class="{
                                'is-active': activeFilter === 'with_balance',
                            }"
                            @click="setPatientFilter('with_balance')"
                        >
                            <span>With Balance</span>
                            <span
                                v-if="
                                    (props.balanceSummary
                                        ?.patientsWithBalance ?? 0) > 0
                                "
                                class="patient-filter-pill__count"
                            >
                                {{ props.balanceSummary?.patientsWithBalance }}
                            </span>
                        </button>
                    </div>
                </div>

                <AdminScroller
                    v-if="filteredPatients.length"
                    class="patient-directory-list"
                    content-class="split-scroll-content"
                    thumb-size="sm"
                >
                    <div
                        v-for="patient in filteredPatients"
                        :key="patient.id"
                        class="patient-directory-item"
                        :class="{
                            'is-selected': selectedPatientId === patient.id,
                        }"
                        @click="selectPatient(patient)"
                    >
                        <div class="patient-directory-item__left">
                            <Avatar
                                :label="getInitials(patient.name)"
                                shape="circle"
                                class="patient-avatar patient-avatar--list"
                            />
                            <div class="patient-directory-item__identity">
                                <div class="patient-directory-item__name-row">
                                    <span
                                        class="patient-directory-item__name"
                                        >{{ patient.name }}</span
                                    >
                                    <span
                                        v-if="patient.noShowFlagged"
                                        class="patient-red-flag-pill"
                                        title="Flagged for missed appointments"
                                    >
                                        <i
                                            class="pi pi-exclamation-triangle"
                                        ></i>
                                        Red Flag
                                    </span>
                                    <span
                                        v-if="patient.bookingBlocked"
                                        class="patient-blocked-pill"
                                        title="Online booking blocked"
                                    >
                                        <i class="pi pi-ban"></i>
                                        Blocked
                                    </span>
                                    <span
                                        v-if="patient.parent"
                                        class="patient-dependent-pill"
                                    >
                                        Dependent of {{ patient.parent.name }}
                                    </span>
                                    <button
                                        v-if="(patient.balanceDue ?? 0) > 0"
                                        type="button"
                                        class="patient-due-pill"
                                        :title="`${patient.balanceCount ?? 1} pending balance bill(s) — click to collect`"
                                        @click.stop="
                                            openPatientBalanceDialog(patient)
                                        "
                                    >
                                        <i class="pi pi-wallet"></i>
                                        <span>
                                            Due
                                            {{
                                                formatDueCurrency(
                                                    patient.balanceDue ?? 0,
                                                )
                                            }}
                                        </span>
                                    </button>
                                </div>
                                <span class="patient-directory-item__id">
                                    ID #{{ patient.id }}
                                    <template v-if="patient.phone">
                                        · {{ patient.phone }}</template
                                    >
                                </span>
                                <div
                                    v-if="patient.children?.length"
                                    class="patient-directory-dependents"
                                >
                                    <span
                                        class="patient-directory-dependents__label"
                                        >Dependents:</span
                                    >
                                    <button
                                        v-for="child in patient.children"
                                        :key="child.id"
                                        type="button"
                                        class="patient-directory-dependent-chip"
                                        @click.stop="selectFamilyMember(child)"
                                    >
                                        <i class="pi pi-user"></i>
                                        {{ child.name }}
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="patient-directory-item__right">
                            <div
                                v-if="getLatestAppointment(patient)"
                                class="patient-directory-item__visit"
                            >
                                <span class="patient-directory-item__date">
                                    {{
                                        formatShortDate(
                                            getLatestAppointment(patient)!
                                                .appointmentDate,
                                        )
                                    }}
                                </span>
                                <Tag
                                    :value="
                                        queueStatusLabel(
                                            getLatestAppointment(patient)!
                                                .queueStatus,
                                        )
                                    "
                                    :severity="
                                        queueStatusSeverity(
                                            getLatestAppointment(patient)!
                                                .queueStatus,
                                        )
                                    "
                                    class="patient-directory-item__tag"
                                />
                            </div>
                            <span
                                v-else
                                class="patient-directory-item__no-visits"
                                >No visits</span
                            >
                            <i
                                class="pi pi-chevron-right patient-directory-item__chevron"
                            ></i>
                        </div>
                    </div>
                </AdminScroller>

                <div v-else class="admin-empty-state admin-empty-state--soft">
                    <i class="pi pi-users"></i>
                    <h3>No patients found</h3>
                    <p>Try adjusting the search.</p>
                </div>

                <div
                    class="admin-pagination-container patient-pagination-container"
                >
                    <p class="patient-registry-card__summary">
                        Showing {{ filteredPatients.length }} of
                        {{ props.patients.total }}
                    </p>

                    <div
                        v-if="
                            props.patients.links &&
                            props.patients.links.length > 3
                        "
                        class="admin-pagination"
                    >
                        <button
                            v-for="link in props.patients.links"
                            :key="link.label"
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

            <div
                ref="detailPaneRef"
                class="patient-detail-stack split-detail-anchor"
            >
                <button
                    v-if="selectedPatient"
                    type="button"
                    class="split-mobile-back-btn"
                    @click="scrollToListOnMobile"
                >
                    <i class="pi pi-arrow-left"></i>
                    <span>Back to Patients</span>
                </button>
                <article
                    v-if="selectedPatient"
                    class="page-card patient-summary-card"
                >
                    <div class="patient-summary-card__top">
                        <div class="patient-summary-card__identity">
                            <Avatar
                                :label="getInitials(selectedPatient.name)"
                                shape="circle"
                                class="patient-avatar patient-avatar--profile"
                            />

                            <div class="patient-summary-card__copy">
                                <div class="patient-summary-card__badges">
                                    <span class="admin-token-chip">
                                        ID #{{ selectedPatient.id }}
                                    </span>
                                    <span
                                        v-if="selectedPatient.noShowFlagged"
                                        class="patient-red-flag-pill"
                                    >
                                        <i
                                            class="pi pi-exclamation-triangle"
                                        ></i>
                                        Red Flag
                                    </span>
                                    <span
                                        v-if="selectedPatient.bookingBlocked"
                                        class="patient-blocked-pill"
                                    >
                                        <i class="pi pi-ban"></i>
                                        Online Blocked
                                    </span>
                                    <span
                                        v-if="
                                            (selectedPatient.missedAppointmentsCount ??
                                                0) > 0
                                        "
                                        class="patient-missed-count-pill"
                                    >
                                        {{
                                            selectedPatient.missedAppointmentsCount
                                        }}x Missed
                                    </span>
                                    <Tag
                                        v-if="selectedPatient.children?.length"
                                        value="Account holder"
                                        severity="success"
                                    />
                                    <Tag
                                        v-else-if="selectedPatient.parent"
                                        value="Dependent"
                                        severity="info"
                                    />
                                    <Tag
                                        v-if="
                                            getLatestAppointment(
                                                selectedPatient,
                                            )
                                        "
                                        :value="
                                            queueStatusLabel(
                                                getLatestAppointment(
                                                    selectedPatient,
                                                )!.queueStatus,
                                            )
                                        "
                                        :severity="
                                            queueStatusSeverity(
                                                getLatestAppointment(
                                                    selectedPatient,
                                                )!.queueStatus,
                                            )
                                        "
                                    />
                                </div>
                                <h2 class="patient-summary-card__name">
                                    {{ selectedPatient.name }}
                                </h2>
                                <div class="patient-summary-submeta">
                                    <span v-if="selectedPatient.age !== null">
                                        {{ selectedPatient.age }} yrs
                                    </span>
                                    <span v-if="selectedPatient.gender">
                                        {{ selectedPatient.gender }}
                                    </span>
                                    <span v-if="selectedPatient.maritalStatus">
                                        {{ selectedPatient.maritalStatus }}
                                    </span>
                                    <span v-if="selectedPatient.phone">
                                        <i class="pi pi-phone"></i>
                                        {{ selectedPatient.phone }}
                                    </span>
                                </div>
                                <div class="patient-noshow-toggles">
                                    <label
                                        class="patient-noshow-toggle"
                                        :class="{
                                            'is-active': Boolean(
                                                selectedPatient.noShowFlagged,
                                            ),
                                        }"
                                    >
                                        <span
                                            class="patient-noshow-toggle__label"
                                        >
                                            <i class="pi pi-flag"></i>
                                            <span>Red Badge</span>
                                        </span>
                                        <ToggleSwitch
                                            :model-value="
                                                Boolean(
                                                    selectedPatient.noShowFlagged,
                                                )
                                            "
                                            :disabled="
                                                updatingNoShowPatientId ===
                                                selectedPatient.id
                                            "
                                            class="patient-danger-switch"
                                            @update:model-value="
                                                (val: boolean) =>
                                                    togglePatientNoShowControl(
                                                        selectedPatient,
                                                        'no_show_flagged',
                                                        val,
                                                    )
                                            "
                                        />
                                    </label>
                                    <label
                                        class="patient-noshow-toggle"
                                        :class="{
                                            'is-active': Boolean(
                                                selectedPatient.bookingBlocked,
                                            ),
                                        }"
                                        title="Blocks online appointments & medicine bookings for the full family account (including all linked dependents)"
                                    >
                                        <span
                                            class="patient-noshow-toggle__label"
                                        >
                                            <i class="pi pi-ban"></i>
                                            <span>
                                                Block Full Account Online
                                            </span>
                                        </span>
                                        <ToggleSwitch
                                            :model-value="
                                                Boolean(
                                                    selectedPatient.bookingBlocked,
                                                )
                                            "
                                            :disabled="
                                                updatingNoShowPatientId ===
                                                selectedPatient.id
                                            "
                                            class="patient-danger-switch"
                                            @update:model-value="
                                                (val: boolean) =>
                                                    togglePatientNoShowControl(
                                                        selectedPatient,
                                                        'booking_blocked',
                                                        val,
                                                    )
                                            "
                                        />
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div class="patient-summary-card__actions">
                            <Button
                                type="button"
                                icon="pi pi-pencil"
                                label="Edit"
                                severity="secondary"
                                outlined
                                size="small"
                                @click="openEditPatientDialog(selectedPatient)"
                            />
                            <Button
                                type="button"
                                icon="pi pi-phone"
                                label="Call"
                                outlined
                                size="small"
                                :disabled="!selectedPatient.phone"
                                @click="openPhone(selectedPatient.phone)"
                            />
                            <Button
                                type="button"
                                icon="pi pi-envelope"
                                label="Message"
                                outlined
                                size="small"
                                :disabled="!selectedPatient.email"
                                @click="openEmail(selectedPatient.email)"
                            />
                        </div>
                    </div>

                    <div
                        v-if="(selectedPatient.balanceDue ?? 0) > 0"
                        class="patient-balance-banner"
                    >
                        <div class="patient-balance-banner__info">
                            <span class="patient-balance-banner__icon">
                                <i class="pi pi-wallet"></i>
                            </span>
                            <div>
                                <div class="patient-balance-banner__title">
                                    Pending Balance:
                                    {{
                                        formatDueCurrency(
                                            selectedPatient.balanceDue ?? 0,
                                        )
                                    }}
                                </div>
                                <div class="patient-balance-banner__sub">
                                    {{ selectedPatient.balanceCount ?? 1 }}
                                    unpaid
                                    {{
                                        (selectedPatient.balanceCount ?? 1) ===
                                        1
                                            ? 'bill'
                                            : 'bills'
                                    }}
                                    across appointments, medicine bookings, and
                                    parcels
                                </div>
                            </div>
                        </div>
                        <Button
                            type="button"
                            label="Collect Balance"
                            icon="pi pi-wallet"
                            severity="warn"
                            size="small"
                            @click="openPatientBalanceDialog(selectedPatient)"
                        />
                    </div>

                    <div class="patient-info-grid">
                        <div class="patient-info-tile">
                            <span class="patient-info-tile__icon">
                                <i class="pi pi-phone"></i>
                            </span>
                            <div class="patient-info-tile__body">
                                <span class="patient-info-tile__label">
                                    Phone
                                </span>
                                <strong
                                    class="patient-info-tile__value"
                                    :class="{
                                        'is-empty': !selectedPatient.phone,
                                    }"
                                >
                                    {{
                                        selectedPatient.phone ?? 'Not provided'
                                    }}
                                </strong>
                            </div>
                        </div>

                        <div class="patient-info-tile">
                            <span class="patient-info-tile__icon">
                                <i class="pi pi-envelope"></i>
                            </span>
                            <div class="patient-info-tile__body">
                                <span class="patient-info-tile__label">
                                    Email
                                </span>
                                <strong
                                    class="patient-info-tile__value"
                                    :class="{
                                        'is-empty': !selectedPatient.email,
                                    }"
                                >
                                    {{
                                        selectedPatient.email ?? 'Not provided'
                                    }}
                                </strong>
                            </div>
                        </div>

                        <div class="patient-info-tile">
                            <span class="patient-info-tile__icon">
                                <i class="pi pi-calendar"></i>
                            </span>
                            <div class="patient-info-tile__body">
                                <span class="patient-info-tile__label">
                                    Date of Birth
                                </span>
                                <strong
                                    class="patient-info-tile__value"
                                    :class="{
                                        'is-empty':
                                            !selectedPatient.dateOfBirth,
                                    }"
                                >
                                    {{
                                        selectedPatient.dateOfBirth
                                            ? formatDate(
                                                  selectedPatient.dateOfBirth,
                                              )
                                            : 'Not provided'
                                    }}
                                    <span v-if="selectedPatient.age !== null">
                                        · {{ selectedPatient.age }}y
                                    </span>
                                </strong>
                            </div>
                        </div>

                        <div class="patient-info-tile">
                            <span class="patient-info-tile__icon">
                                <i class="pi pi-user"></i>
                            </span>
                            <div class="patient-info-tile__body">
                                <span class="patient-info-tile__label">
                                    Gender
                                </span>
                                <strong
                                    class="patient-info-tile__value"
                                    :class="{
                                        'is-empty': !selectedPatient.gender,
                                    }"
                                >
                                    {{
                                        selectedPatient.gender ?? 'Not provided'
                                    }}
                                </strong>
                            </div>
                        </div>

                        <div class="patient-info-tile">
                            <span class="patient-info-tile__icon">
                                <i class="pi pi-heart"></i>
                            </span>
                            <div class="patient-info-tile__body">
                                <span class="patient-info-tile__label">
                                    Marital Status
                                </span>
                                <strong
                                    class="patient-info-tile__value"
                                    :class="{
                                        'is-empty':
                                            !selectedPatient.maritalStatus,
                                    }"
                                >
                                    {{
                                        selectedPatient.maritalStatus ??
                                        'Not provided'
                                    }}
                                </strong>
                            </div>
                        </div>

                        <div class="patient-info-tile">
                            <span class="patient-info-tile__icon">
                                <i class="pi pi-building"></i>
                            </span>
                            <div class="patient-info-tile__body">
                                <span class="patient-info-tile__label">
                                    City
                                </span>
                                <strong
                                    class="patient-info-tile__value"
                                    :class="{
                                        'is-empty': !selectedPatient.city,
                                    }"
                                >
                                    {{ selectedPatient.city ?? 'Not provided' }}
                                </strong>
                            </div>
                        </div>

                        <div class="patient-info-tile">
                            <span class="patient-info-tile__icon">
                                <i class="pi pi-map-marker"></i>
                            </span>
                            <div class="patient-info-tile__body">
                                <span class="patient-info-tile__label">
                                    Address
                                </span>
                                <strong
                                    class="patient-info-tile__value"
                                    :class="{
                                        'is-empty': !selectedPatient.address,
                                    }"
                                >
                                    {{
                                        selectedPatient.address ??
                                        'Not provided'
                                    }}
                                </strong>
                            </div>
                        </div>
                    </div>
                </article>

                <article
                    v-if="selectedPatient"
                    class="page-card patient-family-card"
                >
                    <div class="section-card-header">
                        <div class="section-card-header__left">
                            <span class="section-card-icon">
                                <i class="pi pi-users"></i>
                            </span>
                            <div>
                                <div class="section-card-header__title-row">
                                    <h3 class="section-card-title">
                                        Family Group
                                    </h3>
                                    <Tag
                                        :value="
                                            (() => {
                                                const count =
                                                    (selectedPatient.parent
                                                        ? 1
                                                        : 0) +
                                                    (selectedPatient.children
                                                        ?.length ?? 0);

                                                return count === 0
                                                    ? 'No members'
                                                    : count === 1
                                                      ? '1 member'
                                                      : `${count} members`;
                                            })()
                                        "
                                        severity="secondary"
                                    />
                                </div>
                                <p class="section-card-subtitle">
                                    Linked account holder and dependents
                                </p>
                            </div>
                        </div>
                        <div
                            v-if="!selectedPatient.parent"
                            class="patient-block-header__actions"
                        >
                            <Button
                                type="button"
                                label="New Dependent"
                                icon="pi pi-user-plus"
                                size="small"
                                severity="primary"
                                outlined
                                @click="
                                    openCreateDependentDialog(selectedPatient)
                                "
                            />
                            <Button
                                type="button"
                                label="Link Existing"
                                icon="pi pi-link"
                                size="small"
                                severity="secondary"
                                outlined
                                @click="openJoinDialog"
                            />
                        </div>
                        <div v-else class="patient-block-header__actions">
                            <Button
                                type="button"
                                label="Change Account Holder"
                                icon="pi pi-arrow-right-arrow-left"
                                size="small"
                                severity="primary"
                                outlined
                                @click="openMoveParentDialog"
                            />
                        </div>
                    </div>

                    <div
                        v-if="
                            selectedPatient.parent ||
                            selectedPatient.children?.length
                        "
                        class="patient-family-grid"
                    >
                        <!-- Parent/Account Holder Card -->
                        <div
                            v-if="selectedPatient.parent"
                            class="patient-family-member"
                            @click="selectFamilyMember(selectedPatient.parent)"
                        >
                            <Avatar
                                :label="
                                    getInitials(selectedPatient.parent.name)
                                "
                                class="patient-avatar patient-avatar--table"
                            />
                            <div class="patient-family-member__copy">
                                <div class="patient-family-member__title-row">
                                    <strong class="patient-family-member__name">
                                        {{ selectedPatient.parent.name }}
                                    </strong>
                                    <span class="patient-family-member__id">
                                        #{{ selectedPatient.parent.id }}
                                    </span>
                                    <Tag
                                        value="Account holder"
                                        severity="info"
                                        outlined
                                        class="patient-family-tag"
                                    />
                                </div>
                                <div class="patient-family-member__meta">
                                    <i class="pi pi-envelope"></i>
                                    {{
                                        selectedPatient.parent.email ??
                                        'No email'
                                    }}
                                </div>
                                <div
                                    v-if="selectedPatient.parent.phone"
                                    class="patient-family-member__meta"
                                >
                                    <i class="pi pi-phone"></i>
                                    {{ selectedPatient.parent.phone }}
                                </div>
                            </div>
                            <Button
                                icon="pi pi-user-minus"
                                severity="danger"
                                text
                                rounded
                                size="small"
                                class="patient-family-member__unlink-btn"
                                title="Unlink parent"
                                @click.stop="unlinkAccount(selectedPatient)"
                            />
                        </div>

                        <!-- Children/Dependents Cards -->
                        <div
                            v-for="child in selectedPatient.children"
                            :key="child.id"
                            class="patient-family-member"
                            @click="selectFamilyMember(child)"
                        >
                            <Avatar
                                :label="getInitials(child.name)"
                                class="patient-avatar patient-avatar--table"
                            />
                            <div class="patient-family-member__copy">
                                <div class="patient-family-member__title-row">
                                    <strong class="patient-family-member__name">
                                        {{ child.name }}
                                    </strong>
                                    <span class="patient-family-member__id">
                                        #{{ child.id }}
                                    </span>
                                    <Tag
                                        value="Dependent"
                                        severity="success"
                                        outlined
                                        class="patient-family-tag"
                                    />
                                    <Tag
                                        v-if="child.maritalStatus"
                                        :value="child.maritalStatus"
                                        severity="secondary"
                                        outlined
                                        class="patient-family-tag"
                                    />
                                </div>
                                <div class="patient-family-member__meta">
                                    <i class="pi pi-envelope"></i>
                                    {{ child.email ?? 'No email' }}
                                </div>
                                <div
                                    v-if="child.phone"
                                    class="patient-family-member__meta"
                                >
                                    <i class="pi pi-phone"></i>
                                    {{ child.phone }}
                                </div>
                            </div>
                            <Button
                                icon="pi pi-user-minus"
                                severity="danger"
                                text
                                rounded
                                size="small"
                                class="patient-family-member__unlink-btn"
                                title="Unlink dependent"
                                @click.stop="unlinkAccount(child)"
                            />
                        </div>
                    </div>

                    <div
                        v-else
                        class="admin-empty-state admin-empty-state--soft patient-family-empty"
                    >
                        <i class="pi pi-users"></i>
                        <h3>No family members linked</h3>
                        <p>
                            This patient does not have any dependents attached
                            yet.
                        </p>
                    </div>
                </article>

                <article
                    v-if="selectedPatient"
                    class="page-card patient-appointments-card"
                >
                    <div class="section-card-header section-card-header--table">
                        <div class="section-card-header__left">
                            <span class="section-card-icon">
                                <i class="pi pi-calendar"></i>
                            </span>
                            <div>
                                <h3 class="section-card-title">Appointments</h3>
                                <p class="section-card-subtitle">
                                    Click any row to inspect the full clinical
                                    case
                                </p>
                            </div>
                        </div>

                        <Tag
                            :value="`${selectedPatient.appointments.length} total`"
                            severity="secondary"
                        />
                    </div>

                    <DataTable
                        v-if="selectedPatient.appointments.length"
                        :value="selectedPatient.appointments"
                        class="patient-appointments-table"
                        row-hover
                        striped-rows
                        responsive-layout="scroll"
                        @row-click="(e) => openDetails(e.data)"
                    >
                        <Column
                            header="Token"
                            style="width: 7rem; min-width: 7rem"
                        >
                            <template #body="{ data }">
                                <div class="admin-token-chip">
                                    T-{{
                                        formatToken(data.appointmentSequence)
                                    }}
                                </div>
                            </template>
                        </Column>
                        <Column
                            header="Date"
                            style="width: 10rem; min-width: 10rem"
                        >
                            <template #body="{ data }">
                                <div class="appointment-date-cell">
                                    <i class="pi pi-calendar"></i>
                                    <span>{{
                                        formatShortDate(data.appointmentDate)
                                    }}</span>
                                </div>
                            </template>
                        </Column>
                        <Column
                            header="Session / Type"
                            style="min-width: 13rem"
                        >
                            <template #body="{ data }">
                                <div
                                    class="admin-session-badge"
                                    :class="`admin-session-badge--${data.session.toLowerCase()}`"
                                >
                                    <i
                                        :class="
                                            data.session.toLowerCase() ===
                                            'morning'
                                                ? 'pi pi-sun'
                                                : 'pi pi-moon'
                                        "
                                    ></i>
                                    <span>{{ data.session }}</span>
                                </div>
                                <div class="patient-muted-copy">
                                    {{ data.appointmentType }}
                                </div>
                            </template>
                        </Column>
                        <Column
                            header="Status"
                            style="width: 8.5rem; min-width: 8.5rem"
                        >
                            <template #body="{ data }">
                                <Tag
                                    :value="queueStatusLabel(data.queueStatus)"
                                    :severity="
                                        queueStatusSeverity(data.queueStatus)
                                    "
                                    rounded
                                />
                            </template>
                        </Column>
                        <Column
                            header="Open"
                            class="text-right"
                            header-class="text-right"
                            style="width: 5rem; min-width: 5rem"
                        >
                            <template #body="{ data }">
                                <Button
                                    v-tooltip.top="'Inspect Clinical Case'"
                                    icon="pi pi-folder-open"
                                    severity="secondary"
                                    text
                                    rounded
                                    size="small"
                                    @click.stop="openDetails(data)"
                                />
                            </template>
                        </Column>
                    </DataTable>

                    <div
                        v-else
                        class="admin-empty-state admin-empty-state--soft"
                    >
                        <i class="pi pi-calendar-times"></i>
                        <h3>No appointment records</h3>
                        <p>This patient has not booked any appointments yet.</p>
                    </div>
                </article>

                <div
                    v-else
                    class="page-card admin-empty-state admin-empty-state--soft admin-selection-placeholder selection-placeholder"
                >
                    <i class="pi pi-id-card"></i>
                    <h3>No patient selected</h3>
                    <p>
                        Choose a patient from the registry to load their
                        profile, family group, and appointment history.
                    </p>
                </div>
            </div>
        </section>

        <AppointmentDetailsDialog
            v-model:visible="detailDialogVisible"
            :appointment="selectedAppointment"
            @saved="onDialogSaved"
            @balance-settled="onBalanceSettled"
        />

        <CollectBalanceDialog
            v-model:visible="balanceDialogVisible"
            :patient-id="balancePatientId"
            :patient-name="balancePatientName"
            @settled="onBalanceSettled"
        />

        <!-- Create / Edit Patient Dialog -->
        <Dialog
            v-model:visible="patientDialogVisible"
            :header="
                isEditingPatient
                    ? 'Edit Patient Profile'
                    : isAddingAsDependent
                      ? creatingDependentForParent
                          ? `Add Dependent under ${creatingDependentForParent.name}`
                          : 'Add Dependent Patient'
                      : 'Add New Patient'
            "
            modal
            dismissable-mask
            class="admin-dialog"
            :style="{ width: '36rem', maxWidth: '95vw' }"
        >
            <form
                id="admin-patient-form"
                class="dialog-form"
                autocomplete="off"
                @submit.prevent="submitPatientForm"
            >
                <!-- Patient Type Toggle (Primary vs Dependent) -->
                <div v-if="!isEditingPatient" class="patient-mode-switcher">
                    <button
                        type="button"
                        class="patient-mode-switcher__btn"
                        :class="{ 'is-active': !isAddingAsDependent }"
                        @click="setDependentMode(false)"
                    >
                        <i class="pi pi-user"></i>
                        <span>Primary Patient</span>
                    </button>
                    <button
                        type="button"
                        class="patient-mode-switcher__btn"
                        :class="{ 'is-active': isAddingAsDependent }"
                        @click="setDependentMode(true)"
                    >
                        <i class="pi pi-users"></i>
                        <span>Add as Dependent</span>
                    </button>
                </div>

                <!-- Parent Account Holder Selector when adding as Dependent -->
                <div
                    v-if="!isEditingPatient && isAddingAsDependent"
                    class="dependent-parent-box"
                >
                    <div class="field">
                        <label for="parent_patient_select" class="form-label">
                            Primary Account Holder (Parent)
                            <span class="required">*</span>
                        </label>
                        <AutoComplete
                            id="parent_patient_select"
                            v-model="selectedParentForDependent"
                            :suggestions="parentSuggestions"
                            option-label="label"
                            placeholder="Search parent by name, phone, or ID..."
                            fluid
                            :invalid="!!patientForm.errors.parent_id"
                            @complete="searchParentPatients"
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
                                        <span v-else-if="option.email">{{
                                            option.email
                                        }}</span>
                                    </div>
                                </div>
                            </template>
                        </AutoComplete>
                        <InputError :message="patientForm.errors.parent_id" />
                    </div>
                    <p class="dependent-parent-box__hint">
                        <i class="pi pi-info-circle"></i>
                        Phone number, city, address, and portal login will be
                        inherited automatically from the primary account holder.
                    </p>
                </div>

                <div
                    class="form-row"
                    :class="{ 'form-row--single': isAddingAsDependent }"
                >
                    <div class="field">
                        <label for="patient_name" class="form-label">
                            {{
                                isAddingAsDependent
                                    ? 'Dependent Full Name'
                                    : 'Full Name'
                            }}
                            <span class="required">*</span>
                        </label>
                        <InputText
                            id="patient_name"
                            v-model="patientForm.name"
                            required
                            autofocus
                            fluid
                            placeholder="e.g., Aarav Sharma"
                            :invalid="!!patientForm.errors.name"
                        />
                        <InputError :message="patientForm.errors.name" />
                    </div>

                    <div v-if="!isAddingAsDependent" class="field">
                        <label for="patient_phone" class="form-label">
                            Phone Number <span class="required">*</span>
                        </label>
                        <PhoneNumberInput
                            id="patient_phone"
                            v-model:phone="patientForm.phone"
                            v-model:country-code="patientForm.country_code"
                            v-model:calling-code="
                                patientForm.country_calling_code
                            "
                            required
                            placeholder="9876543210"
                            :invalid="
                                !!patientForm.errors.phone ||
                                !!patientForm.errors.country_calling_code
                            "
                        />
                        <InputError
                            :message="
                                patientForm.errors.phone ||
                                patientForm.errors.country_calling_code
                            "
                        />
                    </div>
                </div>

                <div class="form-row">
                    <div class="field">
                        <label for="patient_gender" class="form-label">
                            Gender
                        </label>
                        <Select
                            id="patient_gender"
                            v-model="patientForm.gender"
                            :options="genderOptions"
                            option-label="label"
                            option-value="value"
                            placeholder="Select gender"
                            show-clear
                            checkmark
                            fluid
                            :invalid="!!patientForm.errors.gender"
                        />
                        <InputError :message="patientForm.errors.gender" />
                    </div>

                    <div class="field">
                        <label for="patient_dob" class="form-label">
                            Date of Birth
                        </label>
                        <InputText
                            id="patient_dob"
                            v-model="patientForm.date_of_birth"
                            type="date"
                            fluid
                            :invalid="!!patientForm.errors.date_of_birth"
                        />
                        <InputError
                            :message="patientForm.errors.date_of_birth"
                        />
                    </div>
                </div>

                <div class="field">
                    <label for="patient_marital_status" class="form-label">
                        Marital Status
                    </label>
                    <Select
                        id="patient_marital_status"
                        v-model="patientForm.marital_status"
                        :options="maritalStatusOptions"
                        option-label="label"
                        option-value="value"
                        placeholder="Select marital status"
                        show-clear
                        checkmark
                        fluid
                        :invalid="!!patientForm.errors.marital_status"
                    />
                    <InputError :message="patientForm.errors.marital_status" />
                </div>

                <template v-if="!isAddingAsDependent">
                    <div class="form-row">
                        <div class="field">
                            <label for="patient_email" class="form-label">
                                Email Address
                                <span class="form-label__hint"
                                    >(Portal login)</span
                                >
                            </label>
                            <InputText
                                id="patient_email"
                                v-model="patientForm.email"
                                type="email"
                                autocomplete="off"
                                fluid
                                placeholder="patient@example.com"
                                :invalid="!!patientForm.errors.email"
                            />
                            <InputError :message="patientForm.errors.email" />
                        </div>

                        <div class="field">
                            <label
                                for="patient_portal_secret"
                                class="form-label"
                            >
                                Portal Password
                                <span class="form-label__hint">
                                    {{
                                        isEditingPatient
                                            ? '(Blank to keep)'
                                            : '(Optional)'
                                    }}
                                </span>
                            </label>
                            <PasswordInput
                                input-id="patient_portal_secret"
                                v-model="patientForm.password"
                                disable-autofill
                                placeholder="••••••••"
                                :invalid="!!patientForm.errors.password"
                            />
                            <InputError
                                :message="patientForm.errors.password"
                            />
                        </div>
                    </div>

                    <div class="field">
                        <label for="patient_city" class="form-label">
                            City <span class="required">*</span>
                        </label>
                        <InputText
                            id="patient_city"
                            v-model="patientForm.city"
                            required
                            fluid
                            placeholder="e.g., Toronto"
                            :invalid="!!patientForm.errors.city"
                        />
                        <InputError :message="patientForm.errors.city" />
                    </div>

                    <div class="field">
                        <label for="patient_address" class="form-label">
                            Address <span class="required">*</span>
                        </label>
                        <Textarea
                            id="patient_address"
                            v-model="patientForm.address"
                            rows="2"
                            required
                            fluid
                            placeholder="Street address, apartment, or landmark..."
                            :invalid="!!patientForm.errors.address"
                        />
                        <InputError :message="patientForm.errors.address" />
                        <p
                            v-if="
                                isEditingPatient &&
                                editingPatientDependentCount > 0
                            "
                            class="dependent-parent-box__hint"
                        >
                            <i class="pi pi-info-circle"></i>
                            Updating city or address will automatically sync to
                            {{ editingPatientDependentCount }} linked
                            {{
                                editingPatientDependentCount === 1
                                    ? 'dependent'
                                    : 'dependents'
                            }}.
                        </p>
                    </div>
                </template>

                <p v-if="!isEditingPatient" class="registration-legal-note">
                    <i class="pi pi-shield"></i>
                    <span>
                        By registering, the patient accepts the clinic's
                        <Link :href="termsRoute()">
                            Terms &amp; Conditions
                        </Link>
                        and
                        <Link :href="privacyRoute()"> Privacy Policy</Link>.
                    </span>
                </p>
            </form>

            <template #footer>
                <div class="dialog-footer">
                    <Button
                        type="button"
                        label="Cancel"
                        severity="secondary"
                        outlined
                        class="flat-btn"
                        :disabled="patientForm.processing"
                        @click="patientDialogVisible = false"
                    />
                    <Button
                        type="submit"
                        form="admin-patient-form"
                        :label="
                            isEditingPatient
                                ? 'Save Changes'
                                : isAddingAsDependent
                                  ? 'Create Dependent'
                                  : 'Create Patient'
                        "
                        icon="pi pi-check"
                        severity="primary"
                        class="flat-btn"
                        :loading="patientForm.processing"
                    />
                </div>
            </template>
        </Dialog>

        <Dialog
            v-model:visible="joinDialogVisible"
            modal
            dismissable-mask
            header="Add Dependent"
            :style="{ width: '460px', maxWidth: '95vw' }"
            class="patient-join-dialog"
        >
            <div class="join-dialog-content">
                <p class="dialog-description">
                    Link a standalone patient or move an existing sub-dependent
                    directly under
                    <strong>{{ selectedPatient?.name }}</strong
                    >'s account (no unlink required). Account holders who have
                    their own dependents cannot be linked.
                </p>

                <div class="field">
                    <label for="dependent_search" class="dialog-field-label"
                        >Select Dependent Account</label
                    >
                    <AutoComplete
                        id="dependent_search"
                        v-model="selectedDependentPatient"
                        :suggestions="dependentSuggestions"
                        option-label="label"
                        placeholder="Search by name, ID, or phone..."
                        fluid
                        @complete="searchDependents"
                    >
                        <template #option="{ option }">
                            <div class="ac-patient-option">
                                <div class="ac-patient-option__top">
                                    <div class="ac-patient-option__identity">
                                        <span class="ac-patient-option__name">{{
                                            option.name
                                        }}</span>
                                        <span class="ac-patient-option__id"
                                            >#{{ option.id }}</span
                                        >
                                    </div>
                                    <span
                                        v-if="option.has_dependents"
                                        class="ac-patient-option__badge ac-patient-option__badge--warn"
                                    >
                                        Account Holder
                                    </span>
                                    <span
                                        v-else-if="option.parent_id"
                                        class="ac-patient-option__badge ac-patient-option__badge--move"
                                    >
                                        Move Directly
                                    </span>
                                </div>
                                <div class="ac-patient-option__meta">
                                    <span v-if="option.phone">{{
                                        option.phone
                                    }}</span>
                                    <span
                                        v-if="option.parent_name"
                                        class="ac-patient-option__dep"
                                    >
                                        Dependent of {{ option.parent_name }}
                                    </span>
                                </div>
                            </div>
                        </template>
                    </AutoComplete>
                    <InputError
                        :message="joinError ?? undefined"
                        class="join-error-msg"
                    />
                </div>

                <div
                    v-if="
                        selectedDependentPatient &&
                        typeof selectedDependentPatient === 'object' &&
                        selectedDependentPatient.id
                    "
                    class="parent-details-card"
                    :class="{
                        'parent-details-card--warn': Boolean(
                            selectedDependentBlockReason,
                        ),
                    }"
                >
                    <div class="parent-details-header">
                        <i
                            :class="
                                selectedDependentBlockReason
                                    ? 'pi pi-exclamation-triangle'
                                    : 'pi pi-verified'
                            "
                        ></i>
                        <span>Selected Patient</span>
                    </div>
                    <div class="parent-details-body">
                        <div>
                            <strong>Name:</strong>
                            {{ selectedDependentPatient.name }}
                        </div>
                        <div>
                            <strong>ID:</strong> #{{
                                selectedDependentPatient.id
                            }}
                        </div>
                        <div>
                            <strong>Phone:</strong>
                            {{ selectedDependentPatient.phone || 'N/A' }}
                        </div>
                        <div>
                            <strong>Email:</strong>
                            {{ selectedDependentPatient.email || 'N/A' }}
                        </div>
                    </div>

                    <div
                        v-if="selectedDependentBlockReason"
                        class="join-transfer-notice join-transfer-notice--warn"
                    >
                        <i class="pi pi-ban"></i>
                        <span>{{ selectedDependentBlockReason }}</span>
                    </div>

                    <div
                        v-else-if="selectedDependentIsMoving"
                        class="join-transfer-notice"
                    >
                        <i class="pi pi-arrow-right-arrow-left"></i>
                        <span>
                            Currently a dependent of
                            <strong>{{
                                selectedDependentPatient.parent_name ||
                                'another account'
                            }}</strong
                            >. Will be moved directly under
                            <strong>{{ selectedPatient?.name }}</strong>
                            without unlinking first.
                        </span>
                    </div>
                </div>
            </div>

            <template #footer>
                <div class="patient-join-dialog-actions">
                    <Button
                        label="Cancel"
                        severity="secondary"
                        outlined
                        @click="joinDialogVisible = false"
                    />
                    <Button
                        :label="
                            selectedDependentIsMoving
                                ? 'Move & Link Dependent'
                                : 'Add Dependent'
                        "
                        :icon="
                            selectedDependentIsMoving
                                ? 'pi pi-arrow-right-arrow-left'
                                : 'pi pi-plus'
                        "
                        severity="primary"
                        :loading="isSubmittingJoin"
                        :disabled="
                            !selectedDependentPatient ||
                            typeof selectedDependentPatient !== 'object' ||
                            !selectedDependentPatient.id ||
                            Boolean(selectedDependentBlockReason)
                        "
                        @click="submitJoin"
                    />
                </div>
            </template>
        </Dialog>

        <!-- Direct Move Dialog for Sub-Dependents -->
        <Dialog
            v-model:visible="moveParentDialogVisible"
            modal
            dismissable-mask
            header="Change Account Holder"
            :style="{ width: '460px', maxWidth: '95vw' }"
            class="patient-join-dialog"
        >
            <div class="join-dialog-content">
                <p class="dialog-description">
                    Move <strong>{{ selectedPatient?.name }}</strong> directly
                    from
                    <strong>{{ selectedPatient?.parent?.name }}</strong
                    >'s account to another primary account holder without
                    unlinking first.
                </p>

                <div class="field">
                    <label for="new_parent_search" class="dialog-field-label"
                        >Select New Account Holder</label
                    >
                    <AutoComplete
                        id="new_parent_search"
                        v-model="selectedNewParent"
                        :suggestions="newParentSuggestions"
                        option-label="label"
                        placeholder="Search primary account holder by name, ID, or phone..."
                        fluid
                        @complete="searchNewParentHolders"
                    >
                        <template #option="{ option }">
                            <div class="ac-patient-option">
                                <div class="ac-patient-option__top">
                                    <div class="ac-patient-option__identity">
                                        <span class="ac-patient-option__name">{{
                                            option.name
                                        }}</span>
                                        <span class="ac-patient-option__id"
                                            >#{{ option.id }}</span
                                        >
                                    </div>
                                </div>
                                <div class="ac-patient-option__meta">
                                    <span v-if="option.phone">{{
                                        option.phone
                                    }}</span>
                                    <span v-else-if="option.email">{{
                                        option.email
                                    }}</span>
                                </div>
                            </div>
                        </template>
                    </AutoComplete>
                    <InputError
                        :message="moveParentError ?? undefined"
                        class="join-error-msg"
                    />
                </div>

                <div
                    v-if="
                        selectedNewParent &&
                        typeof selectedNewParent === 'object' &&
                        selectedNewParent.id
                    "
                    class="parent-details-card"
                >
                    <div class="parent-details-header">
                        <i class="pi pi-verified"></i>
                        <span>New Account Holder</span>
                    </div>
                    <div class="parent-details-body">
                        <div>
                            <strong>Name:</strong>
                            {{ selectedNewParent.name }}
                        </div>
                        <div>
                            <strong>ID:</strong> #{{ selectedNewParent.id }}
                        </div>
                        <div>
                            <strong>Phone:</strong>
                            {{ selectedNewParent.phone || 'N/A' }}
                        </div>
                        <div>
                            <strong>Email:</strong>
                            {{ selectedNewParent.email || 'N/A' }}
                        </div>
                    </div>
                </div>
            </div>

            <template #footer>
                <div class="patient-join-dialog-actions">
                    <Button
                        label="Cancel"
                        severity="secondary"
                        outlined
                        @click="moveParentDialogVisible = false"
                    />
                    <Button
                        label="Move Dependent"
                        icon="pi pi-arrow-right-arrow-left"
                        severity="primary"
                        :loading="isSubmittingMoveParent"
                        :disabled="
                            !selectedNewParent ||
                            typeof selectedNewParent !== 'object' ||
                            !selectedNewParent.id
                        "
                        @click="submitMoveParent"
                    />
                </div>
            </template>
        </Dialog>

        <Dialog
            v-model:visible="unlinkDialogVisible"
            modal
            header="Unlink Dependent Account"
            :style="{ width: '480px', maxWidth: '95vw' }"
            class="patient-join-dialog"
        >
            <form
                id="unlink-patient-form"
                class="join-dialog-content"
                @submit.prevent="submitUnlink"
            >
                <p class="dialog-description">
                    To unlink <strong>{{ unlinkingPatient?.name }}</strong> from
                    their parent account, enter their own phone number, city,
                    and address below.
                </p>

                <div class="field">
                    <label
                        for="unlink_patient_phone"
                        class="dialog-field-label"
                    >
                        Own Phone Number <span class="required">*</span>
                    </label>
                    <PhoneNumberInput
                        id="unlink_patient_phone"
                        v-model:phone="unlinkForm.phone"
                        v-model:country-code="unlinkForm.country_code"
                        v-model:calling-code="unlinkForm.country_calling_code"
                        required
                        autofocus
                        placeholder="9876543210"
                        :invalid="
                            !!unlinkForm.errors.phone ||
                            !!unlinkForm.errors.country_calling_code
                        "
                    />
                    <InputError
                        :message="
                            unlinkForm.errors.phone ||
                            unlinkForm.errors.country_calling_code
                        "
                        class="join-error-msg"
                    />
                </div>

                <div class="field">
                    <label for="unlink_patient_city" class="dialog-field-label">
                        City <span class="required">*</span>
                    </label>
                    <InputText
                        id="unlink_patient_city"
                        v-model="unlinkForm.city"
                        required
                        fluid
                        placeholder="e.g., Toronto"
                        :invalid="!!unlinkForm.errors.city"
                    />
                    <InputError
                        :message="unlinkForm.errors.city"
                        class="join-error-msg"
                    />
                </div>

                <div class="field">
                    <label
                        for="unlink_patient_address"
                        class="dialog-field-label"
                    >
                        Address <span class="required">*</span>
                    </label>
                    <Textarea
                        id="unlink_patient_address"
                        v-model="unlinkForm.address"
                        rows="2"
                        required
                        fluid
                        placeholder="Street address, apartment, or landmark..."
                        :invalid="!!unlinkForm.errors.address"
                    />
                    <InputError
                        :message="unlinkForm.errors.address"
                        class="join-error-msg"
                    />
                </div>
            </form>

            <template #footer>
                <div class="patient-join-dialog-actions">
                    <Button
                        type="button"
                        label="Cancel"
                        severity="secondary"
                        outlined
                        :disabled="unlinkForm.processing"
                        @click="unlinkDialogVisible = false"
                    />
                    <Button
                        type="submit"
                        form="unlink-patient-form"
                        label="Unlink Account"
                        icon="pi pi-user-minus"
                        severity="danger"
                        :loading="unlinkForm.processing"
                        :disabled="
                            !unlinkForm.phone.trim() ||
                            !unlinkForm.city.trim() ||
                            !unlinkForm.address.trim()
                        "
                    />
                </div>
            </template>
        </Dialog>
    </div>
</template>

<style scoped>
/* Split layout matching MedicineTracking.vue & VitalsTracking.vue */
.patients-split-view {
    display: grid;
    grid-template-columns: minmax(20rem, 0.85fr) minmax(0, 1.45fr);
    gap: 1rem;
    align-items: start;
}

@media (max-width: 1080px) {
    .patients-split-view {
        grid-template-columns: 1fr;
    }
}

/* Override global .p-button { width: 100% } from app.scss for inline actions */
.patients-workspace :deep(.p-button:not(.p-autocomplete-dropdown)) {
    width: auto;
    flex-shrink: 0;
    white-space: nowrap;
    border-radius: 6px;
}

.patients-workspace
    :deep(.p-button.p-button-icon-only:not(.p-autocomplete-dropdown)) {
    width: 2.25rem;
    height: 2.25rem;
}

.patients-list-pane,
.patient-appointments-card {
    padding: 0;
    overflow: hidden;
}

.queue-toolbar {
    padding: 1.15rem 1.25rem;
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    border-bottom: 1px solid var(--mc-line);
    background: var(--mc-glass-bg-subtle);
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

:deep(.patient-search-input) {
    padding-left: 2.35rem !important;
    width: 100%;
    border-radius: 12px;
}

.patient-directory-list {
    max-height: calc(100vh - 21rem);
    background: transparent;
}

.patient-directory-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.92rem 1.15rem;
    border-bottom: 1px solid var(--surface-border);
    border-left: 3px solid transparent;
    cursor: pointer;
    transition:
        background-color 0.15s ease,
        border-color 0.15s ease;
}

.patient-directory-item:last-child {
    border-bottom: 0;
}

.patient-directory-item:hover {
    background: var(--surface-hover);
}

.patient-directory-item.is-selected {
    background: var(--mc-brand-soft);
    border-left-color: var(--mc-brand);
}

.patient-directory-item__left {
    display: flex;
    align-items: center;
    gap: 0.8rem;
    min-width: 0;
    flex: 1 1 auto;
}

.patient-avatar {
    background: var(--primary-color) !important;
    color: var(--primary-contrast-color) !important;
    font-weight: 700;
    flex-shrink: 0;
}

.patient-avatar--list {
    width: 2.4rem !important;
    height: 2.4rem !important;
    font-size: 0.85rem;
}

.patient-avatar--table {
    width: 2.25rem !important;
    height: 2.25rem !important;
}

.patient-avatar--profile {
    width: 3rem !important;
    height: 3rem !important;
    font-size: 1rem;
}

.patient-directory-item__identity {
    display: flex;
    flex-direction: column;
    gap: 0.16rem;
    min-width: 0;
}

.patient-directory-item__name {
    font-size: 0.95rem;
    font-weight: 700;
    color: var(--text-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.patient-directory-item__id {
    font-size: 0.78rem;
    color: var(--text-secondary-color);
    font-weight: 500;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.patient-directory-item__right {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    flex-shrink: 0;
}

.patient-directory-item__visit {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 0.22rem;
}

.patient-directory-item__date {
    font-size: 0.78rem;
    font-weight: 700;
    color: var(--text-color);
}

.patient-directory-item__tag {
    font-size: 0.7rem;
    padding: 0.14rem 0.45rem;
    font-weight: 700;
}

.patient-directory-item__no-visits {
    font-size: 0.78rem;
    color: var(--text-secondary-color);
    font-style: italic;
}

.patient-directory-item__chevron {
    font-size: 0.8rem;
    color: var(--text-secondary-color);
    transition:
        transform 0.15s ease,
        color 0.15s ease;
}

.patient-directory-item:hover .patient-directory-item__chevron,
.patient-directory-item.is-selected .patient-directory-item__chevron {
    transform: translateX(2px);
    color: var(--primary-color);
}

.patient-pagination-container {
    justify-content: space-between;
    gap: 0.75rem;
    background: color-mix(
        in srgb,
        var(--surface-ground) 45%,
        var(--surface-card)
    );
}

.patient-registry-card__summary,
.patient-muted-copy {
    margin: 0;
    color: var(--text-secondary-color);
    font-size: 0.82rem;
}

/* Right Detail Stack */
.patient-detail-stack {
    display: grid;
    gap: 1rem;
    min-width: 0;
}

.patient-summary-card,
.patient-family-card {
    display: grid;
    gap: 1rem;
}

.patient-summary-card__top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
}

.patient-summary-card__identity {
    display: flex;
    align-items: center;
    gap: 0.9rem;
    min-width: 0;
}

.patient-summary-card__copy {
    display: grid;
    gap: 0.25rem;
    min-width: 0;
}

.patient-summary-card__badges {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.4rem;
}

.patient-summary-card__name {
    margin: 0;
    font-size: 1.3rem;
    font-weight: 700;
    color: var(--text-color);
    line-height: 1.2;
}

.patient-summary-submeta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.35rem 0.75rem;
    font-size: 0.83rem;
    color: var(--text-secondary-color);
}

.patient-summary-submeta span {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
}

.patient-summary-submeta i {
    font-size: 0.78rem;
    color: var(--primary-color);
}

.patient-summary-card__actions {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
    flex-shrink: 0;
}

/* 2-Column Info Grid (matching MedicineTracking clinical-grid) */
.patient-info-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.75rem;
}

@media (max-width: 640px) {
    .patient-info-grid {
        grid-template-columns: 1fr;
    }
}

.patient-info-tile {
    display: flex;
    align-items: flex-start;
    gap: 0.75rem;
    padding: 0.9rem 1.05rem;
    border-radius: var(--mc-radius-inner, 14px);
    border: 1px solid var(--mc-line);
    background: var(--mc-glass-bg-subtle);
}

.patient-info-tile__icon {
    width: 2.05rem;
    height: 2.05rem;
    border-radius: 10px;
    border: 1px solid var(--mc-line);
    background: var(--mc-surface);
    color: var(--mc-brand);
    display: grid;
    place-items: center;
    font-size: 0.85rem;
    flex-shrink: 0;
}

.patient-info-tile__body {
    display: grid;
    gap: 0.16rem;
    min-width: 0;
}

.patient-info-tile__label {
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--text-secondary-color);
}

.patient-info-tile__value {
    font-size: 0.88rem;
    font-weight: 700;
    color: var(--text-color);
    line-height: 1.35;
    word-break: break-word;
}

.patient-info-tile__value.is-empty {
    color: var(--text-secondary-color);
    font-weight: 500;
    font-style: italic;
}

/* Section Card Headers (Family Group & Appointments) */
.section-card-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.85rem;
    flex-wrap: wrap;
}

.section-card-header--table {
    padding: 1rem 1.25rem;
    border-bottom: 1px solid var(--surface-border);
    background: var(--surface-card);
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

/* Family Group Grid */
.patient-family-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.75rem;
}

@media (max-width: 768px) {
    .patient-family-grid {
        grid-template-columns: 1fr;
    }

    .patient-summary-card__top,
.patient-pagination-container {
        flex-direction: column;
        align-items: stretch;
    }
}

.patient-family-member {
    display: flex;
    align-items: flex-start;
    gap: 0.8rem;
    padding: 0.9rem 1rem;
    border: 1px solid var(--surface-border);
    background: color-mix(
        in srgb,
        var(--surface-ground) 45%,
        var(--surface-card)
    );
    border-radius: 8px;
    cursor: pointer;
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease;
}

.patient-family-member:hover {
    border-color: var(--primary-color);
    background: color-mix(
        in srgb,
        var(--primary-color) 5%,
        var(--surface-card)
    );
}

.patient-family-member__copy {
    display: grid;
    gap: 0.22rem;
    min-width: 0;
    flex: 1 1 auto;
}

.patient-family-member__name {
    color: var(--text-color);
    font-weight: 700;
}

.patient-family-member__id {
    font-size: 0.8rem;
    color: var(--text-secondary-color);
    font-weight: 600;
}

.patient-family-tag {
    font-size: 0.7rem !important;
    padding: 0.14rem 0.45rem !important;
    font-weight: 700 !important;
}

.patient-family-member__title-row {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
}

.patient-family-member__meta {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    font-size: 0.8rem;
    color: var(--text-secondary-color);
    word-break: break-word;
}

.patient-family-member__meta i {
    font-size: 0.76rem;
    color: var(--primary-color);
}

/* Appointments DataTable styling with defined light/dark-safe tokens */
.patient-appointments-table :deep(.p-datatable-thead > tr > th) {
    background: color-mix(
        in srgb,
        var(--surface-ground) 65%,
        var(--surface-card)
    );
    color: var(--text-secondary-color);
    font-weight: 700;
    font-size: 0.73rem;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    border-bottom: 1px solid var(--surface-border);
    padding: 0.8rem 1.15rem;
    white-space: nowrap;
}

.patient-appointments-table
    :deep(
        .p-datatable-thead
            > tr
            > th.text-right
            .p-datatable-column-header-content
    ) {
    justify-content: flex-end;
}

.patient-appointments-table :deep(.p-datatable-tbody > tr > td) {
    border-bottom: 1px solid var(--surface-border);
    padding: 0.85rem 1.15rem;
    vertical-align: middle;
    font-size: 0.875rem;
    color: var(--text-color);
}

.patient-appointments-table :deep(.p-datatable-tbody > tr:hover) {
    background: var(--surface-hover);
}

.appointment-date-cell {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    color: var(--text-color);
    font-weight: 600;
}

.appointment-date-cell i {
    color: var(--primary-color);
    font-size: 0.82rem;
}

.text-right {
    text-align: right;
}

.header-action-group {
    display: flex;
    align-items: center;
    gap: 0.65rem;
}

/* Modal Dialog Form Styles */
.dialog-form {
    display: flex;
    flex-direction: column;
    gap: 1.15rem;
    padding-top: 0.35rem;
}

.form-row {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 1rem;
}

@media (max-width: 600px) {
    .form-row {
        grid-template-columns: 1fr;
    }

    .header-action-group {
        width: 100%;
        flex-wrap: wrap;
    }

    .header-action-group :deep(.p-button) {
        flex: 1 1 auto;
    }

    
}

.field {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
}

.form-label {
    font-size: 0.85rem;
    font-weight: 700;
    color: var(--text-color);
}

.form-label__hint {
    font-weight: 500;
    color: var(--text-secondary-color);
    font-size: 0.78rem;
}

.required {
    color: #ef4444;
}

.dialog-footer {
    display: flex;
    justify-content: flex-end;
    gap: 0.65rem;
}

.patient-family-empty {
    min-height: 10rem !important;
    padding: 1.5rem 1rem !important;
    gap: 0.5rem;
}

.patient-family-empty i {
    font-size: 1.8rem !important;
}

.patient-family-empty h3 {
    font-size: 1rem !important;
}

.patient-family-empty p {
    font-size: 0.85rem !important;
    max-width: 20rem;
}

.patient-appointments-table :deep(.p-datatable-tbody > tr) {
    cursor: pointer;
}

.patient-family-member__copy {
    flex-grow: 1;
}

.patient-family-member__unlink-btn {
    align-self: center;
    flex-shrink: 0;
    margin-left: 0.5rem;
    width: 2.25rem !important;
    height: 2.25rem !important;
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    border-radius: 50% !important;
    color: #ef4444 !important;
    background: transparent !important;
    transition: all 0.2s ease-in-out !important;
}

.patient-family-member__unlink-btn:hover {
    background: rgba(239, 68, 68, 0.08) !important;
    color: #dc2626 !important;
    transform: scale(1.08);
}

.patient-block-header__actions {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.parent-details-card {
    padding: 1rem;
    border-radius: 10px;
    background: color-mix(
        in srgb,
        var(--primary-color) 7%,
        var(--surface-card)
    );
    border: 1px solid
        color-mix(in srgb, var(--primary-color) 24%, var(--surface-border));
    margin-top: 1rem;
}

.parent-details-card--warn {
    background: color-mix(in srgb, #f59e0b 9%, var(--surface-card));
    border-color: color-mix(in srgb, #f59e0b 34%, var(--surface-border));
}

.parent-details-card--warn .parent-details-header {
    color: #b45309;
}

:global(html.app-dark .parent-details-card--warn .parent-details-header) {
    color: #fbbf24;
}

.join-transfer-notice {
    display: flex;
    align-items: flex-start;
    gap: 0.48rem;
    margin-top: 0.75rem;
    padding: 0.58rem 0.72rem;
    border-radius: 8px;
    background: color-mix(
        in srgb,
        var(--primary-color) 10%,
        var(--surface-card)
    );
    border: 1px solid
        color-mix(in srgb, var(--primary-color) 24%, var(--surface-border));
    font-size: 0.78rem;
    line-height: 1.45;
    color: var(--text-color);
}

.join-transfer-notice i {
    margin-top: 0.12rem;
    color: var(--primary-color);
    flex-shrink: 0;
}

.join-transfer-notice--warn {
    background: color-mix(in srgb, #f59e0b 12%, var(--surface-card));
    border-color: color-mix(in srgb, #f59e0b 34%, var(--surface-border));
    color: #92400e;
}

:global(html.app-dark .join-transfer-notice--warn) {
    color: #fde68a;
}

.join-transfer-notice--warn i {
    color: #d97706;
}

:global(html.app-dark .join-transfer-notice--warn i) {
    color: #fbbf24;
}

.parent-details-header {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-weight: 700;
    color: var(--primary-color);
    margin-bottom: 0.5rem;
    font-size: 0.95rem;
}

.parent-details-body {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(10rem, 1fr));
    gap: 0.5rem;
    font-size: 0.88rem;
    color: var(--text-color);
}

.patient-join-dialog-actions {
    display: flex;
    justify-content: flex-end;
    gap: 0.75rem;
    margin-top: 1.25rem;
}

.patient-join-dialog-actions :deep(.p-button) {
    width: auto;
    white-space: nowrap;
}

.flat-btn {
    width: auto !important;
    white-space: nowrap !important;
}

.join-dialog-content {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.join-dialog-content .field {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

.dialog-description {
    font-size: 0.875rem;
    color: var(--text-secondary-color);
    line-height: 1.5;
}

.dialog-field-label {
    font-weight: 600;
    font-size: 0.875rem;
    color: var(--text-color);
}

.join-error-msg {
    margin-top: 0.25rem;
}

.join-dialog-content :deep(.p-autocomplete),
.join-dialog-content :deep(.p-autocomplete-input) {
    width: 100%;
}

.patient-filter-pills {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
    width: 100%;
}

.patient-filter-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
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
    padding: 0.35rem 0.75rem;
    border-radius: 999px;
    cursor: pointer;
    transition: all 0.15s ease;
}

.patient-filter-pill:hover {
    border-color: var(--primary-color);
    color: var(--text-color);
}

.patient-filter-pill.is-active {
    background: var(--primary-color);
    border-color: var(--primary-color);
    color: var(--primary-contrast-color);
}

.patient-filter-pill--balance {
    gap: 0.35rem;
}

.patient-filter-pill--balance:not(.is-active) {
    border-color: color-mix(in srgb, var(--p-amber-500) 40%, var(--surface-border));
    color: var(--p-amber-700);
}

:global(html.app-dark .patient-filter-pill--balance:not(.is-active)) {
    color: var(--p-amber-300);
}

.patient-filter-pill__count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.2rem;
    height: 1.2rem;
    padding: 0 0.3rem;
    border-radius: 999px;
    font-size: 0.68rem;
    font-weight: 800;
    background: color-mix(in srgb, var(--p-amber-500) 18%, transparent);
    color: var(--p-amber-700);
}

.patient-filter-pill.is-active .patient-filter-pill__count {
    background: rgba(255, 255, 255, 0.22);
    color: var(--primary-contrast-color);
}

.patient-due-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.24rem;
    padding: 0.12rem 0.48rem;
    border-radius: 999px;
    border: 1px solid color-mix(in srgb, var(--p-amber-500) 42%, transparent);
    background: color-mix(in srgb, var(--p-amber-500) 14%, transparent);
    color: var(--p-amber-700);
    font-family: inherit;
    font-size: 0.68rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.15s ease;
}

.patient-due-pill:hover {
    background: color-mix(in srgb, var(--p-amber-500) 22%, transparent);
    border-color: var(--p-amber-500);
}

.patient-due-pill i {
    font-size: 0.66rem;
}

:global(html.app-dark .patient-due-pill) {
    color: var(--p-amber-300);
}

.patient-balance-banner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.85rem;
    flex-wrap: wrap;
    padding: 0.78rem 1rem;
    border-radius: 8px;
    border: 1px solid color-mix(in srgb, var(--p-amber-500) 38%, transparent);
    background: color-mix(in srgb, var(--p-amber-500) 10%, var(--surface-card));
}

.patient-balance-banner__info {
    display: flex;
    align-items: center;
    gap: 0.7rem;
    min-width: 0;
}

.patient-balance-banner__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.1rem;
    height: 2.1rem;
    border-radius: 8px;
    background: color-mix(in srgb, var(--p-amber-500) 18%, transparent);
    color: var(--p-amber-700);
    flex-shrink: 0;
}

.patient-balance-banner__title {
    font-size: 0.9rem;
    font-weight: 700;
    color: var(--p-amber-800);
}

.patient-balance-banner__sub {
    font-size: 0.78rem;
    color: var(--text-secondary-color);
}

:global(html.app-dark .patient-balance-banner__icon),
:global(html.app-dark .patient-balance-banner__title) {
    color: var(--p-amber-300);
}

.patient-directory-item__name-row {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.35rem;
}

.patient-dependent-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.12rem 0.48rem;
    border-radius: 999px;
    font-size: 0.68rem;
    font-weight: 700;
    background: color-mix(
        in srgb,
        var(--primary-color) 10%,
        var(--surface-card)
    );
    color: var(--primary-color);
    border: 1px solid
        color-mix(in srgb, var(--primary-color) 26%, var(--surface-border));
}

.patient-directory-dependents {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.3rem;
    margin-top: 0.25rem;
}

.patient-directory-dependents__label {
    font-size: 0.68rem;
    font-weight: 700;
    color: var(--text-secondary-color);
}

.patient-directory-dependent-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.14rem 0.48rem;
    border-radius: 999px;
    font-size: 0.7rem;
    font-weight: 700;
    background: color-mix(in srgb, #10b981 10%, var(--surface-card));
    color: #059669;
    border: 1px solid color-mix(in srgb, #10b981 28%, var(--surface-border));
    cursor: pointer;
    transition: all 0.15s ease;
}

.patient-directory-dependent-chip:hover {
    background: color-mix(in srgb, #10b981 18%, var(--surface-card));
    border-color: #10b981;
}

.patient-mode-switcher {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.4rem;
    padding: 0.25rem;
    background: var(--surface-ground);
    border: 1px solid var(--surface-border);
    border-radius: 8px;
}

.patient-mode-switcher__btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    padding: 0.55rem 0.85rem;
    border-radius: 6px;
    border: none;
    background: transparent;
    color: var(--text-secondary-color);
    font-size: 0.84rem;
    font-weight: 700;
    cursor: pointer;
    font-family: inherit;
    transition: all 0.15s ease;
}

.patient-mode-switcher__btn:hover {
    color: var(--text-color);
}

.patient-mode-switcher__btn.is-active {
    background: var(--primary-color);
    color: var(--primary-contrast-color);
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.14);
}

.dependent-parent-box {
    display: grid;
    gap: 0.5rem;
    padding: 0.85rem 1rem;
    border-radius: 8px;
    border: 1px solid
        color-mix(in srgb, var(--primary-color) 28%, var(--surface-border));
    background: color-mix(
        in srgb,
        var(--primary-color) 5%,
        var(--surface-card)
    );
}

.dependent-parent-box__hint {
    margin: 0;
    display: flex;
    align-items: flex-start;
    gap: 0.4rem;
    font-size: 0.76rem;
    font-weight: 600;
    color: var(--primary-color);
    line-height: 1.4;
}

.form-row--single {
    grid-template-columns: 1fr !important;
}

.registration-legal-note {
    margin: 0;
    display: flex;
    align-items: flex-start;
    gap: 0.45rem;
    padding: 0.65rem 0.8rem;
    border-radius: 7px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    font-size: 0.78rem;
    line-height: 1.45;
    color: var(--text-secondary-color);
}

.registration-legal-note i {
    color: var(--primary-color);
    margin-top: 0.14rem;
    flex-shrink: 0;
}

.registration-legal-note a {
    color: var(--primary-color);
    font-weight: 700;
    text-decoration: underline;
    text-underline-offset: 2px;
}

.patient-red-flag-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.22rem;
    padding: 0.12rem 0.48rem;
    border-radius: 9999px;
    background: #dc2626;
    color: #ffffff;
    font-size: 0.69rem;
    font-weight: 700;
    line-height: 1.25;
    white-space: nowrap;
}

.patient-blocked-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.2rem;
    padding: 0.12rem 0.46rem;
    border-radius: 9999px;
    background: #fef2f2;
    border: 1px solid #fca5a5;
    color: #991b1b;
    font-size: 0.69rem;
    font-weight: 700;
    line-height: 1.25;
    white-space: nowrap;
}

.patient-missed-count-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.12rem 0.46rem;
    border-radius: 9999px;
    background: #fef3c7;
    color: #92400e;
    font-size: 0.69rem;
    font-weight: 700;
    line-height: 1.25;
    white-space: nowrap;
}

.patient-noshow-toggles {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.55rem;
    margin-top: 0.55rem;
}

.patient-noshow-toggle {
    display: inline-flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.65rem;
    padding: 0.34rem 0.52rem 0.34rem 0.68rem;
    border-radius: 8px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    font-size: 0.77rem;
    font-weight: 700;
    line-height: 1;
    color: var(--text-color);
    cursor: pointer;
    user-select: none;
    white-space: nowrap;
    transition:
        border-color 0.16s ease,
        background-color 0.16s ease,
        color 0.16s ease;
}

.patient-noshow-toggle:hover {
    border-color: color-mix(in srgb, var(--primary-color) 40%, var(--surface-border));
}

.patient-noshow-toggle.is-active {
    border-color: rgba(220, 38, 38, 0.36);
    background: color-mix(in srgb, #dc2626 7%, var(--surface-card));
    color: #b91c1c;
}

.patient-noshow-toggle__label {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    line-height: 1.2;
}

.patient-noshow-toggle__label i {
    font-size: 0.72rem;
    color: var(--text-secondary-color);
}

.patient-noshow-toggle.is-active .patient-noshow-toggle__label i {
    color: #dc2626;
}

.patient-danger-switch {
    display: inline-flex !important;
    align-items: center;
    flex-shrink: 0;
    width: 2.35rem !important;
    height: 1.32rem !important;
}

.patient-danger-switch :deep(.p-toggleswitch-slider) {
    border-radius: 999px;
}

.patient-danger-switch :deep(.p-toggleswitch-handle) {
    width: 0.92rem !important;
    height: 0.92rem !important;
    margin-block-start: -0.46rem !important;
    inset-inline-start: 0.2rem !important;
}

.patient-danger-switch.p-toggleswitch-checked :deep(.p-toggleswitch-slider) {
    background: #dc2626 !important;
    border-color: #dc2626 !important;
}

.patient-danger-switch.p-toggleswitch-checked :deep(.p-toggleswitch-handle) {
    inset-inline-start: calc(2.35rem - 0.92rem - 0.2rem) !important;
    background: #ffffff !important;
}

/* AOM Clinic preserved selectors */
.patient-list-toolbar .admin-search {
    width: 100%;
    display: flex;
    gap: 0.5rem;
    flex-wrap: nowrap;
}

.patient-list-toolbar .admin-search__input {
    flex: 1;
    width: auto;
}

.patient-search-wrapper {
    position: relative;
    display: flex;
    align-items: center;
    flex: 1 1 auto;
    min-width: 0;
}

.patient-search-icon {
    position: absolute;
    left: 0.85rem;
    top: 50%;
    transform: translateY(-50%);
    color: var(--mc-ink-3, var(--text-secondary-color));
    font-size: 0.85rem;
    z-index: 1;
    pointer-events: none;
}

@media (max-width: 640px) {
    .patient-list-toolbar .admin-search {
        flex-wrap: wrap;
    }
}
</style>
