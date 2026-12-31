<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';

withDefaults(
    defineProps<{
        variant?: 'default' | 'inline' | 'sidebar';
    }>(),
    {
        variant: 'default',
    },
);
</script>

<template>
    <div
        class="cc-credit"
        :class="`cc-credit--${variant}`"
        aria-label="Designed and built with care by ClinicConnect"
    >
        <AppLogoIcon class="cc-credit__logo" aria-hidden="true" />
        <span class="cc-credit__text">
            Designed &amp; built with care by
            <a
                href="https://clinicconnect.in"
                target="_blank"
                rel="noopener noreferrer"
                class="cc-credit__brand"
            >
                Clinic<span>Connect</span>
            </a>
        </span>
    </div>
</template>

<style scoped>
.cc-credit {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    font-size: 0.78rem;
    line-height: 1.4;
    color: #5b7069;
    user-select: none;
}

.cc-credit--default {
    width: 100%;
    padding: 0.25rem 0;
}

.cc-credit--inline {
    width: auto;
}

.cc-credit--sidebar {
    width: 100%;
    justify-content: flex-start;
    padding: 0.72rem 0.85rem;
    border-top: 1px solid var(--surface-border);
    font-size: 0.73rem;
    color: var(--text-secondary-color);
    flex-shrink: 0;
}

.cc-credit__logo {
    width: 1.35rem;
    height: 1.35rem;
    flex-shrink: 0;
}

.cc-credit__text {
    font-weight: 500;
    letter-spacing: 0.005em;
}

.cc-credit__brand {
    font-weight: 800;
    letter-spacing: -0.015em;
    color: #13221e;
    text-decoration: none;
    white-space: nowrap;
    transition: opacity 0.15s ease;
}

.cc-credit__brand:hover {
    text-decoration: underline;
    text-underline-offset: 2px;
    opacity: 0.9;
}

.cc-credit--sidebar .cc-credit__brand {
    color: var(--text-color);
}

.cc-credit__brand span {
    color: #0b6e5c;
}

:global(.app-dark) .cc-credit {
    color: #94a3b8;
}

:global(.app-dark) .cc-credit__brand {
    color: #f1f5f9;
}

:global(.app-dark) .cc-credit__brand span {
    color: #2dd4bf;
}
</style>
