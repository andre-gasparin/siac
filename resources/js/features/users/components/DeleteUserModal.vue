<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import type { ManagedUser } from '@/features/users/types';
import { destroy } from '@/routes/users';
import { Button } from '@/shared/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/shared/components/ui/dialog';

type Props = {
    open: boolean;
    user: ManagedUser | null;
};

const props = defineProps<Props>();
const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const processing = ref(false);

const confirmDelete = () => {
    if (!props.user) {
        return;
    }

    router.delete(destroy.url(props.user.id), {
        preserveScroll: true,
        onStart: () => {
            processing.value = true;
        },
        onFinish: () => {
            processing.value = false;
        },
        onSuccess: () => {
            emit('update:open', false);
        },
    });
};
</script>

<template>
    <Dialog
        :open="props.open"
        @update:open="(value) => emit('update:open', value)"
    >
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Remover usuário?</DialogTitle>
                <DialogDescription>
                    Esta ação não pode ser desfeita. O usuário
                    <strong>{{ props.user?.name }}</strong>
                    ({{ props.user?.email }}) perderá o acesso ao sistema e será
                    desvinculado de todas as unidades.
                </DialogDescription>
            </DialogHeader>

            <DialogFooter class="gap-2">
                <DialogClose as-child>
                    <Button type="button" variant="secondary">Cancelar</Button>
                </DialogClose>

                <Button
                    type="button"
                    variant="destructive"
                    :disabled="processing"
                    data-test="delete-user-confirm"
                    @click="confirmDelete"
                >
                    Remover usuário
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
