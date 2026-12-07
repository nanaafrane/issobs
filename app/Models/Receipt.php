<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Receipt extends Model
{
    //
    protected $fillable = [
        'invoice_id',
        'client_id',
        'from',
        'mode',
        'advance_payment',
        'receipt_month',
        'dAmount',
        'description',
        'cheque_reference',
        'cheque_amount',
        'cheque_bank',
        'cheque_to_bank_id',
        'cheque_date',          // the date written on the cheque
        'cheque_deposit_on',    // planned deposit date (ChequeBook)
        'transfer_reference',
        'transfer_bank',
        'transfer_to_bank_id',
        'unapplied_amount',
        'transfer_amount',
        'momo_transactin_id',
        'momo_to_bank_id',
        'other_payment_descri',
        'other_payment_amnt',
        'momo_amount',
        'cash_amount',
        'coll_status',
        'user_id1',
        'coll_date',
        'bran_status',
        'user_id2',
        'bran_date',
        'ho_status',
        'ho_date',
        'user_id',
        'status',
        'total',
        'wht_amount',
        'amount_received',
        'vat7_value',
        'vat7_amount',
        'image',
        'origin',           // 'opening' = client credit brought from the old system (no money received here)
        'opening_amount',   // the credit brought in; unapplied_amount is what is left of it
        'import_id',
    ];

    public const OPENING = 'opening';

    /** A cheque waiting to be taken to the bank: not in any bank balance yet (ChequeBook). */
    public const CHEQUE_IN_HAND = 'in_hand';
    /** Deposited: in the bank chosen under "Paid into", dated cheque_deposited_on. */
    public const CHEQUE_DEPOSITED = 'deposited';

    /** Client credit brought from the old system: no money was received in ISSOBS. */
    public function isOpening(): bool
    {
        return $this->origin === self::OPENING;
    }


    protected $casts = [
        'receipt_month' => 'date',
        'coll_date' => 'date',
        'bran_date' => 'date',
        'ho_date' => 'date',
        'cheque_date' => 'date',
        'cheque_deposit_on' => 'date',
        'cheque_deposited_on' => 'date',
        'mode' => 'array',
    ];

    public function hasMode(string $mode): bool
    {
        return in_array($mode, $this->mode ?? [], true);
    }


    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    /** Every invoice this receipt paid, with the amount that went to each. */
    public function allocations()
    {
        return $this->hasMany(ReceiptAllocation::class);
    }

    /** Our bank account the cheque is to be deposited into. */
    public function chequeToBank()
    {
        return $this->belongsTo(Bank::class, 'cheque_to_bank_id');
    }

    /** Our bank account the transfer was received into. */
    public function transferToBank()
    {
        return $this->belongsTo(Bank::class, 'transfer_to_bank_id');
    }

    /** The company MoMo wallet the client paid into. */
    public function momoWallet()
    {
        return $this->belongsTo(Bank::class, 'momo_to_bank_id');
    }

    /** True when the receipt pays more than one invoice. */
    public function isMultiInvoice(): bool
    {
        return $this->allocations()->distinct()->count('invoice_id') > 1;
    }

    /** Money received on this receipt that is still waiting to be applied (client credit). */
    public function hasUnappliedCredit(): bool
    {
        return (float) $this->unapplied_amount > 0.004;
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function user1()
    {
        return $this->belongsTo(User::class, 'user_id1');
    }

    public function user2()
    {
        return $this->belongsTo(User::class, 'user_id2');
    }

}
