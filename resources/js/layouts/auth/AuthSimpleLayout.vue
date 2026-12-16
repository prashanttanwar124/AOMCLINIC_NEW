<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import ClinicBlessingCard from '@/components/ClinicBlessingCard.vue';
import ClinicConnectCredit from '@/components/ClinicConnectCredit.vue';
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

const logoImgRef = ref<HTMLImageElement | null>(null);
const isWideLogo = ref(false);

function detectLogoAspect(img: HTMLImageElement | null): void {
    if (!img || !img.naturalHeight) {
        return;
    }

    isWideLogo.value = img.naturalWidth / img.naturalHeight >= 2;
}

function handleLogoLoad(event: Event): void {
    detectLogoAspect(event.target as HTMLImageElement | null);
}

onMounted(() => {
    if (logoImgRef.value?.complete) {
        detectLogoAspect(logoImgRef.value);
    }
});

watch(clinicLogoUrl, () => {
    isWideLogo.value = false;
});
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
                    <div class="auth-clinic-topbar">
                        <Link :href="home()" class="auth-clinic-brand">
                            <img
                                v-if="clinicLogoUrl"
                                ref="logoImgRef"
                                :src="clinicLogoUrl"
                                :alt="clinicName"
                                class="auth-clinic-brand__logo"
                                :class="{ 'is-wide': isWideLogo }"
                                @load="handleLogoLoad"
                            />
                            <span
                                v-else
                                class="auth-clinic-brand__mark"
                                aria-hidden="true"
                            >
                                <i class="pi pi-heart-fill"></i>
                            </span>
                            <span
                                v-if="!clinicLogoUrl || !isWideLogo"
                                class="auth-clinic-brand__text"
                            >
                                <strong class="auth-clinic-brand__name">{{
                                    clinicName
                                }}</strong>
                                <small
                                    v-if="clinicTagline"
                                    class="auth-clinic-brand__tagline"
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
                <div class="auth-clinic-topbar">
                    <Link :href="home()" class="auth-clinic-brand">
                        <img
                            v-if="clinicLogoUrl"
                            ref="logoImgRef"
                            :src="clinicLogoUrl"
                            :alt="clinicName"
                            class="auth-clinic-brand__logo"
                            :class="{ 'is-wide': isWideLogo }"
                            @load="handleLogoLoad"
                        />
                        <span
                            v-else
                            class="auth-clinic-brand__mark"
                            aria-hidden="true"
                        >
                            <i class="pi pi-heart-fill"></i>
                        </span>
                        <span
                            v-if="!clinicLogoUrl || !isWideLogo"
                            class="auth-clinic-brand__text"
                        >
                            <strong class="auth-clinic-brand__name">{{
                                clinicName
                            }}</strong>
                            <small
                                v-if="clinicTagline"
                                class="auth-clinic-brand__tagline"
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

            <div class="auth-credit-row">
                <ClinicConnectCredit />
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
    grid-template-columns: minmax(0, 1.02fr) minmax(0, 1fr);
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
    padding: 2.15rem 2.35rem;
    display: flex;
    flex-direction: column;
    justify-content: center;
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
        padding: 1.6rem 1.5rem;
    }

    .auth-mobile-blessing {
        display: flex;
        margin-bottom: 1.2rem;
    }
}

.auth-clean-card {
    background: var(--surface-card);
    border: 1px solid var(--surface-border);
    border-radius: 14px;
    box-shadow: 0 12px 32px -8px rgba(15, 23, 42, 0.08);
    padding: 2.15rem;
}

@media (max-width: 480px) {
    .auth-clean-card {
        padding: 1.5rem;
    }
}

.auth-clinic-topbar {
    display: flex;
    align-items: center;
    justify-content: flex-start;
    padding-bottom: 1.15rem;
    margin-bottom: 1.35rem;
    border-bottom: 1px solid var(--surface-border);
}

.auth-clinic-brand {
    display: inline-flex;
    flex-direction: row;
    align-items: center;
    justify-content: flex-start;
    gap: 0.75rem;
    margin: 0;
    text-decoration: none;
    text-align: left;
    min-width: 0;
}

.auth-clinic-brand__logo {
    display: block;
    width: 2.85rem;
    height: 2.85rem;
    padding: 0.22rem;
    border-radius: 12px;
    object-fit: contain;
    border: 1px solid var(--surface-border);
    background: #ffffff;
    flex-shrink: 0;
}

.auth-clinic-brand__logo.is-wide {
    width: auto;
    height: 3.15rem;
    max-width: min(100%, 15.5rem);
    padding: 0;
    border: none;
    border-radius: 0;
    background: transparent;
}

.auth-clinic-brand__mark {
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

.auth-clinic-brand__text {
    display: flex;
    flex-direction: column;
    gap: 0.12rem;
    line-height: 1.2;
    min-width: 0;
}

.auth-clinic-brand__name {
    font-size: 1.22rem;
    font-weight: 800;
    color: var(--text-color);
    letter-spacing: -0.02em;
}

.auth-clinic-brand__tagline {
    font-size: 0.88rem;
    font-weight: 600;
    color: #0f766e;
}

.auth-header-copy {
    margin-bottom: 1.3rem;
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

.auth-clean-card--patient .auth-clinic-brand__name {
    font-size: 1.28rem;
    color: #13221e;
}

.auth-clean-card--patient .auth-clinic-brand__tagline {
    font-size: 0.92rem;
    font-weight: 700;
    color: #0f766e;
}

.auth-clean-card--patient .auth-header-copy h1 {
    font-size: 1.6rem;
    color: #13221e;
}

.auth-clean-card--patient .auth-header-copy p {
    font-size: 0.95rem;
    color: #435751;
}

.auth-credit-row {
    margin-top: 1rem;
    text-align: center;
}
</style>
