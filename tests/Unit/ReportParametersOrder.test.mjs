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

const { computeSystemStats, sortReportParametersByOrder } = loadTsModule(
    'resources/js/features/reports/reportMetrics.ts',
);

test('restores each grouped subsystem parameter sort_order after backend comparative interleaving', () => {
    // Replicates report 4643: Entrada dos Filtros Multimidia (system 97) parameters
    // arriving in the comparative interleaved order driven by Água Clarificada (system 405).
    const interleavedChildParameters = [
        { id: 2738, name: 'pH', sort_order: 1, decimals: 2, alert_1_min: null, alert_1_max: null, monitored_system_id: 97 },
        { id: 3804, name: 'Condutividade', sort_order: 2, decimals: 2, alert_1_min: null, alert_1_max: null, monitored_system_id: 97 },
        { id: 399, name: 'Turbidez', sort_order: 6, decimals: 2, alert_1_min: null, alert_1_max: null, monitored_system_id: 97 },
        { id: 2924, name: 'Cor', sort_order: 5, decimals: 2, alert_1_min: null, alert_1_max: null, monitored_system_id: 97 },
        { id: 3514, name: 'Cloro Livre', sort_order: 3, decimals: 2, alert_1_min: null, alert_1_max: null, monitored_system_id: 97 },
        { id: 844, name: 'Cloro Total', sort_order: 4, decimals: 2, alert_1_min: null, alert_1_max: null, monitored_system_id: 97 },
        { id: 4559, name: 'ORP', sort_order: 7, decimals: 2, alert_1_min: null, alert_1_max: null, monitored_system_id: 97 },
    ];

    const sorted = sortReportParametersByOrder(interleavedChildParameters);

    assert.deepEqual(
        sorted.map((parameter) => parameter.name),
        ['pH', 'Condutividade', 'Cloro Livre', 'Cloro Total', 'Cor', 'Turbidez', 'ORP'],
    );
    // Input array is not mutated
    assert.equal(interleavedChildParameters[2].name, 'Turbidez');
});

test('breaks sort_order ties naturally by name and preserves original order when sort_order is absent', () => {
    const tied = [
        { id: 1, name: 'Filtro 10', sort_order: 2, decimals: 2, alert_1_min: null, alert_1_max: null },
        { id: 2, name: 'Filtro 2', sort_order: 2, decimals: 2, alert_1_min: null, alert_1_max: null },
        { id: 3, name: 'Alcalinidade', sort_order: 1, decimals: 2, alert_1_min: null, alert_1_max: null },
    ];

    assert.deepEqual(
        sortReportParametersByOrder(tied).map((parameter) => parameter.name),
        ['Alcalinidade', 'Filtro 2', 'Filtro 10'],
    );

    const withoutSortOrder = [
        { id: 10, name: 'Zeta', decimals: 2, alert_1_min: null, alert_1_max: null },
        { id: 11, name: 'Alfa', decimals: 2, alert_1_min: null, alert_1_max: null },
    ];

    assert.deepEqual(
        sortReportParametersByOrder(withoutSortOrder).map((parameter) => parameter.name),
        ['Zeta', 'Alfa'],
    );
});

test('computeSystemStats orders subsystem deviations by the subsystem parameter sort_order', () => {
    const stats = computeSystemStats(
        {
            parameters: [
                { id: 100, name: 'Turbidez', sort_order: 6, decimals: 2, alert_1_min: 0, alert_1_max: 5, monitored_system_id: 97 },
                { id: 101, name: 'Cloro Livre', sort_order: 3, decimals: 2, alert_1_min: 0, alert_1_max: 2, monitored_system_id: 97 },
            ],
            rows: [
                {
                    timestamp: '2026-07-31 08:00',
                    time: '08:00',
                    values: { 100: 9.5, 101: 4.1 },
                },
            ],
        },
        97,
    );

    assert.deepEqual(
        stats.deviationEntries.map((entry) => entry.parameter.name),
        ['Cloro Livre', 'Turbidez'],
    );
});
