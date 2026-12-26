<?php

namespace App\Http\Controllers;

use App\Support\BankSalaryFile;
use App\Support\PayList;
use App\Support\PaymentRuns;
use App\Support\SalaryFunding;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Salary payments > Pay list: the guards saved to a payment, confirmed and approved by a
 * Finance Manager or Director with one button (Confirm for saved, Approve for confirmed).
 */
class PayListController extends Controller
{
    // Columns of the table: 0 tick, 1 #, then these (listed(), data() and the page's headings).
    private const GUARD = 2, ROLE = 3, OFFICE = 4, CLIENT = 5, CATEGORY = 6, PAID_BY = 7, SHIFT = 8, NET = 9, STATUS = 10, BY = 11;

    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware(function ($request, $next) {
            abort_unless(PayList::canSave(Auth::user()), 403, 'Only Accounts can open the pay list.');

            return $next($request);
        });
    }

    private function run(int $run): object
    {
        return DB::table('payment_runs')->find($run) ?? abort(404);
    }

    public function show(int $run)
    {
        $run = $this->run($run);
        $rows = PayList::rows($run);
        $paidRows = PayList::paidRows($run);
        $funded = SalaryFunding::isFunded($run);

        return view('salaries.pay_list', [
            'run' => $run,
            'label' => PaymentRuns::label($run),
            'rows' => $rows,
            'paidRows' => $paidRows,
            'groups' => $this->groups($rows->concat($paidRows)),
            'removed' => PayList::removedToday($run),
            'funded' => $funded ? SalaryFunding::funded($run) : 0.0,
            'paid' => SalaryFunding::paid($run),
            'left' => $funded ? SalaryFunding::left($run) : 0.0,
            'isFunded' => $funded,
            'canDecide' => PayList::canDecide(Auth::user()),
            // Closed with guards still listed: the open payment(s) they can move to.
            'targets' => $run->status !== 'open' ? PayList::moveTargets($run) : [],
        ]);
    }

    /**
     * The pay list table, a page at a time (DataTables server-side): ticks are kept on the page
     * across pages and searches. Filters: status (saved / confirmed / paid), office, client, and group
     * (bank-{id} for one bank's staff, momo-{field id} for one office's MoMo staff).
     */
    public function data(Request $request, int $run)
    {
        $run = $this->run($run);
        $list = $this->listed($request, $run);
        $money = fn ($v) => number_format((float) $v, 2);

        return \App\Support\ServerTable::respond($request, $list, function ($row, $number) use ($money) {
            $r = $row['row'];
            $s = $r->salary;
            $si = $row['shift'];

            return [
                $r->status === 'paid' ? '<i class="bx bx-check-circle text-success" title="Paid"></i>' : '<input type="checkbox" class="form-check-input pl-pick" value="' . $r->id . '" data-net="' . $r->net . '" data-status="' . e($r->status) . '" data-channel="' . $row['group']['channel'] . '">'
                    . ($r->changed !== null ? '<span class="d-none pl-flag-mark"></span>' : ''),
                '<span class="text-muted">' . $number . '</span>',
                '<strong>' . e($s?->employee?->name) . '</strong> <span class="text-muted small">' . e(employee_no($s?->employee_id)) . '</span>'
                    . ($r->changed !== null ? '<div class="small text-warning-emphasis"><i class="bx bx-error"></i> Changed ' . $money($r->changed) . ' → ' . $money($r->net) . ': confirm again</div>' : '')
                    . ($r->not_pending ? '<div class="small text-danger">Now ' . e($r->not_pending) . ($r->status === 'paid' ? ', though paid here' : ': will be skipped') . '</div>' : ''),
                e($s?->roleName() ?: '–'),
                e($s?->field?->name),
                e($s?->client?->business_name ?: $s?->client?->name),
                '<span class="text-nowrap">' . e($row['text'][self::CATEGORY] ?: '–') . '</span>',
                '<span class="pl-ch pl-ch-' . $row['group']['channel'] . '">' . e($row['group']['label']) . '</span>',
                \App\Support\SalaryShifts::badge($si['shift'] ?? null, $si['snapshot'] ?? true, $si['now'] ?? null),
                '<span class="fw-semibold">' . $money($r->net) . '</span>' . ($r->status === 'paid' ? '' : \App\Support\SalaryBalance::note($s)),
                '<span class="pl-st ' . e($r->status) . '">' . e(ucfirst($r->status)) . '</span>'
                    . (($r->top_up ?? false) ? '<div class="small text-muted">top-up</div>' : (($r->difference ?? false) ? '<div class="small text-muted">with a difference</div>' : '')),
                '<span class="small text-muted">' . e($r->by) . '<br>' . ($r->at ? e(\Carbon\Carbon::parse($r->at)->format('d M H:i')) : '') . '</span>',
            ];
        });
    }

    /** The list as Excel, as filtered on the page: who was paid (and who waits), with totals. */
    public function export(Request $request, int $run)
    {
        $run = $this->run($run);
        $request->merge(['search' => ['value' => (string) $request->input('q', '')], 'columns' => []]);
        $rows = \App\Support\ServerTable::filter($request, $this->listed($request, $run));
        $label = PaymentRuns::label($run);
        if ($request->input('file') === 'bank') {
            return $this->bankFile($request, $run, $rows);
        }
        $names = ['paid' => 'Paid', 'confirmed' => 'Confirmed', 'saved' => 'Saved'];
        $sum = fn ($list) => round($list->sum(fn ($x) => $x['row']->net), 2);
        $line = fn ($text, $list) => [$text, $list->count() . ' on the list', '', '', '', '', '', '', '', '', '', $sum($list), '', ''];
        $by = collect($names)->map(fn ($n, $k) => $rows->filter(fn ($x) => $x['row']->status === $k))->filter->isNotEmpty();
        $filters = array_filter(array_map(fn ($k) => trim((string) $request->input($k, '')), ['status', 'office', 'client']));
        if ($rows->isNotEmpty() && $request->filled('group')) {
            $filters[] = $rows->first()['group']['label'];
        }
        $sheet = new \App\Exports\Sheets\TableSheet('Pay list', ['Pay list, ' . $label, ($filters ? implode(', ', $filters) : 'Everyone') . ' · downloaded ' . now()->format('d M Y H:i')],
            ['#', 'Staff ID', 'Name', 'Role', 'Office', 'Client', 'Category', 'Bank / MoMo', 'Shift', 'For', 'Status', 'Amount', 'By', 'When'],
            $rows->values()->map(fn ($x, $i) => [$i + 1, employee_no($x['row']->salary?->employee_id), $x['row']->salary?->employee?->name, $x['text'][self::ROLE], $x['text'][self::OFFICE], $x['text'][self::CLIENT], $x['text'][self::CATEGORY], $x['text'][self::PAID_BY], $x['text'][self::SHIFT],
                ($x['row']->top_up ?? false) ? 'Top-up' : 'Salary', $names[$x['row']->status], $x['row']->net, $x['row']->by, $x['row']->at ? \Carbon\Carbon::parse($x['row']->at)->format('d M Y H:i') : ''])->all(),
            $line('Total', $rows), [1 => \App\Exports\Sheets\TableSheet::INT, 12 => \App\Exports\Sheets\TableSheet::MONEY], [1 => 7, 2 => 13, 3 => 30, 4 => 20, 5 => 16, 6 => 28, 7 => 13, 8 => 22, 9 => 14, 10 => 10, 11 => 12, 12 => 16, 13 => 22, 14 => 18],
            $by->count() > 1 ? $by->map(fn ($list, $k) => $line($names[$k], $list))->values()->all() : []);

        return \Maatwebsite\Excel\Facades\Excel::download(new \App\Exports\SingleSheetExport($sheet), \Illuminate\Support\Str::slug('pay list ' . $label) . '.xlsx');
    }

    /**
     * The salary file of the bank that is clicked (group = bank-{id}), for the guards listed: what this
     * payment pays each, top-ups included. Guards approval will skip (no longer pending) are left out.
     */
    private function bankFile(Request $request, object $run, \Illuminate\Support\Collection $rows)
    {
        $group = trim((string) $request->input('group', ''));
        $lines = BankSalaryFile::lines($rows->pluck('row')
            ->filter(fn ($r) => $r->salary && ($r->status === 'paid' || ! $r->not_pending) && $r->net >= 0.005)
            ->map(fn ($r) => ['salary' => (int) $r->salary->id, 'amount' => $r->net, 'topup' => (bool) ($r->top_up ?? false)]));
        $words = array_filter(array_map(fn ($k) => trim((string) $request->input($k, '')), ['status', 'office', 'client']));
        $q = trim((string) $request->input('q', ''));

        return BankSalaryFile::download(str_starts_with($group, 'bank-') ? BankSalaryFile::bankId($group) : null, $run->salary_month, $lines,
            implode(' · ', [PaymentRuns::label($run), ...$words, ...($q !== '' ? ['search "' . $q . '"'] : [])]));
    }

    /** The rows of the table for these filters: saved, confirmed, then who was paid. */
    private function listed(Request $request, object $run): \Illuminate\Support\Collection
    {
        $status = trim((string) $request->input('status', ''));
        $rows = ($status === 'paid' ? collect() : PayList::rows($run))->concat(in_array($status, ['', 'paid'], true) ? PayList::paidRows($run) : []);
        $banks = $this->bankNames($rows);
        $categories = \App\Support\CategoryPayroll::latestCategorySub(PaymentRuns::month($run->salary_month))->pluck('name', 'client_id');
        $shiftInfo = \App\Support\SalaryShifts::forSalaries($rows->pluck('salary')->filter());
        $f = fn ($k) => trim((string) $request->input($k, ''));

        return $rows->filter(function ($r) use ($f, $banks) {
            $s = $r->salary;
            $client = $s?->client?->business_name ?: $s?->client?->name;

            return ($f('status') === '' || $r->status === $f('status'))
                && ($f('office') === '' || $s?->field?->name === $f('office'))
                && ($f('client') === '' || $client === $f('client'))
                && ($f('group') === '' || $this->groupOf($r, $banks)['key'] === $f('group'));
        })->values()->map(function ($r) use ($banks, $shiftInfo, $categories) {
            $s = $r->salary;
            $si = $shiftInfo[$s?->id] ?? [];
            $g = $this->groupOf($r, $banks);

            return [
                'id' => $r->status === 'paid' ? $r->id : (int) $r->id,
                'text' => [
                    self::GUARD => trim(($s?->employee?->name ?? '') . ' ' . employee_no($s?->employee_id) . ' ' . $s?->employee_id . ' ' . $s?->id),
                    self::ROLE => (string) $s?->roleName(),
                    self::OFFICE => (string) $s?->field?->name,
                    self::CLIENT => (string) ($s?->client?->business_name ?: $s?->client?->name),
                    self::CATEGORY => (string) ($categories[$s?->client_id] ?? ''),
                    self::PAID_BY => $g['label'],
                    self::SHIFT => \App\Support\ServerTable::text(\App\Support\SalaryShifts::badge($si['shift'] ?? null, $si['snapshot'] ?? true, $si['now'] ?? null)),
                    self::NET => number_format($r->net, 2),
                    self::STATUS => $r->status . (($r->top_up ?? false) ? ' top-up' : ''),
                    self::BY => trim($r->by . ' ' . ($r->at ? \Carbon\Carbon::parse($r->at)->format('d M H:i') : '')),
                ],
                'order' => [self::GUARD => (string) $s?->employee?->name, self::NET => $r->net, self::BY => $r->at ? strtotime($r->at) : 0],
                'meta' => ['net' => $r->net, 'status' => $r->status, 'channel' => $g['channel'], 'tick' => $r->status !== 'paid'],
                'row' => $r, 'shift' => $si, 'group' => $g,
            ];
        });
    }

    /** [bank_id => name] for the Bank salaries on the list. */
    private function bankNames($rows): array
    {
        $ids = $rows->map(fn ($r) => $r->salary?->bank_id)->filter()->unique()->values()->all();

        return $ids ? \App\Models\Bank::whereIn('id', $ids)->pluck('name', 'id')->all() : [];
    }

    /** Where a guard on the list is paid: one bank (Bank staff), or MoMo in his field office. */
    private function groupOf(object $r, array $banks): array
    {
        $s = $r->salary;
        if ($s && SalaryFunding::channelOf($s) === 'bank') {
            $name = $banks[$s->bank_id] ?? 'Bank not set';

            return ['channel' => 'bank', 'key' => 'bank-' . (int) $s->bank_id, 'name' => $name, 'label' => $name];
        }
        $office = $s?->field?->name ?: 'No office';

        return ['channel' => 'momo', 'key' => 'momo-' . (int) $s?->field_id, 'name' => $office, 'label' => 'MoMo · ' . $office];
    }

    /**
     * Saved, confirmed and paid, grouped like the payment cards: Bank staff by bank, MoMo staff by
     * field office. [channel => [key => [name, staff, amount, saved_n, saved, confirmed_n, confirmed, paid_n, paid]]]
     */
    private function groups($rows): array
    {
        $banks = $this->bankNames($rows);
        $out = ['bank' => [], 'momo' => []];
        foreach ($rows as $r) {
            $g = $this->groupOf($r, $banks);
            $x = $out[$g['channel']][$g['key']] ?? ['key' => $g['key'], 'name' => $g['name'], 'staff' => 0, 'amount' => 0.0,
                'saved_n' => 0, 'saved' => 0.0, 'confirmed_n' => 0, 'confirmed' => 0.0, 'paid_n' => 0, 'paid' => 0.0];
            $x['staff']++;
            $x['amount'] += $r->net;
            $x[$r->status . '_n']++;
            $x[$r->status] += $r->net;
            $out[$g['channel']][$g['key']] = $x;
        }

        return array_map(fn ($list) => collect($list)->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all(), $out);
    }

    public function act(Request $request, int $run)
    {
        $run = $this->run($run);
        $request->merge(['ids' => \App\Support\ServerTable::ids($request->input('ids'))]);
        $data = $request->validate([
            'act' => ['required', 'in:confirm,approve,remove,add_back,move'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], ['ids.required' => 'Tick at least one guard.']);
        $ids = array_map('intval', $data['ids']);
        if (in_array($data['act'], ['confirm', 'approve'], true) && ! PayList::canDecide(Auth::user())) {
            abort(403, 'Only a Finance Manager or Director confirms and approves salaries.');
        }
        if ($run->status === 'open' && $data['act'] === 'move') {
            return back()->with('error', PaymentRuns::label($run) . ' is still open: add funds to it instead, or close it first.');
        }
        if ($run->status !== 'open' && ! in_array($data['act'], ['remove', 'move'], true)) {
            return back()->with('error', PaymentRuns::label($run) . ' is closed.');
        }

        switch ($data['act']) {
            case 'confirm':
                $n = PayList::confirm($run, $ids);
                $done = back();
                if ($noNet = PayList::withoutNet($ids)) {
                    $done->with($n ? 'warning' : 'error', 'Not confirmed: ' . implode(', ', $noNet) . ' (' . PayList::NO_NET . ').');
                }

                return $n || ! $noNet ? $done->with('success', $n . ' confirmed. Tick them (Confirmed) and press Approve to pay them.') : $done;
            case 'approve':
                $r = PayList::approve($run, $ids, $data['reason'] ?? null);
                if ($r['problem']) {
                    return back()->withInput()->with('error', $r['problem']);
                }
                $msg = $r['approved'] . ' approved and paid in ' . PaymentRuns::label($run) . ' (GH₵ ' . number_format($r['amount'], 2) . ').';
                if ($r['changed']) {
                    $msg .= ' Changed since confirmed, so back to Saved: ' . implode(', ', $r['changed']) . '.';
                }

                if ($noNet = PayList::withoutNet($ids)) {
                    $msg .= ' Not approved: ' . implode(', ', $noNet) . ' (' . PayList::NO_NET . ').';
                }

                return back()->with($r['approved'] ? 'success' : 'error', $msg);
            case 'move':
                $r = PayList::move($run, $ids, $data['reason'] ?? null);
                $left = array_merge($r['problems'], $r['skipped'] ? ['Skipped: ' . implode(', ', $r['skipped']) . '.'] : []);
                if (! $r['moved']) {
                    return back()->withInput()->with('error', $left ? implode(' ', $left) : 'Nothing moved: these guards are no longer on this list.');
                }
                // All in one payment: go there, to confirm them. Otherwise stay, to see who is left.
                $go = count($r['runs']) === 1 && ! $left ? redirect()->route('pay-list.show', array_key_first($r['runs'])) : back();
                $go->with('success', $r['moved'] . ' (GH₵ ' . number_format($r['amount'], 2) . ') moved to ' . implode('; ', $r['runs']) . ' as Saved: confirm them there.');

                return $left ? $go->with('error', implode(' ', $left)) : $go;
            case 'remove':
                $n = PayList::remove($run, $ids);

                return back()->with('success', $n . ' taken off the pay list: back to pending on the Bank / MoMo pages.');
            default:   // add_back
                $r = PayList::save($ids, $data['reason'] ?? null);
                if ($r['problems']) {
                    return back()->with('error', implode(' ', $r['problems']));
                }

                return back()->with($r['saved'] ? 'success' : 'error', $r['saved'] . ' added back to the pay list.'
                    . ($r['skipped'] ? ' Skipped: ' . implode(', ', $r['skipped']) . '.' : ''));
        }
    }
}
