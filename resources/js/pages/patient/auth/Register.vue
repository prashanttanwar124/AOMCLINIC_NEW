<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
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
    <div class="section-stack">
        <Head title="Clinic Registration" />

        <p
            style="
                margin: 0;
                color: var(--text-secondary-color);
                line-height: 1.6;
            "
        >
            New member profiles are added directly by the clinic team at
            reception. Once registered, you can sign in using your phone number
            or email and password.
        </p>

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

        <Link :href="login()" class="link-button link-button--primary">
            Return to Sign In
        </Link>
    </div>
</template>

<style scoped>
.legal-consent-note {
    margin: 0;
    font-size: 0.86rem;
    line-height: 1.55;
    color: #4b615a;
}

.legal-consent-link {
    display: inline;
    padding: 0;
    border: 0;
    background: transparent;
    color: #0f766e;
    font-family: inherit;
    font-size: inherit;
    font-weight: 700;
    text-decoration: underline;
    text-underline-offset: 2px;
    cursor: pointer;
}
</style>
