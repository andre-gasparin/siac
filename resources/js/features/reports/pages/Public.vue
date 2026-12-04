<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import ClientReportContent from '@/features/reports/components/ClientReportContent.vue';
import { show as publicChart } from '@/routes/reports/public/charts';
import {
    store as storePublicComment,
    update as updatePublicComment,
} from '@/routes/reports/public/comments';
import { notify as notifyPublicInteractions } from '@/routes/reports/public/interactions';
import type { ChartSeries } from '@/shared/components/charts/EChartRenderer.vue';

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
    name: string;
    email: string;
    last_sent_at?: string | null;
    send_count?: number;
}

defineProps<{
    report: {
        id: number;
        title: string;
        status: string;
        date_reference: string;
        team_name: string;
        team_logo_url?: string | null;
        finished_at?: string | null;
    };
    recipient?: RecipientInfo | null;
    recipients?: RecipientInfo[];
    systems: SystemSection[];
    dataBySystem: Record<number, ReportData>;
}>();

const token = window.location.pathname.split('/').filter(Boolean).at(-1) ?? '';

function getCommentSubmitUrl(): string {
    return storePublicComment.url(token);
}

function getCommentUpdateUrl(commentId: number): string {
    return updatePublicComment.url({ token, comment: commentId });
}

function getChartUrl(
    systemId: number,
    parameterId: number,
    type: 'line' | 'bar',
): string {
    return publicChart.url(
        { token, system: systemId },
        { query: { parameter_id: parameterId, type } },
    );
}
</script>

<template>
    <Head :title="report.title">
        <meta name="robots" content="noindex,nofollow" />
        <meta name="referrer" content="no-referrer" />
    </Head>

    <main class="report-view-theme min-h-screen bg-background text-foreground">
        <ClientReportContent
            :report="report"
            :systems="systems"
            :data-by-system="dataBySystem"
            :recipients="recipients"
            :recipient="recipient"
            :is-preview="false"
            :comment-submit-url-generator="getCommentSubmitUrl"
            :comment-update-url-generator="getCommentUpdateUrl"
            :notify-interactions-url="notifyPublicInteractions.url(token)"
            :chart-url-generator="getChartUrl"
        />
    </main>
</template>
