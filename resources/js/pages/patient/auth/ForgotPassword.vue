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
            <span>Account Password Recovery</span>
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
    padding: 0.36rem 0.85rem;
    border-radius: 999px;
    background: var(--mc-brand-soft, #e9f7f2);
    border: 1px solid var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
    font-size: 0.8rem;
    font-weight: 600;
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
    font-size: 0.84rem;
    font-weight: 600;
    color: var(--mc-ink-3, #7b8a90);
}

.care-step__num {
    width: 1.6rem;
    height: 1.6rem;
    border-radius: 999px;
    border: 1px solid var(--mc-line-strong, rgba(15, 23, 26, 0.13));
    background: var(--mc-subtle, #f5f7f6);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.78rem;
    font-weight: 700;
}

.care-step.is-active {
    color: var(--mc-ink, #11181c);
}

.care-step.is-active .care-step__num {
    border-color: var(--mc-pill-dark, #141c1f);
    background: var(--mc-pill-dark, #141c1f);
    color: var(--mc-pill-dark-ink, #ffffff);
}

.care-step.is-done {
    color: var(--mc-brand, #0b6e5c);
}

.care-step.is-done .care-step__num {
    border-color: var(--mc-brand-border, #bfe8db);
    background: var(--mc-brand-soft, #e9f7f2);
    color: var(--mc-brand, #0b6e5c);
}

.care-step__line {
    flex: 1;
    height: 1px;
    background: var(--mc-line, rgba(15, 23, 26, 0.08));
}

.care-reset :deep(.field label) {
    font-size: 0.9rem;
    font-weight: 600;
    color: var(--mc-ink, #11181c);
}

.care-reset :deep(.p-inputtext),
.care-reset :deep(.p-password-input) {
    min-height: 2.95rem;
    font-size: 0.98rem;
    border-radius: var(--mc-radius-control, 12px);
}

.care-otp-wrap {
    padding: 0.3rem 0;
}

.care-reset__submit {
    min-height: 3rem;
    border-radius: 999px !important;
    font-size: 0.96rem !important;
    font-weight: 600 !important;
    background: var(--mc-pill-dark, #141c1f) !important;
    border-color: var(--mc-pill-dark, #141c1f) !important;
    color: var(--mc-pill-dark-ink, #ffffff) !important;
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
    color: var(--mc-brand, #0b6e5c);
    font-size: 0.95rem;
    font-weight: 700;
    cursor: pointer;
}

.care-link-btn:hover:not(:disabled) {
    text-decoration: underline;
}

.care-link-btn:disabled {
    color: var(--mc-ink-2, #4b5c62);
    cursor: not-allowed;
    opacity: 0.75;
}

.care-reset__footer {
    text-align: center;
    font-size: 0.95rem;
    color: var(--mc-ink-2, #4b5c62);
}
</style>
