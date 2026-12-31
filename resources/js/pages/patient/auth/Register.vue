<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, UserPlus } from '@lucide/vue';
import {
    privacy as privacyRoute,
    terms as termsRoute,
} from '@/routes/legal';
import { login } from '@/routes/patient';

defineOptions({
    layout: {
        title: 'Clinic Registration',
        description:
            'Care space accounts are registered by the clinic reception.',
    },
});
</script>

<template>
    <div class="care-register">
        <Head title="Clinic Registration" />

        <div class="care-register__box">
            <span class="care-register__icon" aria-hidden="true">
                <UserPlus :size="18" />
            </span>
            <p class="care-register__text">
                New member profiles are added directly by the clinic team at
                reception. Once registered, you can sign in using your phone
                number or email and password.
            </p>
        </div>

        <Link :href="login()" class="care-register__cta">
            <ArrowLeft :size="15" aria-hidden="true" />
            <span>Return to Sign In</span>
        </Link>

        <p class="legal-consent-note">
            By registering with the clinic and using our care space, you accept
            our
            <Link :href="termsRoute()" class="legal-consent-link">
                Terms &amp; Conditions
            </Link>
            and
            <Link :href="privacyRoute()" class="legal-consent-link">
                Privacy Policy</Link
            >.
        </p>
    </div>
</template>

<style scoped>
.care-register {
    display: flex;
    flex-direction: column;
    gap: 1.1rem;
}

.care-register__box {
    display: flex;
    align-items: flex-start;
    gap: 0.75rem;
    padding: 0.95rem 1rem;
    border-radius: var(--mc-radius-inner, 14px);
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
}

.care-register__icon {
    width: 34px;
    height: 34px;
    border-radius: 10px;
    background: var(--mc-badge-mint-bg, #e6f7f1);
    color: var(--mc-badge-mint-ink, #0b6e5c);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.care-register__text {
    margin: 0;
    font-size: 0.9rem;
    line-height: 1.6;
    color: var(--mc-ink-2, #4c5b61);
}

.care-register__cta {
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

.care-register__cta:hover {
    opacity: 0.9;
}

.legal-consent-note {
    margin: 0;
    padding-top: 0.85rem;
    border-top: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    font-size: 0.8rem;
    line-height: 1.55;
    color: var(--mc-ink-2, #4c5b61);
    text-align: center;
}

.legal-consent-link {
    display: inline;
    padding: 0;
    border: 0;
    background: transparent;
    color: var(--mc-brand, #0b6e5c);
    font-family: inherit;
    font-size: inherit;
    font-weight: 600;
    text-decoration: underline;
    text-underline-offset: 2px;
    cursor: pointer;
}

.legal-consent-link:hover {
    color: var(--mc-brand-hover, #08594a);
}
</style>
