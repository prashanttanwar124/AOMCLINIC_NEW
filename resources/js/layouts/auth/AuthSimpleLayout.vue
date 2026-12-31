<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Moon, Phone, Sun } from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import ClinicBlessingCard from '@/components/ClinicBlessingCard.vue';
import ClinicConnectCredit from '@/components/ClinicConnectCredit.vue';
import { useAppearance } from '@/composables/useAppearance';
import { home } from '@/routes';

withDefaults(
    defineProps<{
        title?: string;
        description?: string;
        portal?: 'patient' | 'staff';
        showBlessing?: boolean;
    }>(),
    {
        title: '',
        description: '',
        portal: 'patient',
        showBlessing: false,
    },
);

const page = usePage();
const { resolvedAppearance, updateAppearance } = useAppearance();

function toggleTheme(): void {
    updateAppearance(resolvedAppearance.value === 'dark' ? 'light' : 'dark', {
        animate: true,
    });
}

const clinic = computed(
    () =>
        (page.props.clinic as
            | {
                  name?: string;
                  tagline?: string | null;
                  doctorName?: string | null;
                  logoUrl?: string | null;
                  phone?: string | null;
              }
            | undefined) ?? {},
);

const clinicName = computed(
    () => clinic.value.name || (page.props.name as string) || 'AOM Clinic',
);
const clinicTagline = computed(
    () => clinic.value.tagline || clinic.value.doctorName || 'Healing Consciously',
);
const clinicLogoUrl = computed(() => clinic.value.logoUrl ?? null);
const phoneHref = computed(() => {
    const raw = clinic.value.phone?.trim();

    if (!raw) {
        return null;
    }

    return `tel:${raw.replace(/[^+\d]/g, '') || raw}`;
});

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

watch(clinicLogoUrl, () => {
    isWideLogo.value = false;
});
</script>

<template>
    <div
        class="mc-auth"
        :class="{
            'mc-auth--patient': portal === 'patient',
            'mc-auth--staff': portal === 'staff',
        }"
    >
        <!-- Solid Opaque Sticky Header -->
        <header class="mc-auth-nav">
            <div class="mc-auth-nav__inner">
                <Link :href="home()" class="mc-auth-brand">
                    <img
                        v-if="clinicLogoUrl"
                        ref="logoImgRef"
                        :src="clinicLogoUrl"
                        :alt="clinicName"
                        class="mc-auth-brand__logo"
                        :class="{ 'is-wide': isWideLogo }"
                        @load="handleLogoLoad"
                    />
                    <AppLogoIcon
                        v-else
                        class="mc-auth-brand__emblem"
                        aria-hidden="true"
                    />
                    <span
                        v-if="!clinicLogoUrl || !isWideLogo"
                        class="mc-auth-brand__copy"
                    >
                        <strong>{{ clinicName }}</strong>
                        <small v-if="clinicTagline">{{ clinicTagline }}</small>
                    </span>
                </Link>

                <div class="mc-auth-nav__actions">
                    <a
                        v-if="portal === 'patient' && phoneHref && clinic.phone"
                        :href="phoneHref"
                        :aria-label="`Call ${clinic.phone}`"
                        class="mc-auth-nav__btn mc-auth-nav__btn--outline mc-auth-phone-btn"
                    >
                        <Phone :size="14" />
                        <span class="mc-auth-phone-btn__text">{{
                            clinic.phone
                        }}</span>
                    </a>
                    <Link
                        :href="home()"
                        class="mc-auth-nav__btn mc-auth-nav__btn--outline"
                    >
                        <ArrowLeft :size="14" />
                        <span>Clinic Home</span>
                    </Link>
                    <button
                        type="button"
                        class="mc-auth-theme-btn"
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
            </div>
        </header>

        <!-- Main Stage -->
        <main class="mc-auth-main">
            <!-- Split Showcase Card (Patient Login with Blessing Card) -->
            <div v-if="showBlessing" class="mc-auth-split-card">
                <aside class="mc-auth-split-card__showcase">
                    <ClinicBlessingCard variant="showcase">
                        <template #bottom>
                            <div class="mc-auth-showcase-pills">
                                <span>
                                    <i class="pi pi-calendar-plus"></i>
                                    Book Tokens
                                </span>
                                <span>
                                    <i class="pi pi-bolt"></i>
                                    Live Queue
                                </span>
                                <span>
                                    <i class="pi pi-box"></i>
                                    Medicines
                                </span>
                            </div>
                        </template>
                    </ClinicBlessingCard>
                </aside>

                <div class="mc-auth-split-card__form">
                    <ClinicBlessingCard
                        variant="compact"
                        class="mc-auth-mobile-blessing"
                    />

                    <div class="mc-auth-window__head">
                        <span class="mc-auth-eyebrow">Patient Care Space</span>
                        <h1>{{ title }}</h1>
                        <p v-if="description">{{ description }}</p>
                    </div>

                    <slot />
                </div>
            </div>

            <!-- Staff Portal: 2-Column Editorial + Airy Window Card -->
            <div v-else-if="portal === 'staff'" class="mc-auth-staff-grid">
                <aside class="mc-auth-editorial">
                    <span class="mc-auth-eyebrow"
                        >{{ clinicName }} Workspace</span
                    >
                    <h1 class="mc-auth-editorial__title">
                        Run your clinic calmly, from first token to closing
                        bill.
                    </h1>
                    <p class="mc-auth-editorial__sub">
                        Sign in to manage today&apos;s OPD queue, waiting-room
                        TV, patient history, prescriptions, pharmacy counter,
                        and daily collections.
                    </p>

                    <ol class="mc-auth-points">
                        <li>
                            <span
                                class="mc-auth-point-num mc-auth-point-num--sky"
                                >01</span
                            >
                            <div>
                                <strong>Live OPD &amp; Walk-In QR</strong>
                                <p>
                                    Morning and evening token queues synced
                                    instantly with your lobby TV and patient
                                    phones.
                                </p>
                            </div>
                        </li>
                        <li>
                            <span
                                class="mc-auth-point-num mc-auth-point-num--mint"
                                >02</span
                            >
                            <div>
                                <strong>Role-Based Clinic Staff</strong>
                                <p>
                                    Dedicated permissions for doctors, front
                                    desk reception, vitals, and pharmacy
                                    dispatch.
                                </p>
                            </div>
                        </li>
                        <li>
                            <span
                                class="mc-auth-point-num mc-auth-point-num--lavender"
                                >03</span
                            >
                            <div>
                                <strong>Private Clinic Records</strong>
                                <p>
                                    Your patient history, prescriptions, and
                                    billing remain securely organized in one
                                    calm workspace.
                                </p>
                            </div>
                        </li>
                    </ol>
                </aside>

                <div class="mc-auth-card-slot mc-auth-card-slot--staff">
                    <div class="mc-auth-window">
                        <div class="mc-auth-window__head">
                            <span class="mc-auth-eyebrow">Staff Sign In</span>
                            <h2>{{ title }}</h2>
                            <p v-if="description">{{ description }}</p>
                        </div>

                        <slot />
                    </div>
                </div>
            </div>

            <!-- Single Card (Forgot Password, Register Info, Walk-In, etc.) -->
            <div v-else class="mc-auth-card-slot mc-auth-card-slot--single">
                <div class="mc-auth-window">
                    <div class="mc-auth-window__head">
                        <span class="mc-auth-eyebrow">Patient Care Space</span>
                        <h1>{{ title }}</h1>
                        <p v-if="description">{{ description }}</p>
                    </div>

                    <slot />
                </div>
            </div>
        </main>

        <!-- Clean Hairline Footer -->
        <footer class="mc-auth-footer">
            <ClinicConnectCredit />
        </footer>
    </div>
</template>

<style scoped>
.mc-auth {
    --a-bg: var(--mc-bg, #f7faf9);
    --a-surface: var(--mc-glass-bg, rgba(255, 255, 255, 0.86));
    --a-surface-strong: var(--mc-glass-bg-strong, rgba(255, 255, 255, 0.94));
    --a-surface-solid: var(--mc-surface, #ffffff);
    --a-subtle: var(--mc-glass-bg-subtle, rgba(246, 249, 248, 0.78));
    --a-ink: var(--mc-ink, #11181c);
    --a-ink-2: var(--mc-ink-2, #4c5b61);
    --a-ink-3: var(--mc-ink-3, #7b8a90);
    --a-line: var(--mc-glass-border, rgba(15, 23, 26, 0.085));
    --a-line-strong: var(--mc-line-strong, rgba(15, 23, 26, 0.13));
    --a-brand: var(--mc-brand, #0b6e5c);
    --a-brand-soft: var(--mc-brand-soft, #e9f7f2);
    --a-brand-border: var(--mc-brand-border, #bfe8db);

    min-height: 100vh;
    min-height: 100dvh;
    display: flex;
    flex-direction: column;
    overflow-x: clip;
    background: transparent;
    color: var(--a-ink);
    font-family: var(--mc-font-sans, 'Plus Jakarta Sans', system-ui, sans-serif);
}

/* Sticky 68px Solid Opaque Header */
.mc-auth-nav {
    position: sticky;
    top: 0;
    z-index: 40;
    height: 68px;
    background-color: var(--mc-surface, #ffffff);
    background-image: none;
    backdrop-filter: none;
    -webkit-backdrop-filter: none;
    border-bottom: 1px solid var(--a-line);
    box-shadow: var(--mc-glass-shadow, none);
    display: flex;
    align-items: center;
}

:global(html.app-dark .mc-auth-nav) {
    background-color: var(--mc-surface, #11191c);
}

.mc-auth-nav__inner {
    width: 100%;
    max-width: 1120px;
    margin: 0 auto;
    padding: 0 24px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
}

.mc-auth-brand {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    text-decoration: none;
    color: inherit;
    min-width: 0;
}

.mc-auth-brand__emblem {
    width: 32px;
    height: 32px;
    flex-shrink: 0;
}

.mc-auth-brand__logo {
    width: 34px;
    height: 34px;
    border-radius: 10px;
    object-fit: contain;
    background: #ffffff;
    border: 1px solid var(--a-line);
    padding: 2px;
    flex-shrink: 0;
}

.mc-auth-brand__logo.is-wide {
    width: auto;
    height: 38px;
    max-width: 190px;
    padding: 0;
    border: none;
    border-radius: 0;
    background: transparent;
}

.mc-auth-brand__copy {
    display: flex;
    flex-direction: column;
    line-height: 1.18;
    min-width: 0;
}

.mc-auth-brand__copy strong {
    font-size: 15px;
    font-weight: 700;
    letter-spacing: -0.022em;
    color: var(--a-ink);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.mc-auth-brand__copy small {
    font-size: 11.5px;
    font-weight: 600;
    color: var(--a-brand);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.mc-auth-nav__actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-shrink: 0;
}

.mc-auth-nav__btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 38px;
    padding: 0 16px;
    border-radius: 999px;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    white-space: nowrap;
    transition:
        background-color 0.15s ease,
        border-color 0.15s ease,
        color 0.15s ease,
        opacity 0.15s ease;
}

.mc-auth-nav__btn--outline {
    background: var(--a-surface-solid);
    border: 1px solid var(--a-line-strong);
    color: var(--a-ink);
}

.mc-auth-nav__btn--outline:hover {
    background: var(--a-subtle);
    border-color: var(--a-brand-border);
    color: var(--a-brand);
}

.mc-auth-theme-btn {
    width: 38px;
    height: 38px;
    border-radius: 999px;
    border: 1px solid var(--a-line-strong);
    background: var(--a-surface-solid);
    color: var(--a-ink-2);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    flex-shrink: 0;
    transition:
        background-color 0.15s ease,
        color 0.15s ease,
        border-color 0.15s ease;
}

.mc-auth-theme-btn:hover {
    background: var(--a-subtle);
    color: var(--a-ink);
}

/* Main Stage */
.mc-auth-main {
    flex: 1 1 auto;
    width: 100%;
    max-width: 1120px;
    margin: 0 auto;
    padding: 40px 24px 52px;
    display: flex;
    align-items: center;
    justify-content: center;
    box-sizing: border-box;
}

/* Split Blessing Showcase Card (Patient Login) */
.mc-auth-split-card {
    width: min(100%, 59rem);
    display: grid;
    grid-template-columns: minmax(0, 1.02fr) minmax(0, 1fr);
    background-color: var(--a-surface-strong);
    background-image: var(--mc-glass-sheen);
    border: 1px solid var(--a-line);
    border-radius: 24px;
    box-shadow: var(--mc-glass-shadow, var(--card-shadow));
    overflow: hidden;
}

.mc-auth-split-card__showcase {
    display: flex;
    min-height: 35rem;
}

.mc-auth-split-card__form {
    padding: 2.2rem 2.35rem;
    display: flex;
    flex-direction: column;
    justify-content: center;
    min-width: 0;
}

.mc-auth-showcase-pills {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.48rem;
    flex-wrap: wrap;
}

.mc-auth-showcase-pills span {
    display: inline-flex;
    align-items: center;
    gap: 0.36rem;
    padding: 0.36rem 0.72rem;
    border-radius: 999px;
    background: rgba(7, 44, 40, 0.45);
    border: 1px solid rgba(246, 224, 168, 0.28);
    color: #f0fdfa;
    font-size: 0.76rem;
    font-weight: 700;
}

.mc-auth-showcase-pills i {
    font-size: 0.75rem;
    color: #f6e0a8;
}

.mc-auth-mobile-blessing {
    display: none;
}

/* 2-Column Editorial Grid (Staff Login) */
.mc-auth-staff-grid {
    width: 100%;
    display: grid;
    grid-template-columns: minmax(0, 1.05fr) minmax(0, 0.95fr);
    gap: 52px;
    align-items: center;
}

.mc-auth-editorial {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.mc-auth-eyebrow {
    display: inline-flex;
    align-items: center;
    align-self: flex-start;
    padding: 5px 12px;
    border-radius: 999px;
    background: var(--a-brand-soft);
    border: 1px solid var(--a-brand-border);
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: var(--a-brand);
}

.mc-auth-editorial__title {
    margin: 0;
    font-family: var(--mc-font-display);
    font-size: clamp(1.9rem, 3.2vw, 2.55rem);
    font-weight: 700;
    letter-spacing: -0.032em;
    line-height: 1.12;
    color: var(--a-ink);
}

.mc-auth-editorial__sub {
    margin: 0;
    font-size: 14.5px;
    line-height: 1.65;
    color: var(--a-ink-2);
    max-width: 46ch;
}

.mc-auth-points {
    list-style: none;
    margin: 8px 0 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.mc-auth-points li {
    display: grid;
    grid-template-columns: 36px minmax(0, 1fr);
    gap: 14px;
    padding: 14px 16px;
    border-radius: var(--mc-radius-inner, 14px);
    background-color: var(--a-surface);
    background-image: var(--mc-glass-sheen);
    border: 1px solid var(--a-line);
    box-shadow: var(--mc-glass-shadow, var(--card-shadow));
    align-items: start;
}

.mc-auth-point-num {
    width: 36px;
    height: 36px;
    border-radius: 11px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}

.mc-auth-point-num--sky {
    background: var(--mc-badge-sky-bg, #e8f4fd);
    color: var(--mc-badge-sky-ink, #0284c7);
}

.mc-auth-point-num--mint {
    background: var(--mc-badge-mint-bg, #e6f7f1);
    color: var(--mc-badge-mint-ink, #0b6e5c);
}

.mc-auth-point-num--lavender {
    background: var(--mc-badge-lavender-bg, #f1ecfe);
    color: var(--mc-badge-lavender-ink, #7c3aed);
}

.mc-auth-points strong {
    display: block;
    font-size: 13.5px;
    font-weight: 700;
    color: var(--a-ink);
}

.mc-auth-points p {
    margin: 2px 0 0;
    font-size: 12.5px;
    line-height: 1.5;
    color: var(--a-ink-2);
}

/* Frosted Airy Window Card */
.mc-auth-card-slot {
    width: 100%;
}

.mc-auth-card-slot--staff {
    max-width: 28.5rem;
    margin-left: auto;
}

.mc-auth-card-slot--single {
    max-width: 28.5rem;
}

.mc-auth-window {
    background-color: var(--a-surface-strong);
    background-image: var(--mc-glass-sheen);
    border: 1px solid var(--a-line);
    border-radius: var(--mc-radius-card, 20px);
    padding: 32px 30px;
    box-shadow: var(--mc-glass-shadow, var(--card-shadow));
}

.mc-auth-window__head {
    margin-bottom: 22px;
}

.mc-auth-window__head h1,
.mc-auth-window__head h2 {
    margin: 10px 0 0;
    font-family: var(--mc-font-display);
    font-size: 1.52rem;
    font-weight: 700;
    letter-spacing: -0.028em;
    line-height: 1.2;
    color: var(--a-ink);
}

.mc-auth-window__head p {
    margin: 6px 0 0;
    font-size: 13.5px;
    line-height: 1.55;
    color: var(--a-ink-2);
}

/* Clean Hairline Footer */
.mc-auth-footer {
    border-top: 1px solid var(--a-line);
    padding: 16px 24px;
    text-align: center;
    background-color: var(--a-surface);
    background-image: var(--mc-glass-sheen);
}

/* Responsive */
@media (max-width: 920px) {
    .mc-auth-staff-grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 28px;
        max-width: 30rem;
    }

    .mc-auth-card-slot--staff {
        margin-left: 0;
        max-width: 100%;
    }

    .mc-auth-points {
        display: none;
    }
}

@media (max-width: 860px) {
    .mc-auth-split-card {
        width: min(100%, 29rem);
        grid-template-columns: minmax(0, 1fr);
        border-radius: 20px;
    }

    .mc-auth-split-card__showcase {
        display: none;
    }

    .mc-auth-split-card__form {
        padding: 1.65rem 1.5rem;
    }

    .mc-auth-mobile-blessing {
        display: flex;
        margin-bottom: 1.15rem;
    }
}

@media (max-width: 768px) {
    .mc-auth-nav {
        height: 56px;
        min-height: 56px;
    }

    .mc-auth-nav__inner {
        padding: 0 16px;
        flex-wrap: nowrap;
        gap: 10px;
    }

    .mc-auth-brand {
        flex: 1 1 auto;
        min-width: 0;
        overflow: hidden;
    }

    .mc-auth-nav__actions {
        flex: 0 0 auto;
        gap: 6px;
    }

    .mc-auth-nav__btn {
        height: 34px;
        padding: 0 12px;
        font-size: 12px;
    }

    .mc-auth-theme-btn {
        width: 34px;
        height: 34px;
    }
}

@media (max-width: 600px) {
    .mc-auth-nav {
        height: 54px;
        min-height: 54px;
    }

    .mc-auth-nav__inner {
        padding: 0 12px;
        gap: 8px;
    }

    .mc-auth-brand__copy small {
        display: none;
    }

    .mc-auth-brand__copy strong {
        font-size: 13.5px;
    }

    .mc-auth-phone-btn {
        width: 34px;
        height: 34px;
        padding: 0;
        justify-content: center;
    }

    .mc-auth-phone-btn__text {
        display: none;
    }

    .mc-auth-nav__btn {
        height: 34px;
        padding: 0 10px;
        font-size: 12px;
    }

    .mc-auth-main {
        padding: 20px 14px 32px;
    }

    .mc-auth-window {
        padding: 22px 18px;
    }
}
</style>
