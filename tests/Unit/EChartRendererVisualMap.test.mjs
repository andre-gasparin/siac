import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import path from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import * as echarts from 'echarts';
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

const { buildLimitVisualMapPieces } = loadTsModule(
    'resources/js/shared/components/charts/chartVisualMap.ts',
);

const SERIES_COLOR = '#2672ab';
const ALERT_COLOR = '#cf3443';

const SAMPLE_DATA = [
    ['2026-05-21T06:55:00+00:00', 0.43],
    ['2026-05-24T07:05:00+00:00', 0.29],
    ['2026-05-24T15:00:00+00:00', 0.06],
    ['2026-05-24T23:00:00+00:00', 0.03],
    ['2026-05-26T09:20:00+00:00', 0.64],
    ['2026-06-29T23:30:00+00:00', 1.01],
    ['2026-06-30T23:30:00+00:00', 0.01],
];

function renderLineChartSvg(pieces, yAxisBounds = { min: -0.12, max: 1.14 }) {
    const chart = echarts.init(null, null, {
        renderer: 'svg',
        ssr: true,
        width: 600,
        height: 350,
    });

    try {
        chart.setOption(
            {
                animation: false,
                xAxis: { type: 'time' },
                yAxis: [
                    {
                        type: 'value',
                        min: yAxisBounds.min,
                        max: yAxisBounds.max,
                    },
                ],
                visualMap: pieces
                    ? [
                          {
                              type: 'piecewise',
                              show: false,
                              seriesIndex: 0,
                              dimension: 1,
                              pieces,
                          },
                      ]
                    : undefined,
                series: [
                    {
                        name: 'Filtro A - Cloro Livre',
                        type: 'line',
                        yAxisIndex: 0,
                        data: SAMPLE_DATA,
                        showSymbol: true,
                        symbol: 'circle',
                        symbolSize: 5,
                        smooth: true,
                        smoothMonotone: 'x',
                        connectNulls: false,
                        lineStyle: { width: 2 },
                        itemStyle: { color: SERIES_COLOR },
                    },
                ],
            },
            true,
        );

        return chart.renderToSVGString();
    } finally {
        chart.dispose();
    }
}

test('renders line series with only a maximum control limit without throwing in ECharts', () => {
    const axisBounds = { min: -0.12, max: 1.14 };
    const pieces = buildLimitVisualMapPieces({
        min: null,
        max: 0.1,
        axisBounds,
        seriesColor: SERIES_COLOR,
        alertColor: ALERT_COLOR,
    });

    assert.ok(Array.isArray(pieces) && pieces.length === 3);
    assert.equal(pieces[1].lte, 0.1);
    assert.equal(typeof pieces[1].gte, 'number');
    assert.ok(pieces[1].gte < 0.1);
    assert.equal(pieces[2].gt, 0.1);
    assert.equal(pieces[2].color, ALERT_COLOR);

    const svg = renderLineChartSvg(pieces, axisBounds);

    assert.ok(svg.includes(SERIES_COLOR));
    assert.ok(svg.includes(ALERT_COLOR));
    assert.ok(svg.includes('linearGradient'));
});

test('renders line series with only a minimum control limit without throwing in ECharts', () => {
    const axisBounds = { min: -0.12, max: 1.14 };
    const pieces = buildLimitVisualMapPieces({
        min: 0.5,
        max: null,
        axisBounds,
        seriesColor: SERIES_COLOR,
        alertColor: ALERT_COLOR,
    });

    assert.ok(Array.isArray(pieces) && pieces.length === 3);
    assert.equal(pieces[0].lt, 0.5);
    assert.equal(pieces[0].color, ALERT_COLOR);
    assert.equal(pieces[1].gte, 0.5);
    assert.equal(typeof pieces[1].lte, 'number');
    assert.ok(pieces[1].lte > 0.5);

    const svg = renderLineChartSvg(pieces, axisBounds);

    assert.ok(svg.includes(SERIES_COLOR));
    assert.ok(svg.includes(ALERT_COLOR));
    assert.ok(svg.includes('linearGradient'));
});

test('renders line series with both min and max control limits', () => {
    const axisBounds = { min: -0.12, max: 1.14 };
    const pieces = buildLimitVisualMapPieces({
        min: 0.2,
        max: 0.8,
        axisBounds,
        seriesColor: SERIES_COLOR,
        alertColor: ALERT_COLOR,
    });

    assert.deepEqual(pieces, [
        { lt: 0.2, color: ALERT_COLOR },
        { gte: 0.2, lte: 0.8, color: SERIES_COLOR },
        { gt: 0.8, color: ALERT_COLOR },
    ]);

    const svg = renderLineChartSvg(pieces, axisBounds);

    assert.ok(svg.includes(SERIES_COLOR));
    assert.ok(svg.includes(ALERT_COLOR));
});

test('renders cleanly when manual axis bounds sit entirely above or below a single-sided limit', () => {
    const aboveBounds = { min: 0.2, max: 1.2 };
    const piecesAbove = buildLimitVisualMapPieces({
        min: null,
        max: 0.1,
        axisBounds: aboveBounds,
        seriesColor: SERIES_COLOR,
        alertColor: ALERT_COLOR,
    });
    const svgAbove = renderLineChartSvg(piecesAbove, aboveBounds);
    assert.ok(svgAbove.includes(ALERT_COLOR));

    const belowBounds = { min: 0, max: 0.08 };
    const piecesBelow = buildLimitVisualMapPieces({
        min: null,
        max: 0.1,
        axisBounds: belowBounds,
        seriesColor: SERIES_COLOR,
        alertColor: ALERT_COLOR,
    });
    const svgBelow = renderLineChartSvg(piecesBelow, belowBounds);
    assert.ok(svgBelow.includes(SERIES_COLOR));
});

test('returns null when no limits are configured or when min exceeds max', () => {
    assert.equal(
        buildLimitVisualMapPieces({
            min: null,
            max: null,
            axisBounds: { min: 0, max: 1 },
            seriesColor: SERIES_COLOR,
            alertColor: ALERT_COLOR,
        }),
        null,
    );

    assert.equal(
        buildLimitVisualMapPieces({
            min: 0.8,
            max: 0.2,
            axisBounds: { min: 0, max: 1 },
            seriesColor: SERIES_COLOR,
            alertColor: ALERT_COLOR,
        }),
        null,
    );
});
