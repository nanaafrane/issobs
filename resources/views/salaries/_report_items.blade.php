{{--
    Salaries report > "Deductions and earnings, by staff" (App\Support\SalaryItems): one tile per
    item; a click lists its offices and staff, with search and Excel. In place of the tax, pension,
    overtime, IOU, boots ... tabs of the Transactions page and the page behind each of them.
    Needs $items, $period, $anchor, $periodLabel.
--}}
<style>
    .ri-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(10.5rem, 1fr)); gap: .6rem; }
    .ri-tile { text-align: left; border: 1px solid #e5e7eb; border-radius: 10px; background: #fff; padding: .6rem .8rem; width: 100%; }
    .ri-tile:hover, .ri-tile:focus-visible { border-color: #1d4ed8; background: #f5f7ff; }
    .ri-tile .l { font-size: .8rem; color: #4b5563; }
    .ri-tile .a { font-weight: 700; font-variant-numeric: tabular-nums; color: #111827; }
    .ri-tile .s { font-size: .75rem; color: #6b7280; }
    #riModal .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    #riModal tr.ri-o { cursor: pointer; }
    #riModal tr.ri-o:hover td { background: #f5f7ff; }
    #riModal tr.ri-o.active td { background: #e0e7ff; font-weight: 600; }
    #riModal td { font-size: .875rem; }
</style>
<div class="card rep-card mb-4" id="deductions">
    <div class="card-header d-flex flex-wrap justify-content-between gap-2">
        <span>Deductions and earnings, by staff</span>
        <span class="small text-muted fw-normal">Click one to see its field offices and staff</span>
    </div>
    <div class="card-body">
        @if($items->isEmpty())
            <div class="small text-muted">No deductions or overtime in {{ $periodLabel }}.</div>
        @else
            <div class="ri-grid">
                @foreach($items as $i)
                    <button type="button" class="ri-tile" data-item="{{ $i->key }}">
                        <div class="l">{{ $i->label }}@if($i->earning) <span class="badge bg-label-success">earning</span>@endif</div>
                        <div class="a">{{ number_format($i->amount, 2) }}</div>
                        <div class="s">{{ number_format($i->staff) }} staff</div>
                    </button>
                @endforeach
            </div>
        @endif
    </div>
</div>

<div class="modal fade" id="riModal" tabindex="-1" aria-labelledby="riTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title" id="riTitle"></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <div id="riOffices"></div>
                <div class="d-flex flex-wrap align-items-center gap-2 my-2">
                    <strong id="riScope"></strong>
                    <a href="#" class="small d-none" id="riAll">Show all offices</a>
                    <input type="search" class="form-control form-control-sm ms-auto" style="max-width:15rem" id="riSearch" placeholder="Search name, ID, client" aria-label="Search name, ID or client">
                    @if(Auth::user()?->canDo('payroll.print'))
                        <a class="btn btn-sm btn-outline-success" id="riExcel" href="#" title="Download this list as Excel, as filtered"><i class="bx bx-spreadsheet"></i> Excel</a>
                    @endif
                </div>
                <div id="riStaff" aria-live="polite"></div>
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    var url = @json(route('salaries.report.item')), excelUrl = @json(route('salaries.report.item.export'));
    var base = @json(['period' => $period, 'month' => $anchor->format('Y-m')]), when = @json($periodLabel);
    var el = function (id) { return document.getElementById(id); };
    var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); };
    var fmt = function (n) { return Number(n || 0).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}); };
    var st = {item: '', office: null, name: '', search: '', page: 1}, asked = 0, timer = null;

    function query() {
        var q = new URLSearchParams(base);
        q.set('item', st.item);
        if (st.office !== null) { q.set('office', st.office); }
        if (st.search) { q.set('search', st.search); }
        return q;
    }
    function load() {
        var mine = ++asked, q = query();
        if (el('riExcel')) { el('riExcel').href = excelUrl + '?' + q.toString(); }
        q.set('page', st.page);
        fetch(url + '?' + q.toString(), {headers: {'Accept': 'application/json'}, credentials: 'same-origin'})
            .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
            .then(function (d) { if (mine === asked) { draw(d); } })
            .catch(function () { if (mine === asked) { el('riStaff').textContent = 'Could not load the list. Close it and try again.'; } });
    }
    function cells(a) { return a.map(function (v) { return '<td class="num">' + fmt(v) + '</td>'; }).join(''); }
    function draw(d) {
        var heads = d.columns.map(function (c) { return '<th class="num">' + esc(c) + '</th>'; }).join('');
        el('riTitle').textContent = d.label + ' · ' + when;
        var sum = d.columns.map(function (c, i) { return d.offices.reduce(function (t, o) { return t + o.amounts[i]; }, 0); });
        el('riOffices').innerHTML = '<div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Field office</th><th class="num">Staff</th>' + heads + '<th class="num">Net salary</th></tr></thead><tbody>'
            + d.offices.map(function (o) {
                return '<tr class="ri-o' + (st.office === o.id ? ' active' : '') + '" data-id="' + o.id + '" data-name="' + esc(o.name) + '" tabindex="0" role="button"><td>' + esc(o.name) + '</td><td class="num">' + o.staff + '</td>' + cells(o.amounts) + '<td class="num">' + fmt(o.net) + '</td></tr>';
            }).join('')
            + (d.offices.length > 1 ? '<tr class="table-light fw-semibold"><td>All offices</td><td></td>' + cells(sum) + '<td class="num">' + fmt(d.offices.reduce(function (t, o) { return t + o.net; }, 0)) + '</td></tr>' : '') + '</tbody></table></div>';
        el('riScope').textContent = (st.office === null ? 'All offices' : st.name) + ' · ' + d.total.staff + ' staff';
        el('riAll').classList.toggle('d-none', st.office === null);
        var h = '<div class="table-responsive"><table class="table table-sm mb-0"><thead><tr>' + (d.months ? '<th>Month</th>' : '') + '<th>ID</th><th>Name</th><th>Role</th><th>Office</th><th>Client</th><th>Location</th>' + heads + '<th class="num">Net salary</th></tr></thead><tbody>';
        d.staff.forEach(function (p) {
            h += '<tr>' + (d.months ? '<td class="text-nowrap">' + esc(p.month) + '</td>' : '') + '<td class="text-nowrap">' + esc(p.no) + '</td><td>' + esc(p.name) + '</td><td>' + esc(p.role || '–') + '</td><td>' + esc(p.office) + '</td><td>' + esc(p.client || '–') + '</td><td>' + esc(p.location || '–') + '</td>'
                + cells(p.amounts) + '<td class="num">' + fmt(p.net) + '</td></tr>';
        });
        var lead = d.months ? 7 : 6;
        if (!d.staff.length) { h += '<tr><td colspan="' + (lead + d.columns.length + 1) + '" class="text-muted">Nobody matches.</td></tr>'; }
        h += '</tbody><tfoot><tr class="fw-bold table-light"><td colspan="' + lead + '">Total</td>' + cells(d.total.amounts) + '<td class="num">' + fmt(d.total.net) + '</td></tr></tfoot></table></div>';
        if (d.pages > 1) {
            h += '<div class="d-flex justify-content-end align-items-center gap-2 small mt-2"><span>' + d.from + '–' + (d.from + d.staff.length - 1) + ' of ' + d.total.rows + '</span>'
                + '<button type="button" class="btn btn-sm btn-outline-secondary" data-page="' + (d.page - 1) + '"' + (d.page === 1 ? ' disabled' : '') + '>Previous</button>'
                + '<button type="button" class="btn btn-sm btn-outline-secondary" data-page="' + (d.page + 1) + '"' + (d.page === d.pages ? ' disabled' : '') + '>Next</button></div>';
        }
        el('riStaff').innerHTML = h;
    }
    function office(tr) {
        var id = Number(tr.dataset.id), same = st.office === id;
        st.office = same ? null : id; st.name = tr.dataset.name; st.page = 1; load();
    }
    document.querySelectorAll('.ri-tile').forEach(function (b) {
        b.addEventListener('click', function () {
            st = {item: b.dataset.item, office: null, name: '', search: '', page: 1};
            el('riSearch').value = '';
            el('riTitle').textContent = b.querySelector('.l').firstChild.textContent.trim() + ' · ' + when;
            el('riOffices').innerHTML = ''; el('riScope').textContent = ''; el('riStaff').textContent = 'Loading…';
            if (window.bootstrap && bootstrap.Modal) { bootstrap.Modal.getOrCreateInstance(el('riModal')).show(); }
            load();
        });
    });
    el('riOffices').addEventListener('click', function (e) { var tr = e.target.closest('tr.ri-o'); if (tr) { office(tr); } });
    el('riOffices').addEventListener('keydown', function (e) { var tr = e.target.closest('tr.ri-o'); if (tr && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); office(tr); } });
    el('riStaff').addEventListener('click', function (e) { var b = e.target.closest('[data-page]'); if (b) { st.page = Number(b.dataset.page); load(); } });
    el('riAll').addEventListener('click', function (e) { e.preventDefault(); st.office = null; st.page = 1; load(); });
    el('riSearch').addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(function () { st.search = el('riSearch').value.trim(); st.page = 1; load(); }, 300); });
})();
</script>
