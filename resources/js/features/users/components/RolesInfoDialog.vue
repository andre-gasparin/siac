<script setup lang="ts">
import { Check, Info, Minus, ShieldCheck } from '@lucide/vue';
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
};

const props = defineProps<Props>();
const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

type PermissionRow = {
    action: string;
    member: boolean | string;
    teamAdmin: boolean | string;
    owner: boolean | string;
    globalAdmin: boolean | string;
};

const rows: PermissionRow[] = [
    {
        action: 'Editar dados e logo da unidade',
        member: false,
        teamAdmin: true,
        owner: true,
        globalAdmin: true,
    },
    {
        action: 'Editar sistemas e parâmetros',
        member: false,
        teamAdmin: true,
        owner: true,
        globalAdmin: true,
    },
    {
        action: 'Enviar e cancelar convites',
        member: false,
        teamAdmin: true,
        owner: true,
        globalAdmin: true,
    },
    {
        action: 'Alterar papel / remover membros',
        member: false,
        teamAdmin: false,
        owner: true,
        globalAdmin: true,
    },
    {
        action: 'Excluir unidade',
        member: false,
        teamAdmin: false,
        owner: true,
        globalAdmin: true,
    },
    {
        action: 'Sair da unidade',
        member: true,
        teamAdmin: true,
        owner: false,
        globalAdmin: 'Se membro',
    },
    {
        action: 'Módulos globais (Cálculos, Tarefas, Gestão de Relatórios, Unidades, Usuários)',
        member: false,
        teamAdmin: false,
        owner: false,
        globalAdmin: true,
    },
];
</script>

<template>
    <Dialog
        :open="props.open"
        @update:open="(value) => emit('update:open', value)"
    >
        <DialogContent class="sm:max-w-3xl">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2">
                    <Info class="size-4 text-primary" />
                    Papéis e permissões por unidade
                </DialogTitle>
                <DialogDescription>
                    Compare o que cada papel local da unidade permite fazer em
                    relação ao Administrador global do sistema.
                </DialogDescription>
            </DialogHeader>

            <div class="overflow-x-auto rounded-lg border border-border">
                <table class="w-full text-left text-xs">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr class="border-b border-border">
                            <th class="px-3 py-2.5 font-medium">
                                Ação na unidade / sistema
                            </th>
                            <th class="px-3 py-2.5 text-center font-medium">
                                Membro
                            </th>
                            <th class="px-3 py-2.5 text-center font-medium">
                                Admin do time
                            </th>
                            <th class="px-3 py-2.5 text-center font-medium">
                                Proprietário
                            </th>
                            <th
                                class="px-3 py-2.5 text-center font-medium text-foreground"
                            >
                                <span
                                    class="inline-flex items-center justify-center gap-1"
                                >
                                    <ShieldCheck
                                        class="size-3.5 text-primary"
                                    />
                                    Admin global
                                </span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr
                            v-for="row in rows"
                            :key="row.action"
                            class="hover:bg-muted/20"
                        >
                            <td class="px-3 py-2.5 font-medium text-foreground">
                                {{ row.action }}
                            </td>
                            <td class="px-3 py-2.5 text-center">
                                <Check
                                    v-if="row.member === true"
                                    class="mx-auto size-4 text-emerald-600 dark:text-emerald-400"
                                />
                                <Minus
                                    v-else-if="row.member === false"
                                    class="mx-auto size-4 text-muted-foreground/50"
                                />
                                <span
                                    v-else
                                    class="text-[11px] text-muted-foreground"
                                >
                                    {{ row.member }}
                                </span>
                            </td>
                            <td class="px-3 py-2.5 text-center">
                                <Check
                                    v-if="row.teamAdmin === true"
                                    class="mx-auto size-4 text-emerald-600 dark:text-emerald-400"
                                />
                                <Minus
                                    v-else-if="row.teamAdmin === false"
                                    class="mx-auto size-4 text-muted-foreground/50"
                                />
                                <span
                                    v-else
                                    class="text-[11px] text-muted-foreground"
                                >
                                    {{ row.teamAdmin }}
                                </span>
                            </td>
                            <td class="px-3 py-2.5 text-center">
                                <Check
                                    v-if="row.owner === true"
                                    class="mx-auto size-4 text-emerald-600 dark:text-emerald-400"
                                />
                                <Minus
                                    v-else-if="row.owner === false"
                                    class="mx-auto size-4 text-muted-foreground/50"
                                />
                                <span
                                    v-else
                                    class="text-[11px] text-muted-foreground"
                                >
                                    {{ row.owner }}
                                </span>
                            </td>
                            <td class="bg-primary/5 px-3 py-2.5 text-center">
                                <Check
                                    v-if="row.globalAdmin === true"
                                    class="mx-auto size-4 text-emerald-600 dark:text-emerald-400"
                                />
                                <Minus
                                    v-else-if="row.globalAdmin === false"
                                    class="mx-auto size-4 text-muted-foreground/50"
                                />
                                <span
                                    v-else
                                    class="text-[11px] text-muted-foreground"
                                >
                                    {{ row.globalAdmin }}
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <p class="text-xs text-muted-foreground">
                Os papéis <strong>Membro</strong>,
                <strong>Admin do time</strong> e <strong>Proprietário</strong>
                valem apenas para a unidade vinculada. Já o
                <strong>Admin global</strong> possui acesso administrativo a
                todas as unidades e módulos do sistema.
            </p>

            <DialogFooter>
                <DialogClose as-child>
                    <Button variant="secondary" size="sm">Fechar</Button>
                </DialogClose>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
