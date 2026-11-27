{{-- $b = ['level' => none|view|full|custom, 'approves' => bool] --}}
@php
    $style = ['none' => 'bg-label-secondary', 'reports' => 'bg-label-primary', 'view' => 'bg-label-info', 'full' => 'bg-label-success', 'custom' => 'bg-label-warning'][$b['level']];
    $text = ['none' => '·', 'reports' => 'Reports', 'view' => 'View', 'full' => 'Full', 'custom' => 'Custom'][$b['level']];
@endphp
<span class="badge {{ $style }}" title="{{ ['none' => 'No access', 'reports' => 'Reports only', 'view' => 'View & print', 'full' => 'Full', 'custom' => 'Some actions'][$b['level']] }}{{ $b['approves'] ? ' + approves' : '' }}">{{ $text }}@if($b['approves']) <i class="bx bx-check-double" title="Approves"></i>@endif</span>
