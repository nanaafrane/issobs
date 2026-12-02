<?php

namespace App\Support;

use App\Models\Bank;
use App\Models\Collection;
use App\Models\Creditor;
use App\Models\Invoice;
use App\Models\Receipt;
use App\Models\User;
use App\Services\Receipts\ReceivablesAging;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Reconcile and go live: the company's opening position in ISSOBS is checked against the
 * old system's figures at the cut-over date, signed off by the Finance Manager and a
 * Director, and then locked (App\Support\Imports\OpeningBalance imports are refused).
 *
 * Everything is kept in company settings:
 *   control_<key>         the old system's figure, typed on the reconcile page
 *   signoff_finance       {"user_id", "name", "at", "hash"} - hash of the figures signed
 *   signoff_director      same
 *   golive_at / golive_by when the company went live, and who pressed it
 *
 * A sign-off is for the figures as they were: if anything changes afterwards (another
 * import, a typed figure), it no longer counts and must be given again.
 */
final class GoLive
{
    /** key => [label, where to look] */
    public const CONTROLS = [
        'receivables' => ['Receivables (open invoices)', 'From the old aged-debtors report'],
        'credit' => ['Client credit (advances)', 'Money clients paid ahead'],
        'accounts' => ['Bank, cash and MoMo accounts', 'Statement balances at the cut-over date'],
        'undeposited' => ['Cash and MoMo waiting to be banked', 'Collected but not deposited'],
        'creditors' => ['Creditors', 'What the company owes'],
    ];

    public const SIGNERS = [
        'finance' => 'Finance Manager',
        'director' => 'Director',
    ];

    public static function isLive(): bool
    {
        return Company::get('golive_at') !== '';
    }

    public static function liveSince(): ?Carbon
    {
        return self::isLive() ? Carbon::parse(Company::get('golive_at')) : null;
    }

    /** What ISSOBS holds for each control, at the cut-over date. */
    public static function issobsFigures(): array
    {
        return [
            'receivables' => round((float) Invoice::where('origin', Invoice::OPENING)->sum('total'), 2),
            'credit' => round((float) Receipt::where('origin', Receipt::OPENING)->sum('opening_amount'), 2),
            'accounts' => round((float) Bank::sum('opening_balance'), 2),
            'undeposited' => round((float) Collection::where('origin', 'opening')->selectRaw('COALESCE(SUM(COALESCE(cash_amount,0) + COALESCE(momo_amount,0)),0) as t')->value('t'), 2),
            'creditors' => round((float) Creditor::sum('opening_balance'), 2),
        ];
    }

    /**
     * @return array<string, array{key: string, label: string, hint: string, issobs: float, old: ?float, difference: ?float, status: string}>
     *   status: match | off | missing
     */
    public static function controls(): array
    {
        $out = [];
        foreach (self::issobsFigures() as $key => $issobs) {
            $typed = Company::get('control_' . $key);
            $old = $typed === '' ? null : round((float) $typed, 2);
            // Nothing in ISSOBS and nothing typed: nothing to bring over, so nothing to check.
            $status = $old === null ? (abs($issobs) < 0.005 ? 'match' : 'missing') : (abs($issobs - $old) < 0.005 ? 'match' : 'off');
            $out[$key] = [
                'key' => $key, 'label' => self::CONTROLS[$key][0], 'hint' => self::CONTROLS[$key][1],
                'issobs' => $issobs, 'old' => $old, 'difference' => $old === null ? null : round($issobs - $old, 2), 'status' => $status,
                'empty' => $old === null && abs($issobs) < 0.005,   // nothing on either side
            ];
        }

        return $out;
    }

    public static function allMatch(): bool
    {
        return collect(self::controls())->every(fn ($c) => $c['status'] === 'match');
    }

    /**
     * Receivables at the cut-over date by office and age band, as the old aged-debtors report
     * lays them out.
     *
     * @return array{bands: array<string, string>, rows: list<array>, totals: array<string, float>}
     */
    public static function receivablesByOffice(): array
    {
        $asOf = Carbon::parse(Company::get('cutover_date') ?: now())->endOfDay();
        $aging = app(ReceivablesAging::class)->build(null, $asOf);
        $bands = ReceivablesAging::BUCKETS;
        $rows = [];
        foreach ($aging['rows'] as $row) {
            $office = $row['field'] ?: 'No office';
            $rows[$office] ??= array_fill_keys(array_keys($bands), 0.0) + ['office' => $office, 'owed' => 0.0];
            foreach (array_merge(array_keys($bands), ['owed']) as $k) {
                $rows[$office][$k] = round($rows[$office][$k] + (float) $row[$k], 2);
            }
        }
        ksort($rows, SORT_NATURAL | SORT_FLAG_CASE);
        $totals = array_fill_keys(array_merge(array_keys($bands), ['owed']), 0.0);
        foreach ($rows as $r) {
            foreach ($totals as $k => $v) {
                $totals[$k] = round($v + $r[$k], 2);
            }
        }

        return ['bands' => $bands, 'rows' => array_values($rows), 'totals' => $totals, 'as_of' => $asOf];
    }

    /** The figures a sign-off vouches for. */
    public static function hash(): string
    {
        return sha1(json_encode(collect(self::controls())->map(fn ($c) => [$c['issobs'], $c['old']])->all()));
    }

    /** @return array<string, array{name: string, at: string, valid: bool}|null> */
    public static function signatures(): array
    {
        $hash = self::hash();
        $out = [];
        foreach (array_keys(self::SIGNERS) as $slot) {
            $s = json_decode(Company::get('signoff_' . $slot) ?: 'null', true);
            $out[$slot] = $s ? ['name' => $s['name'], 'at' => $s['at'], 'valid' => $s['hash'] === $hash] : null;
        }

        return $out;
    }

    /** Which sign-off this user can give, or null. */
    public static function slotFor(User $user): ?string
    {
        $role = mb_strtolower(trim((string) $user->role?->name));

        return match (true) {
            $role === 'finance manager' => 'finance',
            $role === 'director' => 'director',
            default => null,
        };
    }

    public static function sign(User $user): void
    {
        $slot = self::slotFor($user);
        if ($slot === null) {
            throw ValidationException::withMessages(['signoff' => 'Only the Finance Manager and a Director sign off the opening figures.']);
        }
        if (self::isLive()) {
            throw ValidationException::withMessages(['signoff' => 'The company is already live.']);
        }
        if (! self::allMatch()) {
            throw ValidationException::withMessages(['signoff' => 'Every figure must match the old system before it can be signed off.']);
        }
        Company::save(['signoff_' . $slot => json_encode([
            'user_id' => $user->id, 'name' => $user->name, 'at' => now()->toDateTimeString(), 'hash' => self::hash(),
        ])], $user->id);
    }

    /** Ready when every figure matches and both sign-offs are for these figures. */
    public static function ready(): bool
    {
        return ! self::isLive() && self::allMatch()
            && collect(self::signatures())->every(fn ($s) => $s !== null && $s['valid']);
    }

    public static function goLive(User $user): void
    {
        if (! self::ready()) {
            throw ValidationException::withMessages(['golive' => 'Every figure must match and both sign-offs must be given for these figures.']);
        }
        Company::save(['golive_at' => now()->toDateTimeString(), 'golive_by' => $user->name], $user->id);
    }

    /** What still stands between the company and going live, in plain words. */
    public static function waitingFor(): array
    {
        if (self::isLive()) {
            return [];
        }
        $out = [];
        foreach (self::controls() as $c) {
            if ($c['status'] === 'missing') {
                $out[] = 'the old system\'s figure for ' . mb_strtolower($c['label']);
            } elseif ($c['status'] === 'off') {
                $out[] = mb_strtolower($c['label']) . ' to match (GH₵' . number_format(abs($c['difference']), 2) . ' ' . ($c['difference'] < 0 ? 'short' : 'over') . ')';
            }
        }
        foreach (self::signatures() as $slot => $s) {
            if (! $s) {
                $out[] = self::SIGNERS[$slot] . ' sign-off';
            } elseif (! $s['valid']) {
                $out[] = self::SIGNERS[$slot] . ' to sign again (figures changed since ' . Carbon::parse($s['at'])->format('j M, H:i') . ')';
            }
        }

        return $out;
    }
}
