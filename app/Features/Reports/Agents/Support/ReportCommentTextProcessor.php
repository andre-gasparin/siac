<?php

namespace App\Features\Reports\Agents\Support;

use DOMDocument;
use DOMDocumentFragment;
use DOMElement;
use DOMNode;
use DOMText;

class ReportCommentTextProcessor
{
    /** @var list<string> */
    private const BLOCK_TAGS = [
        'p', 'div', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'pre',
    ];

    public function __construct(private ReportTextDiff $diff = new ReportTextDiff) {}

    public function extractPlainText(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $dom = $this->loadHtml($html);
        $wrapper = $dom->getElementById('report-comment-root');

        if (! $wrapper instanceof DOMElement) {
            return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        $segments = [];
        $this->collectDomSegments($wrapper, $segments);

        $buffer = '';

        foreach ($this->domPieces($segments) as $piece) {
            $buffer .= $piece['type'] === 'break' ? "\n" : str_replace("\u{00A0}", ' ', $piece['text']);
        }

        $buffer = str_replace(["\r\n", "\r"], "\n", $buffer);
        $lines = array_map(fn (string $line): string => trim($line), explode("\n", $buffer));
        $collapsed = preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)) ?? implode("\n", $lines);

        return trim($collapsed);
    }

    public function containsText(?string $html, string $needle): bool
    {
        $needle = $this->normalizeSearchText($needle);

        if ($needle === '' || $html === null || trim($html) === '') {
            return false;
        }

        $dom = $this->loadHtml($html);
        $wrapper = $dom->getElementById('report-comment-root');

        if (! $wrapper instanceof DOMElement) {
            return false;
        }

        $segments = [];
        $this->collectDomSegments($wrapper, $segments);

        return $this->locateSubstring($this->flatten($this->domPieces($segments))['text'], $needle) !== null;
    }

    public function replaceInHtml(?string $html, string $originalText, string $replacementText): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }

        $dom = $this->loadHtml($html);
        $wrapper = $dom->getElementById('report-comment-root');

        if (! $wrapper instanceof DOMElement) {
            return null;
        }

        $segments = [];
        $this->collectDomSegments($wrapper, $segments);
        $updates = $this->replaceInPieces($this->domPieces($segments), $originalText, $replacementText);

        if ($updates === null) {
            return null;
        }

        foreach ($updates as $segmentIndex => $text) {
            $segment = $segments[$segmentIndex];

            if ($segment['type'] === 'text') {
                $segment['node']->nodeValue = $text;
            }
        }

        $result = '';

        foreach ($wrapper->childNodes as $child) {
            $result .= $dom->saveHTML($child);
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>|null  $document
     * @return array<string, mixed>|null
     */
    public function replaceInDocument(?array $document, string $originalText, string $replacementText): ?array
    {
        if (! is_array($document) || ($document['type'] ?? null) !== 'doc') {
            return null;
        }

        /** @var list<array{type: 'text', path: list<int|string>, text: string}|array{type: 'locked', text: string}|array{type: 'break'}> $segments */
        $segments = [];
        $this->collectDocSegments($document, [], $segments);
        $pieces = array_map(fn (array $segment): array => match ($segment['type']) {
            'break' => ['type' => 'break'],
            'locked' => ['type' => 'locked', 'text' => $segment['text']],
            default => ['type' => 'text', 'text' => $segment['text']],
        }, $segments);
        $updates = $this->replaceInPieces($pieces, $originalText, $replacementText);

        if ($updates === null) {
            return null;
        }

        foreach ($updates as $segmentIndex => $text) {
            $segment = $segments[$segmentIndex];

            if ($segment['type'] === 'text') {
                $this->setDocTextAtPath($document, $segment['path'], $text);
            }
        }

        return $this->pruneEmptyTextNodes($document);
    }

    /**
     * Replaces the first occurrence of $originalText in a plain text, tolerating
     * whitespace differences. Returns null when the excerpt does not exist.
     */
    public function replaceInPlainText(string $text, string $originalText, string $replacementText): ?string
    {
        $tokens = preg_split('/\s+/u', $this->normalizeSearchText($originalText), -1, PREG_SPLIT_NO_EMPTY);

        if ($tokens === false || $tokens === []) {
            return null;
        }

        $pattern = implode('\s+', array_map(fn (string $token): string => preg_quote($token, '/'), $tokens));
        $leadingBoundary = preg_match('/^[\p{L}\p{N}]/u', $tokens[0]) === 1 ? '(?<![\p{L}\p{N}])' : '';
        $trailingBoundary = preg_match('/[\p{L}\p{N}]$/u', $tokens[array_key_last($tokens)]) === 1 ? '(?![\p{L}\p{N}])' : '';

        if (preg_match('/'.$leadingBoundary.$pattern.$trailingBoundary.'/u', $text, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        return substr($text, 0, $match[0][1])
            .trim($replacementText)
            .substr($text, $match[0][1] + strlen($match[0][0]));
    }

    public function buildParagraphsHtml(string $text): string
    {
        $lines = $this->splitParagraphLines($text);

        if ($lines === []) {
            return '<p></p>';
        }

        return implode('', array_map(
            fn (string $line): string => '<p>'.e($line).'</p>',
            $lines,
        ));
    }

    /**
     * @return array<string, mixed>
     */
    public function buildDocumentFromText(string $text): array
    {
        $lines = $this->splitParagraphLines($text);

        if ($lines === []) {
            return [
                'type' => 'doc',
                'content' => [['type' => 'paragraph']],
            ];
        }

        return [
            'type' => 'doc',
            'content' => array_map(
                fn (string $line): array => [
                    'type' => 'paragraph',
                    'content' => [['type' => 'text', 'text' => $line]],
                ],
                $lines,
            ),
        ];
    }

    private function loadHtml(string $html): DOMDocument
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $wrapped = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body><div id="report-comment-root">'
            .$html
            .'</div></body></html>';
        $dom->loadHTML($wrapped, LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $dom;
    }

    /**
     * @param  list<array{type: 'text', node: DOMText}|array{type: 'locked', text: string}|array{type: 'break'}>  $segments
     */
    private function collectDomSegments(DOMNode $node, array &$segments): void
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText) {
                if (($child->nodeValue ?? '') !== '') {
                    $segments[] = ['type' => 'text', 'node' => $child];
                }

                continue;
            }

            if (! $child instanceof DOMElement) {
                continue;
            }

            if ($child->hasAttribute('data-report-chart') || $child->hasAttribute('data-report-icon')) {
                continue;
            }

            if ($child->hasAttribute('data-parameter-ids')) {
                if (($child->textContent ?? '') !== '') {
                    $segments[] = ['type' => 'locked', 'text' => $child->textContent];
                }

                continue;
            }

            $tag = strtolower($child->tagName);

            if ($tag === 'br') {
                $segments[] = ['type' => 'break'];

                continue;
            }

            $isBlock = in_array($tag, self::BLOCK_TAGS, true);

            if ($isBlock && $segments !== [] && $segments[array_key_last($segments)]['type'] !== 'break') {
                $segments[] = ['type' => 'break'];
            }

            $this->collectDomSegments($child, $segments);

            if ($isBlock && $segments !== [] && $segments[array_key_last($segments)]['type'] !== 'break') {
                $segments[] = ['type' => 'break'];
            }
        }
    }

    /**
     * @param  list<array{type: 'text', node: DOMText}|array{type: 'locked', text: string}|array{type: 'break'}>  $segments
     * @return list<array{type: 'text'|'locked', text: string}|array{type: 'break'}>
     */
    private function domPieces(array $segments): array
    {
        return array_map(fn (array $segment): array => match ($segment['type']) {
            'break' => ['type' => 'break'],
            'locked' => ['type' => 'locked', 'text' => $segment['text']],
            default => ['type' => 'text', 'text' => $segment['node']->nodeValue ?? ''],
        }, $segments);
    }

    /**
     * @param  list<array{type: 'text'|'locked', text: string}|array{type: 'break'}>  $pieces
     * @return array{text: string, charMap: list<array{piece: int, charIndex: int, editable: bool}|null>}
     */
    private function flatten(array $pieces): array
    {
        $flatChars = [];
        $charMap = [];

        foreach ($pieces as $pieceIndex => $piece) {
            if ($piece['type'] === 'break') {
                $flatChars[] = "\n";
                $charMap[] = null;

                continue;
            }

            foreach ($this->splitUtf8Chars($piece['text']) as $charIndex => $char) {
                $flatChars[] = $char === "\u{00A0}" ? ' ' : $char;
                $charMap[] = ['piece' => $pieceIndex, 'charIndex' => $charIndex, 'editable' => $piece['type'] === 'text'];
            }
        }

        return ['text' => implode('', $flatChars), 'charMap' => $charMap];
    }

    /**
     * Locates $originalText and applies only the words that differ from
     * $replacementText, so untouched characters keep their nodes and marks.
     *
     * @param  list<array{type: 'text'|'locked', text: string}|array{type: 'break'}>  $pieces
     * @return array<int, string>|null Updated text keyed by piece index.
     */
    private function replaceInPieces(array $pieces, string $originalText, string $replacementText): ?array
    {
        $plan = $this->planReplacement($pieces, $originalText, $replacementText);

        if ($plan === null) {
            return null;
        }

        $updates = [];

        foreach ($plan as $pieceIndex => $chars) {
            $updates[$pieceIndex] = implode('', array_map(
                fn (array $char): string => $char['before']
                    .($char['replace'] ?? ($char['deleted'] ? '' : $char['char']))
                    .$char['after'],
                $chars,
            ));
        }

        return $updates;
    }

    /**
     * Describes, character by character, what changes in each touched text
     * piece: deleted characters, the replacement placed on the first deleted
     * character of a change, and texts inserted before or after a character.
     *
     * @param  list<array{type: 'text'|'locked', text: string}|array{type: 'break'}>  $pieces
     * @return array<int, list<array{char: string, deleted: bool, replace: string|null, before: string, after: string}>>|null
     */
    private function planReplacement(array $pieces, string $originalText, string $replacementText): ?array
    {
        $needle = $this->normalizeSearchText($originalText);

        if ($needle === '') {
            return null;
        }

        $flat = $this->flatten($pieces);
        $bounds = $this->locateSubstring($flat['text'], $needle);

        if ($bounds === null) {
            return null;
        }

        [$start, $length] = $bounds;
        $matchedText = mb_substr($flat['text'], $start, $length, 'UTF-8');
        $hunks = $this->hunksWithinPieces($flat, $start, $matchedText, $this->normalizeSearchText($replacementText));
        /** @var array<int, array<int, true>> $deleted */
        $deleted = [];
        /** @var array<int, array<int, string>> $replacements */
        $replacements = [];
        /** @var array<int, array<int, string>> $insertBefore */
        $insertBefore = [];
        /** @var array<int, array<int, string>> $insertAfter */
        $insertAfter = [];
        $touched = [];

        foreach ($hunks as $hunk) {
            $from = $start + $hunk['start'];
            $to = $from + $hunk['length'];
            $entries = [];

            for ($position = $from; $position < $to; $position++) {
                $entry = $flat['charMap'][$position] ?? null;

                if ($entry !== null) {
                    $entries[] = $entry;
                }
            }

            if (array_filter($entries, fn (array $entry): bool => ! $entry['editable']) !== []) {
                continue;
            }

            if ($entries === []) {
                $anchor = $this->insertionAnchor($flat, $from, $to);

                if ($anchor === null || $hunk['replacement'] === '') {
                    continue;
                }

                ['entry' => $entry, 'after' => $after] = $anchor;

                if ($after) {
                    $insertAfter[$entry['piece']][$entry['charIndex']] = ($insertAfter[$entry['piece']][$entry['charIndex']] ?? '').$hunk['replacement'];
                } else {
                    $insertBefore[$entry['piece']][$entry['charIndex']] = ($insertBefore[$entry['piece']][$entry['charIndex']] ?? '').$hunk['replacement'];
                }

                $touched[$entry['piece']] = true;

                continue;
            }

            foreach ($entries as $index => $entry) {
                $deleted[$entry['piece']][$entry['charIndex']] = true;

                if ($index === 0) {
                    $replacements[$entry['piece']][$entry['charIndex']] = $hunk['replacement'];
                }

                $touched[$entry['piece']] = true;
            }
        }

        $plan = [];

        foreach (array_keys($touched) as $pieceIndex) {
            $piece = $pieces[$pieceIndex];
            $plan[$pieceIndex] = [];

            foreach ($this->splitUtf8Chars($piece['type'] === 'break' ? '' : $piece['text']) as $charIndex => $char) {
                $plan[$pieceIndex][] = [
                    'char' => $char,
                    'deleted' => isset($deleted[$pieceIndex][$charIndex]),
                    'replace' => $replacements[$pieceIndex][$charIndex] ?? null,
                    'before' => $insertBefore[$pieceIndex][$charIndex] ?? '',
                    'after' => $insertAfter[$pieceIndex][$charIndex] ?? '',
                ];
            }
        }

        return $plan;
    }

    /**
     * Uses readable grouped changes ("agente tava" → "a gente estava") when the
     * whole group lives in one text piece, and the smallest word changes when it
     * crosses formatting, so each word keeps its own marks.
     *
     * @param  array{text: string, charMap: list<array{piece: int, charIndex: int, editable: bool}|null>}  $flat
     * @return list<array{start: int, length: int, original: string, replacement: string, deleted_words: int, inserted_words: int}>
     */
    private function hunksWithinPieces(array $flat, int $offset, string $matchedText, string $replacementText): array
    {
        $smallest = $this->diff->hunks($matchedText, $replacementText, mergeAdjacent: false);
        $hunks = [];

        foreach ($this->diff->hunks($matchedText, $replacementText) as $grouped) {
            $pieces = [];

            for ($position = $grouped['start']; $position < $grouped['start'] + $grouped['length']; $position++) {
                $entry = $flat['charMap'][$offset + $position] ?? null;
                $pieces[$entry === null ? 'break' : $entry['piece']] = true;
            }

            if (count($pieces) <= 1) {
                $hunks[] = $grouped;

                continue;
            }

            foreach ($smallest as $hunk) {
                if ($hunk['start'] >= $grouped['start'] && $hunk['start'] + $hunk['length'] <= $grouped['start'] + $grouped['length']) {
                    $hunks[] = $hunk;
                }
            }
        }

        return $hunks;
    }

    /**
     * HTML of the current comment with the suggested changes marked inline:
     * removed text inside <del> and new text inside <ins>, keeping icons,
     * formatting and paragraphs. Returns null when the suggestion no longer
     * matches the comment.
     */
    public function previewHtml(?string $html, string $originalText, string $replacementText): ?string
    {
        if (trim($originalText) === '') {
            $lines = $this->splitParagraphLines($replacementText);

            return $lines === [] ? null : implode('', array_map(
                fn (string $line): string => '<p><ins>'.htmlspecialchars($line, ENT_QUOTES | ENT_HTML5, 'UTF-8').'</ins></p>',
                $lines,
            ));
        }

        if ($html === null || trim($html) === '') {
            return null;
        }

        $dom = $this->loadHtml($html);
        $wrapper = $dom->getElementById('report-comment-root');

        if (! $wrapper instanceof DOMElement) {
            return null;
        }

        $segments = [];
        $this->collectDomSegments($wrapper, $segments);
        $plan = $this->planReplacement($this->domPieces($segments), $originalText, $replacementText);

        if ($plan === null) {
            return null;
        }

        foreach ($plan as $segmentIndex => $chars) {
            $segment = $segments[$segmentIndex];

            if ($segment['type'] === 'text' && $segment['node']->parentNode !== null) {
                $segment['node']->parentNode->replaceChild($this->previewFragment($dom, $chars), $segment['node']);
            }
        }

        $result = '';

        foreach ($wrapper->childNodes as $child) {
            $result .= $dom->saveHTML($child);
        }

        return $result;
    }

    /**
     * @param  list<array{char: string, deleted: bool, replace: string|null, before: string, after: string}>  $chars
     */
    private function previewFragment(DOMDocument $dom, array $chars): DOMDocumentFragment
    {
        $fragment = $dom->createDocumentFragment();
        $text = '';
        $deleted = '';
        $pendingInsert = '';

        $append = function (string $tag, string $content) use ($dom, $fragment): void {
            if ($content === '') {
                return;
            }

            if ($tag === '#text') {
                $fragment->appendChild($dom->createTextNode($content));

                return;
            }

            $element = $dom->createElement($tag);
            $element->appendChild($dom->createTextNode($content));
            $fragment->appendChild($element);
        };
        $flushText = function () use (&$text, $append): void {
            $append('#text', $text);
            $text = '';
        };
        $flushDeleted = function () use (&$deleted, &$pendingInsert, $append): void {
            $append('del', $deleted);
            $append('ins', $pendingInsert);
            $deleted = '';
            $pendingInsert = '';
        };

        foreach ($chars as $char) {
            if ($char['before'] !== '') {
                $flushText();
                $flushDeleted();
                $append('ins', $char['before']);
            }

            if ($char['deleted']) {
                $flushText();
                $deleted .= $char['char'];
                $pendingInsert .= $char['replace'] ?? '';
            } else {
                $flushDeleted();
                $text .= $char['char'];
            }

            if ($char['after'] !== '') {
                $flushText();
                $flushDeleted();
                $append('ins', $char['after']);
            }
        }

        $flushText();
        $flushDeleted();

        return $fragment;
    }

    /**
     * Picks the character an inserted text should be attached to: after the
     * previous word when possible, otherwise before the next character.
     *
     * @param  array{text: string, charMap: list<array{piece: int, charIndex: int, editable: bool}|null>}  $flat
     * @return array{entry: array{piece: int, charIndex: int, editable: bool}, after: bool}|null
     */
    private function insertionAnchor(array $flat, int $from, int $to): ?array
    {
        $previous = $from > 0 ? ($flat['charMap'][$from - 1] ?? null) : null;
        $next = $flat['charMap'][$to] ?? null;
        $previous = $previous !== null && $previous['editable'] ? $previous : null;
        $next = $next !== null && $next['editable'] ? $next : null;
        $previousIsWord = $previous !== null
            && preg_match('/\S/u', mb_substr($flat['text'], $from - 1, 1, 'UTF-8')) === 1;

        if ($previous !== null && $previousIsWord) {
            return ['entry' => $previous, 'after' => true];
        }

        if ($next !== null) {
            return ['entry' => $next, 'after' => false];
        }

        return $previous !== null ? ['entry' => $previous, 'after' => true] : null;
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  list<int|string>  $path
     * @param  list<array{type: 'text', path: list<int|string>, text: string}|array{type: 'locked', text: string}|array{type: 'break'}>  $segments
     */
    private function collectDocSegments(array $node, array $path, array &$segments): void
    {
        $type = $node['type'] ?? null;

        if (in_array($type, ['reportChart', 'reportIcon', 'image'], true)) {
            return;
        }

        if ($type === 'parameterReference') {
            $label = $node['attrs']['label'] ?? null;

            if (is_string($label) && $label !== '') {
                $segments[] = ['type' => 'locked', 'text' => $label];
            }

            return;
        }

        if ($type === 'hardBreak') {
            $segments[] = ['type' => 'break'];

            return;
        }

        if ($type === 'text' && is_string($node['text'] ?? null)) {
            $segments[] = [
                'type' => 'text',
                'path' => $path,
                'text' => $node['text'],
            ];

            return;
        }

        $isBlock = in_array($type, ['paragraph', 'heading', 'listItem', 'blockquote', 'codeBlock'], true);

        if ($isBlock && $segments !== [] && $segments[array_key_last($segments)]['type'] !== 'break') {
            $segments[] = ['type' => 'break'];
        }

        if (is_array($node['content'] ?? null)) {
            foreach ($node['content'] as $index => $child) {
                if (is_array($child)) {
                    $this->collectDocSegments($child, [...$path, 'content', $index], $segments);
                }
            }
        }

        if ($isBlock && $segments !== [] && $segments[array_key_last($segments)]['type'] !== 'break') {
            $segments[] = ['type' => 'break'];
        }
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  list<int|string>  $path
     */
    private function setDocTextAtPath(array &$document, array $path, string $text): void
    {
        $cursor = &$document;

        foreach ($path as $segment) {
            if (! is_array($cursor) || ! array_key_exists($segment, $cursor)) {
                return;
            }

            $cursor = &$cursor[$segment];
        }

        if (is_array($cursor) && ($cursor['type'] ?? null) === 'text') {
            $cursor['text'] = $text;
        }
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private function pruneEmptyTextNodes(array $node): array
    {
        if (! is_array($node['content'] ?? null)) {
            return $node;
        }

        $pruned = [];

        foreach ($node['content'] as $child) {
            if (! is_array($child)) {
                continue;
            }

            if (($child['type'] ?? null) === 'text' && (string) ($child['text'] ?? '') === '') {
                continue;
            }

            $pruned[] = $this->pruneEmptyTextNodes($child);
        }

        $node['content'] = $pruned;

        return $node;
    }

    /**
     * @return array{0: int, 1: int}|null
     */
    private function locateSubstring(string $haystack, string $needle): ?array
    {
        if ($needle === '' || $haystack === '') {
            return null;
        }

        $exactPos = mb_strpos($haystack, $needle, 0, 'UTF-8');

        if ($exactPos !== false) {
            return [$exactPos, mb_strlen($needle, 'UTF-8')];
        }

        $tokens = preg_split('/\s+/u', trim($needle), -1, PREG_SPLIT_NO_EMPTY);

        if ($tokens === false) {
            return null;
        }

        $pattern = '/'.implode('\s+', array_map(
            fn (string $token): string => preg_quote($token, '/'),
            $tokens,
        )).'/u';

        if (preg_match($pattern, $haystack, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $matchedText = $match[0][0];
        $byteOffset = $match[0][1];
        $charOffset = mb_strlen(substr($haystack, 0, $byteOffset), 'UTF-8');
        $charLength = mb_strlen($matchedText, 'UTF-8');

        return [$charOffset, $charLength];
    }

    private function normalizeSearchText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = str_replace("\u{00A0}", ' ', $text);

        return trim($text);
    }

    /**
     * @return list<string>
     */
    private function splitUtf8Chars(string $text): array
    {
        if ($text === '') {
            return [];
        }

        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);

        return is_array($chars) ? $chars : [];
    }

    /**
     * @return list<string>
     */
    private function splitParagraphLines(string $text): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));

        if ($text === '') {
            return [];
        }

        return array_values(array_filter(
            array_map(fn (string $line): string => trim($line), explode("\n", $text)),
            fn (string $line): bool => $line !== '',
        ));
    }
}
