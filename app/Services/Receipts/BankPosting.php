<?php

namespace App\Services\Receipts;

use App\Models\Bank;
use App\Models\BankTransaction;
use App\Models\Collection;
use App\Models\Receipt;

/**
 * Puts cheque and transfer money straight into the bank account chosen on the
 * receipt — the moment the receipt is written, not later through Bank Deposit.
 *
 *   cash      -> Collections -> Bank Deposit
 *   cheque    -> kept "in hand" (receipts.cheque_status) until marked deposited on the
 *                Cheques page (ChequeBook); then credited to receipts.cheque_to_bank_id,
 *                dated the day it was deposited. Cheques from before October with no
 *                "paid into" bank: Collections -> Bank Deposit as before.
 *   transfer  -> credited to receipts.transfer_to_bank_id immediately
 *   momo      -> credited to receipts.momo_to_bank_id (the company MoMo wallet) immediately;
 *                withdrawn later at Bank Deposit (charge posted as a debit there).
 *                Old receipts with no wallet: Collections -> Bank Deposit as before.
 *
 * Only receipts approved at head office (head-office approvers) are posted.
 * A receipt waiting for approval has nothing on any bank account; approving it
 * posts it, and an edit that sends it back for approval takes it out again
 * (a reversal line) until it is approved once more.
 *
 * Editing a receipt re-posts it; deleting it reverses it. Nothing is ever
 * deleted from the bank ledger: a change adds a reversal line (debit) and a
 * new posting, so every movement stays visible.
 *
 * Ledger rows written here have receipt_id + channel ('cheque' | 'transfer')
 * and no deposit_id.
 */
class BankPosting
{
    public const CHANNELS = [
        'cheque' => ['amount' => 'cheque_amount', 'bank' => 'cheque_to_bank_id', 'ref' => 'cheque_reference', 'label' => 'Cheque received'],
        'transfer' => ['amount' => 'transfer_amount', 'bank' => 'transfer_to_bank_id', 'ref' => 'transfer_reference', 'label' => 'Transfer received'],
        'momo' => ['amount' => 'momo_amount', 'bank' => 'momo_to_bank_id', 'ref' => 'momo_transactin_id', 'label' => 'MoMo received'],
    ];

    /** Make the bank ledger match the receipt's current cheque and transfer. $why names any reversal. */
    public function sync(Receipt $receipt, ?string $why = null): void
    {
        foreach (array_keys(self::CHANNELS) as $channel) {
            $this->syncChannel($receipt, $channel, $why);
        }
        $this->syncCollection($receipt);
    }

    /** @deprecated kept for callers written before cheques posted directly */
    public function syncTransfer(Receipt $receipt): void
    {
        $this->sync($receipt);
    }

    /** Take every cheque/transfer posting of this receipt back out of the bank. */
    public function reverse(Receipt $receipt, string $why = 'Reversal (receipt deleted)'): void
    {
        foreach (array_keys(self::CHANNELS) as $channel) {
            foreach ($this->netPostings($receipt, $channel) as $bankId => $amount) {
                $this->post($receipt, $channel, $bankId, -$amount, $why);
            }
        }
    }

    /**
     * True when this receipt's cheque is handled from the receipt (in hand on the Cheques page,
     * or already in a bank), so Bank Deposit must not offer it as an "old cheque".
     */
    public static function chequePostedDirectly(?int $receiptId): bool
    {
        if (! $receiptId) {
            return false;
        }

        return BankTransaction::where('receipt_id', $receiptId)->where('channel', 'cheque')->exists()
            || Receipt::whereKey($receiptId)->whereNotNull('cheque_status')->exists();
    }

    /** True when this receipt's MoMo went straight into the company MoMo wallet. */
    public static function momoInWallet(?int $receiptId): bool
    {
        if (! $receiptId) {
            return false;
        }

        return BankTransaction::where('receipt_id', $receiptId)->where('channel', 'momo')->whereNull('deposit_id')->exists();
    }

    /**
     * What Bank Deposit still has to take to the bank for a collection:
     * the cash, plus the cheque only if it was never posted directly
     * (cheques received before this change).
     *
     * @return array{cash: float, cheque: float, total: float}
     */
    public static function depositable(Collection $collection): array
    {
        $cash = round((float) $collection->cash_amount, 2);
        $cheque = self::chequePostedDirectly($collection->receipt_id) ? 0.0 : round((float) $collection->cheque_amount, 2);

        return ['cash' => $cash, 'cheque' => $cheque, 'total' => round($cash + $cheque, 2)];
    }

    private function syncChannel(Receipt $receipt, string $channel, ?string $why = null): void
    {
        $cfg = self::CHANNELS[$channel];
        $bankId = (int) ($receipt->{$cfg['bank']} ?? 0);
        $amount = round((float) ($receipt->{$cfg['amount']} ?? 0), 2);
        // A cheque is in the bank only once it has been deposited.
        $inBank = $channel !== 'cheque' || $receipt->cheque_status === Receipt::CHEQUE_DEPOSITED;
        $wanted = $bankId && $amount > 0 && $inBank && ReceiptWorkflow::isApproved($receipt) ? [$bankId => $amount] : [];
        $current = $this->netPostings($receipt, $channel);

        if ($this->same($wanted, $current)) {
            return;
        }

        foreach ($current as $oldBank => $oldAmount) {
            $this->post($receipt, $channel, $oldBank, -$oldAmount, $why ?? (ReceiptWorkflow::isApproved($receipt)
                ? 'Reversal (receipt edited)' : 'Reversal (receipt edited — awaiting approval)'));
        }
        foreach ($wanted as $newBank => $newAmount) {
            // A deposited cheque is dated the day it went to the bank, so it matches the statement.
            $day = $channel === 'cheque' ? $receipt->cheque_deposited_on : null;
            $this->post($receipt, $channel, $newBank, $newAmount, $cfg['label'], $day);
        }
    }

    /**
     * A cheque that went straight to the bank must not be deposited again,
     * so a cheque/transfer collection with no cash is marked "Banked".
     * Anything with cash still to deposit stays "undeposited".
     */
    private function syncCollection(Receipt $receipt): void
    {
        $collection = Collection::where('receipt_id', $receipt->id)->first();
        if (! $collection || \App\Services\Banking\DepositBook::anyPartDeposited($collection)) {
            return;
        }

        if (! ReceiptWorkflow::isApproved($receipt)) {
            $collection->status = 'undeposited';   // waiting for approval; Bank Deposit hides it until then
            $collection->save();

            return;
        }

        $momoInWallet = self::momoInWallet($receipt->id);
        // A cheque in hand is tracked on the Cheques page, not on Bank Deposit.
        $wentToBank = (float) $receipt->cheque_amount > 0 || (float) $receipt->transfer_amount > 0 || $momoInWallet;
        $momoWaiting = (float) $collection->momo_amount > 0 && ! $momoInWallet;
        if (self::depositable($collection)['total'] > 0 || $momoWaiting || ! $wentToBank) {
            $collection->status = 'undeposited';   // cash or MoMo still to deposit (Bank Deposit)
        } elseif ($receipt->cheque_status === Receipt::CHEQUE_IN_HAND && (float) $receipt->cheque_amount > 0) {
            $collection->status = 'Cheque in hand'; // waiting on the Cheques page, not on Bank Deposit
        } else {
            $collection->status = 'Banked';        // everything already went straight to the bank
        }
        $collection->save();
    }

    /** @return array<int, float> bank_id => net amount currently posted for this receipt and channel */
    private function netPostings(Receipt $receipt, string $channel): array
    {
        return BankTransaction::where('receipt_id', $receipt->id)
            ->where('channel', $channel)
            ->whereNull('deposit_id')
            ->get()
            ->groupBy('bank_id')
            ->map(fn ($rows) => round((float) $rows->sum('credit') - (float) $rows->sum('debit'), 2))
            ->filter(fn ($net) => abs($net) > 0.004)
            ->all();
    }

    private function post(Receipt $receipt, string $channel, int $bankId, float $amount, string $what, $day = null): void
    {
        $bank = Bank::whereKey($bankId)->lockForUpdate()->first();
        if (! $bank || abs($amount) < 0.005) {
            return;
        }

        $newBalance = round((float) $bank->total + $amount, 2);
        if ($amount < 0 && $bank->cannotOverdraw() && $newBalance < -0.004) {
            // e.g. a receipt's MoMo cut down after the wallet money was already withdrawn or spent.
            throw \Illuminate\Validation\ValidationException::withMessages([self::CHANNELS[$channel]['amount'] => $bank->name . ' only holds GH₵ '
                . number_format((float) $bank->total, 2) . ' — GH₵ ' . number_format(-$amount, 2) . ' of this receipt\'s MoMo cannot be taken back out of it.']);
        }
        $ref = $receipt->{self::CHANNELS[$channel]['ref']} ?? null;

        BankTransaction::create([
            'bank_id' => $bank->id,
            'receipt_id' => $receipt->id,
            'channel' => $channel,
            'credit' => $amount > 0 ? $amount : null,
            'debit' => $amount < 0 ? abs($amount) : null,
            'balance' => $newBalance,
            'narration' => $what . ' — receipt ' . receipt_prefix() . $receipt->id . ($ref ? ' (ref ' . $ref . ')' : ''),
            'entry_date' => $day ?: now(),
        ]);

        $bank->total = $newBalance;
        $bank->save();
    }

    private function same(array $a, array $b): bool
    {
        ksort($a);
        ksort($b);
        if (array_keys($a) !== array_keys($b)) {
            return false;
        }
        foreach ($a as $k => $v) {
            if (abs($v - $b[$k]) > 0.004) {
                return false;
            }
        }

        return true;
    }
}
