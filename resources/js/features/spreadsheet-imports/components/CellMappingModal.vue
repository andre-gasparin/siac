<script setup lang="ts">
import { Calendar, Clock, Plus, Trash2 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import type { CellMapping } from '@/features/spreadsheet-imports/types';
import ParameterCategoryBadge from '@/shared/components/ParameterCategoryBadge.vue';
import { Button } from '@/shared/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/shared/components/ui/dialog';
import { Input } from '@/shared/components/ui/input';
import { Label } from '@/shared/components/ui/label';
import type { ParameterCategory } from '@/shared/types';

export interface ParameterOption {
    id: number;
    monitored_system_id: number;
    name: string;
    code?: string | null;
    tag?: string | null;
    category?: ParameterCategory | null;
    unit?: string | null;
    decimals?: number;
}

export interface SystemOption {
    id: number;
    name: string;
    parameters: ParameterOption[];
}

interface MappingEntryForm {
    key: number;
    monitored_system_id: number;
    parameter_id: number;
    multiplier: number;
    customMultiplier: string;
}

type FixedOverrideMode = 'none' | 'time' | 'date' | 'datetime';

const props = defineProps<{
    open: boolean;
    cellCoordinate: string;
    existingMappings?: CellMapping[];
    defaultDateCell?: string;
    defaultTimeCell?: string;
    defaultFixedDate?: string | null;
    defaultFixedTime?: string | null;
    systems: SystemOption[];
    dateMode?: string;
    dateRow?: number | string | null;
    dateColumn?: string | null;
}>();

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
    (e: 'save', mappings: CellMapping[]): void;
    (e: 'remove', cell: string): void;
}>();

const isSeriesMode = computed(() => {
    return (
        props.dateMode === 'horizontal_series' ||
        props.dateMode === 'vertical_series' ||
        props.dateMode === 'upload_date_match' ||
        props.dateMode === 'all_dates_scan'
    );
});

const isHorizontal = computed(() => props.dateMode === 'horizontal_series');
const isVertical = computed(() => {
    return (
        props.dateMode === 'vertical_series' ||
        props.dateMode === 'upload_date_match' ||
        props.dateMode === 'all_dates_scan'
    );
});

const targetRow = computed(() => {
    const match = props.cellCoordinate.match(/\d+$/);

    return match ? parseInt(match[0], 10) : 1;
});

const targetCol = computed(() => {
    const match = props.cellCoordinate.match(/^[A-Z]+/i);

    return match ? match[0].toUpperCase() : 'A';
});

const titleLabel = computed(() => {
    if (isHorizontal.value) {
        return `Mapear Parâmetro para a Linha ${targetRow.value}`;
    }

    if (isVertical.value) {
        return `Mapear Parâmetro para a Coluna ${targetCol.value}`;
    }

    return `Mapear Célula ${props.cellCoordinate}`;
});

const descriptionLabel = computed(() => {
    if (isHorizontal.value) {
        return `Os valores desta linha serão vinculados à data encontrada na Linha ${props.dateRow ?? '2'}.`;
    }

    if (isVertical.value) {
        return `Os valores desta coluna serão vinculados à data encontrada na Coluna ${props.dateColumn ?? 'A'}.`;
    }

    return 'Configure um ou mais parâmetros, multiplicadores e referências ou valores fixos de data/hora para esta célula.';
});

const multiplierPresets = [
    { label: 'x1 (Normal)', value: 1.0 },
    { label: 'x100', value: 100.0 },
    { label: '÷100 (0.01)', value: 0.01 },
    { label: 'x1.000', value: 1000.0 },
    { label: '÷1.000 (0.001)', value: 0.001 },
    { label: 'x100.000', value: 100000.0 },
];

const fixedModeOptions: Array<{ value: FixedOverrideMode; label: string }> = [
    { value: 'none', label: 'Padrão (Planilha/Aba)' },
    { value: 'time', label: 'Hora fixa' },
    { value: 'date', label: 'Data fixa' },
    { value: 'datetime', label: 'Data e Hora fixas' },
];

let nextEntryKey = 1;
const entries = ref<MappingEntryForm[]>([]);
const dateCell = ref<string>('');
const timeCell = ref<string>('');
const fixedMode = ref<FixedOverrideMode>('none');
const fixedDate = ref<string>('');
const fixedTime = ref<string>('');
const validationError = ref<string | null>(null);

const hasExistingMappings = computed(
    () => (props.existingMappings?.length ?? 0) > 0,
);

function getSystemParameters(systemId: number): ParameterOption[] {
    return props.systems.find((s) => s.id === systemId)?.parameters ?? [];
}

function getSelectedParameter(
    entry: MappingEntryForm,
): ParameterOption | undefined {
    return getSystemParameters(entry.monitored_system_id).find(
        (p) => p.id === entry.parameter_id,
    );
}

function formatParameterOptionLabel(param: ParameterOption): string {
    const parts = [param.name];

    if (param.category) {
        parts.push(`(${param.category})`);
    }

    if (param.unit) {
        parts.push(`[${param.unit}]`);
    }

    if (param.code) {
        parts.push(`• ${param.code}`);
    }

    return parts.join(' ');
}

function createDefaultEntry(excludeParamIds: number[] = []): MappingEntryForm {
    for (const system of props.systems) {
        const candidate = system.parameters.find(
            (p) => !excludeParamIds.includes(p.id),
        );

        if (candidate) {
            return {
                key: nextEntryKey++,
                monitored_system_id: system.id,
                parameter_id: candidate.id,
                multiplier: 1.0,
                customMultiplier: '1',
            };
        }
    }

    const firstSystem = props.systems[0];

    return {
        key: nextEntryKey++,
        monitored_system_id: firstSystem?.id ?? 0,
        parameter_id: firstSystem?.parameters[0]?.id ?? 0,
        multiplier: 1.0,
        customMultiplier: '1',
    };
}

watch(
    () => props.open,
    (isOpen) => {
        if (!isOpen) {
            return;
        }

        validationError.value = null;

        if (props.existingMappings && props.existingMappings.length > 0) {
            entries.value = props.existingMappings.map((m) => ({
                key: nextEntryKey++,
                monitored_system_id: m.monitored_system_id,
                parameter_id: m.parameter_id,
                multiplier: m.multiplier ?? 1.0,
                customMultiplier: String(m.multiplier ?? 1.0),
            }));

            const primary = props.existingMappings[0];
            dateCell.value = primary.date_cell ?? props.defaultDateCell ?? '';
            timeCell.value = primary.time_cell ?? props.defaultTimeCell ?? '';
            fixedDate.value = primary.fixed_date ?? '';
            fixedTime.value = primary.fixed_time ?? '';

            if (fixedDate.value && fixedTime.value) {
                fixedMode.value = 'datetime';
            } else if (fixedTime.value) {
                fixedMode.value = 'time';
            } else if (fixedDate.value) {
                fixedMode.value = 'date';
            } else {
                fixedMode.value = 'none';
            }
        } else {
            entries.value = [createDefaultEntry()];
            dateCell.value = props.defaultDateCell ?? '';
            timeCell.value = props.defaultTimeCell ?? '';
            fixedDate.value = '';
            fixedTime.value = '';
            fixedMode.value = 'none';
        }
    },
    { immediate: true },
);

function onEntrySystemChange(entry: MappingEntryForm) {
    const params = getSystemParameters(entry.monitored_system_id);

    if (!params.some((p) => p.id === entry.parameter_id)) {
        entry.parameter_id = params[0]?.id ?? 0;
    }

    validationError.value = null;
}

function addEntry() {
    const usedIds = entries.value.map((e) => e.parameter_id);
    entries.value.push(createDefaultEntry(usedIds));
    validationError.value = null;
}

function removeEntry(index: number) {
    if (entries.value.length <= 1) {
        return;
    }

    entries.value.splice(index, 1);
    validationError.value = null;
}

function applyMultiplierPreset(entry: MappingEntryForm, val: number) {
    entry.multiplier = val;
    entry.customMultiplier = String(val);
}

function onCustomMultiplierChange(entry: MappingEntryForm) {
    const parsed = parseFloat(entry.customMultiplier.replace(',', '.'));

    if (!isNaN(parsed) && parsed !== 0) {
        entry.multiplier = parsed;
    }
}

function handleSave() {
    validationError.value = null;

    if (entries.value.length === 0) {
        return;
    }

    const seenParameterIds = new Set<number>();

    for (const entry of entries.value) {
        if (!entry.monitored_system_id || !entry.parameter_id) {
            validationError.value =
                'Selecione o sistema e o parâmetro para todos os destinos.';

            return;
        }

        if (seenParameterIds.has(entry.parameter_id)) {
            validationError.value =
                'Não é possível mapear o mesmo parâmetro duas vezes na mesma célula.';

            return;
        }

        seenParameterIds.add(entry.parameter_id);
    }

    const resolvedFixedDate =
        (fixedMode.value === 'date' || fixedMode.value === 'datetime') &&
        fixedDate.value.trim()
            ? fixedDate.value.trim()
            : undefined;

    const resolvedFixedTime =
        (fixedMode.value === 'time' || fixedMode.value === 'datetime') &&
        fixedTime.value.trim()
            ? fixedTime.value.trim().slice(0, 5)
            : undefined;

    if (
        (fixedMode.value === 'date' || fixedMode.value === 'datetime') &&
        !resolvedFixedDate
    ) {
        validationError.value = 'Informe a data fixa desejada.';

        return;
    }

    if (
        (fixedMode.value === 'time' || fixedMode.value === 'datetime') &&
        !resolvedFixedTime
    ) {
        validationError.value = 'Informe a hora fixa desejada.';

        return;
    }

    const cell = props.cellCoordinate.toUpperCase();
    const rowOrCol = isHorizontal.value
        ? targetRow.value
        : isVertical.value
          ? targetCol.value
          : undefined;

    const result: CellMapping[] = entries.value.map((entry) => {
        const system = props.systems.find(
            (s) => s.id === entry.monitored_system_id,
        );
        const selectedParam = getSelectedParameter(entry);
        const categorySuffix = selectedParam?.category
            ? ` (${selectedParam.category})`
            : '';

        return {
            cell,
            monitored_system_id: entry.monitored_system_id,
            parameter_id: entry.parameter_id,
            date_cell:
                !isSeriesMode.value && dateCell.value.trim()
                    ? dateCell.value.toUpperCase().trim()
                    : undefined,
            time_cell:
                !isSeriesMode.value && timeCell.value.trim()
                    ? timeCell.value.toUpperCase().trim()
                    : undefined,
            fixed_date: resolvedFixedDate,
            fixed_time: resolvedFixedTime,
            multiplier: entry.multiplier,
            description: selectedParam
                ? `${system?.name ?? ''} - ${selectedParam.name}${categorySuffix}`
                : undefined,
            row_or_col: rowOrCol,
        };
    });

    emit('save', result);
    emit('update:open', false);
}

function handleRemove() {
    emit('remove', props.cellCoordinate.toUpperCase());
    emit('update:open', false);
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="flex max-h-[90vh] flex-col sm:max-w-[560px]">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2">
                    <span>{{ titleLabel }}</span>
                    <span
                        class="rounded bg-primary/10 px-2 py-0.5 text-base font-bold text-primary tabular-nums"
                    >
                        {{
                            isHorizontal
                                ? `Linha ${targetRow}`
                                : isVertical
                                  ? `Coluna ${targetCol}`
                                  : cellCoordinate
                        }}
                    </span>
                </DialogTitle>
                <DialogDescription>
                    {{ descriptionLabel }}
                </DialogDescription>
            </DialogHeader>

            <div class="grid gap-4 overflow-y-auto py-2 pr-1">
                <!-- Informative Banner for Series Mode -->
                <div
                    v-if="isSeriesMode"
                    class="flex items-center gap-2 rounded-lg border border-sky-500/30 bg-sky-500/10 p-2.5 text-xs text-sky-800 dark:text-sky-200"
                >
                    <span class="text-base">📅</span>
                    <span>
                        {{
                            isHorizontal
                                ? `Série Horizontal: Todos os valores da Linha ${targetRow} serão associados à data correspondente na Linha ${dateRow ?? '2'}.`
                                : `Série Vertical: Todos os valores da Coluna ${targetCol} serão associados à data correspondente na Coluna ${dateColumn ?? 'A'}.`
                        }}
                    </span>
                </div>

                <!-- Parameter Destinations List -->
                <div class="space-y-3">
                    <div
                        v-for="(entry, idx) in entries"
                        :key="entry.key"
                        class="space-y-3 rounded-lg border bg-muted/20 p-3"
                    >
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold text-foreground">
                                {{
                                    entries.length > 1
                                        ? `Parâmetro de Medição #${idx + 1}`
                                        : 'Destino da Medição'
                                }}
                            </span>
                            <Button
                                v-if="entries.length > 1"
                                variant="ghost"
                                size="sm"
                                type="button"
                                class="h-6 px-2 text-xs text-destructive hover:bg-destructive/10 hover:text-destructive"
                                @click="removeEntry(idx)"
                            >
                                <Trash2 class="mr-1 h-3 w-3" />
                                Remover
                            </Button>
                        </div>

                        <!-- Sistema -->
                        <div class="grid gap-1.5">
                            <Label :for="`system-select-${entry.key}`"
                                >Sistema Monitorado</Label
                            >
                            <select
                                :id="`system-select-${entry.key}`"
                                v-model="entry.monitored_system_id"
                                class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-sm transition-colors focus-visible:ring-1 focus-visible:ring-ring focus-visible:outline-none"
                                @change="onEntrySystemChange(entry)"
                            >
                                <option
                                    v-for="system in systems"
                                    :key="system.id"
                                    :value="system.id"
                                >
                                    {{ system.name }}
                                </option>
                            </select>
                        </div>

                        <!-- Parâmetro -->
                        <div class="grid gap-1.5">
                            <div class="flex items-center justify-between">
                                <Label :for="`parameter-select-${entry.key}`"
                                    >Parâmetro de Medição</Label
                                >
                                <ParameterCategoryBadge
                                    v-if="getSelectedParameter(entry)?.category"
                                    :category="
                                        getSelectedParameter(entry)!.category!
                                    "
                                />
                            </div>
                            <select
                                :id="`parameter-select-${entry.key}`"
                                v-model="entry.parameter_id"
                                class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-sm transition-colors focus-visible:ring-1 focus-visible:ring-ring focus-visible:outline-none"
                                @change="validationError = null"
                            >
                                <option
                                    v-for="param in getSystemParameters(
                                        entry.monitored_system_id,
                                    )"
                                    :key="param.id"
                                    :value="param.id"
                                >
                                    {{ formatParameterOptionLabel(param) }}
                                </option>
                            </select>
                        </div>

                        <!-- Multiplicador / Fator de Escala -->
                        <div class="grid gap-1.5 border-t pt-2">
                            <div class="flex items-center justify-between">
                                <Label class="text-xs"
                                    >Fator Multiplicador</Label
                                >
                                <span
                                    class="text-xs font-bold text-primary tabular-nums"
                                >
                                    x{{ entry.multiplier }}
                                </span>
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    v-for="preset in multiplierPresets"
                                    :key="preset.label"
                                    type="button"
                                    :class="[
                                        'rounded border px-2 py-0.5 text-[11px] font-medium transition-colors',
                                        entry.multiplier === preset.value
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'border-border bg-background text-muted-foreground hover:bg-muted',
                                    ]"
                                    @click="
                                        applyMultiplierPreset(
                                            entry,
                                            preset.value,
                                        )
                                    "
                                >
                                    {{ preset.label }}
                                </button>
                            </div>
                            <div class="flex items-center gap-2 pt-0.5">
                                <span class="text-xs text-muted-foreground"
                                    >Personalizado:</span
                                >
                                <Input
                                    v-model="entry.customMultiplier"
                                    class="h-7 w-28 text-xs tabular-nums"
                                    placeholder="ex: 0.05"
                                    @input="onCustomMultiplierChange(entry)"
                                />
                            </div>
                        </div>
                    </div>

                    <Button
                        variant="outline"
                        size="sm"
                        type="button"
                        class="w-full border-dashed text-xs"
                        @click="addEntry"
                    >
                        <Plus class="mr-1.5 h-3.5 w-3.5" />
                        Adicionar outro parâmetro para esta mesma variável
                    </Button>
                </div>

                <!-- Referências de Data e Hora (Apenas no modo Células Fixas) -->
                <div
                    v-if="!isSeriesMode"
                    class="grid grid-cols-2 gap-3 border-t pt-3"
                >
                    <div class="grid gap-1.5">
                        <Label for="date-cell" class="text-xs"
                            >Célula de Data (opcional)</Label
                        >
                        <Input
                            id="date-cell"
                            v-model="dateCell"
                            class="h-8 text-xs uppercase tabular-nums"
                            placeholder="ex: A7 ou B6"
                        />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="time-cell" class="text-xs"
                            >Célula de Hora (opcional)</Label
                        >
                        <Input
                            id="time-cell"
                            v-model="timeCell"
                            class="h-8 text-xs uppercase tabular-nums"
                            placeholder="ex: C7"
                        />
                    </div>
                </div>

                <!-- Valor Fixo de Data / Hora por Célula -->
                <div class="space-y-2.5 rounded-lg border bg-muted/20 p-3">
                    <div class="flex items-center justify-between gap-2">
                        <Label
                            class="flex items-center gap-1.5 text-xs font-semibold"
                        >
                            <Clock class="h-3.5 w-3.5 text-primary" />
                            <span>Definir Data / Hora Fixa (opcional)</span>
                        </Label>
                        <span
                            v-if="fixedMode === 'none' && defaultFixedTime"
                            class="rounded bg-primary/10 px-1.5 py-0.5 text-[10px] font-semibold text-primary tabular-nums"
                        >
                            Herdando da aba: {{ defaultFixedTime }}
                        </span>
                    </div>

                    <div class="grid grid-cols-2 gap-1.5 sm:grid-cols-4">
                        <button
                            v-for="opt in fixedModeOptions"
                            :key="opt.value"
                            type="button"
                            :class="[
                                'rounded-md border px-2 py-1.5 text-[11px] font-medium transition-colors',
                                fixedMode === opt.value
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-border bg-background text-muted-foreground hover:bg-muted',
                            ]"
                            @click="
                                fixedMode = opt.value;
                                validationError = null;
                            "
                        >
                            {{ opt.label }}
                        </button>
                    </div>

                    <div
                        v-if="fixedMode !== 'none'"
                        class="grid gap-3 pt-1"
                        :class="
                            fixedMode === 'datetime'
                                ? 'grid-cols-2'
                                : 'grid-cols-1'
                        "
                    >
                        <div
                            v-if="
                                fixedMode === 'date' || fixedMode === 'datetime'
                            "
                            class="grid gap-1"
                        >
                            <Label
                                for="fixed-date-input"
                                class="flex items-center gap-1 text-xs text-muted-foreground"
                            >
                                <Calendar class="h-3 w-3" />
                                Data Fixa
                            </Label>
                            <Input
                                id="fixed-date-input"
                                v-model="fixedDate"
                                type="date"
                                class="h-8 text-xs tabular-nums"
                            />
                        </div>

                        <div
                            v-if="
                                fixedMode === 'time' || fixedMode === 'datetime'
                            "
                            class="grid gap-1"
                        >
                            <Label
                                for="fixed-time-input"
                                class="flex items-center gap-1 text-xs text-muted-foreground"
                            >
                                <Clock class="h-3 w-3" />
                                Hora Fixa
                            </Label>
                            <Input
                                id="fixed-time-input"
                                v-model="fixedTime"
                                type="time"
                                class="h-8 text-xs tabular-nums"
                            />
                        </div>
                    </div>

                    <p class="text-[11px] text-muted-foreground">
                        Quando definido, este valor substitui a data e/ou hora
                        lida da planilha para esta variável.
                    </p>
                </div>

                <div
                    v-if="validationError"
                    class="rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-xs font-medium text-destructive"
                >
                    {{ validationError }}
                </div>
            </div>

            <DialogFooter class="flex pt-2 sm:justify-between">
                <div>
                    <Button
                        v-if="hasExistingMappings"
                        variant="destructive"
                        size="sm"
                        type="button"
                        @click="handleRemove"
                    >
                        Remover Mapeamento
                    </Button>
                </div>
                <div class="flex gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        type="button"
                        @click="emit('update:open', false)"
                    >
                        Cancelar
                    </Button>
                    <Button size="sm" type="button" @click="handleSave">
                        Salvar Mapeamento
                    </Button>
                </div>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
