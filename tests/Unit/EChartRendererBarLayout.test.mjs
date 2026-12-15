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
    buildCategoryAxisModel,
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
                { timestamp: '2026-12-12T08:00:00-03:00', value: 4.0 },
                { timestamp: '2026-12-13T08:00:00-03:00', value: 6.0 },
                { timestamp: '2026-12-14T08:00:00-03:00', value: 5.0 },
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

test('shouldDefaultFitBarsToAxis stays off by default for line series, while manual override enables category mode', () => {
    const lineOnly = [
        {
            chart_type: 'line',
            data: [
                { timestamp: '2026-12-12T08:00:00-03:00', value: 4.0 },
                { timestamp: '2026-12-13T08:00:00-03:00', value: 6.0 },
            ],
        },
    ];

    assert.equal(shouldDefaultFitBarsToAxis(lineOnly), false);
    assert.equal(resolveFitBarsToAxis(lineOnly, null), false);
    assert.equal(resolveFitBarsToAxis(lineOnly, true), true);
    assert.equal(resolveFitBarsToAxis([], true), false);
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

test('buildCategoryAxisModel produces exactly 3 categories with interval 0 for 3 daily readings', () => {
    const threeDays = [
        {
            chart_type: 'bar',
            data: [
                { timestamp: '2026-12-12T08:00:00-03:00', value: 4.0 },
                { timestamp: '2026-12-13T08:00:00-03:00', value: 6.0 },
                { timestamp: '2026-12-14T08:00:00-03:00', value: 5.0 },
            ],
        },
    ];

    const model = buildCategoryAxisModel(threeDays, 'high');

    assert.equal(model.categories.length, 3);
    assert.equal(model.timestamps.length, 3);
    assert.equal(model.axisLabelInterval, 0);
    assert.deepEqual(model.categories, [
        '2026-12-12T11:00:00.000Z',
        '2026-12-13T11:00:00.000Z',
        '2026-12-14T11:00:00.000Z',
    ]);
});

test('buildCategoryAxisModel deduplicates repeated timestamps, sorts union across series, and scales interval by xDensity', () => {
    const multiSeries = [
        {
            chart_type: 'bar',
            data: [
                { timestamp: '2026-11-27T00:00:00-03:00', value: 0.48 },
                { timestamp: '2026-11-25T00:00:00-03:00', value: 0.5 },
                { timestamp: '2026-11-25T00:00:00-03:00', value: 0.55 },
            ],
        },
        {
            chart_type: 'line',
            data: [
                { timestamp: '2026-11-26T00:00:00-03:00', value: 0.42 },
                { timestamp: '2026-11-27T00:00:00-03:00', value: 0.49 },
            ],
        },
    ];

    const unionModel = buildCategoryAxisModel(multiSeries, 'high');
    assert.equal(unionModel.categories.length, 3);
    assert.deepEqual(unionModel.categories, [
        '2026-11-25T03:00:00.000Z',
        '2026-11-26T03:00:00.000Z',
        '2026-11-27T03:00:00.000Z',
    ]);

    const denseSeries = [
        {
            chart_type: 'bar',
            data: Array.from({ length: 30 }, (_, day) => ({
                timestamp: new Date(
                    Date.UTC(2026, 10, 1 + day, 11, 0, 0),
                ).toISOString(),
                value: 0.5,
            })),
        },
    ];

    assert.equal(
        buildCategoryAxisModel(denseSeries, 'auto').axisLabelInterval,
        'auto',
    );
    assert.ok(
        buildCategoryAxisModel(denseSeries, 'low').axisLabelInterval >
            buildCategoryAxisModel(denseSeries, 'high').axisLabelInterval,
    );
});

test('buildCategoryAxisModel and shouldDefaultFitBarsToAxis ignore null value points', () => {
    const seriesWithNulls = [
        {
            chart_type: 'bar',
            data: [
                { timestamp: '2026-12-01T08:00:00-03:00', value: 0.5 },
                { timestamp: '2026-12-01T14:00:00-03:00', value: null },
                { timestamp: '2026-12-02T08:00:00-03:00', value: 0.53 },
                { timestamp: '2026-12-02T16:00:00-03:00', value: null },
                { timestamp: '2026-12-03T08:00:00-03:00', value: 0.25 },
            ],
        },
    ];

    assert.equal(shouldDefaultFitBarsToAxis(seriesWithNulls), true);

    const model = buildCategoryAxisModel(seriesWithNulls, 'high');
    assert.equal(model.categories.length, 3);
    assert.equal(model.axisLabelInterval, 0);
});
