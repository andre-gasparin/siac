<script setup lang="ts">
import {
    AlertTriangle,
    BarChart3,
    Info,
    Loader2,
    Pencil,
    Plus,
    RefreshCw,
    RotateCcw,
    Settings,
    Star,
} from '@lucide/vue';
import type {
    ChartFavoriteTemplate,
    ReportChartAxesConfig,
} from '@/features/reports/types';
import EChartRenderer from '@/shared/components/charts/EChartRenderer.vue';
import type {
    ChartDisplayOptions,
    ChartSeries,
} from '@/shared/components/charts/EChartRenderer.vue';
import { QUICK_PERIOD_DAYS, formatPtBrDate } from './chartBuilderHelpers';
import type { ChartWarningResult, EditableSeries } from './chartBuilderHelpers';

const props = defineProps<{
    isEditingExisting: boolean;
    periodMode: 'quick' | 'custom';
    quickDays: number;
    startDate: string;
    endDate: string;
    periodDays: number;
    periodValid: boolean;
    series: EditableSeries[];
    previewSeries: ChartSeries[];
    isPreviewing: boolean;
    previewError: string;
    axes: ReportChartAxesConfig;
    display: ChartDisplayOptions;
    chartTitle: string;
    manualTitle: boolean;
    originFavorite: ChartFavoriteTemplate | null;
    favoriteChanged: boolean;
    favoriteSameComposition: boolean;
    isSavingFavorite: boolean;
    warnings: ChartWarningResult;
    canInsert: boolean;
}>();

const emit = defineEmits<{
    'select-quick-days': [days: number];
    'select-custom-period': [];
    'update:startDate': [date: string];
    'update:endDate': [date: string];
    'update:chartTitle': [title: string];
    'reset-title': [];
    'edit-series': [];
    'save-favorite-new': [];
    'update-favorite': [];
    'rename-favorite': [];
    'go-axis-tab': [];
    insert: [];
}>();

const totalMeasurements = () =>
    props.previewSeries.reduce((acc, s) => acc + s.data.length, 0);
</script>

<template>
    <main class="flex min-h-0 min-w-0 flex-col gap-2.5">
        <div class="flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto pr-0.5">
            <!-- Período de análise -->
            <section
                class="shrink-0 rounded-xl border border-border bg-card px-4 py-3 shadow-xs"
            >
                <div class="mb-2 flex items-center justify-between gap-2">
                    <strong class="text-xs font-bold text-foreground">
                        Período de análise
                    </strong>
                    <span class="text-[11px] text-muted-foreground">
                        <template v-if="periodValid">
                            {{ periodDays }}
                            {{ periodDays === 1 ? 'dia' : 'dias' }} ·
                            {{ formatPtBrDate(startDate) }} a
                            {{ formatPtBrDate(endDate) }}
                        </template>
                        <template v-else>
                            Período inválido (1 a 365 dias)
                        </template>
                    </span>
                </div>

                <div
                    class="flex flex-wrap items-end justify-between gap-3"
                    data-test="period-controls"
                >
                    <div>
                        <span
                            class="mb-1 block text-[10px] font-bold tracking-wider text-muted-foreground uppercase"
                        >
                            Período de consulta
                        </span>
                        <div
                            class="inline-flex flex-wrap gap-0.5 rounded-lg border border-border bg-muted/50 p-0.5"
                        >
                            <button
                                v-for="days in QUICK_PERIOD_DAYS"
                                :key="days"
                                type="button"
                                :data-test="`period-days-${days}`"
                                class="rounded-md px-2.5 py-1 text-[11px] font-semibold transition"
                                :class="
                                    periodMode === 'quick' && quickDays === days
                                        ? 'bg-background text-sky-700 shadow-xs dark:text-sky-300'
                                        : 'text-muted-foreground hover:text-foreground'
                                "
                                @click="emit('select-quick-days', days)"
                            >
                                {{ days }} {{ days === 1 ? 'dia' : 'dias' }}
                            </button>
                            <button
                                type="button"
                                data-test="period-custom-btn"
                                class="rounded-md px-2.5 py-1 text-[11px] font-semibold transition"
                                :class="
                                    periodMode === 'custom'
                                        ? 'bg-background text-sky-700 shadow-xs dark:text-sky-300'
                                        : 'text-muted-foreground hover:text-foreground'
                                "
                                @click="emit('select-custom-period')"
                            >
                                Personalizado
                            </button>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-end gap-2">
                        <label
                            class="flex flex-col gap-1 text-[10px] font-bold text-muted-foreground"
                        >
                            De
                            <input
                                :value="startDate"
                                type="date"
                                data-test="chart-start-date"
                                class="h-8 rounded-lg border border-input bg-background px-2 text-xs font-medium text-foreground"
                                @change="
                                    emit(
                                        'update:startDate',
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    )
                                "
                            />
                        </label>
                        <label
                            class="flex flex-col gap-1 text-[10px] font-bold text-muted-foreground"
                        >
                            Até
                            <input
                                :value="endDate"
                                type="date"
                                data-test="chart-end-date"
                                class="h-8 rounded-lg border border-input bg-background px-2 text-xs font-medium text-foreground"
                                @change="
                                    emit(
                                        'update:endDate',
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    )
                                "
                            />
                        </label>
                    </div>
                </div>
            </section>

            <!-- Prévia em tempo real -->
            <section
                class="flex flex-col rounded-xl border border-border bg-card p-4 shadow-xs"
            >
                <div
                    class="mb-2.5 flex flex-wrap items-center justify-between gap-2"
                >
                    <h2 class="text-xs font-bold text-foreground">
                        Prévia em tempo real
                    </h2>
                    <button
                        type="button"
                        data-test="edit-series-shortcut"
                        class="inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-[11px] font-bold transition"
                        :class="
                            originFavorite && series.length > 0
                                ? 'border-sky-700 bg-sky-700 text-white hover:bg-sky-800'
                                : 'border-sky-300 bg-sky-50 text-sky-800 hover:bg-sky-100 dark:border-sky-800 dark:bg-sky-950/50 dark:text-sky-300'
                        "
                        @click="emit('edit-series')"
                    >
                        <Pencil class="size-3" /> Editar séries
                    </button>
                </div>

                <!-- Bloco único de identificação e ações do favorito (V19) -->
                <div
                    v-if="series.length > 0"
                    data-test="favorite-save-area"
                    class="mb-3 flex flex-wrap items-center justify-between gap-2.5 rounded-lg border border-l-4 px-3 py-2.5"
                    :class="
                        !originFavorite
                            ? 'border-border border-l-slate-400 bg-muted/30'
                            : favoriteChanged
                              ? 'border-amber-300 border-l-amber-500 bg-amber-50/70 dark:border-amber-800 dark:bg-amber-950/30'
                              : 'border-sky-200 border-l-sky-600 bg-sky-50/70 dark:border-sky-800 dark:bg-sky-950/30'
                    "
                >
                    <div class="min-w-0 flex-1 space-y-0.5">
                        <template v-if="originFavorite">
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    class="text-[10px] font-extrabold tracking-wide text-sky-800 uppercase dark:text-sky-300"
                                >
                                    ★ FAVORITO
                                </span>
                                <strong
                                    class="text-xs font-bold break-words text-foreground"
                                >
                                    {{ originFavorite.name }}
                                </strong>
                                <button
                                    type="button"
                                    data-test="rename-favorite-btn"
                                    :disabled="isSavingFavorite"
                                    title="Renomear favorito"
                                    class="inline-flex size-5 items-center justify-center rounded text-muted-foreground transition hover:bg-sky-100 hover:text-sky-800 disabled:opacity-40 dark:hover:bg-sky-900/60 dark:hover:text-sky-200"
                                    @click="emit('rename-favorite')"
                                >
                                    <Pencil class="size-3" />
                                </button>
                                <span
                                    class="rounded-full border px-2 py-0.5 text-[10px] font-bold"
                                    :class="
                                        favoriteChanged
                                            ? 'border-amber-300 bg-amber-100 text-amber-900 dark:border-amber-700 dark:bg-amber-900/50 dark:text-amber-200'
                                            : 'border-emerald-300 bg-emerald-100 text-emerald-800 dark:border-emerald-700 dark:bg-emerald-900/50 dark:text-emerald-200'
                                    "
                                >
                                    {{
                                        favoriteChanged
                                            ? '● Alterações na configuração'
                                            : '✓ Sem alterações'
                                    }}
                                </span>
                            </div>
                            <p class="text-[10.5px] text-muted-foreground">
                                <template v-if="!favoriteChanged">
                                    Configuração carregada e disponível para
                                    inserção; o período de análise é
                                    independente do favorito.
                                </template>
                                <template v-else-if="favoriteSameComposition">
                                    As configurações foram modificadas. Você
                                    pode atualizar este favorito ou salvar uma
                                    cópia.
                                </template>
                                <template v-else>
                                    Sistemas ou parâmetros modificados. Salvar
                                    como novo preserva o original; atualizar
                                    substitui a configuração compartilhada.
                                </template>
                            </p>
                        </template>
                        <template v-else>
                            <strong
                                class="block text-xs font-bold text-foreground"
                            >
                                Nova configuração de gráfico
                            </strong>
                            <p class="text-[10.5px] text-muted-foreground">
                                Você pode inserir sem salvar ou guardar esta
                                composição como favorito da empresa.
                            </p>
                        </template>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5">
                        <button
                            v-if="!originFavorite || favoriteChanged"
                            type="button"
                            data-test="save-favorite-btn"
                            :disabled="isSavingFavorite"
                            class="inline-flex items-center gap-1 rounded-lg border px-2.5 py-1.5 text-[11px] font-bold transition disabled:opacity-50"
                            :class="
                                !originFavorite || !favoriteSameComposition
                                    ? 'border-sky-300 bg-sky-100 text-sky-900 hover:bg-sky-200/80 dark:border-sky-700 dark:bg-sky-900/60 dark:text-sky-100'
                                    : 'border-border bg-background text-foreground hover:bg-muted'
                            "
                            @click="emit('save-favorite-new')"
                        >
                            <Star class="size-3.5" />
                            {{
                                !originFavorite
                                    ? 'Salvar como favorito'
                                    : 'Salvar como novo'
                            }}
                        </button>

                        <button
                            v-if="originFavorite && favoriteChanged"
                            type="button"
                            data-test="update-favorite-btn"
                            :disabled="isSavingFavorite"
                            class="inline-flex items-center gap-1 rounded-lg border border-sky-400 bg-sky-50 px-2.5 py-1.5 text-[11px] font-bold text-sky-800 transition hover:bg-sky-100 disabled:opacity-50 dark:border-sky-700 dark:bg-sky-950 dark:text-sky-200"
                            @click="emit('update-favorite')"
                        >
                            <RefreshCw class="size-3" /> Atualizar favorito
                        </button>
                    </div>
                </div>

                <!-- Faixa compacta de título editável (V20) -->
                <div
                    v-if="series.length > 0"
                    class="mb-3 flex flex-wrap items-center gap-2 rounded-lg border px-2.5 py-1.5"
                    :class="
                        manualTitle
                            ? 'border-amber-400 bg-amber-50/40 dark:border-amber-700 dark:bg-amber-950/20'
                            : 'border-border bg-muted/30'
                    "
                >
                    <label
                        for="chart-title-input"
                        class="inline-flex shrink-0 items-center gap-1 text-[11px] font-bold text-muted-foreground"
                    >
                        <Pencil class="size-3" /> Título
                    </label>
                    <input
                        id="chart-title-input"
                        :value="chartTitle"
                        type="text"
                        data-test="chart-title"
                        placeholder="Título automático do gráfico"
                        class="h-8 min-w-[140px] flex-1 rounded-md border border-input bg-background px-2.5 text-xs font-bold text-foreground focus:border-sky-600 focus:ring-1 focus:ring-sky-600 focus:outline-none"
                        @input="
                            emit(
                                'update:chartTitle',
                                ($event.target as HTMLInputElement).value,
                            )
                        "
                    />
                    <span
                        class="shrink-0 rounded-md px-2 py-0.5 text-[10px] font-bold"
                        :class="
                            manualTitle
                                ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/60 dark:text-amber-200'
                                : 'bg-muted text-muted-foreground'
                        "
                    >
                        {{ manualTitle ? 'Personalizado' : 'Automático' }}
                    </span>
                    <button
                        v-if="manualTitle"
                        type="button"
                        data-test="reset-title-btn"
                        class="inline-flex shrink-0 items-center gap-1 rounded px-2 py-1 text-[11px] font-semibold text-sky-700 hover:bg-sky-50 dark:text-sky-300 dark:hover:bg-sky-950"
                        @click="emit('reset-title')"
                    >
                        <RotateCcw class="size-3" /> Padrão
                    </button>
                </div>

                <!-- Área do gráfico -->
                <div
                    class="relative min-h-[340px] overflow-hidden rounded-lg border border-border bg-background p-2"
                    data-test="chart-preview-container"
                >
                    <div
                        v-if="series.length === 0"
                        class="flex h-[320px] flex-col items-center justify-center gap-2 rounded-md bg-muted/20 p-6 text-center"
                    >
                        <BarChart3 class="size-8 text-muted-foreground/60" />
                        <h3 class="text-sm font-bold text-foreground">
                            Nenhum gráfico selecionado
                        </h3>
                        <p
                            class="max-w-sm text-xs leading-relaxed text-muted-foreground"
                        >
                            Selecione os parâmetros de um novo gráfico ou abra
                            um gráfico favorito na coluna à esquerda para
                            avaliar os dados atuais.
                        </p>
                    </div>

                    <template v-else>
                        <div
                            v-if="isPreviewing"
                            class="absolute inset-0 z-10 flex items-center justify-center bg-background/70 backdrop-blur-[1px]"
                        >
                            <div
                                class="inline-flex items-center gap-2 rounded-lg border border-border bg-card px-3 py-2 text-xs font-medium shadow-sm"
                            >
                                <Loader2
                                    class="size-4 animate-spin text-sky-600"
                                />
                                Carregando medições…
                            </div>
                        </div>

                        <div
                            v-if="previewError"
                            class="flex h-[320px] items-center justify-center text-xs font-medium text-red-600 dark:text-red-400"
                        >
                            {{ previewError }}
                        </div>

                        <EChartRenderer
                            v-else
                            :series="previewSeries"
                            :height="350"
                            :axes="axes"
                            :display="display"
                        />
                    </template>
                </div>

                <!-- Avisos técnicos -->
                <div
                    v-if="series.length > 0 && warnings.messages.length > 0"
                    data-test="chart-warnings"
                    class="mt-2.5 flex items-start gap-2.5 rounded-lg border px-3 py-2.5 text-[11px] leading-relaxed"
                    :class="
                        warnings.isInfoOnly
                            ? 'border-emerald-300/80 bg-emerald-50/70 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-200'
                            : 'border-amber-300 bg-amber-50/80 text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200'
                    "
                >
                    <Info
                        v-if="warnings.isInfoOnly"
                        class="mt-0.5 size-4 shrink-0"
                    />
                    <AlertTriangle v-else class="mt-0.5 size-4 shrink-0" />
                    <div class="min-w-0 flex-1 space-y-1">
                        <p v-for="(msg, i) in warnings.messages" :key="i">
                            {{ msg }}
                        </p>
                        <button
                            v-if="warnings.hasLeftClipping"
                            type="button"
                            class="mt-1 inline-flex items-center gap-1 rounded-md border border-amber-400 bg-amber-100/80 px-2.5 py-1 text-[11px] font-bold text-amber-950 hover:bg-amber-200/80 dark:border-amber-700 dark:bg-amber-900/60 dark:text-amber-100"
                            @click="emit('go-axis-tab')"
                        >
                            <Settings class="size-3" /> Ajustar eixo Y1
                        </button>
                    </div>
                </div>

                <!-- Resumo -->
                <div
                    class="mt-2 flex flex-wrap items-center justify-between gap-2 text-[10.5px] text-muted-foreground"
                >
                    <span v-if="series.length === 0">
                        Prévia vazia · Aguardando seleção de gráfico
                    </span>
                    <span v-else>
                        {{ series.length }}
                        {{ series.length === 1 ? 'série' : 'séries' }} ·
                        {{ periodDays }}
                        {{ periodDays === 1 ? 'dia' : 'dias' }} ·
                        {{ totalMeasurements() }}
                        {{ totalMeasurements() === 1 ? 'medição' : 'medições' }}
                    </span>
                </div>
            </section>
        </div>

        <!-- Inserção no relatório (sempre visível na base) -->
        <div
            class="flex shrink-0 flex-wrap items-center justify-between gap-2.5 rounded-xl border border-border bg-card px-4 py-2.5 shadow-xs"
        >
            <p class="text-[11px] text-emerald-700 dark:text-emerald-400">
                O gráfico será inserido como objeto ativo no relatório.
            </p>
            <button
                type="button"
                data-test="insert-chart-btn"
                :disabled="!canInsert"
                class="inline-flex items-center gap-1.5 rounded-lg bg-sky-700 px-4 py-2 text-xs font-bold text-white shadow-xs transition hover:bg-sky-800 disabled:cursor-not-allowed disabled:opacity-50"
                @click="emit('insert')"
            >
                <Plus v-if="!isEditingExisting" class="size-4" />
                {{
                    isEditingExisting
                        ? 'Salvar alterações no gráfico'
                        : 'Inserir gráfico no relatório'
                }}
            </button>
        </div>
    </main>
</template>
