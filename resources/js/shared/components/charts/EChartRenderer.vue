<script setup lang="ts">
import * as echarts from 'echarts';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { computeAxisBounds, resolveAxisLabelDecimals } from './chartAxisBounds';
import { buildCategoryAxisModel, resolveFitBarsToAxis } from './chartBarLayout';
import { buildLimitVisualMapPieces } from './chartVisualMap';

export type ChartAxisPosition = 'left' | 'right' | 'right2';
export type ChartDensity = 'auto' | 'low' | 'medium' | 'high';
export type ChartSeriesType = 'line' | 'bar' | 'points' | 'area';

export interface ChartAxisConfig {
    min?: number | null;
    max?: number | null;
}

export interface ChartAxesConfig {
    left?: ChartAxisConfig | null;
    right?: ChartAxisConfig | null;
    right2?: ChartAxisConfig | null;
}

export interface ChartDisplayOptions {
    legend?: boolean;
    xDensity?: ChartDensity;
    yDensity?: ChartDensity;
    showXTime?: boolean;
    fitBarsToAxis?: boolean | null;
    title?: string;
}

export interface ChartSeries {
    parameter_id: number;
    label: string;
    system_name?: string | null;
    category?: string | null;
    tag?: string | null;
    chart_type: ChartSeriesType;
    color: string;
    stroke_width?: number;
    axis_position: ChartAxisPosition;
    min_val?: number | null;
    max_val?: number | null;
    parameter_min?: number | null;
    parameter_max?: number | null;
    show_limits?: boolean;
    smooth?: boolean;
    decimals?: number;
    unit?: string | null;
    show_points?: boolean;
    show_values?: boolean;
    data: Array<{ timestamp: string; formatted_time?: string; value: number }>;
}

const props = withDefaults(
    defineProps<{
        series: ChartSeries[];
        height?: number;
        axes?: ChartAxesConfig | null;
        display?: ChartDisplayOptions | null;
    }>(),
    { height: 340, axes: null, display: null },
);

const chartElement = ref<HTMLDivElement | null>(null);
let chart: echarts.ECharts | null = null;
let resizeObserver: ResizeObserver | null = null;
let themeObserver: MutationObserver | null = null;

function isDarkTheme(): boolean {
    if (typeof document === 'undefined') {
        return false;
    }

    return document.documentElement.classList.contains('dark');
}

function escapeHtml(text: string): string {
    return String(text).replace(
        /[&<>"']/g,
        (c) =>
            ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;',
            })[c] ?? c,
    );
}

function formatAxisDate(value: number | string, showTime = false): string {
    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return String(value);
    }

    const day = String(date.getDate()).padStart(2, '0');
    const month = String(date.getMonth() + 1).padStart(2, '0');

    if (!showTime) {
        return `${day}/${month}`;
    }

    const hours = String(date.getHours()).padStart(2, '0');
    const minutes = String(date.getMinutes()).padStart(2, '0');

    return `${day}/${month}\n${hours}:${minutes}`;
}

function formatTooltipDateTime(value: number | string): string {
    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return String(value);
    }

    const day = String(date.getDate()).padStart(2, '0');
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const year = date.getFullYear();
    const hours = String(date.getHours()).padStart(2, '0');
    const minutes = String(date.getMinutes()).padStart(2, '0');

    return `${day}/${month}/${year} ${hours}:${minutes}`;
}

function formatNumericValue(value: number, decimals?: number): string {
    if (!Number.isFinite(value)) {
        return '';
    }

    if (decimals !== undefined && Number.isFinite(decimals)) {
        return value.toLocaleString('pt-BR', {
            minimumFractionDigits: decimals,
            maximumFractionDigits: decimals,
        });
    }

    return value.toLocaleString('pt-BR', { maximumFractionDigits: 4 });
}

function toFiniteNumber(value: unknown): number | null {
    if (value === null || value === undefined || value === '') {
        return null;
    }

    const numeric = typeof value === 'number' ? value : Number(value);

    return Number.isFinite(numeric) ? numeric : null;
}

function normalizeAxis(position?: string | null): ChartAxisPosition {
    if (position === 'right' || position === 'right2') {
        return position;
    }

    return 'left';
}

function seriesDisplayName(s: ChartSeries): string {
    const categoryPart = s.category ? ` (${s.category})` : '';
    const base = `${s.label}${categoryPart}`;

    if (s.system_name) {
        return `${s.system_name} — ${base}`;
    }

    return base;
}

function effectiveLimitBounds(s: ChartSeries): {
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

function shouldShowLimits(s: ChartSeries): boolean {
    if (typeof s.show_limits === 'boolean') {
        return s.show_limits;
    }

    return (
        toFiniteNumber(s.min_val) !== null || toFiniteNumber(s.max_val) !== null
    );
}

function renderChart() {
    if (!chartElement.value) {
        return;
    }

    chart ??= echarts.init(chartElement.value);

    const dark = isDarkTheme();
    const inkColor = dark ? '#dce8f2' : '#273b4d';
    const mutedColor = dark ? '#9bb2c5' : '#4d6375';
    const gridColor = dark ? '#2d3f52' : '#e7edf2';
    const y3Color = dark ? '#d9b8f2' : '#624875';
    const alertRed = '#cf3443';

    const showLegend = props.display?.legend !== false;
    const xDensity: ChartDensity = props.display?.xDensity ?? 'high';
    const yDensity: ChartDensity = props.display?.yDensity ?? 'high';
    const showXTime = Boolean(props.display?.showXTime);

    const ySplitNumber =
        (
            { low: 2, medium: 4, high: 8, auto: 4 } as Record<
                ChartDensity,
                number
            >
        )[yDensity] ?? 8;
    const xSplitNumber =
        (
            { low: 4, medium: 7, high: 11, auto: 7 } as Record<
                ChartDensity,
                number
            >
        )[xDensity] ?? 11;

    const axisMap = new Map<ChartAxisPosition, number>();
    const axisBoundsMap = new Map<
        ChartAxisPosition,
        { min: number; max: number }
    >();
    const seriesByAxis = new Map<ChartAxisPosition, ChartSeries[]>();

    for (const s of props.series) {
        const key = normalizeAxis(s.axis_position);
        const group = seriesByAxis.get(key) ?? [];
        group.push(s);
        seriesByAxis.set(key, group);
    }

    const yAxis: echarts.YAXisComponentOption[] = [];
    const axisOrder: ChartAxisPosition[] = ['left', 'right', 'right2'];

    for (const key of axisOrder) {
        const group = seriesByAxis.get(key);

        if (!group || group.length === 0) {
            continue;
        }

        const axisIndex = yAxis.length;
        axisMap.set(key, axisIndex);
        const bounds = computeAxisBounds(group, props.axes?.[key]);
        axisBoundsMap.set(key, bounds);

        const units = Array.from(
            new Set(
                group.map((s) => s.unit).filter((u): u is string => Boolean(u)),
            ),
        );
        const axisCode = key === 'left' ? 'Y1' : key === 'right' ? 'Y2' : 'Y3';
        const axisName =
            units.length > 0 ? `${axisCode} · ${units.join(' / ')}` : axisCode;
        const axisTint = key === 'right2' ? y3Color : mutedColor;

        yAxis.push({
            type: 'value',
            position: key === 'left' ? 'left' : 'right',
            offset: key === 'right2' ? 74 : 0,
            min: bounds.min,
            max: bounds.max,
            splitNumber: ySplitNumber,
            name: axisName,
            nameLocation: 'middle',
            nameRotate: 90,
            nameGap: 50,
            nameTextStyle: {
                color: axisTint,
                fontSize: 11,
                fontWeight: 700,
            },
            axisLine: {
                show: key === 'right2',
                lineStyle: { color: dark ? '#4b5f73' : '#a8afbd' },
            },
            axisLabel: {
                color: axisTint,
                fontSize: 10,
                formatter: (value: number) =>
                    formatNumericValue(
                        value,
                        resolveAxisLabelDecimals(bounds, ySplitNumber),
                    ),
            },
            splitLine: {
                show: axisIndex === 0,
                lineStyle: { color: gridColor },
            },
        });
    }

    // V26 rule: count distinct series that have at least one visible control limit within their axis range.
    const seriesWithVisibleLimits = props.series.filter((s) => {
        if (!shouldShowLimits(s)) {
            return false;
        }

        const key = normalizeAxis(s.axis_position);
        const bounds = axisBoundsMap.get(key);
        const limits = effectiveLimitBounds(s);

        if (!bounds) {
            return limits.min !== null || limits.max !== null;
        }

        return [limits.min, limits.max].some(
            (v) => v !== null && v >= bounds.min && v <= bounds.max,
        );
    });
    const useRedReferenceLimits = seriesWithVisibleLimits.length <= 1;

    const visualMaps: echarts.VisualMapComponentOption[] = [];
    const hasRight = axisMap.has('right');
    const hasRight2 = axisMap.has('right2');
    const gridLeft = 72;
    const gridRight = hasRight2 ? 156 : hasRight ? 78 : 26;

    const useCategoryAxis = resolveFitBarsToAxis(
        props.series,
        props.display?.fitBarsToAxis,
    );
    const rawCategoryModel = useCategoryAxis
        ? buildCategoryAxisModel(props.series, xDensity)
        : null;
    const categoryModel =
        rawCategoryModel && rawCategoryModel.categories.length > 0
            ? rawCategoryModel
            : null;

    const renderedSeries = props.series.map((series, seriesIndex) => {
        const key = normalizeAxis(series.axis_position);
        const axisIndex = axisMap.get(key) ?? 0;
        const bounds = axisBoundsMap.get(key);
        const limits = effectiveLimitBounds(series);
        const showLimitsForSeries = shouldShowLimits(series);

        const isBar = series.chart_type === 'bar';
        const isPoints = series.chart_type === 'points';
        const isArea = series.chart_type === 'area';
        const isLine = !isBar && !isPoints;

        const limitColor = useRedReferenceLimits ? '#c83743' : series.color;
        const markLineData: Array<Record<string, unknown>> = [];

        if (showLimitsForSeries) {
            if (
                limits.min !== null &&
                (!bounds ||
                    (limits.min >= bounds.min && limits.min <= bounds.max))
            ) {
                const formattedMin = formatNumericValue(
                    limits.min,
                    series.decimals,
                );
                markLineData.push({
                    yAxis: limits.min,
                    name: 'Limite Mín.',
                    lineStyle: {
                        color: limitColor,
                        type: 'dashed',
                        width: 1.5,
                    },
                    label: {
                        formatter: useRedReferenceLimits
                            ? `Mín ${formattedMin}`
                            : `Mín (${series.label}): ${formattedMin}`,
                        position: 'insideStartTop',
                        color: limitColor,
                        fontSize: 10,
                        fontWeight: 700,
                    },
                });
            }

            if (
                limits.max !== null &&
                (!bounds ||
                    (limits.max >= bounds.min && limits.max <= bounds.max))
            ) {
                const formattedMax = formatNumericValue(
                    limits.max,
                    series.decimals,
                );
                markLineData.push({
                    yAxis: limits.max,
                    name: 'Limite Máx.',
                    lineStyle: {
                        color: limitColor,
                        type: 'dashed',
                        width: 1.5,
                    },
                    label: {
                        formatter: useRedReferenceLimits
                            ? `Máx ${formattedMax}`
                            : `Máx (${series.label}): ${formattedMax}`,
                        position: 'insideEndTop',
                        color: limitColor,
                        fontSize: 10,
                        fontWeight: 700,
                    },
                });
            }
        }

        // Exact curve clipping for line/area series outside registered control limits (V29 section 10).
        if (isLine && (limits.min !== null || limits.max !== null)) {
            const pieces = buildLimitVisualMapPieces({
                min: limits.min,
                max: limits.max,
                axisBounds: bounds,
                seriesColor: series.color,
                alertColor: alertRed,
            });

            if (pieces) {
                visualMaps.push({
                    type: 'piecewise',
                    show: false,
                    seriesIndex,
                    dimension: 1,
                    pieces,
                });
            }
        }

        const validPoints = series.data.filter(
            (point) =>
                point.value !== null &&
                point.value !== undefined &&
                Number.isFinite(Number(point.value)),
        );

        const dataPoints = categoryModel
            ? (() => {
                  const valuesByMs = new Map<number, number>();

                  for (const point of validPoints) {
                      const ms = new Date(point.timestamp).getTime();

                      if (Number.isFinite(ms)) {
                          valuesByMs.set(ms, Number(point.value));
                      }
                  }

                  return categoryModel.timestamps.map((ms, idx) => {
                      const val = valuesByMs.get(ms);

                      if (val === undefined) {
                          return null;
                      }

                      const categoryKey = categoryModel.categories[idx];
                      const isOutOfBounds =
                          (limits.min !== null && val < limits.min) ||
                          (limits.max !== null && val > limits.max);

                      if ((isBar || isPoints) && isOutOfBounds) {
                          return {
                              value: [categoryKey, val],
                              itemStyle: { color: alertRed },
                              ...(isPoints ? { symbolSize: 8 } : {}),
                          };
                      }

                      return [categoryKey, val];
                  });
              })()
            : validPoints.map((point) => {
                  const val = Number(point.value);
                  const isOutOfBounds =
                      (limits.min !== null && val < limits.min) ||
                      (limits.max !== null && val > limits.max);

                  if ((isBar || isPoints) && isOutOfBounds) {
                      return {
                          value: [point.timestamp, val],
                          itemStyle: { color: alertRed },
                          ...(isPoints ? { symbolSize: 8 } : {}),
                      };
                  }

                  return [point.timestamp, val];
              });

        const baseSeries: Record<string, unknown> = {
            name: seriesDisplayName(series),
            type: isBar ? 'bar' : isPoints ? 'scatter' : 'line',
            yAxisIndex: axisIndex,
            data: dataPoints,
            label: {
                show: Boolean(series.show_values),
                position: 'top',
                fontSize: 10,
                fontWeight: 600,
                color: dark ? '#d1e1ef' : '#344f62',
                formatter: (param: { value?: unknown }) => {
                    const raw = Array.isArray(param.value)
                        ? param.value[1]
                        : param.value;

                    return formatNumericValue(Number(raw), series.decimals);
                },
            },
            labelLayout: {
                hideOverlap: false,
                moveOverlap: 'shiftY',
            },
            itemStyle: { color: series.color },
            markLine:
                markLineData.length > 0
                    ? {
                          symbol: ['none', 'none'],
                          silent: true,
                          data: markLineData,
                      }
                    : undefined,
        };

        if (isLine) {
            baseSeries.showSymbol = series.show_points !== false;
            baseSeries.symbol = 'circle';
            baseSeries.symbolSize = 5;
            baseSeries.smooth = series.smooth !== false;
            baseSeries.smoothMonotone = 'x';
            baseSeries.connectNulls = Boolean(categoryModel);
            baseSeries.lineStyle = {
                width: series.stroke_width ?? 2.5,
            };

            if (isArea) {
                baseSeries.areaStyle = { opacity: 0.2, color: series.color };
            }
        } else if (isPoints) {
            baseSeries.symbol = 'circle';
            baseSeries.symbolSize = 7;
        } else if (isBar) {
            if (categoryModel) {
                baseSeries.barMaxWidth = 48;
                baseSeries.barCategoryGap = '35%';
            } else {
                baseSeries.barMaxWidth = 18;
            }
        }

        return baseSeries;
    });

    const hasTitle = Boolean(props.display?.title?.trim());

    const option: echarts.EChartsOption = {
        animation: false,
        backgroundColor: 'transparent',
        textStyle: {
            fontFamily: "Inter, 'Poppins', -apple-system, sans-serif",
            color: inkColor,
        },
        title: hasTitle
            ? {
                  text: props.display?.title,
                  left: 'center',
                  top: 4,
                  textStyle: {
                      fontSize: 13,
                      fontWeight: 600,
                      color: inkColor,
                  },
              }
            : undefined,
        tooltip: {
            trigger: 'axis',
            backgroundColor: dark ? '#1d2e40' : '#fffefa',
            borderColor: dark ? '#4d6780' : '#b6c9d5',
            borderWidth: 1,
            textStyle: {
                color: inkColor,
                fontSize: 11,
            },
            formatter: (params: unknown) => {
                const items = Array.isArray(params) ? params : [params];

                if (!items.length) {
                    return '';
                }

                const first = items[0] as {
                    axisValue?: number | string;
                    value?: unknown;
                };
                const rawTime = Array.isArray(first.value)
                    ? first.value[0]
                    : first.axisValue;
                const focusTime = new Date(
                    rawTime as string | number,
                ).getTime();
                const maxGapMs = 3 * 3600 * 1000;

                const header = `<div style="font-weight:700;color:${dark ? '#9bd3ff' : '#315c79'};padding-bottom:6px;margin-bottom:5px;border-bottom:1px solid ${gridColor};">${escapeHtml(formatTooltipDateTime(rawTime as string | number))}</div>`;

                const rows = props.series.map((s) => {
                    let bestPoint: { timestamp: string; value: number } | null =
                        null;
                    let bestGap = Number.POSITIVE_INFINITY;

                    for (const pt of s.data) {
                        const ptTime = new Date(pt.timestamp).getTime();
                        const gap = Math.abs(ptTime - focusTime);

                        if (gap < bestGap) {
                            bestGap = gap;
                            bestPoint = pt;
                        }
                    }

                    const matched = bestPoint !== null && bestGap <= maxGapMs;
                    const limits = effectiveLimitBounds(s);
                    const belowMin =
                        matched &&
                        limits.min !== null &&
                        bestPoint!.value < limits.min;
                    const aboveMax =
                        matched &&
                        limits.max !== null &&
                        bestPoint!.value > limits.max;
                    const deviationText = belowMin
                        ? 'Abaixo do mínimo'
                        : aboveMax
                          ? 'Acima do máximo'
                          : '';

                    const valText = matched
                        ? `${formatNumericValue(bestPoint!.value, s.decimals)}${s.unit ? ` ${s.unit}` : ''}`
                        : 'Sem registro próximo';
                    const timeLabel = matched
                        ? new Date(bestPoint!.timestamp).toLocaleTimeString(
                              'pt-BR',
                              { hour: '2-digit', minute: '2-digit' },
                          )
                        : '';
                    const catPart = s.category ? ` (${s.category})` : '';

                    return `<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:3px 0;">
                        <div style="display:flex;align-items:center;gap:6px;min-width:0;">
                            <span style="width:8px;height:8px;border-radius:50%;background:${escapeHtml(s.color)};display:inline-block;flex:none;"></span>
                            <div style="min-width:0;">
                                <div style="font-weight:600;">${escapeHtml(s.label)}${escapeHtml(catPart)}</div>
                                <div style="font-size:10px;color:${mutedColor};">${escapeHtml(s.system_name ?? '')}${timeLabel ? ` · ${timeLabel}` : ''}</div>
                            </div>
                        </div>
                        <div style="text-align:right;white-space:nowrap;">
                            <strong style="color:${belowMin || aboveMax ? alertRed : inkColor};">${escapeHtml(valText)}</strong>
                            ${deviationText ? `<div style="font-size:10px;font-weight:700;color:${alertRed};">${deviationText}</div>` : ''}
                        </div>
                    </div>`;
                });

                return header + rows.join('');
            },
        },
        legend: showLegend
            ? {
                  show: true,
                  type: 'scroll',
                  bottom: 2,
                  left: 12,
                  right: 12,
                  textStyle: {
                      color: dark ? '#c9dbea' : '#304c60',
                      fontSize: 11,
                  },
              }
            : { show: false },
        grid: {
            left: gridLeft,
            right: gridRight,
            top: hasTitle ? 42 : 20,
            bottom: showLegend ? (showXTime ? 76 : 64) : showXTime ? 46 : 34,
        },
        xAxis: categoryModel
            ? {
                  type: 'category',
                  data: categoryModel.categories,
                  boundaryGap: true,
                  axisLine: {
                      lineStyle: { color: dark ? '#4d657c' : '#bfccd6' },
                  },
                  axisLabel: {
                      color: mutedColor,
                      fontSize: 10,
                      interval: categoryModel.axisLabelInterval,
                      hideOverlap: true,
                      formatter: (value: string) =>
                          formatAxisDate(value, showXTime),
                  },
                  splitLine: {
                      show: true,
                      lineStyle: { color: dark ? '#223243' : '#f0f3f7' },
                  },
              }
            : {
                  type: 'time',
                  splitNumber: xSplitNumber,
                  axisLine: {
                      lineStyle: { color: dark ? '#4d657c' : '#bfccd6' },
                  },
                  axisLabel: {
                      color: mutedColor,
                      fontSize: 10,
                      formatter: (value: number) =>
                          formatAxisDate(value, showXTime),
                  },
                  splitLine: {
                      show: true,
                      lineStyle: { color: dark ? '#223243' : '#f0f3f7' },
                  },
              },
        yAxis:
            yAxis.length > 0
                ? yAxis
                : [
                      {
                          type: 'value',
                          min: 0,
                          splitLine: { lineStyle: { color: gridColor } },
                      },
                  ],
        visualMap: visualMaps.length > 0 ? visualMaps : undefined,
        series: renderedSeries as echarts.SeriesOption[],
    };

    chart.setOption(option, true);
}

watch(() => [props.series, props.axes, props.display], renderChart, {
    deep: true,
});

onMounted(() => {
    renderChart();
    resizeObserver = new ResizeObserver(() => chart?.resize());

    if (chartElement.value) {
        resizeObserver.observe(chartElement.value);
    }

    if (typeof MutationObserver !== 'undefined') {
        themeObserver = new MutationObserver(() => renderChart());
        themeObserver.observe(document.documentElement, {
            attributes: true,
            attributeFilter: ['class'],
        });
    }
});

onBeforeUnmount(() => {
    resizeObserver?.disconnect();
    themeObserver?.disconnect();
    chart?.dispose();
});
</script>

<template>
    <div ref="chartElement" class="w-full" :style="{ height: `${height}px` }" />
</template>
