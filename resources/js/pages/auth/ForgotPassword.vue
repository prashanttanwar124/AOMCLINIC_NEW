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
import { login } from '@/routes';
import {
    cancel as cancelOtp,
    reset as resetOtpPassword,
    send as sendOtp,
    verify as verifyOtp,
} from '@/routes/admin/password/otp';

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
            title: 'Verify OTP',
            description: props.maskedMobile
                ? `Enter the 6-digit SMS code sent to ${props.maskedMobile}`
                : 'Enter the 6-digit SMS code sent to your registered mobile number',
        });

        return;
    }

    if (props.step === 'reset') {
        setLayoutProps({
            title: 'Create new password',
            description: 'Choose a strong new password for your staff account',
        });

        return;
    }

    setLayoutProps({
        title: 'Forgot password',
        description:
            'Enter your registered mobile number or staff email to receive an SMS OTP',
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
    <div class="otp-reset">
        <Head title="Forgot password" />

        <div class="otp-stepper" aria-label="Password reset steps">
            <div
                class="otp-step"
                :class="{
                    'is-active': stepIndex === 1,
                    'is-done': stepIndex > 1,
                }"
            >
                <span class="otp-step__num">1</span>
                <span class="otp-step__label">Account</span>
            </div>
            <span class="otp-step__line" />
            <div
                class="otp-step"
                :class="{
                    'is-active': stepIndex === 2,
                    'is-done': stepIndex > 2,
                }"
            >
                <span class="otp-step__num">2</span>
                <span class="otp-step__label">OTP</span>
            </div>
            <span class="otp-step__line" />
            <div class="otp-step" :class="{ 'is-active': stepIndex === 3 }">
                <span class="otp-step__num">3</span>
                <span class="otp-step__label">Password</span>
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
            <div class="field">
                <label for="identifier">Mobile Number or Staff Email</label>
                <InputText
                    id="identifier"
                    type="text"
                    name="identifier"
                    required
                    autofocus
                    autocomplete="username"
                    placeholder="9876543210 or staff@clinic.com"
                    fluid
                    :invalid="!!errors.identifier"
                />
                <InputError :message="errors.identifier" />
            </div>

            <Button
                type="submit"
                label="Send OTP via SMS"
                icon="pi pi-mobile"
                :loading="processing"
                fluid
                data-test="admin-send-otp-button"
            />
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

            <div class="field">
                <label for="admin-otp">6-Digit SMS OTP</label>
                <div class="otp-input-wrap">
                    <InputOtp
                        id="admin-otp"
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
                data-test="admin-verify-otp-button"
            />

            <div class="otp-secondary-actions">
                <button
                    type="button"
                    class="otp-link-btn"
                    :disabled="resending || cooldownSeconds > 0"
                    data-test="admin-resend-otp-button"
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
                    class="otp-link-btn"
                    @click="handleStartOver"
                >
                    Use a different account
                </button>
            </div>
        </Form>

        <Form
            v-else
            v-bind="resetOtpPassword.form()"
            :reset-on-success="['password', 'password_confirmation']"
            v-slot="{ errors, processing }"
            class="auth-form"
        >
            <div class="field">
                <label for="password">New Password</label>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    autofocus
                    autocomplete="new-password"
                    placeholder="Enter new password"
                    :invalid="!!errors.password"
                />
                <InputError :message="errors.password" />
            </div>

            <div class="field">
                <label for="password_confirmation">Confirm New Password</label>
                <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    required
                    autocomplete="new-password"
                    placeholder="Re-enter new password"
                    :invalid="!!errors.password_confirmation"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <Button
                type="submit"
                label="Update Password"
                icon="pi pi-lock"
                :loading="processing"
                fluid
                data-test="admin-reset-password-button"
            />
        </Form>

        <div class="form-footer">
            Remember your password?
            <TextLink :href="login()">Back to sign in</TextLink>
        </div>
    </div>
</template>

<style scoped>
.otp-reset {
    display: flex;
    flex-direction: column;
    gap: 1.15rem;
}

.otp-stepper {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.45rem;
}

.otp-step {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.8rem;
    font-weight: 600;
    color: var(--text-secondary-color);
}

.otp-step__num {
    width: 1.6rem;
    height: 1.6rem;
    border-radius: 999px;
    border: 1px solid var(--mc-line-strong, rgba(15, 23, 26, 0.13));
    background: var(--mc-subtle, #f5f7f6);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.75rem;
    font-weight: 700;
}

.otp-step.is-active {
    color: var(--mc-ink, #11181c);
}

.otp-step.is-active .otp-step__num {
    border-color: var(--mc-pill-dark, #141c1f);
    background: var(--mc-pill-dark, #141c1f);
    color: var(--mc-pill-dark-ink, #ffffff);
}

.otp-step.is-done {
    color: var(--mc-brand, #0b6e5c);
}

.otp-step.is-done .otp-step__num {
    border-color: var(--mc-brand-border, #bfe8db);
    background: var(--mc-brand-soft, #e9f7f2);
    color: var(--mc-brand, #0b6e5c);
}

.otp-step__line {
    flex: 1;
    height: 1px;
    background: var(--mc-line, rgba(15, 23, 26, 0.08));
}

.otp-reset :deep(.p-button:not(.p-button-icon-only)) {
    min-height: 2.95rem;
    border-radius: 999px !important;
    background: var(--mc-pill-dark, #141c1f) !important;
    border-color: var(--mc-pill-dark, #141c1f) !important;
    color: var(--mc-pill-dark-ink, #ffffff) !important;
}

.otp-input-wrap {
    padding: 0.25rem 0;
}

.otp-secondary-actions {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.otp-link-btn {
    border: none;
    background: transparent;
    padding: 0;
    color: var(--primary-color);
    font-size: 0.84rem;
    font-weight: 600;
    cursor: pointer;
}

.otp-link-btn:hover:not(:disabled) {
    text-decoration: underline;
}

.otp-link-btn:disabled {
    color: var(--text-secondary-color);
    cursor: not-allowed;
    opacity: 0.75;
}
</style>
