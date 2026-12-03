import { nextTick, ref } from 'vue';

export function useSplitViewScroll(breakpoint = 1080) {
    const listPaneRef = ref<HTMLElement | null>(null);
    const detailPaneRef = ref<HTMLElement | null>(null);

    function scrollToDetailsOnMobile(): void {
        if (typeof window === 'undefined' || window.innerWidth > breakpoint) {
            return;
        }

        nextTick(() => {
            detailPaneRef.value?.scrollIntoView({
                behavior: 'smooth',
                block: 'start',
            });
        });
    }

    function scrollToListOnMobile(): void {
        if (typeof window === 'undefined') {
            return;
        }

        listPaneRef.value?.scrollIntoView({
            behavior: 'smooth',
            block: 'start',
        });
    }

    return {
        listPaneRef,
        detailPaneRef,
        scrollToDetailsOnMobile,
        scrollToListOnMobile,
    };
}
