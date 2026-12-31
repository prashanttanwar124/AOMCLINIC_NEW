<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Divider from 'primevue/divider';
import InputText from 'primevue/inputtext';
import Skeleton from 'primevue/skeleton';
import Tag from 'primevue/tag';
import Textarea from 'primevue/textarea';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { useAdminHeaderTeleport } from '@/composables/useAdminHeaderTeleport';
import { sanitizePhoneInput } from '@/lib/sanitizePhone';
import {
    clinicSettings as clinicSettingsRoute,
    followUpReminders as followUpRemindersRoute,
} from '@/routes/admin';
import {
    privacy as privacyRoute,
    terms as termsRoute,
} from '@/routes/legal';

type SmsBalance = {
    configured: boolean;
    available: boolean;
    balance: string | null;
    expiry_date: string | null;
    sender_id: string;
    error: string | null;
    checked_at: string;
};

type Props = {
    settings: {
        clinic_name: string | null;
        tagline: string | null;
        doctor_name: string | null;
        doctor_qualifications: string | null;
        doctor_title: string | null;
        doctor_registration_no: string | null;
        clinic_registration_no: string | null;
        address: string | null;
        phone: string | null;
        email: string | null;
        logo_url: string | null;
        terms_and_conditions: string;
        privacy_policy: string;
        default_terms_and_conditions: string;
        default_privacy_policy: string;
        legal_updated_at_label: string | null;
    };
    smsBalance?: SmsBalance;
};

const props = defineProps<Props>();

const canTeleportActions = useAdminHeaderTeleport();
const logoPreview = ref<string | null>(props.settings.logo_url);
const logoFileInput = ref<HTMLInputElement | null>(null);
const refreshingBalance = ref(false);
const activeLegalTab = ref<'terms' | 'privacy'>('terms');

const smsStatusTag = computed(() => {
    if (!props.smsBalance) {
        return { label: 'Checking', severity: 'secondary' as const };
    }

    if (!props.smsBalance.configured) {
        return { label: 'Not Configured', severity: 'warn' as const };
    }

    if (!props.smsBalance.available) {
        return { label: 'Unavailable', severity: 'danger' as const };
    }

    return { label: 'Active', severity: 'success' as const };
});

function refreshSmsBalance(): void {
    refreshingBalance.value = true;
    router.reload({
        only: ['smsBalance'],
        onFinish: () => {
            refreshingBalance.value = false;
        },
    });
}

defineOptions({
    inheritAttrs: false,
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Clinic Settings', href: '/clinic-settings' },
        ],
    },
});

const form = useForm({
    clinic_name: props.settings.clinic_name ?? '',
    tagline: props.settings.tagline ?? 'Healing Consciously',
    doctor_name: props.settings.doctor_name ?? '',
    doctor_qualifications: props.settings.doctor_qualifications ?? '',
    doctor_title: props.settings.doctor_title ?? '',
    doctor_registration_no: props.settings.doctor_registration_no ?? '',
    clinic_registration_no: props.settings.clinic_registration_no ?? '',
    address: props.settings.address ?? '',
    phone: props.settings.phone ?? '',
    email: props.settings.email ?? '',
    logo: null as File | null,
    terms_and_conditions: props.settings.terms_and_conditions ?? '',
    privacy_policy: props.settings.privacy_policy ?? '',
});

function handleClinicPhoneInput(event: Event): void {
    const target = event.target as HTMLInputElement | null;

    if (!target) {
        return;
    }

    const sanitized = sanitizePhoneInput(target.value, true);

    if (target.value !== sanitized) {
        target.value = sanitized;
    }

    form.phone = sanitized;
    form.clearErrors('phone');
}

function resetActiveLegalPolicy(): void {
    if (activeLegalTab.value === 'terms') {
        form.terms_and_conditions = props.settings.default_terms_and_conditions;
    } else {
        form.privacy_policy = props.settings.default_privacy_policy;
    }
}

const activeLegalPreviewRoute = computed(() =>
    activeLegalTab.value === 'terms' ? termsRoute() : privacyRoute(),
);

function handleFileChange(event: Event): void {
    const target = event.target as HTMLInputElement;

    if (target.files && target.files.length > 0) {
        const file = target.files[0];
        form.logo = file;
        logoPreview.value = URL.createObjectURL(file);
    }
}

function triggerFileInput(): void {
    logoFileInput.value?.click();
}

function submitSettings(): void {
    // Standard Inertia post request with file upload
    form.post(clinicSettingsRoute().url, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.logo = null;
            logoPreview.value = props.settings.logo_url;
            form.terms_and_conditions =
                props.settings.terms_and_conditions ?? '';
            form.privacy_policy = props.settings.privacy_policy ?? '';
        },
    });
}
</script>

<template>
    <div class="page-grid clinic-settings-page">
        <Head title="Clinic Settings" />

        <Teleport v-if="canTeleportActions" to="#admin-header-actions">
            <Button
                label="Save Details"
                icon="pi pi-check"
                size="small"
                :loading="form.processing"
                class="p-button-primary flat-btn shadow-sm"
                @click="submitSettings"
            />
        </Teleport>

        <div class="settings-grid">
            <!-- Left Column: Settings Form -->
            <div class="settings-column">
                <article class="page-card form-section-card">
                    <h3 class="card-title">Clinic Details</h3>
                    <p class="card-subtitle">General clinic and organization parameters.</p>
                    <Divider class="my-3" />

                    <div class="form-container">
                        <div class="form-row-2-col">
                            <div class="field">
                                <label for="clinic_name" class="field-label">Clinic Name</label>
                                <InputText
                                    id="clinic_name"
                                    v-model="form.clinic_name"
                                    placeholder="e.g. AOM Clinic"
                                    class="w-full"
                                />
                                <InputError :message="form.errors.clinic_name" />
                            </div>

                            <div class="field">
                                <label for="tagline" class="field-label">Tagline</label>
                                <InputText
                                    id="tagline"
                                    v-model="form.tagline"
                                    placeholder="e.g. Healing Consciously"
                                    class="w-full"
                                />
                                <span class="field-hint">Shown on the login page and patient header.</span>
                                <InputError :message="form.errors.tagline" />
                            </div>
                        </div>

                        <div class="form-row-2-col">
                            <div class="field">
                                <label for="phone" class="field-label">Phone Number</label>
                                <InputText
                                    id="phone"
                                    :model-value="form.phone"
                                    type="tel"
                                    inputmode="tel"
                                    placeholder="e.g. +91 98765 43210"
                                    class="w-full"
                                    :invalid="!!form.errors.phone"
                                    @input="handleClinicPhoneInput"
                                />
                                <InputError :message="form.errors.phone" />
                            </div>

                            <div class="field">
                                <label for="email" class="field-label">Email Address</label>
                                <InputText
                                    id="email"
                                    v-model="form.email"
                                    placeholder="e.g. contact@aomclinic.com"
                                    class="w-full"
                                />
                                <InputError :message="form.errors.email" />
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="field">
                                <label for="address" class="field-label">Clinic Address</label>
                                <Textarea
                                    id="address"
                                    v-model="form.address"
                                    placeholder="Full mailing address of the clinic..."
                                    rows="3"
                                    class="w-full"
                                    fluid
                                />
                                <InputError :message="form.errors.address" />
                            </div>
                        </div>
                    </div>
                </article>

                <article class="page-card form-section-card mt-4">
                    <h3 class="card-title">Consultant Profile & Registration</h3>
                    <p class="card-subtitle">Configure doctor credentials printed on the consultation receipts.</p>
                    <Divider class="my-3" />

                    <div class="form-container">
                        <div class="form-row-2-col">
                            <div class="field">
                                <label for="doctor_name" class="field-label">Doctor Name</label>
                                <InputText
                                    id="doctor_name"
                                    v-model="form.doctor_name"
                                    placeholder="e.g. Dr. Appasaheb S. Waghmare"
                                    class="w-full"
                                />
                                <InputError :message="form.errors.doctor_name" />
                            </div>

                            <div class="field">
                                <label for="doctor_qualifications" class="field-label">Doctor Qualifications</label>
                                <InputText
                                    id="doctor_qualifications"
                                    v-model="form.doctor_qualifications"
                                    placeholder="e.g. M.D. (HOM)"
                                    class="w-full"
                                />
                                <InputError :message="form.errors.doctor_qualifications" />
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="field">
                                <label for="doctor_title" class="field-label">Doctor Title / Specialization</label>
                                <InputText
                                    id="doctor_title"
                                    v-model="form.doctor_title"
                                    placeholder="e.g. Homeopathic Consultant"
                                    class="w-full"
                                />
                                <InputError :message="form.errors.doctor_title" />
                            </div>
                        </div>

                        <div class="form-row-2-col">
                            <div class="field">
                                <label for="doctor_registration_no" class="field-label">Doctor Registration No.</label>
                                <InputText
                                    id="doctor_registration_no"
                                    v-model="form.doctor_registration_no"
                                    placeholder="e.g. 49112"
                                    class="w-full"
                                />
                                <InputError :message="form.errors.doctor_registration_no" />
                            </div>

                            <div class="field">
                                <label for="clinic_registration_no" class="field-label">Clinic Registration No.</label>
                                <InputText
                                    id="clinic_registration_no"
                                    v-model="form.clinic_registration_no"
                                    placeholder="e.g. VVCMC/C-C442/2014"
                                    class="w-full"
                                />
                                <InputError :message="form.errors.clinic_registration_no" />
                            </div>
                        </div>
                    </div>
                </article>

                <article class="page-card form-section-card mt-4 legal-editor-card">
                    <div class="legal-editor__header">
                        <div>
                            <h3 class="card-title">
                                Legal Policies (Terms &amp; Privacy)
                            </h3>
                            <p class="card-subtitle">
                                Shown to patients on login &amp; registration.
                                Use <code>## Heading</code> for section titles
                                and <code>- Item</code> for bullet points.
                            </p>
                        </div>
                        <Tag
                            v-if="settings.legal_updated_at_label"
                            :value="`Updated ${settings.legal_updated_at_label}`"
                            severity="secondary"
                        />
                    </div>
                    <Divider class="my-3" />

                    <div class="legal-editor__toolbar">
                        <div class="legal-tabs" role="tablist">
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="activeLegalTab === 'terms'"
                                class="legal-tab"
                                :class="{
                                    'is-active': activeLegalTab === 'terms',
                                }"
                                @click="activeLegalTab = 'terms'"
                            >
                                <i class="pi pi-file-check"></i>
                                <span>Terms &amp; Conditions</span>
                            </button>
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="activeLegalTab === 'privacy'"
                                class="legal-tab"
                                :class="{
                                    'is-active': activeLegalTab === 'privacy',
                                }"
                                @click="activeLegalTab = 'privacy'"
                            >
                                <i class="pi pi-shield"></i>
                                <span>Privacy Policy</span>
                            </button>
                        </div>

                        <div class="legal-editor__actions">
                            <Button
                                type="button"
                                label="Reset Default"
                                icon="pi pi-replay"
                                severity="secondary"
                                outlined
                                size="small"
                                class="legal-inline-btn"
                                @click="resetActiveLegalPolicy"
                            />
                            <Link
                                :href="activeLegalPreviewRoute"
                                class="legal-preview-link"
                            >
                                <i class="pi pi-eye"></i>
                                <span>Preview</span>
                            </Link>
                        </div>
                    </div>

                    <div v-if="activeLegalTab === 'terms'" class="field mt-3">
                        <label
                            for="terms_and_conditions"
                            class="field-label"
                        >
                            Terms &amp; Conditions Content
                        </label>
                        <Textarea
                            id="terms_and_conditions"
                            v-model="form.terms_and_conditions"
                            rows="14"
                            class="legal-textarea w-full"
                            fluid
                            placeholder="Write your clinic Terms & Conditions..."
                        />
                        <InputError
                            :message="form.errors.terms_and_conditions"
                        />
                    </div>

                    <div v-else class="field mt-3">
                        <label for="privacy_policy" class="field-label">
                            Privacy Policy Content
                        </label>
                        <Textarea
                            id="privacy_policy"
                            v-model="form.privacy_policy"
                            rows="14"
                            class="legal-textarea w-full"
                            fluid
                            placeholder="Write your clinic Privacy Policy..."
                        />
                        <InputError :message="form.errors.privacy_policy" />
                    </div>

                    <div class="legal-editor__footer">
                        <span class="field-hint">
                            Clinic name, doctor, phone, email, and address in
                            <strong>Contact Us</strong> update automatically
                            from Clinic Details above.
                        </span>
                        <Button
                            type="button"
                            label="Save Legal Policies"
                            icon="pi pi-check"
                            :loading="form.processing"
                            class="legal-inline-btn"
                            @click="submitSettings"
                        />
                    </div>
                </article>
            </div>

            <!-- Right Column: Logo & SMS Balance Cards -->
            <div class="logo-column">
                <article class="page-card form-section-card logo-card">
                    <h3 class="card-title">Clinic Logo</h3>
                    <p class="card-subtitle">Upload clinic branding logo for Care Space, headers, and printed receipts.</p>
                    <Divider class="my-3" />

                    <div class="logo-upload-container">
                        <div class="logo-preview-box" @click="triggerFileInput">
                            <img
                                v-if="logoPreview"
                                :src="logoPreview"
                                alt="Clinic Logo Preview"
                                class="logo-preview-image"
                            />
                            <div v-else class="logo-upload-placeholder">
                                <i class="pi pi-image upload-icon"></i>
                                <span>Click to Upload Logo</span>
                                <span class="upload-hint">PNG, JPG, or WebP, up to 2MB</span>
                            </div>
                        </div>
                        <input
                            ref="logoFileInput"
                            type="file"
                            accept="image/png,image/jpeg,image/webp,image/gif"
                            class="hidden-file-input"
                            @change="handleFileChange"
                        />
                        <InputError :message="form.errors.logo" class="mt-2 text-center" />
                        
                        <Button
                            v-if="form.logo || logoPreview"
                            label="Change Logo"
                            icon="pi pi-pencil"
                            outlined
                            size="small"
                            class="mt-3 w-full"
                            @click="triggerFileInput"
                        />
                    </div>
                </article>

                <article class="page-card form-section-card sms-balance-card">
                    <div class="sms-card-header">
                        <div>
                            <h3 class="card-title">SMS Balance</h3>
                            <p class="card-subtitle">Follow-up reminder SMS credits.</p>
                        </div>
                        <Tag :value="smsStatusTag.label" :severity="smsStatusTag.severity" />
                    </div>
                    <Divider class="my-3" />

                    <div v-if="!smsBalance" class="sms-balance-skeleton">
                        <Skeleton width="6.5rem" height="2rem" />
                        <Skeleton width="11rem" height="0.9rem" class="mt-2" />
                    </div>

                    <div v-else class="sms-balance-content">
                        <div class="sms-balance-value">
                            {{ smsBalance.available && smsBalance.balance !== null ? smsBalance.balance : '—' }}
                        </div>

                        <p v-if="smsBalance.available" class="sms-balance-meta">
                            Available SMS credits · Sender ID: <strong>{{ smsBalance.sender_id }}</strong>
                        </p>
                        <p v-else class="sms-balance-error">
                            {{ smsBalance.error ?? 'Unable to fetch SMS balance.' }}
                        </p>

                        <p v-if="smsBalance.expiry_date" class="sms-balance-meta">
                            Expiry: <strong>{{ smsBalance.expiry_date }}</strong>
                        </p>
                    </div>

                    <div class="sms-card-actions">
                        <Button
                            label="Refresh"
                            icon="pi pi-refresh"
                            outlined
                            size="small"
                            :loading="refreshingBalance"
                            class="flex-1"
                            @click="refreshSmsBalance"
                        />
                        <Link :href="followUpRemindersRoute().url" class="sms-reminders-link">
                            <Button
                                label="Reminders"
                                icon="pi pi-bell"
                                size="small"
                                class="w-full"
                            />
                        </Link>
                    </div>
                </article>
            </div>
        </div>
    </div>
</template>

<style scoped>
.clinic-settings-page {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
}

.settings-grid {
    display: grid;
    grid-template-columns: minmax(0, 2fr) minmax(280px, 1fr);
    gap: 1.25rem;
    align-items: start;
}

.settings-column {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
    min-width: 0;
}

.form-section-card {
    padding: 1.45rem 1.5rem;
    border-radius: var(--mc-radius-card, 20px);
    background-color: var(--mc-glass-bg);
    background-image: var(--mc-glass-sheen);
    border: 1px solid var(--mc-glass-border);
    box-shadow: var(--mc-glass-shadow);
    min-width: 0;
}

.card-title {
    margin: 0;
    font-size: 1.05rem;
    font-weight: 700;
    letter-spacing: -0.015em;
    color: var(--mc-ink, var(--text-color));
    line-height: 1.25;
}

.card-subtitle {
    margin: 0.22rem 0 0;
    font-size: 0.83rem;
    color: var(--mc-ink-2, var(--text-secondary-color));
    line-height: 1.42;
}

.card-subtitle code {
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 0.77rem;
    padding: 0.08rem 0.36rem;
    border-radius: 6px;
    background: var(--mc-subtle);
    border: 1px solid var(--mc-line);
    color: var(--mc-ink);
}

.form-container {
    display: flex;
    flex-direction: column;
    gap: 1.15rem;
}

.form-row {
    display: flex;
    flex-direction: column;
}

.form-row-2-col {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 1.1rem;
}

.field {
    display: flex;
    flex-direction: column;
    gap: 0.42rem;
    min-width: 0;
}

.field-label {
    font-size: 0.84rem;
    font-weight: 600;
    color: var(--mc-ink, var(--text-color));
}

.field-hint {
    font-size: 0.77rem;
    color: var(--mc-ink-3, var(--text-secondary-color));
    line-height: 1.4;
}

.logo-column {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
    min-width: 0;
}

@media (min-width: 1024px) {
    .logo-column {
        position: sticky;
        top: 5.5rem;
        align-self: start;
    }
}

.sms-card-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem;
}

.sms-balance-content {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
}

.sms-balance-value {
    font-size: 1.9rem;
    font-weight: 700;
    letter-spacing: -0.025em;
    line-height: 1.15;
    color: var(--mc-ink, var(--text-color));
    font-variant-numeric: tabular-nums;
}

.sms-balance-meta {
    margin: 0;
    font-size: 0.83rem;
    color: var(--mc-ink-2, var(--text-secondary-color));
}

.sms-balance-error {
    margin: 0;
    font-size: 0.83rem;
    color: var(--p-red-500, #dc2626);
}

.sms-card-actions {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    margin-top: 1.1rem;
}

.sms-reminders-link {
    flex: 1;
    text-decoration: none;
}

.logo-upload-container {
    display: flex;
    flex-direction: column;
    align-items: center;
}

.logo-preview-box {
    width: 100%;
    aspect-ratio: 16/9;
    padding: 0.85rem;
    border: 1.5px dashed var(--mc-line-strong, var(--surface-border));
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    overflow: hidden;
    background: var(--mc-subtle, var(--surface-ground));
    transition: border-color 0.18s ease, background-color 0.18s ease;
}

.logo-preview-box:hover {
    border-color: var(--mc-brand, var(--primary-color));
    background: color-mix(in srgb, var(--mc-brand) 4%, var(--mc-subtle));
}

.logo-preview-image {
    max-width: 100%;
    max-height: 100%;
    object-fit: contain;
}

.logo-upload-placeholder {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.45rem;
    color: var(--mc-ink-2, var(--text-secondary-color));
    font-size: 0.84rem;
    padding: 1.25rem;
    text-align: center;
}

.upload-icon {
    font-size: 1.9rem;
    color: var(--mc-brand, var(--primary-color));
    opacity: 0.8;
}

.upload-hint {
    font-size: 0.75rem;
    color: var(--mc-ink-3, var(--text-secondary-color));
}

.hidden-file-input {
    display: none;
}

.legal-editor__header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.legal-editor__toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.legal-tabs {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.25rem;
    border-radius: 999px;
    border: 1px solid var(--mc-line, var(--surface-border));
    background: var(--mc-subtle, var(--surface-ground));
    max-width: 100%;
    overflow-x: auto;
    scrollbar-width: none;
}

.legal-tabs::-webkit-scrollbar {
    display: none;
}

.legal-tab {
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    padding: 0.42rem 0.9rem;
    border: 0;
    border-radius: 999px;
    background: transparent;
    color: var(--mc-ink-2, var(--text-secondary-color));
    font-family: inherit;
    font-size: 0.82rem;
    font-weight: 600;
    white-space: nowrap;
    cursor: pointer;
    transition: all 0.15s ease;
}

.legal-tab:hover {
    color: var(--mc-ink, var(--text-color));
}

.legal-tab.is-active {
    background: var(--mc-pill-dark, #141c1f);
    color: var(--mc-pill-dark-ink, #ffffff);
    box-shadow: 0 4px 12px -6px rgba(15, 23, 26, 0.35);
}

.legal-editor__actions {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.legal-inline-btn {
    width: auto !important;
    white-space: nowrap;
}

.legal-preview-link {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    height: 36px;
    padding: 0 0.9rem;
    border-radius: 999px;
    border: 1px solid var(--mc-line-strong, var(--surface-border));
    background: var(--mc-input-bg, #ffffff);
    color: var(--mc-ink, var(--text-color));
    font-size: 0.82rem;
    font-weight: 600;
    text-decoration: none;
    white-space: nowrap;
    transition:
        border-color 0.15s ease,
        color 0.15s ease,
        background-color 0.15s ease;
}

.legal-preview-link:hover {
    border-color: var(--mc-brand, var(--primary-color));
    color: var(--mc-brand, var(--primary-color));
}

:global(html.app-dark .legal-preview-link) {
    background: var(--mc-input-bg, rgba(11, 18, 22, 0.85));
    border-color: var(--mc-input-border, rgba(237, 244, 242, 0.2));
}

.legal-textarea {
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 0.83rem;
    line-height: 1.6;
}

.legal-editor__footer {
    margin-top: 1rem;
    padding-top: 0.9rem;
    border-top: 1px solid var(--mc-line);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.85rem;
    flex-wrap: wrap;
}

@media (max-width: 1023px) {
    .settings-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 640px) {
    .form-section-card {
        padding: 1.15rem;
    }

    .form-row-2-col {
        grid-template-columns: 1fr;
    }
}
</style>
