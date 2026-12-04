<script setup lang="ts">
import { ChevronDown, Search, Send, SlidersHorizontal, X } from '@lucide/vue';
import { onClickOutside } from '@vueuse/core';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import ReportQuickCommentManager from '@/features/reports/components/ReportQuickCommentManager.vue';
import ReportQuickCommentStatusIcon from '@/features/reports/components/ReportQuickCommentStatusIcon.vue';
import {
    filterQuickCommentTemplates,
    getQuickCommentStatusOption,
    matchTemplateParameters,
    naturalJoinNames,
    sortQuickCommentTemplates,
} from '@/features/reports/quickCommentStatus';
import type {
    QuickCommentPayload,
    ReportCommentTemplate,
    ReportParameter,
} from '@/features/reports/types';
import { index as indexCommentTemplates } from '@/routes/reports/comment-templates';

const props = defineProps<{
    show: boolean;
    teamSlug: string;
    parameters: ReportParameter[];
}>();

const emit = defineEmits<{
    close: [];
    submit: [payload: QuickCommentPayload];
}>();

const templates = ref<ReportCommentTemplate[]>([]);
const isLoadingTemplates = ref(false);
const templatesLoaded = ref(false);
const loadError = ref<string | null>(null);

const selectedTemplateId = ref<number | null>(null);
const showTemplateDropdown = ref(false);
const templateDropdownRef = ref<HTMLElement | null>(null);
const templateSearchInputRef = ref<HTMLInputElement | null>(null);
const templateSearch = ref('');

const showManager = ref(false);
const managerRef = ref<InstanceType<typeof ReportQuickCommentManager> | null>(
    null,
);

onClickOutside(templateDropdownRef, () => {
    showTemplateDropdown.value = false;
});

const selectedTemplate = computed(
    () =>
        templates.value.find(
            (template) => template.id === selectedTemplateId.value,
        ) ?? null,
);

const filteredTemplates = computed(() =>
    filterQuickCommentTemplates(templates.value, templateSearch.value),
);

const matchedSelection = computed(() => {
    if (!selectedTemplate.value) {
        return { matchedIds: [] as number[], unmatchedNames: [] as string[] };
    }

    return matchTemplateParameters(
        selectedTemplate.value.parameter_names ?? [],
        props.parameters,
    );
});

const matchedParameters = computed(() =>
    props.parameters.filter((parameter) =>
        matchedSelection.value.matchedIds.includes(parameter.id),
    ),
);

const formattedParametersPreview = computed(() =>
    naturalJoinNames(
        matchedParameters.value.map((parameter) => parameter.name),
    ),
);

const selectedStatusOption = computed(() =>
    selectedTemplate.value
        ? getQuickCommentStatusOption(selectedTemplate.value.status)
        : null,
);

const canSubmit = computed(() => selectedTemplate.value !== null);

function toggleTemplateDropdown(): void {
    if (isLoadingTemplates.value) {
        return;
    }

    showTemplateDropdown.value = !showTemplateDropdown.value;

    if (showTemplateDropdown.value) {
        void nextTick(() => templateSearchInputRef.value?.focus());
    }
}

function selectTemplate(template: ReportCommentTemplate): void {
    selectedTemplateId.value = template.id;
    showTemplateDropdown.value = false;
    templateSearch.value = '';
}

function clearSelectedTemplate(): void {
    selectedTemplateId.value = null;
}

function toggleManager(): void {
    showManager.value = !showManager.value;
    showTemplateDropdown.value = false;
}

async function openManagerAndCreate(): Promise<void> {
    showManager.value = true;
    showTemplateDropdown.value = false;
    await nextTick();
    managerRef.value?.startCreate();
}

function handleTemplateCreated(template: ReportCommentTemplate): void {
    templates.value = sortQuickCommentTemplates([...templates.value, template]);
    selectedTemplateId.value = template.id;
}

function handleTemplateUpdated(template: ReportCommentTemplate): void {
    templates.value = sortQuickCommentTemplates(
        templates.value.map((item) =>
            item.id === template.id ? template : item,
        ),
    );
}

function handleTemplateDeleted(templateId: number): void {
    templates.value = templates.value.filter((item) => item.id !== templateId);

    if (selectedTemplateId.value === templateId) {
        selectedTemplateId.value = null;
    }
}

async function fetchTemplates(): Promise<void> {
    isLoadingTemplates.value = true;
    loadError.value = null;

    try {
        const response = await fetch(
            indexCommentTemplates.url({ current_team: props.teamSlug }),
            {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            },
        );

        if (!response.ok) {
            throw new Error('Não foi possível carregar os comentários salvos.');
        }

        templates.value = await response.json();
        templatesLoaded.value = true;
    } catch (error) {
        loadError.value =
            error instanceof Error
                ? error.message
                : 'Erro ao carregar os comentários salvos.';
    } finally {
        isLoadingTemplates.value = false;
    }
}

function resetState(): void {
    selectedTemplateId.value = null;
    templateSearch.value = '';
    showTemplateDropdown.value = false;
    showManager.value = false;
    loadError.value = null;
    managerRef.value?.resetState();
}

function handleSubmit(): void {
    if (!selectedTemplate.value) {
        return;
    }

    emit('submit', {
        status: selectedTemplate.value.status ?? null,
        parameterIds: [...matchedSelection.value.matchedIds],
        comment: selectedTemplate.value.body,
    });
    resetState();
}

function handleClose(): void {
    showTemplateDropdown.value = false;
    managerRef.value?.resetState();
    emit('close');
}

function handleKeydown(event: KeyboardEvent): void {
    if (!props.show || event.key !== 'Escape') {
        return;
    }

    if (showTemplateDropdown.value) {
        showTemplateDropdown.value = false;

        return;
    }

    if (managerRef.value?.handleEscape()) {
        return;
    }

    handleClose();
}

watch(
    () => props.show,
    (isOpen) => {
        if (isOpen) {
            loadError.value = null;
            void fetchTemplates();
        }
    },
);

onMounted(() => {
    document.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    document.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <div
        v-if="show"
        data-test="quick-comment-modal"
        class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/55 p-4 backdrop-blur-xs"
        @click.self="handleClose"
    >
        <div
            class="flex max-h-[90vh] w-full max-w-4xl flex-col rounded-2xl border border-border bg-card shadow-2xl"
        >
            <!-- Cabeçalho -->
            <div
                class="flex items-center justify-between border-b border-border px-6 py-4"
            >
                <div>
                    <h3 class="text-sm font-semibold text-foreground">
                        Inserir comentário rápido
                    </h3>
                    <p class="text-xs text-muted-foreground">
                        Selecione um comentário salvo para inserir no editor ou
                        gerencie os comentários padrão abaixo.
                    </p>
                </div>
                <button
                    type="button"
                    data-test="close-quick-comment-modal"
                    class="rounded-lg p-1.5 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                    title="Fechar"
                    @click="handleClose"
                >
                    <X class="size-4" />
                    <span class="sr-only">Fechar</span>
                </button>
            </div>

            <!-- Corpo -->
            <div class="flex-1 space-y-5 overflow-y-auto p-6">
                <!-- Seleção rápida (Utilização) -->
                <div class="flex flex-col gap-2">
                    <label class="text-xs font-semibold text-foreground">
                        Comentário salvo:
                    </label>

                    <div ref="templateDropdownRef" class="relative">
                        <div
                            role="combobox"
                            tabindex="0"
                            :aria-expanded="showTemplateDropdown"
                            data-test="quick-comment-select"
                            class="flex min-h-10 w-full cursor-pointer items-center justify-between gap-2 rounded-lg border border-border bg-background px-3 py-1.5 text-xs text-foreground shadow-2xs transition hover:bg-muted/30"
                            :class="[
                                showTemplateDropdown
                                    ? 'ring-2 ring-primary/30'
                                    : '',
                                isLoadingTemplates
                                    ? 'cursor-wait opacity-60'
                                    : '',
                            ]"
                            @click="toggleTemplateDropdown"
                            @keydown.enter.prevent="toggleTemplateDropdown"
                            @keydown.space.prevent="toggleTemplateDropdown"
                        >
                            <div
                                v-if="selectedTemplate"
                                class="flex min-w-0 flex-1 items-center gap-1.5"
                            >
                                <ReportQuickCommentStatusIcon
                                    :status="selectedTemplate.status"
                                    size-class="size-3.5"
                                />
                                <span
                                    v-if="
                                        selectedTemplate.parameter_names
                                            .length > 0
                                    "
                                    class="shrink-0 rounded bg-emerald-500/10 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700 dark:text-emerald-300"
                                >
                                    {{
                                        selectedTemplate.parameter_names.join(
                                            ', ',
                                        )
                                    }}
                                </span>
                                <span class="truncate">{{
                                    selectedTemplate.body
                                }}</span>
                            </div>
                            <span v-else class="truncate text-muted-foreground">
                                {{
                                    isLoadingTemplates
                                        ? 'Carregando comentários...'
                                        : 'Selecionar ou buscar comentário salvo...'
                                }}
                            </span>

                            <div class="flex shrink-0 items-center gap-1">
                                <button
                                    v-if="selectedTemplate"
                                    type="button"
                                    title="Limpar comentário selecionado"
                                    class="rounded p-0.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                                    @click.stop="clearSelectedTemplate"
                                >
                                    <X class="size-3" />
                                </button>
                                <ChevronDown
                                    class="size-3.5 text-muted-foreground transition-transform"
                                    :class="
                                        showTemplateDropdown ? 'rotate-180' : ''
                                    "
                                />
                            </div>
                        </div>

                        <div
                            v-if="showTemplateDropdown"
                            data-test="quick-comment-menu"
                            class="absolute top-full left-0 z-30 mt-1 w-full rounded-lg border border-border bg-popover p-1.5 shadow-xl"
                        >
                            <div class="relative mb-1.5">
                                <Search
                                    class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                                />
                                <input
                                    ref="templateSearchInputRef"
                                    v-model="templateSearch"
                                    type="text"
                                    data-test="quick-comment-search"
                                    placeholder="Buscar por comentário, parâmetro ou status..."
                                    class="h-8 w-full rounded-md border border-border bg-background pr-2.5 pl-8 text-xs text-foreground placeholder:text-muted-foreground focus:ring-2 focus:ring-primary/30 focus:outline-hidden"
                                    @click.stop
                                />
                            </div>

                            <div class="max-h-60 space-y-1 overflow-y-auto">
                                <button
                                    v-for="template in filteredTemplates"
                                    :key="template.id"
                                    type="button"
                                    :data-test="`quick-comment-option-${template.id}`"
                                    class="flex w-full flex-col gap-1 rounded-md px-2.5 py-2 text-left text-xs transition hover:bg-muted"
                                    :class="
                                        selectedTemplateId === template.id
                                            ? 'bg-muted/80 ring-1 ring-primary/30'
                                            : ''
                                    "
                                    @click="selectTemplate(template)"
                                >
                                    <div
                                        v-if="
                                            template.status ||
                                            template.parameter_names.length > 0
                                        "
                                        class="flex flex-wrap items-center gap-1"
                                    >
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
                                                size-class="size-3.5"
                                                inherit-color
                                            />
                                            {{
                                                getQuickCommentStatusOption(
                                                    template.status,
                                                )?.label
                                            }}
                                        </span>
                                        <span
                                            v-for="paramName in template.parameter_names"
                                            :key="paramName"
                                            class="inline-flex items-center rounded border border-border bg-muted/60 px-1.5 py-0.5 text-[10px] font-medium text-foreground"
                                        >
                                            {{ paramName }}
                                        </span>
                                    </div>
                                    <span class="leading-snug text-foreground">
                                        {{ template.body }}
                                    </span>
                                </button>

                                <p
                                    v-if="filteredTemplates.length === 0"
                                    class="px-2 py-3 text-center text-xs text-muted-foreground"
                                >
                                    Nenhum comentário encontrado.
                                </p>
                            </div>
                        </div>
                    </div>

                    <p
                        v-if="loadError"
                        class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700 dark:border-red-900 dark:bg-red-950/30 dark:text-red-300"
                    >
                        {{ loadError }}
                    </p>

                    <div
                        v-if="
                            templatesLoaded &&
                            templates.length === 0 &&
                            !showManager
                        "
                        class="flex flex-col items-center justify-between gap-2 rounded-xl border border-dashed border-border p-3 text-center text-xs text-muted-foreground sm:flex-row sm:text-left"
                    >
                        <span>
                            Nenhum comentário salvo ainda. Cadastre comentários
                            padrão para agilizar o preenchimento.
                        </span>
                        <button
                            type="button"
                            class="shrink-0 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-1.5 text-xs font-semibold text-emerald-700 transition hover:bg-emerald-500/20 dark:text-emerald-300"
                            @click="openManagerAndCreate"
                        >
                            Criar primeiro comentário
                        </button>
                    </div>
                </div>

                <!-- Prévia ao vivo -->
                <div
                    v-if="selectedTemplate"
                    data-test="quick-comment-preview"
                    class="rounded-xl border border-border bg-muted/40 px-4 py-3 text-xs text-foreground"
                >
                    <p
                        class="mb-1 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        Prévia no editor
                    </p>
                    <p class="leading-relaxed">
                        <img
                            v-if="selectedStatusOption"
                            :src="selectedStatusOption.iconSrc"
                            :alt="selectedStatusOption.iconAlt"
                            width="20"
                            height="20"
                            class="siac-marcador"
                        />
                        <strong v-if="formattedParametersPreview">
                            {{ formattedParametersPreview }}
                        </strong>
                        <span v-if="formattedParametersPreview">: </span>
                        <span>{{ selectedTemplate.body }}</span>
                    </p>
                    <p
                        v-if="matchedSelection.unmatchedNames.length > 0"
                        class="mt-1.5 text-[11px] text-muted-foreground"
                    >
                        Parâmetros não vinculados neste sistema:
                        {{ matchedSelection.unmatchedNames.join(', ') }}
                    </p>
                </div>

                <!-- Opção abaixo para gerenciar (listagem + criar/editar/excluir) -->
                <div class="border-t border-border pt-4">
                    <button
                        type="button"
                        data-test="quick-comment-toggle-manager"
                        :aria-expanded="showManager"
                        class="flex w-full items-center justify-between gap-3 rounded-xl border border-border bg-muted/25 px-4 py-2.5 text-left text-xs transition hover:bg-muted/50"
                        @click="toggleManager"
                    >
                        <span
                            class="flex items-center gap-2 font-semibold text-foreground"
                        >
                            <SlidersHorizontal
                                class="size-3.5 text-muted-foreground"
                            />
                            <span>Gerenciar comentários salvos</span>
                            <span
                                v-if="templatesLoaded"
                                class="rounded-full bg-muted px-2 py-0.5 text-[10px] font-medium text-muted-foreground"
                            >
                                {{ templates.length }}
                            </span>
                        </span>
                        <span
                            class="inline-flex items-center gap-1.5 text-[11px] text-muted-foreground"
                        >
                            <span>{{
                                showManager
                                    ? 'Ocultar'
                                    : 'Criar, editar ou excluir'
                            }}</span>
                            <ChevronDown
                                class="size-3.5 transition-transform"
                                :class="showManager ? 'rotate-180' : ''"
                            />
                        </span>
                    </button>

                    <div v-if="showManager" class="mt-4">
                        <ReportQuickCommentManager
                            ref="managerRef"
                            :team-slug="teamSlug"
                            :parameters="parameters"
                            :templates="templates"
                            :selected-template-id="selectedTemplateId"
                            :is-loading-templates="isLoadingTemplates"
                            @created="handleTemplateCreated"
                            @updated="handleTemplateUpdated"
                            @deleted="handleTemplateDeleted"
                            @select="selectTemplate"
                        />
                    </div>
                </div>
            </div>

            <!-- Rodapé -->
            <div
                class="flex items-center justify-end gap-2 rounded-b-2xl border-t border-border bg-muted/20 px-6 py-3.5"
            >
                <button
                    type="button"
                    class="rounded-lg border border-border bg-background px-4 py-2 text-xs font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground"
                    @click="handleClose"
                >
                    Cancelar
                </button>
                <button
                    type="button"
                    data-test="quick-comment-submit"
                    :disabled="!canSubmit"
                    class="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white shadow-xs transition hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
                    @click="handleSubmit"
                >
                    <Send class="size-3.5" />
                    Enviar
                </button>
            </div>
        </div>
    </div>
</template>
