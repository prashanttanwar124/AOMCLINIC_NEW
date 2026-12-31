<script setup lang="ts">
import Avatar from 'primevue/avatar';
import Button from 'primevue/button';
import DatePicker from 'primevue/datepicker';
import Dialog from 'primevue/dialog';
import Divider from 'primevue/divider';
import InputNumber from 'primevue/inputnumber';
import InputText from 'primevue/inputtext';
import Textarea from 'primevue/textarea';
import { useToast } from 'primevue/usetoast';
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { update as updateAction } from '@/actions/App/Http/Controllers/Admin/CurrentAppointmentController';
import AdminScroller from '@/components/AdminScroller.vue';
import AdminSearchInput from '@/components/AdminSearchInput.vue';
import AppointmentRubricChartTab from '@/components/AppointmentRubricChartTab.vue';
import CollectBalanceDialog from '@/components/CollectBalanceDialog.vue';
import type { MedicineSearchOption } from '@/components/MedicineSelector.vue';
import MedicineSelector from '@/components/MedicineSelector.vue';
import http, { extractErrors, pushToast } from '@/lib/http';
import { formatMedicineDisplayLabel } from '@/lib/medicineFormat';
import {
    details as appointmentDetailsRoute,
    receipt,
} from '@/routes/admin/appointments';
import { medicineHistory as medicineHistoryRoute } from '@/routes/admin/patients';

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
    follow_up_reminder_blocked?: boolean;
    days_prescription: number | null;
    amount: string | null;
    medicines: any[] | null;
    temperature?: string | null;
    weight?: string | null;
    blood_pressure?: string | null;
    pulse_rate?: string | null;
    spo2?: string | null;
    medical_history?: string[] | null;
    medical_history_other?: string | null;
    notes?: string | null;
};

type AppointmentHistoryItem = {
    id: number;
    appointmentDate: string;
    appointmentDateLabel: string;
    appointmentType: string;
    session: string;
    status: string;
    rubricChartsCount?: number;
    editable: EditableAppointment;
};

type MedicineHistoryItem = {
    id: string;
    label: string;
    medicine_id?: string;
    category_id?: string;
    size_id?: string;
};

type MedicineHistoryEntry = {
    key: string;
    source: 'appointment' | 'medicine_booking' | 'parcel';
    sourceId: number;
    date: string | null;
    dateLabel: string;
    badge: string;
    status: string;
    appointmentNumber: string | null;
    medicines: MedicineHistoryItem[];
    daysPrescription: number | null;
    instructions: string | null;
    diagnosis: string | null;
    chiefComplaint?: string | null;
    complaints: string | null;
    treatment: string | null;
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
    paidAmount?: number;
    balanceDue?: number;
    paymentType?: string | null;
    paymentStatus?: string | null;
    patientBalanceDue?: number;
    patientBalanceCount?: number;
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

type EditableKey = keyof EditableAppointment;

const props = defineProps<{
    visible: boolean;
    appointment: AppointmentCard | null;
    saveToCurrentAppointment?: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:visible', val: boolean): void;
    (e: 'saved', appointmentId: number): void;
    (e: 'balance-settled'): void;
}>();

const balanceDialogVisible = ref(false);
const loadedAppointment = ref<AppointmentCard | null>(null);
const detailsLoading = ref(false);
const detailsError = ref<string | null>(null);
let detailsRequestToken = 0;

const activeAppointment = computed<AppointmentCard | null>(() => {
    if (!props.appointment) {
        return null;
    }

    if (loadedAppointment.value?.id === props.appointment.id) {
        return loadedAppointment.value;
    }

    return props.appointment;
});

const isDetailsReady = computed<boolean>(() => {
    const current = activeAppointment.value;

    if (!current) {
        return false;
    }

    return Boolean(current.editable && Array.isArray(current.history));
});

const effectiveDueAmount = computed<number>(() =>
    Math.max(
        Number(activeAppointment.value?.patientBalanceDue ?? 0),
        Number(activeAppointment.value?.balanceDue ?? 0),
    ),
);

function formatDueCurrency(amount: number): string {
    return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency: 'INR',
        maximumFractionDigits: amount % 1 === 0 ? 0 : 2,
    }).format(amount);
}

function onBalanceSettled(): void {
    if (props.visible && props.appointment?.id) {
        void fetchAppointmentDetails(props.appointment.id);
    }

    emit('balance-settled');
}

const dialogVisible = computed({
    get: () => props.visible,
    set: (val) => emit('update:visible', val),
});

type FieldType =
    | 'text'
    | 'textarea'
    | 'date'
    | 'number'
    | 'currency'
    | 'chips'
    | 'medical-history';

const MEDICAL_HISTORY_OPTIONS = [
    'Hypertension',
    'Diabetes mellitus',
    'Rheumatism/Arthritis',
    'IBS',
    'Gastric/Acidity',
    'Cholesterol',
    'Kidney disease',
    'Liver disease',
    'Prostate',
    'Gout',
    'Paralysis',
    'Thyroid',
    'Piles/Fissure/Fistula',
    'Skin allergy',
    'Lungs disease',
    'PCOD/Hormonal disorder',
    'Others',
] as const;

type FormField = {
    key: EditableKey;
    label: string;
    type: FieldType;
    wide?: boolean;
    placeholder?: string;
};

type FormSection = {
    title: string;
    icon: string;
    kind?: 'form' | 'rubric-chart';
    fields: FormField[];
};

const FORM_SECTIONS: FormSection[] = [
    {
        title: 'Consultation',
        icon: 'pi pi-comment',
        fields: [
            {
                key: 'purpose_of_appointment',
                label: 'Purpose of Appointment',
                type: 'textarea',
                wide: true,
            },
        ],
    },
    {
        title: 'Vitals & Basic Info',
        icon: 'pi pi-heart',
        fields: [
            { key: 'temperature', label: 'Temperature (°F)', type: 'text' },
            { key: 'weight', label: 'Weight (kg)', type: 'text' },
            {
                key: 'blood_pressure',
                label: 'Blood Pressure (mmHg)',
                type: 'text',
            },
            {
                key: 'pulse_rate',
                label: 'Heart / Pulse Rate (bpm)',
                type: 'text',
            },
            { key: 'spo2', label: 'Oxygen Level (SpO2 %)', type: 'text' },
            {
                key: 'medical_history',
                label: 'Medical History (Quick Checklist)',
                type: 'medical-history',
                wide: true,
            },
            {
                key: 'notes',
                label: 'Vitals / Basic Info Notes',
                type: 'textarea',
                wide: true,
            },
        ],
    },
    {
        title: 'Complaint & History',
        icon: 'pi pi-info-circle',
        fields: [
            {
                key: 'chief_complaint',
                label: 'Chief Complaint',
                type: 'textarea',
                wide: true,
            },
            {
                key: 'present_complaint',
                label: 'Presenting Complaint',
                type: 'textarea',
                wide: true,
            },
            {
                key: 'associated_complaint',
                label: 'Associated Complaint',
                type: 'textarea',
                wide: true,
            },
            {
                key: 'past_history',
                label: 'Past History',
                type: 'textarea',
                wide: true,
            },
            {
                key: 'family_history_father_side',
                label: 'Family History Father Side',
                type: 'text',
            },
            {
                key: 'family_history_mother_side',
                label: 'Family History Mother Side',
                type: 'text',
            },
            {
                key: 'history_of_vaccination',
                label: 'Vaccination History',
                type: 'textarea',
                wide: true,
            },
        ],
    },
    {
        title: 'Personal History',
        icon: 'pi pi-user',
        fields: [
            { key: 'addiction', label: 'Addiction', type: 'text' },
            { key: 'diet', label: 'Diet', type: 'text' },
            { key: 'occupation', label: 'Occupation', type: 'text' },
            {
                key: 'number_of_children',
                label: 'Number of Children',
                type: 'text',
            },
        ],
    },
    {
        title: 'Medical History',
        icon: 'pi pi-heart',
        fields: [
            {
                key: 'medicine_taking',
                label: 'Medicine Taking Regularly / Past Any Illness',
                type: 'textarea',
                wide: true,
            },
        ],
    },
    {
        title: 'General Information',
        icon: 'pi pi-list',
        fields: [
            { key: 'appetite', label: 'Appetite', type: 'text' },
            { key: 'thirst', label: 'Thirst', type: 'text' },
            { key: 'sleep', label: 'Sleep', type: 'text' },
            { key: 'urine', label: 'Urination', type: 'text' },
            { key: 'stool', label: 'Bowel Movements', type: 'text' },
        ],
    },
    {
        title: 'Mind State',
        icon: 'pi pi-cog',
        fields: [
            {
                key: 'as_a_person',
                label: 'As a Person',
                type: 'textarea',
                wide: true,
            },
            {
                key: 'nature_of_person',
                label: 'Nature of Person',
                type: 'text',
            },
            { key: 'anxiety', label: 'Anxiety', type: 'text' },
            { key: 'fear', label: 'Fear', type: 'text' },
            { key: 'nature', label: 'General Nature', type: 'text' },
            { key: 'dreams', label: 'Dreams', type: 'textarea', wide: true },
            { key: 'desire', label: 'Desires', type: 'text' },
            { key: 'craving', label: 'Cravings', type: 'text' },
        ],
    },
    {
        title: 'Examination & Plan',
        icon: 'pi pi-file-edit',
        fields: [
            {
                key: 'pysical_examination',
                label: 'Physical Examination',
                type: 'textarea',
                wide: true,
            },
            {
                key: 'diagnosis',
                label: 'Diagnosis Notes',
                type: 'textarea',
                wide: true,
            },
            {
                key: 'medicines',
                label: 'Prescribed Medicines (Multiple)',
                type: 'chips',
                wide: true,
            },
            {
                key: 'medication_instructions',
                label: 'Medication Instructions',
                type: 'textarea',
                wide: true,
            },
            {
                key: 'staff_notes',
                label: 'Doctor Note (for Medicine Tracking)',
                type: 'textarea',
                wide: true,
                placeholder:
                    'Internal note for Medicine Tracking / Pharmacy (not shown to patient)...',
            },
            {
                key: 'days_prescription',
                label: 'Prescription Days',
                type: 'number',
            },
            { key: 'follow_up_day', label: 'Follow-up Date', type: 'date' },
            {
                key: 'amount',
                label: 'Fee / Amount',
                type: 'currency',
            },
        ],
    },
    {
        title: 'Rubric Chart',
        icon: 'pi pi-images',
        kind: 'rubric-chart',
        fields: [
            {
                key: 'treatment',
                label: 'Rubric Chart Data',
                type: 'textarea',
                wide: true,
            },
        ],
    },
];

function emptyEditable(): EditableAppointment {
    return {
        purpose_of_appointment: '',
        chief_complaint: '',
        present_complaint: '',
        associated_complaint: '',
        past_history: '',
        family_history_father_side: '',
        family_history_mother_side: '',
        history_of_vaccination: '',
        addiction: '',
        diet: '',
        occupation: '',
        number_of_children: '',
        medicine_taking: '',
        appetite: '',
        thirst: '',
        sleep: '',
        urine: '',
        stool: '',
        pysical_examination: '',
        as_a_person: '',
        nature_of_person: '',
        anxiety: '',
        fear: '',
        nature: '',
        dreams: '',
        desire: '',
        craving: '',
        diagnosis: '',
        treatment: '',
        medication_instructions: '',
        staff_notes: '',
        follow_up_day: null,
        follow_up_reminder_blocked: false,
        days_prescription: null,
        amount: '',
        medicines: [],
        temperature: '',
        weight: '',
        blood_pressure: '',
        pulse_rate: '',
        spo2: '',
        medical_history: [],
        medical_history_other: '',
        notes: '',
    };
}

const toast = useToast();

const EDITABLE_KEYS = Object.keys(emptyEditable()) as EditableKey[];

const REQUIRED_FIELD_KEYS = new Set<EditableKey>([
    'chief_complaint',
    'present_complaint',
    'medicines',
    'medication_instructions',
    'amount',
    'treatment',
]);

const VITAL_KEYS = [
    'temperature',
    'weight',
    'blood_pressure',
    'pulse_rate',
    'spo2',
] as const;

type VitalKey = (typeof VITAL_KEYS)[number];
type VitalFields = Pick<EditableAppointment, VitalKey>;

const VITAL_KEY_SET = new Set<EditableKey>(VITAL_KEYS);

function extractVitals(
    source: Partial<EditableAppointment> | null | undefined,
): VitalFields {
    return {
        temperature: source?.temperature ?? '',
        weight: source?.weight ?? '',
        blood_pressure: source?.blood_pressure ?? '',
        pulse_rate: source?.pulse_rate ?? '',
        spo2: source?.spo2 ?? '',
    };
}

function cloneEditableValue(
    key: EditableKey,
    value: EditableAppointment[EditableKey],
): EditableAppointment[EditableKey] {
    if (key === 'medical_history') {
        return Array.isArray(value) ? [...value] : [];
    }

    if (key === 'medicines') {
        return Array.isArray(value)
            ? value.map((item) =>
                  typeof item === 'object' && item !== null
                      ? { ...item }
                      : item,
              )
            : [];
    }

    return value;
}

function isEditableValueEqual(
    key: EditableKey,
    left: EditableAppointment[EditableKey],
    right: EditableAppointment[EditableKey],
): boolean {
    if (key === 'medicines' || key === 'medical_history') {
        const leftArr = Array.isArray(left) ? left : [];
        const rightArr = Array.isArray(right) ? right : [];

        return (
            leftArr.length === rightArr.length &&
            JSON.stringify(leftArr) === JSON.stringify(rightArr)
        );
    }

    if (key === 'amount') {
        return (
            parseAmountValue(left as string | number | null | undefined) ===
            parseAmountValue(right as string | number | null | undefined)
        );
    }

    return left === right;
}

const form = reactive<
    EditableAppointment & {
        errors: Record<string, string>;
        processing: boolean;
    }
>({
    ...emptyEditable(),
    errors: {},
    processing: false,
});

let formDefaults: EditableAppointment = emptyEditable();
const currentAppointmentVitals = ref<VitalFields>(extractVitals(null));
const currentVitalsBaseline = ref<VitalFields>(extractVitals(null));
const loadedVitalsAppointmentId = ref<number | null>(null);

type EditableVitalExtras = {
    medical_history: string[];
    medical_history_other: string;
    notes: string;
};

function extractVitalExtras(
    source: Partial<EditableAppointment> | null | undefined,
): EditableVitalExtras {
    return {
        medical_history: Array.isArray(source?.medical_history)
            ? [...source.medical_history]
            : [],
        medical_history_other: source?.medical_history_other ?? '',
        notes: source?.notes ?? '',
    };
}

const currentVitalExtras = ref<EditableVitalExtras>(extractVitalExtras(null));
const hasEditedVitalExtras = ref(false);

function syncEditedVitalExtras(): void {
    if (!props.saveToCurrentAppointment) {
        return;
    }

    hasEditedVitalExtras.value = true;
    currentVitalExtras.value = extractVitalExtras(form);
}

function parseAmountValue(
    value: string | number | null | undefined,
): number | null {
    if (value === null || value === undefined || value === '') {
        return null;
    }

    const parsed = Number(value);

    return Number.isFinite(parsed) ? parsed : null;
}

const isDirty = computed(() =>
    EDITABLE_KEYS.some((key) => {
        const currentValue =
            isViewingPastVisitForCurrent.value && VITAL_KEY_SET.has(key)
                ? currentAppointmentVitals.value[key as VitalKey]
                : form[key];

        return !isEditableValueEqual(key, currentValue, formDefaults[key]);
    }),
);

function isVitalFieldReadOnly(key: EditableKey): boolean {
    return isViewingPastVisitForCurrent.value && VITAL_KEY_SET.has(key);
}

function isMedicalHistoryChecked(condition: string): boolean {
    return Array.isArray(form.medical_history)
        ? form.medical_history.includes(condition)
        : false;
}

function toggleMedicalHistoryCondition(condition: string): void {
    if (isVitalFieldReadOnly('medical_history')) {
        return;
    }

    const current = Array.isArray(form.medical_history)
        ? [...form.medical_history]
        : [];

    if (current.includes(condition)) {
        form.medical_history = current.filter((item) => item !== condition);

        if (condition === 'Others') {
            form.medical_history_other = '';
        }
    } else {
        form.medical_history = [...current, condition];
    }

    clearFieldError('medical_history');
    syncEditedVitalExtras();
}

function formData(): EditableAppointment {
    const base = Object.fromEntries(
        EDITABLE_KEYS.map((key) => [key, form[key]]),
    ) as EditableAppointment;

    if (isViewingPastVisitForCurrent.value) {
        return {
            ...base,
            ...extractVitals(currentAppointmentVitals.value),
        };
    }

    return base;
}

const activeFormSectionIndex = ref(0);
const activeFormSection = computed<FormSection>(
    () => FORM_SECTIONS[activeFormSectionIndex.value] ?? FORM_SECTIONS[0],
);
const formScrollerRef = ref<InstanceType<typeof AdminScroller> | null>(null);
const historyScrollerRef = ref<InstanceType<typeof AdminScroller> | null>(null);

function selectFormSection(index: number): void {
    activeFormSectionIndex.value = index;
    formScrollerRef.value?.scrollToTop(false);
    void nextTick(() => {
        formScrollerRef.value?.update();
    });
}

function fieldError(key: EditableKey): string | undefined {
    if (form.errors[key]) {
        return form.errors[key];
    }

    if (key === 'medicines') {
        const nestedKey = Object.keys(form.errors).find((errorKey) =>
            errorKey.startsWith('medicines.'),
        );

        if (nestedKey) {
            return form.errors[nestedKey];
        }
    }

    return undefined;
}

function clearFieldError(key: EditableKey): void {
    if (form.errors[key]) {
        delete form.errors[key];
    }

    if (key === 'medicines') {
        for (const errorKey of Object.keys(form.errors)) {
            if (errorKey.startsWith('medicines.')) {
                delete form.errors[errorKey];
            }
        }
    }
}

function sectionErrorCount(section: FormSection): number {
    return section.fields.filter((field) => Boolean(fieldError(field.key)))
        .length;
}

function sectionHasError(section: FormSection): boolean {
    return sectionErrorCount(section) > 0;
}

const totalErrorCount = computed(() =>
    FORM_SECTIONS.reduce((sum, section) => sum + sectionErrorCount(section), 0),
);

const errorSectionCount = computed(
    () => FORM_SECTIONS.filter((section) => sectionHasError(section)).length,
);

function sectionHasData(section: FormSection): boolean {
    if (section.kind === 'rubric-chart' && activeRubricChartsCount.value > 0) {
        return true;
    }

    return section.fields.some((field) => {
        const val = form[field.key];

        if (Array.isArray(val)) {
            return val.length > 0;
        }

        return val !== null && val !== undefined && val !== '' && val !== 0;
    });
}

function parseDate(value: string): Date {
    const [year, month, day] = value.split('-').map(Number);

    return new Date(year, month - 1, day);
}

function toDateString(date: Date): string {
    const year = date.getFullYear();
    const month = `${date.getMonth() + 1}`.padStart(2, '0');
    const day = `${date.getDate()}`.padStart(2, '0');

    return `${year}-${month}-${day}`;
}

const todayIso = toDateString(new Date());

const sortedHistory = computed<AppointmentHistoryItem[]>(() => {
    const history = activeAppointment.value?.history ?? [];
    const currentId = activeAppointment.value?.id;

    return [...history].sort((a, b) => {
        const aIsToday = a.appointmentDate === todayIso ? 1 : 0;
        const bIsToday = b.appointmentDate === todayIso ? 1 : 0;

        if (aIsToday !== bIsToday) {
            return bIsToday - aIsToday;
        }

        const aIsCurrent = a.id === currentId ? 1 : 0;
        const bIsCurrent = b.id === currentId ? 1 : 0;

        if (aIsCurrent !== bIsCurrent) {
            return bIsCurrent - aIsCurrent;
        }

        const dateCmp = (b.appointmentDate ?? '').localeCompare(
            a.appointmentDate ?? '',
        );

        if (dateCmp !== 0) {
            return dateCmp;
        }

        return b.id - a.id;
    });
});

const activeHistoryAppointmentId = ref<number | null>(null);

const activeHistoryAppointment = computed<AppointmentHistoryItem | null>(() => {
    if (!activeAppointment.value) {
        return null;
    }

    return (
        activeAppointment.value.history?.find(
            (h) => h.id === activeHistoryAppointmentId.value,
        ) ?? null
    );
});

const isViewingPastVisitForCurrent = computed<boolean>(() =>
    Boolean(
        props.saveToCurrentAppointment &&
            activeAppointment.value &&
            activeHistoryAppointmentId.value &&
            activeHistoryAppointmentId.value !== activeAppointment.value.id,
    ),
);

const currentAppointmentVitalsSummary = computed<string[]>(() => {
    if (!isViewingPastVisitForCurrent.value) {
        return [];
    }

    const current = currentAppointmentVitals.value;
    const parts: string[] = [];

    if (current.temperature) {
        parts.push(`Temp: ${current.temperature}`);
    }

    if (current.weight) {
        parts.push(`Weight: ${current.weight}`);
    }

    if (current.blood_pressure) {
        parts.push(`BP: ${current.blood_pressure}`);
    }

    if (current.pulse_rate) {
        parts.push(`Pulse: ${current.pulse_rate}`);
    }

    if (current.spo2) {
        parts.push(`SpO2: ${current.spo2}`);
    }

    const extras = currentVitalExtras.value;

    if (extras.medical_history.length > 0) {
        const formatted = extras.medical_history
            .map((item) =>
                item === 'Others' && extras.medical_history_other
                    ? `Others (${extras.medical_history_other})`
                    : item,
            )
            .join(', ');
        parts.push(`History: ${formatted}`);
    }

    if (extras.notes.trim()) {
        parts.push(`Notes: ${extras.notes.trim()}`);
    }

    return parts;
});

const rubricChartCounts = reactive<Record<number, number>>({});

const activeRubricAppointmentId = computed<number>(
    () => activeHistoryAppointmentId.value ?? activeAppointment.value?.id ?? 0,
);

const activeRubricDateLabel = computed<string | null>(() => {
    if (activeHistoryAppointment.value?.appointmentDateLabel) {
        return activeHistoryAppointment.value.appointmentDateLabel;
    }

    return activeAppointment.value?.appointmentDate
        ? formatDate(activeAppointment.value.appointmentDate)
        : null;
});

const activeRubricChartsCount = computed<number>(() => {
    const id = activeRubricAppointmentId.value;

    if (!id) {
        return 0;
    }

    if (id in rubricChartCounts) {
        return rubricChartCounts[id];
    }

    if (activeHistoryAppointment.value?.rubricChartsCount !== undefined) {
        return activeHistoryAppointment.value.rubricChartsCount;
    }

    if (
        activeAppointment.value?.id === id &&
        activeAppointment.value.rubricChartsCount !== undefined
    ) {
        return activeAppointment.value.rubricChartsCount;
    }

    return 0;
});

function onRubricChartCountChange(payload: {
    appointmentId: number;
    count: number;
}): void {
    rubricChartCounts[payload.appointmentId] = payload.count;
    void nextTick(() => {
        formScrollerRef.value?.update();
    });
}

function resolveDefaultHistoryId(appointment: AppointmentCard): number {
    const currentHistoryItem = sortedHistory.value.find(
        (h) => h.id === appointment.id,
    );

    if (currentHistoryItem) {
        return currentHistoryItem.id;
    }

    const todayHistoryItem = sortedHistory.value.find(
        (h) => h.appointmentDate === todayIso,
    );

    return todayHistoryItem?.id ?? appointment.id;
}

function syncFormFromHistory(
    historyApt: AppointmentHistoryItem | null,
    options: { resetVitalsFromCurrent?: boolean } = {},
): void {
    if (!historyApt) {
        return;
    }

    const currentAppointment = activeAppointment.value;
    const baseDefaults =
        props.saveToCurrentAppointment && currentAppointment?.editable
            ? currentAppointment.editable
            : historyApt.editable;

    formDefaults = {
        ...emptyEditable(),
        ...baseDefaults,
        medical_history: Array.isArray(baseDefaults.medical_history)
            ? [...baseDefaults.medical_history]
            : [],
    };

    const currentAppointmentId = currentAppointment?.id ?? null;
    let vitalsOverride: VitalFields | null = null;
    let vitalExtrasOverride: EditableVitalExtras | null = null;

    if (props.saveToCurrentAppointment && currentAppointment?.editable) {
        const isNewOrReset =
            options.resetVitalsFromCurrent ||
            loadedVitalsAppointmentId.value !== currentAppointmentId;

        if (isNewOrReset) {
            const freshCurrentVitals = extractVitals(
                currentAppointment.editable,
            );
            currentAppointmentVitals.value = freshCurrentVitals;
            currentVitalsBaseline.value = extractVitals(
                currentAppointment.editable,
            );
            currentVitalExtras.value = extractVitalExtras(
                currentAppointment.editable,
            );
            hasEditedVitalExtras.value = false;
            loadedVitalsAppointmentId.value = currentAppointmentId;
        }

        if (historyApt.id === currentAppointmentId) {
            vitalsOverride = extractVitals(currentAppointmentVitals.value);
            vitalExtrasOverride = extractVitalExtras(currentVitalExtras.value);
        } else {
            const pastExtras = extractVitalExtras(historyApt.editable);
            const todayExtras = currentVitalExtras.value;

            if (hasEditedVitalExtras.value) {
                vitalExtrasOverride = extractVitalExtras(todayExtras);
            } else {
                const mergedHistory = Array.from(
                    new Set([
                        ...todayExtras.medical_history,
                        ...pastExtras.medical_history,
                    ]),
                );
                const mergedOther = mergedHistory.includes('Others')
                    ? todayExtras.medical_history_other ||
                      pastExtras.medical_history_other
                    : '';
                const mergedNotes = todayExtras.notes || pastExtras.notes;

                vitalExtrasOverride = {
                    medical_history: mergedHistory,
                    medical_history_other: mergedOther,
                    notes: mergedNotes,
                };
            }
        }
    } else {
        loadedVitalsAppointmentId.value = null;
        hasEditedVitalExtras.value = false;
    }

    Object.assign(
        form,
        emptyEditable(),
        historyApt.editable,
        {
            medical_history: Array.isArray(historyApt.editable.medical_history)
                ? [...historyApt.editable.medical_history]
                : [],
        },
        vitalsOverride ?? {},
        vitalExtrasOverride ?? {},
    );
    form.errors = {};
}

async function fetchAppointmentDetails(appointmentId: number): Promise<void> {
    const requestToken = ++detailsRequestToken;
    detailsLoading.value = true;
    detailsError.value = null;

    try {
        const { data } = await http.get(
            appointmentDetailsRoute(appointmentId).url,
        );

        if (requestToken !== detailsRequestToken) {
            return;
        }

        const fetched = (data?.appointment ?? null) as AppointmentCard | null;

        if (!fetched) {
            detailsError.value = 'Could not load appointment details.';

            return;
        }

        loadedAppointment.value = fetched;
        loadedVitalsAppointmentId.value = null;

        const defaultHistoryId = resolveDefaultHistoryId(fetched);
        activeHistoryAppointmentId.value = defaultHistoryId;

        const targetHistory =
            fetched.history?.find((h) => h.id === defaultHistoryId) ?? null;

        syncFormFromHistory(targetHistory, {
            resetVitalsFromCurrent: true,
        });

        void nextTick(() => {
            formScrollerRef.value?.scrollToTop(false);
            formScrollerRef.value?.update();
        });
    } catch {
        if (requestToken !== detailsRequestToken) {
            return;
        }

        detailsError.value = 'Could not load appointment details.';
    } finally {
        if (requestToken === detailsRequestToken) {
            detailsLoading.value = false;
        }
    }
}

watch(
    [() => props.visible, () => props.appointment?.id],
    ([visible, appointmentId], [, oldAppointmentId]) => {
        if (!visible) {
            detailsRequestToken++;
            detailsLoading.value = false;
            detailsError.value = null;
            loadedAppointment.value = null;
            loadedVitalsAppointmentId.value = null;

            return;
        }

        if (!appointmentId) {
            loadedAppointment.value = null;
            loadedVitalsAppointmentId.value = null;

            return;
        }

        activeFormSectionIndex.value = 0;

        if (appointmentId !== oldAppointmentId) {
            loadedAppointment.value = null;
            loadedVitalsAppointmentId.value = null;
            activeHistoryAppointmentId.value = appointmentId;
            Object.assign(form, emptyEditable());
            form.errors = {};
        }

        void fetchAppointmentDetails(appointmentId);
    },
    { immediate: true },
);

watch(
    activeHistoryAppointment,
    (historyApt, oldHistoryApt) => {
        if (!historyApt) {
            return;
        }

        const currentAppointment = activeAppointment.value;
        const currentAppointmentId = currentAppointment?.id ?? null;

        if (historyApt.id === oldHistoryApt?.id) {
            const baseDefaults =
                props.saveToCurrentAppointment && currentAppointment?.editable
                    ? currentAppointment.editable
                    : historyApt.editable;

            if (props.saveToCurrentAppointment && currentAppointment?.editable) {
                for (const vitalKey of VITAL_KEYS) {
                    const incomingVital = cloneEditableValue(
                        vitalKey,
                        currentAppointment.editable[vitalKey],
                    );

                    if (
                        isEditableValueEqual(
                            vitalKey,
                            currentAppointmentVitals.value[vitalKey],
                            currentVitalsBaseline.value[vitalKey],
                        )
                    ) {
                        (
                            currentAppointmentVitals.value as Record<
                                VitalKey,
                                unknown
                            >
                        )[vitalKey] = incomingVital;
                    }

                    (currentVitalsBaseline.value as Record<VitalKey, unknown>)[
                        vitalKey
                    ] = cloneEditableValue(
                        vitalKey,
                        currentAppointment.editable[vitalKey],
                    );
                }
            }

            for (const key of EDITABLE_KEYS) {
                if (
                    isViewingPastVisitForCurrent.value &&
                    VITAL_KEY_SET.has(key)
                ) {
                    (form as Record<EditableKey, unknown>)[key] =
                        cloneEditableValue(key, historyApt.editable[key]);
                    (formDefaults as Record<EditableKey, unknown>)[key] =
                        cloneEditableValue(key, baseDefaults[key]);

                    continue;
                }

                if (isEditableValueEqual(key, form[key], formDefaults[key])) {
                    (form as Record<EditableKey, unknown>)[key] =
                        cloneEditableValue(key, historyApt.editable[key]);
                }

                (formDefaults as Record<EditableKey, unknown>)[key] =
                    cloneEditableValue(key, baseDefaults[key]);
            }

            return;
        }

        if (
            props.saveToCurrentAppointment &&
            currentAppointmentId !== null &&
            oldHistoryApt?.id === currentAppointmentId &&
            loadedVitalsAppointmentId.value === currentAppointmentId
        ) {
            currentAppointmentVitals.value = extractVitals(form);
        }

        syncFormFromHistory(historyApt);
    },
    { immediate: true },
);

const amountModel = computed<number | null>({
    get: () => parseAmountValue(form.amount),
    set: (value) => {
        form.amount =
            value === null || value === undefined || Number.isNaN(value)
                ? ''
                : String(value);
        clearFieldError('amount');
    },
});

function handleAmountInput(event: {
    value: string | number | null | undefined;
}): void {
    clearFieldError('amount');
    const parsed = parseAmountValue(event.value);
    form.amount = parsed === null ? '' : String(parsed);
}

const followUpModel = computed<Date | null>({
    get: () => (form.follow_up_day ? parseDate(form.follow_up_day) : null),
    set: (value) => {
        form.follow_up_day = value ? toDateString(value) : null;
        clearFieldError('follow_up_day');
    },
});

function onPrescriptionDaysChange(value: number | null): void {
    clearFieldError('days_prescription');

    if (value === null || value === undefined || value <= 0) {
        form.follow_up_day = null;
        clearFieldError('follow_up_day');

        return;
    }

    const baseDateStr = props.saveToCurrentAppointment
        ? activeAppointment.value?.appointmentDate
        : (activeHistoryAppointment.value?.appointmentDate ??
          activeAppointment.value?.appointmentDate);
    const baseDate = baseDateStr ? parseDate(baseDateStr) : new Date();
    baseDate.setDate(baseDate.getDate() + Math.trunc(value));

    form.follow_up_day = toDateString(baseDate);
    clearFieldError('follow_up_day');
}

function handleMedicineSelect(option: MedicineSearchOption): void {
    const label = String(option.label || option.name || '').trim();

    if (!label) {
        return;
    }

    const currentMedicines: any[] = (form.medicines || []).map((m: any) =>
        typeof m === 'string' ? { id: m, label: m } : m,
    );
    const idKey = String(option.id ?? '')
        .trim()
        .toLowerCase();
    const labelKey = label.toLowerCase();

    const exists = currentMedicines.some((m) => {
        const curId = String(m.id ?? '')
            .trim()
            .toLowerCase();
        const curLabel = String(m.label ?? '')
            .trim()
            .toLowerCase();

        return (
            (idKey !== '' && curId === idKey) ||
            (labelKey !== '' && curLabel === labelKey)
        );
    });

    if (exists) {
        pushToast(toast, {
            type: 'info',
            message: `${option.name || label} is already added.`,
        });

        return;
    }

    form.medicines = [...currentMedicines, { ...option }];
    clearFieldError('medicines');
}

function handleMedicineRemove(index: number): void {
    form.medicines = (form.medicines || []).filter(
        (_item: unknown, idx: number) => idx !== index,
    );
    clearFieldError('medicines');
}

function formatCurrency(amount: string | null): string | null {
    if (amount === null) {
        return null;
    }

    return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency: 'INR',
        maximumFractionDigits: 0,
    }).format(Number(amount));
}

function formatValue(value: string | null | undefined): string {
    if (!value) {
        return 'Not added yet';
    }

    return value;
}

function formatDate(dateStr: string): string {
    const [year, month, day] = dateStr.split('-').map(Number);

    return new Intl.DateTimeFormat('en-US', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }).format(new Date(year, month - 1, day));
}

const patientSummary = computed(() => {
    const appointment = activeAppointment.value;

    if (!appointment) {
        return [];
    }

    return [
        {
            label: 'Patient ID',
            value: appointment.patientId ? `#${appointment.patientId}` : null,
            icon: 'pi pi-id-card',
        },
        { label: 'Gender', value: appointment.gender, icon: 'pi pi-user' },
        {
            label: 'Marital Status',
            value: appointment.maritalStatus ?? null,
            icon: 'pi pi-heart',
        },
        {
            label: 'Age',
            value: appointment.age !== null ? `${appointment.age}y` : null,
            icon: 'pi pi-calendar',
        },
        {
            label: 'Date of Birth',
            value: appointment.dateOfBirth
                ? formatDate(appointment.dateOfBirth)
                : null,
            icon: 'pi pi-calendar-plus',
        },
        { label: 'Phone', value: appointment.phone, icon: 'pi pi-phone' },
        { label: 'Email', value: appointment.email, icon: 'pi pi-envelope' },
        { label: 'City', value: appointment.city, icon: 'pi pi-map' },
        {
            label: 'Fee',
            value: formatCurrency(appointment.amount),
            icon: 'pi pi-money-bill',
        },
    ];
});

const patientDetailsOpen = ref(true);

const patientQuickMeta = computed<string[]>(() => {
    const appointment = activeAppointment.value;

    if (!appointment) {
        return [];
    }

    const parts: string[] = [];

    if (appointment.patientId) {
        parts.push(`#${appointment.patientId}`);
    }

    const demo = [
        appointment.gender || null,
        appointment.age !== null ? `${appointment.age}y` : null,
    ]
        .filter(Boolean)
        .join(', ');

    if (demo) {
        parts.push(demo);
    }

    if (appointment.phone) {
        parts.push(appointment.phone);
    }

    if (appointment.city) {
        parts.push(appointment.city);
    }

    const visitMeta = [appointment.appointmentType, appointment.session]
        .filter(Boolean)
        .join(' · ');

    if (visitMeta) {
        parts.push(visitMeta);
    }

    return parts;
});

// All-in-one Scrollable Medicine History Panel State
const PRESET_DAYS = [4, 15, 30];

const medicineHistoryOpen = ref(true);
const medicineHistoryEntries = ref<MedicineHistoryEntry[]>([]);
const medicineHistoryLoading = ref(false);
const medicineHistoryError = ref<string | null>(null);
const medicineHistorySearch = ref('');
const medicineHistoryFilter = ref<
    'all' | 'appointment' | 'medicine_booking' | 'parcel'
>('all');
let medicineHistoryRequestToken = 0;

const EXAMINATION_SECTION_INDEX = FORM_SECTIONS.findIndex(
    (section) => section.title === 'Examination & Plan',
);

const medicineHistoryCounts = computed(() => {
    let appointments = 0;
    let medicineBookings = 0;
    let parcels = 0;

    for (const entry of medicineHistoryEntries.value) {
        if (entry.source === 'appointment') {
            appointments++;
        } else if (entry.source === 'medicine_booking') {
            medicineBookings++;
        } else {
            parcels++;
        }
    }

    return {
        all: medicineHistoryEntries.value.length,
        appointment: appointments,
        medicine_booking: medicineBookings,
        parcel: parcels,
    };
});

const filteredMedicineHistory = computed<MedicineHistoryEntry[]>(() => {
    const query = medicineHistorySearch.value.trim().toLowerCase();

    return medicineHistoryEntries.value.filter((entry) => {
        if (
            medicineHistoryFilter.value !== 'all' &&
            entry.source !== medicineHistoryFilter.value
        ) {
            return false;
        }

        if (!query) {
            return true;
        }

        const haystack = [
            entry.dateLabel,
            entry.badge,
            entry.instructions ?? '',
            entry.diagnosis ?? '',
            entry.chiefComplaint ?? '',
            entry.complaints ?? '',
            entry.treatment ?? '',
            ...entry.medicines.map((m) => m.label),
        ]
            .join(' ')
            .toLowerCase();

        return haystack.includes(query);
    });
});

async function fetchMedicineHistory(patientId: number): Promise<void> {
    const requestToken = ++medicineHistoryRequestToken;
    medicineHistoryLoading.value = true;
    medicineHistoryError.value = null;

    try {
        const { data } = await http.get(medicineHistoryRoute(patientId).url);

        if (requestToken !== medicineHistoryRequestToken) {
            return;
        }

        medicineHistoryEntries.value = Array.isArray(data?.entries)
            ? data.entries
            : [];
    } catch {
        if (requestToken !== medicineHistoryRequestToken) {
            return;
        }

        medicineHistoryEntries.value = [];
        medicineHistoryError.value = 'Could not load medicine history.';
    } finally {
        if (requestToken === medicineHistoryRequestToken) {
            medicineHistoryLoading.value = false;
        }
    }
}

watch(
    [() => props.visible, () => props.appointment?.patientId],
    ([visible, patientId], [, oldPatientId]) => {
        if (!visible) {
            return;
        }

        if (!patientId) {
            medicineHistoryEntries.value = [];
            medicineHistoryError.value = null;

            return;
        }

        if (patientId !== oldPatientId) {
            medicineHistorySearch.value = '';
            medicineHistoryFilter.value = 'all';
        }

        void fetchMedicineHistory(patientId);
        void nextTick(() => {
            formScrollerRef.value?.update();
            historyScrollerRef.value?.scrollToTop(false);
            historyScrollerRef.value?.update();
        });
    },
    { immediate: true },
);

watch([medicineHistoryFilter, medicineHistorySearch], () => {
    void nextTick(() => {
        historyScrollerRef.value?.scrollToTop(false);
        historyScrollerRef.value?.update();
    });
});

watch([medicineHistoryOpen, medicineHistoryLoading], () => {
    void nextTick(() => {
        formScrollerRef.value?.update();
        historyScrollerRef.value?.update();
    });
});

function sourceLabel(source: MedicineHistoryEntry['source']): string {
    if (source === 'appointment') {
        return 'Visit';
    }

    if (source === 'parcel') {
        return 'Parcel';
    }

    return 'Order';
}

function sourceIcon(source: MedicineHistoryEntry['source']): string {
    if (source === 'appointment') {
        return 'pi pi-calendar';
    }

    if (source === 'parcel') {
        return 'pi pi-box';
    }

    return 'pi pi-shopping-bag';
}

function addSingleMedicineFromHistory(med: MedicineHistoryItem): void {
    const label = String(med.label || med.id || '').trim();

    if (!label) {
        return;
    }

    const currentMedicines: MedicineHistoryItem[] = (form.medicines || []).map(
        (m: any) => (typeof m === 'string' ? { id: m, label: m } : m),
    );
    const idKey = String(med.id ?? '')
        .trim()
        .toLowerCase();
    const labelKey = label.toLowerCase();

    const exists = currentMedicines.some((m) => {
        const curId = String(m.id ?? '')
            .trim()
            .toLowerCase();
        const curLabel = String(m.label ?? '')
            .trim()
            .toLowerCase();

        return (
            (idKey !== '' && curId === idKey) ||
            (labelKey !== '' && curLabel === labelKey)
        );
    });

    const displayName = formatMedicineDisplayLabel(med) || label;

    if (exists) {
        pushToast(toast, {
            type: 'info',
            message: `${displayName} is already added.`,
        });

        return;
    }

    form.medicines = [...currentMedicines, { ...med }];
    clearFieldError('medicines');

    const examIdx = FORM_SECTIONS.findIndex((section) =>
        section.fields.some((f) => f.key === 'medicines'),
    );

    if (examIdx >= 0 && activeFormSectionIndex.value !== examIdx) {
        selectFormSection(examIdx);
    }

    pushToast(toast, {
        type: 'success',
        message: `Added ${displayName}.`,
    });
}

function repeatPrescription(entry: MedicineHistoryEntry): void {
    if (!entry.medicines.length) {
        return;
    }

    const currentMedicines: MedicineHistoryItem[] = (form.medicines || []).map(
        (m: any) => (typeof m === 'string' ? { id: m, label: m } : m),
    );

    const existingKeys = new Set(
        currentMedicines.flatMap((m) => [
            String(m.id ?? '')
                .trim()
                .toLowerCase(),
            String(m.label ?? '')
                .trim()
                .toLowerCase(),
        ]),
    );

    const toAdd: MedicineHistoryItem[] = [];

    for (const med of entry.medicines) {
        const idKey = String(med.id ?? '')
            .trim()
            .toLowerCase();
        const labelKey = String(med.label ?? '')
            .trim()
            .toLowerCase();

        if (!existingKeys.has(idKey) && !existingKeys.has(labelKey)) {
            toAdd.push({ ...med });
            existingKeys.add(idKey);
            existingKeys.add(labelKey);
        }
    }

    if (toAdd.length > 0) {
        form.medicines = [...currentMedicines, ...toAdd];
        clearFieldError('medicines');
        pushToast(toast, {
            type: 'success',
            message: `Added ${toAdd.length} ${toAdd.length === 1 ? 'medicine' : 'medicines'} from ${entry.dateLabel} to Prescribed Medicines.`,
        });
    } else {
        pushToast(toast, {
            type: 'info',
            message: `All medicines from ${entry.dateLabel} are already in Prescribed Medicines.`,
        });
    }

    if (EXAMINATION_SECTION_INDEX !== -1) {
        selectFormSection(EXAMINATION_SECTION_INDEX);
    }
}

async function submitForm(complete: boolean): Promise<void> {
    const appointment = activeAppointment.value;

    if (!appointment || detailsLoading.value || !isDetailsReady.value) {
        return;
    }

    form.processing = true;
    form.errors = {};

    try {
        const targetId = props.saveToCurrentAppointment
            ? appointment.id
            : (activeHistoryAppointmentId.value ?? appointment.id);
        const { data } = await http.patch(updateAction(targetId).url, {
            ...formData(),
            complete,
        });

        pushToast(toast, data.toast);
        dialogVisible.value = false;
        emit('saved', appointment.id);
    } catch (error) {
        form.errors = extractErrors(error);

        const currentSection = FORM_SECTIONS[activeFormSectionIndex.value];

        if (!currentSection || !sectionHasError(currentSection)) {
            const firstErrorSectionIndex = FORM_SECTIONS.findIndex((section) =>
                sectionHasError(section),
            );

            if (firstErrorSectionIndex !== -1) {
                selectFormSection(firstErrorSectionIndex);
            }
        }

        if (totalErrorCount.value > 0) {
            pushToast(toast, {
                type: 'error',
                message: `Please review ${totalErrorCount.value} required ${totalErrorCount.value === 1 ? 'field' : 'fields'} across ${errorSectionCount.value} highlighted ${errorSectionCount.value === 1 ? 'tab' : 'tabs'}.`,
            });
        }
    } finally {
        form.processing = false;
    }
}

function printReceipt(): void {
    if (!props.appointment) {
        return;
    }

    window.open(receipt(props.appointment.id).url, '_blank');
}

function formatToken(sequence: number): string {
    return sequence.toString().padStart(2, '0');
}
</script>

<template>
    <Dialog
        v-model:visible="dialogVisible"
        modal
        dismissable-mask
        header="Appointment Details"
        class="booking-detail-dialog"
        :style="{
            width: medicineHistoryOpen ? '86rem' : '68rem',
            maxWidth: '96vw',
            maxHeight: '94vh',
        }"
        :breakpoints="{ '1024px': '95vw', '640px': '98vw' }"
    >
        <template v-if="activeAppointment">
            <div class="booking-detail-identity">
                <div class="booking-detail-identity__profile">
                    <Avatar
                        :label="activeAppointment.patientName.charAt(0)"
                        shape="circle"
                        class="booking-detail-avatar"
                    />
                    <div class="booking-detail-identity__meta">
                        <div class="booking-detail-identity__headline">
                            <h3>{{ activeAppointment.patientName }}</h3>
                            <span class="booking-token-line">
                                Token
                                {{
                                    formatToken(
                                        activeAppointment.appointmentSequence,
                                    )
                                }}
                            </span>
                        </div>
                        <p
                            v-if="patientQuickMeta.length > 0"
                            class="booking-quick-meta"
                        >
                            {{ patientQuickMeta.join(' · ') }}
                        </p>
                    </div>
                </div>

                <div class="booking-detail-identity__actions">
                    <button
                        type="button"
                        class="patient-info-toggle-btn"
                        :class="{ 'is-active': patientDetailsOpen }"
                        :aria-expanded="patientDetailsOpen"
                        @click="patientDetailsOpen = !patientDetailsOpen"
                    >
                        <i class="pi pi-user"></i>
                        <span>Patient Info</span>
                        <i
                            :class="
                                patientDetailsOpen
                                    ? 'pi pi-chevron-up'
                                    : 'pi pi-chevron-down'
                            "
                        ></i>
                    </button>
                    <button
                        v-if="
                            activeAppointment.patientId &&
                            effectiveDueAmount > 0
                        "
                        type="button"
                        class="balance-due-toggle-btn"
                        :title="`${activeAppointment.patientBalanceCount ?? 1} pending balance bill(s) — click to collect`"
                        @click="balanceDialogVisible = true"
                    >
                        <i class="pi pi-wallet"></i>
                        <span>
                            Due {{ formatDueCurrency(effectiveDueAmount) }}
                        </span>
                    </button>
                    <button
                        type="button"
                        class="med-history-toggle-btn"
                        :class="{ 'is-active': medicineHistoryOpen }"
                        :aria-expanded="medicineHistoryOpen"
                        @click="medicineHistoryOpen = !medicineHistoryOpen"
                    >
                        <i class="pi pi-history"></i>
                        <span>Medicine History</span>
                        <span class="med-history-toggle-btn__count">
                            {{ medicineHistoryEntries.length }}
                        </span>
                        <i
                            :class="
                                medicineHistoryOpen
                                    ? 'pi pi-chevron-right'
                                    : 'pi pi-chevron-left'
                            "
                        ></i>
                    </button>
                </div>
            </div>

            <div v-if="patientDetailsOpen" class="booking-patient-summary">
                <div
                    v-for="item in patientSummary"
                    :key="item.label"
                    class="booking-patient-summary__item"
                >
                    <div class="booking-patient-summary__icon-container">
                        <i :class="item.icon"></i>
                    </div>
                    <div class="booking-patient-summary__content">
                        <span>{{ item.label }}</span>
                        <strong>{{ formatValue(item.value) }}</strong>
                    </div>
                </div>
            </div>

            <div
                v-if="detailsLoading && !isDetailsReady"
                class="booking-patient-history booking-patient-history--loading"
            >
                <span class="history-section-title">Visits</span>
                <div class="history-skeleton-row">
                    <span
                        v-for="n in 3"
                        :key="n"
                        class="history-skeleton-chip"
                    ></span>
                </div>
            </div>

            <div
                v-else-if="sortedHistory.length"
                class="booking-patient-history"
            >
                <div class="history-inline-row">
                    <span class="history-section-title">Visits</span>
                    <AdminScroller
                        direction="horizontal"
                        thumb-size="sm"
                        class="history-chips-scroller"
                        content-class="history-chips-container"
                    >
                        <button
                            v-for="apt in sortedHistory"
                            :key="apt.id"
                            type="button"
                            class="history-chip"
                            :class="{
                                'is-active':
                                    activeHistoryAppointmentId === apt.id,
                                'is-today': apt.appointmentDate === todayIso,
                            }"
                            @click="activeHistoryAppointmentId = apt.id"
                        >
                            <span class="history-chip__date">{{
                                apt.appointmentDateLabel
                            }}</span>
                            <span
                                v-if="apt.appointmentDate === todayIso"
                                class="history-chip__today-badge"
                            >
                                Today
                            </span>
                            <span class="history-chip__sep" aria-hidden="true"
                                >·</span
                            >
                            <span class="history-chip__meta">
                                {{ apt.session }} · {{ apt.appointmentType }}
                                <i
                                    v-if="
                                        apt.status?.toLowerCase() === 'complete'
                                    "
                                    class="pi pi-check-circle history-chip__completed-icon"
                                ></i>
                            </span>
                        </button>
                    </AdminScroller>
                </div>
                <span
                    v-if="isViewingPastVisitForCurrent"
                    class="history-save-target-badge"
                >
                    <i class="pi pi-info-circle"></i>
                    Viewing past visit ({{
                        activeHistoryAppointment?.appointmentDateLabel
                    }}) — edits save to Today's Appointment (current vitals
                    kept)
                </span>
            </div>

            <Divider class="booking-detail-divider" />

            <div
                class="booking-modal-workspace"
                :class="{ 'has-medicine-history': medicineHistoryOpen }"
            >
                <aside class="booking-modal-sidebar">
                    <button
                        v-for="(section, index) in FORM_SECTIONS"
                        :key="section.title"
                        type="button"
                        class="booking-modal-tab"
                        :class="{
                            'is-active': activeFormSectionIndex === index,
                            'has-error': sectionHasError(section),
                        }"
                        @click="selectFormSection(index)"
                    >
                        <i
                            :class="
                                sectionHasError(section)
                                    ? 'pi pi-exclamation-circle'
                                    : section.icon
                            "
                        ></i>
                        <span class="booking-modal-tab__label">{{
                            section.title
                        }}</span>
                        <span
                            v-if="sectionHasError(section)"
                            class="booking-modal-tab__error-badge"
                            :title="`${sectionErrorCount(section)} validation ${sectionErrorCount(section) === 1 ? 'error' : 'errors'}`"
                        >
                            {{ sectionErrorCount(section) }}
                        </span>
                        <span
                            v-else-if="
                                section.kind === 'rubric-chart' &&
                                activeRubricChartsCount > 0
                            "
                            class="booking-modal-tab__count-badge"
                            :title="`${activeRubricChartsCount} rubric ${activeRubricChartsCount === 1 ? 'chart' : 'charts'}`"
                        >
                            {{ activeRubricChartsCount }}
                        </span>
                        <span
                            v-else-if="sectionHasData(section)"
                            class="booking-modal-tab__indicator"
                        ></span>
                    </button>
                </aside>

                <AdminScroller
                    ref="formScrollerRef"
                    :contain-overscroll="false"
                    class="booking-modal-form-pane"
                >
                    <div
                        v-if="detailsLoading && !isDetailsReady"
                        class="booking-details-skeleton"
                    >
                        <div class="booking-details-skeleton__header"></div>
                        <div class="booking-details-skeleton__grid">
                            <div
                                v-for="n in 6"
                                :key="n"
                                class="booking-details-skeleton__field"
                            ></div>
                        </div>
                    </div>

                    <div
                        v-else-if="detailsError && !isDetailsReady"
                        class="booking-details-error"
                    >
                        <i class="pi pi-exclamation-triangle"></i>
                        <p>{{ detailsError }}</p>
                        <Button
                            v-if="activeAppointment"
                            type="button"
                            size="small"
                            outlined
                            icon="pi pi-refresh"
                            label="Retry Loading Case"
                            @click="
                                fetchAppointmentDetails(activeAppointment.id)
                            "
                        />
                    </div>

                    <template v-else>
                        <form
                            v-show="activeFormSection.fields.length > 0"
                            class="booking-modal-form"
                            :class="{
                                'is-rubric-section':
                                    activeFormSection.kind === 'rubric-chart',
                            }"
                            @submit.prevent="submitForm(true)"
                        >
                        <div
                            :key="activeFormSection.title"
                            class="booking-form-card"
                        >
                            <header class="booking-form-card__header">
                                <h4>{{ activeFormSection.title }}</h4>
                                <span
                                    v-if="sectionHasError(activeFormSection)"
                                    class="booking-form-card__error-pill"
                                >
                                    <i class="pi pi-exclamation-triangle"></i>
                                    {{ sectionErrorCount(activeFormSection) }}
                                    {{
                                        sectionErrorCount(activeFormSection) ===
                                        1
                                            ? 'field needs'
                                            : 'fields need'
                                    }}
                                    attention
                                </span>
                            </header>

                            <div
                                v-if="
                                    isViewingPastVisitForCurrent &&
                                    activeFormSection.title ===
                                        'Vitals & Basic Info'
                                "
                                class="vitals-current-notice"
                            >
                                <div class="vitals-current-notice__row">
                                    <div class="vitals-current-notice__title">
                                        <i class="pi pi-info-circle"></i>
                                        Viewing past visit ({{
                                            activeHistoryAppointment?.appointmentDateLabel
                                        }}) vitals — Temp, Weight, BP, Pulse
                                        &amp; SpO2 are read-only (today's
                                        readings will be kept); Medical History
                                        &amp; Notes can be edited.
                                    </div>
                                    <button
                                        v-if="props.appointment"
                                        type="button"
                                        class="vitals-current-notice__action"
                                        @click="
                                            activeHistoryAppointmentId =
                                                props.appointment.id
                                        "
                                    >
                                        Edit Today's Vitals
                                    </button>
                                </div>
                                <div
                                    v-if="
                                        currentAppointmentVitalsSummary.length
                                    "
                                    class="vitals-current-notice__past"
                                >
                                    <strong>
                                        Today's vitals (will be saved):
                                    </strong>
                                    {{
                                        currentAppointmentVitalsSummary.join(
                                            ' · ',
                                        )
                                    }}
                                </div>
                            </div>

                            <div class="booking-form-grid">
                                <div
                                    v-for="field in activeFormSection.fields"
                                    :key="field.key"
                                    class="booking-field"
                                    :class="{
                                        'booking-field--wide':
                                            field.wide ||
                                            field.type === 'textarea',
                                        'booking-field--error': Boolean(
                                            fieldError(field.key),
                                        ),
                                    }"
                                >
                                    <div class="booking-field__label-row">
                                        <label :for="`field-${field.key}`">
                                            {{ field.label }}
                                            <span
                                                v-if="
                                                    REQUIRED_FIELD_KEYS.has(
                                                        field.key,
                                                    )
                                                "
                                                class="booking-field__required"
                                                aria-hidden="true"
                                                >*</span
                                            >
                                        </label>
                                        <div
                                            v-if="
                                                field.key ===
                                                'days_prescription'
                                            "
                                            class="mb-day-pills"
                                        >
                                            <button
                                                v-for="d in PRESET_DAYS"
                                                :key="d"
                                                type="button"
                                                class="mb-day-pill"
                                                :class="{
                                                    'is-active':
                                                        form.days_prescription ===
                                                        d,
                                                }"
                                                @click="
                                                    onPrescriptionDaysChange(d)
                                                "
                                            >
                                                {{ d }}d
                                            </button>
                                        </div>
                                        <button
                                            v-if="field.key === 'follow_up_day'"
                                            type="button"
                                            class="followup-sms-toggle"
                                            :class="{
                                                'is-blocked':
                                                    form.follow_up_reminder_blocked,
                                            }"
                                            :aria-pressed="
                                                Boolean(
                                                    form.follow_up_reminder_blocked,
                                                )
                                            "
                                            :title="
                                                form.follow_up_reminder_blocked
                                                    ? 'Follow-up SMS reminder is blocked — click to allow'
                                                    : 'Follow-up SMS reminder is active — click to block'
                                            "
                                            @click="
                                                form.follow_up_reminder_blocked =
                                                    !form.follow_up_reminder_blocked
                                            "
                                        >
                                            <i
                                                :class="
                                                    form.follow_up_reminder_blocked
                                                        ? 'pi pi-ban'
                                                        : 'pi pi-bell'
                                                "
                                            ></i>
                                            <span>
                                                {{
                                                    form.follow_up_reminder_blocked
                                                        ? 'SMS Blocked'
                                                        : 'SMS Active'
                                                }}
                                            </span>
                                        </button>
                                    </div>

                                    <Textarea
                                        v-if="field.type === 'textarea'"
                                        :id="`field-${field.key}`"
                                        v-model="form[field.key] as string"
                                        rows="4"
                                        :disabled="
                                            isVitalFieldReadOnly(field.key)
                                        "
                                        :invalid="
                                            Boolean(fieldError(field.key))
                                        "
                                        :placeholder="
                                            field.placeholder ?? field.label
                                        "
                                        @update:model-value="
                                            clearFieldError(field.key);
                                            if (field.key === 'notes') {
                                                syncEditedVitalExtras();
                                            }
                                        "
                                    />
                                    <div
                                        v-else-if="
                                            field.type === 'medical-history'
                                        "
                                        class="modal-med-history-checklist"
                                    >
                                        <div class="modal-med-history-grid">
                                            <button
                                                v-for="condition in MEDICAL_HISTORY_OPTIONS"
                                                :key="condition"
                                                type="button"
                                                class="modal-med-history-chip"
                                                :class="{
                                                    'is-selected':
                                                        isMedicalHistoryChecked(
                                                            condition,
                                                        ),
                                                }"
                                                :disabled="
                                                    isVitalFieldReadOnly(
                                                        field.key,
                                                    )
                                                "
                                                :aria-pressed="
                                                    isMedicalHistoryChecked(
                                                        condition,
                                                    )
                                                "
                                                @click="
                                                    toggleMedicalHistoryCondition(
                                                        condition,
                                                    )
                                                "
                                            >
                                                <span
                                                    class="modal-med-history-chip__box"
                                                >
                                                    <i
                                                        v-if="
                                                            isMedicalHistoryChecked(
                                                                condition,
                                                            )
                                                        "
                                                        class="pi pi-check"
                                                    ></i>
                                                </span>
                                                <span>{{ condition }}</span>
                                            </button>
                                        </div>

                                        <div
                                            v-if="
                                                isMedicalHistoryChecked(
                                                    'Others',
                                                )
                                            "
                                            class="modal-med-history-other"
                                        >
                                            <InputText
                                                id="field-medical_history_other"
                                                v-model="
                                                    form.medical_history_other as string
                                                "
                                                :disabled="
                                                    isVitalFieldReadOnly(
                                                        'medical_history_other',
                                                    )
                                                "
                                                placeholder="Specify other medical history..."
                                                @update:model-value="
                                                    clearFieldError(
                                                        'medical_history_other',
                                                    );
                                                    syncEditedVitalExtras();
                                                "
                                            />
                                        </div>
                                    </div>
                                    <MedicineSelector
                                        v-else-if="field.type === 'chips'"
                                        :input-id="`field-${field.key}`"
                                        :items="form.medicines ?? []"
                                        variant="field"
                                        :invalid="
                                            Boolean(fieldError(field.key))
                                        "
                                        placeholder="Search & add medicine from inventory..."
                                        empty-text="No medicines added yet. Search above to add from inventory or copy from Patient History."
                                        @select="handleMedicineSelect"
                                        @remove="handleMedicineRemove"
                                    />
                                    <DatePicker
                                        v-else-if="field.type === 'date'"
                                        :input-id="`field-${field.key}`"
                                        v-model="followUpModel"
                                        date-format="dd M yy"
                                        show-icon
                                        show-clear
                                        icon-display="input"
                                        :invalid="
                                            Boolean(fieldError(field.key))
                                        "
                                    />
                                    <InputNumber
                                        v-else-if="field.type === 'number'"
                                        :input-id="`field-${field.key}`"
                                        v-model="form.days_prescription"
                                        :min="0"
                                        :max="3650"
                                        show-buttons
                                        :invalid="
                                            Boolean(fieldError(field.key))
                                        "
                                        @update:model-value="
                                            onPrescriptionDaysChange
                                        "
                                    />
                                    <InputNumber
                                        v-else-if="field.type === 'currency'"
                                        :input-id="`field-${field.key}`"
                                        v-model="amountModel"
                                        mode="decimal"
                                        prefix="₹ "
                                        :min="0"
                                        :max="9999999.99"
                                        :min-fraction-digits="0"
                                        :max-fraction-digits="2"
                                        placeholder="Enter amount (₹)"
                                        :invalid="
                                            Boolean(fieldError(field.key))
                                        "
                                        @input="handleAmountInput"
                                    />
                                    <InputText
                                        v-else
                                        :id="`field-${field.key}`"
                                        v-model="form[field.key] as string"
                                        :disabled="
                                            isVitalFieldReadOnly(field.key)
                                        "
                                        :invalid="
                                            Boolean(fieldError(field.key))
                                        "
                                        :placeholder="
                                            field.placeholder ?? field.label
                                        "
                                        @update:model-value="
                                            clearFieldError(field.key);
                                            if (field.key === 'notes') {
                                                syncEditedVitalExtras();
                                            }
                                        "
                                    />

                                    <small
                                        v-if="fieldError(field.key)"
                                        class="booking-field__error"
                                    >
                                        <i class="pi pi-exclamation-circle"></i>
                                        {{ fieldError(field.key) }}
                                    </small>
                                </div>
                            </div>
                        </div>
                    </form>

                        <AppointmentRubricChartTab
                            v-if="dialogVisible && activeRubricAppointmentId"
                            v-show="activeFormSection.kind === 'rubric-chart'"
                            :appointment-id="activeRubricAppointmentId"
                            :appointment-date-label="activeRubricDateLabel"
                            :is-active="
                                dialogVisible &&
                                activeFormSection.kind === 'rubric-chart'
                            "
                            @count-change="onRubricChartCountChange"
                        />
                    </template>
                </AdminScroller>

                <aside
                    v-if="medicineHistoryOpen"
                    class="medicine-history-panel"
                    aria-label="Patient medicine history"
                >
                    <header class="medicine-history-panel__header">
                        <div class="medicine-history-panel__title-row">
                            <span class="medicine-history-panel__title">
                                <i class="pi pi-history"></i>
                                <span>All Medicine History</span>
                            </span>
                            <span class="medicine-history-panel__count">
                                {{ filteredMedicineHistory.length }}
                            </span>
                        </div>
                        <div class="medicine-history-panel__header-actions">
                            <button
                                v-if="props.appointment?.patientId"
                                type="button"
                                class="medicine-history-panel__icon-btn"
                                title="Refresh medicine history"
                                :disabled="medicineHistoryLoading"
                                @click="
                                    fetchMedicineHistory(
                                        props.appointment.patientId,
                                    )
                                "
                            >
                                <i
                                    class="pi pi-refresh"
                                    :class="{
                                        'pi-spin': medicineHistoryLoading,
                                    }"
                                ></i>
                            </button>
                            <button
                                type="button"
                                class="medicine-history-panel__icon-btn"
                                title="Collapse medicine history"
                                @click="medicineHistoryOpen = false"
                            >
                                <i class="pi pi-times"></i>
                            </button>
                        </div>
                    </header>

                    <div class="medicine-history-panel__controls">
                        <AdminSearchInput
                            v-model="medicineHistorySearch"
                            size="sm"
                            placeholder="Filter medicine, note, date..."
                        />

                        <div class="medicine-history-filters">
                            <button
                                type="button"
                                class="medicine-history-filter-pill"
                                :class="{
                                    'is-active':
                                        medicineHistoryFilter === 'all',
                                }"
                                @click="medicineHistoryFilter = 'all'"
                            >
                                All ({{ medicineHistoryCounts.all }})
                            </button>
                            <button
                                type="button"
                                class="medicine-history-filter-pill"
                                :class="{
                                    'is-active':
                                        medicineHistoryFilter === 'appointment',
                                }"
                                @click="medicineHistoryFilter = 'appointment'"
                            >
                                Visits ({{ medicineHistoryCounts.appointment }})
                            </button>
                            <button
                                v-if="
                                    medicineHistoryCounts.medicine_booking > 0
                                "
                                type="button"
                                class="medicine-history-filter-pill"
                                :class="{
                                    'is-active':
                                        medicineHistoryFilter ===
                                        'medicine_booking',
                                }"
                                @click="
                                    medicineHistoryFilter = 'medicine_booking'
                                "
                            >
                                Orders ({{
                                    medicineHistoryCounts.medicine_booking
                                }})
                            </button>
                            <button
                                type="button"
                                class="medicine-history-filter-pill"
                                :class="{
                                    'is-active':
                                        medicineHistoryFilter === 'parcel',
                                }"
                                @click="medicineHistoryFilter = 'parcel'"
                            >
                                Parcels ({{ medicineHistoryCounts.parcel }})
                            </button>
                        </div>
                    </div>

                    <AdminScroller
                        ref="historyScrollerRef"
                        :contain-overscroll="false"
                        class="medicine-history-panel__scroller"
                        content-class="medicine-history-panel__list"
                    >
                        <div
                            v-if="medicineHistoryLoading"
                            class="med-history-skeleton-list"
                        >
                            <div
                                v-for="n in 3"
                                :key="n"
                                class="med-history-skeleton"
                            >
                                <div
                                    class="med-history-skeleton__bar med-history-skeleton__bar--short"
                                ></div>
                                <div class="med-history-skeleton__bar"></div>
                                <div
                                    class="med-history-skeleton__bar med-history-skeleton__bar--med"
                                ></div>
                            </div>
                        </div>

                        <div
                            v-else-if="medicineHistoryError"
                            class="med-history-empty"
                        >
                            <i class="pi pi-exclamation-circle"></i>
                            <p>{{ medicineHistoryError }}</p>
                            <Button
                                v-if="props.appointment?.patientId"
                                type="button"
                                label="Retry"
                                icon="pi pi-refresh"
                                size="small"
                                severity="secondary"
                                outlined
                                @click="
                                    fetchMedicineHistory(
                                        props.appointment.patientId,
                                    )
                                "
                            />
                        </div>

                        <div
                            v-else-if="filteredMedicineHistory.length === 0"
                            class="med-history-empty"
                        >
                            <i class="pi pi-inbox"></i>
                            <p>
                                {{
                                    medicineHistoryEntries.length === 0
                                        ? 'No past medicine history recorded for this patient yet.'
                                        : 'No entries match your filter.'
                                }}
                            </p>
                        </div>

                        <article
                            v-for="entry in filteredMedicineHistory"
                            :key="entry.key"
                            class="med-history-card"
                            :class="{
                                'is-parcel': entry.source === 'parcel',
                                'is-order': entry.source === 'medicine_booking',
                                'is-current':
                                    entry.source === 'appointment' &&
                                    entry.sourceId === props.appointment?.id,
                            }"
                        >
                            <div class="med-history-card__top">
                                <div class="med-history-card__date-group">
                                    <span class="med-history-card__date">
                                        {{ entry.dateLabel }}
                                    </span>
                                    <span
                                        v-if="
                                            entry.source === 'appointment' &&
                                            entry.sourceId ===
                                                props.appointment?.id
                                        "
                                        class="med-history-card__current-tag"
                                    >
                                        Current
                                    </span>
                                </div>
                                <span
                                    class="med-history-card__source"
                                    :class="`is-${entry.source}`"
                                >
                                    <i :class="sourceIcon(entry.source)"></i>
                                    {{ sourceLabel(entry.source) }}
                                </span>
                            </div>

                            <div class="med-history-card__subrow">
                                <span class="med-history-card__badge">
                                    {{ entry.badge }}
                                </span>
                                <span
                                    v-if="entry.daysPrescription"
                                    class="med-history-card__days"
                                >
                                    {{ entry.daysPrescription }}d
                                </span>
                            </div>

                            <div
                                v-if="entry.medicines.length > 0"
                                class="med-history-card__medicines"
                            >
                                <button
                                    v-for="(med, mIdx) in entry.medicines"
                                    :key="`${entry.key}-${med.id}-${mIdx}`"
                                    type="button"
                                    class="med-history-chip med-history-chip--clickable"
                                    title="Click to add this medicine"
                                    @click="addSingleMedicineFromHistory(med)"
                                >
                                    {{ formatMedicineDisplayLabel(med) }}
                                </button>
                            </div>

                            <div
                                v-if="
                                    entry.chiefComplaint ||
                                    entry.complaints ||
                                    entry.diagnosis ||
                                    entry.treatment ||
                                    entry.instructions
                                "
                                class="med-history-card__notes"
                            >
                                <p v-if="entry.chiefComplaint">
                                    <strong>Chief Complaint:</strong>
                                    {{ entry.chiefComplaint }}
                                </p>
                                <p v-if="entry.complaints">
                                    <strong>
                                        {{
                                            entry.source === 'appointment'
                                                ? 'Chief Complaint:'
                                                : entry.source === 'parcel'
                                                  ? 'Parcel Complaints:'
                                                  : 'Complaints:'
                                        }}
                                    </strong>
                                    {{ entry.complaints }}
                                </p>
                                <p v-if="entry.diagnosis">
                                    <strong>Diagnosis:</strong>
                                    {{ entry.diagnosis }}
                                </p>
                                <p v-if="entry.treatment">
                                    <strong>
                                        {{
                                            entry.source === 'parcel'
                                                ? 'Notes:'
                                                : entry.source === 'appointment'
                                                  ? 'Rubric Chart Data:'
                                                  : 'Doctor Note:'
                                        }}
                                    </strong>
                                    {{ entry.treatment }}
                                </p>
                                <p v-if="entry.instructions">
                                    <strong>Instructions:</strong>
                                    {{ entry.instructions }}
                                </p>
                            </div>

                            <div
                                v-if="entry.medicines.length > 0"
                                class="med-history-card__footer"
                            >
                                <button
                                    type="button"
                                    class="med-history-repeat-btn"
                                    @click="repeatPrescription(entry)"
                                >
                                    <i class="pi pi-copy"></i>
                                    <span>Repeat Rx</span>
                                </button>
                            </div>
                        </article>
                    </AdminScroller>
                </aside>
            </div>
        </template>

        <div v-else class="booking-empty-state booking-empty-state--soft">
            <i class="pi pi-eye"></i>
            <h3>Pick an appointment to inspect</h3>
            <p>
                Use an action button to open the patient’s full appointment
                information here.
            </p>
        </div>

        <template v-if="props.appointment" #footer>
            <div class="booking-form-footer">
                <div class="booking-form-footer__status">
                    <span
                        v-if="totalErrorCount > 0"
                        class="booking-form-footer__error"
                    >
                        <i class="pi pi-exclamation-circle"></i>
                        {{ totalErrorCount }}
                        {{ totalErrorCount === 1 ? 'error' : 'errors' }} in
                        {{ errorSectionCount }}
                        {{ errorSectionCount === 1 ? 'tab' : 'tabs' }} — check
                        red tabs
                    </span>
                    <span v-else-if="isDirty" class="booking-form-footer__hint">
                        You have unsaved changes
                    </span>
                </div>

                <div class="booking-form-footer__actions">
                    <Button
                        outlined
                        icon="pi pi-print"
                        label="Print Receipt"
                        severity="secondary"
                        @click="printReceipt"
                    />
                    <Button
                        outlined
                        icon="pi pi-save"
                        label="Save changes"
                        :loading="form.processing"
                        :disabled="detailsLoading || !isDetailsReady"
                        @click="submitForm(false)"
                    />
                    <Button
                        icon="pi pi-check"
                        label="Mark Complete"
                        severity="success"
                        :loading="form.processing"
                        :disabled="detailsLoading || !isDetailsReady"
                        @click="submitForm(true)"
                    />
                </div>
            </div>
        </template>

        <CollectBalanceDialog
            v-model:visible="balanceDialogVisible"
            :patient-id="props.appointment?.patientId ?? null"
            :patient-name="props.appointment?.patientName ?? null"
            @settled="onBalanceSettled"
        />
    </Dialog>
</template>

<style>
/* Teleport-safe layout shell for PrimeVue Dialog */
.booking-detail-dialog.p-dialog {
    display: flex;
    flex-direction: column;
}

@media (min-width: 1025px) {
    .booking-detail-dialog.p-dialog {
        height: min(58rem, 94vh);
    }
}

.booking-detail-dialog .p-dialog-header {
    flex-shrink: 0;
}

.booking-detail-dialog .p-dialog-content {
    display: flex;
    flex-direction: column;
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
}

@media (min-width: 1025px) {
    .p-dialog.booking-detail-dialog:not(.cmd-palette-dialog) .p-dialog-content {
        padding-bottom: 0 !important;
        overflow: hidden !important;
    }
}

.booking-detail-dialog .p-dialog-footer {
    flex-shrink: 0;
}
</style>

<style scoped>
.booking-detail-identity {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    flex-shrink: 0;
}

.booking-detail-identity__profile {
    display: flex;
    align-items: center;
    gap: 0.85rem;
    min-width: 0;
    flex: 1 1 auto;
}

.booking-detail-identity__meta {
    min-width: 0;
    flex: 1 1 auto;
}

.booking-detail-identity__headline {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.4rem 0.55rem;
}

.booking-detail-identity__profile h3 {
    margin: 0;
    font-size: 1.32rem;
    font-weight: 700;
    letter-spacing: -0.02em;
    line-height: 1.2;
}

.booking-token-line {
    display: inline-flex;
    align-items: center;
    height: 1.55rem;
    padding: 0 0.62rem;
    border-radius: 999px;
    background: var(--mc-brand-soft);
    color: var(--mc-brand);
    font-size: 0.74rem;
    font-weight: 700;
    letter-spacing: 0.03em;
    text-transform: uppercase;
    white-space: nowrap;
    line-height: 1;
}

.booking-quick-meta {
    margin: 0.28rem 0 0;
    color: var(--mc-ink-2, var(--text-color-secondary));
    font-size: 0.86rem;
    font-weight: 500;
    line-height: 1.35;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.booking-blood-badge,
.booking-allergy-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.3rem;
    height: 1.55rem;
    padding: 0 0.62rem;
    border-radius: 999px;
    font-size: 0.74rem;
    font-weight: 700;
    line-height: 1;
    white-space: nowrap;
}

.booking-blood-badge {
    background: color-mix(in srgb, var(--p-sky-500) 14%, var(--surface-card));
    border: 1px solid color-mix(in srgb, var(--p-sky-500) 35%, transparent);
    color: var(--p-sky-700);
}

.booking-allergy-badge {
    background: color-mix(in srgb, var(--p-red-500) 12%, var(--surface-card));
    border: 1px solid color-mix(in srgb, var(--p-red-500) 38%, transparent);
    color: var(--p-red-700);
}

:global(html.app-dark .booking-blood-badge) {
    color: var(--p-sky-300);
}

:global(html.app-dark .booking-allergy-badge) {
    color: var(--p-red-300);
}

.clinical-data-groups {
    display: flex;
    flex-direction: column;
    gap: 1.1rem;
}

.clinical-data-group {
    padding: 1rem 1.15rem;
    border-radius: 16px;
    border: 1px solid var(--mc-line);
    background: var(--mc-surface);
}

.clinical-data-group__title {
    margin: 0 0 0.75rem;
    font-size: 0.8rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: var(--text-color-secondary);
}

.lab-orders-editor {
    display: flex;
    flex-direction: column;
    gap: 0.55rem;
}

.lab-orders-empty {
    padding: 0.65rem 0.85rem;
    border-radius: 8px;
    border: 1px dashed var(--surface-border);
    background: var(--mc-subtle);
    color: var(--text-color-secondary);
    font-size: 0.8rem;
}

.lab-order-row {
    display: grid;
    grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr) auto;
    gap: 0.5rem;
    align-items: center;
}

.lab-order-remove {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 8px;
    border: 1px solid color-mix(in srgb, var(--p-red-500) 32%, transparent);
    background: var(--surface-card);
    color: var(--p-red-600);
    cursor: pointer;
}

.lab-order-remove:hover {
    background: color-mix(in srgb, var(--p-red-500) 10%, var(--surface-card));
}

.lab-order-add-btn {
    align-self: flex-start;
    width: auto !important;
}

@media (max-width: 640px) {
    .lab-order-row {
        grid-template-columns: minmax(0, 1fr);
    }
}

.booking-detail-avatar {
    background: var(--p-primary-500) !important;
    color: white !important;
    font-weight: 700;
    font-size: 1.08rem !important;
    width: 2.85rem !important;
    height: 2.85rem !important;
    flex-shrink: 0 !important;
}

.booking-detail-identity__actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 0.5rem;
    flex-shrink: 0;
}

.patient-info-toggle-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.42rem;
    height: 2.55rem;
    padding: 0 0.9rem;
    border: 1px solid var(--mc-line-strong, var(--surface-border));
    border-radius: 999px;
    background: var(--mc-surface);
    color: var(--mc-ink-2, var(--text-color-secondary));
    font-family: inherit;
    font-size: 0.82rem;
    font-weight: 600;
    line-height: 1;
    box-sizing: border-box;
    cursor: pointer;
    white-space: nowrap;
    transition:
        border-color 0.15s ease,
        color 0.15s ease,
        background-color 0.15s ease;
}

.patient-info-toggle-btn:hover,
.patient-info-toggle-btn.is-active {
    border-color: var(--p-primary-400);
    background: var(--mc-brand-soft);
    color: var(--mc-brand);
}

.patient-info-toggle-btn i {
    font-size: 0.78rem;
}

.balance-due-toggle-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    height: 2.55rem;
    padding: 0 0.9rem;
    border: 1px solid color-mix(in srgb, var(--p-amber-500) 45%, transparent);
    border-radius: 999px;
    background: color-mix(in srgb, var(--p-amber-500) 14%, transparent);
    color: var(--p-amber-700);
    font-family: inherit;
    font-size: 0.82rem;
    font-weight: 700;
    line-height: 1;
    box-sizing: border-box;
    cursor: pointer;
    white-space: nowrap;
    transition: all 0.15s ease;
}

.balance-due-toggle-btn:hover {
    background: color-mix(in srgb, var(--p-amber-500) 22%, transparent);
    border-color: var(--p-amber-500);
}

:global(html.app-dark .balance-due-toggle-btn) {
    color: var(--p-amber-300);
}

.med-history-toggle-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    height: 2.55rem;
    padding: 0 0.9rem;
    border: 1px solid var(--surface-border);
    border-radius: 999px;
    background: var(--mc-subtle);
    color: var(--text-color);
    font-family: inherit;
    font-size: 0.82rem;
    font-weight: 600;
    line-height: 1;
    box-sizing: border-box;
    cursor: pointer;
    white-space: nowrap;
    transition: all 0.15s ease;
}

.med-history-toggle-btn:hover {
    border-color: var(--p-primary-400);
    color: var(--mc-brand);
}

.med-history-toggle-btn.is-active {
    background: color-mix(
        in srgb,
        var(--p-primary-500) 11%,
        var(--surface-card)
    );
    border-color: var(--p-primary-400);
    color: var(--mc-brand);
}

.med-history-toggle-btn__count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.35rem;
    height: 1.35rem;
    padding: 0 0.36rem;
    border-radius: 999px;
    background: var(--p-primary-500);
    color: #ffffff;
    font-size: 0.72rem;
    font-weight: 700;
    line-height: 1;
}

.booking-patient-summary {
    display: grid;
    gap: 0.7rem 1.1rem;
    grid-template-columns: repeat(auto-fill, minmax(11.5rem, 1fr));
    margin-top: 0.6rem;
    padding: 0.8rem 1rem;
    border: 1px solid var(--mc-line);
    background: var(--mc-subtle);
    border-radius: 14px;
    flex-shrink: 0;
}

.booking-patient-summary__item {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    min-width: 0;
}

.booking-patient-summary__icon-container {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 1.9rem;
    height: 1.9rem;
    background: var(--mc-brand-soft);
    border-radius: 8px;
    color: var(--mc-brand);
    flex-shrink: 0;
}

.booking-patient-summary__icon-container i {
    font-size: 0.85rem;
}

.booking-patient-summary__content {
    display: flex;
    flex-direction: column;
    gap: 0.08rem;
    min-width: 0;
}

.booking-patient-summary__content span {
    color: var(--mc-ink-3, var(--text-color-secondary));
    font-size: 0.66rem;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    font-weight: 700;
}

.booking-patient-summary__content strong {
    font-size: 0.84rem;
    font-weight: 600;
    color: var(--text-color);
    word-break: break-word;
}

.booking-patient-history {
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
    margin-top: 0.75rem;
    flex-shrink: 0;
}

.booking-patient-history--loading {
    flex-direction: row;
    align-items: center;
    gap: 0.65rem;
}

.history-inline-row {
    display: flex;
    align-items: center;
    gap: 0.7rem;
    min-width: 0;
}

.history-section-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.history-section-title {
    color: var(--text-color-secondary);
    font-size: 0.75rem;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    font-weight: 600;
}

.history-save-target-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.2rem 0.6rem;
    border-radius: 999px;
    font-size: 0.75rem;
    font-weight: 600;
    background: color-mix(
        in srgb,
        var(--p-primary-500) 12%,
        var(--surface-card)
    );
    color: var(--mc-brand);
    border: 1px solid color-mix(in srgb, var(--p-primary-500) 30%, transparent);
}

.vitals-current-notice {
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
    margin-bottom: 0.9rem;
    padding: 0.65rem 0.85rem;
    border-radius: 10px;
    border: 1px solid color-mix(in srgb, var(--p-primary-500) 28%, transparent);
    background: color-mix(
        in srgb,
        var(--p-primary-500) 7%,
        var(--surface-card)
    );
    font-size: 0.78rem;
    line-height: 1.4;
    color: var(--text-color);
}

.vitals-current-notice__row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.vitals-current-notice__title {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-weight: 600;
    color: var(--mc-brand);
}

.vitals-current-notice__action {
    flex-shrink: 0;
    border: 1px solid color-mix(in srgb, var(--p-primary-500) 40%, transparent);
    background: var(--surface-card);
    color: var(--mc-brand);
    font-size: 0.72rem;
    font-weight: 600;
    padding: 0.24rem 0.7rem;
    border-radius: 999px;
    cursor: pointer;
    transition: background-color 0.15s ease;
}

.vitals-current-notice__action:hover {
    background: color-mix(
        in srgb,
        var(--p-primary-500) 12%,
        var(--surface-card)
    );
}

.vitals-current-notice__past {
    color: var(--text-color-secondary);
}

.history-chip__today-badge {
    display: inline-block;
    padding: 0.06rem 0.38rem;
    border-radius: 999px;
    font-size: 0.64rem;
    font-weight: 800;
    text-transform: uppercase;
    background: color-mix(in srgb, #10b981 16%, var(--surface-card));
    color: #059669;
}

.history-chips-scroller {
    flex: 1 1 auto;
    min-width: 0;
}

.history-chips-scroller :deep(.history-chips-container) {
    display: flex;
    align-items: center;
    gap: 0.48rem;
    padding-bottom: 0;
}

.history-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    height: 2.2rem;
    padding: 0 0.85rem;
    border: 1px solid var(--mc-line);
    border-radius: 999px;
    background: var(--mc-subtle);
    color: var(--text-color);
    cursor: pointer;
    font-family: inherit;
    line-height: 1;
    white-space: nowrap;
    transition: all 0.15s ease;
    flex-shrink: 0;
}

.history-chip:hover {
    border-color: var(--p-primary-400);
    background: var(--mc-subtle);
}

.history-chip.is-active {
    border-color: var(--p-primary-500);
    background: color-mix(
        in srgb,
        var(--p-primary-500) 12%,
        var(--surface-card)
    );
    color: var(--mc-brand);
    font-weight: 600;
}

.history-chip__date {
    font-size: 0.82rem;
    font-weight: 700;
}

.history-chip__sep {
    opacity: 0.45;
    font-size: 0.8rem;
}

.history-chip__meta {
    font-size: 0.78rem;
    color: var(--text-color-secondary);
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
}

.history-chip.is-active .history-chip__meta {
    color: var(--mc-brand);
}

.history-chip__completed-icon {
    color: var(--p-green-500);
    margin-left: 0.25rem;
}

.booking-detail-divider {
    margin: 0.55rem 0 0 !important;
    flex-shrink: 0;
}

/* Modal Split Navigation Workspace */
.booking-modal-workspace {
    display: grid;
    grid-template-columns: 15.5rem minmax(0, 1fr);
    gap: 1.25rem;
    margin-top: 0;
    align-items: stretch;
    min-height: 0;
}

.booking-modal-workspace.has-medicine-history {
    grid-template-columns: 14.5rem minmax(0, 1fr) 23rem;
}

/* Left Clinical Section Sidebar */
.booking-modal-sidebar {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    border-right: 1px solid var(--surface-border);
    padding-right: 1rem;
}

.booking-modal-tab {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    width: 100%;
    padding: 0.8rem 1rem;
    border: 1px solid transparent;
    border-radius: 12px;
    background: transparent;
    color: var(--text-color-secondary);
    font-family: inherit;
    font-size: 0.92rem;
    font-weight: 600;
    text-align: left;
    cursor: pointer;
    position: relative;
    transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
}

.booking-modal-tab:hover {
    background: var(--surface-hover);
    color: var(--mc-brand);
}

.booking-modal-tab.is-active {
    background: color-mix(
        in srgb,
        var(--p-primary-500) 10%,
        var(--surface-card)
    );
    border-color: color-mix(
        in srgb,
        var(--p-primary-500) 28%,
        var(--surface-border)
    );
    border-left: 3.5px solid var(--p-primary-500);
    color: var(--mc-brand);
}

.booking-modal-tab i {
    font-size: 0.96rem;
    color: var(--text-color-secondary);
    flex-shrink: 0;
}

.booking-modal-tab.is-active i {
    color: var(--mc-brand);
}

.booking-modal-tab__label {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
}

.booking-modal-tab.has-error {
    background: color-mix(in srgb, var(--p-red-500) 8%, var(--surface-card));
    border-color: color-mix(
        in srgb,
        var(--p-red-500) 28%,
        var(--surface-border)
    );
    color: var(--p-red-600);
}

.booking-modal-tab.has-error:hover {
    background: color-mix(in srgb, var(--p-red-500) 14%, var(--surface-card));
    color: var(--p-red-700);
}

.booking-modal-tab.has-error i {
    color: var(--p-red-500);
}

.booking-modal-tab.has-error.is-active {
    background: color-mix(in srgb, var(--p-red-500) 15%, var(--surface-card));
    border-color: color-mix(
        in srgb,
        var(--p-red-500) 45%,
        var(--surface-border)
    );
    border-left: 3.5px solid var(--p-red-500);
    color: var(--p-red-700);
}

.booking-modal-tab.has-error.is-active i {
    color: var(--p-red-600);
}

.booking-modal-tab__error-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.25rem;
    height: 1.25rem;
    padding: 0 0.35rem;
    border-radius: 999px;
    background: var(--p-red-500);
    color: #ffffff;
    font-size: 0.7rem;
    font-weight: 700;
    line-height: 1;
    flex-shrink: 0;
}

.booking-modal-tab__count-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.25rem;
    height: 1.25rem;
    padding: 0 0.35rem;
    border-radius: 999px;
    background: color-mix(
        in srgb,
        var(--p-primary-500) 16%,
        var(--surface-card)
    );
    color: var(--mc-brand);
    font-size: 0.7rem;
    font-weight: 700;
    line-height: 1;
    flex-shrink: 0;
}

.booking-modal-tab.is-active .booking-modal-tab__count-badge {
    background: var(--p-primary-500);
    color: #ffffff;
}

.booking-modal-tab__indicator {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: var(--p-green-500);
    flex-shrink: 0;
}

/* Center Clinical Form Pane */
.booking-modal-form-pane {
    min-width: 0;
    padding: 0 0.35rem 0 0.15rem;
}

.booking-modal-form-pane .booking-form-card {
    border: none;
    gap: 1rem;
    padding: 0 0 1.5rem;
    background: transparent;
}

.booking-modal-form-pane .booking-form-card__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
    border-bottom: 1px solid var(--surface-border);
    padding-bottom: 0.6rem;
    margin-bottom: 1rem;
}

.booking-modal-form-pane .booking-form-card__header h4 {
    margin: 0;
    font-size: 1.08rem;
    font-weight: 700;
    color: var(--text-color);
}

.booking-form-card__error-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.22rem 0.6rem;
    border-radius: 999px;
    background: color-mix(in srgb, var(--p-red-500) 12%, var(--surface-card));
    border: 1px solid color-mix(in srgb, var(--p-red-500) 30%, transparent);
    color: var(--p-red-600);
    font-size: 0.74rem;
    font-weight: 700;
}

.booking-form-card__error-pill i {
    font-size: 0.78rem;
}

.booking-field {
    display: grid;
    gap: 0.35rem;
    align-content: start;
}

.booking-field--wide {
    grid-column: 1 / -1;
}

.booking-field label {
    color: var(--text-color);
    font-size: 0.82rem;
    font-weight: 600;
}

.booking-field--error label {
    color: var(--p-red-600);
}

.booking-field__required {
    color: var(--p-red-500);
    font-weight: 800;
    margin-left: 0.18rem;
}

.booking-form-grid {
    display: grid;
    gap: 0.9rem;
    grid-template-columns: repeat(2, minmax(0, 1fr));
}

.booking-modal-workspace :deep(.p-inputtext),
.booking-modal-workspace :deep(.p-textarea),
.booking-modal-workspace :deep(.p-datepicker),
.booking-modal-workspace :deep(.p-inputnumber) {
    width: 100%;
}

.booking-modal-workspace :deep(.p-textarea) {
    resize: vertical;
}

.modal-med-history-checklist {
    display: flex;
    flex-direction: column;
    gap: 0.6rem;
}

.modal-med-history-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(10.5rem, 1fr));
    gap: 0.45rem;
}

.modal-med-history-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.45rem 0.65rem;
    border-radius: 8px;
    border: 1px solid var(--surface-border);
    background: var(--mc-subtle);
    color: var(--text-color);
    font-family: inherit;
    font-size: 0.78rem;
    font-weight: 600;
    text-align: left;
    cursor: pointer;
    transition: all 0.15s ease;
}

.modal-med-history-chip:hover:not(:disabled) {
    border-color: var(--p-primary-400);
    background: var(--surface-card);
}

.modal-med-history-chip:disabled {
    cursor: default;
    opacity: 0.78;
}

.modal-med-history-chip.is-selected {
    border-color: var(--p-primary-500);
    background: color-mix(
        in srgb,
        var(--p-primary-500) 11%,
        var(--surface-card)
    );
    color: var(--mc-brand);
}

.modal-med-history-chip__box {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1rem;
    height: 1rem;
    border-radius: 4px;
    border: 1.5px solid var(--surface-border);
    background: var(--surface-card);
    color: #ffffff;
    font-size: 0.6rem;
    flex-shrink: 0;
}

.modal-med-history-chip.is-selected .modal-med-history-chip__box {
    border-color: var(--p-primary-500);
    background: var(--p-primary-500);
}

.modal-med-history-other {
    padding-top: 0.25rem;
}

.booking-field__error {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    color: var(--p-red-500);
    font-size: 0.76rem;
    font-weight: 600;
}

.booking-field__error i {
    font-size: 0.8rem;
}

/* Right-Side Full-Height Scrollable Medicine History Panel */
.medicine-history-panel {
    display: flex;
    flex-direction: column;
    height: 100%;
    min-height: 0;
    overflow: hidden;
    border: 1px solid var(--mc-line);
    border-radius: 16px;
    background: var(--mc-surface);
    padding: 0.9rem 1rem;
    gap: 0.65rem;
}

.medicine-history-panel__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    flex-shrink: 0;
    padding-bottom: 0.45rem;
    border-bottom: 1px solid
        color-mix(in srgb, var(--surface-border) 75%, transparent);
}

.medicine-history-panel__title-row {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    min-width: 0;
}

.medicine-history-panel__title {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.92rem;
    font-weight: 700;
    color: var(--text-color);
}

.medicine-history-panel__title i {
    color: var(--mc-brand);
    font-size: 0.95rem;
}

.medicine-history-panel__count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.35rem;
    height: 1.35rem;
    padding: 0 0.4rem;
    border-radius: 999px;
    background: color-mix(
        in srgb,
        var(--p-primary-500) 14%,
        var(--surface-card)
    );
    color: var(--mc-brand);
    font-size: 0.72rem;
    font-weight: 700;
}

.medicine-history-panel__header-actions {
    display: inline-flex;
    align-items: center;
    gap: 0.2rem;
    flex-shrink: 0;
}

.medicine-history-panel__icon-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.8rem;
    height: 1.8rem;
    border: 1px solid transparent;
    border-radius: 7px;
    background: transparent;
    color: var(--text-color-secondary);
    cursor: pointer;
    transition: all 0.15s ease;
}

.medicine-history-panel__icon-btn:hover:not(:disabled) {
    background: var(--surface-card);
    border-color: var(--surface-border);
    color: var(--text-color);
}

.medicine-history-panel__icon-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.medicine-history-panel__controls {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
    flex-shrink: 0;
}

.medicine-history-filters {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(0, 1fr));
    gap: 0.3rem;
    padding: 0.2rem;
    border-radius: 8px;
    background: var(--surface-card);
    border: 1px solid var(--surface-border);
}

.medicine-history-filter-pill {
    padding: 0.28rem 0.4rem;
    border: none;
    border-radius: 6px;
    background: transparent;
    color: var(--text-color-secondary);
    font-family: inherit;
    font-size: 0.72rem;
    font-weight: 600;
    cursor: pointer;
    text-align: center;
    white-space: nowrap;
    transition: all 0.15s ease;
}

.medicine-history-filter-pill:hover {
    color: var(--text-color);
    background: var(--mc-subtle);
}

.medicine-history-filter-pill.is-active {
    background: var(--p-primary-500);
    color: #ffffff;
    box-shadow: 0 1px 3px rgba(15, 118, 110, 0.22);
}

.medicine-history-panel__scroller {
    flex: 1 1 0;
    min-height: 0;
}

.medicine-history-panel__scroller :deep(.medicine-history-panel__list) {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
    padding: 0.1rem 0 0.75rem;
}

.med-history-skeleton-list {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
}

.med-history-skeleton {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    padding: 0.85rem;
    border-radius: 10px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
}

.med-history-skeleton__bar {
    height: 0.72rem;
    border-radius: 4px;
    background: color-mix(
        in srgb,
        var(--surface-border) 70%,
        var(--surface-card)
    );
    animation: medHistoryPulse 1.4s ease-in-out infinite;
}

.med-history-skeleton__bar--short {
    width: 45%;
}

.med-history-skeleton__bar--med {
    width: 75%;
}

@keyframes medHistoryPulse {
    0%,
    100% {
        opacity: 0.45;
    }
    50% {
        opacity: 0.9;
    }
}

.med-history-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    padding: 2.25rem 1rem;
    text-align: center;
    color: var(--text-color-secondary);
    border: 1px dashed var(--surface-border);
    border-radius: 10px;
    background: var(--surface-card);
}

.med-history-empty i {
    font-size: 1.5rem;
    opacity: 0.65;
}

.med-history-empty p {
    margin: 0;
    font-size: 0.82rem;
    line-height: 1.45;
}

.med-history-card {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    padding: 0.8rem 0.85rem;
    border: 1px solid var(--surface-border);
    border-left: 3px solid var(--p-primary-500);
    border-radius: 10px;
    background: var(--surface-card);
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
    transition:
        border-color 0.15s ease,
        box-shadow 0.15s ease;
    flex-shrink: 0;
}

.med-history-card:hover {
    border-color: color-mix(
        in srgb,
        var(--p-primary-400) 60%,
        var(--surface-border)
    );
    border-left-color: var(--p-primary-500);
    box-shadow: 0 3px 10px rgba(15, 23, 42, 0.06);
}

.med-history-card.is-current {
    border-color: var(--p-primary-400);
    border-left-color: var(--mc-brand);
    background: color-mix(
        in srgb,
        var(--p-primary-500) 4%,
        var(--surface-card)
    );
}

.med-history-card.is-parcel {
    border-left: 3px solid #f59e0b;
}

.med-history-card.is-parcel:hover {
    border-left-color: #d97706;
}

.med-history-card.is-order {
    border-left: 3px solid #0284c7;
}

.med-history-card.is-order:hover {
    border-left-color: #0369a1;
}

.med-history-card__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.4rem;
}

.med-history-card__date-group {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    min-width: 0;
}

.med-history-card__date {
    font-size: 0.86rem;
    font-weight: 700;
    color: var(--text-color);
}

.med-history-card__current-tag {
    padding: 0.1rem 0.42rem;
    border-radius: 999px;
    background: var(--p-primary-500);
    color: #ffffff;
    font-size: 0.64rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.03em;
}

.med-history-card__source {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.16rem 0.5rem;
    border-radius: 999px;
    font-size: 0.68rem;
    font-weight: 700;
    flex-shrink: 0;
}

.med-history-card__source.is-appointment {
    background: color-mix(
        in srgb,
        var(--p-primary-500) 12%,
        var(--surface-card)
    );
    color: var(--mc-brand);
}

.med-history-card__source.is-parcel {
    background: color-mix(in srgb, #f59e0b 15%, var(--surface-card));
    color: #b45309;
}

.med-history-card__source.is-medicine_booking {
    background: color-mix(in srgb, #0284c7 14%, var(--surface-card));
    color: #0369a1;
}

.med-history-card__subrow {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.4rem;
    font-size: 0.74rem;
    color: var(--text-color-secondary);
}

.med-history-card__badge {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.med-history-card__days {
    padding: 0.12rem 0.45rem;
    border-radius: 6px;
    background: var(--mc-subtle);
    color: var(--text-color);
    font-weight: 700;
    font-size: 0.7rem;
    flex-shrink: 0;
}

.med-history-card__medicines {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
}

.med-history-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.24rem 0.55rem;
    border-radius: 6px;
    background: color-mix(
        in srgb,
        var(--p-primary-500) 9%,
        var(--surface-card)
    );
    border: 1px solid
        color-mix(in srgb, var(--p-primary-500) 24%, var(--surface-border));
    color: var(--text-color);
    font-family: inherit;
    font-size: 0.73rem;
    font-weight: 700;
    line-height: 1.28;
    word-break: break-word;
}

.med-history-chip--clickable {
    cursor: pointer;
    transition: all 0.15s ease;
}

.med-history-chip--clickable:hover {
    border-color: var(--p-primary-500);
    background: color-mix(
        in srgb,
        var(--p-primary-500) 16%,
        var(--surface-card)
    );
    color: var(--mc-brand);
}

.mb-day-pills {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
}

.mb-day-pill {
    padding: 0.12rem 0.46rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--mc-subtle);
    color: var(--text-color-secondary);
    font-family: inherit;
    font-size: 0.7rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.15s ease;
}

.mb-day-pill:hover {
    border-color: var(--p-primary-400);
    color: var(--mc-brand);
}

.mb-day-pill.is-active {
    background: var(--p-primary-500);
    border-color: var(--p-primary-500);
    color: #ffffff;
}

.med-history-card__notes {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    padding: 0.42rem 0.55rem;
    border-radius: 7px;
    background: var(--mc-subtle);
    font-size: 0.75rem;
    line-height: 1.4;
    color: var(--text-color-secondary);
}

.med-history-card__notes p {
    margin: 0;
    word-break: break-word;
}

.med-history-card__notes strong {
    color: var(--text-color);
    font-weight: 600;
}

.med-history-card__footer {
    display: flex;
    justify-content: flex-end;
    padding-top: 0.15rem;
}

.med-history-repeat-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.3rem 0.7rem;
    border: 1px solid var(--p-primary-400);
    border-radius: 7px;
    background: color-mix(
        in srgb,
        var(--p-primary-500) 8%,
        var(--surface-card)
    );
    color: var(--mc-brand);
    font-family: inherit;
    font-size: 0.74rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.15s ease;
}

.med-history-repeat-btn:hover {
    background: var(--p-primary-500);
    border-color: var(--p-primary-500);
    color: #ffffff;
}

/* Modal Footer */
.booking-form-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    width: 100%;
    flex-wrap: wrap;
}

.booking-form-footer__status {
    display: flex;
    align-items: center;
    gap: 0.75rem;
}

.booking-form-footer__error {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    color: var(--p-red-600);
    font-size: 0.84rem;
    font-weight: 700;
}

.booking-form-footer__hint {
    color: var(--p-orange-600);
    font-size: 0.84rem;
    font-weight: 600;
}

.booking-form-footer__actions {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    margin-left: auto;
    flex-wrap: wrap;
}

.booking-form-footer__actions :deep(.p-button) {
    width: auto !important;
    white-space: nowrap !important;
    flex-shrink: 0 !important;
}

.booking-empty-state {
    display: grid;
    place-items: center;
    gap: 0.75rem;
    padding: 2.2rem 1.2rem;
    text-align: center;
}

.booking-empty-state--soft {
    min-height: 15rem;
}

.booking-empty-state i {
    font-size: 1.5rem;
    color: var(--text-color-secondary);
}

.booking-empty-state h3 {
    margin: 0;
}

/* Viewport-fitted scrollable workspace on Desktop */
@media (min-width: 1025px) {
    .booking-modal-workspace {
        flex: 1 1 0 !important;
        height: auto !important;
        min-height: 17.5rem !important;
        margin-top: 0 !important;
        padding: 0 !important;
        box-sizing: border-box !important;
        grid-template-rows: minmax(0, 1fr) !important;
        overflow: hidden !important;
    }

    .booking-modal-sidebar {
        overflow-y: auto !important;
        height: 100% !important;
        min-height: 0 !important;
        padding: 1rem 1rem 1.25rem 0 !important;
    }

    .booking-modal-form-pane {
        height: 100% !important;
        min-height: 0 !important;
    }

    .booking-modal-form-pane :deep(.admin-scroller__viewport) {
        padding: 1.15rem 0.75rem 1.75rem 0.25rem !important;
    }

    .medicine-history-panel {
        margin: 0.95rem 0 !important;
        height: calc(100% - 1.9rem) !important;
        min-height: 0 !important;
        overflow: hidden !important;
    }
}

@media (max-width: 1024px) {
    .booking-modal-workspace,
    .booking-modal-workspace.has-medicine-history {
        grid-template-columns: 1fr;
        height: auto;
        max-height: none;
        min-height: auto;
    }

    .medicine-history-panel {
        height: 28rem;
        max-height: 28rem;
        margin-top: 0.25rem;
    }

    .booking-modal-sidebar {
        flex-direction: row;
        overflow-x: auto;
        border-right: none;
        border-bottom: 1px solid var(--surface-border);
        padding-right: 0;
        padding-bottom: 0.65rem;
        gap: 0.45rem;
        white-space: nowrap;
    }

    .booking-modal-tab {
        width: auto;
        padding: 0.55rem 0.85rem;
    }

    .booking-modal-tab.is-active {
        border-left-width: 1px;
        border-bottom: 3px solid var(--p-primary-500);
    }

    .booking-modal-tab.has-error.is-active {
        border-left-color: color-mix(
            in srgb,
            var(--p-red-500) 45%,
            var(--surface-border)
        );
        border-bottom: 3px solid var(--p-red-500);
    }
}

@media (max-width: 640px) {
    .booking-form-grid {
        grid-template-columns: 1fr;
    }

    .booking-detail-identity {
        flex-direction: column;
        align-items: stretch;
        gap: 0.45rem;
    }

    .booking-form-footer {
        flex-direction: column;
        align-items: stretch;
        gap: 0.45rem;
    }

    .booking-form-footer__status:empty {
        display: none;
    }

    .booking-detail-identity__actions {
        justify-content: flex-start;
        flex-wrap: wrap;
    }

    .booking-quick-meta {
        white-space: normal;
        font-size: 0.76rem;
    }

    .booking-patient-summary {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.55rem 0.7rem;
        padding: 0.65rem 0.75rem;
    }

    .booking-form-footer__actions {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.45rem;
        width: 100%;
    }

    .booking-form-footer__actions :deep(.p-button) {
        width: 100% !important;
        height: 2.35rem;
        padding: 0 0.65rem;
        font-size: 0.8rem;
        justify-content: center;
    }
}

/* Modal dialog button hover animations */
.booking-detail-dialog :deep(.p-button) {
    transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
}

.booking-detail-dialog :deep(.p-button:not(:disabled)):hover {
    transform: translateY(-1px);
}

.booking-form-footer__actions :deep(.p-button-success:not(:disabled)):hover {
    box-shadow: 0 4px 12px rgba(34, 197, 94, 0.24);
}

.booking-form-footer__actions :deep(.p-button-outlined:not(:disabled)):hover {
    box-shadow: 0 4px 12px rgba(15, 118, 110, 0.08);
}

.booking-field__label-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.45rem;
    min-height: 1.45rem;
}

.followup-sms-toggle {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.14rem 0.52rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--mc-subtle);
    color: var(--text-secondary-color);
    font-family: inherit;
    font-size: 0.7rem;
    font-weight: 700;
    line-height: 1.25;
    white-space: nowrap;
    flex-shrink: 0;
    cursor: pointer;
    transition: all 0.15s ease;
}

.followup-sms-toggle i {
    font-size: 0.66rem;
}

.followup-sms-toggle:hover {
    border-color: var(--primary-color);
    color: var(--primary-color);
}

.followup-sms-toggle.is-blocked {
    border-color: color-mix(in srgb, #dc2626 35%, var(--surface-border));
    background: color-mix(in srgb, #dc2626 10%, var(--surface-card));
    color: #b91c1c;
}

.followup-sms-toggle.is-blocked:hover {
    border-color: #dc2626;
    background: color-mix(in srgb, #dc2626 15%, var(--surface-card));
}

.history-skeleton-row {
    display: flex;
    gap: 0.55rem;
    overflow: hidden;
    padding: 0.15rem 0;
}

.history-skeleton-chip {
    width: 8.5rem;
    height: 2.85rem;
    border-radius: 10px;
    background: linear-gradient(
        90deg,
        var(--surface-hover) 25%,
        color-mix(in srgb, var(--surface-border) 55%, var(--surface-hover)) 50%,
        var(--surface-hover) 75%
    );
    background-size: 200% 100%;
    animation: detailsSkeletonShimmer 1.3s ease-in-out infinite;
    flex-shrink: 0;
}

.booking-details-skeleton {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    padding: 0.25rem 0;
}

.booking-details-skeleton__header {
    width: 11rem;
    height: 1.35rem;
    border-radius: 10px;
    background: linear-gradient(
        90deg,
        var(--surface-hover) 25%,
        color-mix(in srgb, var(--surface-border) 55%, var(--surface-hover)) 50%,
        var(--surface-hover) 75%
    );
    background-size: 200% 100%;
    animation: detailsSkeletonShimmer 1.3s ease-in-out infinite;
}

.booking-details-skeleton__grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.9rem;
}

.booking-details-skeleton__field {
    height: 4.25rem;
    border-radius: 10px;
    background: linear-gradient(
        90deg,
        var(--surface-hover) 25%,
        color-mix(in srgb, var(--surface-border) 55%, var(--surface-hover)) 50%,
        var(--surface-hover) 75%
    );
    background-size: 200% 100%;
    animation: detailsSkeletonShimmer 1.3s ease-in-out infinite;
}

.booking-details-error {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.65rem;
    padding: 2.5rem 1.25rem;
    text-align: center;
    border-radius: 12px;
    border: 1px dashed var(--surface-border);
    color: var(--text-secondary-color);
}

.booking-details-error i {
    font-size: 1.75rem;
    color: var(--p-red-500, #ef4444);
}

.booking-details-error p {
    margin: 0;
    font-size: 0.88rem;
}

@keyframes detailsSkeletonShimmer {
    0% {
        background-position: 200% 0;
    }
    100% {
        background-position: -200% 0;
    }
}

/* Preserved AOM Rubric Chart Tab styles */
.booking-modal-form.is-rubric-section {
    padding-bottom: 1rem;
    margin-bottom: 1.15rem;
    border-bottom: 1px solid var(--surface-border);
}

.booking-modal-form.is-rubric-section .booking-form-card {
    padding-bottom: 0;
}
</style>
