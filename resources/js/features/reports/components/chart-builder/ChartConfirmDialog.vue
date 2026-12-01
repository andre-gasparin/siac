<script setup lang="ts">
import { ref, watch } from 'vue';

const props = withDefaults(
    defineProps<{
        open: boolean;
        title: string;
        message: string;
        confirmLabel?: string;
        cancelLabel?: string;
        destructive?: boolean;
        promptMode?: boolean;
        promptLabel?: string;
        promptDefault?: string;
    }>(),
    {
        confirmLabel: 'Confirmar',
        cancelLabel: 'Cancelar',
        destructive: false,
        promptMode: false,
        promptLabel: 'Nome do favorito',
        promptDefault: '',
    },
);

const emit = defineEmits<{
    cancel: [];
    confirm: [value: string];
}>();

const inputValue = ref('');

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            inputValue.value = props.promptDefault ?? '';
        }
    },
);

function submit() {
    if (props.promptMode && !inputValue.value.trim()) {
        return;
    }

    emit('confirm', inputValue.value.trim());
}
</script>

<template>
    <div
        v-if="open"
        class="fixed inset-0 z-[130] flex items-center justify-center bg-slate-950/55 p-4 backdrop-blur-[1px]"
        data-test="chart-confirm-dialog"
        @click.self="emit('cancel')"
    >
        <div
            role="dialog"
            aria-modal="true"
            class="w-full max-w-md overflow-hidden rounded-xl border border-border bg-card text-foreground shadow-2xl"
        >
            <header
                class="border-b border-border bg-muted/40 px-4 py-3 text-sm font-semibold"
            >
                {{ title }}
            </header>
            <div class="space-y-3 px-4 py-4 text-xs leading-relaxed">
                <p class="whitespace-pre-line text-foreground/90">
                    {{ message }}
                </p>
                <label v-if="promptMode" class="block space-y-1.5">
                    <span class="font-semibold text-foreground">{{
                        promptLabel
                    }}</span>
                    <input
                        v-model="inputValue"
                        type="text"
                        maxlength="255"
                        data-test="chart-confirm-input"
                        class="w-full rounded-lg border border-input bg-background px-3 py-2 text-xs font-medium text-foreground focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none"
                        @keydown.enter.prevent="submit"
                    />
                </label>
            </div>
            <footer
                class="flex flex-wrap justify-end gap-2 border-t border-border bg-muted/20 px-4 py-3"
            >
                <button
                    type="button"
                    data-test="chart-confirm-cancel"
                    class="rounded-lg border border-border bg-background px-3 py-1.5 text-xs font-medium text-foreground hover:bg-muted"
                    @click="emit('cancel')"
                >
                    {{ cancelLabel }}
                </button>
                <button
                    type="button"
                    data-test="chart-confirm-submit"
                    :disabled="promptMode && !inputValue.trim()"
                    class="rounded-lg px-3 py-1.5 text-xs font-semibold text-white transition disabled:cursor-not-allowed disabled:opacity-50"
                    :class="
                        destructive
                            ? 'bg-red-600 hover:bg-red-700'
                            : 'bg-sky-700 hover:bg-sky-800'
                    "
                    @click="submit"
                >
                    {{ confirmLabel }}
                </button>
            </footer>
        </div>
    </div>
</template>
