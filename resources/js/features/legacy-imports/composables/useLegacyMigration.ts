import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import type {
    CalculationCounts,
    ChunkImportResponse,
    ChunkStats,
    ImportedSampleRow,
    MigrationStatus,
} from '@/features/legacy-imports/types';
import {
    chunk as legacyImportChunk,
    recalculate as legacyImportsRecalculate,
} from '@/routes/legacy-imports';

const CHUNK_LIMIT = 100;
const REQUEST_SPACING_MS = 350;
const DIRECT_PARAMETER_MODE_THRESHOLD = 15;
const RECALC_TIMESTAMP_BATCH_SIZE = 50;

export function createEmptyStats(): ChunkStats {
    return {
        scanned: 0,
        matched: 0,
        created: 0,
        updated: 0,
        skipped_existing: 0,
        ignored_unmapped: 0,
        ignored_invalid_date: 0,
        ignored_null: 0,
        ignored_duplicate_in_chunk: 0,
    };
}

export function getCsrfToken(): string {
    return (
        (
            document.querySelector(
                'meta[name="csrf-token"]',
            ) as HTMLMetaElement | null
        )?.content || ''
    );
}

function sleep(ms: number): Promise<void> {
    return new Promise((resolve) => setTimeout(resolve, ms));
}

function enumerateDays(dateFrom: string, dateTo: string): string[] {
    const days: string[] = [];
    const current = new Date(`${dateFrom}T00:00:00`);
    const end = new Date(`${dateTo}T00:00:00`);

    while (current <= end) {
        const year = current.getFullYear();
        const month = String(current.getMonth() + 1).padStart(2, '0');
        const day = String(current.getDate()).padStart(2, '0');
        days.push(`${year}-${month}-${day}`);
        current.setDate(current.getDate() + 1);
    }

    return days;
}

function formatBrDate(isoDate: string): string {
    const [year, month, day] = isoDate.split('-');

    return `${day}/${month}/${year}`;
}

export interface StartMigrationOptions {
    currentTeamSlug: string;
    legacySystemUnitId: number;
    targetTeamId: number;
    dateFrom: string;
    dateTo: string;
    dateField: 'date' | 'created_at';
    conflictStrategy: 'skip' | 'overwrite';
    skipNullValues: boolean;
    activeLegacyParameterIds: string[];
    saveMappings: () => Promise<boolean>;
}

export function useLegacyMigration() {
    const status = ref<MigrationStatus>('idle');
    const stepLabel = ref('');
    const progressPercent = ref(0);
    const totalApiItems = ref(0);
    const errorMessage = ref<string | null>(null);
    const calculationCounts = ref<CalculationCounts | null>(null);
    const sampleRows = ref<ImportedSampleRow[]>([]);
    const stats = ref<ChunkStats>(createEmptyStats());
    const cancelRequested = ref(false);

    const isMigrating = computed(
        () =>
            status.value === 'saving_mapping' ||
            status.value === 'migrating' ||
            status.value === 'recalculating',
    );

    async function requestChunk(
        currentTeamSlug: string,
        body: Record<string, unknown>,
    ): Promise<ChunkImportResponse | null> {
        const response = await fetch(
            legacyImportChunk.url({ current_team: currentTeamSlug }),
            {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
                body: JSON.stringify(body),
            },
        );

        const data = (await response.json()) as ChunkImportResponse & {
            message?: string;
            errors?: Record<string, string[]>;
        };

        if (!response.ok) {
            const msg =
                data.message ||
                Object.values(data.errors ?? {})
                    .flat()
                    .join(' ') ||
                'Erro ao importar lote da API legada.';
            errorMessage.value = msg;
            status.value = 'error';
            toast.error(msg);

            return null;
        }

        return data;
    }

    function accumulateChunk(
        data: ChunkImportResponse,
        affectedTimestamps: Set<string>,
        affectedParameterIds: Set<number>,
    ): void {
        stats.value.scanned += data.stats.scanned;
        stats.value.matched += data.stats.matched;
        stats.value.created += data.stats.created;
        stats.value.updated += data.stats.updated;
        stats.value.skipped_existing += data.stats.skipped_existing;
        stats.value.ignored_unmapped += data.stats.ignored_unmapped;
        stats.value.ignored_invalid_date += data.stats.ignored_invalid_date;
        stats.value.ignored_null += data.stats.ignored_null;
        stats.value.ignored_duplicate_in_chunk +=
            data.stats.ignored_duplicate_in_chunk;

        for (const ts of data.affected_timestamps) {
            affectedTimestamps.add(ts);
        }

        for (const pid of data.affected_parameter_ids) {
            affectedParameterIds.add(pid);
        }

        if (data.sample.length > 0) {
            sampleRows.value = [...data.sample, ...sampleRows.value].slice(
                0,
                30,
            );
        }
    }

    async function start(options: StartMigrationOptions): Promise<void> {
        cancelRequested.value = false;
        status.value = 'saving_mapping';
        stepLabel.value = 'Migrando... salvando mapeamento de parâmetros';
        progressPercent.value = 3;
        errorMessage.value = null;
        totalApiItems.value = 0;
        calculationCounts.value = null;
        sampleRows.value = [];
        stats.value = createEmptyStats();

        const saved = await options.saveMappings();

        if (!saved) {
            status.value = 'error';
            errorMessage.value =
                'Não foi possível salvar o mapeamento inicial.';

            return;
        }

        status.value = 'migrating';

        const affectedTimestamps = new Set<string>();
        const affectedParameterIds = new Set<number>();

        const useDirectParameterMode =
            options.activeLegacyParameterIds.length > 0 &&
            options.activeLegacyParameterIds.length <=
                DIRECT_PARAMETER_MODE_THRESHOLD;

        try {
            if (useDirectParameterMode) {
                const totalParams = options.activeLegacyParameterIds.length;

                for (let index = 0; index < totalParams; index++) {
                    const legacyParamId =
                        options.activeLegacyParameterIds[index];
                    let page = 1;
                    let hasMore = true;

                    while (hasMore) {
                        if (cancelRequested.value) {
                            status.value = 'cancelled';
                            stepLabel.value =
                                'Migração interrompida pelo usuário';
                            toast.warning('Migração cancelada pelo usuário.');

                            return;
                        }

                        stepLabel.value = `Migrando parâmetro ${index + 1} de ${totalParams} (página ${page})...`;

                        const data = await requestChunk(
                            options.currentTeamSlug,
                            {
                                legacy_system_unit_id:
                                    options.legacySystemUnitId,
                                team_id: options.targetTeamId,
                                date_from: options.dateFrom,
                                date_to: options.dateTo,
                                date_field: options.dateField,
                                conflict_strategy: options.conflictStrategy,
                                page,
                                limit: CHUNK_LIMIT,
                                skip_null_values: options.skipNullValues,
                                legacy_parameter_id: legacyParamId,
                            },
                        );

                        if (!data) {
                            return;
                        }

                        if (page === 1) {
                            totalApiItems.value += data.total_items;
                        }

                        accumulateChunk(
                            data,
                            affectedTimestamps,
                            affectedParameterIds,
                        );

                        const subFraction =
                            data.total_pages > 0
                                ? data.page / data.total_pages
                                : 1;
                        progressPercent.value = Math.min(
                            92,
                            Math.max(
                                5,
                                Math.round(
                                    ((index + subFraction) / totalParams) * 90 +
                                        2,
                                ),
                            ),
                        );

                        hasMore = data.has_more;
                        page = data.next_page ?? page + 1;

                        if (
                            (hasMore || index < totalParams - 1) &&
                            !cancelRequested.value
                        ) {
                            await sleep(REQUEST_SPACING_MS);
                        }
                    }
                }
            } else {
                const days = enumerateDays(options.dateFrom, options.dateTo);
                const totalDays = Math.max(1, days.length);

                for (let dayIndex = 0; dayIndex < totalDays; dayIndex++) {
                    const day = days[dayIndex];
                    const brDay = formatBrDate(day);
                    let page = 1;
                    let hasMore = true;

                    while (hasMore) {
                        if (cancelRequested.value) {
                            status.value = 'cancelled';
                            stepLabel.value =
                                'Migração interrompida pelo usuário';
                            toast.warning('Migração cancelada pelo usuário.');

                            return;
                        }

                        stepLabel.value = `Migrando ${brDay} (dia ${dayIndex + 1} de ${totalDays} — lote ${page})...`;

                        const data = await requestChunk(
                            options.currentTeamSlug,
                            {
                                legacy_system_unit_id:
                                    options.legacySystemUnitId,
                                team_id: options.targetTeamId,
                                date_from: day,
                                date_to: day,
                                date_field: options.dateField,
                                conflict_strategy: options.conflictStrategy,
                                page,
                                limit: CHUNK_LIMIT,
                                skip_null_values: options.skipNullValues,
                            },
                        );

                        if (!data) {
                            return;
                        }

                        if (page === 1) {
                            totalApiItems.value += data.total_items;
                        }

                        accumulateChunk(
                            data,
                            affectedTimestamps,
                            affectedParameterIds,
                        );

                        const dayFraction =
                            data.total_pages > 0
                                ? data.page / data.total_pages
                                : 1;
                        progressPercent.value = Math.min(
                            92,
                            Math.max(
                                5,
                                Math.round(
                                    ((dayIndex + dayFraction) / totalDays) *
                                        90 +
                                        2,
                                ),
                            ),
                        );

                        if (data.total_pages > 1) {
                            stepLabel.value = `Migrando ${brDay} (dia ${dayIndex + 1} de ${totalDays} — lote ${data.page} de ${data.total_pages})...`;
                        }

                        hasMore = data.has_more;
                        page = data.next_page ?? page + 1;

                        if (
                            (hasMore || dayIndex < totalDays - 1) &&
                            !cancelRequested.value
                        ) {
                            await sleep(REQUEST_SPACING_MS);
                        }
                    }
                }
            }

            const allTimestamps = Array.from(affectedTimestamps);
            const allParameterIds = Array.from(affectedParameterIds);

            if (allTimestamps.length > 0 && allParameterIds.length > 0) {
                status.value = 'recalculating';
                const totalBatches = Math.ceil(
                    allTimestamps.length / RECALC_TIMESTAMP_BATCH_SIZE,
                );
                const totals: CalculationCounts = {
                    created: 0,
                    updated: 0,
                    removed: 0,
                };

                for (let b = 0; b < totalBatches; b++) {
                    stepLabel.value = `Recalculando parâmetros derivados (bloco ${b + 1} de ${totalBatches})...`;
                    progressPercent.value = Math.min(
                        99,
                        92 + Math.round(((b + 1) / totalBatches) * 7),
                    );

                    const slice = allTimestamps.slice(
                        b * RECALC_TIMESTAMP_BATCH_SIZE,
                        (b + 1) * RECALC_TIMESTAMP_BATCH_SIZE,
                    );

                    const recalcResponse = await fetch(
                        legacyImportsRecalculate.url({
                            current_team: options.currentTeamSlug,
                        }),
                        {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                Accept: 'application/json',
                                'X-CSRF-TOKEN': getCsrfToken(),
                            },
                            body: JSON.stringify({
                                team_id: options.targetTeamId,
                                parameter_ids: allParameterIds,
                                timestamps: slice,
                            }),
                        },
                    );

                    if (recalcResponse.ok) {
                        const recalcData = await recalcResponse.json();
                        const counts = recalcData.calculations as
                            CalculationCounts | undefined;

                        if (counts) {
                            totals.created += counts.created;
                            totals.updated += counts.updated;
                            totals.removed += counts.removed;
                        }
                    }
                }

                calculationCounts.value = totals;
            }

            progressPercent.value = 100;
            status.value = 'completed';
            stepLabel.value = 'Migração concluída com sucesso';
            toast.success(
                `Migração concluída: ${stats.value.created} inserido(s), ${stats.value.updated} sobrescrito(s).`,
            );
        } catch {
            errorMessage.value =
                'Falha de rede durante a migração. Os lotes anteriores já salvos foram preservados.';
            status.value = 'error';
            stepLabel.value = 'Migração interrompida por erro';
            toast.error(errorMessage.value);
        }
    }

    function cancel(): void {
        cancelRequested.value = true;
    }

    return {
        status,
        stepLabel,
        progressPercent,
        totalApiItems,
        errorMessage,
        calculationCounts,
        sampleRows,
        stats,
        isMigrating,
        start,
        cancel,
    };
}
