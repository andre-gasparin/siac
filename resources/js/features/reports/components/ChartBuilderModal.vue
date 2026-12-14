<script setup lang="ts">
import { BarChart3, X } from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import type {
    ChartFavoriteTemplate,
    ReportChartConfig,
    ReportChartSeriesConfig,
    ReportParameter,
} from '@/features/reports/types';
import { search as parameterSearchRoute } from '@/routes/parameters';
import {
    destroy as destroyChartTemplateRoute,
    index as listChartTemplatesRoute,
    store as storeChartTemplateRoute,
    update as updateChartTemplateRoute,
} from '@/routes/reports/chart-templates';
import { restore as restoreChartTemplateVersionRoute } from '@/routes/reports/chart-templates/versions';
import { data as chartDataRoute } from '@/routes/reports/charts';
import { shouldDefaultFitBarsToAxis } from '@/shared/components/charts/chartBarLayout';
import type {
    ChartAxisPosition,
    ChartDensity,
    ChartDisplayOptions,
    ChartSeries,
} from '@/shared/components/charts/EChartRenderer.vue';
import {
    MAX_SERIES,
    buildAutoTitle,
    buildFavoriteSettingsKey,
    computeChartWarnings,
    createDefaultSeries,
    diffDaysInclusive,
    normalizeAxisPosition,
    normalizeDensity,
    normalizeNullableNumber,
    pickNextColor,
    serializeAxesConfig,
    shiftIsoDate,
} from './chart-builder/chartBuilderHelpers';
import type {
    EditableAxesState,
    EditableSeries,
} from './chart-builder/chartBuilderHelpers';
import ChartCatalogPane from './chart-builder/ChartCatalogPane.vue';
import ChartConfirmDialog from './chart-builder/ChartConfirmDialog.vue';
import ChartFavoriteHistoryDialog from './chart-builder/ChartFavoriteHistoryDialog.vue';
import ChartInspectorPane from './chart-builder/ChartInspectorPane.vue';
import ChartPreviewStage from './chart-builder/ChartPreviewStage.vue';

const props = defineProps<{
    open: boolean;
    teamSlug: string;
    reportDate: string;
    initialChart?: ReportChartConfig | null;
    activeSystemId?: number | null;
    activeSystemName?: string | null;
}>();

const emit = defineEmits<{
    close: [];
    insert: [chart: ReportChartConfig];
}>();

const catalogPaneRef = ref<InstanceType<typeof ChartCatalogPane> | null>(null);
const historyDialogRef = ref<InstanceType<
    typeof ChartFavoriteHistoryDialog
> | null>(null);

// Navigation & UI state
const libraryTab = ref<'create' | 'favorites'>('create');
const inspectorTab = ref<'series' | 'axis' | 'view'>('series');
const expandedSeriesIds = ref<Set<number>>(new Set());

// Catalog & favorites state
const searchQuery = ref('');
const favoritesSearch = ref('');
const catalogParameters = ref<ReportParameter[]>([]);
const isSearching = ref(false);
const favorites = ref<ChartFavoriteTemplate[]>([]);
const isLoadingFavorites = ref(false);
const isSavingFavorite = ref(false);
const isRestoringVersion = ref(false);
const pendingFocusActiveSystem = ref(false);

// Active chart configuration
const series = ref<EditableSeries[]>([]);
const periodMode = ref<'quick' | 'custom'>('quick');
const quickDays = ref(10);
const startDate = ref('');
const endDate = ref('');
const manualTitle = ref(false);
const customTitle = ref('');
const height = ref(350);
const axes = ref<EditableAxesState>({
    left: { min: null, max: null },
    right: { min: null, max: null },
    right2: { min: null, max: null },
});
const legend = ref(true);
const xDensity = ref<ChartDensity>('high');
const yDensity = ref<ChartDensity>('high');
const showXTime = ref(false);
const fitBarsToAxisOverride = ref<boolean | null>(null);

// Favorite origin & dirty tracking
const originFavoriteId = ref<number | null>(null);
const originBaseline = ref<string | null>(null);

// Live preview state
const previewSeries = ref<ChartSeries[]>([]);
const isPreviewing = ref(false);
const previewError = ref('');

// History dialog
const historyOpen = ref(false);
const historyTemplateId = ref<number | null>(null);

// Internal confirm / prompt dialog
const confirmState = ref<{
    open: boolean;
    title: string;
    message: string;
    confirmLabel: string;
    cancelLabel: string;
    destructive: boolean;
    promptMode: boolean;
    promptLabel: string;
    promptDefault: string;
    onConfirm: ((value: string) => void | Promise<void>) | null;
}>({
    open: false,
    title: '',
    message: '',
    confirmLabel: 'Confirmar',
    cancelLabel: 'Cancelar',
    destructive: false,
    promptMode: false,
    promptLabel: 'Nome do favorito',
    promptDefault: '',
    onConfirm: null,
});

// Toast feedback
const toastMessage = ref('');
let toastTimer: ReturnType<typeof setTimeout> | undefined;
let searchTimer: ReturnType<typeof setTimeout> | undefined;
let previewTimer: ReturnType<typeof setTimeout> | undefined;

function showToast(message: string) {
    toastMessage.value = message;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
        toastMessage.value = '';
    }, 3500);
}

function csrfToken(): string {
    return (
        document
            .querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.getAttribute('content') ?? ''
    );
}

const originFavorite = computed<ChartFavoriteTemplate | null>(() => {
    if (!originFavoriteId.value) {
        return null;
    }

    return favorites.value.find((f) => f.id === originFavoriteId.value) ?? null;
});

const autoTitle = computed(() => buildAutoTitle(series.value));
const effectiveTitle = computed(() =>
    manualTitle.value ? customTitle.value : autoTitle.value,
);

const currentSettingsKey = computed(() =>
    buildFavoriteSettingsKey({
        series: series.value,
        manualTitle: manualTitle.value,
        title: customTitle.value,
        axes: axes.value,
        legend: legend.value,
        xDensity: xDensity.value,
        yDensity: yDensity.value,
        showXTime: showXTime.value,
        fitBarsToAxis: fitBarsToAxisOverride.value,
    }),
);

const favoriteChanged = computed(
    () =>
        Boolean(originFavorite.value) &&
        originBaseline.value !== null &&
        currentSettingsKey.value !== originBaseline.value,
);

const favoriteSameComposition = computed(() => {
    if (!originFavorite.value) {
        return false;
    }

    const currentIds = series.value.map((s) => s.parameter_id).join('|');
    const savedIds = originFavorite.value.series
        .map((s) => s.parameter_id)
        .join('|');

    return currentIds === savedIds;
});

const periodDays = computed(() =>
    diffDaysInclusive(startDate.value, endDate.value),
);
const periodValid = computed(
    () => periodDays.value >= 1 && periodDays.value <= 365,
);

const serializedAxes = computed(() =>
    serializeAxesConfig(series.value, axes.value),
);

const hasBarSeries = computed(() =>
    series.value.some((s) => s.chart_type === 'bar'),
);

const autoFitBarsToAxis = computed(() => {
    if (!hasBarSeries.value) {
        return false;
    }

    const dataByParam = new Map(
        previewSeries.value.map((ps) => [ps.parameter_id, ps.data]),
    );

    return shouldDefaultFitBarsToAxis(
        series.value.map((s) => ({
            chart_type: s.chart_type,
            data: dataByParam.get(s.parameter_id) ?? [],
        })),
    );
});

const effectiveFitBarsToAxis = computed(() => {
    if (!hasBarSeries.value) {
        return false;
    }

    return fitBarsToAxisOverride.value ?? autoFitBarsToAxis.value;
});

const fitBarsToAxisIsAuto = computed(
    () =>
        hasBarSeries.value &&
        fitBarsToAxisOverride.value === null &&
        autoFitBarsToAxis.value,
);

const displayOptions = computed<ChartDisplayOptions>(() => ({
    legend: legend.value,
    xDensity: xDensity.value,
    yDensity: yDensity.value,
    showXTime: showXTime.value,
    fitBarsToAxis: fitBarsToAxisOverride.value,
    title: effectiveTitle.value,
}));

const warnings = computed(() =>
    computeChartWarnings({
        series: series.value,
        previewSeries: previewSeries.value,
        axes: axes.value,
        periodDays: periodDays.value,
    }),
);

const canInsert = computed(
    () =>
        series.value.length > 0 &&
        periodValid.value &&
        !warnings.value.hasInvalidAxisRange,
);

function openConfirmDialog(options: {
    title: string;
    message: string;
    confirmLabel?: string;
    cancelLabel?: string;
    destructive?: boolean;
    promptMode?: boolean;
    promptLabel?: string;
    promptDefault?: string;
    onConfirm: (value: string) => void | Promise<void>;
}) {
    confirmState.value = {
        open: true,
        title: options.title,
        message: options.message,
        confirmLabel: options.confirmLabel ?? 'Confirmar',
        cancelLabel: options.cancelLabel ?? 'Cancelar',
        destructive: options.destructive ?? false,
        promptMode: options.promptMode ?? false,
        promptLabel: options.promptLabel ?? 'Nome do favorito',
        promptDefault: options.promptDefault ?? '',
        onConfirm: options.onConfirm,
    };
}

function closeConfirmDialog() {
    confirmState.value.open = false;
    confirmState.value.onConfirm = null;
}

async function handleConfirmSubmit(value: string) {
    const callback = confirmState.value.onConfirm;
    closeConfirmDialog();

    if (callback) {
        await callback(value);
    }
}

function requestTransition(
    action: () => void,
    options: {
        confirmSingleFromMultiple?: boolean;
        targetParameter?: ReportParameter;
    } = {},
) {
    const confirmMulti = Boolean(
        options.confirmSingleFromMultiple && series.value.length > 2,
    );
    const hasUnsavedFav = favoriteChanged.value;

    if (!confirmMulti && !hasUnsavedFav) {
        action();

        return;
    }

    const targetLabel = options.targetParameter
        ? `“${options.targetParameter.system_name ?? 'Sistema'} / ${options.targetParameter.name}”`
        : 'a série escolhida';

    openConfirmDialog({
        title: confirmMulti
            ? 'Substituir as séries do gráfico?'
            : 'Alterações na configuração',
        message: confirmMulti
            ? `O gráfico possui ${series.value.length} séries. Substituir a composição por ${targetLabel} removerá as demais séries e seus ajustes.${hasUnsavedFav ? ' O favorito carregado também possui alterações não salvas, que serão descartadas.' : ''} Deseja continuar?`
            : `O favorito “${originFavorite.value?.name ?? 'selecionado'}” possui alterações não salvas. Continuar descartará os ajustes desta sessão, sem modificar o favorito já cadastrado.`,
        confirmLabel: confirmMulti
            ? 'Substituir séries'
            : 'Descartar e continuar',
        cancelLabel: 'Continuar editando',
        onConfirm: action,
    });
}

async function fetchCatalogParameters() {
    isSearching.value = true;

    try {
        const response = await fetch(
            parameterSearchRoute.url(
                { current_team: props.teamSlug },
                { query: { q: searchQuery.value.trim() } },
            ),
            { headers: { Accept: 'application/json' } },
        );

        catalogParameters.value = response.ok ? await response.json() : [];

        // Enrich any existing series with catalog metadata (category, unit, limits, system)
        series.value.forEach((item) => {
            const match = catalogParameters.value.find(
                (p) => p.id === item.parameter_id,
            );

            if (match) {
                item.system_name = match.system_name ?? item.system_name;
                item.category = match.category ?? item.category;
                item.unit = match.unit ?? item.unit;
                item.tag = match.tag ?? item.tag;
                item.decimals = match.decimals ?? item.decimals;
                item.parameter_min = normalizeNullableNumber(match.alert_1_min);
                item.parameter_max = normalizeNullableNumber(match.alert_1_max);
            }
        });

        if (pendingFocusActiveSystem.value && !searchQuery.value.trim()) {
            pendingFocusActiveSystem.value = false;
            await nextTick();
            await catalogPaneRef.value?.focusSystem({
                id: props.activeSystemId,
                name: props.activeSystemName,
            });
        }
    } finally {
        isSearching.value = false;
    }
}

async function fetchFavorites() {
    isLoadingFavorites.value = true;

    try {
        const response = await fetch(
            listChartTemplatesRoute.url({ current_team: props.teamSlug }),
            { headers: { Accept: 'application/json' } },
        );

        if (response.ok) {
            favorites.value = await response.json();

            if (originFavoriteId.value && originBaseline.value === null) {
                const matched = favorites.value.find(
                    (f) => f.id === originFavoriteId.value,
                );

                if (matched) {
                    originBaseline.value = buildFavoriteBaseline(matched);
                } else {
                    originFavoriteId.value = null;
                }
            }
        }
    } catch {
        favorites.value = [];
    } finally {
        isLoadingFavorites.value = false;
    }
}

function serializeSeriesItem(item: EditableSeries): ReportChartSeriesConfig {
    return {
        parameter_id: item.parameter_id,
        label: item.label,
        system_name: item.system_name,
        category: item.category,
        unit: item.unit,
        tag: item.tag,
        decimals: item.decimals,
        chart_type: item.chart_type,
        color: item.color,
        stroke_width: item.stroke_width || 2,
        axis_position: normalizeAxisPosition(item.axis_position),
        smooth: item.smooth !== false,
        min_val: null,
        max_val: null,
        parameter_min: item.parameter_min,
        parameter_max: item.parameter_max,
        show_limits: Boolean(item.show_limits),
        show_points: item.show_points !== false,
        show_values: Boolean(item.show_values),
    };
}

async function refreshPreview() {
    previewError.value = '';

    if (series.value.length === 0 || !periodValid.value) {
        previewSeries.value = [];

        return;
    }

    isPreviewing.value = true;

    try {
        const response = await fetch(
            chartDataRoute.url({ current_team: props.teamSlug }),
            {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    start_date: startDate.value,
                    end_date: endDate.value,
                    series: series.value.map(serializeSeriesItem),
                }),
            },
        );

        if (!response.ok) {
            previewSeries.value = [];
            previewError.value = 'Não foi possível carregar a prévia.';

            return;
        }

        const payload = await response.json();
        previewSeries.value = payload.series ?? [];
    } catch {
        previewSeries.value = [];
        previewError.value = 'Erro ao carregar as medições da prévia.';
    } finally {
        isPreviewing.value = false;
    }
}

function resetState() {
    libraryTab.value = 'create';
    inspectorTab.value = 'series';
    expandedSeriesIds.value = new Set();
    catalogPaneRef.value?.collapseAllSystems();
    searchQuery.value = '';
    favoritesSearch.value = '';
    previewSeries.value = [];
    previewError.value = '';
    originFavoriteId.value = props.initialChart?.originFavoriteId ?? null;
    originBaseline.value = null;
    pendingFocusActiveSystem.value =
        !props.initialChart &&
        Boolean(props.activeSystemId || props.activeSystemName);

    void fetchCatalogParameters();
    void fetchFavorites();

    if (props.initialChart) {
        const initial = props.initialChart;
        height.value = initial.height || 350;
        startDate.value =
            initial.startDate || shiftIsoDate(props.reportDate, -9);
        endDate.value = initial.endDate || props.reportDate;
        periodMode.value = 'custom';
        axes.value = {
            left: {
                min: normalizeNullableNumber(initial.axes?.left?.min),
                max: normalizeNullableNumber(initial.axes?.left?.max),
            },
            right: {
                min: normalizeNullableNumber(initial.axes?.right?.min),
                max: normalizeNullableNumber(initial.axes?.right?.max),
            },
            right2: {
                min: normalizeNullableNumber(initial.axes?.right2?.min),
                max: normalizeNullableNumber(initial.axes?.right2?.max),
            },
        };
        legend.value = initial.display?.legend !== false;
        xDensity.value = normalizeDensity(initial.display?.xDensity);
        yDensity.value = normalizeDensity(initial.display?.yDensity);
        showXTime.value = Boolean(initial.display?.showXTime);
        fitBarsToAxisOverride.value =
            typeof initial.display?.fitBarsToAxis === 'boolean'
                ? initial.display.fitBarsToAxis
                : null;

        const usedColors: string[] = [];
        series.value = (initial.series ?? [])
            .slice(0, MAX_SERIES)
            .map((s, idx) => {
                const color = s.color || pickNextColor(usedColors, idx);
                usedColors.push(color);
                const paramMin = normalizeNullableNumber(
                    s.parameter_min ?? s.min_val,
                );
                const paramMax = normalizeNullableNumber(
                    s.parameter_max ?? s.max_val,
                );

                return {
                    parameter_id: s.parameter_id,
                    label: s.label,
                    system_name: s.system_name || 'Sistema',
                    category: s.category ?? null,
                    unit: s.unit ?? null,
                    tag: s.tag ?? null,
                    decimals: s.decimals ?? 2,
                    chart_type: s.chart_type || 'line',
                    color,
                    stroke_width: s.stroke_width ?? 2,
                    axis_position: normalizeAxisPosition(s.axis_position),
                    smooth:
                        typeof s.smooth === 'boolean'
                            ? s.smooth
                            : (s.chart_type || 'line') === 'line',
                    min_val: null,
                    max_val: null,
                    parameter_min: paramMin,
                    parameter_max: paramMax,
                    show_limits:
                        typeof s.show_limits === 'boolean'
                            ? s.show_limits
                            : idx === 0,
                    show_points: s.show_points !== false,
                    show_values: Boolean(s.show_values),
                };
            });

        const generated = buildAutoTitle(series.value);
        manualTitle.value =
            Boolean(initial.manualTitle) ||
            (Boolean(initial.title) && initial.title !== generated);
        customTitle.value = manualTitle.value ? initial.title : '';

        return;
    }

    // Novo gráfico: abre vazio na aba Selecionar séries, período 10 dias, densidade Alta
    height.value = 350;
    periodMode.value = 'quick';
    quickDays.value = 10;
    endDate.value = props.reportDate;
    startDate.value = shiftIsoDate(props.reportDate, -9);
    manualTitle.value = false;
    customTitle.value = '';
    axes.value = {
        left: { min: null, max: null },
        right: { min: null, max: null },
        right2: { min: null, max: null },
    };
    legend.value = true;
    xDensity.value = 'high';
    yDensity.value = 'high';
    showXTime.value = false;
    fitBarsToAxisOverride.value = null;
    series.value = [];
}

// Series operations
function handleAddSeries(param: ReportParameter) {
    if (series.value.some((s) => s.parameter_id === param.id)) {
        return;
    }

    if (series.value.length >= MAX_SERIES) {
        showToast(`O gráfico aceita até ${MAX_SERIES} séries.`);

        return;
    }

    const existingColors = series.value.map((s) => s.color);
    const created = createDefaultSeries(
        param,
        series.value.length,
        existingColors,
    );
    series.value = [...series.value, created];

    const distinctUnits = new Set(
        series.value.map((s) => s.unit).filter(Boolean),
    );

    if (distinctUnits.size > 3) {
        showToast(
            'Quatro ou mais unidades: confira as escalas. Há três eixos verticais disponíveis.',
        );
    }
}

function handleSelectSingleSeries(param: ReportParameter) {
    if (
        series.value.length === 1 &&
        series.value[0].parameter_id === param.id
    ) {
        return;
    }

    requestTransition(
        () => {
            expandedSeriesIds.value = new Set();
            series.value = [createDefaultSeries(param, 0, [])];
            originFavoriteId.value = null;
            originBaseline.value = null;
            manualTitle.value = false;
            customTitle.value = '';
            axes.value = {
                left: { min: null, max: null },
                right: { min: null, max: null },
                right2: { min: null, max: null },
            };
            legend.value = true;
            xDensity.value = 'high';
            yDensity.value = 'high';
            showXTime.value = false;
            fitBarsToAxisOverride.value = null;
        },
        { confirmSingleFromMultiple: true, targetParameter: param },
    );
}

function handleRemoveSeries(parameterId: number) {
    series.value = series.value.filter((s) => s.parameter_id !== parameterId);
    const nextExpanded = new Set(expandedSeriesIds.value);
    nextExpanded.delete(parameterId);
    expandedSeriesIds.value = nextExpanded;
}

function handleMoveSeries(parameterId: number, direction: -1 | 1) {
    const idx = series.value.findIndex((s) => s.parameter_id === parameterId);
    const target = idx + direction;

    if (idx < 0 || target < 0 || target >= series.value.length) {
        return;
    }

    const copy = [...series.value];
    [copy[idx], copy[target]] = [copy[target], copy[idx]];
    series.value = copy;
}

function handleClearSelection() {
    requestTransition(() => {
        series.value = [];
        originFavoriteId.value = null;
        originBaseline.value = null;
        fitBarsToAxisOverride.value = null;
        expandedSeriesIds.value = new Set();
        showToast(
            'Seleção limpa. Você pode abrir outro favorito ou selecionar novas séries.',
        );
    });
}

function handleUpdateSeries(
    parameterId: number,
    patch: Partial<EditableSeries>,
) {
    series.value = series.value.map((s) =>
        s.parameter_id === parameterId ? { ...s, ...patch } : s,
    );
}

// Inspector expand/collapse
function handleToggleExpand(parameterId: number) {
    const next = new Set(expandedSeriesIds.value);

    if (next.has(parameterId)) {
        next.delete(parameterId);
    } else {
        next.add(parameterId);
    }

    expandedSeriesIds.value = next;
}

function handleExpandAll() {
    expandedSeriesIds.value = new Set(series.value.map((s) => s.parameter_id));
}

function handleCollapseAll() {
    expandedSeriesIds.value = new Set();
}

// Axes
function handleUpdateAxisBound(
    axis: ChartAxisPosition,
    field: 'min' | 'max',
    rawValue: string,
) {
    const nextValue = normalizeNullableNumber(rawValue);

    if (axes.value[axis][field] === nextValue) {
        return;
    }

    axes.value = {
        ...axes.value,
        [axis]: {
            ...axes.value[axis],
            [field]: nextValue,
        },
    };
}

function handleResetAxis(axis: ChartAxisPosition) {
    axes.value = {
        ...axes.value,
        [axis]: { min: null, max: null },
    };
    showToast('Escala automática restaurada.');
}

// Period controls
function handleSelectQuickDays(days: number) {
    periodMode.value = 'quick';
    quickDays.value = days;
    startDate.value = shiftIsoDate(endDate.value, -(days - 1));
}

function handleSelectCustomPeriod() {
    periodMode.value = 'custom';
}

function handleStartDateChange(value: string) {
    if (!value) {
        return;
    }

    startDate.value = value;
    periodMode.value = 'custom';
}

function handleEndDateChange(value: string) {
    if (!value) {
        return;
    }

    endDate.value = value;
    periodMode.value = 'custom';
}

// Title controls
function handleTitleInput(value: string) {
    customTitle.value = value;
    manualTitle.value = value !== autoTitle.value;
}

function handleResetTitle() {
    manualTitle.value = false;
    customTitle.value = '';
}

// Favorites operations
function buildFavoriteBaseline(template: ChartFavoriteTemplate): string {
    const opts = template.options ?? {};
    const usedColors: string[] = [];
    const mappedSeries: EditableSeries[] = template.series
        .slice(0, MAX_SERIES)
        .map((s, idx) => {
            const color = s.color || pickNextColor(usedColors, idx);
            usedColors.push(color);
            const paramMin = normalizeNullableNumber(
                s.parameter_min ?? s.min_val,
            );
            const paramMax = normalizeNullableNumber(
                s.parameter_max ?? s.max_val,
            );

            return {
                parameter_id: s.parameter_id,
                label: s.label,
                system_name: s.system_name || 'Sistema',
                category: s.category ?? null,
                unit: s.unit ?? null,
                tag: s.tag ?? null,
                decimals: s.decimals ?? 2,
                chart_type: s.chart_type || 'line',
                color,
                stroke_width: s.stroke_width ?? 2,
                axis_position: normalizeAxisPosition(s.axis_position),
                smooth:
                    typeof s.smooth === 'boolean'
                        ? s.smooth
                        : (s.chart_type || 'line') === 'line',
                min_val: null,
                max_val: null,
                parameter_min: paramMin,
                parameter_max: paramMax,
                show_limits:
                    typeof s.show_limits === 'boolean'
                        ? s.show_limits
                        : idx === 0 && (paramMin !== null || paramMax !== null),
                show_points: s.show_points !== false,
                show_values: Boolean(s.show_values),
            };
        });

    const isManual = Boolean(opts.manual_title && opts.title);

    return buildFavoriteSettingsKey({
        series: mappedSeries,
        manualTitle: isManual,
        title: isManual ? String(opts.title ?? '') : '',
        axes: {
            left: {
                min: normalizeNullableNumber(template.axes?.left?.min),
                max: normalizeNullableNumber(template.axes?.left?.max),
            },
            right: {
                min: normalizeNullableNumber(template.axes?.right?.min),
                max: normalizeNullableNumber(template.axes?.right?.max),
            },
            right2: {
                min: normalizeNullableNumber(template.axes?.right2?.min),
                max: normalizeNullableNumber(template.axes?.right2?.max),
            },
        },
        legend: opts.legend !== false,
        xDensity: normalizeDensity(opts.x_density),
        yDensity: normalizeDensity(opts.y_density),
        showXTime: Boolean(opts.show_x_time),
        fitBarsToAxis:
            typeof opts.fit_bars_to_axis === 'boolean'
                ? opts.fit_bars_to_axis
                : null,
    });
}

function applyFavorite(template: ChartFavoriteTemplate) {
    expandedSeriesIds.value = new Set();
    const opts = template.options ?? {};
    const usedColors: string[] = [];

    series.value = template.series.slice(0, MAX_SERIES).map((s, idx) => {
        const color = s.color || pickNextColor(usedColors, idx);
        usedColors.push(color);
        const paramMin = normalizeNullableNumber(s.parameter_min ?? s.min_val);
        const paramMax = normalizeNullableNumber(s.parameter_max ?? s.max_val);

        return {
            parameter_id: s.parameter_id,
            label: s.label,
            system_name: s.system_name || 'Sistema',
            category: s.category ?? null,
            unit: s.unit ?? null,
            tag: s.tag ?? null,
            decimals: s.decimals ?? 2,
            chart_type: s.chart_type || 'line',
            color,
            stroke_width: s.stroke_width ?? 2,
            axis_position: normalizeAxisPosition(s.axis_position),
            smooth:
                typeof s.smooth === 'boolean'
                    ? s.smooth
                    : (s.chart_type || 'line') === 'line',
            min_val: null,
            max_val: null,
            parameter_min: paramMin,
            parameter_max: paramMax,
            show_limits:
                typeof s.show_limits === 'boolean'
                    ? s.show_limits
                    : idx === 0 && (paramMin !== null || paramMax !== null),
            show_points: s.show_points !== false,
            show_values: Boolean(s.show_values),
        };
    });

    axes.value = {
        left: {
            min: normalizeNullableNumber(template.axes?.left?.min),
            max: normalizeNullableNumber(template.axes?.left?.max),
        },
        right: {
            min: normalizeNullableNumber(template.axes?.right?.min),
            max: normalizeNullableNumber(template.axes?.right?.max),
        },
        right2: {
            min: normalizeNullableNumber(template.axes?.right2?.min),
            max: normalizeNullableNumber(template.axes?.right2?.max),
        },
    };

    manualTitle.value = Boolean(opts.manual_title && opts.title);
    customTitle.value = manualTitle.value ? String(opts.title ?? '') : '';
    legend.value = opts.legend !== false;
    xDensity.value = normalizeDensity(opts.x_density);
    yDensity.value = normalizeDensity(opts.y_density);
    showXTime.value = Boolean(opts.show_x_time);
    fitBarsToAxisOverride.value =
        typeof opts.fit_bars_to_axis === 'boolean'
            ? opts.fit_bars_to_axis
            : null;

    originFavoriteId.value = template.id;
    originBaseline.value = currentSettingsKey.value;
    showToast(
        'Favorito aberto na prévia. Confira os dados atuais e ajuste antes de inserir.',
    );
}

function handleOpenFavorite(template: ChartFavoriteTemplate) {
    requestTransition(() => applyFavorite(template));
}

function buildFavoritePayload(name: string, includeExpectedVersion = false) {
    return {
        name,
        is_favorite: true,
        ...(includeExpectedVersion && originFavorite.value
            ? { expected_version: originFavorite.value.version }
            : {}),
        options: {
            height: height.value,
            title: manualTitle.value ? customTitle.value : null,
            manual_title: manualTitle.value,
            legend: legend.value,
            x_density: xDensity.value,
            y_density: yDensity.value,
            show_x_time: showXTime.value,
            fit_bars_to_axis: fitBarsToAxisOverride.value,
        },
        axes: serializedAxes.value,
        series: series.value.map(serializeSeriesItem),
    };
}

function handleSaveFavoriteNew() {
    if (series.value.length === 0 || warnings.value.hasInvalidAxisRange) {
        return;
    }

    openConfirmDialog({
        title: 'Salvar gráfico favorito',
        message:
            'Informe o nome deste gráfico favorito na biblioteca da empresa (independente do título exibido no gráfico).',
        promptMode: true,
        promptLabel: 'Nome do favorito',
        promptDefault: effectiveTitle.value.slice(0, 80),
        confirmLabel: 'Salvar favorito',
        cancelLabel: 'Cancelar',
        onConfirm: async (favName) => {
            isSavingFavorite.value = true;

            try {
                const routeDef = storeChartTemplateRoute({
                    current_team: props.teamSlug,
                });
                const response = await fetch(routeDef.url, {
                    method: routeDef.method.toUpperCase(),
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken(),
                    },
                    body: JSON.stringify(buildFavoritePayload(favName, false)),
                });

                if (!response.ok) {
                    showToast('Não foi possível salvar o favorito.');

                    return;
                }

                const saved: ChartFavoriteTemplate = await response.json();
                await fetchFavorites();
                originFavoriteId.value = saved.id;
                originBaseline.value = currentSettingsKey.value;
                showToast('Novo favorito salvo na biblioteca da empresa.');
            } finally {
                isSavingFavorite.value = false;
            }
        },
    });
}

function handleUpdateFavorite() {
    const current = originFavorite.value;

    if (
        !current ||
        series.value.length === 0 ||
        !favoriteChanged.value ||
        warnings.value.hasInvalidAxisRange
    ) {
        return;
    }

    const changedComp = !favoriteSameComposition.value;
    const message = changedComp
        ? `Atualizar o favorito “${current.name}” substituindo também seus sistemas e parâmetros?\n\nEssa mudança afetará a configuração compartilhada pelos administradores da empresa. A versão anterior será preservada no histórico.`
        : `Atualizar o favorito “${current.name}” com as alterações de apresentação?\n\nA versão anterior será preservada no histórico. O período de consulta não é salvo no favorito.`;

    openConfirmDialog({
        title: 'Atualizar gráfico favorito',
        message,
        promptMode: true,
        promptLabel: 'Nome do favorito',
        promptDefault: current.name,
        confirmLabel: 'Atualizar favorito',
        cancelLabel: 'Cancelar',
        onConfirm: async (favName) => {
            isSavingFavorite.value = true;

            try {
                const routeDef = updateChartTemplateRoute({
                    current_team: props.teamSlug,
                    chart_template: current.id,
                });
                const response = await fetch(routeDef.url, {
                    method: routeDef.method.toUpperCase(),
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken(),
                    },
                    body: JSON.stringify(
                        buildFavoritePayload(favName || current.name, true),
                    ),
                });

                if (response.status === 409) {
                    const body = await response.json().catch(() => null);
                    showToast(
                        body?.message ||
                            'Conflito de versão: outro administrador atualizou este favorito.',
                    );
                    await fetchFavorites();

                    return;
                }

                if (!response.ok) {
                    showToast('Não foi possível atualizar o favorito.');

                    return;
                }

                await fetchFavorites();
                originBaseline.value = currentSettingsKey.value;
                showToast('Favorito atualizado e nova versão registrada.');
            } finally {
                isSavingFavorite.value = false;
            }
        },
    });
}

function handleRenameFavorite() {
    const current = originFavorite.value;

    if (
        !current ||
        series.value.length === 0 ||
        warnings.value.hasInvalidAxisRange
    ) {
        return;
    }

    openConfirmDialog({
        title: 'Renomear gráfico favorito',
        message:
            'Altere o nome deste favorito na biblioteca da empresa. A versão anterior será preservada no histórico.',
        promptMode: true,
        promptLabel: 'Nome do favorito',
        promptDefault: current.name,
        confirmLabel: 'Salvar nome',
        cancelLabel: 'Cancelar',
        onConfirm: async (favName) => {
            if (!favName || favName === current.name) {
                return;
            }

            isSavingFavorite.value = true;

            try {
                const routeDef = updateChartTemplateRoute({
                    current_team: props.teamSlug,
                    chart_template: current.id,
                });
                const response = await fetch(routeDef.url, {
                    method: routeDef.method.toUpperCase(),
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken(),
                    },
                    body: JSON.stringify(buildFavoritePayload(favName, true)),
                });

                if (response.status === 409) {
                    const body = await response.json().catch(() => null);
                    showToast(
                        body?.message ||
                            'Conflito de versão: outro administrador atualizou este favorito.',
                    );
                    await fetchFavorites();

                    return;
                }

                if (!response.ok) {
                    showToast('Não foi possível renomear o favorito.');

                    return;
                }

                await fetchFavorites();
                originBaseline.value = currentSettingsKey.value;
                showToast('Nome do favorito atualizado.');
            } finally {
                isSavingFavorite.value = false;
            }
        },
    });
}

function handleDeleteFavorite(template: ChartFavoriteTemplate) {
    openConfirmDialog({
        title: 'Excluir gráfico favorito',
        message: `Excluir o favorito “${template.name}” da biblioteca da empresa? A operação será registrada em auditoria.`,
        confirmLabel: 'Excluir favorito',
        cancelLabel: 'Cancelar',
        destructive: true,
        onConfirm: async () => {
            const routeDef = destroyChartTemplateRoute({
                current_team: props.teamSlug,
                chart_template: template.id,
            });
            const response = await fetch(routeDef.url, {
                method: routeDef.method.toUpperCase(),
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                },
            });

            if (response.ok) {
                if (originFavoriteId.value === template.id) {
                    originFavoriteId.value = null;
                    originBaseline.value = null;
                }

                await fetchFavorites();
                showToast('Favorito excluído da biblioteca.');
            }
        },
    });
}

function handleOpenHistory(template: ChartFavoriteTemplate) {
    historyTemplateId.value = template.id;
    historyOpen.value = true;
}

function handleRestoreVersion(
    templateId: number,
    versionId: number,
    versionNumber: number,
) {
    const target = favorites.value.find((f) => f.id === templateId);

    requestTransition(() => {
        openConfirmDialog({
            title: 'Restaurar versão anterior',
            message: `Restaurar a versão ${versionNumber} de “${target?.name ?? 'favorito'}”?\n\nA configuração atual será mantida no histórico e a restauração criará uma nova versão corrente.`,
            confirmLabel: 'Restaurar versão',
            cancelLabel: 'Cancelar',
            onConfirm: async () => {
                isRestoringVersion.value = true;

                try {
                    const routeDef = restoreChartTemplateVersionRoute({
                        current_team: props.teamSlug,
                        chart_template: templateId,
                        version: versionId,
                    });
                    const response = await fetch(routeDef.url, {
                        method: routeDef.method.toUpperCase(),
                        headers: {
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': csrfToken(),
                        },
                    });

                    if (!response.ok) {
                        showToast('Não foi possível restaurar a versão.');

                        return;
                    }

                    const restored: ChartFavoriteTemplate =
                        await response.json();
                    await fetchFavorites();
                    await historyDialogRef.value?.reload();

                    if (originFavoriteId.value === templateId) {
                        applyFavorite(restored);
                    }

                    showToast(
                        `Versão ${versionNumber} restaurada como versão ${restored.version}.`,
                    );
                } finally {
                    isRestoringVersion.value = false;
                }
            },
        });
    });
}

function handleRequestClose() {
    requestTransition(() => emit('close'));
}

function handleInsertChart() {
    if (!canInsert.value) {
        return;
    }

    emit('insert', {
        id: props.initialChart?.id ?? crypto.randomUUID(),
        title: effectiveTitle.value.trim() || 'Gráfico',
        manualTitle: manualTitle.value,
        height: height.value,
        startDate: startDate.value,
        endDate: endDate.value,
        teamSlug: props.teamSlug,
        originFavoriteId: originFavoriteId.value,
        axes: serializedAxes.value,
        display: {
            legend: legend.value,
            xDensity: xDensity.value,
            yDensity: yDensity.value,
            showXTime: showXTime.value,
            fitBarsToAxis: fitBarsToAxisOverride.value,
        },
        series: series.value.map(serializeSeriesItem),
    });
}

function handleEditSeriesShortcut() {
    libraryTab.value = 'create';
    setTimeout(() => catalogPaneRef.value?.focusSearch(), 50);
    showToast('Edite a seleção. A prévia mantém as configurações atuais.');
}

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            resetState();
        }
    },
);

watch(searchQuery, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => void fetchCatalogParameters(), 220);
});

watch(
    [series, startDate, endDate],
    () => {
        clearTimeout(previewTimer);
        previewTimer = setTimeout(() => void refreshPreview(), 220);
    },
    { deep: true },
);

onBeforeUnmount(() => {
    clearTimeout(toastTimer);
    clearTimeout(searchTimer);
    clearTimeout(previewTimer);
});
</script>

<template>
    <div
        v-if="open"
        class="fixed inset-0 z-[110] flex items-center justify-center bg-slate-950/60 p-2 backdrop-blur-xs sm:p-3"
        data-test="chart-builder"
        @click.self="handleRequestClose"
    >
        <section
            class="flex h-[95vh] max-h-[95vh] w-full max-w-[1680px] flex-col overflow-hidden rounded-2xl border border-border bg-muted/40 shadow-2xl dark:bg-slate-950"
        >
            <!-- Barra superior do modal -->
            <header
                class="flex shrink-0 items-center justify-between gap-3 border-b border-border bg-card px-4 py-2.5"
            >
                <div class="flex min-w-0 items-center gap-2.5">
                    <span
                        class="grid size-8 shrink-0 place-items-center rounded-lg bg-sky-100 text-sky-700 dark:bg-sky-950 dark:text-sky-300"
                    >
                        <BarChart3 class="size-4" />
                    </span>
                    <div class="min-w-0">
                        <h1 class="truncate text-sm font-bold text-foreground">
                            {{
                                initialChart ? 'Editar gráfico' : 'Novo gráfico'
                            }}
                        </h1>
                        <p class="truncate text-[11px] text-muted-foreground">
                            Monte séries ou reutilize favoritos da empresa com
                            prévia interativa
                        </p>
                    </div>
                </div>

                <button
                    type="button"
                    data-test="close-chart-builder"
                    title="Fechar"
                    class="grid size-8 shrink-0 place-items-center rounded-lg border border-transparent text-muted-foreground hover:border-border hover:bg-muted hover:text-foreground"
                    @click="handleRequestClose"
                >
                    <X class="size-4" />
                </button>
            </header>

            <!-- Workspace em 3 colunas (V29) -->
            <div
                class="grid min-h-0 flex-1 grid-cols-1 gap-2.5 overflow-y-auto p-2.5 lg:grid-cols-[290px_minmax(0,1fr)_300px] lg:overflow-hidden"
            >
                <ChartCatalogPane
                    ref="catalogPaneRef"
                    :library-tab="libraryTab"
                    :search-query="searchQuery"
                    :favorites-search="favoritesSearch"
                    :is-searching="isSearching"
                    :is-loading-favorites="isLoadingFavorites"
                    :catalog-parameters="catalogParameters"
                    :selected-series="series"
                    :favorites="favorites"
                    :origin-favorite-id="originFavoriteId"
                    :origin-favorite-name="originFavorite?.name ?? ''"
                    @update:library-tab="libraryTab = $event"
                    @update:search-query="searchQuery = $event"
                    @update:favorites-search="favoritesSearch = $event"
                    @add-series="handleAddSeries"
                    @select-single="handleSelectSingleSeries"
                    @remove-series="handleRemoveSeries"
                    @move-series="handleMoveSeries"
                    @clear-selection="handleClearSelection"
                    @open-favorite="handleOpenFavorite"
                    @open-history="handleOpenHistory"
                    @delete-favorite="handleDeleteFavorite"
                />

                <ChartPreviewStage
                    :is-editing-existing="Boolean(initialChart)"
                    :period-mode="periodMode"
                    :quick-days="quickDays"
                    :start-date="startDate"
                    :end-date="endDate"
                    :period-days="periodDays"
                    :period-valid="periodValid"
                    :series="series"
                    :preview-series="previewSeries"
                    :is-previewing="isPreviewing"
                    :preview-error="previewError"
                    :axes="serializedAxes"
                    :display="displayOptions"
                    :chart-title="effectiveTitle"
                    :manual-title="manualTitle"
                    :origin-favorite="originFavorite"
                    :favorite-changed="favoriteChanged"
                    :favorite-same-composition="favoriteSameComposition"
                    :is-saving-favorite="isSavingFavorite"
                    :warnings="warnings"
                    :can-insert="canInsert"
                    @select-quick-days="handleSelectQuickDays"
                    @select-custom-period="handleSelectCustomPeriod"
                    @update:start-date="handleStartDateChange"
                    @update:end-date="handleEndDateChange"
                    @update:chart-title="handleTitleInput"
                    @reset-title="handleResetTitle"
                    @edit-series="handleEditSeriesShortcut"
                    @save-favorite-new="handleSaveFavoriteNew"
                    @update-favorite="handleUpdateFavorite"
                    @rename-favorite="handleRenameFavorite"
                    @go-axis-tab="inspectorTab = 'axis'"
                    @insert="handleInsertChart"
                />

                <ChartInspectorPane
                    :active-tab="inspectorTab"
                    :series="series"
                    :preview-series="previewSeries"
                    :axes="axes"
                    :legend="legend"
                    :x-density="xDensity"
                    :y-density="yDensity"
                    :show-x-time="showXTime"
                    :fit-bars-to-axis="effectiveFitBarsToAxis"
                    :fit-bars-to-axis-auto="fitBarsToAxisIsAuto"
                    :expanded-ids="expandedSeriesIds"
                    @update:active-tab="inspectorTab = $event"
                    @toggle-expand="handleToggleExpand"
                    @expand-all="handleExpandAll"
                    @collapse-all="handleCollapseAll"
                    @update-series="handleUpdateSeries"
                    @update-axis-bound="handleUpdateAxisBound"
                    @reset-axis="handleResetAxis"
                    @update:legend="legend = $event"
                    @update:x-density="xDensity = $event"
                    @update:y-density="yDensity = $event"
                    @update:show-x-time="showXTime = $event"
                    @update:fit-bars-to-axis="fitBarsToAxisOverride = $event"
                />
            </div>

            <!-- Toast -->
            <div
                v-if="toastMessage"
                role="status"
                aria-live="polite"
                class="pointer-events-none fixed bottom-5 left-1/2 z-[140] -translate-x-1/2 rounded-lg bg-slate-800 px-4 py-2 text-xs font-medium text-white shadow-xl"
            >
                {{ toastMessage }}
            </div>
        </section>

        <ChartFavoriteHistoryDialog
            ref="historyDialogRef"
            :open="historyOpen"
            :team-slug="teamSlug"
            :template-id="historyTemplateId"
            :is-restoring="isRestoringVersion"
            @close="historyOpen = false"
            @restore="handleRestoreVersion"
        />

        <ChartConfirmDialog
            :open="confirmState.open"
            :title="confirmState.title"
            :message="confirmState.message"
            :confirm-label="confirmState.confirmLabel"
            :cancel-label="confirmState.cancelLabel"
            :destructive="confirmState.destructive"
            :prompt-mode="confirmState.promptMode"
            :prompt-label="confirmState.promptLabel"
            :prompt-default="confirmState.promptDefault"
            @cancel="closeConfirmDialog"
            @confirm="handleConfirmSubmit"
        />
    </div>
</template>
