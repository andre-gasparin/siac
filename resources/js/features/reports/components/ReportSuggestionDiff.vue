<script setup lang="ts">
import { Bot, Check, Loader2, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import ReportCommentContent from '@/features/reports/components/ReportCommentContent.vue';
import type { ReportSuggestionDiffSegment } from '@/features/reports/types';
import type { ChartSeries } from '@/shared/components/charts/EChartRenderer.vue';

const props = defineProps<{
    mode: 'normal' | 'proofread';
    originalText: string;
    replacementText: string;
    diff?: ReportSuggestionDiffSegment[] | null;
    previewHtml?: string | null;
    charts?: Record<string, ChartSeries[]>;
    teamSlug?: string;
    position?: number;
    total?: number;
    reason?: string | null;
    error?: string | null;
    resolving?: boolean;
    canAdvance?: boolean;
}>();

const emit = defineEmits<{
    accept: [];
    acceptAndNext: [];
    reject: [];
}>();

const showResult = ref(false);

const segments = computed<ReportSuggestionDiffSegment[]>(() => {
    if (props.diff?.length) {
        return props.diff;
    }

    return [
        { type: 'delete' as const, text: props.originalText },
        { type: 'insert' as const, text: props.replacementText },
    ].filter((segment) => segment.text !== '');
});

const changeCount = computed(
    () =>
        segments.value.filter(
            (segment, index) =>
                segment.type !== 'equal' &&
                (index === 0 || segments.value[index - 1].type === 'equal'),
        ).length,
);

const title = computed(() =>
    props.mode === 'proofread' ? 'Correção ortográfica' : 'Sugestão da IA',
);
</script>

<template>
    <div
        data-test="system-suggestion-preview"
        class="grid gap-3 rounded-xl border border-violet-200 bg-violet-50/40 p-3 text-sm dark:border-violet-900/60 dark:bg-violet-950/15"
    >
        <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
            <Bot class="size-4 shrink-0 text-violet-600" />
            <span class="font-semibold text-violet-700 dark:text-violet-300">{{
                title
            }}</span>
            <span
                v-if="total && total > 1"
                class="text-muted-foreground"
                data-test="suggestion-position"
            >
                {{ position }} de {{ total }}
            </span>
            <span
                data-test="suggestion-change-count"
                class="rounded-full bg-violet-100 px-2 py-0.5 text-[11px] font-medium text-violet-700 dark:bg-violet-900/40 dark:text-violet-200"
            >
                {{ changeCount }}
                {{ changeCount === 1 ? 'alteração' : 'alterações' }}
            </span>
            <span
                v-if="!showResult"
                class="flex items-center gap-2 text-muted-foreground"
            >
                <span class="flex items-center gap-1">
                    <span
                        class="inline-block size-2 rounded-sm bg-red-400/80"
                    />removido
                </span>
                <span class="flex items-center gap-1">
                    <span
                        class="inline-block size-2 rounded-sm bg-emerald-500/80"
                    />novo
                </span>
            </span>
            <button
                type="button"
                class="ml-auto text-xs font-medium text-violet-700 hover:underline dark:text-violet-300"
                data-test="suggestion-toggle-result"
                @click="showResult = !showResult"
            >
                {{ showResult ? 'Ver alterações' : 'Ver texto final' }}
            </button>
        </div>

        <div
            v-if="previewHtml"
            data-test="suggestion-preview-html"
            class="report-suggestion-preview"
            :class="{ 'report-suggestion-preview--final': showResult }"
        >
            <ReportCommentContent
                :html="previewHtml"
                :charts="charts"
                :team-slug="teamSlug"
            />
        </div>
        <p
            v-else-if="showResult"
            data-test="suggestion-result"
            class="leading-relaxed whitespace-pre-wrap"
            v-text="replacementText"
        />
        <p
            v-else
            data-test="suggestion-diff"
            class="report-suggestion-preview leading-relaxed whitespace-pre-wrap"
        >
            <template v-for="(segment, index) in segments" :key="index">
                <del v-if="segment.type === 'delete'">{{ segment.text }}</del
                ><ins v-else-if="segment.type === 'insert'">{{
                    segment.text
                }}</ins
                ><span v-else>{{ segment.text }}</span>
            </template>
        </p>

        <p v-if="reason" class="text-xs text-muted-foreground">
            {{ reason }}
        </p>
        <p
            v-if="error"
            data-test="suggestion-error"
            class="rounded-lg border border-red-200 bg-red-50 px-2.5 py-1.5 text-xs text-red-700 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300"
        >
            {{ error }}
        </p>
        <div class="flex flex-wrap gap-2">
            <button
                type="button"
                data-test="suggestion-accept"
                class="rounded bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-emerald-700 disabled:opacity-50"
                :disabled="resolving"
                @click="emit('accept')"
            >
                <Loader2
                    v-if="resolving"
                    class="mr-1 inline size-3 animate-spin"
                />
                <Check v-else class="mr-1 inline size-3" />Aprovar
            </button>
            <button
                v-if="canAdvance"
                type="button"
                data-test="suggestion-accept-next"
                class="rounded border border-emerald-600 px-3 py-1.5 text-xs font-semibold text-emerald-700 transition hover:bg-emerald-50 disabled:opacity-50 dark:text-emerald-300 dark:hover:bg-emerald-950/40"
                :disabled="resolving"
                @click="emit('acceptAndNext')"
            >
                <Loader2
                    v-if="resolving"
                    class="mr-1 inline size-3 animate-spin"
                />
                <Check v-else class="mr-1 inline size-3" />Aceitar e ir para
                próxima
            </button>
            <button
                type="button"
                data-test="suggestion-reject"
                class="rounded border bg-card px-3 py-1.5 text-xs transition hover:bg-muted disabled:opacity-50"
                :disabled="resolving"
                @click="emit('reject')"
            >
                <Loader2
                    v-if="resolving"
                    class="mr-1 inline size-3 animate-spin"
                />
                <X v-else class="mr-1 inline size-3" />Rejeitar
            </button>
        </div>
    </div>
</template>

<style>
.report-suggestion-preview del {
    border-radius: 0.125rem;
    background-color: rgb(254 226 226);
    color: rgb(185 28 28);
    padding: 0 0.125rem;
    text-decoration-color: rgb(239 68 68 / 0.7);
}

.report-suggestion-preview ins {
    border-radius: 0.125rem;
    background-color: rgb(209 250 229);
    color: rgb(6 95 70);
    font-weight: 500;
    padding: 0 0.125rem;
    text-decoration: none;
}

.dark .report-suggestion-preview del {
    background-color: rgb(69 10 10 / 0.6);
    color: rgb(252 165 165);
}

.dark .report-suggestion-preview ins {
    background-color: rgb(2 44 34 / 0.6);
    color: rgb(110 231 183);
}

.report-suggestion-preview--final del {
    display: none;
}

.report-suggestion-preview--final ins {
    background-color: transparent;
    color: inherit;
    font-weight: inherit;
    padding: 0;
}
</style>
