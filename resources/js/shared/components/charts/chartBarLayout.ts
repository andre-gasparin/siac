export interface BarLayoutSeriesInput {
    chart_type: string;
    data: Array<{ timestamp: string; value?: number | null }>;
}

export type CategoryAxisDensity = 'auto' | 'low' | 'medium' | 'high';

export interface CategoryAxisModel {
    categories: string[];
    timestamps: number[];
    axisLabelInterval: number | 'auto';
}

const HOUR_MS = 3_600_000;
const DAY_MS = 86_400_000;
const REFERENCE_PLOT_WIDTH = 720;
const COLLAPSED_BAR_WIDTH_PX = 4;

interface ParsedTimestamp {
    ms: number;
    dayKey: string;
    timeKey: string;
}

function median(sortedValues: number[]): number {
    if (sortedValues.length === 0) {
        return 0;
    }

    const middle = Math.floor(sortedValues.length / 2);

    if (sortedValues.length % 2 === 1) {
        return sortedValues[middle];
    }

    return (sortedValues[middle - 1] + sortedValues[middle]) / 2;
}

function hasNumericValue(value: unknown): boolean {
    if (value === null || value === undefined || value === '') {
        return false;
    }

    return Number.isFinite(Number(value));
}

function parseTimestamp(raw: string): ParsedTimestamp | null {
    const date = new Date(raw);
    const ms = date.getTime();

    if (!Number.isFinite(ms)) {
        return null;
    }

    const dayKey = `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
    const timeKey = `${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;

    return { ms, dayKey, timeKey };
}

function collectPositiveGaps(sortedUniqueMs: number[]): number[] {
    const gaps: number[] = [];

    for (let i = 1; i < sortedUniqueMs.length; i += 1) {
        const gap = sortedUniqueMs[i] - sortedUniqueMs[i - 1];

        if (gap > 0) {
            gaps.push(gap);
        }
    }

    return gaps;
}

function computeMedianIntraDaySpan(points: ParsedTimestamp[]): number {
    const byDay = new Map<string, { min: number; max: number }>();

    for (const point of points) {
        const current = byDay.get(point.dayKey);

        if (!current) {
            byDay.set(point.dayKey, { min: point.ms, max: point.ms });
        } else {
            if (point.ms < current.min) {
                current.min = point.ms;
            }

            if (point.ms > current.max) {
                current.max = point.ms;
            }
        }
    }

    const spans = Array.from(byDay.values())
        .map((entry) => entry.max - entry.min)
        .sort((a, b) => a - b);

    return median(spans);
}

/**
 * Determines whether "Ajustar ao eixo" (category xAxis) should be enabled by default.
 * Activates automatically for bar series with duplicate timestamps, identical HH:mm
 * across multiple days, or multi-day clustered timestamps that collapse time-axis bars.
 */
export function shouldDefaultFitBarsToAxis(
    series: BarLayoutSeriesInput[],
): boolean {
    const barSeries = series.filter(
        (s) => s.chart_type === 'bar' && s.data.length > 0,
    );

    if (barSeries.length === 0) {
        return false;
    }

    const combinedPoints: ParsedTimestamp[] = [];

    for (const item of barSeries) {
        const parsed = item.data
            .filter((pt) => pt.value === undefined || hasNumericValue(pt.value))
            .map((pt) => parseTimestamp(pt.timestamp))
            .filter((pt): pt is ParsedTimestamp => pt !== null)
            .sort((a, b) => a.ms - b.ms);

        if (parsed.length === 0) {
            continue;
        }

        combinedPoints.push(...parsed);

        // 1. Duplicate timestamps within the same bar series (0 ms gap)
        for (let i = 1; i < parsed.length; i += 1) {
            if (parsed[i].ms === parsed[i - 1].ms) {
                return true;
            }
        }

        // 2. Identical HH:mm across 2+ distinct calendar days
        const distinctDays = new Set(parsed.map((pt) => pt.dayKey));
        const distinctTimes = new Set(parsed.map((pt) => pt.timeKey));

        if (distinctDays.size >= 2 && distinctTimes.size === 1) {
            return true;
        }

        // 3. Multi-day series with clustered readings that collapse bar width
        const totalSpan = parsed[parsed.length - 1].ms - parsed[0].ms;

        if (totalSpan >= 2 * DAY_MS && distinctDays.size >= 2) {
            const uniqueMs = Array.from(new Set(parsed.map((pt) => pt.ms)));
            const positiveGaps = collectPositiveGaps(uniqueMs).sort(
                (a, b) => a - b,
            );

            if (positiveGaps.length >= 2) {
                const minGap = positiveGaps[0];
                const medianGap = median(positiveGaps);
                const projectedMinPx =
                    (minGap / totalSpan) * REFERENCE_PLOT_WIDTH;

                if (
                    projectedMinPx < COLLAPSED_BAR_WIDTH_PX &&
                    (medianGap >= 12 * HOUR_MS ||
                        computeMedianIntraDaySpan(parsed) <= 2 * HOUR_MS)
                ) {
                    return true;
                }
            }
        }
    }

    if (combinedPoints.length >= 2) {
        const combinedDays = new Set(combinedPoints.map((pt) => pt.dayKey));
        const combinedTimes = new Set(combinedPoints.map((pt) => pt.timeKey));

        if (combinedDays.size >= 2 && combinedTimes.size === 1) {
            return true;
        }
    }

    return false;
}

export function resolveFitBarsToAxis(
    series: BarLayoutSeriesInput[],
    explicitPreference?: boolean | null,
): boolean {
    if (series.length === 0) {
        return false;
    }

    if (typeof explicitPreference === 'boolean') {
        return explicitPreference;
    }

    return shouldDefaultFitBarsToAxis(series);
}

/**
 * Builds a unified chronological category xAxis model from all series timestamps.
 * Each unique timestamp becomes one category slot (no intermediate empty hour ticks).
 */
export function buildCategoryAxisModel(
    series: BarLayoutSeriesInput[],
    xDensity: CategoryAxisDensity = 'high',
): CategoryAxisModel {
    const uniqueMs = new Set<number>();

    for (const item of series) {
        for (const pt of item.data) {
            if (pt.value !== undefined && !hasNumericValue(pt.value)) {
                continue;
            }

            const ms = new Date(pt.timestamp).getTime();

            if (Number.isFinite(ms)) {
                uniqueMs.add(ms);
            }
        }
    }

    const timestamps = Array.from(uniqueMs).sort((a, b) => a - b);
    const categories = timestamps.map((ms) => new Date(ms).toISOString());

    let axisLabelInterval: number | 'auto' = 'auto';

    if (xDensity !== 'auto' && categories.length > 0) {
        const targetLabels: Record<
            Exclude<CategoryAxisDensity, 'auto'>,
            number
        > = {
            low: 4,
            medium: 7,
            high: 16,
        };
        const target = targetLabels[xDensity] ?? 16;

        axisLabelInterval =
            categories.length <= target
                ? 0
                : Math.max(0, Math.ceil(categories.length / target) - 1);
    }

    return {
        categories,
        timestamps,
        axisLabelInterval,
    };
}
