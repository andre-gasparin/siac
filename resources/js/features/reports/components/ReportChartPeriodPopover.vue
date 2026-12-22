<script setup lang="ts">
import { Calendar, Check, RefreshCw } from '@lucide/vue';
import {
    PopoverContent,
    PopoverPortal,
    PopoverRoot,
    PopoverTrigger,
} from 'reka-ui';
import { computed, ref, watch } from 'vue';
import {
    QUICK_PERIOD_DAYS,
    diffDaysInclusive,
    formatChartPeriodLabel,
    formatPtBrDate,
    isChartPeriodUpToDate,
    shiftIsoDate,
} from '@/features/reports/components/chart-builder/chartBuilderHelpers';

const props = withDefaults(
    defineProps<{
        chartId: string;
        startDate: string;
        endDate: string;
        reportDateReference?: string;
        isUpdating?: boolean;
    }>(),
    {
        reportDateReference: '',
        isUpdating: false,
    },
);

const emit = defineEmits<{
    select: [payload: { chartId: string; startDate: string; endDate: string }];
}>();

const isOpen = ref(false);
const isCustomOpen = ref(false);
const customStartDate = ref('');
const customEndDate = ref('');
const wasUpdatedInSession = ref(false);

const anchorEndDate = computed(
    () => props.reportDateReference || props.endDate,
);

const currentDays = computed(() =>
    diffDaysInclusive(props.startDate, props.endDate),
);

const periodLabel = computed(() =>
    formatChartPeriodLabel(props.startDate, props.endDate),
);

const isUpToDate = computed(
    () =>
        wasUpdatedInSession.value ||
        isChartPeriodUpToDate(props.endDate, props.reportDateReference),
);

const triggerTitle = computed(() => {
    const suffix = periodLabel.value ? ` (${periodLabel.value})` : '';

    return isUpToDate.value
        ? `Período atualizado${suffix} — clique para alterar`
        : `Período desatualizado${suffix} — clique para atualizar`;
});

const triggerClasses = computed(() => {
    if (isUpToDate.value) {
        return [
            'border-blue-300 bg-blue-50 text-blue-700 hover:bg-blue-100 dark:border-blue-700/80 dark:bg-blue-950/60 dark:text-blue-300 dark:hover:bg-blue-900/60',
            isOpen.value ? 'ring-2 ring-blue-400/50' : '',
        ];
    }

    return [
        'border-amber-400 bg-amber-100 text-amber-900 hover:bg-amber-200/80 dark:border-amber-600/80 dark:bg-amber-950/70 dark:text-amber-200 dark:hover:bg-amber-900/70',
        isOpen.value ? 'ring-2 ring-amber-400/50' : '',
    ];
});

const activeQuickDays = computed<number | null>(() => {
    if (!anchorEndDate.value || props.endDate !== anchorEndDate.value) {
        return null;
    }

    const match = QUICK_PERIOD_DAYS.find((days) => days === currentDays.value);

    return match ?? null;
});

const customDays = computed(() =>
    diffDaysInclusive(customStartDate.value, customEndDate.value),
);

const isCustomValid = computed(
    () =>
        Boolean(customStartDate.value && customEndDate.value) &&
        customDays.value >= 1 &&
        customDays.value <= 365,
);

watch(
    () => props.reportDateReference,
    () => {
        wasUpdatedInSession.value = false;
    },
);

watch(isOpen, (open) => {
    if (open) {
        isCustomOpen.value = false;
        customStartDate.value =
            props.startDate ||
            (anchorEndDate.value ? shiftIsoDate(anchorEndDate.value, -9) : '');
        customEndDate.value = props.endDate || anchorEndDate.value;
    }
});

function selectQuickDays(days: number): void {
    if (props.isUpdating || !anchorEndDate.value) {
        return;
    }

    const endDate = anchorEndDate.value;
    const startDate = shiftIsoDate(endDate, -(days - 1));

    isOpen.value = false;
    isCustomOpen.value = false;
    wasUpdatedInSession.value = true;

    emit('select', {
        chartId: props.chartId,
        startDate,
        endDate,
    });
}

function openCustomMode(): void {
    isCustomOpen.value = true;
    customStartDate.value =
        props.startDate ||
        (anchorEndDate.value ? shiftIsoDate(anchorEndDate.value, -9) : '');
    customEndDate.value = props.endDate || anchorEndDate.value;
}

function applyCustomPeriod(): void {
    if (props.isUpdating || !isCustomValid.value) {
        return;
    }

    isOpen.value = false;
    isCustomOpen.value = false;
    wasUpdatedInSession.value = true;

    emit('select', {
        chartId: props.chartId,
        startDate: customStartDate.value,
        endDate: customEndDate.value,
    });
}
</script>

<template>
    <div class="inline-flex items-center">
        <PopoverRoot v-model:open="isOpen">
            <PopoverTrigger as-child>
                <button
                    type="button"
                    data-test="update-chart-period"
                    :data-chart-period-status="
                        isUpToDate ? 'updated' : 'outdated'
                    "
                    :disabled="isUpdating"
                    :aria-busy="isUpdating || undefined"
                    :aria-label="triggerTitle"
                    :title="triggerTitle"
                    class="inline-flex h-7 items-center justify-center gap-1 rounded-md border px-2 text-[11px] font-medium transition disabled:cursor-wait disabled:opacity-60"
                    :class="triggerClasses"
                    @click.stop
                >
                    <RefreshCw
                        class="size-3.5 shrink-0"
                        :class="isUpdating ? 'animate-spin' : ''"
                    />
                    <span v-if="periodLabel" class="whitespace-nowrap">
                        {{ periodLabel }}
                    </span>
                </button>
            </PopoverTrigger>

            <PopoverPortal>
                <PopoverContent
                    align="end"
                    :side-offset="6"
                    data-test="chart-period-popover"
                    class="z-50 w-80 rounded-xl border border-border bg-popover p-3 text-popover-foreground shadow-lg outline-none data-[side=bottom]:slide-in-from-top-2 data-[side=left]:slide-in-from-right-2 data-[side=right]:slide-in-from-left-2 data-[side=top]:slide-in-from-bottom-2 data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=closed]:zoom-out-95 data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:zoom-in-95"
                    @click.stop
                >
                    <div class="mb-2 flex items-center justify-between gap-2">
                        <span
                            class="text-[10px] font-bold tracking-wider text-muted-foreground uppercase"
                        >
                            Período de consulta
                        </span>
                        <span
                            v-if="anchorEndDate"
                            class="text-[10px] font-medium text-muted-foreground"
                        >
                            Até {{ formatPtBrDate(anchorEndDate) }}
                        </span>
                    </div>

                    <div
                        class="flex flex-wrap gap-1 rounded-lg border border-border bg-muted/50 p-1"
                    >
                        <button
                            v-for="days in QUICK_PERIOD_DAYS"
                            :key="days"
                            type="button"
                            :data-test="`quick-chart-period-${days}`"
                            :disabled="isUpdating"
                            class="rounded-md px-2.5 py-1.5 text-[11px] font-semibold transition disabled:opacity-50"
                            :class="
                                !isCustomOpen && activeQuickDays === days
                                    ? 'bg-background text-sky-700 shadow-xs dark:text-sky-300'
                                    : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'
                            "
                            @click="selectQuickDays(days)"
                        >
                            {{ days }} {{ days === 1 ? 'dia' : 'dias' }}
                        </button>
                        <button
                            type="button"
                            data-test="quick-chart-period-custom"
                            :disabled="isUpdating"
                            class="inline-flex items-center justify-center gap-1 rounded-md px-2.5 py-1.5 text-[11px] font-semibold transition disabled:opacity-50"
                            :class="
                                isCustomOpen || activeQuickDays === null
                                    ? 'bg-background text-sky-700 shadow-xs dark:text-sky-300'
                                    : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'
                            "
                            @click="openCustomMode"
                        >
                            <Calendar class="size-3 shrink-0" />
                            <span>Personalizado</span>
                        </button>
                    </div>

                    <div
                        v-if="isCustomOpen"
                        data-test="quick-chart-period-custom-panel"
                        class="mt-2.5 space-y-2 border-t border-border pt-2.5"
                    >
                        <div class="grid grid-cols-2 gap-2">
                            <label
                                class="flex flex-col gap-1 text-[10px] font-bold text-muted-foreground"
                            >
                                De
                                <input
                                    v-model="customStartDate"
                                    type="date"
                                    data-test="quick-chart-period-start"
                                    class="h-8 w-full rounded-md border border-input bg-background px-2 text-xs font-medium text-foreground"
                                />
                            </label>
                            <label
                                class="flex flex-col gap-1 text-[10px] font-bold text-muted-foreground"
                            >
                                Até
                                <input
                                    v-model="customEndDate"
                                    type="date"
                                    data-test="quick-chart-period-end"
                                    class="h-8 w-full rounded-md border border-input bg-background px-2 text-xs font-medium text-foreground"
                                />
                            </label>
                        </div>

                        <div class="flex items-center justify-between gap-2">
                            <span
                                class="text-[10.5px]"
                                :class="
                                    isCustomValid
                                        ? 'text-muted-foreground'
                                        : 'font-medium text-destructive'
                                "
                            >
                                <template v-if="isCustomValid">
                                    {{ customDays }}
                                    {{ customDays === 1 ? 'dia' : 'dias' }}
                                </template>
                                <template v-else>
                                    Período inválido (1 a 365 dias)
                                </template>
                            </span>
                            <button
                                type="button"
                                data-test="quick-chart-period-apply"
                                :disabled="!isCustomValid || isUpdating"
                                class="inline-flex h-7 items-center gap-1 rounded-md bg-sky-700 px-2.5 text-[11px] font-semibold text-white transition hover:bg-sky-800 disabled:cursor-not-allowed disabled:opacity-50"
                                @click="applyCustomPeriod"
                            >
                                <Check class="size-3" />
                                <span>Atualizar</span>
                            </button>
                        </div>
                    </div>
                </PopoverContent>
            </PopoverPortal>
        </PopoverRoot>
    </div>
</template>
