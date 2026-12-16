<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    CalendarDays,
    CheckCircle2,
    ChevronDown,
    ClipboardList,
    Link2,
    Loader2,
    Mail,
    MessageSquareText,
    Pencil,
    ShieldCheck,
    Users,
} from '@lucide/vue';
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue';
import ClientReportCommentsSection from '@/features/reports/components/ClientReportCommentsSection.vue';
import type { ClientReportCommentItem } from '@/features/reports/components/ClientReportCommentsSection.vue';
import ClientReportDeviationsModal from '@/features/reports/components/ClientReportDeviationsModal.vue';
import ClientReportFloatingMenus from '@/features/reports/components/ClientReportFloatingMenus.vue';
import type { SummarySystemRow } from '@/features/reports/components/ClientReportSummaryPanel.vue';
import ClientReportToolbar from '@/features/reports/components/ClientReportToolbar.vue';
import type { CentralCommentEntry } from '@/features/reports/components/ClientReportToolbar.vue';
import ParameterChartModal from '@/features/reports/components/ParameterChartModal.vue';
import ReportCommentContent from '@/features/reports/components/ReportCommentContent.vue';
import ReportHorizontalDataTable from '@/features/reports/components/ReportHorizontalDataTable.vue';
import { useReportDock } from '@/features/reports/composables/useReportDock';
import {
    computeSystemStats,
    formatDateBr,
    formatDateTimeBr,
    sortReportParametersByOrder,
} from '@/features/reports/reportMetrics';
import type { DeviationEntry } from '@/features/reports/reportMetrics';
import type {
    ReportAccessSummary,
    ReportTableData,
    ReportTableParameter,
    ViewPreferences,
} from '@/features/reports/types';
import { show as showReport } from '@/routes/reports';
import type { ChartSeries } from '@/shared/components/charts/EChartRenderer.vue';
import { Button } from '@/shared/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/shared/components/ui/dialog';
import type { Team } from '@/shared/types';

type ReportComment = ClientReportCommentItem;

interface ReportItem {
    id: number;
    show_data_results: boolean;
    hide_data: boolean;
    is_stopped: boolean;
    comment: string | null;
    document?: Record<string, unknown> | null;
    charts?: Record<string, ChartSeries[]>;
    comments: ReportComment[];
}

interface SystemSection {
    id: number;
    name: string;
    sort_order: number;
    item: ReportItem;
}

interface RecipientInfo {
    id?: number;
    name: string;
    email: string;
    last_sent_at?: string | null;
    last_failed_at?: string | null;
    last_accessed_at?: string | null;
    send_count?: number;
    is_admin?: boolean;
    revoked_at?: string | null;
    is_queued?: boolean;
}

const props = withDefaults(
    defineProps<{
        report: {
            id: number;
            title: string;
            status: string;
            date_reference: string;
            team_name: string;
            team_logo_url?: string | null;
            finished_at?: string | null;
            emailed_at?: string | null;
            email_count?: number;
            issuer_name?: string | null;
        };
        systems: SystemSection[];
        dataBySystem: Record<number, ReportTableData>;
        recipients?: RecipientInfo[];
        recipient?: RecipientInfo | null;
        activeRecipientsCount?: number;
        accessSummary?: ReportAccessSummary;
        isPreview?: boolean;
        currentTeam?: Team;
        commentSubmitUrlGenerator: (systemItemId?: number) => string;
        commentUpdateUrlGenerator?: (commentId: number) => string;
        notifyInteractionsUrl?: string;
        chartUrlGenerator: (
            systemId: number,
            parameterId: number,
            type: 'line' | 'bar',
        ) => string;
    }>(),
    {
        recipients: () => [],
        recipient: null,
        activeRecipientsCount: undefined,
        isPreview: false,
        currentTeam: undefined,
        commentUpdateUrlGenerator: undefined,
        notifyInteractionsUrl: undefined,
    },
);

const emit = defineEmits<{
    openRecipients: [];
}>();

const createDefaultPreferences = (): ViewPreferences => ({
    tableFont: 14,
    technicalFont: 14,
    categories: {
        ON: true,
        LAB: true,
        OP: true,
        CALC: true,
        PORT: true,
    },
    showTags: false,
    showMean: true,
    showCharts: true,
    showImages: true,
});

const preferences = ref<ViewPreferences>(createDefaultPreferences());
const chartCollapseSignal = ref<{ seq: number; collapsed: boolean } | null>(
    null,
);
let chartCollapseSeq = 0;
const compactBlockIds = reactive<Record<number, boolean>>({});
const tableOpenBySystem = reactive<Record<number, boolean>>({});
const groupModeByBlock = reactive<Record<number, 'system' | 'parameter'>>({});
const repliesOpenByBlock = reactive<Record<number, boolean>>({});
const composingByBlock = reactive<Record<number, boolean>>({});
const isSubmittingComment = reactive<Record<number, boolean>>({});
const commentFeedbackByBlock = reactive<Record<number, string>>({});
const commentSectionRefs = reactive<
    Record<number, InstanceType<typeof ClientReportCommentsSection> | null>
>({});
const seenCommentIds = ref<number[]>([]);
const showRecipientsList = ref(false);
const highlightedBlockId = ref<number | null>(null);
const dockAnchorRef = ref<HTMLElement | null>(null);
const dockRef = ref<HTMLElement | null>(null);
const toolbarRef = ref<InstanceType<typeof ClientReportToolbar> | null>(null);

const { toolsCollapsed, dockSpacerHeight, toolbarHeight, setToolsCollapsed } =
    useReportDock({
        anchorRef: dockAnchorRef,
        dockRef,
        getToolsContentEl: () => toolbarRef.value?.toolsContentRef ?? null,
        onStateChange: () => toolbarRef.value?.closeMenus(),
    });

const chart = ref<{ open: boolean; url: string; title: string }>({
    open: false,
    url: '',
    title: '',
});

const deviationsModal = ref<{
    open: boolean;
    systemName: string;
    deviations: DeviationEntry[];
}>({
    open: false,
    systemName: '',
    deviations: [],
});

const activeCount = computed(
    () =>
        props.activeRecipientsCount ??
        props.recipients.filter((r) => !r.revoked_at).length,
);

const sentRecipientsCount = computed(
    () => props.recipients.filter((r) => Boolean(r.last_sent_at)).length,
);

const accessedRecipientsCount = computed(
    () =>
        props.accessSummary?.total_accesses ??
        props.recipients.filter((r) => Boolean(r.last_accessed_at)).length,
);

const queuedRecipientsCount = computed(
    () =>
        props.recipients.filter((r) => !r.revoked_at && Boolean(r.is_queued))
            .length,
);

const failedRecipientsCount = computed(
    () =>
        props.recipients.filter(
            (r) => !r.revoked_at && !r.is_queued && Boolean(r.last_failed_at),
        ).length,
);

function isTableOpen(system: SystemSection): boolean {
    if (!props.dataBySystem[system.id]) {
        return false;
    }

    if (system.id in tableOpenBySystem) {
        return tableOpenBySystem[system.id];
    }

    return !system.item.hide_data;
}

function toggleTable(system: SystemSection): void {
    if (!props.dataBySystem[system.id]) {
        return;
    }

    const next = !isTableOpen(system);
    tableOpenBySystem[system.id] = next;

    if (next) {
        compactBlockIds[system.id] = false;
    }
}

function handleBlockHeaderClick(
    event: MouseEvent,
    system: SystemSection,
): void {
    const target = event.target as HTMLElement;

    if (target.closest('button, a, input, select, textarea')) {
        return;
    }

    toggleTable(system);
}

function getSubSystems(
    system: SystemSection,
): Array<{ id: number; name: string; parameters: ReportTableParameter[] }> {
    const data = props.dataBySystem[system.id];

    if (!data || !data.parameters.length) {
        return [];
    }

    const map = new Map<
        number,
        { id: number; name: string; parameters: ReportTableParameter[] }
    >();

    for (const param of data.parameters) {
        const sid = param.monitored_system_id ?? system.id;
        const sname = param.system_name || system.name;

        if (!map.has(sid)) {
            map.set(sid, { id: sid, name: sname, parameters: [] });
        }

        map.get(sid)!.parameters.push(param);
    }

    return Array.from(map.values()).map((sub) => ({
        ...sub,
        parameters: sortReportParametersByOrder(sub.parameters),
    }));
}

function isGroupedBlock(system: SystemSection): boolean {
    return getSubSystems(system).length > 1;
}

function getGroupMode(systemId: number): 'system' | 'parameter' {
    return groupModeByBlock[systemId] ?? 'system';
}

function setGroupMode(systemId: number, mode: 'system' | 'parameter'): void {
    groupModeByBlock[systemId] = mode;
}

function setViewMode(mode: 'all' | 'none' | 'compact'): void {
    for (const system of props.systems) {
        if (mode === 'all') {
            compactBlockIds[system.id] = false;
            tableOpenBySystem[system.id] = true;
        } else if (mode === 'none') {
            compactBlockIds[system.id] = false;
            tableOpenBySystem[system.id] = false;
        } else {
            compactBlockIds[system.id] = true;
            tableOpenBySystem[system.id] = false;
        }
    }
}

function setChartsCollapsed(collapsed: boolean): void {
    chartCollapseSignal.value = {
        seq: ++chartCollapseSeq,
        collapsed,
    };
}

function resetPreferences(): void {
    preferences.value = createDefaultPreferences();
    setChartsCollapsed(false);

    for (const system of props.systems) {
        delete compactBlockIds[system.id];
        delete tableOpenBySystem[system.id];
        delete groupModeByBlock[system.id];
    }
}

function getMetricsForBlock(
    system: SystemSection,
    filterSubSystemId?: number | null,
) {
    if (!props.dataBySystem[system.id]) {
        return computeSystemStats(undefined);
    }

    return computeSystemStats(props.dataBySystem[system.id], filterSubSystemId);
}

const summaryRows = computed<SummarySystemRow[]>(() =>
    props.systems.map((system) => ({
        id: system.id,
        name: system.name,
        hideData: !props.dataBySystem[system.id],
        metrics: getMetricsForBlock(system),
    })),
);

const summaryTotals = computed(() => {
    let total = 0;
    let eligible = 0;
    let deviations = 0;

    for (const row of summaryRows.value) {
        if (!row.hideData) {
            total += row.metrics.total;
            eligible += row.metrics.eligible;
            deviations += row.metrics.deviations;
        }
    }

    return { total, eligible, deviations };
});

const centralComments = computed<CentralCommentEntry[]>(() =>
    props.systems.flatMap((system) =>
        system.item.comments.map((comment) => ({
            id: comment.id,
            systemId: system.id,
            systemName: system.name,
            author: comment.author,
            isConsucal: comment.is_consucal,
            body: comment.body,
            createdAt: comment.created_at,
            updatedAt: comment.updated_at,
            history: comment.history,
        })),
    ),
);

const seenStorageKey = computed(() => {
    const role =
        props.isPreview || props.recipient?.is_admin ? 'admin' : 'client';

    return `siac:report-seen-comments:${props.report.id}:${role}`;
});

function loadSeenCommentIds(): void {
    try {
        const raw = window.localStorage.getItem(seenStorageKey.value);

        if (!raw) {
            return;
        }

        const parsed = JSON.parse(raw);

        if (Array.isArray(parsed)) {
            seenCommentIds.value = parsed.filter(
                (id): id is number => typeof id === 'number',
            );
        }
    } catch {
        // Ignore storage errors
    }
}

function persistSeenCommentIds(ids: number[]): void {
    seenCommentIds.value = ids;

    try {
        window.localStorage.setItem(seenStorageKey.value, JSON.stringify(ids));
    } catch {
        // Ignore storage errors
    }
}

function markCommentsSeen(commentIds: number[]): void {
    if (commentIds.length === 0) {
        return;
    }

    const merged = Array.from(
        new Set([...seenCommentIds.value, ...commentIds]),
    );

    if (merged.length !== seenCommentIds.value.length) {
        persistSeenCommentIds(merged);
    }
}

function getUnreadCountForSystem(system: SystemSection): number {
    return system.item.comments.filter(
        (comment) =>
            !comment.is_own && !seenCommentIds.value.includes(comment.id),
    ).length;
}

const totalUnreadCommentsCount = computed(() =>
    props.systems.reduce(
        (total, system) => total + getUnreadCountForSystem(system),
        0,
    ),
);

function markAllCommentsSeen(): void {
    const allIds = props.systems.flatMap((system) =>
        system.item.comments.map((comment) => comment.id),
    );
    markCommentsSeen(allIds);
}

onMounted(() => {
    loadSeenCommentIds();
});

async function navigateToBlock(systemId: number): Promise<void> {
    const system = props.systems.find((s) => s.id === systemId);

    if (system) {
        compactBlockIds[system.id] = false;

        if (props.dataBySystem[system.id]) {
            tableOpenBySystem[system.id] = true;
        }
    }

    highlightedBlockId.value = systemId;
    await nextTick();
    document
        .getElementById(`report-block-${systemId}`)
        ?.scrollIntoView({ behavior: 'smooth', block: 'start' });

    window.setTimeout(() => {
        if (highlightedBlockId.value === systemId) {
            highlightedBlockId.value = null;
        }
    }, 2000);
}

function openDeviations(
    system: SystemSection,
    subSystemId?: number | null,
    subSystemName?: string,
): void {
    const metrics = getMetricsForBlock(system, subSystemId);
    deviationsModal.value = {
        open: true,
        systemName: subSystemName || system.name,
        deviations: metrics.deviationEntries,
    };
}

function openChart(
    system: SystemSection,
    parameterId: number,
    type: 'line' | 'bar',
): void {
    const parameter = props.dataBySystem[system.id]?.parameters.find(
        (item) => item.id === parameterId,
    );
    chart.value = {
        open: true,
        title: `${system.name} · ${parameter?.name ?? 'Parâmetro'} (${type === 'bar' ? 'barras' : 'linha'})`,
        url: props.chartUrlGenerator(system.id, parameterId, type),
    };
}

function toggleReplies(system: SystemSection): void {
    const next = !repliesOpenByBlock[system.id];
    repliesOpenByBlock[system.id] = next;

    if (next) {
        markCommentsSeen(system.item.comments.map((comment) => comment.id));
    }
}

function toggleCompose(system: SystemSection): void {
    const next = !composingByBlock[system.id];
    composingByBlock[system.id] = next;
    commentFeedbackByBlock[system.id] = '';

    if (next) {
        repliesOpenByBlock[system.id] = true;
        markCommentsSeen(system.item.comments.map((comment) => comment.id));
    }
}

function cancelCompose(system: SystemSection): void {
    composingByBlock[system.id] = false;
}

interface OwnInteractionEntry {
    systemId: number;
    systemName: string;
    comment: ReportComment;
}

const ownInteractions = computed<OwnInteractionEntry[]>(() => {
    const entries: OwnInteractionEntry[] = [];

    for (const system of props.systems) {
        for (const comment of system.item.comments) {
            if (!comment.is_own) {
                continue;
            }

            entries.push({
                systemId: system.id,
                systemName: system.name,
                comment,
            });
        }
    }

    return entries.sort((a, b) => b.comment.id - a.comment.id);
});

const pendingInteractions = computed(() =>
    ownInteractions.value.filter((entry) => !entry.comment.notified_at),
);

const pendingPanelOpen = ref(false);
const selectedInteractionIds = ref<number[]>(
    pendingInteractions.value.map((entry) => entry.comment.id),
);
const notifyConfirmOpen = ref(false);
const isNotifying = ref(false);
const notifyStatusMessage = ref('');
const notifyErrorMessage = ref('');

watch(
    () => pendingInteractions.value.map((entry) => entry.comment.id),
    (currentPendingIds, previousPendingIds = []) => {
        const pendingSet = new Set(currentPendingIds);
        const previousSet = new Set(previousPendingIds);
        const retained = selectedInteractionIds.value.filter((id) =>
            pendingSet.has(id),
        );
        const newlyAdded = currentPendingIds.filter(
            (id) => !previousSet.has(id),
        );

        selectedInteractionIds.value = [
            ...new Set([...retained, ...newlyAdded]),
        ];
    },
    { immediate: true },
);

const canNotifyInteractions = computed(
    () =>
        Boolean(props.notifyInteractionsUrl) &&
        props.report.status === 'completed' &&
        selectedInteractionIds.value.length > 0,
);

function toggleInteractionSelection(commentId: number): void {
    if (selectedInteractionIds.value.includes(commentId)) {
        selectedInteractionIds.value = selectedInteractionIds.value.filter(
            (id) => id !== commentId,
        );

        return;
    }

    selectedInteractionIds.value = [...selectedInteractionIds.value, commentId];
}

function formatInteractionDateTime(value: string | null | undefined): string {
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

function confirmNotifyInteractions(): void {
    if (
        !props.notifyInteractionsUrl ||
        !canNotifyInteractions.value ||
        isNotifying.value
    ) {
        return;
    }

    notifyStatusMessage.value = '';
    notifyErrorMessage.value = '';
    isNotifying.value = true;

    router.post(
        props.notifyInteractionsUrl,
        {
            comment_ids: selectedInteractionIds.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                notifyConfirmOpen.value = false;
                notifyStatusMessage.value =
                    'E-mail de notificação enfileirado para os destinatários.';
            },
            onError: (errors) => {
                notifyConfirmOpen.value = false;
                notifyErrorMessage.value =
                    errors.comment_ids ??
                    errors.report ??
                    'Não foi possível enfileirar a notificação por e-mail.';
            },
            onFinish: () => {
                isNotifying.value = false;
            },
        },
    );
}

function publishComment(system: SystemSection, rawBody: string): void {
    const body = rawBody.trim();

    if (!body || isSubmittingComment[system.item.id]) {
        return;
    }

    isSubmittingComment[system.item.id] = true;
    commentFeedbackByBlock[system.id] = '';
    const url = props.commentSubmitUrlGenerator(system.item.id);

    router.post(
        url,
        {
            report_item_id: system.item.id,
            body,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                commentSectionRefs[system.id]?.resetDraft();
                composingByBlock[system.id] = false;
                repliesOpenByBlock[system.id] = true;
                pendingPanelOpen.value = true;
                commentFeedbackByBlock[system.id] =
                    'Comentário registrado. Notificação por e-mail disponível na central flutuante.';
                notifyStatusMessage.value = '';
                notifyErrorMessage.value = '';
            },
            onFinish: () => {
                isSubmittingComment[system.item.id] = false;
            },
        },
    );
}

function updateComment(
    system: SystemSection,
    commentId: number,
    rawBody: string,
): void {
    const body = rawBody.trim();

    if (
        !body ||
        !props.commentUpdateUrlGenerator ||
        isSubmittingComment[system.item.id]
    ) {
        return;
    }

    isSubmittingComment[system.item.id] = true;
    commentFeedbackByBlock[system.id] = '';
    const url = props.commentUpdateUrlGenerator(commentId);

    router.patch(
        url,
        { body },
        {
            preserveScroll: true,
            onSuccess: () => {
                commentSectionRefs[system.id]?.resetDraft();
                composingByBlock[system.id] = false;
                repliesOpenByBlock[system.id] = true;
                pendingPanelOpen.value = true;
                commentFeedbackByBlock[system.id] =
                    'Edição salva no histórico do comentário.';
                notifyStatusMessage.value = '';
                notifyErrorMessage.value = '';
            },
            onFinish: () => {
                isSubmittingComment[system.item.id] = false;
            },
        },
    );
}
</script>

<template>
    <div
        class="report-view-theme min-h-full w-full min-w-0 flex-1 bg-background text-foreground"
        :style="{ '--toolbar-height': `${toolbarHeight}px` }"
    >
        <div
            class="mx-auto w-full min-w-0 py-4 lg:py-6"
            :class="
                systems.length > 0
                    ? 'max-w-[1756px] px-4 md:px-2'
                    : 'max-w-[1640px] px-4 lg:px-6'
            "
        >
            <!-- Área Administrativa (exclusiva da Prévia do Administrador) -->
            <section
                v-if="isPreview"
                aria-label="Área administrativa"
                class="mb-4 rounded-xl border border-l-4 border-[var(--report-admin-border)] border-l-[var(--report-admin-accent)] bg-[var(--report-admin-bg)] p-4 text-[var(--report-admin-ink)] shadow-2xs"
                :class="systems.length > 0 ? 'md:mx-[50px]' : ''"
            >
                <div
                    class="mb-3 flex flex-wrap items-center justify-between gap-3 border-b border-[var(--report-admin-border)] pb-2.5"
                >
                    <div class="flex flex-wrap items-center gap-2.5">
                        <span
                            class="inline-flex items-center gap-1.5 text-[11px] font-bold tracking-wider text-[var(--report-admin-ink)] uppercase"
                        >
                            <ShieldCheck class="size-4" />
                            ÁREA ADMINISTRATIVA
                        </span>
                        <span
                            class="border-l border-[var(--report-admin-border)] pl-2.5 text-[11px] text-[var(--report-admin-ink)] opacity-90"
                        >
                            Visível somente para administradores
                        </span>
                    </div>

                    <Link
                        v-if="currentTeam"
                        :href="
                            showReport.url({
                                current_team: currentTeam.slug,
                                report: report.id,
                            })
                        "
                        data-test="preview-edit-button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-[var(--report-admin-btn-border)] bg-[var(--report-admin-btn)] px-3.5 py-1.5 text-xs font-bold text-[var(--report-admin-btn-ink)] shadow-sm transition hover:bg-[var(--report-admin-btn-hover)]"
                    >
                        <Pencil class="size-3.5" />
                        <span>Ir para o modo de edição</span>
                    </Link>
                </div>

                <div
                    class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4 lg:gap-4"
                >
                    <div
                        class="lg:border-r lg:border-[var(--report-admin-border)] lg:pr-3"
                    >
                        <div
                            class="text-[9.5px] font-semibold tracking-wider text-[var(--report-admin-ink)] uppercase opacity-80"
                        >
                            Status do relatório
                        </div>
                        <strong
                            class="mt-1 inline-flex items-center gap-1.5 text-[12.5px] font-semibold"
                            :class="
                                report.status === 'completed'
                                    ? 'text-emerald-700 dark:text-emerald-300'
                                    : 'text-[#a85a11] dark:text-[#f4bd79]'
                            "
                        >
                            <span
                                class="size-2 rounded-full"
                                :class="
                                    report.status === 'completed'
                                        ? 'bg-emerald-500'
                                        : 'bg-[#d58b32]'
                                "
                            />
                            {{
                                report.status === 'completed'
                                    ? 'Emitido / Finalizado'
                                    : 'Em elaboração'
                            }}
                        </strong>
                    </div>

                    <div
                        class="lg:border-r lg:border-[var(--report-admin-border)] lg:pr-3"
                    >
                        <div
                            class="text-[9.5px] font-semibold tracking-wider text-[var(--report-admin-ink)] uppercase opacity-80"
                        >
                            Responsável pela emissão
                        </div>
                        <strong class="mt-1 block text-[12.5px] font-semibold">
                            {{
                                report.issuer_name ||
                                recipient?.name ||
                                'Administrador Consucal'
                            }}
                        </strong>
                        <span class="text-[10.5px] opacity-80">
                            {{
                                recipient?.is_admin
                                    ? 'Administrador Consucal'
                                    : 'Emissor registrado'
                            }}
                        </span>
                    </div>

                    <div
                        class="lg:border-r lg:border-[var(--report-admin-border)] lg:pr-3"
                    >
                        <div
                            class="text-[9.5px] font-semibold tracking-wider text-[var(--report-admin-ink)] uppercase opacity-80"
                        >
                            Data e hora de emissão
                        </div>
                        <strong class="mt-1 block text-[12.5px] font-semibold">
                            {{
                                report.finished_at
                                    ? formatDateTimeBr(report.finished_at)
                                    : 'Pendente'
                            }}
                        </strong>
                    </div>

                    <div>
                        <div
                            class="text-[9.5px] font-semibold tracking-wider text-[var(--report-admin-ink)] uppercase opacity-80"
                        >
                            Destinatários e envios
                        </div>
                        <strong class="mt-1 block text-[12.5px] font-semibold">
                            {{ activeCount }} destinatário(s) ·
                            {{ sentRecipientsCount }} envio(s) ·
                            {{ accessedRecipientsCount }} acesso(s)
                            <template v-if="queuedRecipientsCount > 0">
                                ·
                                <span
                                    class="inline-flex items-center gap-1 text-sky-700 dark:text-sky-300"
                                >
                                    <Loader2 class="size-3 animate-spin" />
                                    {{ queuedRecipientsCount }} na fila
                                </span>
                            </template>
                            <template v-if="failedRecipientsCount > 0">
                                ·
                                <span
                                    data-test="preview-failed-indicator"
                                    class="inline-flex items-center gap-1 text-destructive"
                                >
                                    <AlertTriangle class="size-3" />
                                    {{ failedRecipientsCount }} falha(s)
                                </span>
                            </template>
                        </strong>
                        <button
                            type="button"
                            class="mt-0.5 inline-flex items-center gap-1 text-[10.5px] font-semibold underline underline-offset-2 hover:opacity-80"
                            @click="emit('openRecipients')"
                        >
                            Gerenciar destinatários, envios e acessos
                        </button>
                    </div>
                </div>
            </section>

            <!-- Âncora e Dock Sticky (Cabeçalho do Relatório + Ferramentas) -->
            <div
                ref="dockAnchorRef"
                aria-hidden="true"
                class="h-0 [overflow-anchor:none]"
                :class="systems.length > 0 ? 'md:mx-[50px]' : ''"
            />
            <div
                ref="dockRef"
                data-test="report-dock"
                class="sticky top-0 z-30 -mt-1 mb-4 space-y-2 bg-background pt-1 pb-1 [overflow-anchor:none]"
                :class="systems.length > 0 ? 'md:mx-[50px]' : ''"
            >
                <!-- Cabeçalho Institucional do Relatório -->
                <header
                    data-test="report-header"
                    class="overflow-hidden rounded-xl border border-border bg-card text-card-foreground shadow-sm"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-4 px-5 py-3.5 lg:px-6"
                    >
                        <div class="flex min-w-0 flex-1 items-center gap-5">
                            <div
                                class="shrink-0 dark:rounded-md dark:bg-[#f8fafb] dark:p-1.5"
                            >
                                <img
                                    src="/logo.png"
                                    alt="Consucal — consultoria química para caldeiras"
                                    class="h-10 w-auto object-contain sm:h-12"
                                />
                            </div>

                            <div
                                class="min-w-0 flex-1 border-l border-border pl-5"
                            >
                                <h1
                                    class="text-lg font-semibold tracking-tight text-foreground sm:text-xl lg:text-[23px]"
                                >
                                    Relatório de Controle Químico
                                </h1>

                                <div
                                    class="mt-1 flex flex-wrap items-center gap-x-2.5 gap-y-1 text-xs text-muted-foreground"
                                >
                                    <span
                                        class="inline-flex items-center gap-1.5"
                                    >
                                        <span
                                            class="text-[11px] font-bold tracking-wider uppercase"
                                        >
                                            DATA DE REFERÊNCIA
                                        </span>
                                        <strong
                                            class="text-[15px] font-bold text-foreground tabular-nums"
                                        >
                                            {{
                                                formatDateBr(
                                                    report.date_reference,
                                                )
                                            }}
                                        </strong>
                                        <CalendarDays
                                            class="size-3.5 text-muted-foreground"
                                        />
                                    </span>

                                    <button
                                        v-if="
                                            isPreview || recipients.length > 0
                                        "
                                        type="button"
                                        class="inline-flex items-center gap-1 border-l border-border pl-3 text-xs font-medium text-muted-foreground transition hover:text-primary hover:underline"
                                        @click="
                                            isPreview
                                                ? emit('openRecipients')
                                                : (showRecipientsList =
                                                      !showRecipientsList)
                                        "
                                    >
                                        <Users class="size-3.5" />
                                        <span>Destinatários</span>
                                        <span class="font-semibold">
                                            ({{
                                                isPreview
                                                    ? activeCount
                                                    : recipients.length
                                            }})
                                        </span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="ml-auto flex shrink-0 items-center gap-4">
                            <!-- Identificação do Destinatário (quando aplicável) -->
                            <div
                                v-if="recipient && !isPreview"
                                class="rounded-xl border border-emerald-500/40 bg-emerald-500/5 px-3.5 py-2 text-xs"
                            >
                                <p
                                    class="flex items-center gap-1.5 font-semibold text-emerald-800 dark:text-emerald-300"
                                >
                                    <ShieldCheck class="size-3.5" />
                                    <span
                                        >Acesso Individual do Destinatário</span
                                    >
                                </p>
                                <p
                                    class="mt-0.5 text-[11px] text-muted-foreground"
                                >
                                    {{ recipient.name }} · {{ recipient.email }}
                                </p>
                            </div>

                            <!-- Identidade institucional da empresa (Logo + Nome abaixo) -->
                            <div
                                data-test="report-client-brand"
                                class="flex min-w-[136px] shrink-0 flex-col items-center justify-center gap-1 text-center"
                            >
                                <div
                                    v-if="
                                        report.team_logo_url ||
                                        currentTeam?.logoUrl
                                    "
                                    class="flex h-12 max-w-[110px] items-center justify-center dark:rounded dark:bg-[#f8fafb] dark:p-1"
                                >
                                    <img
                                        :src="
                                            report.team_logo_url ||
                                            currentTeam?.logoUrl ||
                                            ''
                                        "
                                        :alt="`Logo de ${report.team_name}`"
                                        class="max-h-full max-w-full object-contain"
                                    />
                                </div>
                                <span
                                    class="font-semibold whitespace-nowrap text-foreground"
                                    :class="
                                        report.team_logo_url ||
                                        currentTeam?.logoUrl
                                            ? 'text-xs'
                                            : 'text-sm'
                                    "
                                >
                                    {{ report.team_name }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Lista pública de destinatários (quando expandida na visão cliente) -->
                    <div
                        v-if="
                            !isPreview &&
                            showRecipientsList &&
                            recipients.length > 0
                        "
                        class="border-t border-border bg-muted/20 px-5 py-3"
                    >
                        <div
                            class="mb-2 flex items-center justify-between text-[11px] font-bold tracking-wider text-muted-foreground uppercase"
                        >
                            <span class="inline-flex items-center gap-1.5">
                                <Mail class="size-3.5 text-primary" />
                                Destinatários do relatório ({{
                                    recipients.length
                                }})
                            </span>
                            <button
                                type="button"
                                class="text-primary hover:underline"
                                @click="showRecipientsList = false"
                            >
                                Fechar
                            </button>
                        </div>
                        <div
                            class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3"
                        >
                            <div
                                v-for="dest in recipients"
                                :key="dest.email"
                                class="flex items-center justify-between gap-2 rounded-lg border border-border/70 bg-card px-3 py-2 text-xs"
                            >
                                <div class="min-w-0">
                                    <strong
                                        class="block truncate font-semibold"
                                    >
                                        {{ dest.name }}
                                    </strong>
                                    <span
                                        class="block truncate text-[11px] text-muted-foreground"
                                    >
                                        {{ dest.email }}
                                    </span>
                                </div>
                                <span
                                    v-if="dest.last_sent_at"
                                    class="shrink-0 rounded bg-emerald-500/10 px-1.5 py-0.5 text-[10px] font-medium text-emerald-700 dark:text-emerald-300"
                                >
                                    Enviado
                                </span>
                            </div>
                        </div>
                    </div>
                </header>

                <!-- Barra de Ferramentas do Relatório -->
                <ClientReportToolbar
                    v-if="systems.length > 0"
                    ref="toolbarRef"
                    :date-reference="report.date_reference"
                    :summary-rows="summaryRows"
                    :summary-totals="summaryTotals"
                    :central-comments="centralComments"
                    :unread-comments-count="totalUnreadCommentsCount"
                    :tools-collapsed="toolsCollapsed"
                    @update:tools-collapsed="setToolsCollapsed"
                    @navigate-system="navigateToBlock"
                    @central-opened="markAllCommentsSeen"
                />
            </div>

            <div
                aria-hidden="true"
                data-test="report-dock-spacer"
                class="pointer-events-none [overflow-anchor:none]"
                :class="systems.length > 0 ? 'md:mx-[50px]' : ''"
                :style="{ height: `${dockSpacerHeight}px` }"
            />

            <div
                class="min-w-0"
                :class="
                    systems.length > 0
                        ? 'md:grid md:grid-cols-[42px_minmax(0,1fr)_42px] md:gap-x-2'
                        : ''
                "
            >
                <!-- Menus Flutuantes Laterais (Organização do relatório + Elementos exibidos) -->
                <ClientReportFloatingMenus
                    v-if="systems.length > 0"
                    :preferences="preferences"
                    @update:preferences="(prefs) => (preferences = prefs)"
                    @set-view-mode="setViewMode"
                    @set-charts-collapsed="setChartsCollapsed"
                    @reset-preferences="resetPreferences"
                />

                <div class="grid min-w-0 gap-4">
                    <!-- Estado Vazio -->
                    <div
                        v-if="systems.length === 0"
                        class="flex flex-col items-center justify-center gap-2 rounded-xl border border-dashed border-border bg-card/60 py-16 text-center"
                    >
                        <p class="text-sm font-medium text-foreground">
                            Nenhum sistema habilitado ou com dados cadastrados
                            neste relatório.
                        </p>
                    </div>

                    <!-- Blocos dos Sistemas -->
                    <section
                        v-for="system in systems"
                        :id="`report-block-${system.id}`"
                        :key="system.id"
                        class="scroll-mt-[calc(var(--toolbar-height,160px)+12px)] overflow-hidden rounded-xl border border-border bg-card text-card-foreground shadow-xs transition duration-300"
                        :class="
                            highlightedBlockId === system.id
                                ? 'ring-2 ring-primary'
                                : ''
                        "
                    >
                        <!-- Faixa de Agrupamento (quando houver múltiplos sistemas no bloco) -->
                        <div
                            v-if="isGroupedBlock(system)"
                            class="flex flex-wrap items-center justify-between gap-2 border-b border-[var(--report-group-border)] bg-[var(--report-group-bg)] px-4 py-2 text-[11px] font-semibold text-[var(--report-group-ink)]"
                        >
                            <span class="inline-flex items-center gap-1.5">
                                <Link2 class="size-3.5" />
                                <span>Sistemas agrupados</span>
                            </span>

                            <div
                                role="group"
                                aria-label="Apresentação das tabelas agrupadas"
                                class="inline-flex items-center gap-1 rounded-md border border-[var(--report-group-border)] bg-transparent p-0.5 text-[11px]"
                            >
                                <button
                                    type="button"
                                    :aria-pressed="
                                        getGroupMode(system.id) === 'system'
                                    "
                                    class="rounded px-2.5 py-1 font-medium transition"
                                    :class="
                                        getGroupMode(system.id) === 'system'
                                            ? 'bg-card font-bold text-foreground shadow-2xs'
                                            : 'text-muted-foreground hover:text-foreground'
                                    "
                                    @click="setGroupMode(system.id, 'system')"
                                >
                                    Por sistema
                                </button>
                                <button
                                    type="button"
                                    :aria-pressed="
                                        getGroupMode(system.id) === 'parameter'
                                    "
                                    class="rounded px-2.5 py-1 font-medium transition"
                                    :class="
                                        getGroupMode(system.id) === 'parameter'
                                            ? 'bg-card font-bold text-foreground shadow-2xs'
                                            : 'text-muted-foreground hover:text-foreground'
                                    "
                                    @click="
                                        setGroupMode(system.id, 'parameter')
                                    "
                                >
                                    Por parâmetro
                                </button>
                            </div>
                        </div>

                        <!-- Cabeçalho(s) do(s) Sistema(s) (fundo azul suave + barra lateral azul + indicadores) -->
                        <div
                            class="divide-y divide-[var(--report-soft-blue-border)] border-b border-[var(--report-soft-blue-border)] bg-[var(--report-soft-blue)]"
                        >
                            <template v-if="isGroupedBlock(system)">
                                <div
                                    v-for="sub in getSubSystems(system)"
                                    :key="sub.id"
                                    role="button"
                                    tabindex="0"
                                    :aria-expanded="isTableOpen(system)"
                                    class="flex cursor-pointer flex-wrap items-center justify-between gap-3 px-4 py-2.5 transition hover:bg-[var(--report-hover)]"
                                    @click="
                                        handleBlockHeaderClick($event, system)
                                    "
                                    @keydown.enter.prevent="toggleTable(system)"
                                    @keydown.space.prevent="toggleTable(system)"
                                >
                                    <div
                                        class="flex min-w-0 flex-1 items-center gap-2.5"
                                    >
                                        <span
                                            class="h-6 w-1 shrink-0 rounded-full bg-primary"
                                        />
                                        <h2
                                            class="truncate text-[13px] font-semibold text-[var(--report-blue-dark)]"
                                        >
                                            {{ sub.name }}
                                        </h2>
                                        <span
                                            v-if="system.item.is_stopped"
                                            class="rounded-full bg-amber-400/20 px-2 py-0.5 text-[10px] font-semibold text-amber-800 dark:text-amber-300"
                                        >
                                            Sistema parado
                                        </span>
                                    </div>

                                    <div
                                        class="flex flex-wrap items-center gap-3 text-xs tabular-nums"
                                    >
                                        <template
                                            v-if="
                                                getMetricsForBlock(
                                                    system,
                                                    sub.id,
                                                ).total > 0
                                            "
                                        >
                                            <span class="text-muted-foreground">
                                                <strong
                                                    class="text-foreground"
                                                    >{{
                                                        getMetricsForBlock(
                                                            system,
                                                            sub.id,
                                                        ).total
                                                    }}</strong
                                                >
                                                dados ·
                                                <strong
                                                    class="text-foreground"
                                                    >{{
                                                        getMetricsForBlock(
                                                            system,
                                                            sub.id,
                                                        ).eligible
                                                    }}</strong
                                                >
                                                avaliáveis
                                            </span>

                                            <button
                                                v-if="
                                                    getMetricsForBlock(
                                                        system,
                                                        sub.id,
                                                    ).deviations > 0
                                                "
                                                type="button"
                                                title="Consultar resultados em desvio"
                                                class="inline-flex items-center gap-1 font-bold text-red-600 underline underline-offset-2 hover:opacity-80 dark:text-red-400"
                                                @click.stop="
                                                    openDeviations(
                                                        system,
                                                        sub.id,
                                                        sub.name,
                                                    )
                                                "
                                            >
                                                <AlertTriangle
                                                    class="size-3.5"
                                                />
                                                <span>
                                                    {{
                                                        getMetricsForBlock(
                                                            system,
                                                            sub.id,
                                                        ).deviations
                                                    }}
                                                    {{
                                                        getMetricsForBlock(
                                                            system,
                                                            sub.id,
                                                        ).deviations === 1
                                                            ? 'desvio'
                                                            : 'desvios'
                                                    }}
                                                    ({{
                                                        getMetricsForBlock(
                                                            system,
                                                            sub.id,
                                                        ).deviationPct
                                                    }})
                                                </span>
                                            </button>
                                            <span
                                                v-else-if="
                                                    getMetricsForBlock(
                                                        system,
                                                        sub.id,
                                                    ).eligible > 0
                                                "
                                                class="inline-flex items-center gap-1 font-semibold text-emerald-700 dark:text-emerald-400"
                                            >
                                                <CheckCircle2
                                                    class="size-3.5"
                                                />
                                                <span>0 desvios (0,0%)</span>
                                            </span>
                                            <span
                                                v-else
                                                class="text-muted-foreground"
                                            >
                                                Sem resultados avaliáveis
                                            </span>
                                        </template>
                                        <span
                                            v-else
                                            class="text-muted-foreground"
                                        >
                                            Sem dados
                                        </span>

                                        <button
                                            type="button"
                                            :aria-expanded="isTableOpen(system)"
                                            :title="
                                                isTableOpen(system)
                                                    ? 'Ocultar tabela'
                                                    : 'Exibir tabela'
                                            "
                                            class="inline-flex size-7 items-center justify-center rounded-md border border-border bg-card/80 text-primary transition hover:bg-card"
                                            @click.stop="toggleTable(system)"
                                        >
                                            <ChevronDown
                                                class="size-4 transition-transform duration-200"
                                                :class="
                                                    isTableOpen(system)
                                                        ? 'rotate-180'
                                                        : ''
                                                "
                                            />
                                        </button>
                                    </div>
                                </div>
                            </template>

                            <!-- Sistema Individual -->
                            <div
                                v-else
                                role="button"
                                tabindex="0"
                                :aria-expanded="isTableOpen(system)"
                                class="flex flex-wrap items-center justify-between gap-3 px-4 py-2.5 transition"
                                :class="
                                    dataBySystem[system.id]
                                        ? 'cursor-pointer hover:bg-[var(--report-hover)]'
                                        : ''
                                "
                                @click="handleBlockHeaderClick($event, system)"
                                @keydown.enter.prevent="toggleTable(system)"
                                @keydown.space.prevent="toggleTable(system)"
                            >
                                <div
                                    class="flex min-w-0 flex-1 items-center gap-2.5"
                                >
                                    <span
                                        class="h-6 w-1 shrink-0 rounded-full bg-primary"
                                    />
                                    <h2
                                        class="truncate text-[13px] font-semibold text-[var(--report-blue-dark)]"
                                    >
                                        {{ system.name }}
                                    </h2>
                                    <span
                                        v-if="system.item.is_stopped"
                                        class="rounded-full bg-amber-400/20 px-2 py-0.5 text-[10px] font-semibold text-amber-800 dark:text-amber-300"
                                    >
                                        Sistema parado
                                    </span>
                                </div>

                                <div
                                    class="flex flex-wrap items-center gap-3 text-xs tabular-nums"
                                >
                                    <template
                                        v-if="
                                            getMetricsForBlock(system).total > 0
                                        "
                                    >
                                        <span class="text-muted-foreground">
                                            <strong class="text-foreground">{{
                                                getMetricsForBlock(system).total
                                            }}</strong>
                                            dados ·
                                            <strong class="text-foreground">{{
                                                getMetricsForBlock(system)
                                                    .eligible
                                            }}</strong>
                                            avaliáveis
                                        </span>

                                        <button
                                            v-if="
                                                getMetricsForBlock(system)
                                                    .deviations > 0
                                            "
                                            type="button"
                                            title="Consultar resultados em desvio"
                                            class="inline-flex items-center gap-1 font-bold text-red-600 underline underline-offset-2 hover:opacity-80 dark:text-red-400"
                                            @click.stop="openDeviations(system)"
                                        >
                                            <AlertTriangle class="size-3.5" />
                                            <span>
                                                {{
                                                    getMetricsForBlock(system)
                                                        .deviations
                                                }}
                                                {{
                                                    getMetricsForBlock(system)
                                                        .deviations === 1
                                                        ? 'desvio'
                                                        : 'desvios'
                                                }}
                                                ({{
                                                    getMetricsForBlock(system)
                                                        .deviationPct
                                                }})
                                            </span>
                                        </button>
                                        <span
                                            v-else-if="
                                                getMetricsForBlock(system)
                                                    .eligible > 0
                                            "
                                            class="inline-flex items-center gap-1 font-semibold text-emerald-700 dark:text-emerald-400"
                                        >
                                            <CheckCircle2 class="size-3.5" />
                                            <span>0 desvios (0,0%)</span>
                                        </span>
                                        <span
                                            v-else
                                            class="text-muted-foreground"
                                        >
                                            Sem resultados avaliáveis
                                        </span>
                                    </template>

                                    <span v-else class="text-muted-foreground">
                                        Sem dados
                                    </span>

                                    <button
                                        v-if="dataBySystem[system.id]"
                                        type="button"
                                        data-test="toggle-system-table-btn"
                                        :aria-expanded="isTableOpen(system)"
                                        :title="
                                            isTableOpen(system)
                                                ? 'Ocultar tabela'
                                                : 'Exibir tabela'
                                        "
                                        class="inline-flex size-7 items-center justify-center rounded-md border border-border bg-card/80 text-primary transition hover:bg-card"
                                        @click.stop="toggleTable(system)"
                                    >
                                        <ChevronDown
                                            class="size-4 transition-transform duration-200"
                                            :class="
                                                isTableOpen(system)
                                                    ? 'rotate-180'
                                                    : ''
                                            "
                                        />
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Tabelas Analíticas do Sistema (ocultas se compact mode ou hide_data) -->
                        <div
                            v-if="
                                !compactBlockIds[system.id] &&
                                isTableOpen(system)
                            "
                            class="space-y-4 border-t border-border p-4"
                        >
                            <!-- Modo Comparativo Por Parâmetro -->
                            <ReportHorizontalDataTable
                                v-if="
                                    isGroupedBlock(system) &&
                                    getGroupMode(system.id) === 'parameter'
                                "
                                :parameters="
                                    dataBySystem[system.id]?.parameters ?? []
                                "
                                :rows="dataBySystem[system.id]?.rows ?? []"
                                :averages="dataBySystem[system.id]?.averages"
                                :visible-categories="preferences.categories"
                                :show-tags="preferences.showTags"
                                :show-mean="preferences.showMean"
                                :show-charts="preferences.showCharts"
                                :show-system-column="true"
                                :table-font-size="preferences.tableFont"
                                :hide-grouped-filter="true"
                                @chart="
                                    (paramId, type) =>
                                        openChart(system, paramId, type)
                                "
                            />

                            <!-- Modo Padrão Por Sistema (uma tabela por integrante quando agrupado) -->
                            <template v-else-if="isGroupedBlock(system)">
                                <div
                                    v-for="sub in getSubSystems(system)"
                                    :key="`table-${sub.id}`"
                                    class="space-y-2"
                                >
                                    <div
                                        class="border-l-3 border-primary pl-2.5 text-xs font-bold text-foreground"
                                    >
                                        {{ sub.name }}
                                    </div>
                                    <ReportHorizontalDataTable
                                        :parameters="sub.parameters"
                                        :rows="
                                            dataBySystem[system.id]?.rows ?? []
                                        "
                                        :averages="
                                            dataBySystem[system.id]?.averages
                                        "
                                        :visible-categories="
                                            preferences.categories
                                        "
                                        :show-tags="preferences.showTags"
                                        :show-mean="preferences.showMean"
                                        :show-charts="preferences.showCharts"
                                        :table-font-size="preferences.tableFont"
                                        :hide-grouped-filter="true"
                                        @chart="
                                            (paramId, type) =>
                                                openChart(system, paramId, type)
                                        "
                                    />
                                </div>
                            </template>

                            <!-- Sistema Individual -->
                            <ReportHorizontalDataTable
                                v-else
                                :parameters="
                                    dataBySystem[system.id]?.parameters ?? []
                                "
                                :rows="dataBySystem[system.id]?.rows ?? []"
                                :averages="dataBySystem[system.id]?.averages"
                                :visible-categories="preferences.categories"
                                :show-tags="preferences.showTags"
                                :show-mean="preferences.showMean"
                                :show-charts="preferences.showCharts"
                                :table-font-size="preferences.tableFont"
                                :hide-grouped-filter="true"
                                @chart="
                                    (paramId, type) =>
                                        openChart(system, paramId, type)
                                "
                            />
                        </div>

                        <!-- Considerações Consucal (ocultas apenas no modo "Ocultar todo o conteúdo") -->
                        <div
                            v-if="!compactBlockIds[system.id]"
                            class="border-t border-border p-4 lg:px-5"
                        >
                            <div
                                data-test="considerations-heading"
                                class="mb-3 flex items-center gap-2 font-bold text-[var(--report-blue-dark)]"
                                :style="{
                                    fontSize: `${preferences.technicalFont + 2}px`,
                                }"
                            >
                                <ClipboardList
                                    class="size-5 shrink-0 text-primary"
                                />
                                <h3 class="leading-snug font-bold">
                                    Considerações Consucal
                                </h3>
                            </div>

                            <div
                                v-if="system.item.comment"
                                :style="{
                                    fontSize: `${preferences.technicalFont}px`,
                                }"
                            >
                                <ReportCommentContent
                                    :html="system.item.comment"
                                    :document="system.item.document"
                                    :charts="system.item.charts"
                                    :team-slug="currentTeam?.slug"
                                    :chart-collapse-signal="chartCollapseSignal"
                                    :images-collapsed="!preferences.showImages"
                                />
                            </div>
                            <p
                                v-else
                                class="text-xs text-muted-foreground italic"
                            >
                                Sem considerações registradas para este bloco.
                            </p>
                        </div>

                        <!-- Comentários / Respostas (Faixa compacta expansível conforme HTML) -->
                        <ClientReportCommentsSection
                            v-if="!compactBlockIds[system.id]"
                            :ref="
                                (el) => {
                                    commentSectionRefs[system.id] =
                                        el as InstanceType<
                                            typeof ClientReportCommentsSection
                                        > | null;
                                }
                            "
                            :system-id="system.id"
                            :report-item-id="system.item.id"
                            :comments="system.item.comments"
                            :is-open="Boolean(repliesOpenByBlock[system.id])"
                            :is-composing="Boolean(composingByBlock[system.id])"
                            :is-submitting="
                                Boolean(isSubmittingComment[system.item.id])
                            "
                            :can-edit="Boolean(commentUpdateUrlGenerator)"
                            :unread-count="getUnreadCountForSystem(system)"
                            :feedback-message="
                                commentFeedbackByBlock[system.id] ?? ''
                            "
                            @toggle-open="toggleReplies(system)"
                            @toggle-compose="toggleCompose(system)"
                            @cancel-compose="cancelCompose(system)"
                            @submit-comment="
                                (body) => publishComment(system, body)
                            "
                            @update-comment="
                                (commentId, body) =>
                                    updateComment(system, commentId, body)
                            "
                        />
                    </section>
                </div>
            </div>
        </div>

        <!-- Modal de Resultados em Desvio -->
        <ClientReportDeviationsModal
            :open="deviationsModal.open"
            :system-name="deviationsModal.systemName"
            :deviations="deviationsModal.deviations"
            @close="deviationsModal.open = false"
        />

        <!-- Modal de Gráfico de Parâmetro -->
        <ParameterChartModal
            :open="chart.open"
            :url="chart.url"
            :title="chart.title"
            @close="chart.open = false"
        />

        <!-- Painel flutuante: Minhas interações -->
        <aside
            v-if="ownInteractions.length > 0"
            data-test="my-interactions-panel"
            aria-label="Minhas interações"
            class="fixed right-4 bottom-3 z-40 w-[336px] max-w-[calc(100vw-2rem)] overflow-hidden rounded-xl border border-purple-300/80 bg-card text-foreground shadow-2xl dark:border-purple-300/35"
        >
            <button
                type="button"
                data-test="my-interactions-toggle"
                :aria-expanded="pendingPanelOpen"
                class="flex w-full items-center justify-between gap-2 bg-purple-100 px-3.5 py-2.5 text-left text-xs font-semibold text-purple-950 transition hover:bg-purple-200/80 dark:bg-[#c4a8e8] dark:text-[#1e1530] dark:hover:bg-[#cfb5ef]"
                @click="pendingPanelOpen = !pendingPanelOpen"
            >
                <span class="flex items-center gap-2">
                    <MessageSquareText class="size-3.5 shrink-0 opacity-85" />
                    <span>Minhas interações</span>
                </span>

                <span class="flex items-center gap-2">
                    <span
                        data-test="my-interactions-badge"
                        class="rounded-md bg-purple-950/10 px-2 py-0.5 text-[11px] font-semibold tabular-nums dark:bg-[#2a1d40]/90 dark:text-purple-100"
                    >
                        {{
                            pendingInteractions.length > 0
                                ? `${pendingInteractions.length} a notificar`
                                : 'Nenhuma pendente'
                        }}
                    </span>
                    <ChevronDown
                        class="size-3.5 shrink-0 transition-transform duration-200"
                        :class="pendingPanelOpen ? '' : 'rotate-180'"
                    />
                </span>
            </button>

            <div v-if="pendingPanelOpen" class="border-t border-border">
                <div
                    class="max-h-56 divide-y divide-border overflow-y-auto px-3.5 py-1.5"
                >
                    <label
                        v-for="entry in ownInteractions"
                        :key="entry.comment.id"
                        :data-test="`my-interaction-item-${entry.comment.id}`"
                        class="flex items-start gap-2.5 py-2 text-xs"
                        :class="
                            entry.comment.notified_at
                                ? 'opacity-70'
                                : 'cursor-pointer'
                        "
                    >
                        <input
                            type="checkbox"
                            class="mt-0.5 size-3.5 shrink-0 rounded border-border accent-primary"
                            :disabled="Boolean(entry.comment.notified_at)"
                            :checked="
                                Boolean(entry.comment.notified_at) ||
                                selectedInteractionIds.includes(
                                    entry.comment.id,
                                )
                            "
                            @change="
                                toggleInteractionSelection(entry.comment.id)
                            "
                        />

                        <div class="min-w-0 flex-1">
                            <div class="truncate font-semibold text-foreground">
                                {{ entry.systemName }}
                            </div>
                            <div
                                class="mt-0.5 line-clamp-2 break-words text-muted-foreground"
                            >
                                {{ entry.comment.body }}
                            </div>
                            <div class="mt-1 text-[11px] text-muted-foreground">
                                {{
                                    formatInteractionDateTime(
                                        entry.comment.created_at,
                                    )
                                }}
                                ·
                                {{
                                    entry.comment.notified_at
                                        ? `Notificado em ${formatInteractionDateTime(entry.comment.notified_at)}`
                                        : 'Pendente de notificação'
                                }}
                            </div>
                        </div>
                    </label>
                </div>

                <div
                    class="space-y-2 border-t border-border bg-muted/20 px-3.5 py-2.5"
                >
                    <p class="text-[11px] leading-snug text-muted-foreground">
                        Reenviar o link do relatório aos destinatários
                        cadastrados, com aviso das interações selecionadas.
                    </p>

                    <p
                        v-if="report.status !== 'completed'"
                        class="text-[11px] font-medium text-amber-600 dark:text-amber-400"
                    >
                        Finalize o relatório para liberar a notificação por
                        e-mail.
                    </p>

                    <p
                        v-if="notifyStatusMessage"
                        data-test="my-interactions-status"
                        class="text-[11px] font-medium text-emerald-600 dark:text-emerald-400"
                    >
                        {{ notifyStatusMessage }}
                    </p>

                    <p
                        v-if="notifyErrorMessage"
                        data-test="my-interactions-error"
                        class="text-[11px] font-medium text-destructive"
                    >
                        {{ notifyErrorMessage }}
                    </p>

                    <Button
                        type="button"
                        size="sm"
                        data-test="my-interactions-notify-btn"
                        class="w-full bg-purple-600 text-white hover:bg-purple-700 dark:bg-[#c4a8e8] dark:text-[#1e1530] dark:hover:bg-[#cfb5ef]"
                        :disabled="!canNotifyInteractions || isNotifying"
                        @click="notifyConfirmOpen = true"
                    >
                        <Loader2
                            v-if="isNotifying"
                            class="size-3.5 animate-spin"
                        />
                        <span>Reenviar relatório por e-mail</span>
                    </Button>
                </div>
            </div>
        </aside>

        <!-- Confirmação de envio de notificação de interações -->
        <Dialog v-model:open="notifyConfirmOpen">
            <DialogContent
                class="sm:max-w-md"
                data-test="notify-interactions-confirm-dialog"
            >
                <DialogHeader>
                    <DialogTitle>Reenviar relatório por e-mail</DialogTitle>
                    <DialogDescription>
                        Será enviado um e-mail com o link do relatório para os
                        destinatários cadastrados destacando
                        {{ selectedInteractionIds.length }}
                        {{
                            selectedInteractionIds.length === 1
                                ? 'interação selecionada'
                                : 'interações selecionadas'
                        }}.
                    </DialogDescription>
                </DialogHeader>

                <DialogFooter class="gap-2 sm:justify-end">
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="isNotifying"
                        @click="notifyConfirmOpen = false"
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="button"
                        data-test="notify-interactions-confirm-btn"
                        :disabled="isNotifying"
                        @click="confirmNotifyInteractions"
                    >
                        <Loader2
                            v-if="isNotifying"
                            class="size-3.5 animate-spin"
                        />
                        <span>Confirmar envio</span>
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
