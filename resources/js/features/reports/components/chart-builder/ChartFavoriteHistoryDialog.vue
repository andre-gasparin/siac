<script setup lang="ts">
import { History, Loader2, RotateCcw, X } from '@lucide/vue';
import { ref, watch } from 'vue';
import type { ChartFavoriteHistoryResponse } from '@/features/reports/types';
import { index as listVersionsRoute } from '@/routes/reports/chart-templates/versions';
import { formatPtBrDateTime } from './chartBuilderHelpers';

const props = defineProps<{
    open: boolean;
    teamSlug: string;
    templateId: number | null;
    isRestoring: boolean;
}>();

const emit = defineEmits<{
    close: [];
    restore: [templateId: number, versionId: number, versionNumber: number];
}>();

const isLoading = ref(false);
const error = ref('');
const history = ref<ChartFavoriteHistoryResponse | null>(null);

async function fetchHistory() {
    if (!props.templateId) {
        history.value = null;

        return;
    }

    isLoading.value = true;
    error.value = '';

    try {
        const response = await fetch(
            listVersionsRoute.url({
                current_team: props.teamSlug,
                chart_template: props.templateId,
            }),
            { headers: { Accept: 'application/json' } },
        );

        if (!response.ok) {
            error.value = 'Não foi possível carregar o histórico do favorito.';
            history.value = null;

            return;
        }

        history.value = await response.json();
    } catch {
        error.value = 'Erro ao consultar o histórico do favorito.';
        history.value = null;
    } finally {
        isLoading.value = false;
    }
}

watch(
    () => [props.open, props.templateId],
    ([isOpen]) => {
        if (isOpen) {
            void fetchHistory();
        }
    },
);

defineExpose({ reload: fetchHistory });
</script>

<template>
    <div
        v-if="open"
        class="fixed inset-0 z-[125] flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-[1px]"
        data-test="favorite-history-dialog"
        @click.self="emit('close')"
    >
        <div
            role="dialog"
            aria-modal="true"
            class="flex max-h-[85vh] w-full max-w-2xl flex-col overflow-hidden rounded-xl border border-border bg-card text-foreground shadow-2xl"
        >
            <header
                class="flex items-start justify-between gap-3 border-b border-border bg-muted/40 px-5 py-4"
            >
                <div class="min-w-0">
                    <h3
                        class="flex items-center gap-2 text-sm font-bold text-foreground"
                    >
                        <History
                            class="size-4 text-sky-700 dark:text-sky-400"
                        />
                        <span class="truncate">
                            Histórico · {{ history?.name ?? 'Favorito' }}
                        </span>
                    </h3>
                    <p class="mt-0.5 text-[11px] text-muted-foreground">
                        Versões e responsáveis registrados pela empresa
                    </p>
                </div>
                <button
                    type="button"
                    class="inline-flex items-center gap-1 rounded-lg border border-border bg-background px-2.5 py-1 text-xs font-medium hover:bg-muted"
                    @click="emit('close')"
                >
                    <X class="size-3.5" /> Fechar
                </button>
            </header>

            <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-5">
                <div
                    v-if="isLoading"
                    class="flex items-center justify-center py-10 text-xs text-muted-foreground"
                >
                    <Loader2 class="mr-2 size-4 animate-spin" />
                    Carregando histórico…
                </div>

                <div
                    v-else-if="error"
                    class="rounded-lg border border-red-300 bg-red-50 px-3 py-2 text-xs text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300"
                >
                    {{ error }}
                </div>

                <template v-else-if="history">
                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                        <div
                            class="rounded-lg border border-border bg-muted/30 px-3 py-2"
                        >
                            <span
                                class="block text-[10px] text-muted-foreground"
                                >Criado em</span
                            >
                            <strong class="text-xs font-semibold">{{
                                formatPtBrDateTime(history.created_at)
                            }}</strong>
                        </div>
                        <div
                            class="rounded-lg border border-border bg-muted/30 px-3 py-2"
                        >
                            <span
                                class="block text-[10px] text-muted-foreground"
                                >Criado por</span
                            >
                            <strong class="text-xs font-semibold">{{
                                history.created_by || 'Não registrado'
                            }}</strong>
                        </div>
                        <div
                            class="rounded-lg border border-border bg-muted/30 px-3 py-2"
                        >
                            <span
                                class="block text-[10px] text-muted-foreground"
                                >Última atualização</span
                            >
                            <strong class="text-xs font-semibold">{{
                                formatPtBrDateTime(history.updated_at)
                            }}</strong>
                        </div>
                        <div
                            class="rounded-lg border border-border bg-muted/30 px-3 py-2"
                        >
                            <span
                                class="block text-[10px] text-muted-foreground"
                                >Atualizado por</span
                            >
                            <strong class="text-xs font-semibold">{{
                                history.updated_by || 'Não registrado'
                            }}</strong>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <div
                            class="flex items-center justify-between gap-3 rounded-lg border border-emerald-300/70 bg-emerald-50/70 px-3.5 py-2.5 dark:border-emerald-800 dark:bg-emerald-950/40"
                        >
                            <div>
                                <strong class="block text-xs font-bold">
                                    Versão {{ history.version }} · Atual
                                </strong>
                                <small
                                    class="block text-[11px] text-muted-foreground"
                                >
                                    {{
                                        formatPtBrDateTime(
                                            history.updated_at ||
                                                history.created_at,
                                        )
                                    }}
                                    ·
                                    {{
                                        history.updated_by ||
                                        history.created_by ||
                                        'Não registrado'
                                    }}
                                </small>
                            </div>
                            <span
                                class="rounded-md bg-sky-100 px-2 py-0.5 text-[10px] font-bold text-sky-800 dark:bg-sky-900/60 dark:text-sky-200"
                            >
                                Em uso
                            </span>
                        </div>

                        <template v-if="history.versions.length > 0">
                            <div
                                v-for="entry in history.versions"
                                :key="entry.id"
                                class="flex items-center justify-between gap-3 rounded-lg border border-border bg-background px-3.5 py-2.5"
                            >
                                <div class="min-w-0">
                                    <strong class="block text-xs font-semibold">
                                        Versão {{ entry.version }} · Anterior
                                    </strong>
                                    <small
                                        class="block text-[11px] text-muted-foreground"
                                    >
                                        {{ formatPtBrDateTime(entry.saved_at) }}
                                        ·
                                        {{ entry.saved_by || 'Não registrado' }}
                                        <template v-if="entry.action">
                                            · {{ entry.action }}
                                        </template>
                                    </small>
                                </div>
                                <button
                                    type="button"
                                    data-test="restore-favorite-version"
                                    :disabled="isRestoring"
                                    class="inline-flex shrink-0 items-center gap-1 rounded-lg border border-border bg-card px-2.5 py-1.5 text-[11px] font-semibold hover:bg-muted disabled:opacity-50"
                                    @click="
                                        emit(
                                            'restore',
                                            history.id,
                                            entry.id,
                                            entry.version,
                                        )
                                    "
                                >
                                    <RotateCcw class="size-3" /> Restaurar
                                </button>
                            </div>
                        </template>

                        <div
                            v-else
                            class="rounded-lg border border-dashed border-border px-3.5 py-3 text-xs text-muted-foreground"
                        >
                            Ainda não há versões anteriores registradas para
                            este favorito.
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>
</template>
