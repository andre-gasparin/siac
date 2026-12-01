export interface ReportDockState {
    compact: boolean;
    past: boolean;
    reservedHeight: number;
    returnAt: number;
}

export interface ReportDockMetrics {
    distance: number;
    dockHeight: number;
    toolsHeight: number;
}

export function createReportDockState(): ReportDockState {
    return {
        compact: false,
        past: false,
        reservedHeight: 0,
        returnAt: 20,
    };
}

/**
 * Reserves the height lost when the sticky dock collapses automatically on
 * scroll, preventing layout shift and scroll-anchoring feedback loops.
 */
export function computeDockSpacerHeight(
    state: ReportDockState,
    currentDockHeight: number,
): number {
    if (!state.past) {
        return 0;
    }

    return Math.max(0, state.reservedHeight - Math.ceil(currentDockHeight));
}

/**
 * Advances the hysteretic dock state from viewport scroll and geometry metrics.
 */
export function stepReportDockState(
    state: ReportDockState,
    metrics: ReportDockMetrics,
): { state: ReportDockState; changed: boolean } {
    const dockHeight = Math.ceil(metrics.dockHeight);

    if (!state.past) {
        const delta = state.compact ? 0 : Math.ceil(metrics.toolsHeight) + 2;

        if (metrics.distance >= Math.max(40, delta + 20)) {
            return {
                state: {
                    compact: true,
                    past: true,
                    reservedHeight: dockHeight,
                    returnAt: Math.max(12, delta + 4),
                },
                changed: true,
            };
        }
    } else if (metrics.distance <= state.returnAt) {
        return {
            state: {
                ...state,
                compact: false,
                past: false,
            },
            changed: true,
        };
    }

    return { state, changed: false };
}
