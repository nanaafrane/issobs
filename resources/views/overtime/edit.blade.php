<x-sales-dashboard>
    {{-- Edit one overtime entry on a page of its own. Opened by the Edit link when the pop-up on the
         daily page can't open. Plain lists and a normal form: works without any JavaScript. --}}
    @section('side_nav')
        @if(!empty($hrLayout))
            @include('partials.side_nav')
        @else
            @include('partials.bank_side_nav')
        @endif
    @endsection

    @section('content')
    @php
        $v = fn ($k, $d = null) => old($k, $d);
        $type = $v('type', $ot->type ?: 'other');
        $absent = (string) $v('absent_employee_id', $ot->absent_employee_id);
        $reviewed = $ot->status_2 !== null || $ot->status_3 !== null;
        $person = fn ($g) => $g->name . ($g->phone_number ? ' (' . $g->phone_number . ')' : '');
    @endphp
    <div class="container-xxl flex-grow-1 container-p-y" style="max-width: 900px">
        <a class="small" href="{{ route('overtime.open', $ot->id) }}"><i class="bx bx-chevron-left"></i> Back to the daily page</a>
        <h4 class="mt-1 mb-3">Edit overtime entry #{{ $ot->id }}</h4>
        @include('flash-messages')

        @if($errors->any())
            <div class="alert alert-danger small">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
        @endif
        @if($reviewed)
            <div class="alert alert-warning py-2 small">This entry has been reviewed. Saving a change sends it back to Branch Review.</div>
        @endif

        <form method="POST" action="{{ route('overtime.update', $ot->id) }}" class="card">
            @csrf @method('PUT')
            <input type="hidden" name="field_id" value="{{ $ot->field_id }}">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-sm-4"><label class="form-label">Date</label>
                        <input type="date" name="entry_date" class="form-control" value="{{ $v('entry_date', $ot->entry_date->format('Y-m-d')) }}" max="{{ now()->format('Y-m-d') }}" required></div>
                    <div class="col-sm-4"><label class="form-label">Shift</label>
                        <select name="shift" class="form-select" required>
                            @foreach(['day' => 'Day', 'night' => 'Night'] as $k => $l)<option value="{{ $k }}" @selected($v('shift', $ot->shift) === $k)>{{ $l }}</option>@endforeach
                        </select></div>
                    <div class="col-sm-4"><label class="form-label">Type</label>
                        <select name="type" class="form-select">
                            @foreach(\App\Support\OvertimePay::TYPES as $k => $l)<option value="{{ $k }}" @selected($type === $k)>{{ $l }}</option>@endforeach
                        </select>
                        <div class="form-text">Shortage and Off-day work name nobody absent.</div></div>

                    <div class="col-12"><hr class="my-1"></div>

                    <div class="col-sm-6"><label class="form-label">1. Client / post</label>
                        <select name="client_id" class="form-select">
                            <option value="">— not in the list (type the site below) —</option>
                            @foreach($clients as $c)<option value="{{ $c->id }}" @selected((string) $v('client_id', $ot->client_id) === (string) $c->id)>{{ $clientNames[$c->id] }}</option>@endforeach
                        </select>
                        <input type="text" name="client_site_note" class="form-control mt-1" placeholder="Site / post name, if not in the list" value="{{ $v('client_site_note', $ot->client_site_note) }}" maxlength="255"></div>

                    <div class="col-sm-6"><label class="form-label">2. Who didn't show up?</label>
                        <select name="absent_employee_id" class="form-select">
                            <option value="">Nobody (post vacant / shortage / off-day work)</option>
                            @foreach($guardsByClient as $where => $list)
                                <optgroup label="{{ $where }}">
                                    @foreach($list as $g)<option value="{{ $g->id }}" @selected($absent === (string) $g->id)>{{ $person($g) }}</option>@endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        <div class="row g-1 mt-1">
                            <div class="col-6"><select name="reason" class="form-select">
                                <option value="">Reason…</option>
                                @foreach($reasons as $r)<option value="{{ $r }}" @selected($v('reason', $ot->reason) === $r)>{{ $r }}</option>@endforeach
                            </select></div>
                            <div class="col-6"><input type="text" name="absent_employee_note" class="form-control" placeholder="Note if nobody, e.g. POST VACANT" value="{{ $v('absent_employee_note', $ot->absent_employee_note) }}" maxlength="255"></div>
                        </div></div>

                    <div class="col-sm-6"><label class="form-label">3. Who filled the gap?</label>
                        <select name="ot_employee_id" class="form-select" required>
                            <option value="">Choose the guard…</option>
                            @foreach($guardsByClient as $where => $list)
                                <optgroup label="{{ $where }}">
                                    @foreach($list as $g)<option value="{{ $g->id }}" @selected((string) $v('ot_employee_id', $ot->ot_employee_id) === (string) $g->id)>{{ $person($g) }}</option>@endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        <div class="form-text">An off-duty guard can cover himself: pick him in 2 with reason Off Duty, and here.</div></div>

                    <div class="col-sm-6"><label class="form-label">4. Officer on duty</label>
                        <select name="officer_id" class="form-select">
                            <option value="">—</option>
                            @foreach($officers as $g)<option value="{{ $g->id }}" @selected((string) $v('officer_id', $ot->officer_id) === (string) $g->id)>{{ $person($g) }}</option>@endforeach
                        </select></div>

                    <div class="col-sm-3"><label class="form-label">Amount (GH&#x20B5;)</label>
                        <input type="number" step="0.01" min="0" name="amount" class="form-control" value="{{ $v('amount', number_format((float) $ot->amount, 2, '.', '')) }}" required></div>
                    <div class="col-sm-3"><label class="form-label">Phone</label>
                        <input type="text" name="phone_number" class="form-control" value="{{ $v('phone_number', $ot->phone_number) }}" maxlength="50"></div>
                    <div class="col-sm-3"><label class="form-label">Pay by</label>
                        <select name="pay_by" class="form-select">
                            @foreach(\App\Support\OvertimePay::PAY_BY as $k => $l)<option value="{{ $k }}" @selected($v('pay_by', $ot->pay_by ?: 'cash') === $k)>{{ $l }}</option>@endforeach
                        </select></div>
                    <div class="col-sm-3"><label class="form-label">Why cash?</label>
                        <input type="text" name="pay_note" class="form-control" placeholder="Shortage paid in cash" value="{{ $v('pay_note', $ot->pay_note) }}" maxlength="255"></div>
                </div>
            </div>
            <div class="card-footer d-flex justify-content-between flex-wrap gap-2">
                <a href="{{ route('overtime.open', $ot->id) }}" class="btn btn-outline-secondary">Cancel</a>
                <button class="btn btn-dark"><i class="bx bx-save"></i> Save changes</button>
            </div>
        </form>

        <form method="POST" action="{{ route('overtime.destroy', $ot->id) }}" class="mt-3 text-end" onsubmit="return confirm('Delete overtime entry #{{ $ot->id }}?');">
            @csrf @method('DELETE')
            <button class="btn btn-sm btn-outline-danger"><i class="bx bx-trash"></i> Delete this entry</button>
        </form>
    </div>
    @endsection
</x-sales-dashboard>
