<script setup lang="ts">
import { ChevronDown, ChevronUp, LineChart, Loader2 } from '@lucide/vue';
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue';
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

const props = withDefaults(
    defineProps<{
        html: string;
        document?: Record<string, unknown> | null;
        charts?: Record<string, ChartSeries[]>;
        teamSlug?: string;
        chartCollapseSignal?: { seq: number; collapsed: boolean } | null;
        chartsCollapsed?: boolean;
        imagesCollapsed?: boolean;
        clientChartStyle?: boolean;
    }>(),
    {
        document: null,
        charts: undefined,
        teamSlug: undefined,
        chartCollapseSignal: null,
        chartsCollapsed: false,
        imagesCollapsed: false,
        clientChartStyle: false,
    },
);

const USER_IMAGE_SELECTOR = 'img:not(.siac-marcador)';
const IMAGE_ICON_SVG =
    '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="18" height="18" x="3" y="3" rx="2" ry="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>';
const CHEVRON_DOWN_SVG =
    '<svg class="report-image-icon-expand" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>';
const CHEVRON_UP_SVG =
    '<svg class="report-image-icon-collapse" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m18 15-6-6-6 6"/></svg>';

const contentRef = ref<HTMLElement | null>(null);
const collapsedImages = reactive<Record<string, boolean>>({});

const fetchedCharts = reactive<Record<string, ChartSeries[]>>({});
const loadingCharts = reactive<Record<string, boolean>>({});
const collapsedCharts = reactive<Record<string, boolean>>({});
const defaultCollapsed = ref(props.chartsCollapsed);

function isChartCollapsed(chartId: string): boolean {
    if (chartId in collapsedCharts) {
        return collapsedCharts[chartId];
    }

    return defaultCollapsed.value;
}

function fetchVisibleCharts(): void {
    for (const segment of segments.value) {
        if (segment.type === 'chart' && !isChartCollapsed(segment.chartId)) {
            void fetchChartFallback(segment);
        }
    }
}

function toggleChartCollapse(chartId: string): void {
    const nextCollapsed = !isChartCollapsed(chartId);
    collapsedCharts[chartId] = nextCollapsed;

    if (!nextCollapsed) {
        const segment = segments.value.find(
            (item): item is Extract<CommentSegment, { type: 'chart' }> =>
                item.type === 'chart' && item.chartId === chartId,
        );

        if (segment) {
            void fetchChartFallback(segment);
        }
    }
}

function isImageCollapsed(imageKey: string): boolean {
    if (imageKey in collapsedImages) {
        return collapsedImages[imageKey];
    }

    return Boolean(props.imagesCollapsed);
}

/**
 * Envolve as imagens coladas pelo usuário (ignorando os marcadores de
 * status) com um contêiner que permite recolhê-las e expandi-las.
 */
function wrapUserImages(parsed: Document): void {
    parsed.querySelectorAll(USER_IMAGE_SELECTOR).forEach((img, index) => {
        const wrapper = parsed.createElement('span');
        wrapper.className = 'report-image-wrap';
        wrapper.setAttribute('data-report-image', String(index));
        wrapper.setAttribute('data-collapsed', 'false');

        const placeholder = parsed.createElement('span');
        placeholder.className = 'report-image-placeholder';
        placeholder.innerHTML = `${IMAGE_ICON_SVG}<span>Imagem</span>`;

        const toggle = parsed.createElement('button');
        toggle.className = 'report-image-toggle';
        toggle.setAttribute('type', 'button');
        toggle.setAttribute('data-test', 'toggle-preview-image-collapse');
        toggle.setAttribute('data-report-image-toggle', String(index));
        toggle.innerHTML = `${CHEVRON_DOWN_SVG}${CHEVRON_UP_SVG}`;

        img.replaceWith(wrapper);
        wrapper.append(placeholder, img, toggle);
    });
}

function syncImageStates(): void {
    contentRef.value
        ?.querySelectorAll<HTMLElement>('[data-report-image]')
        .forEach((wrapper) => {
            const collapsed = isImageCollapsed(
                wrapper.getAttribute('data-report-image') ?? '',
            );
            wrapper.setAttribute(
                'data-collapsed',
                collapsed ? 'true' : 'false',
            );

            const toggle = wrapper.querySelector<HTMLElement>(
                '[data-report-image-toggle]',
            );
            const label = collapsed ? 'Expandir imagem' : 'Ocultar imagem';
            toggle?.setAttribute('title', label);
            toggle?.setAttribute('aria-label', label);
            toggle?.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        });
}

function handleContentClick(event: MouseEvent): void {
    const toggle = (event.target as HTMLElement | null)?.closest(
        '[data-report-image-toggle]',
    );

    if (!toggle) {
        return;
    }

    event.preventDefault();

    const imageKey = toggle.getAttribute('data-report-image-toggle') ?? '';
    collapsedImages[imageKey] = !isImageCollapsed(imageKey);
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
    wrapUserImages(parsed);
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

        if (!collapsed) {
            fetchVisibleCharts();
        }
    },
);

watch(
    () => props.chartsCollapsed,
    (collapsed) => {
        defaultCollapsed.value = collapsed;

        for (const key of Object.keys(collapsedCharts)) {
            delete collapsedCharts[key];
        }

        if (!collapsed) {
            fetchVisibleCharts();
        }
    },
);

watch(
    () => props.imagesCollapsed,
    () => {
        for (const key of Object.keys(collapsedImages)) {
            delete collapsedImages[key];
        }
    },
);

watch(
    [segments, () => props.imagesCollapsed, collapsedImages],
    syncImageStates,
    {
        flush: 'post',
        deep: true,
    },
);

onMounted(() => {
    void nextTick(syncImageStates);
});

watch(
    [segments, () => props.charts, () => props.teamSlug],
    () => {
        fetchVisibleCharts();
    },
    { immediate: true },
);
</script>

<template>
    <div
        ref="contentRef"
        class="report-comment-content min-w-0 space-y-3"
        @click="handleContentClick"
    >
        <template v-for="segment in segments" :key="segment.key">
            <div
                v-if="segment.type === 'html'"
                class="report-rich-text max-w-none text-foreground"
                v-html="segment.html"
            />
            <div
                v-else-if="clientChartStyle"
                class="not-prose my-3 w-full min-w-0 overflow-hidden rounded-xl border transition-all duration-150 lg:w-[70%]"
                :class="
                    isChartCollapsed(segment.chartId)
                        ? 'border-emerald-700/25 bg-emerald-50/60 shadow-xs hover:border-emerald-700/40 hover:bg-emerald-50/90 dark:border-emerald-400/25 dark:bg-emerald-950/35 dark:hover:border-emerald-400/40 dark:hover:bg-emerald-950/55'
                        : 'border-border/80 bg-card shadow-2xs'
                "
                data-report-chart-node
            >
                <button
                    type="button"
                    data-test="toggle-preview-chart-collapse"
                    :aria-expanded="!isChartCollapsed(segment.chartId)"
                    :title="
                        isChartCollapsed(segment.chartId)
                            ? 'Clique para expandir o gráfico'
                            : 'Clique para recolher o gráfico'
                    "
                    class="group flex w-full cursor-pointer items-center gap-3 px-3.5 py-2.5 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-hidden focus-visible:ring-inset"
                    :class="
                        !isChartCollapsed(segment.chartId)
                            ? 'border-b border-border/70 bg-muted/35 hover:bg-muted/60'
                            : ''
                    "
                    @click="toggleChartCollapse(segment.chartId)"
                >
                    <span
                        aria-hidden="true"
                        class="inline-flex size-8 shrink-0 items-center justify-center rounded-lg border transition-colors"
                        :class="
                            isChartCollapsed(segment.chartId)
                                ? 'border-emerald-700/20 bg-emerald-600/10 text-emerald-700 group-hover:bg-emerald-600/15 dark:border-emerald-400/25 dark:bg-emerald-500/15 dark:text-emerald-300'
                                : 'border-border/80 bg-background text-primary group-hover:border-primary/30 group-hover:bg-primary/5'
                        "
                    >
                        <LineChart class="size-4" />
                    </span>

                    <div class="min-w-0 flex-1">
                        <p
                            class="text-[13.5px] leading-snug font-semibold break-words whitespace-normal text-foreground"
                        >
                            {{ segment.title || 'Gráfico' }}
                        </p>
                        <p
                            v-if="segment.startDate && segment.endDate"
                            class="mt-0.5 text-[11px] font-medium text-muted-foreground tabular-nums"
                        >
                            {{ formatBrazilianDate(segment.startDate) }} —
                            {{ formatBrazilianDate(segment.endDate) }}
                        </p>
                    </div>

                    <Loader2
                        v-if="loadingCharts[segment.chartId]"
                        class="size-4 shrink-0 animate-spin text-muted-foreground"
                    />
                </button>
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
.report-comment-content :deep(.report-image-wrap) {
    position: relative;
    display: block;
    width: fit-content;
    max-width: 100%;
}
.report-comment-content :deep(.report-image-placeholder) {
    display: none;
}
.report-comment-content :deep(.report-image-toggle) {
    position: absolute;
    top: 0.375rem;
    right: 0.375rem;
    display: grid;
    width: 1.5rem;
    height: 1.5rem;
    place-items: center;
    border: 1px solid var(--border);
    border-radius: 0.375rem;
    background: var(--background);
    color: var(--muted-foreground);
    cursor: pointer;
    box-shadow: 0 1px 2px rgb(0 0 0 / 0.05);
}
.report-comment-content :deep(.report-image-toggle:hover) {
    background: var(--muted);
    color: var(--foreground);
}
.report-comment-content :deep(.report-image-icon-expand) {
    display: none;
}
.report-comment-content :deep(.report-image-wrap[data-collapsed='true']) {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin: 0.25rem 0;
    padding: 0.25rem 0.25rem 0.25rem 0.625rem;
    border: 1px solid var(--border);
    border-radius: 0.375rem;
    background: color-mix(in oklab, var(--muted) 40%, transparent);
}
.report-comment-content :deep(.report-image-wrap[data-collapsed='true'] > img) {
    display: none;
}
.report-comment-content
    :deep(.report-image-wrap[data-collapsed='true'] .report-image-placeholder) {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.75rem;
    font-weight: 500;
    color: var(--muted-foreground);
}
.report-comment-content
    :deep(.report-image-wrap[data-collapsed='true'] .report-image-toggle) {
    position: static;
    box-shadow: none;
}
.report-comment-content
    :deep(.report-image-wrap[data-collapsed='true'] .report-image-icon-expand) {
    display: block;
}
.report-comment-content
    :deep(
        .report-image-wrap[data-collapsed='true'] .report-image-icon-collapse
    ) {
    display: none;
}
.report-comment-content :deep(mark[style*='background-color']) {
    color: #0f172a;
    border-radius: 0.2rem;
    padding: 0.05em 0.2em;
}
</style>
