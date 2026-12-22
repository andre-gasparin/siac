<script setup lang="ts">
import { AlertCircle, CheckCircle2, Loader2, Square } from '@lucide/vue';
import { computed } from 'vue';
import type {
    CalculationCounts,
    ChunkStats,
    ImportedSampleRow,
    MigrationStatus,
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

const props = defineProps<{
    status: MigrationStatus;
    stepLabel: string;
    progressPercent: number;
    totalApiItems: number;
    stats: ChunkStats;
    calculations: CalculationCounts | null;
    errorMessage: string | null;
    samples: ImportedSampleRow[];
}>();

const emit = defineEmits<{
    (e: 'cancel'): void;
}>();

const isRunning = computed(
    () =>
        props.status === 'saving_mapping' ||
        props.status === 'migrating' ||
        props.status === 'recalculating',
);

function actionLabel(action: ImportedSampleRow['action']): string {
    switch (action) {
        case 'created':
            return 'Inserido';
        case 'updated':
            return 'Sobrescrito';
        default:
            return 'Ignorado';
    }
}

function actionVariant(
    action: ImportedSampleRow['action'],
): 'default' | 'secondary' | 'outline' {
    switch (action) {
        case 'created':
            return 'default';
        case 'updated':
            return 'secondary';
        default:
            return 'outline';
    }
}
</script>

<template>
    <Card>
        <CardHeader class="gap-2">
            <div
                class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex items-center gap-2">
                    <Loader2
                        v-if="isRunning"
                        class="size-5 animate-spin text-primary"
                    />
                    <CheckCircle2
                        v-else-if="status === 'completed'"
                        class="size-5 text-emerald-600"
                    />
                    <AlertCircle
                        v-else-if="status === 'error' || status === 'cancelled'"
                        class="size-5 text-amber-600"
                    />
                    <div>
                        <CardTitle class="text-base">
                            {{ stepLabel }}
                        </CardTitle>
                        <CardDescription>
                            Requisições pequenas, fatiadas e espaçadas para
                            manter a API legada rápida e estável.
                            <span v-if="totalApiItems > 0">
                                Encontrados na API:
                                {{ totalApiItems.toLocaleString('pt-BR') }}
                                registro(s).
                            </span>
                        </CardDescription>
                    </div>
                </div>

                <Button
                    v-if="isRunning"
                    type="button"
                    variant="destructive"
                    size="sm"
                    @click="emit('cancel')"
                >
                    <Square class="mr-1.5 size-3.5" />
                    Cancelar
                </Button>
            </div>

            <div class="space-y-1.5 pt-2">
                <div
                    class="flex items-center justify-between text-xs text-muted-foreground"
                >
                    <span>
                        {{ isRunning ? 'Migrando...' : 'Progresso' }}
                    </span>
                    <span class="font-medium text-foreground">
                        {{ progressPercent }}%
                    </span>
                </div>
                <div
                    class="h-3 w-full overflow-hidden rounded-full bg-secondary"
                >
                    <div
                        class="h-full rounded-full transition-all duration-300"
                        :class="[
                            status === 'error'
                                ? 'bg-destructive'
                                : status === 'completed'
                                  ? 'bg-emerald-600'
                                  : 'bg-primary',
                            isRunning ? 'animate-pulse' : '',
                        ]"
                        :style="{ width: `${progressPercent}%` }"
                    />
                </div>
            </div>
        </CardHeader>

        <CardContent class="space-y-4">
            <div
                v-if="errorMessage"
                class="rounded-md border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive"
            >
                {{ errorMessage }}
            </div>

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                <div class="rounded-md border p-3">
                    <div class="text-xs text-muted-foreground">
                        Lidos da API
                    </div>
                    <div class="mt-1 text-lg font-semibold">
                        {{ stats.scanned.toLocaleString('pt-BR') }}
                    </div>
                </div>
                <div class="rounded-md border p-3">
                    <div class="text-xs text-muted-foreground">Da empresa</div>
                    <div class="mt-1 text-lg font-semibold">
                        {{ stats.matched.toLocaleString('pt-BR') }}
                    </div>
                </div>
                <div class="rounded-md border p-3">
                    <div class="text-xs text-muted-foreground">Inseridos</div>
                    <div
                        class="mt-1 text-lg font-semibold text-emerald-600 dark:text-emerald-400"
                    >
                        {{ stats.created.toLocaleString('pt-BR') }}
                    </div>
                </div>
                <div class="rounded-md border p-3">
                    <div class="text-xs text-muted-foreground">
                        Sobrescritos
                    </div>
                    <div
                        class="mt-1 text-lg font-semibold text-blue-600 dark:text-blue-400"
                    >
                        {{ stats.updated.toLocaleString('pt-BR') }}
                    </div>
                </div>
                <div class="rounded-md border p-3">
                    <div class="text-xs text-muted-foreground">
                        Já existentes
                    </div>
                    <div class="mt-1 text-lg font-semibold">
                        {{ stats.skipped_existing.toLocaleString('pt-BR') }}
                    </div>
                </div>
                <div class="rounded-md border p-3">
                    <div class="text-xs text-muted-foreground">
                        Outras / Ignorados
                    </div>
                    <div
                        class="mt-1 text-lg font-semibold text-muted-foreground"
                    >
                        {{
                            (
                                stats.ignored_unmapped +
                                stats.ignored_invalid_date +
                                stats.ignored_null +
                                stats.ignored_duplicate_in_chunk
                            ).toLocaleString('pt-BR')
                        }}
                    </div>
                </div>
            </div>

            <div
                v-if="calculations"
                class="rounded-md border bg-muted/30 px-3 py-2 text-xs text-muted-foreground"
            >
                Parâmetros calculados atualizados:
                <strong class="text-foreground">{{
                    calculations.created
                }}</strong>
                criado(s),
                <strong class="text-foreground">{{
                    calculations.updated
                }}</strong>
                atualizado(s),
                <strong class="text-foreground">{{
                    calculations.removed
                }}</strong>
                removido(s).
            </div>

            <div v-if="samples.length > 0" class="space-y-2">
                <div class="text-xs font-medium text-muted-foreground">
                    Últimos registros processados (amostra)
                </div>
                <div class="max-h-60 overflow-auto rounded-md border">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b bg-muted/60 uppercase">
                            <tr>
                                <th class="px-3 py-2 font-medium">Data/Hora</th>
                                <th class="px-3 py-2 font-medium">Sistema</th>
                                <th class="px-3 py-2 font-medium">Parâmetro</th>
                                <th class="px-3 py-2 font-medium">Valor</th>
                                <th class="px-3 py-2 font-medium">Ação</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="(row, idx) in samples"
                                :key="`${row.measured_at_local}-${row.parameter_name}-${idx}`"
                            >
                                <td class="px-3 py-1.5 whitespace-nowrap">
                                    {{ row.measured_at_local }}
                                </td>
                                <td class="px-3 py-1.5">
                                    {{ row.system_name }}
                                </td>
                                <td class="px-3 py-1.5 font-medium">
                                    {{ row.parameter_name }}
                                </td>
                                <td class="px-3 py-1.5 font-mono">
                                    {{
                                        row.value === null ? 'NULL' : row.value
                                    }}
                                </td>
                                <td class="px-3 py-1.5">
                                    <Badge :variant="actionVariant(row.action)">
                                        {{ actionLabel(row.action) }}
                                    </Badge>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </CardContent>
    </Card>
</template>
