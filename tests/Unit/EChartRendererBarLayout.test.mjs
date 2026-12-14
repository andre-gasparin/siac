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
    computeAdjustedBarLayout,
    resolveFitBarsToAxis,
    shouldDefaultFitBarsToAxis,
} = loadTsModule('resources/js/shared/components/charts/chartBarLayout.ts');

test('shouldDefaultFitBarsToAxis activates for duplicate timestamps on bar series', () => {
    const series = [
        {
            chart_type: 'bar',
            data: [
                { timestamp: '2026-11-25T00:00:00-03:00', value: 0.5 },
                { timestamp: '2026-11-25T00:00:00-03:00', value: 0.55 },
                { timestamp: '2026-11-26T00:00:00-03:00', value: 0.42 },
                { timestamp: '2026-11-26T00:00:00-03:00', value: 0.44 },
            ],
        },
    ];

    assert.equal(shouldDefaultFitBarsToAxis(series), true);
});

test('shouldDefaultFitBarsToAxis activates when all bar points share the same HH:mm across multiple days', () => {
    const series = [
        {
            chart_type: 'bar',
            data: [
                { timestamp: '2026-11-25T08:00:00-03:00', value: 0.5 },
                { timestamp: '2026-11-26T08:00:00-03:00', value: 0.42 },
                { timestamp: '2026-11-27T08:00:00-03:00', value: 0.48 },
            ],
        },
    ];

    assert.equal(shouldDefaultFitBarsToAxis(series), true);
});

test('shouldDefaultFitBarsToAxis activates for multi-day daily bar data with clustered re-samples', () => {
    const series = [
        {
            chart_type: 'bar',
            data: [
                { timestamp: '2026-11-25T08:00:00-03:00', value: 0.5 },
                { timestamp: '2026-11-25T08:05:00-03:00', value: 0.52 },
                { timestamp: '2026-11-26T08:10:00-03:00', value: 0.42 },
                { timestamp: '2026-11-27T08:02:00-03:00', value: 0.45 },
                { timestamp: '2026-11-28T08:15:00-03:00', value: 0.49 },
                { timestamp: '2026-11-29T08:00:00-03:00', value: 0.47 },
                { timestamp: '2026-11-30T08:05:00-03:00', value: 0.51 },
            ],
        },
    ];

    assert.equal(shouldDefaultFitBarsToAxis(series), true);
});

test('shouldDefaultFitBarsToAxis stays off for varied intra-day times and continuous hourly data', () => {
    const variedLab = [
        {
            chart_type: 'bar',
            data: [
                { timestamp: '2026-11-25T08:15:00-03:00', value: 0.5 },
                { timestamp: '2026-11-26T14:40:00-03:00', value: 0.42 },
                { timestamp: '2026-11-27T10:05:00-03:00', value: 0.48 },
                { timestamp: '2026-11-28T16:20:00-03:00', value: 0.52 },
            ],
        },
    ];

    assert.equal(shouldDefaultFitBarsToAxis(variedLab), false);

    const hourlyOn = [
        {
            chart_type: 'bar',
            data: Array.from({ length: 72 }, (_, hour) => {
                const date = new Date(
                    Date.UTC(2026, 10, 25, 3 + hour, 0, 0),
                ).toISOString();

                return { timestamp: date, value: 0.5 + (hour % 5) * 0.05 };
            }),
        },
    ];

    assert.equal(shouldDefaultFitBarsToAxis(hourlyOn), false);
});

test('shouldDefaultFitBarsToAxis stays off when there are no bar series', () => {
    const lineOnly = [
        {
            chart_type: 'line',
            data: [
                { timestamp: '2026-11-25T00:00:00-03:00', value: 0.5 },
                { timestamp: '2026-11-26T00:00:00-03:00', value: 0.42 },
            ],
        },
    ];

    assert.equal(shouldDefaultFitBarsToAxis(lineOnly), false);
    assert.equal(resolveFitBarsToAxis(lineOnly, true), false);
});

test('resolveFitBarsToAxis honors explicit overrides over auto detection', () => {
    const duplicateBars = [
        {
            chart_type: 'bar',
            data: [
                { timestamp: '2026-11-25T00:00:00-03:00', value: 0.5 },
                { timestamp: '2026-11-25T00:00:00-03:00', value: 0.55 },
                { timestamp: '2026-11-26T00:00:00-03:00', value: 0.42 },
            ],
        },
    ];
    const variedBars = [
        {
            chart_type: 'bar',
            data: [
                { timestamp: '2026-11-25T08:15:00-03:00', value: 0.5 },
                { timestamp: '2026-11-26T14:40:00-03:00', value: 0.42 },
            ],
        },
    ];

    assert.equal(resolveFitBarsToAxis(duplicateBars, null), true);
    assert.equal(resolveFitBarsToAxis(duplicateBars, undefined), true);
    assert.equal(resolveFitBarsToAxis(duplicateBars, false), false);

    assert.equal(resolveFitBarsToAxis(variedBars, null), false);
    assert.equal(resolveFitBarsToAxis(variedBars, true), true);
});

test('computeAdjustedBarLayout computes wide readable bars for daily duplicates and scales down for multiple series', () => {
    const singleDailySeries = [
        {
            chart_type: 'bar',
            data: Array.from({ length: 16 }, (_, day) => {
                const iso = new Date(
                    Date.UTC(2026, 10, 25 + day, 3, 0, 0),
                ).toISOString();

                return [
                    { timestamp: iso, value: 0.5 },
                    { timestamp: iso, value: 0.52 },
                ];
            }).flat(),
        },
    ];

    const singleLayout = computeAdjustedBarLayout(singleDailySeries, 750);

    assert.ok(singleLayout.barWidth >= 24 && singleLayout.barWidth <= 36);
    assert.ok(Array.isArray(singleLayout.boundaryGap));
    assert.match(singleLayout.boundaryGap[0], /^\d+%$/);
    assert.equal(singleLayout.boundaryGap[0], singleLayout.boundaryGap[1]);

    const twoBarSeries = [
        singleDailySeries[0],
        {
            chart_type: 'bar',
            data: singleDailySeries[0].data,
        },
    ];

    const multiLayout = computeAdjustedBarLayout(twoBarSeries, 750);

    assert.ok(multiLayout.barWidth < singleLayout.barWidth);
    assert.ok(multiLayout.barWidth >= 10);
});

test('computeAdjustedBarLayout omits boundaryGap on single timestamp and clamps extreme widths', () => {
    const singlePoint = [
        {
            chart_type: 'bar',
            data: [{ timestamp: '2026-11-25T00:00:00-03:00', value: 0.5 }],
        },
    ];

    const singleLayout = computeAdjustedBarLayout(singlePoint, 750);
    assert.equal(singleLayout.boundaryGap, undefined);
    assert.ok(singleLayout.barWidth >= 8 && singleLayout.barWidth <= 36);

    const twoDays = [
        {
            chart_type: 'bar',
            data: [
                { timestamp: '2026-11-25T00:00:00-03:00', value: 0.5 },
                { timestamp: '2026-11-26T00:00:00-03:00', value: 0.6 },
            ],
        },
    ];
    assert.equal(computeAdjustedBarLayout(twoDays, 900).barWidth, 42);

    const denseDays = [
        {
            chart_type: 'bar',
            data: Array.from({ length: 180 }, (_, day) => ({
                timestamp: new Date(
                    Date.UTC(2026, 0, 1 + day, 3, 0, 0),
                ).toISOString(),
                value: 0.5,
            })),
        },
    ];
    assert.equal(computeAdjustedBarLayout(denseDays, 500).barWidth, 4);
});
