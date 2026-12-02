<?php

namespace App\Support\Imports\Importers;

use App\Models\category;
use App\Models\Client;
use App\Models\DataImport;
use App\Models\Field;
use App\Models\User;
use App\Support\Attendance\ShiftPlans;
use App\Support\CategoryPayroll;
use App\Support\Company;
use App\Support\Imports\Sheets\Column;
use App\Support\Imports\SpreadsheetImporter;
use Carbon\Carbon;

/**
 * The company's existing clients (sites) when it moves to ISSOBS. Same fields and rules as
 * Clients › Add, plus the old system's client code. They are running contracts, so they
 * come in active and approved; the guards per shift become the client's staffing plan from
 * the start date, and the payroll category is set for the cut-over month.
 */
class ClientsImporter extends SpreadsheetImporter
{
    public function type(): string
    {
        return 'clients';
    }

    public function existingCount(): int
    {
        return Client::count();
    }

    public function noun(): array
    {
        return ['client', 'clients'];
    }

    public function label(): string
    {
        return 'Clients';
    }

    public function description(): string
    {
        return 'Every client site with its office, rate, guards per shift and contacts. Imported active.';
    }

    public function dependsOn(): array
    {
        return ['field_offices' => 'Each client belongs to an office.'];
    }

    public function columns(): array
    {
        return [
            new Column('code', 'Client code', false, 'text', 14,
                'The client\'s ID in your old system. Strongly recommended: the opening invoices and client credit imports find clients by it.', 'ECO-014'),
            new Column('business_name', 'Business name', true, 'text', 28, 'The client as it appears on invoices.', 'Ecobank Ghana'),
            new Column('branch', 'Branch / site', false, 'text', 20, 'The site, when the client has several.', 'Spintex'),
            new Column('name', 'Contact person', false, 'text', 22, 'Who you deal with at the client.', 'Ama Owusu'),
            new Column('field', 'Field office', true, 'list:Offices', 20, 'The office that serves this client.', 'Tema'),
            new Column('phone_number', 'Phone', true, 'text', 15, '10 digits, e.g. 0244123456 (+233 numbers are converted).', '0244123456'),
            new Column('phone_number1', 'Phone 2', false, 'text', 15, 'Another number, 10 digits.', ''),
            new Column('email', 'Email', false, 'text', 26, 'Where statements of account are sent.', 'accounts@client.com'),
            new Column('address', 'Address', false, 'text', 26, 'Postal or street address.', 'P.O. Box 1, Accra'),
            new Column('gps', 'GPS address', false, 'text', 16, 'Ghana Post GPS, e.g. GA-105-4850.', 'GT-012-3456'),
            new Column('rate', 'Rate (GH₵)', true, 'money', 14, 'The contract rate, as on the Add client form (at least 1,000).', '12,500.00'),
            new Column('day_guards', 'Day guards', true, 'number', 11, 'Guards needed on the day shift.', '2'),
            new Column('night_guards', 'Night guards', true, 'number', 11, 'Guards needed on the night shift.', '2'),
            new Column('start_date', 'Contract start date', true, 'date', 14, 'When the contract started. The guards per shift apply from that month.', '01/03/2024'),
            new Column('state_institution', 'State institution', false, 'yesno', 12, 'Yes for government bodies (7% VAT withholding). Blank = No.', 'No'),
            new Column('category', 'Payroll category', false, 'list:Categories', 14, 'Category A to D, set for the cut-over month. Blank = set later on Categories.', 'Category A'),
            new Column('auto_apply_credit', 'Use credit automatically', false, 'yesno', 14, 'Use the client\'s unused credit on new invoices automatically. Blank = Yes.', 'Yes'),
            new Column('scope_of_work', 'Scope of work', false, 'text', 30, 'What the contract covers.', ''),
        ];
    }

    protected function uniqueKeys(): array
    {
        return ['code'];
    }

    protected function lists(User $user): array
    {
        return [
            'Offices' => Field::orderBy('name')->pluck('name')->all(),
            'Categories' => CategoryPayroll::CATEGORIES,
        ];
    }

    protected function rules(): array
    {
        return [
            ['-  Client codes must not already exist in ISSOBS or repeat in this file.', null],
            ['-  The same business name and branch cannot be imported twice, or match a client already in ISSOBS.', null],
            ['-  Phone numbers must be 10 digits. Rate at least 1,000. Guards per shift are whole numbers.', null],
            ['-  Clients are imported active and approved: they are running contracts, not new sign-ups.', null],
        ];
    }

    public function previewKeys(): array
    {
        return ['code', 'business_name', 'branch', 'field', 'rate', 'day_guards', 'night_guards'];
    }

    protected function checkRows(array $rows, User $user): array
    {
        $offices = Field::pluck('name', 'id')->all();
        $codes = Client::whereNotNull('code')->pluck('code')->mapWithKeys(fn ($c) => [mb_strtolower($c) => true])->all();
        $sites = Client::get(['business_name', 'branch', 'name'])
            ->mapWithKeys(fn ($c) => [self::key(($c->business_name ?: $c->name) . ' ' . $c->branch) => true])->all();
        $categories = array_combine(array_map('mb_strtolower', CategoryPayroll::CATEGORIES), CategoryPayroll::CATEGORIES);
        $seenCodes = [];
        $seenSites = [];
        $results = [];

        foreach ($rows as $row => $v) {
            $e = [];
            $w = [];

            if ($v['code'] !== null) {
                $code = mb_strtolower($v['code']);
                if (mb_strlen($v['code']) > 40) {
                    $e[] = 'Client code is longer than 40 characters.';
                } elseif (isset($codes[$code])) {
                    $e[] = "Client code \"{$v['code']}\" already exists in ISSOBS.";
                } elseif (isset($seenCodes[$code])) {
                    $e[] = "Client code \"{$v['code']}\" is also on row {$seenCodes[$code]}.";
                }
                $seenCodes[$code] ??= $row;
            } else {
                $w[] = 'No client code: later imports will have to find this client by name.';
            }

            if ($v['business_name'] === null) {
                $e[] = 'Business name is required.';
            } else {
                $site = self::key($v['business_name'] . ' ' . $v['branch']);
                $label = $v['business_name'] . ($v['branch'] ? " ({$v['branch']})" : '');
                if (isset($sites[$site])) {
                    $e[] = "$label is already a client in ISSOBS.";
                } elseif (isset($seenSites[$site])) {
                    $e[] = "$label is also on row {$seenSites[$site]}.";
                }
                $seenSites[$site] ??= $row;
            }
            foreach (['business_name' => 255, 'branch' => 255, 'name' => 255, 'address' => 255, 'gps' => 255] as $key => $max) {
                if ($v[$key] !== null && mb_strlen($v[$key]) > $max) {
                    $e[] = "{$key} is too long.";
                }
            }

            [$fieldId, $suggestion] = self::lookup($v['field'], $offices);
            if ($v['field'] === null) {
                $e[] = 'Field office is required.';
            } elseif ($fieldId === null) {
                $e[] = self::notFound('Office', $v['field'], $suggestion);
            }

            $phone = self::phone($v['phone_number']);
            if ($v['phone_number'] === null) {
                $e[] = 'Phone is required.';
            } elseif ($phone === null) {
                $e[] = "Phone \"{$v['phone_number']}\" is not a 10-digit number.";
            }
            $phone2 = self::phone($v['phone_number1']);
            if ($v['phone_number1'] !== null && $phone2 === null) {
                $e[] = "Phone 2 \"{$v['phone_number1']}\" is not a 10-digit number.";
            }
            if ($v['email'] !== null && ! filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
                $e[] = "Email \"{$v['email']}\" is not a valid address.";
            }

            $rate = self::money($v['rate']);
            if ($v['rate'] === null) {
                $e[] = 'Rate is required.';
            } elseif ($rate === false) {
                $e[] = "Rate \"{$v['rate']}\" is not an amount.";
            } elseif ($rate < 1000) {
                $e[] = 'Rate must be at least 1,000.';
            }

            $guards = [];
            foreach (['day_guards' => 'Day guards', 'night_guards' => 'Night guards'] as $key => $label) {
                $n = self::whole($v[$key]);
                if ($v[$key] === null) {
                    $e[] = "$label is required (0 if none).";
                } elseif ($n === false || $n > 500) {
                    $e[] = "$label must be a whole number from 0 to 500.";
                }
                $guards[$key] = is_int($n) ? $n : 0;
            }
            if ($guards['day_guards'] + $guards['night_guards'] === 0 && ! $e) {
                $w[] = 'No guards on either shift.';
            }

            $start = self::date($v['start_date']);
            if ($v['start_date'] === null) {
                $e[] = 'Contract start date is required.';
            } elseif ($start === false) {
                $e[] = "Contract start date \"{$v['start_date']}\" is not a date.";
            }

            foreach (['state_institution' => 'State institution', 'auto_apply_credit' => 'Use credit automatically'] as $key => $label) {
                if (! self::isYesNo($v[$key])) {
                    $e[] = "$label must be Yes or No.";
                }
            }

            $category = null;
            if ($v['category'] !== null) {
                $category = $categories[mb_strtolower($v['category'])] ?? $categories['category ' . mb_strtolower($v['category'])] ?? null;
                if ($category === null) {
                    $e[] = "Payroll category \"{$v['category']}\" is not one of " . implode(', ', CategoryPayroll::CATEGORIES) . '.';
                }
            }

            $results[$row] = [
                'row' => $row, 'errors' => $e, 'warnings' => $w,
                'data' => [
                    'code' => $v['code'], 'business_name' => $v['business_name'], 'branch' => $v['branch'], 'name' => $v['name'],
                    'field_id' => $fieldId, 'phone_number' => $phone, 'phone_number1' => $phone2, 'email' => $v['email'],
                    'address' => $v['address'], 'gps' => $v['gps'], 'rate' => is_float($rate) ? $rate : null,
                    'start_date' => is_string($start) ? $start : null, 'scope_of_work' => $v['scope_of_work'],
                    'state_institution' => (bool) self::yesNo($v['state_institution']),
                    'auto_apply_credit' => self::yesNo($v['auto_apply_credit']) ?? true,
                ] + $guards,
                'category' => $category,
            ];
        }

        return $results;
    }

    public function save(array $result, User $user, DataImport $import): int
    {
        $d = $result['data'];

        $client = new Client();
        foreach (['code', 'business_name', 'branch', 'name', 'field_id', 'phone_number', 'phone_number1', 'email', 'address', 'gps', 'rate', 'start_date', 'scope_of_work', 'auto_apply_credit'] as $key) {
            $client->{$key} = $d[$key];
        }
        $client->state_institution = $d['state_institution'] ? 1 : 0;
        $client->guards = (string) ($d['day_guards'] + $d['night_guards']);
        // A running contract: active and approved at head office, as when the invoice officer adds a client.
        $client->status = 'active';
        $client->ho_status = 'approved';
        $client->user_id = $user->id;
        $client->user_id2 = $user->id;
        $client->save();

        ShiftPlans::save($client, ['day_guards' => $d['day_guards'], 'night_guards' => $d['night_guards']], $client->start_date ?? now(), $user->id);

        if ($result['category']) {
            $this->setCategory($client, $result['category'], $user);
        }

        return $client->id;
    }

    /** Same as Categories › assign for one client and the cut-over month (CategoryController::applyCategory). */
    private function setCategory(Client $client, string $name, User $user): void
    {
        $month = Carbon::parse(Company::get('cutover_date') ?: now())->startOfMonth()->toDateString();
        $row = new category();
        $row->client_id = $client->id;
        $row->name = $name;
        $row->category_month = $month;
        $row->user_id = $user->id;
        $row->save();

        $client->category_id = $row->id;
        $client->category_name = $name;
        $client->category_month = $month;
        $client->save();
    }

    /** 0244123456, 244123456, +233 24 412 3456 -> 0244123456; null when not 10 digits. */
    private static function phone(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $value);
        if (strlen($digits) === 12 && str_starts_with($digits, '233')) {
            $digits = '0' . substr($digits, 3);
        } elseif (strlen($digits) === 9) {
            $digits = '0' . $digits;
        }

        return preg_match('/^0\d{9}$/', $digits) ? $digits : null;
    }
}
