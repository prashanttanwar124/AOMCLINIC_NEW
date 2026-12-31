<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowRight,
    Check,
    CheckCircle2,
    KeyRound,
    LogOut,
    ShieldCheck,
    Smartphone,
} from '@lucide/vue';
import Button from 'primevue/button';
import Divider from 'primevue/divider';
import { useToast } from 'primevue/usetoast';
import { computed, reactive } from 'vue';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { useAdminHeaderTeleport } from '@/composables/useAdminHeaderTeleport';
import http, { extractErrors, pushToast } from '@/lib/http';
import { dashboard } from '@/routes';
import { edit as editProfile } from '@/routes/profile';
import { edit } from '@/routes/security';

const props = withDefaults(
    defineProps<{
        passwordRules: string;
        passwordChangedAt?: string | null;
        hasRecoveryPhone?: boolean;
        maskedRecoveryPhone?: string | null;
    }>(),
    {
        passwordChangedAt: null,
        hasRecoveryPhone: false,
        maskedRecoveryPhone: null,
    },
);

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard(),
            },
            {
                title: 'Security',
                href: edit(),
            },
        ],
    },
});

const canTeleportActions = useAdminHeaderTeleport();
const toast = useToast();

const form = reactive({
    current_password: '',
    password: '',
    password_confirmation: '',
    errors: {} as Record<string, string>,
    processing: false,
});

const hasMinLength = computed<boolean>(() => form.password.length >= 8);
const hasMixedCase = computed<boolean>(
    () => /[a-z]/.test(form.password) && /[A-Z]/.test(form.password),
);
const hasNumberOrSymbol = computed<boolean>(() =>
    /[\d\W_]/.test(form.password),
);
const passwordsMatch = computed<boolean>(
    () =>
        form.password.length > 0 &&
        form.password === form.password_confirmation,
);

const strengthScore = computed<number>(() => {
    if (!form.password) {
        return 0;
    }

    let score = 0;

    if (hasMinLength.value) {
        score += 1;
    }

    if (form.password.length >= 12) {
        score += 1;
    }

    if (hasMixedCase.value) {
        score += 1;
    }

    if (hasNumberOrSymbol.value) {
        score += 1;
    }

    return score;
});

const strengthMeta = computed<{ label: string; tone: string }>(() => {
    if (strengthScore.value <= 1) {
        return { label: 'Weak', tone: 'is-weak' };
    }

    if (strengthScore.value === 2) {
        return { label: 'Fair', tone: 'is-fair' };
    }

    if (strengthScore.value === 3) {
        return { label: 'Good', tone: 'is-good' };
    }

    return { label: 'Strong', tone: 'is-strong' };
});

const submit = async (): Promise<void> => {
    if (form.processing) {
        return;
    }

    form.processing = true;
    form.errors = {};

    try {
        const { data } = await http.put(SecurityController.update.url(), {
            current_password: form.current_password,
            password: form.password,
            password_confirmation: form.password_confirmation,
        });

        pushToast(toast, data.toast);
        form.current_password = '';
        form.password = '';
        form.password_confirmation = '';
        router.reload({ only: ['passwordChangedAt'] });
    } catch (error) {
        form.errors = extractErrors(error);
        form.password = '';
        form.password_confirmation = '';
        form.current_password = '';
    } finally {
        form.processing = false;
    }
};
</script>

<template>
    <div class="security-grid">
        <Head title="Security" />

        <Teleport v-if="canTeleportActions" to="#admin-header-actions">
            <Button
                type="button"
                label="Update Password"
                severity="primary"
                size="small"
                class="security-header-btn"
                :loading="form.processing"
                @click="submit"
            >
                <template #icon>
                    <span class="security-btn-icon" aria-hidden="true">
                        <Check
                            :size="15"
                            :stroke-width="1.65"
                        />
                    </span>
                </template>
            </Button>
        </Teleport>

        <!-- Left Column: Update Password Form -->
        <div class="security-main-col">
            <article class="page-card security-card">
                <header class="security-card__header">
                    <span class="security-card__icon is-teal" aria-hidden="true">
                        <KeyRound
                            :size="19"
                            :stroke-width="1.65"
                        />
                    </span>
                    <div>
                        <h2 class="security-card__title">Update Password</h2>
                        <p class="security-card__subtitle">
                            Use a strong, unique password to protect patient
                            records and clinic operations.
                        </p>
                    </div>
                </header>

                <Divider class="security-divider" />

                <form class="security-form" @submit.prevent="submit">
                    <div class="field">
                        <label for="current_password" class="field-label">
                            Current Password
                            <span class="required-mark">*</span>
                        </label>
                        <PasswordInput
                            id="current_password"
                            v-model="form.current_password"
                            name="current_password"
                            autocomplete="current-password"
                            placeholder="Enter your current password"
                            :invalid="Boolean(form.errors.current_password)"
                        />
                        <InputError :message="form.errors.current_password" />
                    </div>

                    <div class="security-form__grid">
                        <div class="field">
                            <label for="password" class="field-label">
                                New Password
                                <span class="required-mark">*</span>
                            </label>
                            <PasswordInput
                                id="password"
                                v-model="form.password"
                                name="password"
                                placeholder="Enter new password"
                                disable-autofill
                                :invalid="Boolean(form.errors.password)"
                            />
                            <InputError :message="form.errors.password" />
                        </div>

                        <div class="field">
                            <label
                                for="password_confirmation"
                                class="field-label"
                            >
                                Confirm New Password
                                <span class="required-mark">*</span>
                            </label>
                            <PasswordInput
                                id="password_confirmation"
                                v-model="form.password_confirmation"
                                name="password_confirmation"
                                placeholder="Re-enter new password"
                                disable-autofill
                                :invalid="
                                    Boolean(form.errors.password_confirmation)
                                "
                            />
                            <InputError
                                :message="form.errors.password_confirmation"
                            />
                        </div>
                    </div>

                    <!-- Live Password Readiness Panel -->
                    <div class="password-checklist-box">
                        <div class="password-checklist-box__top">
                            <span class="password-checklist-box__label">
                                Password Readiness
                            </span>
                            <span
                                v-if="form.password"
                                class="strength-pill"
                                :class="strengthMeta.tone"
                            >
                                {{ strengthMeta.label }}
                            </span>
                        </div>

                        <div
                            v-if="form.password"
                            class="strength-bar-track"
                            aria-hidden="true"
                        >
                            <span
                                v-for="step in 4"
                                :key="step"
                                class="strength-bar-segment"
                                :class="
                                    step <= strengthScore
                                        ? strengthMeta.tone
                                        : ''
                                "
                            ></span>
                        </div>

                        <div class="password-criteria-grid">
                            <span
                                class="criteria-chip"
                                :class="{ 'is-met': hasMinLength }"
                            >
                                <span
                                    class="security-inline-icon"
                                    aria-hidden="true"
                                >
                                    <Check
                                        :size="12"
                                        :stroke-width="1.65"
                                    />
                                </span>
                                <span>8+ characters</span>
                            </span>

                            <span
                                class="criteria-chip"
                                :class="{ 'is-met': hasMixedCase }"
                            >
                                <span
                                    class="security-inline-icon"
                                    aria-hidden="true"
                                >
                                    <Check
                                        :size="12"
                                        :stroke-width="1.65"
                                    />
                                </span>
                                <span>Upper & lowercase</span>
                            </span>

                            <span
                                class="criteria-chip"
                                :class="{ 'is-met': hasNumberOrSymbol }"
                            >
                                <span
                                    class="security-inline-icon"
                                    aria-hidden="true"
                                >
                                    <Check
                                        :size="12"
                                        :stroke-width="1.65"
                                    />
                                </span>
                                <span>Number or symbol</span>
                            </span>

                            <span
                                class="criteria-chip"
                                :class="{ 'is-met': passwordsMatch }"
                            >
                                <span
                                    class="security-inline-icon"
                                    aria-hidden="true"
                                >
                                    <Check
                                        :size="12"
                                        :stroke-width="1.65"
                                    />
                                </span>
                                <span>Passwords match</span>
                            </span>
                        </div>
                    </div>

                    <footer class="security-card__footer">
                        <span class="session-logout-note">
                            <span
                                class="security-inline-icon"
                                aria-hidden="true"
                            >
                                <LogOut
                                    :size="13"
                                    :stroke-width="1.65"
                                />
                            </span>
                            <span>
                                Other signed-in devices will be logged out
                                automatically.
                            </span>
                        </span>

                        <Button
                            type="submit"
                            label="Update Password"
                            severity="primary"
                            size="small"
                            class="security-submit-btn"
                            :loading="form.processing"
                            data-test="update-password-button"
                        >
                            <template #icon>
                                <span
                                    class="security-btn-icon"
                                    aria-hidden="true"
                                >
                                    <Check
                                        :size="15"
                                        :stroke-width="1.65"
                                    />
                                </span>
                            </template>
                        </Button>
                    </footer>
                </form>
            </article>
        </div>

        <!-- Right Column: Security Overview -->
        <aside class="security-side-col">
            <article class="page-card security-card">
                <header class="security-card__header">
                    <span
                        class="security-card__icon is-emerald"
                        aria-hidden="true"
                    >
                        <ShieldCheck
                            :size="19"
                            :stroke-width="1.65"
                        />
                    </span>
                    <div>
                        <h3 class="security-card__title">Account Protection</h3>
                        <p class="security-card__subtitle">
                            Live security posture for your clinic login.
                        </p>
                    </div>
                </header>

                <Divider class="security-divider" />

                <ul class="protection-list">
                    <li class="protection-row">
                        <span
                            class="protection-row__icon is-emerald"
                            aria-hidden="true"
                        >
                            <CheckCircle2
                                :size="15"
                                :stroke-width="1.65"
                            />
                        </span>
                        <div class="protection-row__copy">
                            <strong>Password Protection</strong>
                            <span>
                                {{
                                    props.passwordChangedAt
                                        ? `Last updated ${props.passwordChangedAt} IST`
                                        : 'Active password protection enabled'
                                }}
                            </span>
                        </div>
                    </li>

                    <li class="protection-row">
                        <span
                            class="protection-row__icon is-teal"
                            aria-hidden="true"
                        >
                            <LogOut
                                :size="15"
                                :stroke-width="1.65"
                            />
                        </span>
                        <div class="protection-row__copy">
                            <strong>Automatic Session Reset</strong>
                            <span>
                                Changing your password revokes all other active
                                sessions immediately.
                            </span>
                        </div>
                    </li>

                    <li class="protection-row">
                        <span
                            class="protection-row__icon"
                            :class="
                                props.hasRecoveryPhone
                                    ? 'is-emerald'
                                    : 'is-amber'
                            "
                            aria-hidden="true"
                        >
                            <Smartphone
                                :size="15"
                                :stroke-width="1.65"
                            />
                        </span>
                        <div class="protection-row__copy">
                            <strong>SMS OTP Recovery</strong>
                            <span v-if="props.hasRecoveryPhone">
                                Enabled on
                                {{
                                    props.maskedRecoveryPhone ||
                                    'saved mobile number'
                                }}
                            </span>
                            <span v-else>
                                Add a mobile number in Profile to enable SMS
                                password reset.
                            </span>
                        </div>
                    </li>
                </ul>

                <Link :href="editProfile().url" class="protection-profile-link">
                    <span>{{
                        props.hasRecoveryPhone
                            ? 'Update Recovery Mobile in Profile'
                            : 'Add Recovery Mobile in Profile'
                    }}</span>
                    <span class="security-inline-icon" aria-hidden="true">
                        <ArrowRight
                            :size="15"
                            :stroke-width="1.65"
                        />
                    </span>
                </Link>
            </article>
        </aside>
    </div>
</template>

<style scoped>
.security-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.48fr) minmax(270px, 0.88fr);
    gap: 1.25rem;
    align-items: start;
}

@media (max-width: 980px) {
    .security-grid {
        grid-template-columns: 1fr;
    }
}

.security-main-col,
.security-side-col {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
    min-width: 0;
}

.security-card {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    padding: 1.5rem;
    border-radius: var(--mc-radius-card, 20px);
    background-color: var(--mc-glass-bg);
    background-image: var(--mc-glass-sheen);
    border: 1px solid var(--mc-glass-border);
    box-shadow: var(--mc-glass-shadow);
}

.security-card__header {
    display: flex;
    align-items: flex-start;
    gap: 0.85rem;
}

.security-card__icon {
    width: 2.6rem;
    height: 2.6rem;
    border-radius: 12px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.security-card__icon.is-teal {
    background: var(--mc-badge-sky-bg, #e8f4fd);
    color: var(--mc-badge-sky-ink, #0284c7);
}

.security-card__icon.is-emerald {
    background: var(--mc-badge-mint-bg, #e6f7f1);
    color: var(--mc-badge-mint-ink, #0b6e5c);
}

:global(html.app-dark .security-card__icon.is-teal) {
    background: color-mix(in srgb, #38bdf8 16%, var(--mc-surface));
    color: #7dd3fc;
}

:global(html.app-dark .security-card__icon.is-emerald) {
    background: color-mix(in srgb, #1ec4a5 16%, var(--mc-surface));
    color: #5eead4;
}

.security-card__title {
    margin: 0;
    font-size: 1.02rem;
    font-weight: 700;
    color: var(--text-color);
    line-height: 1.3;
}

.security-card__subtitle {
    margin: 0.18rem 0 0;
    font-size: 0.82rem;
    color: var(--text-secondary-color);
    line-height: 1.45;
}

.security-divider {
    margin: 1rem 0 !important;
}

.security-form {
    display: flex;
    flex-direction: column;
    gap: 1.1rem;
}

.security-form__grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 1rem;
}

@media (max-width: 640px) {
    .security-form__grid {
        grid-template-columns: 1fr;
    }
}

.field {
    display: flex;
    flex-direction: column;
    gap: 0.42rem;
}

.field-label {
    font-size: 0.8rem;
    font-weight: 700;
    color: var(--text-color);
}

.required-mark {
    color: #ef4444;
}

/* Password Readiness Box */
.password-checklist-box {
    display: flex;
    flex-direction: column;
    gap: 0.7rem;
    padding: 1rem 1.15rem;
    border-radius: var(--mc-radius-inner, 14px);
    border: 1px solid var(--mc-line);
    background: var(--mc-subtle);
}

.password-checklist-box__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.password-checklist-box__label {
    font-size: 0.75rem;
    font-weight: 700;
    color: var(--text-secondary-color);
    text-transform: uppercase;
    letter-spacing: 0.04em;
}

.strength-pill {
    padding: 0.12rem 0.55rem;
    border-radius: 999px;
    font-size: 0.68rem;
    font-weight: 800;
}

.strength-pill.is-weak {
    background: color-mix(in srgb, #ef4444 13%, var(--surface-card));
    color: #dc2626;
}

.strength-pill.is-fair {
    background: color-mix(in srgb, #f59e0b 14%, var(--surface-card));
    color: #b45309;
}

.strength-pill.is-good {
    background: color-mix(in srgb, #0284c7 13%, var(--surface-card));
    color: #0369a1;
}

.strength-pill.is-strong {
    background: color-mix(in srgb, #10b981 14%, var(--surface-card));
    color: #059669;
}

.strength-bar-track {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 0.35rem;
}

.strength-bar-segment {
    height: 0.32rem;
    border-radius: 999px;
    background: var(--surface-border);
    transition: background-color 0.18s ease;
}

.strength-bar-segment.is-weak {
    background: #ef4444;
}

.strength-bar-segment.is-fair {
    background: #f59e0b;
}

.strength-bar-segment.is-good {
    background: #0284c7;
}

.strength-bar-segment.is-strong {
    background: #10b981;
}

.password-criteria-grid {
    display: flex;
    flex-wrap: wrap;
    gap: 0.45rem;
}

.criteria-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.24rem 0.6rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-secondary-color);
    font-size: 0.72rem;
    font-weight: 600;
    transition:
        border-color 0.16s ease,
        color 0.16s ease,
        background-color 0.16s ease;
}

.criteria-chip.is-met {
    border-color: color-mix(in srgb, #10b981 36%, var(--surface-border));
    background: color-mix(in srgb, #10b981 10%, var(--surface-card));
    color: #059669;
}

.security-card__footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.85rem;
    flex-wrap: wrap;
    padding-top: 0.75rem;
    border-top: 1px solid var(--surface-border);
}

.session-logout-note {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.76rem;
    color: var(--text-secondary-color);
}

.security-header-btn,
.security-submit-btn {
    width: auto !important;
    white-space: nowrap;
}

.security-btn-icon,
.security-inline-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    line-height: 1;
    flex-shrink: 0;
}

/* Right Side Account Protection Card */
.protection-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 0.9rem;
}

.protection-row {
    display: flex;
    align-items: flex-start;
    gap: 0.75rem;
}

.protection-row__icon {
    width: 2.2rem;
    height: 2.2rem;
    border-radius: 11px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.protection-row__icon.is-emerald {
    background: var(--mc-badge-mint-bg, #e6f7f1);
    color: var(--mc-badge-mint-ink, #0b6e5c);
}

.protection-row__icon.is-teal {
    background: var(--mc-badge-sky-bg, #e8f4fd);
    color: var(--mc-badge-sky-ink, #0284c7);
}

.protection-row__icon.is-amber {
    background: var(--mc-badge-amber-bg, #fef6df);
    color: var(--mc-badge-amber-ink, #b45309);
}

:global(html.app-dark .protection-row__icon.is-emerald) {
    background: color-mix(in srgb, #1ec4a5 16%, var(--mc-surface));
    color: #5eead4;
}

:global(html.app-dark .protection-row__icon.is-teal) {
    background: color-mix(in srgb, #38bdf8 16%, var(--mc-surface));
    color: #7dd3fc;
}

:global(html.app-dark .protection-row__icon.is-amber) {
    background: color-mix(in srgb, #f59e0b 16%, var(--mc-surface));
    color: #fcd34d;
}

.protection-row__copy {
    display: flex;
    flex-direction: column;
    gap: 0.14rem;
    min-width: 0;
}

.protection-row__copy strong {
    font-size: 0.84rem;
    font-weight: 700;
    color: var(--text-color);
}

.protection-row__copy span {
    font-size: 0.76rem;
    color: var(--text-secondary-color);
    line-height: 1.45;
}

.protection-profile-link {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    margin-top: 1.1rem;
    padding: 0.72rem 1rem;
    border-radius: 999px;
    border: 1px solid var(--mc-line);
    background: var(--mc-subtle);
    color: var(--mc-ink);
    font-size: 0.8rem;
    font-weight: 700;
    text-decoration: none;
    transition:
        border-color 0.15s ease,
        color 0.15s ease,
        background-color 0.15s ease;
}

.protection-profile-link:hover {
    border-color: var(--primary-color);
    color: var(--primary-color);
    background: color-mix(
        in srgb,
        var(--primary-color) 5%,
        var(--surface-card)
    );
}
</style>
