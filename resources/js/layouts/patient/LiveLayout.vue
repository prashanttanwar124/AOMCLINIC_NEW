<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Clock, Moon, Phone, Sun } from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import ClinicConnectCredit from '@/components/ClinicConnectCredit.vue';
import { useAppearance } from '@/composables/useAppearance';
import { dashboard as adminDashboard } from '@/routes';
import { dashboard as patientDashboard } from '@/routes/patient';

defineProps<{
    title?: string;
}>();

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
    () => clinic.value.name || (page.props.name as string) || 'ClinicConnect',
);
const clinicSubtext = computed(
    () =>
        clinic.value.tagline ||
        clinic.value.doctorName ||
        'Healing Consciously',
);
const clinicLogoUrl = computed(() => clinic.value.logoUrl ?? null);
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

watch(clinicLogoUrl, () => {
    isWideLogo.value = false;
});

const backHref = computed(() => {
    if (page.props.auth?.patient) {
        return patientDashboard().url;
    }

    if (page.props.auth?.staff) {
        return adminDashboard().url;
    }

    return '/';
});

const backLabel = computed(() => {
    if (page.props.auth?.patient) {
        return 'My Care Space';
    }

    if (page.props.auth?.staff) {
        return 'Admin Panel';
    }

    return 'Home';
});

const formatTime = (): string => {
    return new Date().toLocaleTimeString('en-US', {
        timeZone: 'Asia/Kolkata',
        hour: 'numeric',
        minute: '2-digit',
        second: '2-digit',
        hour12: true,
    });
};

const timeString = ref(formatTime());
const isScrolled = ref(false);
let timer: ReturnType<typeof setInterval> | null = null;
let scrollRafId: number | null = null;

function handleScroll(): void {
    if (scrollRafId !== null) {
        return;
    }

    scrollRafId = window.requestAnimationFrame(() => {
        scrollRafId = null;
        const next = window.scrollY > 8;

        if (next !== isScrolled.value) {
            isScrolled.value = next;
        }
    });
}

onMounted(() => {
    if (logoImgRef.value?.complete) {
        detectLogoAspect(logoImgRef.value);
    }

    handleScroll();
    window.addEventListener('scroll', handleScroll, { passive: true });

    timer = setInterval(() => {
        timeString.value = formatTime();
    }, 1000);
});

onUnmounted(() => {
    window.removeEventListener('scroll', handleScroll);

    if (scrollRafId !== null) {
        window.cancelAnimationFrame(scrollRafId);
        scrollRafId = null;
    }

    if (timer) {
        clearInterval(timer);
    }
});
</script>

<template>
    <div class="live-shell">
        <Head :title="title ?? 'Live Queue Status'" />

        <!-- Solid Opaque Sticky Top Header Bar -->
        <header class="live-topbar" :class="{ 'is-scrolled': isScrolled }">
            <div class="live-topbar__inner">
                <Link :href="backHref" class="live-brand">
                    <img
                        v-if="clinicLogoUrl"
                        ref="logoImgRef"
                        :src="clinicLogoUrl"
                        :alt="clinicName"
                        class="live-brand__logo"
                        :class="{ 'is-wide': isWideLogo }"
                        @load="handleLogoLoad"
                    />
                    <AppLogoIcon
                        v-else
                        class="live-brand__mark"
                        aria-hidden="true"
                    />
                    <span
                        v-if="!clinicLogoUrl || !isWideLogo"
                        class="live-brand__text"
                    >
                        <span class="live-brand__name-row">
                            <strong>{{ clinicName }}</strong>
                            <span class="live-brand__badge">Live</span>
                        </span>
                        <small>{{ clinicSubtext }}</small>
                    </span>
                    <span v-else class="live-brand__badge">Live</span>
                </Link>

                <div class="live-topbar__status">
                    <div class="live-sync-pill" title="Real-time updates active">
                        <span class="live-sync-pill__dot"></span>
                        <span>Live Sync</span>
                    </div>

                    <div class="live-clock-pill" aria-label="Current clinic time">
                        <Clock
                            :size="14"
                            class="live-clock-pill__icon"
                            aria-hidden="true"
                        />
                        <span>{{ timeString }}</span>
                    </div>
                </div>

                <div class="live-topbar__actions">
                    <button
                        type="button"
                        class="live-theme-btn"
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
                    <Link :href="backHref" class="live-back-btn">
                        <ArrowLeft :size="15" aria-hidden="true" />
                        <span>{{ backLabel }}</span>
                    </Link>
                </div>
            </div>
        </header>

        <!-- Main Content -->
        <main class="live-main">
            <div class="live-mobile-status" aria-label="Live queue status">
                <div class="live-sync-pill" title="Real-time updates active">
                    <span class="live-sync-pill__dot"></span>
                    <span>Live Sync</span>
                </div>
                <div class="live-clock-pill" aria-label="Current clinic time">
                    <Clock
                        :size="13"
                        class="live-clock-pill__icon"
                        aria-hidden="true"
                    />
                    <span>{{ timeString }}</span>
                </div>
            </div>
            <div class="live-main__container">
                <slot />
            </div>
        </main>

        <!-- Minimal Footer -->
        <footer class="live-footer">
            <div class="live-footer__inner">
                <div class="live-footer__meta">
                    <span>© {{ new Date().getFullYear() }} {{ clinicName }}</span>
                    <span
                        v-if="clinic.phone"
                        class="live-footer__sep"
                        aria-hidden="true"
                        >·</span
                    >
                    <a
                        v-if="clinic.phone"
                        :href="`tel:${clinic.phone}`"
                        class="live-footer__phone"
                    >
                        <Phone :size="13" aria-hidden="true" />
                        <span>{{ clinic.phone }}</span>
                    </a>
                </div>
                <ClinicConnectCredit variant="inline" />
            </div>
        </footer>
    </div>
</template>

<style scoped>
.live-shell {
    --live-surface: var(--mc-glass-bg, rgba(255, 255, 255, 0.86));
    --live-surface-strong: var(--mc-glass-bg-strong, rgba(255, 255, 255, 0.94));
    --live-surface-solid: var(--mc-surface, #ffffff);
    --live-teal-50: var(--mc-glass-bg-subtle, rgba(246, 249, 248, 0.78));
    --live-teal-100: var(--mc-brand-soft, #e9f7f2);
    --live-teal-600: var(--mc-brand, #0b6e5c);
    --live-teal-700: var(--mc-brand-hover, #08594a);
    --live-border: var(--mc-glass-border, rgba(15, 23, 26, 0.085));
    --live-border-strong: var(--mc-line-strong, rgba(15, 23, 26, 0.13));
    --live-ink: var(--mc-ink, #11181c);
    --live-muted: var(--mc-ink-2, #4c5b61);

    min-height: 100vh;
    display: flex;
    flex-direction: column;
    overflow-x: clip;
    background: transparent;
    color: var(--live-ink);
    font-family:
        'Plus Jakarta Sans',
        system-ui,
        -apple-system,
        BlinkMacSystemFont,
        'Segoe UI',
        sans-serif;
}

.live-topbar {
    position: sticky;
    top: 0;
    z-index: 900;
    height: 68px;
    background-color: var(--mc-surface, #ffffff);
    background-image: none;
    backdrop-filter: none;
    -webkit-backdrop-filter: none;
    border-bottom: 1px solid var(--live-border);
    box-shadow: var(--mc-glass-shadow, none);
    display: flex;
    align-items: center;
    transition:
        box-shadow 0.2s ease,
        border-color 0.2s ease;
}

:global(html.app-dark .live-topbar) {
    background-color: var(--mc-surface, #11191c);
}

.live-topbar.is-scrolled {
    border-bottom-color: var(--live-border-strong);
    box-shadow: 0 8px 28px -18px rgba(15, 23, 26, 0.18);
}

.live-topbar__inner {
    width: 100%;
    max-width: 1480px;
    margin: 0 auto;
    padding: 0 1.75rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
}

.live-brand {
    display: inline-flex;
    align-items: center;
    gap: 0.7rem;
    text-decoration: none;
    min-width: 0;
}

.live-brand__logo {
    display: block;
    width: 2.35rem;
    height: 2.35rem;
    padding: 0.16rem;
    border-radius: 10px;
    object-fit: contain;
    border: 1px solid var(--live-border);
    background: #ffffff;
    flex-shrink: 0;
}

.live-brand__logo.is-wide {
    width: auto;
    height: 2.75rem;
    max-width: 13.5rem;
    padding: 0;
    border: none;
    border-radius: 0;
    background: transparent;
}

.live-brand__mark {
    width: 2.3rem;
    height: 2.3rem;
    flex-shrink: 0;
}

.live-brand__text {
    display: flex;
    flex-direction: column;
    line-height: 1.15;
    min-width: 0;
}

.live-brand__name-row {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    min-width: 0;
}

.live-brand__name-row strong {
    font-size: 1.06rem;
    font-weight: 700;
    color: var(--live-ink);
    letter-spacing: -0.025em;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.live-brand__badge {
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    padding: 0.18rem 0.56rem;
    border-radius: 999px;
    background: var(--live-teal-100);
    border: 1px solid var(--mc-brand-border, #bfe8db);
    color: var(--live-teal-600);
    flex-shrink: 0;
}

.live-brand__text small {
    font-size: 0.8rem;
    font-weight: 600;
    color: var(--live-teal-600);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.live-topbar__status {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    margin-left: auto;
    flex-shrink: 0;
}

.live-topbar__actions {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    flex-shrink: 0;
}

.live-sync-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    height: 36px;
    padding: 0 0.85rem;
    border-radius: 999px;
    background: var(--live-teal-100);
    border: 1px solid var(--mc-brand-border, #bfe8db);
    font-size: 0.76rem;
    font-weight: 700;
    color: var(--live-teal-600);
    text-transform: uppercase;
    letter-spacing: 0.04em;
    white-space: nowrap;
}

.live-sync-pill__dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #10b981;
    box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.5);
    animation: live-pulse 2s infinite;
}

@keyframes live-pulse {
    0% {
        transform: scale(0.95);
        box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.5);
    }
    70% {
        transform: scale(1.05);
        box-shadow: 0 0 0 6px rgba(16, 185, 129, 0);
    }
    100% {
        transform: scale(0.95);
        box-shadow: 0 0 0 0 rgba(16, 185, 129, 0);
    }
}

.live-clock-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    height: 36px;
    padding: 0 0.9rem;
    border-radius: 999px;
    background: var(--live-surface-solid);
    border: 1px solid var(--live-border);
    font-size: 0.86rem;
    font-weight: 600;
    color: var(--live-ink);
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}

.live-clock-pill__icon {
    color: var(--live-teal-600);
    flex-shrink: 0;
}

.live-theme-btn {
    width: 38px;
    height: 38px;
    border-radius: 999px;
    border: 1px solid var(--live-border-strong);
    background: var(--live-surface-solid);
    color: var(--live-muted);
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

.live-theme-btn:hover {
    background: var(--live-teal-50);
    color: var(--live-ink);
}

.live-back-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    height: 38px;
    padding: 0 1.05rem;
    border-radius: 999px;
    background: var(--live-surface-solid);
    border: 1px solid var(--live-border-strong);
    color: var(--live-ink);
    font-size: 0.85rem;
    font-weight: 600;
    text-decoration: none;
    white-space: nowrap;
    transition:
        border-color 0.15s ease,
        color 0.15s ease,
        background-color 0.15s ease;
}

.live-back-btn:hover {
    border-color: var(--mc-brand-border, #bfe8db);
    color: var(--live-teal-600);
    background: var(--live-teal-100);
}

.live-mobile-status {
    display: none;
}

.live-main {
    flex: 1;
    width: 100%;
    padding: 1.5rem 1.75rem 2.5rem;
    box-sizing: border-box;
}

.live-main__container {
    max-width: 1480px;
    margin: 0 auto;
    width: 100%;
}

.live-footer {
    border-top: 1px solid var(--live-border);
    background-color: var(--live-surface);
    background-image: var(--mc-glass-sheen);
    padding: 0.95rem 1.75rem;
}

.live-footer__inner {
    max-width: 1480px;
    margin: 0 auto;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.85rem;
    flex-wrap: wrap;
    font-size: 0.8rem;
    font-weight: 500;
    color: var(--live-muted);
}

.live-footer__meta {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.live-footer__sep {
    color: var(--live-border-strong);
}

.live-footer__phone {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    color: var(--live-teal-700);
    font-weight: 600;
    text-decoration: none;
}

.live-footer__phone:hover {
    text-decoration: underline;
    text-underline-offset: 2px;
}

@media (max-width: 768px) {
    .live-topbar {
        height: 56px;
        min-height: 56px;
    }

    .live-topbar__inner {
        padding: 0 0.9rem;
        flex-wrap: nowrap;
        gap: 0.6rem;
    }

    .live-brand {
        flex: 1 1 auto;
        min-width: 0;
        overflow: hidden;
    }

    .live-brand__logo.is-wide {
        height: 2.15rem;
        max-width: min(46vw, 10.5rem);
    }

    .live-brand__badge {
        display: none;
    }

    .live-brand__name-row strong {
        white-space: normal;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
        font-size: 0.94rem;
        line-height: 1.15;
    }

    .live-brand__text small {
        display: none;
    }

    .live-topbar__status {
        display: none;
    }

    .live-topbar__actions {
        flex: 0 0 auto;
        margin-left: 0;
        gap: 0.45rem;
    }

    .live-back-btn {
        height: 34px;
        padding: 0 0.8rem;
        font-size: 0.8rem;
        gap: 0.35rem;
    }

    .live-theme-btn {
        width: 34px;
        height: 34px;
    }

    .live-mobile-status {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        margin-bottom: 0.75rem;
    }

    .live-sync-pill {
        height: 30px;
        padding: 0 0.7rem;
        font-size: 0.72rem;
        gap: 0.38rem;
    }

    .live-clock-pill {
        height: 30px;
        padding: 0 0.75rem;
        font-size: 0.78rem;
        gap: 0.35rem;
    }

    .live-main {
        padding: 0.75rem 0.8rem 1.75rem;
    }

    .live-footer {
        padding: 0.85rem 0.95rem;
    }

    .live-footer__inner {
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-align: center;
        gap: 0.5rem;
    }
}

@media (max-width: 640px) {
    .live-topbar {
        height: 54px;
        min-height: 54px;
    }

    .live-topbar__inner {
        padding: 0 0.75rem;
        gap: 0.5rem;
    }

    .live-brand__logo,
    .live-brand__mark {
        width: 2rem;
        height: 2rem;
    }

    .live-brand__name-row strong {
        font-size: 0.9rem;
    }

    .live-back-btn {
        height: 34px;
        padding: 0 0.7rem;
        font-size: 0.77rem;
    }
}
</style>
