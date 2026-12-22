<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    echo,
    echoIsConfigured,
    useEcho,
    useEchoPublic,
} from '@laravel/echo-vue';
import {
    ArrowLeft,
    ArrowRight,
    Bell,
    CheckCircle2,
    Clock,
    HeartPulse,
    Hourglass,
    Maximize2,
    Megaphone,
    Minimize2,
    Moon,
    PauseCircle,
    QrCode,
    RefreshCw,
    Sun,
    Volume2,
    VolumeX,
    Wifi,
    X,
} from '@lucide/vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import ClinicConnectCredit from '@/components/ClinicConnectCredit.vue';
import { useTvAnnouncer } from '@/composables/useTvAnnouncer';
import http from '@/lib/http';
import { buildQrSvgModel } from '@/lib/qrcode';
import { dashboard as adminDashboard } from '@/routes';
import { snapshot as liveDisplaySnapshot } from '@/routes/admin/live-display';

type QueueItem = {
    token: string;
    sequence: number;
    status: 'running' | 'pending' | 'on_hold' | 'complete';
};

type ClinicDisplayMeta = {
    name: string;
    tagline: string | null;
    doctorName: string | null;
    doctorQualifications: string | null;
    phone: string | null;
    logoUrl: string | null;
};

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

type LiveDisplayPinUpdatedEvent = {
    walkInPin?: string;
    pinDate?: string;
};

type LiveSnapshotResponse = {
    snapshot: WsQueueSnapshot;
    walkInPin?: string;
    walkInUrl?: string;
    serverTimeMs?: number;
};

type PusherConnectionLike = {
    state?: string;
    bind?: (event: string, cb: (...args: unknown[]) => void) => void;
    unbind?: (event: string, cb: (...args: unknown[]) => void) => void;
};

type PusherClientLike = {
    connection?: PusherConnectionLike;
    connect?: () => void;
};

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
    walkInPin: string;
    walkInUrl: string;
    clinicDisplay: ClinicDisplayMeta;
}>();

const reloadPropKeys = [
    'today',
    'todayFormatted',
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
    'walkInPin',
    'walkInUrl',
];

const {
    audioMode,
    audioUnlocked,
    isSpeaking,
    unlockAudio,
    announceToken,
    testAnnouncement,
    cycleAudioMode,
} = useTvAnnouncer();

const wsSnapshot = ref<WsQueueSnapshot | null>(null);
const wsConnected = ref(false);
const manualSessionOverride = ref<'Morning' | 'Evening' | null>(null);
const isRefreshing = ref(false);
const lastSyncedAt = ref<Date>(new Date());
const isCallingHighlight = ref(false);
const isFullscreen = ref(false);
const canFullscreen = ref(false);
const controlsIdle = ref(false);
const isWideLogo = ref(false);
const logoImgRef = ref<HTMLImageElement | null>(null);
const audioUnlockBtnRef = ref<HTMLButtonElement | null>(null);
const liveWalkInPin = ref<string>(props.walkInPin);
const liveWalkInUrl = ref<string>(props.walkInUrl);
const isPinUpdatedFlash = ref(false);
const isQrExpanded = ref(false);

const POLL_INTERVAL_FALLBACK_MS = 4_000;
const POLL_INTERVAL_HEARTBEAT_MS = 25_000;

let isPageActive = true;
let isPollInFlight = false;
let calloutTimer: ReturnType<typeof setTimeout> | null = null;
let pinFlashTimer: ReturnType<typeof setTimeout> | null = null;
let fallbackReloadTimer: ReturnType<typeof setTimeout> | null = null;
let pollTimer: ReturnType<typeof setTimeout> | null = null;
let idleControlsTimer: ReturnType<typeof setTimeout> | null = null;
let clockInterval: ReturnType<typeof setInterval> | null = null;
let wakeLockSentinel: { release: () => Promise<void> } | null = null;
let lastAnnouncedKey: string | null = null;
let boundPusherConnection: PusherConnectionLike | null = null;
let boundPusherStateHandler: ((...args: unknown[]) => void) | null = null;

function decodeCompactQueue(tuples: CompactQueueTuple[]): QueueItem[] {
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
    }));
}

const liveTodayFormatted = computed<string>(
    () => wsSnapshot.value?.todayFormatted ?? props.todayFormatted,
);
const liveCurrentSession = computed<'Morning' | 'Evening'>(
    () => wsSnapshot.value?.currentSession ?? props.currentSession,
);
const liveMorningTimings = computed<string | null>(() =>
    wsSnapshot.value !== null
        ? wsSnapshot.value.morningTimings
        : props.morningTimings,
);
const liveEveningTimings = computed<string | null>(() =>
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
const liveNoticeText = computed<string | null>(() =>
    wsSnapshot.value !== null ? wsSnapshot.value.noticeText : props.noticeText,
);
const liveMorningRunningToken = computed<string | null>(() =>
    wsSnapshot.value !== null
        ? wsSnapshot.value.morningRunningToken
        : props.morningRunningToken,
);
const liveEveningRunningToken = computed<string | null>(() =>
    wsSnapshot.value !== null
        ? wsSnapshot.value.eveningRunningToken
        : props.eveningRunningToken,
);
const liveMorningQueue = computed<QueueItem[]>(() =>
    wsSnapshot.value
        ? decodeCompactQueue(wsSnapshot.value.m)
        : props.morningQueue,
);
const liveEveningQueue = computed<QueueItem[]>(() =>
    wsSnapshot.value
        ? decodeCompactQueue(wsSnapshot.value.e)
        : props.eveningQueue,
);

const activeSession = computed<'Morning' | 'Evening'>(
    () => manualSessionOverride.value ?? liveCurrentSession.value,
);

watch(liveCurrentSession, (nextSession, prevSession) => {
    if (prevSession && nextSession !== prevSession) {
        manualSessionOverride.value = null;
    }
});

const activeQueue = computed<QueueItem[]>(() =>
    activeSession.value === 'Morning'
        ? liveMorningQueue.value
        : liveEveningQueue.value,
);

const activeTimings = computed<string | null>(() =>
    activeSession.value === 'Morning'
        ? liveMorningTimings.value
        : liveEveningTimings.value,
);

const activeIsClosed = computed<boolean>(() =>
    activeSession.value === 'Morning'
        ? liveIsMorningClosed.value
        : liveIsEveningClosed.value,
);

const activeRunningToken = computed<string | null>(() =>
    activeSession.value === 'Morning'
        ? liveMorningRunningToken.value
        : liveEveningRunningToken.value,
);

const pendingTokens = computed<QueueItem[]>(() =>
    activeQueue.value.filter((item) => item.status === 'pending'),
);

const onHoldTokens = computed<QueueItem[]>(() =>
    activeQueue.value.filter((item) => item.status === 'on_hold'),
);

const completedTokens = computed<QueueItem[]>(() =>
    activeQueue.value.filter((item) => item.status === 'complete'),
);

const totalTokens = computed<number>(() => activeQueue.value.length);

const progressPercent = computed<number>(() => {
    if (totalTokens.value <= 0) {
        return 0;
    }

    return Math.min(
        100,
        Math.round((completedTokens.value.length / totalTokens.value) * 100),
    );
});

const nextInLineToken = computed<QueueItem | null>(
    () => pendingTokens.value[0] ?? null,
);

const upcomingGridTokens = computed<QueueItem[]>(() =>
    pendingTokens.value.slice(1, 9),
);

const hiddenPendingCount = computed<number>(() =>
    Math.max(0, pendingTokens.value.length - 9),
);

const qrModel = computed(() =>
    buildQrSvgModel(
        liveWalkInUrl.value ||
            props.walkInUrl ||
            (typeof window !== 'undefined'
                ? `${window.location.origin}/care/walk-in`
                : '/care/walk-in'),
    ),
);

const walkInPinDigits = computed<string[]>(() => {
    const clean = (liveWalkInPin.value || '0000')
        .replace(/\D+/g, '')
        .padStart(4, '0')
        .slice(0, 4);

    return clean.split('');
});

watch(
    () => props.walkInPin,
    (nextPin) => {
        if (nextPin && nextPin !== liveWalkInPin.value) {
            liveWalkInPin.value = nextPin;
        }
    },
);

watch(
    () => props.walkInUrl,
    (nextUrl) => {
        if (nextUrl && nextUrl !== liveWalkInUrl.value) {
            liveWalkInUrl.value = nextUrl;
        }
    },
);

function triggerPinUpdatedFlash(): void {
    isPinUpdatedFlash.value = true;

    if (pinFlashTimer) {
        clearTimeout(pinFlashTimer);
    }

    pinFlashTimer = setTimeout(() => {
        isPinUpdatedFlash.value = false;
    }, 4000);
}

const recentCompletedTokens = computed<QueueItem[]>(() =>
    completedTokens.value.slice(-6).reverse(),
);

const allCompleted = computed<boolean>(
    () =>
        !activeIsClosed.value &&
        totalTokens.value > 0 &&
        !activeRunningToken.value &&
        pendingTokens.value.length === 0 &&
        onHoldTokens.value.length === 0,
);

// Deterministic IST Clock (UTC+5:30) — works on every Smart TV even without ICU timezone tables
const IST_OFFSET_MS = 330 * 60 * 1000;

const getIstClockParts = (): { hours24: number; minutes: number } => {
    const ist = new Date(Date.now() + IST_OFFSET_MS);

    return {
        hours24: ist.getUTCHours(),
        minutes: ist.getUTCMinutes(),
    };
};

const formatIstTime = (): string => {
    const { hours24, minutes } = getIstClockParts();
    const suffix = hours24 >= 12 ? 'PM' : 'AM';
    const h12 = hours24 % 12 === 0 ? 12 : hours24 % 12;

    return `${h12}:${String(minutes).padStart(2, '0')} ${suffix}`;
};

const getKolkataMinutes = (): number => {
    const { hours24, minutes } = getIstClockParts();

    return hours24 * 60 + minutes;
};

const clockTime = ref<string>(formatIstTime());
const nowMinutes = ref<number>(getKolkataMinutes());
const nowTick = ref<number>(Date.now());

function formatEstimatedTime(offsetIndex: number): string {
    const avgMinsPerToken = 10;
    const totalMinutes = nowMinutes.value + (offsetIndex + 1) * avgMinsPerToken;
    const normalized = ((totalMinutes % 1440) + 1440) % 1440;
    const h24 = Math.floor(normalized / 60);
    const m = normalized % 60;
    const suffix = h24 >= 12 ? 'PM' : 'AM';
    const h12 = h24 % 12 === 0 ? 12 : h24 % 12;

    return `~${h12}:${String(m).padStart(2, '0')} ${suffix}`;
}

const lastSyncedLabel = computed<string>(() => {
    const diffSec = Math.max(
        0,
        Math.floor((nowTick.value - lastSyncedAt.value.getTime()) / 1000),
    );

    if (diffSec < 35) {
        return wsConnected.value ? 'Live · Real-time' : 'Live · Auto-Sync';
    }

    if (diffSec < 60) {
        return `Synced ${diffSec}s ago`;
    }

    return `Synced ${Math.floor(diffSec / 60)}m ago`;
});

const audioModeLabel = computed<string>(() => {
    switch (audioMode.value) {
        case 'chime_voice':
            return 'Voice + Chime';
        case 'chime_only':
            return 'Chime Only';
        default:
            return 'Muted';
    }
});

const doctorSubtitle = computed<string>(() => {
    const name = props.clinicDisplay.doctorName?.trim() ?? '';
    const qual = props.clinicDisplay.doctorQualifications?.trim() ?? '';

    if (name && qual) {
        return `${name}, ${qual}`;
    }

    return name || props.clinicDisplay.tagline || 'Live Waiting-Room Display';
});

function triggerCalloutEffect(token: string): void {
    isCallingHighlight.value = true;

    if (calloutTimer) {
        clearTimeout(calloutTimer);
    }

    calloutTimer = setTimeout(() => {
        isCallingHighlight.value = false;
    }, 4800);

    void announceToken(token);
}

// Announce ONLY when active running token transitions to a new non-empty value
watch(
    () => [activeSession.value, activeRunningToken.value] as const,
    ([session, token]) => {
        const key = token ? `${session}:${token}` : null;

        if (lastAnnouncedKey === null) {
            // Seed initial state on first mount without playing audio immediately
            lastAnnouncedKey = key ?? '__none__';

            return;
        }

        if (key && key !== lastAnnouncedKey) {
            lastAnnouncedKey = key;
            triggerCalloutEffect(token!);
        } else if (!key) {
            lastAnnouncedKey = '__none__';
        }
    },
    { immediate: true },
);

function getPusherClient(): PusherClientLike | null {
    if (!echoIsConfigured()) {
        return null;
    }

    try {
        const instance = echo() as unknown as {
            connector?: { pusher?: PusherClientLike };
        };

        return instance?.connector?.pusher ?? null;
    } catch {
        return null;
    }
}

function scheduleNextPoll(delayMs?: number): void {
    if (!isPageActive) {
        return;
    }

    if (pollTimer) {
        clearTimeout(pollTimer);
        pollTimer = null;
    }

    const nextDelay =
        delayMs ??
        (wsConnected.value
            ? POLL_INTERVAL_HEARTBEAT_MS
            : POLL_INTERVAL_FALLBACK_MS);

    pollTimer = setTimeout(() => {
        pollTimer = null;
        void pollSnapshot(false);
    }, nextDelay);
}

async function pollSnapshot(showSpinner = false): Promise<void> {
    if (!isPageActive || isPollInFlight) {
        return;
    }

    isPollInFlight = true;

    if (showSpinner) {
        isRefreshing.value = true;
    }

    try {
        const { data } = await http.get<LiveSnapshotResponse>(
            liveDisplaySnapshot.url({
                query: { _t: Date.now() },
            }),
            {
                timeout: 8000,
                headers: {
                    'Cache-Control': 'no-cache',
                    Pragma: 'no-cache',
                },
            },
        );

        if (!isPageActive) {
            return;
        }

        if (data?.snapshot && Array.isArray(data.snapshot.m)) {
            wsSnapshot.value = data.snapshot;
            lastSyncedAt.value = new Date();
            nowTick.value = Date.now();
        }

        if (data?.walkInPin && data.walkInPin !== liveWalkInPin.value) {
            liveWalkInPin.value = data.walkInPin;
            triggerPinUpdatedFlash();
        }

        if (data?.walkInUrl && data.walkInUrl !== liveWalkInUrl.value) {
            liveWalkInUrl.value = data.walkInUrl;
        }
    } catch {
        // Keep displaying current state and automatically retry on next tick
    } finally {
        isPollInFlight = false;

        if (showSpinner) {
            isRefreshing.value = false;
        }

        scheduleNextPoll();
    }
}

function reloadFromServer(): void {
    if (!isPageActive || isRefreshing.value) {
        return;
    }

    if (!isPollInFlight) {
        void pollSnapshot(true);

        return;
    }

    isRefreshing.value = true;

    router.reload({
        only: reloadPropKeys,
        onSuccess: () => {
            wsSnapshot.value = null;
            lastSyncedAt.value = new Date();
            nowTick.value = Date.now();
        },
        onFinish: () => {
            isRefreshing.value = false;
        },
    });
}

// Zero-HTTP real-time hydration via Laravel Reverb WebSocket snapshot
// Wrapped safely so Smart TVs with blocked/unsupported WebSockets fall back smoothly to JSON Auto-Sync
try {
    useEchoPublic('live-queue', 'QueueUpdated', (event?: QueueUpdatedEvent) => {
        if (!isPageActive) {
            return;
        }

        if (event?.affectsPublicQueue === false) {
            return;
        }

        wsConnected.value = true;

        if (event?.snapshot && Array.isArray(event.snapshot.m)) {
            wsSnapshot.value = event.snapshot;
            lastSyncedAt.value = new Date();
            nowTick.value = Date.now();

            return;
        }

        if (fallbackReloadTimer) {
            clearTimeout(fallbackReloadTimer);
        }

        fallbackReloadTimer = setTimeout(() => {
            fallbackReloadTimer = null;
            void pollSnapshot(false);
        }, 300);
    });

    // Live updates for the waiting-room Walk-In QR PIN (private admin channel — never public)
    useEcho(
        'admin.live-display',
        'LiveDisplayPinUpdated',
        (event?: LiveDisplayPinUpdatedEvent) => {
            if (!isPageActive || !event?.walkInPin) {
                return;
            }

            wsConnected.value = true;

            if (event.walkInPin !== liveWalkInPin.value) {
                liveWalkInPin.value = event.walkInPin;
                triggerPinUpdatedFlash();
            }
        },
    );
} catch {
    wsConnected.value = false;
}

function bindEchoConnectionMonitor(): void {
    const pusher = getPusherClient();
    const connection = pusher?.connection;

    if (!connection) {
        wsConnected.value = false;

        return;
    }

    wsConnected.value = connection.state === 'connected';

    if (typeof connection.bind === 'function') {
        boundPusherConnection = connection;
        boundPusherStateHandler = (...args: unknown[]) => {
            const payload = args[0] as { current?: string } | undefined;
            const state = payload?.current ?? connection.state ?? '';
            const nextConnected = state === 'connected';

            if (wsConnected.value !== nextConnected) {
                wsConnected.value = nextConnected;
                scheduleNextPoll(
                    nextConnected
                        ? POLL_INTERVAL_HEARTBEAT_MS
                        : POLL_INTERVAL_FALLBACK_MS,
                );
            }
        };

        connection.bind('state_change', boundPusherStateHandler);
    }
}

function unbindEchoConnectionMonitor(): void {
    if (
        boundPusherConnection &&
        boundPusherStateHandler &&
        typeof boundPusherConnection.unbind === 'function'
    ) {
        try {
            boundPusherConnection.unbind(
                'state_change',
                boundPusherStateHandler,
            );
        } catch {
            // Ignore cleanup errors
        }
    }

    boundPusherConnection = null;
    boundPusherStateHandler = null;
}

function handleNetworkOnline(): void {
    const pusher = getPusherClient();

    if (
        pusher &&
        pusher.connection &&
        pusher.connection.state !== 'connected' &&
        typeof pusher.connect === 'function'
    ) {
        try {
            pusher.connect();
        } catch {
            // Ignore reconnect errors; polling will sync immediately
        }
    }

    void pollSnapshot(false);
}

async function requestScreenWakeLock(): Promise<void> {
    if (
        typeof navigator === 'undefined' ||
        !('wakeLock' in navigator) ||
        document.visibilityState !== 'visible'
    ) {
        return;
    }

    try {
        const nav = navigator as Navigator & {
            wakeLock?: {
                request: (
                    type: 'screen',
                ) => Promise<{ release: () => Promise<void> }>;
            };
        };

        if (nav.wakeLock) {
            wakeLockSentinel = await nav.wakeLock.request('screen');
        }
    } catch {
        // Ignore unsupported or battery-restricted wake lock rejections
    }
}

type FullscreenDoc = Document & {
    webkitFullscreenElement?: Element | null;
    webkitFullscreenEnabled?: boolean;
    webkitExitFullscreen?: () => Promise<void> | void;
};

type FullscreenEl = HTMLElement & {
    webkitRequestFullscreen?: () => Promise<void> | void;
};

function getFullscreenElement(): Element | null {
    const doc = document as FullscreenDoc;

    return doc.fullscreenElement ?? doc.webkitFullscreenElement ?? null;
}

function syncFullscreenState(): void {
    isFullscreen.value = Boolean(getFullscreenElement());

    if (!isFullscreen.value) {
        controlsIdle.value = false;
    } else {
        resetIdleControlsTimer();
    }
}

async function toggleFullscreen(): Promise<void> {
    if (!canFullscreen.value) {
        return;
    }

    const doc = document as FullscreenDoc;
    const root = document.documentElement as FullscreenEl;

    try {
        if (!getFullscreenElement()) {
            if (typeof root.requestFullscreen === 'function') {
                await root.requestFullscreen();
            } else if (typeof root.webkitRequestFullscreen === 'function') {
                await root.webkitRequestFullscreen();
            }
        } else if (typeof doc.exitFullscreen === 'function') {
            await doc.exitFullscreen();
        } else if (typeof doc.webkitExitFullscreen === 'function') {
            await doc.webkitExitFullscreen();
        }
    } catch {
        // Ignore browser fullscreen restrictions
    }
}

function resetIdleControlsTimer(): void {
    controlsIdle.value = false;

    if (idleControlsTimer) {
        clearTimeout(idleControlsTimer);
    }

    if (isFullscreen.value) {
        idleControlsTimer = setTimeout(() => {
            controlsIdle.value = true;
        }, 4500);
    }
}

function handleVisibilityChange(): void {
    if (document.visibilityState === 'visible') {
        void requestScreenWakeLock();
        void pollSnapshot(false);
    }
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

function handleReplayCurrent(): void {
    if (activeRunningToken.value) {
        triggerCalloutEffect(activeRunningToken.value);

        return;
    }

    void testAnnouncement('01');
}

function handleEnableAudio(): void {
    void unlockAudio().then(() => {
        void testAnnouncement(activeRunningToken.value ?? '01');
    });
}

onMounted(() => {
    if (logoImgRef.value?.complete) {
        detectLogoAspect(logoImgRef.value);
    }

    const doc = document as FullscreenDoc;
    const root = document.documentElement as FullscreenEl;
    canFullscreen.value = Boolean(
        doc.fullscreenEnabled ||
            doc.webkitFullscreenEnabled ||
            typeof root.requestFullscreen === 'function' ||
            typeof root.webkitRequestFullscreen === 'function',
    );
    syncFullscreenState();
    void requestScreenWakeLock();

    bindEchoConnectionMonitor();
    // Kick off resilient polling loop (4s when WebSocket offline, 25s heartbeat when online)
    scheduleNextPoll(
        wsConnected.value ? POLL_INTERVAL_HEARTBEAT_MS : 2_500,
    );

    document.addEventListener('fullscreenchange', syncFullscreenState);
    document.addEventListener('webkitfullscreenchange', syncFullscreenState);
    document.addEventListener('visibilitychange', handleVisibilityChange);
    window.addEventListener('online', handleNetworkOnline);
    window.addEventListener('mousemove', resetIdleControlsTimer, {
        passive: true,
    });
    window.addEventListener('keydown', resetIdleControlsTimer, {
        passive: true,
    });

    // Auto-focus the audio enable button so pressing OK on any Smart TV remote enables sound immediately
    void nextTick(() => {
        if (audioMode.value !== 'muted' && !audioUnlocked.value) {
            audioUnlockBtnRef.value?.focus();
        }
    });

    clockInterval = setInterval(() => {
        clockTime.value = formatIstTime();
        nowMinutes.value = getKolkataMinutes();
        nowTick.value = Date.now();
    }, 10_000);
});

onBeforeUnmount(() => {
    isPageActive = false;

    unbindEchoConnectionMonitor();

    document.removeEventListener('fullscreenchange', syncFullscreenState);
    document.removeEventListener('webkitfullscreenchange', syncFullscreenState);
    document.removeEventListener('visibilitychange', handleVisibilityChange);
    window.removeEventListener('online', handleNetworkOnline);
    window.removeEventListener('mousemove', resetIdleControlsTimer);
    window.removeEventListener('keydown', resetIdleControlsTimer);

    if (calloutTimer) {
        clearTimeout(calloutTimer);
    }

    if (pinFlashTimer) {
        clearTimeout(pinFlashTimer);
    }

    if (fallbackReloadTimer) {
        clearTimeout(fallbackReloadTimer);
    }

    if (pollTimer) {
        clearTimeout(pollTimer);
    }

    if (idleControlsTimer) {
        clearTimeout(idleControlsTimer);
    }

    if (clockInterval) {
        clearInterval(clockInterval);
    }

    if (wakeLockSentinel) {
        void wakeLockSentinel.release().catch(() => {});
        wakeLockSentinel = null;
    }
});
</script>

<template>
    <div class="tv-shell" :class="{ 'is-fullscreen': isFullscreen }">
        <Head :title="`TV Live Queue · ${clinicDisplay.name}`" />

        <!-- Top TV Header Bar -->
        <header class="tv-topbar">
            <!-- Left: Clinic Brand -->
            <div class="tv-brand">
                <img
                    v-if="clinicDisplay.logoUrl"
                    ref="logoImgRef"
                    :src="clinicDisplay.logoUrl"
                    :alt="clinicDisplay.name"
                    class="tv-brand__logo"
                    :class="{ 'is-wide': isWideLogo }"
                    @load="handleLogoLoad"
                />
                <span v-else class="tv-brand__mark" aria-hidden="true">
                    <HeartPulse :size="24" :stroke-width="1.75" />
                </span>

                <div
                    v-if="!clinicDisplay.logoUrl || !isWideLogo"
                    class="tv-brand__copy"
                >
                    <div class="tv-brand__title-row">
                        <h1 class="tv-brand__name">{{ clinicDisplay.name }}</h1>
                        <span class="tv-live-pill">
                            <span class="tv-live-pill__dot" />
                            LIVE
                        </span>
                    </div>
                    <p class="tv-brand__sub">{{ doctorSubtitle }}</p>
                </div>
                <span v-else class="tv-live-pill">
                    <span class="tv-live-pill__dot" />
                    LIVE
                </span>
            </div>

            <!-- Center: Session Switcher & Hours -->
            <div class="tv-session-bar">
                <div
                    class="tv-session-track"
                    role="tablist"
                    aria-label="Queue session selector"
                >
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeSession === 'Morning'"
                        class="tv-session-btn"
                        :class="{ 'is-active': activeSession === 'Morning' }"
                        @click="manualSessionOverride = 'Morning'"
                    >
                        <Sun :size="15" :stroke-width="1.7" />
                        <span>Morning</span>
                        <span
                            v-if="liveMorningRunningToken"
                            class="tv-session-btn__live-dot"
                        />
                    </button>
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeSession === 'Evening'"
                        class="tv-session-btn"
                        :class="{ 'is-active': activeSession === 'Evening' }"
                        @click="manualSessionOverride = 'Evening'"
                    >
                        <Moon :size="15" :stroke-width="1.7" />
                        <span>Evening</span>
                        <span
                            v-if="liveEveningRunningToken"
                            class="tv-session-btn__live-dot is-sky"
                        />
                    </button>
                </div>

                <span v-if="activeTimings" class="tv-session-hours">
                    <Clock :size="14" :stroke-width="1.65" />
                    <span>{{ activeTimings }}</span>
                </span>
            </div>

            <!-- Right: Giant IST Clock + Quiet TV Kiosk Controls -->
            <div class="tv-topbar-right">
                <div class="tv-clock-block">
                    <strong class="tv-clock-block__time">{{
                        clockTime
                    }}</strong>
                    <span class="tv-clock-block__date">{{
                        liveTodayFormatted
                    }}</span>
                </div>

                <div
                    class="tv-controls"
                    :class="{ 'is-dimmed': controlsIdle }"
                    aria-label="TV Display Controls"
                >
                    <button
                        type="button"
                        class="tv-ctrl-btn tv-ctrl-btn--audio"
                        :class="{
                            'is-muted': audioMode === 'muted',
                            'is-speaking': isSpeaking,
                        }"
                        :title="`Audio mode: ${audioModeLabel} (click to switch)`"
                        @click="cycleAudioMode"
                    >
                        <VolumeX
                            v-if="audioMode === 'muted'"
                            :size="16"
                            :stroke-width="1.7"
                        />
                        <Bell
                            v-else-if="audioMode === 'chime_only'"
                            :size="16"
                            :stroke-width="1.7"
                        />
                        <Volume2 v-else :size="16" :stroke-width="1.7" />
                        <span class="tv-ctrl-btn__label">{{
                            audioModeLabel
                        }}</span>
                    </button>

                    <button
                        type="button"
                        class="tv-ctrl-btn"
                        :title="
                            activeRunningToken
                                ? `Re-announce Token #${activeRunningToken}`
                                : 'Test chime & voice announcement'
                        "
                        aria-label="Announce current token"
                        @click="handleReplayCurrent"
                    >
                        <Megaphone :size="16" :stroke-width="1.65" />
                    </button>

                    <button
                        type="button"
                        class="tv-ctrl-btn"
                        title="Enlarge Walk-In Registration QR & PIN"
                        aria-label="Enlarge Walk-In Registration QR & PIN"
                        @click="isQrExpanded = true"
                    >
                        <QrCode :size="16" :stroke-width="1.65" />
                    </button>

                    <button
                        type="button"
                        class="tv-ctrl-btn"
                        :disabled="isRefreshing"
                        title="Sync queue now"
                        aria-label="Sync queue now"
                        @click="reloadFromServer"
                    >
                        <RefreshCw
                            :size="15"
                            :stroke-width="1.65"
                            :class="{ 'tv-spin': isRefreshing }"
                        />
                    </button>

                    <button
                        v-if="canFullscreen"
                        type="button"
                        class="tv-ctrl-btn"
                        :title="
                            isFullscreen
                                ? 'Exit Fullscreen TV Mode'
                                : 'Enter Fullscreen TV Mode'
                        "
                        aria-label="Toggle fullscreen TV mode"
                        @click="toggleFullscreen"
                    >
                        <Minimize2
                            v-if="isFullscreen"
                            :size="16"
                            :stroke-width="1.65"
                        />
                        <Maximize2 v-else :size="16" :stroke-width="1.65" />
                    </button>

                    <Link
                        :href="adminDashboard().url"
                        class="tv-ctrl-btn tv-ctrl-btn--back"
                        title="Back to Admin Panel"
                        aria-label="Back to Admin Panel"
                    >
                        <ArrowLeft :size="16" :stroke-width="1.65" />
                    </Link>
                </div>
            </div>
        </header>

        <!-- Main Widescreen 2-Column Kiosk Stage -->
        <main class="tv-stage">
            <!-- LEFT HERO COLUMN: NOW SERVING -->
            <section
                class="tv-hero-card"
                :class="{
                    'is-calling': isCallingHighlight,
                    'is-closed': activeIsClosed,
                    'is-idle': !activeRunningToken && !activeIsClosed,
                }"
                aria-live="polite"
            >
                <div class="tv-hero-card__glow" aria-hidden="true" />

                <!-- Hero Top Status Strip -->
                <div class="tv-hero-top">
                    <span class="tv-hero-pill">
                        <span
                            class="tv-hero-pill__dot"
                            :class="{ 'is-calling': isCallingHighlight }"
                        />
                        <template v-if="activeIsClosed">
                            SESSION CLOSED · {{ activeSession.toUpperCase() }}
                        </template>
                        <template v-else-if="activeRunningToken">
                            {{
                                isCallingHighlight
                                    ? 'CALLING NOW'
                                    : 'NOW SERVING'
                            }}
                            · {{ activeSession.toUpperCase() }}
                        </template>
                        <template v-else-if="allCompleted">
                            SESSION COMPLETED ·
                            {{ activeSession.toUpperCase() }}
                        </template>
                        <template v-else>
                            {{ activeSession.toUpperCase() }} QUEUE · STANDBY
                        </template>
                    </span>

                    <span class="tv-hero-sync">
                        <Wifi :size="14" :stroke-width="1.7" />
                        <span>{{ lastSyncedLabel }}</span>
                    </span>
                </div>

                <!-- Hero Center Focal Display -->
                <div class="tv-hero-center">
                    <template v-if="activeIsClosed">
                        <span class="tv-hero-state-icon" aria-hidden="true">
                            <PauseCircle :size="48" :stroke-width="1.5" />
                        </span>
                        <h2 class="tv-hero-state-title">
                            {{ activeSession }} Session Closed
                        </h2>
                        <p class="tv-hero-state-desc">
                            Consultations for this session are not scheduled
                            today.
                        </p>
                    </template>

                    <template v-else-if="activeRunningToken">
                        <span class="tv-hero-eyebrow">TOKEN NUMBER</span>
                        <div
                            :key="`${activeSession}-${activeRunningToken}`"
                            class="tv-hero-token"
                        >
                            #{{ activeRunningToken }}
                        </div>
                        <div class="tv-hero-callout-pill">
                            <ArrowRight :size="20" :stroke-width="1.8" />
                            <span>
                                Token {{ activeRunningToken }}, please proceed
                                to the consultation room
                            </span>
                        </div>
                    </template>

                    <template v-else-if="allCompleted">
                        <span class="tv-hero-state-icon" aria-hidden="true">
                            <CheckCircle2 :size="52" :stroke-width="1.5" />
                        </span>
                        <h2 class="tv-hero-state-title">
                            All {{ activeSession }} Tokens Completed
                        </h2>
                        <p class="tv-hero-state-desc">
                            Thank you for visiting {{ clinicDisplay.name }}.
                        </p>
                    </template>

                    <template v-else>
                        <span class="tv-hero-state-icon" aria-hidden="true">
                            <Hourglass :size="48" :stroke-width="1.5" />
                        </span>
                        <h2 class="tv-hero-state-title">
                            Waiting for First Check-In
                        </h2>
                        <p class="tv-hero-state-desc">
                            The {{ activeSession.toLowerCase() }} queue is open
                            and will announce the next token automatically.
                        </p>
                    </template>
                </div>

                <!-- Hero Bottom Progress & Metrics Dock -->
                <div class="tv-hero-bottom">
                    <div class="tv-progress-head">
                        <span>Session Progress</span>
                        <strong>
                            {{ completedTokens.length }} / {{ totalTokens }}
                            seen ({{ progressPercent }}%)
                        </strong>
                    </div>
                    <div class="tv-progress-track" aria-hidden="true">
                        <div
                            class="tv-progress-fill"
                            :style="{ width: `${progressPercent}%` }"
                        />
                    </div>

                    <div class="tv-hero-metrics">
                        <div class="tv-hero-metric">
                            <strong>{{ pendingTokens.length }}</strong>
                            <span>WAITING</span>
                        </div>
                        <div class="tv-hero-metric">
                            <strong>{{ completedTokens.length }}</strong>
                            <span>COMPLETED</span>
                        </div>
                        <div class="tv-hero-metric">
                            <strong>{{ onHoldTokens.length }}</strong>
                            <span>ON HOLD</span>
                        </div>
                    </div>
                </div>
            </section>

            <!-- MIDDLE COLUMN: UP NEXT + ON HOLD / RECENTLY COMPLETED -->
            <aside class="tv-queue-col">
                <!-- UP NEXT PANEL -->
                <section class="tv-panel tv-panel--upnext">
                    <div class="tv-panel__head">
                        <div class="tv-panel__title-group">
                            <h2 class="tv-panel__title">Up Next</h2>
                            <span class="tv-panel__count">
                                {{ pendingTokens.length }} waiting
                            </span>
                        </div>
                        <span v-if="nextInLineToken" class="tv-ready-tag">
                            Please be ready
                        </span>
                    </div>

                    <!-- #1 Next In Line Spotlight -->
                    <div v-if="nextInLineToken" class="tv-next-spotlight">
                        <div class="tv-next-spotlight__left">
                            <span class="tv-next-rank">1</span>
                            <div class="tv-next-spotlight__copy">
                                <span class="tv-next-spotlight__eyebrow">
                                    NEXT IN LINE
                                </span>
                                <strong class="tv-next-spotlight__token">
                                    Token #{{ nextInLineToken.token }}
                                </strong>
                            </div>
                        </div>
                        <div class="tv-next-spotlight__right">
                            <span class="tv-next-spotlight__badge">
                                Get Ready
                            </span>
                            <span class="tv-next-spotlight__eta">
                                {{ formatEstimatedTime(0) }}
                            </span>
                        </div>
                    </div>

                    <!-- Remaining Upcoming Tokens Grid -->
                    <div
                        v-if="upcomingGridTokens.length > 0"
                        class="tv-upcoming-grid"
                    >
                        <div
                            v-for="(item, idx) in upcomingGridTokens"
                            :key="`up-${item.sequence}-${item.token}`"
                            class="tv-token-tile"
                        >
                            <span class="tv-token-tile__rank">{{
                                idx + 2
                            }}</span>
                            <div class="tv-token-tile__copy">
                                <strong class="tv-token-tile__num">
                                    #{{ item.token }}
                                </strong>
                                <span class="tv-token-tile__eta">
                                    {{ formatEstimatedTime(idx + 1) }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Overflow Pill -->
                    <div
                        v-if="hiddenPendingCount > 0"
                        class="tv-more-waiting"
                    >
                        +{{ hiddenPendingCount }} more
                        {{ hiddenPendingCount === 1 ? 'token' : 'tokens' }}
                        waiting in queue
                    </div>

                    <!-- Empty Waiting State -->
                    <div v-if="!nextInLineToken" class="tv-empty-queue">
                        <CheckCircle2 :size="26" :stroke-width="1.5" />
                        <span>No more tokens waiting in this session</span>
                    </div>
                </section>

                <!-- ON HOLD PANEL (shown when tokens are on hold) -->
                <section
                    v-if="onHoldTokens.length > 0"
                    class="tv-panel tv-panel--hold"
                >
                    <div class="tv-panel__head">
                        <div class="tv-panel__title-group">
                            <h2 class="tv-panel__title tv-panel__title--amber">
                                On Hold
                            </h2>
                            <span class="tv-panel__count is-amber">
                                {{ onHoldTokens.length }}
                            </span>
                        </div>
                        <span class="tv-hold-hint">
                            Please report to reception
                        </span>
                    </div>

                    <div class="tv-chip-row">
                        <span
                            v-for="item in onHoldTokens.slice(0, 10)"
                            :key="`hold-${item.sequence}-${item.token}`"
                            class="tv-status-chip is-amber"
                        >
                            #{{ item.token }}
                        </span>
                        <span
                            v-if="onHoldTokens.length > 10"
                            class="tv-status-chip is-muted"
                        >
                            +{{ onHoldTokens.length - 10 }}
                        </span>
                    </div>
                </section>

                <!-- RECENTLY COMPLETED PANEL (when 0 on hold) -->
                <section
                    v-else-if="recentCompletedTokens.length > 0"
                    class="tv-panel tv-panel--done"
                >
                    <div class="tv-panel__head">
                        <div class="tv-panel__title-group">
                            <h2 class="tv-panel__title">Recently Seen</h2>
                            <span class="tv-panel__count">
                                {{ completedTokens.length }} done
                            </span>
                        </div>
                    </div>

                    <div class="tv-chip-row">
                        <span
                            v-for="item in recentCompletedTokens"
                            :key="`done-${item.sequence}-${item.token}`"
                            class="tv-status-chip is-teal"
                        >
                            <CheckCircle2 :size="13" :stroke-width="1.7" />
                            #{{ item.token }}
                        </span>
                    </div>
                </section>
            </aside>

            <!-- RIGHT COLUMN: LARGE TOP-ANCHORED WALK-IN QR & LIVE PIN TOWER -->
            <section
                class="tv-panel tv-qr-tower"
                aria-label="Walk-in patient QR registration"
            >
                <div class="tv-qr-tower__head">
                    <span class="tv-qr-eyebrow">
                        <QrCode :size="14" :stroke-width="1.75" />
                        NEW PATIENT CHECK-IN
                    </span>
                    <h2 class="tv-qr-tower__title">Scan QR to Register</h2>
                    <p class="tv-qr-tower__sub">
                        First time visiting? Point your phone camera here.
                    </p>
                </div>

                <button
                    type="button"
                    class="tv-qr-hero-frame"
                    title="Click to enlarge QR code"
                    @click="isQrExpanded = true"
                >
                    <div class="tv-qr-hero-box">
                        <svg
                            :viewBox="`0 0 ${qrModel.viewBoxSize} ${qrModel.viewBoxSize}`"
                            class="tv-qr-svg"
                            role="img"
                            aria-label="Scan QR code to register as a clinic patient"
                            shape-rendering="crispEdges"
                        >
                            <rect
                                width="100%"
                                height="100%"
                                fill="#ffffff"
                            />
                            <path :d="qrModel.pathData" fill="#0f1f1d" />
                        </svg>
                    </div>

                    <div
                        class="tv-qr-pin-dock tv-qr-pin-dock--tower"
                        :class="{ 'is-updated': isPinUpdatedFlash }"
                    >
                        <span class="tv-qr-pin-dock__label">TODAY'S PIN</span>
                        <div
                            class="tv-qr-pin-dock__digits"
                            :aria-label="`Clinic registration PIN ${liveWalkInPin}`"
                        >
                            <span
                                v-for="(digit, idx) in walkInPinDigits"
                                :key="`pin-${idx}`"
                                class="tv-qr-pin-dock__digit"
                            >
                                {{ digit }}
                            </span>
                        </div>
                    </div>
                </button>

                <ol class="tv-qr-tower__steps">
                    <li>
                        <span class="tv-qr-step-num">1</span>
                        <span>Scan QR with your phone camera</span>
                    </li>
                    <li>
                        <span class="tv-qr-step-num">2</span>
                        <span>Enter the 4-digit PIN shown above</span>
                    </li>
                    <li>
                        <span class="tv-qr-step-num">3</span>
                        <span>Check mobile &amp; create your Care Space</span>
                    </li>
                </ol>
            </section>
        </main>

        <!-- Bottom Notice Banner / Clinical Footer -->
        <footer
            class="tv-footer"
            :class="{
                'is-notice': Boolean(liveNoticeEnabled && liveNoticeText),
            }"
        >
            <template v-if="liveNoticeEnabled && liveNoticeText">
                <div class="tv-notice-bar">
                    <span class="tv-notice-badge">
                        <Megaphone :size="15" :stroke-width="1.75" />
                        CLINIC NOTICE
                    </span>
                    <p class="tv-notice-text">{{ liveNoticeText }}</p>
                </div>
            </template>

            <template v-else>
                <div class="tv-footer-meta">
                    <span>
                        Please keep your token ready · Display updates
                        automatically in real time
                    </span>
                </div>
                <ClinicConnectCredit variant="inline" />
            </template>
        </footer>

        <!-- One-Click / TV Remote OK Audio Autoplay Unlock Banner -->
        <button
            v-if="audioMode !== 'muted' && !audioUnlocked"
            ref="audioUnlockBtnRef"
            type="button"
            class="tv-audio-unlock"
            @click="handleEnableAudio"
        >
            <Volume2 :size="18" :stroke-width="1.8" />
            <span>
                Press OK or Click to Enable TV Chime &amp; Voice Announcements
            </span>
        </button>

        <!-- Enlarged Walk-In QR & Live PIN Overlay -->
        <div
            v-if="isQrExpanded"
            class="tv-qr-overlay"
            role="dialog"
            aria-modal="true"
            aria-label="Walk-in patient registration QR code"
            @click.self="isQrExpanded = false"
        >
            <div class="tv-qr-modal">
                <button
                    type="button"
                    class="tv-qr-modal__close"
                    aria-label="Close QR preview"
                    @click="isQrExpanded = false"
                >
                    <X :size="20" :stroke-width="1.75" />
                </button>

                <span class="tv-qr-eyebrow">
                    <QrCode :size="14" :stroke-width="1.75" />
                    WALK-IN PATIENT REGISTRATION
                </span>
                <h2 class="tv-qr-modal__title">Scan with Your Phone Camera</h2>
                <p class="tv-qr-modal__sub">
                    Enter today's 4-digit clinic PIN below after scanning to
                    register your account.
                </p>

                <div class="tv-qr-modal__code-wrap">
                    <svg
                        :viewBox="`0 0 ${qrModel.viewBoxSize} ${qrModel.viewBoxSize}`"
                        class="tv-qr-modal__svg"
                        role="img"
                        aria-label="Enlarged walk-in registration QR code"
                        shape-rendering="crispEdges"
                    >
                        <rect width="100%" height="100%" fill="#ffffff" />
                        <path :d="qrModel.pathData" fill="#0f1f1d" />
                    </svg>

                    <div
                        class="tv-qr-pin-dock tv-qr-pin-dock--lg"
                        :class="{ 'is-updated': isPinUpdatedFlash }"
                    >
                        <span class="tv-qr-pin-dock__label">CLINIC PIN</span>
                        <div class="tv-qr-pin-dock__digits">
                            <span
                                v-for="(digit, idx) in walkInPinDigits"
                                :key="`modal-pin-${idx}`"
                                class="tv-qr-pin-dock__digit"
                            >
                                {{ digit }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
/* =========================================================================
   WAITING-ROOM TV KIOSK SHELL (AOM CLINIC DESIGN FLOW)
   ========================================================================= */
.tv-shell {
    height: 100vh;
    height: 100dvh;
    width: 100vw;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    background: #f2f7f6;
    color: #0f1f1d;
    font-family:
        'Plus Jakarta Sans',
        system-ui,
        -apple-system,
        BlinkMacSystemFont,
        'Segoe UI',
        sans-serif;
    user-select: none;
}

.tv-spin {
    animation: tv-rotate 0.85s linear infinite;
}

@keyframes tv-rotate {
    from {
        transform: rotate(0deg);
    }

    to {
        transform: rotate(360deg);
    }
}

@keyframes tv-pulse-dot {
    0%,
    100% {
        box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.55);
    }

    65% {
        box-shadow: 0 0 0 7px rgba(16, 185, 129, 0);
    }
}

@keyframes tv-token-enter {
    0% {
        opacity: 0.35;
        transform: scale(0.9);
    }

    60% {
        opacity: 1;
        transform: scale(1.03);
    }

    100% {
        opacity: 1;
        transform: scale(1);
    }
}

@keyframes tv-hero-ring {
    0%,
    100% {
        box-shadow:
            0 20px 44px rgba(11, 93, 86, 0.24),
            0 0 0 0 rgba(20, 184, 166, 0.45);
    }

    50% {
        box-shadow:
            0 24px 52px rgba(11, 93, 86, 0.3),
            0 0 0 12px rgba(20, 184, 166, 0);
    }
}

/* =========================================================================
   TOP TV HEADER BAR
   ========================================================================= */
.tv-topbar {
    height: 4.55rem;
    padding: 0 1.5rem;
    background: #ffffff;
    border-bottom: 1px solid #dfece9;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1.15rem;
    flex-shrink: 0;
}

.tv-brand {
    display: flex;
    align-items: center;
    gap: 0.85rem;
    min-width: 0;
}

.tv-brand__logo {
    height: 3rem;
    width: 3rem;
    object-fit: contain;
    border-radius: 12px;
    background: #f0f9f8;
    padding: 0.2rem;
    border: 1px solid #d5ebe7;
    flex-shrink: 0;
}

.tv-brand__logo.is-wide {
    width: auto;
    max-width: 14rem;
    padding: 0.2rem 0.5rem;
}

.tv-brand__mark {
    width: 3rem;
    height: 3rem;
    border-radius: 12px;
    background: linear-gradient(135deg, #0d9488, #0f766e);
    color: #ffffff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.tv-brand__copy {
    display: flex;
    flex-direction: column;
    gap: 0.14rem;
    min-width: 0;
}

.tv-brand__title-row {
    display: flex;
    align-items: center;
    gap: 0.55rem;
}

.tv-brand__name {
    margin: 0;
    font-size: 1.3rem;
    font-weight: 800;
    letter-spacing: -0.025em;
    color: #0f1f1d;
    line-height: 1.15;
    white-space: nowrap;
}

.tv-brand__sub {
    margin: 0;
    font-size: 0.82rem;
    font-weight: 500;
    color: #536b67;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.tv-live-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.18rem 0.55rem;
    border-radius: 999px;
    background: #e6f7f2;
    border: 1px solid #b6e7d8;
    color: #047857;
    font-size: 0.68rem;
    font-weight: 800;
    letter-spacing: 0.08em;
    flex-shrink: 0;
}

.tv-live-pill__dot {
    width: 0.45rem;
    height: 0.45rem;
    border-radius: 999px;
    background: #10b981;
    animation: tv-pulse-dot 2s ease-out infinite;
}

/* Session Switcher */
.tv-session-bar {
    display: flex;
    align-items: center;
    gap: 0.85rem;
}

.tv-session-track {
    display: inline-flex;
    align-items: center;
    gap: 0.2rem;
    padding: 0.24rem;
    border-radius: 12px;
    background: #eef5f4;
    border: 1px solid #dceae7;
}

.tv-session-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    padding: 0.42rem 0.92rem;
    border-radius: 9px;
    border: none;
    background: transparent;
    color: #536b67;
    font-size: 0.86rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.16s ease;
}

.tv-session-btn:hover {
    color: #0f1f1d;
}

.tv-session-btn.is-active {
    background: #ffffff;
    color: #0d9488;
    box-shadow: 0 2px 6px rgba(15, 31, 29, 0.08);
}

.tv-session-btn__live-dot {
    width: 0.44rem;
    height: 0.44rem;
    border-radius: 999px;
    background: #10b981;
}

.tv-session-btn__live-dot.is-sky {
    background: #0284c7;
}

.tv-session-hours {
    display: inline-flex;
    align-items: center;
    gap: 0.36rem;
    font-size: 0.84rem;
    font-weight: 600;
    color: #536b67;
    white-space: nowrap;
}

/* Right Clock + Controls */
.tv-topbar-right {
    display: flex;
    align-items: center;
    gap: 1.15rem;
    flex-shrink: 0;
}

.tv-clock-block {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    line-height: 1.15;
}

.tv-clock-block__time {
    font-size: 1.4rem;
    font-weight: 800;
    letter-spacing: -0.02em;
    color: #0f1f1d;
    font-variant-numeric: tabular-nums;
}

.tv-clock-block__date {
    font-size: 0.76rem;
    font-weight: 600;
    color: #5c7470;
}

.tv-controls {
    display: inline-flex;
    align-items: center;
    gap: 0.22rem;
    padding: 0.24rem;
    border-radius: 12px;
    background: #f2f7f6;
    border: 1px solid #dfece9;
    transition: opacity 0.35s ease;
}

.tv-controls.is-dimmed {
    opacity: 0.22;
}

.tv-controls:hover {
    opacity: 1 !important;
}

.tv-ctrl-btn {
    height: 2.2rem;
    min-width: 2.2rem;
    padding: 0 0.52rem;
    border-radius: 9px;
    border: none;
    background: transparent;
    color: #46605c;
    font-size: 0.78rem;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.38rem;
    cursor: pointer;
    text-decoration: none;
    transition: all 0.15s ease;
}

.tv-ctrl-btn:hover:not(:disabled) {
    background: #ffffff;
    color: #0d9488;
    box-shadow: 0 1px 3px rgba(15, 31, 29, 0.08);
}

.tv-ctrl-btn--audio {
    padding: 0 0.72rem;
    background: #ffffff;
    color: #0d9488;
    box-shadow: 0 1px 2px rgba(15, 31, 29, 0.06);
}

.tv-ctrl-btn--audio.is-muted {
    background: #fef3c7;
    color: #b45309;
}

.tv-ctrl-btn--audio.is-speaking {
    background: #0d9488;
    color: #ffffff;
}

.tv-ctrl-btn:disabled {
    opacity: 0.5;
    cursor: wait;
}

/* =========================================================================
   MAIN WIDESCREEN 3-COLUMN TV STAGE (HERO + QUEUE + LARGE QR CHECK-IN TOWER)
   ========================================================================= */
.tv-stage {
    flex: 1 1 auto;
    min-height: 0;
    padding: 1.2rem 1.5rem;
    display: grid;
    grid-template-columns: minmax(0, 1.24fr) minmax(0, 0.96fr) minmax(
            18.5rem,
            0.78fr
        );
    gap: 1.2rem;
}

/* LEFT HERO: NOW SERVING */
.tv-hero-card {
    position: relative;
    overflow: hidden;
    border-radius: 24px;
    padding: 1.55rem 1.85rem;
    background: linear-gradient(135deg, #0b5d56 0%, #0d9488 56%, #14b8a6 100%);
    color: #ffffff;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    box-shadow: 0 20px 44px rgba(11, 93, 86, 0.22);
    transition: box-shadow 0.3s ease;
}

.tv-hero-card.is-calling {
    animation: tv-hero-ring 1.6s ease-out 3;
}

.tv-hero-card.is-closed {
    background: linear-gradient(135deg, #334155 0%, #475569 60%, #64748b 100%);
    box-shadow: 0 18px 36px rgba(15, 23, 42, 0.18);
}

.tv-hero-card__glow {
    position: absolute;
    top: -20%;
    right: -10%;
    width: 34rem;
    height: 34rem;
    border-radius: 999px;
    background: radial-gradient(
        circle,
        rgba(255, 255, 255, 0.16) 0%,
        rgba(255, 255, 255, 0) 68%
    );
    pointer-events: none;
}

.tv-hero-top {
    position: relative;
    z-index: 1;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
}

.tv-hero-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.55rem;
    padding: 0.45rem 1rem;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.2);
    border: 1px solid rgba(255, 255, 255, 0.28);
    font-size: 0.85rem;
    font-weight: 800;
    letter-spacing: 0.09em;
}

.tv-hero-pill__dot {
    width: 0.58rem;
    height: 0.58rem;
    border-radius: 999px;
    background: #6ee7b7;
    box-shadow: 0 0 0 4px rgba(110, 231, 183, 0.25);
}

.tv-hero-pill__dot.is-calling {
    background: #fde047;
    box-shadow: 0 0 0 6px rgba(253, 224, 71, 0.35);
}

.tv-hero-sync {
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    font-size: 0.84rem;
    font-weight: 600;
    color: rgba(255, 255, 255, 0.86);
}

.tv-hero-center {
    position: relative;
    z-index: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    gap: 0.85rem;
    padding: 1rem 0;
}

.tv-hero-eyebrow {
    font-size: 0.95rem;
    font-weight: 700;
    letter-spacing: 0.18em;
    color: rgba(255, 255, 255, 0.8);
}

.tv-hero-token {
    font-size: clamp(5.2rem, 10vw, 11.2rem);
    font-weight: 800;
    line-height: 0.95;
    letter-spacing: -0.04em;
    color: #ffffff;
    font-variant-numeric: tabular-nums;
    text-shadow: 0 10px 30px rgba(4, 47, 46, 0.28);
    animation: tv-token-enter 0.45s cubic-bezier(0.16, 1, 0.3, 1);
}

.tv-hero-callout-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.6rem;
    padding: 0.68rem 1.25rem;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.22);
    border: 1px solid rgba(255, 255, 255, 0.3);
    font-size: clamp(0.92rem, 1.2vw, 1.2rem);
    font-weight: 700;
    color: #ffffff;
}

.tv-hero-state-icon {
    width: 5.5rem;
    height: 5.5rem;
    border-radius: 22px;
    background: rgba(255, 255, 255, 0.16);
    border: 1px solid rgba(255, 255, 255, 0.24);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: #ffffff;
}

.tv-hero-state-title {
    margin: 0.25rem 0 0;
    font-size: clamp(1.9rem, 3.2vw, 3rem);
    font-weight: 800;
    letter-spacing: -0.03em;
    color: #ffffff;
}

.tv-hero-state-desc {
    margin: 0;
    font-size: clamp(0.98rem, 1.3vw, 1.2rem);
    font-weight: 500;
    color: rgba(255, 255, 255, 0.86);
    max-width: 32rem;
}

/* Hero Bottom Progress & Metrics */
.tv-hero-bottom {
    position: relative;
    z-index: 1;
    display: flex;
    flex-direction: column;
    gap: 0.8rem;
}

.tv-progress-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    font-size: 0.9rem;
    font-weight: 600;
    color: rgba(255, 255, 255, 0.9);
}

.tv-progress-track {
    width: 100%;
    height: 0.58rem;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.2);
    overflow: hidden;
}

.tv-progress-fill {
    height: 100%;
    border-radius: 999px;
    background: #ffffff;
    transition: width 0.45s ease;
}

.tv-hero-metrics {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.85rem;
    margin-top: 0.2rem;
}

.tv-hero-metric {
    padding: 0.88rem 1.1rem;
    border-radius: 16px;
    background: rgba(255, 255, 255, 0.13);
    border: 1px solid rgba(255, 255, 255, 0.2);
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
}

.tv-hero-metric strong {
    font-size: clamp(1.6rem, 2.5vw, 2.3rem);
    font-weight: 800;
    line-height: 1.05;
    font-variant-numeric: tabular-nums;
}

.tv-hero-metric span {
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.1em;
    color: rgba(255, 255, 255, 0.82);
}

/* =========================================================================
   MIDDLE COLUMN: UP NEXT + ON HOLD
   ========================================================================= */
.tv-queue-col {
    display: flex;
    flex-direction: column;
    gap: 1.05rem;
    min-height: 0;
}

.tv-panel {
    background: #ffffff;
    border: 1px solid #dfece9;
    border-radius: 22px;
    padding: 1.2rem 1.3rem;
    box-shadow: 0 8px 24px rgba(15, 31, 29, 0.045);
    display: flex;
    flex-direction: column;
    gap: 0.9rem;
}

.tv-panel--upnext {
    flex: 1 1 auto;
    min-height: 0;
    overflow: hidden;
}

.tv-panel--hold {
    background: #fffbeb;
    border-color: #fde68a;
    flex-shrink: 0;
}

.tv-panel--done {
    flex-shrink: 0;
}

.tv-panel__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}

.tv-panel__title-group {
    display: flex;
    align-items: center;
    gap: 0.65rem;
}

.tv-panel__title {
    margin: 0;
    font-size: 1.25rem;
    font-weight: 800;
    letter-spacing: -0.02em;
    color: #0f1f1d;
}

.tv-panel__title--amber {
    color: #92400e;
}

.tv-panel__count {
    padding: 0.22rem 0.65rem;
    border-radius: 999px;
    background: #eef6f5;
    color: #0f766e;
    font-size: 0.78rem;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}

.tv-panel__count.is-amber {
    background: #fef3c7;
    color: #b45309;
}

.tv-ready-tag {
    padding: 0.24rem 0.7rem;
    border-radius: 999px;
    background: #e6f7f2;
    color: #047857;
    font-size: 0.76rem;
    font-weight: 700;
}

.tv-hold-hint {
    font-size: 0.78rem;
    font-weight: 600;
    color: #b45309;
}

/* #1 Next In Line Spotlight Card */
.tv-next-spotlight {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    padding: 1.05rem 1.25rem;
    border-radius: 16px;
    background: linear-gradient(135deg, #ecfdf8 0%, #e0f5f2 100%);
    border: 2px solid #5eead4;
}

.tv-next-spotlight__left {
    display: flex;
    align-items: center;
    gap: 0.95rem;
}

.tv-next-rank {
    width: 2.85rem;
    height: 2.85rem;
    border-radius: 12px;
    background: #0d9488;
    color: #ffffff;
    font-size: 1.25rem;
    font-weight: 800;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.tv-next-spotlight__copy {
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
}

.tv-next-spotlight__eyebrow {
    font-size: 0.72rem;
    font-weight: 800;
    letter-spacing: 0.09em;
    color: #0f766e;
}

.tv-next-spotlight__token {
    font-size: clamp(1.75rem, 2.6vw, 2.35rem);
    font-weight: 800;
    line-height: 1.05;
    letter-spacing: -0.025em;
    color: #0f1f1d;
    font-variant-numeric: tabular-nums;
}

.tv-next-spotlight__right {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 0.22rem;
}

.tv-next-spotlight__badge {
    padding: 0.24rem 0.68rem;
    border-radius: 999px;
    background: #0d9488;
    color: #ffffff;
    font-size: 0.75rem;
    font-weight: 700;
}

.tv-next-spotlight__eta {
    font-size: 0.85rem;
    font-weight: 700;
    color: #0f766e;
    font-variant-numeric: tabular-nums;
}

/* Upcoming Tokens 2-Col Grid */
.tv-upcoming-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.72rem;
}

.tv-token-tile {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.82rem 0.95rem;
    border-radius: 14px;
    background: #f6faf9;
    border: 1px solid #e1eeeb;
}

.tv-token-tile__rank {
    width: 2rem;
    height: 2rem;
    border-radius: 9px;
    background: #e2f2ef;
    color: #0f766e;
    font-size: 0.88rem;
    font-weight: 800;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.tv-token-tile__copy {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.tv-token-tile__num {
    font-size: clamp(1.35rem, 1.9vw, 1.75rem);
    font-weight: 800;
    line-height: 1.1;
    color: #0f1f1d;
    font-variant-numeric: tabular-nums;
}

.tv-token-tile__eta {
    font-size: 0.78rem;
    font-weight: 600;
    color: #5c7470;
    font-variant-numeric: tabular-nums;
}

.tv-more-waiting {
    margin-top: auto;
    text-align: center;
    padding: 0.5rem 0.8rem;
    border-radius: 10px;
    background: #f2f7f6;
    color: #46605c;
    font-size: 0.84rem;
    font-weight: 700;
}

.tv-empty-queue {
    margin: auto 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.55rem;
    padding: 2rem 1rem;
    color: #5c7470;
    font-size: 0.95rem;
    font-weight: 600;
    text-align: center;
}

/* On Hold & Recently Seen Chips */
.tv-chip-row {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
}

.tv-status-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.32rem;
    padding: 0.36rem 0.82rem;
    border-radius: 10px;
    font-size: 1.05rem;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
}

.tv-status-chip.is-amber {
    background: #fef3c7;
    border: 1px solid #fcd34d;
    color: #92400e;
}

.tv-status-chip.is-teal {
    background: #eef6f5;
    border: 1px solid #d2e9e4;
    color: #0f766e;
    font-size: 0.95rem;
}

.tv-status-chip.is-muted {
    background: #f1f5f9;
    color: #475569;
    font-size: 0.9rem;
}

/* =========================================================================
   RIGHT COLUMN: LARGE TOP-ANCHORED WALK-IN QR & LIVE PIN TOWER
   ========================================================================= */
.tv-qr-tower {
    padding: 1.35rem 1.4rem;
    border-radius: 24px;
    background: linear-gradient(180deg, #ffffff 0%, #f1faf7 100%);
    border: 1px solid #cbe6df;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    min-height: 0;
    overflow: hidden;
    position: relative;
}

.tv-qr-tower::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: linear-gradient(90deg, #0b5d56 0%, #0d9488 55%, #14b8a6 100%);
}

.tv-qr-tower__head {
    width: 100%;
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    gap: 0.35rem;
}

.tv-qr-eyebrow {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    padding: 0.28rem 0.78rem;
    border-radius: 999px;
    background: #e4f6f0;
    border: 1px solid #bfe6da;
    color: #0f766e;
    font-size: 0.72rem;
    font-weight: 800;
    letter-spacing: 0.08em;
}

.tv-qr-tower__title {
    margin: 0.1rem 0 0;
    font-size: clamp(1.25rem, 1.65vw, 1.65rem);
    font-weight: 800;
    letter-spacing: -0.025em;
    color: #0f1f1d;
    line-height: 1.15;
}

.tv-qr-tower__sub {
    margin: 0;
    font-size: 0.84rem;
    font-weight: 600;
    color: #4f6b66;
    line-height: 1.35;
}

.tv-qr-hero-frame {
    width: 100%;
    max-width: 21rem;
    flex: 1 1 auto;
    min-height: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.85rem;
    padding: 0.9rem;
    border-radius: 20px;
    border: 1.5px solid #c3e4dc;
    background: #ffffff;
    box-shadow: 0 12px 28px rgba(15, 118, 110, 0.1);
    cursor: pointer;
    transition:
        transform 0.18s ease,
        border-color 0.18s ease,
        box-shadow 0.18s ease;
}

.tv-qr-hero-frame:hover {
    transform: translateY(-2px);
    border-color: #0d9488;
    box-shadow: 0 16px 34px rgba(15, 118, 110, 0.16);
}

.tv-qr-hero-box {
    width: 15rem;
    height: 15rem;
    max-width: 100%;
    flex-shrink: 0;
    border-radius: 12px;
    overflow: hidden;
    background: #ffffff;
    display: flex;
    align-items: center;
    justify-content: center;
}

.tv-qr-svg {
    width: 100%;
    height: 100%;
    display: block;
}

.tv-qr-pin-dock {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.55rem;
    padding: 0.55rem 0.8rem;
    border-radius: 14px;
    background: linear-gradient(135deg, #0b5d56 0%, #0f766e 100%);
    color: #ffffff;
    flex-shrink: 0;
    transition:
        background-color 0.25s ease,
        box-shadow 0.25s ease;
}

.tv-qr-pin-dock--tower {
    flex-direction: column;
    gap: 0.35rem;
    padding: 0.65rem 0.9rem;
}

.tv-qr-pin-dock.is-updated {
    background: linear-gradient(135deg, #047857 0%, #10b981 100%);
    box-shadow: 0 0 0 5px rgba(16, 185, 129, 0.28);
}

.tv-qr-pin-dock__label {
    font-size: 0.72rem;
    font-weight: 800;
    letter-spacing: 0.12em;
    color: rgba(255, 255, 255, 0.86);
}

.tv-qr-pin-dock__digits {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
}

.tv-qr-pin-dock__digit {
    min-width: clamp(2rem, 2.5vw, 2.55rem);
    height: clamp(2.2rem, 2.8vw, 2.8rem);
    padding: 0 0.2rem;
    border-radius: 9px;
    background: rgba(255, 255, 255, 0.18);
    border: 1px solid rgba(255, 255, 255, 0.24);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-family:
        ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: clamp(1.35rem, 1.9vw, 1.85rem);
    font-weight: 800;
    line-height: 1;
    font-variant-numeric: tabular-nums;
}

.tv-qr-tower__steps {
    width: 100%;
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
    flex-shrink: 0;
}

.tv-qr-tower__steps li {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    padding: 0.44rem 0.72rem;
    border-radius: 11px;
    background: rgba(255, 255, 255, 0.85);
    border: 1px solid #dceee9;
    font-size: 0.82rem;
    font-weight: 700;
    color: #2c4a45;
    line-height: 1.25;
}

.tv-qr-step-num {
    width: 1.45rem;
    height: 1.45rem;
    border-radius: 999px;
    background: #0d9488;
    color: #ffffff;
    font-size: 0.74rem;
    font-weight: 800;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

/* Enlarged QR Modal */
.tv-qr-overlay {
    position: fixed;
    top: 0;
    right: 0;
    bottom: 0;
    left: 0;
    z-index: 60;
    background: rgba(15, 31, 29, 0.72);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 1.5rem;
}

.tv-qr-modal {
    position: relative;
    width: min(100%, 28rem);
    padding: 2rem 1.85rem;
    border-radius: 24px;
    background: #ffffff;
    border: 1px solid #d5ebe5;
    box-shadow: 0 28px 60px rgba(15, 31, 29, 0.28);
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    gap: 0.65rem;
}

.tv-qr-modal__close {
    position: absolute;
    top: 1rem;
    right: 1rem;
    width: 2.3rem;
    height: 2.3rem;
    border-radius: 999px;
    border: 1px solid #d8eae6;
    background: #f5fbf9;
    color: #36504b;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
}

.tv-qr-modal__close:hover {
    background: #e6f5f1;
    color: #0f1f1d;
}

.tv-qr-modal__title {
    margin: 0.15rem 0 0;
    font-size: 1.45rem;
    font-weight: 800;
    color: #0f1f1d;
    letter-spacing: -0.025em;
}

.tv-qr-modal__sub {
    margin: 0;
    font-size: 0.9rem;
    color: #526b66;
    line-height: 1.45;
}

.tv-qr-modal__code-wrap {
    margin-top: 0.5rem;
    padding: 1.15rem;
    border-radius: 20px;
    border: 1.5px solid #cde8e2;
    background: #f8fdfc;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.95rem;
    width: 100%;
}

.tv-qr-modal__svg {
    width: 17.5rem;
    height: 17.5rem;
    display: block;
    border-radius: 12px;
    background: #ffffff;
}

.tv-qr-pin-dock--lg {
    padding: 0.72rem 1rem;
    border-radius: 14px;
    gap: 0.7rem;
}

.tv-qr-pin-dock--lg .tv-qr-pin-dock__label {
    font-size: 0.84rem;
}

.tv-qr-pin-dock--lg .tv-qr-pin-dock__digit {
    min-width: 2.35rem;
    height: 2.65rem;
    border-radius: 9px;
    font-size: 1.65rem;
}

/* =========================================================================
   BOTTOM NOTICE BAR / FOOTER
   ========================================================================= */
.tv-footer {
    height: 3.25rem;
    padding: 0 1.75rem;
    background: #ffffff;
    border-top: 1px solid #dfece9;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    flex-shrink: 0;
}

.tv-footer.is-notice {
    background: #fffbeb;
    border-top-color: #fde68a;
}

.tv-notice-bar {
    display: flex;
    align-items: center;
    gap: 0.85rem;
    width: 100%;
    min-width: 0;
}

.tv-notice-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.28rem 0.72rem;
    border-radius: 999px;
    background: #f59e0b;
    color: #ffffff;
    font-size: 0.74rem;
    font-weight: 800;
    letter-spacing: 0.06em;
    flex-shrink: 0;
}

.tv-notice-text {
    margin: 0;
    font-size: 0.98rem;
    font-weight: 700;
    color: #78350f;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.tv-footer-meta {
    font-size: 0.84rem;
    font-weight: 600;
    color: #5c7470;
}

/* Autoplay Unlock Prompt & TV Remote D-Pad Focus */
.tv-audio-unlock {
    position: fixed;
    left: 50%;
    bottom: 4.1rem;
    transform: translateX(-50%);
    z-index: 40;
    display: inline-flex;
    align-items: center;
    gap: 0.6rem;
    padding: 0.78rem 1.45rem;
    border-radius: 999px;
    border: 2px solid #2dd4bf;
    background: #0f1f1d;
    color: #ffffff;
    font-size: 0.92rem;
    font-weight: 700;
    cursor: pointer;
    box-shadow: 0 14px 34px rgba(15, 31, 29, 0.36);
    transition: transform 0.16s ease;
}

.tv-audio-unlock:hover,
.tv-audio-unlock:focus-visible {
    transform: translateX(-50%) translateY(-2px);
    outline: 3px solid #2dd4bf;
    outline-offset: 3px;
}

.tv-session-btn:focus-visible,
.tv-ctrl-btn:focus-visible,
.tv-qr-hero-frame:focus-visible,
.tv-qr-modal__close:focus-visible {
    outline: 3px solid #0d9488;
    outline-offset: 2px;
}

/* =========================================================================
   UNIVERSAL SMART TV BREAKPOINTS (1280x720 HD TV, 960x540 SCALED ANDROID TV)
   ========================================================================= */
@media (max-height: 760px) and (min-width: 821px) {
    .tv-topbar {
        height: 3.65rem;
        padding: 0 1.1rem;
        gap: 0.75rem;
    }

    .tv-brand__logo,
    .tv-brand__mark {
        width: 2.35rem;
        height: 2.35rem;
    }

    .tv-brand__name {
        font-size: 1.08rem;
    }

    .tv-brand__sub {
        font-size: 0.74rem;
    }

    .tv-clock-block__time {
        font-size: 1.18rem;
    }

    .tv-stage {
        padding: 0.78rem 1.1rem;
        gap: 0.85rem;
    }

    .tv-hero-card {
        border-radius: 18px;
        padding: 1.05rem 1.35rem;
    }

    .tv-hero-center {
        gap: 0.45rem;
        padding: 0.35rem 0;
    }

    .tv-hero-token {
        font-size: clamp(4rem, 8.2vw, 7.2rem);
    }

    .tv-hero-callout-pill {
        padding: 0.48rem 0.95rem;
        font-size: 0.9rem;
    }

    .tv-hero-bottom {
        gap: 0.48rem;
    }

    .tv-hero-metric {
        padding: 0.56rem 0.82rem;
        border-radius: 12px;
    }

    .tv-hero-metric strong {
        font-size: 1.45rem;
    }

    .tv-panel {
        border-radius: 18px;
        padding: 0.85rem 1rem;
        gap: 0.62rem;
    }

    .tv-panel__title {
        font-size: 1.06rem;
    }

    .tv-next-spotlight {
        padding: 0.72rem 0.92rem;
    }

    .tv-next-rank {
        width: 2.25rem;
        height: 2.25rem;
        font-size: 1.02rem;
    }

    .tv-next-spotlight__token {
        font-size: 1.55rem;
    }

    .tv-upcoming-grid {
        gap: 0.48rem;
    }

    .tv-token-tile {
        padding: 0.52rem 0.68rem;
        border-radius: 11px;
    }

    .tv-token-tile__num {
        font-size: 1.2rem;
    }

    .tv-qr-tower {
        padding: 0.85rem 0.95rem;
        gap: 0.55rem;
    }

    .tv-qr-tower__sub {
        display: none;
    }

    .tv-qr-hero-frame {
        padding: 0.6rem;
        gap: 0.5rem;
    }

    .tv-qr-hero-box {
        width: 10.25rem;
        height: 10.25rem;
    }

    .tv-qr-pin-dock--tower {
        padding: 0.45rem 0.65rem;
        gap: 0.25rem;
    }

    .tv-qr-pin-dock__digit {
        min-width: 1.85rem;
        height: 2.05rem;
        font-size: 1.25rem;
    }

    .tv-qr-tower__steps {
        gap: 0.3rem;
    }

    .tv-qr-tower__steps li {
        padding: 0.3rem 0.55rem;
        font-size: 0.74rem;
    }

    .tv-footer {
        height: 2.55rem;
        padding: 0 1.1rem;
    }

    .tv-audio-unlock {
        bottom: 3.15rem;
        padding: 0.62rem 1.2rem;
        font-size: 0.84rem;
    }
}

@media (max-width: 1220px) and (min-width: 821px) {
    .tv-session-hours,
    .tv-ctrl-btn__label {
        display: none;
    }

    .tv-stage {
        grid-template-columns: minmax(0, 1.12fr) minmax(0, 1fr);
        grid-template-rows: auto minmax(0, 1fr);
    }

    .tv-hero-card {
        grid-column: 1;
        grid-row: 1 / span 2;
    }

    .tv-qr-tower {
        grid-column: 2;
        grid-row: 1;
        flex-direction: row;
        justify-content: flex-start;
        padding: 0.75rem 0.95rem;
    }

    .tv-qr-tower__head {
        align-items: flex-start;
        text-align: left;
    }

    .tv-qr-hero-frame {
        order: -1;
        width: auto;
        flex: 0 0 auto;
        padding: 0.5rem;
        gap: 0.42rem;
    }

    .tv-qr-hero-box {
        width: 8.2rem;
        height: 8.2rem;
    }

    .tv-qr-tower__steps {
        display: none;
    }

    .tv-queue-col {
        grid-column: 2;
        grid-row: 2;
    }
}

@media (max-height: 600px) and (min-width: 821px) {
    .tv-topbar {
        height: 3.15rem;
    }

    .tv-brand__sub,
    .tv-clock-block__date,
    .tv-progress-head,
    .tv-progress-track {
        display: none;
    }

    .tv-hero-token {
        font-size: clamp(3.3rem, 7vw, 5.2rem);
    }

    .tv-qr-hero-box {
        width: 6.8rem;
        height: 6.8rem;
    }

    .tv-qr-pin-dock__digit {
        min-width: 1.55rem;
        height: 1.75rem;
        font-size: 1.05rem;
    }

    .tv-footer {
        height: 2.25rem;
    }
}

/* Portrait Tablets & Mobile Phones Only (keeps 960x540 & 1280x720 Smart TVs in full kiosk mode) */
@media (max-width: 820px),
    (max-width: 960px) and (orientation: portrait) {
    .tv-shell {
        height: auto;
        min-height: 100vh;
        min-height: 100dvh;
        overflow-y: auto;
    }

    .tv-topbar {
        height: auto;
        padding: 0.85rem 1rem;
        flex-wrap: wrap;
    }

    .tv-session-hours,
    .tv-ctrl-btn__label {
        display: none;
    }

    .tv-stage {
        grid-template-columns: 1fr;
        grid-template-rows: auto;
        padding: 1rem;
    }

    .tv-hero-card,
    .tv-qr-tower,
    .tv-queue-col {
        grid-column: auto;
        grid-row: auto;
    }

    .tv-qr-tower {
        flex-direction: column;
    }

    .tv-qr-tower__head {
        align-items: center;
        text-align: center;
    }

    .tv-qr-hero-frame {
        order: 0;
        width: 100%;
    }

    .tv-qr-hero-box {
        width: 13.5rem;
        height: 13.5rem;
    }

    .tv-qr-tower__steps {
        display: flex;
    }

    .tv-hero-card {
        min-height: 24rem;
        padding: 1.4rem;
    }

    .tv-footer {
        height: auto;
        padding: 0.75rem 1rem;
        flex-wrap: wrap;
    }
}

@media (prefers-reduced-motion: reduce) {
    .tv-live-pill__dot,
    .tv-hero-card.is-calling,
    .tv-hero-token {
        animation: none;
    }
}
</style>
