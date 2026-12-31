import { createInertiaApp, router } from '@inertiajs/vue3';
import { configureEcho } from '@laravel/echo-vue';
import { definePreset } from '@primeuix/themes';
import Aura from '@primeuix/themes/aura';
import PrimeVue from 'primevue/config';
import ConfirmationService from 'primevue/confirmationservice';
import ToastService from 'primevue/toastservice';
import Tooltip from 'primevue/tooltip';
import { initializeTheme } from '@/composables/useAppearance';
import AdminLayout from '@/layouts/admin/AppLayout.vue';
import AdminSettingsLayout from '@/layouts/admin/settings/Layout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import PatientAuthLayout from '@/layouts/patient/AuthLayout.vue';
import LiveLayout from '@/layouts/patient/LiveLayout.vue';
import PatientPortalLayout from '@/layouts/patient/PortalLayout.vue';
import http from '@/lib/http';
import { installTooltipAutoDismiss } from '@/lib/tooltipGuard';

const reverbKey = import.meta.env.VITE_REVERB_APP_KEY;

if (typeof reverbKey === 'string' && reverbKey.trim() !== '') {
    configureEcho({
        broadcaster: 'reverb',
        key: reverbKey,
        wsHost: import.meta.env.VITE_REVERB_HOST,
        wsPort: import.meta.env.VITE_REVERB_PORT
            ? parseInt(import.meta.env.VITE_REVERB_PORT, 10)
            : 80,
        wssPort: import.meta.env.VITE_REVERB_PORT
            ? parseInt(import.meta.env.VITE_REVERB_PORT, 10)
            : 443,
        forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
        enabledTransports: ['ws', 'wss'],
        channelAuthorization: {
            customHandler: ({ socketId, channelName }, callback) => {
                http.post<{
                    auth: string;
                    channel_data?: string;
                    shared_secret?: string;
                }>('/broadcasting/auth', {
                    socket_id: socketId,
                    channel_name: channelName,
                })
                    .then(({ data }) => {
                        callback(null, data);
                    })
                    .catch((error: unknown) => {
                        callback(
                            error instanceof Error
                                ? error
                                : new Error(
                                      'Unable to authorize broadcast channel.',
                                  ),
                            null,
                        );
                    });
            },
        },
    });
} else {
    configureEcho({
        broadcaster: 'null',
    });
}

const platformBrand = 'ClinicConnect';

type PageMetaSnapshot = {
    component?: string;
    props?: {
        name?: string;
        clinic?: {
            name?: string | null;
        };
    };
};

let currentPageComponent = '';
let currentClinicName = '';

function syncPageMeta(snapshot?: PageMetaSnapshot | null): void {
    if (!snapshot) {
        return;
    }

    if (typeof snapshot.component === 'string') {
        currentPageComponent = snapshot.component;
    }

    const clinicName =
        snapshot.props?.clinic?.name?.trim() ||
        snapshot.props?.name?.trim() ||
        '';

    if (clinicName) {
        currentClinicName = clinicName;
    }
}

if (typeof document !== 'undefined') {
    const initialRaw = document
        .getElementById('app')
        ?.getAttribute('data-page');

    if (initialRaw) {
        try {
            syncPageMeta(JSON.parse(initialRaw) as PageMetaSnapshot);
        } catch {
            // Ignore malformed initial payload; router navigate event will sync it.
        }
    }
}

router.on('success', (event) => {
    syncPageMeta(event.detail.page as PageMetaSnapshot);
});

router.on('navigate', (event) => {
    syncPageMeta(event.detail.page as PageMetaSnapshot);
});

function resolvePageBrand(): string {
    const isStaffWorkspace =
        currentPageComponent.startsWith('admin/') ||
        currentPageComponent.startsWith('auth/');

    if (isStaffWorkspace) {
        return platformBrand;
    }

    return currentClinicName || platformBrand;
}

const ClinicConnectPreset = definePreset(Aura, {
    primitive: {
        emerald: {
            50: '#e9f7f2',
            100: '#d0efe4',
            200: '#bfe8db',
            300: '#76e0c8',
            400: '#1ec4a5',
            500: '#0b6e5c',
            600: '#08594a',
            700: '#07483c',
            800: '#063a31',
            900: '#141c1f',
            950: '#0b1113',
        },
    },
    semantic: {
        primary: {
            50: '{emerald.50}',
            100: '{emerald.100}',
            200: '{emerald.200}',
            300: '{emerald.300}',
            400: '{emerald.400}',
            500: '{emerald.500}',
            600: '{emerald.600}',
            700: '{emerald.700}',
            800: '{emerald.800}',
            900: '{emerald.900}',
            950: '{emerald.950}',
        },
        colorScheme: {
            light: {
                surface: {
                    0: '#ffffff',
                    50: '#fafcfb',
                    100: '#f5f7f6',
                    200: '#e8eeec',
                    300: '#d2dcda',
                    400: '#9eabaf',
                    500: '#7b8a90',
                    600: '#4c5b61',
                    700: '#2a363b',
                    800: '#1a2428',
                    900: '#11181c',
                    950: '#0b1113',
                },
                primary: {
                    color: '{primary.500}',
                    contrastColor: '#ffffff',
                    hoverColor: '{primary.600}',
                    activeColor: '{primary.700}',
                },
                highlight: {
                    background: '{primary.50}',
                    focusBackground: '{primary.100}',
                    color: '{primary.600}',
                    focusColor: '{primary.700}',
                },
                formField: {
                    background: 'rgba(255, 255, 255, 0.92)',
                    borderColor: 'rgba(15, 23, 26, 0.13)',
                    hoverBorderColor: 'rgba(15, 23, 26, 0.24)',
                    focusBorderColor: '{primary.500}',
                    color: '#11181c',
                    placeholderColor: '#7b8a90',
                    borderRadius: '12px',
                },
                overlay: {
                    select: {
                        background: 'rgba(255, 255, 255, 0.98)',
                        borderColor: 'rgba(15, 23, 26, 0.11)',
                        color: '#11181c',
                    },
                    popover: {
                        background: 'rgba(255, 255, 255, 0.98)',
                        borderColor: 'rgba(15, 23, 26, 0.11)',
                        color: '#11181c',
                    },
                    modal: {
                        background: '#ffffff',
                        borderColor: 'rgba(15, 23, 26, 0.1)',
                        color: '#11181c',
                    },
                },
                content: {
                    background: '#ffffff',
                    hoverBackground: '#f5f7f6',
                    borderColor: 'rgba(15, 23, 26, 0.08)',
                    color: '#11181c',
                    hoverColor: '#11181c',
                },
                text: {
                    color: '#11181c',
                    hoverColor: '#11181c',
                    mutedColor: '#4c5b61',
                    hoverMutedColor: '#11181c',
                },
            },
            dark: {
                surface: {
                    0: '#ffffff',
                    50: '#edf4f2',
                    100: '#d7e3e0',
                    200: '#9ab0ab',
                    300: '#6b817c',
                    400: '#495e59',
                    500: '#2d3f3c',
                    600: '#243538',
                    700: '#1c292c',
                    800: '#172226',
                    900: '#11191c',
                    950: '#0b1113',
                },
                primary: {
                    color: '#1ec4a5',
                    contrastColor: '#0b1113',
                    hoverColor: '#3bd3b6',
                    activeColor: '#76e0c8',
                },
                highlight: {
                    background: 'rgba(30, 196, 165, 0.16)',
                    focusBackground: 'rgba(30, 196, 165, 0.24)',
                    color: '#76e0c8',
                    focusColor: '#edf4f2',
                },
                formField: {
                    background: '#11191c',
                    borderColor: 'rgba(237, 244, 242, 0.14)',
                    hoverBorderColor: 'rgba(237, 244, 242, 0.24)',
                    focusBorderColor: '#1ec4a5',
                    color: '#edf4f2',
                    placeholderColor: '#6b817c',
                    borderRadius: '12px',
                },
                overlay: {
                    select: {
                        background: '#11191c',
                        borderColor: 'rgba(237, 244, 242, 0.14)',
                        color: '#edf4f2',
                    },
                    popover: {
                        background: '#11191c',
                        borderColor: 'rgba(237, 244, 242, 0.14)',
                        color: '#edf4f2',
                    },
                    modal: {
                        background: '#11191c',
                        borderColor: 'rgba(237, 244, 242, 0.14)',
                        color: '#edf4f2',
                    },
                },
                content: {
                    background: '#11191c',
                    hoverBackground: '#172226',
                    borderColor: 'rgba(237, 244, 242, 0.09)',
                    color: '#edf4f2',
                    hoverColor: '#ffffff',
                },
                text: {
                    color: '#edf4f2',
                    hoverColor: '#ffffff',
                    mutedColor: '#9ab0ab',
                    hoverMutedColor: '#edf4f2',
                },
            },
        },
    },
});

createInertiaApp({
    title: (title) => {
        const brand = resolvePageBrand();
        const trimmed = title?.trim() ?? '';

        if (!trimmed) {
            return brand;
        }

        if (trimmed.toLowerCase().includes(brand.toLowerCase())) {
            return trimmed;
        }

        return `${trimmed} · ${brand}`;
    },
    layout: (name) => {
        currentPageComponent = name;

        switch (true) {
            case name === 'Welcome':
                return null;
            case name === 'Error':
                return null;
            case name === 'LegalDocument':
                return null;
            case name === 'admin/appointments/Receipt':
                return null;
            case name === 'admin/medicine-bookings/Receipt':
                return null;
            case name === 'admin/medical-certificates/Print':
                return null;
            case name === 'admin/reports/EarningsReport':
                return null;
            case name === 'admin/LiveDisplay':
                return null;
            case name === 'patient/LiveStatus':
                return LiveLayout;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('patient/auth/'):
                return PatientAuthLayout;
            case name.startsWith('patient/'):
                return PatientPortalLayout;
            case name.startsWith('admin/settings/'):
                return [AdminLayout, AdminSettingsLayout];
            case name.startsWith('admin/'):
                return AdminLayout;
            default:
                return AdminLayout;
        }
    },
    progress: {
        delay: 0,
        color: '#0b6e5c',
        includeCSS: false,
        showSpinner: false,
    },
    withApp(app) {
        app.use(PrimeVue, {
            theme: {
                preset: ClinicConnectPreset,
                options: {
                    darkModeSelector: '.app-dark',
                },
            },
        });

        app.use(ToastService);
        app.use(ConfirmationService);
        app.directive('tooltip', Tooltip);
    },
});

// This will set light / dark mode on page load...
initializeTheme();
installTooltipAutoDismiss();
