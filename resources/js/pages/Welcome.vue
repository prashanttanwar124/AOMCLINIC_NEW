<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import ClinicBlessingCard from '@/components/ClinicBlessingCard.vue';
import ClinicConnectCredit from '@/components/ClinicConnectCredit.vue';
import {
    privacy as privacyRoute,
    terms as termsRoute,
} from '@/routes/legal';
import {
    dashboard as patientDashboard,
    liveStatus as patientLiveStatus,
    login as patientLogin,
} from '@/routes/patient';
import {
    create as patientAppointmentsCreate,
    index as patientAppointmentsIndex,
} from '@/routes/patient/appointments';
import { index as patientMedicinesIndex } from '@/routes/patient/medicines';
import { request as patientForgotPassword } from '@/routes/patient/password';

type ClinicInfo = {
    name: string;
    tagline?: string | null;
    doctorName?: string | null;
    doctorTitle?: string | null;
    doctorQualifications?: string | null;
    address?: string | null;
    phone?: string | null;
    email?: string | null;
    logoUrl?: string | null;
};

type ScheduleInfo = {
    bookingEnabled: boolean;
    morningOpening: string;
    morningClosing: string;
    eveningOpening: string;
    eveningClosing: string;
    noticeEnabled: boolean;
    noticeText?: string | null;
};

const props = withDefaults(
    defineProps<{
        clinic?: ClinicInfo;
        schedule?: ScheduleInfo;
    }>(),
    {
        clinic: () => ({
            name: 'AOM Homeopathic Clinic',
            tagline: 'Healing Consciously',
            doctorName: null,
            doctorTitle: null,
            doctorQualifications: null,
            address: null,
            phone: null,
            email: null,
            logoUrl: null,
        }),
        schedule: () => ({
            bookingEnabled: true,
            morningOpening: '09:30',
            morningClosing: '13:30',
            eveningOpening: '17:00',
            eveningClosing: '20:30',
            noticeEnabled: false,
            noticeText: null,
        }),
    },
);

const page = usePage();
const isPatientAuthenticated = computed(() => Boolean(page.props.auth.patient));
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

watch(
    () => props.clinic.logoUrl,
    () => {
        isWideLogo.value = false;
    },
);

const doctorSubtitle = computed(() =>
    [props.clinic.doctorQualifications, props.clinic.doctorTitle]
        .filter(Boolean)
        .join(' · '),
);

const phoneHref = computed(() => {
    const raw = props.clinic.phone?.trim();

    if (!raw) {
        return null;
    }

    return `tel:${raw.replace(/[^+\d]/g, '') || raw}`;
});

const patientActions = computed(() => [
    {
        title: 'Book Appointment',
        subtitle: 'Morning or evening tokens for self & family',
        icon: 'pi pi-calendar-plus',
        tone: 'teal',
        href: patientAppointmentsCreate(),
    },
    {
        title: 'Book & Track Medicine',
        subtitle: 'Request refills & follow dispatch status',
        icon: 'pi pi-box',
        tone: 'emerald',
        href: patientMedicinesIndex(),
    },
    {
        title: 'Live Queue Status',
        subtitle: 'See the running token number in real time',
        icon: 'pi pi-bolt',
        tone: 'amber',
        href: patientLiveStatus(),
    },
    {
        title: 'My Appointments & History',
        subtitle: 'Upcoming tokens & past prescriptions',
        icon: 'pi pi-history',
        tone: 'sky',
        href: patientAppointmentsIndex(),
    },
]);

const onboardingSteps = [
    {
        step: '1',
        title: 'Register at Reception',
        text: 'Share your mobile number and details during your first clinic visit.',
    },
    {
        step: '2',
        title: 'Sign In Anytime',
        text: 'Use your phone number or email—forgot password resets easily via SMS OTP.',
    },
    {
        step: '3',
        title: 'Book & Arrive on Time',
        text: 'Reserve tokens online, track the live queue from home, and request refills.',
    },
];

function formatTime(timeStr?: string | null): string {
    if (!timeStr) {
        return '';
    }

    const [hStr, mStr] = timeStr.split(':');
    const hours = Number(hStr);
    const minutes = Number(mStr ?? 0);

    if (Number.isNaN(hours)) {
        return timeStr;
    }

    const period = hours >= 12 ? 'PM' : 'AM';
    const hour12 = hours % 12 || 12;

    return `${hour12}:${minutes.toString().padStart(2, '0')} ${period}`;
}
</script>

<template>
    <div class="home-page">
        <Head
            :title="
                props.clinic.tagline
                    ? `${props.clinic.name} · ${props.clinic.tagline}`
                    : props.clinic.name
            "
        />

        <!-- Clean Frosted Topbar -->
        <header class="home-header">
            <div class="home-header__inner">
                <div class="home-brand">
                    <img
                        v-if="props.clinic.logoUrl"
                        ref="logoImgRef"
                        :src="props.clinic.logoUrl"
                        :alt="props.clinic.name"
                        class="home-brand__logo"
                        :class="{ 'is-wide': isWideLogo }"
                        @load="handleLogoLoad"
                    />
                    <span v-else class="home-brand__mark" aria-hidden="true">
                        <i class="pi pi-heart-fill"></i>
                    </span>
                    <div
                        v-if="!props.clinic.logoUrl || !isWideLogo"
                        class="home-brand__copy"
                    >
                        <strong class="home-brand__name">{{
                            props.clinic.name
                        }}</strong>
                        <span
                            v-if="
                                props.clinic.tagline || props.clinic.doctorName
                            "
                            class="home-brand__sub"
                        >
                            {{
                                props.clinic.tagline || props.clinic.doctorName
                            }}
                        </span>
                    </div>
                </div>

                <nav class="home-header__nav" aria-label="Patient navigation">
                    <a
                        v-if="phoneHref && props.clinic.phone"
                        :href="phoneHref"
                        class="home-phone-link"
                        :title="`Call ${props.clinic.phone}`"
                    >
                        <i class="pi pi-phone"></i>
                        <span>{{ props.clinic.phone }}</span>
                    </a>

                    <Link
                        :href="
                            isPatientAuthenticated
                                ? patientDashboard()
                                : patientLogin()
                        "
                        class="home-login-btn"
                        data-test="welcome-patient-cta"
                    >
                        <i
                            :class="
                                isPatientAuthenticated
                                    ? 'pi pi-user'
                                    : 'pi pi-sign-in'
                            "
                        ></i>
                        <span>{{
                            isPatientAuthenticated
                                ? 'My Care Space'
                                : 'Sign In'
                        }}</span>
                    </Link>
                </nav>
            </div>
        </header>

        <main class="home-container">
            <!-- Active Clinic Notice -->
            <div
                v-if="props.schedule.noticeEnabled && props.schedule.noticeText"
                class="home-notice"
                role="status"
            >
                <span class="home-notice__icon" aria-hidden="true">
                    <i class="pi pi-megaphone"></i>
                </span>
                <p>{{ props.schedule.noticeText }}</p>
            </div>

            <!-- Airy Editorial Hero + Standalone Blessing Artwork -->
            <section class="home-hero">
                <div class="home-hero__copy">
                    <div class="home-hero__meta">
                        <span
                            class="home-status-badge"
                            :class="{
                                'is-paused': !props.schedule.bookingEnabled,
                            }"
                        >
                            <span class="home-status-badge__dot"></span>
                            {{
                                props.schedule.bookingEnabled
                                    ? 'Online Booking Open'
                                    : 'Online Booking Paused'
                            }}
                        </span>

                        <span
                            v-if="props.clinic.tagline"
                            class="home-tagline-chip"
                        >
                            {{ props.clinic.tagline }}
                        </span>
                    </div>

                    <h1 class="home-hero__title">
                        Gentle, thoughtful
                        <span>homeopathic care</span> for you &amp; your family.
                    </h1>

                    <p class="home-hero__lead">
                        Book morning or evening consultation tokens, watch the
                        live clinic queue from home, and request repeat
                        medicines—all in one calm care space.
                    </p>

                    <div class="home-hero__actions">
                        <Link
                            :href="
                                isPatientAuthenticated
                                    ? patientDashboard()
                                    : patientLogin()
                            "
                            class="home-btn home-btn--primary"
                        >
                            <span>{{
                                isPatientAuthenticated
                                    ? 'Open My Care Space'
                                    : 'Sign In to Care Space'
                            }}</span>
                            <i class="pi pi-arrow-right"></i>
                        </Link>

                        <Link
                            :href="
                                props.schedule.bookingEnabled
                                    ? patientAppointmentsCreate()
                                    : patientLiveStatus()
                            "
                            class="home-btn home-btn--secondary"
                        >
                            <i
                                :class="
                                    props.schedule.bookingEnabled
                                        ? 'pi pi-calendar-plus'
                                        : 'pi pi-bolt'
                                "
                            ></i>
                            <span>{{
                                props.schedule.bookingEnabled
                                    ? 'Book an Appointment'
                                    : 'Check Live Queue'
                            }}</span>
                        </Link>
                    </div>

                    <p
                        v-if="!isPatientAuthenticated"
                        class="home-hero__helper"
                    >
                        Trouble signing in?
                        <Link :href="patientForgotPassword()">
                            Reset password via SMS OTP
                        </Link>
                    </p>
                </div>

                <div class="home-hero__visual">
                    <ClinicBlessingCard
                        variant="hero"
                        class="home-hero__artwork"
                    />
                </div>
            </section>

            <!-- 4 Quick Care Services (4-Col Desktop / Clean Tap List Mobile) -->
            <section class="home-section" aria-label="Care services">
                <div class="home-section__head">
                    <h2>Care Services</h2>
                    <p>
                        Direct links to your appointments, live queue &amp;
                        medicines
                    </p>
                </div>

                <div class="home-actions-grid">
                    <Link
                        v-for="item in patientActions"
                        :key="item.title"
                        :href="item.href"
                        class="home-action-card"
                    >
                        <span
                            class="home-action-card__icon"
                            :class="`is-${item.tone}`"
                        >
                            <i :class="item.icon"></i>
                        </span>

                        <div class="home-action-card__text">
                            <strong>{{ item.title }}</strong>
                            <span>{{ item.subtitle }}</span>
                        </div>

                        <i
                            class="pi pi-chevron-right home-action-card__arrow"
                        ></i>
                    </Link>
                </div>
            </section>

            <!-- Unified Clinic Info + New Patient Guide (Single Balanced Band) -->
            <section class="home-info-band" aria-label="Clinic hours and info">
                <!-- Left: Doctor, Consultation Hours & Contact in ONE Card -->
                <article class="home-card home-clinic-card">
                    <div class="home-clinic-card__top">
                        <div
                            v-if="props.clinic.doctorName"
                            class="home-doctor-row"
                        >
                            <span class="home-doctor-row__avatar">
                                <i class="pi pi-user"></i>
                            </span>
                            <div>
                                <small>Consulting Physician</small>
                                <h2>{{ props.clinic.doctorName }}</h2>
                                <p v-if="doctorSubtitle">
                                    {{ doctorSubtitle }}
                                </p>
                            </div>
                        </div>
                        <div v-else class="home-doctor-row">
                            <span class="home-doctor-row__avatar">
                                <i class="pi pi-clock"></i>
                            </span>
                            <div>
                                <small>Clinic Schedule</small>
                                <h2>Consultation Hours &amp; Contact</h2>
                            </div>
                        </div>
                    </div>

                    <!-- Morning & Evening Sessions Side-by-Side -->
                    <div class="home-sessions-grid">
                        <div class="home-session-tile">
                            <span class="home-session-tile__icon is-morning">
                                <i class="pi pi-sun"></i>
                            </span>
                            <div class="home-session-tile__copy">
                                <small>Morning Session</small>
                                <strong>
                                    {{
                                        formatTime(
                                            props.schedule.morningOpening,
                                        )
                                    }}
                                    –
                                    {{
                                        formatTime(
                                            props.schedule.morningClosing,
                                        )
                                    }}
                                </strong>
                            </div>
                        </div>

                        <div class="home-session-tile">
                            <span class="home-session-tile__icon is-evening">
                                <i class="pi pi-moon"></i>
                            </span>
                            <div class="home-session-tile__copy">
                                <small>Evening Session</small>
                                <strong>
                                    {{
                                        formatTime(
                                            props.schedule.eveningOpening,
                                        )
                                    }}
                                    –
                                    {{
                                        formatTime(
                                            props.schedule.eveningClosing,
                                        )
                                    }}
                                </strong>
                            </div>
                        </div>
                    </div>

                    <!-- Address, Phone & Email -->
                    <div
                        v-if="
                            props.clinic.address ||
                            props.clinic.phone ||
                            props.clinic.email
                        "
                        class="home-contact-grid"
                    >
                        <div
                            v-if="props.clinic.address"
                            class="home-contact-item home-contact-item--full"
                        >
                            <i class="pi pi-map-marker"></i>
                            <div>
                                <small>Clinic Address</small>
                                <span>{{ props.clinic.address }}</span>
                            </div>
                        </div>

                        <a
                            v-if="phoneHref && props.clinic.phone"
                            :href="phoneHref"
                            class="home-contact-item home-contact-item--link"
                        >
                            <i class="pi pi-phone"></i>
                            <div>
                                <small>Reception Desk</small>
                                <span>{{ props.clinic.phone }}</span>
                            </div>
                        </a>

                        <a
                            v-if="props.clinic.email"
                            :href="`mailto:${props.clinic.email}`"
                            class="home-contact-item home-contact-item--link"
                        >
                            <i class="pi pi-envelope"></i>
                            <div>
                                <small>Email</small>
                                <span>{{ props.clinic.email }}</span>
                            </div>
                        </a>
                    </div>
                </article>

                <!-- Right: Calm First-Visit 3-Step Guide -->
                <aside class="home-card home-guide-card">
                    <div class="home-guide-card__head">
                        <span class="home-eyebrow">First Visit</span>
                        <h2>How It Works</h2>
                    </div>

                    <ol class="home-steps-list">
                        <li
                            v-for="item in onboardingSteps"
                            :key="item.step"
                            class="home-step-row"
                        >
                            <span class="home-step-row__num">{{
                                item.step
                            }}</span>
                            <div>
                                <strong>{{ item.title }}</strong>
                                <p>{{ item.text }}</p>
                            </div>
                        </li>
                    </ol>

                    <div class="home-guide-card__note">
                        <i class="pi pi-info-circle"></i>
                        <span>
                            New clinic accounts are created at our reception
                            desk to keep your health records accurate.
                        </span>
                    </div>
                </aside>
            </section>
        </main>

        <!-- Minimal Patient Footer -->
        <footer class="home-footer">
            <div class="home-footer__inner">
                <p class="home-footer__copy">
                    <strong
                        >&copy; {{ new Date().getFullYear() }}
                        {{ props.clinic.name }}</strong
                    >
                    <span v-if="props.clinic.tagline">
                        · {{ props.clinic.tagline }}
                    </span>
                </p>

                <nav class="home-footer__links" aria-label="Footer links">
                    <Link
                        :href="
                            isPatientAuthenticated
                                ? patientDashboard()
                                : patientLogin()
                        "
                    >
                        {{
                            isPatientAuthenticated
                                ? 'My Care Space'
                                : 'Sign In'
                        }}
                    </Link>
                    <span aria-hidden="true">·</span>
                    <Link :href="termsRoute()">Terms &amp; Conditions</Link>
                    <span aria-hidden="true">·</span>
                    <Link :href="privacyRoute()">Privacy Policy</Link>
                </nav>
            </div>
            <div class="home-footer__credit">
                <ClinicConnectCredit />
            </div>
        </footer>
    </div>
</template>

<style scoped>
.home-page {
    --h-canvas: #fafaf7;
    --h-canvas-soft: #f2f7f4;
    --h-surface: #ffffff;
    --h-border: #dfe9e3;
    --h-ink: #10241f;
    --h-muted: #4b615b;
    --h-teal: #0f766e;
    --h-teal-dark: #115e59;
    --h-teal-soft: #e6f4f0;
    min-height: 100vh;
    background:
        radial-gradient(
            circle at 86% 6%,
            rgba(20, 184, 166, 0.08),
            transparent 34%
        ),
        linear-gradient(180deg, var(--h-canvas) 0%, var(--h-canvas-soft) 100%);
    color: var(--h-ink);
    display: flex;
    flex-direction: column;
    overflow-x: clip;
}

/* Header */
.home-header {
    position: sticky;
    top: 0;
    z-index: 40;
    background: rgba(255, 255, 255, 0.9);
    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);
    border-bottom: 1px solid var(--h-border);
}

.home-header__inner {
    width: min(100%, 72rem);
    margin: 0 auto;
    padding: 0.72rem 1.25rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
}

.home-brand {
    display: inline-flex;
    align-items: center;
    gap: 0.72rem;
    min-width: 0;
}

.home-brand__logo {
    display: block;
    width: 2.55rem;
    height: 2.55rem;
    padding: 0.18rem;
    border-radius: 11px;
    border: 1px solid var(--h-border);
    background: #ffffff;
    object-fit: contain;
    flex-shrink: 0;
}

.home-brand__logo.is-wide {
    width: auto;
    height: 3rem;
    max-width: 14rem;
    padding: 0;
    border: none;
    border-radius: 0;
    background: transparent;
}

.home-brand__mark {
    width: 2.5rem;
    height: 2.5rem;
    border-radius: 11px;
    background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%);
    color: #ffffff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1rem;
    flex-shrink: 0;
}

.home-brand__copy {
    display: flex;
    flex-direction: column;
    gap: 0.05rem;
    min-width: 0;
}

.home-brand__name {
    font-size: 1.06rem;
    font-weight: 800;
    letter-spacing: -0.02em;
    color: var(--h-ink);
    line-height: 1.2;
}

.home-brand__sub {
    font-size: 0.8rem;
    font-weight: 600;
    color: var(--h-teal);
    line-height: 1.2;
}

.home-header__nav {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    flex-shrink: 0;
}

.home-phone-link {
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    padding: 0.5rem 0.85rem;
    border-radius: 999px;
    background: var(--h-canvas-soft);
    border: 1px solid var(--h-border);
    color: var(--h-ink);
    font-size: 0.84rem;
    font-weight: 700;
    text-decoration: none;
    transition: all 0.16s ease;
}

.home-phone-link i {
    color: var(--h-teal);
    font-size: 0.82rem;
}

.home-phone-link:hover {
    border-color: #9dd0c4;
    background: var(--h-teal-soft);
}

.home-login-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.54rem 1.05rem;
    border-radius: 999px;
    background: var(--h-teal);
    color: #ffffff;
    font-size: 0.86rem;
    font-weight: 700;
    text-decoration: none;
    box-shadow: 0 4px 12px rgba(15, 118, 110, 0.22);
    transition:
        background-color 0.16s ease,
        transform 0.16s ease;
}

.home-login-btn:hover {
    background: var(--h-teal-dark);
    transform: translateY(-1px);
}

/* Main Container */
.home-container {
    width: min(100%, 72rem);
    margin: 0 auto;
    padding: 2rem 1.25rem 3.25rem;
    display: flex;
    flex-direction: column;
    gap: 2.35rem;
    flex: 1;
}

/* Notice Banner */
.home-notice {
    display: flex;
    align-items: center;
    gap: 0.8rem;
    padding: 0.85rem 1.1rem;
    border-radius: 14px;
    background: #fffbeb;
    border: 1px solid #fcd34d;
    color: #92400e;
}

.home-notice__icon {
    width: 2rem;
    height: 2rem;
    border-radius: 9px;
    background: rgba(217, 119, 6, 0.15);
    color: #b45309;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.home-notice p {
    margin: 0;
    font-size: 0.9rem;
    font-weight: 600;
    line-height: 1.48;
}

/* Editorial Split Hero */
.home-hero {
    display: grid;
    grid-template-columns: minmax(0, 1.15fr) minmax(20rem, 0.95fr);
    gap: 2.25rem;
    align-items: center;
    padding: 0.35rem 0;
}

.home-hero__copy {
    display: flex;
    flex-direction: column;
    gap: 1.15rem;
    min-width: 0;
}

.home-hero__meta {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    flex-wrap: wrap;
}

.home-status-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.34rem 0.78rem;
    border-radius: 999px;
    background: #e6f6ef;
    border: 1px solid #bce4d3;
    color: #0f685f;
    font-size: 0.78rem;
    font-weight: 700;
}

.home-status-badge__dot {
    width: 0.46rem;
    height: 0.46rem;
    border-radius: 50%;
    background: #10b981;
    box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.22);
}

.home-status-badge.is-paused {
    background: #fef3c7;
    border-color: #fde68a;
    color: #92400e;
}

.home-status-badge.is-paused .home-status-badge__dot {
    background: #d97706;
    box-shadow: 0 0 0 3px rgba(217, 119, 6, 0.2);
}

.home-tagline-chip {
    font-size: 0.8rem;
    font-weight: 700;
    color: var(--h-muted);
    padding: 0.32rem 0.65rem;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.8);
    border: 1px solid var(--h-border);
}

.home-hero__title {
    margin: 0;
    font-size: clamp(2rem, 3.6vw, 2.95rem);
    font-weight: 800;
    line-height: 1.12;
    letter-spacing: -0.035em;
    color: var(--h-ink);
}

.home-hero__title span {
    color: var(--h-teal);
}

.home-hero__lead {
    margin: 0;
    font-size: 1.03rem;
    line-height: 1.66;
    color: var(--h-muted);
    max-width: 34rem;
}

.home-hero__actions {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    flex-wrap: wrap;
    margin-top: 0.25rem;
}

.home-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.55rem;
    padding: 0.86rem 1.4rem;
    border-radius: 13px;
    font-size: 0.95rem;
    font-weight: 700;
    text-decoration: none;
    transition:
        transform 0.16s ease,
        background-color 0.16s ease,
        border-color 0.16s ease,
        box-shadow 0.16s ease;
}

.home-btn--primary {
    background: var(--h-teal);
    color: #ffffff;
    box-shadow: 0 10px 22px -8px rgba(15, 118, 110, 0.42);
}

.home-btn--primary:hover {
    background: var(--h-teal-dark);
    transform: translateY(-1px);
}

.home-btn--secondary {
    background: #ffffff;
    color: var(--h-ink);
    border: 1px solid #cdded6;
    box-shadow: 0 2px 8px rgba(15, 45, 38, 0.04);
}

.home-btn--secondary i {
    color: var(--h-teal);
}

.home-btn--secondary:hover {
    border-color: var(--h-teal);
    background: #f5fbf8;
    transform: translateY(-1px);
}

.home-hero__helper {
    margin: 0;
    font-size: 0.86rem;
    color: var(--h-muted);
}

.home-hero__helper a {
    color: var(--h-teal);
    font-weight: 700;
    text-decoration: none;
    margin-left: 0.2rem;
}

.home-hero__helper a:hover {
    text-decoration: underline;
    text-underline-offset: 2px;
}

.home-hero__visual {
    display: flex;
    align-items: stretch;
}

.home-hero__artwork {
    width: 100%;
    min-height: 20rem;
}

/* Section Heading */
.home-section {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.home-section__head {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.home-section__head h2 {
    margin: 0;
    font-size: 1.25rem;
    font-weight: 800;
    letter-spacing: -0.02em;
    color: var(--h-ink);
}

.home-section__head p {
    margin: 0;
    font-size: 0.88rem;
    color: var(--h-muted);
}

/* 4-Column Quick Action Strip */
.home-actions-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 0.95rem;
}

.home-action-card {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.85rem;
    padding: 1.2rem;
    border-radius: 18px;
    background: var(--h-surface);
    border: 1px solid var(--h-border);
    box-shadow: 0 3px 14px rgba(15, 45, 38, 0.035);
    text-decoration: none;
    position: relative;
    transition:
        border-color 0.18s ease,
        transform 0.18s ease,
        box-shadow 0.18s ease;
}

.home-action-card:hover {
    border-color: #79beb0;
    transform: translateY(-2px);
    box-shadow: 0 12px 26px -14px rgba(15, 118, 110, 0.28);
}

.home-action-card__icon {
    width: 2.7rem;
    height: 2.7rem;
    border-radius: 13px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    line-height: 1;
    font-size: 1.12rem;
    flex-shrink: 0;
}

.home-action-card__icon.is-teal {
    background: #e1f5f1;
    color: #0f766e;
}

.home-action-card__icon.is-emerald {
    background: #dcfce7;
    color: #15803d;
}

.home-action-card__icon.is-amber {
    background: #fef3c7;
    color: #b45309;
}

.home-action-card__icon.is-sky {
    background: #e0f2fe;
    color: #0369a1;
}

.home-action-card__text {
    display: flex;
    flex-direction: column;
    gap: 0.28rem;
    min-width: 0;
}

.home-action-card__text strong {
    font-size: 0.98rem;
    font-weight: 800;
    color: var(--h-ink);
    line-height: 1.25;
}

.home-action-card__text span {
    font-size: 0.83rem;
    line-height: 1.45;
    color: var(--h-muted);
}

.home-action-card__arrow {
    position: absolute;
    top: 1.25rem;
    right: 1.15rem;
    font-size: 0.78rem;
    color: #8aa59d;
    transition:
        transform 0.16s ease,
        color 0.16s ease;
}

.home-action-card:hover .home-action-card__arrow {
    transform: translateX(3px);
    color: var(--h-teal);
}

/* Unified Clinic Info + Guide Band */
.home-info-band {
    display: grid;
    grid-template-columns: minmax(0, 1.25fr) minmax(19rem, 0.85fr);
    gap: 1.25rem;
    align-items: stretch;
}

.home-card {
    background: var(--h-surface);
    border: 1px solid var(--h-border);
    border-radius: 22px;
    padding: 1.65rem;
    box-shadow: 0 4px 20px rgba(15, 45, 38, 0.04);
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
}

/* Doctor + Sessions + Contact Card */
.home-clinic-card__top {
    padding-bottom: 1.1rem;
    border-bottom: 1px solid #edf4f0;
}

.home-doctor-row {
    display: flex;
    align-items: center;
    gap: 0.9rem;
}

.home-doctor-row__avatar {
    width: 2.85rem;
    height: 2.85rem;
    border-radius: 13px;
    background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%);
    color: #ffffff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.1rem;
    flex-shrink: 0;
}

.home-doctor-row small {
    display: block;
    font-size: 0.72rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: var(--h-teal);
}

.home-doctor-row h2 {
    margin: 0.12rem 0 0;
    font-size: 1.15rem;
    font-weight: 800;
    color: var(--h-ink);
    letter-spacing: -0.015em;
}

.home-doctor-row p {
    margin: 0.18rem 0 0;
    font-size: 0.84rem;
    color: var(--h-muted);
}

.home-sessions-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.8rem;
}

.home-session-tile {
    display: flex;
    align-items: center;
    gap: 0.78rem;
    padding: 0.9rem 1rem;
    border-radius: 14px;
    background: var(--h-canvas-soft);
    border: 1px solid #e4efe9;
}

.home-session-tile__icon {
    width: 2.35rem;
    height: 2.35rem;
    border-radius: 11px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    line-height: 1;
    font-size: 1rem;
    flex-shrink: 0;
}

.home-session-tile__icon i {
    display: block;
    line-height: 1;
}

.home-session-tile__icon.is-morning {
    background: #fef3c7;
    color: #d97706;
}

.home-session-tile__icon.is-evening {
    background: #e0e7ff;
    color: #4f46e5;
}

.home-session-tile__copy {
    display: flex;
    flex-direction: column;
    gap: 0.12rem;
    min-width: 0;
}

.home-session-tile__copy small {
    font-size: 0.74rem;
    font-weight: 700;
    color: var(--h-muted);
}

.home-session-tile__copy strong {
    font-size: 0.9rem;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
    color: var(--h-ink);
}

.home-contact-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.75rem;
    margin-top: auto;
}

.home-contact-item {
    display: flex;
    align-items: flex-start;
    gap: 0.68rem;
    padding: 0.8rem 0.9rem;
    border-radius: 12px;
    background: #fbfdfb;
    border: 1px solid #e7f0eb;
    text-decoration: none;
    color: inherit;
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease;
}

.home-contact-item--full {
    grid-column: 1 / -1;
}

.home-contact-item--link:hover {
    border-color: #8cc9bc;
    background: #eef8f4;
}

.home-contact-item i {
    color: var(--h-teal);
    font-size: 0.92rem;
    margin-top: 0.18rem;
    flex-shrink: 0;
}

.home-contact-item div {
    display: flex;
    flex-direction: column;
    gap: 0.08rem;
    min-width: 0;
}

.home-contact-item small {
    font-size: 0.7rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--h-muted);
}

.home-contact-item span {
    font-size: 0.87rem;
    font-weight: 700;
    color: var(--h-ink);
    line-height: 1.42;
    word-break: break-word;
}

/* Guide Card */
.home-guide-card {
    background: linear-gradient(180deg, #ffffff 0%, #f5faf7 100%);
}

.home-eyebrow {
    display: inline-block;
    font-size: 0.72rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.07em;
    color: var(--h-teal);
}

.home-guide-card__head h2 {
    margin: 0.15rem 0 0;
    font-size: 1.15rem;
    font-weight: 800;
    color: var(--h-ink);
}

.home-steps-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 0.95rem;
}

.home-step-row {
    display: flex;
    align-items: flex-start;
    gap: 0.78rem;
}

.home-step-row__num {
    width: 1.85rem;
    height: 1.85rem;
    border-radius: 999px;
    background: #e1f5f1;
    color: var(--h-teal-dark);
    font-size: 0.8rem;
    font-weight: 800;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    margin-top: 0.05rem;
}

.home-step-row strong {
    display: block;
    font-size: 0.92rem;
    font-weight: 800;
    color: var(--h-ink);
}

.home-step-row p {
    margin: 0.16rem 0 0;
    font-size: 0.82rem;
    line-height: 1.48;
    color: var(--h-muted);
}

.home-guide-card__note {
    margin-top: auto;
    display: flex;
    align-items: flex-start;
    gap: 0.55rem;
    padding: 0.75rem 0.85rem;
    border-radius: 12px;
    background: #eef7f3;
    border: 1px dashed #c2ddd3;
    font-size: 0.79rem;
    line-height: 1.45;
    color: var(--h-muted);
}

.home-guide-card__note i {
    color: var(--h-teal);
    margin-top: 0.12rem;
    flex-shrink: 0;
}

/* Footer */
.home-footer {
    border-top: 1px solid var(--h-border);
    background: rgba(255, 255, 255, 0.72);
}

.home-footer__inner {
    width: min(100%, 72rem);
    margin: 0 auto;
    padding: 1.15rem 1.25rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.85rem;
    flex-wrap: wrap;
    font-size: 0.84rem;
    color: var(--h-muted);
}

.home-footer__copy {
    margin: 0;
}

.home-footer__copy strong {
    color: var(--h-ink);
    font-weight: 700;
}

.home-footer__links {
    display: inline-flex;
    align-items: center;
    gap: 0.55rem;
    flex-wrap: wrap;
}

.home-footer__links a {
    color: var(--h-teal);
    font-weight: 700;
    text-decoration: none;
}

.home-footer__links a:hover {
    text-decoration: underline;
    text-underline-offset: 2px;
}

.home-footer__credit {
    border-top: 1px solid #e9f1ec;
    padding: 0.6rem 1.25rem;
    text-align: center;
}

/* Responsive */
@media (max-width: 1024px) {
    .home-hero {
        grid-template-columns: 1fr;
        gap: 1.6rem;
    }

    .home-hero__artwork {
        min-height: 15.5rem;
    }

    .home-actions-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .home-info-band {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 640px) {
    .home-container {
        padding: 1.35rem 1rem 2.5rem;
        gap: 1.65rem;
    }

    .home-phone-link span {
        display: none;
    }

    .home-phone-link {
        padding: 0.54rem;
    }

    .home-brand__logo.is-wide {
        height: 2.75rem;
        max-width: min(58vw, 12.5rem);
    }

    .home-hero__actions {
        flex-direction: column;
        align-items: stretch;
    }

    .home-btn {
        width: 100%;
    }

    /* Compact horizontal tap-rows on mobile */
    .home-actions-grid {
        grid-template-columns: 1fr;
        gap: 0.65rem;
    }

    .home-action-card {
        flex-direction: row;
        align-items: center;
        padding: 0.95rem 1rem;
        gap: 0.85rem;
        border-radius: 15px;
    }

    .home-action-card__icon {
        width: 2.5rem;
        height: 2.5rem;
        font-size: 1.05rem;
    }

    .home-action-card__text {
        flex: 1;
        padding-right: 1.25rem;
    }

    .home-action-card__arrow {
        position: static;
        margin-left: auto;
    }

    .home-card {
        padding: 1.25rem;
        border-radius: 18px;
    }

    .home-sessions-grid,
    .home-contact-grid {
        grid-template-columns: 1fr;
    }
}
</style>
