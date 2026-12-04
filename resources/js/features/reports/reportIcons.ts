import type { ReportIconKind } from '@/features/reports/types';

export interface ReportIconMeta {
    kind: ReportIconKind;
    src: string;
    alt: string;
}

export const REPORT_ICON_MAP: Record<ReportIconKind, ReportIconMeta> = {
    info: {
        kind: 'info',
        src: '/images/report-icons/informacao.svg',
        alt: 'Informação',
    },
    error: {
        kind: 'error',
        src: '/images/report-icons/ocorrencia.svg',
        alt: 'Ocorrência',
    },
    warning: {
        kind: 'warning',
        src: '/images/report-icons/atencao.svg',
        alt: 'Atenção',
    },
    success: {
        kind: 'success',
        src: '/images/report-icons/conformidade.svg',
        alt: 'Conformidade',
    },
};

export function normalizeReportIconKind(value: unknown): ReportIconKind {
    if (
        value === 'error' ||
        value === 'warning' ||
        value === 'success' ||
        value === 'info'
    ) {
        return value;
    }

    return 'info';
}

export function getReportIconMeta(kind: unknown): ReportIconMeta {
    return REPORT_ICON_MAP[normalizeReportIconKind(kind)];
}

export function resolveReportIconKindFromSrc(
    src: string | null | undefined,
): ReportIconKind | null {
    if (!src) {
        return null;
    }

    for (const meta of Object.values(REPORT_ICON_MAP)) {
        if (src.includes(meta.src)) {
            return meta.kind;
        }
    }

    return null;
}

export function hydrateReportIconsInHtml(html: string): string {
    if (!html || typeof DOMParser === 'undefined') {
        return html;
    }

    if (!html.includes('data-report-icon')) {
        return html;
    }

    const parsed = new DOMParser().parseFromString(html, 'text/html');
    const iconElements = parsed.body.querySelectorAll('span[data-report-icon]');

    iconElements.forEach((element) => {
        const kind = normalizeReportIconKind(
            element.getAttribute('data-report-icon'),
        );
        const meta = REPORT_ICON_MAP[kind];

        element.setAttribute('data-report-icon', kind);
        element.setAttribute('class', `report-icon report-icon-${kind}`);

        const existingImg = element.querySelector('img');

        if (
            existingImg &&
            existingImg.getAttribute('src') === meta.src &&
            existingImg.classList.contains('siac-marcador')
        ) {
            return;
        }

        const img = parsed.createElement('img');
        img.setAttribute('src', meta.src);
        img.setAttribute('alt', meta.alt);
        img.setAttribute('width', '20');
        img.setAttribute('height', '20');
        img.setAttribute('class', 'siac-marcador');

        element.replaceChildren(img);
    });

    return parsed.body.innerHTML;
}
