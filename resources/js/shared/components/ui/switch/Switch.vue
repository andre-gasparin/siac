<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/shared/lib/utils';

const props = withDefaults(
    defineProps<{
        checked?: boolean;
        disabled?: boolean;
        size?: 'sm' | 'default';
        class?: HTMLAttributes['class'];
    }>(),
    {
        checked: false,
        disabled: false,
        size: 'default',
    },
);

const emit = defineEmits<{
    'update:checked': [value: boolean];
}>();

function handleClick() {
    if (props.disabled) {
        return;
    }

    emit('update:checked', !props.checked);
}
</script>

<template>
    <button
        type="button"
        role="switch"
        data-slot="switch"
        :aria-checked="checked"
        :disabled="disabled"
        :class="
            cn(
                'relative inline-flex shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-hidden disabled:cursor-not-allowed disabled:opacity-50',
                size === 'sm' ? 'h-4 w-7' : 'h-5 w-9',
                checked ? 'bg-primary' : 'bg-muted-foreground/30',
                props.class,
            )
        "
        @click="handleClick"
    >
        <span
            aria-hidden="true"
            :class="
                cn(
                    'pointer-events-none inline-block transform rounded-full shadow-sm ring-0 transition duration-200 ease-in-out',
                    size === 'sm' ? 'size-3' : 'size-4',
                    checked
                        ? size === 'sm'
                            ? 'translate-x-3 bg-primary-foreground'
                            : 'translate-x-4 bg-primary-foreground'
                        : 'translate-x-0 bg-white dark:bg-foreground/90',
                )
            "
        />
    </button>
</template>
