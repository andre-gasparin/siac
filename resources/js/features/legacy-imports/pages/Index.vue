<script setup lang="ts">
import { Head, setLayoutProps } from '@inertiajs/vue3';
import { AlertTriangle, CloudDownload, Loader2, RefreshCw } from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import MigrationProgressCard from '@/features/legacy-imports/components/MigrationProgressCard.vue';
import ParameterMappingTable from '@/features/legacy-imports/components/ParameterMappingTable.vue';
import {
    getCsrfToken,
    useLegacyMigration,
} from '@/features/legacy-imports/composables/useLegacyMigration';
import type {
    LegacyParameterMappingItem,
    LegacyUnit,
    MappingLoadResponse,
    TargetParameterOption,
    TargetTeamOption,
} from '@/features/legacy-imports/types';
import {
    index as legacyImportsIndex,
    legacyUnits as legacyImportsUnits,
} from '@/routes/legacy-imports';
import {
    load as legacyMappingLoad,
    save as legacyMappingSave,
} from '@/routes/legacy-imports/mapping';
import { Button } from '@/shared/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/shared/components/ui/card';
import { Checkbox } from '@/shared/components/ui/checkbox';
import { Input } from '@/shared/components/ui/input';
import { Label } from '@/shared/components/ui/label';

const MAX_DAYS_SPAN = 31;

const props = defineProps<{
    currentTeam: TargetTeamOption;
    availableTeams: TargetTeamOption[];
    isConfigured: boolean;
    legacyTimezone: string;
}>();

setLayoutProps({
    breadcrumbs: [
        {
            title: 'Importar Legado (API)',
            href: legacyImportsIndex.url({
                current_team: props.currentTeam.slug,
            }),
        },
    ],
});

function formatDateInput(date: Date): string {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
}

function normalizeText(value: string): string {
    return value
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/\s+/g, ' ')
        .trim();
}

const today = new Date();
const yesterday = new Date(today);
yesterday.setDate(today.getDate() - 1);

const legacyUnitsList = ref<LegacyUnit[]>([]);
const loadingUnits = ref(false);
const unitsError = ref<string | null>(null);

const selectedLegacyUnitId = ref<string>('');
const selectedTeamId = ref<string>(String(props.currentTeam.id));
const dateFrom = ref<string>(formatDateInput(yesterday));
const dateTo = ref<string>(formatDateInput(today));
const dateField = ref<'date' | 'created_at'>('date');
const conflictStrategy = ref<'skip' | 'overwrite'>('skip');
const skipNullValues = ref<boolean>(false);

const loadingMapping = ref(false);
const savingMapping = ref(false);
const mappingLoaded = ref(false);
const mappingItems = ref<LegacyParameterMappingItem[]>([]);
const targetParameters = ref<TargetParameterOption[]>([]);

const migration = useLegacyMigration();

const dateValidationError = computed<string | null>(() => {
    if (!dateFrom.value || !dateTo.value) {
        return 'Informe a data inicial e a data final.';
    }

    const start = new Date(`${dateFrom.value}T00:00:00`);
    const end = new Date(`${dateTo.value}T00:00:00`);

    if (Number.isNaN(start.getTime()) || Number.isNaN(end.getTime())) {
        return 'Informe datas válidas.';
    }

    if (end < start) {
        return 'A data final deve ser igual ou posterior à data inicial.';
    }

    const diffDays = Math.round(
        (end.getTime() - start.getTime()) / (1000 * 60 * 60 * 24),
    );

    if (diffDays > MAX_DAYS_SPAN) {
        return 'O período máximo por importação é de 1 mês (31 dias).';
    }

    return null;
});

const canLoadMapping = computed(
    () =>
        props.isConfigured &&
        selectedLegacyUnitId.value !== '' &&
        selectedTeamId.value !== '' &&
        !loadingMapping.value &&
        !migration.isMigrating.value,
);

const canStartMigration = computed(
    () =>
        canLoadMapping.value &&
        mappingLoaded.value &&
        dateValidationError.value === null,
);

watch(selectedLegacyUnitId, (newUnitId) => {
    mappingLoaded.value = false;
    mappingItems.value = [];

    if (!newUnitId) {
        return;
    }

    const unit = legacyUnitsList.value.find((u) => String(u.id) === newUnitId);

    if (!unit) {
        return;
    }

    const normLegacy = normalizeText(unit.name);
    const matchingTeam = props.availableTeams.find(
        (team) => normalizeText(team.name) === normLegacy,
    );

    if (matchingTeam) {
        selectedTeamId.value = String(matchingTeam.id);
    }
});

watch(selectedTeamId, () => {
    mappingLoaded.value = false;
    mappingItems.value = [];
});

async function fetchLegacyUnits(): Promise<void> {
    if (!props.isConfigured) {
        return;
    }

    loadingUnits.value = true;
    unitsError.value = null;

    try {
        const response = await fetch(
            legacyImportsUnits.url({ current_team: props.currentTeam.slug }),
            {
                headers: { Accept: 'application/json' },
            },
        );

        const data = await response.json();

        if (!response.ok) {
            unitsError.value =
                data.message || 'Erro ao buscar empresas no sIAc legado.';
            toast.error(unitsError.value ?? 'Erro ao consultar API legada.');

            return;
        }

        legacyUnitsList.value = data.units ?? [];
    } catch {
        unitsError.value =
            'Falha de rede ao consultar empresas do sIAc legado.';
        toast.error(unitsError.value);
    } finally {
        loadingUnits.value = false;
    }
}

async function handleLoadMapping(): Promise<void> {
    if (!canLoadMapping.value) {
        return;
    }

    loadingMapping.value = true;

    try {
        const response = await fetch(
            legacyMappingLoad.url({ current_team: props.currentTeam.slug }),
            {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
                body: JSON.stringify({
                    legacy_system_unit_id: Number(selectedLegacyUnitId.value),
                    team_id: Number(selectedTeamId.value),
                }),
            },
        );

        const data = (await response.json()) as MappingLoadResponse & {
            message?: string;
        };

        if (!response.ok) {
            toast.error(
                data.message || 'Erro ao carregar parâmetros da API legada.',
            );

            return;
        }

        mappingItems.value = data.items;
        targetParameters.value = data.target_parameters;
        mappingLoaded.value = true;

        toast.success(
            `${data.summary.total} parâmetro(s) carregado(s). Revise o mapeamento antes de migrar.`,
        );
    } catch {
        toast.error('Falha de rede ao carregar parâmetros para mapeamento.');
    } finally {
        loadingMapping.value = false;
    }
}

function handleUpdateMapping(payload: {
    legacyParameterId: string;
    parameterId: number | null;
}): void {
    const item = mappingItems.value.find(
        (entry) => entry.legacy_parameter_id === payload.legacyParameterId,
    );

    if (!item) {
        return;
    }

    item.parameter_id = payload.parameterId;
    item.is_enabled = payload.parameterId !== null;
    item.match_source = 'manual';
}

function handleToggleItem(payload: {
    legacyParameterId: string;
    enabled: boolean;
}): void {
    const item = mappingItems.value.find(
        (entry) => entry.legacy_parameter_id === payload.legacyParameterId,
    );

    if (!item || item.parameter_id === null) {
        return;
    }

    item.is_enabled = payload.enabled;
}

function handleToggleSystem(payload: {
    systemKey: string;
    enabled: boolean;
}): void {
    for (const item of mappingItems.value) {
        const key = `${item.display_system_order}::${item.display_system_name}`;

        if (key === payload.systemKey && item.parameter_id !== null) {
            item.is_enabled = payload.enabled;
        }
    }
}

function handleEnableAll(): void {
    for (const item of mappingItems.value) {
        if (item.parameter_id !== null) {
            item.is_enabled = true;
        }
    }
}

function handleDisableAll(): void {
    for (const item of mappingItems.value) {
        item.is_enabled = false;
    }
}

async function saveCurrentMappings(silent = false): Promise<boolean> {
    savingMapping.value = true;

    try {
        const response = await fetch(
            legacyMappingSave.url({ current_team: props.currentTeam.slug }),
            {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
                body: JSON.stringify({
                    legacy_system_unit_id: Number(selectedLegacyUnitId.value),
                    team_id: Number(selectedTeamId.value),
                    mappings: mappingItems.value.map((item) => ({
                        legacy_parameter_id: item.legacy_parameter_id,
                        parameter_id: item.parameter_id,
                        is_enabled:
                            item.parameter_id !== null && item.is_enabled,
                    })),
                }),
            },
        );

        const data = await response.json();

        if (!response.ok) {
            const firstError =
                data.message ||
                Object.values(data.errors ?? {})
                    .flat()
                    .join(' ') ||
                'Erro ao salvar mapeamento.';
            toast.error(firstError);

            return false;
        }

        for (const item of mappingItems.value) {
            item.match_source =
                item.parameter_id === null ? 'saved_ignored' : 'saved';
        }

        if (!silent) {
            toast.success(
                `Mapeamento salvo (${data.enabled_count} ativo(s) de ${data.mapped_count} vinculado(s)).`,
            );
        }

        return true;
    } catch {
        toast.error('Falha de rede ao salvar mapeamento.');

        return false;
    } finally {
        savingMapping.value = false;
    }
}

async function handleStartMigration(): Promise<void> {
    if (!canStartMigration.value) {
        if (dateValidationError.value) {
            toast.error(dateValidationError.value);
        }

        return;
    }

    const activeLegacyParameterIds = mappingItems.value
        .filter((item) => item.parameter_id !== null && item.is_enabled)
        .map((item) => item.legacy_parameter_id);

    await migration.start({
        currentTeamSlug: props.currentTeam.slug,
        legacySystemUnitId: Number(selectedLegacyUnitId.value),
        targetTeamId: Number(selectedTeamId.value),
        dateFrom: dateFrom.value,
        dateTo: dateTo.value,
        dateField: dateField.value,
        conflictStrategy: conflictStrategy.value,
        skipNullValues: skipNullValues.value,
        activeLegacyParameterIds,
        saveMappings: () => saveCurrentMappings(true),
    });
}

onMounted(() => {
    void fetchLegacyUnits();
});
</script>

<template>
    <div class="mx-auto flex w-full max-w-7xl flex-col gap-6 p-4 md:p-6">
        <Head title="Importar Legado (API)" />

        <div class="flex flex-col gap-1">
            <div class="flex items-center gap-2">
                <CloudDownload class="size-6 text-primary" />
                <h1 class="text-2xl font-semibold tracking-tight">
                    Importação Manual via API (sIAc Legado)
                </h1>
            </div>
            <p class="text-sm text-muted-foreground">
                Busque medições de uma empresa no sIAc legado por período (até 1
                mês), revise o mapeamento de parâmetros e importe em lotes
                espaçados. Fuso de origem: {{ legacyTimezone }}.
            </p>
        </div>

        <div
            v-if="!isConfigured"
            class="flex items-start gap-3 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
        >
            <AlertTriangle class="mt-0.5 size-5 shrink-0" />
            <div class="space-y-1">
                <p class="font-medium">API do sIAc legado não configurada</p>
                <p class="text-xs">
                    Defina <code>LEGACY_SIAC_API_URL</code>,
                    <code>LEGACY_SIAC_API_USERNAME</code> e
                    <code>LEGACY_SIAC_API_PASSWORD</code> no arquivo
                    <code>.env</code> para habilitar a importação.
                </p>
            </div>
        </div>

        <Card>
            <CardHeader>
                <div
                    class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div>
                        <CardTitle class="text-base">
                            1. Origem, Destino e Período
                        </CardTitle>
                        <CardDescription>
                            Selecione a empresa no sIAc legado, a unidade de
                            destino no sistema atual e o intervalo de datas.
                        </CardDescription>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="
                            !isConfigured ||
                            loadingUnits ||
                            migration.isMigrating.value
                        "
                        @click="fetchLegacyUnits"
                    >
                        <RefreshCw
                            class="mr-1.5 size-4"
                            :class="{ 'animate-spin': loadingUnits }"
                        />
                        Recarregar empresas
                    </Button>
                </div>
            </CardHeader>

            <CardContent class="space-y-5">
                <div
                    v-if="unitsError"
                    class="rounded-md border border-destructive/40 bg-destructive/10 p-3 text-xs text-destructive"
                >
                    {{ unitsError }}
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div class="space-y-1.5">
                        <Label for="legacy-unit">
                            Empresa no sIAc Legado
                        </Label>
                        <select
                            id="legacy-unit"
                            v-model="selectedLegacyUnitId"
                            :disabled="
                                !isConfigured ||
                                loadingUnits ||
                                migration.isMigrating.value
                            "
                            class="h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <option value="">
                                {{
                                    loadingUnits
                                        ? 'Carregando empresas do legado...'
                                        : 'Selecione uma empresa do legado'
                                }}
                            </option>
                            <option
                                v-for="unit in legacyUnitsList"
                                :key="unit.id"
                                :value="String(unit.id)"
                            >
                                {{ unit.name }} (ID #{{ unit.id }}){{
                                    unit.active ? '' : ' — inativa'
                                }}
                            </option>
                        </select>
                    </div>

                    <div class="space-y-1.5">
                        <Label for="target-team">
                            Empresa (Unidade) no sIAc Atual
                        </Label>
                        <select
                            id="target-team"
                            v-model="selectedTeamId"
                            :disabled="migration.isMigrating.value"
                            class="h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <option
                                v-for="team in availableTeams"
                                :key="team.id"
                                :value="String(team.id)"
                            >
                                {{ team.name }}
                            </option>
                        </select>
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="space-y-1.5">
                        <Label for="date-from">Data inicial</Label>
                        <Input
                            id="date-from"
                            v-model="dateFrom"
                            type="date"
                            :disabled="migration.isMigrating.value"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <Label for="date-to">Data final (máx. 1 mês)</Label>
                        <Input
                            id="date-to"
                            v-model="dateTo"
                            type="date"
                            :disabled="migration.isMigrating.value"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <Label for="date-field">Filtrar período por</Label>
                        <select
                            id="date-field"
                            v-model="dateField"
                            :disabled="migration.isMigrating.value"
                            class="h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <option value="date">Data da medição</option>
                            <option value="created_at">
                                Data de cadastro no legado
                            </option>
                        </select>
                    </div>

                    <div class="space-y-1.5">
                        <Label for="conflict-strategy">
                            Se a medição já existir
                        </Label>
                        <select
                            id="conflict-strategy"
                            v-model="conflictStrategy"
                            :disabled="migration.isMigrating.value"
                            class="h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <option value="skip">
                                Ignorar existentes (manter atual)
                            </option>
                            <option value="overwrite">
                                Sobrescrever com valor do legado
                            </option>
                        </select>
                    </div>
                </div>

                <div
                    v-if="dateValidationError"
                    class="text-xs font-medium text-destructive"
                >
                    {{ dateValidationError }}
                </div>

                <div
                    class="flex flex-col gap-3 border-t pt-4 sm:flex-row sm:items-center sm:justify-between"
                >
                    <label class="flex items-center gap-2 text-sm">
                        <Checkbox
                            :model-value="skipNullValues"
                            :disabled="migration.isMigrating.value"
                            @update:model-value="
                                skipNullValues = Boolean($event)
                            "
                        />
                        <span class="text-muted-foreground">
                            Ignorar registros sem valor (NULL)
                        </span>
                    </label>

                    <Button
                        type="button"
                        :disabled="!canLoadMapping"
                        @click="handleLoadMapping"
                    >
                        <Loader2
                            v-if="loadingMapping"
                            class="mr-2 size-4 animate-spin"
                        />
                        {{
                            loadingMapping
                                ? 'Carregando parâmetros...'
                                : 'Carregar parâmetros e mapear'
                        }}
                    </Button>
                </div>
            </CardContent>
        </Card>

        <MigrationProgressCard
            v-if="migration.status.value !== 'idle'"
            :status="migration.status.value"
            :step-label="migration.stepLabel.value"
            :progress-percent="migration.progressPercent.value"
            :total-api-items="migration.totalApiItems.value"
            :stats="migration.stats.value"
            :calculations="migration.calculationCounts.value"
            :error-message="migration.errorMessage.value"
            :samples="migration.sampleRows.value"
            @cancel="migration.cancel()"
        />

        <Card v-if="loadingMapping">
            <CardHeader>
                <div class="flex items-center gap-2.5">
                    <Loader2 class="size-5 animate-spin text-primary" />
                    <div>
                        <CardTitle class="text-base">
                            Carregando sistemas e parâmetros...
                        </CardTitle>
                        <CardDescription>
                            Consultando a API do sIAc legado e cruzando com os
                            sistemas da unidade selecionada.
                        </CardDescription>
                    </div>
                </div>
            </CardHeader>
            <CardContent class="space-y-4">
                <div
                    v-for="idx in 3"
                    :key="`mapping-loading-${idx}`"
                    class="animate-pulse rounded-lg border p-4"
                >
                    <div class="mb-3 h-4 w-56 rounded bg-muted" />
                    <div class="space-y-2">
                        <div class="h-8 w-full rounded bg-muted/60" />
                        <div class="h-8 w-full rounded bg-muted/60" />
                        <div class="h-8 w-full rounded bg-muted/60" />
                    </div>
                </div>
            </CardContent>
        </Card>

        <ParameterMappingTable
            v-if="mappingLoaded && !loadingMapping"
            :items="mappingItems"
            :target-parameters="targetParameters"
            :saving="savingMapping"
            :disabled="migration.isMigrating.value"
            :can-start-migration="canStartMigration"
            @update:mapping="handleUpdateMapping"
            @toggle:item="handleToggleItem"
            @toggle:system="handleToggleSystem"
            @enable-all="handleEnableAll"
            @disable-all="handleDisableAll"
            @save="saveCurrentMappings(false)"
            @start-migration="handleStartMigration"
        />
    </div>
</template>
