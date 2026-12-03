import { onMounted, ref } from 'vue';

const STORAGE_KEY = 'intercom_muted';

const isMuted = ref(false);
let sharedAudioContext: AudioContext | null = null;
let unlockBound = false;
let initializedFromStorage = false;

function getAudioContext(): AudioContext | null {
    if (typeof window === 'undefined') {
        return null;
    }

    if (sharedAudioContext) {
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

    return sharedAudioContext;
}

function unlockAudioContext(): void {
    const ctx = getAudioContext();

    if (!ctx) {
        return;
    }

    if (ctx.state === 'suspended') {
        ctx.resume().catch(() => {
            // Ignore autoplay restriction errors prior to user interaction
        });
    }
}

function bindGestureUnlock(): void {
    if (typeof window === 'undefined' || unlockBound) {
        return;
    }

    unlockBound = true;

    const handleGesture = (): void => {
        unlockAudioContext();
        window.removeEventListener('pointerdown', handleGesture);
        window.removeEventListener('keydown', handleGesture);
    };

    window.addEventListener('pointerdown', handleGesture, { passive: true });
    window.addEventListener('keydown', handleGesture, { passive: true });
}

function loadMutePreference(): void {
    if (typeof window === 'undefined' || initializedFromStorage) {
        return;
    }

    initializedFromStorage = true;

    try {
        const stored = window.localStorage.getItem(STORAGE_KEY);
        isMuted.value = stored === 'true' || stored === '1';
    } catch {
        isMuted.value = false;
    }
}

function scheduleTone(
    ctx: AudioContext,
    frequency: number,
    startTime: number,
    duration: number,
): void {
    const oscillator = ctx.createOscillator();
    const gain = ctx.createGain();

    oscillator.type = 'sine';
    oscillator.frequency.setValueAtTime(frequency, startTime);

    gain.gain.setValueAtTime(0.001, startTime);
    gain.gain.exponentialRampToValueAtTime(0.14, startTime + 0.03);
    gain.gain.exponentialRampToValueAtTime(0.001, startTime + duration);

    oscillator.connect(gain);
    gain.connect(ctx.destination);

    oscillator.start(startTime);
    oscillator.stop(startTime + duration + 0.02);
}

export function playGentleChime(): void {
    const ctx = getAudioContext();

    if (!ctx) {
        return;
    }

    const triggerNotes = (): void => {
        const now = ctx.currentTime;
        scheduleTone(ctx, 523.25, now, 0.24);
        scheduleTone(ctx, 659.25, now + 0.13, 0.32);
    };

    if (ctx.state === 'suspended') {
        ctx.resume()
            .then(() => {
                triggerNotes();
            })
            .catch(() => {
                // Browser blocked audio before first gesture
            });

        return;
    }

    triggerNotes();
}

export function useIntercomSound() {
    onMounted(() => {
        loadMutePreference();
        bindGestureUnlock();
    });

    function toggleMute(): void {
        isMuted.value = !isMuted.value;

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
            unlockAudioContext();
        }
    }

    function playChimeIfAllowed(isDoctor: boolean): void {
        if (isDoctor || isMuted.value || typeof window === 'undefined') {
            return;
        }

        playGentleChime();
    }

    return {
        isMuted,
        toggleMute,
        playChimeIfAllowed,
    };
}
