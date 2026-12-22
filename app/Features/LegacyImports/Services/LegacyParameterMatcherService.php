<?php

namespace App\Features\LegacyImports\Services;

use App\Models\LegacyParameterMapping;
use App\Models\MonitoredSystem;
use App\Models\Parameter;
use App\Models\Team;
use Illuminate\Support\Str;

class LegacyParameterMatcherService
{
    public function __construct(private readonly LegacySiacClient $client) {}

    /**
     * Load legacy parameters for a unit and match them against target team parameters,
     * preserving the current team's MonitoredSystem and Parameter sort_order.
     *
     * @return array{
     *     items: list<array{
     *         legacy_parameter_id: string,
     *         legacy_parameter_name: string,
     *         legacy_tag: string|null,
     *         legacy_unit: string|null,
     *         legacy_system_id: string|null,
     *         legacy_system_name: string,
     *         legacy_active: bool,
     *         parameter_id: int|null,
     *         is_enabled: bool,
     *         match_source: string,
     *         display_system_name: string,
     *         display_system_order: int,
     *         display_param_order: int,
     *     }>,
     *     target_parameters: list<array{
     *         id: int,
     *         name: string,
     *         tag: string|null,
     *         unit: string|null,
     *         is_active: bool,
     *         monitored_system_id: int,
     *         monitored_system_name: string,
     *         system_sort_order: int,
     *         sort_order: int,
     *     }>,
     *     summary: array{
     *         total: int,
     *         saved: int,
     *         auto_matched: int,
     *         unmapped: int,
     *         ignored: int,
     *     },
     * }
     */
    public function buildMapping(int $legacySystemUnitId, Team $team): array
    {
        $legacySystems = $this->client->listSystems($legacySystemUnitId);
        $legacyParameters = $this->client->listParameters($legacySystemUnitId);

        $legacySystemNames = [];
        foreach ($legacySystems as $system) {
            $id = isset($system['id']) ? (string) $system['id'] : '';
            if ($id !== '') {
                $legacySystemNames[$id] = trim((string) ($system['name'] ?? 'Sistema sem nome'));
            }
        }

        $savedMappings = LegacyParameterMapping::query()
            ->where('team_id', $team->id)
            ->where('legacy_system_unit_id', $legacySystemUnitId)
            ->get(['legacy_parameter_id', 'parameter_id', 'is_enabled'])
            ->keyBy('legacy_parameter_id');

        $monitoredSystems = $team->monitoredSystems()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->with([
                'parameters' => static function ($query): void {
                    $query->orderBy('sort_order')
                        ->orderBy('name')
                        ->select(['id', 'team_id', 'monitored_system_id', 'name', 'tag', 'unit', 'is_active', 'sort_order']);
                },
            ])
            ->get(['id', 'team_id', 'name', 'sort_order']);

        $validTargetIds = [];
        $bySystemAndTag = [];
        $bySystemAndName = [];
        $byTag = [];
        $targetCatalog = [];

        /** @var array<int, array{system_name: string, system_order: int, param_order: int}> $targetOrderByParamId */
        $targetOrderByParamId = [];

        /** @var array<string, array{system_name: string, system_order: int}> $targetSystemByNormName */
        $targetSystemByNormName = [];

        $systemPosition = 0;

        /** @var MonitoredSystem $monitoredSystem */
        foreach ($monitoredSystems as $monitoredSystem) {
            $systemName = $monitoredSystem->name;
            $sysNorm = $this->normalize($systemName);

            if ($sysNorm !== '' && ! isset($targetSystemByNormName[$sysNorm])) {
                $targetSystemByNormName[$sysNorm] = [
                    'system_name' => $systemName,
                    'system_order' => $systemPosition,
                ];
            }

            $paramPosition = 0;

            /** @var Parameter $parameter */
            foreach ($monitoredSystem->parameters as $parameter) {
                $validTargetIds[$parameter->id] = true;
                $targetOrderByParamId[$parameter->id] = [
                    'system_name' => $systemName,
                    'system_order' => $systemPosition,
                    'param_order' => $paramPosition,
                ];

                $targetCatalog[] = [
                    'id' => $parameter->id,
                    'name' => $parameter->name,
                    'tag' => $parameter->tag,
                    'unit' => $parameter->unit,
                    'is_active' => $parameter->is_active,
                    'monitored_system_id' => $parameter->monitored_system_id,
                    'monitored_system_name' => $systemName,
                    'system_sort_order' => $systemPosition,
                    'sort_order' => $paramPosition,
                ];

                $nameNorm = $this->normalize($parameter->name);
                $tagNorm = $this->normalize($parameter->tag);

                if ($sysNorm !== '' && $tagNorm !== '') {
                    $bySystemAndTag["{$sysNorm}|{$tagNorm}"][] = $parameter->id;
                }

                if ($sysNorm !== '' && $nameNorm !== '') {
                    $bySystemAndName["{$sysNorm}|{$nameNorm}"][] = $parameter;
                }

                if ($tagNorm !== '') {
                    $byTag[$tagNorm][] = $parameter->id;
                }

                $paramPosition++;
            }

            $systemPosition++;
        }

        $items = [];
        $summary = [
            'total' => 0,
            'saved' => 0,
            'auto_matched' => 0,
            'unmapped' => 0,
            'ignored' => 0,
        ];

        $sortableEntries = [];

        foreach ($legacyParameters as $legacyParam) {
            if (! empty($legacyParam['deleted_at'])) {
                continue;
            }

            $legacyId = isset($legacyParam['id']) ? trim((string) $legacyParam['id']) : '';
            if ($legacyId === '') {
                continue;
            }

            $legacySystemId = isset($legacyParam['system_id']) ? (string) $legacyParam['system_id'] : null;
            $legacySystemName = $legacySystemId !== null && isset($legacySystemNames[$legacySystemId])
                ? $legacySystemNames[$legacySystemId]
                : 'Sistema não identificado';
            $legacyName = trim((string) ($legacyParam['name'] ?? "Parâmetro {$legacyId}"));
            $legacyTag = isset($legacyParam['tag']) && trim((string) $legacyParam['tag']) !== ''
                ? trim((string) $legacyParam['tag'])
                : null;
            $legacyUnit = isset($legacyParam['unit']) && trim((string) $legacyParam['unit']) !== ''
                ? trim((string) $legacyParam['unit'])
                : null;
            $legacyActive = strtoupper((string) ($legacyParam['active'] ?? 'Y')) === 'Y';
            $legacyOrder = is_numeric($legacyParam['item_order'] ?? null) ? (int) $legacyParam['item_order'] : PHP_INT_MAX;

            $matchedParameterId = null;
            $isEnabled = false;
            $matchSource = 'unmapped';

            /** @var LegacyParameterMapping|null $saved */
            $saved = $savedMappings->get($legacyId);
            if ($saved !== null) {
                if ($saved->parameter_id === null) {
                    $matchedParameterId = null;
                    $isEnabled = false;
                    $matchSource = 'saved_ignored';
                    $summary['saved']++;
                    $summary['ignored']++;
                } elseif (isset($validTargetIds[$saved->parameter_id])) {
                    $matchedParameterId = $saved->parameter_id;
                    $isEnabled = (bool) $saved->is_enabled;
                    $matchSource = 'saved';
                    $summary['saved']++;
                }
            }

            $sysNorm = $this->normalize($legacySystemName);

            if ($matchSource === 'unmapped') {
                $nameNorm = $this->normalize($legacyName);
                $tagNorm = $this->normalize($legacyTag);
                $unitNorm = $this->normalize($legacyUnit);

                if ($sysNorm !== '' && $tagNorm !== '' && count($bySystemAndTag["{$sysNorm}|{$tagNorm}"] ?? []) === 1) {
                    $matchedParameterId = $bySystemAndTag["{$sysNorm}|{$tagNorm}"][0];
                    $isEnabled = true;
                    $matchSource = 'auto_tag';
                    $summary['auto_matched']++;
                } elseif ($sysNorm !== '' && $nameNorm !== '' && isset($bySystemAndName["{$sysNorm}|{$nameNorm}"])) {
                    $candidates = $bySystemAndName["{$sysNorm}|{$nameNorm}"];
                    if (count($candidates) === 1) {
                        $matchedParameterId = $candidates[0]->id;
                        $isEnabled = true;
                        $matchSource = 'auto_name';
                        $summary['auto_matched']++;
                    } elseif ($unitNorm !== '') {
                        $byUnit = array_values(array_filter(
                            $candidates,
                            fn (Parameter $candidate): bool => $this->normalize($candidate->unit) === $unitNorm,
                        ));
                        if (count($byUnit) === 1) {
                            $matchedParameterId = $byUnit[0]->id;
                            $isEnabled = true;
                            $matchSource = 'auto_name';
                            $summary['auto_matched']++;
                        }
                    }
                } elseif ($tagNorm !== '' && count($byTag[$tagNorm] ?? []) === 1) {
                    $matchedParameterId = $byTag[$tagNorm][0];
                    $isEnabled = true;
                    $matchSource = 'auto_unique_tag';
                    $summary['auto_matched']++;
                }
            }

            if ($matchSource === 'unmapped') {
                $summary['unmapped']++;
            }

            $summary['total']++;

            if ($matchedParameterId !== null && isset($targetOrderByParamId[$matchedParameterId])) {
                $targetOrder = $targetOrderByParamId[$matchedParameterId];
                $displaySystemName = $targetOrder['system_name'];
                $displaySystemOrder = $targetOrder['system_order'];
                $displayParamOrder = $targetOrder['param_order'];
            } elseif ($sysNorm !== '' && isset($targetSystemByNormName[$sysNorm])) {
                $targetSystem = $targetSystemByNormName[$sysNorm];
                $displaySystemName = $targetSystem['system_name'];
                $displaySystemOrder = $targetSystem['system_order'];
                $displayParamOrder = 1_000_000 + $legacyOrder;
            } else {
                $displaySystemName = $legacySystemName;
                $displaySystemOrder = 1_000_000;
                $displayParamOrder = 1_000_000 + $legacyOrder;
            }

            $sortableEntries[] = [
                'legacy_order' => $legacyOrder,
                'item' => [
                    'legacy_parameter_id' => $legacyId,
                    'legacy_parameter_name' => $legacyName,
                    'legacy_tag' => $legacyTag,
                    'legacy_unit' => $legacyUnit,
                    'legacy_system_id' => $legacySystemId,
                    'legacy_system_name' => $legacySystemName,
                    'legacy_active' => $legacyActive,
                    'parameter_id' => $matchedParameterId,
                    'is_enabled' => $isEnabled,
                    'match_source' => $matchSource,
                    'display_system_name' => $displaySystemName,
                    'display_system_order' => $displaySystemOrder,
                    'display_param_order' => $displayParamOrder,
                ],
            ];
        }

        usort($sortableEntries, static function (array $a, array $b): int {
            $itemA = $a['item'];
            $itemB = $b['item'];

            if ($itemA['display_system_order'] !== $itemB['display_system_order']) {
                return $itemA['display_system_order'] <=> $itemB['display_system_order'];
            }

            $sysCmp = strcasecmp($itemA['display_system_name'], $itemB['display_system_name']);
            if ($sysCmp !== 0) {
                return $sysCmp;
            }

            if ($itemA['display_param_order'] !== $itemB['display_param_order']) {
                return $itemA['display_param_order'] <=> $itemB['display_param_order'];
            }

            if ($a['legacy_order'] !== $b['legacy_order']) {
                return $a['legacy_order'] <=> $b['legacy_order'];
            }

            return strcasecmp($itemA['legacy_parameter_name'], $itemB['legacy_parameter_name']);
        });

        foreach ($sortableEntries as $entry) {
            $items[] = $entry['item'];
        }

        return [
            'items' => $items,
            'target_parameters' => $targetCatalog,
            'summary' => $summary,
        ];
    }

    private function normalize(?string $value): string
    {
        if ($value === null || trim($value) === '') {
            return '';
        }

        return Str::of($value)
            ->ascii()
            ->lower()
            ->replaceMatches('/\s+/', ' ')
            ->trim()
            ->value();
    }
}
