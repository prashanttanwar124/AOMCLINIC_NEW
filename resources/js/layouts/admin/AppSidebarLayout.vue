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
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import AdminCommandPalette from '@/components/AdminCommandPalette.vue';
import type { PalettePageItem } from '@/components/AdminCommandPalette.vue';
import AdminScroller from '@/components/AdminScroller.vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import ClinicConnectCredit from '@/components/ClinicConnectCredit.vue';
import ClinicIntercom from '@/components/ClinicIntercom.vue';
import FlashToastBridge from '@/components/FlashToastBridge.vue';
import PatientHistorySidebar from '@/components/PatientHistorySidebar.vue';
import { useAppearance } from '@/composables/useAppearance';
import { booking, dashboard, logout } from '@/routes';
import {
    appointments,
    missedAppointments,
    medicines,
    patients,
    medicineTracking,
    vitalsTracking,
    courierParcels,
    medicalCertificates,
    followUpReminders,
    liveDisplay,
    users,
    roles as rolesRoute,
    bookingSettings,
    clinicSettings,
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

const page = usePage();
const { resolvedAppearance, updateAppearance } = useAppearance();

const mobileMenuActive = ref(false);
const staticMenuInactive = ref(false);
const commandPaletteOpen = ref(false);
const quickMenuRef = ref<InstanceType<typeof Popover> | null>(null);
const accountMenuRef = ref<InstanceType<typeof Popover> | null>(null);
const globalHistoryOpen = ref(false);
const globalHistoryPatientId = ref<number | null>(null);
const isMac = ref(false);

const user = computed(() => page.props.auth.staff ?? null);
const currentPath = computed(() => page.url);

const userInitials = computed(() => {
    if (!user.value?.name) {
        return 'ST';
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

const primaryRoleTone = computed(() => {
    switch (primaryRoleLabel.value.toLowerCase()) {
        case 'doctor':
            return 'is-amber';
        case 'reception':
            return 'is-sky';
        case 'pharmacy':
            return 'is-emerald';
        case 'admin':
            return 'is-teal';
        default:
            return 'is-slate';
    }
});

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

// Lightweight client-side IST Date & Time indicator (updates every 30s, zero server traffic)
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
        commandPaletteOpen.value = !commandPaletteOpen.value;

        return;
    }

    if (event.key === 'Escape' && mobileMenuActive.value) {
        mobileMenuActive.value = false;
    }
}

function handleViewportResize(): void {
    if (window.innerWidth > 1024 && mobileMenuActive.value) {
        mobileMenuActive.value = false;
    }
}

onMounted(() => {
    isMac.value =
        typeof navigator !== 'undefined' &&
        /mac|iphone|ipad|ipod/i.test(navigator.platform || navigator.userAgent);
    refreshIstClock();
    clockTimer = setInterval(refreshIstClock, 30_000);
    window.addEventListener('keydown', handleGlobalShortcut);
    window.addEventListener('resize', handleViewportResize, { passive: true });
});

onBeforeUnmount(() => {
    if (clockTimer) {
        clearInterval(clockTimer);
        clockTimer = null;
    }

    window.removeEventListener('keydown', handleGlobalShortcut);
    window.removeEventListener('resize', handleViewportResize);
});

function toggleTheme(): void {
    updateAppearance(resolvedAppearance.value === 'dark' ? 'light' : 'dark', {
        animate: true,
    });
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
    quickMenuRef.value?.hide();
    accountMenuRef.value?.hide();
    router.visit(href);
}

function openLiveTvScreen(): void {
    quickMenuRef.value?.hide();
    window.open(liveDisplay().url, '_blank', 'noopener,noreferrer');
}

function handleOpenPatientHistory(patientId: number): void {
    globalHistoryPatientId.value = patientId;
    globalHistoryOpen.value = true;
}

type SidebarMenuItem = {
    label: string;
    icon: LucideIcon;
    href: string;
};

type SidebarMenuGroup = {
    label: string;
    items: SidebarMenuItem[];
};

const administrationItems = computed<SidebarMenuItem[]>(() => [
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
]);

const menuItems = computed<SidebarMenuGroup[]>(() => [
    {
        label: 'Overview',
        items: [
            {
                label: 'Dashboard',
                icon: LayoutDashboard,
                href: dashboard().url,
            },
            {
                label: 'Booking Desk',
                icon: MonitorCheck,
                href: booking().url,
            },
        ],
    },
    {
        label: 'Appointments',
        items: [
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
                label: 'Missed Appointments',
                icon: CalendarX2,
                href: missedAppointments().url,
            },
        ],
    },
    {
        label: 'Pharmacy & Dispatch',
        items: [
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
        ],
    },
    {
        label: 'Patient Care',
        items: [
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
                label: 'Medical Certificates',
                icon: FileBadge,
                href: medicalCertificates().url,
            },
            {
                label: 'Follow-up Reminders',
                icon: BellRing,
                href: followUpReminders().url,
            },
        ],
    },
    ...(administrationItems.value.length > 0
        ? [
              {
                  label: 'Administration',
                  items: administrationItems.value,
              },
          ]
        : []),
    {
        label: 'Account',
        items: [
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
        ],
    },
]);

const palettePages = computed<PalettePageItem[]>(() =>
    menuItems.value.flatMap((group) =>
        group.items.map((item) => ({
            label: item.label,
            group: group.label,
            href: item.href,
            icon: item.icon,
        })),
    ),
);

type QuickMenuEntry = {
    label: string;
    description: string;
    href: string;
    icon: LucideIcon;
    tone: 'teal' | 'emerald' | 'sky' | 'amber' | 'violet';
};

const quickMenuEntries = computed<QuickMenuEntry[]>(() => {
    if (!canManagePatients.value) {
        return [];
    }

    return [
        {
            label: 'Book Appointment',
            description: 'Issue a new queue token for a patient',
            href: bookRoute().url,
            icon: CalendarPlus,
            tone: 'teal',
        },
        {
            label: 'Book Medicine',
            description: 'Create clinic pickup or courier request',
            href: bookMedicineRoute().url,
            icon: PillBottle,
            tone: 'emerald',
        },
        {
            label: 'Booking Desk',
            description: "Open today's live consultation queue",
            href: booking().url,
            icon: MonitorCheck,
            tone: 'sky',
        },
        {
            label: 'Medicine Tracking',
            description: 'Dispense medicines & record payments',
            href: medicineTracking().url,
            icon: PackageCheck,
            tone: 'violet',
        },
        {
            label: 'Vitals Tracking',
            description: 'Record weight, BP, pulse & temperature',
            href: vitalsTracking().url,
            icon: HeartPulse,
            tone: 'amber',
        },
    ];
});

const isItemActive = (href: string): boolean => {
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
};

const activeMenuItem = computed(() => {
    return menuItems.value
        .flatMap((group) => group.items)
        .find((item) => isItemActive(item.href));
});

const pageSubtitle = computed(() => {
    const active = activeMenuItem.value?.label;

    switch (active) {
        case 'Dashboard':
            return "Overview of clinic metrics, today's queue, and quick actions.";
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
            return 'Manage patient records, profiles, and history.';
        case 'Medicines':
            return 'Manage medicine inventory, categories, and stock sizes.';
        case 'Courier Parcels':
            return 'Manage courier parcel shipments, statuses, and payment records.';
        case 'Medical Certificates':
            return 'Manage medical certificate types, default charges, and issue new patient certificates.';
        case 'Follow-up Reminders':
            return 'Check SMS credits and send follow-up appointment reminders to patients.';
        case 'Profile':
            return 'Update your personal profile information.';
        case 'Security':
            return 'Manage your account security and password.';
        case 'Appearance':
            return 'Customize the look and feel of the clinic interface.';
        case 'Users':
            return 'Manage clinic staff users and access permissions.';
        case 'Roles & Permissions':
            return 'Manage user roles and authorization permissions.';
        case 'Booking Settings':
            return 'Configure online slot capacities, opening hours, and scheduled clinic closures.';
        case 'Clinic Settings':
            return 'Configure clinic contact details, address, registration info, and receipt logo.';
        default:
            return 'Manage day-to-day clinic operations with a cleaner admin shell.';
    }
});

const containerClass = computed(() => ({
    'layout-static': true,
    'layout-static-inactive': staticMenuInactive.value,
    'layout-mobile-active': mobileMenuActive.value,
    'admin-shell': true,
}));

const isActiveRoute = (href: string): boolean => isItemActive(href);

const toggleMenu = (): void => {
    if (window.innerWidth > 1024) {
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
        <header class="layout-topbar admin-header-bar">
            <!-- Left Zone: Borderless Sidebar Toggle + Brand -->
            <div class="layout-topbar-logo-container admin-header-left">
                <button
                    type="button"
                    class="admin-header-menu-btn"
                    aria-label="Toggle navigation sidebar"
                    v-tooltip.bottom="'Toggle sidebar'"
                    @click="toggleMenu"
                >
                    <Menu :size="18" :stroke-width="1.65" />
                </button>

                <Link :href="dashboard()" class="layout-topbar-logo">
                    <span class="logo-text"
                        >Clinic<span class="logo-text-alt">Connect</span></span
                    >
                </Link>
            </div>

            <!-- Center Zone: Global Patient & Page Command Search -->
            <div class="admin-header-center">
                <button
                    type="button"
                    class="admin-header-search-trigger"
                    aria-label="Search patients or jump to page"
                    @click="commandPaletteOpen = true"
                >
                    <span
                        class="admin-header-search-trigger__icon"
                        aria-hidden="true"
                    >
                        <Search :size="15" :stroke-width="1.65" />
                    </span>
                    <span class="admin-header-search-trigger__text">
                        {{
                            canManagePatients
                                ? 'Search patients, phone, ID, or pages...'
                                : 'Jump to any clinic page...'
                        }}
                    </span>
                    <kbd class="admin-header-search-trigger__kbd">
                        {{ isMac ? '⌘K' : 'Ctrl K' }}
                    </kbd>
                </button>
            </div>

            <!-- Right Zone: Calm, Grouped Utility Rail (Zero Pill Soup) -->
            <div class="layout-topbar-actions admin-header-right">
                <!-- Mobile Search Icon Trigger -->
                <button
                    type="button"
                    class="admin-header-icon-btn admin-header-mobile-search"
                    aria-label="Search patients or pages"
                    v-tooltip.bottom="'Search (⌘K)'"
                    @click="commandPaletteOpen = true"
                >
                    <Search :size="17" :stroke-width="1.65" />
                </button>

                <!-- Primary + Quick Action Button -->
                <button
                    type="button"
                    class="admin-header-quick-btn"
                    aria-label="Quick clinic actions"
                    aria-haspopup="menu"
                    v-tooltip.bottom="'Quick actions'"
                    @click="toggleQuickMenu"
                >
                    <Plus :size="15" :stroke-width="1.65" aria-hidden="true" />
                    <span class="admin-header-quick-btn__label">Quick</span>
                    <ChevronDown
                        :size="13"
                        :stroke-width="1.7"
                        class="admin-header-quick-btn__caret"
                        aria-hidden="true"
                    />
                </button>

                <!-- Quiet Live IST Clock (Desktop XL, No Border Box) -->
                <div
                    v-if="istClockText"
                    class="admin-header-clock"
                    v-tooltip.bottom="'Current Clinic Time (IST)'"
                >
                    <span class="admin-header-clock__dot" aria-hidden="true" />
                    <span>{{ istClockText }}</span>
                </div>

                <span
                    class="admin-header-divider admin-header-divider--desktop"
                    aria-hidden="true"
                />

                <!-- Unified Clinic Intercom Control -->
                <ClinicIntercom v-if="canAccessIntercom" />

                <!-- Borderless 1-Click Theme Toggle -->
                <button
                    type="button"
                    class="admin-header-icon-btn admin-header-theme-btn"
                    :aria-label="
                        resolvedAppearance === 'dark'
                            ? 'Switch to light mode'
                            : 'Switch to dark mode'
                    "
                    v-tooltip.bottom="
                        resolvedAppearance === 'dark'
                            ? 'Switch to light mode'
                            : 'Switch to dark mode'
                    "
                    @click="toggleTheme"
                >
                    <Transition name="admin-theme-icon" mode="out-in">
                        <Sun
                            v-if="resolvedAppearance === 'dark'"
                            key="sun"
                            :size="17"
                            :stroke-width="1.65"
                        />
                        <Moon
                            v-else
                            key="moon"
                            :size="17"
                            :stroke-width="1.65"
                        />
                    </Transition>
                </button>

                <span
                    class="admin-header-divider admin-header-divider--tablet"
                    aria-hidden="true"
                />

                <!-- Clean Borderless Account Menu Trigger -->
                <button
                    type="button"
                    class="admin-header-account-btn"
                    aria-label="Open account menu"
                    aria-haspopup="menu"
                    @click="toggleAccountMenu"
                >
                    <span
                        class="admin-header-avatar"
                        :class="primaryRoleTone"
                        aria-hidden="true"
                    >
                        {{ userInitials }}
                    </span>
                    <span class="admin-header-account-copy">
                        <strong class="admin-header-account-name">
                            {{ user?.name ?? 'Staff' }}
                        </strong>
                        <span class="admin-header-account-role">
                            {{ primaryRoleLabel }}
                        </span>
                    </span>
                    <ChevronDown
                        :size="14"
                        :stroke-width="1.65"
                        class="admin-header-account-caret"
                        aria-hidden="true"
                    />
                </button>
            </div>
        </header>

        <!-- Quick Actions Popover -->
        <Popover ref="quickMenuRef" class="admin-header-popover">
            <div class="admin-popover-panel admin-popover-panel--quick">
                <div class="admin-popover-head">
                    <span>Quick Actions</span>
                </div>

                <div
                    v-if="quickMenuEntries.length > 0"
                    class="admin-popover-list"
                >
                    <button
                        v-for="entry in quickMenuEntries"
                        :key="entry.href"
                        type="button"
                        class="admin-popover-item"
                        @click="visitFromPopover(entry.href)"
                    >
                        <span
                            class="admin-popover-item__icon"
                            :class="`is-${entry.tone}`"
                            aria-hidden="true"
                        >
                            <component
                                :is="entry.icon"
                                :size="16"
                                :stroke-width="1.65"
                            />
                        </span>
                        <span class="admin-popover-item__copy">
                            <strong>{{ entry.label }}</strong>
                            <small>{{ entry.description }}</small>
                        </span>
                    </button>
                </div>

                <div
                    v-if="quickMenuEntries.length > 0"
                    class="admin-popover-divider"
                />

                <button
                    type="button"
                    class="admin-popover-item"
                    @click="openLiveTvScreen"
                >
                    <span
                        class="admin-popover-item__icon is-teal"
                        aria-hidden="true"
                    >
                        <Tv :size="16" :stroke-width="1.65" />
                    </span>
                    <span class="admin-popover-item__copy">
                        <strong>Live Queue TV</strong>
                        <small>Open waiting-room live token display</small>
                    </span>
                    <ExternalLink
                        :size="13"
                        :stroke-width="1.65"
                        class="admin-popover-item__ext"
                        aria-hidden="true"
                    />
                </button>
            </div>
        </Popover>

        <!-- Account Profile Popover -->
        <Popover ref="accountMenuRef" class="admin-header-popover">
            <div class="admin-popover-panel admin-popover-panel--account">
                <div class="admin-account-summary">
                    <span
                        class="admin-header-avatar admin-header-avatar--lg"
                        :class="primaryRoleTone"
                        aria-hidden="true"
                    >
                        {{ userInitials }}
                    </span>
                    <div class="admin-account-summary__copy">
                        <strong>{{ user?.name ?? 'Staff' }}</strong>
                        <span v-if="user?.email">{{ user.email }}</span>
                        <span
                            class="admin-account-role-pill"
                            :class="primaryRoleTone"
                        >
                            {{ primaryRoleLabel }}
                        </span>
                    </div>
                </div>

                <div class="admin-popover-divider" />

                <div class="admin-popover-list">
                    <button
                        type="button"
                        class="admin-popover-link"
                        @click="visitFromPopover(editProfile().url)"
                    >
                        <CircleUserRound :size="15" :stroke-width="1.65" />
                        <span>Profile</span>
                    </button>

                    <button
                        type="button"
                        class="admin-popover-link"
                        @click="visitFromPopover(editSecurity().url)"
                    >
                        <ShieldCheck :size="15" :stroke-width="1.65" />
                        <span>Security</span>
                    </button>

                    <button
                        type="button"
                        class="admin-popover-link"
                        @click="visitFromPopover(editAppearance().url)"
                    >
                        <Palette :size="15" :stroke-width="1.65" />
                        <span>Appearance</span>
                    </button>

                    <button
                        v-if="canManageBookingSettings"
                        type="button"
                        class="admin-popover-link"
                        @click="visitFromPopover(bookingSettings().url)"
                    >
                        <CalendarCog :size="15" :stroke-width="1.65" />
                        <span>Booking Settings</span>
                    </button>

                    <button
                        v-if="canManageStaff"
                        type="button"
                        class="admin-popover-link"
                        @click="visitFromPopover(clinicSettings().url)"
                    >
                        <Hospital :size="15" :stroke-width="1.65" />
                        <span>Clinic Settings</span>
                    </button>
                </div>

                <div class="admin-popover-divider" />

                <Link
                    :href="logout()"
                    method="post"
                    as="button"
                    class="admin-popover-link admin-popover-link--danger"
                >
                    <LogOut :size="15" :stroke-width="1.65" />
                    <span>Sign Out</span>
                </Link>
            </div>
        </Popover>

        <aside class="layout-sidebar admin-sidebar-surface">
            <!-- Mobile / Tablet Slide-Over Drawer Header -->
            <div class="admin-sidebar-drawer-head">
                <Link
                    :href="dashboard()"
                    class="layout-topbar-logo admin-sidebar-drawer-brand"
                    @click="closeMobileMenu"
                >
                    <span class="logo-text"
                        >Clinic<span class="logo-text-alt">Connect</span></span
                    >
                </Link>

                <div class="admin-sidebar-drawer-actions">
                    <button
                        type="button"
                        class="admin-header-icon-btn"
                        :aria-label="
                            resolvedAppearance === 'dark'
                                ? 'Switch to light mode'
                                : 'Switch to dark mode'
                        "
                        @click="toggleTheme"
                    >
                        <Transition name="admin-theme-icon" mode="out-in">
                            <Sun
                                v-if="resolvedAppearance === 'dark'"
                                key="drawer-sun"
                                :size="17"
                                :stroke-width="1.65"
                            />
                            <Moon
                                v-else
                                key="drawer-moon"
                                :size="17"
                                :stroke-width="1.65"
                            />
                        </Transition>
                    </button>

                    <button
                        type="button"
                        class="admin-header-icon-btn"
                        aria-label="Close navigation menu"
                        @click="closeMobileMenu"
                    >
                        <X :size="18" :stroke-width="1.65" />
                    </button>
                </div>
            </div>

            <AdminScroller
                class="admin-sidebar-scroller"
                thumb-size="sm"
                :always-visible="false"
            >
                <ul class="layout-menu admin-sidebar-menu">
                    <li
                        v-for="group in menuItems"
                        :key="group.label"
                        class="layout-root-menuitem"
                    >
                        <div
                            class="layout-menuitem-root-text admin-sidebar-menu__group-label"
                        >
                            {{ group.label }}
                        </div>
                        <ul class="admin-sidebar-menu__list">
                            <li v-for="item in group.items" :key="item.href">
                                <Link
                                    :href="item.href"
                                    class="admin-sidebar-menu__link"
                                    :class="{
                                        'active-route admin-sidebar-menu__link--active':
                                            isActiveRoute(item.href),
                                    }"
                                    @click="closeMobileMenu"
                                >
                                    <span
                                        class="admin-sidebar-menu__icon"
                                        aria-hidden="true"
                                    >
                                        <component
                                            :is="item.icon"
                                            :size="17"
                                            :stroke-width="1.65"
                                        />
                                    </span>
                                    <span class="admin-sidebar-menu__label">{{
                                        item.label
                                    }}</span>
                                </Link>
                            </li>
                        </ul>
                    </li>
                </ul>
            </AdminScroller>
            <ClinicConnectCredit variant="sidebar" />
        </aside>

        <div class="layout-main-container" scroll-region>
            <div class="layout-main app-shell-page">
                <section
                    class="page-card admin-page-header admin-page-header-card"
                >
                    <div
                        class="admin-page-header__copy admin-page-header-card__copy"
                    >
                        <Breadcrumbs
                            v-if="props.breadcrumbs.length"
                            :breadcrumbs="props.breadcrumbs"
                            class="admin-page-header__breadcrumbs"
                        />
                        <h1
                            class="panel-title admin-page-header__title admin-page-header-card__title"
                        >
                            {{ activeMenuItem?.label ?? 'Dashboard' }}
                        </h1>
                        <p
                            class="panel-subtitle admin-page-header-card__subtitle"
                        >
                            {{ pageSubtitle }}
                        </p>
                    </div>
                    <div
                        id="admin-header-actions"
                        class="admin-page-header__actions"
                    ></div>
                </section>

                <slot />
            </div>
        </div>

        <div class="layout-mask" @click="closeMobileMenu"></div>

        <!-- Global Command & Patient Search Palette -->
        <AdminCommandPalette
            v-model:visible="commandPaletteOpen"
            :pages="palettePages"
            :can-manage-patients="canManagePatients"
            @open-patient-history="handleOpenPatientHistory"
        />

        <!-- Global Patient History & Balance Drawer (launched from topbar search anywhere) -->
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
   MODERN CLINICAL 3-ZONE ADMIN TOPBAR
   ========================================================================= */
.admin-header-bar {
    display: flex;
    align-items: center;
    gap: 1rem;
    padding: 0 1.4rem !important;
}

.admin-header-bar .admin-header-left {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    flex-shrink: 0;
    width: 17.25rem;
}

.admin-header-menu-btn {
    width: 2.25rem;
    height: 2.25rem;
    padding: 0;
    border-radius: 10px;
    border: 1px solid transparent;
    background: transparent;
    color: var(--text-secondary-color);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    flex-shrink: 0;
    transition: all 0.15s ease;
}

.admin-header-menu-btn:hover {
    background: var(--surface-ground);
    color: var(--text-color);
}

/* Center Global Command Search Bar */
.admin-header-center {
    flex: 1 1 auto;
    display: flex;
    align-items: center;
    min-width: 0;
    max-width: 24.5rem;
}

.admin-header-search-trigger {
    width: 100%;
    height: 2.25rem;
    padding: 0 0.45rem 0 0.78rem;
    border-radius: 10px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    color: var(--text-secondary-color);
    display: flex;
    align-items: center;
    gap: 0.52rem;
    cursor: pointer;
    text-align: left;
    transition: all 0.15s ease;
    min-width: 0;
}

.admin-header-search-trigger:hover {
    border-color: color-mix(
        in srgb,
        var(--primary-color) 42%,
        var(--surface-border)
    );
    background: var(--surface-card);
    color: var(--text-color);
}

.admin-header-search-trigger__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: var(--text-secondary-color);
    flex-shrink: 0;
    transition: color 0.15s ease;
}

.admin-header-search-trigger:hover .admin-header-search-trigger__icon {
    color: var(--primary-color);
}

.admin-header-search-trigger__text {
    flex: 1;
    min-width: 0;
    font-size: 0.8rem;
    font-weight: 500;
    line-height: 1.45;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.admin-header-search-trigger__kbd {
    padding: 0.14rem 0.4rem;
    border-radius: 6px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-secondary-color);
    font-size: 0.66rem;
    font-weight: 600;
    letter-spacing: 0.02em;
    flex-shrink: 0;
}

/* Right Action Rail */
.admin-header-bar .admin-header-right {
    margin-left: auto;
    display: flex;
    align-items: center;
    gap: 0.55rem;
    flex-shrink: 0;
}

.admin-header-divider {
    width: 1px;
    height: 1.3rem;
    background: var(--surface-border);
    flex-shrink: 0;
}

.admin-header-mobile-search {
    display: none !important;
}

.admin-header-icon-btn {
    width: 2.25rem;
    height: 2.25rem;
    padding: 0;
    flex-shrink: 0;
    border-radius: 10px;
    border: 1px solid transparent;
    background: transparent;
    color: var(--text-secondary-color);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all 0.15s ease;
}

.admin-header-icon-btn:hover {
    background: var(--surface-ground);
    color: var(--primary-color);
}

/* Primary + Quick Action Button */
.admin-header-theme-btn:active {
    transform: scale(0.92);
}

.admin-theme-icon-enter-active,
.admin-theme-icon-leave-active {
    transition:
        transform 0.24s cubic-bezier(0.22, 1, 0.36, 1),
        opacity 0.18s ease;
}

.admin-theme-icon-enter-from {
    opacity: 0;
    transform: rotate(-75deg) scale(0.55);
}

.admin-theme-icon-leave-to {
    opacity: 0;
    transform: rotate(75deg) scale(0.55);
}

.admin-header-quick-btn {
    height: 2.25rem;
    padding: 0 0.78rem 0 0.68rem;
    border-radius: 10px;
    border: 1px solid transparent;
    background: var(--primary-color);
    color: #ffffff;
    font-size: 0.8rem;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 0.34rem;
    cursor: pointer;
    flex-shrink: 0;
    box-shadow: 0 1px 2px rgba(13, 148, 136, 0.22);
    transition: all 0.15s ease;
}

.admin-header-quick-btn:hover {
    background: color-mix(in srgb, var(--primary-color) 88%, #000000);
    box-shadow: 0 3px 8px rgba(13, 148, 136, 0.26);
}

.admin-header-quick-btn__caret {
    opacity: 0.85;
}

/* Quiet Bare Live IST Clock (No Border Box) */
.admin-header-clock {
    padding: 0 0.25rem;
    color: var(--text-secondary-color);
    font-size: 0.78rem;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
    flex-shrink: 0;
}

.admin-header-clock__dot {
    width: 0.42rem;
    height: 0.42rem;
    border-radius: 999px;
    background: #10b981;
    flex-shrink: 0;
}

/* Borderless Account Trigger (Hover Surface Only) */
.admin-header-account-btn {
    height: 2.35rem;
    padding: 0.18rem 0.5rem 0.18rem 0.22rem;
    border-radius: 10px;
    border: 1px solid transparent;
    background: transparent;
    display: inline-flex;
    align-items: center;
    gap: 0.52rem;
    cursor: pointer;
    flex-shrink: 0;
    transition: all 0.15s ease;
}

.admin-header-account-btn:hover {
    background: var(--surface-ground);
}

.admin-header-avatar {
    width: 1.95rem;
    height: 1.95rem;
    border-radius: 9px;
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.02em;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.admin-header-avatar--lg {
    width: 2.55rem;
    height: 2.55rem;
    font-size: 0.88rem;
}

.admin-header-avatar.is-teal,
.admin-account-role-pill.is-teal {
    background: color-mix(in srgb, #0d9488 14%, var(--surface-card));
    border-color: color-mix(in srgb, #0d9488 28%, transparent);
    color: #0f766e;
}

.admin-header-avatar.is-amber,
.admin-account-role-pill.is-amber {
    background: color-mix(in srgb, #f59e0b 16%, var(--surface-card));
    border-color: color-mix(in srgb, #f59e0b 30%, transparent);
    color: #b45309;
}

.admin-header-avatar.is-sky,
.admin-account-role-pill.is-sky {
    background: color-mix(in srgb, #0284c7 14%, var(--surface-card));
    border-color: color-mix(in srgb, #0284c7 28%, transparent);
    color: #0369a1;
}

.admin-header-avatar.is-emerald,
.admin-account-role-pill.is-emerald {
    background: color-mix(in srgb, #10b981 15%, var(--surface-card));
    border-color: color-mix(in srgb, #10b981 28%, transparent);
    color: #047857;
}

.admin-header-avatar.is-slate,
.admin-account-role-pill.is-slate {
    background: color-mix(in srgb, #64748b 14%, var(--surface-card));
    border-color: color-mix(in srgb, #64748b 25%, transparent);
    color: var(--text-secondary-color);
}

:global(.app-dark) .admin-header-avatar.is-teal,
:global(.app-dark) .admin-account-role-pill.is-teal {
    color: #2dd4bf;
}

:global(.app-dark) .admin-header-avatar.is-amber,
:global(.app-dark) .admin-account-role-pill.is-amber {
    color: #fbbf24;
}

:global(.app-dark) .admin-header-avatar.is-sky,
:global(.app-dark) .admin-account-role-pill.is-sky {
    color: #38bdf8;
}

:global(.app-dark) .admin-header-avatar.is-emerald,
:global(.app-dark) .admin-account-role-pill.is-emerald {
    color: #34d399;
}

.admin-header-account-copy {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    line-height: 1.18;
    max-width: 7.5rem;
}

.admin-header-account-name {
    font-size: 0.8rem;
    font-weight: 700;
    color: var(--text-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 100%;
}

.admin-header-account-role {
    font-size: 0.65rem;
    font-weight: 600;
    color: var(--text-secondary-color);
}

.admin-header-account-caret {
    color: var(--text-secondary-color);
    flex-shrink: 0;
}

/* =========================================================================
   POPOVERS (QUICK ACTIONS & ACCOUNT MENU)
   ========================================================================= */
:global(.admin-header-popover) {
    border-radius: 14px !important;
    border: 1px solid var(--surface-border) !important;
    box-shadow: 0 16px 40px rgba(15, 23, 42, 0.14) !important;
}

:global(.admin-header-popover .p-popover-content) {
    padding: 0.5rem !important;
}

.admin-popover-panel {
    display: flex;
    flex-direction: column;
    gap: 0.28rem;
}

.admin-popover-panel--quick {
    width: 17.5rem;
}

.admin-popover-panel--account {
    width: 15.75rem;
}

.admin-popover-head {
    padding: 0.25rem 0.55rem 0.35rem;
    font-size: 0.68rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: var(--text-secondary-color);
}

.admin-popover-list {
    display: flex;
    flex-direction: column;
    gap: 0.16rem;
}

.admin-popover-divider {
    height: 1px;
    margin: 0.28rem 0.3rem;
    background: var(--surface-border);
}

.admin-popover-item {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 0.62rem;
    padding: 0.48rem 0.55rem;
    border-radius: 10px;
    border: none;
    background: transparent;
    text-align: left;
    cursor: pointer;
    transition: background-color 0.14s ease;
}

.admin-popover-item:hover {
    background: color-mix(
        in srgb,
        var(--primary-color) 8%,
        var(--surface-card)
    );
}

.admin-popover-item__icon {
    width: 2rem;
    height: 2rem;
    border-radius: 9px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.admin-popover-item__icon.is-teal {
    background: color-mix(in srgb, #0d9488 13%, var(--surface-card));
    color: #0d9488;
}

.admin-popover-item__icon.is-emerald {
    background: color-mix(in srgb, #10b981 13%, var(--surface-card));
    color: #059669;
}

.admin-popover-item__icon.is-sky {
    background: color-mix(in srgb, #0284c7 13%, var(--surface-card));
    color: #0284c7;
}

.admin-popover-item__icon.is-amber {
    background: color-mix(in srgb, #f59e0b 14%, var(--surface-card));
    color: #d97706;
}

.admin-popover-item__icon.is-violet {
    background: color-mix(in srgb, #7c3aed 13%, var(--surface-card));
    color: #7c3aed;
}

.admin-popover-item__copy {
    display: flex;
    flex-direction: column;
    min-width: 0;
    flex: 1;
}

.admin-popover-item__copy strong {
    font-size: 0.82rem;
    font-weight: 700;
    color: var(--text-color);
    line-height: 1.25;
}

.admin-popover-item__copy small {
    font-size: 0.7rem;
    color: var(--text-secondary-color);
    line-height: 1.25;
}

.admin-popover-item__ext {
    color: var(--text-secondary-color);
    flex-shrink: 0;
}

.admin-account-summary {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    padding: 0.4rem 0.5rem;
}

.admin-account-summary__copy {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.14rem;
    min-width: 0;
    flex: 1;
}

.admin-account-summary__copy strong {
    font-size: 0.86rem;
    font-weight: 800;
    color: var(--text-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 100%;
}

.admin-account-summary__copy > span:not(.admin-account-role-pill) {
    font-size: 0.72rem;
    color: var(--text-secondary-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 100%;
}

.admin-account-role-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.08rem 0.45rem;
    border-radius: 999px;
    border: 1px solid transparent;
    font-size: 0.64rem;
    font-weight: 700;
    margin-top: 0.1rem;
}

.admin-popover-link {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 0.58rem;
    padding: 0.48rem 0.62rem;
    border-radius: 9px;
    border: none;
    background: transparent;
    color: var(--text-color);
    font-size: 0.82rem;
    font-weight: 600;
    text-align: left;
    cursor: pointer;
    transition: all 0.14s ease;
}

.admin-popover-link:hover {
    background: color-mix(
        in srgb,
        var(--primary-color) 8%,
        var(--surface-card)
    );
    color: var(--primary-color);
}

.admin-popover-link--danger {
    color: #dc2626;
}

.admin-popover-link--danger:hover {
    background: color-mix(in srgb, #ef4444 10%, var(--surface-card));
    color: #b91c1c;
}

:global(.app-dark) .admin-popover-link--danger {
    color: #f87171;
}

/* Mobile / Tablet Sidebar Drawer Header (hidden on PC >= 1025px) */
.admin-sidebar-drawer-head {
    display: none;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.85rem 0.85rem 0.75rem 1rem;
    border-bottom: 1px solid var(--surface-border);
    flex-shrink: 0;
}

.admin-sidebar-drawer-actions {
    display: inline-flex;
    align-items: center;
    gap: 0.2rem;
}

/* =========================================================================
   RESPONSIVE BREAKPOINTS (PC -> TABLET -> PHONE)
   ========================================================================= */
@media (max-width: 1280px) {
    .admin-header-clock,
    .admin-header-divider--desktop {
        display: none;
    }

    .admin-header-bar .admin-header-left {
        width: auto;
    }
}

@media (max-width: 1024px) {
    .admin-sidebar-drawer-head {
        display: flex;
    }

    .admin-header-bar {
        padding: 0 1rem !important;
        gap: 0.65rem;
    }

    .admin-header-center {
        max-width: 18rem;
    }

    .admin-header-account-copy,
    .admin-header-account-caret {
        display: none;
    }

    .admin-header-account-btn {
        padding: 0.15rem;
        height: 2.25rem;
        width: 2.25rem;
        justify-content: center;
    }
}

@media (max-width: 768px) {
    .admin-header-center,
    .admin-header-divider--tablet {
        display: none;
    }

    .admin-header-mobile-search {
        display: inline-flex !important;
    }

    .admin-header-quick-btn__label,
    .admin-header-quick-btn__caret {
        display: none;
    }

    .admin-header-theme-btn:active {
    transform: scale(0.92);
}

.admin-theme-icon-enter-active,
.admin-theme-icon-leave-active {
    transition:
        transform 0.24s cubic-bezier(0.22, 1, 0.36, 1),
        opacity 0.18s ease;
}

.admin-theme-icon-enter-from {
    opacity: 0;
    transform: rotate(-75deg) scale(0.55);
}

.admin-theme-icon-leave-to {
    opacity: 0;
    transform: rotate(75deg) scale(0.55);
}

.admin-header-quick-btn {
        width: 2.25rem;
        padding: 0;
        justify-content: center;
    }

    .admin-header-theme-btn {
        display: none;
    }

    .admin-header-bar .admin-header-right {
        gap: 0.35rem;
    }
}

@media (max-width: 640px) {
    .admin-header-bar {
        padding: 0 0.75rem !important;
        gap: 0.4rem;
    }

    .admin-popover-panel--quick,
    .admin-popover-panel--account {
        width: min(17rem, calc(100vw - 2.5rem));
    }
}

@media (max-width: 420px) {
    .admin-header-bar {
        padding: 0 0.55rem !important;
        gap: 0.3rem;
    }

    .admin-header-bar .admin-header-left {
        gap: 0.3rem;
    }

    .admin-header-bar .admin-header-right {
        gap: 0.2rem;
    }
}
</style>
