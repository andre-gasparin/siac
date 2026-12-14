export interface AxisBoundSeriesInput {
    chart_type: string;
    min_val?: number | null;
    max_val?: number | null;
    parameter_min?: number | null;
    parameter_max?: number | null;
    show_limits?: boolean;
    data: Array<{ value: number }>;
}

export interface AxisBoundConfigInput {
    min?: number | null;
    max?: number | null;
}

export interface AxisBoundsResult {
    min: number;
    max: number;
}

function toFiniteNumber(value: unknown): number | null {
    if (value === null || value === undefined || value === '') {
        return null;
    }

    const numeric = typeof value === 'number' ? value : Number(value);

    return Number.isFinite(numeric) ? numeric : null;
}

function effectiveLimitBounds(s: AxisBoundSeriesInput): {
    min: number | null;
    max: number | null;
} {
    const paramMin = toFiniteNumber(s.parameter_min);
    const paramMax = toFiniteNumber(s.parameter_max);
    const minVal = toFiniteNumber(s.min_val);
    const maxVal = toFiniteNumber(s.max_val);

    return {
        min: paramMin ?? minVal,
        max: paramMax ?? maxVal,
    };
}

function shouldShowLimits(s: AxisBoundSeriesInput): boolean {
    if (typeof s.show_limits === 'boolean') {
        return s.show_limits;
    }

    return (
        toFiniteNumber(s.min_val) !== null || toFiniteNumber(s.max_val) !== null
    );
}

export function computeAxisBounds(
    axisSeries: AxisBoundSeriesInput[],
    axisConfig?: AxisBoundConfigInput | null,
): AxisBoundsResult {
    const explicitMin = toFiniteNumber(axisConfig?.min);
    const explicitMax = toFiniteNumber(axisConfig?.max);
    const hasInvalidRange =
        explicitMin !== null &&
        explicitMax !== null &&
        explicitMin >= explicitMax;

    const allValues = axisSeries.flatMap((s) =>
        s.data.map((d) => d.value).filter((v) => Number.isFinite(v)),
    );
    const visibleLimits = axisSeries.flatMap((s) => {
        if (!shouldShowLimits(s)) {
            return [];
        }

        const limits = effectiveLimitBounds(s);

        return [limits.min, limits.max].filter((v): v is number => v !== null);
    });

    const hasBar = axisSeries.some((s) => s.chart_type === 'bar');
    const candidates = [...allValues, ...visibleLimits];

    if (hasBar) {
        candidates.push(0);
    }

    let lo = candidates.length > 0 ? Math.min(...candidates) : 0;
    let hi = candidates.length > 0 ? Math.max(...candidates) : 1;

    if (!Number.isFinite(lo) || !Number.isFinite(hi)) {
        lo = 0;
        hi = 1;
    }

    const span = Math.max(hi - lo, Math.abs(hi) * 0.1, 0.1);

    if (!hasBar) {
        lo -= span * 0.13;
    }

    hi += span * 0.13;

    let preserveExplicitMin = false;
    let preserveExplicitMax = false;

    if (!hasInvalidRange) {
        if (explicitMin !== null) {
            lo = explicitMin;
            preserveExplicitMin = true;
        }

        if (explicitMax !== null) {
            hi = explicitMax;
            preserveExplicitMax = true;
        }
    }

    if (hi <= lo) {
        hi = lo + 1;
        preserveExplicitMax = false;
    }

    const effectiveSpan = hi - lo;
    const autoPrecision =
        effectiveSpan >= 1
            ? 2
            : effectiveSpan > 0
              ? Math.min(
                    10,
                    Math.max(4, Math.ceil(-Math.log10(effectiveSpan)) + 2),
                )
              : 4;

    return {
        min: preserveExplicitMin ? lo : Number(lo.toFixed(autoPrecision)),
        max: preserveExplicitMax ? hi : Number(hi.toFixed(autoPrecision)),
    };
}

export function resolveAxisLabelDecimals(
    bounds: AxisBoundsResult,
    splitNumber: number,
): number {
    const span = Math.abs(bounds.max - bounds.min);
    const base = bounds.max > 50 && span >= 5 ? 0 : bounds.max < 1 ? 3 : 2;

    if (span <= 0) {
        return base;
    }

    const step = span / Math.max(splitNumber, 1);

    if (step >= 1) {
        return base;
    }

    const stepDecimals = Math.min(8, Math.max(0, Math.ceil(-Math.log10(step))));

    return Math.max(base, stepDecimals);
}
