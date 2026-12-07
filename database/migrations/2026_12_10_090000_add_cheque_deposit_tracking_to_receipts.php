<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cheques are kept "in hand" until they are deposited (ChequeBook), instead of going into
 * the bank the moment the receipt is approved:
 *
 *   cheque_date          the date written on the cheque (post-dated cheques)
 *   cheque_deposit_on    when it is planned to be deposited (editable until deposited)
 *   cheque_status        in_hand | deposited (null: no cheque, or a cheque from before
 *                        October that goes through Bank Deposit as an "old cheque")
 *   cheque_deposited_on  the day it was actually deposited (the bank line's date)
 *   cheque_deposited_by  who marked it deposited
 *
 * Existing cheques: already in a bank → "deposited" on the day they were posted; not yet
 * posted (receipt awaiting approval) → "in hand", planned for the receipt date; cheques with
 * no "paid into" bank (before October) are left as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('receipts', 'cheque_status')) {
            Schema::table('receipts', function (Blueprint $t) {
                $t->date('cheque_date')->nullable()->after('cheque_to_bank_id');
                $t->date('cheque_deposit_on')->nullable()->after('cheque_date');
                $t->string('cheque_status', 12)->nullable()->after('cheque_deposit_on');
                $t->date('cheque_deposited_on')->nullable()->after('cheque_status');
                $t->unsignedBigInteger('cheque_deposited_by')->nullable()->after('cheque_deposited_on');
                $t->index(['cheque_status', 'cheque_deposit_on']);
            });
        }

        DB::table('receipts')->where('cheque_amount', '>', 0)->whereNull('cheque_status')->orderBy('id')
            ->select(['id', 'cheque_to_bank_id', 'receipt_month', 'created_at'])
            ->chunkById(500, function ($receipts) {
                $posted = DB::table('bank_transactions')
                    ->whereIn('receipt_id', $receipts->pluck('id'))->where('channel', 'cheque')->whereNull('deposit_id')
                    ->selectRaw('receipt_id, COALESCE(SUM(credit),0) - COALESCE(SUM(debit),0) AS net, MIN(COALESCE(entry_date, created_at)) AS first_day')
                    ->groupBy('receipt_id')->get()->keyBy('receipt_id');

                foreach ($receipts as $r) {
                    $p = $posted[$r->id] ?? null;
                    $received = substr((string) ($r->receipt_month ?: $r->created_at), 0, 10) ?: null;
                    if ($p && (float) $p->net > 0.004) {
                        $day = substr((string) $p->first_day, 0, 10);
                        DB::table('receipts')->where('id', $r->id)->update([
                            'cheque_status' => 'deposited', 'cheque_deposited_on' => $day, 'cheque_deposit_on' => $day,
                        ]);
                    } elseif ($r->cheque_to_bank_id) {
                        DB::table('receipts')->where('id', $r->id)->update(['cheque_status' => 'in_hand', 'cheque_deposit_on' => $received]);
                    }
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('receipts', 'cheque_status')) {
            Schema::table('receipts', function (Blueprint $t) {
                $t->dropIndex(['cheque_status', 'cheque_deposit_on']);
                $t->dropColumn(['cheque_date', 'cheque_deposit_on', 'cheque_status', 'cheque_deposited_on', 'cheque_deposited_by']);
            });
        }
    }
};
