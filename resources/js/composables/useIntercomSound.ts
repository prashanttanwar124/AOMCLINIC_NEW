import { onMounted, ref, watch } from 'vue';
import type { ComputedRef, Ref } from 'vue';

const STORAGE_KEY = 'intercom_muted';
const GESTURE_EVENTS = ['click', 'pointerdown', 'touchend', 'keydown'] as const;

const isMuted = ref(false);
const audioBlocked = ref(false);
let sharedAudioContext: AudioContext | null = null;
let fallbackAudioUrl: string | null = null;
let unlockBound = false;
let hasStoredPreference = false;
let initializedFromStorage = false;

function getAudioContext(): AudioContext | null {
    if (typeof window === 'undefined') {
        return null;
    }

    if (sharedAudioContext && sharedAudioContext.state !== 'closed') {
        return sharedAudioContext;
    }

    const WindowWithWebkit = window as Window & {
        webkitAudioContext?: typeof AudioContext;
    };
    const AudioCtx = window.AudioContext ?? WindowWithWebkit.webkitAudioContext;

    if (!AudioCtx) {
        return null;
    }

    sharedAudioContext = new AudioCtx();
    sharedAudioContext.onstatechange = () => {
        if (!sharedAudioContext) {
            return;
        }

        if (sharedAudioContext.state === 'running') {
            audioBlocked.value = false;
            unbindGestureUnlock();
        } else if (sharedAudioContext.state === 'suspended') {
            bindGestureUnlock();
        }
    };

    return sharedAudioContext;
}

function playSilentUnlockBuffer(ctx: AudioContext): void {
    try {
        const buffer = ctx.createBuffer(1, 1, 22050);
        const source = ctx.createBufferSource();
        source.buffer = buffer;
        source.connect(ctx.destination);
        source.start(0);
    } catch {
        // Ignore silent buffer errors on restricted contexts
    }
}

function handleGestureUnlock(): void {
    void unlockAudioContext();
}

function bindGestureUnlock(): void {
    if (typeof window === 'undefined' || unlockBound) {
        return;
    }

    unlockBound = true;

    for (const eventName of GESTURE_EVENTS) {
        window.addEventListener(eventName, handleGestureUnlock, {
            passive: true,
        });
    }
}

function unbindGestureUnlock(): void {
    if (typeof window === 'undefined' || !unlockBound) {
        return;
    }

    unlockBound = false;

    for (const eventName of GESTURE_EVENTS) {
        window.removeEventListener(eventName, handleGestureUnlock);
    }
}

function isContextRunning(ctx: AudioContext): boolean {
    return ctx.state === 'running';
}

export async function unlockAudioContext(): Promise<boolean> {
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

    if (isContextRunning(ctx)) {
        playSilentUnlockBuffer(ctx);
        audioBlocked.value = false;
        unbindGestureUnlock();

        return true;
    }

    return false;
}

function loadMutePreference(defaultMuted: boolean): void {
    if (typeof window === 'undefined' || initializedFromStorage) {
        return;
    }

    initializedFromStorage = true;

    try {
        const stored = window.localStorage.getItem(STORAGE_KEY);

        if (stored === 'true' || stored === '1') {
            hasStoredPreference = true;
            isMuted.value = true;
        } else if (stored === 'false' || stored === '0') {
            hasStoredPreference = true;
            isMuted.value = false;
        } else {
            hasStoredPreference = false;
            isMuted.value = defaultMuted;
        }
    } catch {
        hasStoredPreference = false;
        isMuted.value = defaultMuted;
    }
}

function scheduleBellNote(
    ctx: AudioContext,
    frequency: number,
    startTime: number,
    duration: number,
    peakGain: number,
): void {
    const masterGain = ctx.createGain();
    masterGain.gain.setValueAtTime(0.0001, startTime);
    masterGain.gain.exponentialRampToValueAtTime(peakGain, startTime + 0.015);
    masterGain.gain.exponentialRampToValueAtTime(0.0001, startTime + duration);
    masterGain.connect(ctx.destination);

    const fundamental = ctx.createOscillator();
    fundamental.type = 'sine';
    fundamental.frequency.setValueAtTime(frequency, startTime);
    fundamental.connect(masterGain);

    const overtoneGain = ctx.createGain();
    overtoneGain.gain.setValueAtTime(0.24, startTime);
    overtoneGain.connect(masterGain);

    const overtone = ctx.createOscillator();
    overtone.type = 'sine';
    overtone.frequency.setValueAtTime(frequency * 2, startTime);
    overtone.connect(overtoneGain);

    fundamental.start(startTime);
    overtone.start(startTime);
    fundamental.stop(startTime + duration + 0.02);
    overtone.stop(startTime + duration + 0.02);
}

function getFallbackWavUrl(): string | null {
    if (
        typeof window === 'undefined' ||
        typeof Blob === 'undefined' ||
        typeof URL === 'undefined' ||
        typeof URL.createObjectURL !== 'function'
    ) {
        return null;
    }

    if (fallbackAudioUrl) {
        return fallbackAudioUrl;
    }

    const sampleRate = 22050;
    const durationSec = 0.65;
    const totalSamples = Math.floor(sampleRate * durationSec);
    const buffer = new ArrayBuffer(44 + totalSamples * 2);
    const view = new DataView(buffer);

    const writeString = (offset: number, value: string): void => {
        for (let i = 0; i < value.length; i += 1) {
            view.setUint8(offset + i, value.charCodeAt(i));
        }
    };

    writeString(0, 'RIFF');
    view.setUint32(4, 36 + totalSamples * 2, true);
    writeString(8, 'WAVE');
    writeString(12, 'fmt ');
    view.setUint32(16, 16, true);
    view.setUint16(20, 1, true);
    view.setUint16(22, 1, true);
    view.setUint32(24, sampleRate, true);
    view.setUint32(28, sampleRate * 2, true);
    view.setUint16(32, 2, true);
    view.setUint16(34, 16, true);
    writeString(36, 'data');
    view.setUint32(40, totalSamples * 2, true);

    const notes = [
        { freq: 659.25, start: 0, duration: 0.3, gain: 0.32 },
        { freq: 880.0, start: 0.15, duration: 0.48, gain: 0.34 },
    ];

    for (let i = 0; i < totalSamples; i += 1) {
        const t = i / sampleRate;
        let sample = 0;

        for (const note of notes) {
            const localT = t - note.start;

            if (localT >= 0 && localT <= note.duration) {
                const attack = Math.min(1, localT / 0.015);
                const decay = Math.exp((-localT * 6.5) / note.duration);
                const env = attack * decay * note.gain;
                sample +=
                    env *
                    (Math.sin(2 * Math.PI * note.freq * localT) +
                        0.24 * Math.sin(2 * Math.PI * note.freq * 2 * localT));
            }
        }

        const clamped = Math.max(-1, Math.min(1, sample));
        view.setInt16(44 + i * 2, Math.round(clamped * 32767), true);
    }

    const blob = new Blob([buffer], { type: 'audio/wav' });
    fallbackAudioUrl = URL.createObjectURL(blob);

    return fallbackAudioUrl;
}

async function playFallbackHtmlAudio(): Promise<boolean> {
    if (typeof window === 'undefined' || typeof Audio === 'undefined') {
        return false;
    }

    const url = getFallbackWavUrl();

    if (!url) {
        return false;
    }

    try {
        const audio = new Audio(url);
        audio.volume = 0.85;
        await audio.play();
        audioBlocked.value = false;

        return true;
    } catch {
        return false;
    }
}

export async function playGentleChime(): Promise<boolean> {
    const ctx = getAudioContext();

    if (ctx) {
        const triggerNotes = (): boolean => {
            const now = ctx.currentTime + 0.01;
            scheduleBellNote(ctx, 659.25, now, 0.3, 0.3);
            scheduleBellNote(ctx, 880.0, now + 0.15, 0.46, 0.32);
            audioBlocked.value = false;

            return true;
        };

        if (isContextRunning(ctx)) {
            return triggerNotes();
        }

        try {
            await ctx.resume();

            if (isContextRunning(ctx)) {
                return triggerNotes();
            }
        } catch {
            // Fall through to HTMLAudioElement fallback
        }
    }

    const fallbackPlayed = await playFallbackHtmlAudio();

    if (!fallbackPlayed) {
        audioBlocked.value = true;
        bindGestureUnlock();
    }

    return fallbackPlayed;
}

export function useIntercomSound(
    isDoctor?: Ref<boolean> | ComputedRef<boolean>,
) {
    onMounted(() => {
        loadMutePreference(Boolean(isDoctor?.value));
        bindGestureUnlock();
    });

    if (isDoctor) {
        watch(isDoctor, (doctorRole) => {
            if (!hasStoredPreference) {
                isMuted.value = doctorRole;
            }
        });
    }

    function toggleMute(): void {
        isMuted.value = !isMuted.value;
        hasStoredPreference = true;

        if (typeof window !== 'undefined') {
            try {
                window.localStorage.setItem(
                    STORAGE_KEY,
                    isMuted.value ? 'true' : 'false',
                );
            } catch {
                // Ignore storage quota errors
            }
        }

        if (!isMuted.value) {
            void playGentleChime();
        } else {
            audioBlocked.value = false;
        }
    }

    function playChimeIfAllowed(): void {
        if (isMuted.value || typeof window === 'undefined') {
            return;
        }

        void playGentleChime();
    }

    function testChime(): void {
        void playGentleChime();
    }

    return {
        isMuted,
        audioBlocked,
        toggleMute,
        playChimeIfAllowed,
        testChime,
        unlockAudioContext,
    };
}
