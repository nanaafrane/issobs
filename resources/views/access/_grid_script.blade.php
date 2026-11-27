{{-- Keeps a grid row's Access buttons and action ticks in step. Include in @section('scripts'). --}}
<script>
document.querySelectorAll('.access-grid tr[data-module]').forEach(function (row) {
    var radios = row.querySelectorAll('input.level');
    var boxes = Array.prototype.slice.call(row.querySelectorAll('input.act'));
    var editable = boxes.filter(function (b) { return !b.disabled; });

    function levelNow() {
        var on = boxes.filter(function (b) { return b.checked; }).map(function (b) { return b.dataset.action; });
        if (on.length === 0) return 'none';
        if (on.length === boxes.length) return 'full';
        var is = function (list) { return on.length === list.length && list.every(function (a) { return on.indexOf(a) > -1; }); };
        if (is(['print', 'reports'])) return 'reports';
        if (is(['view', 'print', 'reports']) || is(['view', 'print'])) return 'view';
        return 'custom';
    }
    function setRadio(value) {
        radios.forEach(function (r) { r.checked = r.value === value; });
    }
    radios.forEach(function (r) {
        r.addEventListener('change', function () {
            if (r.value === 'custom') return;
            editable.forEach(function (b) {
                var a = b.dataset.action;
                b.checked = r.value === 'full'
                    || (r.value === 'view' && (a === 'view' || a === 'print' || a === 'reports'))
                    || (r.value === 'reports' && (a === 'print' || a === 'reports'));
            });
            setRadio(levelNow() === r.value ? r.value : 'custom');
        });
    });
    editable.forEach(function (b) {
        b.addEventListener('change', function () {
            // Any action but reports and print needs "view" to reach the module's pages.
            if (b.checked && ['view', 'print', 'reports'].indexOf(b.dataset.action) === -1) {
                var v = row.querySelector('input.act[data-action="view"]');
                if (v && !v.disabled) v.checked = true;
            }
            setRadio(levelNow());
        });
    });
});
</script>
