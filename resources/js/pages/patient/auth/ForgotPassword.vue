<script setup lang="ts">
import { Form, Head, router, setLayoutProps } from '@inertiajs/vue3';
import Button from 'primevue/button';
import InputOtp from 'primevue/inputotp';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
    watchEffect,
} from 'vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { login as patientLogin } from '@/routes/patient';
import {
    cancel as cancelOtp,
    reset as resetOtpPassword,
    send as sendOtp,
    verify as verifyOtp,
} from '@/routes/patient/password/otp';

type ResetStep = 'request' | 'verify' | 'reset';

const props = withDefaults(
    defineProps<{
        step?: ResetStep;
        maskedMobile?: string | null;
        resendAvailableAt?: number | null;
        status?: string | null;
    }>(),
    {
        step: 'request',
        maskedMobile: null,
        resendAvailableAt: null,
        status: null,
    },
);

const otp = ref('');
const resending = ref(false);
const nowUnix = ref(Math.floor(Date.now() / 1000));
let countdownTimer: ReturnType<typeof setInterval> | null = null;

const cooldownSeconds = computed<number>(() => {
    if (!props.resendAvailableAt) {
        return 0;
    }

    return Math.max(0, props.resendAvailableAt - nowUnix.value);
});

const stepIndex = computed<number>(() => {
    if (props.step === 'verify') {
        return 2;
    }

    if (props.step === 'reset') {
        return 3;
    }

    return 1;
});

watch(
    () => props.step,
    (nextStep) => {
        if (nextStep !== 'verify') {
            otp.value = '';
        }
    },
);

watchEffect(() => {
    if (props.step === 'verify') {
        setLayoutProps({
            title: 'Enter SMS OTP',
            description: props.maskedMobile
                ? `We sent a 6-digit code to ${props.maskedMobile}`
                : 'Enter the 6-digit SMS code sent to your phone',
        });

        return;
    }

    if (props.step === 'reset') {
        setLayoutProps({
            title: 'Set new password',
            description: 'Enter a new password (at least 8 characters)',
        });

        return;
    }

    setLayoutProps({
        title: 'Reset password',
        description:
            'Enter your registered phone number to get a 6-digit SMS OTP',
    });
});

onMounted(() => {
    countdownTimer = setInterval(() => {
        nowUnix.value = Math.floor(Date.now() / 1000);
    }, 1000);
});

onBeforeUnmount(() => {
    if (countdownTimer) {
        clearInterval(countdownTimer);
        countdownTimer = null;
    }
});

function handleResend(): void {
    if (resending.value || cooldownSeconds.value > 0) {
        return;
    }

    resending.value = true;
    router.post(
        sendOtp.url(),
        { resend: true },
        {
            preserveScroll: true,
            onFinish: () => {
                resending.value = false;
            },
        },
    );
}

function handleStartOver(): void {
    otp.value = '';
    router.post(cancelOtp.url(), {}, { preserveScroll: true });
}
</script>

<template>
    <div class="care-reset">
        <Head title="Reset Password" />

        <div class="care-reset__badge">
            <i class="pi pi-shield"></i>
            <span>Patient Password Recovery</span>
        </div>

        <div class="care-stepper" aria-label="Password reset steps">
            <div
                class="care-step"
                :class="{
                    'is-active': stepIndex === 1,
                    'is-done': stepIndex > 1,
                }"
            >
                <span class="care-step__num">1</span>
                <span>Phone</span>
            </div>
            <span class="care-step__line" />
            <div
                class="care-step"
                :class="{
                    'is-active': stepIndex === 2,
                    'is-done': stepIndex > 2,
                }"
            >
                <span class="care-step__num">2</span>
                <span>OTP</span>
            </div>
            <span class="care-step__line" />
            <div class="care-step" :class="{ 'is-active': stepIndex === 3 }">
                <span class="care-step__num">3</span>
                <span>Password</span>
            </div>
        </div>

        <Message v-if="status" severity="success" :closable="false">
            {{ status }}
        </Message>

        <Form
            v-if="step === 'request'"
            v-bind="sendOtp.form()"
            v-slot="{ errors, processing }"
            class="auth-form"
        >
            <div class="form-grid">
                <div class="field">
                    <label for="identifier"
                        >Registered Phone Number or Email</label
                    >
                    <InputText
                        id="identifier"
                        type="text"
                        name="identifier"
                        required
                        autofocus
                        autocomplete="tel"
                        placeholder="e.g. 9876543210"
                        fluid
                        :invalid="!!errors.identifier"
                    />
                    <InputError :message="errors.identifier" />
                </div>

                <Button
                    type="submit"
                    label="Send OTP"
                    icon="pi pi-mobile"
                    :loading="processing"
                    fluid
                    class="care-reset__submit"
                    data-test="patient-send-otp-button"
                />
            </div>
        </Form>

        <Form
            v-else-if="step === 'verify'"
            v-bind="verifyOtp.form()"
            :transform="(data) => ({ ...data, otp })"
            @error="otp = ''"
            v-slot="{ errors, processing }"
            class="auth-form"
        >
            <input type="hidden" name="otp" :value="otp" />

            <div class="form-grid">
                <div class="field">
                    <label for="patient-otp">6-Digit OTP</label>
                    <div class="care-otp-wrap">
                        <InputOtp
                            id="patient-otp"
                            v-model="otp"
                            :length="6"
                            integer-only
                            fluid
                        />
                    </div>
                    <InputError :message="errors.otp" />
                </div>

                <Button
                    type="submit"
                    label="Verify OTP"
                    icon="pi pi-check"
                    :loading="processing"
                    :disabled="otp.length < 6"
                    fluid
                    class="care-reset__submit"
                    data-test="patient-verify-otp-button"
                />

                <div class="care-secondary-actions">
                    <button
                        type="button"
                        class="care-link-btn"
                        :disabled="resending || cooldownSeconds > 0"
                        data-test="patient-resend-otp-button"
                        @click="handleResend"
                    >
                        <template v-if="cooldownSeconds > 0">
                            Resend OTP in {{ cooldownSeconds }}s
                        </template>
                        <template v-else>
                            {{ resending ? 'Sending...' : 'Resend OTP' }}
                        </template>
                    </button>

                    <button
                        type="button"
                        class="care-link-btn"
                        @click="handleStartOver"
                    >
                        Change phone number
                    </button>
                </div>
            </div>
        </Form>

        <Form
            v-else
            v-bind="resetOtpPassword.form()"
            :reset-on-success="['password', 'password_confirmation']"
            v-slot="{ errors, processing }"
            class="auth-form"
        >
            <div class="form-grid">
                <div class="field">
                    <label for="password">New Password</label>
                    <PasswordInput
                        id="password"
                        name="password"
                        required
                        autofocus
                        autocomplete="new-password"
                        placeholder="At least 8 characters"
                        :invalid="!!errors.password"
                    />
                    <InputError :message="errors.password" />
                </div>

                <div class="field">
                    <label for="password_confirmation">Confirm Password</label>
                    <PasswordInput
                        id="password_confirmation"
                        name="password_confirmation"
                        required
                        autocomplete="new-password"
                        placeholder="Re-enter your new password"
                        :invalid="!!errors.password_confirmation"
                    />
                    <InputError :message="errors.password_confirmation" />
                </div>

                <Button
                    type="submit"
                    label="Update Password"
                    icon="pi pi-check-circle"
                    :loading="processing"
                    fluid
                    class="care-reset__submit"
                    data-test="patient-reset-password-button"
                />
            </div>
        </Form>

        <div class="care-reset__footer">
            Remember your password?
            <TextLink :href="patientLogin()">Back to Sign In</TextLink>
        </div>
    </div>
</template>

<style scoped>
.care-reset {
    display: flex;
    flex-direction: column;
    gap: 1.15rem;
}

.care-reset__badge {
    display: inline-flex;
    align-items: center;
    align-self: flex-start;
    gap: 0.45rem;
    padding: 0.4rem 0.85rem;
    border-radius: 999px;
    background: #eef7f3;
    border: 1px solid #cce3d8;
    color: #0f766e;
    font-size: 0.9rem;
    font-weight: 700;
}

.care-stepper {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.care-step {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.9rem;
    font-weight: 700;
    color: #64748b;
}

.care-step__num {
    width: 1.65rem;
    height: 1.65rem;
    border-radius: 999px;
    border: 1.5px solid #cbd5e1;
    background: #ffffff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.82rem;
    font-weight: 800;
}

.care-step.is-active {
    color: #0f766e;
}

.care-step.is-active .care-step__num {
    border-color: #0f766e;
    background: #0f766e;
    color: #ffffff;
}

.care-step.is-done {
    color: #059669;
}

.care-step.is-done .care-step__num {
    border-color: #10b981;
    background: #ecfdf5;
    color: #059669;
}

.care-step__line {
    flex: 1;
    height: 2px;
    background: #e2e8f0;
}

.care-reset :deep(.field label) {
    font-size: 1rem;
    font-weight: 700;
    color: #13221e;
}

.care-reset :deep(.p-inputtext),
.care-reset :deep(.p-password-input) {
    min-height: 3.25rem;
    font-size: 1.08rem;
    border-radius: 12px;
}

.care-otp-wrap {
    padding: 0.3rem 0;
}

.care-reset__submit {
    min-height: 3.3rem;
    border-radius: 12px !important;
    font-size: 1.08rem !important;
    font-weight: 700 !important;
}

.care-secondary-actions {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.care-link-btn {
    border: none;
    background: transparent;
    padding: 0.25rem 0;
    color: #0f766e;
    font-size: 0.95rem;
    font-weight: 700;
    cursor: pointer;
}

.care-link-btn:hover:not(:disabled) {
    text-decoration: underline;
}

.care-link-btn:disabled {
    color: #64748b;
    cursor: not-allowed;
    opacity: 0.75;
}

.care-reset__footer {
    text-align: center;
    font-size: 0.95rem;
    color: #475569;
}
</style>
