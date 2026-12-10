<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ClinicBlessingCard from '@/components/ClinicBlessingCard.vue';
import { home } from '@/routes';

withDefaults(
    defineProps<{
        title?: string;
        description?: string;
        portal?: 'patient' | 'staff';
        showBlessing?: boolean;
    }>(),
    {
        title: '',
        description: '',
        portal: 'patient',
        showBlessing: false,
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
const isCompactLogo = ref(false);

function handleLogoLoad(event: Event): void {
    const img = event.target as HTMLImageElement | null;

    if (!img || !img.naturalHeight) {
        return;
    }

    isCompactLogo.value = img.naturalWidth / img.naturalHeight <= 1.5;
}
</script>

<template>
    <div
        class="auth-page"
        :class="{
            'auth-page--patient': portal === 'patient',
        }"
    >
        <div
            class="auth-clean-shell"
            :class="{
                'auth-clean-shell--split': showBlessing,
            }"
        >
            <!-- Split Showcase Card (Patient Login) -->
            <div v-if="showBlessing" class="auth-split-card">
                <aside class="auth-split-card__showcase">
                    <ClinicBlessingCard variant="showcase">
                        <template #top>
                            <div class="auth-showcase-brand-wrap">
                                <Link
                                    :href="home()"
                                    class="auth-showcase-brand"
                                    :class="{
                                        'auth-showcase-brand--logo':
                                            clinicLogoUrl && !isCompactLogo,
                                    }"
                                >
                                    <img
                                        v-if="clinicLogoUrl"
                                        :src="clinicLogoUrl"
                                        :alt="clinicName"
                                        class="auth-showcase-brand__logo"
                                        :class="{
                                            'is-square': isCompactLogo,
                                        }"
                                        @load="handleLogoLoad"
                                    />
                                    <span
                                        v-else
                                        class="auth-showcase-brand__mark"
                                        aria-hidden="true"
                                    >
                                        <i class="pi pi-heart-fill"></i>
                                    </span>
                                    <span
                                        v-if="!clinicLogoUrl || isCompactLogo"
                                        class="auth-showcase-brand__text"
                                    >
                                        <strong>{{ clinicName }}</strong>
                                        <small v-if="clinicTagline">{{
                                            clinicTagline
                                        }}</small>
                                    </span>
                                </Link>
                                <span
                                    v-if="
                                        clinicLogoUrl &&
                                        !isCompactLogo &&
                                        clinicTagline
                                    "
                                    class="auth-showcase-tagline"
                                >
                                    {{ clinicTagline }}
                                </span>
                            </div>
                        </template>

                        <template #bottom>
                            <div class="auth-showcase-pills">
                                <span>
                                    <i class="pi pi-calendar-plus"></i>
                                    Book Tokens
                                </span>
                                <span>
                                    <i class="pi pi-bolt"></i>
                                    Live Queue
                                </span>
                                <span>
                                    <i class="pi pi-box"></i>
                                    Medicines
                                </span>
                            </div>
                        </template>
                    </ClinicBlessingCard>
                </aside>

                <div class="auth-split-card__form auth-clean-card--patient">
                    <div class="auth-topbar auth-topbar--mobile-only">
                        <Link :href="home()" class="auth-brand">
                            <img
                                v-if="clinicLogoUrl"
                                :src="clinicLogoUrl"
                                :alt="clinicName"
                                class="auth-brand__logo"
                                :class="{ 'is-square': isCompactLogo }"
                                @load="handleLogoLoad"
                            />
                            <span
                                v-else
                                class="auth-brand__mark"
                                aria-hidden="true"
                            >
                                <i class="pi pi-heart-fill"></i>
                            </span>
                            <span
                                v-if="!clinicLogoUrl || isCompactLogo"
                                class="auth-brand__text"
                            >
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

                    <ClinicBlessingCard
                        variant="compact"
                        class="auth-mobile-blessing"
                    />

                    <div class="auth-header-copy">
                        <h1>{{ title }}</h1>
                        <p v-if="description">{{ description }}</p>
                    </div>

                    <slot />
                </div>
            </div>

            <!-- Standard Single Card (Staff Login, Forgot Password, etc.) -->
            <div
                v-else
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
                            :class="{ 'is-square': isCompactLogo }"
                            @load="handleLogoLoad"
                        />
                        <span
                            v-else
                            class="auth-brand__mark"
                            aria-hidden="true"
                        >
                            <i class="pi pi-heart-fill"></i>
                        </span>
                        <span
                            v-if="!clinicLogoUrl || isCompactLogo"
                            class="auth-brand__text"
                        >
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
.auth-page--patient {
    background: linear-gradient(180deg, #fafaf7 0%, #eff6f2 100%);
}

.auth-clean-shell {
    width: min(100%, 27rem);
    margin: 0 auto;
}

.auth-clean-shell--split {
    width: min(100%, 58rem);
}

.auth-split-card {
    display: grid;
    grid-template-columns: minmax(0, 1.05fr) minmax(0, 1fr);
    background: #ffffff;
    border: 1px solid #dce8e2;
    border-radius: 22px;
    box-shadow: 0 20px 44px -18px rgba(15, 45, 38, 0.16);
    overflow: hidden;
}

.auth-split-card__showcase {
    display: flex;
    min-height: 36rem;
}

.auth-split-card__form {
    padding: 2.35rem 2.4rem;
    display: flex;
    flex-direction: column;
    justify-content: center;
}

.auth-showcase-brand-wrap {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.45rem;
}

.auth-showcase-brand {
    display: inline-flex;
    align-items: center;
    gap: 0.72rem;
    padding: 0.45rem 0.78rem 0.45rem 0.48rem;
    border-radius: 14px;
    background: rgba(8, 48, 44, 0.36);
    border: 1px solid rgba(255, 255, 255, 0.2);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    text-decoration: none;
    color: #ffffff;
    text-align: left;
    transition:
        background-color 0.16s ease,
        transform 0.16s ease;
}

.auth-showcase-brand:hover {
    background: rgba(8, 48, 44, 0.52);
}

.auth-showcase-brand--logo {
    padding: 0.6rem 1.15rem;
    background: rgba(255, 255, 255, 0.96);
    border: 1px solid rgba(255, 255, 255, 0.9);
    box-shadow: 0 10px 26px -10px rgba(4, 32, 30, 0.5);
}

.auth-showcase-brand--logo:hover {
    background: #ffffff;
    transform: translateY(-1px);
}

.auth-showcase-brand__logo {
    display: block;
    height: 2.85rem;
    width: auto;
    max-width: 14.5rem;
    object-fit: contain;
    flex-shrink: 0;
}

.auth-showcase-brand__logo.is-square {
    width: 2.6rem;
    height: 2.6rem;
    padding: 0.2rem;
    border-radius: 10px;
    background: #ffffff;
}

.auth-showcase-tagline {
    font-size: 0.78rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    color: #d1fae5;
    text-shadow: 0 1px 4px rgba(4, 34, 31, 0.45);
}

.auth-showcase-brand__mark {
    width: 2.45rem;
    height: 2.45rem;
    border-radius: 10px;
    background: rgba(255, 255, 255, 0.18);
    border: 1px solid rgba(255, 255, 255, 0.3);
    color: #ffffff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1rem;
    flex-shrink: 0;
}

.auth-showcase-brand__text {
    display: flex;
    flex-direction: column;
    gap: 0.08rem;
    line-height: 1.2;
}

.auth-showcase-brand__text strong {
    font-size: 1rem;
    font-weight: 800;
    color: #ffffff;
    letter-spacing: -0.01em;
}

.auth-showcase-brand__text small {
    font-size: 0.78rem;
    font-weight: 600;
    color: #ccfbf1;
}

.auth-showcase-pills {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.48rem;
    flex-wrap: wrap;
}

.auth-showcase-pills span {
    display: inline-flex;
    align-items: center;
    gap: 0.36rem;
    padding: 0.36rem 0.72rem;
    border-radius: 999px;
    background: rgba(7, 44, 40, 0.42);
    border: 1px solid rgba(246, 224, 168, 0.26);
    color: #f0fdfa;
    font-size: 0.76rem;
    font-weight: 700;
}

.auth-showcase-pills i {
    font-size: 0.75rem;
    color: #f6e0a8;
}

.auth-topbar--mobile-only,
.auth-mobile-blessing {
    display: none;
}

@media (max-width: 860px) {
    .auth-clean-shell--split {
        width: min(100%, 28.5rem);
    }

    .auth-split-card {
        grid-template-columns: 1fr;
        border-radius: 18px;
    }

    .auth-split-card__showcase {
        display: none;
    }

    .auth-split-card__form {
        padding: 1.65rem 1.5rem;
    }

    .auth-topbar--mobile-only {
        display: flex;
        margin-bottom: 1.1rem;
        padding-bottom: 1rem;
    }

    .auth-mobile-blessing {
        display: flex;
        margin-bottom: 1.25rem;
    }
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
    display: block;
    height: 3.1rem;
    width: auto;
    max-width: min(100%, 15.5rem);
    object-fit: contain;
    flex-shrink: 0;
}

.auth-brand__logo.is-square {
    width: 2.85rem;
    height: 2.85rem;
    padding: 0.2rem;
    border-radius: 12px;
    border: 1px solid var(--surface-border);
    background: #ffffff;
}

.auth-brand__mark {
    width: 2.6rem;
    height: 2.6rem;
    border-radius: 12px;
    background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%);
    color: #ffffff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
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
    margin-bottom: 1.35rem;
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
    font-size: 0.96rem;
    color: #435751;
}
</style>
