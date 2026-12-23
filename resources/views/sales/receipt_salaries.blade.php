<x-sales-dashboard>

    @section('side_nav')
        @include('partials.receipt_side_nav')
    @endsection

    @section('css')
    <style>
        .ps-num { font-variant-numeric: tabular-nums; white-space: nowrap; }
        .ps-table td, .ps-table th { vertical-align: middle; }
        .ps-table tr.ps-shift td { background: var(--bs-light, #f5f5f9); font-weight: 600; font-size: .8rem; text-transform: uppercase; letter-spacing: .03em; }
        .ps-table tr.ps-no td:not(.ps-note-cell) { opacity: .5; }
        .ps-table input[type=number] { max-width: 130px; text-align: right; margin-left: auto; }
    </style>
    @endsection

    @section('content')
    @php
        // Pay salary with a receipt that is already saved (App\Services\Receipts\ReceiptSalaries::reassign).
        $money = fn ($v) => number_format((float) $v, 2);
        $oldPick = (array) old('pay_salary.pick', []);
        $oldAmount = (array) old('pay_salary.amount', []);
        $hasOld = session()->hasOldInput();
    @endphp
    <div class="container-xxl flex-grow-1 container-p-y">
        <x-back-link :href="route('receipt.show', $receipt->id)" :label="'Receipt ' . receipt_no($receipt->id)" />
        <h3 class="mb-1 text-primary"><i class="bx bx-user-check me-2"></i> Pay salary with receipt {{ receipt_no($receipt->id) }}</h3>
        <p class="text-muted mb-4">{{ $client->business_name ?: $client->name }} · {{ $client->field?->name }} · received {{ $receipt->receipt_month ? \Carbon\Carbon::parse($receipt->receipt_month)->format('d M Y') : $receipt->created_at?->format('d M Y') }}</p>

        @include('flash-messages')
        @if ($errors->any())
            <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif

        <div class="alert alert-info small">
            The client paid guards at its location their salary and deducted it from this payment. Tick them here and check what the client paid each one (a guard who also worked at another location keeps a balance, paid through the pay list): that is paid with this receipt
            (no bank or MoMo money goes out for them) and show as <strong>Paid with receipts</strong> under Salary payments.
            The receipt's money and what it pays on its invoices do not change: the salaries become part of its deduction, so this also works for an invoice
            that is already paid and money already deposited.
        </div>

        <div class="row g-4">
            <div class="col-xl-8">
                <div class="card">
                    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <h5 class="mb-0">Guards at {{ $client->business_name ?: $client->name }}</h5>
                        <form method="GET" action="{{ route('receipt.salaries.edit', $receipt->id) }}" class="d-flex align-items-center gap-2">
                            <label class="form-label mb-0 small" for="psMonthPick">Salary month</label>
                            <select class="form-select form-select-sm" id="psMonthPick" name="month" style="width:auto" onchange="this.form.submit()">
                                @foreach($salaryMonths as $ym => $label)
                                    <option value="{{ $ym }}" @selected($ym === $month->format('Y-m'))>{{ $label }}</option>
                                @endforeach
                            </select>
                        </form>
                    </div>
                    @if($otherMonths)
                        <div class="alert alert-warning m-3 mb-0 py-2 small">This receipt pays {{ $otherMonths }} {{ $otherMonths === 1 ? 'salary' : 'salaries' }} of another month. Saving for {{ $month->format('F Y') }} replaces them (they go back to pending).</div>
                    @endif
                    <form method="POST" action="{{ route('receipt.salaries.save', $receipt->id) }}" id="psForm">
                        @csrf
                        {!! \App\Support\SubmissionGuard::field() !!}
                        <input type="hidden" name="pay_salary[month]" value="{{ $month->format('Y-m') }}">
                        <div class="table-responsive">
                            <table class="table table-sm ps-table mb-0">
                                <thead><tr>
                                    <th style="width:2rem"><input type="checkbox" class="form-check-input" id="psAll" title="Tick every guard that can be paid"></th>
                                    <th>Guard</th><th>Salary</th><th class="text-end">Net salary</th><th class="text-end">Paid by client</th>
                                </tr></thead>
                                <tbody>
                                    @php $shift = false; @endphp
                                    @forelse($guards as $g)
                                        @if($g->shift !== $shift)
                                            @php $shift = $g->shift; @endphp
                                            <tr class="ps-shift"><td colspan="5">{{ $shift ? $shift . ' shift' : 'Shift not set' }}</td></tr>
                                        @endif
                                        @php
                                            $ticked = $hasOld ? isset($oldPick[$g->key]) : $g->checked;
                                            $amount = ($oldAmount[$g->key] ?? ($g->amount !== null ? number_format((float) $g->amount, 2, '.', '') : ''));
                                        @endphp
                                        <tr class="{{ $g->pickable ? '' : 'ps-no' }}">
                                            <td>@if($g->pickable)<input type="checkbox" class="form-check-input ps-pick" name="pay_salary[pick][{{ $g->key }}]" value="1" @checked($ticked)>@endif</td>
                                            <td><strong>{{ $g->name }}</strong> <span class="text-muted small">{{ $g->staff_no }}</span>
                                                @if($g->elsewhere)<span class="badge bg-label-info" title="This salary is under another client">other client</span>@endif
                                                @if($g->note)<div class="small text-muted ps-note-cell">{{ $g->note }}</div>@endif</td>
                                            <td>
                                                @if(! $g->salary_id)<span class="badge bg-label-warning">not generated</span>
                                                @elseif($g->state === 'mine')<span class="badge bg-label-primary">paid with this receipt</span>
                                                @elseif($g->state === 'open')<span class="badge bg-label-secondary">{{ $g->status }}</span>
                                                @else<span class="badge bg-label-dark">{{ $g->state === 'paid' ? 'paid' : ($g->state === 'rejected' ? 'rejected' : 'other receipt') }}</span>@endif
                                            </td>
                                            <td class="text-end ps-num">{{ $g->net !== null ? $money($g->net) : '–' }}</td>
                                            <td>@if($g->pickable)<input type="number" step="0.01" min="0" class="form-control form-control-sm ps-amount" name="pay_salary[amount][{{ $g->key }}]" value="{{ $amount }}" @if($g->max !== null) data-max="{{ number_format($g->max, 2, '.', '') }}" title="What the client paid him. Less than his net if he also worked at another location." @else placeholder="amount" @endif><div class="small text-end ps-left"></div>@endif</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="text-muted small">No guard was posted at this client in {{ $month->format('F Y') }}.</td></tr>
                                    @endforelse
                                </tbody>
                                <tfoot><tr><th colspan="4" class="text-end">Salaries paid by the client <span class="fw-normal text-muted" id="psCount"></span></th><th class="text-end ps-num" id="psTotal">0.00</th></tr></tfoot>
                            </table>
                        </div>
                        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div class="alert alert-danger py-2 small mb-0" id="psOver" style="display:none"></div>
                            <button type="submit" class="btn btn-primary ms-auto" data-loading><i class="bx bx-check-circle me-1"></i> Save</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="col-xl-4">
                <div class="card">
                    <div class="card-body">
                        <h6>Deductions on this receipt</h6>
                        <dl class="row small mb-0">
                            @foreach($allocations as $a)
                                <dt class="col-7 fw-normal">{{ invoice_no($a->invoice_id) }} · {{ $a->invoice?->invoice_month?->format('M Y') }}</dt>
                                <dd class="col-5 text-end ps-num">{{ $money($a->deduction_amount) }}</dd>
                            @endforeach
                            <dt class="col-7">Total deductions</dt><dd class="col-5 text-end ps-num"><strong>{{ $money($deductions) }}</strong></dd>
                            <dt class="col-7 fw-normal">of which salaries now</dt><dd class="col-5 text-end ps-num">{{ $money($receipt->salary_amount) }}</dd>
                        </dl>
                        <hr>
                        <p class="small text-muted mb-0">The salaries ticked must fit within the deductions. If the client deducted salaries that were recorded as money received,
                            or the deduction is too small, edit the receipt instead (while its money is not deposited), or record the salaries on a new receipt for what the invoice still owes.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @endsection

    @section('scripts')
    <script>
    $(function () {
        const limit = {{ json_encode(round($deductions, 2)) }};
        const r2 = n => Math.round((parseFloat(n) || 0) * 100) / 100;
        const fmt = n => r2(n).toLocaleString('en-GH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        function sync() {
            let t = 0, n = 0;
            $('.ps-pick').each(function () {
                const $a = $(this).closest('tr').find('.ps-amount');
                $a.prop('disabled', !this.checked);
                if (this.checked) { t += r2($a.val()); n++; }
                // Paid in part: the balance stays with payroll. More than he is owed: not allowed.
                if ($a.data('max') !== undefined) {
                    const left = r2(r2($a.data('max')) - r2($a.val()));
                    const show = this.checked && Math.abs(left) > 0.009;
                    $a.siblings('.ps-left').toggle(show).toggleClass('text-danger', left < 0).toggleClass('text-muted', left >= 0)
                        .text(show ? (left > 0 ? 'Balance ' + fmt(left) + ' stays with payroll' : fmt(-left) + ' more than he is owed') : '');
                }
            });
            t = r2(t);
            $('#psTotal').text(fmt(t));
            $('#psCount').text(n ? '(' + n + ' guard' + (n === 1 ? '' : 's') + ')' : '');
            const over = r2(t - limit);
            $('#psOver').toggle(over > 0.009).text(over > 0.009 ? 'The salaries are ' + fmt(over) + ' more than the deductions on this receipt (' + fmt(limit) + ').' : '');
            const $p = $('.ps-pick');
            $('#psAll').prop('checked', $p.length > 0 && $p.filter(':checked').length === $p.length);
            return { t, n, over };
        }
        $(document).on('change', '.ps-pick', sync);
        $(document).on('input', '.ps-amount', sync);
        $('#psAll').on('change', function () { $('.ps-pick').prop('checked', this.checked); sync(); });
        $('#psForm').on('submit', function (e) {
            const s = sync();
            if (s.over > 0.009) { e.preventDefault(); alert($('#psOver').text()); return; }
            if (!confirm(s.n ? 'Pay the salary of ' + s.n + ' guard(s) (GH₵ ' + fmt(s.t) + ') with this receipt?' : 'Save with no guard? Any salary this receipt paid goes back to pending.')) e.preventDefault();
        });
        sync();
    });
    </script>
    @endsection
</x-sales-dashboard>
