<script setup lang="ts">
import { Check, Loader2, Trash2, X } from '@lucide/vue';
import {
    PopoverArrow,
    PopoverContent,
    PopoverPortal,
    PopoverRoot,
    PopoverTrigger,
} from 'reka-ui';
import { ref, watch } from 'vue';
import { Button } from '@/shared/components/ui/button';

const props = withDefaults(
    defineProps<{
        message: string;
        triggerTitle: string;
        triggerAriaLabel: string;
        confirmAriaLabel?: string;
        cancelAriaLabel?: string;
        disabled?: boolean;
        loading?: boolean;
        dataTest?: string;
    }>(),
    {
        confirmAriaLabel: 'Confirmar exclusão',
        cancelAriaLabel: 'Cancelar exclusão',
        disabled: false,
        loading: false,
        dataTest: undefined,
    },
);

const emit = defineEmits<{
    confirm: [];
}>();

const open = ref(false);

watch(
    () => props.loading,
    (isLoading, wasLoading) => {
        if (wasLoading && !isLoading) {
            open.value = false;
        }
    },
);

const handleConfirm = () => {
    if (props.disabled || props.loading) {
        return;
    }

    emit('confirm');
};
</script>

<template>
    <div class="inline-flex" @click.stop>
        <PopoverRoot v-model:open="open">
            <PopoverTrigger as-child>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    class="size-7 text-muted-foreground hover:text-destructive"
                    :class="{ 'text-destructive': open }"
                    :title="triggerTitle"
                    :aria-label="triggerAriaLabel"
                    :disabled="disabled && !loading"
                    :data-test="dataTest"
                >
                    <Loader2 v-if="loading" class="size-3.5 animate-spin" />
                    <Trash2 v-else class="size-3.5" />
                </Button>
            </PopoverTrigger>

            <PopoverPortal>
                <PopoverContent
                    side="top"
                    align="end"
                    :side-offset="6"
                    :collision-padding="8"
                    class="z-50 flex items-center gap-1.5 rounded-lg border border-border bg-popover p-1.5 text-xs font-medium text-popover-foreground shadow-lg outline-none data-[side=bottom]:slide-in-from-top-1 data-[side=left]:slide-in-from-right-1 data-[side=right]:slide-in-from-left-1 data-[side=top]:slide-in-from-bottom-1 data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=closed]:zoom-out-95 data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:zoom-in-95"
                    @click.stop
                >
                    <span class="px-1 whitespace-nowrap">{{ message }}</span>
                    <button
                        type="button"
                        :aria-label="confirmAriaLabel"
                        title="Confirmar exclusão"
                        :disabled="disabled || loading"
                        data-test="confirm-delete-tooltip"
                        class="flex size-7 cursor-pointer items-center justify-center rounded-md bg-destructive text-white transition-colors hover:bg-destructive/90 disabled:pointer-events-none disabled:opacity-50"
                        @click="handleConfirm"
                    >
                        <Loader2 v-if="loading" class="size-3.5 animate-spin" />
                        <Check v-else class="size-4" />
                    </button>
                    <button
                        type="button"
                        :aria-label="cancelAriaLabel"
                        title="Cancelar exclusão"
                        :disabled="loading"
                        data-test="cancel-delete-tooltip"
                        class="flex size-7 cursor-pointer items-center justify-center rounded-md bg-muted text-muted-foreground transition-colors hover:bg-muted/80 hover:text-foreground disabled:pointer-events-none disabled:opacity-50"
                        @click="open = false"
                    >
                        <X class="size-4" />
                    </button>
                    <PopoverArrow
                        class="fill-popover stroke-border"
                        :width="10"
                        :height="5"
                    />
                </PopoverContent>
            </PopoverPortal>
        </PopoverRoot>
    </div>
</template>
