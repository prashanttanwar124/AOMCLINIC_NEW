import { onBeforeUnmount, onMounted, ref } from 'vue';

export type TvAudioMode = 'chime_voice' | 'chime_only' | 'muted';

type ClipStep = {
    clipId: string;
    pauseBeforeMs: number;
};

const STORAGE_KEY = 'clinic_tv_audio_mode';
const AUDIO_BASE_PATH = '/audio/tv';
const GESTURE_EVENTS = ['click', 'pointerdown', 'touchend', 'keydown'] as const;

/**
 * Valid minimal 16-bit mono PCM silent WAV (~5ms) used to bless a persistent
 * HTML5 <audio> element synchronously inside the first user/TV-remote gesture.
 */
const SILENT_WAV_DATA_URI =
    'data:audio/wav;base64,UklGRjIAAABXQVZFZm10IBIAAAABAAEARKwAAIhYAQACABAAAABkYXRhDgAAAAAAAAAAAAAAAAAAAAA=';

const PRELOAD_CLIPS = [
    'chime',
    'token',
    'please-proceed',
    '1',
    '2',
    '3',
    '4',
    '5',
    '6',
    '7',
    '8',
    '9',
    '10',
];

/**
 * Universal waiting-room Smart TV announcer:
 * 1. Primary: Gapless stitched Web Audio playback using pre-rendered studio AAC clips
 *    (/audio/tv/*.m4a) — zero reliance on broken Smart TV speechSynthesis engines.
 * 2. Universal Smart TV fallback: Single persistent gesture-unlocked HTML5 <audio>
 *    element playing cached Blob clips (works on Android TV, Google TV, Mi TV,
 *    Fire TV Silk, Samsung Tizen, LG webOS, Safari, Chrome, Edge, Firefox).
 * 3. Offline/emergency fallback: Synthesized Web Audio clinical bell + safe SpeechSynthesis.
 */
export function useTvAnnouncer() {
    const audioMode = ref<TvAudioMode>('chime_voice');
    const audioUnlocked = ref(false);
    const isSpeaking = ref(false);

    let audioContext: AudioContext | null = null;
    let activeBufferSource: AudioBufferSourceNode | null = null;
    let blessedAudioEl: HTMLAudioElement | null = null;
    let htmlAudioUnlocked = false;
    let unlockBound = false;
    let playbackRunId = 0;
    let activeHtmlAbort: (() => void) | null = null;
    let fallbackVoiceTimer: ReturnType<typeof setTimeout> | null = null;
    let preloadTimer: ReturnType<typeof setTimeout> | null = null;

    const rawClipCache = new Map<string, ArrayBuffer>();
    const rawClipInflight = new Map<string, Promise<ArrayBuffer | null>>();
    const decodedClipCache = new Map<string, AudioBuffer>();
    const blobUrlCache = new Map<string, string>();

    function loadStoredMode(): void {
        if (typeof window === 'undefined') {
            return;
        }

        try {
            const stored = window.localStorage.getItem(STORAGE_KEY);

            if (
                stored === 'chime_voice' ||
                stored === 'chime_only' ||
                stored === 'muted'
            ) {
                audioMode.value = stored;
            }
        } catch {
            // Ignore restricted TV storage environments
        }
    }

    function persistMode(mode: TvAudioMode): void {
        if (typeof window === 'undefined') {
            return;
        }

        try {
            window.localStorage.setItem(STORAGE_KEY, mode);
        } catch {
            // Ignore restricted TV storage environments
        }
    }

    function getAudioContext(): AudioContext | null {
        if (typeof window === 'undefined') {
            return null;
        }

        if (audioContext && audioContext.state !== 'closed') {
            return audioContext;
        }

        const WindowWithWebkit = window as Window & {
            webkitAudioContext?: typeof AudioContext;
        };
        const AudioCtx =
            window.AudioContext ?? WindowWithWebkit.webkitAudioContext;

        if (!AudioCtx) {
            return null;
        }

        try {
            audioContext = new AudioCtx();
            audioContext.onstatechange = () => {
                if (audioContext && audioContext.state === 'running') {
                    markAudioUnlocked();
                }
            };
        } catch {
            return null;
        }

        return audioContext;
    }

    function getBlessedAudioElement(): HTMLAudioElement | null {
        if (typeof document === 'undefined') {
            return null;
        }

        if (blessedAudioEl) {
            return blessedAudioEl;
        }

        const el = document.createElement('audio');
        el.preload = 'auto';
        el.setAttribute('playsinline', '');
        el.setAttribute('webkit-playsinline', '');
        el.volume = 1;
        blessedAudioEl = el;

        return blessedAudioEl;
    }

    function markAudioUnlocked(): void {
        audioUnlocked.value = true;
        unbindUnlockListeners();
    }

    function decodeBufferCompat(
        ctx: AudioContext,
        arrayBuffer: ArrayBuffer,
    ): Promise<AudioBuffer> {
        const copy = arrayBuffer.slice(0);

        return new Promise<AudioBuffer>((resolve, reject) => {
            try {
                const maybePromise = ctx.decodeAudioData(
                    copy,
                    (decoded) => resolve(decoded),
                    (err) =>
                        reject(
                            err ?? new Error('Unable to decode TV audio clip'),
                        ),
                );

                if (
                    maybePromise &&
                    typeof (maybePromise as Promise<AudioBuffer>).then ===
                        'function'
                ) {
                    (maybePromise as Promise<AudioBuffer>).then(
                        resolve,
                        reject,
                    );
                }
            } catch (err) {
                reject(err);
            }
        });
    }

    async function fetchClipBytes(clipId: string): Promise<ArrayBuffer | null> {
        const cached = rawClipCache.get(clipId);

        if (cached) {
            return cached;
        }

        const inflight = rawClipInflight.get(clipId);

        if (inflight) {
            return inflight;
        }

        const url = `${AUDIO_BASE_PATH}/${encodeURIComponent(clipId)}.m4a`;
        const promise = fetch(url, { cache: 'force-cache' })
            .then(async (response) => {
                if (!response.ok) {
                    return null;
                }

                const bytes = await response.arrayBuffer();

                if (bytes.byteLength > 0) {
                    rawClipCache.set(clipId, bytes);

                    return bytes;
                }

                return null;
            })
            .catch(() => null)
            .finally(() => {
                rawClipInflight.delete(clipId);
            });

        rawClipInflight.set(clipId, promise);

        return promise;
    }

    async function getDecodedClip(
        ctx: AudioContext,
        clipId: string,
    ): Promise<AudioBuffer | null> {
        const cached = decodedClipCache.get(clipId);

        if (cached) {
            return cached;
        }

        const bytes = await fetchClipBytes(clipId);

        if (!bytes) {
            return null;
        }

        try {
            const decoded = await decodeBufferCompat(ctx, bytes);
            decodedClipCache.set(clipId, decoded);

            return decoded;
        } catch {
            return null;
        }
    }

    async function getClipPlaybackUrl(clipId: string): Promise<string> {
        const existingUrl = blobUrlCache.get(clipId);

        if (existingUrl) {
            return existingUrl;
        }

        const bytes = await fetchClipBytes(clipId);

        if (bytes && typeof URL !== 'undefined' && URL.createObjectURL) {
            try {
                const blobUrl = URL.createObjectURL(
                    new Blob([bytes], { type: 'audio/mp4' }),
                );
                blobUrlCache.set(clipId, blobUrl);

                return blobUrl;
            } catch {
                // Fall back to direct static asset URL
            }
        }

        return `${AUDIO_BASE_PATH}/${encodeURIComponent(clipId)}.m4a`;
    }

    function numberToClipIds(num: number): string[] {
        if (!Number.isFinite(num) || num < 0) {
            return [];
        }

        const n = Math.floor(num);

        if (n <= 19) {
            return [String(n)];
        }

        if (n < 100) {
            const tens = Math.floor(n / 10) * 10;
            const ones = n % 10;

            return ones > 0 ? [String(tens), String(ones)] : [String(tens)];
        }

        if (n < 1000) {
            const hundreds = Math.floor(n / 100);
            const remainder = n % 100;

            return [
                String(hundreds),
                'hundred',
                ...(remainder > 0 ? numberToClipIds(remainder) : []),
            ];
        }

        if (n < 10000) {
            const thousands = Math.floor(n / 1000);
            const remainder = n % 1000;

            return [
                ...numberToClipIds(thousands),
                'thousand',
                ...(remainder > 0 ? numberToClipIds(remainder) : []),
            ];
        }

        return String(n).split('');
    }

    function tokenToClipIds(token: string): string[] {
        const cleaned = token.replace(/^#/, '').trim();

        if (!cleaned) {
            return [];
        }

        if (/^\d+$/.test(cleaned)) {
            const numeric = Number.parseInt(cleaned, 10);

            if (!Number.isNaN(numeric)) {
                return numberToClipIds(numeric);
            }
        }

        const digits = cleaned.replace(/\D+/g, '');

        if (digits) {
            const numeric = Number.parseInt(digits, 10);

            if (!Number.isNaN(numeric)) {
                return numberToClipIds(numeric);
            }
        }

        return [];
    }

    function buildAnnouncementPlan(
        token: string,
        mode: TvAudioMode,
    ): ClipStep[] {
        if (mode === 'muted') {
            return [];
        }

        if (mode === 'chime_only') {
            return [{ clipId: 'chime', pauseBeforeMs: 0 }];
        }

        const numberClips = tokenToClipIds(token);

        if (numberClips.length === 0) {
            return [{ clipId: 'chime', pauseBeforeMs: 0 }];
        }

        const plan: ClipStep[] = [
            { clipId: 'chime', pauseBeforeMs: 0 },
            { clipId: 'token', pauseBeforeMs: 135 },
        ];

        numberClips.forEach((clipId, index) => {
            plan.push({
                clipId,
                pauseBeforeMs: index === 0 ? 28 : 12,
            });
        });

        plan.push({
            clipId: 'please-proceed',
            pauseBeforeMs: 85,
        });

        return plan;
    }

    function stopCurrentPlayback(): void {
        playbackRunId += 1;

        if (fallbackVoiceTimer) {
            clearTimeout(fallbackVoiceTimer);
            fallbackVoiceTimer = null;
        }

        if (activeBufferSource) {
            try {
                activeBufferSource.onended = null;
                activeBufferSource.stop();
                activeBufferSource.disconnect();
            } catch {
                // Already stopped
            }

            activeBufferSource = null;
        }

        if (activeHtmlAbort) {
            const abort = activeHtmlAbort;
            activeHtmlAbort = null;
            abort();
        }

        if (blessedAudioEl) {
            try {
                blessedAudioEl.pause();
            } catch {
                // Ignore
            }
        }

        if (
            typeof window !== 'undefined' &&
            typeof window.speechSynthesis !== 'undefined'
        ) {
            try {
                window.speechSynthesis.cancel();
            } catch {
                // Ignore broken TV speechSynthesis
            }
        }

        isSpeaking.value = false;
    }

    async function unlockAudio(): Promise<boolean> {
        let unlockedAny = false;

        // Trigger BOTH HTML5 <audio> and Web Audio unlock synchronously inside the
        // user/remote gesture call stack before any await so strict TV browsers allow both.
        const el = getBlessedAudioElement();
        let htmlPlayPromise: Promise<void> | null = null;

        if (el && !htmlAudioUnlocked) {
            try {
                el.muted = true;
                el.src = SILENT_WAV_DATA_URI;
                const playResult = el.play();

                if (playResult && typeof playResult.then === 'function') {
                    htmlPlayPromise = playResult;
                } else {
                    htmlAudioUnlocked = true;
                    unlockedAny = true;
                }
            } catch {
                // Ignore
            }
        } else if (htmlAudioUnlocked) {
            unlockedAny = true;
        }

        const ctx = getAudioContext();
        let ctxResumePromise: Promise<void> | null = null;

        if (ctx && ctx.state === 'suspended') {
            try {
                ctxResumePromise = ctx.resume();
            } catch {
                // Ignore
            }
        }

        if (htmlPlayPromise) {
            try {
                await htmlPlayPromise;
                htmlAudioUnlocked = true;
                unlockedAny = true;
            } catch {
                // Will retry on next gesture or rely on Web Audio
            }
        }

        if (el) {
            try {
                el.pause();
                el.currentTime = 0;
                el.muted = false;
            } catch {
                // Ignore
            }
        }

        if (ctxResumePromise) {
            try {
                await ctxResumePromise;
            } catch {
                // Ignore
            }
        }

        if (ctx && ctx.state === 'running') {
            try {
                const silent = ctx.createBuffer(1, 1, 22050);
                const source = ctx.createBufferSource();
                source.buffer = silent;
                source.connect(ctx.destination);
                source.start(0);
            } catch {
                // Ignore
            }

            unlockedAny = true;
        }

        if (unlockedAny) {
            markAudioUnlocked();
        } else {
            bindUnlockListeners();
        }

        return unlockedAny;
    }

    function handleGesture(event: Event): void {
        if (event.type === 'keydown') {
            const keyEvent = event as KeyboardEvent;
            const keyCode = keyEvent.keyCode;
            const allowedKey =
                keyEvent.key === 'Enter' ||
                keyEvent.key === ' ' ||
                keyEvent.key === 'Select' ||
                keyEvent.key === 'MediaPlayPause' ||
                keyCode === 13 ||
                keyCode === 23 || // Android TV DPAD_CENTER (OK button)
                keyCode === 32;

            if (!allowedKey) {
                return;
            }
        }

        void unlockAudio();
    }

    function bindUnlockListeners(): void {
        if (typeof window === 'undefined' || unlockBound) {
            return;
        }

        unlockBound = true;

        for (const eventName of GESTURE_EVENTS) {
            window.addEventListener(eventName, handleGesture, {
                passive: true,
            });
        }
    }

    function unbindUnlockListeners(): void {
        if (typeof window === 'undefined' || !unlockBound) {
            return;
        }

        unlockBound = false;

        for (const eventName of GESTURE_EVENTS) {
            window.removeEventListener(eventName, handleGesture);
        }
    }

    function stitchAudioBuffers(
        ctx: AudioContext,
        steps: Array<{ buffer: AudioBuffer; pauseBeforeMs: number }>,
    ): AudioBuffer {
        const sampleRate = steps[0].buffer.sampleRate;
        let totalFrames = 0;

        for (const step of steps) {
            totalFrames += Math.round((step.pauseBeforeMs / 1000) * sampleRate);
            totalFrames += step.buffer.length;
        }

        const outBuffer = ctx.createBuffer(
            1,
            Math.max(1, totalFrames),
            sampleRate,
        );
        const channel = outBuffer.getChannelData(0);

        let offset = 0;

        for (const step of steps) {
            offset += Math.round((step.pauseBeforeMs / 1000) * sampleRate);
            const src = step.buffer.getChannelData(0);
            channel.set(src, offset);
            offset += src.length;
        }

        return outBuffer;
    }

    async function playViaWebAudio(
        plan: ClipStep[],
        runId: number,
    ): Promise<boolean> {
        const ctx = getAudioContext();

        if (!ctx) {
            return false;
        }

        if (ctx.state === 'suspended') {
            try {
                await ctx.resume();
            } catch {
                return false;
            }
        }

        if (ctx.state !== 'running') {
            return false;
        }

        const decodedSteps: Array<{
            buffer: AudioBuffer;
            pauseBeforeMs: number;
        }> = [];

        for (const step of plan) {
            if (runId !== playbackRunId) {
                return true;
            }

            const decoded = await getDecodedClip(ctx, step.clipId);

            if (!decoded) {
                return false;
            }

            decodedSteps.push({
                buffer: decoded,
                pauseBeforeMs: step.pauseBeforeMs,
            });
        }

        if (runId !== playbackRunId || decodedSteps.length === 0) {
            return true;
        }

        const stitched = stitchAudioBuffers(ctx, decodedSteps);

        return new Promise<boolean>((resolve) => {
            try {
                const source = ctx.createBufferSource();
                source.buffer = stitched;
                source.connect(ctx.destination);
                activeBufferSource = source;
                isSpeaking.value = true;
                markAudioUnlocked();

                source.onended = () => {
                    if (activeBufferSource === source) {
                        activeBufferSource = null;
                    }

                    if (runId === playbackRunId) {
                        isSpeaking.value = false;
                    }

                    resolve(true);
                };

                source.start(ctx.currentTime + 0.015);
            } catch {
                activeBufferSource = null;
                isSpeaking.value = false;
                resolve(false);
            }
        });
    }

    function playSingleHtmlClip(
        el: HTMLAudioElement,
        url: string,
        runId: number,
    ): Promise<boolean> {
        return new Promise<boolean>((resolve) => {
            if (runId !== playbackRunId) {
                resolve(true);

                return;
            }

            let settled = false;
            let safetyTimer: ReturnType<typeof setTimeout> | null = null;

            const cleanup = (): void => {
                if (safetyTimer) {
                    clearTimeout(safetyTimer);
                    safetyTimer = null;
                }

                el.onended = null;
                el.onerror = null;

                if (activeHtmlAbort === abortHandler) {
                    activeHtmlAbort = null;
                }
            };

            const finish = (ok: boolean): void => {
                if (settled) {
                    return;
                }

                settled = true;
                cleanup();
                resolve(ok);
            };

            const abortHandler = (): void => {
                try {
                    el.pause();
                } catch {
                    // Ignore
                }

                finish(true);
            };

            activeHtmlAbort = abortHandler;
            el.onended = () => finish(true);
            el.onerror = () => finish(false);

            safetyTimer = setTimeout(() => {
                finish(true);
            }, 3500);

            try {
                el.muted = false;
                el.volume = 1;
                el.src = url;
                el.currentTime = 0;

                const playPromise = el.play();

                if (playPromise && typeof playPromise.then === 'function') {
                    playPromise
                        .then(() => {
                            htmlAudioUnlocked = true;
                            markAudioUnlocked();
                        })
                        .catch(() => {
                            bindUnlockListeners();
                            finish(false);
                        });
                } else {
                    htmlAudioUnlocked = true;
                    markAudioUnlocked();
                }
            } catch {
                finish(false);
            }
        });
    }

    function sleep(ms: number): Promise<void> {
        if (ms <= 0) {
            return Promise.resolve();
        }

        return new Promise((resolve) => {
            setTimeout(resolve, ms);
        });
    }

    async function playViaHtmlAudio(
        plan: ClipStep[],
        runId: number,
    ): Promise<boolean> {
        const el = getBlessedAudioElement();

        if (!el) {
            return false;
        }

        // Pre-fetch all clips in this announcement before starting so transitions are tight
        const urls = await Promise.all(
            plan.map((step) => getClipPlaybackUrl(step.clipId)),
        );

        if (runId !== playbackRunId) {
            return true;
        }

        isSpeaking.value = true;

        try {
            for (let i = 0; i < plan.length; i += 1) {
                if (runId !== playbackRunId) {
                    return true;
                }

                if (i > 0 && plan[i].pauseBeforeMs > 40) {
                    await sleep(Math.min(plan[i].pauseBeforeMs, 140));
                }

                if (runId !== playbackRunId) {
                    return true;
                }

                const ok = await playSingleHtmlClip(el, urls[i], runId);

                if (!ok) {
                    return false;
                }
            }

            return true;
        } finally {
            if (runId === playbackRunId) {
                isSpeaking.value = false;
            }
        }
    }

    function playBellTone(
        ctx: AudioContext,
        frequency: number,
        startTime: number,
        duration: number,
        peakGain: number,
    ): void {
        const gain = ctx.createGain();
        gain.gain.setValueAtTime(0.0001, startTime);
        gain.gain.exponentialRampToValueAtTime(peakGain, startTime + 0.018);
        gain.gain.exponentialRampToValueAtTime(0.0001, startTime + duration);
        gain.connect(ctx.destination);

        const fundamental = ctx.createOscillator();
        fundamental.type = 'sine';
        fundamental.frequency.setValueAtTime(frequency, startTime);
        fundamental.connect(gain);

        const harmonicGain = ctx.createGain();
        harmonicGain.gain.setValueAtTime(0.22, startTime);
        harmonicGain.connect(gain);

        const harmonic = ctx.createOscillator();
        harmonic.type = 'triangle';
        harmonic.frequency.setValueAtTime(frequency * 2, startTime);
        harmonic.connect(harmonicGain);

        fundamental.start(startTime);
        harmonic.start(startTime);
        fundamental.stop(startTime + duration + 0.03);
        harmonic.stop(startTime + duration + 0.03);
    }

    function speakViaSpeechSynthesisFallback(
        token: string,
        runId: number,
    ): void {
        if (
            typeof window === 'undefined' ||
            typeof window.speechSynthesis === 'undefined'
        ) {
            return;
        }

        try {
            window.speechSynthesis.cancel();

            // 65ms delay avoids Chromium/Android silent-drop bug right after cancel()
            fallbackVoiceTimer = setTimeout(() => {
                if (runId !== playbackRunId) {
                    return;
                }

                try {
                    const cleaned = token.replace(/^#/, '').trim();
                    const numeric = Number.parseInt(cleaned, 10);
                    const spoken =
                        !Number.isNaN(numeric) && /^\d+$/.test(cleaned)
                            ? String(numeric)
                            : cleaned;

                    const utterance = new SpeechSynthesisUtterance(
                        `Token ${spoken}, please proceed.`,
                    );
                    const voices = window.speechSynthesis.getVoices();
                    const voice =
                        voices.find((v) =>
                            v.lang.toLowerCase().startsWith('en-in'),
                        ) ??
                        voices.find((v) =>
                            v.lang.toLowerCase().startsWith('en'),
                        ) ??
                        null;

                    if (voice) {
                        utterance.voice = voice;
                        utterance.lang = voice.lang;
                    } else {
                        utterance.lang = 'en-IN';
                    }

                    utterance.rate = 0.92;
                    utterance.volume = 1;
                    utterance.onstart = () => {
                        isSpeaking.value = true;
                    };
                    utterance.onend = () => {
                        isSpeaking.value = false;
                    };
                    utterance.onerror = () => {
                        isSpeaking.value = false;
                    };

                    window.speechSynthesis.resume();
                    window.speechSynthesis.speak(utterance);
                } catch {
                    isSpeaking.value = false;
                }
            }, 65);
        } catch {
            isSpeaking.value = false;
        }
    }

    async function playEmergencySynthFallback(
        token: string,
        runId: number,
    ): Promise<void> {
        const ctx = getAudioContext();

        if (ctx) {
            if (ctx.state === 'suspended') {
                try {
                    await ctx.resume();
                } catch {
                    bindUnlockListeners();
                }
            }

            if (ctx.state === 'running') {
                markAudioUnlocked();
                const now = ctx.currentTime + 0.02;
                playBellTone(ctx, 659.25, now, 0.42, 0.28);
                playBellTone(ctx, 830.61, now + 0.19, 0.46, 0.25);
                playBellTone(ctx, 987.77, now + 0.4, 0.72, 0.22);
            }
        }

        if (audioMode.value === 'chime_voice' && runId === playbackRunId) {
            fallbackVoiceTimer = setTimeout(() => {
                if (runId === playbackRunId) {
                    speakViaSpeechSynthesisFallback(token, runId);
                }
            }, 720);
        }
    }

    async function announceToken(token: string): Promise<void> {
        if (!token || audioMode.value === 'muted') {
            return;
        }

        stopCurrentPlayback();
        const runId = playbackRunId;
        const plan = buildAnnouncementPlan(token, audioMode.value);

        if (plan.length === 0) {
            return;
        }

        // Tier 1: Gapless stitched Web Audio studio clips (best quality, zero inter-word gap)
        const playedWebAudio = await playViaWebAudio(plan, runId);

        if (playedWebAudio || runId !== playbackRunId) {
            return;
        }

        // Tier 2: Single persistent gesture-blessed HTML5 <audio> element (works on every Smart TV)
        const playedHtmlAudio = await playViaHtmlAudio(plan, runId);

        if (playedHtmlAudio || runId !== playbackRunId) {
            return;
        }

        // Tier 3: Emergency synthesized bell + safe SpeechSynthesis fallback
        await playEmergencySynthFallback(token, runId);
    }

    async function testAnnouncement(sampleToken?: string | null): Promise<void> {
        await unlockAudio();

        if (audioMode.value === 'muted') {
            setAudioMode('chime_voice');
        }

        await announceToken(sampleToken || '01');
    }

    function setAudioMode(mode: TvAudioMode): void {
        audioMode.value = mode;
        persistMode(mode);

        if (mode === 'muted') {
            stopCurrentPlayback();
        } else {
            void unlockAudio();
        }
    }

    function cycleAudioMode(): void {
        const order: TvAudioMode[] = ['chime_voice', 'chime_only', 'muted'];
        const nextIndex = (order.indexOf(audioMode.value) + 1) % order.length;
        setAudioMode(order[nextIndex]);
    }

    onMounted(() => {
        loadStoredMode();
        getBlessedAudioElement();

        const ctx = getAudioContext();

        if (ctx && ctx.state === 'running') {
            audioUnlocked.value = true;
        } else {
            bindUnlockListeners();
        }

        // Gently preload core TV clips after mount so first token callout plays instantly
        preloadTimer = setTimeout(() => {
            for (const clipId of PRELOAD_CLIPS) {
                void fetchClipBytes(clipId);
            }
        }, 600);
    });

    onBeforeUnmount(() => {
        unbindUnlockListeners();
        stopCurrentPlayback();

        if (preloadTimer) {
            clearTimeout(preloadTimer);
            preloadTimer = null;
        }

        for (const blobUrl of blobUrlCache.values()) {
            try {
                URL.revokeObjectURL(blobUrl);
            } catch {
                // Ignore
            }
        }

        blobUrlCache.clear();
        rawClipCache.clear();
        decodedClipCache.clear();

        if (blessedAudioEl) {
            blessedAudioEl.src = '';
            blessedAudioEl = null;
        }
    });

    return {
        audioMode,
        audioUnlocked,
        isSpeaking,
        unlockAudio,
        announceToken,
        testAnnouncement,
        setAudioMode,
        cycleAudioMode,
    };
}
