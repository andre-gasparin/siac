<script setup lang="ts">
import { Head, router, setLayoutProps, useForm } from '@inertiajs/vue3';
import {
    ChevronDown,
    GripVertical,
    Loader2,
    Plus,
    Save,
    Sliders,
} from '@lucide/vue';
import { nextTick, ref } from 'vue';
import DeleteConfirmTooltip from '@/features/teams/components/DeleteConfirmTooltip.vue';
import SystemParametersTable from '@/features/teams/components/SystemParametersTable.vue';
import {
    DROP_AFTER_CLASS,
    DROP_BEFORE_CLASS,
    useVerticalDragReorder,
} from '@/features/teams/composables/useVerticalDragReorder';
import type {
    ParameterFormItem,
    SystemData,
    SystemFormItem,
} from '@/features/teams/types/systems';
import { edit, index } from '@/routes/teams';
import {
    destroy as destroySystemRoute,
    edit as editSystems,
    update as updateSystems,
} from '@/routes/teams/systems';
import { destroy as destroyParameterRoute } from '@/routes/teams/systems/parameters';
import Heading from '@/shared/components/Heading.vue';
import { Badge } from '@/shared/components/ui/badge';
import { Button } from '@/shared/components/ui/button';
import { Label } from '@/shared/components/ui/label';
import type { ParameterCategoryOption } from '@/shared/types';

type Props = {
    team: {
        id: number;
        name: string;
        slug: string;
    };
    monitoredSystems: SystemData[];
    parameterCategories: ParameterCategoryOption[];
};

const props = defineProps<Props>();

setLayoutProps({
    breadcrumbs: [
        {
            title: 'Unidades',
            href: index(),
        },
        {
            title: props.team.name,
            href: edit(props.team.slug),
        },
        {
            title: 'Sistemas e Parâmetros',
            href: editSystems(props.team.slug),
        },
    ],
});

let draftSequence = 0;

const sanitizeSystems = (systems: SystemData[]): SystemFormItem[] => {
    return systems.map((sys) => ({
        ...sys,
        clientKey:
            sys.id !== null ? `sys-${sys.id}` : `new-sys-${++draftSequence}`,
        is_active: Boolean(sys.is_active),
        parameters: sys.parameters.map((param) => ({
            ...param,
            clientKey:
                param.id !== null
                    ? `param-${param.id}`
                    : `new-param-${++draftSequence}`,
            category: param.category ?? null,
            is_active: Boolean(param.is_active),
            ewma_lambda: param.ewma_lambda ?? 0.2,
            ewma_level: param.ewma_level ?? 3,
        })),
    }));
};

const form = useForm({
    systems: sanitizeSystems(
        JSON.parse(JSON.stringify(props.monitoredSystems)),
    ),
});

const systemsListRef = ref<HTMLElement | null>(null);
const expandedSystems = ref<string[]>([]);
const loadingSystemKey = ref<string | null>(null);
const expandedAlerts = ref<string[]>([]);
const deletingKey = ref<string | null>(null);

const nextSortOrder = (items: { sort_order: number }[]): number => {
    if (items.length === 0) {
        return 1;
    }

    return Math.max(0, ...items.map((item) => item.sort_order)) + 1;
};

const addSystem = async () => {
    const clientKey = `new-sys-${++draftSequence}`;

    form.systems.push({
        id: null,
        clientKey,
        name: '',
        is_active: true,
        sort_order: nextSortOrder(form.systems),
        parameters: [],
    });

    if (!expandedSystems.value.includes(clientKey)) {
        expandedSystems.value.push(clientKey);
    }

    await nextTick();
    const input = systemsListRef.value?.querySelector<HTMLInputElement>(
        `[data-system-name-input="${clientKey}"]`,
    );
    input?.focus();
    input?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
};

const removeSystemFromForm = (systemKey: string) => {
    const targetIndex = form.systems.findIndex(
        (item) => item.clientKey === systemKey,
    );

    if (targetIndex === -1) {
        return;
    }

    const system = form.systems[targetIndex];
    const removedParamKeys = new Set(
        system.parameters.map((param) => param.clientKey),
    );
    expandedSystems.value = expandedSystems.value.filter(
        (key) => key !== system.clientKey,
    );
    expandedAlerts.value = expandedAlerts.value.filter(
        (key) => !removedParamKeys.has(key),
    );
    form.systems.splice(targetIndex, 1);
};

const deleteSystem = (sysIndex: number) => {
    const system = form.systems[sysIndex];

    if (!system || deletingKey.value !== null) {
        return;
    }

    if (system.id === null) {
        removeSystemFromForm(system.clientKey);

        return;
    }

    const systemKey = system.clientKey;
    deletingKey.value = systemKey;

    router.delete(
        destroySystemRoute.url({
            team: props.team.slug,
            system: system.id,
        }),
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                removeSystemFromForm(systemKey);
                form.defaults({
                    systems: sanitizeSystems(
                        JSON.parse(JSON.stringify(props.monitoredSystems)),
                    ),
                });
            },
            onFinish: () => {
                if (deletingKey.value === systemKey) {
                    deletingKey.value = null;
                }
            },
        },
    );
};

const addParameter = (system: SystemFormItem) => {
    const newParameter: ParameterFormItem = {
        id: null,
        clientKey: `new-param-${++draftSequence}`,
        name: '',
        code: null,
        tag: null,
        category: null,
        unit: null,
        decimals: 2,
        sort_order: nextSortOrder(system.parameters),
        is_active: true,
        ewma_lambda: 0.2,
        ewma_level: 3,
        alert_1_min: null,
        alert_1_max: null,
        alert_2_min: null,
        alert_2_max: null,
        alert_3_min: null,
        alert_3_max: null,
        alert_4_min: null,
        alert_4_max: null,
    };

    system.parameters.push(newParameter);
};

const removeParameterFromForm = (systemKey: string, paramKey: string) => {
    const targetSystem = form.systems.find(
        (item) => item.clientKey === systemKey,
    );

    if (!targetSystem) {
        return;
    }

    const targetParamIndex = targetSystem.parameters.findIndex(
        (item) => item.clientKey === paramKey,
    );

    if (targetParamIndex === -1) {
        return;
    }

    expandedAlerts.value = expandedAlerts.value.filter(
        (key) => key !== paramKey,
    );
    targetSystem.parameters.splice(targetParamIndex, 1);
};

const deleteParameter = (system: SystemFormItem, paramIndex: number) => {
    const parameter = system.parameters[paramIndex];

    if (!parameter || deletingKey.value !== null) {
        return;
    }

    if (parameter.id === null || system.id === null) {
        removeParameterFromForm(system.clientKey, parameter.clientKey);

        return;
    }

    const systemKey = system.clientKey;
    const paramKey = parameter.clientKey;
    deletingKey.value = paramKey;

    router.delete(
        destroyParameterRoute.url({
            team: props.team.slug,
            system: system.id,
            parameter: parameter.id,
        }),
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                removeParameterFromForm(systemKey, paramKey);
                form.defaults({
                    systems: sanitizeSystems(
                        JSON.parse(JSON.stringify(props.monitoredSystems)),
                    ),
                });
            },
            onFinish: () => {
                if (deletingKey.value === paramKey) {
                    deletingKey.value = null;
                }
            },
        },
    );
};

const toggleSystem = async (clientKey: string) => {
    if (loadingSystemKey.value === clientKey) {
        return;
    }

    if (expandedSystems.value.includes(clientKey)) {
        expandedSystems.value = expandedSystems.value.filter(
            (key) => key !== clientKey,
        );

        return;
    }

    loadingSystemKey.value = clientKey;
    await nextTick();

    requestAnimationFrame(() => {
        if (!expandedSystems.value.includes(clientKey)) {
            expandedSystems.value.push(clientKey);
        }

        nextTick(() => {
            if (loadingSystemKey.value === clientKey) {
                loadingSystemKey.value = null;
            }
        });
    });
};

const toggleAlerts = (paramKey: string) => {
    if (expandedAlerts.value.includes(paramKey)) {
        expandedAlerts.value = expandedAlerts.value.filter(
            (key) => key !== paramKey,
        );
    } else {
        expandedAlerts.value.push(paramKey);
    }
};

const {
    dragAllowed: systemDragAllowed,
    dragIndex: dragSystemIndex,
    onDragStart: onSystemDragStart,
    onDragOver: onSystemDragOver,
    onDragLeave: onSystemDragLeave,
    onDragEnd: onSystemDragEnd,
    onDrop: onSystemDrop,
    isDropTarget: isSystemDropTarget,
} = useVerticalDragReorder(() => form.systems);

const systemCardClass = (clientKey: string, sysIndex: number) => [
    expandedSystems.value.includes(clientKey)
        ? 'border-primary/40'
        : 'border-border',
    dragSystemIndex.value === sysIndex ? 'opacity-40' : '',
    isSystemDropTarget(sysIndex, 'before') ? DROP_BEFORE_CLASS : '',
    isSystemDropTarget(sysIndex, 'after') ? DROP_AFTER_CLASS : '',
];

const save = () => {
    const previousSystemIds = new Set(
        form.systems
            .map((sys) => sys.id)
            .filter((id): id is number => id !== null),
    );
    const expandedPersistedSystemIds = new Set(
        form.systems
            .filter(
                (sys) =>
                    sys.id !== null &&
                    expandedSystems.value.includes(sys.clientKey),
            )
            .map((sys) => sys.id as number),
    );
    const expandedDraftSystems = form.systems
        .filter(
            (sys) =>
                sys.id === null &&
                expandedSystems.value.includes(sys.clientKey),
        )
        .map((sys) => ({ name: sys.name, sort_order: sys.sort_order }));

    const previousParamIds = new Set(
        form.systems.flatMap((sys) =>
            sys.parameters
                .map((param) => param.id)
                .filter((id): id is number => id !== null),
        ),
    );
    const expandedPersistedParamIds = new Set(
        form.systems.flatMap((sys) =>
            sys.parameters
                .filter(
                    (param) =>
                        param.id !== null &&
                        expandedAlerts.value.includes(param.clientKey),
                )
                .map((param) => param.id as number),
        ),
    );
    const expandedDraftParams = form.systems.flatMap((sys) =>
        sys.parameters
            .filter(
                (param) =>
                    param.id === null &&
                    expandedAlerts.value.includes(param.clientKey),
            )
            .map((param) => ({
                name: param.name,
                sort_order: param.sort_order,
            })),
    );

    form.transform((data) => ({
        systems: data.systems.map((system) => ({
            id: system.id,
            name: system.name,
            is_active: system.is_active,
            sort_order: system.sort_order,
            parameters: system.parameters.map((parameter) => ({
                id: parameter.id,
                name: parameter.name,
                code: parameter.code,
                tag: parameter.tag,
                category: parameter.category,
                unit: parameter.unit,
                decimals: parameter.decimals,
                sort_order: parameter.sort_order,
                is_active: parameter.is_active,
                ewma_lambda: parameter.ewma_lambda,
                ewma_level: parameter.ewma_level,
                alert_1_min: parameter.alert_1_min,
                alert_1_max: parameter.alert_1_max,
                alert_2_min: parameter.alert_2_min,
                alert_2_max: parameter.alert_2_max,
                alert_3_min: parameter.alert_3_min,
                alert_3_max: parameter.alert_3_max,
                alert_4_min: parameter.alert_4_min,
                alert_4_max: parameter.alert_4_max,
            })),
        })),
    })).put(updateSystems.url(props.team.slug), {
        preserveScroll: true,
        onSuccess: () => {
            const freshSystems = sanitizeSystems(
                JSON.parse(JSON.stringify(props.monitoredSystems)),
            );

            const remainingDraftSystems = [...expandedDraftSystems];
            const remainingDraftParams = [...expandedDraftParams];

            expandedSystems.value = freshSystems
                .filter((sys) => {
                    if (
                        sys.id !== null &&
                        expandedPersistedSystemIds.has(sys.id)
                    ) {
                        return true;
                    }

                    if (sys.id !== null && !previousSystemIds.has(sys.id)) {
                        const matchIdx = remainingDraftSystems.findIndex(
                            (draft) =>
                                draft.name === sys.name &&
                                draft.sort_order === sys.sort_order,
                        );

                        if (matchIdx !== -1) {
                            remainingDraftSystems.splice(matchIdx, 1);

                            return true;
                        }
                    }

                    return false;
                })
                .map((sys) => sys.clientKey);

            expandedAlerts.value = freshSystems
                .flatMap((sys) => sys.parameters)
                .filter((param) => {
                    if (
                        param.id !== null &&
                        expandedPersistedParamIds.has(param.id)
                    ) {
                        return true;
                    }

                    if (param.id !== null && !previousParamIds.has(param.id)) {
                        const matchIdx = remainingDraftParams.findIndex(
                            (draft) =>
                                draft.name === param.name &&
                                draft.sort_order === param.sort_order,
                        );

                        if (matchIdx !== -1) {
                            remainingDraftParams.splice(matchIdx, 1);

                            return true;
                        }
                    }

                    return false;
                })
                .map((param) => param.clientKey);

            form.defaults({ systems: freshSystems });
            form.reset();
        },
    });
};
</script>

<template>
    <div class="space-y-6 px-4 py-6 md:px-6">
        <Head :title="`Sistemas e Parâmetros - ${team.name}`" />

        <div class="flex flex-wrap items-center justify-between gap-4">
            <Heading
                title="Sistemas e Parâmetros"
                :description="`Gerencie os sistemas monitorados e os parâmetros da unidade ${team.name}`"
            />
            <Button type="button" data-test="add-system" @click="addSystem">
                <Plus class="size-4" />
                Novo Sistema
            </Button>
        </div>

        <div
            v-if="form.hasErrors"
            role="alert"
            class="rounded border border-destructive p-3 text-sm text-destructive"
        >
            <p v-for="(error, field) in form.errors" :key="field">
                {{ error }}
            </p>
        </div>

        <!-- Accordion Section -->
        <div ref="systemsListRef" class="space-y-4">
            <div
                v-for="(system, sysIndex) in form.systems"
                :key="system.clientKey"
                :draggable="systemDragAllowed"
                @dragstart="onSystemDragStart($event, sysIndex)"
                @dragover="onSystemDragOver($event, sysIndex)"
                @dragleave="onSystemDragLeave"
                @drop="onSystemDrop(sysIndex)"
                @dragend="onSystemDragEnd"
                class="overflow-hidden rounded-lg border bg-card shadow-xs transition-all duration-200"
                :class="systemCardClass(system.clientKey, sysIndex)"
            >
                <!-- Accordion Header -->
                <div
                    class="flex cursor-pointer flex-wrap items-center justify-between gap-4 bg-muted/30 px-4 py-3 transition-colors select-none hover:bg-muted/50 md:px-6"
                    @click="toggleSystem(system.clientKey)"
                >
                    <div class="flex min-w-[280px] flex-1 items-center gap-3">
                        <!-- Drag Grip -->
                        <div
                            class="flex size-7 cursor-grab items-center justify-center rounded-md border bg-background text-muted-foreground hover:text-foreground active:cursor-grabbing"
                            @mousedown="systemDragAllowed = true"
                            @mouseleave="systemDragAllowed = false"
                            @click.stop
                        >
                            <GripVertical class="size-4" />
                        </div>

                        <!-- Chevron toggle -->
                        <div
                            class="flex size-7 items-center justify-center rounded-md border bg-background text-muted-foreground hover:text-foreground"
                            :aria-busy="loadingSystemKey === system.clientKey"
                        >
                            <Loader2
                                v-if="loadingSystemKey === system.clientKey"
                                class="size-4 animate-spin text-primary"
                            />
                            <ChevronDown
                                v-else
                                class="size-4 transition-transform duration-200"
                                :class="{
                                    'rotate-180': expandedSystems.includes(
                                        system.clientKey,
                                    ),
                                }"
                            />
                        </div>

                        <!-- Editable System Name -->
                        <div
                            class="flex max-w-md flex-1 items-center gap-2"
                            @click.stop
                        >
                            <input
                                v-model="system.name"
                                :data-system-name-input="system.clientKey"
                                type="text"
                                class="w-full rounded border-none bg-transparent px-2 py-1 text-sm font-semibold transition-all hover:bg-muted/60 focus:bg-background focus:ring-1 focus:ring-ring focus:outline-none"
                                placeholder="Nome do sistema"
                                required
                            />
                            <Badge
                                v-if="system.id === null"
                                variant="secondary"
                                class="shrink-0 text-[10px]"
                            >
                                Novo
                            </Badge>
                        </div>
                    </div>

                    <!-- System active status & sort order -->
                    <div class="flex items-center gap-6" @click.stop>
                        <div class="flex items-center gap-2">
                            <button
                                :id="`sys-active-${system.clientKey}`"
                                type="button"
                                role="switch"
                                :aria-checked="system.is_active"
                                class="relative inline-flex h-5 w-9 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:ring-2 focus:ring-ring focus:ring-offset-2 focus:outline-none"
                                :class="
                                    system.is_active ? 'bg-primary' : 'bg-muted'
                                "
                                @click="system.is_active = !system.is_active"
                            >
                                <span
                                    aria-hidden="true"
                                    class="pointer-events-none inline-block h-4 w-4 transform rounded-full bg-background shadow-lg ring-0 transition duration-200 ease-in-out"
                                    :class="
                                        system.is_active
                                            ? 'translate-x-4'
                                            : 'translate-x-0'
                                    "
                                />
                            </button>
                            <Label
                                :for="`sys-active-${system.clientKey}`"
                                class="cursor-pointer text-xs font-medium"
                                @click="system.is_active = !system.is_active"
                            >
                                Ativo
                            </Label>
                        </div>

                        <div class="flex items-center gap-2">
                            <span
                                class="rounded-full bg-muted/80 px-2 py-0.5 text-xs font-semibold text-muted-foreground select-none"
                            >
                                Pos. {{ sysIndex + 1 }}
                            </span>

                            <DeleteConfirmTooltip
                                :message="
                                    system.id === null
                                        ? 'Remover sistema?'
                                        : system.parameters.length > 0
                                          ? 'Excluir sistema e seus parâmetros?'
                                          : 'Excluir sistema?'
                                "
                                :trigger-title="
                                    system.id === null
                                        ? 'Remover sistema não salvo'
                                        : 'Excluir sistema'
                                "
                                :trigger-aria-label="
                                    system.id === null
                                        ? 'Remover sistema não salvo'
                                        : `Excluir sistema ${system.name}`
                                "
                                :confirm-aria-label="`Confirmar exclusão do sistema ${system.name}`"
                                :cancel-aria-label="`Cancelar exclusão do sistema ${system.name}`"
                                :disabled="deletingKey !== null"
                                :loading="deletingKey === system.clientKey"
                                :data-test="`delete-system-${system.clientKey}`"
                                @confirm="deleteSystem(sysIndex)"
                            />
                        </div>
                    </div>
                </div>

                <!-- Accordion Content (Parameters list) -->
                <SystemParametersTable
                    v-if="expandedSystems.includes(system.clientKey)"
                    :system="system"
                    :parameter-categories="parameterCategories"
                    :expanded-alerts="expandedAlerts"
                    :deleting-key="deletingKey"
                    @toggle-alerts="toggleAlerts"
                    @add-parameter="addParameter(system)"
                    @delete-parameter="
                        (paramIndex) => deleteParameter(system, paramIndex)
                    "
                />
            </div>

            <!-- Empty state for systems -->
            <div
                v-if="form.systems.length === 0"
                class="flex flex-col items-center justify-center gap-3 rounded-lg border border-dashed bg-card p-12 text-center"
            >
                <Sliders class="size-10 text-muted-foreground/60" />
                <p class="text-sm font-medium">
                    Nenhum sistema monitorado cadastrado para esta unidade.
                </p>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    data-test="add-system-empty"
                    @click="addSystem"
                >
                    <Plus class="size-4" />
                    Novo Sistema
                </Button>
            </div>
        </div>

        <!-- Floating Action Button for Saving Changes -->
        <Transition
            enter-active-class="transition duration-300 ease-out"
            enter-from-class="translate-y-10 opacity-0 scale-95"
            enter-to-class="translate-y-0 opacity-100 scale-100"
            leave-active-class="transition duration-200 ease-in"
            leave-from-class="translate-y-0 opacity-100 scale-100"
            leave-to-class="translate-y-10 opacity-0 scale-95"
        >
            <div v-if="form.isDirty" class="fixed right-6 bottom-6 z-50">
                <Button
                    type="button"
                    size="lg"
                    class="flex items-center gap-2 rounded-full bg-primary px-6 py-5 font-semibold text-primary-foreground shadow-xl transition-transform duration-200 hover:scale-105 hover:bg-primary/95"
                    :disabled="form.processing"
                    @click="save"
                >
                    <Save v-if="!form.processing" class="size-5" />
                    <svg
                        v-else
                        class="mr-3 -ml-1 h-5 w-5 animate-spin text-white"
                        xmlns="http://www.w3.org/2000/svg"
                        fill="none"
                        viewBox="0 0 24 24"
                    >
                        <circle
                            class="opacity-25"
                            cx="12"
                            cy="12"
                            r="10"
                            stroke="currentColor"
                            stroke-width="4"
                        ></circle>
                        <path
                            class="opacity-75"
                            fill="currentColor"
                            d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
                        ></path>
                    </svg>
                    <span>Salvar Alterações</span>
                </Button>
            </div>
        </Transition>
    </div>
</template>
