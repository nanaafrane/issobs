<x-sales-dashboard>

    @section('side_nav')
        @include('partials.bank_side_nav')
    @endsection

    @section('css')
    <style>
        .cq-num { font-variant-numeric: tabular-nums; white-space: nowrap; text-align: right; }
        .cq-tile { border-left: 3px solid var(--bs-primary, #696cff); }
        .cq-tile.due { border-left-color: var(--bs-danger, #ff3e1d); }
        .cq-tile.soon { border-left-color: var(--bs-warning, #ffab00); }
        .cq-tile.pending { border-left-color: var(--bs-secondary, #8592a3); }
        tr.cq-overdue td:first-child { box-shadow: inset 3px 0 0 var(--bs-danger, #ff3e1d); }
        tr.cq-today td:first-child { box-shadow: inset 3px 0 0 var(--bs-warning, #ffab00); }
        tr.cq-pending td { color: var(--bs-secondary-color, #8592a3); }
        .cq-group td { background: var(--bs-light, #f5f5f9); font-weight: 600; font-size: .8rem; text-transform: uppercase; letter-spacing: .03em; }
        .cq-bar { position: sticky; bottom: 0; z-index: 5; background: var(--bs-body-bg, #fff); border-top: 1px solid var(--bs-border-color, #d9dee3); }
    </style>
    @endsection

    @section('content')
    @php
        $gh = fn ($v) => number_format((float) $v, 2);
        $groups = [
            'overdue' => ['Overdue: planned before today', 'cq-overdue'],
            'today' => ['Deposit today', 'cq-today'],
            'soon' => ['Next 7 days', ''],
            'later' => ['Later', ''],
        ];
        $ready = $inHand->where('approved', true);
        $pending = $inHand->where('approved', false);
    @endphp
    <div class="container-xxl flex-grow-1 container-p-y">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
            <div>
                <h3 class="text-primary mb-1"><i class="bx bx-money me-1"></i> Cheques</h3>
                <div class="text-muted small">Cheques received on receipts stay <strong>in hand</strong> until they are marked deposited; only then are they added to the bank, on the day they were deposited.</div>
            </div>
            @if($fields->count() > 1)
            <form method="GET">
                <label class="form-label small mb-0" for="field">Field office</label>
                @if($type)<input type="hidden" name="type" value="{{ $type }}">@endif
                <select class="form-select form-select-sm" id="field" name="field" onchange="this.form.submit()">
                    <option value="">All offices</option>
                    @foreach($fields as $f)<option value="{{ $f->id }}" @selected($fieldId === $f->id)>{{ $f->name }}</option>@endforeach
                </select>
            </form>
            @endif
        </div>

        @include('flash-messages')
        @include('partials.client_type_bar', ['typeCounts' => $typeCounts, 'typeSplit' => $typeSplit, 'key' => 'cheque_amount', 'label' => 'In hand'])
        @if($errors->any())
            <div class="alert alert-danger">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
        @endif

        <div class="row g-3 mb-3">
            <div class="col-6 col-lg-3"><div class="card cq-tile"><div class="card-body py-3">
                <div class="small text-muted">In hand</div>
                <div class="fs-5 fw-bold">GH&#8373; {{ $gh($totals['in_hand']) }}</div>
                <div class="small text-muted">{{ $totals['in_hand_cnt'] }} {{ \Illuminate\Support\Str::plural('cheque', $totals['in_hand_cnt']) }} · not in any bank balance yet</div>
            </div></div></div>
            <div class="col-6 col-lg-3"><div class="card cq-tile due"><div class="card-body py-3">
                <div class="small text-muted">To deposit now</div>
                <div class="fs-5 fw-bold {{ $totals['due_cnt'] ? 'text-danger' : '' }}">GH&#8373; {{ $gh($totals['due']) }}</div>
                <div class="small text-muted">{{ $totals['due_cnt'] }} due today or earlier @if($totals['overdue_cnt'])· <span class="text-danger">{{ $totals['overdue_cnt'] }} overdue</span>@endif</div>
            </div></div></div>
            <div class="col-6 col-lg-3"><div class="card cq-tile soon"><div class="card-body py-3">
                <div class="small text-muted">Next 7 days</div>
                <div class="fs-5 fw-bold">GH&#8373; {{ $gh($totals['week']) }}</div>
                <div class="small text-muted">{{ $totals['week_cnt'] }} {{ \Illuminate\Support\Str::plural('cheque', $totals['week_cnt']) }}</div>
            </div></div></div>
            <div class="col-6 col-lg-3"><div class="card cq-tile pending"><div class="card-body py-3">
                <div class="small text-muted">Awaiting head-office approval</div>
                <div class="fs-5 fw-bold">GH&#8373; {{ $gh($totals['pending']) }}</div>
                <div class="small text-muted">{{ $totals['pending_cnt'] }} · can be deposited once approved</div>
            </div></div></div>
        </div>

        <ul class="nav nav-tabs" role="tablist">
            <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#cq-hand" type="button" role="tab">In hand <span class="badge bg-label-primary ms-1">{{ $inHand->count() }}</span></button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#cq-done" type="button" role="tab">Deposited since {{ $since->format('d M') }} <span class="badge bg-label-secondary ms-1">{{ $deposited->count() }}</span></button></li>
        </ul>

        <div class="tab-content p-0">
            {{-- ===== In hand ===== --}}
            <div class="tab-pane fade show active" id="cq-hand" role="tabpanel">
                <div class="card border-top-0 rounded-top-0">
                    <div class="table-responsive">
                        <table class="table table-sm mb-0 align-middle" id="cq-table">
                            <thead>
                                <tr>
                                    <th style="width:2rem">@if($can['deposit'] || $can['reschedule'])<input type="checkbox" class="form-check-input" id="cq-all" title="Tick every cheque that can be deposited" aria-label="Tick all">@endif</th>
                                    <th>Deposit on</th>
                                    <th>Cheque date</th>
                                    <th>Receipt</th>
                                    <th>Client</th>
                                    <th>Office</th>
                                    <th>Cheque no.</th>
                                    <th>Drawn on</th>
                                    <th>Into (our bank)</th>
                                    <th class="text-end">Amount (GH&#8373;)</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                            @foreach($groups as $key => [$title, $cls])
                                @php $rows = $ready->where('due', $key); @endphp
                                @continue($rows->isEmpty())
                                <tr class="cq-group"><td colspan="11">{{ $title }} · {{ $rows->count() }} · GH&#8373; {{ $gh($rows->sum('cheque_amount')) }}</td></tr>
                                @foreach($rows as $c)
                                    @include('banks.partials.cheque_row', ['c' => $c, 'cls' => $cls, 'selectable' => true])
                                @endforeach
                            @endforeach
                            @if($pending->isNotEmpty())
                                <tr class="cq-group"><td colspan="11">Awaiting head-office approval · {{ $pending->count() }} · GH&#8373; {{ $gh($pending->sum('cheque_amount')) }}</td></tr>
                                @foreach($pending as $c)
                                    @include('banks.partials.cheque_row', ['c' => $c, 'cls' => 'cq-pending', 'selectable' => false])
                                @endforeach
                            @endif
                            </tbody>
                        </table>
                    </div>
                    @if($inHand->isEmpty())
                        <div class="card-body text-center text-muted">No cheques in hand. Cheques appear here when a receipt paid by cheque is saved.</div>
                    @endif

                    @if($ready->isNotEmpty() && ($can['deposit'] || $can['reschedule']))
                    <div class="cq-bar card-body py-3">
                        <div class="d-flex flex-wrap align-items-end gap-3">
                            <div class="me-auto">
                                <div class="small text-muted">Ticked</div>
                                <div class="fw-bold"><span id="cq-count">0</span> · GH&#8373; <span id="cq-total">0.00</span></div>
                            </div>
                            @if($can['deposit'])
                            <form method="POST" action="{{ route('cheques.deposit') }}" class="d-flex flex-wrap align-items-end gap-2 js-cq-form" id="cq-deposit-form">
                                @csrf
                                {!! \App\Support\SubmissionGuard::field() !!}
                                <div>
                                    <label class="form-label small mb-0" for="deposit_day">Deposited on</label>
                                    <input type="date" class="form-control form-control-sm" id="deposit_day" name="deposit_day" value="{{ old('deposit_day', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required>
                                </div>
                                <div>
                                    <label class="form-label small mb-0" for="bank_id">Into</label>
                                    <select class="form-select form-select-sm" id="bank_id" name="bank_id">
                                        <option value="">The bank on each receipt</option>
                                        @foreach($banks as $b)<option value="{{ $b->id }}">{{ $b->name }}@if($b->acc_number) — {{ $b->acc_number }}@endif</option>@endforeach
                                    </select>
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm" disabled><i class="bx bx-check-double me-1"></i>Mark deposited</button>
                            </form>
                            @endif
                            @if($can['reschedule'])
                            <form method="POST" action="{{ route('cheques.reschedule') }}" class="d-flex flex-wrap align-items-end gap-2 js-cq-form" id="cq-reschedule-form">
                                @csrf
                                <div>
                                    <label class="form-label small mb-0" for="reschedule_day">Plan for</label>
                                    <input type="date" class="form-control form-control-sm" id="reschedule_day" name="reschedule_day" value="{{ old('reschedule_day', now()->addDay()->toDateString()) }}" required>
                                </div>
                                <button type="submit" class="btn btn-outline-secondary btn-sm" disabled><i class="bx bx-calendar me-1"></i>Reschedule</button>
                            </form>
                            @endif
                        </div>
                    </div>
                    @endif
                </div>
            </div>

            {{-- ===== Deposited ===== --}}
            <div class="tab-pane fade" id="cq-done" role="tabpanel">
                <div class="card border-top-0 rounded-top-0">
                    <div class="table-responsive">
                        <table class="table table-sm mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th>Deposited on</th>
                                    <th>Receipt</th>
                                    <th>Client</th>
                                    <th>Office</th>
                                    <th>Cheque no.</th>
                                    <th>Drawn on</th>
                                    <th>Into (our bank)</th>
                                    <th class="text-end">Amount (GH&#8373;)</th>
                                    <th>Marked by</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                            @foreach($deposited as $c)
                                <tr>
                                    <td class="text-nowrap">{{ $c->cheque_deposited_on?->format('d M Y') }}</td>
                                    <td class="text-nowrap"><a href="{{ url('receipt/' . $c->id) }}">{{ receipt_no($c->id) }}</a></td>
                                    <td>{{ $c->client_name }}<x-client-type-badge :client="$c" /></td>
                                    <td>{{ $c->office }}</td>
                                    <td>{{ $c->cheque_reference }}</td>
                                    <td>{{ $c->cheque_bank }}</td>
                                    <td>{{ $c->into_bank }}</td>
                                    <td class="cq-num">{{ $gh($c->cheque_amount) }}</td>
                                    <td>{{ $c->deposited_by_name ?? '—' }}</td>
                                    <td class="text-end text-nowrap">
                                        @if($can['reverse'])
                                            <form method="POST" action="{{ route('cheques.undo', $c->id) }}" class="d-inline" onsubmit="return confirm('Take this cheque back out of {{ e($c->into_bank) }} and put it back in hand?')">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-secondary py-0">Undo</button>
                                            </form>
                                            @include('banks.partials.cheque_bounce_button', ['c' => $c])
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                            @if($deposited->isNotEmpty())
                            <tfoot><tr class="fw-bold"><td colspan="7">Total ({{ $deposited->count() }})</td><td class="cq-num">{{ $gh($deposited->sum('cheque_amount')) }}</td><td colspan="2"></td></tr></tfoot>
                            @endif
                        </table>
                    </div>
                    @if($deposited->isEmpty())<div class="card-body text-center text-muted">No cheques deposited since {{ $since->format('d M Y') }}.</div>@endif
                </div>
            </div>
        </div>
    </div>

    {{-- Bounced: one dialog, filled per cheque --}}
    <div class="modal fade" id="cq-bounce-modal" tabindex="-1" aria-hidden="true" aria-labelledby="cq-bounce-title">
        <div class="modal-dialog"><div class="modal-content">
            <form method="POST" id="cq-bounce-form">
                @csrf
                {!! \App\Support\SubmissionGuard::field() !!}
                <div class="modal-header"><h5 class="modal-title" id="cq-bounce-title">Cheque bounced</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body">
                    <p class="mb-2" id="cq-bounce-what"></p>
                    <p class="small text-muted mb-3">The receipt is voided as <strong>Cheque bounced</strong>: a full copy stays under Voided receipts, the invoices it paid are open again, and if the cheque was deposited the money is taken back out of the bank (dated today).</p>
                    <label class="form-label" for="bounce_reason">Why did it bounce?</label>
                    <input type="text" class="form-control" id="bounce_reason" name="bounce_reason" maxlength="300" placeholder="e.g. Insufficient funds" required>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Mark bounced</button>
                </div>
            </form>
        </div></div>
    </div>
    @endsection

    @section('scripts')
    <script>
        (function () {
            const boxes = () => Array.from(document.querySelectorAll('.js-cq-pick'));
            const fmt = v => v.toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            function refresh() {
                const picked = boxes().filter(b => b.checked);
                const count = document.getElementById('cq-count');
                if (count) count.textContent = picked.length;
                const total = document.getElementById('cq-total');
                if (total) total.textContent = fmt(picked.reduce((a, b) => a + Number(b.dataset.amount || 0), 0));
                document.querySelectorAll('.js-cq-form button[type=submit]').forEach(btn => { btn.disabled = picked.length === 0; });
                const all = document.getElementById('cq-all');
                if (all) { all.checked = picked.length > 0 && picked.length === boxes().length; all.indeterminate = picked.length > 0 && picked.length < boxes().length; }
            }
            document.addEventListener('change', e => {
                if (e.target.id === 'cq-all') boxes().forEach(b => { b.checked = e.target.checked; });
                if (e.target.id === 'cq-all' || e.target.classList.contains('js-cq-pick')) refresh();
            });
            // Each action form carries the ticked receipts.
            document.querySelectorAll('.js-cq-form').forEach(form => form.addEventListener('submit', () => {
                form.querySelectorAll('input[name="receipts[]"]').forEach(i => i.remove());
                boxes().filter(b => b.checked).forEach(b => {
                    const i = document.createElement('input');
                    i.type = 'hidden'; i.name = 'receipts[]'; i.value = b.value;
                    form.appendChild(i);
                });
            }));
            // Bounced dialog.
            document.addEventListener('click', e => {
                const btn = e.target.closest('.js-cq-bounce');
                if (!btn) return;
                const form = document.getElementById('cq-bounce-form');
                form.action = btn.dataset.action;
                document.getElementById('cq-bounce-what').textContent = btn.dataset.what;
                document.getElementById('bounce_reason').value = '';
                const modal = document.getElementById('cq-bounce-modal');
                if (window.bootstrap?.Modal) { window.bootstrap.Modal.getOrCreateInstance(modal).show(); }
                else { modal.classList.add('show'); modal.style.display = 'block'; }
            });
            refresh();
        })();
    </script>
    @endsection
</x-sales-dashboard>
