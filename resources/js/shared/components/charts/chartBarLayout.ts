export interface BarLayoutSeriesInput {
    chart_type: string;
    data: Array<{ timestamp: string; value?: number }>;
}

export interface AdjustedBarLayout {
    barWidth: number;
    boundaryGap?: [string, string];
}

const HOUR_MS = 3_600_000;
const DAY_MS = 86_400_000;
const REFERENCE_PLOT_WIDTH = 720;
const MIN_BAR_WIDTH = 4;
const MAX_BAR_WIDTH = 42;
const COLLAPSED_BAR_WIDTH_PX = 4;

interface ParsedTimestamp {
    ms: number;
    dayKey: string;
    timeKey: string;
}

function clamp(value: number, min: number, max: number): number {
    return Math.min(max, Math.max(min, value));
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

function collectDayRepresentativeTimes(points: ParsedTimestamp[]): number[] {
    const byDay = new Map<string, number>();

    for (const point of points) {
        const current = byDay.get(point.dayKey);

        if (current === undefined || point.ms < current) {
            byDay.set(point.dayKey, point.ms);
        }
    }

    return Array.from(byDay.values()).sort((a, b) => a - b);
}

/**
 * Determines whether bar series should have "Ajustar ao eixo" enabled by default.
 * Activates automatically for duplicate timestamps, identical time-of-day across days,
 * or multi-day bar series whose minimum spacing collapses ECharts' automatic bar width.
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
    const hasBarSeries = series.some((s) => s.chart_type === 'bar');

    if (!hasBarSeries) {
        return false;
    }

    if (typeof explicitPreference === 'boolean') {
        return explicitPreference;
    }

    return shouldDefaultFitBarsToAxis(series);
}

export function computeAdjustedBarLayout(
    series: BarLayoutSeriesInput[],
    plotWidth: number,
): AdjustedBarLayout {
    const safePlotWidth = Math.max(
        Number.isFinite(plotWidth) ? plotWidth : REFERENCE_PLOT_WIDTH,
        120,
    );
    const barSeries = series.filter(
        (s) => s.chart_type === 'bar' && s.data.length > 0,
    );
    const barSeriesCount = Math.max(barSeries.length, 1);

    const allTimes: number[] = [];

    for (const item of series) {
        for (const pt of item.data) {
            const ms = new Date(pt.timestamp).getTime();

            if (Number.isFinite(ms)) {
                allTimes.push(ms);
            }
        }
    }

    const barPoints = barSeries
        .flatMap((s) => s.data.map((pt) => parseTimestamp(pt.timestamp)))
        .filter((pt): pt is ParsedTimestamp => pt !== null)
        .sort((a, b) => a.ms - b.ms);

    const globalMin = allTimes.length > 0 ? Math.min(...allTimes) : 0;
    const globalMax = allTimes.length > 0 ? Math.max(...allTimes) : 0;
    const totalSpan = globalMax - globalMin;

    const uniqueBarTimes = Array.from(new Set(barPoints.map((pt) => pt.ms)));

    if (totalSpan <= 0 || uniqueBarTimes.length <= 1) {
        const singleBarWidth = clamp(
            Math.round(Math.min(safePlotWidth * 0.12, 36) / barSeriesCount),
            8,
            36,
        );

        return {
            barWidth: singleBarWidth,
            boundaryGap: undefined,
        };
    }

    const positiveGaps = collectPositiveGaps(uniqueBarTimes).sort(
        (a, b) => a - b,
    );
    let slotMs = positiveGaps.length > 0 ? median(positiveGaps) : totalSpan;

    // When multiple points per day are tightly clustered around a single time-of-day,
    // use the day-level spacing so bars keep clean daily width.
    if (
        totalSpan >= 2 * DAY_MS &&
        computeMedianIntraDaySpan(barPoints) <= 2 * HOUR_MS
    ) {
        const dayTimes = collectDayRepresentativeTimes(barPoints);
        const dayGaps = collectPositiveGaps(dayTimes).sort((a, b) => a - b);

        if (dayGaps.length > 0) {
            slotMs = Math.max(slotMs, median(dayGaps));
        }
    }

    const slotPx = (slotMs / totalSpan) * safePlotWidth;
    const fillRatio = barSeriesCount === 1 ? 0.62 : 0.68;
    const gapFactor = barSeriesCount > 1 ? 0.15 : 0;
    const rawBarWidth =
        (slotPx * fillRatio) /
        (barSeriesCount + (barSeriesCount - 1) * gapFactor);
    const barWidth = clamp(
        Math.round(rawBarWidth),
        MIN_BAR_WIDTH,
        MAX_BAR_WIDTH,
    );

    const groupWidth =
        barWidth * barSeriesCount +
        (barSeriesCount - 1) * Math.max(barWidth * 0.15, 2);
    const padPct = clamp(
        Math.ceil(((groupWidth * 0.65) / safePlotWidth) * 100),
        3,
        10,
    );

    return {
        barWidth,
        boundaryGap: [`${padPct}%`, `${padPct}%`],
    };
}
