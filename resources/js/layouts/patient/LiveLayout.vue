<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import ClinicConnectCredit from '@/components/ClinicConnectCredit.vue';
import { dashboard as adminDashboard } from '@/routes';
import { liveDisplay as adminLiveDisplay } from '@/routes/admin';
import { dashboard as patientDashboard } from '@/routes/patient';

defineProps<{
    title?: string;
}>();

const page = usePage();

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
    () => clinic.value.name || (page.props.name as string) || 'Clinic Connect',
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

const canOpenTvDisplay = computed(
    () =>
        Boolean(page.props.auth?.staff) &&
        ((page.props.auth?.permissions as string[]) ?? []).includes(
            'access admin panel',
        ),
);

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
const isFullscreen = ref(false);
const canFullscreen = ref(false);
let timer: ReturnType<typeof setInterval> | null = null;

function syncFullscreenState(): void {
    isFullscreen.value = Boolean(document.fullscreenElement);
}

async function toggleFullscreen(): Promise<void> {
    if (!canFullscreen.value) {
        return;
    }

    try {
        if (!document.fullscreenElement) {
            await document.documentElement.requestFullscreen();
        } else {
            await document.exitFullscreen();
        }
    } catch {
        // Ignore browser fullscreen permission errors
    }
}

onMounted(() => {
    if (logoImgRef.value?.complete) {
        detectLogoAspect(logoImgRef.value);
    }

    canFullscreen.value = Boolean(document.fullscreenEnabled);
    syncFullscreenState();
    document.addEventListener('fullscreenchange', syncFullscreenState);

    timer = setInterval(() => {
        timeString.value = formatTime();
    }, 1000);
});

onUnmounted(() => {
    document.removeEventListener('fullscreenchange', syncFullscreenState);

    if (timer) {
        clearInterval(timer);
    }
});
</script>

<template>
    <div class="live-shell">
        <Head :title="title ?? 'Live Queue Status'" />

        <!-- Top Header Bar -->
        <header class="live-topbar">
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
                    <span v-else class="live-brand__mark" aria-hidden="true">
                        <i class="pi pi-heart-fill"></i>
                    </span>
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
                        <i class="pi pi-clock"></i>
                        <span>{{ timeString }}</span>
                    </div>
                </div>

                <div class="live-topbar__actions">
                    <button
                        v-if="canFullscreen"
                        type="button"
                        class="live-fullscreen-btn"
                        :title="
                            isFullscreen
                                ? 'Exit Fullscreen'
                                : 'Fullscreen TV Mode'
                        "
                        :aria-label="
                            isFullscreen
                                ? 'Exit Fullscreen'
                                : 'Fullscreen TV Mode'
                        "
                        @click="toggleFullscreen"
                    >
                        <i
                            :class="
                                isFullscreen
                                    ? 'pi pi-window-minimize'
                                    : 'pi pi-window-maximize'
                            "
                        ></i>
                    </button>

                    <Link
                        v-if="canOpenTvDisplay"
                        :href="adminLiveDisplay().url"
                        class="live-tv-switch-btn"
                        title="Open Waiting-Room TV Kiosk Display"
                    >
                        <i class="pi pi-desktop"></i>
                        <span>TV Mode</span>
                    </Link>

                    <Link :href="backHref" class="live-back-btn">
                        <i class="pi pi-arrow-left"></i>
                        <span>{{ backLabel }}</span>
                    </Link>
                </div>
            </div>
        </header>

        <!-- Main Content -->
        <main class="live-main">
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
                        <i class="pi pi-phone"></i>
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
    --live-teal-50: #f2f8f5;
    --live-teal-100: #e2f1ea;
    --live-teal-600: #0f766e;
    --live-teal-700: #115e59;
    --live-border: #e2ece7;
    --live-ink: #172521;
    --live-muted: #5c706a;

    min-height: 100vh;
    display: flex;
    flex-direction: column;
    background: linear-gradient(180deg, #fafaf7 0%, #f1f7f4 100%);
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
    background: rgba(255, 255, 255, 0.94);
    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);
    border-bottom: 1px solid var(--live-border);
    box-shadow: 0 2px 14px rgba(15, 45, 38, 0.04);
}

.live-topbar__inner {
    max-width: 1480px;
    margin: 0 auto;
    padding: 0.78rem 1.75rem;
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
    width: 2.4rem;
    height: 2.4rem;
    padding: 0.16rem;
    border-radius: 11px;
    object-fit: contain;
    border: 1px solid var(--live-border);
    background: #ffffff;
    flex-shrink: 0;
}

.live-brand__logo.is-wide {
    width: auto;
    height: 2.85rem;
    max-width: 13.5rem;
    padding: 0;
    border: none;
    border-radius: 0;
    background: transparent;
}

.live-brand__mark {
    width: 2.35rem;
    height: 2.35rem;
    border-radius: 12px;
    background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%);
    color: #ffffff;
    display: grid;
    place-items: center;
    font-size: 1rem;
    box-shadow: 0 4px 10px rgba(15, 118, 110, 0.22);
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
    font-size: 1.15rem;
    font-weight: 800;
    color: var(--live-ink);
    letter-spacing: -0.02em;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.live-brand__badge {
    font-size: 0.78rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    padding: 0.2rem 0.55rem;
    border-radius: 999px;
    background: var(--live-teal-100);
    color: var(--live-teal-700);
    flex-shrink: 0;
}

.live-brand__text small {
    font-size: 0.86rem;
    font-weight: 600;
    color: var(--live-teal-600);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.live-topbar__status {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    margin-left: auto;
    flex-shrink: 0;
}

.live-topbar__actions {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    flex-shrink: 0;
}

.live-sync-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.42rem 0.85rem;
    border-radius: 999px;
    background: rgba(16, 185, 129, 0.12);
    border: 1px solid rgba(16, 185, 129, 0.25);
    font-size: 0.82rem;
    font-weight: 800;
    color: #047857;
    text-transform: uppercase;
    letter-spacing: 0.05em;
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
    gap: 0.45rem;
    padding: 0.45rem 0.9rem;
    border-radius: 999px;
    background: var(--live-teal-50);
    border: 1px solid var(--live-border);
    font-size: 0.95rem;
    font-weight: 800;
    color: var(--live-ink);
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}

.live-clock-pill i {
    font-size: 0.92rem;
    color: var(--live-teal-600);
}

.live-fullscreen-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.45rem;
    height: 2.45rem;
    border-radius: 999px;
    background: #ffffff;
    border: 1px solid var(--live-border);
    color: var(--live-ink);
    font-size: 0.92rem;
    cursor: pointer;
    transition: all 0.16s ease;
}

.live-fullscreen-btn:hover {
    border-color: var(--live-teal-600);
    color: var(--live-teal-700);
    background: var(--live-teal-50);
}

.live-tv-switch-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.52rem 1rem;
    border-radius: 999px;
    background: var(--live-teal-600);
    border: 1px solid var(--live-teal-600);
    color: #ffffff;
    font-size: 0.9rem;
    font-weight: 700;
    text-decoration: none;
    white-space: nowrap;
    transition: all 0.16s ease;
}

.live-tv-switch-btn:hover {
    background: var(--live-teal-700);
    border-color: var(--live-teal-700);
}

.live-back-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.52rem 1rem;
    border-radius: 999px;
    background: #ffffff;
    border: 1px solid var(--live-border);
    color: var(--live-ink);
    font-size: 0.92rem;
    font-weight: 700;
    text-decoration: none;
    white-space: nowrap;
    transition: all 0.16s ease;
}

.live-back-btn:hover {
    border-color: var(--live-teal-600);
    color: var(--live-teal-700);
    background: var(--live-teal-50);
}

.live-main {
    flex: 1;
    width: 100%;
    padding: 1.35rem 1.75rem 2.25rem;
    box-sizing: border-box;
}

.live-main__container {
    max-width: 1480px;
    margin: 0 auto;
    width: 100%;
}

.live-footer {
    border-top: 1px solid var(--live-border);
    background: rgba(255, 255, 255, 0.8);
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
    font-weight: 600;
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
    color: #cbd5e1;
}

.live-footer__phone {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    color: var(--live-teal-700);
    font-weight: 700;
    text-decoration: none;
}

.live-footer__phone:hover {
    text-decoration: underline;
    text-underline-offset: 2px;
}

@media (max-width: 768px) {
    .live-topbar__inner {
        padding: 0.6rem 0.9rem;
        flex-wrap: wrap;
        row-gap: 0.55rem;
        column-gap: 0.6rem;
    }

    .live-brand {
        order: 1;
        flex: 1 1 auto;
    }

    .live-brand__logo.is-wide {
        height: 2.35rem;
        max-width: min(46vw, 10.5rem);
    }

    .live-brand__badge {
        display: none;
    }

    .live-topbar__actions {
        order: 2;
        margin-left: auto;
    }

    .live-tv-switch-btn,
    .live-back-btn {
        padding: 0.4rem 0.78rem;
        font-size: 0.8rem;
        gap: 0.35rem;
    }

    .live-topbar__status {
        order: 3;
        width: 100%;
        margin-left: 0;
        justify-content: space-between;
        padding-top: 0.5rem;
        border-top: 1px solid var(--live-border);
    }

    .live-sync-pill {
        padding: 0.3rem 0.68rem;
        font-size: 0.72rem;
        gap: 0.38rem;
    }

    .live-clock-pill {
        padding: 0.3rem 0.72rem;
        font-size: 0.8rem;
        gap: 0.35rem;
    }

    .live-clock-pill i {
        font-size: 0.78rem;
    }

    .live-fullscreen-btn {
        display: none;
    }

    .live-main {
        padding: 0.9rem 0.8rem 1.75rem;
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
</style>
