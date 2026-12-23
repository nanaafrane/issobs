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
        $old = old('lines', [['bank_id' => '', 'reference' => '', 'amount' => '']]);
        $chSel = old('channel', $channel);
        $sourcesJs = collect($sources)->map(fn ($list) => $list->map(fn ($b) => ['id' => $b->id, 'name' => $b->name, 'balance' => round((float) $b->total, 2), 'free' => \App\Support\SalaryFunding::free($b)])->values());
        $walletsJs = $wallets->map(fn ($b) => ['id' => $b->id, 'name' => $b->name, 'balance' => round((float) $b->total, 2), 'free' => \App\Support\SalaryFunding::free($b)])->values();
        $walletSel = old('wallet_id', $wallets->count() === 1 ? $wallets->first()->id : '');
    @endphp
    <div class="container-xxl flex-grow-1 container-p-y">
        <x-back-link :href="route('salary-payments.index', ['month' => \Carbon\Carbon::parse($month)->format('Y-m')])" label="Salary payments" />
        <h3 class="text-primary mb-2"><i class="bx bx-wallet me-1"></i> Make a payment</h3>
        <div class="btn-group mb-3" role="group">
            <a href="{{ route('money.payments.create', ['for' => 'expenses']) }}" class="btn btn-outline-primary">Pay approved expenses</a>
            <a href="{{ route('money.payments.create') }}" class="btn btn-outline-primary">Other payment (supplier, charges, …)</a>
            <span class="btn btn-primary">Fund salaries</span>
        </div>

        @include('flash-messages')
        @include('salaries._balance_alerts')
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
                        <label class="form-label small mb-1">Date</label>
                        <input type="date" name="payment_date" class="form-control" value="{{ old('payment_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required>
                    </div>
                </div>
                @foreach($need as $ck => $n)
                    <div class="sf-need mt-3 small sf-ch sf-ch-{{ $ck }}" @if($chSel !== $ck) style="display:none" @endif>
                        <strong>{{ \App\Support\SalaryFunding::CHANNELS[$ck] }} salaries, {{ $month->format('F Y') }}:</strong>
                        pending net salaries <strong>GH₵ {{ number_format($n['pending'], 2) }}</strong>
                        @if($n['run']) · <strong>GH₵ {{ number_format($n['left'], 2) }}</strong> already left for {{ \App\Support\SalaryFunding::CHANNELS[$ck] }} in {{ $n['run'] }} (this adds to it) @endif
                        @if($n['carry'] > 0) · <strong>GH₵ {{ number_format($n['carry'], 2) }}</strong> carried from an earlier payment joins it @endif
                        @if(! $n['run'] && $n['join']->isNotEmpty())
                            <div class="mt-2 p-2 border rounded bg-white">
                                <div class="fw-semibold mb-1">Which payment?</div>
                                @foreach($n['join'] as $j)
                                    <div class="form-check"><input class="form-check-input sf-join" type="radio" name="join_run_id" value="{{ $j['id'] }}" id="join{{ $ck }}{{ $j['id'] }}" data-ch="{{ $ck }}" @checked((string) old('join_run_id', $loop->first ? $j['id'] : '') === (string) $j['id'])>
                                        <label class="form-check-label" for="join{{ $ck }}{{ $j['id'] }}">Add to <strong>{{ $j['label'] }}</strong> — it will pay {{ \App\Support\SalaryFunding::CHANNELS[$ck] }} salaries too</label></div>
                                @endforeach
                                <div class="form-check"><input class="form-check-input sf-join" type="radio" name="join_run_id" value="" id="join{{ $ck }}new" data-ch="{{ $ck }}" @checked(old('join_run_id') === '')>
                                    <label class="form-check-label" for="join{{ $ck }}new">Start a separate {{ \App\Support\SalaryFunding::CHANNELS[$ck] }} payment</label></div>
                            </div>
                        @endif
                        @if($n['budget']['n'])
                            <div class="mt-2 p-2 border rounded bg-white">
                                <a href="{{ route('salary-budget.index', ['month' => $month->format('Y-m')]) }}">Salary budget</a>: <strong>{{ $n['budget']['n'] }}</strong> guard(s), <strong>GH₵ {{ number_format($n['budget']['amount'], 2) }}</strong>.
                                @if($n['budget']['free'] > 0) GH₵ {{ number_format($n['budget']['free'], 2) }} is already free, so <strong>GH₵ {{ number_format($n['budget']['to_fund'], 2) }}</strong> is still to fund.@endif
                                @if($n['budget']['to_fund'] > 0)<a href="#" class="btn btn-sm btn-primary py-0 ms-1 sf-budget" data-ch="{{ $ck }}" data-amount="{{ $n['budget']['to_fund'] }}">Use the budget</a>@endif
                                @if($ck === 'bank' && ($other = $budgetByBank->except($bankNeeds->pluck('id')->all())->sum('amount')) > 0)
                                    <div class="text-warning mt-1">GH₵ {{ number_format($other, 2) }} of it is for staff whose bank is not one of our accounts: add it to the bank that pays them.</div>
                                @endif
                                @if($ck === 'bank' && $n['budget']['free'] > 0)<div class="text-muted mt-1">Use the budget fills in each bank's whole budget. Take off what is already free.</div>@endif
                                @if(\App\Support\PayList::canSave(Auth::user()))
                                    <div class="form-check mt-1"><input class="form-check-input sf-join" type="checkbox" name="budget_to_list" value="{{ $month->format('Y-m') }}" id="toList{{ $ck }}" data-ch="{{ $ck }}" @checked(old('_token') ? old('budget_to_list') : true)>
                                        <label class="form-check-label" for="toList{{ $ck }}">After funding, put these guards on the pay list</label></div>
                                @endif
                            </div>
                        @endif
                        <div class="text-muted mt-1">
                            @if($ck === 'bank')
                                The salary money is already in the bank(s): choose which bank pays and how much this payment reserves. No cheque or cash, and nothing leaves the bank yet:
                                it is taken out as salaries are approved on the pay list. Whatever is not used is released when the payment is closed.
                                To put money into a salary bank, use <a href="{{ route('money.transfers.create') }}">Money › Transfers</a>.
                            @else
                                Either or both: <strong>use money already in the wallet</strong>, and/or <strong>top it up from a bank</strong> (each top-up is recorded as a transfer
                                into the wallet, under <a href="{{ route('money.transfers') }}">Money › Transfers</a>). The total is reserved in the wallet, and salaries are paid out of it as they are approved.
                            @endif
                        </div>
                    </div>
                @endforeach
            </div></div>

            {{-- Bank: what each salary bank has to pay, next to what it holds --}}
            <div class="card mb-3 sf-ch sf-ch-bank" @if($chSel !== 'bank') style="display:none" @endif>
                <div class="card-header py-2"><strong>Salary banks</strong> <span class="text-muted small">· pending salaries of staff paid into each bank</span></div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle" id="sfBankNeeds">
                        <thead><tr><th>Bank</th><th class="sf-num">Staff pending</th><th class="sf-num">Pending net (GH₵)</th><th class="sf-num">Balance (GH₵)</th><th class="sf-num">Reserved (GH₵)</th><th class="sf-num">Free (GH₵)</th><th class="sf-num">Short by</th><th></th></tr></thead>
                        <tbody>
                        @forelse($bankNeeds as $bn)
                            @php $short = max(0, $bn->pending - $bn->free); @endphp
                            <tr>
                                <td>{{ $bn->name }}</td>
                                <td class="sf-num">{{ number_format($bn->staff) }}</td>
                                <td class="sf-num">{{ number_format($bn->pending, 2) }}@isset($budgetByBank[$bn->id])<div class="small text-primary">budget {{ number_format($budgetByBank[$bn->id]->amount, 2) }}</div>@endisset</td>
                                <td class="sf-num">{{ number_format($bn->balance, 2) }}</td>
                                <td class="sf-num text-muted">{{ $bn->reserved > 0 ? number_format($bn->reserved, 2) : '–' }}</td>
                                <td class="sf-num fw-semibold">{{ number_format($bn->free, 2) }}</td>
                                <td class="sf-num {{ $short > 0 ? 'text-danger' : 'text-muted' }}">{{ $short > 0 ? number_format($short, 2) : '–' }}</td>
                                <td class="text-end">@if($bn->pending > 0)<a href="#" class="btn btn-sm btn-outline-primary py-0 sf-use" data-bank="{{ $bn->id }}" data-amount="{{ $bn->pending }}" data-budget="{{ $budgetByBank[$bn->id]->amount ?? 0 }}">Use</a>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-muted small">No bank account set up.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- MoMo: the wallet the money goes into --}}
            <div class="card mb-3 sf-ch sf-ch-momo" @if($chSel !== 'momo') style="display:none" @endif>
                <div class="card-body row g-3 align-items-end">
                    <div class="col-sm-5">
                        <label class="form-label small mb-1">Into MoMo wallet</label>
                        <select name="wallet_id" id="sfWallet" class="form-select">
                            @if($wallets->count() !== 1)<option value="">{{ $wallets->isEmpty() ? 'No MoMo wallet set up' : 'Choose wallet…' }}</option>@endif
                            @foreach($wallets as $w)
                                <option value="{{ $w->id }}" @selected((string) $walletSel === (string) $w->id)>{{ $w->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-7 small text-muted" id="sfWalletBal"></div>
                    <div class="col-12"><hr class="my-1"></div>
                    <div class="col-sm-5">
                        <label class="form-label small mb-1 fw-semibold" for="sfWalletAmt">1 · Use money already in the wallet</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text">GH₵</span>
                            <input type="number" step="0.01" min="0" name="wallet_amount" id="sfWalletAmt" class="form-control sf-num" value="{{ old('wallet_amount') }}" placeholder="0.00">
                        </div>
                        <div class="small text-warning" id="sfWalletShort"></div>
                    </div>
                    <div class="col-sm-7 small text-muted">Nothing moves: this money is reserved in the wallet for these salaries. Leave it empty if the wallet has none.</div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header py-2"><strong class="sf-ch sf-ch-bank" @if($chSel !== 'bank') style="display:none" @endif>Paid from bank</strong><strong class="sf-ch sf-ch-momo" @if($chSel !== 'momo') style="display:none" @endif>2 · Top up the wallet from a bank <span class="fw-normal text-muted">(optional)</span></strong>
                    <span class="text-muted small">· one line per bank<span class="sf-ch sf-ch-momo" @if($chSel !== 'momo') style="display:none" @endif>; each line is recorded as a transfer into the wallet. Leave empty to use only the wallet.</span></span></div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle" id="lines">
                        <thead><tr><th style="width:38%">Bank</th><th>Reference <span class="text-muted fw-normal">(optional)</span></th><th class="sf-num" style="width:20%">Amount (GH₵)</th><th></th></tr></thead>
                        <tbody>
                        @foreach($old as $i => $l)
                            <tr class="sf-line">
                                <td><select name="lines[{{ $i }}][bank_id]" class="form-select form-select-sm sf-bank" data-value="{{ $l['bank_id'] ?? '' }}"></select><div class="small text-muted sf-bal"></div></td>
                                <td><input type="text" name="lines[{{ $i }}][reference]" class="form-control form-control-sm sf-ref" value="{{ $l['reference'] ?? '' }}" maxlength="60"></td>
                                <td><input type="number" step="0.01" min="0" name="lines[{{ $i }}][amount]" class="form-control form-control-sm sf-num sf-amt" value="{{ $l['amount'] ?? '' }}"><div class="small text-warning sf-short"></div></td>
                                <td class="text-end"><button type="button" class="btn btn-sm btn-link text-danger sf-del" title="Remove">&times;</button></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="card-body py-2 d-flex flex-wrap align-items-center gap-3">
                    <a type="button" class="btn btn-sm btn-outline-secondary" id="sfAdd"><i class="bx bx-plus"></i> Add bank</a>
                    <input type="text" name="notes" class="form-control form-control-sm" style="max-width:320px" placeholder="Note (optional)" value="{{ old('notes') }}">
                    <div class="ms-auto text-end"><div class="small text-muted">Total for this payment</div><div class="sf-total">GH₵ <span id="sfTotal">0.00</span></div></div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary" id="sfSubmit"><i class="bx bx-check me-1"></i>Fund payment</button>
        </form>
    </div>
    @endsection

    @section('scripts')
    <script>
    (function () {
        var sources = @json($sourcesJs);
        var wallets = @json($walletsJs);
        var form = document.getElementById('fundForm');
        var body = document.querySelector('#lines tbody');
        var walletSel = document.getElementById('sfWallet');
        var fmt = function (n) { return Number(n).toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
        var channel = function () { return (form.querySelector('[name=channel]:checked') || {}).value || 'bank'; };
        var wallet = function () { return wallets.find(function (w) { return String(w.id) === String(walletSel.value); }); };
        // MoMo lines: the bank accounts, plus the chosen wallet itself (money already in it).
        var list = function () { return channel() === 'momo' ? sources.momo : sources.bank; };
        var walletAmt = document.getElementById('sfWalletAmt');
        var find = function (id) { return list().find(function (x) { return String(x.id) === String(id); }); };

        function fill(tr) {
            var bank = tr.querySelector('.sf-bank'), keep = bank.value || bank.dataset.value, l = list();
            bank.innerHTML = '<option value="">' + (l.length ? 'Choose bank…' : 'No bank account set up') + '</option>'
                + l.map(function (b) { return '<option value="' + b.id + '">' + b.name + '</option>'; }).join('');
            bank.value = l.some(function (b) { return String(b.id) === String(keep); }) ? keep : '';
            tr.querySelector('.sf-ref').placeholder = channel() === 'momo' ? 'Transfer reference' : 'Bank batch / instruction no.';
            check(tr);
        }
        function check(tr) {
            var b = find(tr.querySelector('.sf-bank').value), amt = parseFloat(tr.querySelector('.sf-amt').value || 0);
            tr.querySelector('.sf-bal').textContent = b ? 'Free GH₵ ' + fmt(b.free) + (b.free < b.balance - 0.004 ? ' (balance ' + fmt(b.balance) + ', rest reserved)' : '') : '';
            tr.querySelector('.sf-short').textContent = b && amt - b.free > 0.004
                ? 'More than the GH₵ ' + fmt(b.free) + ' the system shows free. You can still fund; please update the balance before the next salary payment.' : '';
        }
        function walletUse() { return channel() === 'momo' && walletAmt ? parseFloat(walletAmt.value || 0) : 0; }
        function checkWallet() {
            var w = wallet(), amt = walletUse(), out = document.getElementById('sfWalletShort');
            if (out) { out.textContent = w && amt - w.free > 0.004 ? 'More than the GH₵ ' + fmt(w.free) + ' the system shows free in the wallet. You can still fund; please update its balance before the next salary payment.' : ''; }
        }
        function total() {
            var t = walletUse(); body.querySelectorAll('.sf-amt').forEach(function (i) { t += parseFloat(i.value || 0); });
            document.getElementById('sfTotal').textContent = fmt(t);
            return t;
        }
        function renumber() {
            body.querySelectorAll('tr.sf-line').forEach(function (tr, i) {
                tr.querySelectorAll('[name]').forEach(function (el) { el.name = el.name.replace(/lines\[\d+\]/, 'lines[' + i + ']'); });
            });
        }
        function addLine() {
            var tr = body.querySelector('tr.sf-line').cloneNode(true);
            tr.querySelectorAll('input').forEach(function (i) { i.value = ''; });
            tr.querySelectorAll('select').forEach(function (s) { s.dataset.value = ''; s.value = ''; });
            body.appendChild(tr); renumber(); fill(tr); total();
            return tr;
        }
        function showChannel() {
            document.querySelectorAll('.sf-ch').forEach(function (d) { d.style.display = d.classList.contains('sf-ch-' + channel()) ? '' : 'none'; });
            document.querySelectorAll('.sf-join').forEach(function (r) { r.disabled = r.dataset.ch !== channel(); });
            body.querySelectorAll('tr.sf-line').forEach(fill);
            walletBal();
        }
        function walletBal() {
            checkWallet();
            var w = wallet();
            document.getElementById('sfWalletBal').textContent = w ? w.name + ' holds GH₵ ' + fmt(w.balance) + (w.free < w.balance - 0.004 ? ', of which GH₵ ' + fmt(w.free) + ' is free' : '') + '.' : '';
        }

        body.querySelectorAll('tr.sf-line').forEach(fill);
        form.querySelectorAll('[name=channel]').forEach(function (r) { r.addEventListener('change', showChannel); });
        if (walletSel) { walletSel.addEventListener('change', function () { body.querySelectorAll('tr.sf-line').forEach(fill); walletBal(); }); }
        body.addEventListener('change', function (e) { if (e.target.matches('.sf-bank')) { check(e.target.closest('tr')); } });
        body.addEventListener('input', function (e) { if (e.target.matches('.sf-amt')) { check(e.target.closest('tr')); total(); } });
        body.addEventListener('click', function (e) {
            if (e.target.matches('.sf-del') && body.querySelectorAll('tr.sf-line').length > 1) { e.target.closest('tr').remove(); renumber(); total(); }
        });
        document.getElementById('sfAdd').addEventListener('click', addLine);
        if (walletAmt) {
            walletAmt.addEventListener('input', function () { checkWallet(); total(); });
        }
        // "Use" on a salary bank: put it on a line with what it can pay.
        document.querySelectorAll('.sf-use').forEach(function (a) {
            a.addEventListener('click', function (e) { e.preventDefault(); useBank(a, a.dataset.amount); });
        });
        function useBank(a, amount) {
                var tr = Array.prototype.find.call(body.querySelectorAll('tr.sf-line'), function (r) { return r.querySelector('.sf-bank').value === a.dataset.bank; })
                    || Array.prototype.find.call(body.querySelectorAll('tr.sf-line'), function (r) { return !r.querySelector('.sf-bank').value; })
                    || addLine();
                tr.querySelector('.sf-bank').value = a.dataset.bank;
                tr.querySelector('.sf-amt').value = Number(amount).toFixed(2);
                check(tr); total();
        }
        // "Use the budget": each salary bank's budget on its own line, or the MoMo budget from the wallet.
        document.querySelectorAll('.sf-budget').forEach(function (b) {
            b.addEventListener('click', function (e) {
                e.preventDefault();
                if (b.dataset.ch === 'momo') {
                    if (walletAmt) { walletAmt.value = Number(b.dataset.amount).toFixed(2); checkWallet(); total(); }
                    return;
                }
                document.querySelectorAll('.sf-use').forEach(function (a) { if (parseFloat(a.dataset.budget) > 0) { useBank(a, a.dataset.budget); } });
            });
        });
        form.addEventListener('submit', function (e) {
            var moved = total() - walletUse();
            if (total() <= 0) {
                e.preventDefault();
                alert(channel() === 'momo' ? 'Enter how much to use from the wallet, or add a bank to top it up from.' : 'Add a bank and an amount.');
                return;
            }
            var msg = channel() === 'momo'
                ? 'Reserve GH₵ ' + fmt(total()) + ' in the MoMo wallet for these salaries?'
                    + (walletUse() > 0 ? '\n· GH₵ ' + fmt(walletUse()) + ' already in the wallet' : '')
                    + (moved > 0 ? '\n· GH₵ ' + fmt(moved) + ' moved in from the bank (recorded as a transfer)' : '')
                : 'Reserve GH₵ ' + fmt(total()) + ' in the salary bank(s) for this payment? Nothing leaves the bank until salaries are approved.';
            if (!confirm(msg)) { e.preventDefault(); }
        });
        showChannel(); total();
        @if(request()->boolean('budget') && ! old('_token'))
        // Opened from the salary budget: filled in, to check and fund.
        (function () { var b = document.querySelector('.sf-budget[data-ch="' + channel() + '"]'); if (b) { b.click(); } })();
        @endif
    })();
    </script>
    @endsection
</x-sales-dashboard>
