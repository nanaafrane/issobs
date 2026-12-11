{{--
    Ticks that survive paging and searching on a server-side salary table (ServerTable).

    The page's checkboxes (.checkBoxes, value = salary id, data-net / data-channel / data-status
    / data-list) only exist for the rows on screen, so the ticks are kept here instead:
      - ticking a box stores it; drawing a page ticks the boxes already chosen;
      - "#options" ticks / unticks every row that matches the search and filters, on every page;
      - on submit, one hidden salary[] per tick is added to the form (the boxes have no name);
      - kept for this browser tab until the form is sent, so a reload does not lose them.
    window.SalaryTicks is what the funds bar (salaries._funds_bar) reads.

    Needs: $table (selector of the DataTable), $form (selector of the form). Optional: $box (the
    row checkboxes, default .checkBoxes), $name (field sent per tick, default salary[]), $allId (the
    "tick all matching" checkbox, default options). Include after the DataTable is created.
--}}
@php($box = $box ?? '.checkBoxes')
@php($tickName = $name ?? 'salary[]')
@php($allId = $allId ?? 'options')
<script>
(function () {
    var table = $('{{ $table }}').DataTable();
    var form = document.querySelector('{{ $form }}');
    var BOX = @json($table . ' ' . $box), ALL = @json($allId), NAME = @json($tickName);
    var key = 'salary-ticks:' + location.pathname;
    var ticks = new Map();     // salary id -> {id, net, channel, status, list}
    var all = [];              // every row matching the search / filters, in table order (from the server)
    try { (JSON.parse(sessionStorage.getItem(key) || '[]') || []).forEach(function (r) { ticks.set(String(r.id), r); }); } catch (e) {}

    var fmt = function (n) { return (Math.round(n * 100) / 100).toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
    function save() { try { sessionStorage.setItem(key, JSON.stringify(Array.from(ticks.values()))); } catch (e) {} }
    function changed() { save(); paint(); summary(); document.dispatchEvent(new CustomEvent('salaryticks:change')); }
    function rowOf(box) {
        var r = Object.assign({}, box.dataset);
        r.id = String(box.value); r.net = parseFloat(box.dataset.net || 0); r.list = box.dataset.list || '';
        return r;
    }
    function paint() {
        document.querySelectorAll(BOX).forEach(function (b) { b.checked = ticks.has(String(b.value)); });
        var opt = document.getElementById(ALL);
        if (opt) {
            var on = all.length > 0 && all.every(function (r) { return ticks.has(String(r.id)); });
            opt.checked = on;
            opt.indeterminate = !on && all.some(function (r) { return ticks.has(String(r.id)); });
        }
    }
    // "12 ticked · GH₵ 9,600.00 · across all pages · Clear"
    var bar = document.createElement('div');
    bar.className = 'small my-2 kept-ticks';
    var opt = document.getElementById(ALL);
    var place = document.querySelector('[data-kept-ticks]');
    if (place) { place.appendChild(bar); }
    else if (opt && opt.parentNode) { opt.parentNode.insertBefore(bar, opt.nextSibling); }
    if (opt) { opt.title = 'Tick (or untick) every guard that matches the search and filters, on every page'; }
    function summary() {
        var sum = 0; ticks.forEach(function (r) { sum += parseFloat(r.net || 0); });
        bar.innerHTML = '<label for="' + ALL + '" class="me-2" style="cursor:pointer">Tick all <strong>' + all.length + '</strong> matching</label> '
            + (ticks.size ? '· <strong>' + ticks.size + '</strong> ticked · GH₵ <strong>' + fmt(sum) + '</strong> <span class="text-muted">(kept across pages and searches)</span> · <a href="#" class="kept-clear">Clear ticks</a>' : '<span class="text-muted">· nothing ticked</span>');
        var c = bar.querySelector('.kept-clear');
        if (c) { c.addEventListener('click', function (e) { e.preventDefault(); ticks.clear(); changed(); }); }
    }

    table.on('xhr.dt', function (e, settings, json) { all = (json && json.ticks) || []; });
    table.on('draw.dt', function () {
        paint(); summary();
        // Tooltips on the rows just drawn (when the theme's Bootstrap has them).
        if (window.bootstrap && bootstrap.Tooltip && bootstrap.Tooltip.getOrCreateInstance) {
            document.querySelectorAll('{{ $table }} [data-bs-toggle="tooltip"], {{ $table }} .inv-flag').forEach(function (el) { bootstrap.Tooltip.getOrCreateInstance(el); });
        }
    });

    document.addEventListener('change', function (e) {
        var b = e.target;
        if (b.matches && b.matches(BOX)) {
            if (b.checked) { ticks.set(String(b.value), rowOf(b)); } else { ticks.delete(String(b.value)); }
            changed();
        } else if (b.id === ALL) {
            all.forEach(function (r) { if (b.checked) { ticks.set(String(r.id), r); } else { ticks.delete(String(r.id)); } });
            changed();
        }
    }, true);

    // Sending the form: every tick, whatever page it is on.
    if (form) {
        form.addEventListener('submit', function () {
            form.querySelectorAll('input.kept-tick').forEach(function (i) { i.remove(); });
            ticks.forEach(function (r) {
                var i = document.createElement('input');
                i.type = 'hidden'; i.name = NAME; i.value = r.id; i.className = 'kept-tick';
                form.appendChild(i);
            });
            try { sessionStorage.removeItem(key); } catch (e) {}
        });
    }

    window.SalaryTicks = {
        list: function () { return Array.from(ticks.values()); },
        all: function () { return all.slice(); },
        set: function (rows) { ticks.clear(); rows.forEach(function (r) { ticks.set(String(r.id), r); }); changed(); },
        has: function (id) { return ticks.has(String(id)); }
    };
    summary();
})();
</script>
