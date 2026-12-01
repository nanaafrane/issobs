<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * The company this install belongs to: name, address, contact details, logo and the
 * prefixes its documents are numbered with (employee "FWSS 45", invoice "FWSSi12",
 * receipt "FWSSR7"). Saved on Company setup › Settings (table company_settings);
 * config/company.php gives the fallback for anything never saved.
 *
 * Read once per request. Use the helpers in app/helpers.php in code and views:
 * employee_no(), invoice_no(), receipt_no(), employee_id_from(), company().
 */
final class Company
{
    public const PREFIX_KEYS = ['employee_prefix', 'invoice_prefix', 'receipt_prefix'];

    /** Letters first, then letters, digits, "-" or "/"; up to 10 characters. */
    public const PREFIX_PATTERN = '/^[A-Za-z][A-Za-z0-9\/-]{0,9}$/';

    private static ?array $values = null;

    public static function get(string $key, ?string $default = null): string
    {
        $values = self::all();

        return (string) ($values[$key] ?? $default ?? '');
    }

    /** @return array<string, string> */
    public static function all(): array
    {
        if (self::$values !== null) {
            return self::$values;
        }

        $saved = [];
        try {
            $saved = DB::table('company_settings')->pluck('value', 'key')->all();
        } catch (QueryException) {
            // Table not migrated yet: use the defaults.
        }

        $values = (array) config('company.defaults', []);
        foreach ($saved as $key => $value) {
            if ($value !== null && $value !== '') {
                $values[$key] = (string) $value;
            }
        }

        return self::$values = array_map(fn ($v) => (string) $v, $values);
    }

    /** @param array<string, string|null> $values */
    public static function save(array $values, ?int $userId = null): void
    {
        $now = now();
        foreach ($values as $key => $value) {
            DB::table('company_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => $value, 'user_id' => $userId, 'updated_at' => $now, 'created_at' => $now],
            );
        }
        self::flush();
    }

    public static function flush(): void
    {
        self::$values = null;
    }

    /** Have the document prefixes been saved on the settings page? */
    public static function prefixesSaved(): bool
    {
        return self::get('prefixes_saved') === '1';
    }

    /** Can numbered documents be created? Always, unless this install must be set up first. */
    public static function ready(): bool
    {
        return ! config('company.require_setup') || self::prefixesSaved();
    }

    public static function employeePrefix(): string
    {
        return self::get('employee_prefix');
    }

    public static function invoicePrefix(): string
    {
        return self::get('invoice_prefix');
    }

    public static function receiptPrefix(): string
    {
        return self::get('receipt_prefix');
    }

    /** "FWSS 45" (the employee number is printed with a space). */
    public static function employeeNo(int|string|null $id): string
    {
        return trim(self::employeePrefix() . ' ' . $id);
    }

    public static function invoiceNo(int|string|null $id): string
    {
        return self::invoicePrefix() . $id;
    }

    public static function receiptNo(int|string|null $id): string
    {
        return self::receiptPrefix() . $id;
    }

    /**
     * "FWSS 45", "fwss45", "45" -> 45; anything else -> null.
     * $kind: employee | invoice | receipt.
     */
    public static function idFrom(?string $value, string $kind = 'employee'): ?int
    {
        if ($value === null) {
            return null;
        }
        $prefix = preg_quote(self::get($kind . '_prefix'), '/');
        $pattern = $prefix === '' ? '/^\s*#?\s*(\d+)\s*$/' : '/^\s*#?\s*(?:' . $prefix . '\s*)?(\d+)\s*$/i';
        if (! preg_match($pattern, $value, $m)) {
            return null;
        }

        return (int) $m[1];
    }

    /** Does the text look like a number of any of the company's documents ("45", "#45", "FWSSR45")? */
    public static function looksLikeAnyId(?string $value): bool
    {
        if ($value === null) {
            return false;
        }
        $prefixes = array_filter(array_map(fn ($k) => preg_quote(self::get($k), '/'), self::PREFIX_KEYS));
        $alt = $prefixes ? '(?:(?:' . implode('|', $prefixes) . ')\s*)?' : '';

        return (bool) preg_match('/^\s*#?\s*' . $alt . '\d+\s*$/i', $value);
    }

    /** Does the text look like an id of that kind ("45", "#45", "FWSS 45")? */
    public static function looksLikeId(?string $value, string $kind = 'employee'): bool
    {
        return self::idFrom($value, $kind) !== null;
    }

    /** The address as lines, for prints. */
    public static function addressLines(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', self::get('address')))));
    }

    /** The address on one line ("P.O.BOX AN 18529, GPS : GA-105-4850, BOUNDARY ROAD, ACCRA NORTH"). */
    public static function addressInline(): string
    {
        return implode(', ', array_map(fn ($l) => rtrim($l, " ,."), self::addressLines()));
    }

    /** The name for ID cards and posters: the short name, else the registered name. */
    public static function shortName(): string
    {
        return self::get('short_name') !== '' ? self::get('short_name') : self::get('legal_name');
    }

    /** Logo URL: the uploaded one, else the ISSOBS logo. */
    public static function logoUrl(): string
    {
        $logo = self::get('logo');

        return $logo !== '' ? asset($logo) : asset('img/icons/brands/issobs.png');
    }
}
