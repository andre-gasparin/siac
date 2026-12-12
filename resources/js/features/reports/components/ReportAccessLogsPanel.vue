<script setup lang="ts">
import {
    Bot,
    ChevronDown,
    Globe,
    Link2,
    Monitor,
    Search,
    ShieldCheck,
    Smartphone,
    Tablet,
    UserRoundCheck,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import type {
    ReportAccessLogEntry,
    ReportAccessSummary,
} from '@/features/reports/types';

const props = withDefaults(
    defineProps<{
        accessLogs: ReportAccessLogEntry[];
        accessSummary?: ReportAccessSummary;
        recipientFilter?: {
            id: number | null;
            label: string;
            email: string;
        } | null;
    }>(),
    {
        accessSummary: undefined,
        recipientFilter: null,
    },
);

const emit = defineEmits<{
    clearRecipientFilter: [];
}>();

type MethodFilter = 'all' | 'token' | 'authenticated';

const methodFilter = ref<MethodFilter>('all');
const searchQuery = ref('');
const expandedLogIds = ref<Record<number, boolean>>({});

const summary = computed<ReportAccessSummary>(() => {
    if (props.accessSummary) {
        return props.accessSummary;
    }

    const uniqueEmails = new Set<string>();
    const tokenEmails = new Set<string>();
    const authEmails = new Set<string>();
    let tokenCount = 0;
    let authCount = 0;

    for (const log of props.accessLogs) {
        const key = log.visitor_email.toLowerCase();
        uniqueEmails.add(key);

        if (log.access_method === 'token') {
            tokenCount += 1;
            tokenEmails.add(key);
        } else {
            authCount += 1;
            authEmails.add(key);
        }
    }

    return {
        total_accesses: props.accessLogs.length,
        unique_visitors: uniqueEmails.size,
        token_accesses: tokenCount,
        authenticated_accesses: authCount,
        token_unique_visitors: tokenEmails.size,
        authenticated_unique_visitors: authEmails.size,
    };
});

const filteredLogs = computed(() => {
    const query = searchQuery.value.trim().toLowerCase();

    return props.accessLogs.filter((log) => {
        if (
            methodFilter.value !== 'all' &&
            log.access_method !== methodFilter.value
        ) {
            return false;
        }

        if (props.recipientFilter) {
            const matchesId =
                props.recipientFilter.id !== null &&
                log.report_recipient_id === props.recipientFilter.id;
            const matchesEmail =
                log.visitor_email.toLowerCase() ===
                props.recipientFilter.email.toLowerCase();

            if (!matchesId && !matchesEmail) {
                return false;
            }
        }

        if (query !== '') {
            const haystack = [
                log.visitor_name,
                log.visitor_email,
                log.ip_address ?? '',
                log.browser ?? '',
                log.os ?? '',
            ]
                .join(' ')
                .toLowerCase();

            if (!haystack.includes(query)) {
                return false;
            }
        }

        return true;
    });
});

function toggleDetails(logId: number): void {
    expandedLogIds.value[logId] = !expandedLogIds.value[logId];
}

function formatDateTimeWithSeconds(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    try {
        return new Intl.DateTimeFormat('pt-BR', {
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
        }).format(new Date(value));
    } catch {
        return value;
    }
}

function deviceIcon(deviceType: ReportAccessLogEntry['device_type']) {
    switch (deviceType) {
        case 'mobile':
            return Smartphone;
        case 'tablet':
            return Tablet;
        case 'bot':
            return Bot;
        default:
            return Monitor;
    }
}

function deviceLabel(deviceType: ReportAccessLogEntry['device_type']): string {
    switch (deviceType) {
        case 'desktop':
            return 'Desktop';
        case 'mobile':
            return 'Mobile';
        case 'tablet':
            return 'Tablet';
        case 'bot':
            return 'Bot / Preview';
        default:
            return 'Dispositivo desconhecido';
    }
}

function environmentSummary(log: ReportAccessLogEntry): string {
    const parts = [deviceLabel(log.device_type)];

    if (log.browser) {
        parts.push(log.browser);
    }

    if (log.os) {
        parts.push(log.os);
    }

    return parts.join(' · ');
}
</script>

<template>
    <div class="space-y-3.5">
        <!-- Cards de Resumo -->
        <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
            <div
                class="rounded-xl border border-border/70 bg-muted/20 px-3 py-2.5"
            >
                <div class="text-[10.5px] font-medium text-muted-foreground">
                    Total de acessos
                </div>
                <div class="mt-0.5 text-base font-semibold text-foreground">
                    {{ summary.total_accesses }}
                </div>
            </div>
            <div
                class="rounded-xl border border-border/70 bg-muted/20 px-3 py-2.5"
            >
                <div class="text-[10.5px] font-medium text-muted-foreground">
                    Visitantes únicos
                </div>
                <div class="mt-0.5 text-base font-semibold text-foreground">
                    {{ summary.unique_visitors }}
                </div>
            </div>
            <div
                class="rounded-xl border border-border/70 bg-muted/20 px-3 py-2.5"
            >
                <div
                    class="flex items-center gap-1 text-[10.5px] font-medium text-sky-700 dark:text-sky-300"
                >
                    <Link2 class="size-3" />
                    <span>Via link público</span>
                </div>
                <div class="mt-0.5 text-base font-semibold text-foreground">
                    {{ summary.token_accesses }}
                </div>
            </div>
            <div
                class="rounded-xl border border-border/70 bg-muted/20 px-3 py-2.5"
            >
                <div
                    class="flex items-center gap-1 text-[10.5px] font-medium text-emerald-700 dark:text-emerald-300"
                >
                    <ShieldCheck class="size-3" />
                    <span>Autenticados (portal)</span>
                </div>
                <div class="mt-0.5 text-base font-semibold text-foreground">
                    {{ summary.authenticated_accesses }}
                </div>
            </div>
        </div>

        <!-- Filtros -->
        <div
            class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-border/70 bg-muted/15 p-2.5"
        >
            <div class="flex flex-wrap items-center gap-1.5">
                <button
                    type="button"
                    class="rounded-lg px-2.5 py-1 text-[11.5px] font-medium transition"
                    :class="
                        methodFilter === 'all'
                            ? 'bg-primary text-primary-foreground shadow-2xs'
                            : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                    "
                    @click="methodFilter = 'all'"
                >
                    Todos ({{ accessLogs.length }})
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-[11.5px] font-medium transition"
                    :class="
                        methodFilter === 'token'
                            ? 'bg-sky-600 text-white shadow-2xs dark:bg-sky-500'
                            : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                    "
                    @click="methodFilter = 'token'"
                >
                    <Link2 class="size-3" />
                    <span>Link público</span>
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-[11.5px] font-medium transition"
                    :class="
                        methodFilter === 'authenticated'
                            ? 'bg-emerald-600 text-white shadow-2xs dark:bg-emerald-500'
                            : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                    "
                    @click="methodFilter = 'authenticated'"
                >
                    <ShieldCheck class="size-3" />
                    <span>Autenticado</span>
                </button>
            </div>

            <div class="relative min-w-[200px] flex-1 sm:max-w-xs">
                <Search
                    class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                />
                <input
                    v-model="searchQuery"
                    type="text"
                    placeholder="Filtrar por nome, e-mail, IP..."
                    class="h-8 w-full rounded-lg border border-input bg-background pr-2.5 pl-8 text-xs text-foreground placeholder:text-muted-foreground focus:ring-1 focus:ring-primary focus:outline-hidden"
                />
            </div>
        </div>

        <!-- Chip de filtro ativo por destinatário -->
        <div
            v-if="recipientFilter"
            class="flex items-center justify-between gap-2 rounded-lg border border-primary/25 bg-primary/5 px-3 py-1.5 text-xs"
        >
            <span class="text-foreground">
                Filtrando acessos de
                <strong>{{ recipientFilter.label }}</strong>
                <span class="text-muted-foreground">
                    ({{ recipientFilter.email }})
                </span>
            </span>
            <button
                type="button"
                class="inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-[11px] font-medium text-primary transition hover:bg-primary/10"
                @click="emit('clearRecipientFilter')"
            >
                <X class="size-3" />
                <span>Limpar filtro</span>
            </button>
        </div>

        <!-- Aviso de truncamento quando houver mais de 200 registros -->
        <p
            v-if="summary.total_accesses > accessLogs.length"
            class="text-[11px] text-muted-foreground"
        >
            Exibindo os {{ accessLogs.length }} acessos mais recentes de
            {{ summary.total_accesses }} registrados.
        </p>

        <!-- Lista detalhada de acessos -->
        <div
            v-if="filteredLogs.length > 0"
            class="space-y-2"
            data-test="report-access-logs-list"
        >
            <div
                v-for="log in filteredLogs"
                :key="log.id"
                class="rounded-xl border border-border/75 bg-card px-3.5 py-2.5 text-xs transition hover:border-border"
            >
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0 flex-1 space-y-1">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span
                                class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                :class="
                                    log.access_method === 'authenticated'
                                        ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                                        : 'bg-sky-500/15 text-sky-700 dark:text-sky-300'
                                "
                            >
                                <ShieldCheck
                                    v-if="log.access_method === 'authenticated'"
                                    class="size-3"
                                />
                                <Link2 v-else class="size-3" />
                                <span>
                                    {{
                                        log.access_method === 'authenticated'
                                            ? 'Autenticado'
                                            : 'Link público'
                                    }}
                                </span>
                            </span>

                            <span class="font-semibold text-foreground">
                                {{ log.visitor_name }}
                            </span>
                            <span class="break-all text-muted-foreground">
                                ({{ log.visitor_email }})
                            </span>

                            <span
                                v-if="
                                    log.access_method === 'authenticated' &&
                                    log.report_recipient_id === null
                                "
                                class="inline-flex items-center gap-1 rounded-full bg-muted px-2 py-0.5 text-[10px] font-medium text-muted-foreground"
                                title="Usuário autenticado da empresa que não constava na lista de envio por e-mail"
                            >
                                <UserRoundCheck class="size-2.5" />
                                <span>Membro do portal</span>
                            </span>

                            <span
                                v-if="log.device_type === 'bot'"
                                class="inline-flex items-center gap-1 rounded-full bg-amber-500/15 px-2 py-0.5 text-[10px] font-semibold text-amber-700 dark:text-amber-300"
                            >
                                <Bot class="size-2.5" />
                                <span>Bot / Preview</span>
                            </span>
                        </div>

                        <div
                            class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-muted-foreground"
                        >
                            <span class="inline-flex items-center gap-1">
                                <component
                                    :is="deviceIcon(log.device_type)"
                                    class="size-3 text-muted-foreground/80"
                                />
                                <span>{{ environmentSummary(log) }}</span>
                            </span>

                            <span
                                v-if="log.ip_address"
                                class="inline-flex items-center gap-1 font-mono text-[10.5px]"
                            >
                                <Globe
                                    class="size-3 text-muted-foreground/80"
                                />
                                <span>{{ log.ip_address }}</span>
                            </span>

                            <button
                                v-if="log.user_agent || log.referer"
                                type="button"
                                class="inline-flex items-center gap-0.5 text-[10.5px] font-medium text-primary hover:underline"
                                @click="toggleDetails(log.id)"
                            >
                                <span>
                                    {{
                                        expandedLogIds[log.id]
                                            ? 'Ocultar detalhes técnicos'
                                            : 'Detalhes técnicos'
                                    }}
                                </span>
                                <ChevronDown
                                    class="size-3 transition-transform"
                                    :class="
                                        expandedLogIds[log.id]
                                            ? 'rotate-180'
                                            : ''
                                    "
                                />
                            </button>
                        </div>
                    </div>

                    <div
                        class="shrink-0 text-right font-mono text-[11px] text-muted-foreground"
                    >
                        {{ formatDateTimeWithSeconds(log.accessed_at) }}
                    </div>
                </div>

                <!-- Detalhes técnicos expansíveis -->
                <div
                    v-if="
                        expandedLogIds[log.id] &&
                        (log.user_agent || log.referer)
                    "
                    class="mt-2 space-y-1 rounded-lg border border-border/60 bg-muted/25 px-2.5 py-2 text-[11px] text-muted-foreground"
                >
                    <div v-if="log.referer" class="break-all">
                        <strong class="font-medium text-foreground">
                            Origem (Referer):
                        </strong>
                        <span class="font-mono text-[10.5px]">{{
                            log.referer
                        }}</span>
                    </div>
                    <div v-if="log.user_agent" class="break-all">
                        <strong class="font-medium text-foreground">
                            User-Agent:
                        </strong>
                        <span class="font-mono text-[10.5px]">{{
                            log.user_agent
                        }}</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Estado vazio -->
        <div
            v-else
            class="rounded-xl border border-dashed border-border/70 py-10 text-center text-xs text-muted-foreground"
        >
            <p class="font-medium text-foreground">
                Nenhum acesso encontrado com os filtros atuais.
            </p>
            <p class="mt-0.5 text-[11px]">
                Novos acessos via link público ou portal autenticado aparecerão
                aqui automaticamente.
            </p>
        </div>
    </div>
</template>
