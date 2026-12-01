<x-sales-dashboard>

    @section('side_nav')
        @include('partials.bank_side_nav')
    @endsection

    @section('css')
    <style>
        .sf-num { font-variant-numeric: tabular-nums; text-align: right; white-space: nowrap; }
        .sf-total { font-size: 1.5rem; font-weight: 700; }
        .sf-need { background: #f6f7fb; border-radius: .5rem; padding: .6rem .8rem; }
    </style>
    @endsection

    @section('content')
    @php
        $old = old('lines', [['bank_id' => '', 'method' => $channel === 'momo' ? 'momo' : 'cheque', 'reference' => '', 'amount' => '']]);
        $chSel = old('channel', $channel);
        $sourcesJs = collect($sources)->map(fn ($list) => $list->map(fn ($b) => ['id' => $b->id, 'name' => $b->name, 'balance' => round((float) $b->total, 2)])->values());
    @endphp
    <div class="container-xxl flex-grow-1 container-p-y">
        <x-back-link :href="route('salary-payments.index', ['month' => \Carbon\Carbon::parse($month)->format('Y-m')])" label="Salary payments" />
        <h3 class="text-primary mb-2"><i class="bx bx-wallet me-1"></i> Make a payment</h3>
        <div class="btn-group mb-3" role="group">
            <a href="{{ route('money.payments.create', ['for' => 'expenses']) }}" class="btn btn-outline-primary">Pay approved expenses</a>
            <a href="{{ route('money.payments.create') }}" class="btn btn-outline-primary">Other payment (supplier, charges, …)</a>
            <span class="btn btn-primary">Fund salaries</span>
        </div>
        <p class="text-muted small mb-3">Pay the salary money out of Accounts. It opens the month's salary payment, and the Bank / MoMo pages approve guards against it.</p>

        @include('flash-messages')
        @if($errors->any())<div class="alert alert-danger">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

        <form method="POST" action="{{ route('salary-funding.store') }}" id="fundForm" autocomplete="off">
            @csrf
            {!! \App\Support\SubmissionGuard::field() !!}
            <div class="card mb-3"><div class="card-body">
                <div class="row g-3 align-items-end">
                    <div class="col-sm-3">
                        <label class="form-label small mb-1">Payroll month</label>
                        <input type="month" name="month" class="form-control" value="{{ old('month', $month->format('Y-m')) }}" required>
                    </div>
                    <div class="col-sm-5">
                        <label class="form-label small mb-1 d-block">Pays</label>
                        <div class="btn-group" role="group">
                            @foreach(\App\Support\SalaryFunding::CHANNELS as $ck => $cl)
                                <input type="radio" class="btn-check" name="channel" id="ch_{{ $ck }}" value="{{ $ck }}" @checked($chSel === $ck)>
                                <label class="btn btn-outline-primary" for="ch_{{ $ck }}">{{ $cl }} salaries</label>
                            @endforeach
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label small mb-1">Date paid out</label>
                        <input type="date" name="payment_date" class="form-control" value="{{ old('payment_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required>
                    </div>
                </div>
                @foreach($need as $ck => $n)
                    <div class="sf-need mt-3 small sf-need-{{ $ck }}" @if($chSel !== $ck) style="display:none" @endif>
                        <strong>{{ \App\Support\SalaryFunding::CHANNELS[$ck] }} salaries, {{ $month->format('F Y') }}:</strong>
                        pending net salaries <strong>GH₵ {{ number_format($n['pending'], 2) }}</strong>
                        @if($n['run']) · <strong>GH₵ {{ number_format($n['left'], 2) }}</strong> already left in {{ $n['run'] }} (this adds to it) @endif
                        @if($n['carry'] > 0) · <strong>GH₵ {{ number_format($n['carry'], 2) }}</strong> carried from an earlier payment joins it @endif
                        @if($ck === 'momo')<div class="text-muted mt-1">MoMo salaries are paid from the company MoMo wallet. Fund the wallet first in <a href="{{ route('money.transfers.create') }}">Transfers / fund cash</a>.</div>@endif
                    </div>
                @endforeach
            </div></div>

            <div class="card mb-3">
                <div class="card-header py-2"><strong>Paid from</strong> <span class="text-muted small">· one line per account (several cheques are fine)</span></div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle" id="lines">
                        <thead><tr><th style="width:34%">Account</th><th style="width:16%">Method</th><th>Cheque no. / reference</th><th class="sf-num" style="width:18%">Amount (GH₵)</th><th></th></tr></thead>
                        <tbody>
                        @foreach($old as $i => $l)
                            <tr class="sf-line">
                                <td><select name="lines[{{ $i }}][bank_id]" class="form-select form-select-sm sf-bank" data-value="{{ $l['bank_id'] ?? '' }}"></select><div class="small text-muted sf-bal"></div></td>
                                <td><select name="lines[{{ $i }}][method]" class="form-select form-select-sm sf-method" data-value="{{ $l['method'] ?? '' }}"></select></td>
                                <td><input type="text" name="lines[{{ $i }}][reference]" class="form-control form-control-sm" value="{{ $l['reference'] ?? '' }}" maxlength="60"></td>
                                <td><input type="number" step="0.01" min="0" name="lines[{{ $i }}][amount]" class="form-control form-control-sm sf-num sf-amt" value="{{ $l['amount'] ?? '' }}"></td>
                                <td class="text-end"><button type="button" class="btn btn-sm btn-link text-danger sf-del" title="Remove">&times;</button></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="card-body py-2 d-flex flex-wrap align-items-center gap-3">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="sfAdd"><i class="bx bx-plus"></i> Add account</button>
                    <input type="text" name="notes" class="form-control form-control-sm" style="max-width:320px" placeholder="Note (optional)" value="{{ old('notes') }}">
                    <div class="ms-auto text-end"><div class="small text-muted">Total paid out</div><div class="sf-total">GH₵ <span id="sfTotal">0.00</span></div></div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary" onclick="return confirm('Pay this money out for salaries? Each line is recorded as a salaries payment from its account.')"><i class="bx bx-check me-1"></i>Fund payment</button>
        </form>
    </div>
    @endsection

    @section('scripts')
    <script>
    (function () {
        var sources = @json($sourcesJs);
        var methods = { bank: [['cheque', 'Cheque'], ['transfer', 'Bank transfer']], momo: [['momo', 'Mobile money']] };
        var form = document.getElementById('fundForm');
        var body = document.querySelector('#lines tbody');
        var fmt = function (n) { return n.toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
        var channel = function () { return (form.querySelector('[name=channel]:checked') || {}).value || 'bank'; };

        function fill(tr) {
            var ch = channel(), bank = tr.querySelector('.sf-bank'), method = tr.querySelector('.sf-method');
            var keepB = bank.value || bank.dataset.value, keepM = method.value || method.dataset.value;
            bank.innerHTML = '<option value="">' + (sources[ch].length ? 'Choose account…' : (ch === 'momo' ? 'No MoMo wallet set up' : 'No bank account')) + '</option>'
                + sources[ch].map(function (b) { return '<option value="' + b.id + '">' + b.name + '</option>'; }).join('');
            bank.value = sources[ch].some(function (b) { return String(b.id) === String(keepB); }) ? keepB : '';
            method.innerHTML = methods[ch].map(function (m) { return '<option value="' + m[0] + '">' + m[1] + '</option>'; }).join('');
            method.value = methods[ch].some(function (m) { return m[0] === keepM; }) ? keepM : methods[ch][0][0];
            bal(tr);
        }
        function bal(tr) {
            var id = tr.querySelector('.sf-bank').value, b = sources[channel()].find(function (x) { return String(x.id) === String(id); });
            tr.querySelector('.sf-bal').textContent = b ? 'Balance GH₵ ' + fmt(b.balance) : '';
        }
        function total() {
            var t = 0; body.querySelectorAll('.sf-amt').forEach(function (i) { t += parseFloat(i.value || 0); });
            document.getElementById('sfTotal').textContent = fmt(t);
        }
        function renumber() {
            body.querySelectorAll('tr.sf-line').forEach(function (tr, i) {
                tr.querySelectorAll('[name]').forEach(function (el) { el.name = el.name.replace(/lines\[\d+\]/, 'lines[' + i + ']'); });
            });
        }
        body.querySelectorAll('tr.sf-line').forEach(fill);
        form.querySelectorAll('[name=channel]').forEach(function (r) {
            r.addEventListener('change', function () {
                body.querySelectorAll('tr.sf-line').forEach(fill);
                document.querySelectorAll('.sf-need').forEach(function (d) { d.style.display = d.classList.contains('sf-need-' + channel()) ? '' : 'none'; });
            });
        });
        body.addEventListener('change', function (e) { if (e.target.matches('.sf-bank')) { bal(e.target.closest('tr')); } });
        body.addEventListener('input', function (e) { if (e.target.matches('.sf-amt')) { total(); } });
        body.addEventListener('click', function (e) {
            if (e.target.matches('.sf-del') && body.querySelectorAll('tr.sf-line').length > 1) { e.target.closest('tr').remove(); renumber(); total(); }
        });
        document.getElementById('sfAdd').addEventListener('click', function () {
            var tr = body.querySelector('tr.sf-line').cloneNode(true);
            tr.querySelectorAll('input').forEach(function (i) { i.value = ''; });
            tr.querySelectorAll('select').forEach(function (s) { s.dataset.value = ''; });
            body.appendChild(tr); renumber(); fill(tr); total();
        });
        total();
    })();
    </script>
    @endsection
</x-sales-dashboard>
