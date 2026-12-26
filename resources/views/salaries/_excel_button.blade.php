{{--
    The Excel button of a salary list, as on the salary payments lists: it downloads the list as it is
    filtered, and when the list is one bank its menu has "Salary file for this bank" (App\Support\BankSalaryFile).

    Needs: $href (the export route). Optional: $id. The page's script tells every button on the page what
    is filtered: ExcelButtons.set({q: 'kofi', group: 'bank-3'}, 'bank-3'). The second is the bank, or '' for none.
--}}
<div class="btn-group btn-group-sm" data-excel="{{ strtok($href, '?') }}">
    <a class="btn btn-outline-success" @isset($id) id="{{ $id }}" @endisset data-excel-list href="{{ $href }}" title="Download this list as Excel, as filtered"><i class="bx bx-spreadsheet"></i> Excel</a>
    <button type="button" class="btn btn-outline-success dropdown-toggle dropdown-toggle-split d-none" data-excel-more data-bs-toggle="dropdown" aria-expanded="false" aria-label="More downloads"></button>
    <ul class="dropdown-menu dropdown-menu-end"><li><a class="dropdown-item" data-excel-bank href="#">Salary file for this bank</a></li></ul>
</div>
@once
<script>
    window.ExcelButtons = {
        set: function (filters, bank) {
            var one = /^bank-[1-9]\d*$/.test(bank || '');   // not "bank not set"
            var qs = new URLSearchParams();
            Object.keys(filters).forEach(function (k) { if (filters[k]) { qs.set(k, filters[k]); } });
            document.querySelectorAll('[data-excel]').forEach(function (box) {
                var url = function (extra) { var q = new URLSearchParams(qs); if (extra) { q.set('file', extra); } q = q.toString(); return box.dataset.excel + (q ? '?' + q : ''); };
                box.querySelector('[data-excel-list]').href = url('');
                box.querySelector('[data-excel-bank]').href = one ? url('bank') : '#';
                box.querySelector('[data-excel-more]').classList.toggle('d-none', !one);
            });
        }
    };
</script>
@endonce
