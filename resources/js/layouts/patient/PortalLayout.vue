<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    CalendarDays,
    CalendarPlus,
    ClipboardList,
    Home,
    LogOut,
    Menu,
    Moon,
    PanelLeftClose,
    PanelLeftOpen,
    Pill,
    Radio,
    Sun,
    X,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import Toast from 'primevue/toast';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import {
    create as bookAppointment,
    index as myAppointments,
} from '@/actions/App/Http/Controllers/Patient/PatientAppointmentController';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import ClinicConnectCredit from '@/components/ClinicConnectCredit.vue';
import FlashToastBridge from '@/components/FlashToastBridge.vue';
import { useAppearance } from '@/composables/useAppearance';
import { dashboard, liveStatus, logout } from '@/routes/patient';
import {
    bookings as myMedicineBookings,
    index as bookMedicine,
} from '@/routes/patient/medicines';

const SIDEBAR_STORAGE_KEY = 'cc.patient.sidebarCollapsed';

const props = defineProps<{
    title?: string;
}>();

const page = usePage();
const { resolvedAppearance, updateAppearance } = useAppearance();

function toggleTheme(): void {
    updateAppearance(resolvedAppearance.value === 'dark' ? 'light' : 'dark', {
        animate: true,
    });
}

const patient = computed(() => page.props.auth.patient!);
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
    () => clinic.value.name || (page.props.name as string) || 'AOM Care',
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

const sidebarCollapsed = ref(false);
const mobileNavOpen = ref(false);
const isScrolled = ref(false);
const istClockText = ref('');
let clockTimer: ReturnType<typeof setInterval> | null = null;
let scrollRafId: number | null = null;

function readSidebarPreference(): void {
    try {
        sidebarCollapsed.value =
            window.localStorage.getItem(SIDEBAR_STORAGE_KEY) === '1';
    } catch {
        sidebarCollapsed.value = false;
    }
}

function toggleSidebarCollapse(): void {
    sidebarCollapsed.value = !sidebarCollapsed.value;

    try {
        window.localStorage.setItem(
            SIDEBAR_STORAGE_KEY,
            sidebarCollapsed.value ? '1' : '0',
        );
    } catch {
        // Ignore storage restrictions.
    }
}

function refreshIstClock(): void {
    const now = new Date();
    const datePart = new Intl.DateTimeFormat('en-IN', {
        timeZone: 'Asia/Kolkata',
        day: '2-digit',
        month: 'short',
    }).format(now);
    const timePart = new Intl.DateTimeFormat('en-IN', {
        timeZone: 'Asia/Kolkata',
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
    })
        .format(now)
        .toUpperCase();

    istClockText.value = `${datePart} · ${timePart}`;
}

function handleScroll(): void {
    if (scrollRafId !== null) {
        return;
    }

    scrollRafId = window.requestAnimationFrame(() => {
        scrollRafId = null;
        const next = window.scrollY > 4;

        if (next !== isScrolled.value) {
            isScrolled.value = next;
        }
    });
}

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && mobileNavOpen.value) {
        mobileNavOpen.value = false;
    }
}

function handleViewportResize(): void {
    if (window.innerWidth > 1024 && mobileNavOpen.value) {
        mobileNavOpen.value = false;
    }
}

function openMobileNav(): void {
    mobileNavOpen.value = true;
}

function closeMobileNav(): void {
    mobileNavOpen.value = false;
}

watch(mobileNavOpen, (open) => {
    document.documentElement.style.overflowY = open ? 'hidden' : '';
});

onMounted(() => {
    readSidebarPreference();

    if (logoImgRef.value?.complete) {
        detectLogoAspect(logoImgRef.value);
    }

    refreshIstClock();
    handleScroll();
    clockTimer = setInterval(refreshIstClock, 30_000);
    window.addEventListener('scroll', handleScroll, { passive: true });
    window.addEventListener('keydown', handleKeydown);
    window.addEventListener('resize', handleViewportResize, { passive: true });
});

onBeforeUnmount(() => {
    document.documentElement.style.overflowY = '';

    if (scrollRafId !== null) {
        window.cancelAnimationFrame(scrollRafId);
        scrollRafId = null;
    }

    if (clockTimer) {
        clearInterval(clockTimer);
        clockTimer = null;
    }

    window.removeEventListener('scroll', handleScroll);
    window.removeEventListener('keydown', handleKeydown);
    window.removeEventListener('resize', handleViewportResize);
});

const currentPath = computed(() => page.url);

watch(currentPath, () => {
    closeMobileNav();
});

const patientDisplayName = computed(
    () => patient.value?.name?.trim() || 'Patient',
);

const patientInitials = computed(() => {
    if (!patient.value?.name) {
        return 'AC';
    }

    const parts = patient.value.name.trim().split(/\s+/).filter(Boolean);

    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase();
    }

    return parts[0].substring(0, 2).toUpperCase();
});

type NavItem = {
    label: string;
    icon: LucideIcon;
    href: string;
    liveDot?: boolean;
};

type NavGroup = {
    label: string;
    items: NavItem[];
};

const navGroups = computed<NavGroup[]>(() => [
    {
        label: 'Overview',
        items: [
            {
                label: 'Home',
                icon: Home,
                href: dashboard().url,
            },
            {
                label: 'Live Queue',
                icon: Radio,
                href: liveStatus().url,
                liveDot: true,
            },
        ],
    },
    {
        label: 'Appointments',
        items: [
            {
                label: 'Book Appointment',
                icon: CalendarPlus,
                href: bookAppointment().url,
            },
            {
                label: 'My Appointments',
                icon: CalendarDays,
                href: myAppointments().url,
            },
        ],
    },
    {
        label: 'Pharmacy',
        items: [
            {
                label: 'Book Medicine',
                icon: Pill,
                href: bookMedicine().url,
            },
            {
                label: 'My Medicine Bookings',
                icon: ClipboardList,
                href: myMedicineBookings().url,
            },
        ],
    },
]);

const mobileNavItems = computed(() => [
    {
        label: 'Home',
        icon: Home,
        href: dashboard().url,
        accent: false,
    },
    {
        label: 'Appts',
        icon: CalendarDays,
        href: myAppointments().url,
        accent: false,
    },
    {
        label: 'Book',
        icon: CalendarPlus,
        href: bookAppointment().url,
        accent: true,
    },
    {
        label: 'Medicine',
        icon: Pill,
        href: bookMedicine().url,
        accent: false,
    },
    {
        label: 'Live',
        icon: Radio,
        href: liveStatus().url,
        accent: false,
    },
]);

const isActiveRoute = (href: string): boolean => {
    if (href.startsWith('#')) {
        return false;
    }

    const currentPathname = currentPath.value.split('?')[0].replace(/\/+$/, '');
    const targetPathname = href.split('?')[0].replace(/\/+$/, '');

    if (targetPathname === dashboard().url.replace(/\/+$/, '')) {
        return currentPathname === targetPathname;
    }

    if (currentPathname === targetPathname) {
        return true;
    }

    if (
        targetPathname === myAppointments().url.replace(/\/+$/, '') &&
        currentPathname.startsWith(bookAppointment().url.replace(/\/+$/, ''))
    ) {
        return false;
    }

    if (
        targetPathname === bookMedicine().url.replace(/\/+$/, '') &&
        currentPathname.startsWith(myMedicineBookings().url.replace(/\/+$/, ''))
    ) {
        return false;
    }

    return currentPathname.startsWith(`${targetPathname}/`);
};

const currentSectionLabel = computed(() => {
    for (const group of navGroups.value) {
        for (const item of group.items) {
            if (isActiveRoute(item.href)) {
                return item.label;
            }
        }
    }

    return props.title || 'Home';
});

const pageTitle = computed(() => props.title || 'Patient Care Space');
</script>

<template>
    <div
        class="care-shell"
        :class="{
            'is-collapsed': sidebarCollapsed,
            'is-mobile-open': mobileNavOpen,
        }"
    >
        <Head :title="pageTitle" />

        <!-- Mobile Backdrop -->
        <Transition name="care-fade">
            <div
                v-if="mobileNavOpen"
                class="care-backdrop"
                @click="closeMobileNav"
            />
        </Transition>

        <!-- Floating Frosted Airy Sidebar (Desktop) / Slide-Over Drawer (Mobile) -->
        <aside class="care-sidebar" aria-label="Patient portal navigation">
            <div class="care-sidebar__head">
                <Link
                    :href="dashboard()"
                    class="care-brand"
                    :title="sidebarCollapsed ? clinicName : undefined"
                    @click="closeMobileNav"
                >
                    <img
                        v-if="clinicLogoUrl"
                        ref="logoImgRef"
                        :src="clinicLogoUrl"
                        :alt="clinicName"
                        class="care-brand__logo"
                        :class="{ 'is-wide': isWideLogo && !sidebarCollapsed }"
                        @load="handleLogoLoad"
                    />
                    <AppLogoIcon
                        v-else
                        class="care-brand__mark"
                        aria-hidden="true"
                    />
                    <span
                        v-if="(!clinicLogoUrl || !isWideLogo) && !sidebarCollapsed"
                        class="care-brand__text"
                    >
                        <strong>{{ clinicName }}</strong>
                        <small>Patient Care Space</small>
                    </span>
                </Link>

                <button
                    type="button"
                    class="care-circle-btn care-collapse-btn"
                    :aria-label="
                        sidebarCollapsed
                            ? 'Expand sidebar'
                            : 'Collapse sidebar'
                    "
                    :title="
                        sidebarCollapsed
                            ? 'Expand sidebar'
                            : 'Collapse sidebar'
                    "
                    @click="toggleSidebarCollapse"
                >
                    <PanelLeftOpen v-if="sidebarCollapsed" :size="16" />
                    <PanelLeftClose v-else :size="16" />
                </button>

                <button
                    type="button"
                    class="care-circle-btn care-mobile-close"
                    aria-label="Close navigation"
                    @click="closeMobileNav"
                >
                    <X :size="16" />
                </button>
            </div>

            <nav class="care-nav">
                <div
                    v-for="group in navGroups"
                    :key="group.label"
                    class="care-nav__group"
                >
                    <p class="care-nav__heading">{{ group.label }}</p>
                    <Link
                        v-for="item in group.items"
                        :key="item.href"
                        :href="item.href"
                        class="care-nav__item"
                        :class="{ 'is-active': isActiveRoute(item.href) }"
                        :title="sidebarCollapsed ? item.label : undefined"
                        @click="closeMobileNav"
                    >
                        <component
                            :is="item.icon"
                            :size="17"
                            :stroke-width="1.85"
                            class="care-nav__icon"
                            aria-hidden="true"
                        />
                        <span class="care-nav__label">{{ item.label }}</span>
                        <span
                            v-if="item.liveDot"
                            class="care-nav__live-dot"
                            aria-hidden="true"
                        />
                    </Link>
                </div>
            </nav>

            <div class="care-sidebar__footer">
                <div
                    class="care-user-chip"
                    :title="sidebarCollapsed ? patientDisplayName : undefined"
                >
                    <span class="care-user-chip__avatar" aria-hidden="true">
                        {{ patientInitials }}
                    </span>
                    <div class="care-user-chip__meta">
                        <strong>{{ patientDisplayName }}</strong>
                        <span>Patient Account</span>
                    </div>
                </div>

                <Link
                    :href="logout()"
                    method="post"
                    as="button"
                    class="care-logout-btn"
                    :title="sidebarCollapsed ? 'Sign Out' : undefined"
                    :aria-label="sidebarCollapsed ? 'Sign Out' : undefined"
                >
                    <LogOut :size="15" aria-hidden="true" />
                    <span class="care-logout-btn__label">Sign Out</span>
                </Link>
            </div>
        </aside>

        <!-- Right Main Wrapper -->
        <div class="care-main-wrap">
            <!-- Pixel-Matched GPU Aurora Top-Edge Mask -->
            <div
                class="care-top-mask"
                :class="{ 'is-scrolled': isScrolled }"
                aria-hidden="true"
            />

            <!-- Minimal Sticky Utility Bar (Zero Nav Links) -->
            <header class="care-topbar" :class="{ 'is-scrolled': isScrolled }">
                <div class="care-topbar__left">
                    <button
                        type="button"
                        class="care-circle-btn care-mobile-toggle"
                        aria-label="Open navigation menu"
                        @click="openMobileNav"
                    >
                        <Menu :size="17" />
                    </button>

                    <strong class="care-section-title">{{
                        currentSectionLabel
                    }}</strong>
                </div>

                <div class="care-topbar__right">
                    <div v-if="istClockText" class="care-clock-pill">
                        <span class="care-clock-pill__dot" aria-hidden="true" />
                        <span>{{ istClockText }}</span>
                    </div>

                    <button
                        type="button"
                        class="care-circle-btn"
                        :aria-label="
                            resolvedAppearance === 'dark'
                                ? 'Switch to light mode'
                                : 'Switch to dark mode'
                        "
                        @click="toggleTheme"
                    >
                        <Sun v-if="resolvedAppearance === 'dark'" :size="17" />
                        <Moon v-else :size="17" />
                    </button>
                </div>
            </header>

            <main class="care-main">
                <div class="care-main__container">
                    <slot />

                    <footer class="care-footer">
                        <ClinicConnectCredit />
                    </footer>
                </div>
            </main>
        </div>

        <!-- Solid Opaque Mobile Bottom Navigation Bar -->
        <nav
            class="care-bottom-nav"
            :style="{
                gridTemplateColumns: `repeat(${mobileNavItems.length}, 1fr)`,
            }"
            aria-label="Primary navigation"
        >
            <Link
                v-for="item in mobileNavItems"
                :key="item.href"
                :href="item.href"
                class="care-bottom-nav__item"
                :class="{
                    'is-active': isActiveRoute(item.href),
                    'is-accent': item.accent,
                }"
            >
                <span class="care-bottom-nav__icon">
                    <component :is="item.icon" :size="18" aria-hidden="true" />
                </span>
                <span class="care-bottom-nav__label">{{ item.label }}</span>
            </Link>
        </nav>

        <Toast position="top-center" />
        <FlashToastBridge />
    </div>
</template>

<style scoped>
.care-shell {
    --care-surface: var(--mc-glass-bg, rgba(255, 255, 255, 0.86));
    --care-surface-strong: var(--mc-glass-bg-strong, rgba(255, 255, 255, 0.94));
    --care-surface-solid: var(--mc-surface, #ffffff);
    --care-subtle: var(--mc-glass-bg-subtle, rgba(246, 249, 248, 0.78));
    --care-border: var(--mc-glass-border, rgba(15, 23, 26, 0.085));
    --care-border-strong: var(--mc-line-strong, rgba(15, 23, 26, 0.13));
    --care-ink: var(--mc-ink, #11181c);
    --care-ink-2: var(--mc-ink-2, #4c5b61);
    --care-ink-3: var(--mc-ink-3, #7b8a90);
    --care-brand: var(--mc-brand, #0b6e5c);
    --care-brand-soft: var(--mc-brand-soft, #e9f7f2);
    --care-brand-border: var(--mc-brand-border, #bfe8db);
    --care-hover: rgba(15, 23, 26, 0.045);

    min-height: 100vh;
    display: flex;
    background: transparent;
    color: var(--care-ink);
    overflow-x: clip;
    font-family: var(--mc-font-sans, 'Plus Jakarta Sans', system-ui, sans-serif);
    font-size: 14.5px;
    -webkit-font-smoothing: antialiased;
    -moz-osx-font-smoothing: grayscale;
}

:global(html.app-dark .care-shell) {
    --care-surface: var(--mc-glass-bg, rgba(17, 26, 31, 0.86));
    --care-surface-strong: var(--mc-glass-bg-strong, rgba(19, 29, 35, 0.94));
    --care-subtle: var(--mc-glass-bg-subtle, rgba(255, 255, 255, 0.045));
    --care-border: var(--mc-glass-border, rgba(237, 244, 242, 0.11));
    --care-hover: rgba(255, 255, 255, 0.06);
    background: transparent;
}

/* =========================================================================
   Floating Airy Sidebar (Desktop)
   ========================================================================= */
.care-sidebar {
    width: 264px;
    flex-shrink: 0;
    position: sticky;
    top: 12px;
    margin: 12px 0 12px 12px;
    height: calc(100vh - 24px);
    height: calc(100dvh - 24px);
    border-radius: 22px;
    background-color: var(--care-surface);
    background-image: var(--mc-glass-sheen);
    border: 1px solid var(--care-border);
    box-shadow: var(--mc-glass-shadow, var(--card-shadow));
    display: flex;
    flex-direction: column;
    overflow: hidden;
    overflow-x: hidden;
    z-index: 40;
    transition: width 0.22s cubic-bezier(0.22, 1, 0.36, 1);
}

.care-shell.is-collapsed .care-sidebar {
    width: 76px;
}

.care-sidebar__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 16px 14px 14px;
    border-bottom: 1px solid var(--care-border);
    flex-shrink: 0;
}

.care-shell.is-collapsed .care-sidebar__head {
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 14px 0 12px;
    gap: 10px;
}

.care-brand {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    text-decoration: none;
    color: inherit;
    min-width: 0;
    flex: 1;
}

.care-shell.is-collapsed .care-brand {
    flex: 0 0 auto;
    justify-content: center;
}

.care-brand__logo {
    display: block;
    width: 34px;
    height: 34px;
    padding: 2px;
    border-radius: 10px;
    object-fit: contain;
    border: 1px solid var(--care-border);
    background: #ffffff;
    flex-shrink: 0;
}

.care-brand__logo.is-wide {
    width: auto;
    height: 34px;
    max-width: 11rem;
    padding: 0;
    border: none;
    border-radius: 0;
    background: transparent;
}

.care-brand__mark {
    width: 34px;
    height: 34px;
    flex-shrink: 0;
}

.care-brand__text {
    display: flex;
    flex-direction: column;
    line-height: 1.16;
    min-width: 0;
}

.care-brand__text strong {
    font-size: 14.5px;
    font-weight: 700;
    color: var(--care-ink);
    letter-spacing: -0.022em;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.care-brand__text small {
    font-size: 11px;
    font-weight: 600;
    color: var(--care-brand);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    margin-top: 2px;
}

.care-circle-btn {
    width: 34px;
    height: 34px;
    border-radius: 999px;
    border: 1px solid var(--care-border);
    background: var(--care-surface-solid);
    color: var(--care-ink-2);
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

.care-circle-btn:hover {
    background: var(--care-subtle);
    border-color: var(--care-border-strong);
    color: var(--care-ink);
}

.care-mobile-close,
.care-mobile-toggle {
    display: none;
}

/* Grouped Nav Links */
.care-nav {
    flex: 1;
    overflow-y: auto;
    overflow-x: hidden;
    padding: 16px 12px;
    display: flex;
    flex-direction: column;
    gap: 18px;
}

.care-shell.is-collapsed .care-nav {
    padding: 14px 0 22px;
    gap: 10px;
    align-items: center;
    scrollbar-width: none;
}

.care-shell.is-collapsed .care-nav::-webkit-scrollbar {
    display: none;
}

.care-nav__group {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.care-shell.is-collapsed .care-nav__group {
    width: 100%;
    align-items: center;
}

.care-nav__heading {
    margin: 0;
    padding: 0 12px 6px;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.07em;
    color: var(--care-ink-3);
    white-space: nowrap;
}

.care-shell.is-collapsed .care-nav__heading {
    display: none;
}

.care-nav__item {
    position: relative;
    display: flex;
    align-items: center;
    gap: 11px;
    height: 40px;
    padding: 0 13px;
    border-radius: 13px;
    color: var(--care-ink-2);
    font-size: 13.5px;
    font-weight: 500;
    text-decoration: none;
    white-space: nowrap;
    transition:
        background-color 0.15s ease,
        color 0.15s ease,
        box-shadow 0.15s ease;
}

.care-shell.is-collapsed .care-nav__item {
    justify-content: center;
    padding: 0;
    width: 44px;
    height: 44px;
    margin: 0 auto;
    border-radius: 14px;
}

.care-nav__item:hover {
    background: var(--care-hover);
    color: var(--care-ink);
}

.care-nav__item.is-active {
    background: var(--mc-pill-dark, #141c1f);
    color: var(--mc-pill-dark-ink, #ffffff);
    font-weight: 600;
    box-shadow: 0 6px 16px -8px rgba(15, 23, 26, 0.35);
}

.care-nav__icon {
    flex-shrink: 0;
}

.care-nav__label {
    overflow: hidden;
    text-overflow: ellipsis;
}

.care-shell.is-collapsed .care-nav__label {
    display: none;
}

.care-nav__live-dot {
    margin-left: auto;
    width: 7px;
    height: 7px;
    border-radius: 999px;
    background: #10b981;
    flex-shrink: 0;
}

.care-nav__item.is-active .care-nav__live-dot {
    background: #5eead4;
}

.care-shell.is-collapsed .care-nav__live-dot {
    position: absolute;
    top: 7px;
    right: 7px;
    margin-left: 0;
}

/* Sidebar Footer */
.care-sidebar__footer {
    border-top: 1px solid var(--care-border);
    padding: 12px;
    display: flex;
    flex-direction: column;
    gap: 9px;
    flex-shrink: 0;
}

.care-shell.is-collapsed .care-sidebar__footer {
    padding: 12px 0;
    align-items: center;
}

.care-user-chip {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 4px;
    min-width: 0;
}

.care-shell.is-collapsed .care-user-chip {
    justify-content: center;
    padding: 0;
}

.care-user-chip__avatar {
    width: 34px;
    height: 34px;
    border-radius: 999px;
    background: var(--care-brand-soft);
    color: var(--care-brand);
    border: 1px solid var(--care-brand-border);
    font-size: 11.5px;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.care-user-chip__meta {
    display: flex;
    flex-direction: column;
    min-width: 0;
    line-height: 1.22;
}

.care-shell.is-collapsed .care-user-chip__meta {
    display: none;
}

.care-user-chip__meta strong {
    font-size: 13px;
    font-weight: 700;
    color: var(--care-ink);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.care-user-chip__meta span {
    font-size: 11px;
    color: var(--care-ink-3);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.care-logout-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    width: 100%;
    height: 38px;
    border-radius: 999px;
    border: 1px solid var(--care-border-strong);
    background: var(--care-surface-solid);
    color: var(--care-ink);
    font-family: inherit;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease,
        color 0.15s ease;
}

.care-shell.is-collapsed .care-logout-btn {
    width: 40px;
    height: 40px;
    padding: 0;
    margin: 0 auto;
}

.care-shell.is-collapsed .care-logout-btn__label {
    display: none;
}

.care-logout-btn:hover {
    border-color: var(--mc-danger-border, #fecaca);
    background: var(--mc-danger-bg, #fef2f2);
    color: var(--mc-danger-ink, #b91c1c);
}

/* =========================================================================
   Right Main Wrapper + Solid Opaque Utility Topbar + GPU Top Mask
   ========================================================================= */
.care-main-wrap {
    flex: 1 1 auto;
    min-width: 0;
    overflow-x: clip;
    display: flex;
    flex-direction: column;
}

.care-top-mask {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    height: 28px;
    z-index: 29;
    pointer-events: none;
    opacity: 0;
    background: var(--mc-aurora-bg);
    background-size: 100% 100vh;
    background-size: 100% 100dvh;
    background-position: 0 0;
    background-repeat: no-repeat;
    transform: translate3d(0, 0, 0);
}

.care-top-mask.is-scrolled {
    opacity: 1;
}

@media print {
    .care-top-mask {
        display: none !important;
    }
}

.care-topbar {
    position: sticky;
    top: 12px;
    z-index: 30;
    margin: 12px 24px 0;
    min-height: 60px;
    min-width: 0;
    max-width: 100%;
    padding: 8px 16px 8px 20px;
    border-radius: 20px;
    box-sizing: border-box;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    background-color: var(--mc-surface, #ffffff);
    background-image: none;
    backdrop-filter: none;
    -webkit-backdrop-filter: none;
    border: 1px solid var(--mc-glass-border, rgba(15, 23, 26, 0.085));
    box-shadow: var(--mc-glass-shadow, var(--card-shadow));
    flex-shrink: 0;
    transition:
        background-color 0.2s ease,
        box-shadow 0.2s ease,
        border-color 0.2s ease;
}

.care-topbar.is-scrolled {
    background-color: var(--mc-surface, #ffffff);
    box-shadow:
        0 16px 40px -14px rgba(15, 23, 26, 0.16),
        0 4px 14px -6px rgba(15, 23, 26, 0.08);
}

:global(html.app-dark .care-topbar) {
    background-color: var(--mc-surface, #11191c);
}

:global(html.app-dark .care-topbar.is-scrolled) {
    background-color: var(--mc-surface, #11191c);
    box-shadow: 0 20px 48px -14px rgba(0, 0, 0, 0.62);
}

.care-topbar__left,
.care-topbar__right {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 0;
    max-width: 100%;
}

.care-section-title {
    font-size: 14.5px;
    font-weight: 700;
    letter-spacing: -0.02em;
    color: var(--care-ink);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.care-clock-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 34px;
    padding: 0 12px;
    border-radius: 999px;
    background: var(--care-surface-solid);
    border: 1px solid var(--care-border);
    color: var(--care-ink-2);
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
}

.care-clock-pill__dot {
    width: 6px;
    height: 6px;
    border-radius: 999px;
    background: var(--care-brand);
    flex-shrink: 0;
}

.care-main {
    flex: 1 1 auto;
    width: 100%;
    min-width: 0;
    overflow-x: clip;
    box-sizing: border-box;
    padding: 16px 24px 48px;
}

.care-main__container {
    max-width: 1200px;
    margin: 0 auto;
    width: 100%;
    min-width: 0;
}

.care-footer {
    margin-top: 2.5rem;
    padding-top: 1.25rem;
    border-top: 1px solid var(--care-border);
    text-align: center;
}

/* =========================================================================
   Mobile Backdrop, Solid Opaque Slide-Over Drawer & Bottom Nav
   ========================================================================= */
.care-backdrop,
.care-bottom-nav {
    display: none;
}

.care-fade-enter-active,
.care-fade-leave-active {
    transition: opacity 0.18s ease;
}

.care-fade-enter-from,
.care-fade-leave-to {
    opacity: 0;
}

@media (max-width: 1024px) {
    .care-collapse-btn {
        display: none;
    }

    .care-mobile-toggle,
    .care-mobile-close {
        display: inline-flex;
    }

    .care-sidebar {
        position: fixed;
        top: 0;
        left: 0;
        bottom: 0;
        margin: 0;
        height: 100vh;
        height: 100dvh;
        width: min(286px, 84vw) !important;
        border-radius: 0 22px 22px 0;
        background: linear-gradient(180deg, #f3faf7 0%, #ffffff 22%, #ffffff 100%);
        background-color: #ffffff;
        backdrop-filter: none;
        -webkit-backdrop-filter: none;
        border-right: 1px solid rgba(15, 23, 26, 0.1);
        box-shadow: 0 24px 64px rgba(11, 17, 19, 0.28);
        transform: translateX(-100%);
        z-index: 1050;
        transition: transform 0.24s cubic-bezier(0.22, 1, 0.36, 1);
    }

    :global(html.app-dark .care-sidebar) {
        background: linear-gradient(180deg, #132127 0%, #0e161a 22%, #0e161a 100%);
        background-color: #0e161a;
        backdrop-filter: none;
        -webkit-backdrop-filter: none;
        border-right: 1px solid rgba(237, 244, 242, 0.14);
        box-shadow: 0 28px 68px rgba(0, 0, 0, 0.68);
    }

    .care-shell.is-mobile-open .care-sidebar {
        transform: translateX(0);
    }

    .care-shell.is-collapsed .care-sidebar__head {
        flex-direction: row;
        justify-content: space-between;
        padding: 16px 14px 14px;
    }

    .care-shell.is-collapsed .care-brand {
        flex: 1;
        justify-content: flex-start;
    }

    .care-shell.is-collapsed .care-nav__heading {
        display: block;
    }

    .care-shell.is-collapsed .care-nav__label,
    .care-shell.is-collapsed .care-logout-btn__label {
        display: inline;
    }

    .care-shell.is-collapsed .care-user-chip__meta {
        display: flex;
    }

    .care-shell.is-collapsed .care-nav {
        padding: 16px 12px;
        gap: 18px;
        align-items: stretch;
        scrollbar-width: auto;
    }

    .care-shell.is-collapsed .care-nav__group {
        align-items: stretch;
    }

    .care-shell.is-collapsed .care-nav__item {
        width: auto;
        height: 40px;
        border-radius: 13px;
        justify-content: flex-start;
        padding: 0 13px;
        margin: 0;
    }

    .care-shell.is-collapsed .care-nav__live-dot {
        position: static;
        margin-left: auto;
    }

    .care-shell.is-collapsed .care-sidebar__footer {
        padding: 12px;
        align-items: stretch;
    }

    .care-shell.is-collapsed .care-user-chip {
        justify-content: flex-start;
        padding: 4px;
    }

    .care-shell.is-collapsed .care-logout-btn {
        width: 100%;
        height: 38px;
        padding: 0 14px;
    }

    .care-backdrop {
        display: block;
        position: fixed;
        inset: 0;
        background: rgba(11, 17, 19, 0.52);
        backdrop-filter: blur(4px);
        -webkit-backdrop-filter: blur(4px);
        z-index: 1040;
    }

    .care-top-mask {
        height: 22px;
    }

    .care-topbar {
        top: 10px;
        margin: 10px 14px 0;
        min-height: 54px;
        height: 54px;
        border-radius: 16px;
        padding: 6px 12px;
        flex-wrap: nowrap;
        gap: 10px;
    }

    .care-topbar__left {
        flex: 1 1 auto;
        min-width: 0;
        overflow: hidden;
    }

    .care-topbar__right {
        flex: 0 0 auto;
        flex-wrap: nowrap;
        gap: 6px;
    }

    .care-main {
        padding: 16px 18px 40px;
    }
}

@media (max-width: 900px) {
    .care-shell {
        --care-bottom-nav-height: 4.95rem;
    }

    .care-main {
        padding: 16px 14px
            calc(
                var(--care-bottom-nav-height) + 1.5rem +
                    env(safe-area-inset-bottom, 0px)
            );
    }

    .care-bottom-nav {
        display: grid;
        position: fixed;
        left: 0;
        right: 0;
        bottom: 0;
        min-height: calc(
            var(--care-bottom-nav-height) + env(safe-area-inset-bottom, 0px)
        );
        z-index: 1000;
        background-color: var(--mc-surface, #ffffff);
        background-image: none;
        backdrop-filter: none;
        -webkit-backdrop-filter: none;
        border-top: 1px solid var(--care-border);
        box-shadow: 0 -8px 28px -16px rgba(15, 23, 26, 0.14);
        padding: 0.42rem 0.35rem calc(0.5rem + env(safe-area-inset-bottom, 0px));
    }

    :global(html.app-dark .care-bottom-nav) {
        background-color: var(--mc-surface, #11191c);
    }

    .care-bottom-nav__item {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 0.22rem;
        padding: 0.2rem 0.1rem;
        border-radius: 12px;
        text-decoration: none;
        color: var(--care-ink-2);
        transition: color 0.15s ease;
        -webkit-tap-highlight-color: transparent;
    }

    .care-bottom-nav__icon {
        width: 2.85rem;
        height: 2rem;
        border-radius: 999px;
        display: grid;
        place-items: center;
        transition:
            background-color 0.15s ease,
            color 0.15s ease;
    }

    .care-bottom-nav__label {
        font-size: 0.7rem;
        font-weight: 700;
        letter-spacing: -0.01em;
    }

    .care-bottom-nav__item.is-active {
        color: var(--care-ink);
    }

    .care-bottom-nav__item.is-active .care-bottom-nav__icon {
        background: var(--mc-pill-dark, #141c1f);
        color: var(--mc-pill-dark-ink, #ffffff);
    }

    .care-bottom-nav__item.is-accent:not(.is-active) .care-bottom-nav__icon {
        color: var(--care-brand);
    }
}

@media (max-width: 600px) {
    .care-topbar {
        margin: 8px 12px 0;
        min-height: 52px;
        height: 52px;
        padding: 6px 10px;
        gap: 8px;
    }

    .care-topbar .care-circle-btn {
        width: 34px;
        height: 34px;
    }

    .care-section-title {
        font-size: 13.5px;
    }

    .care-clock-pill {
        display: none;
    }
}
</style>
