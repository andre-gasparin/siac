import { ref } from 'vue';

export type DropPosition = 'before' | 'after';

export const DROP_BEFORE_CLASS =
    'border-t-2! border-t-primary! bg-primary/5 [border-top-style:dashed]!';
export const DROP_AFTER_CLASS =
    'border-b-2! border-b-primary! bg-primary/5 [border-bottom-style:dashed]!';

const resolveDropPosition = (
    e: DragEvent,
    fromIndex: number,
    overIndex: number,
): DropPosition => {
    const rect = (e.currentTarget as HTMLElement).getBoundingClientRect();
    const pos: DropPosition =
        e.clientY < rect.top + rect.height / 2 ? 'before' : 'after';

    if (fromIndex === overIndex - 1 && pos === 'before') {
        return 'after';
    }

    return fromIndex === overIndex + 1 && pos === 'after' ? 'before' : pos;
};

const reorderItems = <T extends { sort_order: number }>(
    items: T[],
    fromIndex: number,
    overIndex: number,
    position: DropPosition,
) => {
    const targetIndex = position === 'before' ? overIndex : overIndex + 1;
    const insertIndex = fromIndex < targetIndex ? targetIndex - 1 : targetIndex;

    if (insertIndex !== fromIndex) {
        const [moved] = items.splice(fromIndex, 1);
        items.splice(insertIndex, 0, moved);
        items.forEach((item, i) => (item.sort_order = i + 1));
    }
};

const isChildDragTarget = (e: DragEvent): boolean => {
    const current = e.currentTarget as HTMLElement | null;
    const related = e.relatedTarget as Node | null;

    return Boolean(current && related && current.contains(related));
};

export function useVerticalDragReorder<T extends { sort_order: number }>(
    getItems: () => T[],
    options?: { stopPropagation?: boolean },
) {
    const dragAllowed = ref(false);
    const dragIndex = ref<number | null>(null);
    const draggedOverIndex = ref<number | null>(null);
    const draggedOverPosition = ref<DropPosition | null>(null);

    const onDragStart = (e: DragEvent, index: number) => {
        dragIndex.value = index;

        if (e.dataTransfer) {
            e.dataTransfer.effectAllowed = 'move';
        }
    };

    const onDragOver = (e: DragEvent, index: number) => {
        if (dragIndex.value === null || dragIndex.value === index) {
            return;
        }

        e.preventDefault();

        if (options?.stopPropagation) {
            e.stopPropagation();
        }

        if (e.dataTransfer) {
            e.dataTransfer.dropEffect = 'move';
        }

        draggedOverIndex.value = index;
        draggedOverPosition.value = resolveDropPosition(
            e,
            dragIndex.value,
            index,
        );
    };

    const onDragLeave = (e: DragEvent) => {
        if (!isChildDragTarget(e)) {
            draggedOverIndex.value = null;
            draggedOverPosition.value = null;
        }
    };

    const onDragEnd = () => {
        dragAllowed.value = false;
        dragIndex.value = null;
        draggedOverIndex.value = null;
        draggedOverPosition.value = null;
    };

    const onDrop = (index: number) => {
        const fromIndex = dragIndex.value;
        const position = draggedOverPosition.value;
        onDragEnd();

        if (fromIndex !== null && fromIndex !== index && position) {
            reorderItems(getItems(), fromIndex, index, position);
        }
    };

    const isDropTarget = (index: number, pos: DropPosition): boolean =>
        draggedOverIndex.value === index && draggedOverPosition.value === pos;

    return {
        dragAllowed,
        dragIndex,
        onDragStart,
        onDragOver,
        onDragLeave,
        onDragEnd,
        onDrop,
        isDropTarget,
    };
}
