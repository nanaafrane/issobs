<?php

namespace App\Support\Imports\Importers;

use App\Models\Bank;
use App\Models\DataImport;
use App\Models\Field;
use App\Models\User;
use App\Support\Company;
use App\Support\Imports\HasControlTotal;
use App\Support\Imports\Sheets\Column;
use App\Support\Imports\SpreadsheetImporter;
use App\Support\Offices;

/**
 * Bank accounts, cash on hand and MoMo wallets with their balance at the cut-over date
 * (same rules as Accounts › Add). A bank account can name the offices that pay into it
 * (their "office bank"). The balances are checked against the total the user types.
 */
class BanksImporter extends SpreadsheetImporter implements \App\Support\Imports\OpeningBalance, HasControlTotal
{
    private const KIND_LABELS = ['Bank account' => 'bank', 'Cash on hand' => 'cash', 'MoMo wallet' => 'momo'];

    public function type(): string
    {
        return 'banks';
    }

    public function existingCount(): int
    {
        return Bank::count();
    }

    public function noun(): array
    {
        return ['account', 'accounts'];
    }

    public function label(): string
    {
        return 'Banks and cash accounts';
    }

    public function description(): string
    {
        return 'Bank accounts, cash on hand and MoMo wallets, each with its balance at the cut-over date.';
    }

    public function sheetName(): string
    {
        return 'Accounts';
    }

    public function maxRows(): int
    {
        return 200;
    }

    public function dependsOn(): array
    {
        return ['field_offices' => 'Cash and MoMo accounts belong to an office.'];
    }

    public function columns(): array
    {
        return [
            new Column('kind', 'Account type', true, 'list:AccountTypes', 16, 'Bank account, Cash on hand or MoMo wallet.', 'Bank account'),
            new Column('name', 'Account name', true, 'text', 30, 'A unique name people will recognise, e.g. "GCB Ring Road - Operations".', 'GCB Ring Road - Operations'),
            new Column('branch', 'Bank branch', false, 'text', 20, 'Required for a bank account.', 'Ring Road Central'),
            new Column('acc_number', 'Account or wallet number', false, 'text', 22, 'Required for a bank account or MoMo wallet. Kept as text: leading zeros stay.', '1441000123456'),
            new Column('custodian', 'Who holds the cash', false, 'text', 22, 'Required for cash on hand: the person responsible.', ''),
            new Column('office', 'Office', false, 'list:Offices', 22, 'For cash on hand and MoMo wallets: the office they belong to.', ''),
            new Column('offices_banking', 'Offices that bank here', false, 'text', 30,
                'For a bank account: the offices that deposit into it, separated by commas. Sets each office\'s bank.', 'Accra Head Office, Tema'),
            new Column('opening_balance', 'Balance at cut-over (GH₵)', false, 'money', 18,
                'The balance on the statement at the cut-over date. Blank = 0. A bank account can be overdrawn (negative).', '125,000.00'),
            new Column('opening_date', 'Balance date', false, 'date', 14, 'The statement date of that balance. Blank = the cut-over date in Company settings.', '31/12/2026'),
        ];
    }

    protected function uniqueKeys(): array
    {
        return ['name'];
    }

    protected function lists(User $user): array
    {
        return [
            'AccountTypes' => array_keys(self::KIND_LABELS),
            'Offices' => Field::orderBy('name')->pluck('name')->all(),
        ];
    }

    protected function rules(): array
    {
        return [
            ['-  Account names must not already exist in ISSOBS or repeat in this file.', null],
            ['-  Bank account: branch and account number required. MoMo wallet: wallet number required. Cash on hand: who holds it required.', null],
            ['-  Only a bank account can have a negative balance. Balance dates cannot be in the future.', null],
            ['-  On the upload page, type the total of all balances from your records: the preview shows whether the file adds up to it.', null],
        ];
    }

    public function controlLabel(): string
    {
        return 'Total of the balances';
    }

    public function amountOf(array $result): float
    {
        return (float) ($result['amount'] ?? 0);
    }

    public function previewKeys(): array
    {
        return ['kind', 'name', 'acc_number', 'office', 'opening_balance', 'opening_date'];
    }

    protected function checkRows(array $rows, User $user): array
    {
        $names = Bank::pluck('name')->mapWithKeys(fn ($n) => [self::key($n) => true])->all();
        $offices = Field::pluck('name', 'id')->all();
        $officeBanks = Field::with('bank:id,name')->get()->mapWithKeys(fn ($f) => [$f->id => $f->bank?->name])->all();
        $cutover = Company::get('cutover_date') ?: now()->toDateString();
        $kindLabels = array_change_key_case(self::KIND_LABELS);
        $seen = [];
        $claimed = [];   // office id => row that sets its bank
        $results = [];

        foreach ($rows as $row => $v) {
            $e = [];
            $w = [];
            $kind = $kindLabels[mb_strtolower((string) $v['kind'])] ?? (in_array(mb_strtolower((string) $v['kind']), ['bank', 'cash', 'momo'], true) ? mb_strtolower($v['kind']) : null);
            if ($v['kind'] === null) {
                $e[] = 'Account type is required.';
            } elseif ($kind === null) {
                $e[] = "Account type \"{$v['kind']}\" is not one of: Bank account, Cash on hand, MoMo wallet.";
            }

            $name = $v['name'];
            $k = self::key($name);
            if ($name === null) {
                $e[] = 'Account name is required.';
            } elseif (mb_strlen($name) > 120) {
                $e[] = 'Account name is longer than 120 characters.';
            } elseif (isset($names[$k])) {
                $e[] = "An account named \"$name\" already exists in ISSOBS.";
            } elseif (isset($seen[$k])) {
                $e[] = "Account \"$name\" is also on row {$seen[$k]}.";
            }
            if ($name !== null) {
                $seen[$k] ??= $row;
            }

            if ($kind === 'bank' && $v['branch'] === null) {
                $e[] = 'Bank branch is required for a bank account.';
            }
            if (in_array($kind, ['bank', 'momo'], true) && $v['acc_number'] === null) {
                $e[] = ($kind === 'momo' ? 'Wallet' : 'Account') . ' number is required.';
            }
            if ($kind === 'cash' && $v['custodian'] === null) {
                $e[] = 'Who holds the cash is required for cash on hand.';
            }
            foreach (['branch' => 120, 'acc_number' => 60, 'custodian' => 120] as $key => $max) {
                if ($v[$key] !== null && mb_strlen($v[$key]) > $max) {
                    $e[] = "{$key} is longer than $max characters.";
                }
            }

            $officeId = null;
            if ($v['office'] !== null) {
                [$officeId, $suggestion] = self::lookup($v['office'], $offices);
                if ($officeId === null) {
                    $e[] = self::notFound('Office', $v['office'], $suggestion);
                } elseif ($kind === 'bank') {
                    $w[] = 'A bank account is not tied to one office; the Office column is ignored. Use "Offices that bank here".';
                    $officeId = null;
                }
            }

            $banking = [];
            if ($v['offices_banking'] !== null) {
                if ($kind !== 'bank') {
                    $e[] = '"Offices that bank here" is only for a bank account.';
                } else {
                    foreach (array_filter(array_map('trim', explode(',', $v['offices_banking']))) as $officeName) {
                        [$id, $suggestion] = self::lookup($officeName, $offices);
                        if ($id === null) {
                            $e[] = self::notFound('Office', $officeName, $suggestion);
                        } elseif (isset($claimed[$id])) {
                            $e[] = "{$offices[$id]} already banks with the account on row {$claimed[$id]}.";
                        } else {
                            $claimed[$id] = $row;
                            $banking[] = $id;
                            if ($officeBanks[$id] ?? null) {
                                $w[] = "{$offices[$id]} banks with {$officeBanks[$id]} now; it will change to this account.";
                            }
                        }
                    }
                }
            }

            $amount = self::money($v['opening_balance']);
            if ($amount === false) {
                $e[] = "Balance \"{$v['opening_balance']}\" is not an amount.";
                $amount = 0.0;
            }
            $amount ??= 0.0;
            if ($amount < 0 && $kind !== 'bank') {
                $e[] = 'Only a bank account can have a negative balance.';
            }

            $date = self::date($v['opening_date']);
            if ($date === false) {
                $e[] = "Balance date \"{$v['opening_date']}\" is not a date.";
            } elseif ($date !== null && $date > now()->toDateString()) {
                $e[] = 'The balance date cannot be in the future.';
            }

            $results[$row] = [
                'row' => $row, 'errors' => $e, 'warnings' => $w, 'amount' => $amount,
                'data' => [
                    'kind' => $kind, 'name' => $name, 'branch' => $v['branch'], 'acc_number' => $v['acc_number'],
                    'custodian' => $v['custodian'], 'field_id' => $officeId, 'opening_balance' => $amount,
                    'opening_date' => $date ?: min($cutover, now()->toDateString()),
                ],
                'banking' => $banking,
            ];
        }

        return $results;
    }

    public function save(array $result, User $user, DataImport $import): int
    {
        $d = $result['data'];
        $bank = Bank::create([
            'kind' => $d['kind'],
            'name' => trim($d['name']),
            'acc_number' => $d['acc_number'] ?? '',     // NOT NULL columns; cash has none
            'branch' => $d['branch'] ?? '',
            'custodian' => $d['custodian'],
            'field_id' => $d['kind'] === 'bank' ? null : $d['field_id'],
            'opening_balance' => $d['opening_balance'],
            'total' => $d['opening_balance'],
            'opening_date' => $d['opening_date'],
            'user_id' => $user->id,
        ]);
        if ($result['banking']) {
            Field::whereIn('id', $result['banking'])->update(['bank_id' => $bank->id]);
            Offices::flush();
        }

        return $bank->id;
    }
}
