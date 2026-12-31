type PrimeTooltipHost = HTMLElement & {
    $_ptooltipId?: string;
    $_ptooltipShowTimer?: ReturnType<typeof setTimeout>;
    $_ptooltipHideTimer?: ReturnType<typeof setTimeout>;
    $_ptooltipPendingShow?: boolean;
};

const TOUCH_SUPPRESS_WINDOW_MS = 800;

let installed = false;
let lastTouchTimestamp = 0;

/**
 * Dismiss every open or pending PrimeVue tooltip immediately.
 * Prevents tooltips from getting stuck on touch devices, clicks, scroll, or Inertia page visits.
 */
export function dismissAllTooltips(): void {
    if (typeof document === 'undefined') {
        return;
    }

    const tooltipHosts =
        document.querySelectorAll<PrimeTooltipHost>('[data-pd-tooltip]');

    tooltipHosts.forEach((host) => {
        if (host.$_ptooltipShowTimer !== undefined) {
            clearTimeout(host.$_ptooltipShowTimer);
            host.$_ptooltipShowTimer = undefined;
        }

        if (host.$_ptooltipHideTimer !== undefined) {
            clearTimeout(host.$_ptooltipHideTimer);
            host.$_ptooltipHideTimer = undefined;
        }

        host.$_ptooltipPendingShow = false;

        if (host.$_ptooltipId) {
            const linked = document.getElementById(host.$_ptooltipId);

            if (linked) {
                linked.remove();
            }
        }

        const describedBy = host.getAttribute('aria-describedby');

        if (describedBy && describedBy.includes('_tooltip')) {
            host.removeAttribute('aria-describedby');
        }
    });

    document
        .querySelectorAll<HTMLElement>(
            '.p-tooltip[data-pc-name="tooltip"], .p-tooltip',
        )
        .forEach((tooltipEl) => {
            tooltipEl.remove();
        });
}

/**
 * Install global listeners so PrimeVue tooltips auto-hide on any click, tap,
 * scroll, resize, Escape key, or tab blur, and suppress synthetic touch hover tooltips.
 */
export function installTooltipAutoDismiss(): void {
    if (
        installed ||
        typeof window === 'undefined' ||
        typeof document === 'undefined'
    ) {
        return;
    }

    installed = true;

    const recordTouchAndDismiss = (): void => {
        lastTouchTimestamp = Date.now();
        dismissAllTooltips();
    };

    const handlePointerDown = (event: PointerEvent): void => {
        if (event.pointerType === 'touch' || event.pointerType === 'pen') {
            lastTouchTimestamp = Date.now();
        }

        dismissAllTooltips();
    };

    const handleMouseEnterCapture = (event: MouseEvent): void => {
        if (Date.now() - lastTouchTimestamp < TOUCH_SUPPRESS_WINDOW_MS) {
            const target = event.target;

            if (
                target instanceof Element &&
                target.closest('[data-pd-tooltip]')
            ) {
                event.stopImmediatePropagation();
            }
        }
    };

    const handleKeydown = (event: KeyboardEvent): void => {
        if (event.key === 'Escape') {
            dismissAllTooltips();
        }
    };

    const handleVisibilityChange = (): void => {
        if (document.hidden) {
            dismissAllTooltips();
        }
    };

    document.addEventListener('touchstart', recordTouchAndDismiss, {
        capture: true,
        passive: true,
    });
    document.addEventListener('pointerdown', handlePointerDown, {
        capture: true,
        passive: true,
    });
    document.addEventListener('click', dismissAllTooltips, {
        capture: true,
        passive: true,
    });
    document.addEventListener('mouseenter', handleMouseEnterCapture, {
        capture: true,
    });
    document.addEventListener('keydown', handleKeydown, { capture: true });
    document.addEventListener('visibilitychange', handleVisibilityChange);
    window.addEventListener('scroll', dismissAllTooltips, {
        capture: true,
        passive: true,
    });
    window.addEventListener('resize', dismissAllTooltips, { passive: true });
    window.addEventListener('blur', dismissAllTooltips);
}
