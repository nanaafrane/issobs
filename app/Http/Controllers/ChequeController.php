<?php

namespace App\Http\Controllers;

use App\Models\Bank;
use App\Models\Field;
use App\Models\Receipt;
use App\Services\Receipts\ChequeBook;
use App\Support\SubmissionGuard;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Cheques page (Accounts › Cheques): cheques in hand by planned deposit day, marked
 * deposited in one go, rescheduled, undone or marked bounced. See ChequeBook.
 * Banking module: view to see, create to deposit, edit to reschedule, reverse to undo
 * a deposit or mark a cheque bounced.
 */
class ChequeController extends Controller
{
    public function __construct(private ChequeBook $book)
    {
    }

    public function index(Request $request)
    {
        $allowed = $this->allowedFieldIds();
        $fieldId = $request->integer('field') ?: null;
        if ($fieldId && $allowed !== null && ! in_array($fieldId, $allowed, true)) {
            abort(403);
        }
        $scope = $fieldId ? [$fieldId] : $allowed;

        $type = \App\Support\ClientType::fromRequest($request);
        $allInHand = $this->book->inHand($scope);
        [$inHand, $typeSplit, $typeCounts] = \App\Support\ClientType::narrow($allInHand, ['cheque_amount']);
        $totals = ChequeBook::totals($inHand);
        $since = now()->subDays(60)->startOfDay();
        $deposited = $this->book->deposited($scope, $since, $type);
        $fields = $allowed === null ? Field::orderBy('name')->get() : Field::whereIn('id', $allowed ?: [0])->orderBy('name')->get();
        $banks = Bank::operating()->where('kind', 'bank')->orderBy('name')->get();
        $user = Auth::user();
        $can = [
            'deposit' => $user?->canDo('banking.create') ?? false,
            'reschedule' => $user?->canDo('banking.edit') ?? false,
            'reverse' => $user?->canDo('banking.reverse') ?? false,
        ];

        return view('banks.cheques', compact('inHand', 'totals', 'deposited', 'since', 'fields', 'fieldId', 'banks', 'can', 'typeSplit', 'typeCounts', 'type'));
    }

    /** Mark the ticked cheques deposited (one day, each into its receipt's bank unless one is chosen). */
    public function storeDeposit(Request $request, SubmissionGuard $guard)
    {
        $data = $request->validate([
            'receipts' => ['required', 'array', 'min:1'],
            'receipts.*' => ['integer'],
            'deposit_day' => ['required', 'date'],
            'bank_id' => ['nullable', 'integer'],
        ], ['receipts.required' => 'Tick the cheques that went to the bank.']);

        return $guard->once($request, 'cheque_deposit', function () use ($data) {
            $n = $this->book->deposit($data['receipts'], $data['deposit_day'], $data['bank_id'] ?? null, $this->allowedFieldIds());

            return redirect()->route('cheques.index')->with('success', $n . ' ' . ($n === 1 ? 'cheque' : 'cheques') . ' marked deposited on '
                . Carbon::parse($data['deposit_day'])->format('d M Y') . ' and added to the bank.');
        });
    }

    /** Plan a new deposit day for the ticked cheques. */
    public function reschedule(Request $request)
    {
        $data = $request->validate([
            'receipts' => ['required', 'array', 'min:1'],
            'receipts.*' => ['integer'],
            'reschedule_day' => ['required', 'date'],
        ], ['receipts.required' => 'Tick the cheques to reschedule.']);

        $n = $this->book->reschedule($data['receipts'], $data['reschedule_day'], $this->allowedFieldIds());

        return redirect()->route('cheques.index')->with('success', $n . ' ' . ($n === 1 ? 'cheque' : 'cheques') . ' now planned for '
            . Carbon::parse($data['reschedule_day'])->format('d M Y') . '.');
    }

    public function undoDeposit(Receipt $receipt)
    {
        $this->book->undoDeposit($receipt->id, $this->allowedFieldIds());

        return redirect()->route('cheques.index')->with('success', 'Receipt ' . receipt_no($receipt->id) . ': cheque back in hand and taken out of the bank.');
    }

    public function bounce(Request $request, SubmissionGuard $guard, $receipt)
    {
        $data = $request->validate(['bounce_reason' => ['required', 'string', 'max:300']]);

        return $guard->once($request, 'cheque_bounce', function () use ($receipt, $data) {
            $void = $this->book->bounce((int) $receipt, $data['bounce_reason'], $this->allowedFieldIds());

            return redirect()->route('cheques.index')->with('success', 'Receipt ' . receipt_no($void->receipt_id)
                . ' voided as "Cheque bounced": its invoices are open again' . ' and a copy is kept under Voided receipts.');
        });
    }

    /** Offices whose cheques the user handles: the banking office scope (null = all). */
    private function allowedFieldIds(): ?array
    {
        $user = Auth::user();

        return $user ? $user->officeIdsFor('banking') : [];
    }
}
