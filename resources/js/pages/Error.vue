<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Compass,
    Home,
    LayoutDashboard,
    LogIn,
    PhoneCall,
} from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import ClinicConnectCredit from '@/components/ClinicConnectCredit.vue';
import { home } from '@/routes';
import {
    dashboard as patientDashboard,
    login as patientLogin,
} from '@/routes/patient';

type ClinicMeta = {
    name?: string | null;
    tagline?: string | null;
    doctorName?: string | null;
    logoUrl?: string | null;
    phone?: string | null;
};

const props = withDefaults(
    defineProps<{
        status?: number;
        clinic?: ClinicMeta;
        requestedPath?: string | null;
        isPatientSignedIn?: boolean;
    }>(),
    {
        status: 404,
        clinic: () => ({}),
        requestedPath: null,
        isPatientSignedIn: false,
    },
);

const logoImgRef = ref<HTMLImageElement | null>(null);
const isWideLogo = ref(false);
const canGoBack = ref(false);

const clinicName = computed<string>(
    () => props.clinic?.name?.trim() || 'AOM Homeopathic Clinic',
);
const clinicTagline = computed<string>(
    () => props.clinic?.tagline?.trim() || 'Healing Consciously',
);
const clinicLogoUrl = computed<string | null>(
    () => props.clinic?.logoUrl ?? null,
);
const clinicPhone = computed<string | null>(() => {
    const phone = props.clinic?.phone?.trim();

    return phone && phone.length > 0 ? phone : null;
});

const phoneHref = computed<string | null>(() => {
    if (!clinicPhone.value) {
        return null;
    }

    const cleaned = clinicPhone.value.replace(/[^+\d]/g, '');

    return cleaned ? `tel:${cleaned}` : null;
});

const safeDisplayPath = computed<string | null>(() => {
    const raw = props.requestedPath?.trim();

    if (!raw || raw === '/') {
        return null;
    }

    return raw.length > 48 ? `${raw.slice(0, 45)}...` : raw;
});

const isForbidden = computed(() => props.status === 403);
const errorHeading = computed(() =>
    isForbidden.value
        ? 'This screen is for clinic staff only'
        : "We couldn't find that page",
);
const errorDescription = computed(() =>
    isForbidden.value
        ? 'This display is restricted to clinic staff. Return to your Care Space to check your live queue position, appointments, and medicines.'
        : 'The link you opened may have moved, expired, or been entered incorrectly. Sign in to Care Space to manage appointments, live tokens, and medicines.',
);
const pageTitle = computed(() =>
    isForbidden.value
        ? `${props.status} · Access Restricted`
        : `${props.status} · Page Not Found`,
);

function detectLogoAspect(img: HTMLImageElement | null): void {
    if (!img || !img.naturalHeight) {
        return;
    }

    isWideLogo.value = img.naturalWidth / img.naturalHeight >= 2;
}

function handleLogoLoad(event: Event): void {
    detectLogoAspect(event.target as HTMLImageElement | null);
}

function handleGoBack(): void {
    if (typeof window !== 'undefined' && window.history.length > 1) {
        window.history.back();
    }
}

onMounted(() => {
    if (logoImgRef.value?.complete) {
        detectLogoAspect(logoImgRef.value);
    }

    canGoBack.value =
        typeof window !== 'undefined' && window.history.length > 1;
});

watch(clinicLogoUrl, () => {
    isWideLogo.value = false;
});
</script>

<template>
    <div class="error-page">
        <Head :title="pageTitle" />

        <main class="error-shell">
            <section class="error-card" aria-labelledby="error-heading">
                <!-- Clinic Brand Header -->
                <header class="error-brand-bar">
                    <Link :href="home()" class="error-brand">
                        <img
                            v-if="clinicLogoUrl"
                            ref="logoImgRef"
                            :src="clinicLogoUrl"
                            :alt="clinicName"
                            class="error-brand__logo"
                            :class="{ 'is-wide': isWideLogo }"
                            @load="handleLogoLoad"
                        />
                        <AppLogoIcon
                            v-else
                            class="error-brand__mark"
                            aria-hidden="true"
                        />

                        <span
                            v-if="!clinicLogoUrl || !isWideLogo"
                            class="error-brand__text"
                        >
                            <strong class="error-brand__name">
                                {{ clinicName }}
                            </strong>
                            <small
                                v-if="clinicTagline"
                                class="error-brand__tagline"
                            >
                                {{ clinicTagline }}
                            </small>
                        </span>
                    </Link>

                    <span class="error-status-pill">
                        <Compass :size="14" :stroke-width="1.75" />
                        <span>Error {{ status }}</span>
                    </span>
                </header>

                <!-- Calm 404 Hero -->
                <div class="error-hero">
                    <div class="error-code-wrap" aria-hidden="true">
                        <span class="error-code">{{ status }}</span>
                    </div>

                    <h1 id="error-heading" class="error-title">
                        {{ errorHeading }}
                    </h1>

                    <p class="error-description">
                        {{ errorDescription }}
                    </p>

                    <div
                        v-if="safeDisplayPath"
                        class="error-path-chip"
                        :title="requestedPath ?? undefined"
                    >
                        <span>Requested URL:</span>
                        <code>{{ safeDisplayPath }}</code>
                    </div>
                </div>

                <!-- Primary Patient Login + Navigation Actions -->
                <div class="error-actions">
                    <Link
                        v-if="isPatientSignedIn"
                        :href="patientDashboard()"
                        class="error-btn error-btn--primary"
                        data-test="error-patient-dashboard-link"
                    >
                        <LayoutDashboard :size="18" :stroke-width="1.75" />
                        <span>Go to Care Space Dashboard</span>
                    </Link>

                    <Link
                        v-else
                        :href="patientLogin()"
                        class="error-btn error-btn--primary"
                        data-test="error-patient-login-link"
                    >
                        <LogIn :size="18" :stroke-width="1.75" />
                        <span>Patient Login (Care Space)</span>
                    </Link>

                    <Link
                        :href="home()"
                        class="error-btn error-btn--secondary"
                        data-test="error-home-link"
                    >
                        <Home :size="16" :stroke-width="1.65" />
                        <span>Back to Clinic Home</span>
                    </Link>

                    <button
                        v-if="canGoBack"
                        type="button"
                        class="error-back-link"
                        @click="handleGoBack"
                    >
                        <ArrowLeft :size="15" :stroke-width="1.65" />
                        <span>Go back to previous page</span>
                    </button>
                </div>

                <!-- Optional Reception Help Strip -->
                <footer v-if="clinicPhone && phoneHref" class="error-help-bar">
                    <span class="error-help-bar__label">
                        Need help from the clinic desk?
                    </span>
                    <a :href="phoneHref" class="error-help-bar__phone">
                        <PhoneCall :size="14" :stroke-width="1.75" />
                        <span>{{ clinicPhone }}</span>
                    </a>
                </footer>
            </section>

            <div class="error-credit-row">
                <ClinicConnectCredit />
            </div>
        </main>
    </div>
</template>

<style scoped>
.error-page {
    position: relative;
    min-height: 100vh;
    min-height: 100dvh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 2rem 1.25rem;
    overflow-x: clip;
    background: transparent;
    color: var(--mc-ink, #11181c);
    font-family:
        'Plus Jakarta Sans',
        system-ui,
        -apple-system,
        BlinkMacSystemFont,
        'Segoe UI',
        sans-serif;
}

.error-shell {
    position: relative;
    z-index: 1;
    width: min(100%, 34rem);
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 1.25rem;
}

.error-card {
    position: relative;
    width: 100%;
    overflow: hidden;
    background-color: var(--mc-glass-bg-strong, rgba(255, 255, 255, 0.94));
    background-image: var(--mc-glass-sheen);
    border: 1px solid var(--mc-glass-border, rgba(15, 23, 26, 0.085));
    border-radius: var(--mc-radius-card, 20px);
    padding: 2rem 2.15rem;
    box-shadow: var(--mc-glass-shadow, var(--card-shadow));
    display: flex;
    flex-direction: column;
    gap: 1.5rem;
}

/* Header Brand Row */
.error-brand-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.85rem;
    padding-bottom: 1.1rem;
    border-bottom: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
}

.error-brand {
    display: inline-flex;
    align-items: center;
    gap: 0.7rem;
    text-decoration: none;
    min-width: 0;
}

.error-brand__logo {
    width: 2.6rem;
    height: 2.6rem;
    padding: 0.2rem;
    border-radius: 11px;
    object-fit: contain;
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    background: #ffffff;
    flex-shrink: 0;
}

.error-brand__logo.is-wide {
    width: auto;
    height: 2.8rem;
    max-width: min(100%, 13rem);
    padding: 0;
    border: none;
    border-radius: 0;
    background: transparent;
}

.error-brand__mark {
    width: 2.5rem;
    height: 2.5rem;
    flex-shrink: 0;
}

.error-brand__text {
    display: flex;
    flex-direction: column;
    gap: 0.08rem;
    min-width: 0;
}

.error-brand__name {
    font-size: 1.06rem;
    font-weight: 700;
    color: var(--mc-ink, #11181c);
    letter-spacing: -0.02em;
    line-height: 1.2;
}

.error-brand__tagline {
    font-size: 0.78rem;
    font-weight: 600;
    color: var(--mc-brand, #0b6e5c);
    line-height: 1.2;
}

.error-status-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.36rem;
    padding: 0.34rem 0.8rem;
    border-radius: 999px;
    background: var(--mc-badge-rose-bg, #feeeed);
    color: var(--mc-badge-rose-ink, #dc2626);
    font-size: 0.76rem;
    font-weight: 700;
    letter-spacing: 0.02em;
    flex-shrink: 0;
}

/* 404 Hero Section */
.error-hero {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    gap: 0.7rem;
    padding: 0.35rem 0;
}

.error-code-wrap {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0.5rem 1.5rem;
    border-radius: 18px;
    background: var(--mc-brand-soft, #e9f7f2);
    border: 1px solid var(--mc-brand-border, #bfe8db);
    margin-bottom: 0.2rem;
}

.error-code {
    font-family: var(--mc-font-display);
    font-size: clamp(3.4rem, 10vw, 4.5rem);
    font-weight: 800;
    line-height: 1;
    letter-spacing: -0.045em;
    font-variant-numeric: tabular-nums;
    color: var(--mc-brand, #0b6e5c);
}

.error-title {
    margin: 0;
    font-family: var(--mc-font-display);
    font-size: clamp(1.38rem, 3.8vw, 1.65rem);
    font-weight: 700;
    letter-spacing: -0.028em;
    color: var(--mc-ink, #11181c);
    line-height: 1.22;
}

.error-description {
    margin: 0;
    max-width: 26rem;
    font-size: 0.94rem;
    line-height: 1.6;
    color: var(--mc-ink-2, #4c5b61);
}

.error-path-chip {
    margin-top: 0.25rem;
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    padding: 0.34rem 0.85rem;
    border-radius: 999px;
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    font-size: 0.78rem;
    color: var(--mc-ink-3, #7b8a90);
    max-width: 100%;
}

.error-path-chip code {
    font-family:
        ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 0.78rem;
    font-weight: 600;
    color: var(--mc-brand, #0b6e5c);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

/* Action Buttons */
.error-actions {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
}

.error-btn {
    width: 100%;
    min-height: 3.1rem;
    padding: 0.7rem 1.25rem;
    border-radius: 999px;
    font-family: inherit;
    font-size: 0.95rem;
    font-weight: 600;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.52rem;
    cursor: pointer;
    transition:
        background-color 0.16s ease,
        border-color 0.16s ease,
        transform 0.14s ease,
        opacity 0.16s ease;
}

.error-btn--primary {
    background: var(--mc-pill-dark, #141c1f);
    border: 1px solid var(--mc-pill-dark, #141c1f);
    color: var(--mc-pill-dark-ink, #ffffff);
}

.error-btn--primary:hover {
    opacity: 0.9;
    transform: translateY(-1px);
}

.error-btn--secondary {
    min-height: 2.9rem;
    background: var(--mc-surface, #ffffff);
    border: 1px solid var(--mc-line-strong, rgba(15, 23, 26, 0.13));
    color: var(--mc-ink, #11181c);
    font-size: 0.92rem;
}

.error-btn--secondary:hover {
    background: var(--mc-subtle, #f5f7f6);
}

.error-back-link {
    align-self: center;
    margin-top: 0.15rem;
    border: none;
    background: transparent;
    padding: 0.25rem 0.5rem;
    color: var(--mc-ink-2, #4c5b61);
    font-family: inherit;
    font-size: 0.86rem;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 0.36rem;
    cursor: pointer;
}

.error-back-link:hover {
    color: var(--mc-brand, #0b6e5c);
}

/* Reception Help Strip */
.error-help-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
    padding-top: 1rem;
    border-top: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    font-size: 0.84rem;
}

.error-help-bar__label {
    color: var(--mc-ink-2, #4c5b61);
    font-weight: 500;
}

.error-help-bar__phone {
    display: inline-flex;
    align-items: center;
    gap: 0.38rem;
    color: var(--mc-brand, #0b6e5c);
    font-weight: 600;
    text-decoration: none;
}

.error-help-bar__phone:hover {
    text-decoration: underline;
}

.error-credit-row {
    text-align: center;
}

@media (max-width: 520px) {
    .error-card {
        padding: 1.5rem 1.35rem;
    }

    .error-brand-bar {
        flex-wrap: wrap;
    }

    .error-help-bar {
        justify-content: center;
        text-align: center;
    }
}
</style>
