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

const { formatNumericValue } = loadTsModule(
    'resources/js/features/reports/reportMetrics.ts',
);

test('formatNumericValue returns an empty string when there is no data', () => {
    assert.equal(formatNumericValue(null, 2), '');
    assert.equal(formatNumericValue(undefined, 2), '');
    assert.equal(formatNumericValue(Number.NaN, 2), '');
});

test('formatNumericValue formats numbers with pt-BR decimals', () => {
    assert.equal(formatNumericValue(4, 2), '4,00');
    assert.equal(formatNumericValue(1234.5, 1), '1.234,5');
});
