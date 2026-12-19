<?php

namespace App\Services\Receipts;

use App\Models\BankTransaction;
use App\Models\Collection;
use App\Models\Receipt;
use App\Models\ReceiptVoid;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Voids a receipt instead of silently deleting it.
 *
 *  - a reason is required, and who/when is recorded;
 *  - a full copy (receipt, what it paid, collection, bank lines) is kept in receipt_voids;
 *  - cheque/transfer money is reversed out of the bank with a visible reversal line;
 *  - the invoices it paid are re-derived from the receipts that remain;
 *  - the client ledger gets reversal entries dated today, so a statement already
 *    sent still reads the same and the next one shows "voided" on the day it happened.
 *
 * The receipt then leaves the receipts table, so every existing report, dashboard
 * and export keeps working without having to filter voided rows out.
 */
class ReceiptVoider
{
    public function __construct(
        private BankPosting $bankPosting,
        private InvoiceSettlement $settlement,
        private ClientLedger $ledger,
        private ReceiptSalaries $salaries,
    ) {
    }

    /**
     * Undo everything the receipt posted and remove it, keeping a full copy. $kind "deleted"
     * is a receipt removed before head office approved it; it is refused once approved.
     */
    public function void(Receipt $receipt, string $reason, string $kind = ReceiptVoid::VOID): ReceiptVoid
    {
        $reason = trim($reason);
        $what = $kind === ReceiptVoid::DELETED ? 'deleting' : 'voiding';
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages(['void_reason' => "Give a reason for $what this receipt (at least 5 characters)."]);
        }

        return DB::transaction(function () use ($receipt, $reason, $kind) {
            $receipt = Receipt::whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            $collection = Collection::where('receipt_id', $receipt->id)->first();
            if ($kind === ReceiptVoid::DELETED && $receipt->ho_status === 'approved') {
                throw ValidationException::withMessages(['void_reason' => 'Head office has approved this receipt, so it can no longer be deleted. A Finance Manager can void it.']);
            }

            if (\App\Services\Banking\DepositBook::anyPartDeposited($collection)) {
                throw ValidationException::withMessages(['void_reason' => 'The cash or MoMo on this receipt has already been deposited, so it cannot be voided. Reverse the deposit first (Bank Deposit › the deposit › Reverse).']);
            }

            $money = round(array_sum(array_map(fn ($f) => (float) $receipt->{$f}, ClientLedger::MONEY_FIELDS)), 2);
            $void = ReceiptVoid::create([
                'receipt_id' => $receipt->id,
                'client_id' => $receipt->client_id,
                'amount' => $money,
                'reason' => mb_substr($reason, 0, 500),
                'kind' => $kind,
                'voided_by' => Auth::id(),
                'snapshot' => [
                    'receipt' => $receipt->getAttributes(),
                    'allocations' => $receipt->allocations()->get()->map->getAttributes()->all(),
                    'collection' => $collection?->getAttributes(),
                    'bank_lines' => BankTransaction::where('receipt_id', $receipt->id)->get()->map->getAttributes()->all(),
                    'salaries_paid' => DB::table('receipt_salary_payments')->where('receipt_id', $receipt->id)->get()->map(fn ($l) => (array) $l)->all(),
                ],
            ]);

            $label = match ($kind) {
                ReceiptVoid::DELETED => 'deleted before approval',
                ReceiptVoid::BOUNCED => 'cheque bounced',
                default => 'voided',
            };
            $this->bankPosting->reverse($receipt, "Receipt $label: " . $reason);
            $collection?->delete();
            // Guards paid with this receipt go back to pending: they are paid from a bank or wallet again.
            $this->salaries->release($receipt);
            $this->settlement->release($receipt);
            $clientId = $receipt->client_id;
            $receipt->delete();

            if ($clientId) {
                $this->ledger->sync($clientId, 'Receipt ' . receipt_prefix() . $receipt->id . " $label: " . $reason);
            }

            return $void;
        });
    }
}
