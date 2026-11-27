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
        if (on.length === 2 && on.indexOf('view') > -1 && on.indexOf('print') > -1) return 'view';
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
                b.checked = r.value === 'full' || (r.value === 'view' && (a === 'view' || a === 'print'));
            });
            setRadio(levelNow() === r.value ? r.value : 'custom');
        });
    });
    editable.forEach(function (b) {
        b.addEventListener('change', function () {
            // Any action needs "view" to reach the module's pages.
            if (b.checked && b.dataset.action !== 'view') {
                var v = row.querySelector('input.act[data-action="view"]');
                if (v && !v.disabled) v.checked = true;
            }
            setRadio(levelNow());
        });
    });
});
</script>
