<?php

namespace App\Http\Controllers;

use App\Support\Access\Access;
use App\Support\Company;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Company setup › Settings: the company's name, address, contact details, logo and
 * document prefixes. Prints, statements, ID cards and document numbers read these
 * (App\Support\Company). A prefix is locked once a document carries it, so a number
 * already given to a client never changes. docs/company-setup.md
 */
class CompanySettingsController extends Controller
{
    /** Text settings: key => [label, max length]. */
    public const FIELDS = [
        'legal_name' => ['Registered name', 120],
        'short_name' => ['Short name (ID cards, posters)', 60],
        'tin' => ['TIN', 30],
        'address' => ['Address', 300],
        'phone' => ['Phone', 60],
        'email' => ['Email', 120],
        'invoice_email' => ['Invoices email', 120],
        'website' => ['Website', 120],
        'momo_number' => ['MoMo number (printed on invoices)', 30],
        'momo_name' => ['MoMo account name', 120],
    ];

    /** Prefix => the tables whose documents carry it. */
    private const PREFIX_TABLES = [
        'employee_prefix' => ['employees'],
        'invoice_prefix' => ['invoices', 'proformas'],
        'receipt_prefix' => ['receipts', 'receipt_voids'],
    ];

    public const LOGO_DIR = 'uploads/company';

    public function __construct()
    {
        $this->middleware('auth');
    }

    public function show()
    {
        $requireSetup = (bool) config('company.require_setup');
        $saved = Company::prefixesSaved();

        return view('company.settings', [
            'values' => Company::all(),
            'locks' => $this->locks(),
            'canEdit' => $this->canEdit(),
            'needsPrefixes' => $requireSetup && ! $saved,
            'fields' => self::FIELDS,
        ]);
    }

    public function update(Request $request)
    {
        abort_unless($this->canEdit(), 403, 'Only the Finance Manager can change company settings.');

        $rules = [];
        foreach (self::FIELDS as $key => [$label, $max]) {
            $rules[$key] = ['nullable', 'string', 'max:' . $max];
        }
        $rules['legal_name'] = ['required', 'string', 'max:120'];
        $rules['email'] = ['nullable', 'email', 'max:120'];
        $rules['invoice_email'] = ['nullable', 'email', 'max:120'];
        $rules['cutover_date'] = ['nullable', 'date'];
        $rules['logo'] = ['nullable', 'file', 'mimes:png,jpg,jpeg', 'max:1024'];
        $rules['remove_logo'] = ['nullable', 'boolean'];
        foreach (Company::PREFIX_KEYS as $key) {
            $rules[$key] = ['required', 'string', 'regex:' . Company::PREFIX_PATTERN];
        }
        $labels = ['employee_prefix' => 'employee prefix', 'invoice_prefix' => 'invoice prefix', 'receipt_prefix' => 'receipt prefix', 'legal_name' => 'registered name'];
        $data = $request->validate($rules, [
            'regex' => 'The :attribute must start with a letter and use only letters, digits, "-" or "/" (up to 10 characters).',
        ], $labels);

        $this->checkPrefixes($data);

        $values = [];
        foreach (array_keys(self::FIELDS) as $key) {
            $values[$key] = trim((string) ($data[$key] ?? ''));
        }
        // The cut-over date is what the opening balances are dated: it stays once the company is live.
        $values['cutover_date'] = \App\Support\GoLive::isLive() ? Company::get('cutover_date') : ($data['cutover_date'] ?? '');
        foreach (Company::PREFIX_KEYS as $key) {
            $values[$key] = trim($data[$key]);
        }
        $values['prefixes_saved'] = '1';

        if ($request->boolean('remove_logo')) {
            $values['logo'] = '';
        }
        if ($request->hasFile('logo')) {
            $file = $request->file('logo');
            $name = 'logo-' . now()->format('YmdHis') . '-' . Str::lower(Str::random(6)) . '.' . $file->guessExtension();
            $file->move(public_path(self::LOGO_DIR), $name);
            $values['logo'] = self::LOGO_DIR . '/' . $name;
        }

        DB::transaction(fn () => Company::save($values, Auth::id()));

        return redirect()->route('company.settings')->with('success', 'Company settings saved. Prints and document numbers now use them.');
    }

    /** Prefixes must differ from each other, and a locked prefix cannot change. */
    private function checkPrefixes(array $data): void
    {
        $errors = [];
        $locks = $this->locks();
        foreach (Company::PREFIX_KEYS as $key) {
            if ($locks[$key] !== null && $data[$key] !== Company::get($key)) {
                $errors[$key] = 'This prefix is already on ' . $locks[$key] . ', so it cannot change.';
            }
        }
        $seen = [];
        foreach (Company::PREFIX_KEYS as $key) {
            $lower = Str::lower(trim($data[$key]));
            if (isset($seen[$lower])) {
                $errors[$key] = 'Use a different prefix for each kind of document.';
            }
            $seen[$lower] = true;
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Prefix => why it is locked ("1,240 employees"), or null when it can still change.
     * Before the prefixes are first saved nothing is locked (nothing carries them yet on a
     * new install that requires setup).
     *
     * @return array<string, string|null>
     */
    private function locks(): array
    {
        $out = [];
        foreach (self::PREFIX_TABLES as $key => $tables) {
            $out[$key] = null;
            if (config('company.require_setup') && ! Company::prefixesSaved()) {
                continue;
            }
            foreach ($tables as $table) {
                if (! Schema::hasTable($table)) {
                    continue;
                }
                $count = DB::table($table)->count();
                if ($count > 0) {
                    $out[$key] = number_format($count) . ' ' . str_replace('_', ' ', Str::plural(Str::singular($table), $count));
                    break;
                }
            }
        }

        return $out;
    }

    private function canEdit(): bool
    {
        $user = Auth::user();

        return $user !== null && Access::for($user)->allows('setup.edit');
    }
}
