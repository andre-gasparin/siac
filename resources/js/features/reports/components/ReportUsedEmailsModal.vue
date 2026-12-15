<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Check, Loader2, Mail, Plus, Search, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import {
    store as storeRecipient,
    usedEmails as fetchUsedEmails,
} from '@/routes/reports/recipients';

export interface UsedEmailEntry {
    email: string;
    name: string;
    reports_count: number;
    last_used_at: string | null;
}

const props = defineProps<{
    show: boolean;
    teamSlug: string;
    reportId: number;
    activeEmails: string[];
}>();

const emit = defineEmits<{
    close: [];
}>();

const items = ref<UsedEmailEntry[]>([]);
const loading = ref(false);
const loadError = ref('');
const actionError = ref('');
const searchQuery = ref('');
const addingEmail = ref<string | null>(null);

const normalizedActiveEmails = computed(
    () =>
        new Set(props.activeEmails.map((email) => email.trim().toLowerCase())),
);

const filteredItems = computed(() => {
    const query = searchQuery.value.trim().toLowerCase();

    if (!query) {
        return items.value;
    }

    return items.value.filter(
        (item) =>
            item.email.toLowerCase().includes(query) ||
            item.name.toLowerCase().includes(query),
    );
});

const availableCount = computed(
    () =>
        items.value.filter(
            (item) =>
                !normalizedActiveEmails.value.has(
                    item.email.trim().toLowerCase(),
                ),
        ).length,
);

function isAlreadyAdded(email: string): boolean {
    return normalizedActiveEmails.value.has(email.trim().toLowerCase());
}

async function loadUsedEmails(): Promise<void> {
    if (!props.show) {
        return;
    }

    loading.value = true;
    loadError.value = '';
    actionError.value = '';

    try {
        const response = await fetch(
            fetchUsedEmails.url({
                current_team: props.teamSlug,
                report: props.reportId,
            }),
            {
                headers: { Accept: 'application/json' },
            },
        );

        if (!response.ok) {
            throw new Error('Falha ao carregar e-mails utilizados.');
        }

        const payload = (await response.json()) as {
            emails?: UsedEmailEntry[];
        };
        items.value = Array.isArray(payload.emails) ? payload.emails : [];
    } catch {
        items.value = [];
        loadError.value =
            'Não foi possível carregar os e-mails utilizados em outros relatórios.';
    } finally {
        loading.value = false;
    }
}

function handleAddUsedEmail(item: UsedEmailEntry): void {
    if (addingEmail.value !== null || isAlreadyAdded(item.email)) {
        return;
    }

    addingEmail.value = item.email;
    actionError.value = '';

    router.post(
        storeRecipient.url({
            current_team: props.teamSlug,
            report: props.reportId,
        }),
        {
            email: item.email,
            name: item.name || null,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => {
                actionError.value =
                    errors.email ||
                    errors.name ||
                    'Erro ao adicionar destinatário.';
            },
            onFinish: () => {
                addingEmail.value = null;
            },
        },
    );
}

watch(
    () => props.show,
    (isOpen) => {
        if (isOpen) {
            searchQuery.value = '';
            void loadUsedEmails();
        } else {
            actionError.value = '';
        }
    },
);
</script>

<template>
    <div
        v-if="show"
        data-test="used-emails-modal"
        class="fixed inset-0 z-[120] flex items-center justify-center bg-black/60 p-4 backdrop-blur-xs"
        @click.self="emit('close')"
    >
        <section
            class="flex max-h-[82vh] w-full max-w-xl flex-col rounded-2xl border border-border bg-card text-card-foreground shadow-2xl"
        >
            <!-- Cabeçalho -->
            <header
                class="flex items-start justify-between gap-4 border-b border-border/70 px-5 py-4"
            >
                <div>
                    <h3
                        class="text-sm font-semibold tracking-tight text-foreground"
                    >
                        E-mails utilizados
                    </h3>
                    <p class="mt-0.5 text-xs text-muted-foreground">
                        E-mails cadastrados em outros relatórios desta equipe.
                        Clique em <strong>+</strong> para adicionar à lista.
                    </p>
                </div>

                <button
                    type="button"
                    class="inline-flex size-8 items-center justify-center rounded-lg border border-border/70 bg-background text-muted-foreground transition hover:bg-muted hover:text-foreground"
                    title="Fechar"
                    @click="emit('close')"
                >
                    <X class="size-4" />
                </button>
            </header>

            <!-- Busca -->
            <div class="border-b border-border/60 px-5 py-3">
                <div class="relative">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                    />
                    <input
                        v-model="searchQuery"
                        type="search"
                        data-test="used-emails-search-input"
                        placeholder="Buscar por nome ou e-mail..."
                        class="h-8 w-full rounded-lg border border-input bg-background pr-3 pl-8 text-xs text-foreground placeholder:text-muted-foreground focus:ring-1 focus:ring-primary focus:outline-hidden"
                    />
                </div>
                <p
                    v-if="actionError"
                    class="mt-2 text-xs font-medium text-destructive"
                >
                    {{ actionError }}
                </p>
            </div>

            <!-- Lista -->
            <div class="flex-1 overflow-y-auto px-5 py-3">
                <div
                    v-if="loading"
                    class="flex items-center justify-center gap-2 py-10 text-xs text-muted-foreground"
                >
                    <Loader2 class="size-4 animate-spin" />
                    <span>Carregando e-mails utilizados...</span>
                </div>

                <div
                    v-else-if="loadError"
                    class="rounded-xl border border-destructive/30 bg-destructive/10 px-4 py-6 text-center text-xs text-destructive"
                >
                    {{ loadError }}
                </div>

                <div
                    v-else-if="filteredItems.length === 0"
                    class="flex flex-col items-center justify-center gap-2 py-10 text-center text-xs text-muted-foreground"
                >
                    <Mail class="size-5 opacity-50" />
                    <span v-if="items.length === 0">
                        Nenhum e-mail cadastrado em outros relatórios desta
                        equipe.
                    </span>
                    <span v-else>
                        Nenhum e-mail encontrado para "{{ searchQuery }}".
                    </span>
                </div>

                <ul v-else class="divide-y divide-border/60">
                    <li
                        v-for="item in filteredItems"
                        :key="item.email"
                        data-test="used-email-row"
                        class="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0"
                    >
                        <div class="min-w-0 flex-1">
                            <div
                                class="truncate text-xs font-semibold text-foreground"
                            >
                                {{ item.name || item.email }}
                            </div>
                            <div
                                class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] text-muted-foreground"
                            >
                                <span class="break-all">{{ item.email }}</span>
                                <span class="opacity-50">·</span>
                                <span>
                                    {{ item.reports_count }} relatório{{
                                        item.reports_count === 1 ? '' : 's'
                                    }}
                                </span>
                            </div>
                        </div>

                        <span
                            v-if="isAlreadyAdded(item.email)"
                            data-test="used-email-added-badge"
                            class="inline-flex h-7 shrink-0 items-center gap-1 rounded-lg bg-emerald-500/15 px-2.5 text-[11px] font-medium text-emerald-700 dark:text-emerald-300"
                        >
                            <Check class="size-3.5" />
                            <span>Adicionado</span>
                        </span>

                        <button
                            v-else
                            type="button"
                            data-test="add-used-email-button"
                            :disabled="addingEmail !== null"
                            :title="`Adicionar ${item.email}`"
                            class="inline-flex size-7 shrink-0 items-center justify-center rounded-lg border border-border bg-background text-foreground shadow-2xs transition hover:border-primary hover:bg-primary hover:text-primary-foreground disabled:opacity-50"
                            @click="handleAddUsedEmail(item)"
                        >
                            <Loader2
                                v-if="addingEmail === item.email"
                                class="size-3.5 animate-spin"
                            />
                            <Plus v-else class="size-3.5" />
                        </button>
                    </li>
                </ul>
            </div>

            <!-- Rodapé -->
            <footer
                class="flex items-center justify-between gap-3 border-t border-border/70 px-5 py-3"
            >
                <span class="text-[11px] text-muted-foreground">
                    {{ items.length }} e-mail{{ items.length === 1 ? '' : 's' }}
                    no histórico
                    <template v-if="items.length > 0">
                        · {{ availableCount }} disponíve{{
                            availableCount === 1 ? 'l' : 'is'
                        }}
                    </template>
                </span>

                <button
                    type="button"
                    data-test="close-used-emails-button"
                    class="inline-flex h-8 items-center rounded-lg border border-border bg-background px-3 text-xs font-medium text-foreground transition hover:bg-muted"
                    @click="emit('close')"
                >
                    Fechar
                </button>
            </footer>
        </section>
    </div>
</template>
