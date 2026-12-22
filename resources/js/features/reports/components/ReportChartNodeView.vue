<script setup lang="ts">
import {
    ArrowDown,
    ArrowUp,
    ChevronDown,
    ChevronUp,
    GripVertical,
    Loader2,
    Pencil,
    Trash2,
} from '@lucide/vue';
import { NodeViewWrapper } from '@tiptap/vue-3';
import type { NodeViewProps } from '@tiptap/vue-3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import ReportChartPeriodPopover from '@/features/reports/components/ReportChartPeriodPopover.vue';
import { data as chartDataRoute } from '@/routes/reports/charts';
import EChartRenderer from '@/shared/components/charts/EChartRenderer.vue';
import type { ChartSeries } from '@/shared/components/charts/EChartRenderer.vue';

const props = defineProps<NodeViewProps>();
const series = ref<ChartSeries[]>([]);
const isLoading = ref(false);
const isCollapsed = ref(true);
const hasLoaded = ref(false);
const docVersion = ref(0);

const reportDateReference = computed(() => {
    const options = props.extension?.options as
        { getReportDate?: () => string } | undefined;

    return typeof options?.getReportDate === 'function'
        ? options.getReportDate()
        : '';
});

function formatBrazilianDate(value: string): string {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) {
        return value;
    }

    const [year, month, day] = value.split('-');

    return `${day}/${month}/${year}`;
}

function selectChartNode() {
    const pos = props.getPos();

    if (typeof pos !== 'number' || !props.editor) {
        return;
    }

    props.editor.chain().focus().setNodeSelection(pos).run();
}

function handleEditorTransaction() {
    docVersion.value += 1;
}

const moveBounds = computed(() => {
    void docVersion.value;
    const pos = props.getPos();

    if (typeof pos !== 'number' || !props.editor) {
        return { canMoveUp: false, canMoveDown: false };
    }

    const $pos = props.editor.state.doc.resolve(pos);
    const index = $pos.index($pos.depth);
    const parent = $pos.parent;

    return {
        canMoveUp: index > 0,
        canMoveDown: index < parent.childCount - 1,
    };
});

function moveNode(direction: -1 | 1) {
    const pos = props.getPos();

    if (typeof pos !== 'number' || !props.editor) {
        return;
    }

    const { state, view } = props.editor;
    const $pos = state.doc.resolve(pos);
    const parent = $pos.parent;
    const index = $pos.index($pos.depth);
    const targetIndex = index + direction;

    if (targetIndex < 0 || targetIndex >= parent.childCount) {
        return;
    }

    const currentNode = parent.child(index);
    const siblingNode = parent.child(targetIndex);
    const tr = state.tr;

    if (direction === -1) {
        const siblingPos = pos - siblingNode.nodeSize;
        tr.delete(pos, pos + currentNode.nodeSize);
        tr.insert(siblingPos, currentNode);
    } else {
        const afterSiblingPos =
            pos + currentNode.nodeSize + siblingNode.nodeSize;
        tr.insert(afterSiblingPos, currentNode);
        tr.delete(pos, pos + currentNode.nodeSize);
    }

    view.dispatch(tr.scrollIntoView());
}

function handlePeriodSelect(payload: {
    chartId: string;
    startDate: string;
    endDate: string;
}) {
    const samePeriod =
        props.node.attrs.startDate === payload.startDate &&
        props.node.attrs.endDate === payload.endDate;

    if (!samePeriod) {
        props.updateAttributes({
            startDate: payload.startDate,
            endDate: payload.endDate,
        });
    }

    if (isCollapsed.value) {
        hasLoaded.value = false;

        return;
    }

    if (samePeriod) {
        void load();
    }
}

function requestEdit(event: MouseEvent) {
    const position = props.getPos();

    if (position === undefined) {
        return;
    }

    (event.currentTarget as HTMLElement).dispatchEvent(
        new CustomEvent('report-chart-edit', {
            bubbles: true,
            detail: {
                position,
                chart: { ...props.node.attrs },
            },
        }),
    );
}

async function load() {
    const attrs = props.node.attrs;

    if (!attrs.teamSlug || !attrs.series?.length) {
        series.value = [];
        hasLoaded.value = true;

        return;
    }

    isLoading.value = true;

    try {
        const response = await fetch(
            chartDataRoute.url({ current_team: attrs.teamSlug }),
            {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN':
                        document
                            .querySelector<HTMLMetaElement>(
                                'meta[name="csrf-token"]',
                            )
                            ?.getAttribute('content') ?? '',
                },
                body: JSON.stringify({
                    start_date: attrs.startDate,
                    end_date: attrs.endDate,
                    series: attrs.series,
                }),
            },
        );

        series.value = response.ok ? (await response.json()).series : [];
        hasLoaded.value = true;
    } finally {
        isLoading.value = false;
    }
}

watch(
    () => props.node.attrs,
    () => {
        if (isCollapsed.value) {
            hasLoaded.value = false;

            return;
        }

        void load();
    },
    { deep: true },
);

watch(isCollapsed, (collapsed) => {
    if (!collapsed && !hasLoaded.value) {
        void load();
    }
});

onMounted(() => {
    if (!isCollapsed.value) {
        void load();
    }

    props.editor?.on('transaction', handleEditorTransaction);
});

onBeforeUnmount(() => {
    props.editor?.off('transaction', handleEditorTransaction);
});
</script>

<template>
    <NodeViewWrapper
        class="my-2.5 w-full overflow-hidden rounded-lg border border-border bg-card shadow-2xs transition"
        :class="selected ? 'ring-2 ring-primary/60 ring-offset-1' : ''"
        data-report-chart-node
        @click="selectChartNode"
    >
        <div
            data-drag-handle
            data-test="chart-drag-handle"
            title="Arraste para reposicionar o gráfico"
            class="flex cursor-grab flex-wrap items-start justify-between gap-2 bg-muted/40 px-2.5 py-2 select-none active:cursor-grabbing"
            :class="!isCollapsed ? 'border-b border-border/70' : ''"
        >
            <div class="flex min-w-0 flex-1 items-start gap-1.5">
                <GripVertical
                    class="mt-0.5 size-3.5 shrink-0 text-muted-foreground/80"
                />
                <div class="min-w-0 flex-1">
                    <p
                        class="text-xs leading-snug font-semibold break-words whitespace-normal text-foreground"
                    >
                        {{ node.attrs.title || 'Gráfico' }}
                    </p>
                    <p
                        v-if="node.attrs.startDate && node.attrs.endDate"
                        class="mt-0.5 text-[10px] leading-tight text-muted-foreground"
                    >
                        {{ formatBrazilianDate(node.attrs.startDate) }} —
                        {{ formatBrazilianDate(node.attrs.endDate) }}
                    </p>
                </div>
            </div>

            <div
                class="flex shrink-0 flex-wrap items-center gap-1"
                @mousedown.stop
                @click.stop
            >
                <Loader2
                    v-if="isLoading"
                    class="size-3.5 animate-spin text-muted-foreground"
                />

                <div
                    class="flex items-center rounded-md border border-border bg-background/80 p-0.5"
                >
                    <button
                        type="button"
                        data-test="move-chart-up"
                        :disabled="!moveBounds.canMoveUp"
                        title="Mover gráfico para cima"
                        class="grid size-6 place-items-center rounded text-muted-foreground transition hover:bg-muted hover:text-foreground disabled:cursor-not-allowed disabled:opacity-35"
                        @click="moveNode(-1)"
                    >
                        <ArrowUp class="size-3.5" />
                    </button>
                    <button
                        type="button"
                        data-test="move-chart-down"
                        :disabled="!moveBounds.canMoveDown"
                        title="Mover gráfico para baixo"
                        class="grid size-6 place-items-center rounded text-muted-foreground transition hover:bg-muted hover:text-foreground disabled:cursor-not-allowed disabled:opacity-35"
                        @click="moveNode(1)"
                    >
                        <ArrowDown class="size-3.5" />
                    </button>
                </div>

                <button
                    type="button"
                    data-test="toggle-chart-collapse"
                    :aria-expanded="!isCollapsed"
                    :title="
                        isCollapsed ? 'Expandir gráfico' : 'Ocultar gráfico'
                    "
                    class="inline-flex h-7 items-center gap-1 rounded-md border border-border bg-background px-2 text-[11px] font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground"
                    @click="isCollapsed = !isCollapsed"
                >
                    <ChevronDown v-if="isCollapsed" class="size-3.5" />
                    <ChevronUp v-else class="size-3.5" />
                    <span>{{ isCollapsed ? 'Expandir' : 'Ocultar' }}</span>
                </button>

                <ReportChartPeriodPopover
                    v-if="node.attrs.series?.length"
                    :chart-id="String(node.attrs.id || '')"
                    :start-date="String(node.attrs.startDate || '')"
                    :end-date="String(node.attrs.endDate || '')"
                    :report-date-reference="reportDateReference"
                    :is-updating="isLoading"
                    @select="handlePeriodSelect"
                />

                <button
                    type="button"
                    data-test="edit-report-chart"
                    title="Editar gráfico"
                    class="inline-flex h-7 items-center gap-1 rounded-md border border-border bg-background px-2 text-[11px] font-medium text-foreground transition hover:bg-muted"
                    @click="requestEdit"
                >
                    <Pencil class="size-3" /> Editar
                </button>

                <button
                    type="button"
                    data-test="delete-report-chart"
                    title="Remover gráfico"
                    class="grid size-7 place-items-center rounded-md border border-border bg-background text-destructive/80 transition hover:bg-destructive/10 hover:text-destructive"
                    @click="deleteNode()"
                >
                    <Trash2 class="size-3.5" />
                </button>
            </div>
        </div>

        <div v-if="!isCollapsed" class="p-3">
            <EChartRenderer
                v-if="series.length"
                :series="series"
                :height="Number(node.attrs.height) || 340"
                :axes="node.attrs.axes"
                :display="node.attrs.display"
            />
            <p
                v-else-if="!isLoading"
                class="py-6 text-center text-xs text-muted-foreground"
            >
                Sem dados para o período configurado.
            </p>
        </div>
    </NodeViewWrapper>
</template>
