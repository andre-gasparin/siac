<script setup lang="ts">
import {
    AlertTriangle,
    Check,
    CheckSquare,
    ChevronsUpDown,
    Layers,
    Loader2,
    Play,
    Save,
    Search,
    Square,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import TargetParameterPickerDialog from '@/features/legacy-imports/components/TargetParameterPickerDialog.vue';
import type {
    LegacyParameterMappingItem,
    MatchSource,
    TargetParameterOption,
} from '@/features/legacy-imports/types';
import { Badge } from '@/shared/components/ui/badge';
import { Button } from '@/shared/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/shared/components/ui/card';
import { Input } from '@/shared/components/ui/input';

const SECTIONS_PER_FRAME = 2;

const props = defineProps<{
    items: LegacyParameterMappingItem[];
    targetParameters: TargetParameterOption[];
    saving: boolean;
    disabled: boolean;
    canStartMigration: boolean;
}>();

const emit = defineEmits<{
    (
        e: 'update:mapping',
        payload: { legacyParameterId: string; parameterId: number | null },
    ): void;
    (
        e: 'toggle:item',
        payload: { legacyParameterId: string; enabled: boolean },
    ): void;
    (
        e: 'toggle:system',
        payload: { systemKey: string; enabled: boolean },
    ): void;
    (e: 'enable-all'): void;
    (e: 'disable-all'): void;
    (e: 'save'): void;
    (e: 'start-migration'): void;
}>();

type FilterTab = 'all' | 'active' | 'disabled' | 'unmapped';

const search = ref('');
const activeFilter = ref<FilterTab>('all');

const pickerOpen = ref(false);
const pickerLegacyId = ref<string | null>(null);

const renderedSectionCount = ref(0);
let rafHandle: number | null = null;

const targetById = computed(() => {
    const map = new Map<number, TargetParameterOption>();

    for (const parameter of props.targetParameters) {
        map.set(parameter.id, parameter);
    }

    return map;
});

const pickerLegacyItem = computed<LegacyParameterMappingItem | null>(() => {
    if (!pickerLegacyId.value) {
        return null;
    }

    return (
        props.items.find(
            (item) => item.legacy_parameter_id === pickerLegacyId.value,
        ) ?? null
    );
});

const duplicateTargetIds = computed(() => {
    const counts = new Map<number, number>();

    for (const item of props.items) {
        if (item.parameter_id !== null && item.is_enabled) {
            counts.set(
                item.parameter_id,
                (counts.get(item.parameter_id) ?? 0) + 1,
            );
        }
    }

    const duplicates = new Set<number>();

    for (const [id, count] of counts.entries()) {
        if (count > 1) {
            duplicates.add(id);
        }
    }

    return duplicates;
});

const counts = computed(() => {
    let active = 0;
    let disabledMapped = 0;
    let unmapped = 0;
    let saved = 0;
    let autoMatched = 0;

    for (const item of props.items) {
        if (item.parameter_id === null) {
            unmapped++;
        } else if (item.is_enabled) {
            active++;
        } else {
            disabledMapped++;
        }

        if (
            item.match_source === 'saved' ||
            item.match_source === 'saved_ignored'
        ) {
            saved++;
        } else if (
            item.match_source === 'auto_tag' ||
            item.match_source === 'auto_name' ||
            item.match_source === 'auto_unique_tag'
        ) {
            autoMatched++;
        }
    }

    return {
        total: props.items.length,
        active,
        disabledMapped,
        unmapped,
        saved,
        autoMatched,
    };
});

const filteredItems = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.items.filter((item) => {
        if (
            activeFilter.value === 'active' &&
            !(item.parameter_id !== null && item.is_enabled)
        ) {
            return false;
        }

        if (
            activeFilter.value === 'disabled' &&
            !(item.parameter_id !== null && !item.is_enabled)
        ) {
            return false;
        }

        if (activeFilter.value === 'unmapped' && item.parameter_id !== null) {
            return false;
        }

        if (term === '') {
            return true;
        }

        return (
            item.legacy_parameter_name.toLowerCase().includes(term) ||
            item.legacy_system_name.toLowerCase().includes(term) ||
            item.display_system_name.toLowerCase().includes(term) ||
            (item.legacy_tag ?? '').toLowerCase().includes(term) ||
            (item.legacy_unit ?? '').toLowerCase().includes(term)
        );
    });
});

interface SystemSection {
    key: string;
    systemName: string;
    activeCount: number;
    mappedCount: number;
    totalCount: number;
    checkState: 'checked' | 'unchecked' | 'indeterminate';
    items: LegacyParameterMappingItem[];
}

const groupedFilteredSections = computed<SystemSection[]>(() => {
    const groups = new Map<string, SystemSection>();

    for (const item of filteredItems.value) {
        const key = `${item.display_system_order}::${item.display_system_name}`;
        let section = groups.get(key);

        if (!section) {
            section = {
                key,
                systemName: item.display_system_name,
                activeCount: 0,
                mappedCount: 0,
                totalCount: 0,
                checkState: 'unchecked',
                items: [],
            };
            groups.set(key, section);
        }

        section.items.push(item);
        section.totalCount++;

        if (item.parameter_id !== null) {
            section.mappedCount++;

            if (item.is_enabled) {
                section.activeCount++;
            }
        }
    }

    for (const section of groups.values()) {
        if (section.mappedCount === 0 || section.activeCount === 0) {
            section.checkState = 'unchecked';
        } else if (section.activeCount === section.mappedCount) {
            section.checkState = 'checked';
        } else {
            section.checkState = 'indeterminate';
        }
    }

    return Array.from(groups.values());
});

function cancelScheduledRender(): void {
    if (rafHandle !== null) {
        cancelAnimationFrame(rafHandle);
        rafHandle = null;
    }
}

function scheduleProgressiveRender(): void {
    cancelScheduledRender();

    const total = groupedFilteredSections.value.length;

    if (total === 0) {
        renderedSectionCount.value = 0;

        return;
    }

    renderedSectionCount.value = Math.min(SECTIONS_PER_FRAME, total);

    const step = (): void => {
        const currentTotal = groupedFilteredSections.value.length;

        if (renderedSectionCount.value >= currentTotal) {
            rafHandle = null;

            return;
        }

        renderedSectionCount.value = Math.min(
            currentTotal,
            renderedSectionCount.value + SECTIONS_PER_FRAME,
        );

        if (renderedSectionCount.value < currentTotal) {
            rafHandle = requestAnimationFrame(step);
        } else {
            rafHandle = null;
        }
    };

    if (renderedSectionCount.value < total) {
        rafHandle = requestAnimationFrame(step);
    }
}

watch(
    [() => props.items.length, search, activeFilter],
    () => {
        scheduleProgressiveRender();
    },
    { immediate: true },
);

onBeforeUnmount(() => {
    cancelScheduledRender();
});

const visibleSections = computed(() =>
    groupedFilteredSections.value.slice(0, renderedSectionCount.value),
);

const remainingSectionsCount = computed(() =>
    Math.max(
        0,
        groupedFilteredSections.value.length - renderedSectionCount.value,
    ),
);

function targetLabel(parameterId: number | null): string {
    if (parameterId === null) {
        return '— Ignorar este parâmetro —';
    }

    const param = targetById.value.get(parameterId);

    if (!param) {
        return `Parâmetro #${parameterId}`;
    }

    const unit = param.unit ? ` (${param.unit})` : '';
    const tag = param.tag ? ` [${param.tag}]` : '';
    const inactive = !param.is_active ? ' — inativo' : '';

    return `${param.monitored_system_name} — ${param.name}${unit}${tag}${inactive}`;
}

function matchSourceLabel(source: MatchSource): string {
    switch (source) {
        case 'saved':
            return 'Salvo';
        case 'saved_ignored':
            return 'Ignorado (salvo)';
        case 'auto_tag':
            return 'Auto (Tag)';
        case 'auto_name':
            return 'Auto (Nome)';
        case 'auto_unique_tag':
            return 'Auto (Tag única)';
        case 'manual':
            return 'Editado';
        default:
            return 'Não mapeado';
    }
}

function matchSourceVariant(
    source: MatchSource,
): 'default' | 'secondary' | 'destructive' | 'outline' {
    switch (source) {
        case 'saved':
        case 'manual':
            return 'default';
        case 'auto_tag':
        case 'auto_name':
        case 'auto_unique_tag':
            return 'secondary';
        case 'saved_ignored':
            return 'outline';
        default:
            return 'destructive';
    }
}

function openPicker(legacyParameterId: string): void {
    if (props.disabled) {
        return;
    }

    pickerLegacyId.value = legacyParameterId;
    pickerOpen.value = true;
}

function handlePickerSelect(parameterId: number | null): void {
    if (!pickerLegacyId.value) {
        return;
    }

    emit('update:mapping', {
        legacyParameterId: pickerLegacyId.value,
        parameterId,
    });
}

function onToggleSystem(section: SystemSection): void {
    const shouldEnable = section.checkState !== 'checked';

    emit('toggle:system', {
        systemKey: section.key,
        enabled: shouldEnable,
    });
}

function onRowCheckboxChange(legacyParameterId: string, event: Event): void {
    const input = event.target as HTMLInputElement;

    emit('toggle:item', {
        legacyParameterId,
        enabled: input.checked,
    });
}
</script>

<template>
    <div>
        <Card>
            <CardHeader class="gap-3">
                <div
                    class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"
                >
                    <div>
                        <CardTitle class="text-base">
                            2. Mapeamento de Parâmetros
                        </CardTitle>
                        <CardDescription>
                            Agrupado por sistema na ordem do sIAc atual. Clique
                            em qualquer destino para alterar ou use os
                            checkboxes para habilitar/desabilitar sistemas e
                            parâmetros.
                        </CardDescription>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="disabled || saving"
                            @click="emit('enable-all')"
                        >
                            <CheckSquare class="mr-1.5 size-4" />
                            Habilitar todos
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="disabled || saving"
                            @click="emit('disable-all')"
                        >
                            <Square class="mr-1.5 size-4" />
                            Desabilitar todos
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="disabled || saving"
                            @click="emit('save')"
                        >
                            <Save class="mr-1.5 size-4" />
                            {{ saving ? 'Salvando...' : 'Salvar mapeamento' }}
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            :disabled="
                                disabled ||
                                saving ||
                                !canStartMigration ||
                                counts.active === 0
                            "
                            @click="emit('start-migration')"
                        >
                            <Play class="mr-1.5 size-4" />
                            Iniciar migração ({{ counts.active }})
                        </Button>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <Badge variant="outline">
                        Sistemas: {{ groupedFilteredSections.length }}
                    </Badge>
                    <Badge variant="outline">Total: {{ counts.total }}</Badge>
                    <Badge variant="default">
                        <Check class="size-3" />
                        Ativos para migrar: {{ counts.active }}
                    </Badge>
                    <Badge v-if="counts.disabledMapped > 0" variant="outline">
                        Desabilitados: {{ counts.disabledMapped }}
                    </Badge>
                    <Badge variant="secondary">
                        Sugeridos: {{ counts.autoMatched }}
                    </Badge>
                    <Badge v-if="counts.saved > 0" variant="outline">
                        Salvos: {{ counts.saved }}
                    </Badge>
                    <Badge
                        :variant="
                            counts.unmapped > 0 ? 'destructive' : 'outline'
                        "
                    >
                        Sem destino: {{ counts.unmapped }}
                    </Badge>
                </div>

                <div
                    v-if="duplicateTargetIds.size > 0"
                    class="flex items-start gap-2 rounded-md border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
                >
                    <AlertTriangle class="mt-0.5 size-4 shrink-0" />
                    <span>
                        Existem {{ duplicateTargetIds.size }} parâmetro(s) do
                        sIAc atual vinculados a mais de um parâmetro ativo do
                        legado. Revise as linhas destacadas em amarelo para
                        evitar sobrescrita indesejada.
                    </span>
                </div>

                <div
                    class="flex flex-col gap-2 pt-1 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="relative w-full sm:max-w-sm">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            v-model="search"
                            type="text"
                            placeholder="Filtrar por sistema, parâmetro ou tag..."
                            class="pl-8"
                            :disabled="disabled"
                        />
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5">
                        <Button
                            type="button"
                            size="sm"
                            :variant="
                                activeFilter === 'all' ? 'default' : 'outline'
                            "
                            @click="activeFilter = 'all'"
                        >
                            Todos ({{ counts.total }})
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            :variant="
                                activeFilter === 'active'
                                    ? 'default'
                                    : 'outline'
                            "
                            @click="activeFilter = 'active'"
                        >
                            Ativos ({{ counts.active }})
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            :variant="
                                activeFilter === 'disabled'
                                    ? 'default'
                                    : 'outline'
                            "
                            @click="activeFilter = 'disabled'"
                        >
                            Desabilitados ({{ counts.disabledMapped }})
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            :variant="
                                activeFilter === 'unmapped'
                                    ? 'default'
                                    : 'outline'
                            "
                            @click="activeFilter = 'unmapped'"
                        >
                            Sem destino ({{ counts.unmapped }})
                        </Button>
                    </div>
                </div>
            </CardHeader>

            <CardContent class="space-y-6">
                <div
                    v-if="remainingSectionsCount > 0"
                    class="flex items-center gap-2.5 rounded-md border bg-muted/40 px-3.5 py-2.5 text-xs text-muted-foreground"
                >
                    <Loader2 class="size-4 animate-spin text-primary" />
                    <span>
                        Carregando sistemas na tela ({{
                            renderedSectionCount
                        }}
                        de {{ groupedFilteredSections.length }})...
                    </span>
                </div>

                <div
                    v-if="groupedFilteredSections.length === 0"
                    class="rounded-md border px-4 py-8 text-center text-sm text-muted-foreground"
                >
                    Nenhum parâmetro encontrado para o filtro informado.
                </div>

                <section
                    v-for="section in visibleSections"
                    :key="section.key"
                    class="overflow-hidden rounded-lg border"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2 border-b bg-muted/60 px-4 py-2.5"
                    >
                        <div class="flex items-center gap-3">
                            <input
                                type="checkbox"
                                class="size-4 cursor-pointer rounded border-input accent-primary disabled:cursor-not-allowed disabled:opacity-50"
                                :checked="section.checkState === 'checked'"
                                :indeterminate="
                                    section.checkState === 'indeterminate'
                                "
                                :disabled="
                                    disabled || section.mappedCount === 0
                                "
                                :aria-label="`Habilitar ou desabilitar sistema ${section.systemName}`"
                                @change="onToggleSystem(section)"
                            />
                            <Layers class="size-4 text-primary" />
                            <h3 class="text-sm font-semibold text-foreground">
                                {{ section.systemName }}
                            </h3>
                        </div>

                        <div class="flex items-center gap-2">
                            <Button
                                v-if="section.mappedCount > 0"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="h-7 px-2 text-xs"
                                :disabled="disabled"
                                @click="onToggleSystem(section)"
                            >
                                {{
                                    section.checkState === 'checked'
                                        ? 'Desabilitar sistema'
                                        : 'Habilitar sistema'
                                }}
                            </Button>
                            <Badge variant="outline" class="text-xs">
                                {{ section.activeCount }} /
                                {{ section.totalCount }} ativo(s)
                            </Badge>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table
                            class="w-full min-w-[780px] table-fixed text-left text-sm"
                        >
                            <colgroup>
                                <col class="w-14" />
                                <col class="w-[38%]" />
                                <col class="w-[16%]" />
                                <col class="w-[46%]" />
                            </colgroup>
                            <thead
                                class="border-b bg-muted/30 text-xs uppercase"
                            >
                                <tr>
                                    <th
                                        class="px-3 py-2 text-center font-medium"
                                    >
                                        Ativo
                                    </th>
                                    <th class="px-4 py-2 font-medium">
                                        Parâmetro (Legado)
                                    </th>
                                    <th class="px-4 py-2 font-medium">
                                        Origem
                                    </th>
                                    <th class="px-4 py-2 font-medium">
                                        Parâmetro no sIAc Atual
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr
                                    v-for="item in section.items"
                                    :key="item.legacy_parameter_id"
                                    :class="[
                                        'transition-colors hover:bg-muted/40',
                                        item.parameter_id === null ||
                                        !item.is_enabled
                                            ? 'opacity-60'
                                            : '',
                                        item.parameter_id !== null &&
                                        item.is_enabled &&
                                        duplicateTargetIds.has(
                                            item.parameter_id,
                                        )
                                            ? 'bg-amber-50/70 dark:bg-amber-950/20'
                                            : '',
                                    ]"
                                >
                                    <td
                                        class="px-3 py-2.5 text-center align-middle"
                                    >
                                        <input
                                            type="checkbox"
                                            class="size-4 cursor-pointer rounded border-input accent-primary disabled:cursor-not-allowed disabled:opacity-50"
                                            :checked="
                                                item.parameter_id !== null &&
                                                item.is_enabled
                                            "
                                            :disabled="
                                                disabled ||
                                                item.parameter_id === null
                                            "
                                            :aria-label="`Habilitar parâmetro ${item.legacy_parameter_name}`"
                                            @change="
                                                onRowCheckboxChange(
                                                    item.legacy_parameter_id,
                                                    $event,
                                                )
                                            "
                                        />
                                    </td>
                                    <td class="px-4 py-2.5 align-middle">
                                        <div
                                            class="flex flex-wrap items-center gap-1.5"
                                        >
                                            <span class="truncate font-medium">
                                                {{ item.legacy_parameter_name }}
                                            </span>
                                            <span
                                                v-if="item.legacy_unit"
                                                class="text-xs text-muted-foreground"
                                            >
                                                ({{ item.legacy_unit }})
                                            </span>
                                            <Badge
                                                v-if="!item.legacy_active"
                                                variant="outline"
                                                class="text-[10px]"
                                            >
                                                Inativo
                                            </Badge>
                                        </div>
                                        <div
                                            v-if="item.legacy_tag"
                                            class="truncate text-xs text-muted-foreground"
                                        >
                                            Tag: {{ item.legacy_tag }}
                                        </div>
                                        <div
                                            v-if="
                                                item.legacy_system_name !==
                                                section.systemName
                                            "
                                            class="truncate text-xs text-muted-foreground"
                                        >
                                            Sistema no legado:
                                            {{ item.legacy_system_name }}
                                        </div>
                                    </td>
                                    <td class="px-4 py-2.5 align-middle">
                                        <Badge
                                            :variant="
                                                matchSourceVariant(
                                                    item.match_source,
                                                )
                                            "
                                        >
                                            {{
                                                matchSourceLabel(
                                                    item.match_source,
                                                )
                                            }}
                                        </Badge>
                                    </td>
                                    <td class="px-4 py-2.5 align-middle">
                                        <button
                                            type="button"
                                            :disabled="disabled"
                                            class="flex h-9 w-full min-w-0 items-center justify-between gap-2 rounded-md border border-input bg-background px-2.5 py-1 text-left text-xs shadow-xs transition-colors hover:bg-accent/50 focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                                            @click="
                                                openPicker(
                                                    item.legacy_parameter_id,
                                                )
                                            "
                                        >
                                            <span
                                                class="truncate"
                                                :class="
                                                    item.parameter_id === null
                                                        ? 'text-muted-foreground'
                                                        : 'text-foreground'
                                                "
                                            >
                                                {{
                                                    targetLabel(
                                                        item.parameter_id,
                                                    )
                                                }}
                                            </span>
                                            <ChevronsUpDown
                                                class="size-3.5 shrink-0 text-muted-foreground"
                                            />
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <div v-if="remainingSectionsCount > 0" class="space-y-3">
                    <div
                        v-for="idx in Math.min(2, remainingSectionsCount)"
                        :key="`skeleton-${idx}`"
                        class="animate-pulse rounded-lg border p-4"
                    >
                        <div class="mb-3 h-4 w-48 rounded bg-muted" />
                        <div class="space-y-2">
                            <div class="h-8 w-full rounded bg-muted/60" />
                            <div class="h-8 w-full rounded bg-muted/60" />
                        </div>
                    </div>
                </div>
            </CardContent>
        </Card>

        <TargetParameterPickerDialog
            v-model:open="pickerOpen"
            :legacy-item="pickerLegacyItem"
            :target-parameters="targetParameters"
            @select="handlePickerSelect"
        />
    </div>
</template>
