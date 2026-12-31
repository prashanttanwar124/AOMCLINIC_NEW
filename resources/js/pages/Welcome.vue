<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    ArrowUpRight,
    CalendarPlus,
    ChevronRight,
    Clock,
    History,
    Info,
    LogIn,
    Mail,
    MapPin,
    Megaphone,
    Moon,
    Phone,
    Pill,
    Radio,
    ShieldCheck,
    Sun,
    User,
    Users,
} from '@lucide/vue';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import ClinicBlessingCard from '@/components/ClinicBlessingCard.vue';
import ClinicConnectCredit from '@/components/ClinicConnectCredit.vue';
import { useAppearance } from '@/composables/useAppearance';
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
const { resolvedAppearance, updateAppearance } = useAppearance();
const isPatientAuthenticated = computed(() => Boolean(page.props.auth.patient));
const logoImgRef = ref<HTMLImageElement | null>(null);
const isWideLogo = ref(false);
const isScrolled = ref(false);
const nowIstMinutes = ref<number | null>(null);
let scrollRafId: number | null = null;
let sessionTimer: ReturnType<typeof setInterval> | null = null;

function toggleTheme(): void {
    updateAppearance(resolvedAppearance.value === 'dark' ? 'light' : 'dark', {
        animate: true,
    });
}

function detectLogoAspect(img: HTMLImageElement | null): void {
    if (!img || !img.naturalHeight) {
        return;
    }

    isWideLogo.value = img.naturalWidth / img.naturalHeight >= 2;
}

function handleLogoLoad(event: Event): void {
    detectLogoAspect(event.target as HTMLImageElement | null);
}

function parseMinutes(timeStr?: string | null): number | null {
    if (!timeStr) {
        return null;
    }

    const [hStr, mStr] = timeStr.split(':');
    const hours = Number(hStr);
    const minutes = Number(mStr ?? 0);

    if (Number.isNaN(hours) || Number.isNaN(minutes)) {
        return null;
    }

    return hours * 60 + minutes;
}

function getCurrentIstMinutes(): number {
    const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: 'Asia/Kolkata',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    }).formatToParts(new Date());

    const hour = Number(parts.find((p) => p.type === 'hour')?.value ?? 0) % 24;
    const minute = Number(parts.find((p) => p.type === 'minute')?.value ?? 0);

    return hour * 60 + minute;
}

function applyScrollState(): void {
    scrollRafId = null;
    const next = window.scrollY > 6;

    if (next !== isScrolled.value) {
        isScrolled.value = next;
    }
}

function syncScroll(): void {
    if (scrollRafId === null) {
        scrollRafId = window.requestAnimationFrame(applyScrollState);
    }
}

onMounted(() => {
    if (logoImgRef.value?.complete) {
        detectLogoAspect(logoImgRef.value);
    }

    nowIstMinutes.value = getCurrentIstMinutes();
    sessionTimer = setInterval(() => {
        nowIstMinutes.value = getCurrentIstMinutes();
    }, 60_000);

    applyScrollState();
    window.addEventListener('scroll', syncScroll, { passive: true });
});

onBeforeUnmount(() => {
    window.removeEventListener('scroll', syncScroll);

    if (scrollRafId !== null) {
        window.cancelAnimationFrame(scrollRafId);
        scrollRafId = null;
    }

    if (sessionTimer) {
        clearInterval(sessionTimer);
        sessionTimer = null;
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

const mapsHref = computed(() => {
    const query = [props.clinic.name, props.clinic.address]
        .map((part) => part?.trim())
        .filter(Boolean)
        .join(', ');

    if (!query) {
        return null;
    }

    return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(query)}`;
});

const currentSessionState = computed<{
    active: 'morning' | 'evening' | null;
    label: string;
}>(() => {
    if (!props.schedule.bookingEnabled) {
        return { active: null, label: 'Online booking paused' };
    }

    const now = nowIstMinutes.value;
    const mOpen = parseMinutes(props.schedule.morningOpening);
    const mClose = parseMinutes(props.schedule.morningClosing);
    const eOpen = parseMinutes(props.schedule.eveningOpening);
    const eClose = parseMinutes(props.schedule.eveningClosing);

    if (now !== null) {
        if (mOpen !== null && mClose !== null && now >= mOpen && now < mClose) {
            return { active: 'morning', label: 'Morning OPD Open Now' };
        }

        if (eOpen !== null && eClose !== null && now >= eOpen && now < eClose) {
            return { active: 'evening', label: 'Evening OPD Open Now' };
        }

        if (mOpen !== null && now < mOpen) {
            return {
                active: null,
                label: `Opens today at ${formatTime(props.schedule.morningOpening)}`,
            };
        }

        if (eOpen !== null && now < eOpen) {
            return {
                active: null,
                label: `Evening OPD opens at ${formatTime(props.schedule.eveningOpening)}`,
            };
        }

        if (mOpen !== null) {
            return {
                active: null,
                label: `Next OPD tomorrow at ${formatTime(props.schedule.morningOpening)}`,
            };
        }
    }

    return { active: null, label: 'Live queue updates in real time' };
});

const patientActions = computed(() => [
    {
        title: 'Book Appointment',
        subtitle: 'Morning or evening tokens for self & family',
        icon: CalendarPlus,
        tone: 'mint',
        href: patientAppointmentsCreate(),
    },
    {
        title: 'Book & Track Medicine',
        subtitle: 'Request refills & follow dispatch status',
        icon: Pill,
        tone: 'lavender',
        href: patientMedicinesIndex(),
    },
    {
        title: 'Live Queue Status',
        subtitle: 'See the running token number in real time',
        icon: Radio,
        tone: 'amber',
        href: patientLiveStatus(),
    },
    {
        title: 'My Appointments & History',
        subtitle: 'Upcoming tokens & past prescriptions',
        icon: History,
        tone: 'sky',
        href: patientAppointmentsIndex(),
    },
]);

const onboardingSteps = [
    {
        step: '01',
        title: 'Register at Reception',
        text: 'Share your mobile number and details during your first clinic visit.',
    },
    {
        step: '02',
        title: 'Sign In Anytime',
        text: 'Use your phone number or email. Reset your password easily via SMS OTP.',
    },
    {
        step: '03',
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

        <!-- Solid Opaque Sticky Topbar -->
        <header class="home-header" :class="{ 'is-scrolled': isScrolled }">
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
                    <AppLogoIcon
                        v-else
                        class="home-brand__mark"
                        aria-hidden="true"
                    />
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

                <nav class="home-anchor-nav" aria-label="Page sections">
                    <a href="#services" class="home-anchor-link">Services</a>
                    <a href="#timings" class="home-anchor-link">Timings</a>
                    <a href="#visit-guide" class="home-anchor-link"
                        >First Visit</a
                    >
                </nav>

                <div class="home-header__nav">
                    <a
                        v-if="phoneHref && props.clinic.phone"
                        :href="phoneHref"
                        class="home-phone-link"
                        :title="`Call ${props.clinic.phone}`"
                    >
                        <Phone :size="14" aria-hidden="true" />
                        <span>{{ props.clinic.phone }}</span>
                    </a>

                    <button
                        type="button"
                        class="home-theme-btn"
                        :aria-label="
                            resolvedAppearance === 'dark'
                                ? 'Switch to light mode'
                                : 'Switch to dark mode'
                        "
                        @click="toggleTheme"
                    >
                        <Sun v-if="resolvedAppearance === 'dark'" :size="16" />
                        <Moon v-else :size="16" />
                    </button>

                    <Link
                        :href="
                            isPatientAuthenticated
                                ? patientDashboard()
                                : patientLogin()
                        "
                        class="home-login-btn"
                        data-test="welcome-patient-cta"
                    >
                        <User
                            v-if="isPatientAuthenticated"
                            :size="15"
                            aria-hidden="true"
                        />
                        <LogIn v-else :size="15" aria-hidden="true" />
                        <span class="home-login-btn__label-full">{{
                            isPatientAuthenticated
                                ? 'My Care Space'
                                : 'Sign In'
                        }}</span>
                        <span class="home-login-btn__label-short">{{
                            isPatientAuthenticated ? 'Care Space' : 'Sign In'
                        }}</span>
                    </Link>
                </div>
            </div>
        </header>

        <main class="home-main">
            <!-- Hero Band -->
            <section class="home-hero-band">
                <div class="home-container">
                    <!-- Active Clinic Notice -->
                    <div
                        v-if="
                            props.schedule.noticeEnabled &&
                            props.schedule.noticeText
                        "
                        class="home-notice"
                        role="status"
                    >
                        <span class="home-notice__icon" aria-hidden="true">
                            <Megaphone :size="16" />
                        </span>
                        <p>{{ props.schedule.noticeText }}</p>
                    </div>

                    <!-- Airy Editorial Hero + Blessing Artwork -->
                    <div class="home-hero">
                        <div class="home-hero__copy">
                            <div class="home-hero__meta">
                                <span
                                    class="home-status-badge"
                                    :class="{
                                        'is-paused':
                                            !props.schedule.bookingEnabled,
                                    }"
                                >
                                    <span class="home-status-badge__dot"></span>
                                    {{
                                        props.schedule.bookingEnabled
                                            ? currentSessionState.label
                                            : 'Online Booking Paused'
                                    }}
                                </span>

                                <span
                                    v-if="props.clinic.tagline"
                                    class="home-meta-chip"
                                >
                                    {{ props.clinic.tagline }}
                                </span>
                            </div>

                            <h1 class="home-hero__title">
                                Gentle, thoughtful
                                <span>homeopathic care</span> for you &amp; your
                                family.
                            </h1>

                            <p class="home-hero__lead">
                                Book morning or evening tokens, track the live
                                clinic queue from home, and request repeat
                                medicines in one calm care space.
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
                                    <ArrowRight :size="16" aria-hidden="true" />
                                </Link>

                                <Link
                                    :href="
                                        props.schedule.bookingEnabled
                                            ? patientAppointmentsCreate()
                                            : patientLiveStatus()
                                    "
                                    class="home-btn home-btn--secondary"
                                >
                                    <span
                                        v-if="
                                            !props.schedule.bookingEnabled ||
                                            currentSessionState.active
                                        "
                                        class="home-btn-live-dot"
                                        aria-hidden="true"
                                    />
                                    <CalendarPlus
                                        v-else
                                        :size="16"
                                        aria-hidden="true"
                                    />
                                    <span>{{
                                        props.schedule.bookingEnabled
                                            ? 'Book an Appointment'
                                            : 'Check Live Queue'
                                    }}</span>
                                </Link>
                            </div>

                            <div class="home-trust-row">
                                <span class="home-trust-chip">
                                    <Users :size="13" aria-hidden="true" />
                                    One family login
                                </span>
                                <span class="home-trust-chip">
                                    <Radio :size="13" aria-hidden="true" />
                                    Live queue updates
                                </span>
                                <span class="home-trust-chip">
                                    <ShieldCheck
                                        :size="13"
                                        aria-hidden="true"
                                    />
                                    Private records
                                </span>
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
                    </div>
                </div>
            </section>

            <!-- Services & Clinic Info Band -->
            <section class="home-canvas-band">
                <div class="home-container home-container--stack">
                    <!-- 4 Quick Care Services -->
                    <section id="services" aria-label="Care services">
                        <div class="home-section__head">
                            <h2>Care Services</h2>
                            <p>
                                Direct links to your appointments, live queue
                                &amp; medicines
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
                                    :class="`tone-${item.tone}`"
                                >
                                    <component
                                        :is="item.icon"
                                        :size="20"
                                        :stroke-width="1.9"
                                        aria-hidden="true"
                                    />
                                </span>

                                <div class="home-action-card__text">
                                    <strong>{{ item.title }}</strong>
                                    <span>{{ item.subtitle }}</span>
                                </div>

                                <ChevronRight
                                    :size="16"
                                    class="home-action-card__arrow"
                                    aria-hidden="true"
                                />
                            </Link>
                        </div>
                    </section>

                    <!-- Unified Clinic Info + First Visit Guide -->
                    <section
                        id="timings"
                        class="home-info-band"
                        aria-label="Clinic hours and info"
                    >
                        <article class="home-card home-clinic-card">
                            <div class="home-clinic-card__top">
                                <div
                                    v-if="props.clinic.doctorName"
                                    class="home-doctor-row"
                                >
                                    <span class="home-doctor-row__avatar">
                                        <User :size="20" aria-hidden="true" />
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
                                        <Clock :size="20" aria-hidden="true" />
                                    </span>
                                    <div>
                                        <small>Clinic Schedule</small>
                                        <h2>
                                            Consultation Hours &amp; Contact
                                        </h2>
                                    </div>
                                </div>
                            </div>

                            <!-- Morning & Evening Sessions -->
                            <div class="home-sessions-grid">
                                <div
                                    class="home-session-tile"
                                    :class="{
                                        'is-open-now':
                                            currentSessionState.active ===
                                            'morning',
                                    }"
                                >
                                    <span
                                        class="home-session-tile__icon tone-amber"
                                    >
                                        <Sun :size="18" aria-hidden="true" />
                                    </span>
                                    <div class="home-session-tile__copy">
                                        <div class="home-session-tile__label">
                                            <small>Morning OPD</small>
                                            <span
                                                v-if="
                                                    currentSessionState.active ===
                                                    'morning'
                                                "
                                                class="home-open-pill"
                                                >Open Now</span
                                            >
                                        </div>
                                        <strong class="tabular">
                                            {{
                                                formatTime(
                                                    props.schedule
                                                        .morningOpening,
                                                )
                                            }}
                                            –
                                            {{
                                                formatTime(
                                                    props.schedule
                                                        .morningClosing,
                                                )
                                            }}
                                        </strong>
                                    </div>
                                </div>

                                <div
                                    class="home-session-tile"
                                    :class="{
                                        'is-open-now':
                                            currentSessionState.active ===
                                            'evening',
                                    }"
                                >
                                    <span
                                        class="home-session-tile__icon tone-lavender"
                                    >
                                        <Moon :size="18" aria-hidden="true" />
                                    </span>
                                    <div class="home-session-tile__copy">
                                        <div class="home-session-tile__label">
                                            <small>Evening OPD</small>
                                            <span
                                                v-if="
                                                    currentSessionState.active ===
                                                    'evening'
                                                "
                                                class="home-open-pill"
                                                >Open Now</span
                                            >
                                        </div>
                                        <strong class="tabular">
                                            {{
                                                formatTime(
                                                    props.schedule
                                                        .eveningOpening,
                                                )
                                            }}
                                            –
                                            {{
                                                formatTime(
                                                    props.schedule
                                                        .eveningClosing,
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
                                    <span
                                        class="home-contact-item__icon tone-sky"
                                    >
                                        <MapPin :size="15" aria-hidden="true" />
                                    </span>
                                    <div class="home-contact-item__copy">
                                        <small>Clinic Address</small>
                                        <span>{{ props.clinic.address }}</span>
                                    </div>
                                    <a
                                        v-if="mapsHref"
                                        :href="mapsHref"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="home-maps-link"
                                    >
                                        <span>Directions</span>
                                        <ArrowUpRight
                                            :size="13"
                                            aria-hidden="true"
                                        />
                                    </a>
                                </div>

                                <a
                                    v-if="phoneHref && props.clinic.phone"
                                    :href="phoneHref"
                                    class="home-contact-item home-contact-item--link"
                                >
                                    <span
                                        class="home-contact-item__icon tone-mint"
                                    >
                                        <Phone :size="15" aria-hidden="true" />
                                    </span>
                                    <div class="home-contact-item__copy">
                                        <small>Reception Desk</small>
                                        <span class="tabular">{{
                                            props.clinic.phone
                                        }}</span>
                                    </div>
                                </a>

                                <a
                                    v-if="props.clinic.email"
                                    :href="`mailto:${props.clinic.email}`"
                                    class="home-contact-item home-contact-item--link"
                                >
                                    <span
                                        class="home-contact-item__icon tone-rose"
                                    >
                                        <Mail :size="15" aria-hidden="true" />
                                    </span>
                                    <div class="home-contact-item__copy">
                                        <small>Email</small>
                                        <span>{{ props.clinic.email }}</span>
                                    </div>
                                </a>
                            </div>
                        </article>

                        <!-- Right: First-Visit 3-Step Guide -->
                        <aside
                            id="visit-guide"
                            class="home-card home-guide-card"
                        >
                            <div class="home-guide-card__head">
                                <span class="home-eyebrow">First Visit</span>
                                <h2>How It Works</h2>
                            </div>

                            <ol class="home-steps-list">
                                <li
                                    v-for="item in onboardingSteps"
                                    :key="item.step"
                                    class="home-step-card"
                                >
                                    <span class="home-step-card__num">{{
                                        item.step
                                    }}</span>
                                    <div>
                                        <h3>{{ item.title }}</h3>
                                        <p>{{ item.text }}</p>
                                    </div>
                                </li>
                            </ol>

                            <div class="home-guide-card__note">
                                <Info :size="15" aria-hidden="true" />
                                <span>
                                    New clinic accounts are created at our
                                    reception desk to keep your health records
                                    accurate.
                                </span>
                            </div>
                        </aside>
                    </section>
                </div>
            </section>
        </main>

        <!-- Minimal Footer -->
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
    min-height: 100vh;
    background: transparent;
    color: var(--mc-ink);
    font-family: var(--mc-font-sans);
    display: flex;
    flex-direction: column;
    overflow-x: clip;
}

.tabular {
    font-variant-numeric: tabular-nums;
}

.tone-sky {
    background: var(--mc-badge-sky-bg);
    color: var(--mc-badge-sky-ink);
}

.tone-mint {
    background: var(--mc-badge-mint-bg);
    color: var(--mc-badge-mint-ink);
}

.tone-rose {
    background: var(--mc-badge-rose-bg);
    color: var(--mc-badge-rose-ink);
}

.tone-lavender {
    background: var(--mc-badge-lavender-bg);
    color: var(--mc-badge-lavender-ink);
}

.tone-amber {
    background: var(--mc-badge-amber-bg);
    color: var(--mc-badge-amber-ink);
}

#timings,
#services,
#visit-guide {
    scroll-margin-top: 5.25rem;
}

/* Sticky 68px Solid Opaque Header */
.home-header {
    position: sticky;
    top: 0;
    z-index: 40;
    min-height: 68px;
    background-color: var(--mc-surface, #ffffff);
    background-image: none;
    backdrop-filter: none;
    -webkit-backdrop-filter: none;
    border-bottom: 1px solid var(--mc-line);
    display: flex;
    align-items: center;
    transition:
        box-shadow 0.2s ease,
        border-color 0.2s ease;
}

:global(html.app-dark .home-header) {
    background-color: var(--mc-surface, #11191c);
}

.home-header.is-scrolled {
    border-bottom-color: var(--mc-line-strong);
    box-shadow: var(--mc-glass-shadow);
}

.home-header__inner {
    width: min(100%, 74rem);
    margin: 0 auto;
    padding: 0.65rem 1.25rem;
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
    width: 2.4rem;
    height: 2.4rem;
    padding: 0.16rem;
    border-radius: 11px;
    border: 1px solid var(--mc-line);
    background: #ffffff;
    object-fit: contain;
    flex-shrink: 0;
}

.home-brand__logo.is-wide {
    width: auto;
    height: 2.75rem;
    max-width: 14rem;
    padding: 0;
    border: none;
    border-radius: 0;
    background: transparent;
}

.home-brand__mark {
    width: 2.3rem;
    height: 2.3rem;
    flex-shrink: 0;
}

.home-brand__copy {
    display: flex;
    flex-direction: column;
    gap: 0.06rem;
    min-width: 0;
}

.home-brand__name {
    font-size: 1.04rem;
    font-weight: 700;
    letter-spacing: -0.025em;
    color: var(--mc-ink);
    line-height: 1.2;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.home-brand__sub {
    font-size: 0.74rem;
    font-weight: 600;
    color: var(--mc-brand);
    line-height: 1.2;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.home-anchor-nav {
    display: flex;
    align-items: center;
    gap: 0.25rem;
}

.home-anchor-link {
    padding: 0.42rem 0.85rem;
    border-radius: 999px;
    font-size: 0.86rem;
    font-weight: 600;
    color: var(--mc-ink-2);
    text-decoration: none;
    white-space: nowrap;
    transition:
        background-color 0.15s ease,
        color 0.15s ease;
}

.home-anchor-link:hover {
    color: var(--mc-ink);
    background: var(--mc-glass-bg-subtle);
}

.home-header__nav {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    flex-shrink: 0;
}

.home-phone-link {
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    height: 38px;
    padding: 0 0.95rem;
    border-radius: 999px;
    background: var(--mc-surface);
    border: 1px solid var(--mc-line-strong);
    color: var(--mc-ink);
    font-size: 0.84rem;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    text-decoration: none;
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease,
        color 0.15s ease;
}

.home-phone-link svg {
    color: var(--mc-brand);
    flex-shrink: 0;
}

.home-phone-link:hover {
    border-color: var(--mc-brand-border);
    background: var(--mc-brand-soft);
    color: var(--mc-brand);
}

.home-theme-btn {
    width: 38px;
    height: 38px;
    border-radius: 999px;
    border: 1px solid var(--mc-line-strong);
    background: var(--mc-surface);
    color: var(--mc-ink-2);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    flex-shrink: 0;
    transition:
        background-color 0.15s ease,
        color 0.15s ease,
        border-color 0.15s ease;
}

.home-theme-btn:hover {
    background: var(--mc-subtle);
    color: var(--mc-ink);
}

.home-login-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    height: 38px;
    padding: 0 1.15rem;
    border-radius: 999px;
    background: var(--mc-pill-dark);
    border: 1px solid var(--mc-pill-dark);
    color: var(--mc-pill-dark-ink);
    font-size: 0.85rem;
    font-weight: 600;
    letter-spacing: -0.01em;
    text-decoration: none;
    white-space: nowrap;
    transition: opacity 0.15s ease;
}

.home-login-btn__label-short {
    display: none;
}

.home-login-btn:hover {
    opacity: 0.88;
}

/* Main Bands */
.home-main {
    flex: 1 1 auto;
    display: flex;
    flex-direction: column;
}

.home-container {
    width: min(100%, 74rem);
    margin: 0 auto;
    padding: 0 1.25rem;
}

.home-container--stack {
    display: flex;
    flex-direction: column;
    gap: 2.75rem;
}

.home-hero-band {
    padding: clamp(2rem, 4.2vw, 3.5rem) 0 clamp(1.75rem, 3.5vw, 2.75rem);
}

.home-canvas-band {
    padding: clamp(0.5rem, 1.5vw, 1.25rem) 0 clamp(3rem, 5vw, 4rem);
    flex: 1 1 auto;
}

/* Notice */
.home-notice {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.85rem 1.15rem;
    margin-bottom: 1.5rem;
    border-radius: var(--mc-radius-inner);
    background: var(--mc-warn-bg);
    border: 1px solid var(--mc-warn-border);
    color: var(--mc-warn-ink);
}

.home-notice__icon {
    width: 2rem;
    height: 2rem;
    border-radius: 10px;
    background: var(--mc-badge-amber-bg);
    color: var(--mc-badge-amber-ink);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.home-notice p {
    margin: 0;
    font-size: 0.88rem;
    font-weight: 600;
    line-height: 1.48;
}

/* Split Hero */
.home-hero {
    display: grid;
    grid-template-columns: minmax(0, 1.05fr) minmax(0, 0.95fr);
    gap: clamp(2rem, 4vw, 3.5rem);
    align-items: center;
}

.home-hero__copy {
    display: flex;
    flex-direction: column;
    gap: 1.1rem;
    min-width: 0;
}

.home-hero__meta {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.home-status-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.36rem 0.88rem;
    border-radius: 999px;
    background-color: var(--mc-glass-bg-strong);
    border: 1px solid var(--mc-glass-border);
    color: var(--mc-brand);
    font-size: 0.78rem;
    font-weight: 600;
    box-shadow: var(--mc-glass-shadow);
}

.home-status-badge__dot {
    width: 0.46rem;
    height: 0.46rem;
    border-radius: 50%;
    background: #10b981;
    box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.2);
}

.home-status-badge.is-paused {
    background: var(--mc-warn-bg);
    border-color: var(--mc-warn-border);
    color: var(--mc-warn-ink);
}

.home-status-badge.is-paused .home-status-badge__dot {
    background: #d97706;
    box-shadow: 0 0 0 3px rgba(217, 119, 6, 0.2);
}

.home-meta-chip {
    font-size: 0.78rem;
    font-weight: 600;
    color: var(--mc-ink-2);
    padding: 0.36rem 0.88rem;
    border-radius: 999px;
    background-color: var(--mc-glass-bg);
    border: 1px solid var(--mc-glass-border);
}

.home-hero__title {
    margin: 0;
    font-family: var(--mc-font-display);
    font-size: clamp(2.15rem, 3.8vw, 3.1rem);
    font-weight: 700;
    line-height: 1.09;
    letter-spacing: -0.036em;
    color: var(--mc-ink);
    text-wrap: balance;
}

.home-hero__title span {
    color: var(--mc-brand);
}

.home-hero__lead {
    margin: 0;
    font-size: 1rem;
    line-height: 1.64;
    color: var(--mc-ink-2);
    max-width: 34rem;
}

.home-hero__actions {
    display: flex;
    align-items: center;
    gap: 0.72rem;
    flex-wrap: wrap;
    margin-top: 0.2rem;
}

.home-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    height: 46px;
    padding: 0 1.45rem;
    border-radius: 999px;
    font-size: 0.9rem;
    font-weight: 600;
    letter-spacing: -0.01em;
    text-decoration: none;
    white-space: nowrap;
    transition:
        background-color 0.15s ease,
        border-color 0.15s ease,
        color 0.15s ease,
        opacity 0.15s ease,
        transform 0.14s ease;
}

.home-btn--primary {
    background: var(--mc-pill-dark);
    border: 1px solid var(--mc-pill-dark);
    color: var(--mc-pill-dark-ink);
}

.home-btn--primary:hover {
    opacity: 0.9;
    transform: translateY(-1px);
}

.home-btn--secondary {
    background-color: var(--mc-glass-bg-strong);
    background-image: var(--mc-glass-sheen);
    color: var(--mc-ink);
    border: 1px solid var(--mc-line-strong);
    box-shadow: var(--mc-glass-shadow);
}

.home-btn--secondary:hover {
    border-color: var(--mc-brand-border);
    background-color: var(--mc-brand-soft);
    color: var(--mc-brand);
}

.home-btn-live-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #10b981;
    box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.24);
    animation: home-pulse 2.2s infinite;
    flex-shrink: 0;
}

@keyframes home-pulse {
    0% {
        box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.45);
    }
    70% {
        box-shadow: 0 0 0 7px rgba(16, 185, 129, 0);
    }
    100% {
        box-shadow: 0 0 0 0 rgba(16, 185, 129, 0);
    }
}

.home-trust-row {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.home-trust-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.36rem;
    padding: 0.3rem 0.72rem;
    border-radius: 999px;
    background: var(--mc-glass-bg);
    border: 1px solid var(--mc-glass-border);
    font-size: 0.76rem;
    font-weight: 600;
    color: var(--mc-ink-2);
}

.home-trust-chip svg {
    color: var(--mc-brand);
    flex-shrink: 0;
}

.home-hero__helper {
    margin: 0;
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
    font-size: 0.84rem;
    color: var(--mc-ink-3);
}

.home-hero__helper a {
    color: var(--mc-brand);
    font-weight: 600;
    text-decoration: none;
}

.home-hero__helper a:hover {
    text-decoration: underline;
    text-underline-offset: 2px;
}

.home-hero__visual {
    display: flex;
    justify-content: center;
    min-width: 0;
}

.home-hero__artwork {
    width: 100%;
    max-width: 28rem;
}

/* Section Headers */
.home-section__head {
    margin-bottom: 1.1rem;
}

.home-section__head h2 {
    margin: 0;
    font-family: var(--mc-font-display);
    font-size: clamp(1.32rem, 2.2vw, 1.65rem);
    font-weight: 700;
    letter-spacing: -0.028em;
    color: var(--mc-ink);
}

.home-section__head p {
    margin: 0.28rem 0 0;
    font-size: 0.9rem;
    color: var(--mc-ink-2);
}

/* 4-Column Quick Action Cards */
.home-actions-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 1rem;
}

.home-action-card {
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
    padding: 1.25rem;
    border-radius: var(--mc-radius-card, 20px);
    background-color: var(--mc-glass-bg);
    background-image: var(--mc-glass-sheen);
    border: 1px solid var(--mc-glass-border);
    box-shadow: var(--mc-glass-shadow);
    text-decoration: none;
    color: inherit;
    position: relative;
    transition:
        transform 0.16s ease,
        border-color 0.16s ease,
        box-shadow 0.16s ease;
}

.home-action-card:hover {
    transform: translateY(-2px);
    border-color: var(--mc-brand-border);
    box-shadow: var(--mc-glass-shadow-hover);
}

.home-action-card__icon {
    width: 44px;
    height: 44px;
    border-radius: 13px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.home-action-card__text {
    display: flex;
    flex-direction: column;
    gap: 0.22rem;
    min-width: 0;
}

.home-action-card__text strong {
    font-size: 0.96rem;
    font-weight: 700;
    letter-spacing: -0.015em;
    color: var(--mc-ink);
}

.home-action-card__text span {
    font-size: 0.82rem;
    line-height: 1.48;
    color: var(--mc-ink-2);
}

.home-action-card__arrow {
    position: absolute;
    top: 1.25rem;
    right: 1.15rem;
    color: var(--mc-ink-3);
    transition:
        transform 0.15s ease,
        color 0.15s ease;
}

.home-action-card:hover .home-action-card__arrow {
    color: var(--mc-brand);
    transform: translateX(2px);
}

/* Info + First-Visit Band */
.home-info-band {
    display: grid;
    grid-template-columns: minmax(0, 1.32fr) minmax(0, 0.9fr);
    gap: 1.25rem;
    align-items: stretch;
}

.home-card {
    background-color: var(--mc-glass-bg);
    background-image: var(--mc-glass-sheen);
    border: 1px solid var(--mc-glass-border);
    border-radius: var(--mc-radius-card, 20px);
    box-shadow: var(--mc-glass-shadow);
    padding: 1.55rem;
}

.home-clinic-card {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
}

.home-doctor-row {
    display: flex;
    align-items: center;
    gap: 0.95rem;
}

.home-doctor-row__avatar {
    width: 48px;
    height: 48px;
    border-radius: 14px;
    background: var(--mc-brand-soft);
    border: 1px solid var(--mc-brand-border);
    color: var(--mc-brand);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.home-doctor-row small {
    display: block;
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: var(--mc-brand);
}

.home-doctor-row h2 {
    margin: 0.12rem 0 0;
    font-family: var(--mc-font-display);
    font-size: 1.26rem;
    font-weight: 700;
    letter-spacing: -0.024em;
    color: var(--mc-ink);
}

.home-doctor-row p {
    margin: 0.14rem 0 0;
    font-size: 0.84rem;
    color: var(--mc-ink-2);
}

.home-sessions-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.85rem;
}

.home-session-tile {
    display: flex;
    align-items: center;
    gap: 0.8rem;
    padding: 0.95rem 1rem;
    border-radius: var(--mc-radius-inner, 14px);
    background: var(--mc-subtle);
    border: 1px solid var(--mc-line);
    min-width: 0;
}

.home-session-tile.is-open-now {
    background: var(--mc-brand-soft);
    border-color: var(--mc-brand-border);
}

.home-session-tile__icon {
    width: 38px;
    height: 38px;
    border-radius: 11px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.home-session-tile__copy {
    display: flex;
    flex-direction: column;
    gap: 0.18rem;
    min-width: 0;
}

.home-session-tile__label {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
}

.home-session-tile__copy small {
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--mc-ink-3);
}

.home-open-pill {
    font-size: 0.65rem;
    font-weight: 700;
    padding: 0.12rem 0.45rem;
    border-radius: 999px;
    background: var(--mc-brand);
    color: #ffffff;
}

.home-session-tile__copy strong {
    font-size: 0.9rem;
    font-weight: 700;
    color: var(--mc-ink);
}

.home-contact-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.7rem;
}

.home-contact-item {
    display: flex;
    align-items: center;
    gap: 0.72rem;
    padding: 0.8rem 0.92rem;
    border-radius: var(--mc-radius-inner, 14px);
    background: var(--mc-surface);
    border: 1px solid var(--mc-line);
    color: inherit;
    text-decoration: none;
    min-width: 0;
}

.home-contact-item--full {
    grid-column: 1 / -1;
}

.home-contact-item--link:hover {
    border-color: var(--mc-brand-border);
    background: var(--mc-brand-soft);
}

.home-contact-item__icon {
    width: 34px;
    height: 34px;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.home-contact-item__copy {
    display: flex;
    flex-direction: column;
    gap: 0.08rem;
    min-width: 0;
    flex: 1;
}

.home-contact-item__copy small {
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--mc-ink-3);
}

.home-contact-item__copy span {
    font-size: 0.84rem;
    font-weight: 600;
    color: var(--mc-ink);
    overflow-wrap: anywhere;
}

.home-maps-link {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.34rem 0.72rem;
    border-radius: 999px;
    border: 1px solid var(--mc-brand-border);
    background: var(--mc-brand-soft);
    color: var(--mc-brand);
    font-size: 0.76rem;
    font-weight: 600;
    text-decoration: none;
    white-space: nowrap;
    flex-shrink: 0;
}

.home-maps-link:hover {
    opacity: 0.88;
}

/* First Visit Guide */
.home-guide-card {
    display: flex;
    flex-direction: column;
    gap: 1.15rem;
}

.home-eyebrow {
    display: inline-flex;
    align-items: center;
    align-self: flex-start;
    padding: 0.26rem 0.68rem;
    border-radius: 999px;
    background: var(--mc-brand-soft);
    border: 1px solid var(--mc-brand-border);
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: var(--mc-brand);
}

.home-guide-card__head h2 {
    margin: 0.45rem 0 0;
    font-family: var(--mc-font-display);
    font-size: 1.32rem;
    font-weight: 700;
    letter-spacing: -0.025em;
    color: var(--mc-ink);
}

.home-steps-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.home-step-card {
    display: grid;
    grid-template-columns: 36px minmax(0, 1fr);
    gap: 0.82rem;
    padding: 0.88rem 0.95rem;
    border-radius: var(--mc-radius-inner, 14px);
    background: var(--mc-subtle);
    border: 1px solid var(--mc-line);
    align-items: start;
}

.home-step-card__num {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    background: var(--mc-badge-mint-bg);
    color: var(--mc-badge-mint-ink);
    font-size: 0.78rem;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.home-step-card h3 {
    margin: 0;
    font-family: var(--mc-font-display);
    font-size: 0.95rem;
    font-weight: 700;
    color: var(--mc-ink);
}

.home-step-card p {
    margin: 0.18rem 0 0;
    font-size: 0.82rem;
    line-height: 1.48;
    color: var(--mc-ink-2);
}

.home-guide-card__note {
    margin-top: auto;
    display: flex;
    align-items: flex-start;
    gap: 0.55rem;
    padding: 0.78rem 0.9rem;
    border-radius: 12px;
    background: var(--mc-surface);
    border: 1px solid var(--mc-line);
    font-size: 0.79rem;
    line-height: 1.5;
    color: var(--mc-ink-2);
}

.home-guide-card__note svg {
    color: var(--mc-brand);
    flex-shrink: 0;
    margin-top: 2px;
}

/* Footer */
.home-footer {
    border-top: 1px solid var(--mc-line);
    background-color: var(--mc-glass-bg);
    padding: 1.4rem 1.25rem;
}

.home-footer__inner {
    width: min(100%, 74rem);
    margin: 0 auto;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
}

.home-footer__copy {
    margin: 0;
    font-size: 0.84rem;
    color: var(--mc-ink-2);
}

.home-footer__links {
    display: inline-flex;
    align-items: center;
    gap: 0.55rem;
    flex-wrap: wrap;
    font-size: 0.84rem;
    font-weight: 600;
}

.home-footer__links a {
    color: var(--mc-ink-2);
    text-decoration: none;
}

.home-footer__links a:hover {
    color: var(--mc-brand);
}

.home-footer__credit {
    margin-top: 0.85rem;
    text-align: center;
}

/* Responsive */
@media (max-width: 1024px) {
    .home-actions-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .home-info-band {
        grid-template-columns: minmax(0, 1fr);
    }
}

@media (max-width: 900px) {
    .home-anchor-nav {
        display: none;
    }

    .home-hero {
        grid-template-columns: minmax(0, 1fr);
        gap: 2rem;
    }

    .home-hero__artwork {
        max-width: 24rem;
    }
}

@media (max-width: 640px) {
    .home-header__inner {
        padding: 0.55rem 0.9rem;
        gap: 0.6rem;
    }

    .home-brand__name {
        white-space: normal;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
        font-size: 0.94rem;
        line-height: 1.15;
    }

    .home-phone-link {
        display: none;
    }

    .home-theme-btn {
        width: 34px;
        height: 34px;
    }

    .home-login-btn {
        height: 34px;
        padding: 0 0.85rem;
        font-size: 0.8rem;
    }

    .home-container {
        padding: 0 0.95rem;
    }

    .home-actions-grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 0.7rem;
    }

    .home-action-card {
        flex-direction: row;
        align-items: center;
        padding: 0.95rem 1rem;
        padding-right: 2.35rem;
    }

    .home-action-card__arrow {
        top: 50%;
        transform: translateY(-50%);
    }

    .home-card {
        padding: 1.15rem;
    }

    .home-contact-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .home-contact-item--full {
        flex-wrap: wrap;
    }

    .home-hero__actions .home-btn {
        flex: 1 1 auto;
        min-width: 0;
        padding: 0 1.1rem;
        font-size: 0.86rem;
    }

    .home-footer__inner {
        flex-direction: column;
        text-align: center;
        gap: 0.55rem;
    }
}

@media (max-width: 520px) {
    .home-brand__sub {
        display: none;
    }
}

@media (max-width: 480px) {
    .home-login-btn__label-full {
        display: none;
    }

    .home-login-btn__label-short {
        display: inline;
    }

    .home-session-tile {
        padding: 0.78rem 0.75rem;
        gap: 0.55rem;
    }

    .home-session-tile__icon {
        width: 32px;
        height: 32px;
    }

    .home-session-tile__copy strong {
        font-size: 0.8rem;
    }
}

@media (max-width: 340px) {
    .home-sessions-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>
