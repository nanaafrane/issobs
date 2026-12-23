<?php

namespace App\Support;

use App\Http\Controllers\Concerns\SearchesDates;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Expense entries for the overview cards, the server-side table and its Excel file: one query,
 * one set of filters, so the three can never disagree. Only the offices the user's expenses
 * permission covers are read (User::officeIdsFor). docs/expenses.md
 *
 * Filters: field (office id), type (expense type id, "c3" = every type in category 3, "none" = no type), status
 * (Expense::STATUSES), from / to (Y-m-d or Y-m), the search box and the column searches.
 */
final class ExpenseList
{
    use SearchesDates;

    /** Table columns, in order: index => SQL to sort by. The last column (actions) is not listed. */
    private const SORT = [
        0 => 'expenses.id', 1 => 'expenses.expense_date', 2 => 'fields.name', 3 => 'expense_types.name',
        4 => 'expenses.description', 5 => 'expenses.amount', 6 => Expense::STATUS_SQL, 7 => 'users.name',
    ];

    public function __construct(private readonly ?User $user)
    {
    }

    /** Offices whose expenses the user sees, in the usual order (sub-offices after their office). */
    public function offices(): Collection
    {
        $ids = $this->user?->officeIdsFor('expenses');

        return Offices::ordered()->when($ids !== null, fn ($c) => $c->whereIn('id', $ids))->values();
    }

    /** Every entry the user may see. */
    public function base(): Builder
    {
        $ids = $this->user?->officeIdsFor('expenses');

        return Expense::query()
            ->leftJoin('expense_types', 'expense_types.id', '=', 'expenses.expense_type_id')
            ->leftJoin('expense_categories', 'expense_categories.id', '=', 'expense_types.category_id')
            ->leftJoin('fields', 'fields.id', '=', 'expenses.field_id')
            ->leftJoin('users', 'users.id', '=', 'expenses.user_1')
            ->when($ids !== null, fn ($q) => $q->whereIn('expenses.field_id', $ids ?: [0]));
    }

    /** The entries matching the request; $except leaves one filter out ("status" or "field"), for the cards that switch it. */
    public function matching(Request $request, ?string $except = null): Builder
    {
        $q = $this->base();

        $field = $this->requestString($request, 'field');
        if ($except !== 'field' && $field !== null && ctype_digit($field)) {
            $q->where('expenses.field_id', (int) $field);
        }
        $type = $this->requestString($request, 'type');
        if ($type === 'none') {
            $q->whereNull('expenses.expense_type_id');
        } elseif ($type !== null && ctype_digit($type)) {
            $q->where('expenses.expense_type_id', (int) $type);
        } elseif ($type !== null && preg_match('/^c(\d+)$/', $type, $m)) {
            $q->where('expense_types.category_id', (int) $m[1]);
        }
        $status = $this->requestString($request, 'status');
        if ($except !== 'status' && isset(Expense::STATUSES[$status])) {
            $q->whereRaw('(' . Expense::STATUS_SQL . ') = ?', [$status]);
        }
        $this->whereWithinRange($q, 'expenses.expense_date', $this->requestString($request, 'from'), $this->requestString($request, 'to'));

        $this->search($q, trim((string) (is_scalar($v = $request->input('search.value')) ? $v : '')));
        foreach ((array) $request->input('columns', []) as $i => $column) {
            $value = $this->columnFilterValue($column);
            if ($value === '') {
                continue;
            }
            match ((int) $i) {
                0 => $this->whereIdMatches($q, 'expenses.id', $value),
                1 => $this->whereDateMatches($q, 'expenses.expense_date', $value),
                2 => $q->where('fields.name', 'like', $this->likeTerm($value)),
                3 => $q->where('expense_types.name', 'like', $this->likeTerm($value)),
                4 => $q->where(fn ($w) => $w->where('expenses.description', 'like', $this->likeTerm($value))
                    ->orWhere('expenses.payee', 'like', $this->likeTerm($value))->orWhere('expenses.reference', 'like', $this->likeTerm($value))),
                5 => $this->whereNumberMatches($q, 'expenses.amount', $value),
                7 => $q->where('users.name', 'like', $this->likeTerm($value)),
                default => null,
            };
        }

        return $q;
    }

    /** The search box: every word must be found in the entry's text, amount or number. */
    private function search(Builder $q, string $text): void
    {
        foreach (preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $term = $this->likeTerm($word);
            $number = str_replace([',', '#'], '', $word);
            $q->where(function ($w) use ($term, $number) {
                $w->where('expenses.description', 'like', $term)
                    ->orWhere('expenses.payee', 'like', $term)
                    ->orWhere('expenses.reference', 'like', $term)
                    ->orWhere('expense_types.name', 'like', $term)
                    ->orWhere('fields.name', 'like', $term)
                    ->orWhere('users.name', 'like', $term);
                if (is_numeric($number)) {
                    $w->orWhere('expenses.amount', (float) $number);
                    if (ctype_digit($number)) {
                        $w->orWhere('expenses.id', (int) $number);
                    }
                }
            });
        }
    }

    /** Sorted as the table asks (newest first by default), with the id as tiebreaker for paging. */
    public function ordered(Builder $q, Request $request): Builder
    {
        $column = (int) $request->input('order.0.column', 1);
        $dir = strtolower((string) $request->input('order.0.dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        return $q->select('expenses.*', 'expense_types.name as type_name', 'expense_types.treatment', 'expense_categories.name as category_name', 'fields.name as field_name', 'users.name as staff_name')
            ->orderByRaw((self::SORT[$column] ?? self::SORT[1]) . ' ' . $dir)
            ->orderBy('expenses.id', $dir);
    }

    /** Count and total per status and per office, for the cards and office buttons above the table. */
    public function summary(Request $request): array
    {
        $sum = 'COUNT(*) as cnt, COALESCE(SUM(expenses.amount), 0) as total';
        $row = fn ($r) => ['cnt' => (int) $r->cnt, 'total' => round((float) $r->total, 2)];

        $status = $this->matching($request, 'status')->toBase()
            ->selectRaw(Expense::STATUS_SQL . " as k, $sum")->groupBy('k')->get()->keyBy('k');
        $offices = $this->matching($request, 'field')->toBase()
            ->selectRaw("expenses.field_id as k, $sum")->groupBy('expenses.field_id')->get()->keyBy(fn ($r) => (int) $r->k);

        return [
            'status' => collect(Expense::STATUSES)->map(fn ($l, $k) => isset($status[$k]) ? $row($status[$k]) : ['cnt' => 0, 'total' => 0])->all(),
            'offices' => (object) $offices->map($row)->all(),
        ];
    }

    /**
     * The overview page: spend per category, type and office between two dates, and how much of it
     * is waiting, to pay and paid. Rejected entries are not spend: they are only counted.
     * "cost" is the part the dashboards count (ExpenseTypeBook::TREATMENTS), once it is approved.
     */
    public function overview(string $from, string $to): array
    {
        $rows = $this->base()->toBase()
            ->whereBetween('expenses.expense_date', [$from . ' 00:00:00', $to . ' 23:59:59'])
            ->selectRaw('expenses.expense_type_id as type_id, expense_types.name as type_name, expense_types.treatment as treatment, '
                . 'expense_categories.id as category_id, expense_categories.name as category_name, expenses.field_id as field_id, '
                . Expense::STATUS_SQL . ' as status_key, COUNT(*) as cnt, SUM(expenses.amount) as total')
            // By the alias: MariaDB refuses the whole CASE here (only_full_group_by).
            ->groupBy('expenses.expense_type_id', 'expense_types.name', 'expense_types.treatment', 'expense_categories.id', 'expense_categories.name', 'expenses.field_id', 'status_key')
            ->get();

        $zero = ['cnt' => 0, 'total' => 0.0];
        $status = array_fill_keys(array_keys(Expense::STATUSES), $zero);
        $categories = $types = $offices = $matrix = [];
        $all = $cost = $zero;
        $add = function (?array $to, object $r) use ($zero) {
            $to ??= $zero;

            return array_merge($to, ['cnt' => $to['cnt'] + (int) $r->cnt, 'total' => round($to['total'] + (float) $r->total, 2)]);
        };

        foreach ($rows as $r) {
            $status[$r->status_key] = $add($status[$r->status_key], $r);
            if ($r->status_key === 'rejected') {
                continue;
            }
            $category = $r->category_id ? 'c' . $r->category_id : '';
            $id = $r->type_id === null ? 'none' : (string) $r->type_id;
            $field = (int) $r->field_id;
            $treatment = $r->treatment ?? 'cost';

            if ($category !== '') {
                $categories[$category] = $add($categories[$category] ?? $zero + ['id' => $category, 'name' => $r->category_name], $r);
                $matrix[$category][$field] = $add($matrix[$category][$field] ?? null, $r);
            }
            $types[$id] = $add($types[$id] ?? $zero + ['id' => $id, 'name' => $r->type_id === null ? 'No type' : $r->type_name, 'category' => $category, 'treatment' => $treatment], $r);
            $matrix[$id][$field] = $add($matrix[$id][$field] ?? null, $r);
            $offices[$field] = $add($offices[$field] ?? null, $r);
            $all = $add($all, $r);
            if ($treatment === 'cost') {
                $cost = $add($cost, $r);
            }
        }
        $biggest = fn ($a, $b) => $b['total'] <=> $a['total'] ?: strcasecmp($a['name'], $b['name']);
        usort($types, $biggest);
        usort($categories, $biggest);

        return compact('all', 'cost', 'status', 'categories', 'types', 'offices', 'matrix');
    }
}
