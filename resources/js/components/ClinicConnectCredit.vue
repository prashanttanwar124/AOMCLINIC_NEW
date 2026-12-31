<script setup lang="ts">
import AppLogoWordmark from '@/components/AppLogoWordmark.vue';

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
        aria-label="Powered by ClinicConnect"
    >
        <span class="cc-credit__text">
            Powered by
            <a
                href="https://clinicconnect.in"
                target="_blank"
                rel="noopener noreferrer"
                class="cc-credit__brand"
            >
                <AppLogoWordmark size="xs" />
            </a>
        </span>
    </div>
</template>

<style scoped>
.cc-credit {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.35rem;
    font-size: 0.78rem;
    line-height: 1.4;
    color: var(--mc-ink-2, #4c5b61);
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
    border-top: 1px solid var(--mc-line);
    font-size: 0.73rem;
    color: var(--mc-ink-3);
    flex-shrink: 0;
}

.cc-credit__text {
    display: inline-flex;
    align-items: center;
    gap: 0.36rem;
    font-weight: 500;
    letter-spacing: 0.005em;
}

.cc-credit__brand {
    text-decoration: none;
    transition: opacity 0.15s ease;
}

.cc-credit__brand:hover {
    opacity: 0.84;
}
</style>
