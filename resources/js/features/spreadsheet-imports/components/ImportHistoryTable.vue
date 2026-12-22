<script setup lang="ts">
import {
    AlertCircle,
    ChevronLeft,
    ChevronRight,
    Download,
    Eye,
    FileSpreadsheet,
    RefreshCw,
    RotateCcw,
    Search,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import ImportBatchDetailsDialog from '@/features/spreadsheet-imports/components/ImportBatchDetailsDialog.vue';
import type {
    PreviewResponse,
    SpreadsheetImportBatchItem,
} from '@/features/spreadsheet-imports/types';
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
import {
    formatBrazilianDate,
    formatBrazilianDateTime,
} from '@/shared/lib/utils';

const props = withDefaults(
    defineProps<{
        batches:
            | {
                  data: SpreadsheetImportBatchItem[];
                  current_page?: number;
                  last_page?: number;
                  per_page?: number;
                  from?: number | null;
                  to?: number | null;
                  total?: number;
                  links?: Array<{
                      url: string | null;
                      label: string;
                      active: boolean;
                  }>;
              }
            | SpreadsheetImportBatchItem[];
        isReverting: boolean;
        currentTeamSlug?: string;
        showTeamColumn?: boolean;
        search?: string;
        status?: string;
        isLoading?: boolean;
    }>(),
    {
        currentTeamSlug: '',
        showTeamColumn: false,
        search: '',
        status: 'all',
        isLoading: false,
    },
);

const batchList = computed<SpreadsheetImportBatchItem[]>(() => {
    if (Array.isArray(props.batches)) {
        return props.batches;
    }

    return props.batches?.data ?? [];
});

const currentPage = computed(() =>
    Array.isArray(props.batches) ? 1 : (props.batches?.current_page ?? 1),
);

const lastPage = computed(() =>
    Array.isArray(props.batches) ? 1 : (props.batches?.last_page ?? 1),
);

const totalItems = computed(() =>
    Array.isArray(props.batches)
        ? props.batches.length
        : (props.batches?.total ?? batchList.value.length),
);

const rangeFrom = computed(() => {
    if (Array.isArray(props.batches)) {
        return batchList.value.length > 0 ? 1 : 0;
    }

    return props.batches?.from ?? (batchList.value.length > 0 ? 1 : 0);
});

const rangeTo = computed(() => {
    if (Array.isArray(props.batches)) {
        return batchList.value.length;
    }

    return props.batches?.to ?? batchList.value.length;
});

const hasActiveFilters = computed(
    () => props.search.trim() !== '' || props.status !== 'all',
);

const visiblePages = computed<Array<number | 'ellipsis'>>(() => {
    const total = lastPage.value;
    const current = currentPage.value;

    if (total <= 7) {
        return Array.from({ length: total }, (_, idx) => idx + 1);
    }

    const pages: Array<number | 'ellipsis'> = [1];

    let start = Math.max(2, current - 1);
    let end = Math.min(total - 1, current + 1);

    if (current <= 3) {
        start = 2;
        end = 4;
    } else if (current >= total - 2) {
        start = total - 3;
        end = total - 1;
    }

    if (start > 2) {
        pages.push('ellipsis');
    }

    for (let page = start; page <= end; page++) {
        pages.push(page);
    }

    if (end < total - 1) {
        pages.push('ellipsis');
    }

    pages.push(total);

    return pages;
});

const emit = defineEmits<{
    (e: 'revert', batchId: number): void;
    (e: 'search', value: string): void;
    (e: 'status-change', value: string): void;
    (e: 'page-change', page: number): void;
    (e: 'clear-filters'): void;
}>();

const searchInput = ref(props.search);
let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null;

watch(
    () => props.search,
    (newSearch) => {
        if (newSearch !== searchInput.value) {
            searchInput.value = newSearch;
        }
    },
);

onBeforeUnmount(() => {
    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer);
    }
});

function handleSearchInput(value: string | number) {
    const text = String(value);
    searchInput.value = text;

    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer);
    }

    searchDebounceTimer = setTimeout(() => {
        emit('search', text.trim());
    }, 300);
}

function submitSearchImmediately() {
    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer);
        searchDebounceTimer = null;
    }

    emit('search', searchInput.value.trim());
}

function clearSearchInput() {
    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer);
        searchDebounceTimer = null;
    }

    searchInput.value = '';
    emit('search', '');
}

function handleStatusChange(event: Event) {
    const value = (event.target as HTMLSelectElement).value;
    emit('status-change', value);
}

function goToPage(page: number) {
    if (
        props.isLoading ||
        page < 1 ||
        page > lastPage.value ||
        page === currentPage.value
    ) {
        return;
    }

    emit('page-change', page);
}

const batchToRevert = ref<SpreadsheetImportBatchItem | null>(null);
const isConfirmOpen = ref(false);

// Details Dialog State
const isDetailsOpen = ref(false);
const selectedBatchForDetails = ref<SpreadsheetImportBatchItem | null>(null);
const detailsPreview = ref<PreviewResponse | null>(null);
const isLoadingDetails = ref(false);

function openRevertDialog(batch: SpreadsheetImportBatchItem) {
    batchToRevert.value = batch;
    isConfirmOpen.value = true;
}

function handleConfirmRevert() {
    if (batchToRevert.value) {
        emit('revert', batchToRevert.value.id);
        isConfirmOpen.value = false;
    }
}

function getTeamSlug(batch: SpreadsheetImportBatchItem): string {
    return batch.team?.slug || props.currentTeamSlug || 'innova';
}

function getBatchReferenceDates(batch: SpreadsheetImportBatchItem): string[] {
    if (
        Array.isArray(batch.reference_dates) &&
        batch.reference_dates.length > 0
    ) {
        return batch.reference_dates;
    }

    if (batch.reference_date) {
        return [batch.reference_date];
    }

    return [];
}

function formatReferenceDatesTooltip(dates: string[]): string {
    const formatted = dates.map((d) => formatBrazilianDate(d));

    if (formatted.length <= 20) {
        return formatted.join(', ');
    }

    return `${formatted.slice(0, 20).join(', ')} ... (+${formatted.length - 20} datas)`;
}

function getDownloadUrl(batch: SpreadsheetImportBatchItem): string {
    return `/${getTeamSlug(batch)}/importacao-planilhas/lotes/${batch.id}/download`;
}

async function openDetailsDialog(batch: SpreadsheetImportBatchItem) {
    selectedBatchForDetails.value = batch;
    detailsPreview.value = null;
    isDetailsOpen.value = true;
    isLoadingDetails.value = true;

    try {
        const teamSlug = getTeamSlug(batch);
        const response = await fetch(
            `/${teamSlug}/importacao-planilhas/lotes/${batch.id}/itens`,
            {
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN':
                        (
                            document.querySelector(
                                'meta[name="csrf-token"]',
                            ) as HTMLMetaElement
                        )?.content || '',
                },
            },
        );

        const res = await response.json();

        if (res.success && res.preview) {
            detailsPreview.value = res.preview;
        } else {
            toast.error(res.message || 'Erro ao carregar os itens do lote.');
        }
    } catch {
        toast.error('Erro de conexão ao carregar itens do lote.');
    } finally {
        isLoadingDetails.value = false;
    }
}
</script>

<template>
    <div class="space-y-4">
        <!-- Search and Filter Toolbar -->
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <div class="relative flex-1 sm:max-w-md">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    :model-value="searchInput"
                    type="text"
                    placeholder="Buscar por arquivo, modelo, operador ou data (dd/mm/aaaa)..."
                    class="h-9 pr-8 pl-9 text-xs"
                    @update:model-value="handleSearchInput"
                    @keydown.enter.prevent="submitSearchImmediately"
                />
                <button
                    v-if="searchInput"
                    type="button"
                    class="absolute top-1/2 right-2.5 -translate-y-1/2 rounded p-0.5 text-muted-foreground transition-colors hover:text-foreground"
                    title="Limpar busca"
                    @click="clearSearchInput"
                >
                    <X class="h-3.5 w-3.5" />
                </button>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <select
                    :value="status"
                    aria-label="Filtrar por status"
                    class="h-9 rounded-md border border-input bg-background px-3 text-xs font-medium shadow-xs focus:ring-1 focus:ring-ring focus:outline-none"
                    @change="handleStatusChange"
                >
                    <option value="all">Todos os status</option>
                    <option value="completed">Concluído</option>
                    <option value="reverted">Revertido</option>
                    <option value="failed">Falhou</option>
                </select>

                <Button
                    v-if="hasActiveFilters"
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="h-9 gap-1.5 text-xs text-muted-foreground hover:text-foreground"
                    :disabled="isLoading"
                    @click="emit('clear-filters')"
                >
                    <X class="h-3.5 w-3.5" />
                    Limpar filtros
                </Button>

                <span
                    v-if="isLoading"
                    class="inline-flex items-center gap-1.5 text-xs text-muted-foreground"
                >
                    <RefreshCw class="h-3.5 w-3.5 animate-spin" />
                    Carregando...
                </span>
            </div>
        </div>

        <div
            :class="[
                'overflow-hidden rounded-lg border bg-card transition-opacity',
                isLoading ? 'opacity-70' : '',
            ]"
        >
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left text-xs">
                    <thead
                        class="bg-muted/50 text-[11px] font-semibold tracking-wider text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="border-b p-3">Data / Hora Importação</th>
                            <th v-if="showTeamColumn" class="border-b p-3">
                                Empresa
                            </th>
                            <th class="border-b p-3">Arquivo</th>
                            <th class="border-b p-3">Modelo Utilizado</th>
                            <th class="border-b p-3">Operador</th>
                            <th class="border-b p-3 text-center">Data Ref.</th>
                            <th
                                class="border-b p-3 text-center"
                                title="Valores numéricos válidos em relação ao total de dados importados"
                            >
                                Medições (Valores / Dados)
                            </th>
                            <th class="border-b p-3 text-center">Status</th>
                            <th class="border-b p-3 text-right">Ações</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr
                            v-for="batch in batchList"
                            :key="batch.id"
                            class="transition-colors hover:bg-muted/20"
                        >
                            <td class="p-3 text-muted-foreground tabular-nums">
                                {{ formatBrazilianDateTime(batch.created_at) }}
                            </td>
                            <td v-if="showTeamColumn" class="p-3">
                                <span
                                    class="inline-flex rounded bg-muted px-2 py-0.5 text-[11px] font-medium text-foreground"
                                >
                                    {{ batch.team?.name || '-' }}
                                </span>
                            </td>
                            <td class="p-3 font-medium text-foreground">
                                <div class="flex items-center gap-1.5">
                                    <a
                                        v-if="batch.file_path"
                                        :href="getDownloadUrl(batch)"
                                        download
                                        class="inline-flex items-center gap-1 font-medium text-primary hover:underline"
                                        :title="`Clique para baixar: ${batch.file_name}`"
                                    >
                                        <FileSpreadsheet
                                            class="h-3.5 w-3.5 text-primary/80"
                                        />
                                        <span>{{ batch.file_name }}</span>
                                        <Download
                                            class="h-3 w-3 text-muted-foreground hover:text-primary"
                                        />
                                    </a>
                                    <span
                                        v-else
                                        class="text-foreground"
                                        :title="'Arquivo físico original não disponível'"
                                    >
                                        {{ batch.file_name }}
                                    </span>
                                </div>
                            </td>
                            <td class="p-3 text-muted-foreground">
                                {{ batch.template?.name || 'Modelo removido' }}
                            </td>
                            <td class="p-3 text-muted-foreground">
                                {{ batch.user?.name || '-' }}
                            </td>
                            <td
                                class="p-3 text-center text-muted-foreground tabular-nums"
                            >
                                <template
                                    v-if="
                                        getBatchReferenceDates(batch).length ===
                                        0
                                    "
                                >
                                    -
                                </template>
                                <template
                                    v-else-if="
                                        getBatchReferenceDates(batch).length ===
                                        1
                                    "
                                >
                                    {{
                                        formatBrazilianDate(
                                            getBatchReferenceDates(batch)[0],
                                        )
                                    }}
                                </template>
                                <div
                                    v-else-if="
                                        getBatchReferenceDates(batch).length ===
                                        2
                                    "
                                    class="flex flex-col items-center gap-0.5 leading-tight"
                                >
                                    <span
                                        v-for="refDate in getBatchReferenceDates(
                                            batch,
                                        )"
                                        :key="refDate"
                                        class="text-[11px] font-medium text-foreground/90"
                                    >
                                        {{ formatBrazilianDate(refDate) }}
                                    </span>
                                </div>
                                <div
                                    v-else
                                    class="flex flex-col items-center gap-0.5 leading-tight"
                                    :title="
                                        formatReferenceDatesTooltip(
                                            getBatchReferenceDates(batch),
                                        )
                                    "
                                >
                                    <span
                                        class="text-[11px] font-medium whitespace-nowrap text-foreground/90"
                                    >
                                        {{
                                            formatBrazilianDate(
                                                getBatchReferenceDates(
                                                    batch,
                                                )[0],
                                            )
                                        }}
                                        –
                                        {{
                                            formatBrazilianDate(
                                                getBatchReferenceDates(batch)[
                                                    getBatchReferenceDates(
                                                        batch,
                                                    ).length - 1
                                                ],
                                            )
                                        }}
                                    </span>
                                    <span
                                        class="inline-flex rounded-full bg-primary/10 px-1.5 py-0.5 text-[10px] font-semibold text-primary"
                                    >
                                        {{
                                            getBatchReferenceDates(batch).length
                                        }}
                                        datas
                                    </span>
                                </div>
                            </td>
                            <td class="p-3 text-center tabular-nums">
                                <div
                                    v-if="
                                        batch.filled_values_count !== null &&
                                        batch.filled_values_count !== undefined
                                    "
                                    class="flex flex-col items-center leading-tight"
                                    :title="`${batch.filled_values_count} valores válidos de ${batch.saved_values_count} dados importados no total`"
                                >
                                    <span
                                        :class="[
                                            'font-bold',
                                            batch.filled_values_count === 0 &&
                                            batch.saved_values_count > 0
                                                ? 'text-amber-600 dark:text-amber-400'
                                                : 'text-foreground',
                                        ]"
                                    >
                                        {{ batch.filled_values_count }}
                                        <span
                                            class="text-[10px] font-normal text-muted-foreground"
                                            >valores</span
                                        >
                                    </span>
                                    <span
                                        class="text-[10px] text-muted-foreground"
                                    >
                                        {{ batch.saved_values_count }}
                                        dados
                                    </span>
                                </div>
                                <span v-else class="font-bold text-foreground">
                                    {{ batch.saved_values_count }}
                                </span>
                            </td>
                            <td class="p-3 text-center">
                                <span
                                    v-if="batch.status === 'completed'"
                                    class="inline-flex items-center rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-[10px] font-medium text-emerald-700 dark:text-emerald-400"
                                >
                                    Concluído
                                </span>
                                <span
                                    v-else-if="batch.status === 'reverted'"
                                    class="inline-flex items-center rounded-full bg-zinc-500/15 px-2.5 py-0.5 text-[10px] font-medium text-zinc-600 dark:text-zinc-400"
                                    :title="`Revertido por ${batch.reverted_by?.name ?? ''} em ${formatBrazilianDateTime(batch.reverted_at)}`"
                                >
                                    Revertido
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center rounded-full bg-rose-500/15 px-2.5 py-0.5 text-[10px] font-medium text-rose-700 dark:text-rose-400"
                                >
                                    Falhou
                                </span>
                            </td>
                            <td class="p-3 text-right">
                                <div
                                    class="flex items-center justify-end gap-1.5"
                                >
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        class="h-7 px-2 text-xs"
                                        title="Visualizar medições importadas"
                                        @click="openDetailsDialog(batch)"
                                    >
                                        <Eye class="mr-1 h-3 w-3" />
                                        Ver Dados
                                    </Button>
                                    <Button
                                        v-if="batch.status === 'completed'"
                                        variant="outline"
                                        size="sm"
                                        class="h-7 text-xs text-destructive hover:bg-destructive hover:text-destructive-foreground"
                                        :disabled="isReverting"
                                        @click="openRevertDialog(batch)"
                                    >
                                        <RotateCcw class="mr-1 h-3 w-3" />
                                        Reverter
                                    </Button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="batchList.length === 0">
                            <td
                                :colspan="showTeamColumn ? 9 : 8"
                                class="p-8 text-center text-muted-foreground"
                            >
                                <div class="flex flex-col items-center gap-2">
                                    <span>
                                        {{
                                            hasActiveFilters
                                                ? 'Nenhum envio encontrado para os filtros aplicados.'
                                                : 'Nenhum histórico de importação encontrado para esta seleção.'
                                        }}
                                    </span>
                                    <Button
                                        v-if="hasActiveFilters"
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        class="h-7 text-xs"
                                        @click="emit('clear-filters')"
                                    >
                                        Limpar busca e filtros
                                    </Button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination Footer -->
            <div
                v-if="totalItems > 0"
                class="flex flex-col gap-3 border-t bg-muted/20 px-4 py-3 text-xs sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="text-muted-foreground tabular-nums">
                    Mostrando
                    <strong class="text-foreground">{{ rangeFrom }}</strong
                    >–<strong class="text-foreground">{{ rangeTo }}</strong>
                    de
                    <strong class="text-foreground">{{ totalItems }}</strong>
                    {{ totalItems === 1 ? 'envio' : 'envios' }}
                </div>

                <div
                    v-if="lastPage > 1"
                    class="flex flex-wrap items-center gap-1"
                >
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="h-8 gap-1 px-2.5 text-xs"
                        :disabled="currentPage <= 1 || isLoading"
                        @click="goToPage(currentPage - 1)"
                    >
                        <ChevronLeft class="h-3.5 w-3.5" />
                        <span>Anterior</span>
                    </Button>

                    <template
                        v-for="(pageItem, index) in visiblePages"
                        :key="`${pageItem}-${index}`"
                    >
                        <span
                            v-if="pageItem === 'ellipsis'"
                            class="px-2 text-muted-foreground select-none"
                        >
                            …
                        </span>
                        <Button
                            v-else
                            type="button"
                            :variant="
                                pageItem === currentPage ? 'default' : 'outline'
                            "
                            size="sm"
                            class="h-8 min-w-8 px-2 text-xs tabular-nums"
                            :disabled="isLoading"
                            @click="goToPage(pageItem)"
                        >
                            {{ pageItem }}
                        </Button>
                    </template>

                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="h-8 gap-1 px-2.5 text-xs"
                        :disabled="currentPage >= lastPage || isLoading"
                        @click="goToPage(currentPage + 1)"
                    >
                        <span>Próxima</span>
                        <ChevronRight class="h-3.5 w-3.5" />
                    </Button>
                </div>
            </div>
        </div>

        <!-- Details Dialog -->
        <ImportBatchDetailsDialog
            :open="isDetailsOpen"
            :file-name="selectedBatchForDetails?.file_name || ''"
            :file-path="selectedBatchForDetails?.file_path"
            :download-url="
                selectedBatchForDetails?.file_path
                    ? getDownloadUrl(selectedBatchForDetails)
                    : null
            "
            :preview="detailsPreview"
            :is-loading="isLoadingDetails"
            @update:open="isDetailsOpen = $event"
        />

        <!-- Revert Confirmation Dialog -->
        <Dialog :open="isConfirmOpen" @update:open="isConfirmOpen = $event">
            <DialogContent class="sm:max-w-[440px]">
                <DialogHeader>
                    <DialogTitle
                        class="flex items-center gap-2 text-destructive"
                    >
                        <AlertCircle class="h-5 w-5" />
                        <span>Reverter Lote de Importação?</span>
                    </DialogTitle>
                    <DialogDescription>
                        Esta ação irá desfazer todas as
                        <strong>{{ batchToRevert?.saved_values_count }}</strong>
                        medições importadas a partir do arquivo
                        <strong class="text-foreground">{{
                            batchToRevert?.file_name
                        }}</strong
                        >. Registros atualizados voltarão ao seu valor anterior
                        e novos registros criados por este lote serão removidos.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button
                        variant="outline"
                        size="sm"
                        type="button"
                        @click="isConfirmOpen = false"
                    >
                        Cancelar
                    </Button>
                    <Button
                        variant="destructive"
                        size="sm"
                        type="button"
                        :disabled="isReverting"
                        @click="handleConfirmRevert"
                    >
                        Confirmar Reversão
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
