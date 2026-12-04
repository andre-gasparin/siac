<script setup lang="ts">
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
        sizeClass: 'size-4',
        inheritColor: false,
    },
);

const statusOption = computed(() => getQuickCommentStatusOption(props.status));
</script>

<template>
    <span v-if="statusOption" class="inline-flex shrink-0 items-center">
        <img
            :src="statusOption.iconSrc"
            :alt="statusOption.iconAlt"
            class="inline-block shrink-0 object-contain"
            :class="sizeClass"
        />
    </span>
</template>
