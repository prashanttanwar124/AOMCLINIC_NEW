<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#fafcfb" media="(prefers-color-scheme: light)">
        <meta name="theme-color" content="#0b1113" media="(prefers-color-scheme: dark)">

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
            <title>Live Queue Status - {{ config('app.name', 'ClinicConnect') }}</title>
        </x-inertia::head>
    </head>
    <body>
        <x-inertia::app />
    </body>
</html>
