{{-- The month's salary reports: Salaries (salariesMonth), Salary budget and Salary payments. $navMonth: Carbon; $navActive: 'salaries' | 'budget' | 'payments' --}}
@php $navYm = $navMonth->format('Y-m'); @endphp
<ul class="nav nav-pills mb-3 flex-wrap gap-1" id="salaryMonthNav">
    <li class="nav-item">
        <a class="nav-link {{ $navActive === 'salaries' ? 'active' : '' }}" href="{{ route('salaries.salariesMonth', ['month' => $navYm]) }}">
            <i class="bx bx-transfer-alt me-1"></i> Salaries · {{ $navMonth->format('F Y') }}</a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ $navActive === 'budget' ? 'active' : '' }}" href="{{ route('salary-budget.index', ['month' => $navYm]) }}">
            <i class="bx bx-calculator me-1"></i> Salary budget · {{ $navMonth->format('F Y') }}</a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ $navActive === 'payments' ? 'active' : '' }}" href="{{ route('salary-payments.index', ['month' => $navYm]) }}">
            <i class="bx bx-list-check me-1"></i> Salary payments · {{ $navMonth->format('F Y') }}</a>
    </li>
</ul>
