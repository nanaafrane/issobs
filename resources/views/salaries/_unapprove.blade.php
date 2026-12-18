{{--
    Unapprove ticked guards who are approved (their payment open or closed), with a note saying why (App\Support\SalaryUnapproval).
    Finance Manager only: nothing is printed for anyone else. Put it inside the page's
    salariesDeleteMultiple form. Needs $actionField (id of the hidden action_type input).
--}}
@if(\App\Support\SalaryUnapproval::allowed(Auth::user()))
<div class="d-inline-flex flex-wrap align-items-center gap-2 my-2">
    <input type="text" name="unapprove_note" id="unapproveNote" class="form-control form-control-sm" style="width:20rem"
           maxlength="{{ \App\Support\SalaryUnapproval::MAX_NOTE }}" placeholder="Note: why unapprove?" aria-label="Note: why unapprove?" value="{{ old('unapprove_note') }}">
    <button class="btn btn-primary" type="submit" data-action="unapprove" data-loading id="unapproveBtn"><i class="icon-base bx bx-recycle"></i> {{ __('UnApprove') }}</button>
</div>
<script>
(function () {
    var note = document.getElementById('unapproveNote'), btn = document.getElementById('unapproveBtn');
    // Enter in the note must not press the form's first button (Save to pay list).
    note.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); btn.click(); } });
    note.addEventListener('input', function () { note.setCustomValidity(''); });
    btn.addEventListener('click', function (e) {
        // From the kept ticks of a server-side table (every page), or the boxes on the page.
        var rows = window.SalaryTicks ? window.SalaryTicks.list()
            : Array.prototype.filter.call(document.querySelectorAll('.checkBoxes'), function (c) { return c.checked; }).map(function (c) { return c.dataset; });
        rows = rows.filter(function (r) { return r.status === 'approved'; });
        if (!rows.length) { e.preventDefault(); alert('Tick at least one approved guard. Search "approved" to list them.'); return; }
        if (note.value.trim().length < {{ \App\Support\SalaryUnapproval::MIN_NOTE }}) {
            e.preventDefault();
            note.setCustomValidity('Write a note saying why (at least {{ \App\Support\SalaryUnapproval::MIN_NOTE }} characters).');
            note.reportValidity();
            return;
        }
        if (!confirm('Unapprove ' + rows.length + ' approved guard(s), GH₵ ' + rows.reduce(function (t, r) { return t + parseFloat(r.net || 0); }, 0).toFixed(2) + '? They go back to pending and their money goes back on the account, even if the payment is closed.')) { e.preventDefault(); return; }
        document.getElementById(@json($actionField)).value = 'unapprove';
    });
})();
</script>
@endif
