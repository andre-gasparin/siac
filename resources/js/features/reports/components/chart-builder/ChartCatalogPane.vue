<script setup lang="ts">
import {
    ArrowDown,
    ArrowRightLeft,
    ArrowUp,
    Check,
    ChevronDown,
    ChevronRight,
    History,
    Info,
    Loader2,
    Plus,
    Star,
    Trash2,
    X,
} from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';
import type {
    ChartFavoriteTemplate,
    ReportParameter,
} from '@/features/reports/types';
import { MAX_SERIES, formatPtBrDateTime } from './chartBuilderHelpers';
import type { EditableSeries } from './chartBuilderHelpers';

const props = defineProps<{
    libraryTab: 'create' | 'favorites';
    searchQuery: string;
    favoritesSearch: string;
    isSearching: boolean;
    isLoadingFavorites: boolean;
    catalogParameters: ReportParameter[];
    selectedSeries: EditableSeries[];
    favorites: ChartFavoriteTemplate[];
    originFavoriteId: number | null;
    originFavoriteName: string;
}>();

const emit = defineEmits<{
    'update:libraryTab': [tab: 'create' | 'favorites'];
    'update:searchQuery': [query: string];
    'update:favoritesSearch': [query: string];
    'add-series': [parameter: ReportParameter];
    'select-single': [parameter: ReportParameter];
    'remove-series': [parameterId: number];
    'move-series': [parameterId: number, direction: -1 | 1];
    'clear-selection': [];
    'open-favorite': [favorite: ChartFavoriteTemplate];
    'open-history': [favorite: ChartFavoriteTemplate];
    'delete-favorite': [favorite: ChartFavoriteTemplate];
}>();

const searchInput = ref<HTMLInputElement | null>(null);
const scrollContainerRef = ref<HTMLElement | null>(null);
const systemGroupElements = new Map<string, HTMLElement>();
const activeHelp = ref<'series' | 'favorites' | null>(null);
const expandedSystems = ref<Set<string>>(new Set());

function setSystemGroupRef(systemName: string, el: unknown) {
    if (el instanceof HTMLElement) {
        systemGroupElements.set(systemName, el);
    } else {
        systemGroupElements.delete(systemName);
    }
}

const selectedIdSet = computed(
    () => new Set(props.selectedSeries.map((s) => s.parameter_id)),
);

const hasActiveSearch = computed(() => props.searchQuery.trim().length > 0);

const groupedCatalog = computed(() => {
    const groups: Array<{ system: string; items: ReportParameter[] }> = [];
    const map = new Map<string, ReportParameter[]>();

    for (const param of props.catalogParameters) {
        const systemName = param.system_name || 'Sistema';
        let list = map.get(systemName);

        if (!list) {
            list = [];
            map.set(systemName, list);
            groups.push({ system: systemName, items: list });
        }

        list.push(param);
    }

    return groups;
});

const filteredFavorites = computed(() => {
    const q = props.favoritesSearch.trim().toLocaleLowerCase('pt-BR');

    if (!q) {
        return props.favorites;
    }

    return props.favorites.filter((fav) => {
        const haystack = [
            fav.name,
            ...fav.series.map(
                (s) =>
                    `${s.system_name} ${s.label} ${s.category ?? ''} ${s.tag ?? ''}`,
            ),
        ]
            .join(' ')
            .toLocaleLowerCase('pt-BR');

        return haystack.includes(q);
    });
});

function categoryBadgeClass(category?: string | null): string {
    switch (category) {
        case 'ON':
            return 'bg-indigo-100 text-indigo-700 dark:bg-indigo-950/70 dark:text-indigo-300';
        case 'LAB':
            return 'bg-purple-100 text-purple-700 dark:bg-purple-950/70 dark:text-purple-300';
        case 'OP':
            return 'bg-teal-100 text-teal-800 dark:bg-teal-950/70 dark:text-teal-300';
        case 'CALC':
            return 'bg-amber-100 text-amber-800 dark:bg-amber-950/70 dark:text-amber-300';
        case 'PORT':
            return 'bg-sky-100 text-sky-800 dark:bg-sky-950/70 dark:text-sky-300';
        default:
            return 'bg-muted text-muted-foreground';
    }
}

const allSystemsExpanded = computed(
    () =>
        groupedCatalog.value.length > 0 &&
        groupedCatalog.value.every((g) => expandedSystems.value.has(g.system)),
);

const allSystemsCollapsed = computed(() => expandedSystems.value.size === 0);

function isSystemExpanded(systemName: string): boolean {
    return hasActiveSearch.value || expandedSystems.value.has(systemName);
}

function toggleSystem(systemName: string) {
    const next = new Set(expandedSystems.value);

    if (next.has(systemName)) {
        next.delete(systemName);
    } else {
        next.add(systemName);
    }

    expandedSystems.value = next;
}

function expandAllSystems() {
    expandedSystems.value = new Set(
        groupedCatalog.value.map((group) => group.system),
    );
}

function collapseAllSystems() {
    expandedSystems.value = new Set();
}

async function focusSystem(target: {
    id?: number | null;
    name?: string | null;
}): Promise<void> {
    const matched =
        (target.id != null
            ? groupedCatalog.value.find((group) =>
                  group.items.some(
                      (param) => param.monitored_system_id === target.id,
                  ),
              )
            : undefined) ??
        (target.name
            ? groupedCatalog.value.find((group) => group.system === target.name)
            : undefined);

    if (!matched) {
        expandedSystems.value = new Set();

        return;
    }

    expandedSystems.value = new Set([matched.system]);
    await nextTick();

    const container = scrollContainerRef.value;
    const groupEl = systemGroupElements.get(matched.system);

    if (container && groupEl) {
        const containerRect = container.getBoundingClientRect();
        const groupRect = groupEl.getBoundingClientRect();
        container.scrollTop += groupRect.top - containerRect.top - 8;
    }
}

function isSoleSelected(parameterId: number): boolean {
    return (
        props.selectedSeries.length === 1 &&
        props.selectedSeries[0].parameter_id === parameterId
    );
}

function toggleHelp(key: 'series' | 'favorites') {
    activeHelp.value = activeHelp.value === key ? null : key;
}

function focusSearch() {
    searchInput.value?.focus();
}

defineExpose({ focusSearch, collapseAllSystems, focusSystem });
</script>

<template>
    <aside
        class="flex min-h-0 flex-col overflow-hidden rounded-xl border border-border bg-card shadow-xs"
        data-test="chart-catalog-pane"
    >
        <div class="shrink-0 border-b border-border px-4 py-3.5">
            <span
                class="block text-[10px] font-bold tracking-wider text-muted-foreground uppercase"
            >
                Biblioteca e séries
            </span>
            <h2 class="mt-0.5 text-sm font-bold text-foreground">
                Gráficos da empresa
            </h2>
            <p class="mt-0.5 text-[11px] text-muted-foreground">
                Selecione séries ou escolha um gráfico favorito.
            </p>

            <!-- V24: Selecionar séries (esquerda, padrão) e Gráficos favoritos (direita, estrela amarela) -->
            <div
                class="mt-3 grid grid-cols-[1fr_1.12fr] gap-1 rounded-lg border border-border bg-muted/60 p-1"
                role="tablist"
                aria-label="Modo de montagem do gráfico"
            >
                <button
                    type="button"
                    role="tab"
                    data-test="library-tab-create"
                    :aria-selected="libraryTab === 'create'"
                    class="flex items-center justify-center gap-1 rounded-md px-2 py-2 text-[11px] font-bold transition"
                    :class="
                        libraryTab === 'create'
                            ? 'bg-background text-sky-800 shadow-xs dark:text-sky-300'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    @click="emit('update:libraryTab', 'create')"
                >
                    <Plus class="size-3.5" />
                    <span>Selecionar séries</span>
                </button>
                <button
                    type="button"
                    role="tab"
                    data-test="library-tab-favorites"
                    :aria-selected="libraryTab === 'favorites'"
                    class="flex items-center justify-center gap-1 rounded-md px-2 py-2 text-[11px] font-bold transition"
                    :class="
                        libraryTab === 'favorites'
                            ? 'bg-sky-700 text-white shadow-xs dark:bg-sky-700'
                            : 'bg-sky-50/70 text-sky-800 hover:bg-sky-100/70 dark:bg-sky-950/40 dark:text-sky-300'
                    "
                    @click="emit('update:libraryTab', 'favorites')"
                >
                    <Star
                        class="size-3.5 shrink-0 fill-current"
                        :class="
                            libraryTab === 'favorites'
                                ? 'text-amber-300'
                                : 'text-amber-500'
                        "
                    />
                    <span>Gráficos favoritos</span>
                </button>
            </div>
        </div>

        <div
            ref="scrollContainerRef"
            class="min-h-0 flex-1 overflow-y-auto p-3.5"
        >
            <!-- ABA SELECIONAR SÉRIES -->
            <div v-if="libraryTab === 'create'" class="space-y-3">
                <div
                    v-if="originFavoriteId && originFavoriteName"
                    class="rounded-md border-l-[3px] border-l-sky-600 bg-sky-50/80 px-2.5 py-2 text-[11px] leading-snug text-sky-900 dark:bg-sky-950/40 dark:text-sky-200"
                >
                    Editando as séries de
                    <strong>{{ originFavoriteName }}</strong
                    >. O gráfico continua carregado na prévia.
                </div>

                <div class="relative">
                    <input
                        ref="searchInput"
                        :value="searchQuery"
                        type="text"
                        data-test="catalog-search-input"
                        placeholder="Buscar sistema, parâmetro ou TAG…"
                        aria-label="Buscar parâmetros"
                        class="w-full rounded-lg border border-input bg-background px-3 py-2 text-xs text-foreground placeholder:text-muted-foreground focus:border-sky-600 focus:ring-1 focus:ring-sky-600 focus:outline-none"
                        @input="
                            emit(
                                'update:searchQuery',
                                ($event.target as HTMLInputElement).value,
                            )
                        "
                    />
                    <Loader2
                        v-if="isSearching"
                        class="pointer-events-none absolute top-2.5 right-2.5 size-3.5 animate-spin text-muted-foreground"
                    />
                </div>

                <!-- Séries selecionadas -->
                <div>
                    <div class="mb-1.5 flex items-center justify-between gap-2">
                        <span
                            class="text-[10px] font-bold tracking-wider text-muted-foreground uppercase"
                        >
                            Séries selecionadas
                        </span>
                        <div class="flex items-center gap-2">
                            <span
                                class="text-[11px] font-bold text-foreground"
                                data-test="selected-series-count"
                            >
                                {{ selectedSeries.length }}/{{ MAX_SERIES }}
                            </span>
                            <button
                                v-if="selectedSeries.length > 0"
                                type="button"
                                data-test="clear-selection-btn"
                                class="rounded px-1.5 py-0.5 text-[11px] font-medium text-muted-foreground hover:bg-muted hover:text-foreground"
                                @click="emit('clear-selection')"
                            >
                                Limpar
                            </button>
                        </div>
                    </div>

                    <div
                        v-if="selectedSeries.length === 0"
                        class="rounded-lg border border-dashed border-border px-3 py-4 text-center text-[11px] text-muted-foreground"
                    >
                        Nenhuma série selecionada.
                    </div>

                    <div
                        v-else
                        class="max-h-56 space-y-1.5 overflow-y-auto pr-0.5"
                    >
                        <div
                            v-for="(item, idx) in selectedSeries"
                            :key="item.parameter_id"
                            data-test="selected-series-item"
                            class="flex items-start gap-2 rounded-lg border border-border bg-background p-2"
                        >
                            <span
                                class="mt-1 size-2.5 shrink-0 rounded-full"
                                :style="{ backgroundColor: item.color }"
                            />
                            <div class="min-w-0 flex-1">
                                <div
                                    class="flex flex-wrap items-center gap-1 text-[11px] leading-tight font-semibold text-foreground"
                                >
                                    <span class="truncate">{{
                                        item.label
                                    }}</span>
                                    <span
                                        v-if="item.category"
                                        class="rounded px-1.5 py-0.5 text-[9px] font-bold"
                                        :class="
                                            categoryBadgeClass(item.category)
                                        "
                                    >
                                        {{ item.category }}
                                    </span>
                                </div>
                                <div
                                    class="mt-0.5 truncate text-[10px] text-muted-foreground"
                                >
                                    <strong
                                        class="font-semibold text-sky-800 dark:text-sky-300"
                                        >{{ item.system_name }}</strong
                                    >
                                    <template v-if="item.unit">
                                        · {{ item.unit }}
                                    </template>
                                </div>
                            </div>
                            <div class="flex shrink-0 items-center gap-0.5">
                                <button
                                    type="button"
                                    :disabled="idx === 0"
                                    title="Subir"
                                    class="grid size-5 place-items-center rounded text-muted-foreground hover:bg-muted hover:text-foreground disabled:opacity-30"
                                    @click="
                                        emit(
                                            'move-series',
                                            item.parameter_id,
                                            -1,
                                        )
                                    "
                                >
                                    <ArrowUp class="size-3" />
                                </button>
                                <button
                                    type="button"
                                    :disabled="
                                        idx === selectedSeries.length - 1
                                    "
                                    title="Descer"
                                    class="grid size-5 place-items-center rounded text-muted-foreground hover:bg-muted hover:text-foreground disabled:opacity-30"
                                    @click="
                                        emit(
                                            'move-series',
                                            item.parameter_id,
                                            1,
                                        )
                                    "
                                >
                                    <ArrowDown class="size-3" />
                                </button>
                                <button
                                    type="button"
                                    data-test="remove-selected-series"
                                    title="Remover série"
                                    class="grid size-5 place-items-center rounded text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-950/50"
                                    @click="
                                        emit('remove-series', item.parameter_id)
                                    "
                                >
                                    <X class="size-3.5" />
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Parâmetros disponíveis -->
                <div>
                    <div class="mb-1.5 flex items-center justify-between gap-2">
                        <div class="flex items-center gap-1.5">
                            <span
                                class="text-[10px] font-bold tracking-wider text-muted-foreground uppercase"
                            >
                                Parâmetros disponíveis
                            </span>
                            <button
                                type="button"
                                title="Como montar o gráfico"
                                class="grid size-4 place-items-center rounded-full border border-sky-300 bg-sky-50 text-sky-700 hover:bg-sky-100 dark:border-sky-800 dark:bg-sky-950 dark:text-sky-300"
                                @click="toggleHelp('series')"
                            >
                                <Info class="size-2.5" />
                            </button>
                        </div>
                        <span class="text-[10px] text-muted-foreground">
                            {{ catalogParameters.length }} parâmetros
                        </span>
                    </div>

                    <div
                        v-if="groupedCatalog.length > 0"
                        class="mb-2 flex items-center justify-end gap-1"
                    >
                        <button
                            type="button"
                            data-test="expand-all-systems"
                            :disabled="allSystemsExpanded || hasActiveSearch"
                            class="rounded-md border border-border bg-muted/40 px-2 py-0.5 text-[10px] font-bold text-sky-800 transition hover:bg-muted disabled:opacity-40 dark:text-sky-300"
                            @click="expandAllSystems"
                        >
                            Expandir tudo
                        </button>
                        <button
                            type="button"
                            data-test="collapse-all-systems"
                            :disabled="allSystemsCollapsed || hasActiveSearch"
                            class="rounded-md border border-border bg-muted/40 px-2 py-0.5 text-[10px] font-bold text-sky-800 transition hover:bg-muted disabled:opacity-40 dark:text-sky-300"
                            @click="collapseAllSystems"
                        >
                            Compactar tudo
                        </button>
                    </div>

                    <div
                        v-if="activeHelp === 'series'"
                        class="mb-2 rounded-lg border border-sky-200 bg-sky-50/80 p-2.5 text-[11px] leading-relaxed text-sky-950 dark:border-sky-800 dark:bg-sky-950/50 dark:text-sky-100"
                    >
                        Use <strong>+</strong> para acrescentar o parâmetro ao
                        gráfico ou o botão de <strong>substituir</strong> para
                        remover todas as séries atuais e manter apenas o
                        parâmetro escolhido. Com 3 ou mais séries selecionadas,
                        a substituição exige confirmação.
                    </div>

                    <div
                        v-if="groupedCatalog.length === 0 && !isSearching"
                        class="rounded-lg border border-dashed border-border p-4 text-center text-xs text-muted-foreground"
                    >
                        Nenhum parâmetro encontrado.
                    </div>

                    <div v-else class="space-y-2">
                        <div
                            v-for="group in groupedCatalog"
                            :key="group.system"
                            :ref="(el) => setSystemGroupRef(group.system, el)"
                            data-test="catalog-system-group"
                            :data-system-name="group.system"
                            class="overflow-hidden rounded-lg border border-border bg-background"
                        >
                            <button
                                type="button"
                                data-test="catalog-system-toggle"
                                :aria-expanded="isSystemExpanded(group.system)"
                                class="flex w-full items-center justify-between gap-2 bg-sky-50/80 px-2.5 py-2 text-left text-[11px] font-bold text-sky-900 transition hover:bg-sky-100/80 dark:bg-sky-950/40 dark:text-sky-200 dark:hover:bg-sky-950/70"
                                @click="toggleSystem(group.system)"
                            >
                                <span class="flex min-w-0 items-center gap-1.5">
                                    <ChevronDown
                                        v-if="isSystemExpanded(group.system)"
                                        class="size-3.5 shrink-0"
                                    />
                                    <ChevronRight
                                        v-else
                                        class="size-3.5 shrink-0"
                                    />
                                    <span class="truncate">{{
                                        group.system
                                    }}</span>
                                </span>
                                <span
                                    class="shrink-0 rounded bg-sky-100/80 px-1.5 py-0.5 text-[9.5px] font-semibold text-sky-800 dark:bg-sky-900/60 dark:text-sky-300"
                                >
                                    {{ group.items.length }}
                                </span>
                            </button>
                            <div
                                v-if="isSystemExpanded(group.system)"
                                class="divide-y divide-border/70 border-t border-border"
                            >
                                <div
                                    v-for="param in group.items"
                                    :key="param.id"
                                    data-test="chart-parameter-option"
                                    class="flex items-center gap-2 px-2.5 py-2 text-left transition"
                                    :class="
                                        selectedIdSet.has(param.id)
                                            ? 'bg-emerald-50/70 dark:bg-emerald-950/30'
                                            : ''
                                    "
                                >
                                    <div
                                        class="flex shrink-0 items-center gap-1"
                                    >
                                        <span
                                            v-if="selectedIdSet.has(param.id)"
                                            title="Série já adicionada"
                                            class="grid size-6 shrink-0 place-items-center rounded-md bg-emerald-100 text-emerald-700 dark:bg-emerald-900/60 dark:text-emerald-300"
                                        >
                                            <Check class="size-3.5" />
                                        </span>
                                        <button
                                            v-else
                                            type="button"
                                            data-test="add-parameter-btn"
                                            :aria-label="`Adicionar ${param.name} como série ao gráfico`"
                                            title="Adicionar série"
                                            class="grid size-6 shrink-0 place-items-center rounded-md border border-sky-300 bg-sky-50 text-sky-700 transition hover:border-sky-500 hover:bg-sky-100 dark:border-sky-800 dark:bg-sky-950/60 dark:text-sky-300"
                                            @click="emit('add-series', param)"
                                        >
                                            <Plus class="size-3.5" />
                                        </button>
                                        <button
                                            type="button"
                                            data-test="replace-parameter-btn"
                                            :disabled="isSoleSelected(param.id)"
                                            :aria-label="`Substituir todas as séries por ${param.name}`"
                                            title="Substituir todas as séries por este parâmetro"
                                            class="grid size-6 shrink-0 place-items-center rounded-md border border-border bg-muted/50 text-muted-foreground transition hover:border-amber-400 hover:bg-amber-50 hover:text-amber-700 disabled:cursor-not-allowed disabled:opacity-40 dark:hover:border-amber-700 dark:hover:bg-amber-950/60 dark:hover:text-amber-300"
                                            @click="
                                                emit('select-single', param)
                                            "
                                        >
                                            <ArrowRightLeft class="size-3.5" />
                                        </button>
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <strong
                                            class="block truncate text-xs font-semibold text-foreground"
                                        >
                                            {{ param.name }}
                                        </strong>
                                        <small
                                            class="block truncate text-[10px] text-muted-foreground"
                                        >
                                            <template v-if="param.tag">
                                                TAG: {{ param.tag }}
                                            </template>
                                            <template
                                                v-if="param.tag && param.unit"
                                            >
                                                ·
                                            </template>
                                            <template v-if="param.unit">
                                                {{ param.unit }}
                                            </template>
                                        </small>
                                    </div>
                                    <span
                                        v-if="param.category"
                                        class="shrink-0 rounded px-1.5 py-0.5 text-[9px] font-bold"
                                        :class="
                                            categoryBadgeClass(param.category)
                                        "
                                    >
                                        {{ param.category }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ABA GRÁFICOS FAVORITOS -->
            <div v-else class="space-y-3" data-test="favorites-pane">
                <div>
                    <div class="mb-1.5 flex items-center gap-1.5">
                        <label
                            for="search-favorites-input"
                            class="text-[11px] font-bold text-foreground/80"
                        >
                            Pesquisar favoritos
                        </label>
                        <button
                            type="button"
                            title="Informações sobre favoritos"
                            class="grid size-4 place-items-center rounded-full border border-sky-300 bg-sky-50 text-sky-700 hover:bg-sky-100 dark:border-sky-800 dark:bg-sky-950 dark:text-sky-300"
                            @click="toggleHelp('favorites')"
                        >
                            <Info class="size-2.5" />
                        </button>
                    </div>

                    <div
                        v-if="activeHelp === 'favorites'"
                        class="mb-2 rounded-lg border border-sky-200 bg-sky-50/80 p-2.5 text-[11px] leading-relaxed text-sky-950 dark:border-sky-800 dark:bg-sky-950/50 dark:text-sky-100"
                    >
                        Os favoritos pertencem à empresa e são ordenados pela
                        ordem dos sistemas cadastrados. Clicar no cartão carrega
                        o gráfico na prévia mantendo o período atual.
                    </div>

                    <input
                        id="search-favorites-input"
                        :value="favoritesSearch"
                        type="text"
                        data-test="favorites-search-input"
                        placeholder="Nome, sistema ou parâmetro…"
                        class="w-full rounded-lg border border-input bg-background px-3 py-2 text-xs text-foreground placeholder:text-muted-foreground focus:border-sky-600 focus:ring-1 focus:ring-sky-600 focus:outline-none"
                        @input="
                            emit(
                                'update:favoritesSearch',
                                ($event.target as HTMLInputElement).value,
                            )
                        "
                    />
                </div>

                <div
                    class="flex items-center justify-between text-[11px] text-muted-foreground"
                >
                    <span>
                        <strong class="text-foreground">{{
                            filteredFavorites.length
                        }}</strong>
                        {{
                            filteredFavorites.length === 1
                                ? 'gráfico disponível'
                                : 'gráficos disponíveis'
                        }}
                    </span>
                </div>

                <div
                    v-if="isLoadingFavorites"
                    class="flex items-center justify-center py-8 text-xs text-muted-foreground"
                >
                    <Loader2 class="mr-2 size-4 animate-spin" />
                    Carregando favoritos…
                </div>

                <div
                    v-else-if="filteredFavorites.length === 0"
                    class="rounded-lg border border-dashed border-border bg-muted/30 p-4 text-xs leading-relaxed text-muted-foreground"
                >
                    Nenhum favorito encontrado. Tente outra pesquisa ou monte um
                    gráfico em “Selecionar séries”.
                </div>

                <div v-else class="space-y-2" data-test="favorites-list">
                    <article
                        v-for="fav in filteredFavorites"
                        :key="fav.id"
                        role="button"
                        tabindex="0"
                        data-test="favorite-option"
                        class="cursor-pointer rounded-lg border p-3 transition"
                        :class="
                            originFavoriteId === fav.id
                                ? 'border-sky-500 bg-sky-50/70 shadow-[inset_3px_0_0_#0369a1] dark:bg-sky-950/40'
                                : 'border-border bg-background hover:bg-muted/50'
                        "
                        @click="emit('open-favorite', fav)"
                        @keydown.enter.prevent="emit('open-favorite', fav)"
                        @keydown.space.prevent="emit('open-favorite', fav)"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <h3
                                class="min-w-0 flex-1 text-xs leading-snug font-bold break-words text-foreground"
                            >
                                {{ fav.name }}
                            </h3>
                            <div class="flex shrink-0 items-center gap-1">
                                <button
                                    type="button"
                                    data-test="favorite-history-btn"
                                    :aria-label="`Histórico de ${fav.name}`"
                                    title="Consultar versões e responsáveis"
                                    class="grid size-6 place-items-center rounded text-muted-foreground hover:bg-sky-100 hover:text-sky-700 dark:hover:bg-sky-950 dark:hover:text-sky-300"
                                    @click.stop="emit('open-history', fav)"
                                >
                                    <History class="size-3.5" />
                                </button>
                                <button
                                    type="button"
                                    data-test="favorite-delete-btn"
                                    :aria-label="`Excluir favorito ${fav.name}`"
                                    title="Excluir favorito"
                                    class="grid size-6 place-items-center rounded text-red-500/80 hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-950/50 dark:hover:text-red-400"
                                    @click.stop="emit('delete-favorite', fav)"
                                >
                                    <Trash2 class="size-3.5" />
                                </button>
                            </div>
                        </div>

                        <div class="mt-1.5 flex flex-wrap items-center gap-1">
                            <span
                                class="rounded bg-muted px-1.5 py-0.5 text-[10px] font-bold text-muted-foreground"
                            >
                                {{ fav.series.length }}
                                {{
                                    fav.series.length === 1 ? 'série' : 'séries'
                                }}
                            </span>
                            <span
                                v-if="fav.version > 1"
                                class="rounded bg-sky-100/80 px-1.5 py-0.5 text-[10px] font-bold text-sky-800 dark:bg-sky-900/50 dark:text-sky-200"
                            >
                                v{{ fav.version }}
                            </span>
                        </div>

                        <p
                            class="mt-1.5 line-clamp-2 text-[10.5px] leading-snug text-muted-foreground"
                        >
                            {{
                                fav.series
                                    .map(
                                        (s) =>
                                            `${s.system_name} · ${s.label}${s.category ? ` (${s.category})` : ''}`,
                                    )
                                    .join(' | ')
                            }}
                        </p>

                        <div
                            class="mt-1.5 flex items-center justify-between gap-2 text-[10px] text-muted-foreground"
                        >
                            <span class="truncate">
                                <template v-if="fav.updated_at">
                                    Atualizado em
                                    {{ formatPtBrDateTime(fav.updated_at) }}
                                </template>
                                <template v-else-if="fav.created_at">
                                    Criado em
                                    {{ formatPtBrDateTime(fav.created_at) }}
                                </template>
                            </span>
                            <span
                                class="shrink-0 font-bold text-sky-700 dark:text-sky-400"
                            >
                                Abrir na prévia ›
                            </span>
                        </div>
                    </article>
                </div>
            </div>
        </div>
    </aside>
</template>
