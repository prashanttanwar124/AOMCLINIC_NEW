<script setup lang="ts">
import { Head, Link, setLayoutProps, useForm } from '@inertiajs/vue3';
import {
    AlertCircle,
    ArrowLeft,
    CalendarPlus,
    Check,
    CheckCircle2,
    KeyRound,
    LogIn,
    Phone,
    PhoneCall,
    QrCode,
    ShieldCheck,
    UserCheck,
} from '@lucide/vue';
import type { AxiosError } from 'axios';
import Button from 'primevue/button';
import InputOtp from 'primevue/inputotp';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import Select from 'primevue/select';
import Textarea from 'primevue/textarea';
import { computed, ref, watch, watchEffect } from 'vue';
import {
    checkName as checkWalkInName,
    checkPhone as checkWalkInPhone,
    register as registerWalkIn,
    verifyPin as verifyWalkInPin,
} from '@/actions/App/Http/Controllers/Patient/WalkInRegistrationController';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import http, { extractErrors } from '@/lib/http';
import {
    privacy as privacyRoute,
    terms as termsRoute,
} from '@/routes/legal';
import {
    dashboard as patientDashboard,
    login as patientLogin,
} from '@/routes/patient';
import { create as appointmentsCreate } from '@/routes/patient/appointments';
import { request as forgotPassword } from '@/routes/patient/password';

type WalkInStep =
    | 'pin'
    | 'phone'
    | 'existing_phone'
    | 'name'
    | 'existing_name'
    | 'details';

type MaritalOption = {
    value: string;
    label: string;
};

type PinErrorResponse = {
    pinExpired?: boolean;
    message?: string;
    errors?: Record<string, string[] | string>;
};

const props = withDefaults(
    defineProps<{
        isPinVerified?: boolean;
        alreadySignedIn?: boolean;
        signedInName?: string | null;
        clinicPhone?: string | null;
        maritalStatusOptions?: MaritalOption[];
    }>(),
    {
        isPinVerified: false,
        alreadySignedIn: false,
        signedInName: null,
        clinicPhone: null,
        maritalStatusOptions: () => [
            { value: 'unmarried', label: 'Unmarried' },
            { value: 'married', label: 'Married' },
            { value: 'divorced', label: 'Divorced' },
            { value: 'widowed', label: 'Widowed' },
            { value: 'separated', label: 'Separated' },
        ],
    },
);

const currentStep = ref<WalkInStep>(props.isPinVerified ? 'phone' : 'pin');
const pinCode = ref('');
const pinError = ref<string | null>(null);
const pinBannerNotice = ref<string | null>(null);
const verifyingPin = ref(false);

const phoneInput = ref('');
const phoneError = ref<string | null>(null);
const checkingPhone = ref(false);
const verifiedPhone = ref('');
const existingLoginPhone = ref('');

const firstNameInput = ref('');
const middleNameInput = ref('');
const lastNameInput = ref('');
const nameErrors = ref<Record<string, string>>({});
const checkingName = ref(false);

const genderOptions = [
    { value: 'male', label: 'Male' },
    { value: 'female', label: 'Female' },
    { value: 'other', label: 'Other' },
] as const;

const todayIso = new Date().toISOString().slice(0, 10);

const registerForm = useForm({
    first_name: '',
    middle_name: '',
    last_name: '',
    phone: '',
    country_code: 'IN',
    country_calling_code: '91',
    gender: '',
    marital_status: '',
    date_of_birth: '',
    city: '',
    address: '',
    email: '',
    password: '',
    password_confirmation: '',
});

const fullNamePreview = computed<string>(() =>
    [firstNameInput.value, middleNameInput.value, lastNameInput.value]
        .map((part) => part.trim())
        .filter((part) => part.length > 0)
        .join(' '),
);

const stepNumber = computed<number>(() => {
    switch (currentStep.value) {
        case 'pin':
            return 1;
        case 'phone':
        case 'existing_phone':
            return 2;
        case 'name':
        case 'existing_name':
            return 3;
        case 'details':
        default:
            return 4;
    }
});

const sanitizedTelHref = computed<string | null>(() => {
    if (!props.clinicPhone) {
        return null;
    }

    const cleaned = props.clinicPhone.replace(/[^0-9+]/g, '');

    return cleaned ? `tel:${cleaned}` : null;
});

watchEffect(() => {
    if (props.alreadySignedIn) {
        setLayoutProps({
            title: 'You are signed in',
            description:
                'Your Care Space account is already active on this device.',
        });

        return;
    }

    switch (currentStep.value) {
        case 'pin':
            setLayoutProps({
                title: 'Clinic Check-In PIN',
                description:
                    'Enter the 4-digit PIN shown below the QR code on the waiting-room screen',
            });
            break;
        case 'phone':
            setLayoutProps({
                title: 'Enter Mobile Number',
                description:
                    "We'll check if you already have a Care Space profile with us",
            });
            break;
        case 'existing_phone':
            setLayoutProps({
                title: 'Account Already Exists',
                description:
                    'This mobile number is already registered with our clinic',
            });
            break;
        case 'name':
            setLayoutProps({
                title: 'Your Full Name',
                description:
                    'Enter your first, middle, and last name so we can verify no duplicate record exists',
            });
            break;
        case 'existing_name':
            setLayoutProps({
                title: 'Account Already Exists',
                description:
                    'We found an existing patient profile matching your name',
            });
            break;
        case 'details':
            setLayoutProps({
                title: 'Complete Registration',
                description:
                    'Add a few clinical details and choose a password for your Care Space',
            });
            break;
    }
});

// Auto-submit once 4 numeric digits are typed into the PIN boxes
watch(pinCode, (next) => {
    if (next.length > 0) {
        pinError.value = null;
    }

    if (next.length === 4 && /^\d{4}$/.test(next) && !verifyingPin.value) {
        void submitPin();
    }
});

function handlePinSessionExpired(message?: string): void {
    pinCode.value = '';
    pinError.value = null;
    pinBannerNotice.value =
        message ||
        'Your clinic PIN has expired or was refreshed. Please enter the latest 4-digit PIN shown below the QR code.';
    currentStep.value = 'pin';
}

async function submitPin(): Promise<void> {
    if (verifyingPin.value) {
        return;
    }

    const cleanPin = pinCode.value.trim();

    if (!/^\d{4}$/.test(cleanPin)) {
        pinError.value = 'Please enter all 4 digits shown below the QR code.';

        return;
    }

    verifyingPin.value = true;
    pinError.value = null;
    pinBannerNotice.value = null;

    try {
        await http.post<{ verified: boolean }>(verifyWalkInPin.url(), {
            pin: cleanPin,
        });
        currentStep.value = 'phone';
    } catch (error: unknown) {
        const axiosError = error as AxiosError<PinErrorResponse>;
        const bag = extractErrors(error);
        pinError.value =
            bag.pin ||
            axiosError.response?.data?.message ||
            'Incorrect PIN. Please check the waiting-room screen and try again.';
        pinCode.value = '';
    } finally {
        verifyingPin.value = false;
    }
}

async function submitPhoneCheck(): Promise<void> {
    if (checkingPhone.value) {
        return;
    }

    const trimmed = phoneInput.value.trim();

    if (!trimmed) {
        phoneError.value = 'Please enter your mobile number.';

        return;
    }

    checkingPhone.value = true;
    phoneError.value = null;

    try {
        const { data } = await http.post<{
            exists: boolean;
            phoneForLogin?: string;
            normalizedPhone?: string;
        }>(checkWalkInPhone.url(), {
            phone: trimmed,
            country_calling_code: '91',
        });

        if (data.exists) {
            existingLoginPhone.value = data.phoneForLogin || trimmed;
            currentStep.value = 'existing_phone';

            return;
        }

        verifiedPhone.value = data.normalizedPhone || trimmed;
        registerForm.phone = verifiedPhone.value;
        currentStep.value = 'name';
    } catch (error: unknown) {
        const axiosError = error as AxiosError<PinErrorResponse>;

        if (
            axiosError.response?.status === 403 &&
            axiosError.response.data?.pinExpired
        ) {
            handlePinSessionExpired(axiosError.response.data.message);

            return;
        }

        const bag = extractErrors(error);
        phoneError.value =
            bag.phone ||
            axiosError.response?.data?.message ||
            'Please enter a valid mobile number.';
    } finally {
        checkingPhone.value = false;
    }
}

async function submitNameCheck(): Promise<void> {
    if (checkingName.value) {
        return;
    }

    nameErrors.value = {};

    const first = firstNameInput.value.trim();
    const middle = middleNameInput.value.trim();
    const last = lastNameInput.value.trim();

    if (first.length < 2) {
        nameErrors.value.first_name = 'First name must be at least 2 letters.';
    }

    if (middle.length < 2) {
        nameErrors.value.middle_name =
            'Middle name must be at least 2 letters (full name, not an initial).';
    }

    if (last.length < 2) {
        nameErrors.value.last_name = 'Last name must be at least 2 letters.';
    }

    if (Object.keys(nameErrors.value).length > 0) {
        return;
    }

    checkingName.value = true;

    try {
        const { data } = await http.post<{ duplicate: boolean }>(
            checkWalkInName.url(),
            {
                first_name: first,
                middle_name: middle,
                last_name: last,
            },
        );

        if (data.duplicate) {
            currentStep.value = 'existing_name';

            return;
        }

        registerForm.first_name = first;
        registerForm.middle_name = middle;
        registerForm.last_name = last;
        registerForm.phone = verifiedPhone.value;
        registerForm.clearErrors();
        currentStep.value = 'details';
    } catch (error: unknown) {
        const axiosError = error as AxiosError<PinErrorResponse>;

        if (
            axiosError.response?.status === 403 &&
            axiosError.response.data?.pinExpired
        ) {
            handlePinSessionExpired(axiosError.response.data.message);

            return;
        }

        const bag = extractErrors(error);

        if (Object.keys(bag).length > 0) {
            nameErrors.value = bag;
        } else {
            nameErrors.value = {
                first_name:
                    axiosError.response?.data?.message ||
                    'Could not verify your name right now. Please try again.',
            };
        }
    } finally {
        checkingName.value = false;
    }
}

function submitRegistration(): void {
    if (registerForm.processing) {
        return;
    }

    registerForm.first_name = firstNameInput.value.trim();
    registerForm.middle_name = middleNameInput.value.trim();
    registerForm.last_name = lastNameInput.value.trim();
    registerForm.phone = verifiedPhone.value;

    registerForm.post(registerWalkIn.url(), {
        preserveScroll: true,
        onError: (errors) => {
            if (errors.pin) {
                handlePinSessionExpired(errors.pin);

                return;
            }

            if (
                errors.phone &&
                errors.phone.toLowerCase().includes('already registered')
            ) {
                existingLoginPhone.value = verifiedPhone.value;
                currentStep.value = 'existing_phone';

                return;
            }

            if (
                errors.first_name &&
                errors.first_name.toLowerCase().includes('already exists')
            ) {
                currentStep.value = 'existing_name';
            }
        },
    });
}
</script>

<template>
    <div class="walkin-flow">
        <Head title="Walk-In Registration" />

        <div class="walkin-badge">
            <QrCode :size="15" :stroke-width="1.75" />
            <span>Walk-In Patient Check-In</span>
        </div>

        <!-- Already signed-in patient state -->
        <div v-if="alreadySignedIn" class="walkin-notice walkin-notice--teal">
            <div class="walkin-notice__icon">
                <CheckCircle2 :size="24" :stroke-width="1.7" />
            </div>
            <h2 class="walkin-notice__title">
                Welcome back{{ signedInName ? `, ${signedInName}` : '' }}
            </h2>
            <p class="walkin-notice__body">
                You are already signed in to Care Space. You can go straight to
                booking your appointment or viewing your dashboard.
            </p>
            <div class="walkin-notice__actions">
                <Link
                    :href="appointmentsCreate()"
                    class="walkin-cta walkin-cta--primary"
                >
                    <CalendarPlus :size="17" :stroke-width="1.75" />
                    <span>Book an Appointment</span>
                </Link>
                <Link
                    :href="patientDashboard()"
                    class="walkin-cta walkin-cta--secondary"
                >
                    <span>Go to Care Space</span>
                </Link>
            </div>
        </div>

        <template v-else>
            <!-- Clean 4-Step Progress Indicator -->
            <div class="walkin-stepper" aria-label="Walk-in registration steps">
                <div
                    class="walkin-step"
                    :class="{
                        'is-active': stepNumber === 1,
                        'is-done': stepNumber > 1,
                    }"
                >
                    <span class="walkin-step__num">
                        <Check
                            v-if="stepNumber > 1"
                            :size="13"
                            :stroke-width="1.65"
                        />
                        <template v-else>1</template>
                    </span>
                    <span>PIN</span>
                </div>
                <span class="walkin-step__line" />
                <div
                    class="walkin-step"
                    :class="{
                        'is-active': stepNumber === 2,
                        'is-done': stepNumber > 2,
                    }"
                >
                    <span class="walkin-step__num">
                        <Check
                            v-if="stepNumber > 2"
                            :size="13"
                            :stroke-width="1.65"
                        />
                        <template v-else>2</template>
                    </span>
                    <span>Phone</span>
                </div>
                <span class="walkin-step__line" />
                <div
                    class="walkin-step"
                    :class="{
                        'is-active': stepNumber === 3,
                        'is-done': stepNumber > 3,
                    }"
                >
                    <span class="walkin-step__num">
                        <Check
                            v-if="stepNumber > 3"
                            :size="13"
                            :stroke-width="1.65"
                        />
                        <template v-else>3</template>
                    </span>
                    <span>Name</span>
                </div>
                <span class="walkin-step__line" />
                <div
                    class="walkin-step"
                    :class="{ 'is-active': stepNumber === 4 }"
                >
                    <span class="walkin-step__num">4</span>
                    <span>Profile</span>
                </div>
            </div>

            <!-- STEP 1: 4-Digit Waiting-Room PIN -->
            <form
                v-if="currentStep === 'pin'"
                class="auth-form"
                @submit.prevent="submitPin"
            >
                <div class="form-grid">
                    <Message
                        v-if="pinBannerNotice"
                        severity="warn"
                        :closable="false"
                    >
                        {{ pinBannerNotice }}
                    </Message>

                    <Message
                        v-if="pinError"
                        severity="error"
                        :closable="false"
                        data-test="walkin-pin-error"
                    >
                        {{ pinError }}
                    </Message>

                    <div class="walkin-pin-hint">
                        <KeyRound :size="16" :stroke-width="1.7" />
                        <span>
                            Look directly below the QR code on the waiting-room
                            TV for today's 4-digit PIN.
                        </span>
                    </div>

                    <div class="field">
                        <label for="walkin-pin">4-Digit Clinic PIN</label>
                        <div class="walkin-otp-wrap">
                            <InputOtp
                                id="walkin-pin"
                                v-model="pinCode"
                                :length="4"
                                integer-only
                                :invalid="!!pinError"
                                data-test="walkin-pin-input"
                            />
                        </div>
                    </div>

                    <Button
                        type="submit"
                        label="Verify PIN"
                        icon="pi pi-arrow-right"
                        icon-pos="right"
                        :loading="verifyingPin"
                        :disabled="pinCode.length < 4 || verifyingPin"
                        fluid
                        class="walkin-submit"
                        data-test="walkin-verify-pin-button"
                    />
                </div>
            </form>

            <!-- STEP 2: Phone Number Check -->
            <form
                v-else-if="currentStep === 'phone'"
                class="auth-form"
                @submit.prevent="submitPhoneCheck"
            >
                <div class="form-grid">
                    <div class="field">
                        <label for="walkin-phone">Mobile Number</label>
                        <div class="walkin-phone-field">
                            <span class="walkin-phone-prefix">+91</span>
                            <InputText
                                id="walkin-phone"
                                v-model="phoneInput"
                                type="tel"
                                inputmode="tel"
                                autocomplete="tel"
                                required
                                autofocus
                                maxlength="15"
                                placeholder="e.g. 9876543210"
                                fluid
                                :invalid="!!phoneError"
                                data-test="walkin-phone-input"
                                @input="phoneError = null"
                            />
                        </div>
                        <InputError :message="phoneError ?? undefined" />
                    </div>

                    <Button
                        type="submit"
                        label="Continue"
                        icon="pi pi-arrow-right"
                        icon-pos="right"
                        :loading="checkingPhone"
                        fluid
                        class="walkin-submit"
                        data-test="walkin-check-phone-button"
                    />
                </div>
            </form>

            <!-- BRANCH A: Existing Account Found by Phone -->
            <div
                v-else-if="currentStep === 'existing_phone'"
                class="walkin-notice walkin-notice--teal"
                data-test="walkin-existing-phone-card"
            >
                <div class="walkin-notice__icon">
                    <UserCheck :size="24" :stroke-width="1.7" />
                </div>
                <h2 class="walkin-notice__title">
                    You already have an account!
                </h2>
                <p class="walkin-notice__body">
                    The mobile number
                    <strong>+91 {{ existingLoginPhone }}</strong> is already
                    registered with our clinic. Please sign in to book your
                    appointment or manage family visits.
                </p>

                <div class="walkin-notice__actions">
                    <Link
                        :href="
                            patientLogin({
                                query: { phone: existingLoginPhone },
                            })
                        "
                        class="walkin-cta walkin-cta--primary"
                        data-test="walkin-go-to-login"
                    >
                        <LogIn :size="17" :stroke-width="1.75" />
                        <span>Sign In to Your Account</span>
                    </Link>

                    <Link
                        :href="forgotPassword()"
                        class="walkin-cta walkin-cta--secondary"
                    >
                        <span>Forgot Password? Reset via OTP</span>
                    </Link>
                </div>

                <button
                    type="button"
                    class="walkin-back-link"
                    @click="currentStep = 'phone'"
                >
                    <ArrowLeft :size="14" :stroke-width="1.75" />
                    <span>Use a different mobile number</span>
                </button>
            </div>

            <!-- STEP 3: First, Middle & Last Name Verification -->
            <form
                v-else-if="currentStep === 'name'"
                class="auth-form"
                @submit.prevent="submitNameCheck"
            >
                <div class="form-grid">
                    <div class="walkin-verified-chip">
                        <div class="walkin-verified-chip__left">
                            <Phone :size="14" :stroke-width="1.75" />
                            <span>+91 {{ verifiedPhone }}</span>
                            <span class="walkin-verified-tag">New Number</span>
                        </div>
                        <button
                            type="button"
                            class="walkin-chip-edit"
                            @click="currentStep = 'phone'"
                        >
                            Change
                        </button>
                    </div>

                    <div class="field">
                        <label for="walkin-first-name">First Name</label>
                        <InputText
                            id="walkin-first-name"
                            v-model="firstNameInput"
                            type="text"
                            autocomplete="given-name"
                            required
                            autofocus
                            placeholder="e.g. Ramesh"
                            fluid
                            :invalid="!!nameErrors.first_name"
                            data-test="walkin-first-name-input"
                            @input="delete nameErrors.first_name"
                        />
                        <InputError :message="nameErrors.first_name" />
                    </div>

                    <div class="field">
                        <label for="walkin-middle-name">
                            Middle Name
                            <span class="walkin-label-hint"
                                >(Full father's / husband's name)</span
                            >
                        </label>
                        <InputText
                            id="walkin-middle-name"
                            v-model="middleNameInput"
                            type="text"
                            autocomplete="additional-name"
                            required
                            placeholder="e.g. Kumar"
                            fluid
                            :invalid="!!nameErrors.middle_name"
                            data-test="walkin-middle-name-input"
                            @input="delete nameErrors.middle_name"
                        />
                        <InputError :message="nameErrors.middle_name" />
                    </div>

                    <div class="field">
                        <label for="walkin-last-name">Last Name</label>
                        <InputText
                            id="walkin-last-name"
                            v-model="lastNameInput"
                            type="text"
                            autocomplete="family-name"
                            required
                            placeholder="e.g. Sharma"
                            fluid
                            :invalid="!!nameErrors.last_name"
                            data-test="walkin-last-name-input"
                            @input="delete nameErrors.last_name"
                        />
                        <InputError :message="nameErrors.last_name" />
                    </div>

                    <Button
                        type="submit"
                        label="Verify & Continue"
                        icon="pi pi-arrow-right"
                        icon-pos="right"
                        :loading="checkingName"
                        fluid
                        class="walkin-submit"
                        data-test="walkin-check-name-button"
                    />
                </div>
            </form>

            <!-- BRANCH B: Matching Name Found — Sign In or Speak with Reception -->
            <div
                v-else-if="currentStep === 'existing_name'"
                class="walkin-notice walkin-notice--amber"
                data-test="walkin-existing-name-card"
            >
                <div class="walkin-notice__icon is-amber">
                    <AlertCircle :size="24" :stroke-width="1.7" />
                </div>
                <h2 class="walkin-notice__title">Account already exists</h2>
                <p class="walkin-notice__body">
                    A clinic profile matching
                    <strong>{{ fullNamePreview }}</strong> already exists in our
                    records. To keep your medical history together, please sign
                    in to your existing account or speak with the reception
                    desk.
                </p>

                <div class="walkin-reception-box">
                    <ShieldCheck :size="17" :stroke-width="1.7" />
                    <span>
                        Changed your phone number or unsure about your login?
                        Our reception desk can update your account in seconds.
                    </span>
                </div>

                <div class="walkin-notice__actions">
                    <Link
                        :href="patientLogin()"
                        class="walkin-cta walkin-cta--primary"
                        data-test="walkin-existing-name-login"
                    >
                        <LogIn :size="17" :stroke-width="1.75" />
                        <span>Sign In to Existing Account</span>
                    </Link>

                    <a
                        v-if="sanitizedTelHref && clinicPhone"
                        :href="sanitizedTelHref"
                        class="walkin-cta walkin-cta--secondary"
                    >
                        <PhoneCall :size="16" :stroke-width="1.75" />
                        <span>Call Reception ({{ clinicPhone }})</span>
                    </a>
                </div>

                <div class="walkin-secondary-links">
                    <button
                        type="button"
                        class="walkin-back-link"
                        @click="currentStep = 'name'"
                    >
                        <ArrowLeft :size="14" :stroke-width="1.75" />
                        <span>Edit name</span>
                    </button>

                    <TextLink :href="forgotPassword()">
                        Reset password via OTP
                    </TextLink>
                </div>
            </div>

            <!-- STEP 4: Complete Profile & Password -->
            <form
                v-else
                class="auth-form"
                @submit.prevent="submitRegistration"
            >
                <div class="form-grid">
                    <div class="walkin-summary-card">
                        <div class="walkin-summary-card__copy">
                            <strong>{{ fullNamePreview }}</strong>
                            <span>+91 {{ verifiedPhone }}</span>
                        </div>
                        <button
                            type="button"
                            class="walkin-chip-edit"
                            @click="currentStep = 'name'"
                        >
                            Edit
                        </button>
                    </div>

                    <div class="field">
                        <label>Gender</label>
                        <div
                            class="walkin-gender-grid"
                            role="radiogroup"
                            aria-label="Gender"
                        >
                            <button
                                v-for="option in genderOptions"
                                :key="option.value"
                                type="button"
                                role="radio"
                                :aria-checked="
                                    registerForm.gender === option.value
                                "
                                class="walkin-gender-pill"
                                :class="{
                                    'is-selected':
                                        registerForm.gender === option.value,
                                }"
                                @click="registerForm.gender = option.value"
                            >
                                {{ option.label }}
                            </button>
                        </div>
                        <InputError :message="registerForm.errors.gender" />
                    </div>

                    <div class="walkin-two-col">
                        <div class="field">
                            <label for="walkin-marital">Marital Status</label>
                            <Select
                                id="walkin-marital"
                                v-model="registerForm.marital_status"
                                :options="maritalStatusOptions"
                                option-label="label"
                                option-value="value"
                                placeholder="Select"
                                fluid
                                :invalid="!!registerForm.errors.marital_status"
                            />
                            <InputError
                                :message="registerForm.errors.marital_status"
                            />
                        </div>

                        <div class="field">
                            <label for="walkin-dob">
                                Date of Birth
                                <span class="walkin-label-hint">(Optional)</span>
                            </label>
                            <input
                                id="walkin-dob"
                                v-model="registerForm.date_of_birth"
                                type="date"
                                :max="todayIso"
                                class="walkin-native-date"
                            />
                            <InputError
                                :message="registerForm.errors.date_of_birth"
                            />
                        </div>
                    </div>

                    <div class="field">
                        <label for="walkin-city">City / Area</label>
                        <InputText
                            id="walkin-city"
                            v-model="registerForm.city"
                            type="text"
                            required
                            placeholder="e.g. Vasai West"
                            fluid
                            :invalid="!!registerForm.errors.city"
                        />
                        <InputError :message="registerForm.errors.city" />
                    </div>

                    <div class="field">
                        <label for="walkin-address">Residential Address</label>
                        <Textarea
                            id="walkin-address"
                            v-model="registerForm.address"
                            rows="2"
                            auto-resize
                            required
                            placeholder="Flat / Wing, Building, Road, Landmark"
                            fluid
                            :invalid="!!registerForm.errors.address"
                        />
                        <InputError :message="registerForm.errors.address" />
                    </div>

                    <div class="field">
                        <label for="walkin-email">
                            Email
                            <span class="walkin-label-hint">(Optional)</span>
                        </label>
                        <InputText
                            id="walkin-email"
                            v-model="registerForm.email"
                            type="email"
                            autocomplete="email"
                            placeholder="you@example.com"
                            fluid
                            :invalid="!!registerForm.errors.email"
                        />
                        <InputError :message="registerForm.errors.email" />
                    </div>

                    <div class="field">
                        <label for="walkin-password">Create Password</label>
                        <PasswordInput
                            id="walkin-password"
                            v-model="registerForm.password"
                            name="password"
                            required
                            autocomplete="new-password"
                            placeholder="At least 8 characters"
                            :invalid="!!registerForm.errors.password"
                        />
                        <InputError :message="registerForm.errors.password" />
                    </div>

                    <div class="field">
                        <label for="walkin-password-confirm">
                            Confirm Password
                        </label>
                        <PasswordInput
                            id="walkin-password-confirm"
                            v-model="registerForm.password_confirmation"
                            name="password_confirmation"
                            required
                            autocomplete="new-password"
                            placeholder="Re-enter your password"
                            :invalid="
                                !!registerForm.errors.password_confirmation
                            "
                        />
                        <InputError
                            :message="registerForm.errors.password_confirmation"
                        />
                    </div>

                    <Button
                        type="submit"
                        label="Create Account & Book Visit"
                        icon="pi pi-check-circle"
                        :loading="registerForm.processing"
                        fluid
                        class="walkin-submit"
                        data-test="walkin-register-submit"
                    />

                    <p class="walkin-legal">
                        By creating your Care Space account, you accept our
                        <Link :href="termsRoute()" class="walkin-legal-link">
                            Terms &amp; Conditions
                        </Link>
                        and
                        <Link :href="privacyRoute()" class="walkin-legal-link">
                            Privacy Policy</Link
                        >.
                    </p>
                </div>
            </form>

            <div
                v-if="
                    currentStep !== 'existing_phone' &&
                    currentStep !== 'existing_name'
                "
                class="walkin-footer"
            >
                Already registered with us?
                <TextLink :href="patientLogin()">Sign In</TextLink>
            </div>
        </template>
    </div>
</template>

<style scoped>
.walkin-flow {
    display: flex;
    flex-direction: column;
    gap: 1.1rem;
}

.walkin-badge {
    display: inline-flex;
    align-items: center;
    align-self: flex-start;
    gap: 0.45rem;
    padding: 0.4rem 0.85rem;
    border-radius: 999px;
    background: #eef7f3;
    border: 1px solid #cce3d8;
    color: #0f766e;
    font-size: 0.88rem;
    font-weight: 700;
}

/* 4-Step Stepper */
.walkin-stepper {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.35rem;
}

.walkin-step {
    display: inline-flex;
    align-items: center;
    gap: 0.32rem;
    font-size: 0.8rem;
    font-weight: 700;
    color: #64748b;
    white-space: nowrap;
}

.walkin-step__num {
    width: 1.5rem;
    height: 1.5rem;
    border-radius: 999px;
    border: 1.5px solid #cbd5e1;
    background: #ffffff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.76rem;
    font-weight: 800;
    flex-shrink: 0;
}

.walkin-step.is-active {
    color: #0f766e;
}

.walkin-step.is-active .walkin-step__num {
    border-color: #0f766e;
    background: #0f766e;
    color: #ffffff;
}

.walkin-step.is-done {
    color: #059669;
}

.walkin-step.is-done .walkin-step__num {
    border-color: #10b981;
    background: #ecfdf5;
    color: #059669;
}

.walkin-step__line {
    flex: 1;
    height: 2px;
    background: #e2e8f0;
    min-width: 0.5rem;
}

/* Form Field Polish matching Care Space */
.walkin-flow :deep(.field label) {
    font-size: 0.96rem;
    font-weight: 700;
    color: #13221e;
}

.walkin-label-hint {
    font-size: 0.8rem;
    font-weight: 500;
    color: #64748b;
    margin-left: 0.2rem;
}

.walkin-flow :deep(.p-inputtext),
.walkin-flow :deep(.p-password-input),
.walkin-flow :deep(.p-select),
.walkin-flow :deep(.p-textarea) {
    min-height: 3.15rem;
    font-size: 1.02rem;
    border-radius: 12px;
}

.walkin-flow :deep(.p-select-label) {
    display: flex;
    align-items: center;
    min-height: 3.05rem;
}

.walkin-native-date {
    width: 100%;
    min-height: 3.15rem;
    padding: 0 0.85rem;
    border-radius: 12px;
    border: 1px solid var(--p-inputtext-border-color, #cbd5e1);
    background: #ffffff;
    color: #13221e;
    font-family: inherit;
    font-size: 0.98rem;
    font-weight: 500;
    outline: none;
    transition: border-color 0.15s ease;
}

.walkin-native-date:focus {
    border-color: #0f766e;
}

/* Step 1: PIN Box */
.walkin-pin-hint {
    display: flex;
    align-items: flex-start;
    gap: 0.55rem;
    padding: 0.72rem 0.9rem;
    border-radius: 12px;
    background: #f2faf7;
    border: 1px solid #d5ebe3;
    color: #1f5c55;
    font-size: 0.86rem;
    font-weight: 600;
    line-height: 1.45;
}

.walkin-pin-hint svg {
    flex-shrink: 0;
    margin-top: 0.12rem;
    color: #0f766e;
}

.walkin-otp-wrap {
    display: flex;
    justify-content: center;
    padding: 0.5rem 0 0.25rem;
}

.walkin-otp-wrap :deep(.p-inputotp) {
    gap: 0.75rem;
}

.walkin-otp-wrap :deep(.p-inputotp-input) {
    width: 3.6rem;
    height: 3.85rem;
    font-size: 1.65rem;
    font-weight: 800;
    text-align: center;
    border-radius: 14px;
    font-variant-numeric: tabular-nums;
}

/* Step 2: Phone Field */
.walkin-phone-field {
    display: flex;
    align-items: stretch;
    gap: 0.5rem;
}

.walkin-phone-prefix {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0 0.9rem;
    border-radius: 12px;
    background: #eef7f3;
    border: 1px solid #cce3d8;
    color: #0f766e;
    font-size: 1rem;
    font-weight: 800;
    flex-shrink: 0;
}

/* Verified Chips */
.walkin-verified-chip,
.walkin-summary-card {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.7rem 0.9rem;
    border-radius: 12px;
    background: #f2faf7;
    border: 1px solid #cfe7df;
}

.walkin-verified-chip__left {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    font-size: 0.92rem;
    font-weight: 700;
    color: #13221e;
}

.walkin-verified-chip__left svg {
    color: #0f766e;
}

.walkin-verified-tag {
    padding: 0.15rem 0.5rem;
    border-radius: 999px;
    background: #dcfce7;
    color: #047857;
    font-size: 0.72rem;
    font-weight: 800;
}

.walkin-summary-card__copy {
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
    min-width: 0;
}

.walkin-summary-card__copy strong {
    font-size: 0.98rem;
    font-weight: 800;
    color: #13221e;
}

.walkin-summary-card__copy span {
    font-size: 0.84rem;
    font-weight: 600;
    color: #46615b;
}

.walkin-chip-edit {
    border: none;
    background: transparent;
    color: #0f766e;
    font-family: inherit;
    font-size: 0.84rem;
    font-weight: 700;
    cursor: pointer;
    padding: 0.2rem 0.35rem;
}

.walkin-chip-edit:hover {
    text-decoration: underline;
}

/* Gender Selector Pills */
.walkin-gender-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.5rem;
}

.walkin-gender-pill {
    min-height: 2.85rem;
    border-radius: 11px;
    border: 1.5px solid #d4e3de;
    background: #ffffff;
    color: #36504b;
    font-family: inherit;
    font-size: 0.92rem;
    font-weight: 700;
    cursor: pointer;
    transition:
        background-color 0.15s ease,
        border-color 0.15s ease,
        color 0.15s ease;
}

.walkin-gender-pill:hover {
    border-color: #0f766e;
}

.walkin-gender-pill.is-selected {
    background: #0f766e;
    border-color: #0f766e;
    color: #ffffff;
}

.walkin-two-col {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.75rem;
}

@media (max-width: 480px) {
    .walkin-two-col {
        grid-template-columns: 1fr;
    }

    .walkin-step span:last-child {
        font-size: 0.74rem;
    }
}

/* Existing Account Notice Cards */
.walkin-notice {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    gap: 0.75rem;
    padding: 1.35rem 1.15rem;
    border-radius: 16px;
}

.walkin-notice--teal {
    background: #f3fbf8;
    border: 1px solid #cce6de;
}

.walkin-notice--amber {
    background: #fffcf2;
    border: 1px solid #fde68a;
}

.walkin-notice__icon {
    width: 3.1rem;
    height: 3.1rem;
    border-radius: 14px;
    background: #e2f5ef;
    color: #0f766e;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.walkin-notice__icon.is-amber {
    background: #fef3c7;
    color: #b45309;
}

.walkin-notice__title {
    margin: 0;
    font-size: 1.18rem;
    font-weight: 800;
    color: #13221e;
}

.walkin-notice__body {
    margin: 0;
    font-size: 0.92rem;
    line-height: 1.55;
    color: #3f5550;
}

.walkin-reception-box {
    width: 100%;
    display: flex;
    align-items: flex-start;
    gap: 0.55rem;
    text-align: left;
    padding: 0.7rem 0.85rem;
    border-radius: 12px;
    background: #ffffff;
    border: 1px solid #f5dfa2;
    color: #78350f;
    font-size: 0.83rem;
    font-weight: 600;
    line-height: 1.45;
}

.walkin-reception-box svg {
    flex-shrink: 0;
    margin-top: 0.1rem;
    color: #b45309;
}

.walkin-notice__actions {
    width: 100%;
    display: flex;
    flex-direction: column;
    gap: 0.55rem;
    margin-top: 0.25rem;
}

.walkin-cta {
    width: 100%;
    min-height: 3.1rem;
    padding: 0.65rem 1rem;
    border-radius: 12px;
    font-size: 0.98rem;
    font-weight: 700;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    transition:
        background-color 0.15s ease,
        border-color 0.15s ease;
}

.walkin-cta--primary {
    background: #0f766e;
    color: #ffffff;
    border: 1px solid #0f766e;
}

.walkin-cta--primary:hover {
    background: #115e59;
    border-color: #115e59;
}

.walkin-cta--secondary {
    background: #ffffff;
    color: #0f766e;
    border: 1px solid #c5dfd8;
}

.walkin-cta--secondary:hover {
    background: #eef8f5;
}

.walkin-secondary-links {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding-top: 0.25rem;
    font-size: 0.88rem;
}

.walkin-back-link {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    border: none;
    background: transparent;
    color: #46615b;
    font-family: inherit;
    font-size: 0.88rem;
    font-weight: 700;
    cursor: pointer;
    padding: 0.2rem 0;
}

.walkin-back-link:hover {
    color: #0f766e;
}

/* Primary Submit + Legal + Footer */
.walkin-submit {
    min-height: 3.3rem;
    border-radius: 12px !important;
    font-size: 1.05rem !important;
    font-weight: 700 !important;
}

.walkin-legal {
    margin: 0.15rem 0 0;
    padding-top: 0.7rem;
    border-top: 1px solid #e7f0ec;
    font-size: 0.84rem;
    line-height: 1.5;
    color: #4b615a;
    text-align: center;
}

.walkin-legal-link {
    color: #0f766e;
    font-weight: 700;
    text-decoration: underline;
    text-underline-offset: 2px;
}

.walkin-footer {
    text-align: center;
    font-size: 0.92rem;
    color: #475569;
}
</style>
