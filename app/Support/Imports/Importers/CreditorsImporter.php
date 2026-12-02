<?php

namespace App\Support\Imports\Importers;

use App\Models\Creditor;
use App\Models\DataImport;
use App\Models\User;
use App\Services\Banking\CreditorBook;
use App\Support\Company;
use App\Support\Imports\HasControlTotal;
use App\Support\Imports\OpeningBalance;
use App\Support\Imports\Sheets\Column;
use App\Support\Imports\SpreadsheetImporter;

/**
 * Who the company owes at the cut-over date: directors, shareholders, lenders... with the
 * amount owed as each creditor's opening balance (same as Accounts › Creditors › Add).
 */
class CreditorsImporter extends SpreadsheetImporter implements HasControlTotal, OpeningBalance
{
    public function type(): string
    {
        return 'creditors';
    }

    public function noun(): array
    {
        return ['creditor', 'creditors'];
    }

    public function label(): string
    {
        return 'Creditors';
    }

    public function description(): string
    {
        return 'Directors, shareholders and lenders the company owes, with what is owed at the cut-over date.';
    }

    public function maxRows(): int
    {
        return 200;
    }

    public function existingCount(): int
    {
        return Creditor::count();
    }

    public function columns(): array
    {
        return [
            new Column('name', 'Creditor name', true, 'text', 28, 'A unique name, e.g. "Mr K. Mensah (Director)" or "GCB loan 2025".', 'GCB working-capital loan'),
            new Column('kind', 'Kind', true, 'list:CreditorKinds', 22, implode(', ', Creditor::KINDS) . '.', 'Lender (bank / institution)'),
            new Column('opening_balance', 'Owed at cut-over (GH₵)', false, 'money', 16, 'What the company owes them at the cut-over date. Blank = 0.', '88,300.00'),
            new Column('opening_date', 'Balance date', false, 'date', 13, 'Blank = the cut-over date in Company settings.', '31/12/2026'),
            new Column('phone', 'Phone', false, 'text', 15, '', ''),
            new Column('email', 'Email', false, 'text', 24, '', ''),
            new Column('notes', 'Notes', false, 'text', 30, 'Terms, interest, anything to remember.', ''),
        ];
    }

    protected function uniqueKeys(): array
    {
        return ['name'];
    }

    protected function lists(User $user): array
    {
        return ['CreditorKinds' => array_values(Creditor::KINDS)];
    }

    protected function rules(): array
    {
        return [
            ['-  Creditor names must not already exist in ISSOBS or repeat in this file.', null],
            ['-  On the upload page, type the total owed from your records: the preview shows whether the file adds up to it.', null],
        ];
    }

    public function controlLabel(): string
    {
        return 'Total owed';
    }

    public function amountOf(array $result): float
    {
        return (float) ($result['data']['opening_balance'] ?? 0);
    }

    protected function checkRows(array $rows, User $user): array
    {
        $existing = Creditor::pluck('name')->mapWithKeys(fn ($n) => [self::key($n) => true])->all();
        $kinds = [];
        foreach (Creditor::KINDS as $key => $label) {
            $kinds[self::key($label)] = $key;
            $kinds[self::key($key)] = $key;
        }
        $cutover = Company::get('cutover_date') ?: now()->toDateString();
        $seen = [];
        $results = [];

        foreach ($rows as $row => $v) {
            $e = [];
            $k = self::key($v['name']);
            if ($v['name'] === null) {
                $e[] = 'Creditor name is required.';
            } elseif (mb_strlen($v['name']) > 150) {
                $e[] = 'Creditor name is longer than 150 characters.';
            } elseif (isset($existing[$k])) {
                $e[] = "Creditor \"{$v['name']}\" already exists in ISSOBS.";
            } elseif (isset($seen[$k])) {
                $e[] = "Creditor \"{$v['name']}\" is also on row {$seen[$k]}.";
            }
            if ($v['name'] !== null) {
                $seen[$k] ??= $row;
            }

            $kind = $kinds[self::key($v['kind'])] ?? null;
            if ($v['kind'] === null) {
                $e[] = 'Kind is required.';
            } elseif ($kind === null) {
                $e[] = "Kind \"{$v['kind']}\" is not one of: " . implode(', ', Creditor::KINDS) . '.';
            }

            $amount = self::money($v['opening_balance']);
            if ($amount === false) {
                $e[] = "Owed \"{$v['opening_balance']}\" is not an amount.";
                $amount = 0.0;
            } elseif ($amount !== null && $amount < 0) {
                $e[] = 'Owed is what the company owes them: 0 or more.';
            }
            $date = self::date($v['opening_date']);
            if ($date === false) {
                $e[] = "Balance date \"{$v['opening_date']}\" is not a date.";
            } elseif (is_string($date) && $date > now()->toDateString()) {
                $e[] = 'The balance date cannot be in the future.';
            }
            if ($v['email'] !== null && ! filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
                $e[] = "Email \"{$v['email']}\" is not a valid address.";
            }
            foreach (['phone' => 40, 'notes' => 500] as $key => $max) {
                if ($v[$key] !== null && mb_strlen($v[$key]) > $max) {
                    $e[] = "{$key} is too long.";
                }
            }

            $results[$row] = ['row' => $row, 'errors' => $e, 'warnings' => [], 'data' => [
                'name' => $v['name'], 'kind' => $kind, 'phone' => $v['phone'], 'email' => $v['email'], 'notes' => $v['notes'],
                'opening_balance' => (float) $amount, 'opening_date' => is_string($date) ? $date : min($cutover, now()->toDateString()),
            ]];
        }

        return $results;
    }

    public function save(array $result, User $user, DataImport $import): int
    {
        return app(CreditorBook::class)->create($result['data'])->id;
    }
}
