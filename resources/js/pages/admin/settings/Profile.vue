<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    CalendarDays,
    Check,
    CheckCircle2,
    Mail,
    Phone,
    Shield,
    Smartphone,
    UserRound,
} from '@lucide/vue';
import Button from 'primevue/button';
import Divider from 'primevue/divider';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import { useToast } from 'primevue/usetoast';
import { computed, reactive, watch } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import InputError from '@/components/InputError.vue';
import { useAdminHeaderTeleport } from '@/composables/useAdminHeaderTeleport';
import http, { extractErrors, pushToast } from '@/lib/http';
import { sanitizePhoneInput } from '@/lib/sanitizePhone';
import { dashboard } from '@/routes';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import { send } from '@/routes/verification';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard(),
            },
            {
                title: 'Profile',
                href: edit(),
            },
        ],
    },
});

const canTeleportActions = useAdminHeaderTeleport();
const page = usePage();
const toast = useToast();

const user = computed(() => page.props.auth.staff!);
const isAdmin = computed(() => Boolean(page.props.auth.isAdmin));
const formattedRoles = computed<string[]>(() => {
    const rawRoles = (page.props.auth.roles as string[]) ?? [];

    return rawRoles.map((role) =>
        role
            .replace(/[_-]+/g, ' ')
            .replace(/\b\w/g, (char) => char.toUpperCase()),
    );
});

const userInitials = computed<string>(() => {
    const parts = (user.value?.name ?? '').trim().split(/\s+/).filter(Boolean);

    if (parts.length === 0) {
        return 'ST';
    }

    if (parts.length === 1) {
        return parts[0].slice(0, 2).toUpperCase();
    }

    return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase();
});

const memberSinceLabel = computed<string>(() => {
    const raw = user.value?.created_at;

    if (!raw) {
        return 'Active member';
    }

    const parsed = new Date(raw);

    if (Number.isNaN(parsed.getTime())) {
        return 'Active member';
    }

    return new Intl.DateTimeFormat('en-IN', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    }).format(parsed);
});

const form = reactive({
    name: user.value.name,
    email: user.value.email,
    phone: user.value.phone ?? '',
    errors: {} as Record<string, string>,
    processing: false,
});

watch(
    () => user.value,
    (next) => {
        if (!next || form.processing) {
            return;
        }

        form.name = next.name;
        form.email = next.email;
        form.phone = next.phone ?? '';
    },
);

const isDirty = computed<boolean>(
    () =>
        form.name.trim() !== (user.value.name ?? '').trim() ||
        form.email.trim() !== (user.value.email ?? '').trim() ||
        form.phone.trim() !== (user.value.phone ?? '').trim(),
);

const hasSavedPhone = computed<boolean>(
    () => Boolean((user.value.phone ?? '').trim()),
);

function handleProfilePhoneInput(event: Event): void {
    const target = event.target as HTMLInputElement | null;

    if (!target) {
        return;
    }

    const sanitized = sanitizePhoneInput(target.value, true);

    if (target.value !== sanitized) {
        target.value = sanitized;
    }

    form.phone = sanitized;
    delete form.errors.phone;
}

const submit = async (): Promise<void> => {
    if (form.processing) {
        return;
    }

    form.processing = true;
    form.errors = {};

    try {
        const { data } = await http.patch(ProfileController.update.url(), {
            name: form.name,
            email: form.email,
            phone: form.phone,
        });

        pushToast(toast, data.toast);
        router.reload({ only: ['auth'] });
    } catch (error) {
        form.errors = extractErrors(error);
    } finally {
        form.processing = false;
    }
};
</script>

<template>
    <div class="account-grid">
        <Head title="Profile" />

        <Teleport v-if="canTeleportActions" to="#admin-header-actions">
            <Button
                type="button"
                label="Save Changes"
                severity="primary"
                size="small"
                class="account-header-btn"
                :loading="form.processing"
                @click="submit"
            >
                <template #icon>
                    <span class="account-btn-icon" aria-hidden="true">
                        <Check
                            :size="15"
                            :stroke-width="2.4"
                            :absolute-stroke-width="true"
                        />
                    </span>
                </template>
            </Button>
        </Teleport>

        <!-- Left Column: Profile Form -->
        <div class="account-main-col">
            <article class="page-card account-card">
                <header class="account-card__header">
                    <div class="account-card__title-group">
                        <span
                            class="account-card__icon is-teal"
                            aria-hidden="true"
                        >
                            <UserRound
                                :size="19"
                                :stroke-width="2"
                                :absolute-stroke-width="true"
                            />
                        </span>
                        <div>
                            <h2 class="account-card__title">
                                Personal Information
                            </h2>
                            <p class="account-card__subtitle">
                                Update your display name, sign-in email, and SMS
                                recovery mobile number.
                            </p>
                        </div>
                    </div>

                    <span
                        class="account-status-pill"
                        :class="hasSavedPhone ? 'is-success' : 'is-warn'"
                    >
                        <span class="account-inline-icon" aria-hidden="true">
                            <CheckCircle2
                                v-if="hasSavedPhone"
                                :size="13"
                                :stroke-width="2.2"
                                :absolute-stroke-width="true"
                            />
                            <Smartphone
                                v-else
                                :size="13"
                                :stroke-width="2.2"
                                :absolute-stroke-width="true"
                            />
                        </span>
                        <span>{{
                            hasSavedPhone ? 'SMS OTP Ready' : 'No Recovery Mobile'
                        }}</span>
                    </span>
                </header>

                <Divider class="account-divider" />

                <form class="account-form" @submit.prevent="submit">
                    <div class="account-form__grid">
                        <div class="field">
                            <label for="name" class="field-label">
                                Full Name <span class="required-mark">*</span>
                            </label>
                            <InputText
                                id="name"
                                v-model="form.name"
                                name="name"
                                required
                                autocomplete="name"
                                placeholder="e.g. Dr. Appasaheb Waghmare"
                                :invalid="Boolean(form.errors.name)"
                                fluid
                            />
                            <InputError :message="form.errors.name" />
                        </div>

                        <div class="field">
                            <label for="email" class="field-label">
                                Email Address
                                <span class="required-mark">*</span>
                            </label>
                            <InputText
                                id="email"
                                v-model="form.email"
                                type="email"
                                name="email"
                                required
                                autocomplete="username"
                                placeholder="name@clinic.com"
                                :invalid="Boolean(form.errors.email)"
                                fluid
                            />
                            <InputError :message="form.errors.email" />
                        </div>
                    </div>

                    <div class="field">
                        <label for="phone" class="field-label">
                            Mobile Number
                            <span class="field-label__optional">
                                (SMS OTP password recovery)
                            </span>
                        </label>
                        <InputText
                            id="phone"
                            :model-value="form.phone"
                            type="tel"
                            inputmode="tel"
                            name="phone"
                            autocomplete="tel"
                            placeholder="e.g. 9876543210"
                            :invalid="Boolean(form.errors.phone)"
                            fluid
                            @input="handleProfilePhoneInput"
                        />
                        <span class="field-hint">
                            Used only to verify your identity via SMS OTP if you
                            need to reset your password.
                        </span>
                        <InputError :message="form.errors.phone" />
                    </div>

                    <div
                        v-if="
                            page.props.mustVerifyEmail &&
                            !user.email_verified_at
                        "
                        class="account-verification-stack"
                    >
                        <Message severity="warn">
                            Your email address is unverified.
                            <Link
                                :href="send()"
                                as="button"
                                class="link-button"
                            >
                                Click here to re-send the verification email.
                            </Link>
                        </Message>

                        <Message
                            v-if="
                                page.props.status === 'verification-link-sent'
                            "
                            severity="success"
                        >
                            A new verification link has been sent to your email
                            address.
                        </Message>
                    </div>

                    <footer class="account-card__footer">
                        <span v-if="isDirty" class="account-dirty-hint">
                            You have unsaved profile changes.
                        </span>
                        <span v-else class="account-clean-hint">
                            Profile details are up to date.
                        </span>

                        <Button
                            type="submit"
                            label="Save Changes"
                            severity="primary"
                            size="small"
                            class="account-submit-btn"
                            :loading="form.processing"
                            data-test="update-profile-button"
                        >
                            <template #icon>
                                <span
                                    class="account-btn-icon"
                                    aria-hidden="true"
                                >
                                    <Check
                                        :size="15"
                                        :stroke-width="2.4"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                            </template>
                        </Button>
                    </footer>
                </form>
            </article>
        </div>

        <!-- Right Column: Account Identity Summary -->
        <aside class="account-side-col">
            <article class="page-card account-card account-identity-card">
                <div class="identity-banner">
                    <div class="identity-avatar" aria-hidden="true">
                        {{ userInitials }}
                    </div>
                    <div class="identity-copy">
                        <strong class="identity-name">{{ user.name }}</strong>
                        <span class="identity-email">{{ user.email }}</span>
                    </div>
                </div>

                <div v-if="formattedRoles.length > 0" class="identity-roles">
                    <span
                        v-for="role in formattedRoles"
                        :key="role"
                        class="identity-role-chip"
                        :class="{ 'is-admin': role.toLowerCase() === 'admin' }"
                    >
                        {{ role }}
                    </span>
                </div>

                <Divider class="account-divider" />

                <ul class="identity-meta-list">
                    <li class="identity-meta-row">
                        <span class="identity-meta-icon" aria-hidden="true">
                            <Shield
                                :size="15"
                                :stroke-width="2"
                                :absolute-stroke-width="true"
                            />
                        </span>
                        <div class="identity-meta-copy">
                            <span class="identity-meta-label"
                                >Workspace Role</span
                            >
                            <strong>{{
                                isAdmin ? 'Administrator' : 'Clinic Staff'
                            }}</strong>
                        </div>
                    </li>

                    <li class="identity-meta-row">
                        <span class="identity-meta-icon" aria-hidden="true">
                            <Mail
                                :size="15"
                                :stroke-width="2"
                                :absolute-stroke-width="true"
                            />
                        </span>
                        <div class="identity-meta-copy">
                            <span class="identity-meta-label"
                                >Login Email</span
                            >
                            <strong>{{ user.email }}</strong>
                        </div>
                    </li>

                    <li class="identity-meta-row">
                        <span class="identity-meta-icon" aria-hidden="true">
                            <Phone
                                :size="15"
                                :stroke-width="2"
                                :absolute-stroke-width="true"
                            />
                        </span>
                        <div class="identity-meta-copy">
                            <span class="identity-meta-label"
                                >Recovery Mobile</span
                            >
                            <strong>{{
                                user.phone ? user.phone : 'Not added yet'
                            }}</strong>
                        </div>
                    </li>

                    <li class="identity-meta-row">
                        <span class="identity-meta-icon" aria-hidden="true">
                            <CalendarDays
                                :size="15"
                                :stroke-width="2"
                                :absolute-stroke-width="true"
                            />
                        </span>
                        <div class="identity-meta-copy">
                            <span class="identity-meta-label"
                                >Member Since</span
                            >
                            <strong>{{ memberSinceLabel }}</strong>
                        </div>
                    </li>
                </ul>

                <Link :href="editSecurity().url" class="identity-security-link">
                    <span>Manage Password & Security</span>
                    <span class="account-inline-icon" aria-hidden="true">
                        <ArrowRight
                            :size="15"
                            :stroke-width="2.2"
                            :absolute-stroke-width="true"
                        />
                    </span>
                </Link>
            </article>
        </aside>
    </div>
</template>

<style scoped>
.account-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.48fr) minmax(270px, 0.88fr);
    gap: 1.25rem;
    align-items: start;
}

@media (max-width: 980px) {
    .account-grid {
        grid-template-columns: 1fr;
    }
}

.account-main-col,
.account-side-col {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
    min-width: 0;
}

.account-card {
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
    padding: 1.35rem;
}

.account-card__header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.9rem;
    flex-wrap: wrap;
}

.account-card__title-group {
    display: flex;
    align-items: flex-start;
    gap: 0.85rem;
    min-width: 0;
}

.account-card__icon {
    width: 2.5rem;
    height: 2.5rem;
    border-radius: 10px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.account-card__icon.is-teal {
    background: color-mix(
        in srgb,
        var(--primary-color) 11%,
        var(--surface-card)
    );
    color: var(--primary-color);
}

.account-card__title {
    margin: 0;
    font-size: 1.02rem;
    font-weight: 700;
    color: var(--text-color);
    line-height: 1.3;
}

.account-card__subtitle {
    margin: 0.18rem 0 0;
    font-size: 0.82rem;
    color: var(--text-secondary-color);
    line-height: 1.45;
}

.account-status-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    height: 1.75rem;
    padding: 0 0.7rem;
    border-radius: 999px;
    font-size: 0.72rem;
    font-weight: 700;
    white-space: nowrap;
}

.account-status-pill.is-success {
    background: color-mix(in srgb, #10b981 12%, var(--surface-card));
    color: #059669;
    border: 1px solid color-mix(in srgb, #10b981 26%, var(--surface-border));
}

.account-status-pill.is-warn {
    background: color-mix(in srgb, #f59e0b 12%, var(--surface-card));
    color: #b45309;
    border: 1px solid color-mix(in srgb, #f59e0b 28%, var(--surface-border));
}

.account-divider {
    margin: 1rem 0 !important;
}

.account-form {
    display: flex;
    flex-direction: column;
    gap: 1.1rem;
}

.account-form__grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 1rem;
}

@media (max-width: 640px) {
    .account-form__grid {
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

.field-label__optional {
    font-weight: 500;
    color: var(--text-secondary-color);
}

.required-mark {
    color: #ef4444;
}

.field-hint {
    font-size: 0.75rem;
    color: var(--text-secondary-color);
    line-height: 1.4;
}

.account-verification-stack {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.account-card__footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.85rem;
    flex-wrap: wrap;
    padding-top: 0.75rem;
    border-top: 1px solid var(--surface-border);
}

.account-dirty-hint {
    font-size: 0.78rem;
    font-weight: 600;
    color: #b45309;
}

.account-clean-hint {
    font-size: 0.78rem;
    color: var(--text-secondary-color);
}

.account-header-btn,
.account-submit-btn {
    width: auto !important;
    white-space: nowrap;
}

.account-btn-icon,
.account-inline-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    line-height: 1;
    flex-shrink: 0;
}

/* Identity Card */
.account-identity-card {
    gap: 0.35rem;
}

.identity-banner {
    display: flex;
    align-items: center;
    gap: 0.9rem;
}

.identity-avatar {
    width: 3.2rem;
    height: 3.2rem;
    border-radius: 12px;
    background: linear-gradient(
        135deg,
        color-mix(in srgb, var(--primary-color) 18%, var(--surface-card)),
        color-mix(in srgb, var(--primary-color) 8%, var(--surface-ground))
    );
    border: 1px solid
        color-mix(in srgb, var(--primary-color) 28%, var(--surface-border));
    color: var(--primary-color);
    display: grid;
    place-items: center;
    font-size: 1.05rem;
    font-weight: 800;
    flex-shrink: 0;
}

.identity-copy {
    display: flex;
    flex-direction: column;
    gap: 0.12rem;
    min-width: 0;
}

.identity-name {
    font-size: 1rem;
    font-weight: 800;
    color: var(--text-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.identity-email {
    font-size: 0.78rem;
    color: var(--text-secondary-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.identity-roles {
    display: flex;
    align-items: center;
    gap: 0.38rem;
    flex-wrap: wrap;
    margin-top: 0.6rem;
}

.identity-role-chip {
    display: inline-flex;
    align-items: center;
    height: 1.55rem;
    padding: 0 0.6rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    color: var(--text-secondary-color);
    font-size: 0.7rem;
    font-weight: 700;
}

.identity-role-chip.is-admin {
    background: color-mix(
        in srgb,
        var(--primary-color) 11%,
        var(--surface-card)
    );
    border-color: color-mix(
        in srgb,
        var(--primary-color) 30%,
        var(--surface-border)
    );
    color: var(--primary-color);
}

.identity-meta-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 0.78rem;
}

.identity-meta-row {
    display: flex;
    align-items: center;
    gap: 0.72rem;
    min-width: 0;
}

.identity-meta-icon {
    width: 2rem;
    height: 2rem;
    border-radius: 8px;
    background: var(--surface-ground);
    color: var(--text-secondary-color);
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.identity-meta-copy {
    display: flex;
    flex-direction: column;
    gap: 0.05rem;
    min-width: 0;
}

.identity-meta-label {
    font-size: 0.71rem;
    color: var(--text-secondary-color);
}

.identity-meta-copy strong {
    font-size: 0.83rem;
    font-weight: 700;
    color: var(--text-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.identity-security-link {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    margin-top: 1rem;
    padding: 0.72rem 0.9rem;
    border-radius: 10px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    color: var(--text-color);
    font-size: 0.8rem;
    font-weight: 700;
    text-decoration: none;
    transition:
        border-color 0.15s ease,
        color 0.15s ease,
        background-color 0.15s ease;
}

.identity-security-link:hover {
    border-color: var(--primary-color);
    color: var(--primary-color);
    background: color-mix(
        in srgb,
        var(--primary-color) 5%,
        var(--surface-card)
    );
}
</style>
