<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Server-side processing for a DataTable (DataTables "serverSide": true) over rows the page
 * has already worked out in PHP: search, column filters, sorting and one page of rows.
 *
 * A row is ['id' => int, 'text' => [col => plain text], 'order' => [col => sort key],
 * 'meta' => [...]]: "text" is what search and column filters look at (for chip columns the
 * same keys the page used in data-search, e.g. "pay-urgent", "inv-paid"), "order" is optional.
 * The page sends only the columns that are searched (partials/dt_compact, full: true).
 * Only the rows on the page are drawn ($cells), so a month of thousands of guards stays fast.
 *
 * The response also carries "ticks": the meta of every row that matches the search and
 * filters, in table order, so the page can tick "all matching" across pages, and the
 * "Fill to funds" button can go through the whole list, not only the page on screen.
 *
 * Understands: search[value] (every word must appear), columns[i][search][value] (with
 * [regex] = true: a regular expression, as the PAY / CLIENT INVOICE / SHIFT chips send),
 * ColumnControl's columns[i][columnControl][search] (contains, equal, starts, ends, empty,
 * greater, less, ...), order[k][column|dir], start, length (-1 = all).
 */
class ServerTable
{
    /**
     * @param  Collection<int, array>  $rows  in the default order
     * @param  callable(array $row, int $number): array  $cells  the cells (HTML) of one row on the page
     */
    public static function respond(Request $request, Collection $rows, callable $cells, array $extra = []): JsonResponse
    {
        $total = $rows->count();
        $filtered = self::filter($request, $rows);
        $sorted = self::sort($request, $filtered);

        $start = max(0, (int) $request->input('start', 0));
        $length = (int) $request->input('length', 25);
        $page = $length < 0 ? $sorted : $sorted->slice($start, $length);

        $n = $start;
        $data = $page->map(function ($row) use ($cells, &$n) {
            $n++;

            return array_values($cells($row, $n));
        })->values();

        return response()->json([
            'draw' => (int) $request->input('draw', 0),
            'recordsTotal' => $total,
            'recordsFiltered' => $sorted->count(),
            'data' => $data,
            // A row that only informs (meta tick = false) is never ticked by "tick all".
            'ticks' => $sorted->reject(fn ($r) => ($r['meta']['tick'] ?? true) === false)->map(fn ($r) => ['id' => $r['id']] + ($r['meta'] ?? []))->values(),
        ] + $extra);
    }

    /** Rows that match the search box and every column filter. */
    public static function filter(Request $request, Collection $rows): Collection
    {
        $columns = (array) $request->input('columns', []);
        $global = trim((string) data_get($request->input('search'), 'value', ''));
        $words = $global === '' ? [] : preg_split('/\s+/u', mb_strtolower($global));
        // Every column is searched unless the page says not to: columns it leaves out still count.
        $unsearchable = [];
        foreach ($columns as $i => $c) {
            if (($c['searchable'] ?? 'true') === 'false') {
                $unsearchable[(int) $i] = true;
            }
        }

        $tests = [];
        foreach ($columns as $i => $c) {
            $i = (int) $i;
            $value = (string) data_get($c, 'search.value', '');
            if ($value !== '') {
                $regex = filter_var(data_get($c, 'search.regex', false), FILTER_VALIDATE_BOOLEAN);
                $tests[] = $regex ? self::regexTest($i, $value) : self::containsTest($i, $value);
            }
            $cc = data_get($c, 'columnControl.search');
            if (is_array($cc) && (($cc['value'] ?? '') !== '' || in_array($cc['logic'] ?? '', ['empty', 'notEmpty'], true))) {
                $tests[] = self::columnControlTest($i, (string) ($cc['value'] ?? ''), (string) ($cc['logic'] ?? 'contains'), (string) ($cc['type'] ?? 'text'));
            }
        }

        if (! $words && ! $tests) {
            return $rows->values();
        }

        return $rows->filter(function ($row) use ($words, $tests, $unsearchable) {
            if ($words) {
                $hay = mb_strtolower(implode(' ', array_diff_key($row['text'], $unsearchable)));
                foreach ($words as $w) {
                    if ($w !== '' && ! str_contains($hay, $w)) {
                        return false;
                    }
                }
            }
            foreach ($tests as $test) {
                if (! $test($row)) {
                    return false;
                }
            }

            return true;
        })->values();
    }

    /** Sorted by the columns asked for; ties keep the default order. */
    public static function sort(Request $request, Collection $rows): Collection
    {
        $order = collect((array) $request->input('order', []))
            ->map(fn ($o) => [(int) ($o['column'] ?? 0), strtolower((string) ($o['dir'] ?? 'asc')) === 'desc' ? -1 : 1])
            ->values()->all();
        if (! $order) {
            return $rows->values();
        }
        $list = $rows->values()->all();
        foreach ($list as $k => &$r) {
            $r['__pos'] = $k;
        }
        unset($r);
        usort($list, function ($a, $b) use ($order) {
            foreach ($order as [$col, $dir]) {
                $x = $a['order'][$col] ?? ($a['text'][$col] ?? '');
                $y = $b['order'][$col] ?? ($b['text'][$col] ?? '');
                $c = is_numeric($x) && is_numeric($y) ? ($x <=> $y) : strnatcasecmp((string) $x, (string) $y);
                if ($c !== 0) {
                    return $c * $dir;
                }
            }

            return $a['__pos'] <=> $b['__pos'];
        });

        return collect($list)->map(function ($r) {
            unset($r['__pos']);

            return $r;
        });
    }

    private static function cell(array $row, int $col): string
    {
        return mb_strtolower(trim((string) ($row['text'][$col] ?? '')));
    }

    private static function containsTest(int $col, string $value): callable
    {
        $v = mb_strtolower(trim($value));

        return fn ($row) => str_contains(self::cell($row, $col), $v);
    }

    /** A pattern from the page (e.g. ^pay-urgent$): a bad pattern matches as plain text instead. */
    private static function regexTest(int $col, string $pattern): callable
    {
        $re = '~' . str_replace('~', '\~', $pattern) . '~iu';
        if (@preg_match($re, '') === false) {
            return self::containsTest($col, $pattern);
        }

        return fn ($row) => (bool) preg_match($re, trim((string) ($row['text'][$col] ?? '')));
    }

    private static function columnControlTest(int $col, string $value, string $logic, string $type): callable
    {
        $v = mb_strtolower(trim($value));
        $num = fn ($s) => (float) preg_replace('/[^0-9.\-]/', '', (string) $s);

        return function ($row) use ($col, $v, $logic, $type, $num) {
            $cell = self::cell($row, $col);
            if (in_array($logic, ['greater', 'greaterOrEqual', 'less', 'lessOrEqual'], true) || ($type === 'num' && in_array($logic, ['equal', 'notEqual'], true))) {
                $a = $num($row['order'][$col] ?? $cell);
                $b = $num($v);

                return match ($logic) {
                    'greater' => $a > $b, 'greaterOrEqual' => $a >= $b, 'less' => $a < $b, 'lessOrEqual' => $a <= $b,
                    'equal' => abs($a - $b) < 0.005, default => abs($a - $b) >= 0.005,
                };
            }

            return match ($logic) {
                'equal' => $cell === $v,
                'notEqual' => $cell !== $v,
                'starts' => str_starts_with($cell, $v),
                'ends' => str_ends_with($cell, $v),
                'notContains' => ! str_contains($cell, $v),
                'empty' => $cell === '',
                'notEmpty' => $cell !== '',
                default => str_contains($cell, $v),
            };
        };
    }

    /**
     * Ticked ids as the pages send them: one per field, or many in one field ("12,15,19").
     * PHP drops every form field after the 1,000th (max_input_vars) without an error, so the
     * tables whose ticks go across pages send them all in one field.
     *
     * @return array<int, int>
     */
    public static function ids(mixed $input): array
    {
        $ids = [];
        foreach ((array) $input as $v) {
            foreach (is_scalar($v) ? explode(',', (string) $v) : [] as $id) {
                $id = trim($id);
                if (ctype_digit($id) && (int) $id > 0) {
                    $ids[(int) $id] = (int) $id;
                }
            }
        }

        return array_values($ids);
    }

    /** Plain text of some HTML, for search and sorting. */
    public static function text(?string $html): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
