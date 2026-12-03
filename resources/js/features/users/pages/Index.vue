<script setup lang="ts">
import { Head, router, setLayoutProps, usePage } from '@inertiajs/vue3';
import {
    Building2,
    Info,
    Pencil,
    Plus,
    Search,
    ShieldCheck,
    Trash2,
    Users,
    UserX,
    X,
} from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import DeleteUserModal from '@/features/users/components/DeleteUserModal.vue';
import RolesInfoDialog from '@/features/users/components/RolesInfoDialog.vue';
import UserFormModal from '@/features/users/components/UserFormModal.vue';
import type {
    ManagedTeamOption,
    ManagedUser,
    RoleOption,
    UserFilters,
    UserSummary,
} from '@/features/users/types';
import { index } from '@/routes/users';
import { Badge } from '@/shared/components/ui/badge';
import { Button } from '@/shared/components/ui/button';
import { Input } from '@/shared/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/shared/components/ui/select';
import type { TeamRole } from '@/shared/types';

type Props = {
    users: ManagedUser[];
    teams: ManagedTeamOption[];
    filters: UserFilters;
    summary: UserSummary;
    availableRoles: RoleOption[];
};

const props = defineProps<Props>();
const page = usePage();

const currentUserId = computed(() => Number(page.props.auth?.user?.id ?? 0));

const filterForm = reactive<UserFilters>({ ...props.filters });
const teamSearch = ref('');
const formModalOpen = ref(false);
const editingUser = ref<ManagedUser | null>(null);
const deleteModalOpen = ref(false);
const deletingUser = ref<ManagedUser | null>(null);
const rolesInfoOpen = ref(false);

let searchTimeout: ReturnType<typeof setTimeout> | null = null;

watch(
    () => props.filters,
    (filters) => {
        Object.assign(filterForm, filters);
    },
);

watch(
    () => filterForm.search,
    () => {
        if (searchTimeout) {
            clearTimeout(searchTimeout);
        }

        searchTimeout = setTimeout(() => visitWithFilters(), 300);
    },
);

const normalizedFilters = () => ({
    ...(filterForm.search ? { search: filterForm.search } : {}),
    ...(filterForm.team !== 'all' ? { team: filterForm.team } : {}),
    ...(filterForm.type !== 'all' ? { type: filterForm.type } : {}),
});

const visitWithFilters = () => {
    router.visit(index({ query: normalizedFilters() }), {
        only: ['users', 'teams', 'filters', 'summary'],
        preserveScroll: true,
        preserveState: true,
        replace: true,
    });
};

const selectTeamFilter = (teamValue: string) => {
    if (filterForm.team === teamValue) {
        return;
    }

    filterForm.team = teamValue;
    visitWithFilters();
};

const selectTypeFilter = (typeValue: unknown) => {
    filterForm.type = String(typeValue) as UserFilters['type'];
    visitWithFilters();
};

const hasActiveFilters = computed(
    () =>
        filterForm.search !== '' ||
        filterForm.team !== 'all' ||
        filterForm.type !== 'all',
);

const clearFilters = () => {
    filterForm.search = '';
    filterForm.team = 'all';
    filterForm.type = 'all';
    visitWithFilters();
};

const filteredTeams = computed(() => {
    const query = teamSearch.value.trim().toLowerCase();

    if (!query) {
        return props.teams;
    }

    return props.teams.filter((team) =>
        team.name.toLowerCase().includes(query),
    );
});

const selectedTeam = computed(() => {
    if (filterForm.team === 'all' || filterForm.team === 'none') {
        return null;
    }

    const id = Number(filterForm.team);

    return props.teams.find((team) => team.id === id) ?? null;
});

const defaultTeamIdForCreate = computed(() => selectedTeam.value?.id ?? null);

const openCreateModal = () => {
    editingUser.value = null;
    formModalOpen.value = true;
};

const openEditModal = (user: ManagedUser) => {
    editingUser.value = user;
    formModalOpen.value = true;
};

const openDeleteModal = (user: ManagedUser) => {
    deletingUser.value = user;
    deleteModalOpen.value = true;
};

const initials = (name: string) =>
    name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0])
        .join('')
        .toUpperCase();

const roleBadgeVariant = (
    role: TeamRole,
): 'default' | 'secondary' | 'outline' => {
    if (role === 'owner') {
        return 'default';
    }

    if (role === 'admin') {
        return 'secondary';
    }

    return 'outline';
};

setLayoutProps({
    breadcrumbs: [
        {
            title: 'Usuários',
            href: index(),
        },
    ],
});
</script>

<template>
    <div class="contents">
        <Head title="Usuários" />

        <main class="flex flex-1 flex-col bg-background text-foreground">
            <section class="flex flex-col gap-5 px-4 py-4 md:px-6">
                <div
                    class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="space-y-1">
                        <h1 class="text-xl font-semibold tracking-tight">
                            Usuários e Empresas
                        </h1>
                        <p class="text-sm text-muted-foreground">
                            Gerencie todos os usuários do sistema,
                            administradores globais e seus vínculos com cada
                            unidade.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            class="gap-1.5"
                            data-test="open-roles-info"
                            @click="rolesInfoOpen = true"
                        >
                            <Info class="size-4" />
                            Papéis e permissões
                        </Button>

                        <Button
                            type="button"
                            size="sm"
                            class="gap-1.5"
                            data-test="create-user-button"
                            @click="openCreateModal"
                        >
                            <Plus class="size-4" />
                            Novo usuário
                        </Button>
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div
                        class="flex items-center justify-between rounded-lg border border-border bg-card px-4 py-3"
                    >
                        <div>
                            <p class="text-xs text-muted-foreground">
                                Total de usuários
                            </p>
                            <p class="text-xl font-semibold">
                                {{ props.summary.totalUsers }}
                            </p>
                        </div>
                        <Users class="size-5 text-muted-foreground" />
                    </div>

                    <div
                        class="flex items-center justify-between rounded-lg border border-border bg-card px-4 py-3"
                    >
                        <div>
                            <p class="text-xs text-muted-foreground">
                                Admins globais
                            </p>
                            <p class="text-xl font-semibold">
                                {{ props.summary.adminUsers }}
                            </p>
                        </div>
                        <ShieldCheck class="size-5 text-primary" />
                    </div>

                    <div
                        class="flex items-center justify-between rounded-lg border border-border bg-card px-4 py-3"
                    >
                        <div>
                            <p class="text-xs text-muted-foreground">
                                Empresas (Unidades)
                            </p>
                            <p class="text-xl font-semibold">
                                {{ props.summary.totalTeams }}
                            </p>
                        </div>
                        <Building2 class="size-5 text-muted-foreground" />
                    </div>

                    <div
                        class="flex items-center justify-between rounded-lg border border-border bg-card px-4 py-3"
                    >
                        <div>
                            <p class="text-xs text-muted-foreground">
                                Sem unidade vinculada
                            </p>
                            <p class="text-xl font-semibold">
                                {{ props.summary.withoutTeamUsers }}
                            </p>
                        </div>
                        <UserX class="size-5 text-muted-foreground" />
                    </div>
                </div>

                <div
                    class="grid items-start gap-5 lg:grid-cols-[290px_minmax(0,1fr)]"
                >
                    <aside
                        class="flex flex-col gap-3 rounded-lg border border-border bg-card p-3"
                    >
                        <div class="flex items-center justify-between">
                            <h2
                                class="flex items-center gap-1.5 text-sm font-medium"
                            >
                                <Building2
                                    class="size-4 text-muted-foreground"
                                />
                                Empresas (Unidades)
                            </h2>
                            <Badge variant="secondary" class="text-[11px]">
                                {{ props.teams.length }}
                            </Badge>
                        </div>

                        <div class="relative">
                            <Search
                                class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                            />
                            <Input
                                v-model="teamSearch"
                                placeholder="Filtrar unidades..."
                                class="h-8 pl-8 text-xs"
                            />
                        </div>

                        <div
                            class="flex max-h-[520px] flex-col gap-1 overflow-y-auto pr-1"
                        >
                            <button
                                type="button"
                                class="flex items-center justify-between rounded-md px-2.5 py-2 text-left text-xs transition-colors"
                                :class="
                                    filterForm.team === 'all'
                                        ? 'bg-primary font-medium text-primary-foreground'
                                        : 'text-foreground hover:bg-muted'
                                "
                                @click="selectTeamFilter('all')"
                            >
                                <span>Todas as unidades</span>
                                <span class="opacity-80">
                                    {{ props.summary.totalUsers }}
                                </span>
                            </button>

                            <button
                                type="button"
                                class="flex items-center justify-between rounded-md px-2.5 py-2 text-left text-xs transition-colors"
                                :class="
                                    filterForm.team === 'none'
                                        ? 'bg-primary font-medium text-primary-foreground'
                                        : 'text-foreground hover:bg-muted'
                                "
                                @click="selectTeamFilter('none')"
                            >
                                <span>Sem unidade</span>
                                <span class="opacity-80">
                                    {{ props.summary.withoutTeamUsers }}
                                </span>
                            </button>

                            <div class="my-1 border-t border-border" />

                            <button
                                v-for="team in filteredTeams"
                                :key="team.id"
                                type="button"
                                class="flex items-center justify-between gap-2 rounded-md px-2.5 py-2 text-left text-xs transition-colors"
                                :class="
                                    filterForm.team === String(team.id)
                                        ? 'bg-primary font-medium text-primary-foreground'
                                        : 'text-foreground hover:bg-muted'
                                "
                                @click="selectTeamFilter(String(team.id))"
                            >
                                <span class="flex min-w-0 items-center gap-2">
                                    <span
                                        class="size-2 shrink-0 rounded-full"
                                        :class="
                                            team.isActive
                                                ? 'bg-emerald-500'
                                                : 'bg-muted-foreground/40'
                                        "
                                    />
                                    <span class="truncate">{{
                                        team.name
                                    }}</span>
                                </span>
                                <span class="shrink-0 opacity-80">
                                    {{ team.membersCount }}
                                </span>
                            </button>

                            <p
                                v-if="filteredTeams.length === 0"
                                class="py-4 text-center text-xs text-muted-foreground"
                            >
                                Nenhuma unidade encontrada.
                            </p>
                        </div>
                    </aside>

                    <div class="flex flex-col gap-3">
                        <div
                            class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between"
                        >
                            <div
                                class="flex flex-1 flex-wrap items-center gap-2"
                            >
                                <div class="relative min-w-[220px] flex-1">
                                    <Search
                                        class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                                    />
                                    <Input
                                        v-model="filterForm.search"
                                        placeholder="Buscar por nome ou e-mail..."
                                        class="h-8 pl-8 text-xs"
                                    />
                                </div>

                                <Select
                                    :model-value="filterForm.type"
                                    @update:model-value="selectTypeFilter"
                                >
                                    <SelectTrigger
                                        class="h-8 w-auto gap-2 text-xs"
                                    >
                                        <span class="text-muted-foreground">
                                            Perfil
                                        </span>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Todos
                                        </SelectItem>
                                        <SelectItem value="admin">
                                            Admin global
                                        </SelectItem>
                                        <SelectItem value="user">
                                            Usuário comum
                                        </SelectItem>
                                    </SelectContent>
                                </Select>

                                <Button
                                    v-if="hasActiveFilters"
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="h-8 gap-1 px-2 text-xs text-muted-foreground"
                                    @click="clearFilters"
                                >
                                    <X class="size-3.5" />
                                    Limpar
                                </Button>
                            </div>

                            <p class="text-xs text-muted-foreground">
                                {{ props.users.length }}
                                {{
                                    props.users.length === 1
                                        ? 'usuário'
                                        : 'usuários'
                                }}
                                <span v-if="selectedTeam">
                                    em
                                    <strong>{{ selectedTeam.name }}</strong>
                                </span>
                                <span v-else-if="filterForm.team === 'none'">
                                    sem unidade vinculada
                                </span>
                            </p>
                        </div>

                        <div
                            class="overflow-x-auto rounded-lg border border-border bg-card"
                        >
                            <table
                                v-if="props.users.length > 0"
                                class="w-full text-left text-sm"
                            >
                                <thead
                                    class="border-b border-border bg-muted/40 text-xs text-muted-foreground"
                                >
                                    <tr>
                                        <th class="px-4 py-2.5 font-medium">
                                            Usuário
                                        </th>
                                        <th class="px-4 py-2.5 font-medium">
                                            Unidades e papéis
                                        </th>
                                        <th
                                            class="px-4 py-2.5 text-right font-medium"
                                        >
                                            Ações
                                        </th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-border">
                                    <tr
                                        v-for="user in props.users"
                                        :key="user.id"
                                        class="hover:bg-muted/20"
                                    >
                                        <td class="px-4 py-3 align-top">
                                            <div class="flex items-start gap-3">
                                                <div
                                                    class="flex size-8 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-semibold text-foreground"
                                                >
                                                    {{ initials(user.name) }}
                                                </div>
                                                <div class="min-w-0">
                                                    <div
                                                        class="flex flex-wrap items-center gap-1.5"
                                                    >
                                                        <span
                                                            class="font-medium text-foreground"
                                                        >
                                                            {{ user.name }}
                                                        </span>
                                                        <Badge
                                                            v-if="user.isAdmin"
                                                            variant="default"
                                                            class="gap-1 text-[10px]"
                                                        >
                                                            <ShieldCheck
                                                                class="size-3"
                                                            />
                                                            Admin global
                                                        </Badge>
                                                        <Badge
                                                            v-if="
                                                                user.id ===
                                                                currentUserId
                                                            "
                                                            variant="outline"
                                                            class="text-[10px]"
                                                        >
                                                            Você
                                                        </Badge>
                                                    </div>
                                                    <p
                                                        class="text-xs text-muted-foreground"
                                                    >
                                                        {{ user.email }}
                                                    </p>
                                                </div>
                                            </div>
                                        </td>

                                        <td class="px-4 py-3 align-top">
                                            <div
                                                v-if="
                                                    user.memberships.length > 0
                                                "
                                                class="flex flex-wrap gap-1.5"
                                            >
                                                <button
                                                    v-for="membership in user.memberships"
                                                    :key="membership.teamId"
                                                    type="button"
                                                    class="inline-flex items-center gap-1 rounded-md border border-border bg-background px-2 py-0.5 text-xs transition-colors hover:bg-muted"
                                                    @click="
                                                        selectTeamFilter(
                                                            String(
                                                                membership.teamId,
                                                            ),
                                                        )
                                                    "
                                                >
                                                    <span
                                                        class="font-medium text-foreground"
                                                    >
                                                        {{
                                                            membership.teamName
                                                        }}
                                                    </span>
                                                    <Badge
                                                        :variant="
                                                            roleBadgeVariant(
                                                                membership.role,
                                                            )
                                                        "
                                                        class="px-1.5 py-0 text-[10px]"
                                                    >
                                                        {{
                                                            membership.roleLabel
                                                        }}
                                                    </Badge>
                                                </button>
                                            </div>
                                            <span
                                                v-else
                                                class="text-xs text-muted-foreground"
                                            >
                                                Sem unidade vinculada
                                            </span>
                                        </td>

                                        <td
                                            class="px-4 py-3 text-right align-top"
                                        >
                                            <div
                                                class="inline-flex items-center gap-1"
                                            >
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon-sm"
                                                    title="Editar usuário"
                                                    :data-test="`edit-user-${user.id}`"
                                                    @click="openEditModal(user)"
                                                >
                                                    <Pencil class="size-4" />
                                                </Button>

                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon-sm"
                                                    class="text-muted-foreground hover:text-destructive"
                                                    :disabled="
                                                        user.id ===
                                                        currentUserId
                                                    "
                                                    :title="
                                                        user.id ===
                                                        currentUserId
                                                            ? 'Você não pode excluir a própria conta'
                                                            : 'Remover usuário'
                                                    "
                                                    :data-test="`delete-user-${user.id}`"
                                                    @click="
                                                        openDeleteModal(user)
                                                    "
                                                >
                                                    <Trash2 class="size-4" />
                                                </Button>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>

                            <div
                                v-else
                                class="flex flex-col items-center justify-center gap-3 px-4 py-12 text-center"
                            >
                                <Users
                                    class="size-8 text-muted-foreground/50"
                                />
                                <div class="space-y-1">
                                    <p class="text-sm font-medium">
                                        Nenhum usuário encontrado
                                    </p>
                                    <p class="text-xs text-muted-foreground">
                                        Ajuste os filtros ou cadastre um novo
                                        usuário.
                                    </p>
                                </div>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    class="gap-1.5"
                                    @click="openCreateModal"
                                >
                                    <Plus class="size-4" />
                                    Novo usuário
                                </Button>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </main>

        <UserFormModal
            v-model:open="formModalOpen"
            :user="editingUser"
            :teams="props.teams"
            :available-roles="props.availableRoles"
            :current-user-id="currentUserId"
            :default-team-id="defaultTeamIdForCreate"
            @open-roles-info="rolesInfoOpen = true"
        />

        <DeleteUserModal v-model:open="deleteModalOpen" :user="deletingUser" />

        <RolesInfoDialog v-model:open="rolesInfoOpen" />
    </div>
</template>
