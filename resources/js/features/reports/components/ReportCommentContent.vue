<script setup lang="ts">
import { ChevronDown, ChevronUp, Loader2 } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import { hydrateReportIconsInHtml } from '@/features/reports/reportIcons';
import type { ReportChartConfig } from '@/features/reports/types';
import { data as chartDataRoute } from '@/routes/reports/charts';
import EChartRenderer from '@/shared/components/charts/EChartRenderer.vue';
import type { ChartSeries } from '@/shared/components/charts/EChartRenderer.vue';

type CommentSegment =
    | { type: 'html'; key: string; html: string }
    | {
          type: 'chart';
          key: string;
          chartId: string;
          title: string;
          height: number;
          startDate: string;
          endDate: string;
          config: Partial<ReportChartConfig> | null;
      };

const props = defineProps<{
    html: string;
    document?: Record<string, unknown> | null;
    charts?: Record<string, ChartSeries[]>;
    teamSlug?: string;
    chartCollapseSignal?: { seq: number; collapsed: boolean } | null;
}>();

const fetchedCharts = reactive<Record<string, ChartSeries[]>>({});
const loadingCharts = reactive<Record<string, boolean>>({});
const collapsedCharts = reactive<Record<string, boolean>>({});
const defaultCollapsed = ref(false);

function isChartCollapsed(chartId: string): boolean {
    if (chartId in collapsedCharts) {
        return collapsedCharts[chartId];
    }

    return defaultCollapsed.value;
}

function toggleChartCollapse(chartId: string): void {
    collapsedCharts[chartId] = !isChartCollapsed(chartId);
}

function csrfToken(): string {
    return (
        document
            .querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.getAttribute('content') ?? ''
    );
}

function escapeHtml(text: string): string {
    return text
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function formatBrazilianDate(value: string): string {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) {
        return value;
    }

    const [year, month, day] = value.split('-');

    return `${day}/${month}/${year}`;
}

function collectDocumentCharts(
    node: Record<string, unknown> | null | undefined,
    byId: Map<string, Partial<ReportChartConfig>>,
    ordered: Array<Partial<ReportChartConfig>>,
): void {
    if (!node || typeof node !== 'object') {
        return;
    }

    if (
        node.type === 'reportChart' &&
        node.attrs &&
        typeof node.attrs === 'object'
    ) {
        const attrs = node.attrs as Partial<ReportChartConfig>;
        ordered.push(attrs);

        if (attrs.id) {
            byId.set(String(attrs.id), attrs);
        }
    }

    if (Array.isArray(node.content)) {
        for (const child of node.content) {
            if (child && typeof child === 'object') {
                collectDocumentCharts(
                    child as Record<string, unknown>,
                    byId,
                    ordered,
                );
            }
        }
    }
}

const segments = computed<CommentSegment[]>(() => {
    if (!props.html) {
        return [];
    }

    const normalizedHtml = hydrateReportIconsInHtml(props.html);

    if (typeof DOMParser === 'undefined') {
        return [{ type: 'html', key: 'html-0', html: normalizedHtml }];
    }

    const byId = new Map<string, Partial<ReportChartConfig>>();
    const ordered: Array<Partial<ReportChartConfig>> = [];
    collectDocumentCharts(props.document, byId, ordered);

    const parsed = new DOMParser().parseFromString(normalizedHtml, 'text/html');
    const result: CommentSegment[] = [];
    let htmlBuffer = '';
    let segmentIndex = 0;
    let chartOrdinal = 0;

    const flushHtml = () => {
        if (htmlBuffer.trim() !== '') {
            result.push({
                type: 'html',
                key: `html-${segmentIndex++}`,
                html: htmlBuffer,
            });
        }

        htmlBuffer = '';
    };

    const walkNode = (node: Node) => {
        if (node.nodeType === Node.ELEMENT_NODE) {
            const element = node as HTMLElement;

            if (element.matches('[data-report-chart]')) {
                flushHtml();

                const rawId =
                    element.getAttribute('data-chart-id') ||
                    element.getAttribute('data-report-chart') ||
                    '';

                let parsedConfig: Partial<ReportChartConfig> | null = null;
                const rawConfig = element.getAttribute('data-chart-config');

                if (rawConfig) {
                    try {
                        parsedConfig = JSON.parse(rawConfig);
                    } catch {
                        parsedConfig = null;
                    }
                }

                const docConfig =
                    (rawId ? byId.get(rawId) : undefined) ??
                    ordered[chartOrdinal] ??
                    null;
                chartOrdinal += 1;

                const config = docConfig ?? parsedConfig;
                const chartId =
                    rawId ||
                    (config?.id ? String(config.id) : `chart-${segmentIndex}`);
                const fallbackTitle =
                    element.textContent?.replace(/^Gráfico:\s*/i, '').trim() ||
                    'Gráfico';

                result.push({
                    type: 'chart',
                    key: `chart-${chartId}-${segmentIndex++}`,
                    chartId,
                    title: config?.title || fallbackTitle,
                    height: Number(config?.height) || 320,
                    startDate: config?.startDate || '',
                    endDate: config?.endDate || '',
                    config,
                });

                return;
            }

            if (element.querySelector('[data-report-chart]')) {
                Array.from(element.childNodes).forEach(walkNode);

                return;
            }

            htmlBuffer += element.outerHTML;

            return;
        }

        if (node.nodeType === Node.TEXT_NODE) {
            const text = node.textContent ?? '';

            if (text.trim() !== '') {
                htmlBuffer += escapeHtml(text);
            }
        }
    };

    Array.from(parsed.body.childNodes).forEach(walkNode);
    flushHtml();

    return result;
});

function hasPreloadedChart(chartId: string): boolean {
    return Boolean(
        props.charts &&
        !Array.isArray(props.charts) &&
        Object.prototype.hasOwnProperty.call(props.charts, chartId),
    );
}

function getChartSeries(chartId: string): ChartSeries[] {
    if (hasPreloadedChart(chartId)) {
        return props.charts?.[chartId] ?? [];
    }

    return fetchedCharts[chartId] ?? [];
}

async function fetchChartFallback(
    segment: Extract<CommentSegment, { type: 'chart' }>,
): Promise<void> {
    const teamSlug = segment.config?.teamSlug || props.teamSlug;

    if (
        hasPreloadedChart(segment.chartId) ||
        Object.prototype.hasOwnProperty.call(fetchedCharts, segment.chartId) ||
        loadingCharts[segment.chartId] ||
        !teamSlug ||
        !segment.startDate ||
        !segment.endDate ||
        !segment.config?.series?.length
    ) {
        return;
    }

    loadingCharts[segment.chartId] = true;

    try {
        const response = await fetch(
            chartDataRoute.url({ current_team: teamSlug }),
            {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({
                    start_date: segment.startDate,
                    end_date: segment.endDate,
                    series: segment.config.series,
                }),
            },
        );

        fetchedCharts[segment.chartId] = response.ok
            ? (await response.json()).series
            : [];
    } catch {
        fetchedCharts[segment.chartId] = [];
    } finally {
        loadingCharts[segment.chartId] = false;
    }
}

watch(
    () => props.chartCollapseSignal?.seq,
    () => {
        if (!props.chartCollapseSignal) {
            return;
        }

        const collapsed = props.chartCollapseSignal.collapsed;
        defaultCollapsed.value = collapsed;

        for (const segment of segments.value) {
            if (segment.type === 'chart') {
                collapsedCharts[segment.chartId] = collapsed;
            }
        }
    },
);

watch(
    [segments, () => props.charts, () => props.teamSlug],
    () => {
        for (const segment of segments.value) {
            if (segment.type === 'chart') {
                void fetchChartFallback(segment);
            }
        }
    },
    { immediate: true },
);
</script>

<template>
    <div class="report-comment-content min-w-0 space-y-3">
        <template v-for="segment in segments" :key="segment.key">
            <div
                v-if="segment.type === 'html'"
                class="report-rich-text max-w-none text-foreground"
                v-html="segment.html"
            />
            <div
                v-else
                class="not-prose my-3 min-w-0 overflow-hidden rounded-xl border border-border/70 bg-card shadow-2xs"
                data-report-chart-node
            >
                <div
                    class="flex items-start justify-between gap-2 bg-muted/40 px-3 py-2"
                    :class="
                        !isChartCollapsed(segment.chartId)
                            ? 'border-b border-border/70'
                            : ''
                    "
                >
                    <div class="min-w-0 flex-1">
                        <p
                            class="text-sm leading-snug font-semibold break-words whitespace-normal text-foreground"
                        >
                            {{ segment.title || 'Gráfico' }}
                        </p>
                        <p
                            v-if="segment.startDate && segment.endDate"
                            class="mt-0.5 text-[11px] text-muted-foreground"
                        >
                            {{ formatBrazilianDate(segment.startDate) }} —
                            {{ formatBrazilianDate(segment.endDate) }}
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-1.5">
                        <Loader2
                            v-if="loadingCharts[segment.chartId]"
                            class="size-4 animate-spin text-muted-foreground"
                        />
                        <button
                            type="button"
                            data-test="toggle-preview-chart-collapse"
                            :aria-expanded="!isChartCollapsed(segment.chartId)"
                            :title="
                                isChartCollapsed(segment.chartId)
                                    ? 'Expandir gráfico'
                                    : 'Ocultar gráfico'
                            "
                            class="inline-flex h-7 items-center gap-1 rounded-md border border-border bg-background px-2 text-[11px] font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground"
                            @click="toggleChartCollapse(segment.chartId)"
                        >
                            <ChevronDown
                                v-if="isChartCollapsed(segment.chartId)"
                                class="size-3.5"
                            />
                            <ChevronUp v-else class="size-3.5" />
                            <span>{{
                                isChartCollapsed(segment.chartId)
                                    ? 'Expandir'
                                    : 'Ocultar'
                            }}</span>
                        </button>
                    </div>
                </div>
                <div v-if="!isChartCollapsed(segment.chartId)" class="p-3">
                    <EChartRenderer
                        v-if="getChartSeries(segment.chartId).length"
                        :series="getChartSeries(segment.chartId)"
                        :height="segment.height"
                        :axes="segment.config?.axes"
                        :display="segment.config?.display"
                    />
                    <p
                        v-else-if="!loadingCharts[segment.chartId]"
                        class="py-8 text-center text-xs text-muted-foreground"
                    >
                        Sem dados para o período configurado.
                    </p>
                </div>
            </div>
        </template>
    </div>
</template>

<style scoped>
.report-comment-content :deep(.report-icon-error) {
    color: #dc2626;
}
.report-comment-content :deep(.report-icon-warning) {
    color: #d97706;
}
.report-comment-content :deep(.report-icon-success) {
    color: #059669;
}
.report-comment-content :deep(.report-icon-info) {
    color: #2563eb;
}
.report-comment-content :deep(mark[style*='background-color']) {
    color: #0f172a;
    border-radius: 0.2rem;
    padding: 0.05em 0.2em;
}
</style>
