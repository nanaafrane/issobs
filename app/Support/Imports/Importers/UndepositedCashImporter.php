<?php

namespace App\Support\Imports\Importers;

use App\Models\Collection;
use App\Models\DataImport;
use App\Models\Field;
use App\Models\User;
use App\Support\Company;
use App\Support\Imports\HasControlTotal;
use App\Support\Imports\OpeningBalance;
use App\Support\Imports\Sheets\Column;
use App\Support\Imports\SpreadsheetImporter;
use Carbon\Carbon;

/**
 * Cash and MoMo collected in the old system but not yet banked at the cut-over date. Each
 * row waits on Bank Deposit (as a collection with no receipt, origin = opening) and is
 * taken to the bank on a deposit slip like any other money: only then does it reach a bank.
 */
class UndepositedCashImporter extends SpreadsheetImporter implements HasControlTotal, OpeningBalance
{
    public function type(): string
    {
        return 'undeposited_cash';
    }

    public function noun(): array
    {
        return ['amount waiting', 'amounts waiting'];
    }

    public function label(): string
    {
        return 'Cash waiting to be banked';
    }

    public function description(): string
    {
        return 'Cash and MoMo collected before the cut-over date but not yet deposited, by office.';
    }

    public function sheetName(): string
    {
        return 'Waiting to be banked';
    }

    public function maxRows(): int
    {
        return 500;
    }

    public function existingCount(): int
    {
        return Collection::where('origin', 'opening')->count();
    }

    public function dependsOn(): array
    {
        return ['field_offices' => 'The money is held by an office.', 'banks' => 'It is deposited into a bank account.'];
    }

    public function columns(): array
    {
        return [
            new Column('office', 'Office', true, 'list:Offices', 22, 'The office holding the money.', 'Tema'),
            new Column('cash', 'Cash (GH₵)', false, 'money', 14, 'Cash in hand, not yet banked.', '3,200.00'),
            new Column('momo', 'MoMo (GH₵)', false, 'money', 14, 'MoMo received, not yet withdrawn and banked.', '450.00'),
            new Column('date', 'Collected on', false, 'date', 13, 'When it was collected (shows how long it has waited). Blank = the cut-over date.', '28/12/2026'),
            new Column('note', 'What it is', false, 'text', 40, 'Shown on Bank Deposit, e.g. the old receipt numbers.', 'Receipts R-2201 to R-2230'),
        ];
    }

    protected function lists(User $user): array
    {
        return ['Offices' => Field::orderBy('name')->pluck('name')->all()];
    }

    protected function rules(): array
    {
        return [
            ['-  Each row needs cash, MoMo or both. Several rows per office are fine (e.g. one per batch of old receipts).', null],
            ['-  The money is not in any bank yet: it waits on Accounts › Bank Deposit until it is deposited on a slip.', null],
        ];
    }

    public function controlLabel(): string
    {
        return 'Total waiting';
    }

    public function amountOf(array $result): float
    {
        return round((float) ($result['data']['cash_amount'] ?? 0) + (float) ($result['data']['momo_amount'] ?? 0), 2);
    }

    protected function checkRows(array $rows, User $user): array
    {
        $offices = Field::pluck('name', 'id')->all();
        $cutover = Company::get('cutover_date') ?: now()->toDateString();
        $results = [];

        foreach ($rows as $row => $v) {
            $e = [];
            [$fieldId, $suggestion] = self::lookup($v['office'], $offices);
            if ($v['office'] === null) {
                $e[] = 'Office is required.';
            } elseif ($fieldId === null) {
                $e[] = self::notFound('Office', $v['office'], $suggestion);
            }

            $amounts = [];
            foreach (['cash' => 'Cash', 'momo' => 'MoMo'] as $key => $label) {
                $amount = self::money($v[$key]);
                if ($amount === false) {
                    $e[] = "$label \"{$v[$key]}\" is not an amount.";
                    $amount = null;
                } elseif ($amount !== null && $amount < 0) {
                    $e[] = "$label cannot be negative.";
                }
                $amounts[$key] = (float) $amount;
            }
            if ($amounts['cash'] + $amounts['momo'] <= 0 && ! $e) {
                $e[] = 'Enter the cash, the MoMo or both.';
            }

            $date = self::date($v['date']);
            if ($date === false) {
                $e[] = "Collected on \"{$v['date']}\" is not a date.";
            } elseif (is_string($date) && $date > now()->toDateString()) {
                $e[] = 'Collected on cannot be in the future.';
            }
            if ($v['note'] !== null && mb_strlen($v['note']) > 255) {
                $e[] = 'What it is is longer than 255 characters.';
            }

            $results[$row] = ['row' => $row, 'errors' => $e, 'warnings' => [], 'data' => [
                'field_id' => $fieldId, 'cash_amount' => $amounts['cash'], 'momo_amount' => $amounts['momo'],
                'date' => is_string($date) ? $date : min($cutover, now()->toDateString()), 'note' => $v['note'],
            ]];
        }

        return $results;
    }

    public function save(array $result, User $user, DataImport $import): int
    {
        $d = $result['data'];
        $c = new Collection();
        $c->forceFill([
            'user_id' => $user->id,
            'receipt_id' => null,
            'field_id' => $d['field_id'],
            'cash_amount' => $d['cash_amount'],
            'momo_amount' => $d['momo_amount'],
            'cheque_amount' => 0,
            'transfer_amount' => 0,
            'total_amount' => round($d['cash_amount'] + $d['momo_amount'], 2),
            'origin' => 'opening',
            'note' => $d['note'] ? mb_substr('Brought from the old system: ' . $d['note'], 0, 255) : 'Brought from the old system',
            'import_id' => $import->id,
            // Dated when it was collected, so Bank Deposit shows how long it has been waiting.
            'created_at' => Carbon::parse($d['date'])->setTime(12, 0),
            'updated_at' => now(),
        ]);
        $c->timestamps = false;
        $c->save();

        return $c->id;
    }
}
