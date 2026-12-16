<script setup lang="ts">
import {
    ChevronsDown,
    ChevronsUp,
    Eye,
    PanelTopClose,
    RotateCcw,
    Table2,
} from '@lucide/vue';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import {
    PARAMETER_CATEGORY_CODES,
    PARAMETER_CATEGORY_META,
} from '@/features/reports/reportMetrics';
import type {
    ParameterCategoryCode,
    ViewPreferences,
} from '@/features/reports/types';

type FloatingMenuKey = 'organization' | 'elements';

const props = defineProps<{
    preferences: ViewPreferences;
}>();

const emit = defineEmits<{
    'update:preferences': [prefs: ViewPreferences];
    setViewMode: [mode: 'all' | 'none' | 'compact'];
    setChartsCollapsed: [collapsed: boolean];
    resetPreferences: [];
}>();

const VIEWPORT_MARGIN = 16;
const PANEL_GAP = 8;
const PANEL_MAX_WIDTH = 324;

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

const activeMenu = ref<FloatingMenuKey | null>(null);
const rootRef = ref<HTMLElement | null>(null);
const dockRef = ref<HTMLElement | null>(null);
const organizationTriggerRef = ref<HTMLButtonElement | null>(null);
const elementsTriggerRef = ref<HTMLButtonElement | null>(null);
const panelRef = ref<HTMLElement | null>(null);

const panelLayout = ref<{
    left: number;
    top: number;
    width: number;
    maxHeight: number;
}>({
    left: 72,
    top: 160,
    width: PANEL_MAX_WIDTH,
    maxHeight: 540,
});

const tableFontProgress = computed(() => {
    const pct = ((props.preferences.tableFont - 11) / (16 - 11)) * 100;

    return `${Math.min(100, Math.max(0, pct))}%`;
});

const technicalFontProgress = computed(() => {
    const pct = ((props.preferences.technicalFont - 12) / (18 - 12)) * 100;

    return `${Math.min(100, Math.max(0, pct))}%`;
});

function updatePref<K extends keyof ViewPreferences>(
    key: K,
    value: ViewPreferences[K],
): void {
    emit('update:preferences', {
        ...props.preferences,
        [key]: value,
    });
}

function toggleCategory(code: ParameterCategoryCode): void {
    emit('update:preferences', {
        ...props.preferences,
        categories: {
            ...props.preferences.categories,
            [code]: !props.preferences.categories[code],
        },
    });
}

function getActiveTriggerEl(): HTMLButtonElement | null {
    if (activeMenu.value === 'organization') {
        return organizationTriggerRef.value;
    }

    if (activeMenu.value === 'elements') {
        return elementsTriggerRef.value;
    }

    return null;
}

function syncPanelLayout(): void {
    if (!activeMenu.value || !dockRef.value) {
        return;
    }

    const triggerEl = getActiveTriggerEl();
    const dockRect = dockRef.value.getBoundingClientRect();
    const triggerRect = triggerEl
        ? triggerEl.getBoundingClientRect()
        : dockRect;
    const vw = window.innerWidth;
    const vh = window.innerHeight;

    const maxViewportHeight = Math.max(160, vh - VIEWPORT_MARGIN * 2);
    const preferredLeft = dockRect.right + PANEL_GAP;
    const availableRight = vw - preferredLeft - VIEWPORT_MARGIN;
    const width = Math.min(PANEL_MAX_WIDTH, Math.max(220, availableRight));
    const left = Math.max(
        VIEWPORT_MARGIN,
        Math.min(preferredLeft, vw - width - VIEWPORT_MARGIN),
    );

    const measuredHeight = panelRef.value
        ? Math.min(panelRef.value.scrollHeight, maxViewportHeight)
        : Math.min(520, maxViewportHeight);

    let top = triggerRect.top;

    if (top + measuredHeight > vh - VIEWPORT_MARGIN) {
        top = Math.max(VIEWPORT_MARGIN, vh - VIEWPORT_MARGIN - measuredHeight);
    }

    if (top < VIEWPORT_MARGIN) {
        top = VIEWPORT_MARGIN;
    }

    const maxHeight = Math.max(160, Math.floor(vh - top - VIEWPORT_MARGIN));

    panelLayout.value = {
        left: Math.round(left),
        top: Math.round(top),
        width: Math.round(width),
        maxHeight,
    };
}

let scheduledLayoutFrame: number | null = null;

function scheduleSyncPanelLayout(): void {
    if (!activeMenu.value || scheduledLayoutFrame !== null) {
        return;
    }

    scheduledLayoutFrame = window.requestAnimationFrame(() => {
        scheduledLayoutFrame = null;
        syncPanelLayout();
    });
}

function toggleMenu(menu: FloatingMenuKey): void {
    activeMenu.value = activeMenu.value === menu ? null : menu;
}

function closeMenus(): void {
    activeMenu.value = null;
}

function handleClickOutside(event: MouseEvent): void {
    if (!activeMenu.value) {
        return;
    }

    const target = event.target as Node;

    if (rootRef.value && !rootRef.value.contains(target)) {
        closeMenus();
    }
}

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && activeMenu.value) {
        const trigger = getActiveTriggerEl();
        closeMenus();
        trigger?.focus();
    }
}

watch(activeMenu, async (menu) => {
    if (!menu) {
        return;
    }

    syncPanelLayout();
    await nextTick();
    syncPanelLayout();
});

onMounted(() => {
    document.addEventListener('click', handleClickOutside);
    document.addEventListener('keydown', handleKeydown);
    window.addEventListener('resize', scheduleSyncPanelLayout);
    window.addEventListener('scroll', scheduleSyncPanelLayout, {
        passive: true,
    });
});

onUnmounted(() => {
    document.removeEventListener('click', handleClickOutside);
    document.removeEventListener('keydown', handleKeydown);
    window.removeEventListener('resize', scheduleSyncPanelLayout);
    window.removeEventListener('scroll', scheduleSyncPanelLayout);

    if (scheduledLayoutFrame !== null) {
        window.cancelAnimationFrame(scheduledLayoutFrame);
        scheduledLayoutFrame = null;
    }
});

defineExpose({
    closeMenus,
});
</script>

<template>
    <div
        ref="rootRef"
        data-test="floating-view-dock"
        class="fixed bottom-4 left-3 z-40 md:sticky md:top-[calc(var(--toolbar-height,140px)+12px)] md:bottom-auto md:left-auto md:self-start"
    >
        <!-- Barra flutuante vertical com os 2 gatilhos -->
        <div
            ref="dockRef"
            role="toolbar"
            aria-label="Opções de visualização do relatório"
            aria-orientation="vertical"
            class="inline-flex flex-col gap-1 rounded-xl border border-border bg-card/95 p-1 shadow-lg ring-1 ring-black/5 backdrop-blur-sm dark:ring-white/5"
        >
            <button
                ref="organizationTriggerRef"
                type="button"
                data-test="floating-organization-trigger"
                aria-controls="floating-organization-menu"
                aria-label="Organização do relatório"
                title="Organização do relatório"
                :aria-expanded="activeMenu === 'organization'"
                class="inline-flex size-8 cursor-pointer items-center justify-center rounded-lg transition focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-hidden"
                :class="
                    activeMenu === 'organization'
                        ? 'bg-primary text-primary-foreground shadow-sm'
                        : 'text-primary hover:bg-[var(--report-hover)]'
                "
                @click="toggleMenu('organization')"
            >
                <Table2 class="size-4" />
            </button>

            <button
                ref="elementsTriggerRef"
                type="button"
                data-test="floating-elements-trigger"
                aria-controls="floating-elements-menu"
                aria-label="Elementos exibidos"
                title="Elementos exibidos"
                :aria-expanded="activeMenu === 'elements'"
                class="inline-flex size-8 cursor-pointer items-center justify-center rounded-lg transition focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-hidden"
                :class="
                    activeMenu === 'elements'
                        ? 'bg-primary text-primary-foreground shadow-sm'
                        : 'text-primary hover:bg-[var(--report-hover)]'
                "
                @click="toggleMenu('elements')"
            >
                <Eye class="size-4" />
            </button>
        </div>

        <!-- Menu 1: Organização do relatório -->
        <div
            v-if="activeMenu === 'organization'"
            id="floating-organization-menu"
            ref="panelRef"
            data-test="floating-organization-menu"
            role="region"
            aria-label="Organização do relatório"
            class="fixed z-50 overflow-y-auto overscroll-contain rounded-2xl border border-border bg-popover text-popover-foreground shadow-2xl ring-1 ring-border/60"
            :style="{
                left: `${panelLayout.left}px`,
                top: `${panelLayout.top}px`,
                width: `${panelLayout.width}px`,
                maxHeight: `${panelLayout.maxHeight}px`,
            }"
        >
            <div class="border-b border-border px-4 py-3">
                <h2
                    class="text-[13px] font-bold tracking-tight text-[var(--report-blue-dark)]"
                >
                    Organização do relatório
                </h2>
            </div>

            <div class="space-y-3 p-3.5">
                <!-- Visualização das tabelas -->
                <div class="space-y-1">
                    <div
                        class="px-2 pb-1 text-[10.5px] font-bold tracking-wider text-muted-foreground uppercase"
                    >
                        Visualização das tabelas
                    </div>

                    <button
                        type="button"
                        data-test="view-mode-all"
                        class="flex w-full cursor-pointer items-start gap-2.5 rounded-xl px-2.5 py-2 text-left text-xs transition hover:bg-[var(--report-hover)]"
                        @click="
                            emit('setViewMode', 'all');
                            closeMenus();
                        "
                    >
                        <ChevronsDown
                            class="mt-0.5 size-4 shrink-0 text-primary"
                        />
                        <span>
                            <strong
                                class="block text-[12.5px] font-medium text-foreground"
                            >
                                Exibir todas as tabelas
                            </strong>
                            <small
                                class="mt-0.5 block text-[11px] leading-snug text-muted-foreground"
                            >
                                Resultados e considerações da Consucal
                            </small>
                        </span>
                    </button>

                    <button
                        type="button"
                        data-test="view-mode-none"
                        class="flex w-full cursor-pointer items-start gap-2.5 rounded-xl px-2.5 py-2 text-left text-xs transition hover:bg-[var(--report-hover)]"
                        @click="
                            emit('setViewMode', 'none');
                            closeMenus();
                        "
                    >
                        <ChevronsUp
                            class="mt-0.5 size-4 shrink-0 text-primary"
                        />
                        <span>
                            <strong
                                class="block text-[12.5px] font-medium text-foreground"
                            >
                                Ocultar todas as tabelas
                            </strong>
                            <small
                                class="mt-0.5 block text-[11px] leading-snug text-muted-foreground"
                            >
                                Manter as considerações da Consucal
                            </small>
                        </span>
                    </button>

                    <button
                        type="button"
                        data-test="view-mode-compact"
                        class="flex w-full cursor-pointer items-start gap-2.5 rounded-xl px-2.5 py-2 text-left text-xs transition hover:bg-[var(--report-hover)]"
                        @click="
                            emit('setViewMode', 'compact');
                            closeMenus();
                        "
                    >
                        <PanelTopClose
                            class="mt-0.5 size-4 shrink-0 text-primary"
                        />
                        <span>
                            <strong
                                class="block text-[12.5px] font-medium text-foreground"
                            >
                                Ocultar todo o conteúdo
                            </strong>
                            <small
                                class="mt-0.5 block text-[11px] leading-snug text-muted-foreground"
                            >
                                Apenas títulos e indicadores; oculta também os
                                comentários
                            </small>
                        </span>
                    </button>
                </div>

                <hr class="border-border" />

                <!-- Visualização dos gráficos -->
                <div class="space-y-1">
                    <div
                        class="px-2 pb-1 text-[10.5px] font-bold tracking-wider text-muted-foreground uppercase"
                    >
                        Visualização dos gráficos
                    </div>

                    <button
                        type="button"
                        data-test="expand-all-report-charts"
                        class="flex w-full cursor-pointer items-start gap-2.5 rounded-xl px-2.5 py-2 text-left text-xs transition hover:bg-[var(--report-hover)]"
                        @click="
                            emit('setChartsCollapsed', false);
                            closeMenus();
                        "
                    >
                        <ChevronsDown
                            class="mt-0.5 size-4 shrink-0 text-primary"
                        />
                        <span>
                            <strong
                                class="block text-[12.5px] font-medium text-foreground"
                            >
                                Expandir todos os gráficos
                            </strong>
                            <small
                                class="mt-0.5 block text-[11px] leading-snug text-muted-foreground"
                            >
                                Aplica-se aos gráficos incorporados ao relatório
                            </small>
                        </span>
                    </button>

                    <button
                        type="button"
                        data-test="collapse-all-report-charts"
                        class="flex w-full cursor-pointer items-start gap-2.5 rounded-xl px-2.5 py-2 text-left text-xs transition hover:bg-[var(--report-hover)]"
                        @click="
                            emit('setChartsCollapsed', true);
                            closeMenus();
                        "
                    >
                        <ChevronsUp
                            class="mt-0.5 size-4 shrink-0 text-primary"
                        />
                        <span>
                            <strong
                                class="block text-[12.5px] font-medium text-foreground"
                            >
                                Recolher todos os gráficos
                            </strong>
                            <small
                                class="mt-0.5 block text-[11px] leading-snug text-muted-foreground"
                            >
                                Aplica-se aos gráficos incorporados ao relatório
                            </small>
                        </span>
                    </button>
                </div>

                <hr class="border-border" />

                <!-- Tamanho da fonte -->
                <div class="space-y-3 px-2">
                    <div
                        class="text-[10.5px] font-bold tracking-wider text-muted-foreground uppercase"
                    >
                        Tamanho da fonte
                    </div>

                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <label
                                for="report-table-font-slider"
                                class="text-[12.5px] font-semibold text-foreground"
                            >
                                Tabelas
                            </label>
                            <span
                                data-test="table-font-badge"
                                class="rounded-md bg-[var(--report-soft-blue)] px-2 py-0.5 text-[11px] font-bold text-primary tabular-nums"
                            >
                                {{ preferences.tableFont }} px
                            </span>
                        </div>
                        <input
                            id="report-table-font-slider"
                            data-test="table-font-slider"
                            :value="preferences.tableFont"
                            type="range"
                            min="11"
                            max="16"
                            step="1"
                            class="report-font-slider w-full cursor-pointer"
                            :style="{ '--slider-progress': tableFontProgress }"
                            @input="
                                updatePref(
                                    'tableFont',
                                    Number(
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    ),
                                )
                            "
                        />
                        <div
                            class="flex items-center justify-between text-[11px] text-muted-foreground"
                        >
                            <span>Menor</span>
                            <span>Maior</span>
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <label
                                for="report-technical-font-slider"
                                class="text-[12.5px] font-semibold text-foreground"
                            >
                                Considerações Consucal
                            </label>
                            <span
                                data-test="technical-font-badge"
                                class="rounded-md bg-[var(--report-soft-blue)] px-2 py-0.5 text-[11px] font-bold text-primary tabular-nums"
                            >
                                {{ preferences.technicalFont }} px
                            </span>
                        </div>
                        <input
                            id="report-technical-font-slider"
                            data-test="technical-font-slider"
                            :value="preferences.technicalFont"
                            type="range"
                            min="12"
                            max="18"
                            step="1"
                            class="report-font-slider w-full cursor-pointer"
                            :style="{
                                '--slider-progress': technicalFontProgress,
                            }"
                            @input="
                                updatePref(
                                    'technicalFont',
                                    Number(
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    ),
                                )
                            "
                        />
                        <div
                            class="flex items-center justify-between text-[11px] text-muted-foreground"
                        >
                            <span>Menor</span>
                            <span>Maior</span>
                        </div>
                    </div>

                    <p class="text-[11px] leading-snug text-muted-foreground">
                        Ajustes independentes, sem alterar o restante do
                        relatório.
                    </p>
                </div>

                <hr class="border-border" />

                <button
                    type="button"
                    data-test="reset-view-preferences"
                    class="flex w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-border bg-muted/50 px-3 py-2 text-xs font-semibold text-foreground transition hover:bg-[var(--report-hover)]"
                    @click="
                        emit('resetPreferences');
                        closeMenus();
                    "
                >
                    <RotateCcw class="size-3.5" />
                    <span>Restaurar padrão</span>
                </button>
            </div>
        </div>

        <!-- Menu 2: Elementos exibidos -->
        <div
            v-if="activeMenu === 'elements'"
            id="floating-elements-menu"
            ref="panelRef"
            data-test="floating-elements-menu"
            role="region"
            aria-label="Elementos exibidos"
            class="fixed z-50 overflow-y-auto overscroll-contain rounded-2xl border border-border bg-popover text-popover-foreground shadow-2xl ring-1 ring-border/60"
            :style="{
                left: `${panelLayout.left}px`,
                top: `${panelLayout.top}px`,
                width: `${panelLayout.width}px`,
                maxHeight: `${panelLayout.maxHeight}px`,
            }"
        >
            <div class="border-b border-border px-4 py-3">
                <h2
                    class="text-[13px] font-bold tracking-tight text-[var(--report-blue-dark)]"
                >
                    Elementos exibidos
                </h2>
            </div>

            <div class="space-y-3 p-3.5">
                <!-- Tipos de dados -->
                <div class="space-y-1">
                    <div
                        class="px-2 pb-1 text-[10.5px] font-bold tracking-wider text-muted-foreground uppercase"
                    >
                        Tipos de dados
                    </div>

                    <button
                        v-for="code in PARAMETER_CATEGORY_CODES"
                        :key="code"
                        type="button"
                        role="switch"
                        :aria-checked="preferences.categories[code]"
                        :data-test="`toggle-category-${code}`"
                        class="flex w-full cursor-pointer items-center justify-between gap-3 rounded-xl px-2 py-1.5 text-left text-[12.5px] transition hover:bg-[var(--report-hover)] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-hidden"
                        @click="toggleCategory(code)"
                    >
                        <span class="flex items-center gap-2.5">
                            <span
                                class="inline-flex min-w-11 justify-center rounded-full px-2 py-0.5 text-[10.5px] font-bold tracking-wide"
                                :class="
                                    PARAMETER_CATEGORY_META[code].badgeClass
                                "
                            >
                                {{ code }}
                            </span>
                            <span class="font-medium text-foreground">
                                {{ PARAMETER_CATEGORY_META[code].label }}
                            </span>
                        </span>

                        <span
                            aria-hidden="true"
                            class="relative inline-flex h-5 w-9 shrink-0 rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out"
                            :class="
                                preferences.categories[code]
                                    ? 'bg-primary'
                                    : 'bg-muted-foreground/30'
                            "
                        >
                            <span
                                class="pointer-events-none inline-block size-4 transform rounded-full shadow-sm ring-0 transition duration-200 ease-in-out"
                                :class="
                                    preferences.categories[code]
                                        ? 'translate-x-4 bg-primary-foreground'
                                        : 'translate-x-0 bg-white dark:bg-foreground/90'
                                "
                            />
                        </span>
                    </button>

                    <p
                        class="px-2 pt-1.5 text-[11px] leading-snug text-muted-foreground"
                    >
                        Altera apenas as linhas exibidas. Os indicadores
                        consideram todos os dados.
                    </p>
                </div>

                <hr class="border-border" />

                <!-- Colunas da tabela -->
                <div class="space-y-1">
                    <div
                        class="px-2 pb-1 text-[10.5px] font-bold tracking-wider text-muted-foreground uppercase"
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
                        class="flex w-full cursor-pointer items-center justify-between gap-3 rounded-xl px-2 py-2 text-left text-[12.5px] transition hover:bg-[var(--report-hover)] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-hidden"
                        @click="
                            updatePref(option.key, !preferences[option.key])
                        "
                    >
                        <span class="font-medium text-foreground">
                            {{ option.label }}
                        </span>

                        <span
                            aria-hidden="true"
                            class="relative inline-flex h-5 w-9 shrink-0 rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out"
                            :class="
                                preferences[option.key]
                                    ? 'bg-primary'
                                    : 'bg-muted-foreground/30'
                            "
                        >
                            <span
                                class="pointer-events-none inline-block size-4 transform rounded-full shadow-sm ring-0 transition duration-200 ease-in-out"
                                :class="
                                    preferences[option.key]
                                        ? 'translate-x-4 bg-primary-foreground'
                                        : 'translate-x-0 bg-white dark:bg-foreground/90'
                                "
                            />
                        </span>
                    </button>
                </div>

                <hr class="border-border" />

                <!-- Conteúdo do relatório -->
                <div class="space-y-1">
                    <div
                        class="px-2 pb-1 text-[10.5px] font-bold tracking-wider text-muted-foreground uppercase"
                    >
                        Conteúdo do relatório
                    </div>

                    <button
                        type="button"
                        role="switch"
                        :aria-checked="preferences.showImages"
                        data-test="toggle-show-images"
                        class="flex w-full cursor-pointer items-center justify-between gap-3 rounded-xl px-2 py-2 text-left text-[12.5px] transition hover:bg-[var(--report-hover)] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-hidden"
                        @click="
                            updatePref('showImages', !preferences.showImages)
                        "
                    >
                        <span class="font-medium text-foreground">
                            Exibir imagens
                        </span>

                        <span
                            aria-hidden="true"
                            class="relative inline-flex h-5 w-9 shrink-0 rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out"
                            :class="
                                preferences.showImages
                                    ? 'bg-primary'
                                    : 'bg-muted-foreground/30'
                            "
                        >
                            <span
                                class="pointer-events-none inline-block size-4 transform rounded-full shadow-sm ring-0 transition duration-200 ease-in-out"
                                :class="
                                    preferences.showImages
                                        ? 'translate-x-4 bg-primary-foreground'
                                        : 'translate-x-0 bg-white dark:bg-foreground/90'
                                "
                            />
                        </span>
                    </button>
                </div>

                <hr class="border-border" />

                <button
                    type="button"
                    data-test="reset-view-preferences"
                    class="flex w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-border bg-muted/50 px-3 py-2 text-xs font-semibold text-foreground transition hover:bg-[var(--report-hover)]"
                    @click="
                        emit('resetPreferences');
                        closeMenus();
                    "
                >
                    <RotateCcw class="size-3.5" />
                    <span>Restaurar padrão</span>
                </button>
            </div>
        </div>
    </div>
</template>
