import type { ComputedRef, Ref } from 'vue';
import { computed, onMounted, ref } from 'vue';
import type { Appearance, ResolvedAppearance } from '@/types';

export type { Appearance, ResolvedAppearance };

export type UpdateAppearanceOptions = {
    animate?: boolean;
};

export type UseAppearanceReturn = {
    appearance: Ref<Appearance>;
    resolvedAppearance: ComputedRef<ResolvedAppearance>;
    updateAppearance: (
        value: Appearance,
        options?: UpdateAppearanceOptions,
    ) => void;
};

type ViewTransitionLike = {
    ready: Promise<void>;
    finished: Promise<void>;
    skipTransition?: () => void;
};

type DocumentWithViewTransition = Document & {
    startViewTransition?: (callback: () => void) => ViewTransitionLike;
};

let activeFallbackCleanup: (() => void) | null = null;
let themeTransitionCounter = 0;

function resolveTheme(value: Appearance): ResolvedAppearance {
    if (value === 'system') {
        return prefersDark() ? 'dark' : 'light';
    }

    return value;
}

export function updateTheme(value: Appearance): void {
    if (typeof window === 'undefined') {
        return;
    }

    const resolved = resolveTheme(value);
    document.documentElement.classList.toggle('app-dark', resolved === 'dark');
}

function prefersReducedMotion(): boolean {
    if (typeof window === 'undefined') {
        return true;
    }

    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function animateFallbackBubble(
    nextResolved: ResolvedAppearance,
    originX: number,
    originY: number,
    maxRadius: number,
    commitTheme: () => void,
): void {
    activeFallbackCleanup?.();
    activeFallbackCleanup = null;

    const bubble = document.createElement('div');
    const diameter = Math.ceil(maxRadius * 2);

    bubble.className = `theme-bubble-fallback theme-bubble-fallback--${nextResolved}`;
    bubble.setAttribute('aria-hidden', 'true');
    bubble.style.width = `${diameter}px`;
    bubble.style.height = `${diameter}px`;
    bubble.style.left = `${originX}px`;
    bubble.style.top = `${originY}px`;

    document.body.appendChild(bubble);

    let swapTimer: ReturnType<typeof setTimeout> | null = null;
    let removeTimer: ReturnType<typeof setTimeout> | null = null;

    const cleanup = () => {
        if (swapTimer) {
            clearTimeout(swapTimer);
            swapTimer = null;
        }

        if (removeTimer) {
            clearTimeout(removeTimer);
            removeTimer = null;
        }

        bubble.remove();

        if (activeFallbackCleanup === cleanup) {
            activeFallbackCleanup = null;
        }
    };

    activeFallbackCleanup = cleanup;

    requestAnimationFrame(() => {
        bubble.classList.add('is-expanding');
    });

    swapTimer = setTimeout(() => {
        commitTheme();
        bubble.classList.add('is-fading');
    }, 320);

    removeTimer = setTimeout(() => {
        cleanup();
    }, 620);
}

function animateThemeTransition(
    nextResolved: ResolvedAppearance,
    commitTheme: () => void,
): void {
    if (typeof window === 'undefined' || prefersReducedMotion()) {
        commitTheme();

        return;
    }

    const root = document.documentElement;
    const originX = Math.max(0, window.innerWidth - 20);
    const originY = Math.max(0, window.innerHeight - 20);
    const maxRadius =
        Math.hypot(
            Math.max(originX, window.innerWidth - originX),
            Math.max(originY, window.innerHeight - originY),
        ) + 32;

    const doc = document as DocumentWithViewTransition;

    if (typeof doc.startViewTransition !== 'function') {
        animateFallbackBubble(
            nextResolved,
            originX,
            originY,
            maxRadius,
            commitTheme,
        );

        return;
    }

    const transitionId = ++themeTransitionCounter;
    const direction = nextResolved === 'dark' ? 'to-dark' : 'to-light';

    root.dataset.themeTransition = direction;

    let transition: ViewTransitionLike;

    try {
        transition = doc.startViewTransition(() => {
            commitTheme();
        });
    } catch {
        delete root.dataset.themeTransition;
        commitTheme();

        return;
    }

    const clipExpand = [
        `circle(0px at ${originX}px ${originY}px)`,
        `circle(${maxRadius}px at ${originX}px ${originY}px)`,
    ];

    const clipCollapse = [
        `circle(${maxRadius}px at ${originX}px ${originY}px)`,
        `circle(0px at ${originX}px ${originY}px)`,
    ];

    void transition.ready
        .then(() => {
            if (transitionId !== themeTransitionCounter) {
                return;
            }

            if (nextResolved === 'dark') {
                root.animate(
                    { clipPath: clipExpand },
                    {
                        duration: 680,
                        easing: 'cubic-bezier(0.22, 1, 0.36, 1)',
                        fill: 'forwards',
                        pseudoElement: '::view-transition-new(root)',
                    },
                );
            } else {
                root.animate(
                    { clipPath: clipCollapse },
                    {
                        duration: 560,
                        easing: 'cubic-bezier(0.4, 0, 0.2, 1)',
                        fill: 'forwards',
                        pseudoElement: '::view-transition-old(root)',
                    },
                );
            }
        })
        .catch(() => {
            // Ignore interrupted or unsupported pseudo-element transitions.
        });

    void transition.finished
        .catch(() => {
            // Ignore aborted view transitions.
        })
        .finally(() => {
            if (transitionId === themeTransitionCounter) {
                delete root.dataset.themeTransition;
            }
        });
}

const setCookie = (name: string, value: string, days = 365) => {
    if (typeof document === 'undefined') {
        return;
    }

    const maxAge = days * 24 * 60 * 60;

    document.cookie = `${name}=${value};path=/;max-age=${maxAge};SameSite=Lax`;
};

const mediaQuery = () => {
    if (typeof window === 'undefined') {
        return null;
    }

    return window.matchMedia('(prefers-color-scheme: dark)');
};

const getStoredAppearance = () => {
    if (typeof window === 'undefined') {
        return null;
    }

    return localStorage.getItem('appearance') as Appearance | null;
};

const prefersDark = (): boolean => {
    if (typeof window === 'undefined') {
        return false;
    }

    return window.matchMedia('(prefers-color-scheme: dark)').matches;
};

const handleSystemThemeChange = () => {
    const currentAppearance = getStoredAppearance();

    updateTheme(currentAppearance || 'system');
};

export function initializeTheme(): void {
    if (typeof window === 'undefined') {
        return;
    }

    // Default to light mode for fresh and private browsing sessions.
    const savedAppearance = getStoredAppearance();
    updateTheme(savedAppearance || 'light');

    // Set up system theme change listener...
    mediaQuery()?.addEventListener('change', handleSystemThemeChange);
}

const appearance = ref<Appearance>('light');

export function useAppearance(): UseAppearanceReturn {
    onMounted(() => {
        const savedAppearance = localStorage.getItem(
            'appearance',
        ) as Appearance | null;

        if (savedAppearance) {
            appearance.value = savedAppearance;
        }
    });

    const resolvedAppearance = computed<ResolvedAppearance>(() => {
        return resolveTheme(appearance.value);
    });

    function updateAppearance(
        value: Appearance,
        options: UpdateAppearanceOptions = {},
    ) {
        const previousResolved: ResolvedAppearance =
            typeof document !== 'undefined' &&
            document.documentElement.classList.contains('app-dark')
                ? 'dark'
                : 'light';
        const nextResolved = resolveTheme(value);

        appearance.value = value;

        // Store in localStorage for client-side persistence...
        localStorage.setItem('appearance', value);

        // Store in cookie for SSR...
        setCookie('appearance', value);

        if (options.animate && previousResolved !== nextResolved) {
            animateThemeTransition(nextResolved, () => {
                updateTheme(value);
            });

            return;
        }

        updateTheme(value);
    }

    return {
        appearance,
        resolvedAppearance,
        updateAppearance,
    };
}
