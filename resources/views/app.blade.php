@php
    $component = (string) ($page['component'] ?? '');
    $clinic = is_array($page['props']['clinic'] ?? null) ? $page['props']['clinic'] : [];
    $clinicName = trim((string) ($clinic['name'] ?? '')) ?: (string) config('app.name', 'ClinicConnect');
    $clinicTagline = trim((string) ($clinic['tagline'] ?? ''));
    $doctorName = trim((string) ($clinic['doctorName'] ?? ''));
    $isWorkspacePage = str_starts_with($component, 'admin/') || str_starts_with($component, 'auth/');

    if ($isWorkspacePage) {
        $metaSiteName = 'ClinicConnect';
        $metaTitle = $component === 'auth/Login' ? 'Staff Sign In · ClinicConnect' : 'ClinicConnect';
        $metaDescription = 'Clinic operations, scheduling, live queue, and care workspace powered by ClinicConnect.';
    } else {
        $metaSiteName = $clinicName;
        $legalPageTitle = trim((string) ($page['props']['title'] ?? ''));
        $metaTitle = match ($component) {
            'Welcome' => $clinicTagline !== '' ? "{$clinicName} · {$clinicTagline}" : $clinicName,
            'patient/LiveStatus' => "Live Queue · {$clinicName}",
            'patient/Booking' => "Book Visit · {$clinicName}",
            'patient/MedicineBooking', 'patient/MedicineBookings' => "Medicines · {$clinicName}",
            'patient/auth/Login', 'patient/auth/Register', 'patient/auth/ForgotPassword', 'patient/auth/WalkIn' => "Care Space · {$clinicName}",
            'LegalDocument' => ($legalPageTitle !== '' ? $legalPageTitle : 'Legal')." · {$clinicName}",
            'Error' => "Page Not Found · {$clinicName}",
            default => $clinicName,
        };
        $metaDescription = match ($component) {
            'patient/LiveStatus' => "View live token progress and session queue updates at {$clinicName}.",
            'patient/Booking' => "Book a clinic visit online and reserve your token at {$clinicName}.",
            'patient/MedicineBooking', 'patient/MedicineBookings' => "Request medicine refills and track booking status at {$clinicName}.",
            'LegalDocument' => 'Read the '.strtolower($legalPageTitle !== '' ? $legalPageTitle : 'legal policy')." for {$clinicName}.",
            'Error' => "The page you requested could not be found at {$clinicName}.",
            default => $doctorName !== ''
                ? "{$doctorName} — book visits, check live queue status, and manage care online at {$clinicName}."
                : "Book visits, check live queue status, and manage care online at {$clinicName}.",
        };
    }

    $origin = rtrim(request()->getSchemeAndHttpHost(), '/');
    $configuredUrl = rtrim((string) config('app.url', ''), '/');
    if (
        $configuredUrl !== ''
        && str_starts_with($configuredUrl, 'https://')
        && str_starts_with($origin, 'http://')
        && parse_url($configuredUrl, PHP_URL_HOST) === parse_url($origin, PHP_URL_HOST)
    ) {
        $origin = preg_replace('/^http:\/\//', 'https://', $origin) ?? $origin;
    }

    $baseUrl = $origin !== '' ? $origin : $configuredUrl;
    $ogImageUrl = $baseUrl.'/og-image.png?v=3';
    $canonicalUrl = $baseUrl.request()->getRequestUri();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#fafcfb" media="(prefers-color-scheme: light)">
        <meta name="theme-color" content="#0b1113" media="(prefers-color-scheme: dark)">
        <meta name="apple-mobile-web-app-title" content="{{ $metaSiteName }}">
        <meta name="description" content="{{ $metaDescription }}">

        <meta property="og:type" content="website">
        <meta property="og:site_name" content="{{ $metaSiteName }}">
        <meta property="og:title" content="{{ $metaTitle }}">
        <meta property="og:description" content="{{ $metaDescription }}">
        <meta property="og:url" content="{{ $canonicalUrl }}">
        <meta property="og:image" content="{{ $ogImageUrl }}">
        @if (str_starts_with($ogImageUrl, 'https://'))
            <meta property="og:image:secure_url" content="{{ $ogImageUrl }}">
        @endif
        <meta property="og:image:type" content="image/png">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta property="og:image:alt" content="{{ $metaTitle }}">

        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="{{ $metaTitle }}">
        <meta name="twitter:description" content="{{ $metaDescription }}">
        <meta name="twitter:image" content="{{ $ogImageUrl }}">

        <script>
            (function () {
                try {
                    var stored = localStorage.getItem('appearance');
                    var isDark = stored === 'dark' || (stored === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                    if (isDark) {
                        document.documentElement.classList.add('app-dark');
                    }
                } catch (e) {}
            })();
        </script>
        <style>
            html {
                background-color: #fafcfb;
            }
            html.app-dark {
                background-color: #0b1113;
                color-scheme: dark;
            }
        </style>

        <link rel="icon" href="/favicon.svg?v=9" type="image/svg+xml">
        <link rel="icon" href="/favicon-32x32.png?v=9" type="image/png" sizes="32x32">
        <link rel="icon" href="/favicon-16x16.png?v=9" type="image/png" sizes="16x16">
        <link rel="icon" href="/favicon.ico?v=9" sizes="any">
        <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png?v=9">
        <link rel="manifest" href="/site.webmanifest?v=9">

        @vite(['resources/css/app.scss', 'resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        <x-inertia::head>
            <title>{{ $metaTitle }}</title>
        </x-inertia::head>
    </head>
    <body>
        <x-inertia::app />
    </body>
</html>
