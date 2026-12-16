import type {
    DeliveryHistoryEntry,
    ReportRecipientItem,
} from '@/features/reports/components/ReportRecipientsModal.vue';
import type {
    ChartAxesConfig,
    ChartAxisPosition,
    ChartDensity,
    ChartDisplayOptions,
    ChartSeries,
    ChartSeriesType,
} from '@/shared/components/charts/EChartRenderer.vue';
import type { Team } from '@/shared/types';

export interface ReportSystem {
    id: number;
    name: string;
    sort_order: number;
}

export interface ReportParameter {
    id: number;
    monitored_system_id?: number;
    name: string;
    code?: string | null;
    tag?: string | null;
    category?: string | null;
    unit?: string | null;
    decimals?: number;
    system_sort_order?: number;
    alert_1_min?: number | null;
    alert_1_max?: number | null;
    system_name?: string;
    display_name?: string;
}

export interface ReportHistoryItem {
    id: number;
    date_reference: string;
    document: Record<string, unknown> | null;
    html: string;
    preview: string;
}

export interface ReportPhrase {
    id: number;
    report_id: number;
    parent_report_item_id: number | null;
    system_name: string;
    document: Record<string, unknown> | null;
    html: string;
    charts?: Record<string, ChartSeries[]>;
    show_data_results: boolean;
    hide_data: boolean;
    is_stopped: boolean;
    updated_at: string;
}

export interface ReportContext {
    state: 'new_report' | 'new_item' | 'existing';
    report: { id: number; status: string; date_reference: string } | null;
    item: ReportPhrase | null;
    default_hide_data?: boolean;
    system: { id: number; name: string };
    systems: ReportSystem[];
    parameters: ReportParameter[];
    latest_comment: ReportHistoryItem | null;
    phrases: ReportPhrase[];
}

export interface ReportChartAxisConfig {
    min: number | null;
    max: number | null;
}

export interface ReportChartAxesConfig {
    left?: ReportChartAxisConfig;
    right?: ReportChartAxisConfig;
    right2?: ReportChartAxisConfig;
}

export interface ReportChartSeriesConfig {
    parameter_id: number;
    label: string;
    system_name?: string | null;
    category?: string | null;
    unit?: string | null;
    tag?: string | null;
    decimals?: number;
    chart_type: ChartSeriesType;
    color: string;
    stroke_width: number;
    axis_position: ChartAxisPosition;
    smooth?: boolean;
    min_val?: number | null;
    max_val?: number | null;
    parameter_min?: number | null;
    parameter_max?: number | null;
    show_limits?: boolean;
    show_points: boolean;
    show_values: boolean;
}

export interface ReportChartConfig {
    id: string;
    title: string;
    manualTitle?: boolean;
    height: number;
    startDate: string;
    endDate: string;
    teamSlug: string;
    originFavoriteId?: number | null;
    axes?: ChartAxesConfig | null;
    display?: ChartDisplayOptions | null;
    series: ReportChartSeriesConfig[];
}

export interface ChartFavoriteSeries {
    id?: number;
    parameter_id: number;
    system_name: string;
    system_sort_order?: number;
    label: string;
    category?: string | null;
    unit?: string | null;
    tag?: string | null;
    decimals?: number;
    chart_type: ChartSeriesType;
    color: string;
    stroke_width: number;
    axis_position: ChartAxisPosition;
    smooth?: boolean;
    min_val: number | null;
    max_val: number | null;
    parameter_min?: number | null;
    parameter_max?: number | null;
    show_limits?: boolean;
    show_points: boolean;
    show_values: boolean;
}

export interface ChartFavoriteTemplateOptions {
    height?: number;
    title?: string | null;
    manual_title?: boolean;
    legend?: boolean;
    x_density?: ChartDensity;
    y_density?: ChartDensity;
    show_x_time?: boolean;
    fit_bars_to_axis?: boolean | null;
}

export interface ChartFavoriteTemplate {
    id: number;
    name: string;
    is_favorite: boolean;
    version: number;
    created_at?: string | null;
    created_by?: string | null;
    updated_at?: string | null;
    updated_by?: string | null;
    options?: ChartFavoriteTemplateOptions | null;
    axes?: ReportChartAxesConfig | null;
    series: ChartFavoriteSeries[];
}

export interface ChartFavoriteVersionEntry {
    id: number;
    version: number;
    action: string;
    saved_at: string | null;
    saved_by: string | null;
}

export interface ChartFavoriteHistoryResponse {
    id: number;
    name: string;
    version: number;
    created_at: string | null;
    created_by: string | null;
    updated_at: string | null;
    updated_by: string | null;
    versions: ChartFavoriteVersionEntry[];
}

export interface RowObservation {
    system_id: number;
    system_name: string;
    comment: string;
    author?: string | null;
    created_at?: string | null;
}

export interface ReportTableParameter {
    id: number;
    name: string;
    code?: string | null;
    tag?: string | null;
    category?: string | null;
    unit?: string | null;
    decimals: number;
    sort_order?: number;
    alert_1_min: number | null;
    alert_1_max: number | null;
    monitored_system_id?: number | null;
    system_name?: string | null;
}

export interface ReportTableRow {
    timestamp: string;
    time: string;
    date?: string;
    values: Record<number, number | null>;
    has_comments?: boolean;
    comments?: RowObservation[];
    has_modifications?: boolean;
}

export interface ReportTableData {
    parameters: ReportTableParameter[];
    rows: ReportTableRow[];
    averages?: Record<number, { numeric: number | null; formatted: string }>;
    is_multi_system?: boolean;
}

export type ReportIconKind = 'error' | 'warning' | 'success' | 'info';

export interface ReportCommentTemplate {
    id: number;
    status: ReportIconKind | null;
    parameter_names: string[];
    body: string;
    created_at: string | null;
    updated_at: string | null;
}

export interface QuickCommentPayload {
    status: ReportIconKind | null;
    parameterIds: number[];
    comment: string;
}

export type ParameterCategoryCode = 'ON' | 'LAB' | 'OP' | 'CALC' | 'PORT';

export interface ViewPreferences {
    tableFont: number;
    technicalFont: number;
    categories: Record<ParameterCategoryCode, boolean>;
    showTags: boolean;
    showMean: boolean;
    showCharts: boolean;
    showImages: boolean;
}

export interface ReportShowItem {
    id: number;
    parent_report_item_id?: number | null;
    parent_monitored_system_id?: number | null;
    show_data_results: boolean;
    hide_data: boolean;
    is_stopped: boolean;
    comment: string | null;
    document?: Record<string, unknown> | null;
    charts?: Record<string, ChartSeries[]>;
    updated_at: string;
    comments: Array<{
        id: number;
        author: string;
        body: string;
        is_consucal: boolean;
        created_at: string;
    }>;
    suggestions: Array<{
        id: number;
        mode: 'normal' | 'proofread';
        original_text: string;
        replacement_text: string;
        reason: string | null;
        diff?: ReportSuggestionDiffSegment[];
        preview_html?: string | null;
    }>;
}

export interface ReportShowSystemSection {
    id: number;
    name: string;
    sort_order: number;
    default_hide_data?: boolean;
    item: ReportShowItem | null;
}

export interface ReportAccessLogEntry {
    id: number;
    access_method: 'token' | 'authenticated';
    visitor_name: string;
    visitor_email: string;
    report_recipient_id: number | null;
    user_id: number | null;
    ip_address: string | null;
    device_type: 'desktop' | 'mobile' | 'tablet' | 'bot' | 'unknown';
    browser: string | null;
    os: string | null;
    user_agent: string | null;
    referer: string | null;
    accessed_at: string;
}

export interface ReportAccessSummary {
    total_accesses: number;
    unique_visitors: number;
    token_accesses: number;
    authenticated_accesses: number;
    token_unique_visitors: number;
    authenticated_unique_visitors: number;
}

export interface ReportShowProps {
    report: {
        id: number;
        title: string;
        status: string;
        date_reference: string;
        finished_at: string | null;
        emailed_at: string | null;
        email_count: number;
    };
    issuerName?: string | null;
    dataCountsBySystem?: Record<number, number>;
    systems: ReportShowSystemSection[];
    recipients: ReportRecipientItem[];
    deliveryHistory?: DeliveryHistoryEntry[];
    accessLogs?: ReportAccessLogEntry[];
    accessSummary?: ReportAccessSummary;
    intendedRecipients: Array<{
        user_id: number;
        name: string;
        email: string;
        recipient_id: number | null;
        last_sent_at: string | null;
        send_count: number;
    }>;
    activities: Array<{
        id: number;
        action: string;
        actor: string;
        metadata: Record<string, unknown> | null;
        created_at: string;
    }>;
    currentTeam: Team;
    activeRecipientsCount?: number;
    existingReportsByDate?: Record<string, number>;
}

export interface ReportSuggestionDiffSegment {
    type: 'equal' | 'delete' | 'insert';
    text: string;
}
