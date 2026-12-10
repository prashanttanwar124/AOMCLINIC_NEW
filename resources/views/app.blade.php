@php
    $brandTitle = $page['props']['clinic']['name'] ?? config('app.name', 'ClinicConnect');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#0f766e">
        <meta name="apple-mobile-web-app-title" content="{{ $brandTitle }}">

        <style>
            html {
                background-color: #f4f6fb;
            }
        </style>

        <link rel="icon" href="/favicon.svg?v=6" type="image/svg+xml">
        <link rel="icon" href="/favicon-32x32.png?v=6" type="image/png" sizes="32x32">
        <link rel="icon" href="/favicon-16x16.png?v=6" type="image/png" sizes="16x16">
        <link rel="icon" href="/favicon.ico?v=6" sizes="any">
        <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png?v=6">
        <link rel="manifest" href="/site.webmanifest?v=6">

        {{ Vite::fonts() }}
        @vite(['resources/css/app.scss', 'resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        <x-inertia::head>
            <title>{{ $brandTitle }}</title>
        </x-inertia::head>
    </head>
    <body>
        <x-inertia::app />
    </body>
</html>
