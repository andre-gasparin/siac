<script setup lang="ts">
import {
    Check,
    ChevronDown,
    Loader2,
    Pencil,
    Plus,
    Search,
    Trash2,
    X,
} from '@lucide/vue';
import { onClickOutside } from '@vueuse/core';
import { computed, nextTick, ref } from 'vue';
import ReportQuickCommentStatusIcon from '@/features/reports/components/ReportQuickCommentStatusIcon.vue';
import {
    filterQuickCommentTemplates,
    getQuickCommentStatusOption,
    matchTemplateParameters,
    quickCommentStatusOptions,
} from '@/features/reports/quickCommentStatus';
import type {
    ReportCommentTemplate,
    ReportIconKind,
    ReportParameter,
} from '@/features/reports/types';
import {
    destroy as destroyCommentTemplate,
    store as storeCommentTemplate,
    update as updateCommentTemplate,
} from '@/routes/reports/comment-templates';

const props = defineProps<{
    teamSlug: string;
    parameters: ReportParameter[];
    templates: ReportCommentTemplate[];
    selectedTemplateId: number | null;
    isLoadingTemplates: boolean;
}>();

const emit = defineEmits<{
    created: [template: ReportCommentTemplate];
    updated: [template: ReportCommentTemplate];
    deleted: [templateId: number];
    select: [template: ReportCommentTemplate];
}>();

const managerSearch = ref('');
const formMode = ref<'create' | 'edit' | null>(null);
const editingTemplateId = ref<number | null>(null);

const draftStatus = ref<ReportIconKind | null>(null);
const showStatusDropdown = ref(false);
const statusDropdownRef = ref<HTMLElement | null>(null);

const draftParameterIds = ref<number[]>([]);
const draftUnmatchedParameterNames = ref<string[]>([]);
const showParameterDropdown = ref(false);
const parameterDropdownRef = ref<HTMLElement | null>(null);
const parameterSearchInputRef = ref<HTMLInputElement | null>(null);
const parameterSearch = ref('');

const draftBody = ref('');
const draftTextareaRef = ref<HTMLTextAreaElement | null>(null);
const isMutating = ref(false);
const confirmingDeleteId = ref<number | null>(null);
const errorMessage = ref<string | null>(null);

onClickOutside(statusDropdownRef, () => {
    showStatusDropdown.value = false;
});

onClickOutside(parameterDropdownRef, () => {
    showParameterDropdown.value = false;
});

const csrfToken = (): string =>
    document
        .querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
        ?.getAttribute('content') ?? '';

const selectedStatusOption = computed(() =>
    getQuickCommentStatusOption(draftStatus.value),
);

const filteredParameters = computed(() => {
    const query = parameterSearch.value.trim().toLowerCase();

    if (!query) {
        return props.parameters;
    }

    return props.parameters.filter((parameter) =>
        parameter.name.toLowerCase().includes(query),
    );
});

const selectedParameters = computed(() =>
    props.parameters.filter((parameter) =>
        draftParameterIds.value.includes(parameter.id),
    ),
);

const compositionParameterNames = computed(() => {
    const names = selectedParameters.value.map((parameter) => parameter.name);

    for (const extra of draftUnmatchedParameterNames.value) {
        if (
            !names.some(
                (existing) => existing.toLowerCase() === extra.toLowerCase(),
            )
        ) {
            names.push(extra);
        }
    }

    return names;
});

const filteredTemplates = computed(() =>
    filterQuickCommentTemplates(props.templates, managerSearch.value),
);

function toggleStatusDropdown(): void {
    showStatusDropdown.value = !showStatusDropdown.value;
    showParameterDropdown.value = false;
}

function toggleParameterDropdown(): void {
    showParameterDropdown.value = !showParameterDropdown.value;
    showStatusDropdown.value = false;

    if (showParameterDropdown.value) {
        void nextTick(() => parameterSearchInputRef.value?.focus());
    }
}

function toggleParameter(parameterId: number): void {
    if (draftParameterIds.value.includes(parameterId)) {
        draftParameterIds.value = draftParameterIds.value.filter(
            (id) => id !== parameterId,
        );

        return;
    }

    draftParameterIds.value = [...draftParameterIds.value, parameterId];
}

function removeParameter(parameterId: number): void {
    draftParameterIds.value = draftParameterIds.value.filter(
        (id) => id !== parameterId,
    );
}

function removeUnmatchedParameter(name: string): void {
    draftUnmatchedParameterNames.value =
        draftUnmatchedParameterNames.value.filter((item) => item !== name);
}

function clearAllParameters(): void {
    draftParameterIds.value = [];
    draftUnmatchedParameterNames.value = [];
}

function startCreate(): void {
    formMode.value = 'create';
    editingTemplateId.value = null;
    draftStatus.value = null;
    draftParameterIds.value = [];
    draftUnmatchedParameterNames.value = [];
    draftBody.value = '';
    parameterSearch.value = '';
    confirmingDeleteId.value = null;
    showStatusDropdown.value = false;
    showParameterDropdown.value = false;
    errorMessage.value = null;
    void nextTick(() => draftTextareaRef.value?.focus());
}

function startEdit(template: ReportCommentTemplate): void {
    const { matchedIds, unmatchedNames } = matchTemplateParameters(
        template.parameter_names ?? [],
        props.parameters,
    );

    formMode.value = 'edit';
    editingTemplateId.value = template.id;
    draftStatus.value = template.status ?? null;
    draftParameterIds.value = matchedIds;
    draftUnmatchedParameterNames.value = unmatchedNames;
    draftBody.value = template.body;
    parameterSearch.value = '';
    confirmingDeleteId.value = null;
    showStatusDropdown.value = false;
    showParameterDropdown.value = false;
    errorMessage.value = null;
    void nextTick(() => draftTextareaRef.value?.focus());
}

function cancelForm(): void {
    formMode.value = null;
    editingTemplateId.value = null;
    draftStatus.value = null;
    draftParameterIds.value = [];
    draftUnmatchedParameterNames.value = [];
    draftBody.value = '';
    parameterSearch.value = '';
    showStatusDropdown.value = false;
    showParameterDropdown.value = false;
    errorMessage.value = null;
}

function resetState(): void {
    managerSearch.value = '';
    confirmingDeleteId.value = null;
    cancelForm();
}

function handleEscape(): boolean {
    if (showParameterDropdown.value) {
        showParameterDropdown.value = false;

        return true;
    }

    if (showStatusDropdown.value) {
        showStatusDropdown.value = false;

        return true;
    }

    if (formMode.value !== null) {
        cancelForm();

        return true;
    }

    if (confirmingDeleteId.value !== null) {
        confirmingDeleteId.value = null;

        return true;
    }

    return false;
}

async function saveTemplate(): Promise<void> {
    const trimmed = draftBody.value.trim();

    if (!trimmed) {
        errorMessage.value = 'Informe o texto do comentário.';

        return;
    }

    isMutating.value = true;
    errorMessage.value = null;

    try {
        const isEditing =
            formMode.value === 'edit' && editingTemplateId.value !== null;
        const url = isEditing
            ? updateCommentTemplate.url({
                  current_team: props.teamSlug,
                  comment_template: editingTemplateId.value!,
              })
            : storeCommentTemplate.url({ current_team: props.teamSlug });

        const response = await fetch(url, {
            method: isEditing ? 'PUT' : 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                status: draftStatus.value,
                parameter_names: compositionParameterNames.value,
                body: trimmed,
            }),
        });

        if (!response.ok) {
            const payload = await response.json().catch(() => null);
            const firstError =
                payload?.errors?.body?.[0] ??
                payload?.errors?.status?.[0] ??
                payload?.errors?.parameter_names?.[0] ??
                payload?.message ??
                'Não foi possível salvar o comentário.';

            throw new Error(firstError);
        }

        const saved: ReportCommentTemplate = await response.json();

        if (isEditing) {
            emit('updated', saved);
        } else {
            emit('created', saved);
        }

        cancelForm();
    } catch (error) {
        errorMessage.value =
            error instanceof Error
                ? error.message
                : 'Erro ao salvar o comentário.';
    } finally {
        isMutating.value = false;
    }
}

async function removeTemplate(templateId: number): Promise<void> {
    isMutating.value = true;
    errorMessage.value = null;

    try {
        const response = await fetch(
            destroyCommentTemplate.url({
                current_team: props.teamSlug,
                comment_template: templateId,
            }),
            {
                method: 'DELETE',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
            },
        );

        if (!response.ok) {
            throw new Error('Não foi possível remover o comentário.');
        }

        if (editingTemplateId.value === templateId) {
            cancelForm();
        }

        confirmingDeleteId.value = null;
        emit('deleted', templateId);
    } catch (error) {
        errorMessage.value =
            error instanceof Error
                ? error.message
                : 'Erro ao remover o comentário.';
    } finally {
        isMutating.value = false;
    }
}

defineExpose({
    handleEscape,
    resetState,
    startCreate,
});
</script>

<template>
    <div data-test="quick-comment-manager" class="space-y-4">
        <!-- Barra de busca e criação -->
        <div
            class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between"
        >
            <div class="relative flex-1">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-3.5 -translate-y-1/2 text-muted-foreground"
                />
                <input
                    v-model="managerSearch"
                    type="text"
                    data-test="quick-comment-manager-search"
                    placeholder="Filtrar listagem por comentário, parâmetro ou status..."
                    class="h-9 w-full rounded-lg border border-border bg-background pr-8 pl-8 text-xs text-foreground placeholder:text-muted-foreground focus:ring-2 focus:ring-primary/30 focus:outline-hidden"
                />
                <button
                    v-if="managerSearch"
                    type="button"
                    title="Limpar filtro"
                    class="absolute top-1/2 right-2 -translate-y-1/2 rounded p-0.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                    @click="managerSearch = ''"
                >
                    <X class="size-3" />
                </button>
            </div>

            <button
                type="button"
                data-test="quick-comment-new-button"
                :disabled="isMutating"
                class="inline-flex h-9 shrink-0 items-center justify-center gap-1.5 rounded-lg bg-emerald-600 px-3 text-xs font-semibold text-white shadow-xs transition hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
                @click="startCreate"
            >
                <Plus class="size-3.5" />
                Novo comentário
            </button>
        </div>

        <!-- Formulário com os 3 campos (Status, Parâmetro, Comentário) -->
        <div
            v-if="formMode !== null"
            data-test="quick-comment-form"
            class="space-y-4 rounded-xl border border-border bg-muted/35 p-4"
        >
            <div class="flex items-center justify-between gap-2">
                <p class="text-xs font-semibold text-foreground">
                    {{
                        formMode === 'edit'
                            ? 'Editar comentário padrão'
                            : 'Novo comentário padrão'
                    }}
                </p>
                <button
                    type="button"
                    class="rounded-md p-1 text-muted-foreground transition hover:bg-muted hover:text-foreground"
                    title="Fechar formulário"
                    @click="cancelForm"
                >
                    <X class="size-3.5" />
                </button>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-[185px_1fr]">
                <!-- Campo 1: Status -->
                <div class="flex flex-col gap-1.5">
                    <label class="text-xs font-semibold text-foreground">
                        Status:
                    </label>
                    <div ref="statusDropdownRef" class="relative">
                        <button
                            type="button"
                            data-test="quick-comment-status-trigger"
                            class="flex h-10 w-full items-center justify-between gap-2 rounded-lg border border-border bg-background px-3 text-xs text-foreground shadow-2xs transition hover:bg-muted/40"
                            @click="toggleStatusDropdown"
                        >
                            <span
                                v-if="selectedStatusOption"
                                class="inline-flex items-center gap-2 font-medium"
                            >
                                <ReportQuickCommentStatusIcon
                                    :status="selectedStatusOption.value"
                                    size-class="size-4"
                                />
                                <span>{{ selectedStatusOption.label }}</span>
                            </span>
                            <span v-else class="text-muted-foreground">
                                Selecionar
                            </span>
                            <ChevronDown
                                class="size-3.5 shrink-0 text-muted-foreground"
                            />
                        </button>

                        <div
                            v-if="showStatusDropdown"
                            data-test="quick-comment-status-menu"
                            class="absolute top-full left-0 z-30 mt-1 w-full rounded-lg border border-border bg-popover p-1 shadow-xl"
                        >
                            <button
                                type="button"
                                class="flex w-full items-center gap-2 rounded-md px-2.5 py-2 text-left text-xs text-muted-foreground transition hover:bg-muted"
                                :class="
                                    draftStatus === null
                                        ? 'bg-muted/70 font-medium text-foreground'
                                        : ''
                                "
                                @click="
                                    draftStatus = null;
                                    showStatusDropdown = false;
                                "
                            >
                                Sem status
                            </button>
                            <button
                                v-for="option in quickCommentStatusOptions"
                                :key="option.value"
                                type="button"
                                :data-test="`quick-comment-status-${option.value}`"
                                class="flex w-full items-center gap-2 rounded-md px-2.5 py-2 text-left text-xs text-foreground transition hover:bg-muted"
                                :class="
                                    draftStatus === option.value
                                        ? 'bg-muted font-medium'
                                        : ''
                                "
                                @click="
                                    draftStatus = option.value;
                                    showStatusDropdown = false;
                                "
                            >
                                <ReportQuickCommentStatusIcon
                                    :status="option.value"
                                    size-class="size-4"
                                />
                                <span>{{ option.label }}</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Campo 2: Parâmetro -->
                <div class="flex flex-col gap-1.5">
                    <label class="text-xs font-semibold text-foreground">
                        Parâmetro:
                    </label>
                    <div ref="parameterDropdownRef" class="relative">
                        <div
                            role="combobox"
                            tabindex="0"
                            :aria-expanded="showParameterDropdown"
                            data-test="quick-comment-parameters-trigger"
                            class="flex min-h-10 w-full cursor-pointer items-center justify-between gap-2 rounded-lg border border-border bg-background px-2.5 py-1.5 text-xs text-foreground shadow-2xs transition hover:bg-muted/30"
                            :class="
                                showParameterDropdown
                                    ? 'ring-2 ring-primary/30'
                                    : ''
                            "
                            @click="toggleParameterDropdown"
                            @keydown.enter.prevent="toggleParameterDropdown"
                            @keydown.space.prevent="toggleParameterDropdown"
                        >
                            <div
                                class="flex min-w-0 flex-1 flex-wrap items-center gap-1"
                            >
                                <template
                                    v-if="
                                        selectedParameters.length > 0 ||
                                        draftUnmatchedParameterNames.length > 0
                                    "
                                >
                                    <span
                                        v-for="parameter in selectedParameters"
                                        :key="parameter.id"
                                        class="inline-flex max-w-full items-center gap-1 rounded-md border border-emerald-500/25 bg-emerald-500/10 px-1.5 py-0.5 text-[11px] font-medium text-emerald-700 dark:text-emerald-300"
                                    >
                                        <span class="truncate">{{
                                            parameter.name
                                        }}</span>
                                        <button
                                            type="button"
                                            class="rounded-sm p-0.5 hover:bg-emerald-500/20"
                                            :title="`Remover ${parameter.name}`"
                                            @click.stop="
                                                removeParameter(parameter.id)
                                            "
                                        >
                                            <X class="size-2.5" />
                                        </button>
                                    </span>

                                    <span
                                        v-for="extra in draftUnmatchedParameterNames"
                                        :key="`extra-${extra}`"
                                        class="inline-flex max-w-full items-center gap-1 rounded-md border border-border bg-muted/60 px-1.5 py-0.5 text-[11px] font-medium text-muted-foreground"
                                        title="Parâmetro salvo de outro sistema"
                                    >
                                        <span class="truncate">{{
                                            extra
                                        }}</span>
                                        <button
                                            type="button"
                                            class="rounded-sm p-0.5 hover:bg-muted hover:text-foreground"
                                            :title="`Remover ${extra}`"
                                            @click.stop="
                                                removeUnmatchedParameter(extra)
                                            "
                                        >
                                            <X class="size-2.5" />
                                        </button>
                                    </span>
                                </template>
                                <span
                                    v-else
                                    class="px-0.5 text-muted-foreground"
                                >
                                    Selecionar
                                </span>
                            </div>

                            <div class="flex shrink-0 items-center gap-1">
                                <button
                                    v-if="
                                        selectedParameters.length > 0 ||
                                        draftUnmatchedParameterNames.length > 0
                                    "
                                    type="button"
                                    title="Limpar parâmetros selecionados"
                                    class="rounded p-0.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                                    @click.stop="clearAllParameters"
                                >
                                    <X class="size-3" />
                                </button>
                                <ChevronDown
                                    class="size-3.5 text-muted-foreground transition-transform"
                                    :class="
                                        showParameterDropdown
                                            ? 'rotate-180'
                                            : ''
                                    "
                                />
                            </div>
                        </div>

                        <div
                            v-if="showParameterDropdown"
                            data-test="quick-comment-parameters-menu"
                            class="absolute top-full left-0 z-30 mt-1 w-full rounded-lg border border-border bg-popover p-1.5 shadow-xl"
                        >
                            <div class="relative mb-1.5">
                                <Search
                                    class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                                />
                                <input
                                    ref="parameterSearchInputRef"
                                    v-model="parameterSearch"
                                    type="text"
                                    placeholder="Buscar parâmetro..."
                                    class="h-8 w-full rounded-md border border-border bg-background pr-2.5 pl-8 text-xs text-foreground placeholder:text-muted-foreground focus:ring-2 focus:ring-primary/30 focus:outline-hidden"
                                    @click.stop
                                />
                            </div>

                            <div class="max-h-52 space-y-0.5 overflow-y-auto">
                                <button
                                    v-for="parameter in filteredParameters"
                                    :key="parameter.id"
                                    type="button"
                                    class="flex w-full items-center justify-between gap-2 rounded-md px-2.5 py-1.5 text-left text-xs transition hover:bg-muted"
                                    :class="
                                        draftParameterIds.includes(parameter.id)
                                            ? 'bg-emerald-500/10 font-medium text-emerald-700 dark:text-emerald-300'
                                            : 'text-foreground'
                                    "
                                    @click="toggleParameter(parameter.id)"
                                >
                                    <span class="truncate">{{
                                        parameter.name
                                    }}</span>
                                    <Check
                                        v-if="
                                            draftParameterIds.includes(
                                                parameter.id,
                                            )
                                        "
                                        class="size-3.5 shrink-0 text-emerald-600"
                                    />
                                </button>
                                <p
                                    v-if="filteredParameters.length === 0"
                                    class="px-2 py-3 text-center text-xs text-muted-foreground"
                                >
                                    Nenhum parâmetro encontrado.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Campo 3: Comentário -->
            <div class="flex flex-col gap-1.5">
                <label class="text-xs font-semibold text-foreground">
                    Comentário:
                </label>
                <textarea
                    ref="draftTextareaRef"
                    v-model="draftBody"
                    data-test="quick-comment-body-input"
                    rows="3"
                    placeholder="Ex.: apresentou valor acima do limite especificado."
                    class="w-full resize-none rounded-lg border border-border bg-background px-3 py-2 text-xs text-foreground placeholder:text-muted-foreground focus:ring-2 focus:ring-primary/30 focus:outline-hidden"
                />
            </div>

            <div class="flex items-center justify-end gap-2">
                <button
                    type="button"
                    class="rounded-lg border border-border bg-background px-3 py-1.5 text-xs font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground"
                    @click="cancelForm"
                >
                    Cancelar
                </button>
                <button
                    type="button"
                    data-test="quick-comment-save-template"
                    :disabled="isMutating || !draftBody.trim()"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-blue-700 disabled:opacity-50"
                    @click="saveTemplate"
                >
                    <Loader2 v-if="isMutating" class="size-3.5 animate-spin" />
                    {{
                        formMode === 'edit'
                            ? 'Salvar alterações'
                            : 'Salvar comentário'
                    }}
                </button>
            </div>
        </div>

        <!-- Mensagem de erro -->
        <p
            v-if="errorMessage"
            class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700 dark:border-red-900 dark:bg-red-950/30 dark:text-red-300"
        >
            {{ errorMessage }}
        </p>

        <!-- Listagem dos comentários salvos -->
        <div data-test="quick-comment-manager-list" class="space-y-2">
            <div
                v-if="isLoadingTemplates"
                class="flex items-center justify-center gap-2 rounded-xl border border-border bg-muted/20 py-6 text-xs text-muted-foreground"
            >
                <Loader2 class="size-4 animate-spin" />
                <span>Carregando comentários salvos...</span>
            </div>

            <p
                v-else-if="templates.length === 0"
                class="rounded-xl border border-dashed border-border p-4 text-center text-xs text-muted-foreground"
            >
                Nenhum comentário cadastrado ainda. Clique em
                <strong>Novo comentário</strong> para criar o primeiro.
            </p>

            <p
                v-else-if="filteredTemplates.length === 0"
                class="rounded-xl border border-dashed border-border p-4 text-center text-xs text-muted-foreground"
            >
                Nenhum comentário encontrado para "{{ managerSearch }}".
            </p>

            <div v-else class="max-h-64 space-y-2 overflow-y-auto pr-1">
                <div
                    v-for="template in filteredTemplates"
                    :key="template.id"
                    :data-test="`quick-comment-manager-item-${template.id}`"
                    class="rounded-xl border bg-background p-3 transition"
                    :class="
                        selectedTemplateId === template.id
                            ? 'border-emerald-500/40 bg-emerald-500/5'
                            : 'border-border hover:border-border/80'
                    "
                >
                    <div
                        class="flex flex-col gap-2.5 sm:flex-row sm:items-start sm:justify-between"
                    >
                        <div class="min-w-0 flex-1 space-y-1.5">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span
                                    v-if="
                                        getQuickCommentStatusOption(
                                            template.status,
                                        )
                                    "
                                    class="inline-flex items-center gap-1 rounded border px-1.5 py-0.5 text-[10px] font-semibold"
                                    :class="
                                        getQuickCommentStatusOption(
                                            template.status,
                                        )?.badgeClass
                                    "
                                >
                                    <ReportQuickCommentStatusIcon
                                        :status="template.status"
                                        size-class="size-2.5"
                                        inherit-color
                                    />
                                    {{
                                        getQuickCommentStatusOption(
                                            template.status,
                                        )?.label
                                    }}
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center rounded border border-dashed border-border px-1.5 py-0.5 text-[10px] text-muted-foreground"
                                >
                                    Sem status
                                </span>

                                <span
                                    v-for="paramName in template.parameter_names"
                                    :key="paramName"
                                    class="inline-flex items-center rounded border border-emerald-500/25 bg-emerald-500/10 px-1.5 py-0.5 text-[10px] font-medium text-emerald-700 dark:text-emerald-300"
                                >
                                    {{ paramName }}
                                </span>
                            </div>

                            <p
                                class="text-xs leading-relaxed break-words text-foreground"
                            >
                                {{ template.body }}
                            </p>
                        </div>

                        <div class="flex shrink-0 items-center gap-1.5">
                            <button
                                type="button"
                                :data-test="`quick-comment-use-${template.id}`"
                                class="rounded-lg border px-2.5 py-1.5 text-[11px] font-medium transition"
                                :class="
                                    selectedTemplateId === template.id
                                        ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                        : 'border-border bg-background text-foreground hover:bg-muted'
                                "
                                @click="emit('select', template)"
                            >
                                {{
                                    selectedTemplateId === template.id
                                        ? 'Selecionado'
                                        : 'Usar'
                                }}
                            </button>

                            <button
                                type="button"
                                :data-test="`quick-comment-edit-${template.id}`"
                                :disabled="isMutating"
                                title="Editar comentário"
                                class="inline-flex size-8 items-center justify-center rounded-lg border border-border bg-background text-muted-foreground transition hover:bg-muted hover:text-foreground disabled:cursor-not-allowed disabled:opacity-40"
                                @click="startEdit(template)"
                            >
                                <Pencil class="size-3.5" />
                            </button>

                            <button
                                type="button"
                                :data-test="`quick-comment-delete-${template.id}`"
                                :disabled="isMutating"
                                title="Excluir comentário"
                                class="inline-flex size-8 items-center justify-center rounded-lg border border-border bg-background text-muted-foreground transition hover:border-red-300 hover:bg-red-50 hover:text-red-600 disabled:cursor-not-allowed disabled:opacity-40 dark:hover:border-red-900 dark:hover:bg-red-950/30"
                                @click="confirmingDeleteId = template.id"
                            >
                                <Trash2 class="size-3.5" />
                            </button>
                        </div>
                    </div>

                    <!-- Confirmação inline de exclusão -->
                    <div
                        v-if="confirmingDeleteId === template.id"
                        class="mt-2.5 flex items-center justify-between gap-2 rounded-lg border border-red-200 bg-red-50/70 px-3 py-2 text-xs text-red-800 dark:border-red-900/60 dark:bg-red-950/30 dark:text-red-200"
                    >
                        <span>Remover este comentário padrão?</span>
                        <div class="flex items-center gap-1.5">
                            <button
                                type="button"
                                class="rounded px-2 py-1 text-[11px] font-medium hover:bg-red-100 dark:hover:bg-red-900/40"
                                @click="confirmingDeleteId = null"
                            >
                                Cancelar
                            </button>
                            <button
                                type="button"
                                data-test="quick-comment-confirm-delete"
                                :disabled="isMutating"
                                class="inline-flex items-center gap-1 rounded bg-red-600 px-2.5 py-1 text-[11px] font-semibold text-white transition hover:bg-red-700 disabled:opacity-50"
                                @click="removeTemplate(template.id)"
                            >
                                <Loader2
                                    v-if="isMutating"
                                    class="size-3 animate-spin"
                                />
                                Remover
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
