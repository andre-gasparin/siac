export interface SuggestionNavigationSection {
    id: number;
    item: { suggestions: unknown[] } | null;
}

/**
 * Próximo sistema (na ordem do relatório, voltando ao início) que tem
 * correção da IA pendente, ignorando o próprio sistema informado.
 */
export function findNextCorrectionSystemId(
    sections: SuggestionNavigationSection[],
    fromSystemId: number | null,
): number | null {
    const startIndex = sections.findIndex(
        (section) => section.id === fromSystemId,
    );

    for (let step = 1; step <= sections.length; step++) {
        const candidate =
            sections[(startIndex + step + sections.length) % sections.length];

        if (
            candidate &&
            candidate.id !== fromSystemId &&
            (candidate.item?.suggestions.length ?? 0) > 0
        ) {
            return candidate.id;
        }
    }

    return null;
}
