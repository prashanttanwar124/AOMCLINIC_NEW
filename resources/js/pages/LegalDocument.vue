<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Button from 'primevue/button';
import { computed, onMounted, ref, watch } from 'vue';
import ClinicConnectCredit from '@/components/ClinicConnectCredit.vue';
import { parseLegalDocument } from '@/lib/legalDocument';
import { home } from '@/routes';
import {
    privacy as privacyRoute,
    terms as termsRoute,
} from '@/routes/legal';
import {
    dashboard as patientDashboard,
    login as patientLogin,
} from '@/routes/patient';

const props = defineProps<{
    clinic: {
        name: string;
        tagline: string;
        doctorName: string | null;
        phone: string | null;
        email: string | null;
        address: string | null;
        logoUrl: string | null;
    };
    activeDocument: 'terms' | 'privacy';
    termsAndConditions: string;
    privacyPolicy: string;
    updatedAtLabel: string;
}>();

const isTerms = computed(() => props.activeDocument === 'terms');
const logoImgRef = ref<HTMLImageElement | null>(null);
const isWideLogo = ref(false);

function detectLogoAspect(img: HTMLImageElement | null): void {
    if (!img || !img.naturalHeight) {
        return;
    }

    isWideLogo.value = img.naturalWidth / img.naturalHeight >= 2;
}

function handleLogoLoad(event: Event): void {
    detectLogoAspect(event.target as HTMLImageElement | null);
}

onMounted(() => {
    if (logoImgRef.value?.complete) {
        detectLogoAspect(logoImgRef.value);
    }
});

watch(
    () => props.clinic.logoUrl,
    () => {
        isWideLogo.value = false;
    },
);

const pageTitle = computed(() =>
    isTerms.value ? 'Terms & Conditions' : 'Privacy Policy',
);

const blocks = computed(() =>
    parseLegalDocument(
        isTerms.value ? props.termsAndConditions : props.privacyPolicy,
    ),
);

function printDocument(): void {
    if (typeof window !== 'undefined') {
        window.print();
    }
}
</script>

<template>
    <div class="legal-page">
        <Head :title="`${pageTitle} - ${clinic.name}`" />

        <div class="legal-shell">
            <!-- Top Brand Bar -->
            <header class="legal-topbar">
                <Link :href="home()" class="legal-brand">
                    <img
                        v-if="clinic.logoUrl"
                        ref="logoImgRef"
                        :src="clinic.logoUrl"
                        :alt="clinic.name"
                        class="legal-brand__logo"
                        :class="{ 'is-wide': isWideLogo }"
                        @load="handleLogoLoad"
                    />
                    <span v-else class="legal-brand__mark" aria-hidden="true">
                        <i class="pi pi-heart-fill"></i>
                    </span>
                    <span
                        v-if="!clinic.logoUrl || !isWideLogo"
                        class="legal-brand__text"
                    >
                        <strong>{{ clinic.name }}</strong>
                        <small>{{ clinic.tagline }}</small>
                    </span>
                </Link>

                <div class="legal-topbar__actions">
                    <Link
                        :href="
                            $page.props.auth.patient
                                ? patientDashboard()
                                : patientLogin()
                        "
                        class="legal-login-link"
                    >
                        <i
                            :class="
                                $page.props.auth.patient
                                    ? 'pi pi-user'
                                    : 'pi pi-sign-in'
                            "
                        ></i>
                        <span>{{
                            $page.props.auth.patient
                                ? 'My Care Space'
                                : 'Sign In'
                        }}</span>
                    </Link>
                    <Button
                        type="button"
                        label="Print"
                        icon="pi pi-print"
                        severity="secondary"
                        outlined
                        size="small"
                        class="legal-print-btn"
                        @click="printDocument"
                    />
                </div>
            </header>

            <!-- Document Switcher + Article Card -->
            <main class="legal-card">
                <div class="legal-card__top">
                    <div class="legal-switcher" role="tablist">
                        <Link
                            :href="termsRoute()"
                            prefetch
                            role="tab"
                            :aria-selected="isTerms"
                            class="legal-switcher__tab"
                            :class="{ 'is-active': isTerms }"
                        >
                            <i class="pi pi-file-check"></i>
                            <span>Terms &amp; Conditions</span>
                        </Link>
                        <Link
                            :href="privacyRoute()"
                            prefetch
                            role="tab"
                            :aria-selected="!isTerms"
                            class="legal-switcher__tab"
                            :class="{ 'is-active': !isTerms }"
                        >
                            <i class="pi pi-shield"></i>
                            <span>Privacy Policy</span>
                        </Link>
                    </div>

                    <span class="legal-updated-pill">
                        <i class="pi pi-calendar"></i>
                        Last updated: {{ updatedAtLabel }}
                    </span>
                </div>

                <div class="legal-hero">
                    <span class="legal-hero__eyebrow">
                        {{ clinic.name }} · Care Policy
                    </span>
                    <h1 class="legal-hero__title">{{ pageTitle }}</h1>
                    <p class="legal-hero__sub">
                        {{
                            isTerms
                                ? 'Please read these terms carefully before signing in, booking an appointment, or ordering medicines.'
                                : 'How we collect, protect, and use your personal and clinical health records.'
                        }}
                    </p>
                </div>

                <article class="legal-prose">
                    <template
                        v-for="(block, index) in blocks"
                        :key="`${activeDocument}-${index}`"
                    >
                        <h2
                            v-if="block.type === 'heading'"
                            class="legal-prose__heading"
                        >
                            {{ block.text }}
                        </h2>
                        <ul
                            v-else-if="block.type === 'list'"
                            class="legal-prose__list"
                        >
                            <li
                                v-for="(item, itemIdx) in block.items"
                                :key="itemIdx"
                            >
                                {{ item }}
                            </li>
                        </ul>
                        <p v-else class="legal-prose__paragraph">
                            {{ block.text }}
                        </p>
                    </template>
                </article>

                <footer class="legal-card__footer">
                    <Link :href="home()" class="legal-back-link">
                        <i class="pi pi-arrow-left"></i>
                        <span>Back to Home</span>
                    </Link>
                    <Link
                        :href="
                            $page.props.auth.patient
                                ? patientDashboard()
                                : patientLogin()
                        "
                        class="legal-back-link"
                    >
                        <span>{{
                            $page.props.auth.patient
                                ? 'Go to My Care Space'
                                : 'Continue to Sign In'
                        }}</span>
                        <i class="pi pi-arrow-right"></i>
                    </Link>
                </footer>
            </main>

            <div class="legal-credit-row">
                <ClinicConnectCredit />
            </div>
        </div>
    </div>
</template>

<style scoped>
.legal-page {
    min-height: 100vh;
    background: linear-gradient(180deg, #fafaf7 0%, #f1f7f4 100%);
    padding: 1.5rem 1rem 3rem;
}

.legal-shell {
    width: min(100%, 54rem);
    margin: 0 auto;
    display: flex;
    flex-direction: column;
    gap: 1.15rem;
}

.legal-topbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
    padding: 0.9rem 1.2rem;
    background: #ffffff;
    border: 1px solid #dce8e2;
    border-radius: 16px;
    box-shadow: 0 2px 12px rgba(15, 45, 38, 0.04);
}

.legal-brand {
    display: inline-flex;
    align-items: center;
    gap: 0.7rem;
    text-decoration: none;
}

.legal-brand__logo {
    display: block;
    width: 2.5rem;
    height: 2.5rem;
    padding: 0.18rem;
    border-radius: 11px;
    border: 1px solid #dce8e2;
    background: #ffffff;
    object-fit: contain;
    flex-shrink: 0;
}

.legal-brand__logo.is-wide {
    width: auto;
    height: 2.75rem;
    max-width: 13rem;
    padding: 0;
    border: none;
    border-radius: 0;
    background: transparent;
}

.legal-brand__mark {
    width: 2.4rem;
    height: 2.4rem;
    border-radius: 11px;
    background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%);
    color: #ffffff;
    display: grid;
    place-items: center;
    font-size: 1rem;
}

.legal-brand__text {
    display: flex;
    flex-direction: column;
    line-height: 1.18;
}

.legal-brand__text strong {
    font-size: 1.1rem;
    font-weight: 800;
    color: #13221e;
}

.legal-brand__text small {
    font-size: 0.82rem;
    font-weight: 600;
    color: #0f766e;
}

.legal-topbar__actions {
    display: inline-flex;
    align-items: center;
    gap: 0.65rem;
}

.legal-login-link {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.48rem 0.9rem;
    border-radius: 10px;
    background: #0f766e;
    color: #ffffff;
    font-size: 0.86rem;
    font-weight: 700;
    text-decoration: none;
    transition: background-color 0.15s ease;
}

.legal-login-link:hover {
    background: #115e59;
}

.legal-print-btn {
    width: auto !important;
    border-radius: 10px !important;
}

.legal-card {
    background: #ffffff;
    border: 1px solid #dce8e2;
    border-radius: 20px;
    box-shadow: 0 4px 18px rgba(15, 45, 38, 0.04);
    overflow: hidden;
}

.legal-card__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
    padding: 0.9rem 1.4rem;
    border-bottom: 1px solid #e7f0ec;
    background: #f9fcfa;
}

.legal-switcher {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.25rem;
    border-radius: 11px;
    background: #edf5f1;
    border: 1px solid #d5e6df;
}

.legal-switcher__tab {
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    padding: 0.45rem 0.9rem;
    border-radius: 8px;
    color: #435751;
    font-size: 0.86rem;
    font-weight: 700;
    text-decoration: none;
    transition: all 0.15s ease;
}

.legal-switcher__tab.is-active {
    background: #ffffff;
    color: #0f766e;
    box-shadow: 0 1px 4px rgba(15, 45, 38, 0.08);
}

.legal-updated-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.36rem;
    padding: 0.3rem 0.72rem;
    border-radius: 999px;
    background: #eef7f3;
    color: #0f766e;
    font-size: 0.8rem;
    font-weight: 700;
}

.legal-hero {
    padding: 1.5rem 1.75rem 1.1rem;
    border-bottom: 1px solid #edf4f0;
}

.legal-hero__eyebrow {
    font-size: 0.78rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: #0f766e;
}

.legal-hero__title {
    margin: 0.25rem 0 0;
    font-size: 1.75rem;
    font-weight: 800;
    letter-spacing: -0.02em;
    color: #13221e;
}

.legal-hero__sub {
    margin: 0.35rem 0 0;
    font-size: 0.95rem;
    color: #435751;
    line-height: 1.5;
}

.legal-prose {
    padding: 1.4rem 1.75rem 1.85rem;
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
}

.legal-prose__heading {
    margin: 0.75rem 0 0;
    font-size: 1.06rem;
    font-weight: 800;
    color: #13221e;
}

.legal-prose__paragraph {
    margin: 0;
    font-size: 0.95rem;
    line-height: 1.68;
    color: #334155;
}

.legal-prose__list {
    margin: 0;
    padding-left: 1.35rem;
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
    font-size: 0.93rem;
    line-height: 1.62;
    color: #334155;
}

.legal-card__footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
    padding: 1rem 1.75rem;
    border-top: 1px solid #e7f0ec;
    background: #f9fcfa;
}

.legal-back-link {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.88rem;
    font-weight: 700;
    color: #0f766e;
    text-decoration: none;
}

.legal-back-link:hover {
    text-decoration: underline;
}

@media (max-width: 640px) {
    .legal-hero,
    .legal-prose,
    .legal-card__footer,
    .legal-card__top {
        padding-left: 1.15rem;
        padding-right: 1.15rem;
    }

    .legal-switcher {
        width: 100%;
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .legal-switcher__tab {
        justify-content: center;
        padding: 0.45rem 0.5rem;
        font-size: 0.82rem;
    }
}

@media print {
    .legal-topbar__actions,
    .legal-switcher,
    .legal-card__footer,
    .legal-credit-row {
        display: none !important;
    }

    .legal-page {
        background: #ffffff;
        padding: 0;
    }

    .legal-card,
    .legal-topbar {
        box-shadow: none;
        border: none;
    }
}
</style>
