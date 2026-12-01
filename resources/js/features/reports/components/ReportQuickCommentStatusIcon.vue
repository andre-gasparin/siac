<script setup lang="ts">
import { AlertTriangle, Check, Info, X } from '@lucide/vue';
import { computed } from 'vue';
import { getQuickCommentStatusOption } from '@/features/reports/quickCommentStatus';
import type { ReportIconKind } from '@/features/reports/types';

const props = withDefaults(
    defineProps<{
        status: ReportIconKind | null;
        sizeClass?: string;
        inheritColor?: boolean;
    }>(),
    {
        sizeClass: 'size-3.5',
        inheritColor: false,
    },
);

const colorClass = computed(() =>
    props.inheritColor
        ? ''
        : (getQuickCommentStatusOption(props.status)?.colorClass ?? ''),
);
</script>

<template>
    <span v-if="status" class="inline-flex shrink-0 items-center">
        <Check v-if="status === 'success'" :class="[sizeClass, colorClass]" />
        <AlertTriangle
            v-else-if="status === 'warning'"
            :class="[sizeClass, colorClass]"
        />
        <X v-else-if="status === 'error'" :class="[sizeClass, colorClass]" />
        <Info v-else :class="[sizeClass, colorClass]" />
    </span>
</template>
