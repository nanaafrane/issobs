{{--
    A client's staffing for a month, the same chip on every page (attendance, overtime, salaries,
    the client page). Clicking it opens the staffing panel (partials.staffing_panel, included once
    per page). $s is one App\Support\Attendance\StaffingMonth row.
--}}
@props(['s', 'client', 'compact' => false, 'prefix' => null])
@php
    $icons = ['staffed' => 'bx-check', 'relief' => 'bx-transfer-alt', 'double' => 'bx-revision', 'vacant' => 'bx-error', 'short' => 'bx-error', 'no_plan' => 'bx-minus', 'no_data' => 'bx-calendar-x'];
    $text = ($prefix ? $prefix . ' · ' : '') . ($compact ? \App\Support\Attendance\StaffingMonth::LABELS[$s['status']] : $s['label']);
@endphp
<button type="button" {{ $attributes->merge(['class' => 'staff-chip staff-' . $s['status']]) }}
        data-staffing-url="{{ route('attendance.staffing', ['client' => is_object($client) ? $client->id : $client, 'month' => $s['month']]) }}"
        title="{{ $s['label'] }} — click for the month, day by day">
    <i class="bx {{ $icons[$s['status']] ?? 'bx-info-circle' }}"></i>{{ $text }}
</button>
