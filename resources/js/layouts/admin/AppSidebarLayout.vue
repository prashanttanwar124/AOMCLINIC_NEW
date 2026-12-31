<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    BellRing,
    CalendarCog,
    CalendarDays,
    CalendarPlus,
    CalendarX2,
    ChevronDown,
    CircleUserRound,
    ClipboardList,
    ExternalLink,
    FileBadge,
    HeartPulse,
    Hospital,
    KeyRound,
    LayoutDashboard,
    LogOut,
    Menu,
    MonitorCheck,
    Moon,
    PackageCheck,
    Palette,
    PanelLeftClose,
    PanelLeftOpen,
    Pill,
    PillBottle,
    Plus,
    Search,
    ShieldCheck,
    Sun,
    Truck,
    Tv,
    UserCog,
    Users,
    X,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import ConfirmDialog from 'primevue/confirmdialog';
import Popover from 'primevue/popover';
import Toast from 'primevue/toast';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AdminCommandPalette from '@/components/AdminCommandPalette.vue';
import type { PalettePageItem } from '@/components/AdminCommandPalette.vue';
import AdminScroller from '@/components/AdminScroller.vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import AppLogoWordmark from '@/components/AppLogoWordmark.vue';
import ClinicConnectCredit from '@/components/ClinicConnectCredit.vue';
import ClinicIntercom from '@/components/ClinicIntercom.vue';
import FlashToastBridge from '@/components/FlashToastBridge.vue';
import PatientHistorySidebar from '@/components/PatientHistorySidebar.vue';
import { useAppearance } from '@/composables/useAppearance';
import { booking, dashboard, logout } from '@/routes';
import {
    appointments,
    bookingSettings,
    clinicSettings,
    courierParcels,
    followUpReminders,
    liveDisplay,
    medicalCertificates,
    medicines,
    medicineTracking,
    missedAppointments,
    patients,
    roles as rolesRoute,
    users,
    vitalsTracking,
} from '@/routes/admin';
import { book as bookRoute } from '@/routes/admin/appointments';
import {
    all as allMedicineBookings,
    book as bookMedicineRoute,
} from '@/routes/admin/medicine-bookings';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { BreadcrumbItem } from '@/types';
import { formatRoleLabel } from '@/types/intercom';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

const props = withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

const SIDEBAR_STORAGE_KEY = 'mc_admin_sidebar_collapsed';

const page = usePage();
const { resolvedAppearance, updateAppearance } = useAppearance();

const sidebarCollapsed = ref(false);
const mobileMenuActive = ref(false);
const commandPaletteOpen = ref(false);
const isScrolled = ref(false);

const quickMenuRef = ref<InstanceType<typeof Popover> | null>(null);
const accountMenuRef = ref<InstanceType<typeof Popover> | null>(null);

const globalHistoryOpen = ref(false);
const globalHistoryPatientId = ref<number | null>(null);
const isMac = ref(false);

const user = computed(() => page.props.auth.staff ?? null);
const currentPath = computed(() => page.url);
const activeClinic = computed<{
    name?: string | null;
    logoUrl?: string | null;
} | null>(() => {
    const clinic = page.props.clinic as
        | { name?: string | null; logoUrl?: string | null }
        | null
        | undefined;

    return clinic ?? null;
});

const clinicBrandName = computed(
    () => activeClinic.value?.name || 'ClinicConnect',
);

const userInitials = computed(() => {
    if (!user.value?.name) {
        return 'DR';
    }

    const parts = user.value.name.trim().split(/\s+/).filter(Boolean);

    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase();
    }

    return parts[0].substring(0, 2).toUpperCase();
});

const permissions = computed(
    () => (page.props.auth.permissions as string[]) || [],
);
const roles = computed(() => (page.props.auth.roles as string[]) || []);
const normalizedRoles = computed(() =>
    roles.value.map((r) => r.trim().toLowerCase()),
);

const primaryRoleLabel = computed(() => {
    const priority = ['admin', 'doctor', 'reception', 'pharmacy', 'staff'];

    for (const role of priority) {
        if (normalizedRoles.value.includes(role)) {
            return formatRoleLabel(role);
        }
    }

    return formatRoleLabel(normalizedRoles.value[0] ?? 'staff');
});

const profileSubline = computed(
    () => activeClinic.value?.name || primaryRoleLabel.value,
);

const canManagePatients = computed(
    () =>
        permissions.value.includes('manage patients') ||
        normalizedRoles.value.includes('admin') ||
        Boolean(page.props.auth.isAdmin),
);

const canManageStaff = computed(
    () =>
        permissions.value.includes('manage staff') ||
        normalizedRoles.value.includes('admin'),
);

const canManageBookingSettings = computed(
    () =>
        permissions.value.includes('manage patients') ||
        permissions.value.includes('manage staff') ||
        normalizedRoles.value.includes('admin') ||
        Boolean(page.props.auth.isAdmin),
);

const canAccessIntercom = computed(
    () =>
        Boolean(user.value) && permissions.value.includes('access admin panel'),
);

const istClockText = ref('');
let clockTimer: ReturnType<typeof setInterval> | null = null;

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

function handleGlobalShortcut(event: KeyboardEvent): void {
    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        hideAllPopovers();
        commandPaletteOpen.value = !commandPaletteOpen.value;

        return;
    }

    if (event.key === 'Escape') {
        hideAllPopovers();

        if (mobileMenuActive.value) {
            mobileMenuActive.value = false;
        }
    }
}

function handleViewportResize(): void {
    if (window.innerWidth > 1024 && mobileMenuActive.value) {
        mobileMenuActive.value = false;
    }

    hideAllPopovers();
}

let scrollRafId: number | null = null;

function syncScroll(): void {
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
    isMac.value =
        typeof navigator !== 'undefined' &&
        /mac|iphone|ipad|ipod/i.test(navigator.platform || navigator.userAgent);

    try {
        sidebarCollapsed.value =
            window.localStorage.getItem(SIDEBAR_STORAGE_KEY) === '1';
    } catch {
        sidebarCollapsed.value = false;
    }

    refreshIstClock();
    syncScroll();
    clockTimer = setInterval(refreshIstClock, 30_000);
    window.addEventListener('keydown', handleGlobalShortcut);
    window.addEventListener('resize', handleViewportResize, { passive: true });
    window.addEventListener('scroll', syncScroll, { passive: true });
});

watch(mobileMenuActive, (open) => {
    if (typeof document !== 'undefined') {
        document.documentElement.style.overflowY = open ? 'hidden' : '';
    }
});

onBeforeUnmount(() => {
    if (typeof document !== 'undefined') {
        document.documentElement.style.overflowY = '';
    }

    if (scrollRafId !== null) {
        window.cancelAnimationFrame(scrollRafId);
        scrollRafId = null;
    }

    if (clockTimer) {
        clearInterval(clockTimer);
        clockTimer = null;
    }

    window.removeEventListener('keydown', handleGlobalShortcut);
    window.removeEventListener('resize', handleViewportResize);
    window.removeEventListener('scroll', syncScroll);
});

type NavTone = 'sky' | 'mint' | 'rose' | 'lavender' | 'amber';

type SidebarNavItem = {
    label: string;
    icon: LucideIcon;
    href: string;
    external?: boolean;
    liveDot?: boolean;
};

type SidebarNavGroup = {
    label: string;
    items: SidebarNavItem[];
};

type QuickEntry = {
    label: string;
    description: string;
    icon: LucideIcon;
    href: string;
    tone: NavTone;
};

const sidebarGroups = computed<SidebarNavGroup[]>(() => {
    const overviewItems: SidebarNavItem[] = [
        {
            label: 'Dashboard',
            icon: LayoutDashboard,
            href: dashboard().url,
        },
        {
            label: 'Live Queue TV',
            icon: Tv,
            href: liveDisplay().url,
            external: true,
            liveDot: true,
        },
    ];

    const opdCareItems: SidebarNavItem[] = [
        {
            label: 'Booking Desk',
            icon: MonitorCheck,
            href: booking().url,
        },
        {
            label: 'Book Appointment',
            icon: CalendarPlus,
            href: bookRoute().url,
        },
        {
            label: 'All Appointments',
            icon: CalendarDays,
            href: appointments().url,
        },
        {
            label: 'Patients',
            icon: Users,
            href: patients().url,
        },
        {
            label: 'Vitals Tracking',
            icon: HeartPulse,
            href: vitalsTracking().url,
        },
        {
            label: 'Missed Appointments',
            icon: CalendarX2,
            href: missedAppointments().url,
        },
        {
            label: 'Follow-up Reminders',
            icon: BellRing,
            href: followUpReminders().url,
        },
        {
            label: 'Medical Certificates',
            icon: FileBadge,
            href: medicalCertificates().url,
        },
    ];

    const pharmacyItems: SidebarNavItem[] = [
        {
            label: 'Book Medicine',
            icon: PillBottle,
            href: bookMedicineRoute().url,
        },
        {
            label: 'Medicine Tracking',
            icon: PackageCheck,
            href: medicineTracking().url,
        },
        {
            label: 'All Medicine Bookings',
            icon: ClipboardList,
            href: allMedicineBookings().url,
        },
        {
            label: 'Courier Parcels',
            icon: Truck,
            href: courierParcels().url,
        },
        {
            label: 'Medicines',
            icon: Pill,
            href: medicines().url,
        },
    ];

    const adminItems: SidebarNavItem[] = [
        ...(canManageStaff.value
            ? [
                  {
                      label: 'Users',
                      icon: UserCog,
                      href: users().url,
                  },
                  {
                      label: 'Roles & Permissions',
                      icon: KeyRound,
                      href: rolesRoute().url,
                  },
              ]
            : []),
        ...(canManageBookingSettings.value
            ? [
                  {
                      label: 'Booking Settings',
                      icon: CalendarCog,
                      href: bookingSettings().url,
                  },
              ]
            : []),
        ...(canManageStaff.value
            ? [
                  {
                      label: 'Clinic Settings',
                      icon: Hospital,
                      href: clinicSettings().url,
                  },
              ]
            : []),
    ];

    return [
        {
            label: 'Overview',
            items: overviewItems,
        },
        {
            label: 'OPD & Care',
            items: opdCareItems,
        },
        {
            label: 'Pharmacy',
            items: pharmacyItems,
        },
        ...(adminItems.length > 0
            ? [
                  {
                      label: 'Administration',
                      items: adminItems,
                  },
              ]
            : []),
    ];
});

const accountMenuItems = computed<SidebarNavItem[]>(() => [
    {
        label: 'Profile',
        icon: CircleUserRound,
        href: editProfile().url,
    },
    {
        label: 'Security',
        icon: ShieldCheck,
        href: editSecurity().url,
    },
    {
        label: 'Appearance',
        icon: Palette,
        href: editAppearance().url,
    },
]);

const palettePages = computed<PalettePageItem[]>(() => [
    ...sidebarGroups.value.flatMap((group) =>
        group.items
            .filter((item) => !item.external)
            .map((item) => ({
                label: item.label,
                group: group.label,
                href: item.href,
                icon: item.icon,
            })),
    ),
    ...accountMenuItems.value.map((item) => ({
        label: item.label,
        group: 'Account',
        href: item.href,
        icon: item.icon,
    })),
]);

const quickMenuEntries = computed<QuickEntry[]>(() => {
    if (!canManagePatients.value) {
        return [];
    }

    return [
        {
            label: 'Book Appointment',
            description: 'Issue a new queue token for a patient',
            href: bookRoute().url,
            icon: CalendarPlus,
            tone: 'sky',
        },
        {
            label: 'Book Medicine',
            description: 'Create clinic pickup or courier request',
            href: bookMedicineRoute().url,
            icon: PillBottle,
            tone: 'mint',
        },
        {
            label: 'Booking Desk',
            description: "Open today's live consultation queue",
            href: booking().url,
            icon: MonitorCheck,
            tone: 'lavender',
        },
        {
            label: 'Medicine Tracking',
            description: 'Dispense medicines & record payments',
            href: medicineTracking().url,
            icon: PackageCheck,
            tone: 'amber',
        },
        {
            label: 'Vitals Tracking',
            description: 'Record weight, BP, pulse & temperature',
            href: vitalsTracking().url,
            icon: HeartPulse,
            tone: 'rose',
        },
    ];
});

function isItemActive(href: string): boolean {
    if (href === '/') {
        return currentPath.value === '/';
    }

    try {
        const origin =
            typeof window !== 'undefined'
                ? window.location.origin
                : 'http://localhost';
        const currentUrlObj = new URL(currentPath.value, origin);
        const itemUrlObj = new URL(href, origin);

        const currentPathname = currentUrlObj.pathname.replace(/\/+$/, '');
        const itemPathname = itemUrlObj.pathname.replace(/\/+$/, '');

        if (currentPathname === itemPathname) {
            return true;
        }

        if (
            itemPathname === '/appointments' &&
            currentPathname.startsWith('/appointments/book')
        ) {
            return false;
        }

        return currentPathname.startsWith(itemPathname + '/');
    } catch {
        return false;
    }
}

const isDashboardActive = computed(() => isItemActive(dashboard().url));

const activeMenuContext = computed(() => {
    for (const group of sidebarGroups.value) {
        for (const item of group.items) {
            if (!item.external && isItemActive(item.href)) {
                return { group: group.label, label: item.label };
            }
        }
    }

    for (const item of accountMenuItems.value) {
        if (isItemActive(item.href)) {
            return { group: 'Account', label: item.label };
        }
    }

    const lastCrumb = props.breadcrumbs[props.breadcrumbs.length - 1];

    return {
        group: 'Clinic Workspace',
        label: lastCrumb?.title || 'Dashboard',
    };
});

const currentBreadcrumbTitle = computed(() => activeMenuContext.value.label);
const activeMenuGroupLabel = computed(() => activeMenuContext.value.group);

const isAccountSectionActive = computed(() =>
    accountMenuItems.value.some((item) => isItemActive(item.href)),
);

const pageSubtitle = computed(() => {
    switch (activeMenuContext.value.label) {
        case 'Booking Desk':
            return "Manage today's appointment queue and pending medicine requests.";
        case 'Book Appointment':
            return 'Schedule a new appointment directly for a clinic patient.';
        case 'Book Medicine':
            return 'Submit a clinic pickup or courier medicine request for a patient.';
        case 'All Appointments':
            return 'Search, filter, and review all patient appointments.';
        case 'Missed Appointments':
            return 'Track no-show and cancelled appointments, red flags, and online booking restrictions.';
        case 'All Medicine Bookings':
            return 'Search, filter, and review all medicine booking records and billing.';
        case 'Medicine Tracking':
            return 'Monitor and track medicine distribution and queue status.';
        case 'Vitals Tracking':
            return "Record patient vitals and basic clinical details for today's queue.";
        case 'Patients':
            return 'Manage patient records, profiles, and clinical history.';
        case 'Medicines':
            return 'Manage medicine inventory, categories, and stock sizes.';
        case 'Courier Parcels':
            return 'Manage courier parcel shipments, statuses, and payment records.';
        case 'Medical Certificates':
            return 'Manage medical certificate types, default charges, and issue new certificates.';
        case 'Follow-up Reminders':
            return 'Check SMS credits and send follow-up appointment reminders to patients.';
        case 'Profile':
            return 'Update your personal profile information.';
        case 'Security':
            return 'Manage your account security and password.';
        case 'Appearance':
            return 'Customize the look and feel of the clinic workspace.';
        case 'Users':
            return 'Manage clinic staff users and access permissions.';
        case 'Roles & Permissions':
            return 'Manage user roles and authorization permissions.';
        case 'Booking Settings':
            return 'Configure online slot capacities, opening hours, and scheduled clinic closures.';
        case 'Clinic Settings':
            return 'Configure clinic contact details, address, registration info, and receipt logo.';
        default:
            return 'Manage day-to-day clinic operations from one calm workspace.';
    }
});

function toggleSidebarCollapse(): void {
    sidebarCollapsed.value = !sidebarCollapsed.value;

    try {
        window.localStorage.setItem(
            SIDEBAR_STORAGE_KEY,
            sidebarCollapsed.value ? '1' : '0',
        );
    } catch {
        // Ignore storage errors (private mode, disabled cookies).
    }
}

function hideAllPopovers(): void {
    quickMenuRef.value?.hide();
    accountMenuRef.value?.hide();
}

function toggleQuickMenu(event: Event): void {
    accountMenuRef.value?.hide();
    quickMenuRef.value?.toggle(event);
}

function toggleAccountMenu(event: Event): void {
    quickMenuRef.value?.hide();
    accountMenuRef.value?.toggle(event);
}

function visitFromPopover(href: string): void {
    hideAllPopovers();
    mobileMenuActive.value = false;
    router.visit(href);
}

function openLiveTvScreen(): void {
    hideAllPopovers();
    mobileMenuActive.value = false;
    window.open(liveDisplay().url, '_blank', 'noopener,noreferrer');
}

function toggleTheme(): void {
    updateAppearance(resolvedAppearance.value === 'dark' ? 'light' : 'dark', {
        animate: true,
    });
}

function handleOpenPatientHistory(patientId: number): void {
    globalHistoryPatientId.value = patientId;
    globalHistoryOpen.value = true;
}

function closeMobileMenu(): void {
    mobileMenuActive.value = false;
}
</script>

<template>
    <div
        class="doc-aurora-shell admin-shell"
        :class="{ 'is-collapsed': sidebarCollapsed }"
    >
        <!-- Desktop Floating Frosted Airy Sidebar -->
        <aside class="doc-sidebar" aria-label="Clinic workspace navigation">
            <div class="doc-sidebar__head">
                <Link
                    :href="dashboard()"
                    class="doc-brand"
                    :title="sidebarCollapsed ? clinicBrandName : undefined"
                >
                    <img
                        v-if="activeClinic?.logoUrl"
                        :src="activeClinic.logoUrl"
                        :alt="clinicBrandName"
                        class="doc-brand__logo"
                    />
                    <AppLogoIcon
                        v-else-if="activeClinic?.name"
                        tight
                        class="doc-brand__emblem"
                        aria-hidden="true"
                    />
                    <AppLogoWordmark
                        v-else-if="!sidebarCollapsed"
                        size="sm"
                    />
                    <AppLogoIcon
                        v-else
                        tight
                        class="doc-brand__emblem"
                        aria-hidden="true"
                    />

                    <div
                        v-if="!sidebarCollapsed && activeClinic?.name"
                        class="doc-brand__text"
                    >
                        <strong class="doc-brand__name">
                            {{ activeClinic.name }}
                        </strong>
                        <span class="doc-brand__sub">Clinic Workspace</span>
                    </div>
                </Link>

                <button
                    type="button"
                    class="doc-collapse-btn"
                    :aria-label="
                        sidebarCollapsed
                            ? 'Expand navigation sidebar'
                            : 'Collapse navigation sidebar'
                    "
                    :title="sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'"
                    @click="toggleSidebarCollapse"
                >
                    <PanelLeftOpen
                        v-if="sidebarCollapsed"
                        :size="16"
                        :stroke-width="1.8"
                    />
                    <PanelLeftClose v-else :size="16" :stroke-width="1.8" />
                </button>
            </div>

            <AdminScroller
                class="doc-sidebar__scroller"
                thumb-size="sm"
                :always-visible="false"
            >
                <nav class="doc-sidebar__nav">
                    <div
                        v-for="group in sidebarGroups"
                        :key="group.label"
                        class="doc-nav-group"
                    >
                        <p v-if="!sidebarCollapsed" class="doc-nav-group__label">
                            {{ group.label }}
                        </p>
                        <span
                            v-else
                            class="doc-nav-group__rule"
                            aria-hidden="true"
                        />

                        <template v-for="item in group.items" :key="item.href">
                            <button
                                v-if="item.external"
                                type="button"
                                class="doc-nav-item"
                                :title="sidebarCollapsed ? item.label : undefined"
                                @click="openLiveTvScreen"
                            >
                                <component
                                    :is="item.icon"
                                    :size="17"
                                    :stroke-width="1.8"
                                    class="doc-nav-item__icon"
                                />
                                <span
                                    v-if="!sidebarCollapsed"
                                    class="doc-nav-item__label"
                                >
                                    {{ item.label }}
                                </span>
                                <span
                                    v-if="item.liveDot"
                                    class="doc-nav-live-dot"
                                    aria-hidden="true"
                                />
                                <ExternalLink
                                    v-if="!sidebarCollapsed"
                                    :size="12"
                                    class="doc-nav-item__ext"
                                    aria-hidden="true"
                                />
                            </button>

                            <Link
                                v-else
                                :href="item.href"
                                class="doc-nav-item"
                                :class="{ 'is-active': isItemActive(item.href) }"
                                :title="sidebarCollapsed ? item.label : undefined"
                            >
                                <component
                                    :is="item.icon"
                                    :size="17"
                                    :stroke-width="1.8"
                                    class="doc-nav-item__icon"
                                />
                                <span
                                    v-if="!sidebarCollapsed"
                                    class="doc-nav-item__label"
                                >
                                    {{ item.label }}
                                </span>
                            </Link>
                        </template>
                    </div>
                </nav>
            </AdminScroller>

            <div class="doc-sidebar__foot">
                <button
                    type="button"
                    class="doc-profile-chip"
                    :class="{ 'is-active': isAccountSectionActive }"
                    aria-label="Open account menu"
                    aria-haspopup="menu"
                    :title="
                        sidebarCollapsed
                            ? `${user?.name ?? 'Staff'} · ${profileSubline}`
                            : undefined
                    "
                    @click="toggleAccountMenu"
                >
                    <span class="doc-profile-chip__avatar" aria-hidden="true">
                        {{ userInitials }}
                    </span>
                    <span v-if="!sidebarCollapsed" class="doc-profile-chip__meta">
                        <strong>{{ user?.name ?? 'Staff' }}</strong>
                        <span>{{ profileSubline }}</span>
                    </span>
                    <ChevronDown
                        v-if="!sidebarCollapsed"
                        :size="14"
                        :stroke-width="1.85"
                        class="doc-profile-chip__caret"
                        aria-hidden="true"
                    />
                </button>
            </div>
        </aside>

        <!-- Mobile Slide-Over Opaque Drawer -->
        <Transition name="doc-drawer-fade">
            <div
                v-if="mobileMenuActive"
                class="doc-mobile-backdrop"
                @click="closeMobileMenu"
            />
        </Transition>

        <Transition name="doc-drawer-slide">
            <aside
                v-if="mobileMenuActive"
                class="doc-mobile-drawer"
                aria-label="Mobile clinic navigation"
            >
                <div class="doc-mobile-drawer__head">
                    <Link
                        :href="dashboard()"
                        class="doc-brand"
                        @click="closeMobileMenu"
                    >
                        <img
                            v-if="activeClinic?.logoUrl"
                            :src="activeClinic.logoUrl"
                            :alt="clinicBrandName"
                            class="doc-brand__logo"
                        />
                        <AppLogoIcon
                            v-else-if="activeClinic?.name"
                            tight
                            class="doc-brand__emblem"
                            aria-hidden="true"
                        />
                        <AppLogoWordmark v-else size="sm" />
                        <div v-if="activeClinic?.name" class="doc-brand__text">
                            <strong class="doc-brand__name">
                                {{ activeClinic.name }}
                            </strong>
                            <span class="doc-brand__sub">Clinic Workspace</span>
                        </div>
                    </Link>

                    <button
                        type="button"
                        class="doc-circle-btn"
                        aria-label="Close navigation menu"
                        @click="closeMobileMenu"
                    >
                        <X :size="17" :stroke-width="1.9" />
                    </button>
                </div>

                <div class="doc-mobile-drawer__search-wrap">
                    <button
                        type="button"
                        class="doc-mobile-search-bar"
                        @click="
                            closeMobileMenu();
                            commandPaletteOpen = true;
                        "
                    >
                        <Search :size="15" :stroke-width="1.8" />
                        <span>Search patients or pages...</span>
                    </button>
                </div>

                <AdminScroller
                    class="doc-sidebar__scroller"
                    thumb-size="sm"
                    :always-visible="false"
                >
                    <nav class="doc-sidebar__nav">
                        <div
                            v-for="group in sidebarGroups"
                            :key="group.label"
                            class="doc-nav-group"
                        >
                            <p class="doc-nav-group__label">
                                {{ group.label }}
                            </p>

                            <template v-for="item in group.items" :key="item.href">
                                <button
                                    v-if="item.external"
                                    type="button"
                                    class="doc-nav-item"
                                    @click="openLiveTvScreen"
                                >
                                    <component
                                        :is="item.icon"
                                        :size="17"
                                        :stroke-width="1.8"
                                        class="doc-nav-item__icon"
                                    />
                                    <span class="doc-nav-item__label">
                                        {{ item.label }}
                                    </span>
                                    <span
                                        v-if="item.liveDot"
                                        class="doc-nav-live-dot"
                                        aria-hidden="true"
                                    />
                                    <ExternalLink
                                        :size="12"
                                        class="doc-nav-item__ext"
                                        aria-hidden="true"
                                    />
                                </button>

                                <Link
                                    v-else
                                    :href="item.href"
                                    class="doc-nav-item"
                                    :class="{
                                        'is-active': isItemActive(item.href),
                                    }"
                                    @click="closeMobileMenu"
                                >
                                    <component
                                        :is="item.icon"
                                        :size="17"
                                        :stroke-width="1.8"
                                        class="doc-nav-item__icon"
                                    />
                                    <span class="doc-nav-item__label">
                                        {{ item.label }}
                                    </span>
                                </Link>
                            </template>
                        </div>
                    </nav>
                </AdminScroller>

                <div class="doc-mobile-drawer__foot">
                    <div v-if="istClockText" class="doc-mobile-clock">
                        <span class="doc-live-dot" aria-hidden="true" />
                        <span>{{ istClockText }} IST</span>
                    </div>

                    <div class="doc-mobile-account-links">
                        <Link
                            v-for="item in accountMenuItems"
                            :key="item.href"
                            :href="item.href"
                            class="doc-mobile-mini-link"
                            @click="closeMobileMenu"
                        >
                            {{ item.label }}
                        </Link>
                    </div>

                    <Link
                        :href="logout()"
                        method="post"
                        as="button"
                        class="doc-mobile-signout"
                    >
                        <LogOut :size="14" :stroke-width="1.85" />
                        <span>Sign out</span>
                    </Link>
                </div>
            </aside>
        </Transition>

        <!-- Right Main Wrapper -->
        <div class="doc-main-wrap">
            <!-- Pixel-Matched GPU Aurora Top-Edge Mask -->
            <div
                class="doc-top-mask"
                :class="{ 'is-scrolled': isScrolled }"
                aria-hidden="true"
            />

            <!-- Slim Single-Row Opaque Sticky Utility Bar -->
            <header class="doc-utilbar" :class="{ 'is-scrolled': isScrolled }">
                <div class="doc-utilbar__left">
                    <button
                        type="button"
                        class="doc-circle-btn doc-mobile-trigger"
                        aria-label="Open navigation menu"
                        @click="mobileMenuActive = true"
                    >
                        <Menu :size="18" :stroke-width="1.8" />
                    </button>

                    <div class="doc-breadcrumb">
                        <span class="doc-breadcrumb__root">{{
                            clinicBrandName
                        }}</span>
                        <span class="doc-breadcrumb__sep" aria-hidden="true"
                            >/</span
                        >
                        <strong class="doc-breadcrumb__current">{{
                            currentBreadcrumbTitle
                        }}</strong>
                    </div>
                </div>

                <div class="doc-utilbar__right">
                    <button
                        type="button"
                        class="doc-circle-btn"
                        :aria-label="
                            canManagePatients
                                ? 'Search patients or jump to page'
                                : 'Jump to any clinic page'
                        "
                        v-tooltip.bottom="
                            `Search (${isMac ? '⌘K' : 'Ctrl K'})`
                        "
                        @click="commandPaletteOpen = true"
                    >
                        <Search :size="16" :stroke-width="1.8" />
                    </button>

                    <button
                        type="button"
                        class="doc-circle-btn"
                        aria-label="Quick clinic actions"
                        aria-haspopup="menu"
                        v-tooltip.bottom="'Quick actions'"
                        @click="toggleQuickMenu"
                    >
                        <Plus :size="17" :stroke-width="1.9" />
                    </button>

                    <div v-if="canAccessIntercom" class="doc-intercom-slot">
                        <ClinicIntercom />
                    </div>

                    <button
                        type="button"
                        class="doc-circle-btn"
                        :aria-label="
                            resolvedAppearance === 'dark'
                                ? 'Switch to light mode'
                                : 'Switch to dark mode'
                        "
                        v-tooltip.bottom="
                            resolvedAppearance === 'dark'
                                ? 'Light mode'
                                : 'Dark mode'
                        "
                        @click="toggleTheme"
                    >
                        <Sun
                            v-if="resolvedAppearance === 'dark'"
                            :size="16"
                            :stroke-width="1.8"
                        />
                        <Moon v-else :size="16" :stroke-width="1.8" />
                    </button>
                </div>
            </header>

            <!-- Main Content Directly on Soft Pastel Aurora Canvas -->
            <main class="doc-content app-shell-page" scroll-region>
                <!-- Inner-page airy header (Dashboard/StaffDashboard render their own greeting hero) -->
                <header v-if="!isDashboardActive" class="doc-page-header">
                    <div class="doc-page-header__copy">
                        <span class="doc-eyebrow">{{
                            activeMenuGroupLabel
                        }}</span>
                        <h1 class="doc-page-header__title">
                            {{ currentBreadcrumbTitle }}
                        </h1>
                        <p class="doc-page-header__subtitle">
                            {{ pageSubtitle }}
                        </p>
                    </div>
                    <div
                        id="admin-header-actions"
                        class="doc-page-header__actions"
                    />
                </header>
                <div
                    v-else
                    id="admin-header-actions"
                    class="doc-page-header__actions"
                />

                <slot />
            </main>

            <footer class="doc-footer">
                <ClinicConnectCredit variant="inline" />
                <span v-if="istClockText" class="doc-footer__clock">
                    <span class="doc-live-dot" aria-hidden="true" />
                    <span>{{ istClockText }} IST</span>
                </span>
            </footer>
        </div>

        <!-- Quick Actions Popover -->
        <Popover ref="quickMenuRef" class="doc-popover">
            <div class="doc-popover-panel doc-popover-panel--wide">
                <div class="doc-popover-head">Quick Actions</div>

                <div
                    v-if="quickMenuEntries.length > 0"
                    class="doc-popover-list"
                >
                    <button
                        v-for="entry in quickMenuEntries"
                        :key="entry.href"
                        type="button"
                        class="doc-popover-item"
                        @click="visitFromPopover(entry.href)"
                    >
                        <span
                            class="doc-pastel-sq"
                            :class="`is-${entry.tone}`"
                            aria-hidden="true"
                        >
                            <component
                                :is="entry.icon"
                                :size="15"
                                :stroke-width="1.8"
                            />
                        </span>
                        <span class="doc-popover-item__copy">
                            <strong>{{ entry.label }}</strong>
                            <small>{{ entry.description }}</small>
                        </span>
                    </button>
                </div>

                <div
                    v-if="quickMenuEntries.length > 0"
                    class="doc-popover-divider"
                />

                <button
                    type="button"
                    class="doc-popover-item"
                    @click="openLiveTvScreen"
                >
                    <span class="doc-pastel-sq is-mint" aria-hidden="true">
                        <Tv :size="15" :stroke-width="1.8" />
                    </span>
                    <span class="doc-popover-item__copy">
                        <strong>Live Queue TV</strong>
                        <small>Open waiting-room live token display</small>
                    </span>
                    <ExternalLink
                        :size="13"
                        class="doc-item-ext"
                        aria-hidden="true"
                    />
                </button>
            </div>
        </Popover>

        <!-- Account Popover -->
        <Popover ref="accountMenuRef" class="doc-popover">
            <div class="doc-popover-panel doc-popover-panel--account">
                <div class="doc-account-summary">
                    <span
                        class="doc-profile-chip__avatar doc-profile-chip__avatar--lg"
                    >
                        {{ userInitials }}
                    </span>
                    <div class="doc-account-summary__copy">
                        <strong>{{ user?.name ?? 'Staff' }}</strong>
                        <span v-if="user?.email">{{ user.email }}</span>
                        <span class="doc-role-tag">{{ primaryRoleLabel }}</span>
                    </div>
                </div>

                <div class="doc-popover-divider" />

                <div class="doc-popover-list">
                    <button
                        v-for="item in accountMenuItems"
                        :key="item.href"
                        type="button"
                        class="doc-popover-link"
                        :class="{ 'is-active': isItemActive(item.href) }"
                        @click="visitFromPopover(item.href)"
                    >
                        <component :is="item.icon" :size="15" :stroke-width="1.8" />
                        <span>{{ item.label }}</span>
                    </button>
                </div>

                <div class="doc-popover-divider" />

                <Link
                    :href="logout()"
                    method="post"
                    as="button"
                    class="doc-popover-link doc-popover-link--danger"
                >
                    <LogOut :size="15" :stroke-width="1.8" />
                    <span>Sign out</span>
                </Link>
            </div>
        </Popover>

        <AdminCommandPalette
            v-model:visible="commandPaletteOpen"
            :pages="palettePages"
            :can-manage-patients="canManagePatients"
            @open-patient-history="handleOpenPatientHistory"
        />

        <PatientHistorySidebar
            v-if="canManagePatients"
            v-model:visible="globalHistoryOpen"
            :patient-id="globalHistoryPatientId"
        />

        <ConfirmDialog class="admin-confirm-dialog" />
        <Toast position="top-right" />
        <FlashToastBridge />
    </div>
</template>

<style scoped>
/* =========================================================================
   ClinicConnect Airy Pastel Aurora Floating Sidebar Shell
   ========================================================================= */
.doc-aurora-shell {
    --doc-surface: var(--mc-surface, #ffffff);
    --doc-glass-bg: var(--mc-glass-bg, rgba(255, 255, 255, 0.86));
    --doc-glass-bg-strong: var(
        --mc-glass-bg-strong,
        rgba(255, 255, 255, 0.94)
    );
    --doc-glass-bg-subtle: var(
        --mc-glass-bg-subtle,
        rgba(246, 249, 248, 0.86)
    );
    --doc-glass-sheen: var(
        --mc-glass-sheen,
        linear-gradient(
            145deg,
            rgba(255, 255, 255, 0.55) 0%,
            rgba(255, 255, 255, 0.08) 60%,
            rgba(255, 255, 255, 0.25) 100%
        )
    );
    --doc-glass-border: var(--mc-glass-border, rgba(15, 23, 26, 0.085));
    --doc-glass-shadow: var(
        --mc-glass-shadow,
        0 4px 20px -6px rgba(15, 23, 26, 0.055),
        0 1px 3px rgba(15, 23, 26, 0.03),
        inset 0 1px 0 rgba(255, 255, 255, 0.95)
    );
    --doc-subtle: var(--mc-subtle, #f5f7f6);
    --doc-ink: var(--mc-ink, #11181c);
    --doc-ink-2: var(--mc-ink-2, #4c5b61);
    --doc-ink-3: var(--mc-ink-3, #7b8a90);
    --doc-line: var(--mc-line, rgba(15, 23, 26, 0.08));
    --doc-line-strong: var(--mc-line-strong, rgba(15, 23, 26, 0.13));
    --doc-brand: var(--mc-brand, #0b6e5c);
    --doc-brand-soft: var(--mc-brand-soft, #e9f7f2);
    --doc-brand-border: var(--mc-brand-border, #bfe8db);
    --doc-pill-dark: var(--mc-pill-dark, #141c1f);
    --doc-pill-dark-ink: var(--mc-pill-dark-ink, #ffffff);

    min-height: 100vh;
    min-height: 100dvh;
    display: flex;
    align-items: flex-start;
    color: var(--doc-ink);
    background: transparent;
    overflow-x: clip;
}

:global(html.app-dark .doc-aurora-shell) {
    --doc-surface: var(--mc-surface, #11191c);
    --doc-glass-bg: var(--mc-glass-bg, rgba(17, 25, 28, 0.88));
    --doc-glass-bg-strong: var(--mc-glass-bg-strong, rgba(19, 29, 33, 0.94));
    --doc-glass-bg-subtle: var(
        --mc-glass-bg-subtle,
        rgba(22, 32, 36, 0.86)
    );
    --doc-glass-sheen: var(
        --mc-glass-sheen,
        linear-gradient(
            145deg,
            rgba(255, 255, 255, 0.07) 0%,
            rgba(255, 255, 255, 0.01) 55%,
            rgba(255, 255, 255, 0.03) 100%
        )
    );
    --doc-glass-border: var(--mc-glass-border, rgba(237, 244, 242, 0.11));
    --doc-glass-shadow: var(
        --mc-glass-shadow,
        0 12px 40px -12px rgba(0, 0, 0, 0.52),
        inset 0 1px 0 rgba(255, 255, 255, 0.12)
    );
    --doc-subtle: var(--mc-subtle, #172226);
    --doc-ink: var(--mc-ink, #edf4f2);
    --doc-ink-2: var(--mc-ink-2, #9fb1b6);
    --doc-ink-3: var(--mc-ink-3, #6d8187);
    --doc-line: var(--mc-line, rgba(237, 244, 242, 0.08));
    --doc-line-strong: var(--mc-line-strong, rgba(237, 244, 242, 0.14));
    --doc-brand: var(--mc-brand, #1ec4a5);
    --doc-brand-soft: var(--mc-brand-soft, rgba(30, 196, 165, 0.14));
    --doc-brand-border: var(--mc-brand-border, rgba(30, 196, 165, 0.3));
    --doc-pill-dark: var(--mc-pill-dark, #edf4f2);
    --doc-pill-dark-ink: var(--mc-pill-dark-ink, #0b1113);
    background: transparent;
}

/* =========================================================================
   Floating Frosted Airy Sidebar (264px -> 76px collapsed)
   ========================================================================= */
.doc-sidebar {
    position: sticky;
    top: 12px;
    width: 264px;
    height: calc(100vh - 24px);
    height: calc(100dvh - 24px);
    margin: 12px 0 12px 12px;
    border-radius: 22px;
    border: 1px solid var(--doc-glass-border);
    background-color: var(--doc-glass-bg);
    background-image: var(--doc-glass-sheen);
    box-shadow: var(--doc-glass-shadow);
    display: flex;
    flex-direction: column;
    flex-shrink: 0;
    overflow: hidden;
    overflow-x: hidden;
    z-index: 40;
    transition: width 0.22s cubic-bezier(0.22, 1, 0.36, 1);
}

.doc-aurora-shell.is-collapsed .doc-sidebar {
    width: 76px;
}

.doc-sidebar__head {
    padding: 16px 14px 14px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    border-bottom: 1px solid var(--doc-line);
    flex-shrink: 0;
}

.doc-aurora-shell.is-collapsed .doc-sidebar__head {
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 14px 0 12px;
    gap: 10px;
}

.doc-brand {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    text-decoration: none;
    color: var(--doc-ink);
    min-width: 0;
}

.doc-brand__emblem {
    width: 32px;
    height: 32px;
    flex-shrink: 0;
}

.doc-brand__logo {
    width: 32px;
    height: 32px;
    border-radius: 10px;
    object-fit: contain;
    background: #ffffff;
    border: 1px solid var(--doc-line);
    padding: 2px;
    flex-shrink: 0;
}

.doc-brand__text {
    display: flex;
    flex-direction: column;
    line-height: 1.15;
    min-width: 0;
}

.doc-brand__name {
    font-size: 0.94rem;
    font-weight: 700;
    letter-spacing: -0.025em;
    color: var(--doc-ink);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.doc-brand__sub {
    font-size: 0.68rem;
    font-weight: 600;
    color: var(--doc-ink-3);
    margin-top: 2px;
}

.doc-collapse-btn {
    width: 32px;
    height: 32px;
    border-radius: 999px;
    border: 1px solid var(--doc-glass-border);
    background: var(--doc-glass-bg-subtle);
    color: var(--doc-ink-2);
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

.doc-collapse-btn:hover {
    color: var(--doc-ink);
    border-color: var(--doc-line-strong);
}

.doc-sidebar__scroller {
    flex: 1 1 auto;
    min-height: 0;
}

.doc-aurora-shell.is-collapsed .doc-sidebar__scroller :deep(.admin-scroller__viewport) {
    padding-right: 0 !important;
}

.doc-sidebar__nav {
    padding: 14px 12px 16px;
    display: flex;
    flex-direction: column;
    gap: 18px;
    overflow-x: hidden;
}

.doc-aurora-shell.is-collapsed .doc-sidebar__nav {
    padding: 14px 0 22px;
    gap: 10px;
    align-items: center;
}

.doc-nav-group {
    display: flex;
    flex-direction: column;
    gap: 3px;
}

.doc-aurora-shell.is-collapsed .doc-nav-group {
    width: 100%;
    align-items: center;
    gap: 4px;
}

.doc-nav-group__label {
    margin: 0;
    padding: 0 12px 5px;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.07em;
    color: var(--doc-ink-3);
}

.doc-nav-group__rule {
    display: block;
    height: 1px;
    margin: 2px 10px 6px;
    background: var(--doc-line);
}

.doc-aurora-shell.is-collapsed .doc-nav-group__rule {
    width: 24px;
    margin: 2px auto 6px;
}

.doc-nav-group:first-child .doc-nav-group__rule {
    display: none;
}

.doc-nav-item {
    width: 100%;
    height: 40px;
    padding: 0 13px;
    border-radius: 13px;
    border: none;
    background: transparent;
    color: var(--doc-ink-2);
    font-family: inherit;
    font-size: 13.5px;
    font-weight: 500;
    letter-spacing: -0.01em;
    text-decoration: none;
    display: flex;
    align-items: center;
    gap: 11px;
    cursor: pointer;
    position: relative;
    transition:
        background-color 0.15s ease,
        color 0.15s ease,
        box-shadow 0.15s ease;
}

.doc-aurora-shell.is-collapsed .doc-nav-item {
    width: 44px;
    height: 44px;
    padding: 0;
    margin: 0 auto;
    border-radius: 14px;
    justify-content: center;
}

.doc-nav-item:hover {
    background: rgba(15, 23, 26, 0.045);
    color: var(--doc-ink);
}

:global(html.app-dark .doc-nav-item:hover) {
    background: rgba(255, 255, 255, 0.06);
}

.doc-nav-item.is-active {
    background: var(--doc-pill-dark);
    color: var(--doc-pill-dark-ink);
    font-weight: 600;
    box-shadow: 0 6px 16px -8px rgba(15, 23, 26, 0.35);
}

.doc-nav-item__icon {
    flex-shrink: 0;
}

.doc-nav-item__label {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    flex: 1;
    text-align: left;
}

.doc-nav-live-dot {
    width: 7px;
    height: 7px;
    border-radius: 999px;
    background: #10b981;
    box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.22);
    animation: docLivePulse 2.2s ease-in-out infinite;
    flex-shrink: 0;
}

.doc-aurora-shell.is-collapsed .doc-nav-live-dot {
    position: absolute;
    top: 7px;
    right: 7px;
    width: 6px;
    height: 6px;
}

.doc-nav-item__ext {
    opacity: 0.55;
    flex-shrink: 0;
}

@keyframes docLivePulse {
    0%,
    100% {
        box-shadow: 0 0 0 2px rgba(16, 185, 129, 0.24);
    }
    50% {
        box-shadow: 0 0 0 5px rgba(16, 185, 129, 0.06);
    }
}

/* Sidebar Footer Profile Pill */
.doc-sidebar__foot {
    padding: 12px;
    border-top: 1px solid var(--doc-line);
    flex-shrink: 0;
}

.doc-aurora-shell.is-collapsed .doc-sidebar__foot {
    padding: 12px 0;
    display: flex;
    justify-content: center;
}

.doc-profile-chip {
    width: 100%;
    padding: 6px 10px 6px 6px;
    border-radius: 999px;
    border: 1px solid var(--doc-glass-border);
    background: var(--doc-glass-bg-subtle);
    color: var(--doc-ink);
    font-family: inherit;
    display: flex;
    align-items: center;
    gap: 10px;
    cursor: pointer;
    text-align: left;
    transition:
        background-color 0.15s ease,
        border-color 0.15s ease,
        box-shadow 0.15s ease;
}

.doc-aurora-shell.is-collapsed .doc-profile-chip {
    width: 44px;
    height: 44px;
    padding: 0;
    margin: 0 auto;
    justify-content: center;
    border-radius: 999px;
}

.doc-profile-chip:hover,
.doc-profile-chip.is-active {
    border-color: var(--doc-brand-border);
    box-shadow: 0 6px 16px -10px rgba(15, 23, 26, 0.16);
}

.doc-profile-chip__avatar {
    width: 34px;
    height: 34px;
    border-radius: 999px;
    background: linear-gradient(135deg, #0b6e5c, #18a58b);
    color: #ffffff;
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.02em;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.doc-profile-chip__avatar--lg {
    width: 40px;
    height: 40px;
    font-size: 0.82rem;
}

.doc-profile-chip__meta {
    display: flex;
    flex-direction: column;
    min-width: 0;
    flex: 1;
    line-height: 1.2;
}

.doc-profile-chip__meta strong {
    font-size: 0.8rem;
    font-weight: 600;
    color: var(--doc-ink);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.doc-profile-chip__meta span {
    font-size: 0.69rem;
    color: var(--doc-ink-3);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.doc-profile-chip__caret {
    color: var(--doc-ink-3);
    flex-shrink: 0;
}

/* =========================================================================
   Right Main Wrapper + Minimal Sticky Utility Bar (Zero Top Nav Links)
   ========================================================================= */
.doc-main-wrap {
    flex: 1 1 auto;
    min-width: 0;
    min-height: 100vh;
    min-height: 100dvh;
    display: flex;
    flex-direction: column;
    overflow-x: clip;
}

.doc-utilbar {
    position: sticky;
    top: 12px;
    z-index: 30;
    margin: 12px 24px 0;
    min-height: 56px;
    padding: 8px 16px 8px 20px;
    border-radius: 20px;
    border: 1px solid var(--mc-glass-border, var(--doc-glass-border));
    background-color: var(--mc-surface, #ffffff);
    background-image: none;
    backdrop-filter: none;
    -webkit-backdrop-filter: none;
    box-shadow: var(--mc-glass-shadow, var(--doc-glass-shadow));
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: nowrap;
    gap: 12px;
    transition:
        background-color 0.2s ease,
        border-color 0.2s ease,
        box-shadow 0.2s ease;
}

.doc-utilbar.is-scrolled {
    background-color: var(--mc-surface, #ffffff);
    box-shadow:
        0 16px 40px -14px rgba(15, 23, 26, 0.16),
        0 4px 14px -6px rgba(15, 23, 26, 0.08);
}

:global(html.app-dark .doc-utilbar) {
    background-color: var(--mc-surface, #11191c);
}

:global(html.app-dark .doc-utilbar.is-scrolled) {
    background-color: var(--mc-surface, #11191c);
    box-shadow:
        0 20px 48px -14px rgba(0, 0, 0, 0.62);
}

.doc-top-mask {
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

.doc-top-mask.is-scrolled {
    opacity: 1;
}

@media print {
    .doc-top-mask {
        display: none !important;
    }
}

.doc-utilbar__left {
    display: flex;
    align-items: center;
    gap: 8px;
    flex: 1 1 auto;
    min-width: 0;
    overflow: hidden;
}

.doc-utilbar__right {
    display: flex;
    align-items: center;
    gap: 8px;
    flex: 0 0 auto;
    flex-wrap: nowrap;
    justify-content: flex-end;
}

.doc-breadcrumb {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 0.84rem;
    min-width: 0;
    overflow: hidden;
}

.doc-breadcrumb__root {
    color: var(--doc-ink-3);
    font-weight: 500;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 12rem;
}

.doc-breadcrumb__sep {
    color: var(--doc-line-strong);
    flex-shrink: 0;
}

.doc-breadcrumb__current {
    font-weight: 600;
    color: var(--doc-ink);
    letter-spacing: -0.015em;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.doc-circle-btn {
    width: 36px;
    height: 36px;
    border-radius: 999px;
    border: 1px solid var(--doc-glass-border);
    background-color: var(--doc-glass-bg);
    background-image: var(--doc-glass-sheen);
    color: var(--doc-ink-2);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    flex-shrink: 0;
    box-shadow: var(--doc-glass-shadow);
    transition:
        background-color 0.15s ease,
        color 0.15s ease,
        border-color 0.15s ease,
        transform 0.15s ease;
}

.doc-circle-btn:hover {
    background-color: var(--doc-glass-bg-strong);
    color: var(--doc-ink);
    border-color: var(--doc-glass-border);
    transform: translateY(-1px);
}

.doc-intercom-slot {
    display: inline-flex;
    align-items: center;
}

.doc-mobile-trigger {
    display: none;
}

/* Main Content Area */
.doc-content {
    flex: 1 1 auto;
    width: 100%;
    max-width: 1360px;
    margin: 0 auto;
    padding: 16px 24px 40px;
    min-width: 0;
    overflow-x: clip;
    display: flex;
    flex-direction: column;
    gap: 18px;
}

.doc-page-header {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 1rem 1.5rem;
    flex-wrap: wrap;
    padding-bottom: 2px;
}

.doc-page-header__copy {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-width: 0;
    flex: 1 1 280px;
}

.doc-page-header__actions {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
    justify-content: flex-end;
    flex: 0 1 auto;
    min-width: 0;
    max-width: 100%;
}

.doc-page-header__actions:empty {
    display: none;
}

.doc-eyebrow {
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: var(--doc-brand);
}

.doc-page-header__title {
    margin: 0;
    font-family: var(--mc-font-display);
    font-size: clamp(1.48rem, 2.2vw, 1.9rem);
    font-weight: 700;
    letter-spacing: -0.03em;
    line-height: 1.15;
    color: var(--doc-ink);
}

.doc-page-header__subtitle {
    margin: 0;
    font-size: 0.9rem;
    line-height: 1.5;
    color: var(--doc-ink-2);
}

/* Footer */
.doc-footer {
    max-width: 1360px;
    width: 100%;
    margin: 0 auto;
    padding: 0 24px 22px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}

.doc-footer__clock {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    font-size: 0.75rem;
    font-weight: 500;
    color: var(--doc-ink-3);
    font-variant-numeric: tabular-nums;
}

.doc-live-dot {
    width: 7px;
    height: 7px;
    border-radius: 999px;
    background: var(--doc-brand);
    flex-shrink: 0;
}

/* Tenant Banners */

/* =========================================================================
   Popovers (Quick Actions & Account Menu)
   ========================================================================= */
:global(.doc-popover) {
    border-radius: 18px !important;
    border: 1px solid var(--mc-popup-border, rgba(15, 23, 26, 0.12)) !important;
    background: var(--mc-popup-bg, #ffffff) !important;
    background-color: var(--mc-popup-bg, #ffffff) !important;
    backdrop-filter: none !important;
    -webkit-backdrop-filter: none !important;
    box-shadow: var(
        --mc-popup-shadow,
        0 24px 64px -16px rgba(15, 23, 26, 0.24),
        0 8px 24px -10px rgba(15, 23, 26, 0.1)
    ) !important;
}

:global(html.app-dark .doc-popover) {
    border-color: var(--mc-popup-border, rgba(237, 244, 242, 0.14)) !important;
    background: var(--mc-popup-bg, #10191e) !important;
    background-color: var(--mc-popup-bg, #10191e) !important;
    box-shadow: var(
        --mc-popup-shadow,
        0 28px 70px -16px rgba(0, 0, 0, 0.78)
    ) !important;
}

:global(.doc-popover .p-popover-content) {
    padding: 8px !important;
}

.doc-popover-panel {
    display: flex;
    flex-direction: column;
    gap: 3px;
}

.doc-popover-panel--wide {
    width: 18.5rem;
}

.doc-popover-panel--account {
    width: 16rem;
}

.doc-popover-head {
    padding: 5px 10px 4px;
    font-size: 0.68rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.07em;
    color: var(--doc-ink-3);
}

.doc-popover-list {
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.doc-popover-divider {
    height: 1px;
    margin: 5px 8px;
    background: var(--doc-line);
}

.doc-popover-item {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 8px 10px;
    border-radius: 12px;
    border: 1px solid transparent;
    background: transparent;
    text-align: left;
    cursor: pointer;
    font-family: inherit;
    transition: background-color 0.14s ease;
}

.doc-popover-item:hover {
    background: var(--doc-subtle);
}

.doc-pastel-sq {
    width: 32px;
    height: 32px;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.doc-pastel-sq.is-sky {
    background: #e8f4fd;
    color: #0284c7;
}
.doc-pastel-sq.is-mint {
    background: #e6f7f1;
    color: #0b6e5c;
}
.doc-pastel-sq.is-rose {
    background: #feeeed;
    color: #dc2626;
}
.doc-pastel-sq.is-lavender {
    background: #f1ecfe;
    color: #7c3aed;
}
.doc-pastel-sq.is-amber {
    background: #fef6df;
    color: #b45309;
}

:global(html.app-dark .doc-pastel-sq.is-sky) {
    background: rgba(2, 132, 199, 0.16);
    color: #38bdf8;
}
:global(html.app-dark .doc-pastel-sq.is-mint) {
    background: rgba(30, 196, 165, 0.16);
    color: #2dd4bf;
}
:global(html.app-dark .doc-pastel-sq.is-rose) {
    background: rgba(220, 38, 38, 0.16);
    color: #f87171;
}
:global(html.app-dark .doc-pastel-sq.is-lavender) {
    background: rgba(124, 58, 237, 0.18);
    color: #a78bfa;
}
:global(html.app-dark .doc-pastel-sq.is-amber) {
    background: rgba(217, 119, 6, 0.18);
    color: #fbbf24;
}

.doc-popover-item__copy {
    display: flex;
    flex-direction: column;
    min-width: 0;
    flex: 1;
}

.doc-popover-item__copy strong {
    font-size: 0.83rem;
    font-weight: 600;
    color: var(--doc-ink);
    line-height: 1.25;
}

.doc-popover-item__copy small {
    font-size: 0.72rem;
    color: var(--doc-ink-3);
    line-height: 1.28;
    margin-top: 1px;
}

.doc-item-ext {
    color: var(--doc-ink-3);
    flex-shrink: 0;
    margin-left: auto;
}

.doc-account-summary {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 6px 8px;
}

.doc-account-summary__copy {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 2px;
    min-width: 0;
    flex: 1;
}

.doc-account-summary__copy strong {
    font-size: 0.84rem;
    font-weight: 700;
    color: var(--doc-ink);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 100%;
}

.doc-account-summary__copy > span:not(.doc-role-tag) {
    font-size: 0.72rem;
    color: var(--doc-ink-3);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 100%;
}

.doc-role-tag {
    display: inline-flex;
    align-items: center;
    padding: 2px 9px;
    border-radius: 999px;
    background: var(--doc-brand-soft);
    border: 1px solid var(--doc-brand-border);
    color: var(--doc-brand);
    font-size: 0.66rem;
    font-weight: 700;
    margin-top: 2px;
}

.doc-popover-link {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 8px 10px;
    border-radius: 10px;
    border: none;
    background: transparent;
    color: var(--doc-ink);
    font-family: inherit;
    font-size: 0.82rem;
    font-weight: 500;
    text-align: left;
    cursor: pointer;
    transition:
        background-color 0.14s ease,
        color 0.14s ease;
}

.doc-popover-link:hover {
    background: var(--doc-subtle);
    color: var(--doc-brand);
}

.doc-popover-link.is-active {
    background: var(--doc-brand-soft);
    color: var(--doc-brand);
    font-weight: 600;
}

.doc-popover-link--danger {
    color: #dc2626;
}

.doc-popover-link--danger:hover {
    background: rgba(220, 38, 38, 0.08);
    color: #b91c1c;
}

/* =========================================================================
   Mobile Slide-Over Drawer (100% Opaque)
   ========================================================================= */
.doc-mobile-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(11, 17, 19, 0.52);
    backdrop-filter: blur(4px);
    -webkit-backdrop-filter: blur(4px);
    z-index: 1001;
}

.doc-mobile-drawer {
    position: fixed;
    top: 10px;
    left: 10px;
    bottom: 10px;
    width: min(304px, calc(100vw - 20px));
    border-radius: 22px;
    border: 1px solid rgba(15, 23, 26, 0.1);
    background: linear-gradient(180deg, #f3faf7 0%, #ffffff 22%, #ffffff 100%);
    background-color: #ffffff;
    backdrop-filter: none;
    -webkit-backdrop-filter: none;
    box-shadow: 0 24px 64px rgba(11, 17, 19, 0.28);
    display: flex;
    flex-direction: column;
    overflow: hidden;
    z-index: 1002;
}

:global(html.app-dark .doc-mobile-drawer) {
    border: 1px solid rgba(237, 244, 242, 0.14);
    background: linear-gradient(180deg, #132127 0%, #0e161a 22%, #0e161a 100%);
    background-color: #0e161a;
    backdrop-filter: none;
    -webkit-backdrop-filter: none;
    box-shadow: 0 28px 68px rgba(0, 0, 0, 0.68);
}

.doc-mobile-drawer__head {
    padding: 14px 16px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    border-bottom: 1px solid var(--doc-line);
    flex-shrink: 0;
}

.doc-mobile-drawer__search-wrap {
    padding: 12px 14px 4px;
    flex-shrink: 0;
}

.doc-mobile-search-bar {
    width: 100%;
    height: 38px;
    padding: 0 14px;
    border-radius: 999px;
    border: 1px solid var(--doc-line);
    background: var(--doc-subtle);
    color: var(--doc-ink-2);
    font-family: inherit;
    font-size: 0.82rem;
    font-weight: 500;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    cursor: pointer;
}

.doc-mobile-drawer__foot {
    padding: 12px 14px 14px;
    border-top: 1px solid var(--doc-line);
    background: var(--doc-subtle);
    display: flex;
    flex-direction: column;
    gap: 10px;
    flex-shrink: 0;
}

.doc-mobile-clock {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    font-size: 0.74rem;
    font-weight: 600;
    color: var(--doc-ink-2);
    font-variant-numeric: tabular-nums;
}

.doc-mobile-account-links {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
}

.doc-mobile-mini-link {
    padding: 5px 11px;
    border-radius: 999px;
    border: 1px solid var(--doc-line);
    background: var(--doc-surface);
    color: var(--doc-ink-2);
    font-size: 0.74rem;
    font-weight: 600;
    text-decoration: none;
}

.doc-mobile-signout {
    width: 100%;
    height: 38px;
    border-radius: 999px;
    border: 1px solid var(--doc-line-strong);
    background: var(--doc-surface);
    color: #dc2626;
    font-family: inherit;
    font-size: 0.82rem;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    cursor: pointer;
}

/* Drawer Transitions */
.doc-drawer-fade-enter-active,
.doc-drawer-fade-leave-active {
    transition: opacity 0.2s ease;
}

.doc-drawer-fade-enter-from,
.doc-drawer-fade-leave-to {
    opacity: 0;
}

.doc-drawer-slide-enter-active,
.doc-drawer-slide-leave-active {
    transition: transform 0.24s cubic-bezier(0.22, 1, 0.36, 1);
}

.doc-drawer-slide-enter-from,
.doc-drawer-slide-leave-to {
    transform: translateX(-110%);
}

/* =========================================================================
   Responsive Breakpoints
   ========================================================================= */
@media (max-width: 1024px) {
    .doc-sidebar {
        display: none;
    }

    .doc-mobile-trigger {
        display: inline-flex;
    }

    .doc-utilbar {
        top: 10px;
        margin: 10px 14px 0;
        min-height: 54px;
        border-radius: 16px;
        padding: 7px 12px;
        gap: 10px;
    }

    .doc-top-mask {
        height: 22px;
    }

    .doc-content {
        padding: 16px 18px 36px;
    }

    .doc-footer {
        padding: 0 18px 20px;
    }
}

@media (max-width: 768px) {
    .doc-breadcrumb__root,
    .doc-breadcrumb__sep {
        display: none;
    }
}

@media (max-width: 640px) {
    .doc-page-header {
        align-items: flex-start;
        gap: 0.75rem;
    }

    .doc-page-header__copy {
        flex-basis: 100%;
    }

    .doc-page-header__actions {
        justify-content: flex-start;
        gap: 6px;
        width: 100%;
    }
}

@media (max-width: 600px) {
    .doc-utilbar {
        margin: 10px 12px 0;
        min-height: 50px;
        padding: 6px 10px;
        gap: 8px;
    }

    .doc-utilbar__right {
        gap: 6px;
    }

    .doc-content {
        padding: 14px 14px max(28px, env(safe-area-inset-bottom));
        gap: 14px;
    }

    .doc-footer {
        padding: 0 14px 20px;
    }
}

@media (max-width: 480px) {
    .doc-circle-btn {
        width: 34px;
        height: 34px;
    }
}
</style>
