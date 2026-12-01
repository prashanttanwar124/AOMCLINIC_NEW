<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Toast from 'primevue/toast';
import FlashToastBridge from '@/components/FlashToastBridge.vue';
import {
    create as bookAppointment,
    index as myAppointments,
} from '@/actions/App/Http/Controllers/Patient/PatientAppointmentController';
import { dashboard, liveStatus, logout } from '@/routes/patient';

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
    () => clinic.value.doctorName || 'Wellness & Care',
);
const clinicLogoUrl = computed(() => clinic.value.logoUrl ?? null);
const currentPath = computed(() => page.url);
const mobileMenuActive = ref(false);
const staticMenuInactive = ref(false);

const firstName = computed(() => {
    const full = patient.value?.name?.trim() ?? '';
    return full.split(/\s+/)[0] || 'Friend';
});

const patientInitials = computed(() => {
    if (!patient.value?.name) return 'AC';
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
        label: 'My Visits',
        shortLabel: 'Visits',
        icon: 'pi pi-calendar',
        href: myAppointments().url,
        accent: false,
    },
    {
        label: 'Book Visit',
        shortLabel: 'Book',
        icon: 'pi pi-plus-circle',
        href: bookAppointment().url,
        accent: true,
    },
    {
        label: 'Live Queue',
        shortLabel: 'Live',
        icon: 'pi pi-bolt',
        href: liveStatus().url,
        accent: false,
    },
]);

const containerClass = computed(() => ({
    'layout-static': true,
    'layout-static-inactive': staticMenuInactive.value,
    'layout-mobile-active': mobileMenuActive.value,
    'patient-layout': true,
    'care-portal': true,
}));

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
        targetPathname === '/patient/appointments' &&
        currentPathname.startsWith('/patient/appointments/create')
    ) {
        return false;
    }

    return currentPathname.startsWith(`${targetPathname}/`);
};

const toggleMenu = (): void => {
    if (window.innerWidth > 991) {
        staticMenuInactive.value = !staticMenuInactive.value;
        return;
    }

    mobileMenuActive.value = !mobileMenuActive.value;
};

const closeMobileMenu = (): void => {
    mobileMenuActive.value = false;
};
</script>

<template>
    <div class="layout-wrapper" :class="containerClass">
        <Head :title="title" />

        <!-- Top Bar -->
        <header class="layout-topbar care-topbar">
            <div class="layout-topbar-logo-container">
                <button
                    type="button"
                    class="layout-menu-button layout-topbar-action care-desktop-toggle"
                    aria-label="Toggle navigation"
                    @click="toggleMenu"
                >
                    <i class="pi pi-bars"></i>
                </button>

                <Link :href="dashboard()" class="layout-topbar-logo care-brand">
                    <img
                        v-if="clinicLogoUrl"
                        :src="clinicLogoUrl"
                        :alt="clinicName"
                        class="care-brand__logo"
                    />
                    <span v-else class="care-brand__mark" aria-hidden="true">
                        <i class="pi pi-heart-fill"></i>
                    </span>
                    <span class="care-brand__text">
                        <strong>{{ clinicName }}</strong>
                        <small>{{ clinicSubtext }}</small>
                    </span>
                </Link>
            </div>

            <div class="layout-topbar-actions">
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

        <!-- Desktop Sidebar -->
        <aside class="layout-sidebar patient-sidebar care-sidebar">
            <div class="care-sidebar__welcome">
                <span class="care-sidebar__avatar">{{ patientInitials }}</span>
                <div class="care-sidebar__copy">
                    <small>Welcome back</small>
                    <strong>{{ patient.name }}</strong>
                </div>
            </div>

            <ul class="layout-menu">
                <li class="layout-root-menuitem">
                    <div
                        class="layout-menuitem-root-text patient-menu-group-label"
                    >
                        Your Care
                    </div>
                    <ul class="patient-menu-list">
                        <li v-for="item in navItems" :key="item.href">
                            <Link
                                :href="item.href"
                                class="patient-menu-link care-nav-link"
                                :class="{
                                    'active-route patient-menu-link--active care-nav-link--active':
                                        isActiveRoute(item.href),
                                }"
                                @click="closeMobileMenu"
                            >
                                <i
                                    class="layout-menuitem-icon patient-menu-link__icon"
                                    :class="item.icon"
                                ></i>
                                <span class="patient-menu-link__label">{{
                                    item.label
                                }}</span>
                            </Link>
                        </li>
                    </ul>
                </li>
            </ul>
        </aside>

        <!-- Main Content -->
        <div class="layout-main-container care-main-container">
            <div class="layout-main app-shell-page care-main-shell">
                <slot />
            </div>
        </div>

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

        <div class="layout-mask" @click="closeMobileMenu"></div>

        <Toast position="top-center" />
        <FlashToastBridge />
    </div>
</template>

<style scoped>
.care-portal {
    --care-sage-50: #f2f8f5;
    --care-sage-100: #e2f1ea;
    --care-sage-200: #c3e2d5;
    --care-sage-600: #0f766e;
    --care-sage-700: #115e59;
    --care-cream: #fafaf7;
    --care-card: #ffffff;
    --care-border: #e5ece8;
    --care-ink: #172521;
    --care-muted: #5c706a;
    background: linear-gradient(180deg, #fafaf7 0%, #f1f7f4 100%);
    min-height: 100vh;
}

.care-topbar {
    background: rgba(255, 255, 255, 0.92) !important;
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    border-bottom: 1px solid var(--care-border) !important;
    box-shadow: 0 2px 12px rgba(15, 45, 38, 0.04) !important;
}

.care-brand {
    display: inline-flex;
    align-items: center;
    gap: 0.65rem;
    text-decoration: none;
}

.care-brand__logo {
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 10px;
    object-fit: cover;
    border: 1px solid var(--care-border);
    background: #ffffff;
    flex-shrink: 0;
}

.care-brand__mark {
    width: 2.15rem;
    height: 2.15rem;
    border-radius: 12px;
    background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%);
    color: #ffffff;
    display: grid;
    place-items: center;
    font-size: 0.95rem;
    box-shadow: 0 4px 10px rgba(15, 118, 110, 0.22);
    flex-shrink: 0;
}

.care-brand__text {
    display: flex;
    flex-direction: column;
    line-height: 1.15;
}

.care-brand__text strong {
    font-size: 1rem;
    font-weight: 800;
    color: var(--care-ink);
    letter-spacing: -0.02em;
}

.care-brand__text small {
    font-size: 0.7rem;
    font-weight: 600;
    color: var(--care-sage-600);
}

.care-topbar-user {
    display: flex;
    align-items: center;
    gap: 0.55rem;
}

.care-user-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.25rem 0.65rem 0.25rem 0.25rem;
    border-radius: 999px;
    background: var(--care-sage-50);
    border: 1px solid var(--care-sage-200);
}

.care-user-pill__avatar {
    width: 1.75rem;
    height: 1.75rem;
    border-radius: 999px;
    background: var(--care-sage-600);
    color: #ffffff;
    font-size: 0.72rem;
    font-weight: 800;
    display: grid;
    place-items: center;
}

.care-user-pill__name {
    font-size: 0.82rem;
    font-weight: 700;
    color: var(--care-ink);
}

.care-logout-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.42rem 0.7rem;
    border-radius: 999px;
    border: 1px solid var(--care-border);
    background: #ffffff;
    color: var(--care-muted);
    font-size: 0.8rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s ease;
}

.care-logout-btn:hover {
    border-color: #fecaca;
    background: #fef2f2;
    color: #dc2626;
}

.care-sidebar {
    background: #ffffff !important;
    border-right: 1px solid var(--care-border) !important;
}

.care-sidebar__welcome {
    display: flex;
    align-items: center;
    gap: 0.7rem;
    padding: 0.85rem;
    margin-bottom: 0.75rem;
    border-radius: 14px;
    background: var(--care-sage-50);
    border: 1px solid var(--care-sage-100);
}

.care-sidebar__avatar {
    width: 2.35rem;
    height: 2.35rem;
    border-radius: 12px;
    background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%);
    color: #ffffff;
    font-size: 0.85rem;
    font-weight: 800;
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.care-sidebar__copy {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.care-sidebar__copy small {
    font-size: 0.72rem;
    font-weight: 600;
    color: var(--care-muted);
}

.care-sidebar__copy strong {
    font-size: 0.9rem;
    font-weight: 700;
    color: var(--care-ink);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.care-nav-link {
    border-radius: 12px !important;
    padding: 0.7rem 0.85rem !important;
    font-weight: 600 !important;
    color: var(--care-muted) !important;
    transition: all 0.15s ease !important;
}

.care-nav-link:hover {
    background: var(--care-sage-50) !important;
    color: var(--care-ink) !important;
}

.care-nav-link--active {
    background: var(--care-sage-100) !important;
    color: var(--care-sage-700) !important;
    font-weight: 700 !important;
}

.care-main-container {
    background: transparent !important;
}

.care-main-shell {
    max-width: 1080px;
    margin: 0 auto;
    width: 100%;
}

/* Mobile Bottom Navigation Bar */
.care-bottom-nav {
    display: none;
}

@media (max-width: 991px) {
    .care-desktop-toggle {
        display: none !important;
    }

    .care-logout-btn__label {
        display: none;
    }

    .care-logout-btn {
        padding: 0.45rem;
        width: 2.2rem;
        height: 2.2rem;
        justify-content: center;
    }

    .care-main-container {
        padding-bottom: calc(6rem + env(safe-area-inset-bottom, 0px)) !important;
    }

    .care-bottom-nav {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        position: fixed;
        left: 0;
        right: 0;
        bottom: 0;
        z-index: 1000;
        background: rgba(255, 255, 255, 0.97);
        backdrop-filter: blur(16px);
        -webkit-backdrop-filter: blur(16px);
        border-top: 1px solid var(--care-border);
        padding: 0.5rem 0.5rem calc(0.55rem + env(safe-area-inset-bottom, 0px));
        box-shadow: 0 -8px 28px rgba(15, 45, 38, 0.08);
    }

    .care-bottom-nav__item {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 0.25rem;
        padding: 0.25rem 0.2rem;
        border-radius: 16px;
        text-decoration: none;
        color: var(--care-muted);
        transition: all 0.16s ease;
        -webkit-tap-highlight-color: transparent;
    }

    .care-bottom-nav__icon {
        width: 3.25rem;
        height: 2.15rem;
        border-radius: 999px;
        display: grid;
        place-items: center;
        font-size: 1.38rem;
        transition: all 0.16s ease;
    }

    .care-bottom-nav__icon i {
        font-size: 1.35rem;
    }

    .care-bottom-nav__label {
        font-size: 0.74rem;
        font-weight: 700;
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
