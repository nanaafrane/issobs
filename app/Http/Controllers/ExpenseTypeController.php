<?php

namespace App\Http\Controllers;

use App\Models\ExpenseCategory;
use App\Models\ExpenseType;
use App\Support\ExpenseTypeBook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Setup › Expense types: category, treatment, on or off, and merging two into one.
 * For whoever may edit expenses for every office (gate manage-expense-types).
 */
class ExpenseTypeController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('can:manage-expense-types');
    }

    public function index()
    {
        $types = ExpenseType::grouped(activeOnly: false);
        $categories = ExpenseCategory::orderBy('position')->get();
        $use = DB::table('expenses')->whereNull('deleted_at')->whereNotNull('expense_type_id')
            ->selectRaw('expense_type_id as k, COUNT(*) as cnt, SUM(amount) as total')->groupBy('expense_type_id')->get()->keyBy('k');

        return view('expenses.types', compact('types', 'categories', 'use'));
    }

    public function store(Request $request)
    {
        $type = ExpenseType::create($this->validated($request) + ['scope' => 'field', 'is_active' => true, 'created_by' => Auth::id()]);

        return redirect()->route('expense-types.index')->with('success', "\"{$type->name}\" added. It is on the expense form now.");
    }

    public function update(Request $request, ExpenseType $type)
    {
        abort_if($type->merged_into_id, 404);
        $data = $this->validated($request, $type) + ['is_active' => $request->boolean('is_active')];
        if ($type->isSystem() && (ExpenseTypeBook::key($data['name']) !== ExpenseTypeBook::key($type->name) || ! $data['is_active'])) {
            return back()->with('error', "\"{$type->name}\" is used by the system for its own entries, so it keeps its name and stays on.");
        }
        $type->update($data);

        return redirect()->route('expense-types.index')->with('success', "\"{$type->name}\" saved.");
    }

    public function merge(Request $request, ExpenseType $type)
    {
        abort_if($type->merged_into_id, 404);
        $data = $request->validate(['into' => ['required', 'integer', Rule::notIn([$type->id]), Rule::in(ExpenseType::active()->pluck('id')->all())]],
            ['into.*' => 'Choose another type that is in use.']);
        $into = ExpenseType::findOrFail($data['into']);
        $moved = ExpenseTypeBook::merge($type->id, $into->id);

        return redirect()->route('expense-types.index')->with('success', "\"{$type->name}\" is now part of \"{$into->name}\": $moved " . ($moved === 1 ? 'entry' : 'entries') . ' moved.');
    }

    private function validated(Request $request, ?ExpenseType $type = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', function ($attribute, $value, $fail) use ($type) {
                if (ExpenseType::whereRaw('LOWER(TRIM(name)) = ?', [ExpenseTypeBook::key($value)])->when($type, fn ($q) => $q->whereKeyNot($type->id))
                    ->where(fn ($q) => $q->whereNull('merged_into_id')->when($type, fn ($q) => $q->orWhere('merged_into_id', '!=', $type->id)))->exists()) {
                    $fail('There is already a type with that name.');
                }
            }],
            'category_id' => ['required', 'integer', 'exists:expense_categories,id'],
            'treatment' => ['required', Rule::in(array_keys(ExpenseTypeBook::TREATMENTS))],
        ], [], ['category_id' => 'category']);
        $data['name'] = trim($data['name']);

        return $data;
    }
}
