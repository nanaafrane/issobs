{{-- The four steps of an overtime entry: the quick-entry form of each shift, and the Edit modal.
     $p: id prefix (shift key or "edit"); $edit: the modal (it has its own Save button). --}}
<div class="ot-types mb-2">
    <span class="small fw-semibold me-1">Type:</span>
    @foreach(\App\Support\OvertimePay::TYPES as $tk => $tl)
        <input type="radio" class="btn-check" name="type" value="{{ $tk }}" id="type-{{ $p }}-{{ $tk }}" autocomplete="off" @checked($tk === 'replacement')>
        <label class="btn btn-sm btn-outline-dark py-0" for="type-{{ $p }}-{{ $tk }}">{{ $tl }}</label>
    @endforeach
    <span class="small text-muted ms-2 ot-type-help"></span>
</div>
<div class="ot-steps">
    <div class="ot-step">
        <label class="ot-step-label"><span class="ot-num">1</span> Client / post</label>
        <select class="form-select form-select-sm ot-select-client" name="client_id" data-placeholder="Choose the client"></select>
        <a href="#" class="ot-site-toggle small">Site not in the list?</a>
        <input type="text" class="form-control form-control-sm mt-1 d-none" name="client_site_note" placeholder="Type the site / post name">
    </div>

    <div class="ot-step">
        <label class="ot-step-label"><span class="ot-num">2</span> <span class="ot-absent-label">Who didn't show up?</span></label>
        <div class="small text-muted ot-noabsent d-none">Nobody absent.</div>
        <select class="form-select form-select-sm ot-select-absent" name="absent_employee_id" disabled></select>
        <input type="text" class="form-control form-control-sm mt-1 d-none" name="absent_employee_note" placeholder="Note, e.g. Shortage / new post">
        <select class="form-select form-select-sm mt-1 ot-reason" name="reason">
            <option value="">Reason...</option>
            <optgroup label="Guard named (goes on attendance)">
                @foreach(\App\Support\Attendance\ShiftReasons::guardReasons() as $r)<option value="{{ $r }}">{{ $r }}</option>@endforeach
            </optgroup>
            <optgroup label="Post vacant">
                @foreach(array_diff($reasons, \App\Support\Attendance\ShiftReasons::guardReasons()) as $r)<option value="{{ $r }}">{{ $r }}</option>@endforeach
            </optgroup>
        </select>
    </div>

    <div class="ot-step">
        <label class="ot-step-label"><span class="ot-num">3</span> <span class="ot-cover-label">Who fills the gap?</span></label>
        <select class="form-select form-select-sm ot-select-cover" name="ot_employee_id" required disabled></select>
        <div class="small text-muted mt-1">Only guards not already working this shift.</div>
        <div class="ot-move-note small mt-1 d-none" style="color:#0e7490"></div>
        @unless($edit)
        {{-- His own shift that day is not marked yet: ask now, so his own client's sheet isn't left open. --}}
        <div class="ot-own d-none">
            <div class="ot-own-text small"></div>
            <div class="ot-own-pick d-flex flex-wrap gap-1 mt-1">
                @foreach(['present' => 'Present', 'off' => 'Off Duty', 'absent' => 'Absent', 'sick' => 'Sick', 'pass' => 'Pass', 'later' => 'Mark later'] as $k => $label)
                    <input type="radio" class="btn-check" name="own_status" value="{{ $k }}" id="own-{{ $p }}-{{ $k }}" autocomplete="off" disabled>
                    <label class="btn btn-sm py-0 px-2 {{ $k === 'present' ? 'btn-outline-success' : ($k === 'absent' ? 'btn-outline-danger' : 'btn-outline-secondary') }}" for="own-{{ $p }}-{{ $k }}">{{ $label }}</label>
                @endforeach
            </div>
        </div>
        @endunless
    </div>

    <div class="ot-step ot-step-last">
        <label class="ot-step-label"><span class="ot-num">4</span> Officer, amount, pay</label>
        <select class="form-select form-select-sm ot-select-employee" name="officer_id" data-placeholder="Officer on duty"></select>
        <div class="d-flex gap-1 mt-1">
            <input type="number" step="0.01" min="0" class="form-control form-control-sm" name="amount" placeholder="Amount" value="{{ number_format($defaultAmount ?? 30, 2, '.', '') }}" required title="Default amount per shift (Overtime pay-outs)">
            <input type="text" class="form-control form-control-sm" name="phone_number" placeholder="Phone">
        </div>
        <select class="form-select form-select-sm mt-1 ot-pay-by" name="pay_by" required>
            <option value="">Pay by...</option>
            @foreach(\App\Support\OvertimePay::PAY_BY as $pk => $pl)<option value="{{ $pk }}">{{ $pl }}{{ $pk === 'salary' ? ' (month end)' : ' (cash / MoMo)' }}</option>@endforeach
        </select>
        <input type="text" class="form-control form-control-sm mt-1 d-none ot-pay-note" name="pay_note" placeholder="Why cash? (shortage is paid with salary)">
        @unless($edit)
        <button type="submit" class="btn btn-dark btn-sm mt-1 w-100 ot-submit"><i class="bx bx-plus"></i> Add overtime</button>
        @endunless
    </div>
</div>
