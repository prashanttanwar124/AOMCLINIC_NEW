<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';

withDefaults(
    defineProps<{
        size?: 'xs' | 'sm' | 'md' | 'lg';
    }>(),
    {
        size: 'md',
    },
);
</script>

<template>
    <span class="mc-wordmark" :class="`mc-wordmark--${size}`">
        <AppLogoIcon tight class="mc-wordmark__icon" aria-hidden="true" />
        <span class="mc-wordmark__text">
            Clinic<span class="mc-wordmark__clinic">Connect</span>
        </span>
    </span>
</template>

<style scoped>
.mc-wordmark {
    display: inline-flex;
    align-items: center;
    gap: 0.42em;
    line-height: 1;
    font-family: var(
        --mc-font-logo,
        'Bricolage Grotesque',
        'Plus Jakarta Sans',
        system-ui,
        sans-serif
    );
    font-weight: 700;
    letter-spacing: -0.036em;
    color: var(--mc-ink, #11181c);
    white-space: nowrap;
}

.mc-wordmark--xs {
    font-size: 0.96rem;
}

.mc-wordmark--sm {
    font-size: 1.15rem;
}

.mc-wordmark--md {
    font-size: 1.36rem;
}

.mc-wordmark--lg {
    font-size: 1.62rem;
}

.mc-wordmark__icon {
    height: 1.46em;
    width: 1.46em;
    flex-shrink: 0;
}

.mc-wordmark__text {
    font-weight: 700;
}

.mc-wordmark__clinic {
    font-weight: 600;
    background: linear-gradient(115deg, #095c4d 0%, #0e8a74 55%, #19a992 100%);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
    -webkit-text-fill-color: transparent;
}

:global(html.app-dark .mc-wordmark__clinic) {
    background: linear-gradient(115deg, #34d399 0%, #2dd4bf 55%, #67e8f9 100%);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
    -webkit-text-fill-color: transparent;
}
</style>
