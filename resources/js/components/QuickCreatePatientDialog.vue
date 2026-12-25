<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AutoComplete from 'primevue/autocomplete';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
import { useToast } from 'primevue/usetoast';
import { computed, reactive, ref, watch } from 'vue';
import PatientController from '@/actions/App/Http/Controllers/Admin/PatientController';
import InputError from '@/components/InputError.vue';
import PhoneNumberInput from '@/components/PhoneNumberInput.vue';
import http, { extractErrors } from '@/lib/http';
import { maritalStatusOptions } from '@/lib/maritalStatus';
import { privacy as privacyRoute, terms as termsRoute } from '@/routes/legal';

export type QuickCreatedPatient = {
    id: number;
    name: string;
    email?: string | null;
    phone: string | null;
    address: string | null;
    city?: string | null;
    delivery_address?: string | null;
    parent_id: number | null;
    parent_name: string | null;
    label: string;
    [key: string]: unknown;
};

const props = defineProps<{
    visible: boolean;
}>();

const emit = defineEmits<{
    (event: 'update:visible', value: boolean): void;
    (event: 'created', patient: QuickCreatedPatient): void;
}>();

const toast = useToast();

const dialogVisible = computed({
    get: () => props.visible,
    set: (value: boolean) => emit('update:visible', value),
});

const submitting = ref(false);
const errors = ref<Record<string, string>>({});
const isDependent = ref(false);
const selectedParent = ref<QuickCreatedPatient | string | null>(null);
const parentSuggestions = ref<QuickCreatedPatient[]>([]);

const form = reactive({
    name: '',
    phone: '',
    country_code: 'IN',
    country_calling_code: '91',
    gender: null as string | null,
    marital_status: null as string | null,
    date_of_birth: '',
    city: '',
    address: '',
    parent_id: null as number | null,
});

const genderOptions = [
    { label: 'Male', value: 'male' },
    { label: 'Female', value: 'female' },
    { label: 'Other', value: 'other' },
];

function resetForm(): void {
    form.name = '';
    form.phone = '';
    form.country_code = 'IN';
    form.country_calling_code = '91';
    form.gender = null;
    form.marital_status = null;
    form.date_of_birth = '';
    form.city = '';
    form.address = '';
    form.parent_id = null;
    isDependent.value = false;
    selectedParent.value = null;
    errors.value = {};
}

watch(
    () => props.visible,
    (visible) => {
        if (visible) {
            resetForm();
        }
    },
);

function setDependentMode(asDependent: boolean): void {
    isDependent.value = asDependent;
    errors.value = {};
    selectedParent.value = null;
    form.parent_id = null;

    if (asDependent) {
        form.phone = '';
        form.city = '';
        form.address = '';
    }
}

watch(selectedParent, (val) => {
    if (!isDependent.value) {
        return;
    }

    if (val && typeof val === 'object' && 'id' in val) {
        form.parent_id = val.id;
    } else {
        form.parent_id = null;
    }
});

async function searchParentPatients(event: { query: string }): Promise<void> {
    try {
        const { data } = await http.get<QuickCreatedPatient[]>(
            PatientController.search().url,
            {
                params: { query: event.query },
            },
        );
        parentSuggestions.value = (Array.isArray(data) ? data : []).filter(
            (p) => !p.parent_id,
        );
    } catch {
        parentSuggestions.value = [];
    }
}

async function submitNewPatient(): Promise<void> {
    if (isDependent.value && !form.parent_id) {
        errors.value = {
            parent_id:
                'Please select a primary account holder for this dependent.',
        };

        return;
    }

    submitting.value = true;
    errors.value = {};

    try {
        const { data } = await http.post<{
            patient?: QuickCreatedPatient;
            message?: string;
        }>(PatientController.store().url, {
            ...form,
        });

        if (data?.patient) {
            emit('created', data.patient);
        }

        dialogVisible.value = false;
        toast.add({
            severity: 'success',
            summary: 'Patient Added',
            detail:
                data?.message ??
                'New patient created and selected for booking.',
            life: 3500,
        });
    } catch (err) {
        errors.value = extractErrors(err);
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <Dialog
        v-model:visible="dialogVisible"
        :header="isDependent ? 'Add Dependent Patient' : 'Add New Patient'"
        modal
        dismissable-mask
        :style="{ width: '32rem', maxWidth: '95vw' }"
    >
        <form
            id="quick-create-patient-form"
            class="quick-patient-form"
            @submit.prevent="submitNewPatient"
        >
            <div class="patient-mode-switcher">
                <button
                    type="button"
                    class="patient-mode-switcher__btn"
                    :class="{ 'is-active': !isDependent }"
                    @click="setDependentMode(false)"
                >
                    <i class="pi pi-user"></i>
                    <span>Primary Patient</span>
                </button>
                <button
                    type="button"
                    class="patient-mode-switcher__btn"
                    :class="{ 'is-active': isDependent }"
                    @click="setDependentMode(true)"
                >
                    <i class="pi pi-users"></i>
                    <span>Add as Dependent</span>
                </button>
            </div>

            <div v-if="isDependent" class="dependent-parent-box">
                <div class="field">
                    <label for="qp_parent" class="field-label">
                        Primary Account Holder (Parent) *
                    </label>
                    <AutoComplete
                        id="qp_parent"
                        v-model="selectedParent"
                        :suggestions="parentSuggestions"
                        option-label="label"
                        placeholder="Search parent by name, phone, or ID..."
                        fluid
                        @complete="searchParentPatients"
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
                    <InputError :message="errors.parent_id" />
                </div>
                <p class="dependent-parent-box__hint">
                    <i class="pi pi-info-circle"></i>
                    Phone number, city, and address will be inherited
                    automatically from the parent account.
                </p>
            </div>

            <div
                class="booking-form-grid"
                :class="{ 'booking-form-grid--single': isDependent }"
            >
                <div class="field">
                    <label for="qp_name" class="field-label">
                        {{
                            isDependent
                                ? 'Dependent Full Name *'
                                : 'Full Name *'
                        }}
                    </label>
                    <InputText
                        id="qp_name"
                        v-model="form.name"
                        required
                        fluid
                        placeholder="e.g., Aarav Sharma"
                        :invalid="!!errors.name"
                    />
                    <InputError :message="errors.name" />
                </div>

                <div v-if="!isDependent" class="field">
                    <label for="qp_phone" class="field-label">
                        Phone Number *
                    </label>
                    <PhoneNumberInput
                        id="qp_phone"
                        v-model:phone="form.phone"
                        v-model:country-code="form.country_code"
                        v-model:calling-code="form.country_calling_code"
                        required
                        placeholder="9876543210"
                        :invalid="
                            !!errors.phone || !!errors.country_calling_code
                        "
                    />
                    <InputError
                        :message="errors.phone || errors.country_calling_code"
                    />
                </div>
            </div>

            <div class="booking-form-grid">
                <div class="field">
                    <label for="qp_gender" class="field-label">Gender</label>
                    <Select
                        id="qp_gender"
                        v-model="form.gender"
                        :options="genderOptions"
                        option-label="label"
                        option-value="value"
                        placeholder="Select gender"
                        show-clear
                        fluid
                    />
                    <InputError :message="errors.gender" />
                </div>

                <div class="field">
                    <label for="qp_dob" class="field-label">
                        Date of Birth
                    </label>
                    <InputText
                        id="qp_dob"
                        v-model="form.date_of_birth"
                        type="date"
                        fluid
                    />
                    <InputError :message="errors.date_of_birth" />
                </div>
            </div>

            <div class="field">
                <label for="qp_marital_status" class="field-label">
                    Marital Status
                </label>
                <Select
                    id="qp_marital_status"
                    v-model="form.marital_status"
                    :options="maritalStatusOptions"
                    option-label="label"
                    option-value="value"
                    placeholder="Select marital status"
                    show-clear
                    fluid
                />
                <InputError :message="errors.marital_status" />
            </div>

            <div v-if="!isDependent" class="booking-form-grid">
                <div class="field">
                    <label for="qp_city" class="field-label">City *</label>
                    <InputText
                        id="qp_city"
                        v-model="form.city"
                        required
                        fluid
                        placeholder="e.g., Pune"
                        :invalid="!!errors.city"
                    />
                    <InputError :message="errors.city" />
                </div>

                <div class="field">
                    <label for="qp_address" class="field-label">
                        Address *
                    </label>
                    <InputText
                        id="qp_address"
                        v-model="form.address"
                        required
                        fluid
                        placeholder="Street or landmark"
                        :invalid="!!errors.address"
                    />
                    <InputError :message="errors.address" />
                </div>
            </div>

            <p class="registration-legal-note">
                <i class="pi pi-shield"></i>
                <span>
                    By registering, the patient accepts the clinic's
                    <Link :href="termsRoute()">Terms &amp; Conditions</Link>
                    and
                    <Link :href="privacyRoute()">Privacy Policy</Link>.
                </span>
            </p>
        </form>

        <template #footer>
            <div class="quick-patient-footer">
                <Button
                    type="button"
                    label="Cancel"
                    severity="secondary"
                    outlined
                    :disabled="submitting"
                    @click="dialogVisible = false"
                />
                <Button
                    type="submit"
                    form="quick-create-patient-form"
                    :label="
                        isDependent
                            ? 'Create & Select Dependent'
                            : 'Create & Select Patient'
                    "
                    icon="pi pi-check"
                    :loading="submitting"
                />
            </div>
        </template>
    </Dialog>
</template>

<style scoped>
.quick-patient-form {
    display: grid;
    gap: 1rem;
}

.field {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
}

.field-label {
    font-size: 0.82rem;
    font-weight: 600;
    color: var(--text-color);
}

.booking-form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 1rem;
}

.booking-form-grid--single {
    grid-template-columns: 1fr !important;
}

.patient-mode-switcher {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.4rem;
    padding: 0.25rem;
    background: var(--surface-ground);
    border: 1px solid var(--surface-border);
    border-radius: 0.6rem;
}

.patient-mode-switcher__btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    padding: 0.55rem 0.85rem;
    border-radius: 0.45rem;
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
    background: var(--p-primary-500);
    color: #ffffff;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.2);
}

.dependent-parent-box {
    display: grid;
    gap: 0.5rem;
    padding: 0.85rem 1rem;
    border-radius: 0.65rem;
    border: 1px solid
        color-mix(in srgb, var(--p-primary-500) 28%, var(--surface-border));
    background: color-mix(
        in srgb,
        var(--p-primary-500) 4%,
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
    color: var(--p-primary-700);
    line-height: 1.4;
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

.quick-patient-footer {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 0.6rem;
    width: 100%;
    flex-wrap: wrap;
}

@media (max-width: 640px) {
    .booking-form-grid,
    .patient-mode-switcher {
        grid-template-columns: 1fr;
    }

    .quick-patient-footer {
        flex-direction: column-reverse;
        align-items: stretch;
    }

    .quick-patient-footer :deep(.p-button) {
        width: 100% !important;
    }
}
</style>
