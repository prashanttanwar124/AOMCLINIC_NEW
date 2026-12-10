<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import ClinicBlessingCard from '@/components/ClinicBlessingCard.vue';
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

const patientServices = computed(() => [
    {
        title: 'Book Appointment',
        description:
            'Reserve a morning or evening token for yourself or family members.',
        icon: 'pi pi-calendar-plus',
        tone: 'teal',
        href: patientAppointmentsCreate(),
        badge: props.schedule.bookingEnabled ? 'Open' : 'Paused',
    },
    {
        title: 'Book & Track Medicine',
        description:
            'Request repeat homeopathic medicines and track preparation or courier dispatch.',
        icon: 'pi pi-box',
        tone: 'emerald',
        href: patientMedicinesIndex(),
        badge: 'Refills',
    },
    {
        title: 'Live Queue Status',
        description:
            'Check which token number is currently in consultation in real time.',
        icon: 'pi pi-bolt',
        tone: 'amber',
        href: patientLiveStatus(),
        badge: 'Real-Time',
    },
    {
        title: 'My Visits & History',
        description:
            'Review upcoming tokens, past visits, and prescribed treatments anytime.',
        icon: 'pi pi-history',
        tone: 'sky',
        href: patientAppointmentsIndex(),
        badge: 'Records',
    },
]);

const onboardingSteps = [
    {
        number: '01',
        title: 'Register at Reception',
        description:
            'Share your mobile number and details with our clinic desk on your first visit.',
    },
    {
        number: '02',
        title: 'Sign In Anytime',
        description:
            'Access your patient portal with your phone number or email—reset easily via SMS OTP.',
    },
    {
        number: '03',
        title: 'Arrive Right on Time',
        description:
            'Book tokens online, request repeat medicines, and watch live queue updates from home.',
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
    <div class="welcome-page">
        <Head :title="props.clinic.name" />

        <!-- Sticky Frosted Top Navigation -->
        <header class="welcome-topbar">
            <div class="welcome-topbar__inner">
                <div class="welcome-brand">
                    <img
                        v-if="props.clinic.logoUrl"
                        ref="logoImgRef"
                        :src="props.clinic.logoUrl"
                        :alt="props.clinic.name"
                        class="welcome-brand__logo"
                        :class="{ 'is-wide': isWideLogo }"
                        @load="handleLogoLoad"
                    />
                    <span
                        v-else
                        class="welcome-brand__mark"
                        aria-hidden="true"
                    >
                        <i class="pi pi-heart-fill"></i>
                    </span>
                    <div
                        v-if="!props.clinic.logoUrl || !isWideLogo"
                        class="welcome-brand__copy"
                    >
                        <strong class="welcome-brand__name">{{
                            props.clinic.name
                        }}</strong>
                        <span
                            v-if="
                                props.clinic.tagline || props.clinic.doctorName
                            "
                            class="welcome-brand__sub"
                        >
                            {{
                                props.clinic.tagline || props.clinic.doctorName
                            }}
                        </span>
                    </div>
                </div>

                <nav class="welcome-topbar__actions" aria-label="Patient portal">
                    <a
                        v-if="phoneHref && props.clinic.phone"
                        :href="phoneHref"
                        class="welcome-call-pill"
                    >
                        <i class="pi pi-phone"></i>
                        <span class="welcome-call-pill__text">{{
                            props.clinic.phone
                        }}</span>
                    </a>

                    <Link
                        :href="
                            isPatientAuthenticated
                                ? patientDashboard()
                                : patientLogin()
                        "
                        class="welcome-portal-btn"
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
                                ? 'My Patient Portal'
                                : 'Patient Sign In'
                        }}</span>
                    </Link>
                </nav>
            </div>
        </header>

        <div class="welcome-shell">
            <!-- Active Clinic Announcement -->
            <div
                v-if="props.schedule.noticeEnabled && props.schedule.noticeText"
                class="welcome-notice"
                role="status"
            >
                <span class="welcome-notice__icon" aria-hidden="true">
                    <i class="pi pi-megaphone"></i>
                </span>
                <p class="welcome-notice__text">
                    {{ props.schedule.noticeText }}
                </p>
            </div>

            <!-- Calm Emerald Patient Hero -->
            <section class="welcome-hero">
                <div class="welcome-hero__body">
                    <div class="welcome-hero__content">
                        <div class="welcome-hero__badges">
                            <span
                                class="welcome-status-pill"
                                :class="{
                                    'is-closed': !props.schedule.bookingEnabled,
                                }"
                            >
                                <span class="welcome-status-pill__dot"></span>
                                {{
                                    props.schedule.bookingEnabled
                                        ? 'Online Booking Open'
                                        : 'Online Booking Paused'
                                }}
                            </span>

                            <span
                                v-if="props.clinic.doctorName"
                                class="welcome-doctor-pill"
                            >
                                <i class="pi pi-verified"></i>
                                <span>{{ props.clinic.doctorName }}</span>
                            </span>
                        </div>

                        <h1 class="welcome-hero__title">
                            Compassionate homeopathic care, simplified for you
                            &amp; your family.
                        </h1>

                        <p class="welcome-hero__subtitle">
                            Welcome to <strong>{{ props.clinic.name }}</strong
                            >. Book morning or evening tokens, track the live
                            consultation queue from home, and request repeat
                            medicines directly from your patient portal.
                        </p>

                        <div class="welcome-hero__actions">
                            <Link
                                :href="
                                    isPatientAuthenticated
                                        ? patientDashboard()
                                        : patientLogin()
                                "
                                class="welcome-hero-btn welcome-hero-btn--primary"
                            >
                                <span>{{
                                    isPatientAuthenticated
                                        ? 'Open My Dashboard'
                                        : 'Sign In to Patient Portal'
                                }}</span>
                                <i class="pi pi-arrow-right"></i>
                            </Link>

                            <Link
                                :href="
                                    props.schedule.bookingEnabled
                                        ? patientAppointmentsCreate()
                                        : patientLiveStatus()
                                "
                                class="welcome-hero-btn welcome-hero-btn--ghost"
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
                                        ? 'Book a Visit'
                                        : 'Check Live Queue'
                                }}</span>
                            </Link>
                        </div>
                    </div>

                    <ClinicBlessingCard
                        variant="hero"
                        class="welcome-hero__blessing"
                    />
                </div>

                <!-- Above-the-Fold Session Glance Bar -->
                <div class="welcome-hero__glance">
                    <div class="welcome-glance-item">
                        <span class="welcome-glance-item__icon is-morning">
                            <i class="pi pi-sun"></i>
                        </span>
                        <div>
                            <small>Morning Session</small>
                            <strong>
                                {{ formatTime(props.schedule.morningOpening) }}
                                –
                                {{ formatTime(props.schedule.morningClosing) }}
                            </strong>
                        </div>
                    </div>

                    <div class="welcome-glance-item">
                        <span class="welcome-glance-item__icon is-evening">
                            <i class="pi pi-moon"></i>
                        </span>
                        <div>
                            <small>Evening Session</small>
                            <strong>
                                {{ formatTime(props.schedule.eveningOpening) }}
                                –
                                {{ formatTime(props.schedule.eveningClosing) }}
                            </strong>
                        </div>
                    </div>

                    <a
                        v-if="phoneHref && props.clinic.phone"
                        :href="phoneHref"
                        class="welcome-glance-item welcome-glance-item--link"
                    >
                        <span class="welcome-glance-item__icon is-phone">
                            <i class="pi pi-phone"></i>
                        </span>
                        <div>
                            <small>Reception Desk</small>
                            <strong>{{ props.clinic.phone }}</strong>
                        </div>
                    </a>
                </div>
            </section>

            <!-- Main Content Grid -->
            <main class="welcome-grid">
                <!-- Left Column: Patient Helpful Links + Onboarding Guide -->
                <div class="welcome-main-col">
                    <section class="welcome-card">
                        <div class="welcome-section-head">
                            <div>
                                <span class="welcome-eyebrow"
                                    >Patient Portal</span
                                >
                                <h2>Quick Services &amp; Helpful Links</h2>
                            </div>
                            <p>
                                Choose what you need—if you are not signed in
                                yet, we will take you straight there after
                                login.
                            </p>
                        </div>

                        <div class="welcome-services-grid">
                            <Link
                                v-for="service in patientServices"
                                :key="service.title"
                                :href="service.href"
                                class="welcome-service-tile"
                            >
                                <div class="welcome-service-tile__top">
                                    <span
                                        class="welcome-service-tile__icon"
                                        :class="`is-${service.tone}`"
                                    >
                                        <i :class="service.icon"></i>
                                    </span>
                                    <span class="welcome-service-tile__badge">
                                        {{ service.badge }}
                                    </span>
                                </div>

                                <div class="welcome-service-tile__body">
                                    <h3>{{ service.title }}</h3>
                                    <p>{{ service.description }}</p>
                                </div>

                                <span class="welcome-service-tile__cta">
                                    <span>Open</span>
                                    <i class="pi pi-arrow-right"></i>
                                </span>
                            </Link>
                        </div>

                        <!-- Secondary Helpful Patient Links -->
                        <div class="welcome-shortcut-strip">
                            <Link
                                v-if="!isPatientAuthenticated"
                                :href="patientForgotPassword()"
                                class="welcome-shortcut-chip"
                            >
                                <i class="pi pi-key"></i>
                                <span>Forgot Password (SMS OTP)</span>
                            </Link>
                            <Link
                                v-else
                                :href="patientDashboard()"
                                class="welcome-shortcut-chip"
                            >
                                <i class="pi pi-home"></i>
                                <span>Go to My Dashboard</span>
                            </Link>

                            <Link
                                :href="termsRoute()"
                                class="welcome-shortcut-chip"
                            >
                                <i class="pi pi-file-check"></i>
                                <span>Terms &amp; Conditions</span>
                            </Link>

                            <Link
                                :href="privacyRoute()"
                                class="welcome-shortcut-chip"
                            >
                                <i class="pi pi-shield"></i>
                                <span>Privacy Policy</span>
                            </Link>
                        </div>
                    </section>

                    <!-- How New Patients Get Started -->
                    <section class="welcome-card welcome-guide-card">
                        <div class="welcome-section-head">
                            <div>
                                <span class="welcome-eyebrow">New Patient</span>
                                <h2>How to Get Started</h2>
                            </div>
                        </div>

                        <div class="welcome-steps-grid">
                            <article
                                v-for="step in onboardingSteps"
                                :key="step.number"
                                class="welcome-step"
                            >
                                <span class="welcome-step__num">{{
                                    step.number
                                }}</span>
                                <h3>{{ step.title }}</h3>
                                <p>{{ step.description }}</p>
                            </article>
                        </div>
                    </section>
                </div>

                <!-- Right Sidebar: Timings & Clinic Contact -->
                <aside class="welcome-sidebar">
                    <section class="welcome-card">
                        <div class="welcome-card__head">
                            <div class="welcome-card__title">
                                <span class="welcome-card__icon">
                                    <i class="pi pi-clock"></i>
                                </span>
                                <h2>Consultation Hours</h2>
                            </div>
                            <span
                                class="welcome-pill-status"
                                :class="{
                                    'is-closed': !props.schedule.bookingEnabled,
                                }"
                            >
                                {{
                                    props.schedule.bookingEnabled
                                        ? 'Open'
                                        : 'Paused'
                                }}
                            </span>
                        </div>

                        <div class="welcome-timings-list">
                            <div class="welcome-timing-row">
                                <div class="welcome-timing-row__left">
                                    <span
                                        class="welcome-session-badge is-morning"
                                    >
                                        <i class="pi pi-sun"></i>
                                    </span>
                                    <div>
                                        <strong>Morning Session</strong>
                                        <span>Daily consultation tokens</span>
                                    </div>
                                </div>
                                <span class="welcome-time-pill">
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
                                </span>
                            </div>

                            <div class="welcome-timing-row">
                                <div class="welcome-timing-row__left">
                                    <span
                                        class="welcome-session-badge is-evening"
                                    >
                                        <i class="pi pi-moon"></i>
                                    </span>
                                    <div>
                                        <strong>Evening Session</strong>
                                        <span>Daily consultation tokens</span>
                                    </div>
                                </div>
                                <span class="welcome-time-pill">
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
                                </span>
                            </div>
                        </div>

                        <div class="welcome-tip-box">
                            <i class="pi pi-info-circle"></i>
                            <span>
                                Check the live queue before heading to the
                                clinic to keep your waiting time short.
                            </span>
                        </div>
                    </section>

                    <section class="welcome-card">
                        <div class="welcome-card__head">
                            <div class="welcome-card__title">
                                <span class="welcome-card__icon">
                                    <i class="pi pi-map-marker"></i>
                                </span>
                                <h2>Clinic &amp; Contact</h2>
                            </div>
                        </div>

                        <div class="welcome-contact-list">
                            <div
                                v-if="props.clinic.doctorName"
                                class="welcome-doctor-box"
                            >
                                <span class="welcome-doctor-box__avatar">
                                    <i class="pi pi-user"></i>
                                </span>
                                <div class="welcome-doctor-box__copy">
                                    <small>Consulting Physician</small>
                                    <strong>{{
                                        props.clinic.doctorName
                                    }}</strong>
                                    <span v-if="doctorSubtitle">
                                        {{ doctorSubtitle }}
                                    </span>
                                </div>
                            </div>

                            <div
                                v-if="props.clinic.address"
                                class="welcome-contact-row"
                            >
                                <span class="welcome-contact-row__icon">
                                    <i class="pi pi-building"></i>
                                </span>
                                <div>
                                    <small>Clinic Address</small>
                                    <strong>{{ props.clinic.address }}</strong>
                                </div>
                            </div>

                            <a
                                v-if="phoneHref && props.clinic.phone"
                                :href="phoneHref"
                                class="welcome-contact-row welcome-contact-row--interactive"
                            >
                                <span class="welcome-contact-row__icon">
                                    <i class="pi pi-phone"></i>
                                </span>
                                <div>
                                    <small>Reception Desk</small>
                                    <strong>{{ props.clinic.phone }}</strong>
                                </div>
                                <i
                                    class="pi pi-arrow-up-right welcome-contact-row__ext"
                                ></i>
                            </a>

                            <a
                                v-if="props.clinic.email"
                                :href="`mailto:${props.clinic.email}`"
                                class="welcome-contact-row welcome-contact-row--interactive"
                            >
                                <span class="welcome-contact-row__icon">
                                    <i class="pi pi-envelope"></i>
                                </span>
                                <div>
                                    <small>Email</small>
                                    <strong>{{ props.clinic.email }}</strong>
                                </div>
                                <i
                                    class="pi pi-arrow-up-right welcome-contact-row__ext"
                                ></i>
                            </a>

                            <div class="welcome-tip-box">
                                <i class="pi pi-id-card"></i>
                                <span>
                                    New patient portal accounts are registered
                                    directly at the clinic reception desk.
                                </span>
                            </div>
                        </div>
                    </section>
                </aside>
            </main>

            <!-- Clean Patient Footer -->
            <footer class="welcome-footer">
                <div class="welcome-footer__copy">
                    <strong
                        >&copy; {{ new Date().getFullYear() }}
                        {{ props.clinic.name }}</strong
                    >
                    <span v-if="props.clinic.tagline">{{
                        props.clinic.tagline
                    }}</span>
                </div>

                <nav class="welcome-footer__links" aria-label="Footer links">
                    <Link
                        :href="
                            isPatientAuthenticated
                                ? patientDashboard()
                                : patientLogin()
                        "
                    >
                        {{
                            isPatientAuthenticated
                                ? 'Patient Portal'
                                : 'Patient Sign In'
                        }}
                    </Link>
                    <span aria-hidden="true">·</span>
                    <Link :href="termsRoute()">Terms &amp; Conditions</Link>
                    <span aria-hidden="true">·</span>
                    <Link :href="privacyRoute()">Privacy Policy</Link>
                </nav>
            </footer>
        </div>
    </div>
</template>

<style scoped>
.welcome-page {
    --w-bg-top: #fafaf7;
    --w-bg-bottom: #eff6f2;
    --w-surface: #ffffff;
    --w-surface-soft: #f5faf7;
    --w-border: #dce8e2;
    --w-ink: #13221e;
    --w-muted: #465b55;
    --w-teal: #0f766e;
    --w-teal-dark: #115e59;
    min-height: 100vh;
    background: linear-gradient(
        180deg,
        var(--w-bg-top) 0%,
        var(--w-bg-bottom) 100%
    );
    color: var(--w-ink);
    display: flex;
    flex-direction: column;
    overflow-x: clip;
}

/* Sticky Frosted Topbar */
.welcome-topbar {
    position: sticky;
    top: 0;
    z-index: 40;
    background: rgba(255, 255, 255, 0.92);
    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);
    border-bottom: 1px solid var(--w-border);
    box-shadow: 0 2px 14px rgba(15, 45, 38, 0.04);
}

.welcome-topbar__inner {
    width: min(100%, 74rem);
    margin: 0 auto;
    padding: 0.78rem 1.25rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
}

.welcome-brand {
    display: flex;
    align-items: center;
    gap: 0.8rem;
    min-width: 0;
}

.welcome-brand__logo {
    display: block;
    width: 2.75rem;
    height: 2.75rem;
    padding: 0.2rem;
    border-radius: 12px;
    border: 1px solid var(--w-border);
    background: #ffffff;
    object-fit: contain;
    flex-shrink: 0;
}

.welcome-brand__logo.is-wide {
    width: auto;
    height: 2.9rem;
    max-width: 13.5rem;
    padding: 0;
    border: none;
    border-radius: 0;
    background: transparent;
}

.welcome-brand__mark {
    width: 2.65rem;
    height: 2.65rem;
    border-radius: 12px;
    background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%);
    color: #ffffff;
    display: grid;
    place-items: center;
    font-size: 1.08rem;
    box-shadow: 0 4px 12px rgba(15, 118, 110, 0.22);
    flex-shrink: 0;
}

.welcome-brand__copy {
    display: flex;
    flex-direction: column;
    gap: 0.08rem;
    min-width: 0;
}

.welcome-brand__name {
    font-size: 1.12rem;
    font-weight: 800;
    letter-spacing: -0.02em;
    color: var(--w-ink);
    line-height: 1.2;
}

.welcome-brand__sub {
    font-size: 0.84rem;
    font-weight: 600;
    color: var(--w-teal);
    line-height: 1.2;
}

.welcome-topbar__actions {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    flex-wrap: wrap;
}

.welcome-call-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.54rem 0.9rem;
    border-radius: 999px;
    background: var(--w-surface-soft);
    border: 1px solid var(--w-border);
    color: var(--w-ink);
    font-size: 0.85rem;
    font-weight: 700;
    text-decoration: none;
    transition: all 0.16s ease;
}

.welcome-call-pill i {
    color: var(--w-teal);
    font-size: 0.85rem;
}

.welcome-call-pill:hover {
    border-color: #99cfc2;
    background: #e9f5f0;
}

.welcome-portal-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.58rem 1.1rem;
    border-radius: 999px;
    background: var(--w-teal);
    color: #ffffff;
    font-size: 0.88rem;
    font-weight: 700;
    text-decoration: none;
    box-shadow: 0 4px 12px rgba(15, 118, 110, 0.22);
    transition:
        background-color 0.16s ease,
        transform 0.16s ease;
}

.welcome-portal-btn:hover {
    background: var(--w-teal-dark);
    transform: translateY(-1px);
}

/* Main Shell */
.welcome-shell {
    width: min(100%, 74rem);
    margin: 0 auto;
    padding: 1.5rem 1.25rem 3rem;
    display: flex;
    flex-direction: column;
    gap: 1.35rem;
    flex: 1;
}

/* Clinic Announcement Banner */
.welcome-notice {
    display: flex;
    align-items: center;
    gap: 0.85rem;
    padding: 0.9rem 1.15rem;
    border-radius: 16px;
    background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);
    border: 1px solid #fcd34d;
    color: #92400e;
}

.welcome-notice__icon {
    width: 2.15rem;
    height: 2.15rem;
    border-radius: 10px;
    background: rgba(217, 119, 6, 0.15);
    color: #b45309;
    display: grid;
    place-items: center;
    font-size: 0.95rem;
    flex-shrink: 0;
}

.welcome-notice__text {
    margin: 0;
    font-size: 0.92rem;
    font-weight: 600;
    line-height: 1.5;
}

/* Calm Emerald Hero */
.welcome-hero {
    position: relative;
    border-radius: 24px;
    background:
        radial-gradient(
            circle at 88% 14%,
            rgba(94, 234, 212, 0.22),
            transparent 44%
        ),
        radial-gradient(
            circle at 10% 90%,
            rgba(20, 184, 166, 0.2),
            transparent 48%
        ),
        linear-gradient(135deg, #0d5c56 0%, #0f766e 54%, #138a7f 100%);
    color: #ffffff;
    box-shadow: 0 18px 40px -18px rgba(13, 92, 86, 0.48);
    overflow: hidden;
}

.welcome-hero__body {
    display: grid;
    grid-template-columns: minmax(0, 1.28fr) minmax(19rem, 0.92fr);
    gap: 1.65rem;
    align-items: stretch;
    padding: 2.15rem 2.25rem 1.85rem;
}

.welcome-hero__content {
    display: flex;
    flex-direction: column;
    justify-content: center;
    gap: 1.05rem;
    min-width: 0;
}

.welcome-hero__blessing {
    min-height: 15.5rem;
}

.welcome-hero__badges {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    flex-wrap: wrap;
}

.welcome-status-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.34rem 0.8rem;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.16);
    border: 1px solid rgba(255, 255, 255, 0.28);
    color: #ffffff;
    font-size: 0.78rem;
    font-weight: 700;
    letter-spacing: 0.02em;
}

.welcome-status-pill__dot {
    width: 0.48rem;
    height: 0.48rem;
    border-radius: 50%;
    background: #6ee7b7;
    box-shadow: 0 0 0 4px rgba(110, 231, 183, 0.25);
}

.welcome-status-pill.is-closed .welcome-status-pill__dot {
    background: #fcd34d;
    box-shadow: 0 0 0 4px rgba(252, 211, 77, 0.25);
}

.welcome-doctor-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.34rem 0.8rem;
    border-radius: 999px;
    background: rgba(19, 34, 30, 0.2);
    border: 1px solid rgba(255, 255, 255, 0.18);
    color: #e6fffa;
    font-size: 0.78rem;
    font-weight: 600;
}

.welcome-hero__title {
    margin: 0;
    font-size: clamp(1.75rem, 3.2vw, 2.55rem);
    font-weight: 800;
    line-height: 1.15;
    letter-spacing: -0.03em;
    color: #ffffff;
}

.welcome-hero__subtitle {
    margin: 0;
    font-size: 1rem;
    line-height: 1.65;
    color: rgba(240, 253, 250, 0.9);
    max-width: 44rem;
}

.welcome-hero__subtitle strong {
    color: #ffffff;
}

.welcome-hero__actions {
    display: flex;
    align-items: center;
    gap: 0.8rem;
    flex-wrap: wrap;
    margin-top: 0.35rem;
}

.welcome-hero-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.55rem;
    padding: 0.82rem 1.35rem;
    border-radius: 13px;
    font-size: 0.95rem;
    font-weight: 700;
    text-decoration: none;
    transition:
        transform 0.16s ease,
        box-shadow 0.16s ease,
        background-color 0.16s ease;
}

.welcome-hero-btn--primary {
    background: #ffffff;
    color: #0d5c56;
    box-shadow: 0 8px 20px -6px rgba(10, 44, 40, 0.38);
}

.welcome-hero-btn--primary:hover {
    background: #f0fdfa;
    transform: translateY(-1px);
}

.welcome-hero-btn--ghost {
    background: rgba(255, 255, 255, 0.14);
    color: #ffffff;
    border: 1px solid rgba(255, 255, 255, 0.3);
}

.welcome-hero-btn--ghost:hover {
    background: rgba(255, 255, 255, 0.22);
    transform: translateY(-1px);
}

/* Glance Strip Inside Hero */
.welcome-hero__glance {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(13.5rem, 1fr));
    gap: 0.75rem;
    padding: 1rem 2.35rem 1.25rem;
    background: rgba(9, 44, 41, 0.24);
    border-top: 1px solid rgba(255, 255, 255, 0.14);
}

.welcome-glance-item {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    color: #ffffff;
    text-decoration: none;
}

.welcome-glance-item--link:hover strong {
    text-decoration: underline;
}

.welcome-glance-item__icon {
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    line-height: 1;
    font-size: 0.95rem;
    flex-shrink: 0;
}

.welcome-glance-item__icon i {
    display: block;
    line-height: 1;
}

.welcome-glance-item__icon.is-morning {
    background: rgba(251, 191, 36, 0.22);
    color: #fde68a;
}

.welcome-glance-item__icon.is-evening {
    background: rgba(165, 180, 252, 0.22);
    color: #e0e7ff;
}

.welcome-glance-item__icon.is-phone {
    background: rgba(110, 231, 183, 0.22);
    color: #a7f3d0;
}

.welcome-glance-item small {
    display: block;
    font-size: 0.73rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: rgba(204, 251, 241, 0.82);
}

.welcome-glance-item strong {
    display: block;
    font-size: 0.92rem;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    color: #ffffff;
}

/* Main 2-Column Layout */
.welcome-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.45fr) minmax(19.5rem, 0.85fr);
    gap: 1.35rem;
    align-items: start;
}

.welcome-main-col,
.welcome-sidebar {
    display: flex;
    flex-direction: column;
    gap: 1.35rem;
}

.welcome-card {
    background: var(--w-surface);
    border: 1px solid var(--w-border);
    border-radius: 20px;
    padding: 1.55rem;
    box-shadow: 0 4px 18px rgba(15, 45, 38, 0.04);
    display: flex;
    flex-direction: column;
    gap: 1.2rem;
}

.welcome-section-head {
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
}

.welcome-eyebrow {
    display: inline-block;
    font-size: 0.75rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.07em;
    color: var(--w-teal);
    margin-bottom: 0.15rem;
}

.welcome-section-head h2 {
    margin: 0;
    font-size: 1.28rem;
    font-weight: 800;
    letter-spacing: -0.02em;
    color: var(--w-ink);
}

.welcome-section-head p {
    margin: 0;
    font-size: 0.9rem;
    color: var(--w-muted);
    line-height: 1.5;
}

/* 2x2 Patient Service Tiles */
.welcome-services-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.9rem;
}

.welcome-service-tile {
    display: flex;
    flex-direction: column;
    gap: 0.8rem;
    padding: 1.15rem;
    border-radius: 16px;
    background: var(--w-surface-soft);
    border: 1px solid var(--w-border);
    text-decoration: none;
    transition:
        border-color 0.18s ease,
        background-color 0.18s ease,
        transform 0.18s ease,
        box-shadow 0.18s ease;
}

.welcome-service-tile:hover {
    border-color: #79beb0;
    background: #ffffff;
    transform: translateY(-2px);
    box-shadow: 0 10px 24px -12px rgba(15, 118, 110, 0.25);
}

.welcome-service-tile__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.welcome-service-tile__icon {
    width: 2.6rem;
    height: 2.6rem;
    border-radius: 12px;
    display: grid;
    place-items: center;
    font-size: 1.08rem;
}

.welcome-service-tile__icon.is-teal {
    background: #e1f5f1;
    color: #0f766e;
}

.welcome-service-tile__icon.is-emerald {
    background: #dcfce7;
    color: #15803d;
}

.welcome-service-tile__icon.is-amber {
    background: #fef3c7;
    color: #b45309;
}

.welcome-service-tile__icon.is-sky {
    background: #e0f2fe;
    color: #0369a1;
}

.welcome-service-tile__badge {
    font-size: 0.72rem;
    font-weight: 700;
    padding: 0.22rem 0.6rem;
    border-radius: 999px;
    background: #ffffff;
    border: 1px solid var(--w-border);
    color: var(--w-muted);
}

.welcome-service-tile__body {
    flex: 1;
}

.welcome-service-tile__body h3 {
    margin: 0 0 0.28rem;
    font-size: 1.02rem;
    font-weight: 800;
    color: var(--w-ink);
}

.welcome-service-tile__body p {
    margin: 0;
    font-size: 0.85rem;
    line-height: 1.48;
    color: var(--w-muted);
}

.welcome-service-tile__cta {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    font-size: 0.83rem;
    font-weight: 700;
    color: var(--w-teal);
}

.welcome-service-tile__cta i {
    font-size: 0.76rem;
    transition: transform 0.16s ease;
}

.welcome-service-tile:hover .welcome-service-tile__cta i {
    transform: translateX(3px);
}

/* Helpful Account & Policy Shortcuts */
.welcome-shortcut-strip {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    flex-wrap: wrap;
    padding-top: 0.25rem;
    border-top: 1px solid #edf4f0;
}

.welcome-shortcut-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    padding: 0.48rem 0.85rem;
    border-radius: 999px;
    background: #f5faf7;
    border: 1px solid var(--w-border);
    color: var(--w-ink);
    font-size: 0.83rem;
    font-weight: 700;
    text-decoration: none;
    transition: all 0.15s ease;
}

.welcome-shortcut-chip i {
    color: var(--w-teal);
    font-size: 0.82rem;
}

.welcome-shortcut-chip:hover {
    background: #e6f4ef;
    border-color: #99cfc2;
    color: var(--w-teal-dark);
}

/* 3-Step New Patient Guide */
.welcome-steps-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.9rem;
}

.welcome-step {
    padding: 1rem;
    border-radius: 14px;
    background: var(--w-surface-soft);
    border: 1px solid #e6f0eb;
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
}

.welcome-step__num {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2rem;
    height: 2rem;
    border-radius: 9px;
    background: #e1f5f1;
    color: var(--w-teal);
    font-size: 0.78rem;
    font-weight: 800;
    letter-spacing: 0.03em;
}

.welcome-step h3 {
    margin: 0.15rem 0 0;
    font-size: 0.94rem;
    font-weight: 800;
    color: var(--w-ink);
}

.welcome-step p {
    margin: 0;
    font-size: 0.82rem;
    line-height: 1.5;
    color: var(--w-muted);
}

/* Sidebar Cards */
.welcome-card__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding-bottom: 0.85rem;
    border-bottom: 1px solid #edf4f0;
}

.welcome-card__title {
    display: flex;
    align-items: center;
    gap: 0.65rem;
}

.welcome-card__icon {
    width: 2.1rem;
    height: 2.1rem;
    border-radius: 10px;
    background: #e8f6f2;
    color: var(--w-teal);
    display: grid;
    place-items: center;
    font-size: 0.95rem;
}

.welcome-card__title h2 {
    margin: 0;
    font-size: 1.05rem;
    font-weight: 800;
    color: var(--w-ink);
}

.welcome-pill-status {
    padding: 0.24rem 0.65rem;
    border-radius: 999px;
    font-size: 0.74rem;
    font-weight: 800;
    background: #dcfce7;
    color: #166534;
}

.welcome-pill-status.is-closed {
    background: #fef3c7;
    color: #92400e;
}

/* Consultation Hours Rows */
.welcome-timings-list {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.welcome-timing-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
    padding: 0.85rem 0.95rem;
    border-radius: 14px;
    background: var(--w-surface-soft);
    border: 1px solid #e5efe9;
}

.welcome-timing-row__left {
    display: flex;
    align-items: center;
    gap: 0.7rem;
}

.welcome-session-badge {
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    line-height: 1;
    font-size: 0.98rem;
    flex-shrink: 0;
}

.welcome-session-badge i {
    display: block;
    line-height: 1;
}

.welcome-session-badge.is-morning {
    background: #fef3c7;
    color: #d97706;
}

.welcome-session-badge.is-evening {
    background: #e0e7ff;
    color: #4f46e5;
}

.welcome-timing-row__left > div strong {
    display: block;
    font-size: 0.9rem;
    color: var(--w-ink);
}

.welcome-timing-row__left > div span {
    display: block;
    font-size: 0.76rem;
    color: var(--w-muted);
}

.welcome-time-pill {
    font-size: 0.8rem;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
    color: var(--w-teal-dark);
    background: #e1f5f1;
    padding: 0.34rem 0.68rem;
    border-radius: 8px;
    white-space: nowrap;
}

/* Doctor & Contact List */
.welcome-contact-list {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.welcome-doctor-box {
    display: flex;
    align-items: flex-start;
    gap: 0.8rem;
    padding: 0.95rem;
    border-radius: 14px;
    background: linear-gradient(135deg, #f0faf6 0%, #e7f6f1 100%);
    border: 1px solid #cce5dc;
}

.welcome-doctor-box__avatar {
    width: 2.5rem;
    height: 2.5rem;
    border-radius: 12px;
    background: var(--w-teal);
    color: #ffffff;
    display: grid;
    place-items: center;
    font-size: 1rem;
    flex-shrink: 0;
}

.welcome-doctor-box__copy {
    display: flex;
    flex-direction: column;
    gap: 0.14rem;
}

.welcome-doctor-box__copy small {
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--w-teal);
}

.welcome-doctor-box__copy strong {
    font-size: 0.98rem;
    font-weight: 800;
    color: var(--w-ink);
}

.welcome-doctor-box__copy span {
    font-size: 0.82rem;
    color: var(--w-muted);
    line-height: 1.4;
}

.welcome-contact-row {
    display: flex;
    align-items: flex-start;
    gap: 0.75rem;
    padding: 0.78rem 0.88rem;
    border-radius: 12px;
    background: var(--w-surface-soft);
    border: 1px solid #e6f0eb;
    text-decoration: none;
    color: inherit;
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease;
}

.welcome-contact-row--interactive:hover {
    border-color: #8cc9bc;
    background: #eef8f4;
}

.welcome-contact-row__icon {
    width: 2rem;
    height: 2rem;
    border-radius: 9px;
    background: #ffffff;
    border: 1px solid var(--w-border);
    color: var(--w-teal);
    display: grid;
    place-items: center;
    font-size: 0.88rem;
    flex-shrink: 0;
}

.welcome-contact-row > div {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 0.08rem;
}

.welcome-contact-row small {
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--w-muted);
}

.welcome-contact-row strong {
    font-size: 0.89rem;
    font-weight: 700;
    color: var(--w-ink);
    line-height: 1.42;
    word-break: break-word;
}

.welcome-contact-row__ext {
    color: var(--w-teal);
    font-size: 0.82rem;
    margin-top: 0.25rem;
}

.welcome-tip-box {
    display: flex;
    align-items: flex-start;
    gap: 0.6rem;
    padding: 0.78rem 0.9rem;
    border-radius: 12px;
    background: #f4f9f7;
    border: 1px dashed #c6dfd6;
    font-size: 0.81rem;
    line-height: 1.48;
    color: var(--w-muted);
}

.welcome-tip-box i {
    color: var(--w-teal);
    margin-top: 0.12rem;
    flex-shrink: 0;
}

/* Footer */
.welcome-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.9rem;
    flex-wrap: wrap;
    padding: 1.1rem 0.25rem 0.25rem;
    border-top: 1px solid var(--w-border);
    font-size: 0.84rem;
    color: var(--w-muted);
}

.welcome-footer__copy {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    flex-wrap: wrap;
}

.welcome-footer__copy strong {
    color: var(--w-ink);
    font-weight: 700;
}

.welcome-footer__links {
    display: inline-flex;
    align-items: center;
    gap: 0.55rem;
    flex-wrap: wrap;
}

.welcome-footer__links a {
    color: var(--w-teal);
    font-weight: 700;
    text-decoration: none;
}

.welcome-footer__links a:hover {
    text-decoration: underline;
    text-underline-offset: 2px;
}

/* Responsive Adjustments */
@media (max-width: 960px) {
    .welcome-hero__body {
        grid-template-columns: 1fr;
        gap: 1.35rem;
    }

    .welcome-hero__blessing {
        min-height: 12.5rem;
    }

    .welcome-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 680px) {
    .welcome-shell {
        padding: 1.1rem 0.95rem 2.25rem;
    }

    .welcome-hero__body {
        padding: 1.45rem 1.25rem 1.3rem;
        gap: 1.15rem;
    }

    .welcome-hero__glance {
        padding: 0.9rem 1.25rem 1.05rem;
    }

    .welcome-services-grid,
    .welcome-steps-grid {
        grid-template-columns: 1fr;
    }

    .welcome-card {
        padding: 1.25rem;
    }

    .welcome-call-pill__text {
        display: none;
    }

    .welcome-call-pill {
        padding: 0.58rem;
    }
}

@media (max-width: 480px) {
    .welcome-hero__actions {
        flex-direction: column;
        align-items: stretch;
    }

    .welcome-hero-btn {
        width: 100%;
    }
}
</style>
