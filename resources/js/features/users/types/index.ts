import type { TeamRole } from '@/shared/types';

export type ManagedTeamOption = {
    id: number;
    name: string;
    slug: string;
    isActive: boolean;
    isPersonal: boolean;
    membersCount: number;
};

export type UserMembershipItem = {
    teamId: number;
    teamName: string;
    teamSlug: string;
    teamIsActive: boolean;
    role: TeamRole;
    roleLabel: string;
};

export type ManagedUser = {
    id: number;
    name: string;
    email: string;
    isAdmin: boolean;
    createdAt: string | null;
    memberships: UserMembershipItem[];
};

export type UserFilters = {
    search: string;
    team: string;
    type: 'all' | 'admin' | 'user';
};

export type UserSummary = {
    totalUsers: number;
    adminUsers: number;
    withoutTeamUsers: number;
    totalTeams: number;
};

export type RoleOption = {
    value: TeamRole;
    label: string;
};
