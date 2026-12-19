<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Validation\Rule;

/**
 * Validation for the payment-mode part of every receipt form (single
 * invoice create, edit, and multi-invoice). Each mode's details are only
 * required when that mode is ticked (the MoMo transaction ID is always optional).
 */
trait PaymentModeRules
{
    protected function paymentModeRules(): array
    {
        $when = fn (string $mode) => Rule::requiredIf(fn () => in_array($mode, (array) $this->input('mode', []), true));

        return [
            // No money at all is allowed only when the client paid guards' salaries for the whole
            // amount (pay salary with a receipt, App\Services\Receipts\ReceiptSalaries).
            'mode' => [Rule::requiredIf(fn () => ! $this->paysSalariesOnly()), 'nullable', 'array'],
            'mode.*' => ['string', 'in:cheque,transfer,momo,cash,other payments'],

            'cheque_reference' => [$when('cheque')],
            'cheque_amount' => [$when('cheque'), 'nullable', 'numeric', 'min:0'],
            'cheque_bank' => [$when('cheque')],
            // Which of OUR accounts the cheque is paid into (posted straight to that bank).
            'cheque_to_bank_id' => [$when('cheque'), 'nullable', 'integer', \Illuminate\Validation\Rule::exists('banks', 'id')->where('kind', 'bank')],
            // The date on the cheque, and when it will be taken to the bank (not before the cheque date).
            'cheque_date' => ['nullable', 'date'],
            'cheque_deposit_on' => ['nullable', 'date', function ($attribute, $value, $fail) {
                $chequeDate = $this->input('cheque_date');
                if ($value && $chequeDate && strtotime($value) < strtotime($chequeDate)) {
                    $fail('The deposit date cannot be before the date on the cheque (' . \Carbon\Carbon::parse($chequeDate)->format('d M Y') . ').');
                }
            }],

            'transfer_reference' => [$when('transfer')],
            'transfer_amount' => [$when('transfer'), 'nullable', 'numeric', 'min:0'],
            'transfer_bank' => [$when('transfer')],
            // Which of OUR accounts the transfer landed in.
            'transfer_to_bank_id' => [$when('transfer'), 'nullable', 'integer', \Illuminate\Validation\Rule::exists('banks', 'id')->where('kind', 'bank')],

            'momo_transactin_id' => ['nullable', 'string', 'max:100'], // optional: not every MoMo slip shows one
            'momo_amount' => [$when('momo'), 'nullable', 'numeric', 'min:0'],
            // Which company MoMo wallet the client paid into (credited straight away). Required once a wallet is set up.
            'momo_to_bank_id' => [
                Rule::requiredIf(fn () => in_array('momo', (array) $this->input('mode', []), true)
                    && \App\Models\Bank::where('kind', 'momo')->operating()->exists()),
                'nullable', 'integer', Rule::exists('banks', 'id')->where('kind', 'momo'),
            ],

            'other_payment_descri' => [$when('other payments')],
            'other_payment_amnt' => [$when('other payments'), 'nullable', 'numeric', 'min:0'],

            'cash_amount' => [$when('cash'), 'nullable', 'numeric', 'min:0'],
        ];
    }

    /** WHT / 7% VAT / other deductions on the single-invoice form. */
    protected function adjustmentRules(): array
    {
        $when = fn (string $switch) => Rule::requiredIf(fn () => $this->input($switch) === 'on');

        return [
            'wht_amount' => [$when('wth'), 'nullable', 'numeric', 'min:0'],
            'vat7_value' => [$when('vat'), 'nullable', 'numeric', 'min:0'],
            'dAmount' => [$when('deductions'), 'nullable', 'numeric', 'min:0'],
        ];
    }

    protected function paymentModeAttributes(): array
    {
        return [
            'cheque_to_bank_id' => 'bank the cheque is paid into',
            'transfer_to_bank_id' => 'bank the transfer was received into',
            'momo_to_bank_id' => 'MoMo wallet the client paid into',
            'transfer_bank' => "payer's bank (transfer)",
            'cheque_bank' => "payer's bank (cheque)",
            'cheque_date' => 'date on the cheque',
            'cheque_deposit_on' => 'deposit date',
        ];
    }

    /** Guards ticked under "Pay salary" on the receipt form. */
    protected function paysSalariesOnly(): bool
    {
        $in = (array) $this->input('pay_salary', []);

        return in_array($in['on'] ?? null, ['1', 'on'], true) && ! empty(array_filter((array) ($in['pick'] ?? [])));
    }
}
