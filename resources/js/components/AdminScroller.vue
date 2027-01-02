<script setup lang="ts">
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

type Props = {
    direction?: 'vertical' | 'horizontal';
    height?: string;
    maxHeight?: string;
    contentClass?: string;
    alwaysVisible?: boolean;
    fadeEdges?: boolean;
    thumbSize?: 'sm' | 'md';
    containOverscroll?: boolean;
};

const props = withDefaults(defineProps<Props>(), {
    direction: 'vertical',
    height: undefined,
    maxHeight: undefined,
    contentClass: undefined,
    alwaysVisible: true,
    fadeEdges: false,
    thumbSize: 'md',
    containOverscroll: true,
});

const viewportRef = ref<HTMLElement | null>(null);
const contentRef = ref<HTMLElement | null>(null);
const trackRef = ref<HTMLElement | null>(null);

const isScrollable = ref(false);
const isScrolling = ref(false);
const isDragging = ref(false);
const thumbSizePx = ref(36);
const thumbOffsetPx = ref(0);
const scrollProgress = ref(0);
const showStartFade = ref(false);
const showEndFade = ref(false);

let scrollIdleTimer: ReturnType<typeof setTimeout> | null = null;
let rafId: number | null = null;
let resizeObserver: ResizeObserver | null = null;
let mutationObserver: MutationObserver | null = null;

let dragStartPointer = 0;
let dragStartScroll = 0;

const MIN_THUMB_SIZE = 32;

const rootStyle = computed(() => {
    const style: Record<string, string> = {};

    if (props.height) {
        style.height = props.height;
    }

    if (props.maxHeight) {
        style.maxHeight = props.maxHeight;
    }

    return style;
});

const thumbStyle = computed(() => {
    if (props.direction === 'horizontal') {
        return {
            width: `${thumbSizePx.value}px`,
            transform: `translate3d(${thumbOffsetPx.value}px, 0, 0)`,
        };
    }

    return {
        height: `${thumbSizePx.value}px`,
        transform: `translate3d(0, ${thumbOffsetPx.value}px, 0)`,
    };
});

function updateMetrics(): void {
    const viewport = viewportRef.value;

    if (!viewport) {
        return;
    }

    const isHorizontal = props.direction === 'horizontal';
    const clientSize = isHorizontal
        ? viewport.clientWidth
        : viewport.clientHeight;
    const scrollSize = isHorizontal
        ? viewport.scrollWidth
        : viewport.scrollHeight;
    const scrollPos = isHorizontal ? viewport.scrollLeft : viewport.scrollTop;
    const maxScroll = Math.max(0, scrollSize - clientSize);
    const scrollThreshold = isScrollable.value ? 1 : 3;

    if (maxScroll <= scrollThreshold || clientSize <= 0) {
        isScrollable.value = false;
        showStartFade.value = false;
        showEndFade.value = false;
        scrollProgress.value = 0;
        thumbOffsetPx.value = 0;

        return;
    }

    const wasScrollable = isScrollable.value;
    isScrollable.value = true;
    showStartFade.value = scrollPos > 4;
    showEndFade.value = scrollPos < maxScroll - 4;
    scrollProgress.value = Math.min(1, Math.max(0, scrollPos / maxScroll));

    if (!wasScrollable) {
        void nextTick(() => {
            updateMetrics();
        });
    }

    const track = trackRef.value;
    const trackLength = track
        ? isHorizontal
            ? track.clientWidth
            : track.clientHeight
        : Math.max(0, clientSize - 12);

    const ratio = clientSize / scrollSize;
    const computedThumb = Math.max(
        MIN_THUMB_SIZE,
        Math.min(trackLength, Math.round(trackLength * ratio)),
    );
    const maxThumbOffset = Math.max(0, trackLength - computedThumb);

    thumbSizePx.value = computedThumb;
    thumbOffsetPx.value = Math.round(scrollProgress.value * maxThumbOffset);
}

function scheduleUpdate(): void {
    if (rafId !== null) {
        cancelAnimationFrame(rafId);
    }

    rafId = requestAnimationFrame(() => {
        rafId = null;
        updateMetrics();
    });
}

function handleScroll(): void {
    isScrolling.value = true;

    if (scrollIdleTimer !== null) {
        clearTimeout(scrollIdleTimer);
    }

    scrollIdleTimer = setTimeout(() => {
        isScrolling.value = false;
        scrollIdleTimer = null;
    }, 900);

    scheduleUpdate();
}

function handleWheel(event: WheelEvent): void {
    if (props.direction !== 'horizontal' || !isScrollable.value) {
        return;
    }

    const viewport = viewportRef.value;

    if (!viewport) {
        return;
    }

    if (Math.abs(event.deltaY) <= Math.abs(event.deltaX)) {
        return;
    }

    const maxScroll = viewport.scrollWidth - viewport.clientWidth;

    if (maxScroll <= 0) {
        return;
    }

    const nextLeft = Math.min(
        maxScroll,
        Math.max(0, viewport.scrollLeft + event.deltaY),
    );

    if (nextLeft !== viewport.scrollLeft) {
        viewport.scrollLeft = nextLeft;
        event.preventDefault();
    }
}

function handleTrackPointerDown(event: PointerEvent): void {
    const viewport = viewportRef.value;
    const track = trackRef.value;

    if (!viewport || !track) {
        return;
    }

    event.preventDefault();

    const isHorizontal = props.direction === 'horizontal';
    const rect = track.getBoundingClientRect();
    const clickPos = isHorizontal
        ? event.clientX - rect.left
        : event.clientY - rect.top;
    const trackLength = isHorizontal ? rect.width : rect.height;
    const maxThumbOffset = Math.max(1, trackLength - thumbSizePx.value);
    const targetThumbOffset = Math.min(
        maxThumbOffset,
        Math.max(0, clickPos - thumbSizePx.value / 2),
    );
    const ratio = targetThumbOffset / maxThumbOffset;
    const maxScroll = isHorizontal
        ? viewport.scrollWidth - viewport.clientWidth
        : viewport.scrollHeight - viewport.clientHeight;

    viewport.scrollTo({
        [isHorizontal ? 'left' : 'top']: ratio * maxScroll,
        behavior: 'smooth',
    });
}

function handleThumbPointerDown(event: PointerEvent): void {
    const viewport = viewportRef.value;

    if (!viewport) {
        return;
    }

    event.preventDefault();
    isDragging.value = true;

    const isHorizontal = props.direction === 'horizontal';
    dragStartPointer = isHorizontal ? event.clientX : event.clientY;
    dragStartScroll = isHorizontal ? viewport.scrollLeft : viewport.scrollTop;

    document.body.style.userSelect = 'none';
    window.addEventListener('pointermove', handlePointerMove);
    window.addEventListener('pointerup', handlePointerUp);
    window.addEventListener('pointercancel', handlePointerUp);
}

function handlePointerMove(event: PointerEvent): void {
    const viewport = viewportRef.value;
    const track = trackRef.value;

    if (!isDragging.value || !viewport || !track) {
        return;
    }

    const isHorizontal = props.direction === 'horizontal';
    const currentPointer = isHorizontal ? event.clientX : event.clientY;
    const deltaPointer = currentPointer - dragStartPointer;
    const trackLength = isHorizontal ? track.clientWidth : track.clientHeight;
    const maxThumbOffset = Math.max(1, trackLength - thumbSizePx.value);
    const maxScroll = isHorizontal
        ? viewport.scrollWidth - viewport.clientWidth
        : viewport.scrollHeight - viewport.clientHeight;

    const nextScroll = Math.min(
        maxScroll,
        Math.max(
            0,
            dragStartScroll + (deltaPointer / maxThumbOffset) * maxScroll,
        ),
    );

    if (isHorizontal) {
        viewport.scrollLeft = nextScroll;
    } else {
        viewport.scrollTop = nextScroll;
    }

    updateMetrics();
}

function handlePointerUp(): void {
    if (!isDragging.value) {
        return;
    }

    isDragging.value = false;
    document.body.style.userSelect = '';
    window.removeEventListener('pointermove', handlePointerMove);
    window.removeEventListener('pointerup', handlePointerUp);
    window.removeEventListener('pointercancel', handlePointerUp);
}

function scrollHorizontalBy(sign: -1 | 1): void {
    const viewport = viewportRef.value;

    if (!viewport) {
        return;
    }

    const step = Math.max(140, Math.round(viewport.clientWidth * 0.68));
    viewport.scrollBy({
        left: sign * step,
        behavior: 'smooth',
    });
}

function scrollToTop(smooth = true): void {
    viewportRef.value?.scrollTo({
        top: 0,
        left: 0,
        behavior: smooth ? 'smooth' : 'auto',
    });
}

function scrollToBottom(smooth = true): void {
    const viewport = viewportRef.value;

    if (!viewport) {
        return;
    }

    viewport.scrollTo({
        top: viewport.scrollHeight,
        behavior: smooth ? 'smooth' : 'auto',
    });
}

defineExpose({
    update: updateMetrics,
    scrollToTop,
    scrollToBottom,
    viewportRef,
});

onMounted(() => {
    void nextTick(() => {
        updateMetrics();

        if (typeof ResizeObserver !== 'undefined') {
            resizeObserver = new ResizeObserver(() => {
                scheduleUpdate();
            });

            if (viewportRef.value) {
                resizeObserver.observe(viewportRef.value);
            }

            if (contentRef.value) {
                resizeObserver.observe(contentRef.value);
            }
        }

        if (typeof MutationObserver !== 'undefined' && contentRef.value) {
            mutationObserver = new MutationObserver(() => {
                scheduleUpdate();
            });

            mutationObserver.observe(contentRef.value, {
                childList: true,
                subtree: true,
                attributes: true,
                attributeFilter: ['style', 'class'],
            });
        }
    });
});

onBeforeUnmount(() => {
    handlePointerUp();

    if (scrollIdleTimer !== null) {
        clearTimeout(scrollIdleTimer);
    }

    if (rafId !== null) {
        cancelAnimationFrame(rafId);
    }

    resizeObserver?.disconnect();
    mutationObserver?.disconnect();
});
</script>

<template>
    <div
        class="admin-scroller"
        :class="[
            `admin-scroller--${direction}`,
            `admin-scroller--${thumbSize}`,
            {
                'is-scrollable': isScrollable,
                'is-scrolling': isScrolling,
                'is-dragging': isDragging,
                'is-always-visible': alwaysVisible,
                'has-contain-overscroll': containOverscroll,
                'has-start-fade':
                    (direction === 'horizontal' || fadeEdges) && showStartFade,
                'has-end-fade':
                    (direction === 'horizontal' || fadeEdges) && showEndFade,
            },
        ]"
        :style="rootStyle"
    >
        <div
            ref="viewportRef"
            class="admin-scroller__viewport"
            @scroll.passive="handleScroll"
            @wheel="handleWheel"
        >
            <div
                ref="contentRef"
                class="admin-scroller__content"
                :class="contentClass"
            >
                <slot />
            </div>
        </div>

        <button
            v-if="direction === 'horizontal' && showStartFade"
            type="button"
            class="admin-scroller__nav admin-scroller__nav--start"
            aria-label="Scroll left"
            @click="scrollHorizontalBy(-1)"
        >
            <ChevronLeft :size="14" :stroke-width="2.1" aria-hidden="true" />
        </button>

        <button
            v-if="direction === 'horizontal' && showEndFade"
            type="button"
            class="admin-scroller__nav admin-scroller__nav--end"
            aria-label="Scroll right"
            @click="scrollHorizontalBy(1)"
        >
            <ChevronRight :size="14" :stroke-width="2.1" aria-hidden="true" />
        </button>

        <div
            v-if="direction === 'vertical' && fadeEdges && isScrollable"
            class="admin-scroller__fade admin-scroller__fade--start"
            aria-hidden="true"
        />
        <div
            v-if="direction === 'vertical' && fadeEdges && isScrollable"
            class="admin-scroller__fade admin-scroller__fade--end"
            aria-hidden="true"
        />

        <div
            v-if="direction === 'vertical' && isScrollable"
            ref="trackRef"
            class="admin-scroller__track"
            role="scrollbar"
            :aria-orientation="direction"
            :aria-valuenow="Math.round(scrollProgress * 100)"
            aria-valuemin="0"
            aria-valuemax="100"
            @pointerdown="handleTrackPointerDown"
        >
            <div
                class="admin-scroller__thumb"
                :style="thumbStyle"
                @pointerdown.stop="handleThumbPointerDown"
            />
        </div>
    </div>
</template>

<style scoped>
.admin-scroller {
    position: relative;
    display: flex;
    flex-direction: column;
    min-height: 0;
    min-width: 0;
    overflow: hidden;
}

.admin-scroller__viewport {
    flex: 1 1 auto;
    min-height: 0;
    min-width: 0;
    max-height: 100%;
    overscroll-behavior: auto;
    scrollbar-width: none !important;
    -ms-overflow-style: none;
}

.admin-scroller.has-contain-overscroll .admin-scroller__viewport {
    overscroll-behavior: contain;
}

@media (max-width: 1024px), (hover: none) and (pointer: coarse) {
    .admin-scroller.has-contain-overscroll .admin-scroller__viewport {
        overscroll-behavior-y: auto;
    }
}

.admin-scroller__viewport::-webkit-scrollbar {
    display: none !important;
    width: 0 !important;
    height: 0 !important;
}

.admin-scroller--vertical .admin-scroller__viewport {
    overflow-y: auto;
    overflow-x: hidden;
}

.admin-scroller--vertical.is-scrollable .admin-scroller__viewport {
    padding-right: 14px;
}

.admin-scroller--horizontal .admin-scroller__viewport {
    overflow-x: auto;
    overflow-y: hidden;
    -webkit-overflow-scrolling: touch;
    touch-action: pan-x pan-y;
}

.admin-scroller--horizontal.has-start-fade:not(.has-end-fade)
    .admin-scroller__viewport {
    -webkit-mask-image: linear-gradient(
        90deg,
        transparent 0,
        #000 28px,
        #000 100%
    );
    mask-image: linear-gradient(
        90deg,
        transparent 0,
        #000 28px,
        #000 100%
    );
}

.admin-scroller--horizontal.has-end-fade:not(.has-start-fade)
    .admin-scroller__viewport {
    -webkit-mask-image: linear-gradient(
        90deg,
        #000 0,
        #000 calc(100% - 28px),
        transparent 100%
    );
    mask-image: linear-gradient(
        90deg,
        #000 0,
        #000 calc(100% - 28px),
        transparent 100%
    );
}

.admin-scroller--horizontal.has-start-fade.has-end-fade
    .admin-scroller__viewport {
    -webkit-mask-image: linear-gradient(
        90deg,
        transparent 0,
        #000 28px,
        #000 calc(100% - 28px),
        transparent 100%
    );
    mask-image: linear-gradient(
        90deg,
        transparent 0,
        #000 28px,
        #000 calc(100% - 28px),
        transparent 100%
    );
}

/* Desktop floating horizontal arrow buttons (hidden on touch / phones) */
.admin-scroller__nav {
    position: absolute;
    top: 50%;
    transform: translateY(-50%);
    z-index: 5;
    width: 26px;
    height: 26px;
    padding: 0;
    border-radius: 999px;
    border: 1px solid var(--mc-line-strong, rgba(15, 23, 26, 0.14));
    background: var(--mc-surface, var(--surface-card, #ffffff));
    color: var(--mc-ink, var(--text-color, #11181c));
    box-shadow: 0 3px 10px -2px rgba(15, 23, 26, 0.18);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition:
        background-color 0.15s ease,
        border-color 0.15s ease,
        color 0.15s ease,
        transform 0.15s ease;
}

.admin-scroller__nav--start {
    left: 2px;
}

.admin-scroller__nav--end {
    right: 2px;
}

.admin-scroller__nav:hover {
    border-color: var(--mc-brand, var(--primary-color, #0b6e5c));
    color: var(--mc-brand, var(--primary-color, #0b6e5c));
    background: var(--mc-brand-soft, var(--surface-card, #e9f7f2));
}

.admin-scroller__nav:active {
    transform: translateY(-50%) scale(0.94);
}

@media (hover: none), (pointer: coarse), (max-width: 768px) {
    .admin-scroller__nav {
        display: none;
    }
}

.admin-scroller__content {
    min-width: 0;
}

.admin-scroller--horizontal .admin-scroller__content {
    width: max-content;
    min-width: 100%;
}

/* Minimal Floating Pill Track & Draggable Thumb (No permanent rail line) */
.admin-scroller__track {
    position: absolute;
    z-index: 4;
    border-radius: 999px;
    background: transparent;
    cursor: pointer;
    opacity: 0;
    transition:
        opacity 0.2s ease,
        background-color 0.2s ease,
        width 0.16s ease,
        height 0.16s ease;
}

.admin-scroller.is-always-visible .admin-scroller__track,
.admin-scroller:hover .admin-scroller__track,
.admin-scroller.is-scrolling .admin-scroller__track,
.admin-scroller.is-dragging .admin-scroller__track {
    opacity: 1;
}

.admin-scroller--vertical .admin-scroller__track {
    top: 4px;
    bottom: 4px;
    right: 2px;
    width: 5px;
}

.admin-scroller--vertical.admin-scroller--sm .admin-scroller__track {
    width: 4px;
}

.admin-scroller--vertical .admin-scroller__track:hover,
.admin-scroller--vertical.is-dragging .admin-scroller__track {
    width: 7px;
    background: var(--mc-scroll-track-hover, rgba(15, 23, 26, 0.035));
}

.admin-scroller--horizontal .admin-scroller__track {
    left: 4px;
    right: 4px;
    bottom: 2px;
    height: 5px;
}

.admin-scroller--horizontal.admin-scroller--sm .admin-scroller__track {
    height: 4px;
}

.admin-scroller--horizontal .admin-scroller__track:hover,
.admin-scroller--horizontal.is-dragging .admin-scroller__track {
    height: 7px;
    background: var(--mc-scroll-track-hover, rgba(15, 23, 26, 0.035));
}

.admin-scroller__thumb {
    position: absolute;
    border-radius: 999px;
    background: var(--mc-scroll-thumb, rgba(76, 91, 97, 0.24));
    cursor: grab;
    transition:
        background-color 0.16s ease,
        opacity 0.16s ease;
    will-change: transform;
}

.admin-scroller--vertical .admin-scroller__thumb {
    top: 0;
    left: 0;
    right: 0;
}

.admin-scroller--horizontal .admin-scroller__thumb {
    top: 0;
    bottom: 0;
    left: 0;
}

.admin-scroller:hover .admin-scroller__thumb {
    background: var(--mc-scroll-thumb-hover, rgba(11, 110, 92, 0.46));
}

.admin-scroller__track:hover .admin-scroller__thumb,
.admin-scroller.is-scrolling .admin-scroller__thumb,
.admin-scroller.is-dragging .admin-scroller__thumb {
    background: var(--mc-scroll-thumb-active, rgba(11, 110, 92, 0.72));
}

.admin-scroller.is-dragging .admin-scroller__thumb {
    cursor: grabbing;
}

/* Subtle Scroll Edge Fades */
.admin-scroller__fade {
    position: absolute;
    pointer-events: none;
    z-index: 3;
    opacity: 0;
    transition: opacity 0.2s ease;
}

.admin-scroller--vertical .admin-scroller__fade {
    left: 0;
    right: 12px;
    height: 18px;
}

.admin-scroller--vertical .admin-scroller__fade--start {
    top: 0;
    background: linear-gradient(
        180deg,
        color-mix(in srgb, var(--surface-card, #ffffff) 88%, transparent) 0%,
        transparent 100%
    );
}

.admin-scroller--vertical .admin-scroller__fade--end {
    bottom: 0;
    background: linear-gradient(
        0deg,
        color-mix(in srgb, var(--surface-card, #ffffff) 88%, transparent) 0%,
        transparent 100%
    );
}

.admin-scroller--horizontal .admin-scroller__fade {
    top: 0;
    bottom: 11px;
    width: 22px;
}

.admin-scroller--horizontal .admin-scroller__fade--start {
    left: 0;
    background: linear-gradient(
        90deg,
        color-mix(in srgb, var(--surface-card, #ffffff) 88%, transparent) 0%,
        transparent 100%
    );
}

.admin-scroller--horizontal .admin-scroller__fade--end {
    right: 0;
    background: linear-gradient(
        270deg,
        color-mix(in srgb, var(--surface-card, #ffffff) 88%, transparent) 0%,
        transparent 100%
    );
}

.admin-scroller.has-start-fade .admin-scroller__fade--start,
.admin-scroller.has-end-fade .admin-scroller__fade--end {
    opacity: 1;
}
</style>
