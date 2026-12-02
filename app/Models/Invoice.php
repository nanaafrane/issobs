<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\User;
use App\Models\Client;
use App\Models\Service;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    //
    protected $fillable = [
        'client_id',
        'nhil',
        'getfund',
        'chrl',
        'sub_amount',
        'vat_amount',
        'sub_total',
        'total',
        'due_date',
        'invoice_month',
        'status',
        'user_id',
        'user_id1',
        'balance',
        'wht_amount',
        'amount_received',
        'vat7_value',
        'vat7_amount',

        // Opening balances brought from the old system (origin = 'opening'; Company setup › Import data).
        'origin',
        'legacy_number',
        'original_total',
        'paid_before_golive',
        'wht_before_golive',
        'vat7_before_golive',
        'wht_certificate_ref',
        'wht_expected',
        'vat7_expected',
        'opening_note',
        'import_id',
    ];

    public const OPENING = 'opening';

    protected $casts = [
        'due_date' => 'datetime',
        'invoice_month' => 'date',
    ];

    /** Brought in from the company's old system: its total is what was still owed at the cut-over date. */
    public function isOpening(): bool
    {
        return $this->origin === self::OPENING;
    }

    /** "FWSSi12", or "FWSSi12 (old INV-0453)" for an opening invoice. */
    public function displayNumber(): string
    {
        return invoice_no($this->id) . ($this->isOpening() && $this->legacy_number ? ' (old ' . $this->legacy_number . ')' : '');
    }

    /**
     * WHT and 7% VAT the client is still expected to withhold on this invoice, before what
     * receipts in ISSOBS already withheld: the standard rates on a normal invoice, the figures
     * brought from the old system on an opening one.
     *
     * @return array{wht: float, vat7: float}
     */
    public function expectedWithholding(float $whtRate): array
    {
        if ($this->isOpening()) {
            return ['wht' => round((float) $this->wht_expected, 2), 'vat7' => round((float) $this->vat7_expected, 2)];
        }

        return [
            'wht' => round((float) $this->sub_amount * $whtRate, 2),
            'vat7' => round(((float) $this->sub_total > 0 ? (float) $this->sub_total : (float) $this->sub_amount) * 0.07, 2),
        ];
    }


    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function user1()
    {
        return $this->belongsTo(User::class, 'user_id1');
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

        // One Invoice has many InvoiceDetails
    public function invoice_data(): HasMany
    {
        return $this->hasMany(InvoiceData::class); 
    }

    /** Guards billed on this invoice; deduction lines (e.g. ABSENT DEDUCTION) are not guards. */
    public function getGuardCountAttribute(): float
    {
        return (float) $this->invoice_data->where('counts_as_guards', true)->sum('quantity');
    }

    /** Every receipt line that settled part of this invoice. */
    public function allocations(): HasMany
    {
        return $this->hasMany(ReceiptAllocation::class);
    }

    /** What is still owed, worked out from the allocation lines (never negative). */
    public function outstandingAmount(): float
    {
        $settled = (float) $this->allocations()->sum('settled');

        return max(0, round((float) $this->total - $settled, 2));
    }

    public function receipt() : HasMany
    {
        // return $this->hasMany(Receipt::class, 'invoice_id', 'id');
        return $this->hasMany(Receipt::class);
    }


}
