import type {
    ReportChartAxesConfig,
    ReportChartAxisConfig,
    ReportChartSeriesConfig,
    ReportParameter,
} from '@/features/reports/types';
import type {
    ChartAxisPosition,
    ChartDensity,
    ChartSeries,
} from '@/shared/components/charts/EChartRenderer.vue';

export const CHART_PALETTE = [
    '#2672ab',
    '#d88b27',
    '#32a182',
    '#976fba',
    '#d36b75',
    '#536bb8',
    '#596f7d',
    '#d35497',
] as const;

export const MAX_SERIES = 6;
export const QUICK_PERIOD_DAYS = [1, 7, 10, 15, 20, 30, 60] as const;

export interface EditableSeries extends ReportChartSeriesConfig {
    system_name: string;
    category: string | null;
    unit: string | null;
    tag: string | null;
    decimals: number;
    parameter_min: number | null;
    parameter_max: number | null;
    smooth: boolean;
}

export interface EditableAxesState {
    left: ReportChartAxisConfig;
    right: ReportChartAxisConfig;
    right2: ReportChartAxisConfig;
}

export type ParsedAxisBound =
    | { status: 'empty'; value: null }
    | { status: 'incomplete'; value: null }
    | { status: 'valid'; value: number }
    | { status: 'invalid'; value: null };

export function normalizeNullableNumber(value: unknown): number | null {
    if (value === null || value === undefined || value === '') {
        return null;
    }

    if (typeof value === 'string') {
        const trimmed = value.trim();

        if (trimmed === '') {
            return null;
        }

        const numeric = Number(trimmed.replace(',', '.'));

        return Number.isFinite(numeric)
            ? Object.is(numeric, -0)
                ? 0
                : numeric
            : null;
    }

    const numeric = typeof value === 'number' ? value : Number(value);

    return Number.isFinite(numeric)
        ? Object.is(numeric, -0)
            ? 0
            : numeric
        : null;
}

export function parseAxisBoundInput(
    rawValue: string,
    options: { finalize?: boolean } = {},
): ParsedAxisBound {
    const trimmed = rawValue.trim();

    if (trimmed === '') {
        return { status: 'empty', value: null };
    }

    if (options.finalize && /^[+-]?\d+[.,]$/.test(trimmed)) {
        const numeric = Number(trimmed.slice(0, -1));

        if (Number.isFinite(numeric)) {
            return {
                status: 'valid',
                value: Object.is(numeric, -0) ? 0 : numeric,
            };
        }
    }

    if (/^[+-]?$/.test(trimmed) || /^[+-]?\d*[.,]$/.test(trimmed)) {
        return { status: 'incomplete', value: null };
    }

    if (!/^[+-]?(?:\d+(?:[.,]\d+)?|[.,]\d+)$/.test(trimmed)) {
        return { status: 'invalid', value: null };
    }

    const numeric = Number(trimmed.replace(',', '.'));

    if (!Number.isFinite(numeric)) {
        return { status: 'invalid', value: null };
    }

    return {
        status: 'valid',
        value: Object.is(numeric, -0) ? 0 : numeric,
    };
}

export function formatAxisBoundInput(value: number | null | undefined): string {
    if (value === null || value === undefined || !Number.isFinite(value)) {
        return '';
    }

    const normalized = Object.is(value, -0) ? 0 : value;

    return normalized.toLocaleString('pt-BR', {
        useGrouping: false,
        maximumFractionDigits: 10,
    });
}

export function normalizeAxisPosition(
    value?: string | null,
): ChartAxisPosition {
    if (value === 'right' || value === 'right2') {
        return value;
    }

    return 'left';
}

export function normalizeDensity(value?: string | null): ChartDensity {
    if (
        value === 'auto' ||
        value === 'low' ||
        value === 'medium' ||
        value === 'high'
    ) {
        return value;
    }

    return 'high';
}

export function formatNumeric(value: number, decimals = 2): string {
    return Number(value).toLocaleString('pt-BR', {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals,
    });
}

export function formatPtBrDate(isoDate: string): string {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(isoDate)) {
        return isoDate;
    }

    const [y, m, d] = isoDate.split('-');

    return `${d}/${m}/${y}`;
}

export function formatPtBrDateTime(isoTimestamp?: string | null): string {
    if (!isoTimestamp) {
        return 'Não registrado';
    }

    const date = new Date(isoTimestamp);

    if (Number.isNaN(date.getTime())) {
        return 'Não registrado';
    }

    return date.toLocaleString('pt-BR', {
        dateStyle: 'short',
        timeStyle: 'short',
    });
}

export function shiftIsoDate(isoDate: string, deltaDays: number): string {
    const base = new Date(`${isoDate}T12:00:00`);

    if (Number.isNaN(base.getTime())) {
        return isoDate;
    }

    base.setDate(base.getDate() + deltaDays);

    const y = base.getFullYear();
    const m = String(base.getMonth() + 1).padStart(2, '0');
    const d = String(base.getDate()).padStart(2, '0');

    return `${y}-${m}-${d}`;
}

export function diffDaysInclusive(startDate: string, endDate: string): number {
    if (!startDate || !endDate) {
        return 0;
    }

    const start = new Date(`${startDate}T12:00:00`);
    const end = new Date(`${endDate}T12:00:00`);

    if (Number.isNaN(start.getTime()) || Number.isNaN(end.getTime())) {
        return 0;
    }

    return Math.round((end.getTime() - start.getTime()) / 86400000) + 1;
}

export function formatChartPeriodLabel(
    startDate: string,
    endDate: string,
): string {
    const days = diffDaysInclusive(startDate, endDate);

    if (days < 1) {
        return '';
    }

    return `${days} ${days === 1 ? 'dia' : 'dias'}`;
}

export function isChartPeriodUpToDate(
    endDate: string,
    reportDateReference = '',
): boolean {
    if (!reportDateReference) {
        return true;
    }

    return Boolean(endDate) && endDate === reportDateReference;
}

export function buildAutoTitle(series: EditableSeries[]): string {
    if (series.length === 0) {
        return 'Selecione os parâmetros para montar o gráfico';
    }

    const entries = series.map((item) => {
        const system = item.system_name || 'Sistema';
        const catPart = item.category ? ` (${item.category})` : '';
        const label = `${item.label.trim()}${catPart}`;

        return {
            system,
            label,
            normalizedLabel: label.toLocaleLowerCase('pt-BR'),
        };
    });

    const uniqueNormalizedLabels = new Set(
        entries.map((entry) => entry.normalizedLabel),
    );
    const uniqueSystems = new Set(entries.map((entry) => entry.system));

    if (
        entries.length >= 2 &&
        uniqueNormalizedLabels.size === 1 &&
        uniqueSystems.size === entries.length
    ) {
        return `${entries.map((entry) => entry.system).join(' x ')} – ${entries[0].label}`;
    }

    const groups: Array<{ system: string; parts: string[] }> = [];

    for (const entry of entries) {
        const existing = groups.find((g) => g.system === entry.system);

        if (existing) {
            existing.parts.push(entry.label);
        } else {
            groups.push({ system: entry.system, parts: [entry.label] });
        }
    }

    return groups
        .map((g) => `${g.system} — ${g.parts.join(' + ')}`)
        .join(' | ');
}

export function pickNextColor(existingColors: string[], index: number): string {
    const used = new Set(existingColors.map((c) => c.toLowerCase()));

    return (
        CHART_PALETTE.find((c) => !used.has(c.toLowerCase())) ??
        CHART_PALETTE[index % CHART_PALETTE.length]
    );
}

export function createDefaultSeries(
    parameter: ReportParameter,
    index: number,
    existingColors: string[],
): EditableSeries {
    const paramMin = normalizeNullableNumber(parameter.alert_1_min);
    const paramMax = normalizeNullableNumber(parameter.alert_1_max);
    const hasLimits = paramMin !== null || paramMax !== null;

    return {
        parameter_id: parameter.id,
        label: parameter.name,
        system_name: parameter.system_name ?? 'Sistema',
        category: parameter.category ?? null,
        unit: parameter.unit ?? null,
        tag: parameter.tag ?? null,
        decimals: parameter.decimals ?? 2,
        chart_type: 'line',
        color: pickNextColor(existingColors, index),
        stroke_width: 2,
        axis_position: 'left',
        smooth: true,
        min_val: null,
        max_val: null,
        parameter_min: paramMin,
        parameter_max: paramMax,
        show_limits: index === 0 && hasLimits,
        show_points: true,
        show_values: false,
    };
}

export function buildFavoriteSettingsKey(params: {
    series: EditableSeries[];
    manualTitle: boolean;
    title: string;
    axes: EditableAxesState;
    legend: boolean;
    xDensity: ChartDensity;
    yDensity: ChartDensity;
    showXTime: boolean;
    fitBarsToAxis?: boolean | null;
}): string {
    return JSON.stringify({
        series: params.series.map((s) => ({
            parameter_id: s.parameter_id,
            axis_position: normalizeAxisPosition(s.axis_position),
            chart_type: s.chart_type,
            color: s.color.toLowerCase(),
            show_limits: Boolean(s.show_limits),
            smooth: s.smooth !== false,
            show_points: s.show_points !== false,
            show_values: Boolean(s.show_values),
        })),
        manualTitle: params.manualTitle,
        title: params.manualTitle ? params.title : '',
        axes: {
            left: {
                min: normalizeNullableNumber(params.axes.left.min),
                max: normalizeNullableNumber(params.axes.left.max),
            },
            right: {
                min: normalizeNullableNumber(params.axes.right.min),
                max: normalizeNullableNumber(params.axes.right.max),
            },
            right2: {
                min: normalizeNullableNumber(params.axes.right2.min),
                max: normalizeNullableNumber(params.axes.right2.max),
            },
        },
        legend: params.legend,
        xDensity: params.xDensity,
        yDensity: params.yDensity,
        showXTime: params.showXTime,
        fitBarsToAxis:
            typeof params.fitBarsToAxis === 'boolean'
                ? params.fitBarsToAxis
                : null,
    });
}

export function serializeAxesConfig(
    series: EditableSeries[],
    axes: EditableAxesState,
): ReportChartAxesConfig {
    const hasLeft = series.some(
        (s) => normalizeAxisPosition(s.axis_position) === 'left',
    );
    const hasRight = series.some((s) => s.axis_position === 'right');
    const hasRight2 = series.some((s) => s.axis_position === 'right2');

    return {
        left: {
            min: hasLeft ? normalizeNullableNumber(axes.left.min) : null,
            max: hasLeft ? normalizeNullableNumber(axes.left.max) : null,
        },
        right: {
            min: hasRight ? normalizeNullableNumber(axes.right.min) : null,
            max: hasRight ? normalizeNullableNumber(axes.right.max) : null,
        },
        right2: {
            min: hasRight2 ? normalizeNullableNumber(axes.right2.min) : null,
            max: hasRight2 ? normalizeNullableNumber(axes.right2.max) : null,
        },
    };
}

export interface ChartWarningResult {
    messages: string[];
    isInfoOnly: boolean;
    hasLeftClipping: boolean;
    hasInvalidAxisRange: boolean;
}

export function computeChartWarnings(params: {
    series: EditableSeries[];
    previewSeries: ChartSeries[];
    axes: EditableAxesState;
    periodDays: number;
}): ChartWarningResult {
    const messages: string[] = [];
    let hasLeftClipping = false;
    let hasInvalidAxisRange = false;

    const sides: Array<{ key: ChartAxisPosition; label: string }> = [
        { key: 'left', label: 'Y1 (esquerdo)' },
        { key: 'right', label: 'Y2 (direito)' },
        { key: 'right2', label: 'Y3 (direito externo)' },
    ];

    for (const side of sides) {
        const sideSeries = params.series.filter(
            (s) => normalizeAxisPosition(s.axis_position) === side.key,
        );

        if (sideSeries.length === 0) {
            continue;
        }

        const units = Array.from(
            new Set(
                sideSeries
                    .map((s) => s.unit)
                    .filter((u): u is string => Boolean(u)),
            ),
        );

        if (units.length > 1) {
            messages.push(
                `${side.label} reúne unidades diferentes (${units.join(', ')}). Verifique a interpretação da escala.`,
            );
        }

        const min = normalizeNullableNumber(params.axes[side.key]?.min);
        const max = normalizeNullableNumber(params.axes[side.key]?.max);

        if (min !== null && max !== null && min >= max) {
            hasInvalidAxisRange = true;
            messages.push(
                `Escala inválida em ${side.label}; o mínimo deve ser menor que o máximo.`,
            );
            continue;
        }

        if (min !== null || max !== null) {
            const clippedLabels: string[] = [];

            for (const s of sideSeries) {
                const live = params.previewSeries.find(
                    (ps) => ps.parameter_id === s.parameter_id,
                );
                const points = live?.data ?? [];
                const clipped = points.some(
                    (pt) =>
                        (min !== null && pt.value < min) ||
                        (max !== null && pt.value > max),
                );

                if (clipped) {
                    clippedLabels.push(`${s.label} (${s.system_name})`);
                }
            }

            if (clippedLabels.length > 0) {
                const labelSummary =
                    clippedLabels.length <= 2
                        ? clippedLabels.join(' e ')
                        : `${clippedLabels.slice(0, 2).join(', ')} e mais ${clippedLabels.length - 2} série(s)`;

                if (side.key === 'left') {
                    hasLeftClipping = true;
                }

                messages.unshift(
                    `A escala manual do eixo ${side.label} foi mantida. Há resultados de ${labelSummary} fora da área visível. Ajuste a escala, restaure “Auto” ou mova a série de eixo.`,
                );
            }
        }
    }

    if (params.series.some((s) => s.axis_position === 'right2')) {
        messages.push(
            'Y3 está ativo à direita, em posição externa. Confira a correspondência de unidades antes de inserir.',
        );
    }

    if (params.periodDays < 1 || params.periodDays > 365) {
        messages.push(
            'Período inválido: selecione datas em ordem crescente, com no máximo 365 dias.',
        );
    }

    if (params.series.some((s) => s.category === 'LAB')) {
        messages.push(
            'Resultados LAB são amostras pontuais; a ausência de valores entre coletas não representa medição zero.',
        );
    }

    const isInfoOnly =
        messages.length === 1 &&
        messages[0].startsWith('Resultados LAB são amostras pontuais');

    return {
        messages,
        isInfoOnly,
        hasLeftClipping,
        hasInvalidAxisRange,
    };
}
