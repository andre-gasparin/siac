<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import { Pencil, X } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, useId, watch } from 'vue';
import CalculationOperand from '@/features/calculations/components/CalculationOperand.vue';
import CalculationParameterBadge from '@/features/calculations/components/CalculationParameterBadge.vue';
import type { CalculationSystem } from '@/features/calculations/types';
import { preview } from '@/routes/calculations';
import { Button } from '@/shared/components/ui/button';
import { Input } from '@/shared/components/ui/input';
import { Label } from '@/shared/components/ui/label';

const props = defineProps<{
    type: string;
    teamSlug?: string;
    destinationId?: number | null;
    primaryId?: number | null;
    secondaryId?: number | null;
    primaryMultiplier?: number | null;
    secondaryMultiplier?: number | null;
    resultMultiplier?: number | null;
    systems: CalculationSystem[];
    types?: Record<string, { label: string; formula: string }>;
}>();

const instanceId = useId();
const previewOpen = ref(false);
const primaryInput = ref<string | number>('');
const secondaryInput = ref<string | number>('');
const previewResult = ref<number | null>(null);
const hasCalculated = ref(false);
const previewError = ref('');
const isCalculating = ref(false);

const http = useHttp({
    type: '',
    primary: 0,
    secondary: 0,
    primary_multiplier: null as number | null,
    secondary_multiplier: null as number | null,
    result_multiplier: null as number | null,
});

let timer: ReturnType<typeof setTimeout> | undefined;
let version = 0;

function resolveParameterName(id?: number | null): string | null {
    if (!id) {
        return null;
    }

    for (const system of props.systems) {
        const parameter = system.parameters.find((item) => item.id === id);

        if (parameter) {
            return `${system.name} | ${parameter.name}`;
        }
    }

    return `Parâmetro #${id}`;
}

const destinationName = computed(() =>
    resolveParameterName(props.destinationId),
);
const primaryName = computed(() => resolveParameterName(props.primaryId));
const secondaryName = computed(() => resolveParameterName(props.secondaryId));

const hasResultMultiplier = computed(
    () =>
        props.resultMultiplier !== null && props.resultMultiplier !== undefined,
);

function parseNumber(value: string | number): number | null {
    if (typeof value === 'number') {
        return Number.isFinite(value) ? value : null;
    }

    const normalized = value.trim().replace(',', '.');

    if (normalized === '') {
        return null;
    }

    const parsed = Number(normalized);

    return Number.isFinite(parsed) ? parsed : null;
}

const formattedResult = computed(() => {
    if (previewResult.value === null) {
        return null;
    }

    return new Intl.NumberFormat('pt-BR', {
        maximumFractionDigits: 6,
    }).format(previewResult.value);
});

function resetPreviewState() {
    clearTimeout(timer);
    version++;
    primaryInput.value = '';
    secondaryInput.value = '';
    previewResult.value = null;
    hasCalculated.value = false;
    previewError.value = '';
    isCalculating.value = false;
}

function togglePreview() {
    previewOpen.value = !previewOpen.value;

    if (!previewOpen.value) {
        resetPreviewState();
    }
}

watch(
    [
        previewOpen,
        primaryInput,
        secondaryInput,
        () => props.type,
        () => props.primaryMultiplier,
        () => props.secondaryMultiplier,
        () => props.resultMultiplier,
        () => props.teamSlug,
    ],
    () => {
        clearTimeout(timer);
        const requestVersion = ++version;
        previewError.value = '';

        if (!previewOpen.value || !props.teamSlug) {
            isCalculating.value = false;

            return;
        }

        const primary = parseNumber(primaryInput.value);
        const secondary = parseNumber(secondaryInput.value);

        if (primary === null || secondary === null) {
            previewResult.value = null;
            hasCalculated.value = false;
            isCalculating.value = false;

            return;
        }

        const teamSlug = props.teamSlug;
        isCalculating.value = true;

        timer = setTimeout(async () => {
            http.type = props.type;
            http.primary = primary;
            http.secondary = secondary;
            http.primary_multiplier = props.primaryMultiplier ?? null;
            http.secondary_multiplier = props.secondaryMultiplier ?? null;
            http.result_multiplier = props.resultMultiplier ?? null;

            try {
                const response = (await http.post(
                    preview.url({ current_team: teamSlug }),
                )) as { result: number | null };

                if (requestVersion === version) {
                    previewResult.value = response.result;
                    hasCalculated.value = true;
                }
            } catch {
                if (requestVersion === version) {
                    previewResult.value = null;
                    hasCalculated.value = false;
                    previewError.value = 'Não foi possível calcular o preview.';
                }
            } finally {
                if (requestVersion === version) {
                    isCalculating.value = false;
                }
            }
        }, 250);
    },
);

onBeforeUnmount(() => {
    clearTimeout(timer);
    version++;
});
</script>

<template>
    <div class="grid gap-3">
        <div class="flex items-start justify-between gap-2">
            <div
                class="flex flex-wrap items-center gap-1.5 text-sm leading-relaxed"
            >
                <CalculationParameterBadge
                    role="destination"
                    :name="destinationName"
                    placeholder-text="Destino"
                />

                <span class="font-semibold text-muted-foreground">=</span>

                <span
                    v-if="hasResultMultiplier"
                    class="font-semibold text-muted-foreground"
                    >(</span
                >

                <!-- cycle: P ÷ S -->
                <template v-if="type === 'cycle'">
                    <CalculationOperand
                        role="primary"
                        :name="primaryName"
                        :multiplier="primaryMultiplier"
                    />
                    <span class="font-semibold text-muted-foreground">÷</span>
                    <CalculationOperand
                        role="secondary"
                        :name="secondaryName"
                        :multiplier="secondaryMultiplier"
                    />
                </template>

                <!-- ratio: S ÷ P -->
                <template v-else-if="type === 'ratio'">
                    <CalculationOperand
                        role="secondary"
                        :name="secondaryName"
                        :multiplier="secondaryMultiplier"
                    />
                    <span class="font-semibold text-muted-foreground">÷</span>
                    <CalculationOperand
                        role="primary"
                        :name="primaryName"
                        :multiplier="primaryMultiplier"
                    />
                </template>

                <!-- percentage: (S ÷ P) × 100 -->
                <template v-else-if="type === 'percentage'">
                    <span class="font-semibold text-muted-foreground">(</span>
                    <CalculationOperand
                        role="secondary"
                        :name="secondaryName"
                        :multiplier="secondaryMultiplier"
                    />
                    <span class="font-semibold text-muted-foreground">÷</span>
                    <CalculationOperand
                        role="primary"
                        :name="primaryName"
                        :multiplier="primaryMultiplier"
                    />
                    <span class="font-semibold text-muted-foreground"
                        >) × 100</span
                    >
                </template>

                <!-- efficiency: (1 − (S ÷ P)) × 100 -->
                <template v-else-if="type === 'efficiency'">
                    <span class="font-semibold text-muted-foreground"
                        >( 1 − (</span
                    >
                    <CalculationOperand
                        role="secondary"
                        :name="secondaryName"
                        :multiplier="secondaryMultiplier"
                    />
                    <span class="font-semibold text-muted-foreground">÷</span>
                    <CalculationOperand
                        role="primary"
                        :name="primaryName"
                        :multiplier="primaryMultiplier"
                    />
                    <span class="font-semibold text-muted-foreground"
                        >) ) × 100</span
                    >
                </template>

                <!-- net_loss: P ÷ (S − 1) -->
                <template v-else-if="type === 'net_loss'">
                    <CalculationOperand
                        role="primary"
                        :name="primaryName"
                        :multiplier="primaryMultiplier"
                    />
                    <span class="font-semibold text-muted-foreground">÷ (</span>
                    <CalculationOperand
                        role="secondary"
                        :name="secondaryName"
                        :multiplier="secondaryMultiplier"
                    />
                    <span class="font-semibold text-muted-foreground"
                        >− 1 )</span
                    >
                </template>

                <!-- ph: log((P − 1/3 × (S)) ÷ 273) + 11 -->
                <template v-else-if="type === 'ph'">
                    <span class="font-semibold text-muted-foreground"
                        >log((</span
                    >
                    <CalculationOperand
                        role="primary"
                        :name="primaryName"
                        :multiplier="primaryMultiplier"
                    />
                    <span class="font-semibold text-muted-foreground"
                        >− 1/3 × (</span
                    >
                    <CalculationOperand
                        role="secondary"
                        :name="secondaryName"
                        :multiplier="secondaryMultiplier"
                    />
                    <span class="font-semibold text-muted-foreground"
                        >)) ÷ 273) + 11</span
                    >
                </template>

                <!-- fallback -->
                <template v-else>
                    <CalculationOperand
                        role="primary"
                        :name="primaryName"
                        :multiplier="primaryMultiplier"
                    />
                    <span class="font-semibold text-muted-foreground">÷</span>
                    <CalculationOperand
                        role="secondary"
                        :name="secondaryName"
                        :multiplier="secondaryMultiplier"
                    />
                </template>

                <span
                    v-if="hasResultMultiplier"
                    class="font-semibold text-muted-foreground"
                    >) × {{ resultMultiplier }}</span
                >
            </div>

            <Button
                v-if="teamSlug"
                type="button"
                :variant="previewOpen ? 'secondary' : 'ghost'"
                size="icon-sm"
                class="shrink-0"
                :aria-expanded="previewOpen"
                :aria-label="
                    previewOpen ? 'Fechar preview do cálculo' : 'Testar cálculo'
                "
                :title="
                    previewOpen ? 'Fechar preview do cálculo' : 'Testar cálculo'
                "
                @click="togglePreview"
            >
                <X v-if="previewOpen" class="size-3.5" />
                <Pencil v-else class="size-3.5" />
            </Button>
        </div>

        <div
            v-if="previewOpen && teamSlug"
            class="grid gap-3 border-t border-border/60 pt-3 sm:grid-cols-3 sm:items-end"
        >
            <div class="grid gap-1.5">
                <Label
                    :for="`preview-primary-${instanceId}`"
                    class="truncate text-xs text-sky-700 dark:text-sky-300"
                    :title="primaryName ?? 'Principal (P)'"
                >
                    Principal (P)
                </Label>
                <Input
                    :id="`preview-primary-${instanceId}`"
                    v-model="primaryInput"
                    type="number"
                    step="any"
                    placeholder="Valor de P"
                    class="h-8 bg-background text-sm tabular-nums"
                    @keydown.enter.prevent
                />
            </div>

            <div class="grid gap-1.5">
                <Label
                    :for="`preview-secondary-${instanceId}`"
                    class="truncate text-xs text-purple-700 dark:text-purple-300"
                    :title="secondaryName ?? 'Secundário (S)'"
                >
                    Secundário (S)
                </Label>
                <Input
                    :id="`preview-secondary-${instanceId}`"
                    v-model="secondaryInput"
                    type="number"
                    step="any"
                    placeholder="Valor de S"
                    class="h-8 bg-background text-sm tabular-nums"
                    @keydown.enter.prevent
                />
            </div>

            <div class="grid gap-1.5">
                <span
                    class="truncate text-xs font-medium text-emerald-700 dark:text-emerald-300"
                    :title="destinationName ?? 'Resultado'"
                >
                    Resultado
                </span>
                <div
                    role="status"
                    aria-live="polite"
                    class="flex h-8 items-center rounded-md border border-border/60 bg-background px-3 text-sm font-semibold tabular-nums"
                >
                    <span
                        v-if="isCalculating"
                        class="font-normal text-muted-foreground"
                    >
                        Calculando...
                    </span>
                    <span
                        v-else-if="previewError"
                        class="truncate font-normal text-destructive"
                        :title="previewError"
                    >
                        {{ previewError }}
                    </span>
                    <span
                        v-else-if="formattedResult !== null"
                        class="text-emerald-700 dark:text-emerald-300"
                        :title="String(previewResult)"
                    >
                        {{ formattedResult }}
                    </span>
                    <span
                        v-else-if="hasCalculated"
                        class="font-normal text-amber-600 dark:text-amber-400"
                        title="Não é possível calcular com os valores informados."
                    >
                        Indefinido
                    </span>
                    <span v-else class="font-normal text-muted-foreground">
                        —
                    </span>
                </div>
            </div>
        </div>
    </div>
</template>
