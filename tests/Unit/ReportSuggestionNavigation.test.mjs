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

const { findNextCorrectionSystemId } = loadTsModule(
    'resources/js/features/reports/suggestionNavigation.ts',
);

const sections = [
    { id: 1, item: { suggestions: [{ id: 10 }] } },
    { id: 2, item: { suggestions: [] } },
    { id: 3, item: null },
    { id: 4, item: { suggestions: [{ id: 11 }] } },
];

test('finds the next system with a pending correction after the current one', () => {
    assert.equal(findNextCorrectionSystemId(sections, 1), 4);
    assert.equal(findNextCorrectionSystemId(sections, 2), 4);
});

test('wraps around to the beginning of the report', () => {
    assert.equal(findNextCorrectionSystemId(sections, 4), 1);
});

test('ignores the current system and returns null when no other system has corrections', () => {
    assert.equal(
        findNextCorrectionSystemId(
            [
                { id: 1, item: { suggestions: [{ id: 10 }] } },
                { id: 2, item: { suggestions: [] } },
            ],
            1,
        ),
        null,
    );
});

test('starts from the first system when there is no current system', () => {
    assert.equal(findNextCorrectionSystemId(sections, null), 1);
});
