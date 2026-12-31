<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, Info } from '@lucide/vue';
import { login } from '@/routes';

defineOptions({
    layout: {
        title: 'Registration Disabled',
        description:
            'Self-registration is not enabled for clinic staff accounts.',
    },
});
</script>

<template>
    <div class="auth-notice">
        <Head title="Registration Disabled" />

        <div class="auth-notice__box">
            <span class="auth-notice__icon" aria-hidden="true">
                <Info :size="18" />
            </span>
            <p class="auth-notice__text">
                New staff and doctor accounts are created directly by the clinic
                administrator from the User Management panel.
            </p>
        </div>

        <Link :href="login()" class="auth-notice__cta">
            <ArrowLeft :size="15" aria-hidden="true" />
            <span>Return to Staff Login</span>
        </Link>
    </div>
</template>

<style scoped>
.auth-notice {
    display: flex;
    flex-direction: column;
    gap: 1.15rem;
}

.auth-notice__box {
    display: flex;
    align-items: flex-start;
    gap: 0.75rem;
    padding: 0.95rem 1rem;
    border-radius: var(--mc-radius-inner, 14px);
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
}

.auth-notice__icon {
    width: 34px;
    height: 34px;
    border-radius: 10px;
    background: var(--mc-badge-sky-bg, #e8f4fd);
    color: var(--mc-badge-sky-ink, #0284c7);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.auth-notice__text {
    margin: 0;
    font-size: 0.9rem;
    line-height: 1.6;
    color: var(--mc-ink-2, #4c5b61);
}

.auth-notice__cta {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    width: 100%;
    min-height: 2.95rem;
    padding: 0 1.25rem;
    border-radius: 999px;
    background: var(--mc-pill-dark, #141c1f);
    border: 1px solid var(--mc-pill-dark, #141c1f);
    color: var(--mc-pill-dark-ink, #ffffff);
    font-size: 0.92rem;
    font-weight: 600;
    text-decoration: none;
    transition: opacity 0.15s ease;
}

.auth-notice__cta:hover {
    opacity: 0.9;
}
</style>
