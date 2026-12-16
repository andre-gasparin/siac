<?php

namespace App\Features\Reports\Agents\Support;

/**
 * Word-level diff used to show and apply AI text corrections without rewriting
 * the untouched parts of a comment. Whitespace differences (including line
 * breaks) are ignored, so paragraphs and spacing of the original are preserved.
 */
class ReportTextDiff
{
    private const MAX_LCS_CELLS = 1_500_000;

    private const WHITESPACE_KEY = "\0ws";

    /**
     * @return list<array{type: 'equal'|'delete'|'insert', text: string}>
     */
    public function segments(string $original, string $replacement): array
    {
        if ($original === '') {
            return $replacement === '' ? [] : [['type' => 'insert', 'text' => $replacement]];
        }

        $originalTokens = $this->tokenize($original);
        $replacementTokens = $this->tokenize($replacement);
        $segments = [];
        $position = 0;

        foreach ($this->tokenHunks($originalTokens, $replacementTokens) as $hunk) {
            $this->pushSegment($segments, 'equal', $this->joinTokens($originalTokens, $position, $hunk['a_start']));
            $this->pushSegment($segments, 'delete', $this->joinTokens($originalTokens, $hunk['a_start'], $hunk['a_end']));
            $this->pushSegment($segments, 'insert', $this->joinTokens($replacementTokens, $hunk['b_start'], $hunk['b_end']));
            $position = $hunk['a_end'];
        }

        $this->pushSegment($segments, 'equal', $this->joinTokens($originalTokens, $position, count($originalTokens)));

        return $segments;
    }

    /**
     * Changes needed to turn $original into $replacement, with character
     * offsets relative to $original. Use $mergeAdjacent = false to get the
     * smallest changes (e.g. to keep each word inside its own formatting).
     *
     * @return list<array{start: int, length: int, original: string, replacement: string, deleted_words: int, inserted_words: int}>
     */
    public function hunks(string $original, string $replacement, bool $mergeAdjacent = true): array
    {
        $originalTokens = $this->tokenize($original);
        $replacementTokens = $this->tokenize($replacement);
        $offsets = [0];

        foreach ($originalTokens as $index => $token) {
            $offsets[$index + 1] = $offsets[$index] + mb_strlen($token, 'UTF-8');
        }

        $hunks = [];

        foreach ($this->tokenHunks($originalTokens, $replacementTokens, $mergeAdjacent) as $hunk) {
            $deletedTokens = array_slice($originalTokens, $hunk['a_start'], $hunk['a_end'] - $hunk['a_start']);
            $insertedTokens = array_slice($replacementTokens, $hunk['b_start'], $hunk['b_end'] - $hunk['b_start']);

            $hunks[] = [
                'start' => $offsets[$hunk['a_start']],
                'length' => $offsets[$hunk['a_end']] - $offsets[$hunk['a_start']],
                'original' => implode('', $deletedTokens),
                'replacement' => implode('', $insertedTokens),
                'deleted_words' => $this->countWords($deletedTokens),
                'inserted_words' => $this->countWords($insertedTokens),
            ];
        }

        return $hunks;
    }

    /**
     * @param  list<array{start: int, length: int, replacement: string}>  $hunks
     */
    public function apply(string $original, array $hunks): string
    {
        $result = '';
        $position = 0;

        foreach ($hunks as $hunk) {
            $result .= mb_substr($original, $position, $hunk['start'] - $position, 'UTF-8').$hunk['replacement'];
            $position = $hunk['start'] + $hunk['length'];
        }

        return $result.mb_substr($original, $position, null, 'UTF-8');
    }

    public function wordCount(string $text): int
    {
        return $this->countWords($this->tokenize($text));
    }

    /**
     * @return list<string>
     */
    private function tokenize(string $text): array
    {
        if ($text === '') {
            return [];
        }

        preg_match_all('/\s+|[\p{L}\p{M}\p{N}]+|[^\s\p{L}\p{M}\p{N}]/u', $text, $matches);

        return $matches[0];
    }

    /**
     * @param  list<string>  $originalTokens
     * @param  list<string>  $replacementTokens
     * @return list<array{a_start: int, a_end: int, b_start: int, b_end: int}>
     */
    private function tokenHunks(array $originalTokens, array $replacementTokens, bool $mergeAdjacent = true): array
    {
        $originalKeys = array_map(fn (string $token): string => $this->key($token), $originalTokens);
        $replacementKeys = array_map(fn (string $token): string => $this->key($token), $replacementTokens);
        $originalCount = count($originalKeys);
        $replacementCount = count($replacementKeys);

        $prefix = 0;

        while ($prefix < $originalCount && $prefix < $replacementCount && $originalKeys[$prefix] === $replacementKeys[$prefix]) {
            $prefix++;
        }

        $suffix = 0;

        while ($suffix < $originalCount - $prefix && $suffix < $replacementCount - $prefix
            && $originalKeys[$originalCount - 1 - $suffix] === $replacementKeys[$replacementCount - 1 - $suffix]) {
            $suffix++;
        }

        $middleOriginal = array_slice($originalKeys, $prefix, $originalCount - $prefix - $suffix);
        $middleReplacement = array_slice($replacementKeys, $prefix, $replacementCount - $prefix - $suffix);
        $matches = $this->matchingPairs($middleOriginal, $middleReplacement);

        $hunks = [];
        $originalPosition = 0;
        $replacementPosition = 0;
        $matches[] = [count($middleOriginal), count($middleReplacement)];

        foreach ($matches as [$originalIndex, $replacementIndex]) {
            if ($originalIndex > $originalPosition || $replacementIndex > $replacementPosition) {
                $hunks[] = [
                    'a_start' => $prefix + $originalPosition,
                    'a_end' => $prefix + $originalIndex,
                    'b_start' => $prefix + $replacementPosition,
                    'b_end' => $prefix + $replacementIndex,
                ];
            }

            $originalPosition = $originalIndex + 1;
            $replacementPosition = $replacementIndex + 1;
        }

        $hunks = $this->trimSharedWhitespace($hunks, $originalTokens, $replacementTokens);

        if ($mergeAdjacent) {
            $hunks = $this->trimSharedWhitespace(
                $this->mergeHunksSeparatedBySpace($hunks, $originalTokens, $replacementTokens),
                $originalTokens,
                $replacementTokens,
            );
        }

        return $this->withoutWhitespaceOnlyHunks($hunks, $originalTokens, $replacementTokens);
    }

    /**
     * Longest common subsequence pairs of token indexes.
     *
     * @param  list<string>  $original
     * @param  list<string>  $replacement
     * @return list<array{0: int, 1: int}>
     */
    private function matchingPairs(array $original, array $replacement): array
    {
        $rows = count($original);
        $columns = count($replacement);

        if ($rows === 0 || $columns === 0 || ($rows + 1) * ($columns + 1) > self::MAX_LCS_CELLS) {
            return [];
        }

        $width = $columns + 1;
        $lengths = array_fill(0, ($rows + 1) * $width, 0);

        for ($row = $rows - 1; $row >= 0; $row--) {
            for ($column = $columns - 1; $column >= 0; $column--) {
                $lengths[$row * $width + $column] = $original[$row] === $replacement[$column]
                    ? $lengths[($row + 1) * $width + $column + 1] + 1
                    : max($lengths[($row + 1) * $width + $column], $lengths[$row * $width + $column + 1]);
            }
        }

        $pairs = [];
        $row = 0;
        $column = 0;

        while ($row < $rows && $column < $columns) {
            if ($original[$row] === $replacement[$column]) {
                $pairs[] = [$row, $column];
                $row++;
                $column++;
            } elseif ($lengths[($row + 1) * $width + $column] >= $lengths[$row * $width + $column + 1]) {
                $row++;
            } else {
                $column++;
            }
        }

        return $pairs;
    }

    /**
     * Moves whitespace present at both ends of a change back into the unchanged
     * text, so "agente tava " → "a gente estava " is shown as "agente tava" → "a gente estava".
     *
     * @param  list<array{a_start: int, a_end: int, b_start: int, b_end: int}>  $hunks
     * @param  list<string>  $originalTokens
     * @param  list<string>  $replacementTokens
     * @return list<array{a_start: int, a_end: int, b_start: int, b_end: int}>
     */
    private function trimSharedWhitespace(array $hunks, array $originalTokens, array $replacementTokens): array
    {
        foreach ($hunks as $index => $hunk) {
            $hunks[$index] = $this->trimHunkWhitespace($hunk, $originalTokens, $replacementTokens);
        }

        return $hunks;
    }

    /**
     * @param  array{a_start: int, a_end: int, b_start: int, b_end: int}  $hunk
     * @param  list<string>  $originalTokens
     * @param  list<string>  $replacementTokens
     * @return array{a_start: int, a_end: int, b_start: int, b_end: int}
     */
    private function trimHunkWhitespace(array $hunk, array $originalTokens, array $replacementTokens): array
    {
        while ($hunk['a_end'] > $hunk['a_start'] && $hunk['b_end'] > $hunk['b_start']
            && $this->key($originalTokens[$hunk['a_end'] - 1]) === self::WHITESPACE_KEY
            && $this->key($replacementTokens[$hunk['b_end'] - 1]) === self::WHITESPACE_KEY) {
            $hunk['a_end']--;
            $hunk['b_end']--;
        }

        while ($hunk['a_end'] > $hunk['a_start'] && $hunk['b_end'] > $hunk['b_start']
            && $this->key($originalTokens[$hunk['a_start']]) === self::WHITESPACE_KEY
            && $this->key($replacementTokens[$hunk['b_start']]) === self::WHITESPACE_KEY) {
            $hunk['a_start']++;
            $hunk['b_start']++;
        }

        return $hunk;
    }

    /**
     * Joins changes separated only by a single space (e.g. "agente tava" →
     * "a gente estava") so they are shown and applied as one readable change.
     *
     * @param  list<array{a_start: int, a_end: int, b_start: int, b_end: int}>  $hunks
     * @param  list<string>  $originalTokens
     * @param  list<string>  $replacementTokens
     * @return list<array{a_start: int, a_end: int, b_start: int, b_end: int}>
     */
    private function mergeHunksSeparatedBySpace(array $hunks, array $originalTokens, array $replacementTokens): array
    {
        $merged = [];

        foreach ($hunks as $hunk) {
            $previous = $merged === [] ? null : $merged[array_key_last($merged)];

            if ($previous !== null
                && $hunk['a_start'] - $previous['a_end'] === 1
                && $hunk['b_start'] - $previous['b_end'] === 1
                && $this->isInlineSpace($originalTokens[$previous['a_end']])
                && $this->isInlineSpace($replacementTokens[$previous['b_end']])) {
                $merged[array_key_last($merged)] = [
                    'a_start' => $previous['a_start'],
                    'a_end' => $hunk['a_end'],
                    'b_start' => $previous['b_start'],
                    'b_end' => $hunk['b_end'],
                ];

                continue;
            }

            $merged[] = $hunk;
        }

        return $merged;
    }

    /**
     * @param  list<array{a_start: int, a_end: int, b_start: int, b_end: int}>  $hunks
     * @param  list<string>  $originalTokens
     * @param  list<string>  $replacementTokens
     * @return list<array{a_start: int, a_end: int, b_start: int, b_end: int}>
     */
    private function withoutWhitespaceOnlyHunks(array $hunks, array $originalTokens, array $replacementTokens): array
    {
        return array_values(array_filter($hunks, function (array $hunk) use ($originalTokens, $replacementTokens): bool {
            $text = $this->joinTokens($originalTokens, $hunk['a_start'], $hunk['a_end'])
                .$this->joinTokens($replacementTokens, $hunk['b_start'], $hunk['b_end']);

            return trim($text) !== '';
        }));
    }

    /**
     * @param  list<array{type: 'equal'|'delete'|'insert', text: string}>  $segments
     * @param  'equal'|'delete'|'insert'  $type
     */
    private function pushSegment(array &$segments, string $type, string $text): void
    {
        if ($text === '') {
            return;
        }

        $last = $segments === [] ? null : array_key_last($segments);

        if ($last !== null && $segments[$last]['type'] === $type) {
            $segments[$last]['text'] .= $text;

            return;
        }

        $segments[] = ['type' => $type, 'text' => $text];
    }

    /**
     * @param  list<string>  $tokens
     */
    private function joinTokens(array $tokens, int $start, int $end): string
    {
        return $end > $start ? implode('', array_slice($tokens, $start, $end - $start)) : '';
    }

    /**
     * @param  list<string>  $tokens
     */
    private function countWords(array $tokens): int
    {
        return count(array_filter($tokens, fn (string $token): bool => preg_match('/[\p{L}\p{N}]/u', $token) === 1));
    }

    private function key(string $token): string
    {
        return preg_match('/^\s+$/u', $token) === 1 ? self::WHITESPACE_KEY : $token;
    }

    private function isInlineSpace(string $token): bool
    {
        return preg_match('/^[^\S\n]+$/u', $token) === 1;
    }
}
