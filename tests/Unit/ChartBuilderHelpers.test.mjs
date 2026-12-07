import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import path from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import ts from 'typescript';

const projectRoot = fileURLToPath(new URL('../../', import.meta.url));

function loadTsModule(relativePath) {
    const filename = path.join(projectRoot, relativePath);
    const source = readFileSync(filename, 'utf8');
    const compiled = ts.transpileModule(source, {
        compilerOptions: {
            module: ts.ModuleKind.CommonJS,
            target: ts.ScriptTarget.ES2022,
        },
    }).outputText;
    const module = { exports: {} };

    new Function('exports', 'module', compiled)(module.exports, module);

    return module.exports;
}

const { buildAutoTitle } = loadTsModule(
    'resources/js/features/reports/components/chart-builder/chartBuilderHelpers.ts',
);

function makeSeries(overrides) {
    return {
        parameter_id: 1,
        label: 'pH',
        system_name: 'Sistema 1',
        category: null,
        unit: 'pH',
        tag: null,
        decimals: 2,
        chart_type: 'line',
        color: '#2672ab',
        stroke_width: 2,
        axis_position: 'left',
        smooth: true,
        min_val: null,
        max_val: null,
        parameter_min: null,
        parameter_max: null,
        show_limits: false,
        show_points: true,
        show_values: false,
        ...overrides,
    };
}

test('buildAutoTitle formats empty selection', () => {
    assert.equal(
        buildAutoTitle([]),
        'Selecione os parâmetros para montar o gráfico',
    );
});

test('buildAutoTitle formats same parameter from two distinct systems with x separator', () => {
    const title = buildAutoTitle([
        makeSeries({
            parameter_id: 1,
            system_name: 'Sistema 1',
            label: 'pH',
            category: null,
        }),
        makeSeries({
            parameter_id: 2,
            system_name: 'Sistema 2',
            label: 'pH',
            category: null,
        }),
    ]);

    assert.equal(title, 'Sistema 1 x Sistema 2 – pH');
});

test('buildAutoTitle formats same parameter with category from two or more distinct systems', () => {
    const twoSystems = buildAutoTitle([
        makeSeries({
            parameter_id: 1,
            system_name: 'Caldeira 1',
            label: 'Condutividade',
            category: 'ON',
        }),
        makeSeries({
            parameter_id: 2,
            system_name: 'Caldeira 2',
            label: 'Condutividade',
            category: 'ON',
        }),
    ]);

    assert.equal(twoSystems, 'Caldeira 1 x Caldeira 2 – Condutividade (ON)');

    const threeSystems = buildAutoTitle([
        makeSeries({
            parameter_id: 1,
            system_name: 'Torre A',
            label: 'Turbidez',
            category: 'LAB',
        }),
        makeSeries({
            parameter_id: 2,
            system_name: 'Torre B',
            label: 'Turbidez',
            category: 'LAB',
        }),
        makeSeries({
            parameter_id: 3,
            system_name: 'Torre C',
            label: 'Turbidez',
            category: 'LAB',
        }),
    ]);

    assert.equal(
        threeSystems,
        'Torre A x Torre B x Torre C – Turbidez (LAB)',
    );
});

test('buildAutoTitle keeps existing formatting rules for single system and different parameters', () => {
    const sameSystemMultipleParams = buildAutoTitle([
        makeSeries({
            parameter_id: 1,
            system_name: 'Sistema 1',
            label: 'pH',
            category: 'ON',
        }),
        makeSeries({
            parameter_id: 2,
            system_name: 'Sistema 1',
            label: 'Turbidez',
            category: 'ON',
        }),
    ]);

    assert.equal(
        sameSystemMultipleParams,
        'Sistema 1 — pH (ON) + Turbidez (ON)',
    );

    const distinctSystemsDifferentParams = buildAutoTitle([
        makeSeries({
            parameter_id: 1,
            system_name: 'Sistema 1',
            label: 'pH',
            category: 'ON',
        }),
        makeSeries({
            parameter_id: 2,
            system_name: 'Sistema 2',
            label: 'Cloro',
            category: 'LAB',
        }),
    ]);

    assert.equal(
        distinctSystemsDifferentParams,
        'Sistema 1 — pH (ON) | Sistema 2 — Cloro (LAB)',
    );

    const distinctSystemsDifferentCategories = buildAutoTitle([
        makeSeries({
            parameter_id: 1,
            system_name: 'Sistema 1',
            label: 'pH',
            category: 'ON',
        }),
        makeSeries({
            parameter_id: 2,
            system_name: 'Sistema 2',
            label: 'pH',
            category: 'LAB',
        }),
    ]);

    assert.equal(
        distinctSystemsDifferentCategories,
        'Sistema 1 — pH (ON) | Sistema 2 — pH (LAB)',
    );
});
