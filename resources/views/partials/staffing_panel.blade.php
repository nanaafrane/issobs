{{--
    The staffing side panel and the chip styles. Include once on any page that shows
    <x-staffing-chip>: clicking a chip loads that client's month (AttendanceController::staffing)
    and explains it - plan, guards posted, each day and shift, double duties and their overtime.
--}}
@once
<style>
    .staff-chip { display: inline-flex; align-items: center; gap: .25rem; border: 0; border-radius: 999px; padding: .15rem .6rem; font-size: .75rem; font-weight: 600; line-height: 1.4; white-space: nowrap; cursor: pointer; }
    .staff-chip:hover { filter: brightness(.96); text-decoration: underline; }
    .staff-chip:focus-visible { outline: 2px solid #696cff; outline-offset: 1px; }
    .staff-staffed { background: #e9f7ee; color: #1b7a3a; }
    .staff-relief { background: #e0f2fe; color: #0e7490; }
    .staff-double { background: #fff4d6; color: #8a5a00; }
    .staff-vacant, .staff-short { background: #fdecec; color: #c62828; }
    .staff-no_plan, .staff-no_data { background: #f1f2f4; color: #6b7280; }

    .staff-filters { display: flex; flex-wrap: wrap; gap: .4rem; }
    .staff-filter { border: 1px solid #d9dee3; background: #fff; border-radius: 999px; padding: .2rem .7rem; font-size: .8rem; color: #566a7f; cursor: pointer; }
    .staff-filter .n { font-weight: 700; margin-left: .2rem; }
    .staff-filter.active { border-color: #696cff; color: #696cff; background: #f2f2ff; }
    .staff-filter[disabled] { opacity: .5; cursor: default; }

    dialog.staff-panel { margin: 0 0 0 auto; height: 100vh; max-height: 100vh; width: min(460px, 100vw); border: 0; padding: 0; box-shadow: -.4rem 0 1.2rem rgba(0,0,0,.12); }
    dialog.staff-panel::backdrop { background: rgba(34, 48, 62, .35); }
    .staff-panel .sp-head { display: flex; justify-content: space-between; align-items: start; gap: 1rem; padding: 1rem 1.25rem .75rem; border-bottom: 1px solid #eceef1; position: sticky; top: 0; background: #fff; z-index: 1; }
    .staff-panel .sp-body { padding: 1rem 1.25rem 1.5rem; font-size: .85rem; }
    .staff-panel h6 { font-size: .8rem; text-transform: uppercase; letter-spacing: .03em; color: #8592a3; margin: 1.1rem 0 .4rem; }
    .sp-strip { display: flex; flex-wrap: wrap; gap: 3px; }
    .sp-day { display: flex; flex-direction: column; align-items: center; gap: 2px; width: 22px; }
    .sp-day i { display: block; width: 18px; height: 11px; border-radius: 2px; background: #f1f2f4; }
    .sp-day small { font-size: .62rem; color: #8592a3; }
    .sp-day i.staffed { background: #7fcf98; } .sp-day i.relief { background: #7cc6e6; }
    .sp-day i.double { background: #f2b84b; } .sp-day i.vacant { background: #ef7b7b; }
    .sp-legend { display: flex; flex-wrap: wrap; gap: .75rem; font-size: .72rem; color: #8592a3; margin-top: .4rem; }
    .sp-legend i { display: inline-block; width: 10px; height: 10px; border-radius: 2px; margin-right: .25rem; vertical-align: -1px; }
    .sp-counts { display: grid; grid-template-columns: repeat(4, 1fr); gap: .5rem; }
    .sp-counts div { background: #f8f9fa; border-radius: .4rem; padding: .45rem .55rem; }
    .sp-counts b { display: block; font-size: 1.05rem; }
    .sp-counts span { font-size: .7rem; color: #8592a3; }
    .sp-ot { font-size: .72rem; font-weight: 600; border-radius: .25rem; padding: 0 .35rem; }
    .sp-ot.approved { background: #e9f7ee; color: #1b7a3a; } .sp-ot.review { background: #fff4d6; color: #8a5a00; }
    .sp-ot.rejected { background: #f1f2f4; color: #6b7280; } .sp-ot.missing { background: #fdecec; color: #c62828; }
</style>

<dialog class="staff-panel" id="staffPanel" aria-labelledby="sp-title">
    <div class="sp-head">
        <div>
            <div class="fw-semibold fs-6" id="sp-title">Staffing</div>
            <div class="small text-muted" data-sp="month"></div>
        </div>
        <button type="button" class="btn-close" aria-label="Close" data-sp-close></button>
    </div>
    <div class="sp-body" data-sp="body"><div class="text-muted">Loading…</div></div>
</dialog>

<script>
(function () {
    var dlg = document.getElementById('staffPanel');
    if (!dlg || !dlg.showModal) { return; }
    var body = dlg.querySelector('[data-sp=body]');
    function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
    function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }

    function render(d) {
        document.getElementById('sp-title').textContent = d.client;
        dlg.querySelector('[data-sp=month]').textContent = d.month;
        var h = '<span class="staff-chip staff-' + esc(d.status) + '" style="cursor:default">' + esc(d.label) + '</span>';
        if (!d.has_plan) {
            h += '<p class="mt-3 mb-2">This client has no shift plan for ' + esc(d.month) + ', so nobody can tell whether it is short.</p>'
              + '<p class="text-muted">' + esc(d.posted) + '.</p>'
              + '<a class="btn btn-sm btn-primary" href="' + esc(d.links.plan) + '">Set the shift plan</a>';
            body.innerHTML = h; return;
        }
        h += '<p class="mt-2 mb-0">Needs ' + esc(d.needs) + ' · ' + esc(d.posted)
          + (d.shortage ? ' · <span class="text-danger fw-semibold">short ' + d.shortage + '</span>' : '') + '</p>';
        if (d.agreed) { h += '<p class="mb-0 mt-1"><span class="sp-ot" style="background:#e0f2fe;color:#0e7490">Agreed</span> ' + esc(d.agreed) + '</p>'; }
        if (d.billing) { h += '<p class="mb-0 mt-1 ' + (d.billing.warn ? 'fw-semibold' : 'text-muted') + '"' + (d.billing.warn ? ' style="color:#a15c00"' : '') + '><i class="bx bx-receipt"></i> ' + esc(d.billing.text) + '</p>'; }

        if (d.status === 'no_data') {
            h += '<p class="mt-3 mb-2">Nothing was marked on the attendance sheet for ' + esc(d.month) + ', so its shifts can\u2019t be checked.'
              + ' Once the guards sign in or the sheet is filled, this month is worked out like any other.</p>'
              + '<a class="btn btn-sm btn-outline-primary" href="' + esc(d.links.sheet) + '"><i class="bx bx-table"></i> Open the month sheet</a>';
            body.innerHTML = h; return;
        }
        h += '<h6>Each day <span class="text-lowercase fw-normal">(top: day shift, bottom: night)</span></h6><div class="sp-strip">';
        d.days.forEach(function (x) {
            h += '<div class="sp-day" title="' + esc(x.tip) + '"><i class="' + esc(x.day || '') + '"></i><i class="' + esc(x.night || '') + '"></i><small>' + x.d + '</small></div>';
        });
        h += '</div><div class="sp-legend"><span><i style="background:#7fcf98"></i>Staffed</span><span><i style="background:#7cc6e6"></i>Relief</span>'
          + '<span><i style="background:#f2b84b"></i>Double duty</span><span><i style="background:#ef7b7b"></i>Vacant</span><span><i style="background:#f1f2f4"></i>Not counted yet</span></div>';

        var t = d.totals;
        h += '<h6>Shifts counted so far (' + plural(d.counted_days, 'day', 'days') + ')</h6><div class="sp-counts">'
          + '<div><b>' + t.staffed + '</b><span>Staffed</span></div><div><b>' + t.relief + '</b><span>Relief</span></div>'
          + '<div><b>' + t.double + '</b><span>Double duty</span></div><div><b class="' + (t.vacant ? 'text-danger' : '') + '">' + t.vacant + '</b><span>Vacant</span></div></div>';
        if (t.vacant_guard_shifts) {
            h += '<p class="small text-muted mt-2 mb-0">' + plural(t.vacant_guard_shifts, 'guard-shift', 'guard-shifts') + ' nobody covered. Finance decides on any ABSENT DEDUCTION; nothing is deducted automatically.</p>';
        }

        var p = d.double_pay, n = d.doubles.length;
        h += '<h6>Double duties</h6>';
        if (!n) {
            h += '<p class="text-muted mb-0">No guard worked back-to-back shifts here this month.</p>';
        } else {
            h += '<p class="mb-2">' + plural(n, 'double duty', 'double duties') + ': ' + p.approved + ' approved'
              + (p.review ? ', ' + p.review + ' in review' : '') + (p.rejected ? ', ' + p.rejected + ' rejected' : '')
              + (p.missing ? ', <span class="text-danger fw-semibold">' + p.missing + ' with no overtime entry</span>' : '') + '.</p>';
            if (p.missing) {
                h += '<a class="btn btn-sm btn-warning mb-2" href="' + esc(d.links.missing) + '"><i class="bx bx-plus"></i> Review ' + plural(p.missing, 'missing entry', 'missing entries') + '</a>';
            }
            h += '<table class="table table-sm mb-0"><thead><tr><th>Date</th><th>Extra shift</th><th>Guard</th><th>Overtime</th></tr></thead><tbody>';
            d.doubles.forEach(function (x) {
                h += '<tr><td>' + esc(x.date) + '</td><td>' + esc(x.shift) + '</td><td>' + esc(x.name) + '</td><td><span class="sp-ot ' + esc(x.state) + '">' + esc(x.state_label) + '</span></td></tr>';
            });
            h += '</tbody></table>';
        }
        h += '<div class="d-flex flex-wrap gap-2 mt-4"><a class="btn btn-sm btn-outline-primary" href="' + esc(d.links.sheet) + '"><i class="bx bx-table"></i> Open the month sheet</a>'
          + '<a class="btn btn-sm btn-outline-secondary" href="' + esc(d.links.plan) + '"><i class="bx bx-time-five"></i> Change the shift plan</a></div>';
        body.innerHTML = h;
    }

    document.addEventListener('click', function (e) {
        if (e.target.closest('[data-sp-close]') || e.target === dlg) { dlg.close(); return; }
        var chip = e.target.closest('[data-staffing-url]');
        if (!chip) { return; }
        e.preventDefault();
        body.innerHTML = '<div class="text-muted">Loading…</div>';
        if (!dlg.open) { dlg.showModal(); }
        fetch(chip.getAttribute('data-staffing-url'), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
            .then(render)
            .catch(function () { body.innerHTML = '<div class="text-danger">Couldn’t load this client’s month. Try again.</div>'; });
    });
})();
</script>
@endonce
