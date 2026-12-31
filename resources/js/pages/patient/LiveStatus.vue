<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { useEchoPublic } from '@laravel/echo-vue';
import Button from 'primevue/button';
import Tag from 'primevue/tag';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';

type QueueItem = {
    token: string;
    sequence: number;
    status: 'running' | 'pending' | 'on_hold' | 'complete';
    isPatient: boolean;
};

type PatientApt = {
    id: number;
    patientName?: string | null;
    token: string;
    session: 'Morning' | 'Evening';
    status: 'running' | 'pending' | 'on_hold' | 'complete';
    queuePosition: number;
    onHold: boolean;
};

type QueueTab = 'pending' | 'on_hold' | 'complete';

const props = defineProps<{
    today: string;
    todayFormatted: string;
    currentSession: 'Morning' | 'Evening';
    morningTimings: string | null;
    eveningTimings: string | null;
    isMorningClosed: boolean;
    isEveningClosed: boolean;
    isMorningRunning?: boolean;
    isEveningRunning?: boolean;
    noticeEnabled: boolean;
    noticeText: string | null;
    morningRunningToken: string | null;
    eveningRunningToken: string | null;
    morningQueue: QueueItem[];
    eveningQueue: QueueItem[];
    patientAppointmentToday: PatientApt | null;
    patientAppointmentsToday?: PatientApt[];
}>();

const reloadProps = [
    'currentSession',
    'morningTimings',
    'eveningTimings',
    'isMorningClosed',
    'isEveningClosed',
    'isMorningRunning',
    'isEveningRunning',
    'noticeEnabled',
    'noticeText',
    'morningRunningToken',
    'eveningRunningToken',
    'morningQueue',
    'eveningQueue',
    'patientAppointmentToday',
    'patientAppointmentsToday',
];

type CompactQueueTuple = [string, number, 'r' | 'p' | 'h' | 'c'];

type WsQueueSnapshot = {
    today: string;
    todayFormatted: string;
    currentSession: 'Morning' | 'Evening';
    morningTimings: string | null;
    eveningTimings: string | null;
    isMorningClosed: boolean;
    isEveningClosed: boolean;
    isMorningRunning: boolean;
    isEveningRunning: boolean;
    noticeEnabled: boolean;
    noticeText: string | null;
    morningRunningToken: string | null;
    eveningRunningToken: string | null;
    m: CompactQueueTuple[];
    e: CompactQueueTuple[];
};

type QueueUpdatedEvent = {
    session?: string;
    affectsPublicQueue?: boolean;
    affectsBooking?: boolean;
    snapshot?: WsQueueSnapshot | null;
};

const selectedSession = ref<'Morning' | 'Evening'>(props.currentSession);
const selectedPatientAptIndex = ref(0);
const activeQueueTab = ref<QueueTab>('pending');
const isRefreshing = ref(false);
const lastSyncedAt = ref<Date>(new Date());
const wsSnapshot = ref<WsQueueSnapshot | null>(null);

const basePatientAppointments = computed<PatientApt[]>(() => {
    if (
        props.patientAppointmentsToday &&
        props.patientAppointmentsToday.length > 0
    ) {
        return props.patientAppointmentsToday;
    }

    return props.patientAppointmentToday ? [props.patientAppointmentToday] : [];
});

const patientTokensBySession = computed<Record<'Morning' | 'Evening', Set<string>>>(
    () => {
        const morning = new Set<string>();
        const evening = new Set<string>();

        for (const apt of basePatientAppointments.value) {
            if (apt.session === 'Evening') {
                evening.add(String(apt.token));
            } else {
                morning.add(String(apt.token));
            }
        }

        for (const item of props.morningQueue) {
            if (item.isPatient) {
                morning.add(String(item.token));
            }
        }

        for (const item of props.eveningQueue) {
            if (item.isPatient) {
                evening.add(String(item.token));
            }
        }

        return { Morning: morning, Evening: evening };
    },
);

function decodeCompactQueue(
    tuples: CompactQueueTuple[],
    session: 'Morning' | 'Evening',
): QueueItem[] {
    const owned = patientTokensBySession.value[session];

    return tuples.map(([token, sequence, code]) => ({
        token,
        sequence,
        status:
            code === 'r'
                ? 'running'
                : code === 'h'
                  ? 'on_hold'
                  : code === 'c'
                    ? 'complete'
                    : 'pending',
        isPatient: owned.has(String(token)),
    }));
}

const liveCurrentSession = computed<'Morning' | 'Evening'>(
    () => wsSnapshot.value?.currentSession ?? props.currentSession,
);
const liveTodayFormatted = computed<string>(
    () => wsSnapshot.value?.todayFormatted ?? props.todayFormatted,
);
const liveMorningTimings = computed<string | null>(
    () =>
        wsSnapshot.value !== null
            ? wsSnapshot.value.morningTimings
            : props.morningTimings,
);
const liveEveningTimings = computed<string | null>(
    () =>
        wsSnapshot.value !== null
            ? wsSnapshot.value.eveningTimings
            : props.eveningTimings,
);
const liveIsMorningClosed = computed<boolean>(
    () => wsSnapshot.value?.isMorningClosed ?? props.isMorningClosed,
);
const liveIsEveningClosed = computed<boolean>(
    () => wsSnapshot.value?.isEveningClosed ?? props.isEveningClosed,
);
const liveNoticeEnabled = computed<boolean>(
    () => wsSnapshot.value?.noticeEnabled ?? props.noticeEnabled,
);
const liveNoticeText = computed<string | null>(
    () =>
        wsSnapshot.value !== null
            ? wsSnapshot.value.noticeText
            : props.noticeText,
);
const liveMorningRunningToken = computed<string | null>(
    () =>
        wsSnapshot.value !== null
            ? wsSnapshot.value.morningRunningToken
            : props.morningRunningToken,
);
const liveEveningRunningToken = computed<string | null>(
    () =>
        wsSnapshot.value !== null
            ? wsSnapshot.value.eveningRunningToken
            : props.eveningRunningToken,
);
const liveMorningQueue = computed<QueueItem[]>(() =>
    wsSnapshot.value
        ? decodeCompactQueue(wsSnapshot.value.m, 'Morning')
        : props.morningQueue,
);
const liveEveningQueue = computed<QueueItem[]>(() =>
    wsSnapshot.value
        ? decodeCompactQueue(wsSnapshot.value.e, 'Evening')
        : props.eveningQueue,
);

const allPatientAppointments = computed<PatientApt[]>(() => {
    const base = basePatientAppointments.value;

    if (!wsSnapshot.value || base.length === 0) {
        return base;
    }

    return base.map((apt) => {
        const sessionQueue =
            apt.session === 'Evening'
                ? liveEveningQueue.value
                : liveMorningQueue.value;
        const matched = sessionQueue.find(
            (q) => String(q.token) === String(apt.token),
        );

        if (!matched) {
            return apt;
        }

        const queuePosition = sessionQueue.filter(
            (q) => q.status === 'pending' && q.sequence < matched.sequence,
        ).length;

        return {
            ...apt,
            status: matched.status,
            onHold: matched.status === 'on_hold',
            queuePosition,
        };
    });
});

const activePatientAppointment = computed<PatientApt | null>(() => {
    return (
        allPatientAppointments.value[selectedPatientAptIndex.value] ??
        allPatientAppointments.value[0] ??
        null
    );
});

watch(liveCurrentSession, (newSession) => {
    selectedSession.value = newSession;
});

watch(selectedSession, (session) => {
    const matchIndex = allPatientAppointments.value.findIndex(
        (apt) => apt.session === session,
    );

    if (matchIndex !== -1) {
        selectedPatientAptIndex.value = matchIndex;
    }

    activeQueueTab.value = 'pending';
});

let isPageActive = true;
let fallbackReloadTimer: ReturnType<typeof setTimeout> | null = null;
let missedUpdateWhileHidden = false;

function reloadLiveQueue(): void {
    if (!isPageActive) {
        return;
    }

    if (fallbackReloadTimer) {
        clearTimeout(fallbackReloadTimer);
        fallbackReloadTimer = null;
    }

    missedUpdateWhileHidden = false;
    isRefreshing.value = true;
    router.reload({
        only: reloadProps,
        onSuccess: () => {
            wsSnapshot.value = null;
        },
        onFinish: () => {
            isRefreshing.value = false;
            lastSyncedAt.value = new Date();
            nowTick.value = Date.now();
        },
    });
}

function scheduleFallbackReload(): void {
    if (!isPageActive || fallbackReloadTimer) {
        return;
    }

    const jitterMs = 350 + Math.floor(Math.random() * 1100);
    fallbackReloadTimer = setTimeout(() => {
        fallbackReloadTimer = null;

        if (!isPageActive) {
            return;
        }

        if (document.visibilityState !== 'visible') {
            missedUpdateWhileHidden = true;

            return;
        }

        reloadLiveQueue();
    }, jitterMs);
}

const handleVisibilityChange = (): void => {
    if (document.visibilityState === 'visible') {
        updateNowMinutes();

        if (missedUpdateWhileHidden) {
            scheduleFallbackReload();
        }
    }
};

// Track dedicated live-status viewer count in Reverb (zero events broadcast on this channel)
useEchoPublic('live-status-viewers', '.Ping', () => {});

// Listen to real-time updates via Laravel Reverb with zero-HTTP direct snapshot hydration
useEchoPublic<QueueUpdatedEvent>('live-queue', 'QueueUpdated', (event) => {
    if (!isPageActive) {
        return;
    }

    if (event && event.affectsPublicQueue === false) {
        return;
    }

    if (event?.snapshot) {
        wsSnapshot.value = event.snapshot;
        lastSyncedAt.value = new Date();
        nowTick.value = Date.now();

        // Only if this logged-in patient's own booked token disappeared (deleted/rescheduled), sync their personal list
        const missingOwnedToken = basePatientAppointments.value.some((apt) => {
            const list =
                apt.session === 'Evening'
                    ? event.snapshot!.e
                    : event.snapshot!.m;

            return !list.some(([token]) => String(token) === String(apt.token));
        });

        if (missingOwnedToken) {
            scheduleFallbackReload();
        }

        return;
    }

    if (document.visibilityState !== 'visible') {
        missedUpdateWhileHidden = true;

        return;
    }

    scheduleFallbackReload();
});

const activeQueue = computed(() =>
    selectedSession.value === 'Morning'
        ? liveMorningQueue.value
        : liveEveningQueue.value,
);

const runningToken = computed(() =>
    selectedSession.value === 'Morning'
        ? liveMorningRunningToken.value
        : liveEveningRunningToken.value,
);

const activeTimings = computed(() =>
    selectedSession.value === 'Morning'
        ? liveMorningTimings.value
        : liveEveningTimings.value,
);

const isActiveSessionClosed = computed(() =>
    selectedSession.value === 'Morning'
        ? liveIsMorningClosed.value
        : liveIsEveningClosed.value,
);

const visiblePatientAppointment = computed<PatientApt | null>(() => {
    if (
        activePatientAppointment.value &&
        activePatientAppointment.value.session === selectedSession.value
    ) {
        return activePatientAppointment.value;
    }

    return null;
});

const pendingQueue = computed(() =>
    activeQueue.value.filter((q) => q.status === 'pending'),
);
const nextUpItem = computed<QueueItem | null>(
    () => pendingQueue.value[0] ?? null,
);
const remainingPendingQueue = computed<QueueItem[]>(() =>
    pendingQueue.value.slice(1),
);
const heldQueue = computed(() =>
    activeQueue.value.filter((q) => q.status === 'on_hold'),
);
const completedQueue = computed(() =>
    activeQueue.value.filter((q) => q.status === 'complete'),
);

const sessionProgressPercent = computed(() => {
    const total = activeQueue.value.length;

    if (total === 0) {
        return 0;
    }

    return Math.round((completedQueue.value.length / total) * 100);
});

const timeToMinutes = (timeStr: string): number => {
    const [time, modifier] = timeStr.trim().split(' ');
    const [rawHours, minutes] = time.split(':').map(Number);
    let hours = rawHours;

    if (hours === 12) {
        hours = 0;
    }

    if (modifier?.toUpperCase() === 'PM') {
        hours += 12;
    }

    return hours * 60 + (minutes || 0);
};

const getMsUntilTransition = (): number | null => {
    const timings =
        liveCurrentSession.value === 'Morning'
            ? liveMorningTimings.value
            : liveEveningTimings.value;

    if (!timings) {
        return null;
    }

    try {
        const parts = timings.split('-');
        const endStr = parts[1]?.trim();

        if (!endStr) {
            return null;
        }

        const endMinutes = timeToMinutes(endStr);

        const nowString = new Date().toLocaleTimeString('en-US', {
            timeZone: 'Asia/Kolkata',
            hour12: false,
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
        });
        const [nowHours, nowMins, nowSecs] = nowString.split(':').map(Number);
        const currentMinutes = nowHours * 60 + nowMins + nowSecs / 60;

        const diffMinutes = endMinutes - currentMinutes;

        if (diffMinutes <= 0) {
            return null;
        }

        return Math.round(diffMinutes * 60 * 1000);
    } catch {
        return null;
    }
};

let transitionTimeoutId: ReturnType<typeof setTimeout> | null = null;

const scheduleSessionTransition = (): void => {
    if (transitionTimeoutId) {
        clearTimeout(transitionTimeoutId);
        transitionTimeoutId = null;
    }

    const delay = getMsUntilTransition();

    if (delay !== null && delay > 0) {
        const jitterMs = 500 + Math.floor(Math.random() * 2500);
        transitionTimeoutId = setTimeout(() => {
            if (document.visibilityState === 'visible') {
                reloadLiveQueue();
            } else {
                missedUpdateWhileHidden = true;
            }
        }, delay + jitterMs);
    }
};

watch(
    () => [
        liveCurrentSession.value,
        liveMorningTimings.value,
        liveEveningTimings.value,
    ],
    () => {
        scheduleSessionTransition();
    },
    { immediate: true },
);

const getKolkataMinutes = (): number => {
    const nowString = new Date().toLocaleTimeString('en-US', {
        timeZone: 'Asia/Kolkata',
        hour12: false,
        hour: '2-digit',
        minute: '2-digit',
    });
    const [nowHours, nowMins] = nowString.split(':').map(Number);

    return nowHours * 60 + nowMins;
};

const nowMinutes = ref<number>(getKolkataMinutes());
const nowTick = ref<number>(Date.now());

const updateNowMinutes = (): void => {
    nowMinutes.value = getKolkataMinutes();
    nowTick.value = Date.now();
};

let timeIntervalId: ReturnType<typeof setInterval> | null = null;

onMounted(() => {
    updateNowMinutes();
    timeIntervalId = setInterval(updateNowMinutes, 10000);
    document.addEventListener('visibilitychange', handleVisibilityChange);
});

onUnmounted(() => {
    isPageActive = false;

    if (fallbackReloadTimer) {
        clearTimeout(fallbackReloadTimer);
        fallbackReloadTimer = null;
    }

    if (transitionTimeoutId) {
        clearTimeout(transitionTimeoutId);
    }

    if (timeIntervalId) {
        clearInterval(timeIntervalId);
    }

    document.removeEventListener('visibilitychange', handleVisibilityChange);
});

const lastSyncedLabel = computed(() => {
    const diffSeconds = Math.max(
        0,
        Math.floor((nowTick.value - lastSyncedAt.value.getTime()) / 1000),
    );

    if (diffSeconds < 15) {
        return 'Updated just now';
    }

    if (diffSeconds < 60) {
        return `Updated ${diffSeconds}s ago`;
    }

    const mins = Math.floor(diffSeconds / 60);

    return `Updated ${mins}m ago`;
});

const morningStartMinutes = computed(() => {
    if (!liveMorningTimings.value) {
        return 9 * 60;
    }

    const startStr = liveMorningTimings.value.split('-')[0]?.trim();

    return startStr ? timeToMinutes(startStr) : 9 * 60;
});

const morningStartFormatted = computed(() => {
    if (!liveMorningTimings.value) {
        return '9:00 AM';
    }

    return liveMorningTimings.value.split('-')[0]?.trim() || '9:00 AM';
});

const morningEndMinutes = computed(() => {
    if (!liveMorningTimings.value) {
        return 12 * 60;
    }

    const endStr = liveMorningTimings.value.split('-')[1]?.trim();

    return endStr ? timeToMinutes(endStr) : 12 * 60;
});

const eveningStartMinutes = computed(() => {
    if (!liveEveningTimings.value) {
        return 16 * 60;
    }

    const startStr = liveEveningTimings.value.split('-')[0]?.trim();

    return startStr ? timeToMinutes(startStr) : 16 * 60;
});

const eveningEndMinutes = computed(() => {
    if (!liveEveningTimings.value) {
        return 20 * 60;
    }

    const endStr = liveEveningTimings.value.split('-')[1]?.trim();

    return endStr ? timeToMinutes(endStr) : 20 * 60;
});

const eveningStartFormatted = computed(() => {
    if (!liveEveningTimings.value) {
        return '4:00 PM';
    }

    return liveEveningTimings.value.split('-')[0]?.trim() || '4:00 PM';
});

const formatMinutesAsTime = (totalMinutes: number): string => {
    const normalized = ((Math.round(totalMinutes) % 1440) + 1440) % 1440;
    const hours24 = Math.floor(normalized / 60);
    const mins = normalized % 60;
    const period = hours24 >= 12 ? 'PM' : 'AM';
    const hours12 = hours24 % 12 === 0 ? 12 : hours24 % 12;

    return `${hours12}:${mins.toString().padStart(2, '0')} ${period}`;
};

const getSessionWindow = (session: 'Morning' | 'Evening') => {
    if (session === 'Morning') {
        return {
            start: morningStartMinutes.value,
            end: morningEndMinutes.value,
            timings: liveMorningTimings.value,
            queue: liveMorningQueue.value,
        };
    }

    return {
        start: eveningStartMinutes.value,
        end: eveningEndMinutes.value,
        timings: liveEveningTimings.value,
        queue: liveEveningQueue.value,
    };
};

const getAverageTimeForSession = (session: 'Morning' | 'Evening'): number => {
    const { start, end, timings, queue } = getSessionWindow(session);

    if (!timings) {
        return 8;
    }

    const currentMinutes = nowMinutes.value;
    const isOtherSessionActive =
        (session === 'Morning' && currentMinutes >= eveningStartMinutes.value) ||
        (session === 'Evening' && currentMinutes < eveningStartMinutes.value);

    let remainingMinutes = 0;

    if (currentMinutes < start || isOtherSessionActive) {
        remainingMinutes = Math.max(end - start, 30);
    } else if (currentMinutes <= end) {
        remainingMinutes = end - currentMinutes;
    } else {
        remainingMinutes = 15;
    }

    const pendingCount = queue.filter((q) => q.status === 'pending').length;

    if (pendingCount === 0) {
        return 0;
    }

    if (!isOtherSessionActive && currentMinutes > end) {
        return 5;
    }

    return Math.max(
        4,
        Math.min(12, Math.round(remainingMinutes / pendingCount)),
    );
};

const averageTimePerPatient = computed(() =>
    getAverageTimeForSession(selectedSession.value),
);

const getExpectedTime = (
    waitMinutes: number,
    session: 'Morning' | 'Evening' = selectedSession.value,
): string => {
    const { start, end } = getSessionWindow(session);
    const currentMinutes = nowMinutes.value;
    const isMorningWhileEveningRunning =
        session === 'Morning' && currentMinutes >= eveningStartMinutes.value;

    let baseMinutes: number;

    if (currentMinutes < start || isMorningWhileEveningRunning) {
        baseMinutes = start;
    } else if (currentMinutes <= end) {
        baseMinutes = currentMinutes;
    } else {
        baseMinutes = currentMinutes;
    }

    return formatMinutesAsTime(baseMinutes + (waitMinutes || 0));
};

const isMorningOpenNow = computed(
    () =>
        !liveIsMorningClosed.value &&
        nowMinutes.value >= morningStartMinutes.value &&
        nowMinutes.value <= morningEndMinutes.value,
);

const isEveningOpenNow = computed(
    () =>
        !liveIsEveningClosed.value &&
        nowMinutes.value >= eveningStartMinutes.value &&
        nowMinutes.value <= eveningEndMinutes.value,
);

const runningSessionNow = computed<'Morning' | 'Evening' | null>(() => {
    if (isMorningOpenNow.value) {
        return 'Morning';
    }

    if (isEveningOpenNow.value) {
        return 'Evening';
    }

    return null;
});

watch(runningSessionNow, (newRunningSession, oldRunningSession) => {
    if (newRunningSession && newRunningSession !== oldRunningSession) {
        selectedSession.value = newRunningSession;
        reloadLiveQueue();
    }
});

const isSelectedSessionRunning = computed(() =>
    selectedSession.value === 'Morning'
        ? isMorningOpenNow.value
        : isEveningOpenNow.value,
);

const showTimingOnly = computed(() => !isSelectedSessionRunning.value);

const isSelectedSessionUpcoming = computed(() => {
    const { start } = getSessionWindow(selectedSession.value);

    return nowMinutes.value < start;
});

function getSessionBadge(session: 'Morning' | 'Evening'): {
    label: string;
    tone: 'live' | 'upcoming' | 'closed' | 'ended';
} {
    const isClosed =
        session === 'Morning'
            ? liveIsMorningClosed.value
            : liveIsEveningClosed.value;

    if (isClosed) {
        return { label: 'Closed', tone: 'closed' };
    }

    const isOpen =
        session === 'Morning' ? isMorningOpenNow.value : isEveningOpenNow.value;

    if (isOpen) {
        return { label: 'Live Now', tone: 'live' };
    }

    const { start } = getSessionWindow(session);

    if (nowMinutes.value < start) {
        return { label: 'Upcoming', tone: 'upcoming' };
    }

    return { label: 'Ended', tone: 'ended' };
}

const morningBadge = computed(() => getSessionBadge('Morning'));
const eveningBadge = computed(() => getSessionBadge('Evening'));

function formatToken(token: string | number): string {
    const num = Number(token);

    return Number.isNaN(num) ? String(token) : num.toString().padStart(2, '0');
}

function getStatusLabel(
    status: QueueItem['status'] | PatientApt['status'],
): string {
    return {
        complete: 'Completed',
        on_hold: 'On Hold',
        pending: 'Waiting',
        running: 'Serving Now',
    }[status];
}

function getStatusSeverity(
    status: QueueItem['status'] | PatientApt['status'],
): 'success' | 'warn' | 'danger' | 'contrast' {
    switch (status) {
        case 'complete':
            return 'success';
        case 'on_hold':
            return 'danger';
        case 'pending':
            return 'warn';
        case 'running':
            return 'contrast';
    }
}

function selectPatientAppointment(index: number, apt: PatientApt): void {
    selectedPatientAptIndex.value = index;
    selectedSession.value = apt.session;
}
</script>

<template>
    <div class="live-board">
        <!-- Special Clinic Notice Banner -->
        <div
            v-if="liveNoticeEnabled && liveNoticeText"
            class="alert-strip alert-strip--info"
        >
            <div class="alert-strip__icon">
                <i class="pi pi-megaphone"></i>
            </div>
            <div class="alert-strip__body">
                <span class="alert-strip__label">Clinic Notice</span>
                <p class="alert-strip__text">{{ liveNoticeText }}</p>
            </div>
        </div>

        <!-- Other Session Appointment Reminder Banner -->
        <div
            v-if="
                !showTimingOnly &&
                activePatientAppointment &&
                activePatientAppointment.session !== selectedSession
            "
            class="alert-strip alert-strip--teal"
        >
            <div class="alert-strip__icon">
                <i class="pi pi-ticket"></i>
            </div>
            <div class="alert-strip__body">
                <span class="alert-strip__label">Your Appointment Today</span>
                <p class="alert-strip__text">
                    You hold
                    <strong>Token #{{ formatToken(activePatientAppointment.token) }}</strong>
                    in the
                    <strong>{{ activePatientAppointment.session }} Session</strong>.
                </p>
            </div>
            <button
                type="button"
                class="alert-strip__action"
                @click="selectedSession = activePatientAppointment.session"
            >
                View {{ activePatientAppointment.session }}
                <i class="pi pi-arrow-right"></i>
            </button>
        </div>

        <!-- Session Bar: Title + Date + Morning/Evening Switcher + Refresh -->
        <header class="session-toolbar">
            <div class="session-toolbar__left">
                <div
                    class="session-avatar"
                    :class="`session-avatar--${selectedSession.toLowerCase()}`"
                >
                    <i
                        :class="
                            selectedSession === 'Morning'
                                ? 'pi pi-sun'
                                : 'pi pi-moon'
                        "
                    ></i>
                </div>

                <div class="session-toolbar__meta">
                    <div class="session-toolbar__heading">
                        <h1>{{ selectedSession }} Queue</h1>
                        <span
                            class="session-state-pill"
                            :class="`session-state-pill--${getSessionBadge(selectedSession).tone}`"
                        >
                            <span
                                v-if="
                                    getSessionBadge(selectedSession).tone ===
                                    'live'
                                "
                                class="state-dot"
                            ></span>
                            {{ getSessionBadge(selectedSession).label }}
                        </span>
                    </div>
                    <p class="session-toolbar__sub">
                        <span>
                            <i class="pi pi-calendar"></i>
                            {{ liveTodayFormatted }}
                        </span>
                        <span v-if="activeTimings" class="sub-sep">·</span>
                        <span v-if="activeTimings">
                            <i class="pi pi-clock"></i>
                            {{ activeTimings }}
                        </span>
                    </p>
                </div>
            </div>

            <div class="session-toolbar__right">
                <div class="session-segmented" role="tablist">
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="selectedSession === 'Morning'"
                        class="session-segmented__btn"
                        :class="{ 'is-active': selectedSession === 'Morning' }"
                        @click="selectedSession = 'Morning'"
                    >
                        <i class="pi pi-sun"></i>
                        <span>Morning</span>
                        <span
                            class="mini-dot"
                            :class="`mini-dot--${morningBadge.tone}`"
                        ></span>
                    </button>
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="selectedSession === 'Evening'"
                        class="session-segmented__btn"
                        :class="{ 'is-active': selectedSession === 'Evening' }"
                        @click="selectedSession = 'Evening'"
                    >
                        <i class="pi pi-moon"></i>
                        <span>Evening</span>
                        <span
                            class="mini-dot"
                            :class="`mini-dot--${eveningBadge.tone}`"
                        ></span>
                    </button>
                </div>

                <Button
                    icon="pi pi-refresh"
                    label="Refresh"
                    aria-label="Refresh queue"
                    title="Refresh queue"
                    severity="secondary"
                    outlined
                    size="small"
                    :loading="isRefreshing"
                    class="refresh-btn"
                    @click="reloadLiveQueue"
                />
            </div>
        </header>

        <!-- STATE 1: Session Not Currently Running (Upcoming / Concluded / Closed) -->
        <div v-if="showTimingOnly" class="inactive-layout">
            <section class="surface-card schedule-status-card">
                <div
                    class="schedule-status-card__icon"
                    :class="`is-${getSessionBadge(selectedSession).tone}`"
                >
                    <i
                        :class="
                            isActiveSessionClosed
                                ? 'pi pi-ban'
                                : selectedSession === 'Morning'
                                  ? 'pi pi-sun'
                                  : 'pi pi-moon'
                        "
                    ></i>
                </div>

                <h2 class="schedule-status-card__title">
                    <template v-if="isActiveSessionClosed">
                        {{ selectedSession }} Session Closed Today
                    </template>
                    <template v-else-if="isSelectedSessionUpcoming">
                        {{ selectedSession }} Session Starts at
                        {{
                            selectedSession === 'Morning'
                                ? morningStartFormatted
                                : eveningStartFormatted
                        }}
                    </template>
                    <template v-else>
                        {{ selectedSession }} Session Has Concluded
                    </template>
                </h2>

                <p class="schedule-status-card__copy">
                    <template v-if="isActiveSessionClosed">
                        The {{ selectedSession }} session is closed today due to
                        a scheduled clinic holiday or closure.
                    </template>
                    <template v-else-if="isSelectedSessionUpcoming">
                        The live queue board will open automatically once the
                        {{ selectedSession.toLowerCase() }} consultation hours
                        begin.
                    </template>
                    <template v-else>
                        Today's {{ selectedSession.toLowerCase() }} consultation
                        hours
                        <strong v-if="activeTimings">({{ activeTimings }})</strong>
                        have finished.
                    </template>
                </p>

                <!-- Today's Full Clinic Hours -->
                <div class="schedule-compare-grid">
                    <button
                        type="button"
                        class="schedule-slot-tile"
                        :class="{ 'is-selected': selectedSession === 'Morning' }"
                        @click="selectedSession = 'Morning'"
                    >
                        <div class="schedule-slot-tile__top">
                            <span class="schedule-slot-tile__name">
                                <i class="pi pi-sun"></i>
                                Morning Session
                            </span>
                            <span
                                class="session-state-pill session-state-pill--sm"
                                :class="`session-state-pill--${morningBadge.tone}`"
                            >
                                {{ morningBadge.label }}
                            </span>
                        </div>
                        <strong class="schedule-slot-tile__time">
                            {{
                                liveIsMorningClosed
                                    ? 'Closed Today'
                                    : liveMorningTimings || '9:00 AM - 1:00 PM'
                            }}
                        </strong>
                    </button>

                    <button
                        type="button"
                        class="schedule-slot-tile"
                        :class="{ 'is-selected': selectedSession === 'Evening' }"
                        @click="selectedSession = 'Evening'"
                    >
                        <div class="schedule-slot-tile__top">
                            <span class="schedule-slot-tile__name">
                                <i class="pi pi-moon"></i>
                                Evening Session
                            </span>
                            <span
                                class="session-state-pill session-state-pill--sm"
                                :class="`session-state-pill--${eveningBadge.tone}`"
                            >
                                {{ eveningBadge.label }}
                            </span>
                        </div>
                        <strong class="schedule-slot-tile__time">
                            {{
                                liveIsEveningClosed
                                    ? 'Closed Today'
                                    : liveEveningTimings || '5:00 PM - 9:00 PM'
                            }}
                        </strong>
                    </button>
                </div>

                <div
                    v-if="
                        runningSessionNow &&
                        runningSessionNow !== selectedSession
                    "
                    class="schedule-status-card__cta"
                >
                    <Button
                        :label="`Go to ${runningSessionNow} Live Queue`"
                        icon="pi pi-bolt"
                        @click="selectedSession = runningSessionNow"
                    />
                </div>
            </section>

            <!-- Show Patient's Own Token Even Before Session Opens -->
            <section
                v-if="activePatientAppointment"
                class="surface-card booked-token-preview"
            >
                <div class="booked-token-preview__top">
                    <span class="card-kicker">
                        <i class="pi pi-ticket"></i>
                        Your Token Today
                    </span>
                    <Tag
                        :value="getStatusLabel(activePatientAppointment.status)"
                        :severity="
                            getStatusSeverity(activePatientAppointment.status)
                        "
                        rounded
                    />
                </div>

                <div
                    v-if="allPatientAppointments.length > 1"
                    class="family-token-chips"
                >
                    <button
                        v-for="(apt, idx) in allPatientAppointments"
                        :key="apt.id"
                        type="button"
                        class="family-token-chip"
                        :class="{
                            'is-active': selectedPatientAptIndex === idx,
                        }"
                        @click="selectPatientAppointment(idx, apt)"
                    >
                        Token #{{ formatToken(apt.token) }}
                        <span v-if="apt.patientName">
                            · {{ apt.patientName }}
                        </span>
                    </button>
                </div>

                <div class="booked-token-preview__main">
                    <div class="token-square-badge">
                        <span>Token</span>
                        <strong>{{
                            formatToken(activePatientAppointment.token)
                        }}</strong>
                    </div>
                    <div class="booked-token-preview__details">
                        <strong v-if="activePatientAppointment.patientName">
                            {{ activePatientAppointment.patientName }}
                        </strong>
                        <span>
                            {{ activePatientAppointment.session }} Session ·
                            {{
                                activePatientAppointment.session === 'Morning'
                                    ? liveMorningTimings ||
                                      morningStartFormatted
                                    : liveEveningTimings ||
                                      eveningStartFormatted
                            }}
                        </span>
                        <small>
                            Live wait countdown starts automatically when the
                            session opens.
                        </small>
                    </div>
                </div>
            </section>
        </div>

        <!-- STATE 2: Selected Session Is Actively Running -->
        <template v-else>
            <!-- Big-Screen Split Stage: Now Serving (Left) + Queue Board (Right) -->
            <div
                class="live-stage"
                :class="{ 'has-personal-token': visiblePatientAppointment }"
            >
                <div class="live-stage__primary">
                    <!-- Now Serving Hero Board -->
                    <section class="now-serving-hero">
                        <div class="now-serving-hero__top">
                            <span class="now-serving-hero__eyebrow">
                                <span class="eyebrow-dot"></span>
                                NOW SERVING · {{ selectedSession.toUpperCase() }}
                            </span>
                            <span class="now-serving-hero__sync">
                                {{ lastSyncedLabel }}
                            </span>
                        </div>

                        <div class="now-serving-hero__center">
                            <template v-if="runningToken">
                                <span class="now-serving-hero__label">
                                    Current Token
                                </span>
                                <div class="now-serving-hero__number">
                                    #{{ formatToken(runningToken) }}
                                </div>
                                <p class="now-serving-hero__hint">
                                    <i class="pi pi-arrow-circle-right"></i>
                                    Token {{ formatToken(runningToken) }}, please
                                    proceed to the consultation room
                                </p>
                            </template>
                            <template v-else>
                                <div class="now-serving-hero__empty-icon">
                                    <i
                                        :class="
                                            activeQueue.length > 0
                                                ? 'pi pi-check-circle'
                                                : 'pi pi-hourglass'
                                        "
                                    ></i>
                                </div>
                                <div class="now-serving-hero__empty-title">
                                    {{
                                        activeQueue.length > 0
                                            ? 'All Tokens Completed'
                                            : 'Waiting for First Check-In'
                                    }}
                                </div>
                                <p class="now-serving-hero__hint">
                                    {{
                                        activeQueue.length > 0
                                            ? 'Every scheduled token for this session has been seen.'
                                            : 'The queue is open and will update live as tokens check in.'
                                    }}
                                </p>
                            </template>
                        </div>

                        <!-- Progress & Live Stats Strip -->
                        <div class="now-serving-hero__footer">
                            <div class="hero-progress">
                                <div class="hero-progress__labels">
                                    <span>Session Progress</span>
                                    <strong>
                                        {{ completedQueue.length }} /
                                        {{ activeQueue.length }} seen ({{
                                            sessionProgressPercent
                                        }}%)
                                    </strong>
                                </div>
                                <div class="hero-progress__track">
                                    <div
                                        class="hero-progress__fill"
                                        :style="{
                                            width: `${sessionProgressPercent}%`,
                                        }"
                                    ></div>
                                </div>
                            </div>

                            <div
                                class="hero-metrics-row"
                                :class="{ 'is-three': heldQueue.length === 0 }"
                            >
                                <div class="hero-metric">
                                    <span class="hero-metric__val">{{
                                        pendingQueue.length
                                    }}</span>
                                    <span class="hero-metric__lbl">Waiting</span>
                                </div>
                                <div class="hero-metric">
                                    <span class="hero-metric__val">{{
                                        completedQueue.length
                                    }}</span>
                                    <span class="hero-metric__lbl">Completed</span>
                                </div>
                                <div
                                    v-if="heldQueue.length > 0"
                                    class="hero-metric"
                                >
                                    <span class="hero-metric__val">{{
                                        heldQueue.length
                                    }}</span>
                                    <span class="hero-metric__lbl">On Hold</span>
                                </div>
                                <div class="hero-metric">
                                    <span class="hero-metric__val">
                                        ~{{
                                            getExpectedTime(
                                                pendingQueue.length *
                                                    averageTimePerPatient,
                                            )
                                        }}
                                    </span>
                                    <span class="hero-metric__lbl">Est. Finish</span>
                                </div>
                            </div>
                        </div>
                    </section>

                    <!-- Patient Personal Live Token Card -->
                    <section
                        v-if="visiblePatientAppointment"
                        class="surface-card personal-token-card"
                    >
                        <div class="personal-token-card__header">
                            <div class="personal-token-card__title">
                                <span class="card-kicker">
                                    <i class="pi pi-ticket"></i>
                                    Your Live Token
                                </span>
                                <h2 v-if="visiblePatientAppointment.patientName">
                                    {{ visiblePatientAppointment.patientName }}
                                </h2>
                            </div>
                            <Tag
                                :value="
                                    getStatusLabel(
                                        visiblePatientAppointment.status,
                                    )
                                "
                                :severity="
                                    getStatusSeverity(
                                        visiblePatientAppointment.status,
                                    )
                                "
                                rounded
                            />
                        </div>

                        <!-- Family / Multi-Appointment Switcher -->
                        <div
                            v-if="allPatientAppointments.length > 1"
                            class="family-token-chips"
                        >
                            <button
                                v-for="(apt, idx) in allPatientAppointments"
                                :key="apt.id"
                                type="button"
                                class="family-token-chip"
                                :class="{
                                    'is-active':
                                        selectedPatientAptIndex === idx,
                                }"
                                @click="selectPatientAppointment(idx, apt)"
                            >
                                #{{ formatToken(apt.token) }}
                                <span v-if="apt.patientName">
                                    · {{ apt.patientName }}
                                </span>
                            </button>
                        </div>

                        <!-- Big Token Display -->
                        <div class="personal-token-hero">
                            <span class="personal-token-hero__label">
                                Token Number
                            </span>
                            <strong class="personal-token-hero__number">
                                #{{ formatToken(visiblePatientAppointment.token) }}
                            </strong>
                        </div>

                        <!-- Contextual Callout Based on Live Status -->
                        <div
                            v-if="
                                visiblePatientAppointment.status === 'running'
                            "
                            class="personal-callout personal-callout--running"
                        >
                            <i class="pi pi-bell"></i>
                            <div>
                                <strong>It's your turn now!</strong>
                                <p>
                                    Please head directly to the consultation
                                    room.
                                </p>
                            </div>
                        </div>

                        <div
                            v-else-if="
                                visiblePatientAppointment.status === 'complete'
                            "
                            class="personal-callout personal-callout--complete"
                        >
                            <i class="pi pi-check-circle"></i>
                            <div>
                                <strong>Consultation Completed</strong>
                                <p>
                                    Your appointment is marked complete. Wishing
                                    you good health!
                                </p>
                            </div>
                        </div>

                        <div
                            v-else-if="visiblePatientAppointment.onHold"
                            class="personal-callout personal-callout--hold"
                        >
                            <i class="pi pi-pause-circle"></i>
                            <div>
                                <strong>Your token is on hold</strong>
                                <p>
                                    Please check in at the front desk to resume
                                    your place in the queue.
                                </p>
                            </div>
                        </div>

                        <template v-else>
                            <div class="personal-stats-pair">
                                <div class="personal-stat-box">
                                    <span class="personal-stat-box__label">
                                        Ahead of You
                                    </span>
                                    <strong class="personal-stat-box__val">
                                        {{
                                            visiblePatientAppointment.queuePosition ===
                                            0
                                                ? 'Next!'
                                                : visiblePatientAppointment.queuePosition
                                        }}
                                    </strong>
                                </div>
                                <div class="personal-stat-box">
                                    <span class="personal-stat-box__label">
                                        Est. Call Time
                                    </span>
                                    <strong class="personal-stat-box__val">
                                        ~{{
                                            getExpectedTime(
                                                visiblePatientAppointment.queuePosition *
                                                    getAverageTimeForSession(
                                                        visiblePatientAppointment.session,
                                                    ),
                                                visiblePatientAppointment.session,
                                            )
                                        }}
                                    </strong>
                                </div>
                            </div>

                            <div
                                class="personal-callout personal-callout--waiting"
                            >
                                <i class="pi pi-info-circle"></i>
                                <p>
                                    <template
                                        v-if="
                                            visiblePatientAppointment.queuePosition ===
                                            0
                                        "
                                    >
                                        You are <strong>next in line</strong>.
                                        Please stay near the consultation room.
                                    </template>
                                    <template v-else>
                                        Stay nearby in the lobby — Token
                                        <strong>{{
                                            formatToken(
                                                visiblePatientAppointment.token,
                                            )
                                        }}</strong>
                                        is #{{
                                            visiblePatientAppointment.queuePosition +
                                            1
                                        }}
                                        in line.
                                    </template>
                                </p>
                            </div>
                        </template>
                    </section>
                </div>

                <!-- Queue Pipeline Board -->
                <section class="surface-card queue-board-card live-stage__queue">
                    <div class="queue-board-card__header">
                        <h2>Queue</h2>

                        <div class="queue-tabs" role="tablist">
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="activeQueueTab === 'pending'"
                                class="queue-tab"
                                :class="{
                                    'is-active': activeQueueTab === 'pending',
                                }"
                                @click="activeQueueTab = 'pending'"
                            >
                                <span>Up Next</span>
                                <span class="queue-tab__count">{{
                                    pendingQueue.length
                                }}</span>
                            </button>
                            <button
                                v-if="heldQueue.length > 0"
                                type="button"
                                role="tab"
                                :aria-selected="activeQueueTab === 'on_hold'"
                                class="queue-tab queue-tab--warn"
                                :class="{
                                    'is-active': activeQueueTab === 'on_hold',
                                }"
                                @click="activeQueueTab = 'on_hold'"
                            >
                                <span>On Hold</span>
                                <span class="queue-tab__count">{{
                                    heldQueue.length
                                }}</span>
                            </button>
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="activeQueueTab === 'complete'"
                                class="queue-tab"
                                :class="{
                                    'is-active': activeQueueTab === 'complete',
                                }"
                                @click="activeQueueTab = 'complete'"
                            >
                                <span>Completed</span>
                                <span class="queue-tab__count">{{
                                    completedQueue.length
                                }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- Up Next Queue -->
                    <div
                        v-if="activeQueueTab === 'pending'"
                        class="queue-content"
                    >
                        <template v-if="nextUpItem">
                            <!-- Featured Next-in-Line Spotlight -->
                            <div
                                class="next-spotlight"
                                :class="{ 'is-own': nextUpItem.isPatient }"
                            >
                                <div class="next-spotlight__left">
                                    <span class="next-spotlight__badge">
                                        #{{ formatToken(nextUpItem.token) }}
                                    </span>
                                    <div class="next-spotlight__info">
                                        <div class="next-spotlight__title-row">
                                            <strong>
                                                Token
                                                {{
                                                    formatToken(
                                                        nextUpItem.token,
                                                    )
                                                }}
                                            </strong>
                                            <span
                                                v-if="nextUpItem.isPatient"
                                                class="own-badge"
                                            >
                                                You
                                            </span>
                                        </div>
                                        <span class="next-spotlight__sub">
                                            Next in line — please stay ready
                                            near the consultation room
                                        </span>
                                    </div>
                                </div>
                                <span
                                    class="token-tile__status"
                                    :class="
                                        nextUpItem.isPatient
                                            ? 'is-own'
                                            : 'is-next'
                                    "
                                >
                                    {{
                                        nextUpItem.isPatient
                                            ? 'Your Token'
                                            : 'Up Next'
                                    }}
                                </span>
                            </div>

                            <div
                                v-if="remainingPendingQueue.length > 0"
                                class="token-grid"
                            >
                                <div
                                    v-for="(
                                        item, index
                                    ) in remainingPendingQueue"
                                    :key="item.token"
                                    class="token-tile"
                                    :class="{
                                        'is-own': item.isPatient,
                                    }"
                                >
                                    <div class="token-tile__left">
                                        <span class="token-tile__pos">
                                            {{ index + 2 }}
                                        </span>
                                        <div class="token-tile__info">
                                            <div class="token-tile__title-row">
                                                <strong>
                                                    Token
                                                    {{
                                                        formatToken(item.token)
                                                    }}
                                                </strong>
                                                <span
                                                    v-if="item.isPatient"
                                                    class="own-badge"
                                                >
                                                    You
                                                </span>
                                            </div>
                                            <span class="token-tile__eta">
                                                Est.
                                                {{
                                                    getExpectedTime(
                                                        (index + 1) *
                                                            averageTimePerPatient,
                                                        selectedSession,
                                                    )
                                                }}
                                            </span>
                                        </div>
                                    </div>
                                    <span
                                        class="token-tile__status"
                                        :class="item.isPatient ? 'is-own' : ''"
                                    >
                                        {{
                                            item.isPatient
                                                ? 'Your Token'
                                                : 'Waiting'
                                        }}
                                    </span>
                                </div>
                            </div>
                        </template>
                        <div v-else class="queue-empty">
                            <div class="queue-empty__icon">
                                <i class="pi pi-check-circle"></i>
                            </div>
                            <p class="queue-empty__title">
                                No tokens waiting right now
                            </p>
                            <p class="queue-empty__sub">
                                There are currently no pending tokens in the
                                {{ selectedSession.toLowerCase() }} waiting
                                list.
                            </p>
                        </div>
                    </div>

                    <!-- On Hold Queue Grid -->
                    <div
                        v-else-if="activeQueueTab === 'on_hold'"
                        class="queue-content"
                    >
                        <div v-if="heldQueue.length > 0" class="token-grid">
                            <div
                                v-for="item in heldQueue"
                                :key="item.token"
                                class="token-tile token-tile--held"
                                :class="{ 'is-own': item.isPatient }"
                            >
                                <div class="token-tile__left">
                                    <span
                                        class="token-tile__pos token-tile__pos--held"
                                    >
                                        <i class="pi pi-pause"></i>
                                    </span>
                                    <div class="token-tile__info">
                                        <div class="token-tile__title-row">
                                            <strong>
                                                Token
                                                {{ formatToken(item.token) }}
                                            </strong>
                                            <span
                                                v-if="item.isPatient"
                                                class="own-badge"
                                            >
                                                You
                                            </span>
                                        </div>
                                        <span class="token-tile__eta">
                                            Paused at front desk
                                        </span>
                                    </div>
                                </div>
                                <Tag
                                    value="On Hold"
                                    severity="danger"
                                    rounded
                                />
                            </div>
                        </div>
                    </div>

                    <!-- Completed Queue Grid -->
                    <div v-else class="queue-content">
                        <div
                            v-if="completedQueue.length > 0"
                            class="completed-chips-grid"
                        >
                            <div
                                v-for="item in completedQueue"
                                :key="item.token"
                                class="completed-token-chip"
                                :class="{ 'is-own': item.isPatient }"
                            >
                                <i class="pi pi-check-circle"></i>
                                <strong>
                                    Token {{ formatToken(item.token) }}
                                </strong>
                                <span v-if="item.isPatient" class="own-badge">
                                    You
                                </span>
                            </div>
                        </div>
                        <div v-else class="queue-empty">
                            <div class="queue-empty__icon">
                                <i class="pi pi-clock"></i>
                            </div>
                            <p class="queue-empty__title">
                                No completed tokens yet
                            </p>
                            <p class="queue-empty__sub">
                                Completed tokens will appear here as
                                consultations wrap up.
                            </p>
                        </div>
                    </div>
                </section>
            </div>
        </template>
    </div>
</template>

<style scoped>
.live-board {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
}

/* Alert Strips */
.alert-strip {
    display: flex;
    align-items: center;
    gap: 0.9rem;
    padding: 1rem 1.25rem;
    border-radius: var(--mc-radius-card, 20px);
    border: 1px solid var(--mc-glass-border, rgba(255, 255, 255, 0.86));
    background-color: var(--mc-glass-bg, rgba(255, 255, 255, 0.46));
    background-image: var(--mc-glass-sheen);
    box-shadow: var(--mc-glass-shadow, var(--card-shadow));
    flex-wrap: wrap;
}

.alert-strip--info {
    background: var(--mc-warn-bg, #fefaf0);
    border-color: var(--mc-warn-border, #f3d79e);
}

.alert-strip--teal {
    background: var(--mc-brand-soft, #e9f7f2);
    border-color: var(--mc-brand-border, #bfe8db);
}

.alert-strip__icon {
    width: 2.35rem;
    height: 2.35rem;
    border-radius: 10px;
    display: grid;
    place-items: center;
    font-size: 1rem;
    flex-shrink: 0;
}

.alert-strip--info .alert-strip__icon {
    background: var(--mc-surface, #ffffff);
    border: 1px solid var(--mc-warn-border, #f3d79e);
    color: var(--mc-warn-ink, #92400e);
}

.alert-strip--teal .alert-strip__icon {
    background: var(--mc-brand-soft, #e9f7f2);
    color: var(--mc-brand, #0b6e5c);
}

.alert-strip__body {
    flex: 1;
    min-width: 14rem;
}

.alert-strip__label {
    display: block;
    font-size: 0.78rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: var(--mc-ink-2, #4b5c62);
}

.alert-strip__text {
    margin: 0.18rem 0 0;
    font-size: 0.9rem;
    color: var(--mc-ink, #11181c);
    line-height: 1.48;
}

.alert-strip__action {
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    min-height: 2.45rem;
    padding: 0.48rem 1.05rem;
    border-radius: 999px;
    border: none;
    background: var(--mc-pill-dark, #141c1f);
    color: var(--mc-pill-dark-ink, #ffffff);
    font-size: 0.84rem;
    font-weight: 600;
    cursor: pointer;
    font-family: inherit;
    transition: opacity 0.15s ease;
}

.alert-strip__action:hover {
    opacity: 0.88;
}

/* Frosted Airy Session Toolbar */
.session-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    padding: 1.15rem 1.4rem;
    border-radius: var(--mc-radius-card, 20px);
    background-color: var(--mc-glass-bg, rgba(255, 255, 255, 0.46));
    background-image: var(--mc-glass-sheen);
    border: 1px solid var(--mc-glass-border, rgba(255, 255, 255, 0.86));
    box-shadow: var(--mc-glass-shadow, var(--card-shadow));
    flex-wrap: wrap;
}

.session-toolbar__left {
    display: flex;
    align-items: center;
    gap: 0.85rem;
}

.session-avatar {
    width: 2.6rem;
    height: 2.6rem;
    border-radius: 9px;
    display: grid;
    place-items: center;
    font-size: 1.15rem;
    color: #ffffff;
    flex-shrink: 0;
}

.session-avatar--morning {
    background: #0b6e5c;
}

.session-avatar--evening {
    background: #0e2420;
}

.session-toolbar__heading {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    flex-wrap: wrap;
}

.session-toolbar__heading h1 {
    margin: 0;
    font-size: 1.65rem;
    font-weight: 800;
    color: var(--mc-ink, #11181c);
    letter-spacing: -0.025em;
    line-height: 1.18;
}

.session-toolbar__sub {
    margin: 0.2rem 0 0;
    font-size: 0.88rem;
    font-weight: 600;
    color: var(--mc-ink-2, #4b5c62);
    display: flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
}

.session-toolbar__sub i {
    font-size: 0.84rem;
    color: var(--mc-brand, #0b6e5c);
    margin-right: 0.2rem;
}

.sub-sep {
    color: var(--mc-line-strong, rgba(15, 23, 26, 0.13));
}

.session-state-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.22rem 0.68rem;
    border-radius: 999px;
    font-size: 0.74rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}

.session-state-pill--sm {
    padding: 0.18rem 0.54rem;
    font-size: 0.72rem;
}

.session-state-pill--live {
    background: #dcfce7;
    color: #15803d;
}

.session-state-pill--upcoming {
    background: #e0f2fe;
    color: #0369a1;
}

.session-state-pill--closed {
    background: #fee2e2;
    color: #b91c1c;
}

:global(html.app-dark .session-state-pill--live) {
    background: rgba(16, 185, 129, 0.2);
    color: #6ee7b7;
}

:global(html.app-dark .session-state-pill--upcoming) {
    background: rgba(14, 165, 233, 0.2);
    color: #7dd3fc;
}

:global(html.app-dark .session-state-pill--closed) {
    background: rgba(220, 38, 38, 0.2);
    color: #fca5a5;
}

.session-state-pill--ended {
    background: var(--mc-subtle, #f5f7f6);
    color: var(--mc-ink-2, #4b5c62);
}

.state-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: #16a34a;
}

.session-toolbar__right {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    flex-wrap: nowrap;
    flex-shrink: 0;
}

.session-segmented {
    display: inline-flex;
    align-items: center;
    padding: 3px;
    border-radius: 10px;
    background: var(--mc-subtle, #f5f7f6);
    border: 1px solid var(--mc-line, #e4ebe8);
    gap: 3px;
}

.session-segmented__btn {
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    min-height: 2.25rem;
    padding: 0.38rem 0.85rem;
    border-radius: 8px;
    border: none;
    background: transparent;
    color: var(--mc-ink-2, #4b5c62);
    font-size: 0.85rem;
    font-weight: 600;
    cursor: pointer;
    font-family: inherit;
    transition: background-color 0.15s ease, color 0.15s ease;
}

.session-segmented__btn:hover {
    color: var(--mc-ink, #11181c);
}

.session-segmented__btn.is-active {
    background: var(--mc-surface, #ffffff);
    color: var(--mc-brand, #0b6e5c);
    font-weight: 700;
    box-shadow: 0 1px 3px rgba(15, 23, 26, 0.08);
}

.mini-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
}

.mini-dot--live {
    background: #10b981;
}

.mini-dot--upcoming {
    background: #0ea5e9;
}

.mini-dot--closed {
    background: #ef4444;
}

.mini-dot--ended {
    background: #94a3b8;
}

.refresh-btn {
    width: auto !important;
    flex-shrink: 0;
    white-space: nowrap;
    min-height: 2.4rem;
    padding: 0.42rem 0.95rem !important;
    border-radius: 9px !important;
}

/* Shared Architectural Window Surface */
.surface-card {
    background: var(--mc-surface, #ffffff);
    border: 1px solid var(--mc-line-strong, rgba(15, 23, 26, 0.13));
    border-radius: 12px;
    box-shadow: var(--card-shadow);
}

.card-kicker {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: var(--mc-brand, #0b6e5c);
}

/* Split Stage (Big Screen: 2 Columns | Tablet/Mobile: 1 Column) */
.live-stage {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 1.25rem;
    align-items: stretch;
}

.live-stage__primary {
    display: flex;
    flex-direction: column;
    gap: 1.15rem;
    min-width: 0;
}

.live-stage__queue {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

/* Architectural Dark Forest Now-Serving Hero Window (Matches / Dark Sections) */
.now-serving-hero {
    position: relative;
    overflow: hidden;
    border-radius: 12px;
    padding: 1.55rem 1.7rem;
    background: #0e2420;
    border: 1px solid #1b3b35;
    color: #ffffff;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 1.35rem;
    box-shadow: none;
}

.now-serving-hero > * {
    position: relative;
    z-index: 1;
}

.now-serving-hero__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.now-serving-hero__eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 0.48rem;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    padding: 0.3rem 0.72rem;
    border-radius: 7px;
    background: rgba(255, 255, 255, 0.08);
    border: 1px solid rgba(124, 239, 217, 0.24);
    color: #7cefd9;
}

.eyebrow-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #7cefd9;
}

.now-serving-hero__sync {
    font-size: 0.8rem;
    font-weight: 600;
    color: rgba(255, 255, 255, 0.78);
}

.now-serving-hero__center {
    text-align: center;
    padding: 0.85rem 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    flex: 1;
}

.now-serving-hero__label {
    display: block;
    font-size: 0.82rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.14em;
    opacity: 0.84;
}

.now-serving-hero__number {
    font-size: clamp(4.25rem, 12vw, 6.25rem);
    font-weight: 900;
    line-height: 1;
    letter-spacing: -0.045em;
    margin: 0.3rem 0 0.95rem;
    font-variant-numeric: tabular-nums;
    text-shadow: 0 10px 28px rgba(6, 54, 49, 0.24);
}

.now-serving-hero__empty-icon {
    width: 3.75rem;
    height: 3.75rem;
    border-radius: 16px;
    background: rgba(255, 255, 255, 0.2);
    display: grid;
    place-items: center;
    font-size: 1.65rem;
    margin: 0 auto 0.8rem;
}

.now-serving-hero__empty-title {
    font-size: 1.55rem;
    font-weight: 800;
    letter-spacing: -0.02em;
    margin-bottom: 0.45rem;
}

.now-serving-hero__hint {
    margin: 0;
    padding: 0.52rem 1.05rem;
    border-radius: 14px;
    background: rgba(255, 255, 255, 0.14);
    border: 1px solid rgba(255, 255, 255, 0.2);
    font-size: 0.94rem;
    font-weight: 700;
    line-height: 1.4;
    opacity: 0.98;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.48rem;
    max-width: 100%;
}

.now-serving-hero__footer {
    display: flex;
    flex-direction: column;
    gap: 1.05rem;
    padding-top: 1.15rem;
    border-top: 1px solid rgba(255, 255, 255, 0.2);
}

.hero-progress {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
}

.hero-progress__labels {
    display: flex;
    align-items: center;
    justify-content: space-between;
    font-size: 0.86rem;
    font-weight: 700;
    opacity: 0.96;
}

.hero-progress__track {
    width: 100%;
    height: 9px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.22);
    overflow: hidden;
}

.hero-progress__fill {
    height: 100%;
    border-radius: 999px;
    background: #ffffff;
    transition: width 0.35s ease;
}

.hero-metrics-row {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.7rem;
}

.hero-metrics-row.is-three {
    grid-template-columns: repeat(3, minmax(0, 1fr));
}

.hero-metric {
    padding: 0.85rem 1rem;
    border-radius: 14px;
    background: rgba(255, 255, 255, 0.15);
    border: 1px solid rgba(255, 255, 255, 0.2);
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
}

.hero-metric__val {
    font-size: 1.42rem;
    font-weight: 900;
    line-height: 1.12;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}

.hero-metric__lbl {
    font-size: 0.74rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    opacity: 0.9;
}

/* Personal Live Token Card */
.personal-token-card {
    padding: 1.35rem;
    display: flex;
    flex-direction: column;
    gap: 1rem;
    justify-content: space-between;
}

.personal-token-card__header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem;
}

.personal-token-card__title h2 {
    margin: 0.18rem 0 0;
    font-size: 1.1rem;
    font-weight: 800;
    color: var(--mc-ink, #11181c);
}

.family-token-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 0.45rem;
}

.family-token-chip {
    padding: 0.36rem 0.78rem;
    border-radius: 999px;
    border: 1.5px solid var(--mc-line-strong, #cdd8d4);
    background: var(--mc-subtle, #f7f9f8);
    color: var(--mc-ink, #11181c);
    font-size: 0.84rem;
    font-weight: 700;
    cursor: pointer;
    font-family: inherit;
    transition: all 0.15s ease;
}

.family-token-chip.is-active {
    background: #0b6e5c;
    border-color: var(--mc-brand, #0b6e5c);
    color: #ffffff;
}

.personal-token-hero {
    padding: 1.1rem 1rem;
    border-radius: 16px;
    background: var(--mc-subtle, #f7f9f8);
    border: 1px dashed var(--mc-brand-border, #c5e5dc);
    text-align: center;
}

.personal-token-hero__label {
    display: block;
    font-size: 0.76rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: var(--mc-ink-2, #4b5c62);
}

.personal-token-hero__number {
    display: block;
    font-size: 2.75rem;
    font-weight: 900;
    line-height: 1.05;
    color: var(--mc-brand, #0b6e5c);
    letter-spacing: -0.04em;
    margin-top: 0.18rem;
    font-variant-numeric: tabular-nums;
}

.personal-stats-pair {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.7rem;
}

.personal-stat-box {
    padding: 0.8rem 0.9rem;
    border-radius: 14px;
    background: var(--mc-subtle, #f7f9f8);
    border: 1px solid var(--mc-line, #e4ebe8);
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
}

.personal-stat-box__label {
    font-size: 0.74rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--mc-ink-2, #4b5c62);
}

.personal-stat-box__val {
    font-size: 1.24rem;
    font-weight: 900;
    color: var(--mc-ink, #11181c);
    font-variant-numeric: tabular-nums;
}

.personal-callout {
    display: flex;
    align-items: flex-start;
    gap: 0.65rem;
    padding: 0.85rem 0.95rem;
    border-radius: 14px;
    font-size: 0.88rem;
    line-height: 1.48;
}

.personal-callout i {
    font-size: 1.05rem;
    margin-top: 0.1rem;
    flex-shrink: 0;
}

.personal-callout p {
    margin: 0.1rem 0 0;
}

.personal-callout--waiting {
    background: var(--mc-brand-soft, #e9f7f2);
    border: 1px solid var(--mc-brand-border, #bfe8db);
    color: var(--mc-brand, #0b6e5c);
}

.personal-callout--running {
    background: #dcfce7;
    border: 1px solid #86efac;
    color: #14532d;
}

.personal-callout--complete {
    background: #f0fdf4;
    border: 1px solid #bbf7d0;
    color: #166534;
}

.personal-callout--hold {
    background: var(--mc-danger-bg, #fef2f2);
    border: 1px solid var(--mc-danger-border, #fecaca);
    color: var(--mc-danger-ink, #b91c1c);
}

:global(html.app-dark .personal-callout--running) {
    background: rgba(16, 185, 129, 0.16);
    border-color: rgba(52, 211, 153, 0.34);
    color: #a7f3d0;
}

:global(html.app-dark .personal-callout--complete) {
    background: rgba(34, 197, 94, 0.14);
    border-color: rgba(74, 222, 128, 0.3);
    color: #bbf7d0;
}

/* Queue Board Card */
.queue-board-card {
    overflow: hidden;
}

.queue-board-card__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    padding: 1.15rem 1.4rem;
    border-bottom: 1px solid var(--mc-line, #e4ebe8);
    background: var(--mc-subtle, #f7f9f8);
    flex-wrap: wrap;
}

.queue-board-card__header h2 {
    margin: 0;
    font-size: 1.08rem;
    font-weight: 800;
    color: var(--mc-ink, #11181c);
}

.queue-board-card__header p {
    margin: 0.15rem 0 0;
    font-size: 0.85rem;
    color: var(--mc-ink-2, #4b5c62);
}

.queue-tabs {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    flex-wrap: wrap;
}

.queue-tab {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    min-height: 2.45rem;
    padding: 0.42rem 0.88rem;
    border-radius: 999px;
    border: 1.5px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    background: var(--mc-surface, #ffffff);
    color: var(--mc-ink-2, #4c5b61);
    font-size: 0.88rem;
    font-weight: 700;
    cursor: pointer;
    font-family: inherit;
    transition: all 0.15s ease;
}

.queue-tab:hover {
    color: var(--mc-ink, #11181c);
    border-color: var(--mc-line-strong, #cdd8d4);
}

.queue-tab.is-active {
    background: #0b6e5c;
    border-color: var(--mc-brand, #0b6e5c);
    color: #ffffff;
}

.queue-tab--warn.is-active {
    background: #dc2626;
    border-color: #dc2626;
    color: #ffffff;
}

.queue-tab__count {
    font-size: 0.74rem;
    font-weight: 800;
    padding: 0.08rem 0.44rem;
    border-radius: 999px;
    background: rgba(15, 118, 110, 0.1);
    color: inherit;
}

.queue-tab.is-active .queue-tab__count {
    background: rgba(255, 255, 255, 0.22);
}

.queue-content {
    padding: 1.25rem 1.4rem;
    display: flex;
    flex-direction: column;
    gap: 1rem;
    flex: 1;
}

.next-spotlight {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    padding: 1rem 1.15rem;
    border-radius: 11px;
    background: var(--mc-brand-soft, #e9f7f2);
    border: 1px solid var(--mc-brand-border, #c5e5dc);
}

.next-spotlight.is-own {
    border-color: var(--mc-brand, #0b6e5c);
    box-shadow: 0 0 0 2px rgba(11, 110, 92, 0.12);
}

.next-spotlight__left {
    display: flex;
    align-items: center;
    gap: 0.9rem;
    min-width: 0;
}

.next-spotlight__badge {
    min-width: 3.4rem;
    height: 3.2rem;
    padding: 0 0.65rem;
    border-radius: 9px;
    background: #0b6e5c;
    color: #ffffff;
    font-size: 1.2rem;
    font-weight: 700;
    display: grid;
    place-items: center;
    flex-shrink: 0;
    font-variant-numeric: tabular-nums;
}

.next-spotlight__info {
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
    min-width: 0;
}

.next-spotlight__title-row {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.next-spotlight__title-row strong {
    font-size: 1.15rem;
    font-weight: 900;
    color: var(--mc-ink, #11181c);
    font-variant-numeric: tabular-nums;
}

.next-spotlight__sub {
    font-size: 0.85rem;
    font-weight: 700;
    color: var(--mc-brand, #0b6e5c);
    line-height: 1.35;
}

.token-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(235px, 1fr));
    gap: 0.8rem;
}

.token-tile {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.85rem 1rem;
    border-radius: 14px;
    background: var(--mc-subtle, #f7f9f8);
    border: 1px solid var(--mc-line, #e4ebe8);
    transition: border-color 0.15s ease, transform 0.15s ease;
}

.token-tile:hover {
    border-color: var(--mc-line-strong, #cdd8d4);
}

.token-tile.is-next {
    background: var(--mc-brand-soft, #e9f7f2);
    border-color: var(--mc-brand-border, #c5e5dc);
}

.token-tile.is-own {
    background: var(--mc-brand-soft, #e9f7f2);
    border-color: var(--mc-brand, #0b6e5c);
    box-shadow: 0 0 0 2px rgba(15, 118, 110, 0.12);
}

.token-tile--held {
    background: var(--mc-danger-bg, #fef2f2);
    border-color: var(--mc-danger-border, #fecaca);
}

.token-tile__left {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    min-width: 0;
}

.token-tile__pos {
    width: 2.35rem;
    height: 2.35rem;
    border-radius: 10px;
    background: var(--mc-brand-soft, #e9f7f2);
    color: var(--mc-brand, #0b6e5c);
    font-size: 0.92rem;
    font-weight: 800;
    display: grid;
    place-items: center;
    flex-shrink: 0;
    font-variant-numeric: tabular-nums;
}

.token-tile.is-next .token-tile__pos,
.token-tile.is-own .token-tile__pos {
    background: #0b6e5c;
    color: #ffffff;
}

.token-tile__pos--held {
    background: #fee2e2;
    color: #dc2626;
}

.token-tile__info {
    display: flex;
    flex-direction: column;
    gap: 0.18rem;
    min-width: 0;
}

.token-tile__title-row {
    display: flex;
    align-items: center;
    gap: 0.48rem;
}

.token-tile__title-row strong {
    font-size: 0.98rem;
    font-weight: 800;
    color: var(--mc-ink, #11181c);
    font-variant-numeric: tabular-nums;
}

.own-badge {
    font-size: 0.72rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    padding: 0.14rem 0.48rem;
    border-radius: 999px;
    background: #0b6e5c;
    color: #ffffff;
}

.token-tile__eta {
    font-size: 0.82rem;
    font-weight: 600;
    color: var(--mc-ink-2, #4b5c62);
}

.token-tile__status {
    font-size: 0.76rem;
    font-weight: 800;
    padding: 0.24rem 0.64rem;
    border-radius: 999px;
    background: var(--mc-subtle, #f5f7f6);
    color: var(--mc-ink, #11181c);
    white-space: nowrap;
}

.token-tile__status.is-next {
    background: var(--mc-brand-soft, #e9f7f2);
    color: var(--mc-brand, #0b6e5c);
}

.token-tile__status.is-own {
    background: #0b6e5c;
    color: #ffffff;
}

/* Completed Chips Grid */
.completed-chips-grid {
    display: flex;
    flex-wrap: wrap;
    gap: 0.65rem;
}

.completed-token-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.44rem;
    padding: 0.52rem 0.88rem;
    border-radius: 11px;
    background: #f0fdf4;
    border: 1px solid #bbf7d0;
    color: #166534;
    font-size: 0.88rem;
    font-weight: 700;
}

:global(html.app-dark .completed-token-chip) {
    background: rgba(34, 197, 94, 0.14);
    border-color: rgba(74, 222, 128, 0.3);
    color: #86efac;
}

.completed-token-chip.is-own {
    border-color: var(--mc-brand, #0b6e5c);
    box-shadow: 0 0 0 2px rgba(15, 118, 110, 0.12);
}

/* Empty Queue State */
.queue-empty {
    text-align: center;
    padding: 2.25rem 1rem;
}

.queue-empty__icon {
    width: 3.3rem;
    height: 3.3rem;
    border-radius: 50%;
    background: var(--mc-subtle, #f7f9f8);
    color: var(--mc-brand, #0b6e5c);
    display: grid;
    place-items: center;
    font-size: 1.4rem;
    margin: 0 auto 0.7rem;
}

.queue-empty__title {
    margin: 0;
    font-size: 1.06rem;
    font-weight: 800;
    color: var(--mc-ink, #11181c);
}

.queue-empty__sub {
    margin: 0.28rem 0 0;
    font-size: 0.88rem;
    color: var(--mc-ink-2, #4b5c62);
}

/* Inactive / Timing-Only Layout */
.inactive-layout {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
}

.schedule-status-card {
    padding: 2.25rem 1.75rem;
    text-align: center;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.85rem;
}

.schedule-status-card__icon {
    width: 3.25rem;
    height: 3.25rem;
    border-radius: 11px;
    display: grid;
    place-items: center;
    font-size: 1.45rem;
}

.schedule-status-card__icon.is-upcoming {
    background: #e0f2fe;
    color: #0284c7;
}

.schedule-status-card__icon.is-closed {
    background: #fee2e2;
    color: #dc2626;
}

:global(html.app-dark .schedule-status-card__icon.is-upcoming) {
    background: rgba(14, 165, 233, 0.18);
    color: #7dd3fc;
}

:global(html.app-dark .schedule-status-card__icon.is-closed) {
    background: rgba(220, 38, 38, 0.2);
    color: #fca5a5;
}

.schedule-status-card__icon.is-ended {
    background: var(--mc-subtle, #f5f7f6);
    color: var(--mc-ink-2, #4b5c62);
}

.schedule-status-card__title {
    margin: 0;
    font-size: 1.32rem;
    font-weight: 800;
    color: var(--mc-ink, #11181c);
    letter-spacing: -0.025em;
}

.schedule-status-card__copy {
    margin: 0;
    max-width: 34rem;
    font-size: 0.92rem;
    color: var(--mc-ink-2, #4b5c62);
    line-height: 1.5;
}

.schedule-compare-grid {
    width: 100%;
    max-width: 38rem;
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.85rem;
    margin-top: 0.5rem;
}

.schedule-slot-tile {
    padding: 1rem 1.1rem;
    border-radius: 16px;
    border: 1px solid var(--mc-line, #e4ebe8);
    background: var(--mc-subtle, #f7f9f8);
    text-align: left;
    cursor: pointer;
    font-family: inherit;
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    transition: all 0.16s ease;
}

.schedule-slot-tile:hover {
    border-color: var(--mc-brand-border, #c5e5dc);
}

.schedule-slot-tile.is-selected {
    background: var(--mc-surface, #ffffff);
    border-color: var(--mc-brand, #0b6e5c);
    box-shadow: 0 0 0 2px rgba(11, 110, 92, 0.12);
}

.schedule-slot-tile__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.45rem;
}

.schedule-slot-tile__name {
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    font-size: 0.86rem;
    font-weight: 700;
    color: var(--mc-ink-2, #4b5c62);
}

.schedule-slot-tile__time {
    font-size: 1rem;
    font-weight: 800;
    color: var(--mc-ink, #11181c);
}

.schedule-status-card__cta {
    margin-top: 0.5rem;
}

.schedule-status-card__cta :deep(.p-button) {
    width: auto !important;
}

/* Booked Token Preview (when session hasn't started yet) */
.booked-token-preview {
    padding: 1.35rem 1.5rem;
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.booked-token-preview__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}

.booked-token-preview__main {
    display: flex;
    align-items: center;
    gap: 1.1rem;
    flex-wrap: wrap;
}

.token-square-badge {
    min-width: 4.8rem;
    padding: 0.65rem 0.85rem;
    border-radius: 10px;
    background: #0e2420;
    color: #ffffff;
    display: flex;
    flex-direction: column;
    align-items: center;
    line-height: 1.05;
}

.token-square-badge span {
    font-size: 0.7rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    opacity: 0.92;
}

.token-square-badge strong {
    font-size: 1.95rem;
    font-weight: 900;
    font-variant-numeric: tabular-nums;
}

.booked-token-preview__details {
    display: flex;
    flex-direction: column;
    gap: 0.24rem;
}

.booked-token-preview__details strong {
    font-size: 1.06rem;
    font-weight: 800;
    color: var(--mc-ink, #11181c);
}

.booked-token-preview__details span {
    font-size: 0.9rem;
    font-weight: 700;
    color: var(--mc-brand, #0b6e5c);
}

.booked-token-preview__details small {
    font-size: 0.84rem;
    color: var(--mc-ink-2, #4b5c62);
    line-height: 1.45;
}

@media (min-width: 1024px) {
    .live-stage {
        grid-template-columns: minmax(380px, 0.92fr) minmax(0, 1.08fr);
        gap: 1.5rem;
    }

    .live-stage:not(.has-personal-token) .now-serving-hero {
        flex: 1;
        min-height: 520px;
    }

    .now-serving-hero {
        padding: 1.85rem 2rem;
    }

    .now-serving-hero__number {
        font-size: clamp(6.25rem, 8.2vw, 8.75rem);
    }

    .now-serving-hero__hint {
        font-size: 0.98rem;
    }

    .hero-metric {
        padding: 0.95rem 1.1rem;
    }

    .hero-metric__val {
        font-size: 1.58rem;
    }

    .queue-board-card__header {
        padding: 1.25rem 1.5rem;
    }

    .queue-board-card__header h2 {
        font-size: 1.22rem;
    }

    .queue-content {
        padding: 1.35rem 1.5rem;
    }

    .token-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.85rem;
    }

    .token-tile {
        padding: 0.95rem 1.1rem;
    }

    .token-tile__pos {
        width: 2.55rem;
        height: 2.55rem;
        font-size: 0.98rem;
    }

    .token-tile__title-row strong {
        font-size: 1.08rem;
    }

    .token-tile__eta {
        font-size: 0.86rem;
    }
}

@media (min-width: 1440px) {
    .live-stage {
        grid-template-columns: minmax(480px, 0.94fr) minmax(0, 1.06fr);
        gap: 1.75rem;
    }

    .live-stage:not(.has-personal-token) .now-serving-hero {
        min-height: 590px;
    }

    .now-serving-hero {
        padding: 2.15rem 2.35rem;
    }

    .now-serving-hero__number {
        font-size: clamp(7.5rem, 9.2vw, 10.25rem);
    }

    .now-serving-hero__hint {
        font-size: 1.06rem;
        padding: 0.58rem 1.25rem;
    }

    .hero-metric__val {
        font-size: 1.75rem;
    }

    .hero-metric__lbl {
        font-size: 0.78rem;
    }

    .next-spotlight {
        padding: 1.2rem 1.35rem;
    }

    .next-spotlight__badge {
        min-width: 4.1rem;
        height: 3.85rem;
        font-size: 1.45rem;
    }

    .next-spotlight__title-row strong {
        font-size: 1.3rem;
    }

    .next-spotlight__sub {
        font-size: 0.92rem;
    }

    .token-tile__title-row strong {
        font-size: 1.14rem;
    }
}

@media (max-width: 640px) {
    .live-board {
        gap: 0.9rem;
    }

    .session-toolbar {
        padding: 0.9rem 0.95rem;
        gap: 0.75rem;
        border-radius: 16px;
    }

    .session-toolbar__left {
        gap: 0.72rem;
        align-items: flex-start;
    }

    .session-avatar {
        width: 2.45rem;
        height: 2.45rem;
        border-radius: 12px;
        font-size: 1.1rem;
    }

    .session-toolbar__heading h1 {
        font-size: 1.24rem;
    }

    .session-toolbar__sub {
        font-size: 0.8rem;
        row-gap: 0.18rem;
        column-gap: 0.6rem;
    }

    .sub-sep {
        display: none;
    }

    .session-toolbar__right {
        width: 100%;
        justify-content: space-between;
        flex-wrap: nowrap;
        gap: 0.55rem;
    }

    .session-segmented {
        flex: 1;
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .session-segmented__btn {
        justify-content: center;
        padding: 0.4rem 0.55rem;
        min-height: 2.3rem;
        font-size: 0.82rem;
        white-space: nowrap;
    }

    .refresh-btn {
        width: 2.6rem !important;
        height: 2.6rem;
        min-height: 2.6rem;
        padding: 0 !important;
        justify-content: center;
    }

    .refresh-btn :deep(.p-button-label) {
        display: none;
    }

    .now-serving-hero {
        padding: 1.15rem;
        gap: 1rem;
        border-radius: 18px;
    }

    .now-serving-hero__eyebrow {
        font-size: 0.72rem;
        padding: 0.26rem 0.68rem;
    }

    .now-serving-hero__sync {
        font-size: 0.75rem;
    }

    .now-serving-hero__center {
        padding: 0.35rem 0;
    }

    .now-serving-hero__empty-icon {
        width: 3.1rem;
        height: 3.1rem;
        font-size: 1.35rem;
        margin-bottom: 0.55rem;
    }

    .now-serving-hero__empty-title {
        font-size: 1.24rem;
    }

    .now-serving-hero__hint {
        font-size: 0.84rem;
        padding: 0.5rem 0.85rem;
    }

    .now-serving-hero__footer {
        gap: 0.8rem;
        padding-top: 0.9rem;
    }

    .hero-progress__labels {
        font-size: 0.78rem;
    }

    .hero-metrics-row,
.hero-metrics-row.is-three {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.55rem;
    }

    .hero-metrics-row.is-three .hero-metric:last-child {
        grid-column: 1 / -1;
        flex-direction: row-reverse;
        align-items: center;
        justify-content: space-between;
        padding: 0.72rem 0.95rem;
    }

    .hero-metric {
        padding: 0.7rem 0.82rem;
        border-radius: 12px;
    }

    .hero-metric__val {
        font-size: 1.18rem;
    }

    .hero-metric__lbl {
        font-size: 0.68rem;
    }

    .schedule-status-card__title {
        font-size: 1.2rem;
    }

    .queue-board-card__header {
        padding: 0.85rem 0.95rem;
        gap: 0.6rem;
    }

    .queue-tabs {
        width: 100%;
        max-width: 100%;
        flex-wrap: nowrap;
        overflow-x: auto;
        scrollbar-width: none;
        -webkit-overflow-scrolling: touch;
    }

    .queue-tabs::-webkit-scrollbar {
        display: none;
    }

    .queue-tab {
        font-size: 0.78rem;
        min-height: 2.1rem;
        padding: 0.32rem 0.68rem;
        gap: 0.35rem;
        white-space: nowrap;
        flex-shrink: 0;
    }

    .family-token-chips {
        max-width: 100%;
        flex-wrap: nowrap;
        overflow-x: auto;
        scrollbar-width: none;
        -webkit-overflow-scrolling: touch;
    }

    .family-token-chips::-webkit-scrollbar {
        display: none;
    }

    .family-token-chip {
        white-space: nowrap;
        flex-shrink: 0;
    }

    .queue-content {
        padding: 0.9rem;
        gap: 0.75rem;
    }

    .next-spotlight {
        flex-wrap: nowrap;
        padding: 0.85rem 0.9rem;
        gap: 0.65rem;
    }

    .next-spotlight__left {
        gap: 0.7rem;
    }

    .next-spotlight__badge {
        min-width: 2.95rem;
        height: 2.85rem;
        font-size: 1.05rem;
        border-radius: 11px;
    }

    .next-spotlight__title-row strong {
        font-size: 1rem;
    }

    .next-spotlight__sub {
        font-size: 0.76rem;
    }

    .schedule-compare-grid {
        grid-template-columns: 1fr;
    }

    .token-grid {
        grid-template-columns: 1fr;
        gap: 0.6rem;
    }

    .token-tile {
        padding: 0.75rem 0.85rem;
    }
}
</style>
