{{--
    Shifts and overtime, month by month (App\Support\Attendance\GuardMonths::months). Clicking a
    month opens every day of it: both shifts, where he worked them, how they were recorded,
    double duties and the overtime on them (EmployeeController::workMonth).
    Needs $employee and $workMonths.
--}}
<style>
    .wm-table td, .wm-table th { vertical-align: middle; white-space: nowrap; font-size: .85rem; }
    .wm-table tbody tr { cursor: pointer; }
    .wm-table tbody tr:hover td { background: #f6f6ff; }
    .wm-chip { display: inline-block; border-radius: .6rem; padding: 0 .45rem; font-size: .72rem; font-weight: 600; white-space: nowrap; }
    .wm-red { background: #fdecec; color: #c62828; } .wm-amber { background: #fff4d6; color: #8a5a00; }
    .wm-green { background: #e9f7ee; color: #1b7a3a; } .wm-grey { background: #f1f2f4; color: #6b7280; }
    .wm-blue { background: #e0f2fe; color: #0e7490; } .wm-violet { background: #efeffd; color: #5f5fb3; }
    dialog.wm-panel { margin: 0 0 0 auto; height: 100vh; max-height: 100vh; width: min(620px, 100vw); border: 0; padding: 0; box-shadow: -.4rem 0 1.2rem rgba(0,0,0,.12); }
    dialog.wm-panel::backdrop { background: rgba(34, 48, 62, .35); }
    .wm-panel .wm-head { display: flex; justify-content: space-between; align-items: start; gap: 1rem; padding: 1rem 1.25rem .75rem; border-bottom: 1px solid #eceef1; position: sticky; top: 0; background: #fff; z-index: 2; }
    .wm-panel .wm-body { padding: 1rem 1.25rem 1.5rem; font-size: .85rem; }
    .wm-panel h6 { font-size: .8rem; text-transform: uppercase; letter-spacing: .03em; color: #8592a3; margin: 1.2rem 0 .4rem; }
    .wm-days td { vertical-align: top; font-size: .8rem; }
    .wm-days td.d { white-space: nowrap; font-weight: 600; width: 4.2rem; }
    .wm-days tr.we td.d { color: #696cff; }
    .wm-cell .where { color: #566a7f; } .wm-cell .how { color: #a1acb8; font-size: .72rem; }
    .wm-cell .wm-chip { margin: .1rem .15rem 0 0; }
</style>

<div class="card mt-4" id="workMonths">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-end gap-2 pb-2">
        <div>
            <h6 class="mb-0"><i class="bx bx-calendar-check me-1"></i> Shifts and overtime</h6>
            <div class="small text-muted">Everything on the attendance sheet and every overtime entry, month by month. Click a month to see each day.</div>
        </div>
    </div>
    @if($workMonths->isEmpty())
        <div class="card-body text-muted small">No shifts or overtime recorded for {{ $employee->name }} yet.</div>
    @else
        <div class="table-responsive">
            <table class="table table-sm mb-0 wm-table">
                <thead class="table-light">
                    <tr><th>Month</th><th class="text-end">Shifts</th><th>Double duty</th><th>Not worked</th><th>Overtime</th><th class="text-end">Clients</th><th></th></tr>
                </thead>
                <tbody>
                @foreach($workMonths as $w)
                    <tr data-wm-url="{{ route('employees.workMonth', ['employee' => $employee->id, 'month' => $w['month']]) }}">
                        <td class="fw-semibold">{{ $w['label'] }}</td>
                        <td class="text-end"><strong>{{ $w['day'] + $w['night'] }}</strong> <span class="text-muted small">{{ $w['day'] }} D · {{ $w['night'] }} N</span></td>
                        <td>
                            @if($w['double'])
                                <span class="wm-chip wm-amber">{{ $w['double'] }} double</span>
                                @if($w['double_missing'])<span class="wm-chip wm-red" title="Worked, but no overtime entry pays them">{{ $w['double_missing'] }} not on overtime</span>@endif
                            @else <span class="text-muted">—</span> @endif
                        </td>
                        <td>
                            @if($w['absent'])<span class="wm-chip wm-red">{{ $w['absent'] }} absent</span>@endif
                            @if($w['off'])<span class="wm-chip wm-grey">{{ $w['off'] }} off</span>@endif
                            @if($w['sick'])<span class="wm-chip wm-violet">{{ $w['sick'] }} sick / pass</span>@endif
                            @if($w['pending'])<span class="wm-chip wm-amber" title="Sign-ins waiting for operations review">{{ $w['pending'] }} to review</span>@endif
                            @if(! $w['absent'] && ! $w['off'] && ! $w['sick'] && ! $w['pending'])<span class="text-muted">—</span>@endif
                        </td>
                        <td>
                            @if($w['ot_approved'] || $w['ot_review'] || $w['ot_rejected'])
                                @if($w['ot_approved'])<span>{{ $w['ot_approved'] }} · GH₵ {{ number_format($w['ot_amount'], 2) }}</span>@endif
                                @if($w['ot_review'])<span class="wm-chip wm-amber">{{ $w['ot_review'] }} in review</span>@endif
                                @if($w['ot_rejected'])<span class="wm-chip wm-grey">{{ $w['ot_rejected'] }} rejected</span>@endif
                            @else <span class="text-muted">—</span> @endif
                        </td>
                        <td class="text-end">{{ $w['clients'] ?: '—' }}</td>
                        <td class="text-end"><button type="button" class="btn btn-sm btn-link p-0" aria-label="See each day of {{ $w['label'] }}">Each day <i class="bx bx-chevron-right"></i></button></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

<dialog class="wm-panel" id="wmPanel" aria-labelledby="wm-title">
    <div class="wm-head">
        <div><div class="fw-semibold fs-6" id="wm-title">{{ $employee->name }}</div><div class="small text-muted" data-wm="month"></div></div>
        <button type="button" class="btn-close" aria-label="Close" data-wm-close></button>
    </div>
    <div class="wm-body" data-wm="body"></div>
</dialog>

<script>
(function () {
    var dlg = document.getElementById('wmPanel');
    if (!dlg || !dlg.showModal) { return; }
    var body = dlg.querySelector('[data-wm=body]');
    function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
    var look = { present: 'wm-green', absent: 'wm-red', off: 'wm-grey', sick: 'wm-violet', pass: 'wm-violet', terminated: 'wm-grey', pending: 'wm-amber' };
    var otLook = { approved: 'wm-green', review: 'wm-amber', rejected: 'wm-grey' };

    function cell(c) {
        if (!c) { return '<span class="text-muted">—</span>'; }
        var h = '<div class="wm-cell"><span class="wm-chip ' + (look[c.status] || 'wm-grey') + '">' + esc(c.label) + '</span>';
        if (c.client) { h += ' <span class="where">' + (c.away ? '<i class="bx bx-transfer-alt" title="Not his own client"></i> ' : '') + esc(c.client) + '</span>'; }
        if (c.how) { h += '<div class="how">' + esc(c.how) + '</div>'; }
        if (c.double) { h += '<span class="wm-chip wm-amber">Double duty</span>'; }
        if (c.overtime) { h += '<span class="wm-chip ' + otLook[c.overtime.state] + '">OT ' + esc(c.overtime.state_label.toLowerCase()) + ' · GH₵ ' + esc(c.overtime.amount) + '</span>'; }
        else if (c.double) { h += '<span class="wm-chip wm-red">No overtime entry</span>'; }
        return h + '</div>';
    }

    function render(d) {
        dlg.querySelector('[data-wm=month]').textContent = d.month + (d.own ? ' · posted at ' + d.own : '');
        var s = d.summary || {}, h = '';
        h += '<div class="d-flex flex-wrap gap-2 mb-1">'
          + '<span class="wm-chip wm-green">' + ((s.day || 0) + (s.night || 0)) + ' shifts · ' + (s.day || 0) + ' day · ' + (s.night || 0) + ' night</span>'
          + (s.double ? '<span class="wm-chip wm-amber">' + s.double + ' double</span>' : '')
          + (s.double_missing ? '<span class="wm-chip wm-red">' + s.double_missing + ' not on overtime</span>' : '')
          + (s.absent ? '<span class="wm-chip wm-red">' + s.absent + ' absent</span>' : '')
          + (s.off ? '<span class="wm-chip wm-grey">' + s.off + ' off</span>' : '')
          + (s.ot_approved ? '<span class="wm-chip wm-blue">' + s.ot_approved + ' overtime approved · GH₵ ' + Number(s.ot_amount).toFixed(2) + '</span>' : '')
          + '</div>';
        if (s.double_missing) {
            h += '<a class="btn btn-sm btn-warning mt-2" href="' + esc(d.missing_url) + '"><i class="bx bx-plus"></i> Review double duties with no overtime</a>';
        }

        h += '<h6>Each day</h6>';
        if (!d.days.length) { h += '<p class="text-muted">Nothing recorded this month.</p>'; }
        else {
            h += '<table class="table table-sm wm-days mb-0"><thead><tr><th>Date</th><th>Day shift</th><th>Night shift</th></tr></thead><tbody>';
            d.days.forEach(function (x) { h += '<tr class="' + (x.weekend ? 'we' : '') + '"><td class="d">' + esc(x.date) + '</td><td>' + cell(x.day) + '</td><td>' + cell(x.night) + '</td></tr>'; });
            h += '</tbody></table>';
        }

        if (d.clients.length) {
            h += '<h6>Clients worked</h6><table class="table table-sm mb-0"><thead><tr><th>Client</th><th class="text-end">Day</th><th class="text-end">Night</th><th></th></tr></thead><tbody>';
            d.clients.forEach(function (c) { h += '<tr><td>' + esc(c.name) + '</td><td class="text-end">' + c.day + '</td><td class="text-end">' + c.night + '</td><td class="text-end"><a href="' + esc(c.url) + '">Sheet</a></td></tr>'; });
            h += '</tbody></table>';
        }

        h += '<h6>Overtime entries</h6>';
        if (!d.overtime.length) { h += '<p class="text-muted mb-0">No overtime this month.</p>'; }
        else {
            h += '<div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Date</th><th>Shift</th><th>Client</th><th>Type</th><th>Covering</th><th class="text-end">GH₵</th><th>Status</th></tr></thead><tbody>';
            d.overtime.forEach(function (o) {
                h += '<tr><td><a href="' + esc(o.url) + '">' + esc(o.date) + '</a></td><td>' + esc(o.shift) + '</td><td>' + esc(o.client) + '</td><td>' + esc(o.type) + '</td><td>' + esc(o['for']) + '</td>'
                  + '<td class="text-end">' + esc(o.amount) + '</td><td><span class="wm-chip ' + otLook[o.state] + '">' + esc(o.state_label) + '</span> <span class="text-muted small">' + esc(o.pay) + '</span></td></tr>';
            });
            h += '</tbody></table></div>';
        }
        body.innerHTML = h;
    }

    document.addEventListener('click', function (e) {
        if (e.target.closest('[data-wm-close]') || e.target === dlg) { dlg.close(); return; }
        var row = e.target.closest('[data-wm-url]');
        if (!row) { return; }
        body.innerHTML = '<div class="text-muted">Loading…</div>';
        if (!dlg.open) { dlg.showModal(); }
        fetch(row.getAttribute('data-wm-url'), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
            .then(render)
            .catch(function () { body.innerHTML = '<div class="text-danger">Couldn’t load this month. Try again.</div>'; });
    });
})();
</script>
