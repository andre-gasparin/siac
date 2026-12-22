export interface LegacyUnit {
    id: number;
    name: string;
    active: boolean;
}

export interface TargetTeamOption {
    id: number;
    name: string;
    slug: string;
}

export type MatchSource =
    | 'saved'
    | 'saved_ignored'
    | 'auto_tag'
    | 'auto_name'
    | 'auto_unique_tag'
    | 'unmapped'
    | 'manual';

export interface LegacyParameterMappingItem {
    legacy_parameter_id: string;
    legacy_parameter_name: string;
    legacy_tag: string | null;
    legacy_unit: string | null;
    legacy_system_id: string | null;
    legacy_system_name: string;
    legacy_active: boolean;
    parameter_id: number | null;
    is_enabled: boolean;
    match_source: MatchSource;
    display_system_name: string;
    display_system_order: number;
    display_param_order: number;
}

export interface TargetParameterOption {
    id: number;
    name: string;
    tag: string | null;
    unit: string | null;
    is_active: boolean;
    monitored_system_id: number;
    monitored_system_name: string;
    system_sort_order: number;
    sort_order: number;
}

export interface MappingLoadResponse {
    items: LegacyParameterMappingItem[];
    target_parameters: TargetParameterOption[];
    summary: {
        total: number;
        saved: number;
        auto_matched: number;
        unmapped: number;
        ignored: number;
    };
}

export interface ChunkStats {
    scanned: number;
    matched: number;
    created: number;
    updated: number;
    skipped_existing: number;
    ignored_unmapped: number;
    ignored_invalid_date: number;
    ignored_null: number;
    ignored_duplicate_in_chunk: number;
}

export interface ImportedSampleRow {
    parameter_name: string;
    system_name: string;
    measured_at_local: string;
    value: number | null;
    action: 'created' | 'updated' | 'skipped';
}

export interface ChunkImportResponse {
    page: number;
    limit: number;
    total_items: number;
    total_pages: number;
    has_more: boolean;
    next_page: number | null;
    stats: ChunkStats;
    affected_timestamps: string[];
    affected_parameter_ids: number[];
    sample: ImportedSampleRow[];
}

export interface CalculationCounts {
    created: number;
    updated: number;
    removed: number;
}

export type MigrationStatus =
    | 'idle'
    | 'saving_mapping'
    | 'migrating'
    | 'recalculating'
    | 'completed'
    | 'cancelled'
    | 'error';
