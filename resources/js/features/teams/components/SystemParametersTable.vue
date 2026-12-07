<script setup lang="ts">
import {
    AlertTriangle,
    ChevronDown,
    GripVertical,
    Plus,
    Trash2,
} from '@lucide/vue';
import { nextTick, ref } from 'vue';
import type {
    ParameterFormItem,
    SystemFormItem,
} from '@/features/teams/types/systems';
import ParameterCategoryBadge from '@/shared/components/ParameterCategoryBadge.vue';
import { Badge } from '@/shared/components/ui/badge';
import { Button } from '@/shared/components/ui/button';
import { Label } from '@/shared/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/shared/components/ui/select';
import type {
    ParameterCategory,
    ParameterCategoryOption,
} from '@/shared/types';

const NONE_CATEGORY_VALUE = '__none__';

type DropPosition = 'before' | 'after';

const DROP_BEFORE_CLASS =
    'border-t-2! border-t-primary! bg-primary/5 [border-top-style:dashed]!';
const DROP_AFTER_CLASS =
    'border-b-2! border-b-primary! bg-primary/5 [border-bottom-style:dashed]!';

const props = defineProps<{
    system: SystemFormItem;
    parameterCategories: ParameterCategoryOption[];
    expandedAlerts: string[];
}>();

const emit = defineEmits<{
    toggleAlerts: [paramKey: string];
    addParameter: [];
    removeDraftParameter: [paramIndex: number];
}>();

const tableContainerRef = ref<HTMLElement | null>(null);

const resolveDropPosition = (
    e: DragEvent,
    fromIndex: number,
    overIndex: number,
): DropPosition => {
    const rect = (e.currentTarget as HTMLElement).getBoundingClientRect();
    const pos: DropPosition =
        e.clientY < rect.top + rect.height / 2 ? 'before' : 'after';

    if (fromIndex === overIndex - 1 && pos === 'before') {
        return 'after';
    }

    return fromIndex === overIndex + 1 && pos === 'after' ? 'before' : pos;
};

const reorderParameters = (
    parameters: ParameterFormItem[],
    fromIndex: number,
    overIndex: number,
    position: DropPosition,
) => {
    const targetIndex = position === 'before' ? overIndex : overIndex + 1;
    const insertIndex = fromIndex < targetIndex ? targetIndex - 1 : targetIndex;

    if (insertIndex !== fromIndex) {
        const [moved] = parameters.splice(fromIndex, 1);
        parameters.splice(insertIndex, 0, moved);
        parameters.forEach((item, i) => (item.sort_order = i + 1));
    }
};

const isChildDragTarget = (e: DragEvent): boolean => {
    const current = e.currentTarget as HTMLElement | null;
    const related = e.relatedTarget as Node | null;

    return Boolean(current && related && current.contains(related));
};

const dragAllowed = ref(false);
const dragParamIndex = ref<number | null>(null);
const draggedOverParamIndex = ref<number | null>(null);
const draggedOverParamPosition = ref<DropPosition | null>(null);

const onParamDragStart = (e: DragEvent, index: number) => {
    dragParamIndex.value = index;

    if (e.dataTransfer) {
        e.dataTransfer.effectAllowed = 'move';
    }
};

const onParamDragOver = (e: DragEvent, index: number) => {
    if (dragParamIndex.value === null || dragParamIndex.value === index) {
        return;
    }

    e.preventDefault();
    e.stopPropagation();

    if (e.dataTransfer) {
        e.dataTransfer.dropEffect = 'move';
    }

    draggedOverParamIndex.value = index;
    draggedOverParamPosition.value = resolveDropPosition(
        e,
        dragParamIndex.value,
        index,
    );
};

const onParamDragLeave = (e: DragEvent) => {
    if (!isChildDragTarget(e)) {
        draggedOverParamIndex.value = null;
        draggedOverParamPosition.value = null;
    }
};

const onParamDragEnd = () => {
    dragAllowed.value = false;
    dragParamIndex.value = null;
    draggedOverParamIndex.value = null;
    draggedOverParamPosition.value = null;
};

const onParamDrop = (index: number) => {
    const fromIndex = dragParamIndex.value;
    const position = draggedOverParamPosition.value;
    onParamDragEnd();

    if (fromIndex !== null && fromIndex !== index && position) {
        reorderParameters(props.system.parameters, fromIndex, index, position);
    }
};

const isParamDropTarget = (paramIndex: number, pos: DropPosition) =>
    draggedOverParamIndex.value === paramIndex &&
    draggedOverParamPosition.value === pos;

const paramRowClass = (paramKey: string, paramIndex: number) => [
    dragParamIndex.value === paramIndex ? 'opacity-40' : '',
    isParamDropTarget(paramIndex, 'before') ? DROP_BEFORE_CLASS : '',
    isParamDropTarget(paramIndex, 'after') &&
    !props.expandedAlerts.includes(paramKey)
        ? DROP_AFTER_CLASS
        : '',
];

const handleAddParameter = async () => {
    emit('addParameter');
    await nextTick();
    const lastParam =
        props.system.parameters[props.system.parameters.length - 1];

    if (!lastParam || !tableContainerRef.value) {
        return;
    }

    const input = tableContainerRef.value.querySelector<HTMLInputElement>(
        `[data-param-name-input="${lastParam.clientKey}"]`,
    );
    input?.focus();
    input?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
};
</script>

<template>
    <div ref="tableContainerRef" class="border-t border-border bg-background">
        <div v-if="system.parameters.length > 0" class="overflow-x-auto">
            <table class="w-full border-collapse text-left">
                <thead>
                    <tr
                        class="border-b border-border bg-muted/10 text-xs font-semibold text-muted-foreground"
                    >
                        <th class="w-[34px] px-1.5 py-2"></th>
                        <th class="w-[52px] px-2 py-2 text-center">Ativo</th>
                        <th class="w-[175px] min-w-[150px] px-2 py-2">
                            Nome do Parâmetro
                        </th>
                        <th class="w-[112px] px-2 py-2">Categoria</th>
                        <th class="w-[115px] px-2 py-2">Tag</th>
                        <th class="w-[84px] px-2 py-2">Unidade</th>
                        <th class="w-[68px] px-1.5 py-2 text-center">
                            Decimais
                        </th>
                        <th class="w-[72px] px-1.5 py-2 text-center">
                            EWMA - λ
                        </th>
                        <th class="w-[78px] px-1.5 py-2 text-center">
                            EWMA - Nível
                        </th>
                        <th class="w-[110px] px-2 py-2 text-center">Limites</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border/60">
                    <template
                        v-for="(parameter, paramIndex) in system.parameters"
                        :key="parameter.clientKey"
                    >
                        <tr
                            :draggable="dragAllowed"
                            @dragstart="onParamDragStart($event, paramIndex)"
                            @dragover="onParamDragOver($event, paramIndex)"
                            @dragleave="onParamDragLeave"
                            @drop="onParamDrop(paramIndex)"
                            @dragend="onParamDragEnd"
                            class="group transition-colors hover:bg-muted/10"
                            :class="
                                paramRowClass(parameter.clientKey, paramIndex)
                            "
                        >
                            <!-- Drag Handle -->
                            <td class="px-1.5 py-1.5 text-center align-middle">
                                <div
                                    class="mx-auto flex size-6 cursor-grab items-center justify-center rounded-md border bg-background text-muted-foreground hover:text-foreground active:cursor-grabbing"
                                    @mousedown="dragAllowed = true"
                                    @mouseleave="dragAllowed = false"
                                >
                                    <GripVertical class="size-3.5" />
                                </div>
                            </td>

                            <!-- Active Status -->
                            <td class="px-2 py-1.5 text-center align-middle">
                                <div class="flex items-center justify-center">
                                    <button
                                        type="button"
                                        role="switch"
                                        :aria-checked="parameter.is_active"
                                        class="relative inline-flex h-5 w-9 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:ring-2 focus:ring-ring focus:ring-offset-2 focus:outline-none"
                                        :class="
                                            parameter.is_active
                                                ? 'bg-primary'
                                                : 'bg-muted'
                                        "
                                        @click="
                                            parameter.is_active =
                                                !parameter.is_active
                                        "
                                    >
                                        <span
                                            aria-hidden="true"
                                            class="pointer-events-none inline-block h-4 w-4 transform rounded-full bg-background shadow-lg ring-0 transition duration-200 ease-in-out"
                                            :class="
                                                parameter.is_active
                                                    ? 'translate-x-4'
                                                    : 'translate-x-0'
                                            "
                                        />
                                    </button>
                                </div>
                            </td>

                            <!-- Name -->
                            <td class="px-2 py-1.5 align-middle">
                                <div class="flex items-center gap-1.5">
                                    <input
                                        v-model="parameter.name"
                                        :data-param-name-input="
                                            parameter.clientKey
                                        "
                                        type="text"
                                        class="w-full rounded border-none bg-transparent px-1.5 py-1 text-xs transition-all hover:bg-muted/50 focus:bg-background focus:ring-1 focus:ring-ring focus:outline-none sm:text-sm"
                                        placeholder="Nome do parâmetro"
                                        required
                                    />
                                    <Badge
                                        v-if="parameter.id === null"
                                        variant="secondary"
                                        class="shrink-0 text-[10px]"
                                    >
                                        Novo
                                    </Badge>
                                </div>
                            </td>

                            <!-- Category -->
                            <td class="px-2 py-1.5 align-middle">
                                <Select
                                    :model-value="
                                        parameter.category ??
                                        NONE_CATEGORY_VALUE
                                    "
                                    @update:model-value="
                                        (val) =>
                                            (parameter.category =
                                                !val ||
                                                val === NONE_CATEGORY_VALUE
                                                    ? null
                                                    : (val as ParameterCategory))
                                    "
                                >
                                    <SelectTrigger
                                        size="sm"
                                        :aria-label="
                                            'Categoria de ' + parameter.name
                                        "
                                        class="h-7 w-[104px] px-2 text-xs"
                                    >
                                        <SelectValue placeholder="Nenhum">
                                            <ParameterCategoryBadge
                                                v-if="parameter.category"
                                                :category="parameter.category"
                                            />
                                            <span
                                                v-else
                                                class="text-xs text-muted-foreground"
                                            >
                                                Nenhum
                                            </span>
                                        </SelectValue>
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            :value="NONE_CATEGORY_VALUE"
                                        >
                                            <span class="text-muted-foreground">
                                                Nenhum
                                            </span>
                                        </SelectItem>
                                        <SelectItem
                                            v-for="cat in parameterCategories"
                                            :key="cat.value"
                                            :value="cat.value"
                                        >
                                            <div
                                                class="flex items-center gap-2"
                                            >
                                                <ParameterCategoryBadge
                                                    :category="cat.value"
                                                />
                                                <span
                                                    class="text-xs text-muted-foreground"
                                                >
                                                    {{ cat.label }}
                                                </span>
                                            </div>
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </td>

                            <!-- Tag -->
                            <td class="px-2 py-1.5 align-middle">
                                <input
                                    v-model="parameter.tag"
                                    type="text"
                                    class="w-full rounded border-none bg-transparent px-1.5 py-1 text-xs transition-all hover:bg-muted/50 focus:bg-background focus:ring-1 focus:ring-ring focus:outline-none sm:text-sm"
                                    placeholder="Tag"
                                />
                            </td>

                            <!-- Unit -->
                            <td class="px-2 py-1.5 align-middle">
                                <input
                                    v-model="parameter.unit"
                                    type="text"
                                    class="w-full rounded border-none bg-transparent px-1.5 py-1 text-xs transition-all hover:bg-muted/50 focus:bg-background focus:ring-1 focus:ring-ring focus:outline-none sm:text-sm"
                                    placeholder="Ex: °C"
                                />
                            </td>

                            <!-- Decimals -->
                            <td class="px-1.5 py-1.5 text-center align-middle">
                                <input
                                    v-model.number="parameter.decimals"
                                    type="number"
                                    min="0"
                                    max="10"
                                    class="mx-auto h-7 w-12 rounded border border-input bg-transparent px-1 py-0.5 text-center text-xs transition-all focus:bg-background focus:ring-1 focus:ring-ring"
                                />
                            </td>

                            <td class="px-1.5 py-1.5 text-center">
                                <input
                                    v-model.number="parameter.ewma_lambda"
                                    type="number"
                                    min="0.001"
                                    max="1"
                                    step="any"
                                    required
                                    :aria-label="
                                        'EWMA - λ de ' + parameter.name
                                    "
                                    class="h-7 w-14 rounded border border-input bg-transparent px-1 text-center text-xs"
                                />
                            </td>

                            <td class="px-1.5 py-1.5 text-center">
                                <input
                                    v-model.number="parameter.ewma_level"
                                    type="number"
                                    min="0.001"
                                    max="100"
                                    step="any"
                                    required
                                    :aria-label="
                                        'EWMA - Nível de ' + parameter.name
                                    "
                                    class="h-7 w-14 rounded border border-input bg-transparent px-1 text-center text-xs"
                                />
                            </td>

                            <!-- Alerts Toggle & Draft Remove -->
                            <td class="px-2 py-1.5 text-center align-middle">
                                <div
                                    class="flex items-center justify-center gap-1"
                                >
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        class="h-7 px-2 text-xs"
                                        :class="{
                                            'border-primary/40 bg-primary/10 text-primary hover:bg-primary/20':
                                                expandedAlerts.includes(
                                                    parameter.clientKey,
                                                ),
                                        }"
                                        @click="
                                            emit(
                                                'toggleAlerts',
                                                parameter.clientKey,
                                            )
                                        "
                                    >
                                        <span>Limites</span>
                                        <ChevronDown
                                            class="ml-1 size-3.5 transition-transform duration-200"
                                            :class="{
                                                'rotate-180':
                                                    expandedAlerts.includes(
                                                        parameter.clientKey,
                                                    ),
                                            }"
                                        />
                                    </Button>

                                    <Button
                                        v-if="parameter.id === null"
                                        type="button"
                                        variant="ghost"
                                        size="icon-sm"
                                        class="size-7 text-muted-foreground hover:text-destructive"
                                        title="Remover parâmetro não salvo"
                                        aria-label="Remover parâmetro não salvo"
                                        @click="
                                            emit(
                                                'removeDraftParameter',
                                                paramIndex,
                                            )
                                        "
                                    >
                                        <Trash2 class="size-3.5" />
                                    </Button>
                                </div>
                            </td>
                        </tr>

                        <!-- Collapsible Alerts/Limits Row -->
                        <tr
                            v-show="
                                expandedAlerts.includes(parameter.clientKey)
                            "
                            @dragover="onParamDragOver($event, paramIndex)"
                            @dragleave="onParamDragLeave"
                            @drop="onParamDrop(paramIndex)"
                            :class="{
                                [DROP_AFTER_CLASS]:
                                    isParamDropTarget(paramIndex, 'after') &&
                                    expandedAlerts.includes(
                                        parameter.clientKey,
                                    ),
                            }"
                        >
                            <td
                                colspan="10"
                                class="border-b border-border/80 bg-muted/15 px-6 py-4"
                            >
                                <div
                                    class="grid grid-cols-1 gap-4 sm:grid-cols-2 md:grid-cols-4"
                                >
                                    <div
                                        v-for="level in [1, 2, 3, 4]"
                                        :key="level"
                                        class="space-y-3 rounded-lg border border-border/60 bg-background p-3"
                                    >
                                        <div
                                            class="flex items-center gap-1.5 text-xs font-semibold text-foreground/80"
                                        >
                                            <AlertTriangle
                                                class="size-3.5 text-amber-500"
                                            />
                                            Nível de Alerta {{ level }}
                                        </div>
                                        <div class="grid grid-cols-2 gap-2">
                                            <div class="space-y-1">
                                                <Label
                                                    :for="`param-${parameter.clientKey}-l${level}-min`"
                                                    class="text-[10px] font-semibold text-muted-foreground uppercase"
                                                >
                                                    Mínimo
                                                </Label>
                                                <input
                                                    :id="`param-${parameter.clientKey}-l${level}-min`"
                                                    v-model.number="
                                                        parameter[
                                                            `alert_${level}_min` as keyof ParameterFormItem
                                                        ]
                                                    "
                                                    type="number"
                                                    step="any"
                                                    class="h-8 w-full rounded border border-input bg-transparent px-2 py-1 text-xs transition-all focus:bg-background focus:ring-1 focus:ring-ring"
                                                    placeholder="Nenhum"
                                                />
                                            </div>
                                            <div class="space-y-1">
                                                <Label
                                                    :for="`param-${parameter.clientKey}-l${level}-max`"
                                                    class="text-[10px] font-semibold text-muted-foreground uppercase"
                                                >
                                                    Máximo
                                                </Label>
                                                <input
                                                    :id="`param-${parameter.clientKey}-l${level}-max`"
                                                    v-model.number="
                                                        parameter[
                                                            `alert_${level}_max` as keyof ParameterFormItem
                                                        ]
                                                    "
                                                    type="number"
                                                    step="any"
                                                    class="h-8 w-full rounded border border-input bg-transparent px-2 py-1 text-xs transition-all focus:bg-background focus:ring-1 focus:ring-ring"
                                                    placeholder="Nenhum"
                                                />
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <!-- Empty state inside accordion -->
        <div
            v-else
            class="flex flex-col items-center justify-center gap-3 p-8 text-center text-sm text-muted-foreground"
        >
            <p>Nenhum parâmetro cadastrado para este sistema.</p>
            <Button
                type="button"
                variant="outline"
                size="sm"
                data-test="add-parameter-empty"
                @click="handleAddParameter"
            >
                <Plus class="size-4" />
                Novo Parâmetro
            </Button>
        </div>

        <!-- Footer action bar when parameters exist -->
        <div
            v-if="system.parameters.length > 0"
            class="flex items-center justify-end border-t border-border/60 bg-muted/10 px-4 py-2.5 md:px-6"
        >
            <Button
                type="button"
                variant="outline"
                size="sm"
                data-test="add-parameter"
                @click="handleAddParameter"
            >
                <Plus class="size-4" />
                Novo Parâmetro
            </Button>
        </div>
    </div>
</template>
