import { onBeforeUnmount, onMounted, ref } from 'vue';

export type TvAudioMode = 'chime_voice' | 'chime_only' | 'muted';

const STORAGE_KEY = 'clinic_tv_audio_mode';
const GESTURE_EVENTS = ['click', 'pointerdown', 'touchend', 'keydown'] as const;

/**
 * Composable for waiting-room TV token callouts:
 * - Warm two-tone clinical bell chime synthesized via Web Audio API (zero external audio files)
 * - Optional natural voice announcement via Web Speech API (preferring en-IN / English voices)
 * - Automatic browser autoplay unlock on first user interaction
 */
export function useTvAnnouncer() {
    const audioMode = ref<TvAudioMode>('chime_voice');
    const audioUnlocked = ref(false);
    const isSpeaking = ref(false);

    let audioContext: AudioContext | null = null;
    let voiceTimer: ReturnType<typeof setTimeout> | null = null;
    let unlockBound = false;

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
            // Ignore restricted storage environments
        }
    }

    function persistMode(mode: TvAudioMode): void {
        if (typeof window === 'undefined') {
            return;
        }

        try {
            window.localStorage.setItem(STORAGE_KEY, mode);
        } catch {
            // Ignore restricted storage environments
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

        audioContext = new AudioCtx();
        audioContext.onstatechange = () => {
            if (!audioContext) {
                return;
            }

            if (audioContext.state === 'running') {
                audioUnlocked.value = true;
                unbindUnlockListeners();
            }
        };

        return audioContext;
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

    async function unlockAudio(): Promise<boolean> {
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

        if (ctx.state === 'running') {
            try {
                const buffer = ctx.createBuffer(1, 1, 22050);
                const source = ctx.createBufferSource();
                source.buffer = buffer;
                source.connect(ctx.destination);
                source.start(0);
            } catch {
                // Ignore silent unlock error
            }

            audioUnlocked.value = true;
            unbindUnlockListeners();

            return true;
        }

        return false;
    }

    function handleGesture(): void {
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

    function pickBestEnglishVoice(): SpeechSynthesisVoice | null {
        if (
            typeof window === 'undefined' ||
            typeof window.speechSynthesis === 'undefined'
        ) {
            return null;
        }

        const voices = window.speechSynthesis.getVoices();

        if (!voices.length) {
            return null;
        }

        return (
            voices.find(
                (v) =>
                    v.lang.toLowerCase() === 'en-in' &&
                    !v.name.toLowerCase().includes('compact'),
            ) ??
            voices.find((v) => v.lang.toLowerCase().startsWith('en-in')) ??
            voices.find(
                (v) =>
                    v.lang.toLowerCase().startsWith('en-') && v.localService,
            ) ??
            voices.find((v) => v.lang.toLowerCase().startsWith('en')) ??
            null
        );
    }

    function formatSpokenToken(token: string): string {
        const cleaned = token.replace(/^#/, '').trim();
        const numeric = Number.parseInt(cleaned, 10);

        if (!Number.isNaN(numeric) && /^\d+$/.test(cleaned)) {
            return String(numeric);
        }

        return cleaned;
    }

    function speakToken(token: string): void {
        if (
            typeof window === 'undefined' ||
            typeof window.speechSynthesis === 'undefined'
        ) {
            return;
        }

        try {
            window.speechSynthesis.cancel();

            const spokenToken = formatSpokenToken(token);
            const utterance = new SpeechSynthesisUtterance(
                `Token number ${spokenToken}, please proceed to the consultation room.`,
            );
            const preferredVoice = pickBestEnglishVoice();

            if (preferredVoice) {
                utterance.voice = preferredVoice;
                utterance.lang = preferredVoice.lang;
            } else {
                utterance.lang = 'en-IN';
            }

            utterance.rate = 0.93;
            utterance.pitch = 1.02;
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

            window.speechSynthesis.speak(utterance);
        } catch {
            isSpeaking.value = false;
        }
    }

    async function playClinicalChime(): Promise<boolean> {
        const ctx = getAudioContext();

        if (!ctx) {
            return false;
        }

        if (ctx.state === 'suspended') {
            try {
                await ctx.resume();
            } catch {
                bindUnlockListeners();

                return false;
            }
        }

        if (ctx.state !== 'running') {
            bindUnlockListeners();

            return false;
        }

        audioUnlocked.value = true;
        const now = ctx.currentTime + 0.02;

        // Warm 3-note calm hospital waiting-room chime (E5 -> G#5 -> B5 soft resolve)
        playBellTone(ctx, 659.25, now, 0.42, 0.24);
        playBellTone(ctx, 830.61, now + 0.19, 0.46, 0.22);
        playBellTone(ctx, 987.77, now + 0.4, 0.72, 0.18);

        return true;
    }

    async function announceToken(token: string): Promise<void> {
        if (!token || audioMode.value === 'muted') {
            return;
        }

        if (voiceTimer) {
            clearTimeout(voiceTimer);
            voiceTimer = null;
        }

        await playClinicalChime();

        if (audioMode.value === 'chime_voice') {
            voiceTimer = setTimeout(() => {
                speakToken(token);
            }, 680);
        }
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
            if (voiceTimer) {
                clearTimeout(voiceTimer);
                voiceTimer = null;
            }

            if (
                typeof window !== 'undefined' &&
                typeof window.speechSynthesis !== 'undefined'
            ) {
                window.speechSynthesis.cancel();
            }

            isSpeaking.value = false;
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
        const ctx = getAudioContext();

        if (ctx && ctx.state === 'running') {
            audioUnlocked.value = true;
        } else {
            bindUnlockListeners();
        }

        // Pre-warm speech synthesis voice list
        if (
            typeof window !== 'undefined' &&
            typeof window.speechSynthesis !== 'undefined'
        ) {
            window.speechSynthesis.getVoices();
        }
    });

    onBeforeUnmount(() => {
        unbindUnlockListeners();

        if (voiceTimer) {
            clearTimeout(voiceTimer);
            voiceTimer = null;
        }

        if (
            typeof window !== 'undefined' &&
            typeof window.speechSynthesis !== 'undefined'
        ) {
            window.speechSynthesis.cancel();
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
