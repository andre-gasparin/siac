<?php

namespace App\Features\Reports\Support;

use App\Features\Reports\Enums\ReportEmailType;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class ReportEmailFormatter
{
    public const REPORT_TITLE = 'Relatório de Controle Químico do Ciclo Água-Vapor';

    public const SENDER_NAME = 'Consucal | SIAC';

    /**
     * @return array{client: string, unit: ?string, subjectLabel: string, bodyLabel: string}
     */
    public static function parseTeamName(string $teamName): array
    {
        $normalized = trim((string) preg_replace('/\s+/u', ' ', $teamName));

        if ($normalized === '') {
            return [
                'client' => '',
                'unit' => null,
                'subjectLabel' => '',
                'bodyLabel' => '',
            ];
        }

        if (preg_match('/^(.+?)\s*[-–—]\s*(?:Un\.?|Unidade)\s+(.+)$/iu', $normalized, $matches) === 1) {
            $client = trim($matches[1]);
            $unit = trim((string) preg_replace('/^(?:Un\.?|Unidade)\s+/iu', '', trim($matches[2])));

            if ($client !== '' && $unit !== '') {
                return [
                    'client' => $client,
                    'unit' => $unit,
                    'subjectLabel' => "{$client} - Un. {$unit}",
                    'bodyLabel' => "{$client} – Unidade {$unit}",
                ];
            }
        }

        return [
            'client' => $normalized,
            'unit' => null,
            'subjectLabel' => $normalized,
            'bodyLabel' => $normalized,
        ];
    }

    public static function subject(
        string $dateReference,
        string $teamName,
        ReportEmailType $type,
        ?int $notificationSequence = null,
    ): string {
        $parsed = self::parseTeamName($teamName);
        $base = self::REPORT_TITLE." – {$dateReference}";

        if ($parsed['subjectLabel'] !== '') {
            $base .= " ({$parsed['subjectLabel']})";
        }

        if ($type === ReportEmailType::Comment && $notificationSequence !== null && $notificationSequence > 0) {
            $sequence = str_pad((string) $notificationSequence, 2, '0', STR_PAD_LEFT);

            return "{$base} 💬 {$sequence}";
        }

        return $base;
    }

    public static function firstName(string $fullName): string
    {
        $trimmed = trim($fullName);

        if ($trimmed === '') {
            return 'destinatário';
        }

        $parts = preg_split('/\s+/u', $trimmed);

        if (! is_array($parts) || $parts[0] === '') {
            return 'destinatário';
        }

        return $parts[0];
    }

    public static function formatCommentDateTime(CarbonInterface|string|null $timestamp, string $timezone): string
    {
        if ($timestamp === null || $timestamp === '') {
            return '';
        }

        $carbon = $timestamp instanceof CarbonInterface
            ? Carbon::instance($timestamp)
            : Carbon::parse($timestamp);

        $local = $carbon->copy()->timezone($timezone);

        return $local->format('d/m/Y').' às '.$local->format('H').'h'.$local->format('i');
    }

    /**
     * @param  list<array<string, mixed>>  $interactions
     * @return array{
     *     groups: list<array{
     *         system: string,
     *         comments: list<array{author: string, organization: string, formatted_at: string}>
     *     }>,
     *     total_comments: int,
     *     total_systems: int,
     *     summary_label: string
     * }
     */
    public static function groupInteractions(
        array $interactions,
        string $fallbackClientName,
        string $timezone,
    ): array {
        if ($interactions === []) {
            return [
                'groups' => [],
                'total_comments' => 0,
                'total_systems' => 0,
                'summary_label' => '0 comentários · 0 sistemas',
            ];
        }

        /** @var array<string, array{system: string, order: int, system_id: int, first_index: int, entries: list<array{author: string, organization: string, formatted_at: string, sort_ts: int, index: int}>}> $grouped */
        $grouped = [];

        foreach ($interactions as $index => $interaction) {
            $systemName = trim((string) ($interaction['system'] ?? 'Sistema'));
            if ($systemName === '') {
                $systemName = 'Sistema';
            }

            $systemId = isset($interaction['system_id']) && is_numeric($interaction['system_id'])
                ? (int) $interaction['system_id']
                : 0;
            $systemOrder = isset($interaction['system_order']) && is_numeric($interaction['system_order'])
                ? (int) $interaction['system_order']
                : PHP_INT_MAX;

            $groupKey = $systemId > 0 ? 'id:'.$systemId : 'name:'.mb_strtolower($systemName);

            if (! isset($grouped[$groupKey])) {
                $grouped[$groupKey] = [
                    'system' => $systemName,
                    'order' => $systemOrder,
                    'system_id' => $systemId,
                    'first_index' => $index,
                    'entries' => [],
                ];
            }

            $author = trim((string) ($interaction['author'] ?? 'Usuário'));
            if ($author === '') {
                $author = 'Usuário';
            }

            $organization = trim((string) ($interaction['organization'] ?? ''));
            if ($organization === '') {
                $organization = $fallbackClientName;
            }

            $rawCreatedAt = $interaction['created_at'] ?? null;
            $formattedAt = '';
            $sortTs = $index;

            if ($rawCreatedAt instanceof CarbonInterface || (is_string($rawCreatedAt) && trim($rawCreatedAt) !== '')) {
                $parsedCarbon = $rawCreatedAt instanceof CarbonInterface
                    ? Carbon::instance($rawCreatedAt)
                    : Carbon::parse($rawCreatedAt);
                $formattedAt = self::formatCommentDateTime($parsedCarbon, $timezone);
                $sortTs = $parsedCarbon->getTimestamp();
            }

            $grouped[$groupKey]['entries'][] = [
                'author' => $author,
                'organization' => $organization,
                'formatted_at' => $formattedAt,
                'sort_ts' => $sortTs,
                'index' => $index,
            ];
        }

        $groupList = array_values($grouped);

        usort($groupList, static function (array $a, array $b): int {
            if ($a['order'] !== $b['order']) {
                return $a['order'] <=> $b['order'];
            }

            if ($a['system_id'] !== $b['system_id']) {
                return $a['system_id'] <=> $b['system_id'];
            }

            return $a['first_index'] <=> $b['first_index'];
        });

        $resultGroups = [];
        $totalComments = 0;

        foreach ($groupList as $group) {
            $entries = $group['entries'];

            usort($entries, static function (array $a, array $b): int {
                if ($a['sort_ts'] !== $b['sort_ts']) {
                    return $a['sort_ts'] <=> $b['sort_ts'];
                }

                return $a['index'] <=> $b['index'];
            });

            $comments = [];
            foreach ($entries as $entry) {
                $comments[] = [
                    'author' => $entry['author'],
                    'organization' => $entry['organization'],
                    'formatted_at' => $entry['formatted_at'],
                ];
                $totalComments++;
            }

            $resultGroups[] = [
                'system' => $group['system'],
                'comments' => $comments,
            ];
        }

        $totalSystems = count($resultGroups);
        $commentWord = $totalComments === 1 ? 'comentário' : 'comentários';
        $systemWord = $totalSystems === 1 ? 'sistema' : 'sistemas';

        return [
            'groups' => $resultGroups,
            'total_comments' => $totalComments,
            'total_systems' => $totalSystems,
            'summary_label' => "{$totalComments} {$commentWord} · {$totalSystems} {$systemWord}",
        ];
    }
}
