<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import ClientReportContent from '@/features/reports/components/ClientReportContent.vue';
import ReportRecipientsModal from '@/features/reports/components/ReportRecipientsModal.vue';
import type {
    DeliveryHistoryEntry,
    ReportRecipientItem,
} from '@/features/reports/components/ReportRecipientsModal.vue';
import { useReportDeliverySync } from '@/features/reports/composables/useReportDeliverySync';
import type {
    ReportAccessLogEntry,
    ReportAccessSummary,
} from '@/features/reports/types';
import {
    store as storePreviewComment,
    update as updatePreviewComment,
} from '@/routes/reports/preview/comments';
import { notify as notifyPreviewInteractions } from '@/routes/reports/preview/interactions';
import { chart as previewSystemChart } from '@/routes/reports/systems';
import type { ChartSeries } from '@/shared/components/charts/EChartRenderer.vue';
import type { Team } from '@/shared/types';

interface ReportComment {
    id: number;
    author: string;
    body: string;
    is_consucal: boolean;
    is_own?: boolean;
    created_at: string;
    updated_at?: string | null;
    notified_at?: string | null;
    history?: Array<{
        id: number;
        body: string;
        created_at: string | null;
    }>;
}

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

interface ReportData {
    parameters: Array<{
        id: number;
        name: string;
        code?: string | null;
        tag?: string | null;
        unit?: string | null;
        decimals: number;
        alert_1_min: number | null;
        alert_1_max: number | null;
        monitored_system_id?: number | null;
        system_name?: string | null;
    }>;
    rows: Array<{
        timestamp: string;
        time: string;
        date?: string;
        values: Record<number, number>;
    }>;
    averages?: Record<number, { numeric: number | null; formatted: string }>;
}

interface RecipientInfo {
    id?: number;
    user_id?: number | null;
    name: string;
    email: string;
    access_token?: string;
    public_url?: string;
    revoked_at?: string | null;
    last_accessed_at?: string | null;
    last_sent_at?: string | null;
    send_count?: number;
    is_admin?: boolean;
}

const props = defineProps<{
    report: {
        id: number;
        title: string;
        status: string;
        date_reference: string;
        team_name: string;
        team_logo_url?: string | null;
        finished_at?: string | null;
    };
    systems: SystemSection[];
    dataBySystem: Record<number, ReportData>;
    recipients?: ReportRecipientItem[];
    deliveryHistory?: DeliveryHistoryEntry[];
    accessLogs?: ReportAccessLogEntry[];
    accessSummary?: ReportAccessSummary;
    recipient?: RecipientInfo | null;
    activeRecipientsCount?: number;
    currentTeam: Team;
}>();

const recipientsOpen = ref(false);

useReportDeliverySync({
    reportId: () => props.report.id,
    recipients: () => props.recipients ?? [],
    reloadProps: [
        'report',
        'recipients',
        'activeRecipientsCount',
        'deliveryHistory',
        'accessLogs',
        'accessSummary',
    ],
});

function getCommentSubmitUrl(): string {
    return storePreviewComment.url({
        current_team: props.currentTeam.slug,
        report: props.report.id,
    });
}

function getCommentUpdateUrl(commentId: number): string {
    return updatePreviewComment.url({
        current_team: props.currentTeam.slug,
        report: props.report.id,
        comment: commentId,
    });
}

function getChartUrl(
    systemId: number,
    parameterId: number,
    type: 'line' | 'bar',
): string {
    return previewSystemChart.url(
        {
            current_team: props.currentTeam.slug,
            report: props.report.id,
            system: systemId,
        },
        { query: { parameter_id: parameterId, type } },
    );
}
</script>

<template>
    <Head :title="`Pré-visualização: ${report.title}`" />

    <div
        class="report-view-theme min-h-full w-full min-w-0 flex-1 bg-background text-foreground"
    >
        <ClientReportContent
            :report="report"
            :systems="systems"
            :data-by-system="dataBySystem"
            :recipients="recipients"
            :recipient="recipient"
            :active-recipients-count="activeRecipientsCount"
            :access-summary="accessSummary"
            :current-team="currentTeam"
            :is-preview="true"
            :comment-submit-url-generator="getCommentSubmitUrl"
            :comment-update-url-generator="getCommentUpdateUrl"
            :notify-interactions-url="
                notifyPreviewInteractions.url({
                    current_team: currentTeam.slug,
                    report: report.id,
                })
            "
            :chart-url-generator="getChartUrl"
            @open-recipients="recipientsOpen = true"
        />

        <ReportRecipientsModal
            :show="recipientsOpen"
            :recipients="recipients ?? []"
            :delivery-history="deliveryHistory"
            :access-logs="accessLogs"
            :access-summary="accessSummary"
            :team-slug="currentTeam.slug"
            :report-id="report.id"
            :report-status="report.status"
            :report-date-reference="report.date_reference"
            @close="recipientsOpen = false"
        />
    </div>
</template>
