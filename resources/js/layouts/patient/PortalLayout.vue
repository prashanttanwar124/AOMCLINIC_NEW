<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import Toast from 'primevue/toast';
import { computed, onMounted, ref, watch } from 'vue';
import {
    create as bookAppointment,
    index as myAppointments,
} from '@/actions/App/Http/Controllers/Patient/PatientAppointmentController';
import ClinicConnectCredit from '@/components/ClinicConnectCredit.vue';
import FlashToastBridge from '@/components/FlashToastBridge.vue';
import { dashboard, liveStatus, logout } from '@/routes/patient';
import { index as bookMedicine } from '@/routes/patient/medicines';

defineProps<{
    title?: string;
}>();

const page = usePage();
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

onMounted(() => {
    if (logoImgRef.value?.complete) {
        detectLogoAspect(logoImgRef.value);
    }
});

watch(clinicLogoUrl, () => {
    isWideLogo.value = false;
});

const currentPath = computed(() => page.url);

const firstName = computed(() => {
    const full = patient.value?.name?.trim() ?? '';

    return full.split(/\s+/)[0] || 'Friend';
});

const patientInitials = computed(() => {
    if (!patient.value?.name) {
return 'AC';
}

    const parts = patient.value.name.trim().split(/\s+/);

    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase();
    }

    return parts[0].substring(0, 2).toUpperCase();
});

const navItems = computed(() => [
    {
        label: 'Home',
        shortLabel: 'Home',
        icon: 'pi pi-home',
        href: dashboard().url,
        accent: false,
    },
    {
        label: 'My Appointments',
        shortLabel: 'Appts',
        icon: 'pi pi-calendar',
        href: myAppointments().url,
        accent: false,
    },
    {
        label: 'Book Appointment',
        shortLabel: 'Book',
        icon: 'pi pi-plus-circle',
        href: bookAppointment().url,
        accent: true,
    },
    {
        label: 'Book Medicine',
        shortLabel: 'Medicine',
        icon: 'pi pi-box',
        href: bookMedicine().url,
        accent: false,
    },
    {
        label: 'Live Queue',
        shortLabel: 'Live',
        icon: 'pi pi-bolt',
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

    if (currentPathname === targetPathname) {
        return true;
    }

    if (
        targetPathname === myAppointments().url &&
        currentPathname.startsWith(bookAppointment().url)
    ) {
        return false;
    }

    return currentPathname.startsWith(`${targetPathname}/`);
};
</script>

<template>
    <div class="care-shell">
        <Head :title="title" />

        <!-- Clean Unified Top Bar (Laptop: Brand + Center Nav + User | Phone: Brand + User) -->
        <header class="care-topbar">
            <div class="care-topbar__inner">
                <Link :href="dashboard()" class="care-brand">
                    <img
                        v-if="clinicLogoUrl"
                        ref="logoImgRef"
                        :src="clinicLogoUrl"
                        :alt="clinicName"
                        class="care-brand__logo"
                        :class="{ 'is-wide': isWideLogo }"
                        @load="handleLogoLoad"
                    />
                    <span v-else class="care-brand__mark" aria-hidden="true">
                        <i class="pi pi-heart-fill"></i>
                    </span>
                    <span
                        v-if="!clinicLogoUrl || !isWideLogo"
                        class="care-brand__text"
                    >
                        <strong>{{ clinicName }}</strong>
                        <small>{{ clinicSubtext }}</small>
                    </span>
                </Link>

                <!-- Desktop Top Navigation Pills -->
                <nav class="care-desktop-nav" aria-label="Main navigation">
                    <Link
                        v-for="item in navItems"
                        :key="item.href"
                        :href="item.href"
                        class="care-desktop-nav__link"
                        :class="{
                            'is-active': isActiveRoute(item.href),
                            'is-accent': item.accent,
                        }"
                    >
                        <i :class="item.icon"></i>
                        <span>{{ item.label }}</span>
                    </Link>
                </nav>

                <!-- User & Sign Out -->
                <div class="care-topbar-user">
                    <div class="care-user-pill">
                        <span class="care-user-pill__avatar">{{
                            patientInitials
                        }}</span>
                        <span class="care-user-pill__name">{{
                            firstName
                        }}</span>
                    </div>
                    <Link
                        :href="logout()"
                        method="post"
                        as="button"
                        class="care-logout-btn"
                        aria-label="Sign out"
                        title="Sign out"
                    >
                        <i class="pi pi-sign-out"></i>
                        <span class="care-logout-btn__label">Sign out</span>
                    </Link>
                </div>
            </div>
        </header>

        <!-- Centered Main Content -->
        <main class="care-main">
            <div class="care-main__container">
                <slot />

                <footer class="care-credit-footer">
                    <ClinicConnectCredit />
                </footer>
            </div>
        </main>

        <!-- Mobile Bottom App Navigation Bar -->
        <nav class="care-bottom-nav" aria-label="Primary navigation">
            <Link
                v-for="item in navItems"
                :key="item.href"
                :href="item.href"
                class="care-bottom-nav__item"
                :class="{
                    'is-active': isActiveRoute(item.href),
                    'is-accent': item.accent,
                }"
            >
                <span class="care-bottom-nav__icon">
                    <i :class="item.icon"></i>
                </span>
                <span class="care-bottom-nav__label">{{
                    item.shortLabel
                }}</span>
            </Link>
        </nav>

        <Toast position="top-center" />
        <FlashToastBridge />
    </div>
</template>

<style scoped>
.care-shell {
    --care-sage-50: #f2f8f5;
    --care-sage-100: #e2f1ea;
    --care-sage-200: #c3e2d5;
    --care-sage-600: #0f766e;
    --care-sage-700: #115e59;
    --care-border: #dce8e2;
    --care-ink: #13221e;
    --care-muted: #435751;
    min-height: 100vh;
    background: linear-gradient(180deg, #fafaf7 0%, #f1f7f4 100%);
    display: flex;
    flex-direction: column;
    overflow-x: clip;
    font-size: 16px;
}

/* Top Bar */
.care-topbar {
    position: sticky;
    top: 0;
    z-index: 900;
    background: rgba(255, 255, 255, 0.94);
    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);
    border-bottom: 1px solid var(--care-border);
    box-shadow: 0 2px 14px rgba(15, 45, 38, 0.04);
}

.care-topbar__inner {
    max-width: 1100px;
    margin: 0 auto;
    padding: 0.7rem 1.25rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
}

.care-brand {
    display: inline-flex;
    align-items: center;
    gap: 0.65rem;
    text-decoration: none;
    min-width: 0;
}

.care-brand__logo {
    display: block;
    width: 2.35rem;
    height: 2.35rem;
    padding: 0.16rem;
    border-radius: 11px;
    object-fit: contain;
    border: 1px solid var(--care-border);
    background: #ffffff;
    flex-shrink: 0;
}

.care-brand__logo.is-wide {
    width: auto;
    height: 2.85rem;
    max-width: 13.5rem;
    padding: 0;
    border: none;
    border-radius: 0;
    background: transparent;
}

.care-brand__mark {
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 12px;
    background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%);
    color: #ffffff;
    display: grid;
    place-items: center;
    font-size: 0.98rem;
    box-shadow: 0 4px 10px rgba(15, 118, 110, 0.22);
    flex-shrink: 0;
}

.care-brand__text {
    display: flex;
    flex-direction: column;
    line-height: 1.15;
    min-width: 0;
}

.care-brand__text strong {
    font-size: 1.12rem;
    font-weight: 800;
    color: var(--care-ink);
    letter-spacing: -0.02em;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.care-brand__text small {
    font-size: 0.9rem;
    font-weight: 700;
    color: var(--care-sage-600);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* Desktop Center Nav */
.care-desktop-nav {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.32rem;
    border-radius: 999px;
    background: var(--care-sage-50);
    border: 1px solid var(--care-border);
}

.care-desktop-nav__link {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.58rem 1.05rem;
    border-radius: 999px;
    text-decoration: none;
    font-size: 0.96rem;
    font-weight: 700;
    color: var(--care-muted);
    transition: all 0.16s ease;
    white-space: nowrap;
}

.care-desktop-nav__link:hover {
    color: var(--care-ink);
    background: rgba(255, 255, 255, 0.75);
}

.care-desktop-nav__link.is-active {
    background: #ffffff;
    color: var(--care-sage-700);
    box-shadow: 0 2px 8px rgba(15, 45, 38, 0.08);
}

.care-desktop-nav__link.is-accent.is-active {
    background: var(--care-sage-600);
    color: #ffffff;
}

/* Top Bar User */
.care-topbar-user {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    flex-shrink: 0;
}

.care-user-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.25rem 0.7rem 0.25rem 0.25rem;
    border-radius: 999px;
    background: var(--care-sage-50);
    border: 1px solid var(--care-sage-200);
}

.care-user-pill__avatar {
    width: 2rem;
    height: 2rem;
    border-radius: 999px;
    background: var(--care-sage-600);
    color: #ffffff;
    font-size: 0.82rem;
    font-weight: 800;
    display: grid;
    place-items: center;
}

.care-user-pill__name {
    font-size: 0.94rem;
    font-weight: 700;
    color: var(--care-ink);
}

.care-logout-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.55rem 0.9rem;
    border-radius: 999px;
    border: 1px solid var(--care-border);
    background: #ffffff;
    color: var(--care-muted);
    font-family: inherit;
    font-size: 0.9rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.15s ease;
}

.care-logout-btn:hover {
    border-color: #fecaca;
    background: #fef2f2;
    color: #dc2626;
}

/* Main Content */
.care-main {
    flex: 1;
    width: 100%;
    min-width: 0;
    box-sizing: border-box;
    padding: 1.75rem 1.25rem 3rem;
}

.care-main__container {
    max-width: 1040px;
    margin: 0 auto;
    width: 100%;
    min-width: 0;
}

.care-credit-footer {
    margin-top: 2.25rem;
    padding-top: 1rem;
    border-top: 1px solid #e2ece7;
    text-align: center;
}

/* Mobile Bottom Nav */
.care-bottom-nav {
    display: none;
}

@media (max-width: 900px) {
    .care-topbar__inner {
        padding: 0.55rem 0.9rem;
        gap: 0.55rem;
    }

    .care-brand__logo.is-wide {
        height: 2.75rem;
        max-width: min(56vw, 12.5rem);
    }

    .care-user-pill__name {
        max-width: 5.5rem;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .care-desktop-nav {
        display: none;
    }

    .care-logout-btn__label {
        display: none;
    }

    .care-logout-btn {
        padding: 0.55rem;
        width: 2.65rem;
        height: 2.65rem;
        justify-content: center;
        font-size: 1.05rem;
    }

    .care-shell {
        --care-bottom-nav-height: 5.15rem;
    }

    .care-main {
        padding: 1rem 0.95rem calc(var(--care-bottom-nav-height) + 1.5rem + env(safe-area-inset-bottom, 0px));
    }

    .care-bottom-nav {
        display: grid;
        grid-template-columns: repeat(5, 1fr);
        position: fixed;
        left: 0;
        right: 0;
        bottom: 0;
        min-height: calc(var(--care-bottom-nav-height) + env(safe-area-inset-bottom, 0px));
        z-index: 1000;
        background: rgba(255, 255, 255, 0.98);
        backdrop-filter: blur(16px);
        -webkit-backdrop-filter: blur(16px);
        border-top: 1px solid var(--care-border);
        padding: 0.45rem 0.25rem calc(0.5rem + env(safe-area-inset-bottom, 0px));
        box-shadow: 0 -6px 22px rgba(15, 45, 38, 0.08);
    }

    .care-bottom-nav__item {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 0.24rem;
        padding: 0.2rem 0.1rem;
        border-radius: 14px;
        text-decoration: none;
        color: var(--care-muted);
        transition: all 0.16s ease;
        -webkit-tap-highlight-color: transparent;
    }

    .care-bottom-nav__icon {
        width: 2.95rem;
        height: 2.15rem;
        border-radius: 999px;
        display: grid;
        place-items: center;
        transition: all 0.16s ease;
    }

    .care-bottom-nav__icon i {
        font-size: 1.32rem;
    }

    .care-bottom-nav__label {
        font-size: 0.78rem;
        font-weight: 800;
        letter-spacing: -0.01em;
    }

    .care-bottom-nav__item.is-active {
        color: var(--care-sage-700);
    }

    .care-bottom-nav__item.is-active .care-bottom-nav__icon {
        background: var(--care-sage-100);
        color: var(--care-sage-700);
    }

    .care-bottom-nav__item.is-accent:not(.is-active) .care-bottom-nav__icon {
        color: var(--care-sage-600);
    }

    .care-bottom-nav__item.is-accent.is-active .care-bottom-nav__icon {
        background: var(--care-sage-600);
        color: #ffffff;
    }
}
</style>
