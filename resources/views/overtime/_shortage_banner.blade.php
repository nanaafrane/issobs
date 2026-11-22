{{-- Double duties on the attendance sheet with no overtime entry, this month (OvertimeShortageController). --}}
@if(($missingDoubles ?? 0) > 0)
    <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2 py-2 mb-4" role="status">
        <div><i class="bx bx-revision me-1"></i>
            <strong>{{ $missingDoubles }} double {{ $missingDoubles === 1 ? 'duty' : 'duties' }}</strong> in {{ \Carbon\Carbon::parse($missingMonth . '-01')->format('F') }}
            {{ $missingDoubles === 1 ? 'has' : 'have' }} no overtime entry. The guards worked them, so they should be paid.</div>
        <a href="{{ route('overtime.shortages', ['month' => $missingMonth]) }}" class="btn btn-sm btn-warning">Review and enter</a>
    </div>
@endif
