import { REPORT_ICON_MAP } from '@/features/reports/reportIcons';
import type {
    ReportCommentTemplate,
    ReportIconKind,
    ReportParameter,
} from '@/features/reports/types';

export interface QuickCommentStatusOption {
    value: ReportIconKind;
    label: string;
    colorClass: string;
    badgeClass: string;
    previewSymbol: string;
    iconSrc: string;
    iconAlt: string;
}

export const quickCommentStatusOptions: QuickCommentStatusOption[] = [
    {
        value: 'success',
        label: 'Conformidade',
        colorClass: 'text-emerald-600',
        badgeClass:
            'border-emerald-500/25 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
        previewSymbol: '✓',
        iconSrc: REPORT_ICON_MAP.success.src,
        iconAlt: REPORT_ICON_MAP.success.alt,
    },
    {
        value: 'warning',
        label: 'Atenção',
        colorClass: 'text-amber-500',
        badgeClass:
            'border-amber-500/25 bg-amber-500/10 text-amber-700 dark:text-amber-300',
        previewSymbol: '⚠',
        iconSrc: REPORT_ICON_MAP.warning.src,
        iconAlt: REPORT_ICON_MAP.warning.alt,
    },
    {
        value: 'error',
        label: 'Erro',
        colorClass: 'text-red-600',
        badgeClass:
            'border-red-500/25 bg-red-500/10 text-red-700 dark:text-red-300',
        previewSymbol: '✕',
        iconSrc: REPORT_ICON_MAP.error.src,
        iconAlt: REPORT_ICON_MAP.error.alt,
    },
    {
        value: 'info',
        label: 'Informação',
        colorClass: 'text-blue-600',
        badgeClass:
            'border-blue-500/25 bg-blue-500/10 text-blue-700 dark:text-blue-300',
        previewSymbol: 'ⓘ',
        iconSrc: REPORT_ICON_MAP.info.src,
        iconAlt: REPORT_ICON_MAP.info.alt,
    },
];

const statusMap = new Map<ReportIconKind, QuickCommentStatusOption>(
    quickCommentStatusOptions.map((option) => [option.value, option]),
);

export function getQuickCommentStatusOption(
    status: ReportIconKind | null,
): QuickCommentStatusOption | null {
    return status ? (statusMap.get(status) ?? null) : null;
}

export function naturalJoinNames(names: string[]): string {
    if (names.length <= 1) {
        return names[0] ?? '';
    }

    return `${names.slice(0, -1).join(', ')} e ${names.at(-1)}`;
}

export function matchTemplateParameters(
    parameterNames: string[],
    availableParameters: ReportParameter[],
): { matchedIds: number[]; unmatchedNames: string[] } {
    const matchedIds: number[] = [];
    const unmatchedNames: string[] = [];

    for (const rawName of parameterNames) {
        const trimmed = rawName.trim();

        if (trimmed === '') {
            continue;
        }

        const normalized = trimmed.toLowerCase();
        const match = availableParameters.find(
            (parameter) => parameter.name.trim().toLowerCase() === normalized,
        );

        if (match) {
            if (!matchedIds.includes(match.id)) {
                matchedIds.push(match.id);
            }
        } else if (
            !unmatchedNames.some((item) => item.toLowerCase() === normalized)
        ) {
            unmatchedNames.push(trimmed);
        }
    }

    return { matchedIds, unmatchedNames };
}

export function filterQuickCommentTemplates(
    templates: ReportCommentTemplate[],
    query: string,
): ReportCommentTemplate[] {
    const normalized = query.trim().toLowerCase();

    if (!normalized) {
        return templates;
    }

    return templates.filter((template) => {
        const statusLabel =
            getQuickCommentStatusOption(template.status)?.label.toLowerCase() ??
            '';
        const paramsText = (template.parameter_names ?? [])
            .join(' ')
            .toLowerCase();

        return (
            template.body.toLowerCase().includes(normalized) ||
            paramsText.includes(normalized) ||
            statusLabel.includes(normalized)
        );
    });
}

export function sortQuickCommentTemplates(
    templates: ReportCommentTemplate[],
): ReportCommentTemplate[] {
    return [...templates].sort((a, b) =>
        a.body.localeCompare(b.body, 'pt-BR', { sensitivity: 'base' }),
    );
}
