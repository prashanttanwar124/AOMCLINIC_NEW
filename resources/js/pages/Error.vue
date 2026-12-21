<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Compass,
    HeartPulse,
    Home,
    LayoutDashboard,
    LogIn,
    PhoneCall,
} from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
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

        <div class="error-ambient error-ambient--top" aria-hidden="true" />
        <div class="error-ambient error-ambient--bottom" aria-hidden="true" />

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
                        <span
                            v-else
                            class="error-brand__mark"
                            aria-hidden="true"
                        >
                            <HeartPulse :size="20" :stroke-width="1.75" />
                        </span>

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
    overflow: hidden;
    background: linear-gradient(180deg, #fafaf7 0%, #eff6f2 100%);
    color: #13221e;
    font-family:
        'Plus Jakarta Sans',
        system-ui,
        -apple-system,
        BlinkMacSystemFont,
        'Segoe UI',
        sans-serif;
}

.error-ambient {
    position: fixed;
    border-radius: 999px;
    pointer-events: none;
    z-index: 0;
}

.error-ambient--top {
    top: -12rem;
    right: -10rem;
    width: 32rem;
    height: 32rem;
    background: radial-gradient(
        circle,
        rgba(15, 118, 110, 0.11) 0%,
        rgba(15, 118, 110, 0) 70%
    );
}

.error-ambient--bottom {
    bottom: -14rem;
    left: -10rem;
    width: 30rem;
    height: 30rem;
    background: radial-gradient(
        circle,
        rgba(20, 184, 166, 0.1) 0%,
        rgba(20, 184, 166, 0) 70%
    );
}

.error-shell {
    position: relative;
    z-index: 1;
    width: min(100%, 33.5rem);
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 1.15rem;
}

.error-card {
    position: relative;
    width: 100%;
    overflow: hidden;
    background: #ffffff;
    border: 1px solid #dce8e2;
    border-radius: 22px;
    padding: 1.85rem 2rem;
    box-shadow: 0 20px 44px -18px rgba(15, 45, 38, 0.15);
    display: flex;
    flex-direction: column;
    gap: 1.45rem;
}

.error-card::before {
    content: '';
    position: absolute;
    inset: 0 0 auto 0;
    height: 4px;
    background: linear-gradient(90deg, #0b5d56 0%, #0f766e 55%, #14b8a6 100%);
}

/* Header Brand Row */
.error-brand-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.85rem;
    padding-bottom: 1.1rem;
    border-bottom: 1px solid #e6f0ec;
}

.error-brand {
    display: inline-flex;
    align-items: center;
    gap: 0.7rem;
    text-decoration: none;
    min-width: 0;
}

.error-brand__logo {
    width: 2.65rem;
    height: 2.65rem;
    padding: 0.2rem;
    border-radius: 11px;
    object-fit: contain;
    border: 1px solid #dce8e2;
    background: #ffffff;
    flex-shrink: 0;
}

.error-brand__logo.is-wide {
    width: auto;
    height: 2.85rem;
    max-width: min(100%, 13rem);
    padding: 0;
    border: none;
    border-radius: 0;
    background: transparent;
}

.error-brand__mark {
    width: 2.55rem;
    height: 2.55rem;
    border-radius: 11px;
    background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%);
    color: #ffffff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 4px 10px rgba(15, 118, 110, 0.22);
    flex-shrink: 0;
}

.error-brand__text {
    display: flex;
    flex-direction: column;
    gap: 0.08rem;
    min-width: 0;
}

.error-brand__name {
    font-size: 1.08rem;
    font-weight: 800;
    color: #13221e;
    letter-spacing: -0.02em;
    line-height: 1.2;
}

.error-brand__tagline {
    font-size: 0.8rem;
    font-weight: 600;
    color: #0f766e;
    line-height: 1.2;
}

.error-status-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.36rem;
    padding: 0.34rem 0.75rem;
    border-radius: 999px;
    background: #eef7f3;
    border: 1px solid #cce3d8;
    color: #0f766e;
    font-size: 0.78rem;
    font-weight: 800;
    letter-spacing: 0.02em;
    flex-shrink: 0;
}

/* 404 Hero Section */
.error-hero {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    gap: 0.65rem;
    padding: 0.35rem 0;
}

.error-code-wrap {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0.45rem 1.4rem;
    border-radius: 18px;
    background: linear-gradient(135deg, #f2fbf8 0%, #e4f5ef 100%);
    border: 1px solid #cae6dd;
    margin-bottom: 0.2rem;
}

.error-code {
    font-size: clamp(3.6rem, 10vw, 4.75rem);
    font-weight: 800;
    line-height: 1;
    letter-spacing: -0.045em;
    font-variant-numeric: tabular-nums;
    background: linear-gradient(135deg, #0b5d56 0%, #0f766e 55%, #14b8a6 100%);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
}

.error-title {
    margin: 0;
    font-size: clamp(1.38rem, 3.8vw, 1.68rem);
    font-weight: 800;
    letter-spacing: -0.025em;
    color: #13221e;
    line-height: 1.22;
}

.error-description {
    margin: 0;
    max-width: 26rem;
    font-size: 0.94rem;
    line-height: 1.58;
    color: #46605a;
}

.error-path-chip {
    margin-top: 0.3rem;
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    padding: 0.34rem 0.78rem;
    border-radius: 10px;
    background: #f5f9f7;
    border: 1px solid #dfebe6;
    font-size: 0.78rem;
    color: #5c746e;
    max-width: 100%;
}

.error-path-chip code {
    font-family:
        ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 0.78rem;
    font-weight: 700;
    color: #0f766e;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

/* Action Buttons */
.error-actions {
    display: flex;
    flex-direction: column;
    gap: 0.7rem;
}

.error-btn {
    width: 100%;
    min-height: 3.15rem;
    padding: 0.7rem 1.15rem;
    border-radius: 12px;
    font-family: inherit;
    font-size: 0.98rem;
    font-weight: 700;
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
        box-shadow 0.16s ease;
}

.error-btn--primary {
    background: #0f766e;
    border: 1px solid #0f766e;
    color: #ffffff;
    box-shadow: 0 8px 20px -8px rgba(15, 118, 110, 0.5);
}

.error-btn--primary:hover {
    background: #115e59;
    border-color: #115e59;
    transform: translateY(-1px);
}

.error-btn--secondary {
    min-height: 2.95rem;
    background: #f6fbf9;
    border: 1px solid #cfe3dc;
    color: #164e48;
    font-size: 0.94rem;
}

.error-btn--secondary:hover {
    background: #eaf6f2;
    border-color: #9ed2c4;
}

.error-back-link {
    align-self: center;
    margin-top: 0.15rem;
    border: none;
    background: transparent;
    padding: 0.25rem 0.5rem;
    color: #4f6b65;
    font-family: inherit;
    font-size: 0.88rem;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    gap: 0.36rem;
    cursor: pointer;
}

.error-back-link:hover {
    color: #0f766e;
}

/* Reception Help Strip */
.error-help-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
    padding-top: 1rem;
    border-top: 1px solid #e6f0ec;
    font-size: 0.84rem;
}

.error-help-bar__label {
    color: #536c66;
    font-weight: 600;
}

.error-help-bar__phone {
    display: inline-flex;
    align-items: center;
    gap: 0.38rem;
    color: #0f766e;
    font-weight: 700;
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
        padding: 1.45rem 1.35rem;
        border-radius: 18px;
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
