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
                    :stroke-width="2"
                    :absolute-stroke-width="true"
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
    padding: 1.35rem;
    max-width: 44rem;
}

.appearance-card__header {
    display: flex;
    align-items: flex-start;
    gap: 0.85rem;
}

.appearance-card__icon {
    width: 2.5rem;
    height: 2.5rem;
    border-radius: 10px;
    background: color-mix(
        in srgb,
        var(--primary-color) 11%,
        var(--surface-card)
    );
    color: var(--primary-color);
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.appearance-card__title {
    margin: 0;
    font-size: 1.02rem;
    font-weight: 700;
    color: var(--text-color);
    line-height: 1.3;
}

.appearance-card__subtitle {
    margin: 0.18rem 0 0;
    font-size: 0.82rem;
    color: var(--text-secondary-color);
    line-height: 1.45;
}

.appearance-divider {
    margin: 1rem 0 !important;
}
</style>
