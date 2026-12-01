import { nextTick, onMounted, onUnmounted, ref } from 'vue';
import type { Ref } from 'vue';
import {
    computeDockSpacerHeight,
    createReportDockState,
    stepReportDockState,
} from '@/features/reports/composables/reportDockState';

interface UseReportDockOptions {
    anchorRef: Ref<HTMLElement | null>;
    dockRef: Ref<HTMLElement | null>;
    getToolsContentEl: () => HTMLElement | null;
    onStateChange?: () => void;
}

/**
 * Manages the sticky report dock (header + tools) with hysteretic automatic
 * collapse on scroll down and automatic expansion when returning to the top.
 */
export function useReportDock(options: UseReportDockOptions) {
    const dockState = ref(createReportDockState());
    const toolsCollapsed = ref(false);
    const dockSpacerHeight = ref(0);
    const toolbarHeight = ref(160);

    let scheduledFrame: number | null = null;
    let resizeObserver: ResizeObserver | null = null;

    function syncDockGeometry(): void {
        const dockEl = options.dockRef.value;

        if (!dockEl) {
            return;
        }

        const height = Math.ceil(dockEl.getBoundingClientRect().height);
        dockSpacerHeight.value = computeDockSpacerHeight(
            dockState.value,
            height,
        );

        if (toolbarHeight.value !== height) {
            toolbarHeight.value = height;
        }
    }

    function updateDock(): void {
        scheduledFrame = null;

        const anchorEl = options.anchorRef.value;
        const dockEl = options.dockRef.value;

        if (!anchorEl || !dockEl) {
            return;
        }

        const toolsEl = options.getToolsContentEl();
        const distance = -anchorEl.getBoundingClientRect().top;
        const dockHeight = dockEl.getBoundingClientRect().height;
        const toolsHeight = toolsEl
            ? toolsEl.getBoundingClientRect().height
            : 0;

        const result = stepReportDockState(dockState.value, {
            distance,
            dockHeight,
            toolsHeight,
        });

        if (result.changed) {
            dockState.value = result.state;
            toolsCollapsed.value = result.state.compact;
            options.onStateChange?.();
            nextTick(syncDockGeometry);

            return;
        }

        syncDockGeometry();
    }

    function scheduleDock(): void {
        if (scheduledFrame !== null) {
            return;
        }

        scheduledFrame = window.requestAnimationFrame(updateDock);
    }

    function setToolsCollapsed(nextCollapsed: boolean): void {
        dockState.value = {
            ...dockState.value,
            compact: nextCollapsed,
        };
        toolsCollapsed.value = nextCollapsed;
        options.onStateChange?.();
        nextTick(syncDockGeometry);
    }

    onMounted(() => {
        window.addEventListener('scroll', scheduleDock, { passive: true });
        window.addEventListener('resize', scheduleDock);

        if (typeof ResizeObserver !== 'undefined') {
            resizeObserver = new ResizeObserver(scheduleDock);

            if (options.dockRef.value) {
                resizeObserver.observe(options.dockRef.value);
            }

            const toolsEl = options.getToolsContentEl();

            if (toolsEl) {
                resizeObserver.observe(toolsEl);
            }
        }

        syncDockGeometry();
        scheduleDock();
    });

    onUnmounted(() => {
        window.removeEventListener('scroll', scheduleDock);
        window.removeEventListener('resize', scheduleDock);

        if (scheduledFrame !== null) {
            window.cancelAnimationFrame(scheduledFrame);
            scheduledFrame = null;
        }

        resizeObserver?.disconnect();
        resizeObserver = null;
    });

    return {
        toolsCollapsed,
        dockSpacerHeight,
        toolbarHeight,
        setToolsCollapsed,
        syncDockGeometry,
    };
}
