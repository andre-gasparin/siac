<script setup lang="ts">
import { Check, Search, XCircle } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import type {
    LegacyParameterMappingItem,
    TargetParameterOption,
} from '@/features/legacy-imports/types';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/shared/components/ui/dialog';
import { Input } from '@/shared/components/ui/input';

const props = defineProps<{
    open: boolean;
    legacyItem: LegacyParameterMappingItem | null;
    targetParameters: TargetParameterOption[];
}>();

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
    (e: 'select', parameterId: number | null): void;
}>();

const search = ref('');
const searchInputRef = ref<{ $el?: HTMLElement } | null>(null);

watch(
    () => props.open,
    async (isOpen) => {
        if (isOpen) {
            search.value = '';
            await nextTick();
            const el = searchInputRef.value?.$el;

            if (el instanceof HTMLInputElement) {
                el.focus();
            }
        }
    },
);

const groupedOptions = computed(() => {
    const term = search.value.trim().toLowerCase();
    const groups = new Map<string, TargetParameterOption[]>();

    for (const param of props.targetParameters) {
        if (term !== '') {
            const matches =
                param.name.toLowerCase().includes(term) ||
                param.monitored_system_name.toLowerCase().includes(term) ||
                (param.tag ?? '').toLowerCase().includes(term) ||
                (param.unit ?? '').toLowerCase().includes(term);

            if (!matches) {
                continue;
            }
        }

        const list = groups.get(param.monitored_system_name) ?? [];
        list.push(param);
        groups.set(param.monitored_system_name, list);
    }

    return Array.from(groups.entries()).map(([systemName, parameters]) => ({
        systemName,
        parameters,
    }));
});

function choose(parameterId: number | null): void {
    emit('select', parameterId);
    emit('update:open', false);
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="max-w-xl">
            <DialogHeader>
                <DialogTitle>Selecionar parâmetro no sIAc atual</DialogTitle>
                <DialogDescription v-if="legacyItem">
                    Origem legado:
                    <strong class="text-foreground">{{
                        legacyItem.legacy_system_name
                    }}</strong>
                    — {{ legacyItem.legacy_parameter_name }}
                    <span v-if="legacyItem.legacy_unit">
                        ({{ legacyItem.legacy_unit }})
                    </span>
                </DialogDescription>
            </DialogHeader>

            <div class="space-y-3">
                <div class="relative">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        ref="searchInputRef"
                        v-model="search"
                        type="text"
                        placeholder="Buscar por sistema, parâmetro, tag ou unidade..."
                        class="pl-8"
                    />
                </div>

                <button
                    type="button"
                    class="flex w-full items-center justify-between rounded-md border px-3 py-2 text-left text-xs transition-colors hover:bg-muted"
                    :class="
                        legacyItem?.parameter_id === null
                            ? 'border-primary bg-primary/5 font-medium'
                            : ''
                    "
                    @click="choose(null)"
                >
                    <span class="flex items-center gap-2 text-muted-foreground">
                        <XCircle class="size-4" />
                        — Ignorar este parâmetro —
                    </span>
                    <Check
                        v-if="legacyItem?.parameter_id === null"
                        class="size-4 text-primary"
                    />
                </button>

                <div class="max-h-80 space-y-3 overflow-y-auto pr-1">
                    <div
                        v-for="group in groupedOptions"
                        :key="group.systemName"
                        class="space-y-1"
                    >
                        <div
                            class="sticky top-0 bg-background/95 py-1 text-xs font-semibold text-muted-foreground backdrop-blur"
                        >
                            {{ group.systemName }}
                        </div>
                        <div class="space-y-0.5">
                            <button
                                v-for="param in group.parameters"
                                :key="param.id"
                                type="button"
                                class="flex w-full items-center justify-between rounded-md px-3 py-1.5 text-left text-xs transition-colors hover:bg-muted"
                                :class="
                                    legacyItem?.parameter_id === param.id
                                        ? 'bg-primary/10 font-medium text-primary'
                                        : ''
                                "
                                @click="choose(param.id)"
                            >
                                <span class="truncate">
                                    {{ param.name }}
                                    <span
                                        v-if="param.unit"
                                        class="text-muted-foreground"
                                    >
                                        ({{ param.unit }})
                                    </span>
                                    <span
                                        v-if="param.tag"
                                        class="text-muted-foreground"
                                    >
                                        [{{ param.tag }}]
                                    </span>
                                    <span
                                        v-if="!param.is_active"
                                        class="text-muted-foreground"
                                    >
                                        — inativo
                                    </span>
                                </span>
                                <Check
                                    v-if="legacyItem?.parameter_id === param.id"
                                    class="ml-2 size-4 shrink-0 text-primary"
                                />
                            </button>
                        </div>
                    </div>

                    <div
                        v-if="groupedOptions.length === 0"
                        class="py-6 text-center text-xs text-muted-foreground"
                    >
                        Nenhum parâmetro encontrado no sIAc atual para "{{
                            search
                        }}".
                    </div>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
