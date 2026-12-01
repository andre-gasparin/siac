<?php

namespace App\Features\Reports\Http\Controllers;

use App\Features\Reports\Http\Requests\ChartTemplateRequest;
use App\Features\Reports\Services\ConsolidatedReportService;
use App\Http\Controllers\Controller;
use App\Models\ChartSeries;
use App\Models\ChartTemplate;
use App\Models\ChartTemplateVersion;
use App\Models\Parameter;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ChartTemplateController extends Controller
{
    /**
     * List all chart templates for the current team, ordered by the first series' system order.
     */
    public function index(Request $request, Team $current_team): JsonResponse
    {
        if (! $this->canManageFavorites($request->user(), $current_team)) {
            return response()->json(['message' => 'Acesso restrito a administradores da empresa.'], 403);
        }

        $templates = ChartTemplate::query()
            ->where('team_id', $current_team->id)
            ->with($this->templateRelations())
            ->get()
            ->sortBy(function (ChartTemplate $template): array {
                $firstSeries = $template->series->first();
                $systemSortOrder = $firstSeries?->monitoredSystem?->sort_order ?? PHP_INT_MAX;
                $systemName = mb_strtolower($firstSeries?->monitoredSystem?->name ?? 'zzzz');

                return [$systemSortOrder, $systemName, $template->id];
            })
            ->values();

        $data = $templates->map(fn (ChartTemplate $template): array => $this->formatTemplate($template));

        return response()->json($data);
    }

    /**
     * Create a new chart template.
     */
    public function store(ChartTemplateRequest $request, Team $current_team): JsonResponse
    {
        $validated = $request->validated();

        $template = DB::transaction(function () use ($validated, $current_team, $request): ChartTemplate {
            $template = ChartTemplate::create([
                'team_id' => $current_team->id,
                'user_id' => $request->user()?->id,
                'updated_by' => null,
                'name' => $validated['name'],
                'is_favorite' => $validated['is_favorite'] ?? true,
                'options' => $validated['options'] ?? null,
                'y1_min' => $validated['axes']['left']['min'] ?? null,
                'y1_max' => $validated['axes']['left']['max'] ?? null,
                'y2_min' => $validated['axes']['right']['min'] ?? null,
                'y2_max' => $validated['axes']['right']['max'] ?? null,
                'y3_min' => $validated['axes']['right2']['min'] ?? null,
                'y3_max' => $validated['axes']['right2']['max'] ?? null,
                'version' => 1,
            ]);

            $this->syncSeries($template, $current_team, $validated['series']);

            return $template;
        });

        $template->load($this->templateRelations());

        return response()->json($this->formatTemplate($template), 201);
    }

    /**
     * Update an existing chart template with optimistic concurrency and version history.
     */
    public function update(ChartTemplateRequest $request, Team $current_team, ChartTemplate $chart_template): JsonResponse
    {
        if ($chart_template->team_id !== $current_team->id) {
            return response()->json(['message' => 'Unauthorized team access'], 403);
        }

        $validated = $request->validated();
        $expectedVersion = $validated['expected_version'] ?? null;

        if ($expectedVersion !== null && (int) $expectedVersion !== (int) $chart_template->version) {
            return response()->json([
                'message' => 'Este favorito foi atualizado por outro administrador. Recarregue a lista antes de salvar.',
                'current_version' => (int) $chart_template->version,
            ], 409);
        }

        $chart_template->load($this->templateRelations());
        $previousSnapshot = $this->snapshotTemplate($chart_template);
        $previousVersion = (int) ($chart_template->version ?: 1);
        $previousSavedBy = $chart_template->updated_by ?? $chart_template->user_id;
        $previousSavedAt = $chart_template->updated_at ?? $chart_template->created_at ?? now();

        DB::transaction(function () use (
            $validated,
            $current_team,
            $chart_template,
            $request,
            $previousSnapshot,
            $previousVersion,
            $previousSavedBy,
            $previousSavedAt,
        ): void {
            $chart_template->versions()->create([
                'team_id' => $current_team->id,
                'version' => $previousVersion,
                'action' => 'Configuração anterior',
                'config' => $previousSnapshot,
                'saved_by' => $previousSavedBy,
                'created_at' => $previousSavedAt,
            ]);

            $chart_template->update([
                'name' => $validated['name'],
                'is_favorite' => $validated['is_favorite'] ?? $chart_template->is_favorite,
                'options' => $validated['options'] ?? $chart_template->options,
                'y1_min' => array_key_exists('axes', $validated) ? ($validated['axes']['left']['min'] ?? null) : $chart_template->y1_min,
                'y1_max' => array_key_exists('axes', $validated) ? ($validated['axes']['left']['max'] ?? null) : $chart_template->y1_max,
                'y2_min' => array_key_exists('axes', $validated) ? ($validated['axes']['right']['min'] ?? null) : $chart_template->y2_min,
                'y2_max' => array_key_exists('axes', $validated) ? ($validated['axes']['right']['max'] ?? null) : $chart_template->y2_max,
                'y3_min' => array_key_exists('axes', $validated) ? ($validated['axes']['right2']['min'] ?? null) : $chart_template->y3_min,
                'y3_max' => array_key_exists('axes', $validated) ? ($validated['axes']['right2']['max'] ?? null) : $chart_template->y3_max,
                'version' => $previousVersion + 1,
                'updated_by' => $request->user()?->id,
            ]);

            $chart_template->series()->delete();
            $this->syncSeries($chart_template, $current_team, $validated['series']);
        });

        $chart_template->load($this->templateRelations());

        return response()->json($this->formatTemplate($chart_template));
    }

    /**
     * List version history for a chart template.
     */
    public function versions(Request $request, Team $current_team, ChartTemplate $chart_template): JsonResponse
    {
        if (! $this->canManageFavorites($request->user(), $current_team) || $chart_template->team_id !== $current_team->id) {
            return response()->json(['message' => 'Unauthorized team access'], 403);
        }

        $chart_template->load(['user:id,name', 'updatedBy:id,name']);

        $versions = $chart_template->versions()
            ->with('savedBy:id,name')
            ->orderByDesc('version')
            ->orderByDesc('id')
            ->get()
            ->map(fn (ChartTemplateVersion $version): array => [
                'id' => $version->id,
                'version' => $version->version,
                'action' => $version->action,
                'saved_at' => $version->created_at?->toIso8601String(),
                'saved_by' => $version->savedBy?->name,
            ])
            ->values();

        return response()->json([
            'id' => $chart_template->id,
            'name' => $chart_template->name,
            'version' => (int) ($chart_template->version ?: 1),
            'created_at' => $chart_template->created_at?->toIso8601String(),
            'created_by' => $chart_template->user?->name,
            'updated_at' => $chart_template->updated_by ? $chart_template->updated_at?->toIso8601String() : null,
            'updated_by' => $chart_template->updatedBy?->name,
            'versions' => $versions,
        ]);
    }

    /**
     * Restore a previous version by creating a new current version (never erasing history).
     */
    public function restore(
        Request $request,
        Team $current_team,
        ChartTemplate $chart_template,
        ChartTemplateVersion $version,
    ): JsonResponse {
        if (
            ! $this->canManageFavorites($request->user(), $current_team)
            || $chart_template->team_id !== $current_team->id
            || $version->chart_template_id !== $chart_template->id
            || $version->team_id !== $current_team->id
        ) {
            return response()->json(['message' => 'Unauthorized team access'], 403);
        }

        $chart_template->load($this->templateRelations());
        $previousSnapshot = $this->snapshotTemplate($chart_template);
        $previousVersion = (int) ($chart_template->version ?: 1);
        $previousSavedBy = $chart_template->updated_by ?? $chart_template->user_id;
        $previousSavedAt = $chart_template->updated_at ?? $chart_template->created_at ?? now();

        $config = $version->config;
        $axes = is_array($config['axes'] ?? null) ? $config['axes'] : [];
        $series = is_array($config['series'] ?? null) ? $config['series'] : [];

        DB::transaction(function () use (
            $current_team,
            $chart_template,
            $request,
            $version,
            $previousSnapshot,
            $previousVersion,
            $previousSavedBy,
            $previousSavedAt,
            $config,
            $axes,
            $series,
        ): void {
            $chart_template->versions()->create([
                'team_id' => $current_team->id,
                'version' => $previousVersion,
                'action' => "Substituída pela restauração da versão {$version->version}",
                'config' => $previousSnapshot,
                'saved_by' => $previousSavedBy,
                'created_at' => $previousSavedAt,
            ]);

            $chart_template->update([
                'options' => is_array($config['options'] ?? null) ? $config['options'] : null,
                'y1_min' => $axes['left']['min'] ?? null,
                'y1_max' => $axes['left']['max'] ?? null,
                'y2_min' => $axes['right']['min'] ?? null,
                'y2_max' => $axes['right']['max'] ?? null,
                'y3_min' => $axes['right2']['min'] ?? null,
                'y3_max' => $axes['right2']['max'] ?? null,
                'version' => $previousVersion + 1,
                'updated_by' => $request->user()?->id,
            ]);

            $chart_template->series()->delete();
            $this->syncSeries($chart_template, $current_team, array_values($series));
        });

        $chart_template->load($this->templateRelations());

        return response()->json($this->formatTemplate($chart_template));
    }

    /**
     * Soft-delete a chart template with audit metadata.
     */
    public function destroy(Request $request, Team $current_team, ChartTemplate $chart_template): JsonResponse
    {
        if (! $this->canManageFavorites($request->user(), $current_team) || $chart_template->team_id !== $current_team->id) {
            return response()->json(['message' => 'Unauthorized team access'], 403);
        }

        $chart_template->forceFill([
            'deleted_by' => $request->user()?->id,
        ])->save();

        $chart_template->delete();

        return response()->json(null, 204);
    }

    private function canManageFavorites(?User $user, Team $team): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->is_admin) {
            return true;
        }

        return $team->members()
            ->where('users.id', $user->id)
            ->wherePivotIn('role', ['admin', 'owner'])
            ->exists();
    }

    /**
     * Eager load constraints for chart template series.
     *
     * @return array<int|string, mixed>
     */
    private function templateRelations(): array
    {
        return [
            'user:id,name',
            'updatedBy:id,name',
            'series' => fn ($q) => $q->orderBy('sort_order'),
            'series.parameter:id,monitored_system_id,name,unit,code,tag,category,decimals,alert_1_min,alert_1_max',
            'series.monitoredSystem:id,name,sort_order',
        ];
    }

    /**
     * Persist ordered series items for a chart template.
     *
     * @param  list<array<string, mixed>>  $series
     */
    private function syncSeries(ChartTemplate $template, Team $team, array $series): void
    {
        foreach ($series as $index => $item) {
            $parameter = Parameter::query()
                ->where('team_id', $team->id)
                ->whereKey((int) $item['parameter_id'])
                ->firstOrFail();

            $axisPosition = $item['axis_position'] ?? 'left';
            $axisNumber = match ($axisPosition) {
                'right' => 2,
                'right2' => 3,
                default => 1,
            };

            $template->series()->create([
                'team_id' => $team->id,
                'monitored_system_id' => $parameter->monitored_system_id,
                'parameter_id' => $parameter->id,
                'axis' => $axisNumber,
                'sort_order' => $index,
                'label' => $item['label'] ?? $parameter->name,
                'color' => $item['color'],
                'options' => [
                    'chart_type' => $item['chart_type'] ?? 'line',
                    'stroke_width' => $item['stroke_width'] ?? 2,
                    'smooth' => array_key_exists('smooth', $item) ? (bool) $item['smooth'] : (($item['chart_type'] ?? 'line') === 'line'),
                    'show_points' => $item['show_points'] ?? true,
                    'show_values' => $item['show_values'] ?? false,
                    'show_limits' => isset($item['show_limits'])
                        ? (bool) $item['show_limits']
                        : ($index === 0),
                ],
            ]);
        }
    }

    /**
     * Capture a serializable configuration snapshot for version history.
     *
     * @return array<string, mixed>
     */
    private function snapshotTemplate(ChartTemplate $template): array
    {
        $formatted = $this->formatTemplate($template);

        return [
            'options' => $formatted['options'],
            'axes' => $formatted['axes'],
            'series' => array_map(
                fn (array $s): array => [
                    'parameter_id' => $s['parameter_id'],
                    'label' => $s['label'],
                    'chart_type' => $s['chart_type'],
                    'color' => $s['color'],
                    'stroke_width' => $s['stroke_width'],
                    'axis_position' => $s['axis_position'],
                    'smooth' => $s['smooth'],
                    'show_limits' => $s['show_limits'],
                    'show_points' => $s['show_points'],
                    'show_values' => $s['show_values'],
                ],
                $formatted['series'],
            ),
        ];
    }

    /**
     * Format a ChartTemplate for JSON response.
     *
     * @return array<string, mixed>
     */
    private function formatTemplate(ChartTemplate $template): array
    {
        $seriesList = $template->series->values();
        $resolvedColors = ConsolidatedReportService::resolveSeriesColors(
            array_values($seriesList->map(fn (ChartSeries $seriesItem): ?string => $seriesItem->color)->all())
        );

        return [
            'id' => $template->id,
            'name' => $template->name,
            'is_favorite' => (bool) $template->is_favorite,
            'version' => (int) ($template->version ?: 1),
            'created_at' => $template->created_at?->toIso8601String(),
            'created_by' => $template->user?->name,
            'updated_at' => $template->updated_by ? $template->updated_at?->toIso8601String() : null,
            'updated_by' => $template->updatedBy?->name,
            'options' => $template->options,
            'axes' => [
                'left' => [
                    'min' => $template->y1_min !== null ? (float) $template->y1_min : null,
                    'max' => $template->y1_max !== null ? (float) $template->y1_max : null,
                ],
                'right' => [
                    'min' => $template->y2_min !== null ? (float) $template->y2_min : null,
                    'max' => $template->y2_max !== null ? (float) $template->y2_max : null,
                ],
                'right2' => [
                    'min' => $template->y3_min !== null ? (float) $template->y3_min : null,
                    'max' => $template->y3_max !== null ? (float) $template->y3_max : null,
                ],
            ],
            'series' => $seriesList->map(function (ChartSeries $seriesItem, int $index) use ($resolvedColors): array {
                $options = $seriesItem->options ?? [];
                $hasShowLimits = array_key_exists('show_limits', $options) && $options['show_limits'] !== null;
                $hasCustomLimits = ($options['min_val'] ?? null) !== null || ($options['max_val'] ?? null) !== null;
                $showLimits = $hasShowLimits
                    ? (bool) $options['show_limits']
                    : ($hasCustomLimits || $index === 0);
                $parameterMin = $seriesItem->parameter?->alert_1_min;
                $parameterMax = $seriesItem->parameter?->alert_1_max;
                $chartType = $options['chart_type'] ?? 'line';
                $axisPosition = match ((int) $seriesItem->axis) {
                    2 => 'right',
                    3 => 'right2',
                    default => 'left',
                };

                return [
                    'id' => $seriesItem->id,
                    'parameter_id' => $seriesItem->parameter_id,
                    'system_name' => $seriesItem->monitoredSystem?->name ?? 'Sistema',
                    'system_sort_order' => $seriesItem->monitoredSystem?->sort_order ?? 999999,
                    'label' => $seriesItem->label ?? $seriesItem->parameter?->name ?? '',
                    'category' => $seriesItem->parameter?->category?->value,
                    'unit' => $seriesItem->parameter?->unit,
                    'tag' => $seriesItem->parameter?->tag,
                    'decimals' => $seriesItem->parameter?->decimals ?? 2,
                    'chart_type' => $chartType,
                    'color' => $resolvedColors[$index],
                    'stroke_width' => $options['stroke_width'] ?? 2,
                    'axis_position' => $axisPosition,
                    'smooth' => array_key_exists('smooth', $options) ? (bool) $options['smooth'] : ($chartType === 'line'),
                    'min_val' => $parameterMin !== null ? (float) $parameterMin : null,
                    'max_val' => $parameterMax !== null ? (float) $parameterMax : null,
                    'parameter_min' => $parameterMin !== null ? (float) $parameterMin : null,
                    'parameter_max' => $parameterMax !== null ? (float) $parameterMax : null,
                    'show_limits' => $showLimits,
                    'show_points' => $options['show_points'] ?? true,
                    'show_values' => $options['show_values'] ?? false,
                ];
            })->all(),
        ];
    }
}
