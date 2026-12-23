<?php

namespace App\Support;

use App\Models\Bank;
use App\Models\BankDeposit;
use App\Models\Collection as CashCollection;
use App\Models\Receipt;
use App\Models\ReceiptAllocation;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The payments behind invoices, as they are looked for on a bank statement: a receipt is split
 * into one line per mode (cash, cheque, transfer, MoMo, other), each with its amount IN FULL,
 * its reference and where the money is now. A payment for three invoices is one line on the
 * statement, so it keeps its whole amount and says how many invoices it paid.
 * docs/receipts-and-payments.md
 */
final class InvoicePayments
{
    public const MODES = ['cash' => 'Cash', 'cheque' => 'Cheque', 'transfer' => 'Transfer', 'momo' => 'MoMo', 'other' => 'Other'];

    public const AMOUNT = ['cash' => 'cash_amount', 'cheque' => 'cheque_amount', 'transfer' => 'transfer_amount', 'momo' => 'momo_amount', 'other' => 'other_payment_amnt'];

    /** Filter value for cash and cheques that have not reached a bank. */
    public const NOT_BANKED = 'none';

    private const DEPOSITED = "LOWER(collections.status) IN ('deposited', 'banked')";

    public function __construct(
        public readonly ?Carbon $from = null,   // receipt date
        public readonly ?Carbon $to = null,
        public readonly ?string $mode = null,   // a key of MODES
        public readonly ?string $bank = null,   // bank id, or NOT_BANKED
    ) {
    }

    public function isFiltered(): bool
    {
        return $this->from || $this->to || $this->mode || $this->bank;
    }

    /** Narrow a query on receipts to those with a payment line that matches. */
    public function apply($q)
    {
        if ($this->from) {
            $q->whereRaw(ReceiptReport::DATE_SQL . ' >= ?', [$this->from->toDateString()]);
        }
        if ($this->to) {
            $q->whereRaw(ReceiptReport::DATE_SQL . ' <= ?', [$this->to->toDateString()]);
        }
        if ($this->mode || $this->bank) {
            $q->where(function ($any) {
                foreach ($this->mode ? [$this->mode] : array_keys(self::MODES) as $mode) {
                    $any->orWhere(fn ($line) => $this->line($line, $mode));
                }
            });
        }

        return $q;
    }

    /** One mode of a receipt, in the bank asked for. */
    private function line($q, string $mode): void
    {
        $q->where('receipts.' . self::AMOUNT[$mode], '>', 0);
        if (! $this->bank) {
            return;
        }
        $collected = fn (string $column, callable $where) => fn ($s) => $where($s->select(DB::raw(1))->from('collections')
            ->leftJoin('bank_deposits', 'bank_deposits.id', '=', "collections.$column")->whereColumn('collections.receipt_id', 'receipts.id'));

        if ($this->bank === self::NOT_BANKED) {
            $banked = $collected('cash_deposit_id', fn ($s) => $s->where(fn ($w) => $w->whereNotNull('collections.cash_deposit_id')->orWhereRaw(self::DEPOSITED)));
            match ($mode) {
                'cash' => $q->whereNotExists($banked),
                'cheque' => $q->where(fn ($w) => $w->where('receipts.cheque_status', Receipt::CHEQUE_IN_HAND)
                    ->orWhere(fn ($old) => $old->whereNull('receipts.cheque_status')->whereNotExists($banked))),
                default => $q->whereRaw('1 = 0'),
            };

            return;
        }

        $id = (int) $this->bank;
        match ($mode) {
            'cash' => $q->whereExists($collected('cash_deposit_id', fn ($s) => $s->where('bank_deposits.bank_id', $id))),
            'cheque' => $q->where('receipts.cheque_to_bank_id', $id),
            'transfer' => $q->where('receipts.transfer_to_bank_id', $id),
            'momo' => $q->where(fn ($w) => $w->where('receipts.momo_to_bank_id', $id)
                ->orWhereExists($collected('momo_deposit_id', fn ($s) => $s->where('bank_deposits.bank_id', $id)))),
            default => $q->whereRaw('1 = 0'),
        };
    }

    /**
     * Payments of these invoices, oldest first: invoice id => list of
     *   receipt_id, date, approved, opening (credit from the old system), credit (credit used later),
     *   applied, withheld, deducted (what went to THIS invoice), invoices (how many it paid), lines.
     *
     * @return array<int, list<array>>
     */
    public static function forInvoices(iterable $ids): array
    {
        $ids = collect($ids)->map(fn ($i) => (int) $i)->all();
        $out = [];
        foreach (array_chunk($ids, 500) as $some) {
            $allocations = ReceiptAllocation::whereIn('invoice_id', $some)->orderBy('id')->get();
            $receipts = Receipt::whereIn('id', $allocations->pluck('receipt_id')->unique())->get()->keyBy('id');
            $lines = self::lines($receipts);
            $paid = self::invoiceCounts($receipts->keys());

            foreach ($allocations->groupBy(fn ($a) => $a->invoice_id . '-' . $a->receipt_id) as $group) {
                $a = $group->first();
                if (! $r = $receipts->get($a->receipt_id)) {
                    continue;
                }
                $out[(int) $a->invoice_id][] = [
                    'receipt_id' => (int) $r->id,
                    'date' => self::date($r),
                    'approved' => $r->ho_status === 'approved',
                    'opening' => $r->isOpening(),
                    'credit' => $group->every(fn ($g) => $g->source === 'credit'),
                    'applied' => round((float) $group->sum('amount_applied'), 2),
                    'withheld' => round((float) $group->sum('wht_amount') + (float) $group->sum('vat7_amount'), 2),
                    'deducted' => round((float) $group->sum('deduction_amount'), 2),
                    'invoices' => (int) ($paid[$r->id] ?? 1),
                    'lines' => $lines[$r->id] ?? [],
                ];
            }
        }
        foreach ($out as &$list) {
            usort($list, fn ($a, $b) => [$a['date']?->toDateString(), $a['receipt_id']] <=> [$b['date']?->toDateString(), $b['receipt_id']]);
        }

        return $out;
    }

    /** The day the client paid: the receipt's date, or the day it was entered. */
    public static function date(Receipt $r): ?Carbon
    {
        $d = $r->receipt_month ?? $r->created_at;

        return $d ? Carbon::parse($d)->startOfDay() : null;
    }

    /** @return array<int, int> receipt id => invoices it paid */
    public static function invoiceCounts(iterable $receiptIds): array
    {
        return DB::table('receipt_allocations')->whereIn('receipt_id', collect($receiptIds)->all() ?: [0])
            ->selectRaw('receipt_id, COUNT(DISTINCT invoice_id) as n')->groupBy('receipt_id')->pluck('n', 'receipt_id')->all();
    }

    /**
     * One line per mode of each receipt: mode, label, amount, ref, payer (their bank), bank (ours),
     * banked (Carbon: cheque or slip deposited), where (one phrase saying where the money is), waiting.
     *
     * @param  Collection<int, Receipt>  $receipts
     * @return array<int, list<array>>
     */
    public static function lines(Collection $receipts): array
    {
        $collections = CashCollection::whereIn('receipt_id', $receipts->pluck('id')->all() ?: [0])->get()->keyBy('receipt_id');
        $deposits = BankDeposit::whereIn('id', $collections->pluck('cash_deposit_id')->merge($collections->pluck('momo_deposit_id'))->filter()->unique()->all() ?: [0])->get()->keyBy('id');
        $banks = Bank::pluck('name', 'id');

        $out = [];
        foreach ($receipts as $r) {
            $c = $collections->get($r->id);
            $out[$r->id] = [];
            foreach (self::MODES as $mode => $label) {
                $amount = round((float) $r->{self::AMOUNT[$mode]}, 2);
                if ($amount <= 0) {
                    continue;
                }
                $slip = match ($mode) {
                    'cash' => $deposits->get($c?->cash_deposit_id),
                    'momo' => $deposits->get($c?->momo_deposit_id),
                    default => null,
                };
                $oldBanked = in_array(strtolower((string) $c?->status), ['deposited', 'banked'], true);   // before slips were kept
                [$ref, $payer] = match ($mode) {
                    'cheque' => [$r->cheque_reference, $r->cheque_bank],
                    'transfer' => [$r->transfer_reference, $r->transfer_bank],
                    'momo' => [$r->momo_transactin_id, null],
                    'other' => [$r->other_payment_descri, null],
                    default => [null, null],
                };
                $bankId = match ($mode) {
                    'cheque' => $r->cheque_to_bank_id,
                    'transfer' => $r->transfer_to_bank_id,
                    'momo' => $r->momo_to_bank_id ?: $slip?->bank_id,
                    default => $slip?->bank_id,
                };
                $bank = $bankId ? ($banks[$bankId] ?? null) : null;
                $banked = match (true) {
                    $mode === 'cheque' => $r->cheque_deposited_on,
                    $slip !== null => $slip->day,
                    default => null,
                };
                $slipText = $slip ? ($slip->slip_number ? 'slip ' . $slip->slip_number : 'deposit #' . $slip->id) : null;
                $atBank = match ($mode) {
                    'cash' => $slip !== null || $oldBanked,
                    'cheque' => $r->cheque_status === Receipt::CHEQUE_DEPOSITED || ($r->cheque_status === null && $oldBanked),
                    default => true,
                };
                $where = match (true) {
                    ! $atBank => $mode === 'cash' ? 'Cash not banked yet' : 'Cheque in hand' . ($bank ? ', for ' . $bank : ''),
                    $mode === 'cash' => implode(', ', array_filter([$bank, $slipText])) ?: 'Banked',
                    $bank !== null => $bank . ($mode === 'momo' && $slip && $r->momo_to_bank_id ? ', withdrawn on ' . $slipText : ''),
                    $mode === 'cheque' => 'Banked',
                    default => '',
                };
                $out[$r->id][] = ['mode' => $mode, 'label' => $label, 'amount' => $amount, 'ref' => trim((string) $ref), 'payer' => trim((string) $payer),
                    'bank' => $bank, 'banked' => $banked ? Carbon::parse($banked) : null, 'where' => $where, 'waiting' => ! $atBank];
            }
        }

        return $out;
    }
}
