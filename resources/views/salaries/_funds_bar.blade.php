{{--
    The funds bar on the Bank, MoMo and Client salary pages (App\Support\SalaryFunding).
    Shows each channel's open payment - funded, paid, left - and, as guards are ticked, the
    selected net total and what would be left. Approving beyond the funds is blocked unless a
    Finance Manager gives a reason. Needs $month and $channel ('bank', 'momo' or null = both).
--}}
@php
    $fbMonth = \App\Support\PaymentRuns::month($month);
    $fbChannels = $channel ? [$channel] : array_keys(\App\Support\SalaryFunding::CHANNELS);
    $fbData = [];
    foreach ($fbChannels as $fbc) {
        $fbRun = \App\Support\SalaryFunding::openRun($fbMonth, $fbc);
        $fbFunded = \App\Support\SalaryFunding::isFunded($fbRun, $fbc);
        $fbList = $fbRun ? \App\Support\PayList::listed($fbRun, $fbc) : ['saved' => ['n' => 0, 'amount' => 0], 'confirmed' => ['n' => 0, 'amount' => 0]];
        $fbData[$fbc] = [
            'label' => \App\Support\SalaryFunding::CHANNELS[$fbc],
            'run' => $fbRun ? \App\Support\PaymentRuns::label($fbRun) : null,
            'run_id' => $fbRun?->id,
            'funded' => $fbFunded ? \App\Support\SalaryFunding::funded($fbRun, $fbc) : 0,
            'paid' => $fbRun ? \App\Support\SalaryFunding::paid($fbRun, $fbc) : 0,
            'listed' => round($fbList['saved']['amount'] + $fbList['confirmed']['amount'], 2),
            'listed_n' => $fbList['saved']['n'] + $fbList['confirmed']['n'],
            'left' => $fbFunded ? \App\Support\PayList::free($fbRun, $fbc) : 0,   // free to save: funds less paid less the pay list
            'ok' => $fbFunded,
            'budget' => \App\Support\SalaryBudget::total($fbMonth, $fbc),
        ];
    }
    $fbIsFm = \App\Support\PayList::canDecide(Auth::user());
@endphp
<div class="funds-bar mb-2" id="fundsBar" data-funds='@json($fbData)'>
    @foreach($fbData as $fbc => $d)
        <div class="fb-row border rounded p-2 mb-1" data-channel="{{ $fbc }}" style="background:#fbfbfd">
            <div class="d-flex flex-wrap align-items-center gap-2 small">
                <strong>{{ $d['label'] }} salaries · {{ $fbMonth->format('F Y') }}</strong>
                @if($d['ok'])
                    <span class="text-muted">{{ $d['run'] }}</span>
                    <span class="ms-auto">Funded <strong>{{ number_format($d['funded'], 2) }}</strong></span>
                    <span>Paid <strong>{{ number_format($d['paid'], 2) }}</strong></span>
                    <span>On pay list <a href="{{ route('pay-list.show', $d['run_id']) }}"><strong>{{ number_format($d['listed'], 2) }}</strong> ({{ $d['listed_n'] }})</a></span>
                    <span>Selected <strong class="fb-sel-n">0</strong> guards <strong class="fb-sel">0.00</strong></span>
                    <span>Free after saving <strong class="fb-after">{{ number_format($d['left'], 2) }}</strong></span>
                @else
                    <span class="text-danger"><i class="bx bx-error-circle"></i> No funds for {{ $d['label'] }} salaries this month.</span>
                    <span class="ms-auto">Selected <strong class="fb-sel-n">0</strong> guards <strong class="fb-sel">0.00</strong></span>
                    <a href="{{ route('salary-funding.create', ['month' => $fbMonth->format('Y-m'), 'channel' => $fbc]) }}" class="btn btn-sm btn-outline-primary py-0">Fund {{ $d['label'] }} salaries</a>
                @endif
            </div>
            @if($d['ok'])
                <div class="progress mt-1" style="height:8px" title="Paid · on pay list · selected · free">
                    <div class="progress-bar bg-secondary fb-p-paid" style="width:{{ $d['funded'] > 0 ? min(100, $d['paid'] / $d['funded'] * 100) : 0 }}%"></div>
                    <div class="progress-bar fb-p-list" style="background:#818cf8;width:{{ $d['funded'] > 0 ? min(100, $d['listed'] / $d['funded'] * 100) : 0 }}%"></div>
                    <div class="progress-bar bg-success fb-p-sel" style="width:0%"></div>
                </div>
            @endif
            @if($d['budget']['n'] || ! $d['ok'])
                <div class="small mt-1 text-muted">
                    @if($d['budget']['n'])<a href="{{ route('salary-budget.index', ['month' => $fbMonth->format('Y-m')]) }}">In the budget: <strong>{{ $d['budget']['n'] }}</strong> · GH₵ <strong>{{ number_format($d['budget']['amount'], 2) }}</strong></a>
                    @else Not funded yet? Tick guards and press <strong>Save to budget</strong> to see how much to fund.@endif
                </div>
            @endif
            <div class="small mt-1 fb-msg" style="display:none"></div>
        </div>
    @endforeach
    <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
        <button type="button" class="btn btn-sm btn-outline-secondary py-0" id="fbFill" title="Tick pending guards not on the pay list, in table order, until the free funds are used">Fill to funds</button>
        @if($fbIsFm)
            <input type="text" name="override_reason" id="fbReason" class="form-control form-control-sm" style="max-width:420px;display:none"
                   placeholder="Reason to save beyond the funds (Finance Manager / Director)" value="{{ old('override_reason') }}">
        @endif
        <a href="{{ route('salary-payments.index', ['month' => $fbMonth->format('Y-m')]) }}" class="small ms-auto">Manage payments</a>
    </div>
</div>
@once
<script>
(function () {
  function init() {
    var bar = document.getElementById('fundsBar');
    if (!bar) { return; }
    var funds = JSON.parse(bar.dataset.funds || '{}');
    var fmt = function (n) { return (Math.round(n * 100) / 100).toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
    var form = bar.closest('form');
    var approveBtn = form ? form.querySelector('[data-action="save"]') : null;
    var approveText = approveBtn ? approveBtn.innerHTML : '';
    var budgetText = form ? form.querySelector('[data-action="budget"] span') : null;
    var reason = document.getElementById('fbReason');
    var blocked = false;

    // Ticked pending guards not on the pay list yet: from the kept ticks of a server-side table
    // (every page, salaries._kept_ticks), or from the boxes on the page.
    function ticked() {
        var rows = window.SalaryTicks ? window.SalaryTicks.list()
            : Array.prototype.filter.call(document.querySelectorAll('.checkBoxes[data-net]'), function (c) { return c.checked; })
                .map(function (c) { return { net: c.dataset.net, channel: c.dataset.channel, status: c.dataset.status, list: c.dataset.list }; });
        return rows.filter(function (r) { return r.status === 'pending' && !r.list; });
    }
    function update() {
        var sel = {}, total = 0, count = 0;
        ticked().forEach(function (r) {
            var ch = r.channel; sel[ch] = sel[ch] || { n: 0, sum: 0 };
            sel[ch].n++; sel[ch].sum += parseFloat(r.net || 0); total += parseFloat(r.net || 0); count++;
        });
        blocked = false;
        bar.querySelectorAll('.fb-row').forEach(function (row) {
            var ch = row.dataset.channel, f = funds[ch], s = sel[ch] || { n: 0, sum: 0 };
            row.querySelector('.fb-sel-n').textContent = s.n;
            row.querySelector('.fb-sel').textContent = fmt(s.sum);
            var msg = row.querySelector('.fb-msg'), after = f.left - s.sum, problem = '';
            if (s.n && !f.ok) { problem = 'No funds for ' + f.label + ' salaries: fund them first' + (reason ? ', or give a reason to save anyway.' : '.'); }
            else if (s.n && after < -0.004) { problem = 'Over by ' + fmt(-after) + ': untick guards or add funds' + (reason ? ', or give a reason to save anyway.' : '.'); }
            if (f.ok) {
                row.querySelector('.fb-after').textContent = fmt(after);
                row.querySelector('.fb-after').style.color = after < -0.004 ? '#b42318' : '';
                var p = row.querySelector('.fb-p-sel');
                if (p) { p.style.width = (f.funded > 0 ? Math.min(100, s.sum / f.funded * 100) : 0) + '%'; p.className = 'progress-bar fb-p-sel ' + (after < -0.004 ? 'bg-danger' : 'bg-success'); }
            }
            msg.style.display = problem ? '' : 'none';
            msg.className = 'small mt-1 fb-msg text-danger';
            msg.textContent = problem;
            row.style.borderColor = problem ? '#f04438' : '';
            if (problem) { blocked = true; }
        });
        if (reason) { reason.style.display = blocked ? '' : 'none'; }
        if (budgetText) { budgetText.textContent = count ? 'Save ' + count + ' · GH₵ ' + fmt(total) + ' to budget' : 'Save to budget'; }
        if (approveBtn) {
            approveBtn.innerHTML = count ? '<i class="icon-base bx bx-list-plus"></i> Save ' + count + ' · GH₵ ' + fmt(total) + ' to pay list' : approveText;
            approveBtn.classList.toggle('btn-danger', blocked);
            approveBtn.classList.toggle('btn-success', !blocked);
        }
    }
    document.addEventListener('change', function (e) { if (e.target.matches('.checkBoxes, #options')) { setTimeout(update, 0); } });
    document.addEventListener('salaryticks:change', function () { setTimeout(update, 0); });
    document.addEventListener('click', function (e) { if (e.target.matches('.checkBoxes, #options')) { setTimeout(update, 0); } });

    // Tick pending guards in table order until the funds left are used (per channel).
    document.getElementById('fbFill').addEventListener('click', function () {
        var room = {};
        Object.keys(funds).forEach(function (ch) { room[ch] = funds[ch].ok ? funds[ch].left : 0; });
        if (window.SalaryTicks) {
            // Server-side table: through every guard that matches the search, in table order, not only this page.
            window.SalaryTicks.set(window.SalaryTicks.all().filter(function (r) {
                var net = parseFloat(r.net || 0), ch = r.channel;
                if (r.status !== 'pending' || r.list || room[ch] === undefined || !(net > 0) || net > room[ch] + 0.004) { return false; }
                room[ch] -= net;
                return true;
            }));
            update();
            return;
        }
        document.querySelectorAll('.checkBoxes[data-net]').forEach(function (c) {
            if (c.dataset.status !== 'pending' || c.dataset.list || c.closest('tr') && c.closest('tr').style.display === 'none') { c.checked = false; return; }
            var net = parseFloat(c.dataset.net || 0), ch = c.dataset.channel;
            c.checked = room[ch] !== undefined && net > 0 && net <= room[ch] + 0.004;
            if (c.checked) { room[ch] -= net; }
        });
        update();
    });

    // Approving beyond the funds needs a reason (the server checks again).
    if (approveBtn) {
        approveBtn.addEventListener('click', function (e) {
            update();
            if (blocked && (!reason || reason.value.trim().length < 5)) {
                if (!reason) { bar.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
                e.preventDefault(); e.stopImmediatePropagation();
                if (reason) { reason.style.display = ''; reason.focus(); }
                bar.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return false;
            }
        }, true);
    }
    update();
  }
  // The Approve button comes after the bar: wait for the whole page.
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
</script>
@endonce
