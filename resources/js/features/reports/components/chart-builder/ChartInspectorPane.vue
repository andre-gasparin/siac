<script setup lang="ts">
import { Check, ChevronDown, ChevronUp, Info, RotateCcw } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import type {
    ChartAxisPosition,
    ChartDensity,
    ChartSeries,
    ChartSeriesType,
} from '@/shared/components/charts/EChartRenderer.vue';
import {
    CHART_PALETTE,
    formatAxisBoundInput,
    formatNumeric,
    normalizeAxisPosition,
    parseAxisBoundInput,
} from './chartBuilderHelpers';
import type { EditableAxesState, EditableSeries } from './chartBuilderHelpers';

const props = defineProps<{
    activeTab: 'series' | 'axis' | 'view';
    series: EditableSeries[];
    previewSeries: ChartSeries[];
    axes: EditableAxesState;
    legend: boolean;
    xDensity: ChartDensity;
    yDensity: ChartDensity;
    showXTime: boolean;
    fitBarsToAxis: boolean;
    fitBarsToAxisAuto: boolean;
    expandedIds: Set<number>;
}>();

const emit = defineEmits<{
    'update:activeTab': [tab: 'series' | 'axis' | 'view'];
    'toggle-expand': [parameterId: number];
    'expand-all': [];
    'collapse-all': [];
    'update-series': [parameterId: number, patch: Partial<EditableSeries>];
    'update-axis-bound': [
        axis: ChartAxisPosition,
        field: 'min' | 'max',
        rawValue: string,
    ];
    'reset-axis': [axis: ChartAxisPosition];
    'update:legend': [value: boolean];
    'update:xDensity': [value: ChartDensity];
    'update:yDensity': [value: ChartDensity];
    'update:showXTime': [value: boolean];
    'update:fitBarsToAxis': [value: boolean];
}>();

const showAxisHelp = ref(false);

const allExpanded = computed(
    () =>
        props.series.length > 0 &&
        props.series.every((s) => props.expandedIds.has(s.parameter_id)),
);
const allCollapsed = computed(
    () =>
        props.series.length === 0 ||
        props.series.every((s) => !props.expandedIds.has(s.parameter_id)),
);

const hasY3 = computed(() =>
    props.series.some((s) => s.axis_position === 'right2'),
);

const hasBarSeries = computed(() =>
    props.series.some((s) => s.chart_type === 'bar'),
);

const densityOptions: Array<{ value: ChartDensity; label: string }> = [
    { value: 'auto', label: 'Automática' },
    { value: 'low', label: 'Baixa' },
    { value: 'medium', label: 'Média' },
    { value: 'high', label: 'Alta' },
];

const typeOptions: Array<{
    value: ChartSeriesType;
    glyph: string;
    label: string;
}> = [
    { value: 'line', glyph: '⌁', label: 'Linha' },
    { value: 'bar', glyph: '▥', label: 'Colunas' },
    { value: 'points', glyph: '⠿', label: 'Pontos' },
];

const axisOptions: Array<{
    value: ChartAxisPosition;
    code: string;
    desc: string;
}> = [
    { value: 'left', code: 'Y1', desc: 'Esquerdo' },
    { value: 'right', code: 'Y2', desc: 'Direito' },
    { value: 'right2', code: 'Y3', desc: 'Direito externo' },
];

function formatTypeLabel(type: ChartSeriesType): string {
    if (type === 'bar') {
        return 'Colunas';
    }

    if (type === 'points') {
        return 'Pontos';
    }

    return 'Linha';
}

function formatAxisCode(axis: ChartAxisPosition): string {
    if (axis === 'right') {
        return 'Y2';
    }

    if (axis === 'right2') {
        return 'Y3';
    }

    return 'Y1';
}

function resultCountFor(parameterId: number): number {
    return (
        props.previewSeries.find((s) => s.parameter_id === parameterId)?.data
            .length ?? 0
    );
}

function unitsForAxis(axis: ChartAxisPosition): string {
    const units = Array.from(
        new Set(
            props.series
                .filter((s) => normalizeAxisPosition(s.axis_position) === axis)
                .map((s) => s.unit)
                .filter((u): u is string => Boolean(u)),
        ),
    );

    return units.join(' / ') || 'Sem séries';
}

function isAxisChanged(axis: ChartAxisPosition): boolean {
    const cfg = props.axes[axis];

    return cfg.min !== null || cfg.max !== null;
}

type AxisBoundField = 'min' | 'max';

const axisDrafts = ref<
    Record<ChartAxisPosition, Record<AxisBoundField, string>>
>({
    left: { min: '', max: '' },
    right: { min: '', max: '' },
    right2: { min: '', max: '' },
});
const focusedAxisField = ref<string | null>(null);

function axisFieldKey(axis: ChartAxisPosition, field: AxisBoundField): string {
    return `${axis}:${field}`;
}

function syncAxisDrafts(nextAxes: EditableAxesState): void {
    const positions: ChartAxisPosition[] = ['left', 'right', 'right2'];
    const fields: AxisBoundField[] = ['min', 'max'];

    for (const axis of positions) {
        for (const field of fields) {
            const incoming = nextAxes[axis]?.[field] ?? null;
            const key = axisFieldKey(axis, field);
            const currentDraft = axisDrafts.value[axis][field];

            if (focusedAxisField.value === key) {
                const parsed = parseAxisBoundInput(currentDraft);

                if (
                    parsed.status === 'incomplete' ||
                    parsed.status === 'invalid' ||
                    (parsed.status === 'valid' && parsed.value === incoming) ||
                    (parsed.status === 'empty' && incoming === null)
                ) {
                    continue;
                }
            }

            axisDrafts.value[axis][field] = formatAxisBoundInput(incoming);
        }
    }
}

watch(
    () => props.axes,
    (nextAxes) => {
        syncAxisDrafts(nextAxes);
    },
    { deep: true, immediate: true },
);

function handleAxisBoundFocus(
    axis: ChartAxisPosition,
    field: AxisBoundField,
): void {
    focusedAxisField.value = axisFieldKey(axis, field);
}

function handleAxisBoundInput(
    axis: ChartAxisPosition,
    field: AxisBoundField,
    rawValue: string,
): void {
    axisDrafts.value[axis][field] = rawValue;

    const parsed = parseAxisBoundInput(rawValue);

    if (parsed.status === 'empty') {
        emit('update-axis-bound', axis, field, '');

        return;
    }

    if (parsed.status === 'valid') {
        emit('update-axis-bound', axis, field, String(parsed.value));
    }
}

function handleAxisBoundBlur(
    axis: ChartAxisPosition,
    field: AxisBoundField,
): void {
    const key = axisFieldKey(axis, field);

    if (focusedAxisField.value === key) {
        focusedAxisField.value = null;
    }

    const parsed = parseAxisBoundInput(axisDrafts.value[axis][field], {
        finalize: true,
    });

    if (parsed.status === 'empty') {
        axisDrafts.value[axis][field] = '';

        if (props.axes[axis][field] !== null) {
            emit('update-axis-bound', axis, field, '');
        }

        return;
    }

    if (parsed.status === 'valid') {
        axisDrafts.value[axis][field] = formatAxisBoundInput(parsed.value);

        if (props.axes[axis][field] !== parsed.value) {
            emit('update-axis-bound', axis, field, String(parsed.value));
        }

        return;
    }

    axisDrafts.value[axis][field] = formatAxisBoundInput(
        props.axes[axis][field],
    );
}

function handleResetAxisClick(axis: ChartAxisPosition): void {
    focusedAxisField.value = null;
    axisDrafts.value[axis] = { min: '', max: '' };
    emit('reset-axis', axis);
}
</script>

<template>
    <aside
        class="flex min-h-0 flex-col overflow-hidden rounded-xl border border-border bg-card shadow-xs"
        data-test="chart-inspector-pane"
    >
        <div class="shrink-0 border-b border-border px-4 py-3.5">
            <span
                class="block text-[10px] font-bold tracking-wider text-muted-foreground uppercase"
            >
                Personalização
            </span>
            <h2 class="mt-0.5 text-sm font-bold text-foreground">
                Configurações
            </h2>
            <p class="mt-0.5 text-[11px] text-muted-foreground">
                Linha, coluna ou pontos; eixo, cor e limites por série.
            </p>
        </div>

        <div
            class="flex shrink-0 border-b border-border px-2"
            role="tablist"
            aria-label="Configurações do gráfico"
        >
            <button
                v-for="tab in [
                    { id: 'series' as const, label: 'Séries' },
                    { id: 'axis' as const, label: 'Eixos' },
                    { id: 'view' as const, label: 'Exibição' },
                ]"
                :key="tab.id"
                type="button"
                role="tab"
                :data-test="`inspector-tab-${tab.id}`"
                :aria-selected="activeTab === tab.id"
                class="flex-1 border-b-2 py-2.5 text-[11px] font-bold transition"
                :class="
                    activeTab === tab.id
                        ? 'border-sky-700 text-sky-700 dark:border-sky-400 dark:text-sky-300'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                @click="emit('update:activeTab', tab.id)"
            >
                {{ tab.label }}
            </button>
        </div>

        <div class="min-h-0 flex-1 overflow-y-auto p-3.5">
            <!-- ABA SÉRIES -->
            <section v-if="activeTab === 'series'" class="space-y-2.5">
                <div
                    v-if="series.length > 0"
                    class="flex flex-wrap items-center justify-between gap-2"
                >
                    <span
                        class="text-[10px] font-bold tracking-wider text-muted-foreground uppercase"
                    >
                        Configurações por série
                    </span>
                    <div class="flex items-center gap-1">
                        <button
                            type="button"
                            data-test="expand-all-series"
                            :disabled="allExpanded"
                            class="rounded-md border border-border bg-muted/40 px-2 py-1 text-[10px] font-bold text-sky-800 hover:bg-muted disabled:opacity-40 dark:text-sky-300"
                            @click="emit('expand-all')"
                        >
                            ↓ Abrir todas
                        </button>
                        <button
                            type="button"
                            data-test="collapse-all-series"
                            :disabled="allCollapsed"
                            class="rounded-md border border-border bg-muted/40 px-2 py-1 text-[10px] font-bold text-sky-800 hover:bg-muted disabled:opacity-40 dark:text-sky-300"
                            @click="emit('collapse-all')"
                        >
                            ↑ Fechar todas
                        </button>
                    </div>
                </div>

                <p
                    v-if="series.length === 0"
                    class="text-xs leading-relaxed text-muted-foreground"
                >
                    Escolha uma série à esquerda para personalizá-la.
                </p>

                <div
                    v-for="(item, idx) in series"
                    :key="item.parameter_id"
                    data-test="chart-series-item"
                    class="overflow-hidden rounded-lg border border-l-4 border-border bg-background shadow-2xs"
                    :style="{ borderLeftColor: item.color }"
                >
                    <button
                        type="button"
                        data-test="series-card-toggle"
                        :aria-expanded="expandedIds.has(item.parameter_id)"
                        class="flex w-full items-center gap-2.5 bg-sky-50/50 px-3 py-2.5 text-left transition hover:bg-sky-100/60 dark:bg-sky-950/30 dark:hover:bg-sky-950/50"
                        @click="emit('toggle-expand', item.parameter_id)"
                    >
                        <span
                            class="size-2.5 shrink-0 rounded-full"
                            :style="{ backgroundColor: item.color }"
                        />
                        <div class="min-w-0 flex-1">
                            <strong
                                class="block text-[11px] leading-snug font-bold break-words text-foreground"
                            >
                                Série {{ idx + 1 }} · {{ item.system_name }} /
                                {{ item.label
                                }}{{
                                    item.category ? ` (${item.category})` : ''
                                }}
                            </strong>
                            <span
                                class="mt-0.5 block text-[10px] font-semibold text-muted-foreground"
                            >
                                {{ formatTypeLabel(item.chart_type) }} ·
                                {{
                                    formatAxisCode(
                                        normalizeAxisPosition(
                                            item.axis_position,
                                        ),
                                    )
                                }}
                                ·
                                {{
                                    item.parameter_min !== null ||
                                    item.parameter_max !== null
                                        ? item.show_limits
                                            ? 'Limites ativos'
                                            : 'Limites ocultos'
                                        : 'Sem limites'
                                }}
                            </span>
                        </div>
                        <ChevronUp
                            v-if="expandedIds.has(item.parameter_id)"
                            class="size-4 shrink-0 text-sky-700 dark:text-sky-300"
                        />
                        <ChevronDown
                            v-else
                            class="size-4 shrink-0 text-sky-700 dark:text-sky-300"
                        />
                    </button>

                    <div
                        v-if="expandedIds.has(item.parameter_id)"
                        class="space-y-3 border-t border-border p-3"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2 text-[11px]"
                        >
                            <span class="font-semibold text-muted-foreground">
                                {{ item.system_name }}
                                <template v-if="item.unit">
                                    · {{ item.unit }}
                                </template>
                            </span>
                            <!-- V29: somente quantidade de resultados efetivos no período -->
                            <span
                                class="rounded border px-1.5 py-0.5 text-[10px] font-bold"
                                :class="
                                    resultCountFor(item.parameter_id) > 0
                                        ? 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300'
                                        : 'border-red-300 bg-red-50 text-red-700 dark:border-red-800 dark:bg-red-950/40 dark:text-red-300'
                                "
                            >
                                {{ resultCountFor(item.parameter_id) }}
                                {{
                                    resultCountFor(item.parameter_id) === 1
                                        ? 'resultado'
                                        : 'resultados'
                                }}
                            </span>
                        </div>

                        <!-- Tipo de apresentação -->
                        <div>
                            <span
                                class="mb-1 block text-[10px] font-bold text-muted-foreground"
                            >
                                Tipo de apresentação
                            </span>
                            <div class="grid grid-cols-3 gap-1">
                                <button
                                    v-for="opt in typeOptions"
                                    :key="opt.value"
                                    type="button"
                                    :data-test="`series-type-${opt.value}`"
                                    :aria-pressed="
                                        item.chart_type === opt.value
                                    "
                                    class="flex flex-col items-center justify-center gap-0.5 rounded-md border py-1.5 text-[10px] font-semibold transition"
                                    :class="
                                        item.chart_type === opt.value
                                            ? 'border-sky-600 bg-sky-50 text-sky-900 shadow-[inset_0_0_0_1px_#0284c7] dark:bg-sky-950/60 dark:text-sky-200'
                                            : 'border-border bg-muted/30 text-muted-foreground hover:bg-muted'
                                    "
                                    @click="
                                        emit(
                                            'update-series',
                                            item.parameter_id,
                                            { chart_type: opt.value },
                                        )
                                    "
                                >
                                    <span class="text-base leading-none">{{
                                        opt.glyph
                                    }}</span>
                                    <span>{{ opt.label }}</span>
                                </button>
                            </div>
                        </div>

                        <!-- Linhas suavizadas -->
                        <label
                            v-if="item.chart_type === 'line'"
                            class="flex cursor-pointer items-center gap-2 rounded-md bg-sky-50/70 px-2.5 py-1.5 text-[11px] font-semibold text-foreground dark:bg-sky-950/30"
                        >
                            <input
                                type="checkbox"
                                :checked="item.smooth !== false"
                                class="size-3.5 accent-sky-700"
                                @change="
                                    emit('update-series', item.parameter_id, {
                                        smooth: (
                                            $event.target as HTMLInputElement
                                        ).checked,
                                    })
                                "
                            />
                            <span>Linhas suavizadas</span>
                            <span
                                class="ml-auto rounded bg-muted px-1.5 py-0.5 text-[9.5px] font-bold text-muted-foreground"
                            >
                                {{
                                    item.smooth !== false
                                        ? 'Padrão'
                                        : 'Desativado'
                                }}
                            </span>
                        </label>

                        <!-- Paleta de 8 cores -->
                        <div
                            class="rounded-md border border-border bg-muted/20 p-2"
                        >
                            <span
                                class="mb-1.5 block text-[10px] font-bold text-muted-foreground"
                            >
                                Cor da série
                            </span>
                            <div class="grid grid-cols-8 gap-1">
                                <button
                                    v-for="col in CHART_PALETTE"
                                    :key="col"
                                    type="button"
                                    :aria-label="`Usar cor ${col}`"
                                    :style="{ backgroundColor: col }"
                                    class="grid size-5 place-items-center rounded-full border-2 border-white text-white shadow-xs transition hover:scale-110 dark:border-slate-900"
                                    :class="
                                        item.color.toLowerCase() ===
                                        col.toLowerCase()
                                            ? 'ring-2 ring-foreground ring-offset-1'
                                            : ''
                                    "
                                    @click="
                                        emit(
                                            'update-series',
                                            item.parameter_id,
                                            { color: col },
                                        )
                                    "
                                >
                                    <Check
                                        v-if="
                                            item.color.toLowerCase() ===
                                            col.toLowerCase()
                                        "
                                        class="size-3 stroke-[3]"
                                    />
                                </button>
                            </div>
                        </div>

                        <!-- Eixo vertical (V28: Y1/Y2/Y3 com miniaturas SVG) -->
                        <div>
                            <span
                                class="mb-1.5 block text-[10px] font-bold text-muted-foreground"
                            >
                                Eixo vertical
                            </span>
                            <div class="grid grid-cols-3 gap-1.5">
                                <button
                                    v-for="ax in axisOptions"
                                    :key="ax.value"
                                    type="button"
                                    :data-test="`series-axis-${ax.value}`"
                                    :aria-pressed="
                                        normalizeAxisPosition(
                                            item.axis_position,
                                        ) === ax.value
                                    "
                                    class="flex min-h-[60px] flex-col items-center justify-center gap-0.5 rounded-md border px-1 py-1.5 transition"
                                    :class="
                                        normalizeAxisPosition(
                                            item.axis_position,
                                        ) === ax.value
                                            ? 'border-sky-600 bg-sky-50 text-sky-900 shadow-[inset_0_0_0_1px_#0284c7] dark:bg-sky-950/60 dark:text-sky-200'
                                            : 'border-border bg-muted/30 text-muted-foreground hover:bg-muted'
                                    "
                                    @click="
                                        emit(
                                            'update-series',
                                            item.parameter_id,
                                            { axis_position: ax.value },
                                        )
                                    "
                                >
                                    <svg
                                        viewBox="0 0 44 23"
                                        class="h-5 w-10"
                                        aria-hidden="true"
                                    >
                                        <path
                                            d="M7 19H34"
                                            stroke="currentColor"
                                            stroke-opacity=".35"
                                            stroke-width="1.2"
                                        />
                                        <path
                                            d="M10 16L17 12L24 14L30 8"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-opacity=".4"
                                            stroke-width="1.5"
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                        />
                                        <g
                                            stroke="currentColor"
                                            stroke-width="1.8"
                                            stroke-linecap="round"
                                            fill="none"
                                        >
                                            <template
                                                v-if="ax.value === 'left'"
                                            >
                                                <path d="M7 3V19" />
                                                <path d="M7 6H11M7 12H11" />
                                            </template>
                                            <template
                                                v-else-if="ax.value === 'right'"
                                            >
                                                <path d="M34 3V19" />
                                                <path d="M30 6H34M30 12H34" />
                                            </template>
                                            <template v-else>
                                                <path
                                                    d="M30 3V19"
                                                    stroke-opacity=".3"
                                                />
                                                <path d="M39 3V19" />
                                                <path d="M35 6H39M35 12H39" />
                                            </template>
                                        </g>
                                    </svg>
                                    <span class="text-[11px] font-extrabold">
                                        {{ ax.code }}
                                    </span>
                                    <span
                                        class="text-center text-[9px] leading-tight font-semibold"
                                    >
                                        {{ ax.desc }}
                                    </span>
                                </button>
                            </div>
                        </div>

                        <!-- Opções verticais: Exibir pontos e Exibir valores (V28) -->
                        <div
                            class="divide-y divide-border rounded-md border border-border bg-muted/20 px-2.5"
                        >
                            <label
                                v-if="item.chart_type === 'line'"
                                class="flex min-h-[30px] cursor-pointer items-center gap-2 py-1.5 text-[11px] font-semibold text-foreground"
                            >
                                <input
                                    type="checkbox"
                                    :checked="item.show_points !== false"
                                    class="size-3.5 accent-sky-700"
                                    @change="
                                        emit(
                                            'update-series',
                                            item.parameter_id,
                                            {
                                                show_points: (
                                                    $event.target as HTMLInputElement
                                                ).checked,
                                            },
                                        )
                                    "
                                />
                                Exibir pontos
                            </label>
                            <label
                                class="flex min-h-[30px] cursor-pointer items-center gap-2 py-1.5 text-[11px] font-semibold text-foreground"
                            >
                                <input
                                    type="checkbox"
                                    :checked="Boolean(item.show_values)"
                                    class="size-3.5 accent-sky-700"
                                    @change="
                                        emit(
                                            'update-series',
                                            item.parameter_id,
                                            {
                                                show_values: (
                                                    $event.target as HTMLInputElement
                                                ).checked,
                                            },
                                        )
                                    "
                                />
                                Exibir valores
                            </label>
                            <p
                                v-if="item.chart_type === 'points'"
                                class="py-1.5 text-[10px] text-muted-foreground"
                            >
                                Na apresentação em pontos, as medições são
                                sempre indicadas por marcadores.
                            </p>
                        </div>

                        <!-- Limites de controle -->
                        <div
                            class="border-t border-border pt-2.5"
                            :class="!item.show_limits ? 'opacity-75' : ''"
                        >
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <strong class="text-[11px] font-bold">
                                    Limites de controle
                                </strong>
                                <label
                                    v-if="
                                        item.parameter_min !== null ||
                                        item.parameter_max !== null
                                    "
                                    class="inline-flex cursor-pointer items-center gap-1.5 text-[11px] font-semibold"
                                >
                                    <input
                                        type="checkbox"
                                        data-test="series-show-limits"
                                        :checked="Boolean(item.show_limits)"
                                        class="size-3.5 accent-sky-700"
                                        @change="
                                            emit(
                                                'update-series',
                                                item.parameter_id,
                                                {
                                                    show_limits: (
                                                        $event.target as HTMLInputElement
                                                    ).checked,
                                                },
                                            )
                                        "
                                    />
                                    Exibir
                                </label>
                                <span
                                    v-else
                                    class="rounded bg-muted px-1.5 py-0.5 text-[10px] font-bold text-muted-foreground"
                                >
                                    Não cadastrados
                                </span>
                            </div>

                            <div
                                v-if="
                                    item.parameter_min !== null ||
                                    item.parameter_max !== null
                                "
                                class="mt-1.5 flex flex-wrap gap-1.5"
                            >
                                <span
                                    v-if="item.parameter_min !== null"
                                    class="rounded border border-border bg-muted/40 px-2 py-0.5 text-[10px]"
                                >
                                    Mínimo
                                    <strong>{{
                                        formatNumeric(
                                            item.parameter_min,
                                            item.decimals,
                                        )
                                    }}</strong>
                                    {{ item.unit ?? '' }}
                                </span>
                                <span
                                    v-if="item.parameter_max !== null"
                                    class="rounded border border-border bg-muted/40 px-2 py-0.5 text-[10px]"
                                >
                                    Máximo
                                    <strong>{{
                                        formatNumeric(
                                            item.parameter_max,
                                            item.decimals,
                                        )
                                    }}</strong>
                                    {{ item.unit ?? '' }}
                                </span>
                            </div>
                            <p
                                v-else
                                class="mt-1 text-[10px] text-muted-foreground"
                            >
                                Este parâmetro não possui limites cadastrados.
                            </p>
                            <p
                                v-if="
                                    item.chart_type === 'bar' &&
                                    (item.parameter_min !== null ||
                                        item.parameter_max !== null)
                                "
                                class="mt-1.5 text-[10px] font-medium text-red-700 dark:text-red-400"
                            >
                                ■ Colunas fora da especificação ficam vermelhas,
                                mesmo sem exibir os limites.
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- ABA EIXOS -->
            <section v-else-if="activeTab === 'axis'" class="space-y-3">
                <div
                    v-if="showAxisHelp"
                    class="rounded-lg border border-sky-200 bg-sky-50/80 p-2.5 text-[11px] leading-relaxed text-sky-950 dark:border-sky-800 dark:bg-sky-950/50 dark:text-sky-100"
                >
                    As escalas são automáticas por padrão. Ao personalizar o
                    mínimo ou máximo, o eixo indica <strong>Alterado</strong> e
                    oferece <strong>↺ Auto</strong> para restaurar.
                </div>

                <div
                    v-for="ax in [
                        { key: 'left' as const, title: 'Eixo esquerdo · Y1' },
                        { key: 'right' as const, title: 'Eixo direito · Y2' },
                        ...(hasY3
                            ? [
                                  {
                                      key: 'right2' as const,
                                      title: 'Eixo direito externo · Y3',
                                  },
                              ]
                            : []),
                    ]"
                    :key="ax.key"
                    class="rounded-lg border border-border bg-muted/20 p-3"
                >
                    <div
                        class="mb-2 flex flex-wrap items-center justify-between gap-1.5"
                    >
                        <div class="flex items-center gap-1.5">
                            <strong class="text-xs font-bold">{{
                                ax.title
                            }}</strong>
                            <button
                                v-if="ax.key === 'left'"
                                type="button"
                                title="Informações sobre escalas dos eixos"
                                class="grid size-4 place-items-center rounded-full border border-sky-300 bg-sky-50 text-sky-700 hover:bg-sky-100 dark:border-sky-800 dark:bg-sky-950 dark:text-sky-300"
                                @click="showAxisHelp = !showAxisHelp"
                            >
                                <Info class="size-2.5" />
                            </button>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <span
                                v-if="isAxisChanged(ax.key)"
                                class="rounded border border-amber-300 bg-amber-100 px-1.5 py-0.5 text-[9.5px] font-bold text-amber-900 dark:border-amber-700 dark:bg-amber-900/50 dark:text-amber-200"
                            >
                                Alterado
                            </span>
                            <button
                                v-if="isAxisChanged(ax.key)"
                                type="button"
                                :data-test="`reset-axis-${ax.key}`"
                                class="inline-flex items-center gap-0.5 rounded border border-sky-300 bg-sky-50 px-1.5 py-0.5 text-[10px] font-bold text-sky-800 hover:bg-sky-100 dark:border-sky-800 dark:bg-sky-950 dark:text-sky-300"
                                @click="handleResetAxisClick(ax.key)"
                            >
                                <RotateCcw class="size-2.5" /> Auto
                            </button>
                            <small class="text-[10px] text-muted-foreground">
                                {{ unitsForAxis(ax.key) }}
                            </small>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <label
                            class="text-[10px] font-semibold text-muted-foreground"
                        >
                            Mínimo
                            <input
                                :value="axisDrafts[ax.key].min"
                                type="text"
                                inputmode="decimal"
                                autocomplete="off"
                                placeholder="Automático"
                                :data-test="`axis-${ax.key}-min`"
                                class="mt-1 w-full rounded-md border border-input bg-background px-2 py-1.5 text-xs text-foreground"
                                @focus="handleAxisBoundFocus(ax.key, 'min')"
                                @input="
                                    handleAxisBoundInput(
                                        ax.key,
                                        'min',
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    )
                                "
                                @blur="handleAxisBoundBlur(ax.key, 'min')"
                            />
                        </label>
                        <label
                            class="text-[10px] font-semibold text-muted-foreground"
                        >
                            Máximo
                            <input
                                :value="axisDrafts[ax.key].max"
                                type="text"
                                inputmode="decimal"
                                autocomplete="off"
                                placeholder="Automático"
                                :data-test="`axis-${ax.key}-max`"
                                class="mt-1 w-full rounded-md border border-input bg-background px-2 py-1.5 text-xs text-foreground"
                                @focus="handleAxisBoundFocus(ax.key, 'max')"
                                @input="
                                    handleAxisBoundInput(
                                        ax.key,
                                        'max',
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    )
                                "
                                @blur="handleAxisBoundBlur(ax.key, 'max')"
                            />
                        </label>
                    </div>
                </div>
            </section>

            <!-- ABA EXIBIÇÃO -->
            <section v-else class="space-y-3">
                <label
                    class="flex cursor-pointer items-center justify-between gap-3 border-b border-border pb-3"
                >
                    <div>
                        <strong class="block text-xs font-bold">Legenda</strong>
                        <small class="text-[10.5px] text-muted-foreground">
                            Identifica cores, sistemas e séries.
                        </small>
                    </div>
                    <input
                        type="checkbox"
                        data-test="toggle-legend"
                        :checked="legend"
                        class="size-4 accent-sky-700"
                        @change="
                            emit(
                                'update:legend',
                                ($event.target as HTMLInputElement).checked,
                            )
                        "
                    />
                </label>

                <div class="rounded-lg border border-border bg-muted/20 p-3">
                    <strong class="block text-xs font-bold">
                        Eixo de datas (X)
                    </strong>
                    <small
                        class="mb-2 block text-[10.5px] text-muted-foreground"
                    >
                        Quantidade de marcações exibidas no eixo horizontal.
                    </small>
                    <div
                        class="grid grid-cols-4 gap-1 rounded-md border border-border bg-muted/50 p-0.5"
                    >
                        <button
                            v-for="opt in densityOptions"
                            :key="opt.value"
                            type="button"
                            :data-test="`x-density-${opt.value}`"
                            class="rounded px-1 py-1.5 text-[10px] font-semibold transition"
                            :class="
                                xDensity === opt.value
                                    ? 'bg-background text-sky-700 shadow-xs dark:text-sky-300'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            @click="emit('update:xDensity', opt.value)"
                        >
                            {{ opt.label }}
                        </button>
                    </div>

                    <label
                        class="mt-3 flex cursor-pointer items-center justify-between gap-2 pt-1"
                    >
                        <div>
                            <strong class="block text-[11px] font-bold">
                                Exibir horários
                            </strong>
                            <small class="text-[10px] text-muted-foreground">
                                Mostra HH:mm junto à data nas marcações do eixo.
                            </small>
                        </div>
                        <input
                            type="checkbox"
                            data-test="toggle-x-time"
                            :checked="showXTime"
                            class="size-4 accent-sky-700"
                            @change="
                                emit(
                                    'update:showXTime',
                                    ($event.target as HTMLInputElement).checked,
                                )
                            "
                        />
                    </label>

                    <label
                        class="mt-3 flex items-center justify-between gap-2 border-t border-border/70 pt-3"
                        :class="
                            hasBarSeries
                                ? 'cursor-pointer'
                                : 'cursor-not-allowed opacity-60'
                        "
                    >
                        <div>
                            <strong class="block text-[11px] font-bold">
                                Ajustar ao eixo
                                <span
                                    v-if="fitBarsToAxisAuto"
                                    class="ml-1 font-normal text-sky-700 dark:text-sky-300"
                                >
                                    (automático)
                                </span>
                            </strong>
                            <small class="text-[10px] text-muted-foreground">
                                {{
                                    hasBarSeries
                                        ? 'Ajusta a largura das barras à escala de datas (útil para coletas com mesmo horário).'
                                        : 'Disponível quando houver série em barra.'
                                }}
                            </small>
                        </div>
                        <input
                            type="checkbox"
                            data-test="toggle-fit-bars-to-axis"
                            :checked="fitBarsToAxis"
                            :disabled="!hasBarSeries"
                            class="size-4 accent-sky-700 disabled:cursor-not-allowed"
                            @change="
                                emit(
                                    'update:fitBarsToAxis',
                                    ($event.target as HTMLInputElement).checked,
                                )
                            "
                        />
                    </label>
                    <p
                        class="mt-2 border-t border-border pt-2 text-[10px] text-muted-foreground"
                    >
                        A densidade muda somente os rótulos do eixo; nenhuma
                        medição é ocultada ou resumida.
                    </p>
                </div>

                <div class="rounded-lg border border-border bg-muted/20 p-3">
                    <strong class="block text-xs font-bold">
                        Eixos de valores (Y1, Y2 e Y3)
                    </strong>
                    <small
                        class="mb-2 block text-[10.5px] text-muted-foreground"
                    >
                        Densidade das marcações numéricas nos eixos verticais.
                    </small>
                    <div
                        class="grid grid-cols-4 gap-1 rounded-md border border-border bg-muted/50 p-0.5"
                    >
                        <button
                            v-for="opt in densityOptions"
                            :key="opt.value"
                            type="button"
                            :data-test="`y-density-${opt.value}`"
                            class="rounded px-1 py-1.5 text-[10px] font-semibold transition"
                            :class="
                                yDensity === opt.value
                                    ? 'bg-background text-sky-700 shadow-xs dark:text-sky-300'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            @click="emit('update:yDensity', opt.value)"
                        >
                            {{ opt.label }}
                        </button>
                    </div>
                    <p
                        class="mt-2 border-t border-border pt-2 text-[10px] text-muted-foreground"
                    >
                        Altera somente a quantidade de valores marcados nos
                        eixos ativos, sem modificar escalas, limites ou
                        medições.
                    </p>
                </div>

                <div
                    class="rounded-lg border border-sky-200/80 bg-sky-50/60 p-3 text-[11px] leading-relaxed text-sky-900 dark:border-sky-800/70 dark:bg-sky-950/30 dark:text-sky-200"
                >
                    As medições laboratoriais são apresentadas como pontos
                    independentes por padrão. Não é feita interpolação entre
                    coletas.
                </div>
            </section>
        </div>
    </aside>
</template>
