<?php

namespace App\Http\Controllers;

use App\Exports\FilteredQueryExport;
use App\Models\Expense;
use App\Models\ExpenseType;
use App\Models\User;
use App\Support\Access\Access;
use App\Support\ExpenseList;
use App\Support\ExpenseTypeBook;
use App\Support\Offices;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ExpenseController extends Controller
{

    public function __construct()
    {
        $this->middleware('auth');
    }

    /** Spend for the months chosen: a card per expense type and a card per office. */
    public function index(Request $request)
    {
        [$from, $to] = $this->resolveMonthRange($request);

        $list = new ExpenseList(Auth::user());
        $offices = $list->offices();
        $data = $list->overview($from->toDateString(), $to->toDateString());

        return view('expenses.index', compact('from', 'to', 'offices', 'data'));
    }

    /** The entries page. The rows come from datatable(); the address sets the filters it opens with. */
    public function list(Request $request)
    {
        $list = new ExpenseList(Auth::user());
        $offices = $list->offices();
        $types = ExpenseType::grouped(activeOnly: false);

        $text = fn (string ...$keys) => collect($keys)->map(fn ($k) => $request->query($k))->first(fn ($v) => is_string($v) && $v !== '', '');
        $day = fn (string $v, bool $end) => preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $v)
            ? ($end ? $this->month($v)->endOfMonth() : $this->month($v))->toDateString()
            : (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '');

        // field_id, field_group_id, expense_type_id, from_month and to_month: links made before this page had a table.
        $field = $text('field', 'field_id', 'field_group_id');
        $type = $text('type', 'expense_type_id');
        if (ctype_digit($type)) {
            $type = (string) (ExpenseType::find((int) $type)?->successor()->id ?? '');   // merged types too
        }
        $filters = [
            'field' => $offices->contains('id', (int) $field) ? $field : '',
            'type' => $type,
            'status' => isset(Expense::STATUSES[$text('status')]) ? $text('status') : '',
            'from' => $day($text('from', 'from_month'), false),
            'to' => $day($text('to', 'to_month'), true),
        ];

        return view('expenses.list', compact('offices', 'types', 'filters'));
    }

    /** One page of entries for the table, with the totals for the cards above it. */
    public function datatable(Request $request)
    {
        $user = Auth::user();
        $list = new ExpenseList($user);
        $query = $list->matching($request);
        $filtered = (clone $query)->count();

        $rows = $list->ordered($query, $request)
            ->offset(max(0, (int) $request->input('start', 0)))
            ->limit(max(1, min(500, (int) $request->input('length', 25))))
            ->get();

        return response()->json([
            'draw' => (int) $request->input('draw', 1),
            'recordsTotal' => $list->base()->count(),
            'recordsFiltered' => $filtered,
            'data' => $rows->map(fn (Expense $e) => [
                'id' => '<a href="' . e(route('expense.show', $e)) . '">#' . $e->id . '</a>',
                'expense_date' => $e->expense_date?->format('d M Y') ?? '',
                'office' => e($e->field_name),
                'type' => e($e->type_name),
                'description' => view('expenses._description', ['expense' => $e])->render(),
                'amount' => number_format((float) $e->amount, 2),
                'status' => view('expenses._status', ['expense' => $e])->render(),
                'staff' => e($e->staff_name),
                'action' => view('expenses._actions', ['expense' => $e, 'user' => $user])->render(),
            ])->all(),
            'summary' => $list->summary($request),
        ]);
    }

    /** Excel file of every entry matching the table's filters, not only the page on screen. */
    public function export(Request $request)
    {
        $list = new ExpenseList(Auth::user());
        $query = $list->ordered($list->matching($request), $request);

        return (new FilteredQueryExport($query, [
            'No.', 'Expense date', 'Office', 'Category', 'Type', 'Treated as', 'Description', 'Paid to', 'Reference', 'Amount', 'Status', 'Recorded by', 'Date recorded',
        ], fn (Expense $e) => [
            $e->id, $e->expense_date?->format('Y-m-d') ?? '', $e->field_name, $e->category_name, $e->type_name,
            ExpenseTypeBook::TREATMENTS[$e->treatment ?? 'cost'] ?? $e->treatment, $e->description, $e->payee, $e->reference,
            (float) $e->amount, Expense::STATUSES[$e->statusKey()], $e->staff_name, $e->created_at?->format('Y-m-d H:i') ?? '',
        ]))->download('Expenses-' . now()->format('Ymd-His') . '.xlsx');
    }

    public function show(Expense $expense)
    {
        $this->mustCover($expense, 'view');
        $expense->load(['type.category', 'field', 'creator', 'editor', 'branchReviewer', 'financeApprover', 'payment.bank', 'creditorEntry']);
        $user = Auth::user();
        $stage = $expense->currentStage();
        // Has the permission, but someone else has to use it: say so instead of a missing button.
        $leftToOthers = $stage && $expense->needsSomeoneElse($user, $stage)
            ? User::whereIn('id', array_diff(Access::approverIds(Expense::APPROVAL_MODULE, $stage, $expense->field_id), $expense->involved($stage)))->orderBy('name')->pluck('name')
            : collect();

        return view('expenses.show', compact('expense', 'user', 'stage', 'leftToOthers'));
    }

    public function create(Request $request)
    {
        $offices = $this->officesFor('create');
        abort_if($offices->isEmpty(), 403, 'Your permission to add expenses covers no office. Ask for an office on your user, or a wider permission.');
        $types = ExpenseType::grouped();
        $typicalTypesByField = $this->typicalTypesByField();
        $selectedFieldId = $request->query('field_id', $request->query('field_group_id', Auth::user()->field_id));

        return view('expenses.create', compact('offices', 'types', 'typicalTypesByField', 'selectedFieldId'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, 'create');

        $expense = Expense::create($data + [
            // stage 1 = the creator's own submission, auto-confirmed
            'user_1'   => Auth::id(),
            'status_1' => 'approved',
            'date_1'   => now(),
        ]);

        return redirect()->route('expense.show', $expense)->with('success', 'Expense recorded.');
    }

    public function edit(Expense $expense)
    {
        $this->mustEdit($expense);
        $offices = $this->officesFor('edit');
        $types = ExpenseType::grouped(alsoId: $expense->expense_type_id);
        $typicalTypesByField = $this->typicalTypesByField();
        $selectedFieldId = $expense->field_id;

        return view('expenses.edit', compact('expense', 'offices', 'types', 'typicalTypesByField', 'selectedFieldId'));
    }

    public function update(Request $request, Expense $expense)
    {
        $this->mustEdit($expense);

        $expense->update($this->validated($request, 'edit', $expense) + [
            'edited_by' => Auth::id(),
            'rejection_reason' => null,
            'status_1' => 'approved', 'date_1' => now(), // re-confirmed by the edit
            'user_2' => null, 'status_2' => null, 'date_2' => null,
            'user_3' => null, 'status_3' => null, 'date_3' => null,
        ]);

        return redirect()->route('expense.show', $expense)->with('success', 'Expense updated. It goes through approval again.');
    }

    public function destroy(Expense $expense)
    {
        $this->mustCover($expense, 'delete');
        abort_unless($expense->isDeletableBy(Auth::user()), 403, $this->lockedMessage($expense));

        $expense->delete();

        // Its own page is gone: back to the list, unless deleted from a list.
        return (str_contains((string) url()->previous(), '/expense/list') ? back() : redirect()->route('expense.list'))
            ->with('success', 'Expense #' . $expense->id . ' deleted.');
    }

    /** Approve or reject whichever stage (2 branch, 3 head office) is waiting. */
    public function approve(Expense $expense)
    {
        $stage = $this->mustDecide($expense);

        $expense->update([
            "user_{$stage}"   => Auth::id(),
            "status_{$stage}" => 'approved',
            "date_{$stage}"   => now(),
        ]);

        return back()->with('success', 'Expense #' . $expense->id . ' approved.');
    }

    public function reject(Request $request, Expense $expense)
    {
        $stage = $this->mustDecide($expense);
        $reason = trim((string) (is_string($request->input('rejection_reason')) ? $request->input('rejection_reason') : ''));
        if (mb_strlen($reason) < 5) {
            return back()->with('error', 'Say why the expense is rejected (at least 5 characters). Nothing was changed.');
        }

        $expense->update([
            "user_{$stage}"   => Auth::id(),
            "status_{$stage}" => 'rejected',
            "date_{$stage}"   => now(),
            'rejection_reason' => mb_substr($reason, 0, 500),
        ]);

        return back()->with('success', 'Expense #' . $expense->id . ' rejected.');
    }

    // -----------------------------------------------------------------
    // Shared helpers
    // -----------------------------------------------------------------

    /** The stage this user may decide now, or stop. */
    private function mustDecide(Expense $expense): int
    {
        $stage = $expense->currentStage();
        abort_if(is_null($stage), 404, 'There is no pending approval stage on this expense.');
        abort_if($expense->needsSomeoneElse(Auth::user(), $stage), 403,
            'You recorded, changed or already approved this expense. Another approver has to decide it.');
        abort_unless($expense->canActOnStage(Auth::user(), $stage), 403, 'You are not authorized to decide this stage.');

        return $stage;
    }

    private function mustEdit(Expense $expense): void
    {
        $this->mustCover($expense, 'edit');
        abort_unless($expense->isEditableBy(Auth::user()), 403, $this->lockedMessage($expense));
    }

    private function lockedMessage(Expense $expense): string
    {
        return match (true) {
            $expense->isPaid() => 'This expense has been paid. Cancel the payment first.',
            $expense->isMade() => 'This expense was made by ' . $expense->source()['label'] . '. Change it there.',
            default => 'This expense can no longer be changed: branch approval has already started.',
        };
    }

    /** The user's permission for this action reaches the expense's office. */
    private function mustCover(Expense $expense, string $action): void
    {
        $user = Auth::user();
        $ids = $action === 'view' ? $user->officeIdsFor('expenses') : Access::for($user)->fieldIdsFor("expenses.$action");
        abort_unless($ids === null || in_array((int) $expense->field_id, $ids, true), 403, 'This expense belongs to another office.');
    }

    /** Offices the user may record (create) or change (edit) expenses for. */
    private function officesFor(string $action)
    {
        $ids = Access::for(Auth::user())->fieldIdsFor("expenses.$action");

        return Offices::ordered()->when($ids !== null, fn ($c) => $c->whereIn('id', $ids))->values();
    }

    private function validated(Request $request, string $action, ?Expense $expense = null): array
    {
        $from = config('expenses.receipt_required_from');
        $needsReceipt = $from !== null && (float) $request->input('amount') >= $from && ! $expense?->image;

        $data = $request->validate([
            'description'     => ['required', 'string', 'max:255'],
            'amount'          => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
            'expense_date'    => ['required', 'date', 'before_or_equal:today'],
            'field_id'        => ['required', 'integer', Rule::in($this->officesFor($action)->pluck('id')->all())],
            'expense_type_id' => ['required', 'integer', Rule::in(ExpenseType::active()->pluck('id')->push($expense?->expense_type_id)->filter()->all())],
            'payee'           => ['nullable', 'string', 'max:150'],
            'reference'       => ['nullable', 'string', 'max:60'],
            'image'           => [$needsReceipt ? 'required' : 'nullable', 'image', 'max:5120'],
        ], [
            'field_id.in' => 'You cannot record expenses for that office.',
            'expense_type_id.in' => 'Choose a type from the list.',
            'image.required' => 'A picture of the receipt is needed from GH₵ ' . number_format((float) $from, 2) . '.',
        ], ['field_id' => 'office', 'expense_type_id' => 'expense type', 'payee' => 'paid to', 'image' => 'receipt']);

        unset($data['image']);
        if ($request->hasFile('image')) {
            $data['image'] = $request->file('image')->store('expenses', 'public');
        }

        return $data;
    }

    /** @return array{0: Carbon, 1: Carbon} first and last day of the months chosen (this month by default) */
    private function resolveMonthRange(Request $request): array
    {
        $from = $this->month($request->query('from_month'));
        $to = $this->month($request->query('to_month'));
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to->copy()->endOfMonth()];
    }

    /** First day of a "Y-m" month, this month if it is not one. The "!" matters: without it, "2026-11" read on the 31st is 1 December. */
    private function month(mixed $value): Carbon
    {
        return is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)
            ? Carbon::createFromFormat('!Y-m', $value)
            : now()->startOfMonth();
    }

    /** office id => type ids it usually uses, for the "unusual type" hint on the form */
    private function typicalTypesByField()
    {
        return DB::table('field_expense_type')->get(['field_id', 'expense_type_id'])
            ->groupBy('field_id')->map(fn ($rows) => $rows->pluck('expense_type_id')->map(fn ($i) => (int) $i)->values());
    }
}
