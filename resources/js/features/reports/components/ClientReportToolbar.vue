<script setup lang="ts">
import {
    ArrowUpRight,
    ChevronDown,
    ChevronsDown,
    ChevronsUp,
    ListChecks,
    MessageSquare,
    PanelTopClose,
    RotateCcw,
    Search,
    SlidersHorizontal,
    Table2,
    User,
} from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import type { ReportCommentRevisionEntry } from '@/features/reports/components/ClientReportCommentsSection.vue';
import ClientReportSummaryPanel from '@/features/reports/components/ClientReportSummaryPanel.vue';
import type { SummarySystemRow } from '@/features/reports/components/ClientReportSummaryPanel.vue';
import {
    formatDateTimeBr,
    formatPercentBr,
    PARAMETER_CATEGORY_CODES,
    PARAMETER_CATEGORY_META,
} from '@/features/reports/reportMetrics';
import type { ParameterCategoryCode } from '@/features/reports/types';

export interface ViewPreferences {
    tableFont: number;
    technicalFont: number;
    categories: Record<ParameterCategoryCode, boolean>;
    showTags: boolean;
    showMean: boolean;
    showCharts: boolean;
}

export interface CentralCommentEntry {
    id: number;
    systemId: number;
    systemName: string;
    author: string;
    isConsucal: boolean;
    body: string;
    createdAt: string;
    updatedAt?: string | null;
    history?: ReportCommentRevisionEntry[];
}

const props = withDefaults(
    defineProps<{
        dateReference: string;
        preferences: ViewPreferences;
        summaryRows: SummarySystemRow[];
        summaryTotals: {
            total: number;
            eligible: number;
            deviations: number;
        };
        centralComments: CentralCommentEntry[];
        unreadCommentsCount?: number;
        toolsCollapsed?: boolean;
    }>(),
    {
        unreadCommentsCount: 0,
        toolsCollapsed: false,
    },
);

const emit = defineEmits<{
    'update:preferences': [prefs: ViewPreferences];
    'update:toolsCollapsed': [collapsed: boolean];
    setViewMode: [mode: 'all' | 'none' | 'compact'];
    setChartsCollapsed: [collapsed: boolean];
    resetPreferences: [];
    navigateSystem: [systemId: number];
    centralOpened: [];
}>();

interface DropdownMenuLayout {
    maxHeight: number;
    placement: 'bottom' | 'top';
}

const MENU_OFFSET = 8;
const MENU_VIEWPORT_MARGIN = 16;
const MENU_MIN_FLIP_THRESHOLD = 220;

const viewMenuOpen = ref(false);
const navigateMenuOpen = ref(false);
const summaryOpen = ref(false);
const centralOpen = ref(false);
const systemSearch = ref('');

const viewMenuRef = ref<HTMLElement | null>(null);
const navigateMenuRef = ref<HTMLElement | null>(null);
const toolsContentRef = ref<HTMLElement | null>(null);

const viewMenuLayout = ref<DropdownMenuLayout>({
    maxHeight: 420,
    placement: 'bottom',
});
const navigateMenuLayout = ref<DropdownMenuLayout>({
    maxHeight: 360,
    placement: 'bottom',
});

const overallConformity = computed(() =>
    formatPercentBr(
        props.summaryTotals.eligible - props.summaryTotals.deviations,
        props.summaryTotals.eligible,
    ),
);

const filteredNavSystems = computed(() => {
    const q = systemSearch.value
        .trim()
        .toLocaleLowerCase('pt-BR')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '');

    if (!q) {
        return props.summaryRows;
    }

    return props.summaryRows.filter((row) =>
        row.name
            .toLocaleLowerCase('pt-BR')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .includes(q),
    );
});

const blocksWithCommentsCount = computed(
    () => new Set(props.centralComments.map((c) => c.systemId)).size,
);

function formatCentralTimestamp(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    const parsed = new Date(value);

    if (Number.isNaN(parsed.getTime())) {
        return formatDateTimeBr(value);
    }

    const day = String(parsed.getDate()).padStart(2, '0');
    const month = String(parsed.getMonth() + 1).padStart(2, '0');
    const year = parsed.getFullYear();
    const hours = String(parsed.getHours()).padStart(2, '0');
    const minutes = String(parsed.getMinutes()).padStart(2, '0');

    return `${day}/${month}/${year} · ${hours}h${minutes}`;
}

function toggleCentral(): void {
    centralOpen.value = !centralOpen.value;

    if (centralOpen.value) {
        emit('centralOpened');
    }
}

const latestCommentDate = computed(() => {
    if (props.centralComments.length === 0) {
        return null;
    }

    const sorted = [...props.centralComments].sort((a, b) =>
        (b.updatedAt || b.createdAt).localeCompare(a.updatedAt || a.createdAt),
    );

    return formatCentralTimestamp(sorted[0].updatedAt || sorted[0].createdAt);
});

const orderedCentralComments = computed(() =>
    [...props.centralComments].sort((a, b) =>
        (b.updatedAt || b.createdAt).localeCompare(a.updatedAt || a.createdAt),
    ),
);

const TABLE_COLUMN_OPTIONS: Array<{
    key: 'showTags' | 'showMean' | 'showCharts';
    label: string;
    testId: string;
}> = [
    { key: 'showTags', label: 'Exibir TAGs', testId: 'toggle-show-tags' },
    { key: 'showMean', label: 'Exibir Média', testId: 'toggle-show-mean' },
    {
        key: 'showCharts',
        label: 'Exibir Gráficos',
        testId: 'toggle-show-charts',
    },
];

function updatePref<K extends keyof ViewPreferences>(
    key: K,
    value: ViewPreferences[K],
) {
    emit('update:preferences', {
        ...props.preferences,
        [key]: value,
    });
}

function toggleCategory(code: ParameterCategoryCode) {
    emit('update:preferences', {
        ...props.preferences,
        categories: {
            ...props.preferences.categories,
            [code]: !props.preferences.categories[code],
        },
    });
}

function computeDropdownMenuLayout(
    container: HTMLElement | null,
): DropdownMenuLayout {
    const viewportHeight = window.innerHeight;

    if (!container) {
        return {
            maxHeight: Math.max(
                120,
                Math.floor(viewportHeight - MENU_VIEWPORT_MARGIN * 2),
            ),
            placement: 'bottom',
        };
    }

    const rect = container.getBoundingClientRect();
    const availableBelow = Math.floor(
        viewportHeight - rect.bottom - MENU_OFFSET - MENU_VIEWPORT_MARGIN,
    );
    const availableAbove = Math.floor(
        rect.top - MENU_OFFSET - MENU_VIEWPORT_MARGIN,
    );

    const openAbove =
        availableBelow < MENU_MIN_FLIP_THRESHOLD &&
        availableAbove > availableBelow;
    const availableSpace = openAbove ? availableAbove : availableBelow;

    return {
        maxHeight: Math.max(80, availableSpace),
        placement: openAbove ? 'top' : 'bottom',
    };
}

function syncOpenMenuLayouts(): void {
    if (viewMenuOpen.value) {
        viewMenuLayout.value = computeDropdownMenuLayout(viewMenuRef.value);
    }

    if (navigateMenuOpen.value) {
        navigateMenuLayout.value = computeDropdownMenuLayout(
            navigateMenuRef.value,
        );
    }
}

function toggleViewMenu(): void {
    const nextOpen = !viewMenuOpen.value;
    viewMenuOpen.value = nextOpen;

    if (nextOpen) {
        navigateMenuOpen.value = false;
        viewMenuLayout.value = computeDropdownMenuLayout(viewMenuRef.value);
    }
}

function toggleNavigateMenu(): void {
    const nextOpen = !navigateMenuOpen.value;
    navigateMenuOpen.value = nextOpen;

    if (nextOpen) {
        viewMenuOpen.value = false;
        navigateMenuLayout.value = computeDropdownMenuLayout(
            navigateMenuRef.value,
        );
    }
}

function closeMenus() {
    viewMenuOpen.value = false;
    navigateMenuOpen.value = false;
}

function toggleTools() {
    closeMenus();
    emit('update:toolsCollapsed', !props.toolsCollapsed);
}

function handleNavigateFromMenu(systemId: number) {
    closeMenus();
    summaryOpen.value = false;
    centralOpen.value = false;
    emit('navigateSystem', systemId);
}

defineExpose({
    toolsContentRef,
    closeMenus,
});

function handleClickOutside(event: MouseEvent) {
    const target = event.target as Node;

    if (
        viewMenuOpen.value &&
        viewMenuRef.value &&
        !viewMenuRef.value.contains(target)
    ) {
        viewMenuOpen.value = false;
    }

    if (
        navigateMenuOpen.value &&
        navigateMenuRef.value &&
        !navigateMenuRef.value.contains(target)
    ) {
        navigateMenuOpen.value = false;
    }
}

onMounted(() => {
    document.addEventListener('click', handleClickOutside);
    window.addEventListener('resize', syncOpenMenuLayouts);
    window.addEventListener('scroll', syncOpenMenuLayouts, { passive: true });
});

onUnmounted(() => {
    document.removeEventListener('click', handleClickOutside);
    window.removeEventListener('resize', syncOpenMenuLayouts);
    window.removeEventListener('scroll', syncOpenMenuLayouts);
});
</script>

<template>
    <nav
        aria-label="Ferramentas do relatório"
        class="relative z-30 rounded-xl border border-border bg-card/95 text-card-foreground shadow-sm backdrop-blur-sm"
    >
        <!-- Faixa superior de recolhimento -->
        <button
            type="button"
            data-test="report-tools-toggle"
            :aria-expanded="!toolsCollapsed"
            class="flex w-full items-center justify-between gap-2 px-3.5 py-1.5 text-left text-[10.5px] font-semibold text-muted-foreground transition hover:bg-muted/40"
            :class="
                toolsCollapsed
                    ? 'rounded-xl'
                    : 'rounded-t-xl border-b border-border/60'
            "
            @click="toggleTools"
        >
            <span class="inline-flex items-center gap-2">
                <SlidersHorizontal class="size-3.5" />
                <span>Ferramentas do relatório</span>
            </span>
            <span class="inline-flex items-center gap-1 font-semibold">
                <span>{{ toolsCollapsed ? 'Expandir' : 'Recolher' }}</span>
                <ChevronDown
                    class="size-3.5 transition-transform duration-200"
                    :class="toolsCollapsed ? '' : 'rotate-180'"
                />
            </span>
        </button>

        <div
            ref="toolsContentRef"
            v-show="!toolsCollapsed"
            data-test="report-tools-content"
        >
            <!-- Linha principal de ferramentas -->
            <div
                class="flex flex-wrap items-center justify-between gap-2 px-3 py-2"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <!-- Opções de Visualização -->
                    <div ref="viewMenuRef" class="relative">
                        <button
                            type="button"
                            data-test="view-options-trigger"
                            :aria-expanded="viewMenuOpen"
                            class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-border bg-background px-2.5 text-[11.5px] font-medium text-foreground transition hover:bg-muted"
                            @click="toggleViewMenu"
                        >
                            <Table2 class="size-3.5 text-muted-foreground" />
                            <span>Opções de Visualização</span>
                            <ChevronDown
                                class="size-3.5 text-muted-foreground"
                            />
                        </button>

                        <div
                            v-if="viewMenuOpen"
                            data-test="view-options-menu"
                            class="absolute left-0 z-50 w-[min(560px,calc(100vw-32px))] overflow-y-auto overscroll-contain rounded-xl border border-border bg-popover p-3 text-popover-foreground shadow-xl ring-1 ring-border/50"
                            :class="
                                viewMenuLayout.placement === 'top'
                                    ? 'bottom-full mb-2'
                                    : 'top-full mt-2'
                            "
                            :style="{
                                maxHeight: `${viewMenuLayout.maxHeight}px`,
                            }"
                        >
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <!-- Coluna 1: Visualização das tabelas + Fontes -->
                                <div class="space-y-1">
                                    <div
                                        class="px-1.5 pb-1 text-[10px] font-bold tracking-wider text-muted-foreground uppercase"
                                    >
                                        Visualização das tabelas
                                    </div>
                                    <button
                                        type="button"
                                        class="flex w-full items-start gap-2 rounded-lg px-2 py-2 text-left text-xs transition hover:bg-muted"
                                        @click="
                                            emit('setViewMode', 'all');
                                            viewMenuOpen = false;
                                        "
                                    >
                                        <ChevronsDown
                                            class="mt-0.5 size-4 shrink-0 text-primary"
                                        />
                                        <span>
                                            <strong class="block font-semibold">
                                                Exibir todas as tabelas
                                            </strong>
                                            <small
                                                class="text-[11px] text-muted-foreground"
                                            >
                                                Resultados e considerações da
                                                Consucal
                                            </small>
                                        </span>
                                    </button>
                                    <button
                                        type="button"
                                        class="flex w-full items-start gap-2 rounded-lg px-2 py-2 text-left text-xs transition hover:bg-muted"
                                        @click="
                                            emit('setViewMode', 'none');
                                            viewMenuOpen = false;
                                        "
                                    >
                                        <ChevronsUp
                                            class="mt-0.5 size-4 shrink-0 text-primary"
                                        />
                                        <span>
                                            <strong class="block font-semibold">
                                                Ocultar todas as tabelas
                                            </strong>
                                            <small
                                                class="text-[11px] text-muted-foreground"
                                            >
                                                Manter as considerações da
                                                Consucal
                                            </small>
                                        </span>
                                    </button>
                                    <button
                                        type="button"
                                        class="flex w-full items-start gap-2 rounded-lg px-2 py-2 text-left text-xs transition hover:bg-muted"
                                        @click="
                                            emit('setViewMode', 'compact');
                                            viewMenuOpen = false;
                                        "
                                    >
                                        <PanelTopClose
                                            class="mt-0.5 size-4 shrink-0 text-primary"
                                        />
                                        <span>
                                            <strong class="block font-semibold">
                                                Ocultar todo o conteúdo
                                            </strong>
                                            <small
                                                class="text-[11px] text-muted-foreground"
                                            >
                                                Apenas títulos e indicadores;
                                                oculta também os comentários
                                            </small>
                                        </span>
                                    </button>

                                    <hr class="my-2 border-border" />

                                    <div
                                        class="px-1.5 pb-1 text-[10px] font-bold tracking-wider text-muted-foreground uppercase"
                                    >
                                        Visualização dos gráficos
                                    </div>
                                    <button
                                        type="button"
                                        data-test="expand-all-report-charts"
                                        class="flex w-full items-start gap-2 rounded-lg px-2 py-2 text-left text-xs transition hover:bg-muted"
                                        @click="
                                            emit('setChartsCollapsed', false);
                                            viewMenuOpen = false;
                                        "
                                    >
                                        <ChevronsDown
                                            class="mt-0.5 size-4 shrink-0 text-primary"
                                        />
                                        <span>
                                            <strong class="block font-semibold">
                                                Expandir todos os gráficos
                                            </strong>
                                            <small
                                                class="text-[11px] text-muted-foreground"
                                            >
                                                Exibe todos os gráficos das
                                                considerações
                                            </small>
                                        </span>
                                    </button>
                                    <button
                                        type="button"
                                        data-test="collapse-all-report-charts"
                                        class="flex w-full items-start gap-2 rounded-lg px-2 py-2 text-left text-xs transition hover:bg-muted"
                                        @click="
                                            emit('setChartsCollapsed', true);
                                            viewMenuOpen = false;
                                        "
                                    >
                                        <ChevronsUp
                                            class="mt-0.5 size-4 shrink-0 text-primary"
                                        />
                                        <span>
                                            <strong class="block font-semibold">
                                                Minimizar todos os gráficos
                                            </strong>
                                            <small
                                                class="text-[11px] text-muted-foreground"
                                            >
                                                Recolhe os gráficos mantendo os
                                                títulos visíveis
                                            </small>
                                        </span>
                                    </button>

                                    <hr class="my-2 border-border" />

                                    <div
                                        class="px-1.5 pb-1 text-[10px] font-bold tracking-wider text-muted-foreground uppercase"
                                    >
                                        Tamanho da fonte
                                    </div>
                                    <div class="space-y-2.5 px-1.5">
                                        <div>
                                            <div
                                                class="flex justify-between text-xs"
                                            >
                                                <span>Tabelas</span>
                                                <span
                                                    class="font-semibold text-primary tabular-nums"
                                                >
                                                    {{ preferences.tableFont }}
                                                    px
                                                </span>
                                            </div>
                                            <input
                                                :value="preferences.tableFont"
                                                type="range"
                                                min="11"
                                                max="16"
                                                step="1"
                                                class="mt-1 w-full cursor-pointer accent-primary"
                                                @input="
                                                    updatePref(
                                                        'tableFont',
                                                        Number(
                                                            (
                                                                $event.target as HTMLInputElement
                                                            ).value,
                                                        ),
                                                    )
                                                "
                                            />
                                        </div>
                                        <div>
                                            <div
                                                class="flex justify-between text-xs"
                                            >
                                                <span
                                                    >Considerações
                                                    Consucal</span
                                                >
                                                <span
                                                    class="font-semibold text-primary tabular-nums"
                                                >
                                                    {{
                                                        preferences.technicalFont
                                                    }}
                                                    px
                                                </span>
                                            </div>
                                            <input
                                                :value="
                                                    preferences.technicalFont
                                                "
                                                type="range"
                                                min="12"
                                                max="18"
                                                step="1"
                                                class="mt-1 w-full cursor-pointer accent-primary"
                                                @input="
                                                    updatePref(
                                                        'technicalFont',
                                                        Number(
                                                            (
                                                                $event.target as HTMLInputElement
                                                            ).value,
                                                        ),
                                                    )
                                                "
                                            />
                                        </div>
                                    </div>
                                </div>

                                <!-- Coluna 2: Tipos de Dados + Colunas -->
                                <div class="space-y-1">
                                    <div
                                        class="px-1.5 pb-1 text-[10px] font-bold tracking-wider text-muted-foreground uppercase"
                                    >
                                        Tipos de dados
                                    </div>
                                    <button
                                        v-for="code in PARAMETER_CATEGORY_CODES"
                                        :key="code"
                                        type="button"
                                        role="switch"
                                        :aria-checked="
                                            preferences.categories[code]
                                        "
                                        :data-test="`toggle-category-${code}`"
                                        class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-lg px-2 py-1.5 text-left text-xs transition hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-hidden"
                                        @click="toggleCategory(code)"
                                    >
                                        <span class="flex items-center gap-2">
                                            <span
                                                class="inline-flex min-w-9 justify-center rounded-full px-1.5 py-0.5 text-[10px] font-bold"
                                                :class="
                                                    PARAMETER_CATEGORY_META[
                                                        code
                                                    ].badgeClass
                                                "
                                            >
                                                {{ code }}
                                            </span>
                                            <span>{{
                                                PARAMETER_CATEGORY_META[code]
                                                    .label
                                            }}</span>
                                        </span>
                                        <span
                                            aria-hidden="true"
                                            class="relative inline-flex h-4 w-7 shrink-0 rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out"
                                            :class="
                                                preferences.categories[code]
                                                    ? 'bg-primary'
                                                    : 'bg-muted-foreground/30'
                                            "
                                        >
                                            <span
                                                class="pointer-events-none inline-block size-3 transform rounded-full shadow-sm ring-0 transition duration-200 ease-in-out"
                                                :class="
                                                    preferences.categories[code]
                                                        ? 'translate-x-3 bg-primary-foreground'
                                                        : 'translate-x-0 bg-white'
                                                "
                                            />
                                        </span>
                                    </button>
                                    <p
                                        class="px-2 pt-1 text-[11px] leading-snug text-muted-foreground"
                                    >
                                        Altera apenas as linhas exibidas. Os
                                        indicadores consideram todos os dados.
                                    </p>

                                    <hr class="my-2 border-border" />

                                    <div
                                        class="px-1.5 pb-1 text-[10px] font-bold tracking-wider text-muted-foreground uppercase"
                                    >
                                        Colunas da tabela
                                    </div>
                                    <button
                                        v-for="option in TABLE_COLUMN_OPTIONS"
                                        :key="option.key"
                                        type="button"
                                        role="switch"
                                        :aria-checked="preferences[option.key]"
                                        :data-test="option.testId"
                                        class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-lg px-2 py-1.5 text-left text-xs transition hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-hidden"
                                        @click="
                                            updatePref(
                                                option.key,
                                                !preferences[option.key],
                                            )
                                        "
                                    >
                                        <span>{{ option.label }}</span>
                                        <span
                                            aria-hidden="true"
                                            class="relative inline-flex h-4 w-7 shrink-0 rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out"
                                            :class="
                                                preferences[option.key]
                                                    ? 'bg-primary'
                                                    : 'bg-muted-foreground/30'
                                            "
                                        >
                                            <span
                                                class="pointer-events-none inline-block size-3 transform rounded-full shadow-sm ring-0 transition duration-200 ease-in-out"
                                                :class="
                                                    preferences[option.key]
                                                        ? 'translate-x-3 bg-primary-foreground'
                                                        : 'translate-x-0 bg-white'
                                                "
                                            />
                                        </span>
                                    </button>
                                </div>
                            </div>

                            <hr class="my-2.5 border-border" />

                            <button
                                type="button"
                                data-test="reset-view-preferences"
                                class="flex w-full items-center justify-center gap-1.5 rounded-lg border border-border bg-muted/40 px-3 py-1.5 text-xs font-semibold text-foreground transition hover:bg-muted"
                                @click="
                                    emit('resetPreferences');
                                    viewMenuOpen = false;
                                "
                            >
                                <RotateCcw class="size-3.5" />
                                <span>Restaurar padrão</span>
                            </button>
                        </div>
                    </div>

                    <!-- Ir para sistema -->
                    <div ref="navigateMenuRef" class="relative">
                        <button
                            type="button"
                            data-test="navigate-systems-trigger"
                            :aria-expanded="navigateMenuOpen"
                            class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-border bg-background px-2.5 text-[11.5px] font-medium text-foreground transition hover:bg-muted"
                            @click="toggleNavigateMenu"
                        >
                            <Search class="size-3.5 text-muted-foreground" />
                            <span>Ir para sistema</span>
                            <ChevronDown
                                class="size-3.5 text-muted-foreground"
                            />
                        </button>

                        <div
                            v-if="navigateMenuOpen"
                            data-test="navigate-systems-menu"
                            class="absolute left-0 z-50 flex w-80 max-w-[calc(100vw-32px)] flex-col overflow-hidden rounded-xl border border-border bg-popover p-3 text-popover-foreground shadow-xl ring-1 ring-border/50"
                            :class="
                                navigateMenuLayout.placement === 'top'
                                    ? 'bottom-full mb-2'
                                    : 'top-full mt-2'
                            "
                            :style="{
                                maxHeight: `${navigateMenuLayout.maxHeight}px`,
                            }"
                        >
                            <div
                                class="mb-2 shrink-0 text-[10px] font-bold tracking-wider text-muted-foreground uppercase"
                            >
                                Sistemas do relatório
                            </div>
                            <input
                                v-model="systemSearch"
                                type="search"
                                placeholder="Digite o nome do sistema…"
                                aria-label="Buscar sistema"
                                class="mb-2 h-8 w-full shrink-0 rounded-lg border border-input bg-background px-2.5 text-xs text-foreground placeholder:text-muted-foreground focus:ring-1 focus:ring-primary focus:outline-hidden"
                            />
                            <div
                                class="min-h-0 flex-1 space-y-1 overflow-y-auto overscroll-contain"
                            >
                                <button
                                    v-for="row in filteredNavSystems"
                                    :key="row.id"
                                    type="button"
                                    class="flex w-full items-center justify-between gap-2 rounded-lg px-2.5 py-2 text-left text-xs transition hover:bg-muted"
                                    @click="handleNavigateFromMenu(row.id)"
                                >
                                    <span class="min-w-0 flex-1 font-medium">
                                        {{ row.name }}
                                    </span>
                                    <span
                                        class="shrink-0 text-[11px] font-semibold"
                                        :class="
                                            row.metrics.deviations > 0
                                                ? 'text-red-600 dark:text-red-400'
                                                : 'text-muted-foreground'
                                        "
                                    >
                                        <template v-if="row.hideData">
                                            Tabela oculta
                                        </template>
                                        <template
                                            v-else-if="!row.metrics.total"
                                        >
                                            Sem dados
                                        </template>
                                        <template
                                            v-else-if="!row.metrics.eligible"
                                        >
                                            Não avaliável
                                        </template>
                                        <template v-else>
                                            {{ row.metrics.deviations }}
                                            {{
                                                row.metrics.deviations === 1
                                                    ? 'desvio'
                                                    : 'desvios'
                                            }}
                                        </template>
                                        ↗
                                    </span>
                                </button>
                                <p
                                    v-if="filteredNavSystems.length === 0"
                                    class="py-3 text-center text-xs text-muted-foreground"
                                >
                                    Nenhum sistema encontrado.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Botão Conformidade dos sistemas -->
                <button
                    type="button"
                    :aria-expanded="summaryOpen"
                    class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-border bg-background px-2.5 text-[11.5px] font-medium text-foreground transition hover:bg-muted"
                    @click="summaryOpen = !summaryOpen"
                >
                    <ListChecks class="size-3.5 text-muted-foreground" />
                    <span>Conformidade dos sistemas</span>
                    <strong
                        class="rounded bg-[var(--report-soft-blue)] px-1.5 py-0.5 text-[11.5px] font-bold text-primary tabular-nums"
                        title="Percentual dos resultados avaliáveis em conformidade"
                    >
                        {{ overallConformity }}
                    </strong>
                    <ChevronDown
                        class="size-3.5 text-muted-foreground transition-transform duration-200"
                        :class="summaryOpen ? 'rotate-180' : ''"
                    />
                </button>
            </div>

            <!-- Painel de Conformidade dos Sistemas -->
            <div v-if="summaryOpen" class="max-h-[40vh] overflow-y-auto">
                <ClientReportSummaryPanel
                    :date-reference="dateReference"
                    :rows="summaryRows"
                    :totals="summaryTotals"
                    @navigate-system="handleNavigateFromMenu"
                />
            </div>

            <!-- Central de Comentários / Respostas -->
            <section class="border-t border-[var(--report-interaction-border)]">
                <button
                    type="button"
                    :aria-expanded="centralOpen"
                    class="flex w-full items-center justify-between gap-3 bg-[var(--report-interaction-bg)] px-3.5 py-2 text-left transition hover:bg-[var(--report-interaction-hover)]"
                    :class="centralOpen ? '' : 'rounded-b-xl'"
                    @click="toggleCentral"
                >
                    <span class="flex min-w-0 flex-1 items-center gap-2.5">
                        <span
                            class="flex size-7 shrink-0 items-center justify-center rounded-md bg-[var(--report-interaction-icon)] text-[var(--report-interaction-ink)]"
                        >
                            <MessageSquare class="size-3.5" />
                        </span>
                        <span
                            class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-0.5"
                        >
                            <strong
                                class="text-[11.5px] font-semibold text-[var(--report-interaction-ink)]"
                            >
                                Comentários / Respostas
                            </strong>
                            <span
                                class="text-[11px] text-[var(--report-interaction-ink)] opacity-85"
                            >
                                <template v-if="centralComments.length > 0">
                                    {{ centralComments.length }}
                                    {{
                                        centralComments.length === 1
                                            ? 'comentário registrado'
                                            : 'comentários registrados'
                                    }}
                                    · {{ blocksWithCommentsCount }}
                                    {{
                                        blocksWithCommentsCount === 1
                                            ? 'bloco'
                                            : 'blocos'
                                    }}
                                    com interações
                                </template>
                                <template v-else>
                                    Nenhuma interação registrada
                                </template>
                            </span>
                            <span
                                v-if="latestCommentDate"
                                class="border-l border-[var(--report-interaction-border)] pl-3 text-[11px] text-[var(--report-interaction-ink)]"
                            >
                                Última interação: {{ latestCommentDate }}
                            </span>
                        </span>
                    </span>

                    <span class="flex shrink-0 items-center gap-2">
                        <span
                            v-if="unreadCommentsCount > 0"
                            data-test="central-comments-unread-badge"
                            class="rounded-full bg-[#e0ebe0] px-2 py-0.5 text-[10px] font-bold whitespace-nowrap text-[#4d6956] dark:bg-[#34463a] dark:text-[#c5d9c8]"
                        >
                            {{ unreadCommentsCount }} novo(s)
                        </span>
                        <span
                            class="inline-flex min-w-6 items-center justify-center rounded-full bg-[var(--report-interaction-count)] px-2 py-0.5 text-[11px] font-bold text-[var(--report-interaction-count-ink)]"
                        >
                            {{ centralComments.length }}
                        </span>
                        <ChevronDown
                            class="size-4 text-[var(--report-interaction-ink)] transition-transform duration-200"
                            :class="centralOpen ? 'rotate-180' : ''"
                        />
                    </span>
                </button>

                <div
                    v-if="centralOpen"
                    class="max-h-[34vh] space-y-2 overflow-y-auto border-t border-[var(--report-interaction-border)] bg-card p-3.5"
                >
                    <div
                        v-if="orderedCentralComments.length === 0"
                        class="py-4 text-center text-xs text-muted-foreground"
                    >
                        Nenhuma interação registrada neste relatório ainda.
                    </div>

                    <article
                        v-for="comment in orderedCentralComments"
                        :key="comment.id"
                        class="rounded-lg border border-[var(--report-interaction-border)] bg-[var(--report-interaction-bg)] p-3 text-xs"
                    >
                        <div
                            class="mb-2 font-bold text-[var(--report-interaction-ink)]"
                        >
                            {{ comment.systemName }}
                        </div>

                        <div class="flex items-start gap-2.5">
                            <div
                                class="flex size-[35px] shrink-0 items-center justify-center rounded-full"
                                :class="
                                    comment.isConsucal
                                        ? 'bg-[#e0e8f0] text-[#426982] dark:bg-[#344552] dark:text-[#bed5e8]'
                                        : 'bg-[#dde8df] text-[#526c5c] dark:bg-[#35433b] dark:text-[#b7cbbd]'
                                "
                                :title="comment.author"
                                aria-hidden="true"
                            >
                                <User class="size-[18px]" />
                            </div>

                            <div class="min-w-0 flex-1">
                                <div
                                    class="flex flex-wrap items-center justify-between gap-2 text-[11px]"
                                >
                                    <div
                                        class="flex flex-wrap items-baseline gap-1.5"
                                    >
                                        <strong
                                            class="font-semibold text-foreground"
                                        >
                                            {{ comment.author }}
                                        </strong>
                                        <span
                                            class="font-normal text-muted-foreground"
                                        >
                                            {{
                                                comment.isConsucal
                                                    ? 'Consucal'
                                                    : 'Cliente'
                                            }}
                                        </span>
                                    </div>
                                    <time
                                        class="text-[11px] text-muted-foreground"
                                    >
                                        {{
                                            formatCentralTimestamp(
                                                comment.history?.length
                                                    ? (comment.updatedAt ??
                                                          comment.createdAt)
                                                    : comment.createdAt,
                                            )
                                        }}
                                    </time>
                                </div>

                                <p
                                    class="mt-1 break-words whitespace-pre-wrap text-foreground/90"
                                >
                                    {{ comment.body }}
                                </p>

                                <details
                                    v-if="
                                        comment.history &&
                                        comment.history.length > 0
                                    "
                                    class="mt-2 text-[11px] text-muted-foreground"
                                >
                                    <summary
                                        class="cursor-pointer font-medium select-none hover:text-foreground"
                                    >
                                        Editado · histórico ({{
                                            comment.history.length
                                        }})
                                    </summary>
                                    <div class="mt-1.5 space-y-1.5">
                                        <div
                                            v-for="revision in comment.history"
                                            :key="revision.id"
                                            class="border-l border-border pl-2.5"
                                        >
                                            <small
                                                class="block text-[10.5px] text-muted-foreground"
                                            >
                                                {{
                                                    formatCentralTimestamp(
                                                        revision.created_at,
                                                    )
                                                }}
                                            </small>
                                            <p
                                                class="mt-0.5 break-words whitespace-pre-wrap text-foreground/80"
                                            >
                                                {{ revision.body }}
                                            </p>
                                        </div>
                                    </div>
                                </details>
                            </div>
                        </div>

                        <div class="mt-2 text-right">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 text-[11px] font-semibold text-primary hover:underline"
                                @click="
                                    handleNavigateFromMenu(comment.systemId)
                                "
                            >
                                <span>Ir para o bloco</span>
                                <ArrowUpRight class="size-3" />
                            </button>
                        </div>
                    </article>
                </div>
            </section>
        </div>
    </nav>
</template>
