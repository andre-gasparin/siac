<script setup lang="ts">
import { ChevronDown, MessageSquare, Pencil, Plus, User } from '@lucide/vue';
import { nextTick, ref } from 'vue';
import { formatDateTimeBr } from '@/features/reports/reportMetrics';

export interface ReportCommentRevisionEntry {
    id: number;
    body: string;
    created_at: string | null;
}

export interface ClientReportCommentItem {
    id: number;
    author: string;
    body: string;
    is_consucal: boolean;
    is_own?: boolean;
    created_at: string;
    updated_at?: string | null;
    notified_at?: string | null;
    history?: ReportCommentRevisionEntry[];
}

const props = withDefaults(
    defineProps<{
        systemId: number;
        reportItemId: number;
        comments: ClientReportCommentItem[];
        isOpen: boolean;
        isComposing: boolean;
        isSubmitting: boolean;
        canEdit?: boolean;
        unreadCount?: number;
        feedbackMessage?: string;
    }>(),
    {
        canEdit: false,
        unreadCount: 0,
        feedbackMessage: '',
    },
);

const emit = defineEmits<{
    toggleOpen: [];
    toggleCompose: [];
    cancelCompose: [];
    submitComment: [body: string];
    updateComment: [commentId: number, body: string];
}>();

const draftBody = ref('');
const editingCommentId = ref<number | null>(null);
const textareaRef = ref<HTMLTextAreaElement | null>(null);

function formatCommentTimestamp(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    const parsed = new Date(value);

    if (Number.isNaN(parsed.getTime())) {
        return formatDateTimeBr(value);
    }

    const day = String(parsed.getDate()).padStart(2, '0');
    const month = String(parsed.getMonth() + 1).padStart(2, '0');
    const year = parsed.getFullYear();
    const hours = String(parsed.getHours()).padStart(2, '0');
    const minutes = String(parsed.getMinutes()).padStart(2, '0');

    return `${day}/${month}/${year} · ${hours}h${minutes}`;
}

async function handleToggleCompose(): Promise<void> {
    if (editingCommentId.value !== null) {
        editingCommentId.value = null;
        draftBody.value = '';
    }

    emit('toggleCompose');
    await nextTick();
    textareaRef.value?.focus();
}

async function startEdit(comment: ClientReportCommentItem): Promise<void> {
    editingCommentId.value = comment.id;
    draftBody.value = comment.body;

    if (!props.isComposing) {
        emit('toggleCompose');
    }

    await nextTick();
    textareaRef.value?.focus();
}

function handleCancel(): void {
    editingCommentId.value = null;
    draftBody.value = '';
    emit('cancelCompose');
}

function handleSubmit(): void {
    const trimmed = draftBody.value.trim();

    if (!trimmed || props.isSubmitting) {
        return;
    }

    if (editingCommentId.value !== null) {
        emit('updateComment', editingCommentId.value, trimmed);

        return;
    }

    emit('submitComment', trimmed);
}

function resetDraft(): void {
    editingCommentId.value = null;
    draftBody.value = '';
}

defineExpose({
    resetDraft,
});
</script>

<template>
    <div
        data-test="block-comments-section"
        class="border-t border-[var(--report-interaction-border)] bg-[var(--report-interaction-bg)] px-3.5 py-1.5 lg:px-4"
        :class="
            unreadCount > 0
                ? 'border-l-[3px] border-l-[var(--report-interaction-count)] pl-2.5 lg:pl-3'
                : ''
        "
    >
        <div
            class="flex min-h-[26px] flex-wrap items-center justify-between gap-2"
        >
            <button
                type="button"
                data-test="block-comments-toggle"
                :aria-expanded="isOpen"
                class="inline-flex items-center gap-1.5 py-0.5 text-[11px] leading-tight font-medium text-[var(--report-interaction-ink)] transition hover:text-primary"
                @click="emit('toggleOpen')"
            >
                <MessageSquare
                    class="size-3.5 text-[var(--report-interaction-ink)] opacity-80"
                />
                <span>Comentários / Respostas</span>
                <strong
                    class="font-semibold text-[var(--report-interaction-ink)] tabular-nums"
                >
                    ({{ comments.length }})
                </strong>
                <span
                    v-if="unreadCount > 0"
                    data-test="block-comments-unread-badge"
                    class="rounded-full border border-[var(--report-interaction-border)] bg-card px-1.5 py-0.5 text-[10px] font-bold text-[var(--report-interaction-ink)]"
                >
                    {{ unreadCount }} novo(s)
                </span>
                <ChevronDown
                    class="size-3.5 text-[var(--report-interaction-ink)] opacity-80 transition-transform duration-200"
                    :class="isOpen ? 'rotate-180' : ''"
                />
            </button>

            <button
                type="button"
                data-test="block-comments-compose-btn"
                class="inline-flex items-center gap-1 rounded-md border border-[var(--report-interaction-border)] bg-card px-2 py-0.5 text-[10.5px] font-semibold text-[var(--report-interaction-ink)] transition hover:bg-[var(--report-interaction-hover)]"
                @click="handleToggleCompose"
            >
                <Plus class="size-3 opacity-80" />
                <span>Comentar</span>
            </button>
        </div>

        <div v-if="isOpen" class="mt-2 space-y-2 pb-1">
            <div
                v-if="comments.length === 0"
                class="py-2 text-xs text-muted-foreground"
            >
                Nenhuma interação registrada.
            </div>

            <article
                v-for="comment in comments"
                :key="comment.id"
                :data-test="`report-comment-entry-${comment.id}`"
                class="rounded-r-md border border-l-2 border-[var(--report-interaction-border)] bg-card px-3 py-2 text-xs"
                :class="
                    comment.is_consucal
                        ? 'border-l-primary'
                        : 'border-l-[var(--report-interaction-count)]'
                "
            >
                <div class="flex items-start gap-2.5">
                    <div
                        class="flex size-[35px] shrink-0 items-center justify-center rounded-full"
                        :class="
                            comment.is_consucal
                                ? 'bg-[#e0e8f0] text-[#426982] dark:bg-[#344552] dark:text-[#bed5e8]'
                                : 'bg-[#dde8df] text-[#526c5c] dark:bg-[#35433b] dark:text-[#b7cbbd]'
                        "
                        :title="comment.author"
                        aria-hidden="true"
                    >
                        <User class="size-[18px]" />
                    </div>

                    <div class="min-w-0 flex-1">
                        <div
                            class="flex flex-wrap items-center justify-between gap-2 text-[11px]"
                        >
                            <div class="flex flex-wrap items-baseline gap-1.5">
                                <strong class="font-semibold text-foreground">
                                    {{ comment.author }}
                                </strong>
                                <span class="font-normal text-muted-foreground">
                                    {{
                                        comment.is_consucal
                                            ? 'Consucal'
                                            : 'Cliente'
                                    }}
                                </span>
                            </div>

                            <time class="text-[11px] text-muted-foreground">
                                {{
                                    formatCommentTimestamp(
                                        comment.history?.length
                                            ? (comment.updated_at ??
                                                  comment.created_at)
                                            : comment.created_at,
                                    )
                                }}
                            </time>
                        </div>

                        <p
                            class="mt-1 break-words whitespace-pre-wrap text-foreground/95"
                        >
                            {{ comment.body }}
                        </p>

                        <details
                            v-if="comment.history && comment.history.length > 0"
                            :data-test="`report-comment-history-${comment.id}`"
                            class="mt-2 text-[11px] text-muted-foreground"
                        >
                            <summary
                                class="cursor-pointer font-medium select-none hover:text-foreground"
                            >
                                Editado · histórico ({{
                                    comment.history.length
                                }})
                            </summary>
                            <div class="mt-1.5 space-y-1.5">
                                <div
                                    v-for="revision in comment.history"
                                    :key="revision.id"
                                    class="border-l border-border pl-2.5"
                                >
                                    <small
                                        class="block text-[10.5px] text-muted-foreground"
                                    >
                                        {{
                                            formatCommentTimestamp(
                                                revision.created_at,
                                            )
                                        }}
                                    </small>
                                    <p
                                        class="mt-0.5 break-words whitespace-pre-wrap text-foreground/80"
                                    >
                                        {{ revision.body }}
                                    </p>
                                </div>
                            </div>
                        </details>

                        <div
                            v-if="canEdit && comment.is_own"
                            class="mt-1.5 flex items-center"
                        >
                            <button
                                type="button"
                                :data-test="`edit-comment-btn-${comment.id}`"
                                class="inline-flex items-center gap-1 text-[11px] font-medium text-primary hover:underline"
                                @click="startEdit(comment)"
                            >
                                <Pencil class="size-3" />
                                <span>Editar comentário</span>
                            </button>
                        </div>
                    </div>
                </div>
            </article>
        </div>

        <form
            v-if="isComposing"
            data-test="block-comments-form"
            class="mt-2 space-y-2 pb-1"
            @submit.prevent="handleSubmit"
        >
            <div
                v-if="editingCommentId !== null"
                class="flex items-center justify-between text-[11px] font-medium text-primary"
            >
                <span>Editando comentário</span>
            </div>
            <textarea
                ref="textareaRef"
                v-model="draftBody"
                rows="3"
                maxlength="5000"
                placeholder="Escreva um comentário sobre este bloco..."
                class="block min-h-[78px] w-full resize-y rounded-md border border-input bg-card p-2.5 text-xs text-foreground placeholder:text-muted-foreground focus:ring-1 focus:ring-ring focus:outline-hidden"
            />
            <div class="flex flex-wrap items-center justify-end gap-2">
                <button
                    type="button"
                    class="rounded-md border border-border bg-card px-3 py-1.5 text-xs font-medium text-foreground transition hover:bg-muted"
                    @click="handleCancel"
                >
                    Cancelar
                </button>
                <button
                    type="submit"
                    data-test="block-comments-submit-btn"
                    :disabled="isSubmitting || !draftBody.trim()"
                    class="rounded-md bg-primary px-3.5 py-1.5 text-xs font-semibold text-primary-foreground transition hover:bg-primary/90 disabled:opacity-50"
                >
                    {{
                        isSubmitting
                            ? 'Salvando…'
                            : editingCommentId !== null
                              ? 'Salvar edição'
                              : 'Registrar comentário'
                    }}
                </button>
            </div>
        </form>

        <div
            v-if="feedbackMessage"
            role="status"
            data-test="block-comments-feedback"
            class="pt-1 pb-0.5 text-[11px] font-medium text-emerald-700 dark:text-emerald-400"
        >
            {{ feedbackMessage }}
        </div>
    </div>
</template>
