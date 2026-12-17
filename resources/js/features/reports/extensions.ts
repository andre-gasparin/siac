import { mergeAttributes, Node } from '@tiptap/core';
import Image from '@tiptap/extension-image';
import { NodeSelection } from '@tiptap/pm/state';
import { VueNodeViewRenderer } from '@tiptap/vue-3';
import {
    getReportIconMeta,
    normalizeReportIconKind,
    resolveReportIconKindFromSrc,
} from '@/features/reports/reportIcons';
import ReportChartNodeView from './components/ReportChartNodeView.vue';
import ReportImageNodeView from './components/ReportImageNodeView.vue';

export const ReportIcon = Node.create({
    name: 'reportIcon',
    inline: true,
    group: 'inline',
    atom: true,

    addAttributes() {
        return {
            kind: {
                default: 'info',
                parseHTML: (element) =>
                    normalizeReportIconKind(
                        element.getAttribute('data-report-icon'),
                    ),
            },
        };
    },

    parseHTML() {
        return [
            { tag: 'span[data-report-icon]' },
            {
                tag: 'img.siac-marcador[src]',
                getAttrs: (element) => {
                    if (typeof element === 'string') {
                        return false;
                    }

                    const kind = resolveReportIconKindFromSrc(
                        element.getAttribute('src'),
                    );

                    return kind ? { kind } : false;
                },
            },
        ];
    },

    renderHTML({ node, HTMLAttributes }) {
        const kind = normalizeReportIconKind(node.attrs.kind);
        const meta = getReportIconMeta(kind);

        return [
            'span',
            mergeAttributes(HTMLAttributes, {
                'data-report-icon': kind,
                class: `report-icon report-icon-${kind}`,
            }),
            [
                'img',
                {
                    src: meta.src,
                    alt: meta.alt,
                    width: '20',
                    height: '20',
                    class: 'siac-marcador',
                    draggable: 'false',
                },
            ],
        ];
    },
});

export const ParameterReference = Node.create({
    name: 'parameterReference',
    inline: true,
    group: 'inline',
    atom: true,

    addAttributes() {
        return {
            ids: { default: [] },
            label: { default: '' },
        };
    },

    parseHTML() {
        return [{ tag: 'strong[data-parameter-ids]' }];
    },

    renderHTML({ node }) {
        return [
            'strong',
            { 'data-parameter-ids': JSON.stringify(node.attrs.ids) },
            node.attrs.label,
        ];
    },
});

export interface ReportChartOptions {
    getReportDate: () => string;
}

export const ReportChart = Node.create<ReportChartOptions>({
    name: 'reportChart',
    group: 'block',
    atom: true,
    selectable: true,
    draggable: true,

    addOptions() {
        return {
            getReportDate: () => '',
        };
    },

    addAttributes() {
        return {
            id: { default: '' },
            title: { default: 'Gráfico' },
            manualTitle: { default: false },
            height: { default: 340 },
            startDate: { default: '' },
            endDate: { default: '' },
            teamSlug: { default: '' },
            originFavoriteId: { default: null },
            axes: { default: null },
            display: { default: null },
            series: { default: [] },
        };
    },

    parseHTML() {
        return [
            {
                tag: 'div[data-report-chart]',
                getAttrs: (element) => {
                    if (typeof element === 'string') {
                        return false;
                    }

                    const rawConfig = element.getAttribute('data-chart-config');

                    if (rawConfig) {
                        try {
                            return JSON.parse(rawConfig);
                        } catch {
                            // Fallback to basic id parsing when config JSON is invalid
                        }
                    }

                    const id =
                        element.getAttribute('data-report-chart') ||
                        element.getAttribute('data-chart-id') ||
                        '';

                    return { id };
                },
            },
        ];
    },

    renderHTML({ node }) {
        return [
            'div',
            {
                'data-report-chart': node.attrs.id,
                'data-chart-id': node.attrs.id,
                'data-chart-config': JSON.stringify(node.attrs),
            },
            `Gráfico: ${node.attrs.title}`,
        ];
    },

    addKeyboardShortcuts() {
        return {
            Backspace: () => {
                const { selection } = this.editor.state;

                if (
                    selection instanceof NodeSelection &&
                    selection.node.type.name === this.name
                ) {
                    return this.editor.commands.deleteSelection();
                }

                if (
                    selection.empty &&
                    selection.$from.parentOffset === 0 &&
                    selection.$from.depth > 0
                ) {
                    const posBeforeBlock = selection.$from.before();

                    if (posBeforeBlock > 0) {
                        const nodeBefore =
                            this.editor.state.doc.resolve(
                                posBeforeBlock,
                            ).nodeBefore;

                        if (nodeBefore?.type.name === this.name) {
                            return this.editor.commands.deleteRange({
                                from: posBeforeBlock - nodeBefore.nodeSize,
                                to: posBeforeBlock,
                            });
                        }
                    }
                }

                return false;
            },
            Delete: () => {
                const { selection } = this.editor.state;

                if (
                    selection instanceof NodeSelection &&
                    selection.node.type.name === this.name
                ) {
                    return this.editor.commands.deleteSelection();
                }

                return false;
            },
        };
    },

    addNodeView() {
        return VueNodeViewRenderer(ReportChartNodeView);
    },
});

export const ResizableImage = Image.extend({
    name: 'image',

    parseHTML() {
        return [
            {
                tag: 'img[src]:not(.siac-marcador)',
            },
        ];
    },

    addAttributes() {
        return {
            ...this.parent?.(),
            width: {
                default: '360px',
                parseHTML: (element) =>
                    element.getAttribute('width') ||
                    element.style.width ||
                    '360px',
                renderHTML: (attributes) => {
                    if (!attributes.width) {
                        return {};
                    }

                    return {
                        width: attributes.width,
                        style: `width: ${attributes.width}; max-width: 100%; height: auto;`,
                    };
                },
            },
        };
    },

    addNodeView() {
        return VueNodeViewRenderer(ReportImageNodeView);
    },
});
