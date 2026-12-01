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

const {
    computeDockSpacerHeight,
    createReportDockState,
    stepReportDockState,
} = loadTsModule('resources/js/features/reports/composables/reportDockState.ts');

test('dock collapses automatically after scrolling past threshold and reserves lost height', () => {
    let state = createReportDockState();

    // Below threshold: stays expanded
    const early = stepReportDockState(state, {
        distance: 50,
        dockHeight: 220,
        toolsHeight: 90,
    });
    assert.equal(early.changed, false);
    assert.equal(early.state.compact, false);
    assert.equal(computeDockSpacerHeight(early.state, 220), 0);

    // Past threshold (delta = 92, threshold = 112): collapses and records reservedHeight
    const collapsed = stepReportDockState(early.state, {
        distance: 120,
        dockHeight: 220,
        toolsHeight: 90,
    });
    assert.equal(collapsed.changed, true);
    assert.equal(collapsed.state.compact, true);
    assert.equal(collapsed.state.past, true);
    assert.equal(collapsed.state.reservedHeight, 220);
    assert.equal(collapsed.state.returnAt, 96);

    // Spacer compensates the 92px lost when dock shrinks from 220px to 128px
    assert.equal(computeDockSpacerHeight(collapsed.state, 128), 92);

    // Hysteresis zone (between 96 and 120): stays collapsed
    const hysteresis = stepReportDockState(collapsed.state, {
        distance: 105,
        dockHeight: 128,
        toolsHeight: 0,
    });
    assert.equal(hysteresis.changed, false);
    assert.equal(hysteresis.state.compact, true);

    // Scrolling back up to <= returnAt: expands and clears spacer
    const expanded = stepReportDockState(hysteresis.state, {
        distance: 80,
        dockHeight: 128,
        toolsHeight: 0,
    });
    assert.equal(expanded.changed, true);
    assert.equal(expanded.state.compact, false);
    assert.equal(expanded.state.past, false);
    assert.equal(computeDockSpacerHeight(expanded.state, 220), 0);
});

test('manual collapse before scrolling still transitions cleanly at minimum distance', () => {
    const manualCollapsed = {
        ...createReportDockState(),
        compact: true,
    };

    const stillBeforeThreshold = stepReportDockState(manualCollapsed, {
        distance: 35,
        dockHeight: 128,
        toolsHeight: 0,
    });
    assert.equal(stillBeforeThreshold.changed, false);

    const pastThreshold = stepReportDockState(manualCollapsed, {
        distance: 45,
        dockHeight: 128,
        toolsHeight: 0,
    });
    assert.equal(pastThreshold.changed, true);
    assert.equal(pastThreshold.state.past, true);
    assert.equal(pastThreshold.state.compact, true);
    assert.equal(pastThreshold.state.returnAt, 12);
});
