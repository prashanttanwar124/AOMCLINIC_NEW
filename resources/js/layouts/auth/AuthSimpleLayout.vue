<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { home } from '@/routes';

withDefaults(
    defineProps<{
        title?: string;
        description?: string;
        portal?: 'patient' | 'staff';
    }>(),
    {
        title: '',
        description: '',
        portal: 'patient',
    },
);

const page = usePage();
const clinic = computed(
    () =>
        (page.props.clinic as
            | {
                  name?: string;
                  tagline?: string | null;
                  doctorName?: string | null;
                  logoUrl?: string | null;
                  phone?: string | null;
              }
            | undefined) ?? {},
);

const clinicName = computed(
    () => clinic.value.name || (page.props.name as string) || 'AOM Clinic',
);
const clinicTagline = computed(
    () => clinic.value.tagline || 'Healing Consciously',
);
const clinicLogoUrl = computed(() => clinic.value.logoUrl ?? null);
</script>

<template>
    <div class="auth-page">
        <div class="auth-clean-shell">
            <div
                class="auth-clean-card"
                :class="{ 'auth-clean-card--patient': portal === 'patient' }"
            >
                <div class="auth-topbar">
                    <Link :href="home()" class="auth-brand">
                        <img
                            v-if="clinicLogoUrl"
                            :src="clinicLogoUrl"
                            :alt="clinicName"
                            class="auth-brand__logo"
                        />
                        <span v-else class="auth-brand__mark" aria-hidden="true">
                            <i class="pi pi-heart-fill"></i>
                        </span>
                        <span class="auth-brand__text">
                            <strong class="auth-brand__name">{{
                                clinicName
                            }}</strong>
                            <small
                                v-if="clinicTagline"
                                class="auth-brand__tagline"
                            >
                                {{ clinicTagline }}
                            </small>
                        </span>
                    </Link>
                </div>

                <div class="auth-header-copy">
                    <h1>{{ title }}</h1>
                    <p v-if="description">{{ description }}</p>
                </div>

                <slot />
            </div>
        </div>
    </div>
</template>

<style scoped>
.auth-clean-shell {
    width: min(100%, 27rem);
    margin: 0 auto;
}

.auth-clean-card {
    background: var(--surface-card);
    border: 1px solid var(--surface-border);
    border-radius: 14px;
    box-shadow: 0 12px 32px -8px rgba(15, 23, 42, 0.08);
    padding: 2.25rem;
}

@media (max-width: 480px) {
    .auth-clean-card {
        padding: 1.5rem;
    }
}

.auth-topbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding-bottom: 1.25rem;
    margin-bottom: 1.5rem;
    border-bottom: 1px solid var(--surface-border);
}

.auth-brand {
    display: inline-flex;
    align-items: center;
    gap: 0.75rem;
    text-decoration: none;
    min-width: 0;
}

.auth-brand__logo {
    width: 2.75rem;
    height: 2.75rem;
    border-radius: 12px;
    object-fit: cover;
    border: 1px solid var(--surface-border);
    background: #ffffff;
    flex-shrink: 0;
}

.auth-brand__mark {
    width: 2.6rem;
    height: 2.6rem;
    border-radius: 12px;
    background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%);
    color: #ffffff;
    display: grid;
    place-items: center;
    font-size: 1.08rem;
    box-shadow: 0 4px 10px rgba(15, 118, 110, 0.22);
    flex-shrink: 0;
}

.auth-brand__text {
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
    line-height: 1.2;
    min-width: 0;
}

.auth-brand__name {
    font-size: 1.25rem;
    font-weight: 800;
    color: var(--text-color);
    letter-spacing: -0.02em;
}

.auth-brand__tagline {
    font-size: 0.92rem;
    font-weight: 600;
    color: #0f766e;
}

.auth-header-copy {
    margin-bottom: 1.5rem;
}

.auth-header-copy h1 {
    margin: 0;
    font-size: 1.45rem;
    font-weight: 800;
    letter-spacing: -0.02em;
    color: var(--text-color);
    line-height: 1.25;
}

.auth-header-copy p {
    margin: 0.35rem 0 0;
    font-size: 0.88rem;
    color: var(--text-secondary-color);
    line-height: 1.45;
}

.auth-clean-card--patient .auth-brand__name {
    font-size: 1.32rem;
    color: #13221e;
}

.auth-clean-card--patient .auth-brand__tagline {
    font-size: 0.98rem;
    font-weight: 700;
    color: #0f766e;
}

.auth-clean-card--patient .auth-header-copy h1 {
    font-size: 1.65rem;
    color: #13221e;
}

.auth-clean-card--patient .auth-header-copy p {
    font-size: 1rem;
    color: #435751;
}
</style>
