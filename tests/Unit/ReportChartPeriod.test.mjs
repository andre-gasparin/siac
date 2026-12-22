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

const { formatChartPeriodLabel, isChartPeriodUpToDate } = loadTsModule(
    'resources/js/features/reports/components/chart-builder/chartBuilderHelpers.ts',
);

test('formatChartPeriodLabel formats singular, plural, and invalid periods', () => {
    assert.equal(formatChartPeriodLabel('2026-08-04', '2026-08-04'), '1 dia');
    assert.equal(formatChartPeriodLabel('2026-07-26', '2026-08-04'), '10 dias');
    assert.equal(formatChartPeriodLabel('2026-07-21', '2026-08-04'), '15 dias');
    assert.equal(formatChartPeriodLabel('2026-08-05', '2026-08-04'), '');
    assert.equal(formatChartPeriodLabel('', '2026-08-04'), '');
});

test('isChartPeriodUpToDate compares chart endDate against reportDateReference', () => {
    assert.equal(isChartPeriodUpToDate('2026-08-04', '2026-08-04'), true);
    assert.equal(isChartPeriodUpToDate('2026-08-03', '2026-08-04'), false);
    assert.equal(isChartPeriodUpToDate('', '2026-08-04'), false);
    assert.equal(isChartPeriodUpToDate('2026-08-03', ''), true);
});
