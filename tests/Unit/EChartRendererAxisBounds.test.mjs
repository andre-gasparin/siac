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

const { computeAxisBounds, resolveAxisLabelDecimals } = loadTsModule(
    'resources/js/shared/components/charts/chartAxisBounds.ts',
);

test('computeAxisBounds preserves explicit high-precision bounds without truncating to 2 or 4 decimals', () => {
    const series = [
        {
            chart_type: 'line',
            data: [{ value: 0.00002 }, { value: 0.00008 }],
        },
    ];

    const smallBounds = computeAxisBounds(series, {
        min: 0.00001,
        max: 0.00009,
    });

    assert.equal(smallBounds.min, 0.00001);
    assert.equal(smallBounds.max, 0.00009);

    const mixedRangeBounds = computeAxisBounds(
        [{ chart_type: 'line', data: [{ value: 2 }, { value: 4 }] }],
        { min: 1.123, max: 5.456 },
    );

    assert.equal(mixedRangeBounds.min, 1.123);
    assert.equal(mixedRangeBounds.max, 5.456);
});

test('computeAxisBounds falls back to auto bounds when explicit range is invalid', () => {
    const bounds = computeAxisBounds(
        [{ chart_type: 'line', data: [{ value: 10 }, { value: 20 }] }],
        { min: 25, max: 10 },
    );

    assert.ok(bounds.min < 10);
    assert.ok(bounds.max > 20);
});

test('resolveAxisLabelDecimals keeps standard precision and adapts for very small ranges', () => {
    assert.equal(resolveAxisLabelDecimals({ min: 0, max: 100 }, 8), 0);
    assert.equal(resolveAxisLabelDecimals({ min: 6, max: 9 }, 8), 2);
    assert.equal(resolveAxisLabelDecimals({ min: 0, max: 0.5 }, 8), 3);
    assert.equal(resolveAxisLabelDecimals({ min: 0, max: 0.0001 }, 8), 5);
    assert.equal(resolveAxisLabelDecimals({ min: 0.00001, max: 0.00005 }, 8), 6);
    assert.equal(resolveAxisLabelDecimals({ min: 99.9, max: 100 }, 8), 2);
});
