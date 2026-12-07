<?php

namespace App\Services\Receipts;

use App\Models\Bank;
use App\Models\Receipt;
use App\Models\ReceiptVoid;
use Carbon\Carbon;
use Illuminate\Support\Collection as Rows;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cheques received on receipts, from the day they are received to the day they are banked.
 *
 *   in hand    entered on the receipt with the date on the cheque and the day it is planned
 *              to be deposited. Not in any bank balance. The planned day can be changed until
 *              it is deposited (on the receipt before approval; here afterwards).
 *   deposited  ticked on the Cheques page with the day it went to the bank (and the account,
 *              if not the one on the receipt). Only now is it credited to the bank, dated
 *              that day, so the bank account matches the statement.
 *   bounced    the receipt is voided as "Cheque bounced": a full copy is kept (Voided
 *              receipts), the money comes back out of the bank if it was deposited, and the
 *              invoices it paid are open again.
 *
 * Only receipts approved at head office can be deposited (the bank is only ever credited
 * for approved receipts); cheques awaiting approval are listed apart.
 */
class ChequeBook
{
    public function __construct(private BankPosting $posting, private ReceiptVoider $voider)
    {
    }

    /**
     * Cheques in hand, soonest planned deposit first.
     *
     * @param array<int>|null $fieldIds offices (null = all)
     * @return Rows<int, Receipt> with client, office, bank, approved, due (overdue|today|soon|later), days
     */
    public function inHand(?array $fieldIds = null, ?string $clientType = null): Rows
    {
        return $this->query($fieldIds, $clientType)
            ->where('receipts.cheque_status', Receipt::CHEQUE_IN_HAND)
            ->orderBy('receipts.cheque_deposit_on')->orderBy('receipts.id')
            ->get()->each(fn (Receipt $r) => $this->describe($r));
    }

    /**
     * Cheques deposited from $since, newest first.
     *
     * @param array<int>|null $fieldIds
     */
    public function deposited(?array $fieldIds, Carbon $since, ?string $clientType = null): Rows
    {
        return $this->query($fieldIds, $clientType)
            ->where('receipts.cheque_status', Receipt::CHEQUE_DEPOSITED)
            ->where('receipts.cheque_deposited_on', '>=', $since->toDateString())
            ->leftJoin('users as depositor', 'depositor.id', '=', 'receipts.cheque_deposited_by')
            ->addSelect('depositor.name as deposited_by_name')
            ->orderByDesc('receipts.cheque_deposited_on')->orderByDesc('receipts.id')
            ->get()->each(fn (Receipt $r) => $this->describe($r));
    }

    private function query(?array $fieldIds, ?string $clientType = null)
    {
        return \App\Support\ClientType::apply(Receipt::query(), $clientType)
            ->leftJoin('clients', 'clients.id', '=', 'receipts.client_id')
            ->leftJoin('fields', 'fields.id', '=', 'clients.field_id')
            ->leftJoin('banks', 'banks.id', '=', 'receipts.cheque_to_bank_id')
            ->where('receipts.cheque_amount', '>', 0)
            ->when($fieldIds !== null, fn ($q) => $q->whereIn('clients.field_id', $fieldIds ?: [0]))
            ->select('receipts.*')
            ->addSelect([
                DB::raw('COALESCE(clients.business_name, clients.name) as client_name'),
                'fields.name as office', 'clients.field_id as office_id', 'banks.name as into_bank', 'clients.state_institution',
            ]);
    }

    private function describe(Receipt $r): void
    {
        $today = now()->startOfDay();
        $r->approved = ReceiptWorkflow::isApproved($r);
        $r->only_cheque = $this->onlyCheque($r);
        if ($r->cheque_status !== Receipt::CHEQUE_IN_HAND) {
            return;
        }
        $on = $r->cheque_deposit_on ?? $r->receipt_month ?? $r->created_at;
        $days = (int) $today->diffInDays(Carbon::parse($on)->startOfDay(), false);
        $r->days = $days;
        $r->due = $days < 0 ? 'overdue' : ($days === 0 ? 'today' : ($days <= 7 ? 'soon' : 'later'));
        // Post-dated: the cheque cannot be presented before the date written on it.
        $r->post_dated = $r->cheque_date && $r->cheque_date->gt($today);
    }

    /** Totals for the tiles: in hand, due (overdue + today), awaiting approval. */
    public static function totals(Rows $inHand): array
    {
        $sum = fn (Rows $rows) => round((float) $rows->sum('cheque_amount'), 2);
        $ready = $inHand->where('approved', true);
        $due = $ready->whereIn('due', ['overdue', 'today']);

        return [
            'in_hand' => $sum($inHand), 'in_hand_cnt' => $inHand->count(),
            'due' => $sum($due), 'due_cnt' => $due->count(),
            'overdue_cnt' => $ready->where('due', 'overdue')->count(),
            'week' => $sum($ready->where('due', 'soon')), 'week_cnt' => $ready->where('due', 'soon')->count(),
            'pending' => $sum($inHand->where('approved', false)), 'pending_cnt' => $inHand->where('approved', false)->count(),
        ];
    }

    /**
     * Mark cheques deposited on $day: each goes into the bank on its receipt (or $bankId for
     * all of them), dated $day.
     *
     * @param array<int> $receiptIds
     * @param array<int>|null $fieldIds offices the user may act for (null = all)
     */
    public function deposit(array $receiptIds, string $day, ?int $bankId, ?array $fieldIds): int
    {
        $day = $this->day($day, 'deposit_day');
        if ($day->gt(now()->endOfDay())) {
            throw ValidationException::withMessages(['deposit_day' => 'A cheque can only be marked deposited on or before today. To plan a later day, use Reschedule.']);
        }
        if ($bankId !== null && ! Bank::whereKey($bankId)->where('kind', 'bank')->exists()) {
            throw ValidationException::withMessages(['bank_id' => 'Choose one of the company bank accounts.']);
        }

        return DB::transaction(function () use ($receiptIds, $day, $bankId, $fieldIds) {
            $done = 0;
            foreach ($this->lock($receiptIds, $fieldIds) as $r) {
                $no = receipt_no($r->id);
                if ($r->cheque_status !== Receipt::CHEQUE_IN_HAND) {
                    throw ValidationException::withMessages(['receipts' => "The cheque on receipt $no is not in hand (already deposited?)."]);
                }
                if (! ReceiptWorkflow::isApproved($r)) {
                    throw ValidationException::withMessages(['receipts' => "Receipt $no is not approved at head office yet, so its cheque cannot be banked."]);
                }
                if ($r->cheque_date && $day->lt($r->cheque_date)) {
                    throw ValidationException::withMessages(['deposit_day' => "The cheque on receipt $no is dated " . $r->cheque_date->format('d M Y') . ': it cannot be deposited before then.']);
                }
                if ($bankId !== null) {
                    $r->cheque_to_bank_id = $bankId;
                }
                if (! $r->cheque_to_bank_id) {
                    throw ValidationException::withMessages(['bank_id' => "Receipt $no has no bank to pay the cheque into: choose one."]);
                }
                $r->cheque_status = Receipt::CHEQUE_DEPOSITED;
                $r->cheque_deposited_on = $day->toDateString();
                $r->cheque_deposited_by = Auth::id();
                $r->save();
                $this->posting->sync($r);
                $done++;
            }

            return $done;
        });
    }

    /**
     * Plan a different deposit day for cheques still in hand.
     *
     * @param array<int> $receiptIds
     */
    public function reschedule(array $receiptIds, string $day, ?array $fieldIds): int
    {
        $day = $this->day($day, 'reschedule_day');

        return DB::transaction(function () use ($receiptIds, $day, $fieldIds) {
            $done = 0;
            foreach ($this->lock($receiptIds, $fieldIds) as $r) {
                $no = receipt_no($r->id);
                if ($r->cheque_status !== Receipt::CHEQUE_IN_HAND) {
                    throw ValidationException::withMessages(['receipts' => "The cheque on receipt $no has already been deposited."]);
                }
                if ($r->cheque_date && $day->lt($r->cheque_date)) {
                    throw ValidationException::withMessages(['reschedule_day' => "The cheque on receipt $no is dated " . $r->cheque_date->format('d M Y') . ': plan it for that day or later.']);
                }
                $r->cheque_deposit_on = $day->toDateString();
                $r->save();
                $done++;
            }

            return $done;
        });
    }

    /** Marked deposited by mistake: take it back out of the bank and back in hand. */
    public function undoDeposit(int $receiptId, ?array $fieldIds): void
    {
        DB::transaction(function () use ($receiptId, $fieldIds) {
            $r = $this->lock([$receiptId], $fieldIds)->first();
            if (! $r || $r->cheque_status !== Receipt::CHEQUE_DEPOSITED) {
                throw ValidationException::withMessages(['receipts' => 'That cheque is not marked deposited.']);
            }
            $r->cheque_status = Receipt::CHEQUE_IN_HAND;
            $r->cheque_deposit_on = $r->cheque_deposited_on ?? now();
            $r->cheque_deposited_on = null;
            $r->cheque_deposited_by = null;
            $r->save();
            $this->posting->sync($r, 'Reversal (cheque deposit undone)');
        });
    }

    /**
     * The cheque bounced: void its receipt as "Cheque bounced" (copy kept, money back out of
     * the bank if deposited, invoices open again). Only for receipts paid by cheque alone; a
     * receipt also paid by cash, MoMo or transfer is edited instead (untick Cheque).
     */
    public function bounce(int $receiptId, string $reason, ?array $fieldIds): ReceiptVoid
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw ValidationException::withMessages(['bounce_reason' => 'Say why the cheque bounced (e.g. "insufficient funds").']);
        }

        return DB::transaction(function () use ($receiptId, $reason, $fieldIds) {
            $r = $this->lock([$receiptId], $fieldIds)->first();
            if (! $r || ! $r->cheque_status) {
                throw ValidationException::withMessages(['receipts' => 'That receipt has no cheque to mark bounced.']);
            }
            if (! $this->onlyCheque($r)) {
                throw ValidationException::withMessages(['receipts' => 'Receipt ' . receipt_no($r->id) . ' was also paid by cash, MoMo, transfer or other. '
                    . 'Edit the receipt and untick Cheque (its invoices reopen for the cheque part), then note the bounce in the description.']);
            }
            $ref = trim(($r->cheque_reference ? 'cheque ' . $r->cheque_reference : 'cheque') . ($r->cheque_bank ? ', ' . $r->cheque_bank : ''));

            return $this->voider->void($r, ucfirst($ref) . ' bounced: ' . $reason, ReceiptVoid::BOUNCED);
        });
    }

    private function onlyCheque(Receipt $r): bool
    {
        foreach (['cash_amount', 'momo_amount', 'transfer_amount', 'other_payment_amnt'] as $f) {
            if ((float) $r->{$f} > 0.004) {
                return false;
            }
        }

        return true;
    }

    /** @return Rows<int, Receipt> the receipts, locked, refusing any outside the user's offices */
    private function lock(array $ids, ?array $fieldIds): Rows
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (! $ids) {
            throw ValidationException::withMessages(['receipts' => 'Tick at least one cheque.']);
        }
        $rows = Receipt::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        if ($rows->count() !== count($ids)) {
            throw ValidationException::withMessages(['receipts' => 'One of those receipts no longer exists. Reload the page.']);
        }
        if ($fieldIds !== null) {
            $outside = \App\Models\Client::whereIn('id', $rows->pluck('client_id')->filter())->whereNotIn('field_id', $fieldIds ?: [0])->exists();
            abort_if($outside, 403);
        }

        return $rows;
    }

    private function day(string $value, string $field): Carbon
    {
        try {
            return Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            throw ValidationException::withMessages([$field => 'Enter a valid date.']);
        }
    }
}
