<?php

namespace App\Services\Measure;

/**
 * Parses a pasted task list into a tree (no writes).
 *
 * Line format:  عنوان | حجم | دقیقه (اختیاری)
 * Indent = 2 spaces | tab | leading dash  → one deeper level (subtask).
 * Empty lines are skipped. Cap: 300 non-empty lines.
 *
 * @return array{nodes:array,errors:array,total:int,total_volume:float,without_volume:int}
 */
final class BulkTaskParser
{
    public const MAX_LINES = 300;

    public static function parse(string $content): array
    {
        $rawLines = preg_split('/\r\n|\r|\n/', $content) ?? [];
        $items = [];
        foreach ($rawLines as $i => $raw) {
            $lineNo = $i + 1;
            if (trim($raw) === '') {
                continue;
            }
            $items[] = ['no' => $lineNo, 'raw' => rtrim($raw)];
        }

        if (count($items) > self::MAX_LINES) {
            return [
                'nodes' => [],
                'errors' => [[
                    'line' => null,
                    'message' => __('Too many lines (max :max).', ['max' => self::MAX_LINES]),
                    'code' => 'cap',
                ]],
                'total' => 0,
                'total_volume' => 0.0,
                'without_volume' => 0,
            ];
        }

        $flat = [];
        $errors = [];
        foreach ($items as $item) {
            $row = self::parseLine($item['raw'], $item['no']);
            if (isset($row['error'])) {
                $errors[] = ['line' => $item['no'], 'message' => $row['error'], 'code' => $row['code']];
                continue;
            }
            $flat[] = $row;
        }

        // Level-jump guard: may rise at most one level per line.
        $nodes = [];
        $stack = []; // stack of node refs (by index path)
        $prevLevel = 0;
        $first = true;
        $valid = [];
        foreach ($flat as $row) {
            if ($first && $row['level'] > 0) {
                $errors[] = ['line' => $row['line'], 'message' => __('Line :n: first line cannot be indented.', ['n' => $row['line']]), 'code' => 'indent'];
                continue;
            }
            if (! $first && $row['level'] > $prevLevel + 1) {
                $errors[] = ['line' => $row['line'], 'message' => __('Line :n: level jump.', ['n' => $row['line']]), 'code' => 'indent'];
                continue;
            }
            $first = false;
            $prevLevel = $row['level'];
            $valid[] = $row;
        }

        // Build nested tree (levels start at 0, rise ≤1 per line: stack depth == level).
        $tree = [];
        $stack = []; // references to ancestor nodes, deepest last
        foreach ($valid as $row) {
            $node = [
                'line' => $row['line'],
                'level' => $row['level'],
                'title' => $row['title'],
                'volume' => $row['volume'],
                'minutes' => $row['minutes'],
                'children' => [],
            ];
            while (count($stack) > $row['level']) {
                array_pop($stack);
            }
            if ($stack === []) {
                $tree[] = $node;
                $stack[] = &$tree[count($tree) - 1];
            } else {
                $parent = &$stack[count($stack) - 1];
                $parent['children'][] = $node;
                $stack[] = &$parent['children'][count($parent['children']) - 1];
            }
            unset($parent);
        }

        $total = 0;
        $totalVolume = 0.0;
        $without = 0;
        $walk = function (array $nodes) use (&$walk, &$total, &$totalVolume, &$without) {
            foreach ($nodes as $n) {
                $total++;
                if ($n['volume'] !== null) {
                    $totalVolume += $n['volume'];
                } else {
                    $without++;
                }
                if ($n['children'] !== []) {
                    $walk($n['children']);
                }
            }
        };
        $walk($tree);

        return [
            'nodes' => $tree,
            'errors' => $errors,
            'total' => $total,
            'total_volume' => round($totalVolume, 2),
            'without_volume' => $without,
        ];
    }

    /** @return array{line:int,level:int,title:string,volume:?float,minutes:?float}|array{error:string,code:string} */
    private static function parseLine(string $raw, int $lineNo): array
    {
        [$level, $rest] = self::levelOf($raw);
        $parts = array_map('trim', explode('|', $rest));
        if (count($parts) > 3) {
            return ['error' => __('Line :n: too many columns (max 3).', ['n' => $lineNo]), 'code' => 'format'];
        }
        $title = trim($parts[0] ?? '');
        if ($title === '') {
            return ['error' => __('Line :n: title is required.', ['n' => $lineNo]), 'code' => 'format'];
        }
        if (mb_strlen($title) > 255) {
            return ['error' => __('Line :n: title is too long.', ['n' => $lineNo]), 'code' => 'format'];
        }
        $volume = null;
        if (array_key_exists(1, $parts) && $parts[1] !== '') {
            if (! is_numeric($parts[1]) || (float) $parts[1] < 0 || (float) $parts[1] > 10000000) {
                return ['error' => __('Line :n: bad volume.', ['n' => $lineNo]), 'code' => 'format'];
            }
            $volume = round((float) $parts[1], 2);
        }
        $minutes = null;
        if (array_key_exists(2, $parts) && $parts[2] !== '') {
            if (! is_numeric($parts[2]) || (float) $parts[2] < 0 || (float) $parts[2] > 100000) {
                return ['error' => __('Line :n: bad minutes.', ['n' => $lineNo]), 'code' => 'format'];
            }
            $minutes = round((float) $parts[2], 2);
        }

        return ['line' => $lineNo, 'level' => $level, 'title' => $title, 'volume' => $volume, 'minutes' => $minutes];
    }

    /** @return array{0:int,1:string} level + remainder */
    private static function levelOf(string $raw): array
    {
        $level = 0;
        $rest = $raw;
        // Leading dash counts as one level (e.g. "- child", "  - grandchild").
        if (preg_match('/^(\s*)-\s+/', $raw, $m)) {
            $level++;
            $rest = substr($raw, strlen($m[0]));
        }
        // Count tabs + 2-space groups in the remaining indent.
        if (preg_match('/^([\t ]*)/', $rest, $m)) {
            $indent = $m[1];
            $tabs = substr_count($indent, "\t");
            $spaces = substr_count($indent, ' ');
            $level += $tabs + intdiv($spaces, 2);
            $rest = substr($rest, strlen($indent));
        }

        return [$level, $rest];
    }
}
