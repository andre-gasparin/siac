<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Building2, Info, Plus, ShieldCheck, Trash2 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import type {
    ManagedTeamOption,
    ManagedUser,
    RoleOption,
} from '@/features/users/types';
import { store, update } from '@/routes/users';
import InputError from '@/shared/components/InputError.vue';
import { Badge } from '@/shared/components/ui/badge';
import { Button } from '@/shared/components/ui/button';
import { Checkbox } from '@/shared/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/shared/components/ui/dialog';
import { Input } from '@/shared/components/ui/input';
import { Label } from '@/shared/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/shared/components/ui/select';
import type { TeamRole } from '@/shared/types';

type MembershipFormRow = {
    team_id: number;
    role: TeamRole;
};

type Props = {
    open: boolean;
    user: ManagedUser | null;
    teams: ManagedTeamOption[];
    availableRoles: RoleOption[];
    currentUserId: number;
    defaultTeamId?: number | null;
};

const props = defineProps<Props>();
const emit = defineEmits<{
    'update:open': [value: boolean];
    'open-roles-info': [];
}>();

const isEditing = computed(() => props.user !== null);
const isSelf = computed(
    () => props.user !== null && props.user.id === props.currentUserId,
);

const form = useForm<{
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
    is_admin: boolean;
    memberships: MembershipFormRow[];
}>({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    is_admin: false,
    memberships: [],
});

const selectedTeamId = ref<string>('');
const selectedRole = ref<TeamRole>('member');

const teamsById = computed(() => {
    const map = new Map<number, ManagedTeamOption>();

    for (const team of props.teams) {
        map.set(team.id, team);
    }

    return map;
});

const availableTeamsToAdd = computed(() => {
    const assignedIds = new Set(form.memberships.map((row) => row.team_id));

    return props.teams.filter((team) => !assignedIds.has(team.id));
});

const syncFormFromProps = () => {
    form.clearErrors();

    if (props.user) {
        form.name = props.user.name;
        form.email = props.user.email;
        form.password = '';
        form.password_confirmation = '';
        form.is_admin = props.user.isAdmin;
        form.memberships = props.user.memberships.map((item) => ({
            team_id: item.teamId,
            role: item.role,
        }));
    } else {
        form.name = '';
        form.email = '';
        form.password = '';
        form.password_confirmation = '';
        form.is_admin = false;
        form.memberships = props.defaultTeamId
            ? [{ team_id: props.defaultTeamId, role: 'member' }]
            : [];
    }

    selectedTeamId.value = '';
    selectedRole.value = 'member';
};

watch(
    () => [props.open, props.user, props.defaultTeamId] as const,
    ([open]) => {
        if (open) {
            syncFormFromProps();
        }
    },
    { immediate: true },
);

const addMembership = () => {
    const teamId = Number(selectedTeamId.value);

    if (!teamId || Number.isNaN(teamId)) {
        return;
    }

    if (form.memberships.some((row) => row.team_id === teamId)) {
        return;
    }

    form.memberships.push({
        team_id: teamId,
        role: selectedRole.value,
    });

    selectedTeamId.value = '';
    selectedRole.value = 'member';
};

const updateMembershipRole = (teamId: number, role: unknown) => {
    const row = form.memberships.find((item) => item.team_id === teamId);

    if (row) {
        row.role = String(role) as TeamRole;
    }
};

const removeMembership = (teamId: number) => {
    form.memberships = form.memberships.filter(
        (item) => item.team_id !== teamId,
    );
};

const handleOpenChange = (value: boolean) => {
    emit('update:open', value);
};

const submit = () => {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            emit('update:open', false);
        },
    };

    if (props.user) {
        form.patch(update.url(props.user.id), options);
    } else {
        form.post(store.url(), options);
    }
};

const membershipsError = computed(() => {
    const errorMap = form.errors as Record<string, string | undefined>;

    if (errorMap.memberships) {
        return errorMap.memberships;
    }

    const nestedKey = Object.keys(errorMap).find((key) =>
        key.startsWith('memberships.'),
    );

    return nestedKey ? errorMap[nestedKey] : undefined;
});
</script>

<template>
    <Dialog :open="props.open" @update:open="handleOpenChange">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
            <form class="space-y-5" @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>
                        {{ isEditing ? 'Editar usuário' : 'Novo usuário' }}
                    </DialogTitle>
                    <DialogDescription>
                        {{
                            isEditing
                                ? 'Atualize os dados do usuário, o acesso global e os vínculos com unidades.'
                                : 'Cadastre um novo usuário e defina em quais unidades ele terá acesso.'
                        }}
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="user-name">Nome</Label>
                        <Input
                            id="user-name"
                            v-model="form.name"
                            placeholder="Nome completo"
                            required
                            data-test="user-form-name"
                        />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="user-email">E-mail</Label>
                        <Input
                            id="user-email"
                            v-model="form.email"
                            type="email"
                            placeholder="usuario@empresa.com"
                            required
                            data-test="user-form-email"
                        />
                        <InputError :message="form.errors.email" />
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="user-password">
                            {{ isEditing ? 'Nova senha (opcional)' : 'Senha' }}
                        </Label>
                        <Input
                            id="user-password"
                            v-model="form.password"
                            type="password"
                            autocomplete="new-password"
                            :placeholder="
                                isEditing
                                    ? 'Deixe em branco para manter'
                                    : 'Mínimo 8 caracteres'
                            "
                            :required="!isEditing"
                            data-test="user-form-password"
                        />
                        <InputError :message="form.errors.password" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="user-password-confirmation">
                            Confirmar senha
                        </Label>
                        <Input
                            id="user-password-confirmation"
                            v-model="form.password_confirmation"
                            type="password"
                            autocomplete="new-password"
                            :placeholder="
                                isEditing
                                    ? 'Confirme a nova senha'
                                    : 'Repita a senha'
                            "
                            :required="!isEditing || form.password.length > 0"
                            data-test="user-form-password-confirmation"
                        />
                    </div>
                </div>

                <div
                    class="flex items-start gap-3 rounded-lg border border-border bg-muted/30 p-3"
                >
                    <Checkbox
                        id="user-is-admin"
                        :model-value="form.is_admin"
                        :disabled="isSelf"
                        data-test="user-form-is-admin"
                        @update:model-value="
                            (value) => (form.is_admin = Boolean(value))
                        "
                    />
                    <div class="space-y-1">
                        <Label
                            for="user-is-admin"
                            class="flex cursor-pointer items-center gap-1.5 text-sm font-medium"
                        >
                            <ShieldCheck class="size-4 text-primary" />
                            Administrador global do sistema
                        </Label>
                        <p class="text-xs text-muted-foreground">
                            Concede acesso completo a todas as unidades e aos
                            módulos administrativos (Cálculos, Tarefas, Gestão
                            de Relatórios, Unidades e Usuários).
                        </p>
                        <p
                            v-if="isSelf"
                            class="text-xs text-amber-600 dark:text-amber-400"
                        >
                            Você não pode remover o seu próprio acesso de
                            administrador global.
                        </p>
                        <InputError :message="form.errors.is_admin" />
                    </div>
                </div>

                <div class="space-y-3 rounded-lg border border-border p-3.5">
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <div>
                            <h4
                                class="flex items-center gap-1.5 text-sm font-medium text-foreground"
                            >
                                <Building2
                                    class="size-4 text-muted-foreground"
                                />
                                Empresas (Unidades) e papéis
                            </h4>
                            <p class="text-xs text-muted-foreground">
                                Vincule o usuário às unidades desejadas com o
                                papel correspondente.
                            </p>
                        </div>

                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            class="h-7 gap-1.5 px-2.5 text-xs"
                            @click="emit('open-roles-info')"
                        >
                            <Info class="size-3.5" />
                            Papéis e permissões
                        </Button>
                    </div>

                    <div
                        class="flex flex-col gap-2 sm:flex-row sm:items-center"
                    >
                        <Select v-model="selectedTeamId">
                            <SelectTrigger class="h-9 flex-1 text-xs">
                                <SelectValue
                                    placeholder="Selecione uma unidade..."
                                />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="team in availableTeamsToAdd"
                                    :key="team.id"
                                    :value="String(team.id)"
                                >
                                    {{ team.name }}
                                    {{ team.isActive ? '' : ' (Inativa)' }}
                                </SelectItem>
                            </SelectContent>
                        </Select>

                        <Select
                            :model-value="selectedRole"
                            @update:model-value="
                                (value) =>
                                    (selectedRole = String(value) as TeamRole)
                            "
                        >
                            <SelectTrigger class="h-9 w-full text-xs sm:w-40">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="role in props.availableRoles"
                                    :key="role.value"
                                    :value="role.value"
                                >
                                    {{ role.label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>

                        <Button
                            type="button"
                            variant="secondary"
                            size="sm"
                            class="h-9 gap-1.5"
                            :disabled="!selectedTeamId"
                            @click="addMembership"
                        >
                            <Plus class="size-4" />
                            Adicionar
                        </Button>
                    </div>

                    <InputError :message="membershipsError" />

                    <div
                        v-if="form.memberships.length > 0"
                        class="divide-y divide-border rounded-md border border-border"
                    >
                        <div
                            v-for="row in form.memberships"
                            :key="row.team_id"
                            class="flex flex-wrap items-center justify-between gap-2 px-3 py-2"
                        >
                            <div class="flex min-w-0 items-center gap-2">
                                <span
                                    class="truncate text-sm font-medium text-foreground"
                                >
                                    {{
                                        teamsById.get(row.team_id)?.name ??
                                        `Unidade #${row.team_id}`
                                    }}
                                </span>
                                <Badge
                                    v-if="
                                        teamsById.get(row.team_id)?.isActive ===
                                        false
                                    "
                                    variant="secondary"
                                    class="text-[10px]"
                                >
                                    Inativa
                                </Badge>
                            </div>

                            <div class="flex items-center gap-2">
                                <Select
                                    :model-value="row.role"
                                    @update:model-value="
                                        (value) =>
                                            updateMembershipRole(
                                                row.team_id,
                                                value,
                                            )
                                    "
                                >
                                    <SelectTrigger class="h-8 w-36 text-xs">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="role in props.availableRoles"
                                            :key="role.value"
                                            :value="role.value"
                                        >
                                            {{ role.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>

                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon-sm"
                                    class="text-muted-foreground hover:text-destructive"
                                    title="Remover vínculo"
                                    @click="removeMembership(row.team_id)"
                                >
                                    <Trash2 class="size-4" />
                                </Button>
                            </div>
                        </div>
                    </div>

                    <p
                        v-else
                        class="rounded-md border border-dashed border-border px-3 py-4 text-center text-xs text-muted-foreground"
                    >
                        Nenhuma unidade vinculada a este usuário.
                    </p>
                </div>

                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary">
                            Cancelar
                        </Button>
                    </DialogClose>

                    <Button
                        type="submit"
                        :disabled="form.processing"
                        data-test="user-form-submit"
                    >
                        {{ isEditing ? 'Salvar alterações' : 'Criar usuário' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
