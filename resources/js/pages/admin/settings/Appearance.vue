<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Palette } from '@lucide/vue';
import Divider from 'primevue/divider';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import { dashboard } from '@/routes';
import { edit } from '@/routes/appearance';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard(),
            },
            {
                title: 'Appearance',
                href: edit(),
            },
        ],
    },
});
</script>

<template>
    <article class="page-card appearance-card">
        <Head title="Appearance" />

        <header class="appearance-card__header">
            <span class="appearance-card__icon" aria-hidden="true">
                <Palette
                    :size="19"
                    :stroke-width="1.65"
                />
            </span>
            <div>
                <h2 class="appearance-card__title">Appearance Preferences</h2>
                <p class="appearance-card__subtitle">
                    Choose light, dark, or system theme for your clinic
                    workspace.
                </p>
            </div>
        </header>

        <Divider class="appearance-divider" />

        <AppearanceTabs />
    </article>
</template>

<style scoped>
.appearance-card {
    display: flex;
    flex-direction: column;
    padding: 1.5rem;
    max-width: 44rem;
    border-radius: var(--mc-radius-card, 20px);
    background-color: var(--mc-glass-bg);
    background-image: var(--mc-glass-sheen);
    border: 1px solid var(--mc-glass-border);
    box-shadow: var(--mc-glass-shadow);
}

.appearance-card__header {
    display: flex;
    align-items: flex-start;
    gap: 0.9rem;
}

.appearance-card__icon {
    width: 2.6rem;
    height: 2.6rem;
    border-radius: 12px;
    background: var(--mc-badge-lavender-bg, #f1ecfe);
    color: var(--mc-badge-lavender-ink, #7c3aed);
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

:global(html.app-dark .appearance-card__icon) {
    background: color-mix(in srgb, #8b5cf6 18%, var(--mc-surface));
    color: #c4b5fd;
}

.appearance-card__title {
    margin: 0;
    font-size: 1.05rem;
    font-weight: 700;
    color: var(--mc-ink, var(--text-color));
    line-height: 1.3;
    letter-spacing: -0.015em;
}

.appearance-card__subtitle {
    margin: 0.2rem 0 0;
    font-size: 0.84rem;
    color: var(--mc-ink-2, var(--text-secondary-color));
    line-height: 1.45;
}

.appearance-divider {
    margin: 1.1rem 0 !important;
}
</style>
