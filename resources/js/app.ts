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

const MediCare = definePreset(Aura, {
    primitive: {
        teal: {
            50: '#eafafa',
            100: '#d6f3f4',
            200: '#aee7e9',
            300: '#6fdcdf',
            400: '#38cfd3',
            500: '#0fb5ba',
            600: '#0e8e92',
            700: '#0c6e72',
            800: '#0b585b',
            900: '#0a4749',
            950: '#062c2e',
        },
    },
    semantic: {
        primary: {
            50: '{teal.50}',
            100: '{teal.100}',
            200: '{teal.200}',
            300: '{teal.300}',
            400: '{teal.400}',
            500: '{teal.500}',
            600: '{teal.600}',
            700: '{teal.700}',
            800: '{teal.800}',
            900: '{teal.900}',
            950: '{teal.950}',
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
        delay: 60,
        color: '#0d9488',
        includeCSS: true,
        showSpinner: true,
    },
    withApp(app) {
        app.use(PrimeVue, {
            theme: {
                preset: MediCare,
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
