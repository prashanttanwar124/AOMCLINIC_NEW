<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Moon, Sun } from '@lucide/vue';
import Button from 'primevue/button';
import { computed, onMounted, ref, watch } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import ClinicConnectCredit from '@/components/ClinicConnectCredit.vue';
import { useAppearance } from '@/composables/useAppearance';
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

const { resolvedAppearance, updateAppearance } = useAppearance();

function toggleTheme(): void {
    updateAppearance(resolvedAppearance.value === 'dark' ? 'light' : 'dark', {
        animate: true,
    });
}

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
        <Head :title="pageTitle" />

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
                    <AppLogoIcon
                        v-else
                        class="legal-brand__mark"
                        aria-hidden="true"
                    />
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
                    <button
                        type="button"
                        class="legal-theme-btn"
                        :aria-label="
                            resolvedAppearance === 'dark'
                                ? 'Switch to light mode'
                                : 'Switch to dark mode'
                        "
                        @click="toggleTheme"
                    >
                        <Sun v-if="resolvedAppearance === 'dark'" :size="16" />
                        <Moon v-else :size="16" />
                    </button>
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
    background: transparent;
    padding: 1.5rem 1rem 3rem;
    overflow-x: clip;
}

.legal-shell {
    width: min(100%, 54rem);
    margin: 0 auto;
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
}

.legal-topbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    padding: 0.85rem 1.2rem;
    background-color: var(--mc-surface, #ffffff);
    background-image: none;
    backdrop-filter: none;
    -webkit-backdrop-filter: none;
    border: 1px solid var(--mc-line);
    border-radius: var(--mc-radius-card, 20px);
    box-shadow: var(--mc-glass-shadow, var(--card-shadow));
}

:global(html.app-dark .legal-topbar) {
    background-color: var(--mc-surface, #11191c);
}

.legal-brand {
    display: inline-flex;
    align-items: center;
    gap: 0.65rem;
    text-decoration: none;
    min-width: 0;
    flex: 1 1 auto;
}

.legal-brand__logo {
    display: block;
    width: 2.5rem;
    height: 2.5rem;
    padding: 0.18rem;
    border-radius: 11px;
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    background: #ffffff;
    object-fit: contain;
    flex-shrink: 0;
}

.legal-brand__logo.is-wide {
    width: auto;
    height: 2.95rem;
    max-width: min(65vw, 14rem);
    padding: 0;
    border: none;
    border-radius: 0;
    background: transparent;
}

.legal-brand__mark {
    width: 2.4rem;
    height: 2.4rem;
    flex-shrink: 0;
}

.legal-brand__text {
    display: flex;
    flex-direction: column;
    line-height: 1.18;
}

.legal-brand__text strong {
    font-size: 1.08rem;
    font-weight: 700;
    letter-spacing: -0.02em;
    color: var(--mc-ink, #11181c);
}

.legal-brand__text small {
    font-size: 0.8rem;
    font-weight: 600;
    color: var(--mc-brand, #0b6e5c);
}

.legal-topbar__actions {
    display: inline-flex;
    align-items: center;
    gap: 0.65rem;
}

.legal-login-link {
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    padding: 0.5rem 1.05rem;
    border-radius: 999px;
    background: var(--mc-pill-dark, #141c1f);
    color: var(--mc-pill-dark-ink, #ffffff);
    font-size: 0.85rem;
    font-weight: 600;
    text-decoration: none;
    transition: opacity 0.15s ease;
}

.legal-login-link:hover {
    opacity: 0.88;
}

.legal-print-btn {
    width: auto !important;
    border-radius: 999px !important;
}

.legal-theme-btn {
    width: 36px;
    height: 36px;
    border-radius: 999px;
    border: 1px solid var(--mc-line-strong);
    background: var(--mc-surface);
    color: var(--mc-ink-2);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    flex-shrink: 0;
    transition:
        background-color 0.15s ease,
        color 0.15s ease;
}

.legal-theme-btn:hover {
    background: var(--mc-subtle);
    color: var(--mc-ink);
}

.legal-card {
    background-color: var(--mc-glass-bg);
    background-image: var(--mc-glass-sheen);
    border: 1px solid var(--mc-glass-border);
    border-radius: var(--mc-radius-card, 20px);
    box-shadow: var(--mc-glass-shadow, var(--card-shadow));
    overflow: hidden;
}

.legal-card__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
    padding: 0.95rem 1.5rem;
    border-bottom: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    background: var(--mc-glass-bg-subtle, rgba(255, 255, 255, 0.42));
}

.legal-switcher {
    display: inline-flex;
    align-items: center;
    gap: 0.28rem;
    padding: 0.25rem;
    border-radius: 999px;
    background: var(--mc-surface, #ffffff);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
}

.legal-switcher__tab {
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    padding: 0.45rem 0.95rem;
    border-radius: 999px;
    color: var(--mc-ink-2, #4c5b61);
    font-size: 0.84rem;
    font-weight: 600;
    text-decoration: none;
    transition: all 0.15s ease;
}

.legal-switcher__tab.is-active {
    background: var(--mc-pill-dark, #141c1f);
    color: var(--mc-pill-dark-ink, #ffffff);
}

.legal-updated-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.36rem;
    padding: 0.32rem 0.8rem;
    border-radius: 999px;
    background: var(--mc-brand-soft, #e9f7f2);
    border: 1px solid var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
    font-size: 0.78rem;
    font-weight: 600;
}

.legal-hero {
    padding: 1.6rem 1.85rem 1.15rem;
    border-bottom: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
}

.legal-hero__eyebrow {
    font-size: 0.76rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.07em;
    color: var(--mc-brand, #0b6e5c);
}

.legal-hero__title {
    margin: 0.3rem 0 0;
    font-family: var(--mc-font-display);
    font-size: 1.75rem;
    font-weight: 700;
    letter-spacing: -0.028em;
    color: var(--mc-ink, #11181c);
}

.legal-hero__sub {
    margin: 0.38rem 0 0;
    font-size: 0.94rem;
    color: var(--mc-ink-2, #4c5b61);
    line-height: 1.55;
}

.legal-prose {
    padding: 1.5rem 1.85rem 1.9rem;
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
}

.legal-prose__heading {
    margin: 0.75rem 0 0;
    font-size: 1.06rem;
    font-weight: 700;
    color: var(--mc-ink, #11181c);
}

.legal-prose__paragraph {
    margin: 0;
    font-size: 0.94rem;
    line-height: 1.7;
    color: var(--mc-ink, #11181c);
}

.legal-prose__list {
    margin: 0;
    padding-left: 1.35rem;
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
    font-size: 0.92rem;
    line-height: 1.64;
    color: var(--mc-ink, #11181c);
}

.legal-card__footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
    padding: 1rem 1.85rem;
    border-top: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    background: var(--mc-glass-bg-subtle, rgba(255, 255, 255, 0.42));
}

.legal-back-link {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.87rem;
    font-weight: 600;
    color: var(--mc-brand, #0b6e5c);
    text-decoration: none;
}

.legal-back-link:hover {
    text-decoration: underline;
}

:global(html.app-dark .legal-page) {
    color: var(--mc-ink);
}

:global(html.app-dark .legal-switcher) {
    background: var(--mc-subtle);
}

@media (max-width: 640px) {
    .legal-page {
        padding: 0.9rem 0.75rem 2.5rem;
    }

    .legal-topbar {
        padding: 0.58rem 0.85rem;
        gap: 0.55rem;
        border-radius: 16px;
        flex-wrap: nowrap;
    }

    .legal-brand__text {
        min-width: 0;
    }

    .legal-brand__text strong {
        font-size: 0.94rem;
        line-height: 1.18;
        white-space: normal;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }

    .legal-brand__text small {
        display: none;
    }

    .legal-topbar__actions {
        gap: 0.4rem;
        flex-shrink: 0;
    }

    .legal-login-link {
        padding: 0.42rem 0.8rem;
        font-size: 0.78rem;
        white-space: nowrap;
    }

    .legal-print-btn {
        display: none !important;
    }

    .legal-theme-btn {
        width: 34px;
        height: 34px;
    }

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
        background: #ffffff !important;
        background-image: none !important;
        box-shadow: none !important;
        border: none !important;
        backdrop-filter: none !important;
        -webkit-backdrop-filter: none !important;
    }
}
</style>
