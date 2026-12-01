<script setup lang="ts">
import ReportShowWorkspace from '@/features/reports/components/ReportShowWorkspace.vue';
import type { ReportShowProps } from '@/features/reports/types';

const props = defineProps<ReportShowProps>();
</script>

<template>
    <ReportShowWorkspace :key="props.report.id" v-bind="props" />
</template>
