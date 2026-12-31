<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <style>
            html {
                background-color: #f4f6fb; /* Match app.blade.php */
            }
        </style>

        <link rel="icon" href="/favicon.svg?v=8" type="image/svg+xml">
        <link rel="icon" href="/favicon-32x32.png?v=8" type="image/png" sizes="32x32">
        <link rel="icon" href="/favicon-16x16.png?v=8" type="image/png" sizes="16x16">
        <link rel="icon" href="/favicon.ico?v=8" sizes="any">
        <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png?v=8">
        <link rel="manifest" href="/site.webmanifest?v=8">

        {{ Vite::fonts() }}
        @vite(['resources/css/app.scss', 'resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        <x-inertia::head>
            <title>Live Queue Status - {{ config('app.name', 'ClinicConnect') }}</title>
        </x-inertia::head>
    </head>
    <body>
        <x-inertia::app />
    </body>
</html>
