export interface VisualMapAxisBounds {
    min: number;
    max: number;
}

export interface VisualMapPiece {
    lt?: number;
    lte?: number;
    gt?: number;
    gte?: number;
    color: string;
}

export interface BuildLimitVisualMapPiecesInput {
    min: number | null;
    max: number | null;
    axisBounds?: VisualMapAxisBounds | null;
    seriesColor: string;
    alertColor: string;
}

/**
 * Builds ECharts piecewise visualMap intervals for line/area alert coloring.
 *
 * ECharts requires at least one finite closed interval so PiecewiseModel.getVisualMeta()
 * emits non-empty color stops; otherwise getVisualGradient() throws on single-sided limits.
 */
export function buildLimitVisualMapPieces({
    min,
    max,
    axisBounds,
    seriesColor,
    alertColor,
}: BuildLimitVisualMapPiecesInput): VisualMapPiece[] | null {
    if (min === null && max === null) {
        return null;
    }

    if (min !== null && max !== null) {
        if (min > max) {
            return null;
        }

        return [
            { lt: min, color: alertColor },
            { gte: min, lte: max, color: seriesColor },
            { gt: max, color: alertColor },
        ];
    }

    if (max !== null) {
        const axisMin = axisBounds?.min ?? max;
        const axisMax = axisBounds?.max ?? max;
        const span = Math.max(Math.abs(axisMax - axisMin), Math.abs(max), 1);
        const finiteLower = Math.min(axisMin, max) - span;

        return [
            { lt: finiteLower, color: seriesColor },
            { gte: finiteLower, lte: max, color: seriesColor },
            { gt: max, color: alertColor },
        ];
    }

    const lowerLimit = min as number;
    const axisMin = axisBounds?.min ?? lowerLimit;
    const axisMax = axisBounds?.max ?? lowerLimit;
    const span = Math.max(Math.abs(axisMax - axisMin), Math.abs(lowerLimit), 1);
    const finiteUpper = Math.max(axisMax, lowerLimit) + span;

    return [
        { lt: lowerLimit, color: alertColor },
        { gte: lowerLimit, lte: finiteUpper, color: seriesColor },
        { gt: finiteUpper, color: seriesColor },
    ];
}
