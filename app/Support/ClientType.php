<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Standard clients vs state institutions (clients.state_institution: '1' = state
 * institution, which withholds 7% VAT; anything else = standard). One place for the rule,
 * the ?type= filter every list and report shares, and the SQL to group by it.
 */
final class ClientType
{
    public const STANDARD = 'standard';
    public const STATE = 'state';

    public const LABELS = [self::STANDARD => 'Standard', self::STATE => 'State institutions'];
    public const SHORT = [self::STANDARD => 'Standard', self::STATE => 'State'];

    /** The ?type= filter: 'standard', 'state' or null (all clients). */
    public static function fromRequest(?Request $request = null): ?string
    {
        $type = ($request ?? request())->query('type');

        return in_array($type, [self::STANDARD, self::STATE], true) ? $type : null;
    }

    /** Narrow a query that has the clients table (or $column) to one type; null = no change. */
    public static function apply($query, ?string $type, string $column = 'clients.state_institution')
    {
        return match ($type) {
            self::STATE => $query->where($column, '1'),
            self::STANDARD => $query->where(fn ($q) => $q->whereNull($column)->orWhere($column, '<>', '1')),
            default => $query,
        };
    }

    /** Narrow a query on a model with a `client` relation (invoices, receipts, ...). */
    public static function applyToRelation($query, ?string $type, string $relation = 'client')
    {
        return $type === null ? $query : $query->whereHas($relation, fn ($c) => self::apply($c, $type, 'state_institution'));
    }

    /** SQL giving 'state' or 'standard' for a row with the clients table joined. */
    public static function sql(string $column = 'clients.state_institution'): string
    {
        return "CASE WHEN $column = '1' THEN '" . self::STATE . "' ELSE '" . self::STANDARD . "' END";
    }

    /** The type of a client (model, row or the state_institution value itself). */
    public static function of(mixed $client): string
    {
        $v = is_object($client) ? ($client->state_institution ?? null) : (is_array($client) ? ($client['state_institution'] ?? null) : $client);

        return (string) $v === '1' || $v === self::STATE ? self::STATE : self::STANDARD;
    }

    public static function isState(mixed $client): bool
    {
        return self::of($client) === self::STATE;
    }

    /** What to store from a form / import: '1' for a state institution, '0' otherwise. */
    public static function store(mixed $value): string
    {
        return in_array(strtolower(trim((string) $value)), ['1', 'yes', 'y', 'true', 'on', 'state'], true) ? '1' : '0';
    }

    /**
     * Split rows into standard / state totals.
     *
     * @param iterable $rows each with a client type (key $typeKey or state_institution)
     * @param array<string> $sumKeys the amounts to total
     * @return array{standard: array, state: array} each: ['cnt' => int, <key> => float, ...]
     */
    public static function split(iterable $rows, array $sumKeys = [], string $typeKey = 'client_type'): array
    {
        $out = [];
        foreach ([self::STANDARD, self::STATE] as $t) {
            $out[$t] = ['cnt' => 0] + array_fill_keys($sumKeys, 0.0);
        }
        foreach ($rows as $r) {
            $type = data_get($r, $typeKey);
            $type = in_array($type, [self::STANDARD, self::STATE], true) ? $type : self::of(data_get($r, 'state_institution', data_get($r, 'client.state_institution')));
            $out[$type]['cnt']++;
            foreach ($sumKeys as $k) {
                $out[$type][$k] += (float) data_get($r, $k, 0);
            }
        }
        foreach ($out as &$t) {
            foreach ($sumKeys as $k) {
                $t[$k] = round($t[$k], 2);
            }
        }

        return $out;
    }

    /**
     * Rows already grouped by type in SQL (client_type, cnt, amounts) as
     * ['standard' => ['cnt' => .., <key> => ..], 'state' => [...]].
     */
    public static function totalsByType(iterable $grouped, array $sumKeys = []): array
    {
        $out = self::split([], $sumKeys);
        foreach ($grouped as $r) {
            $t = data_get($r, 'client_type') === self::STATE ? self::STATE : self::STANDARD;
            $out[$t]['cnt'] += (int) data_get($r, 'cnt', 0);
            foreach ($sumKeys as $k) {
                $out[$t][$k] = round($out[$t][$k] + (float) data_get($r, $k, 0), 2);
            }
        }

        return $out;
    }

    /** ['all' => n, 'standard' => n, 'state' => n] for the switch, from a split / totalsByType result. */
    public static function counts(array $split): array
    {
        return ['all' => $split['standard']['cnt'] + $split['state']['cnt'], 'standard' => $split['standard']['cnt'], 'state' => $split['state']['cnt']];
    }

    /**
     * For pages that load a collection: [rows narrowed to the ?type= switch, split totals of
     * every row, counts for the switch]. $typeOf finds a row's type (default: its client).
     *
     * @return array{0: \Illuminate\Support\Collection, 1: array, 2: array}
     */
    public static function narrow(\Illuminate\Support\Collection $rows, array $sumKeys = [], ?callable $typeOf = null): array
    {
        $typeOf ??= fn ($r) => self::of(data_get($r, 'client') ?? $r);
        $typed = $rows->map(function ($r) use ($typeOf) {
            return ['row' => $r, 'type' => $typeOf($r)];
        });
        $split = self::split($typed->map(fn ($t) => array_merge(['client_type' => $t['type']], array_combine($sumKeys, array_map(fn ($k) => (float) data_get($t['row'], $k, 0), $sumKeys)) ?: [])), $sumKeys);
        $type = self::fromRequest();
        $kept = $type === null ? $rows : $typed->where('type', $type)->pluck('row')->values();

        return [$kept, $split, self::counts($split)];
    }

    /** The current query string with type changed (null = all), for the filter links. */
    public static function url(?string $type): string
    {
        $query = array_filter(array_merge(request()->query(), ['type' => $type, 'page' => null]), fn ($v) => $v !== null && $v !== '');

        return request()->url() . ($query ? '?' . http_build_query($query) : '');
    }
}
