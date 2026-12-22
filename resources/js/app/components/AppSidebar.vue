<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Activity,
    Building2,
    Calculator,
    ClipboardEdit,
    CloudDownload,
    FileSpreadsheet,
    FileText,
    LayoutGrid,
    Table,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/app/components/AppLogo.vue';
import AppLogoIcon from '@/app/components/AppLogoIcon.vue';
import NavMain from '@/app/components/NavMain.vue';
import NavUser from '@/app/components/NavUser.vue';
import { dashboard } from '@/routes';
import { index as calculationsIndex } from '@/routes/calculations';
import { index as dataEntryIndex } from '@/routes/data-entry';
import { index as legacyImportsIndex } from '@/routes/legacy-imports';
import { index as reportsIndex } from '@/routes/reports';
import { index as spreadsheetImportsIndex } from '@/routes/spreadsheet-imports';
import { index as statisticalAnalysisIndex } from '@/routes/statistical-analysis';
import { index as teamsIndex } from '@/routes/teams';
import { index as usersIndex } from '@/routes/users';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/shared/components/ui/sidebar';
import type { NavItem } from '@/shared/types';

const page = usePage();

const dashboardUrl = computed(() =>
    page.props.currentTeam ? dashboard(page.props.currentTeam.slug).url : '/',
);

const dataEntryUrl = computed(() =>
    page.props.currentTeam
        ? dataEntryIndex.url({ current_team: page.props.currentTeam.slug })
        : '#',
);

const spreadsheetImportsUrl = computed(() =>
    page.props.currentTeam
        ? spreadsheetImportsIndex.url({
              current_team: page.props.currentTeam.slug,
          })
        : '#',
);

const dataTableUrl = computed(() =>
    page.props.currentTeam
        ? `/${page.props.currentTeam.slug}/tabela-dados`
        : '#',
);

const statisticalAnalysisUrl = computed(() =>
    page.props.currentTeam
        ? statisticalAnalysisIndex.url({
              current_team: page.props.currentTeam.slug,
          })
        : '#',
);

const reportsUrl = computed(() => {
    if (!page.props.currentTeam) {
        return '#';
    }

    return isAdmin.value
        ? reportsIndex.url({ current_team: page.props.currentTeam.slug })
        : `/${page.props.currentTeam.slug}/meus-relatorios`;
});

const isAdmin = computed(() => Boolean(page.props.auth?.user?.is_admin));

const mainNavItems = computed<NavItem[]>(() => {
    const items: NavItem[] = [
        {
            title: 'Dashboard',
            href: dashboardUrl.value,
            icon: LayoutGrid,
        },
        {
            title: 'Entrada de dados',
            href: dataEntryUrl.value,
            icon: ClipboardEdit,
        },
        {
            title: 'Importar Planilha',
            href: spreadsheetImportsUrl.value,
            icon: FileSpreadsheet,
        },
        {
            title: 'Tabela de dados',
            href: dataTableUrl.value,
            icon: Table,
        },
        {
            title: 'Controle Estatístico',
            href: statisticalAnalysisUrl.value,
            icon: Activity,
        },
        {
            title: 'Relatórios',
            href: reportsUrl.value,
            icon: FileText,
        },
        {
            title: 'Unidades',
            href: teamsIndex(),
            icon: Building2,
        },
    ];

    if (isAdmin.value && page.props.currentTeam) {
        items.splice(5, 0, {
            title: 'Cálculos',
            href: calculationsIndex.url({
                current_team: page.props.currentTeam.slug,
            }),
            icon: Calculator,
        });
    }

    if (isAdmin.value) {
        items.push({
            title: 'Usuários',
            href: usersIndex(),
            icon: Users,
        });
    }

    if (isAdmin.value && page.props.currentTeam) {
        items.push({
            title: 'Importar Legado',
            href: legacyImportsIndex.url({
                current_team: page.props.currentTeam.slug,
            }),
            icon: CloudDownload,
        });
    }

    return items;
});
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" class="py-0" as-child>
                        <Link :href="dashboardUrl" aria-label="Consucal">
                            <AppLogo
                                large
                                class="group-data-[collapsible=icon]:hidden"
                            />
                            <AppLogoIcon
                                class="mx-auto hidden size-6 object-contain group-data-[collapsible=icon]:block"
                            />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
