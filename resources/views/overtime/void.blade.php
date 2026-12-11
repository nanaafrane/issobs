<x-sales-dashboard>
    {{-- Void a Finance-approved entry on a page of its own (the Void link, when the pop-up can't open). --}}
    @section('side_nav')
        @if(!empty($hrLayout))
            @include('partials.side_nav')
        @else
            @include('partials.bank_side_nav')
        @endif
    @endsection

    @section('content')
    <div class="container-xxl flex-grow-1 container-p-y" style="max-width: 700px">
        <a class="small" href="{{ route('overtime.open', $ot->id) }}"><i class="bx bx-chevron-left"></i> Back to the daily page</a>
        <h4 class="mt-1 mb-3">Void overtime entry #{{ $ot->id }}</h4>
        @include('flash-messages')

        <form method="POST" action="{{ route('overtime.void', $ot->id) }}" class="card">
            @csrf
            <div class="card-body">
                <table class="table table-sm small mb-3">
                    <tr><th class="w-25">Date</th><td>{{ $ot->entry_date->format('D j M Y') }}, {{ ucfirst($ot->shift) }} shift</td></tr>
                    <tr><th>Client / site</th><td>{{ $ot->clientLabel() }}</td></tr>
                    <tr><th>Absent / post</th><td>{{ $ot->absentLabel() }} {{ $ot->reason ? '(' . $ot->reason . ')' : '' }}</td></tr>
                    <tr><th>O.T guard</th><td>{{ $ot->otEmployee?->name }}</td></tr>
                    <tr><th>Amount</th><td>GH&#x20B5; {{ number_format($ot->amount, 2) }}</td></tr>
                </table>
                <p class="small text-muted">Finance has approved this entry, so it can't be edited or deleted. Voiding keeps it on the daily page,
                    struck through: it no longer counts, is never paid, and the attendance sheet goes back to what it was before.</p>
                <label class="form-label">Reason</label>
                <input type="text" name="void_reason" class="form-control @error('void_reason') is-invalid @enderror" minlength="5" maxlength="255" required
                       value="{{ old('void_reason') }}" placeholder="e.g. entered twice, wrong guard">
                @error('void_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="card-footer d-flex justify-content-between">
                <a href="{{ route('overtime.open', $ot->id) }}" class="btn btn-outline-secondary">Cancel</a>
                <button class="btn btn-danger">Void entry</button>
            </div>
        </form>
    </div>
    @endsection
</x-sales-dashboard>
