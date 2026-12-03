<?php

namespace App\Features\Reports\Agents\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

class ReportCommentTextProcessor
{
    /** @var list<string> */
    private const BLOCK_TAGS = [
        'p', 'div', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'pre',
    ];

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

        foreach ($segments as $segment) {
            if ($segment['type'] === 'text') {
                $buffer .= str_replace("\u{00A0}", ' ', $segment['node']->nodeValue ?? '');
            } elseif ($segment['type'] === 'break') {
                $buffer .= "\n";
            }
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

        return $this->findMatchInDomSegments($segments, $needle) !== null;
    }

    public function replaceInHtml(?string $html, string $originalText, string $replacementText): ?string
    {
        $needle = $this->normalizeSearchText($originalText);

        if ($needle === '' || $html === null || trim($html) === '') {
            return null;
        }

        $dom = $this->loadHtml($html);
        $wrapper = $dom->getElementById('report-comment-root');

        if (! $wrapper instanceof DOMElement) {
            return null;
        }

        $segments = [];
        $this->collectDomSegments($wrapper, $segments);
        $match = $this->findMatchInDomSegments($segments, $needle);

        if ($match === null) {
            return null;
        }

        ['start' => $start, 'length' => $length, 'charMap' => $charMap] = $match;
        $end = $start + $length - 1;

        /** @var array<int, array{node: DOMText, min: int, max: int}> $touched */
        $touched = [];
        $order = [];

        for ($i = $start; $i <= $end; $i++) {
            $entry = $charMap[$i] ?? null;

            if ($entry === null) {
                continue;
            }

            $nodeId = spl_object_id($entry['node']);

            if (! isset($touched[$nodeId])) {
                $touched[$nodeId] = [
                    'node' => $entry['node'],
                    'min' => $entry['charIndex'],
                    'max' => $entry['charIndex'],
                ];
                $order[] = $nodeId;
            } else {
                $touched[$nodeId]['min'] = min($touched[$nodeId]['min'], $entry['charIndex']);
                $touched[$nodeId]['max'] = max($touched[$nodeId]['max'], $entry['charIndex']);
            }
        }

        if ($order === []) {
            return null;
        }

        foreach ($order as $position => $nodeId) {
            $node = $touched[$nodeId]['node'];
            $chars = $this->splitUtf8Chars($node->nodeValue ?? '');
            $before = implode('', array_slice($chars, 0, $touched[$nodeId]['min']));
            $after = implode('', array_slice($chars, $touched[$nodeId]['max'] + 1));

            $node->nodeValue = $position === 0
                ? $before.$replacementText.$after
                : $before.$after;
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

        $needle = $this->normalizeSearchText($originalText);

        if ($needle === '') {
            return null;
        }

        /** @var list<array{type: 'text', path: list<int|string>, text: string}|array{type: 'break'}> $segments */
        $segments = [];
        $this->collectDocSegments($document, [], $segments);

        $flatChars = [];
        /** @var list<array{segmentIndex: int, charIndex: int}|null> $charMap */
        $charMap = [];

        foreach ($segments as $segmentIndex => $segment) {
            if ($segment['type'] === 'break') {
                $flatChars[] = "\n";
                $charMap[] = null;

                continue;
            }

            foreach ($this->splitUtf8Chars($segment['text']) as $charIndex => $char) {
                $flatChars[] = $char === "\u{00A0}" ? ' ' : $char;
                $charMap[] = ['segmentIndex' => $segmentIndex, 'charIndex' => $charIndex];
            }
        }

        $flatText = implode('', $flatChars);
        $bounds = $this->locateSubstring($flatText, $needle);

        if ($bounds === null) {
            return null;
        }

        [$start, $length] = $bounds;
        $end = $start + $length - 1;

        /** @var array<int, array{min: int, max: int}> $touched */
        $touched = [];
        $order = [];

        for ($i = $start; $i <= $end; $i++) {
            $entry = $charMap[$i] ?? null;

            if ($entry === null) {
                continue;
            }

            $segIdx = $entry['segmentIndex'];

            if (! isset($touched[$segIdx])) {
                $touched[$segIdx] = ['min' => $entry['charIndex'], 'max' => $entry['charIndex']];
                $order[] = $segIdx;
            } else {
                $touched[$segIdx]['min'] = min($touched[$segIdx]['min'], $entry['charIndex']);
                $touched[$segIdx]['max'] = max($touched[$segIdx]['max'], $entry['charIndex']);
            }
        }

        if ($order === []) {
            return null;
        }

        foreach ($order as $position => $segIdx) {
            $segment = $segments[$segIdx];

            if ($segment['type'] !== 'text') {
                continue;
            }

            $chars = $this->splitUtf8Chars($segment['text']);
            $before = implode('', array_slice($chars, 0, $touched[$segIdx]['min']));
            $after = implode('', array_slice($chars, $touched[$segIdx]['max'] + 1));
            $updatedText = $position === 0
                ? $before.$replacementText.$after
                : $before.$after;

            $this->setDocTextAtPath($document, $segment['path'], $updatedText);
        }

        return $this->pruneEmptyTextNodes($document);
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
     * @param  list<array{type: 'text', node: DOMText}|array{type: 'break'}>  $segments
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
     * @param  list<array{type: 'text', node: DOMText}|array{type: 'break'}>  $segments
     * @return array{start: int, length: int, charMap: list<array{node: DOMText, charIndex: int}|null>}|null
     */
    private function findMatchInDomSegments(array $segments, string $needle): ?array
    {
        $flatChars = [];
        /** @var list<array{node: DOMText, charIndex: int}|null> $charMap */
        $charMap = [];

        foreach ($segments as $segment) {
            if ($segment['type'] === 'break') {
                $flatChars[] = "\n";
                $charMap[] = null;

                continue;
            }

            foreach ($this->splitUtf8Chars($segment['node']->nodeValue ?? '') as $charIndex => $char) {
                $flatChars[] = $char === "\u{00A0}" ? ' ' : $char;
                $charMap[] = ['node' => $segment['node'], 'charIndex' => $charIndex];
            }
        }

        $flatText = implode('', $flatChars);
        $bounds = $this->locateSubstring($flatText, $needle);

        if ($bounds === null) {
            return null;
        }

        return [
            'start' => $bounds[0],
            'length' => $bounds[1],
            'charMap' => $charMap,
        ];
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  list<int|string>  $path
     * @param  list<array{type: 'text', path: list<int|string>, text: string}|array{type: 'break'}>  $segments
     */
    private function collectDocSegments(array $node, array $path, array &$segments): void
    {
        $type = $node['type'] ?? null;

        if (in_array($type, ['reportChart', 'reportIcon', 'image', 'parameterReference'], true)) {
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
