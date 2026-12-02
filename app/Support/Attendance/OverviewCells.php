<?php

namespace App\Support\Attendance;

use App\Models\Client;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Blade;

/**
 * One client's row on the attendance overview, as the server-side DataTable wants it:
 * a cell of HTML per column (keys match the columns[] in attendance.index), plus the
 * row class that colours its left edge by today's marking.
 */
class OverviewCells
{
    public static function row(Client $c, array $r, array $st, array $mk, CarbonInterface $month, int $pending): array
    {
        $e = fn ($v) => e((string) $v);
        $url = route('attendance.show', ['client' => $c->id, 'month' => $month->format('Y-m')]);
        $sub = trim(implode(' · ', array_filter([$c->branch, $c->field->name ?? null])));
        $p = $r['posted_by_shift'];

        return [
            'DT_RowClass' => 'mk-row mk-' . $mk['today']['state'],
            'client' => '<a href="' . $e($url) . '" class="fw-semibold">' . $e($c->business_name ?: $c->name) . '</a>'
                . ($sub !== '' ? '<div class="small text-muted">' . $e($sub) . '</div>' : ''),
            'today' => self::today($mk['today']),
            'week' => self::week($mk['week'], $mk['date']),
            'staffing' => Blade::render('<x-staffing-chip :s="$s" :client="$client" />', ['s' => $st, 'client' => $c])
                . ($st['double_pay']['missing'] ? '<div class="small text-danger mt-1">' . $st['double_pay']['missing']
                    . ' double ' . ($st['double_pay']['missing'] === 1 ? 'duty' : 'duties') . ' with no overtime</div>' : ''),
            'field' => '<span class="small">' . $e($c->field->name ?? '') . '</span>',
            'plan' => $r['plan'] ? '<span class="small">' . $e($r['plan']->patternLabel()) . '</span>' : '<span class="badge bg-label-secondary">Not set</span>',
            'required' => $r['plan'] ? $r['required_day'] . ' / ' . $r['required_night'] : '',
            'posted' => $p['day'] . ' / ' . $p['night'] . ' / ' . $p['rotate']
                . ($p['unset'] ? ' <span class="badge bg-label-warning ms-1" title="Guards posted here with no shift set">+' . $p['unset'] . ' no shift</span>' : ''),
            'shortage' => $r['plan'] ? '<span class="' . ($r['shortage'] ? 'text-danger fw-semibold' : 'text-success') . '">' . ($r['shortage'] ?: 'Nil') . '</span>' : '',
            'worked' => (string) $r['worked'],
            'absent' => $r['absent'] ? (string) $r['absent'] : '',
            'uncovered' => ($st['has_plan'] ? '<span class="' . ($st['totals']['vacant_guard_shifts'] ? 'text-warning fw-semibold' : 'text-success') . '">'
                    . $st['totals']['vacant_guard_shifts'] . '</span>' : '')
                . ($pending ? ' <span class="badge bg-warning ms-1" title="Sign-ins waiting for review">' . $pending . ' ?</span>' : ''),
            'qr' => ($r['has_qr'] ? '<i class="bx bx-qr text-success" title="QR poster issued"></i>' : '<span class="text-muted small">none</span>')
                . ($r['has_site'] ? '' : ' <i class="bx bx-map text-muted" title="Site location not set, distance not checked"></i>'),
        ];
    }

    /** "Day 3/3 · Night 1/3": only the shifts with guards posted. */
    public static function today(array $day): string
    {
        if ($day['posted'] === 0) {
            return '<span class="text-muted small">No guards posted</span>';
        }
        $parts = [];
        foreach (['day' => 'Day', 'night' => 'Night', 'any' => 'Rot.'] as $k => $label) {
            $g = $day[$k];
            if (! $g['posted']) {
                continue;
            }
            $cls = $g['marked'] === 0 ? 'mk-n-none' : ($g['marked'] < $g['posted'] ? 'mk-n-part' : 'mk-n-done');
            $title = $k === 'any' ? 'Rotating guards or no shift set: either shift counts' : $label . ' guards';
            $parts[] = '<span class="mk-n" title="' . e($title) . '">' . $label . ' <b class="' . $cls . '">' . $g['marked'] . '/' . $g['posted'] . '</b></span>';
        }
        $html = implode('<span class="mk-sep">·</span>', $parts);
        if ($day['pending']) {
            $html .= ' <span class="badge bg-label-info ms-1" title="Marked by a scan that is waiting for review">' . $day['pending'] . ' to review</span>';
        }

        return $html;
    }

    /** Seven squares, Monday to Sunday; the day being checked is outlined. */
    public static function week(array $week, string $selected): string
    {
        $labels = [
            MarkingWeek::DONE => 'all marked', MarkingWeek::REVIEW => 'all marked, some awaiting review',
            MarkingWeek::PART => 'partly marked', MarkingWeek::NONE => 'nothing marked',
            MarkingWeek::EMPTY => 'no guards posted', MarkingWeek::FUTURE => 'not yet due',
        ];
        $html = '<div class="mk-week" aria-label="This week, Monday to Sunday">';
        foreach ($week as $d) {
            $date = Carbon::parse($d['date']);
            $count = in_array($d['state'], [MarkingWeek::FUTURE, MarkingWeek::EMPTY], true) ? '' : ' (' . $d['marked'] . ' of ' . $d['posted'] . ')';
            $html .= '<span class="mk-sq mk-' . $d['state'] . ($d['date'] === $selected ? ' mk-sel' : '') . '" title="'
                . e($date->format('D j M') . ': ' . $labels[$d['state']] . $count) . '">'
                . '<small>' . $date->format('D')[0] . '</small></span>';
        }

        return $html . '</div>';
    }
}
