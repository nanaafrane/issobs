<x-sales-dashboard>

    @section('side_nav')
        @include('partials.receipt_side_nav')
    @endsection

    @section('css')
    <style>
        .mi-num { font-variant-numeric: tabular-nums; white-space: nowrap; }
        .mi-table td, .mi-table th { vertical-align: middle; }
        .mi-table input[type=number] { min-width: 105px; text-align: right; }
        .mi-table tr.mi-off td:not(:first-child) { opacity: .45; }
        .mi-table tr.mi-paid .mi-remaining { color: var(--bs-success, #71dd37); font-weight: 600; }
        .mi-summary { position: sticky; top: 90px; }
        .mi-summary dl { display: grid; grid-template-columns: 1fr auto; gap: .35rem .75rem; margin: 0; }
        .mi-summary dt { font-weight: 400; color: var(--bs-secondary-color, #8592a3); }
        .mi-summary dd { margin: 0; text-align: right; }
        .mi-summary .mi-big { font-size: 1.35rem; font-weight: 600; }
        .mi-credit-box { border: 1px dashed var(--bs-warning, #ffab00); border-radius: .5rem; padding: .75rem; }
        .mi-mode-row { border-left: 3px solid var(--bs-primary, #696cff); padding-left: .75rem; margin-bottom: 1rem; }
        .ps-table td, .ps-table th { vertical-align: middle; }
        .ps-table tr.ps-shift td { background: var(--bs-light, #f5f5f9); font-weight: 600; font-size: .8rem; text-transform: uppercase; letter-spacing: .03em; }
        .ps-table tr.ps-no td:not(.ps-note-cell) { opacity: .5; }
        .ps-table input[type=number] { max-width: 130px; text-align: right; margin-left: auto; }
        .mi-sal { color: var(--bs-info, #03c3ec); }
    </style>
    @endsection

    @section('content')
    @php
        // The same screen creates a receipt and edits one ($editing).
        $editing = $editing ?? null;
        $prefill = $prefill ?? [];
        $creditUsed = (float) ($creditUsed ?? 0);
        $creditLines = $creditLines ?? collect();
        $val = fn (string $field, $default = null) => old($field, $editing ? $editing->{$field} : $default);
        $amt = fn ($v) => (float) $v > 0 ? number_format((float) $v, 2, '.', '') : null;
        // The WHT / VAT switches are on when the receipt being edited has WHT / VAT on any invoice,
        // and keep their state after a validation error.
        $prefilled = fn (string $k) => collect($prefill)->contains(fn ($r) => (float) ($r[$k] ?? 0) > 0);
        $whtOn = session()->hasOldInput() ? old('apply_wht') === '1' : ($editing && $prefilled('wht'));
        $vatOn = session()->hasOldInput() ? old('apply_vat') === '1' : ($editing && $prefilled('vat7'));
        // Pay salary with this receipt (App\Services\Receipts\ReceiptSalaries).
        $salaryMonths = $salaryMonths ?? [];
        $salaryPrefill = $salaryPrefill ?? ['on' => false, 'month' => array_key_first($salaryMonths)];
        $salaryOn = session()->hasOldInput() ? in_array(old('pay_salary.on'), ['1', 'on'], true) : (bool) $salaryPrefill['on'];
        $salaryMonth = old('pay_salary.month', $salaryPrefill['month']);
    @endphp
    <div class="container-xxl flex-grow-1 container-p-y">
        @if($editing)
            <x-back-link :href="route('receipt.show', $editing->id)" :label="'Receipt ' . receipt_no($editing->id)" />
        @else
            <x-back-link :href="route('receipt.index')" label="Receipts" />
        @endif
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <h3 class="mb-0 text-primary">
                <i class="icon-base bx bx-receipt text-primary me-2"></i> Receipt
                <i class="icon-base bx bx-right-arrow-alt mx-1 text-muted"></i>
                @if($editing) {{ receipt_no($editing->id) }} <i class="icon-base bx bx-right-arrow-alt mx-1 text-muted"></i> Edit @else New @endif
            </h3>
            @unless($editing)
            <a href="{{ url('receipt/create') }}" class="btn btn-outline-secondary btn-sm">
                <i class="bx bx-list-ul me-1"></i> Unpaid invoices list
            </a>
            @endunless
        </div>

        @include('flash-messages')

        @if ($errors->any())
            <div class="alert alert-danger">
                <strong>Please fix the following:</strong>
                <ul class="mb-0 mt-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if($editing)
        <div class="alert alert-info d-flex flex-wrap gap-2 align-items-start">
            <i class="bx bx-info-circle mt-1"></i>
            <div>
                Editing receipt <strong>{{ receipt_no($editing->id) }}</strong> of {{ $editing->created_at?->format('d M Y') }}.
                Amounts below are what it pays now; outstanding figures exclude this receipt, so you can move money between invoices or change the payment.
                Saving re-applies it from scratch — other receipts on the same invoices are not affected.
                @if($editing->coll_status) Approval stays as it is ({{ $editing->coll_status }}). @endif
            </div>
        </div>
        @else
        {{-- Step 1: choose the client --}}
        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" action="{{ route('receipt.multi.create') }}" id="clientForm" class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label" for="clientFilter">Find client</label>
                        <input type="search" id="clientFilter" class="form-control" placeholder="Type name, business or office…">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="client_id">Client <small class="text-muted">({{ $clients->count() }} with unpaid invoices)</small></label>
                        <select name="client_id" id="client_id" class="form-select" required>
                            <option value="" disabled {{ $client ? '' : 'selected' }}>Choose the client who is paying…</option>
                            @foreach($clients as $c)
                                <option value="{{ $c->id }}" {{ $client?->id === $c->id ? 'selected' : '' }}>
                                    {{ $c->business_name ?: $c->name }}@if($c->business_name && $c->name !== $c->business_name) — {{ $c->name }}@endif · {{ $c->field?->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2 d-grid">
                        <button class="btn btn-primary" type="submit">Load invoices</button>
                    </div>
                </form>
            </div>
        </div>
        @endif

        @if($client)
        <form method="POST" action="{{ $editing ? route('receipt.update', $editing->id) : route('receipt.multi.store') }}" enctype="multipart/form-data" id="multiForm" @unless($editing) data-draft="receipt:{{ $client->id }}" data-draft-label="Receipt from {{ $client->business_name ?: $client->name }}" @endunless>
            @csrf
            @if($editing) @method('PUT') @endif
            {!! \App\Support\SubmissionGuard::field() !!}
            <input type="hidden" name="client_id" value="{{ $client->id }}">

            <div class="row g-4">
                <div class="col-xl-8">

                    {{-- Step 2: which invoices this payment covers --}}
                    <div class="card mb-4">
                        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div>
                                <h5 class="mb-0">Invoices to pay</h5>
                                <small class="text-muted">Tick the invoices this payment covers. Money is applied oldest first; type an amount to override.</small>
                            </div>
                            <div class="d-flex flex-wrap gap-3 align-items-center">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" id="applyWht" name="apply_wht" value="1" @checked($whtOn)>
                                    <label class="form-check-label" for="applyWht">{{ $wht_rate->wht_rate * 100 }}% WHT</label>
                                </div>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" id="applyVat" name="apply_vat" value="1" @checked($vatOn)>
                                    <label class="form-check-label" for="applyVat">7% VAT</label>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-primary" id="autoAllocate">
                                    <i class="bx bx-shuffle me-1"></i> Auto-allocate
                                </button>
                            </div>
                        </div>

                        @if($invoices->isEmpty())
                            <div class="card-body">
                                <p class="mb-0 text-muted">This client has no unpaid invoices{{ $editing ? ' for this receipt to pay' : '' }}. You can still record the money as an <strong>advance payment</strong>: fill in the payment below and tick “Keep the extra as client credit”.</p>
                            </div>
                        @else
                        <div class="table-responsive">
                            <table class="table table-sm mi-table mb-0">
                                <thead>
                                    <tr>
                                        <th><input type="checkbox" class="form-check-input" id="selectAll" title="Select all"></th>
                                        <th>Invoice</th>
                                        <th>Month</th>
                                        <th>Due</th>
                                        <th class="text-end">Total</th>
                                        <th class="text-end">Outstanding</th>
                                        <th class="text-end">WHT</th>
                                        <th class="text-end">7% VAT</th>
                                        <th class="text-end" title="Other deductions, plus the salaries the client paid guards (Pay salary below)">Deduction</th>
                                        <th class="text-end">Amount applied</th>
                                        <th class="text-end">Left to pay</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($invoices as $inv)
                                        @php
                                            $outstanding = max(0, round((float) $inv->total - (float) $inv->settled_sum, 2));
                                            // Standard WHT / 7% VAT for the invoice (or, for an invoice brought from the old system,
                                            // what was still to be withheld), less what earlier receipts already withheld,
                                            // so a second part payment does not deduct the tax twice.
                                            ['wht' => $whtFull, 'vat7' => $vatFull] = $inv->expectedWithholding($wht_rate->wht_rate);
                                            $whtDefault = max(0, round($whtFull - (float) $inv->wht_taken, 2));
                                            $vatDefault = max(0, round($vatFull - (float) $inv->vat_taken, 2));
                                            $key = 'invoices.' . $inv->id;
                                            // Ticked after a validation error if it was ticked, or when the screen was opened from this invoice
                                            // (editing: the invoices this receipt pays).
                                            $checked = old('_token') ? old($key . '.selected') === '1' : in_array($inv->id, $preselected ?? [], true);
                                            $pre = $prefill[$inv->id] ?? [];
                                        @endphp
                                        <tr class="mi-row {{ $checked ? '' : 'mi-off' }}"
                                            data-id="{{ $inv->id }}"
                                            data-outstanding="{{ $outstanding }}"
                                            data-wht="{{ $whtDefault }}"
                                            data-vat="{{ $vatDefault }}"
                                            >
                                            <td><input type="checkbox" class="form-check-input mi-pick" name="invoices[{{ $inv->id }}][selected]" value="1" {{ $checked ? 'checked' : '' }}></td>
                                            <td><strong>{{ invoice_no($inv->id) }}</strong>@if($inv->isOpening() && $inv->legacy_number)<br><span class="small text-muted">old {{ $inv->legacy_number }}</span>@endif<br>
                                                @if($editing && isset($prefill[$inv->id]))<span class="badge bg-label-primary">on this receipt</span>
                                                @else<span class="badge bg-label-{{ $inv->status === 'uncompleted' ? 'warning' : 'danger' }}">{{ $inv->status === 'uncompleted' ? 'part paid' : 'unpaid' }}</span>@endif</td>
                                            <td>{{ $inv->invoice_month?->format('M Y') }}</td>
                                            <td class="small {{ $inv->due_date && $inv->due_date->isPast() ? 'text-danger' : '' }}">{{ $inv->due_date?->format('d M Y') }}</td>
                                            <td class="text-end mi-num">{{ number_format($inv->total, 2) }}</td>
                                            <td class="text-end mi-num"><strong>{{ number_format($outstanding, 2) }}</strong></td>
                                            <td><input type="number" step="0.01" min="0" class="form-control form-control-sm mi-wht" name="invoices[{{ $inv->id }}][wht]" value="{{ old($key . '.wht', $amt($pre['wht'] ?? 0)) }}" placeholder="0.00"
                                                @if((float) $inv->wht_taken > 0) title="GH₵{{ number_format($inv->wht_taken, 2) }} WHT already withheld on this invoice" @endif></td>
                                            <td><input type="number" step="0.01" min="0" class="form-control form-control-sm mi-vat" name="invoices[{{ $inv->id }}][vat7]" value="{{ old($key . '.vat7', $amt($pre['vat7'] ?? 0)) }}" placeholder="0.00"
                                                @if((float) $inv->vat_taken > 0) title="GH₵{{ number_format($inv->vat_taken, 2) }} VAT already withheld on this invoice" @endif></td>
                                            <td><input type="number" step="0.01" min="0" class="form-control form-control-sm mi-ded" name="invoices[{{ $inv->id }}][deduction]" value="{{ old($key . '.deduction', $amt($pre['deduction'] ?? 0)) }}" placeholder="0.00">
                                                <div class="small text-end text-info mi-sal-line" style="display:none">incl. salaries <span class="mi-sal">0.00</span></div>
                                                {{-- How much of this deduction is salaries paid by client (kept by the form across a reload; not saved). --}}
                                                <input type="hidden" class="mi-sal-held" name="invoices[{{ $inv->id }}][salary_held]" value="{{ old($key . '.salary_held', (float) ($pre['salary'] ?? 0)) }}"></td>
                                            <td><input type="number" step="0.01" min="0" class="form-control form-control-sm mi-applied" name="invoices[{{ $inv->id }}][applied]" value="{{ old($key . '.applied', isset($pre['applied']) ? number_format((float) $pre['applied'], 2, '.', '') : null) }}" placeholder="auto"></td>
                                            <td class="text-end mi-num mi-remaining">{{ number_format($outstanding, 2) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="card-body pt-3">
                            <label class="form-label" for="description">Deduction description <small class="text-muted">(only if you entered deductions)</small></label>
                            <input type="text" class="form-control" name="description" id="description" value="{{ $val('description') }}" placeholder="e.g. Penalty for late guard posting">
                        </div>
                        @endif
                    </div>

                    {{-- Pay salary: the client paid guards at its location out of this payment --}}
                    <div class="card mb-4" id="paySalaryCard">
                        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" id="paySalaryOn" name="pay_salary[on]" value="1" @checked($salaryOn)>
                                    <label class="form-check-label fw-semibold" for="paySalaryOn">Pay salary</label>
                                </div>
                                <small class="text-muted">The client paid guards at its location their salary and deducted it from this payment.</small>
                            </div>
                            <div class="ps-body d-flex align-items-center gap-2" @unless($salaryOn) style="display:none !important" @endunless>
                                <label class="form-label mb-0 small" for="paySalaryMonth">Salary month</label>
                                <select class="form-select form-select-sm" id="paySalaryMonth" name="pay_salary[month]" style="width:auto">
                                    @foreach($salaryMonths as $ym => $label)
                                        <option value="{{ $ym }}" @selected($ym === $salaryMonth)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="ps-body" @unless($salaryOn) style="display:none" @endunless>
                            <div class="card-body pb-2 small text-muted">
                                Guards posted at {{ $client->business_name ?: $client->name }} in the month, by shift. A generated salary starts at its net
                                (earnings and deductions already on it): type less if the client paid only part, because the guard also worked at another location. The balance is paid through the pay list. Not generated yet: type what the client paid; it is matched when the month's salaries are generated.
                                The ticked guards are paid with this receipt: no bank or MoMo money goes out for them.
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm ps-table mb-0">
                                    <thead><tr>
                                        <th style="width:2rem"><input type="checkbox" class="form-check-input" id="psAll" title="Tick every guard that can be paid"></th>
                                        <th>Guard</th><th>Salary</th><th class="text-end">Net salary</th><th class="text-end">Paid by client</th>
                                    </tr></thead>
                                    <tbody id="psRows"><tr><td colspan="5" class="text-muted small">Loading guards…</td></tr></tbody>
                                    <tfoot><tr><th colspan="4" class="text-end">Salaries paid by the client <span class="fw-normal text-muted" id="psCount"></span></th><th class="text-end mi-num" id="psTotal">0.00</th></tr></tfoot>
                                </table>
                            </div>
                            <div class="alert alert-danger m-3 py-2 small" id="psOver" style="display:none"></div>
                        </div>
                    </div>

                    {{-- Step 3: the money received, once --}}
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0">Payment received</h5>
                            <small class="text-muted">Enter the money once — it is shared across the ticked invoices.</small>
                        </div>
                        <div class="card-body">
                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label for="from" class="form-label">FROM</label>
                                    <input type="text" name="from" id="from" class="form-control" value="{{ $val('from', $client->name) }}" placeholder="Full name of payer" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="receipt_month" class="form-label">RECEIPT DATE</label>
                                    <input type="date" name="receipt_month" id="receipt_month" class="form-control" value="{{ old('receipt_month', $editing?->receipt_month ? \Carbon\Carbon::parse($editing->receipt_month)->toDateString() : now()->toDateString()) }}" required>
                                </div>
                            </div>

                            <label class="form-label d-block">MODE <small class="text-muted">(tick one or more)</small></label>
                            @php
                                $modeInputId = fn ($name) => 'mode_' . str_replace(' ', '_', strtolower($name));
                                // Editing: the modes saved on the receipt (older receipts may have them in another case,
                                // or not as a list), and any mode that has an amount on it.
                                $editingModes = [];
                                if ($editing) {
                                    $rawMode = $editing->mode ?? json_decode((string) $editing->getRawOriginal('mode'), true) ?? $editing->getRawOriginal('mode');
                                    $editingModes = is_array($rawMode) ? $rawMode : preg_split('/\s*,\s*/', (string) $rawMode, -1, PREG_SPLIT_NO_EMPTY);
                                    foreach (['cash' => 'cash_amount', 'momo' => 'momo_amount', 'cheque' => 'cheque_amount', 'transfer' => 'transfer_amount', 'other payments' => 'other_payment_amnt'] as $mk => $mf) {
                                        if ((float) $editing->{$mf} > 0) {
                                            $editingModes[] = $mk;
                                        }
                                    }
                                }
                                $selectedModes = array_map(fn ($v) => strtolower(trim((string) $v)), (array) old('mode', $editingModes));
                            @endphp
                            <div class="d-flex flex-wrap gap-4 mb-3">
                                @foreach ($mode as $m)
                                    <div class="form-check">
                                        <input type="checkbox" name="mode[]" id="{{ $modeInputId($m->name) }}" class="form-check-input mi-mode" value="{{ $m->name }}" {{ in_array(strtolower(trim($m->name)), $selectedModes, true) ? 'checked' : '' }}>
                                        <label class="form-check-label" for="{{ $modeInputId($m->name) }}">{{ $m->name }}</label>
                                    </div>
                                @endforeach
                            </div>

                            <div id="cashrow" class="mi-mode-row" style="display:none">
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label for="cash_amount" class="form-label">CASH AMOUNT</label>
                                        <input type="number" step="0.01" min="0" name="cash_amount" id="cash_amount" class="form-control mi-money" value="{{ $val('cash_amount') }}" placeholder="GH&#8373;">
                                    </div>
                                </div>
                            </div>

                            <div id="momorow" class="mi-mode-row" style="display:none">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label for="momo_transactin_id" class="form-label">MOMO TRANSACTION ID <span class="text-muted fw-normal">(optional)</span></label>
                                        <input type="text" name="momo_transactin_id" id="momo_transactin_id" class="form-control" value="{{ $val('momo_transactin_id') }}">
                                    </div>
                                    <div class="col-md-3">
                                        <label for="momo_amount" class="form-label">MOMO AMOUNT</label>
                                        <input type="number" step="0.01" min="0" name="momo_amount" id="momo_amount" class="form-control mi-money" value="{{ $val('momo_amount') }}" placeholder="GH&#8373;">
                                    </div>
                                    @php
                                        $wallets = $wallets ?? collect();
                                        $walletSel = (string) old('momo_to_bank_id', $editing?->momo_to_bank_id ?? ($editing ? '' : ($wallets->count() === 1 ? $wallets->first()->id : '')));
                                    @endphp
                                    @if($wallets->isNotEmpty() || $editing?->momo_to_bank_id)
                                    <div class="col-md-3">
                                        <label for="momo_to_bank_id" class="form-label">PAID INTO (OUR MOMO WALLET)</label>
                                        <select name="momo_to_bank_id" id="momo_to_bank_id" class="form-select @error('momo_to_bank_id') is-invalid @enderror">
                                            <option value="">Select wallet…</option>
                                            @foreach($wallets as $w)
                                                <option value="{{ $w->id }}" @selected($walletSel === (string) $w->id)>{{ $w->name }}@if($w->acc_number) — {{ $w->acc_number }}@endif</option>
                                            @endforeach
                                        </select>
                                        <small class="text-muted d-block">Credited to the wallet when saved; withdrawn to the bank later at Bank Deposit.</small>
                                        @error('momo_to_bank_id')<span class="invalid-feedback d-block"><strong>{{ $message }}</strong></span>@enderror
                                    </div>
                                    @endif
                                </div>
                            </div>

                            <div id="chequerow" class="mi-mode-row" style="display:none">
                                <div class="row g-3">
                                    <div class="col-md-3">
                                        <label for="cheque_reference" class="form-label">CHEQUE NO. / REF</label>
                                        <input type="text" name="cheque_reference" id="cheque_reference" class="form-control" value="{{ $val('cheque_reference') }}">
                                    </div>
                                    <div class="col-md-3">
                                        <label for="cheque_amount" class="form-label">CHEQUE AMOUNT</label>
                                        <input type="number" step="0.01" min="0" name="cheque_amount" id="cheque_amount" class="form-control mi-money" value="{{ $val('cheque_amount') }}" placeholder="GH&#8373;">
                                    </div>
                                    <div class="col-md-3">
                                        <label for="cheque_bank" class="form-label">DRAWN ON (PAYER'S BANK)</label>
                                        <input type="text" name="cheque_bank" id="cheque_bank" class="form-control" value="{{ $val('cheque_bank') }}" placeholder="e.g. GCB">
                                    </div>
                                    <div class="col-md-3">
                                        @include('partials.receipt_bank_select', ['name' => 'cheque_to_bank_id', 'label' => 'PAID INTO (OUR BANK)', 'banks' => $banks, 'selected' => $editing?->cheque_to_bank_id])
                                    </div>
                                    @php
                                        $chequeDeposited = $editing && $editing->cheque_status === \App\Models\Receipt::CHEQUE_DEPOSITED;
                                        $dateVal = fn ($f) => old($f, $editing?->{$f} ? \Carbon\Carbon::parse($editing->{$f})->toDateString() : null);
                                    @endphp
                                    <div class="col-md-3">
                                        <label for="cheque_date" class="form-label">DATE ON THE CHEQUE</label>
                                        <input type="date" name="cheque_date" id="cheque_date" class="form-control" value="{{ $dateVal('cheque_date') }}">
                                        <div class="form-text">For a post-dated cheque, the date written on it.</div>
                                    </div>
                                    <div class="col-md-3">
                                        <label for="cheque_deposit_on" class="form-label">TO BE DEPOSITED ON</label>
                                        @if($chequeDeposited)
                                            <input type="text" class="form-control" value="Deposited {{ $editing->cheque_deposited_on?->format('d M Y') }}" disabled>
                                            <div class="form-text">Already in the bank (Accounts › Cheques).</div>
                                        @else
                                            <input type="date" name="cheque_deposit_on" id="cheque_deposit_on" class="form-control" value="{{ $dateVal('cheque_deposit_on') }}" data-touched="{{ $dateVal('cheque_deposit_on') ? 1 : 0 }}">
                                            <div class="form-text">The cheque stays <em>in hand</em> until it is marked deposited on the Cheques page; it can be rescheduled.</div>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <div id="transferrow" class="mi-mode-row" style="display:none">
                                <div class="row g-3">
                                    <div class="col-md-3">
                                        <label for="transfer_reference" class="form-label">TRANSFER REF</label>
                                        <input type="text" name="transfer_reference" id="transfer_reference" class="form-control" value="{{ $val('transfer_reference') }}">
                                    </div>
                                    <div class="col-md-3">
                                        <label for="transfer_amount" class="form-label">TRANSFER AMOUNT</label>
                                        <input type="number" step="0.01" min="0" name="transfer_amount" id="transfer_amount" class="form-control mi-money" value="{{ $val('transfer_amount') }}" placeholder="GH&#8373;">
                                    </div>
                                    <div class="col-md-3">
                                        <label for="transfer_bank" class="form-label">FROM (PAYER'S BANK)</label>
                                        <input type="text" name="transfer_bank" id="transfer_bank" class="form-control" value="{{ $val('transfer_bank') }}" placeholder="e.g. Ecobank">
                                    </div>
                                    <div class="col-md-3">
                                        @include('partials.receipt_bank_select', ['name' => 'transfer_to_bank_id', 'label' => 'RECEIVED INTO (OUR BANK)', 'banks' => $banks, 'selected' => $editing?->transfer_to_bank_id])
                                    </div>
                                </div>
                            </div>

                            <div id="otherpayrow" class="mi-mode-row" style="display:none">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label for="other_payment_descri" class="form-label">OTHER PAYMENT DESCRIPTION</label>
                                        <input type="text" name="other_payment_descri" id="other_payment_descri" class="form-control" value="{{ $val('other_payment_descri') }}">
                                    </div>
                                    <div class="col-md-4">
                                        <label for="other_payment_amnt" class="form-label">AMOUNT</label>
                                        <input type="number" step="0.01" min="0" name="other_payment_amnt" id="other_payment_amnt" class="form-control mi-money" value="{{ $val('other_payment_amnt') }}" placeholder="GH&#8373;">
                                    </div>
                                </div>
                            </div>

                            <div class="row g-3 mt-1">
                                <div class="col-md-6">
                                    <label for="image" class="form-label">{{ $editing?->image ? 'Replace attached cheque / slip' : 'Attach cheque / slip' }} <small class="text-muted">(jpg/png, max 2MB)</small></label>
                                    <input type="file" name="image" id="image" class="form-control" accept="image/png, image/jpeg">
                                    @if($editing?->image)<small class="text-muted">Current: <a href="{{ asset('storage/' . $editing->image) }}" target="_blank" rel="noopener">view attachment</a> — kept unless you choose a new file.</small>@endif
                                </div>
                                @if($assign_staff->isNotEmpty())
                                <div class="col-md-6">
                                    <label for="staff" class="form-label">ASSIGN TO (for approval)</label>
                                    <select name="staff" id="staff" class="form-select" required>
                                        <option value="" disabled {{ old('staff') ? '' : 'selected' }}>Choose…</option>
                                        @foreach($assign_staff as $u)
                                            <option value="{{ $u->id }}" {{ old('staff') == $u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Live summary --}}
                <div class="col-xl-4">
                    <div class="mi-summary">
                        <div class="card mb-3">
                            <div class="card-body">
                                <h5 class="mb-1">{{ $client->business_name ?: $client->name }}</h5>
                                <p class="text-muted small mb-3">{{ $client->name }} · {{ $client->phone_number }} · {{ $client->field?->name }}</p>
                                {{-- What the ticked invoices still owe, less what the client takes off, = what we should receive. --}}
                                <dl>
                                    <dt>Invoices ticked (owing)</dt><dd class="mi-num" id="sumOwing">0.00</dd>
                                    <dt class="sum-tax">Less WHT + VAT</dt><dd class="mi-num sum-tax" id="sumTax">0.00</dd>
                                    <dt class="sum-ded">Less deductions</dt><dd class="mi-num sum-ded" id="sumDed">0.00</dd>
                                    <dt class="ps-sum" style="display:none">Less salaries paid by client</dt><dd class="mi-num ps-sum mi-sal" id="sumSalaries" style="display:none">0.00</dd>
                                    <dt class="border-top pt-1"><strong>To receive</strong></dt><dd class="mi-num border-top pt-1"><strong id="sumExpected">0.00</strong></dd>
                                </dl>
                                <dl class="mt-3">
                                    <dt>Money received</dt><dd class="mi-num mi-big" id="sumMoney">0.00</dd>
                                    <dt class="sum-res" style="display:none">Less used on other invoices</dt><dd class="mi-num sum-res" id="sumReserved" style="display:none">0.00</dd>
                                    <dt></dt><dd class="small" id="sumStatus"></dd>
                                    <dt>Invoices ticked / fully paid</dt><dd class="mi-num" id="sumCount">0 / 0</dd>
                                </dl>
                                <div class="mi-credit-box mt-3" id="creditBox" style="display:none">
                                    <div class="d-flex justify-content-between"><span>Not applied to any invoice</span><strong class="mi-num" id="sumUnapplied">0.00</strong></div>
                                    <div class="form-check mt-2 mb-0">
                                        <input class="form-check-input" type="checkbox" name="keep_credit" value="1" id="keep_credit" {{ old('_token') ? (old('keep_credit') ? 'checked' : '') : ($editing && (float) $editing->unapplied_amount > 0 ? 'checked' : '') }}>
                                        <label class="form-check-label" for="keep_credit">Keep the extra as client credit (advance)</label>
                                    </div>
                                    <small class="text-muted d-block mt-1">It stays on this receipt and can be applied to the client's next invoices from the receipt page.</small>
                                </div>
                                <div class="alert alert-danger mt-3 mb-0 py-2" id="overBox" style="display:none">
                                    More is applied than was received{{ $creditUsed > 0 ? ' (after the credit already used)' : '' }}. Lower an amount or add the missing payment.
                                </div>
                                @if($creditUsed > 0)
                                <div class="border rounded p-2 mt-3 small">
                                    <div class="d-flex justify-content-between"><span>Credit already applied to other invoices</span><strong class="mi-num">{{ number_format($creditUsed, 2) }}</strong></div>
                                    <div class="text-muted">
                                        @foreach($creditLines as $cl){{ invoice_no($cl->invoice_id) }} {{ number_format($cl->amount_applied, 2) }}@if(! $loop->last), @endif @endforeach
                                        — stays applied. The money received must still cover it.
                                    </div>
                                </div>
                                @endif
                            </div>
                        </div>

                        @if($creditReceipts->isNotEmpty())
                        <div class="card mb-3 border border-warning">
                            <div class="card-body">
                                <h6 class="mb-2"><i class="bx bx-wallet text-warning me-1"></i> Client already has credit</h6>
                                <p class="small text-muted mb-2">Use it before taking new money — open the receipt and click “Apply credit”.</p>
                                <ul class="list-unstyled mb-0 small">
                                    @foreach($creditReceipts as $cr)
                                    <li class="d-flex justify-content-between">
                                        <a href="{{ route('receipt.show', $cr->id) }}">{{ receipt_no($cr->id) }}</a>
                                        <span class="mi-num">GH&#8373; {{ number_format($cr->unapplied_amount, 2) }}</span>
                                    </li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                        @endif

                        @if(! $editing && ($errors->has('duplicate') || old('confirm_duplicate')))
                        <div class="alert alert-warning mb-3" id="duplicateBox">
                            <strong><i class="bx bx-error me-1"></i> Possible repeat</strong>
                            <div class="small mt-1">{{ $errors->first('duplicate') ?: 'You confirmed this is a separate payment.' }}</div>
                            <div class="form-check mt-2 mb-0">
                                <input class="form-check-input" type="checkbox" name="confirm_duplicate" value="1" id="confirm_duplicate" {{ old('confirm_duplicate') ? 'checked' : '' }}>
                                <label class="form-check-label" for="confirm_duplicate">Yes, record it as a separate payment</label>
                            </div>
                        </div>
                        @endif
                        <button type="submit" class="btn btn-primary w-100" id="submitBtn" data-loading>
                            <i class="bx bx-check-circle me-1"></i> {{ $editing ? 'Save changes to ' . receipt_prefix() . $editing->id : 'Generate one receipt' }}
                        </button>
                    </div>
                </div>
            </div>
        </form>
        @endif
    </div>
    @endsection

    @section('scripts')
    <script>
    $(function () {
        // ---- cheque: planned deposit day follows the cheque / receipt date until typed in ----
        const $depositOn = $('#cheque_deposit_on');
        function suggestDepositDay() {
            if (!$depositOn.length || $depositOn.attr('data-touched') === '1') return;
            const days = [$('#cheque_date').val(), $('#receipt_month').val()].filter(Boolean).sort();
            if (days.length) $depositOn.val(days[days.length - 1]);
        }
        $depositOn.on('input change', function () { $(this).attr('data-touched', this.value ? '1' : '0'); });
        $('#cheque_date, #receipt_month').on('change', function () {
            const chequeDay = $('#cheque_date').val();
            $depositOn.attr('min', chequeDay || null);
            if (chequeDay && $depositOn.val() && $depositOn.val() < chequeDay) $depositOn.attr('data-touched', '0');
            suggestDepositDay();
        });
        $depositOn.attr('min', $('#cheque_date').val() || null);
        suggestDepositDay();

        // ---- client picker: type to filter, choose to load ----
        const $clientSelect = $('#client_id');
        const allOptions = $clientSelect.find('option').clone();
        $('#clientFilter').on('input', function () {
            const q = this.value.toLowerCase().trim();
            const current = $clientSelect.val();
            $clientSelect.empty().append(allOptions.filter(function () {
                return !this.value || !q || this.text.toLowerCase().includes(q);
            }).clone());
            $clientSelect.val(current);
        });
        $clientSelect.on('change', function () { if (this.value) $('#clientForm').trigger('submit'); });

        if (!$('#multiForm').length) return;

        // ---- payment modes: show the row of each ticked mode ----
        const modes = {
            'cash': { row: '#cashrow', required: ['#cash_amount'] },
            'momo': { row: '#momorow', required: ['#momo_amount'].concat($('#momo_to_bank_id option').length > 1 ? ['#momo_to_bank_id'] : []) },
            'cheque': { row: '#chequerow', required: ['#cheque_reference', '#cheque_amount', '#cheque_bank', '#cheque_to_bank_id'] },
            'transfer': { row: '#transferrow', required: ['#transfer_reference', '#transfer_amount', '#transfer_bank', '#transfer_to_bank_id'] },
            'other payments': { row: '#otherpayrow', required: ['#other_payment_descri', '#other_payment_amnt'] },
        };
        function syncModes(clear) {
            $('.mi-mode').each(function () {
                const cfg = modes[this.value];
                if (!cfg) return;
                const on = this.checked;
                $(cfg.row).toggle(on);
                cfg.required.forEach(sel => {
                    $(sel).prop('required', on);
                    if (!on && clear) $(sel).val('');
                });
            });
        }
        $('.mi-mode').on('change', function () { syncModes(true); recalc(); });
        syncModes(false);

        // Editing: credit from this receipt already applied to other invoices must stay covered.
        const reserved = {{ json_encode(round($creditUsed, 2)) }};
        const editing = {{ $editing ? 'true' : 'false' }};

        // ---- allocation maths (mirrors App\Services\Receipts\ReceiptAllocator) ----
        const r2 = n => Math.round((parseFloat(n) || 0) * 100) / 100;
        const fmt = n => r2(n).toLocaleString('en-GH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

        function moneyReceived() {
            let total = 0;
            $('.mi-mode:checked').each(function () {
                const cfg = modes[this.value];
                if (cfg) $(cfg.row).find('.mi-money').each(function () { total += r2(this.value); });
            });
            return r2(total);
        }

        function recalc(again) {
            const money = moneyReceived();
            const rows = $('.mi-row').toArray();

            // money already committed to amounts the user typed
            let explicit = 0;
            rows.forEach(tr => {
                const $tr = $(tr);
                if ($tr.find('.mi-pick').is(':checked') && $tr.find('.mi-applied').data('typed')) {
                    explicit += r2($tr.find('.mi-applied').val());
                }
            });
            let pool = Math.max(0, r2(money - reserved - explicit));

            let applied = 0, picked = 0, paid = 0;
            let owing = 0, tax = 0, otherDed = 0, salApplied = 0, toReceive = 0;
            // Salaries the client paid go into the Deduction of the ticked invoices, oldest first, on top
            // of any other deduction typed there (ReceiptSalaries::spread). Each row remembers the salaries
            // it holds (data-sal) so the other deduction is what is typed less those.
            const salaries = salaryTotal();
            let salaryPool = salaries;
            const psReadyNow = psReady();
            let unpinned = false;
            let over = [];
            rows.forEach(tr => {
                const $tr = $(tr);
                const on = $tr.find('.mi-pick').is(':checked');
                const outstanding = r2($tr.data('outstanding'));
                $tr.toggleClass('mi-off', !on);
                $tr.find('input[type=number]').prop('disabled', !on);

                const $held = $tr.find('.mi-sal-held');
                if (!on) {
                    $tr.find('.mi-remaining').text(fmt(outstanding));
                    $held.val(0);
                    $tr.find('.mi-sal-line').hide();
                    $tr.removeClass('mi-paid');
                    return;
                }
                picked++;
                const $ded = $tr.find('.mi-ded');
                if (psReadyNow) {
                    const held = r2($held.val());
                    const other = Math.max(0, r2(r2($ded.val()) - held));
                    const room = Math.max(0, r2(outstanding - r2($tr.find('.mi-wht').val()) - r2($tr.find('.mi-vat').val()) - other));
                    const sal = Math.min(room, salaryPool);
                    salaryPool = r2(salaryPool - sal);
                    if (sal !== held) {
                        $ded.val(r2(other + sal) > 0 ? r2(other + sal).toFixed(2) : '');
                        // The salaries changed what this invoice needs: its money is worked out again
                        // (an amount saved on the receipt or typed earlier no longer fits).
                        if ($tr.find('.mi-applied').data('typed')) { $tr.find('.mi-applied').data('typed', false); unpinned = true; }
                    }
                    $held.val(sal);
                }
                const sal = r2($held.val());
                $tr.find('.mi-sal').text(fmt(sal));
                $tr.find('.mi-sal-line').toggle(sal > 0);
                const t = r2(r2($tr.find('.mi-wht').val()) + r2($tr.find('.mi-vat').val()));
                const c = r2(t + r2($ded.val()));
                owing += outstanding; tax += t; salApplied += sal; otherDed += Math.max(0, r2(r2($ded.val()) - sal));
                toReceive += Math.max(0, r2(outstanding - c));
                const $applied = $tr.find('.mi-applied');
                let a;
                if ($applied.data('typed')) {
                    a = r2($applied.val());
                } else {
                    a = Math.min(Math.max(0, r2(outstanding - c)), pool);
                    pool = r2(pool - a);
                    $applied.val(a ? a.toFixed(2) : '');
                }
                const s = r2(a + c);
                const left = r2(outstanding - s);
                $tr.find('.mi-remaining').text(left < 0 ? 'over by ' + fmt(-left) : fmt(left));
                $tr.toggleClass('mi-paid', left <= 0.01 && left >= -0.01);
                $tr.find('.mi-remaining').toggleClass('text-danger', left < -0.01);
                if (left < -0.01) over.push($tr.find('.mi-pick').closest('td').text().trim().split(/\s+/)[0] + ' (' + fmt(-left) + ')');
                if (left <= 0.01) paid++;
                applied += a;
            });

            const unapplied = r2(money - reserved - applied);
            // Invoices owing − WHT/VAT − deductions − salaries paid by client = to receive; then the money.
            const neg = v => (r2(v) > 0 ? '− ' : '') + fmt(v);
            $('#sumOwing').text(fmt(owing));
            $('#sumTax').text(neg(tax));
            $('#sumDed').text(neg(otherDed));
            $('#sumSalaries').text(neg(salApplied));
            $('#sumExpected').text(fmt(toReceive));
            $('#sumMoney').text(fmt(money));
            $('#sumReserved').text(neg(reserved));
            $('.sum-res').toggle(reserved > 0.009);
            if (unpinned && !again) return recalc(true);
            const diff = r2(money - reserved - toReceive);
            const overApplied = r2(applied - (money - reserved));
            $('#sumStatus').html(picked === 0 ? ''
                : over.length ? '<span class="text-danger">More than owed on ' + $('<div>').text(over.join(', ')).html() + ': lower its Amount applied or press Auto-allocate</span>'
                : overApplied > 0.01 ? '<span class="text-danger">Amounts applied are ' + fmt(overApplied) + ' more than the money received: press Auto-allocate</span>'
                : Math.abs(diff) <= 0.01 ? '<span class="text-success">Matches: the invoice(s) are fully paid</span>'
                : diff < 0 ? '<span class="text-warning">' + fmt(-diff) + ' short: the invoice(s) stay part paid</span>'
                : '<span class="text-info">' + fmt(diff) + ' more than to receive</span>');
            $('#sumCount').text(picked + ' / ' + paid);
            $('#sumUnapplied').text(fmt(Math.max(0, unapplied)));
            $('#creditBox').toggle(unapplied > 0.009 || ($('.mi-row').length === 0 && money > 0));
            $('#overBox').toggle(unapplied < -0.009);
            $('.ps-sum').toggle(salApplied > 0);
            // The deduction description says what it is when it is only salaries.
            const $desc = $('#description');
            if (salaries > 0 && !$desc.val()) { $desc.val('Salaries paid by client').data('auto', true); }
            else if (salaries <= 0 && $desc.data('auto')) { $desc.val('').data('auto', false); }
            if (!psReadyNow) salaryPool = 0;
            $('#psOver').toggle(salaryPool > 0.009).text(salaryPool > 0.009
                ? 'The salaries (' + fmt(salaries) + ') are ' + fmt(salaryPool) + ' more than the ticked invoice(s) still owe. Tick the invoice(s) the client deducted them from.' : '');
        }

        // ---- Pay salary: guards of the client for the month (App\Services\Receipts\ReceiptSalaries) ----
        const psUrl = {!! json_encode(route('receipt.salaries.guards')) !!};
        const psClient = {{ (int) $client?->id }};   // 0 until a client is chosen
        const psReceipt = {{ $editing ? (int) $editing->id : 'null' }};
        // After a validation error: what was ticked and typed.
        let psOld = {!! json_encode(session()->hasOldInput() ? ['pick' => (array) old('pay_salary.pick', []), 'amount' => (array) old('pay_salary.amount', [])] : null) !!};
        const esc = t => $('<div>').text(t ?? '').html();

        // Salaries are written into the deductions only once the guard list is loaded (or Pay salary is
        // off), so a receipt being edited keeps its saved deductions while the list loads.
        var psLoaded = false;
        function psReady() { return !$('#paySalaryOn').is(':checked') || psLoaded; }
        function salaryTotal() {
            if (!$('#paySalaryOn').is(':checked')) return 0;
            let t = 0;
            $('.ps-pick:checked').each(function () { t += r2($(this).closest('tr').find('.ps-amount').val()); });
            return r2(t);
        }
        function psSync() {
            const on = $('#paySalaryOn').is(':checked');
            $('.ps-body').each(function () { this.style.setProperty('display', on ? '' : 'none', on ? '' : 'important'); });
            $('.ps-pick, .ps-amount').prop('disabled', !on);
            $('#paySalaryMonth').prop('disabled', !on);
            if (on) $('.ps-pick').each(function () { $(this).closest('tr').find('.ps-amount').prop('disabled', !this.checked); });
            const n = $('.ps-pick:checked').length;
            $('#psCount').text(n ? '(' + n + ' guard' + (n === 1 ? '' : 's') + ')' : '');
            $('#psTotal').text(fmt(salaryTotal()));
            // Paid in part: the balance stays with payroll. More than he is owed: not allowed.
            $('.ps-amount[data-max]').each(function () {
                const left = r2(r2($(this).data('max')) - r2(this.value));
                const show = on && !this.disabled && Math.abs(left) > 0.009;
                $(this).siblings('.ps-left').toggle(show).toggleClass('text-danger', left < 0).toggleClass('text-muted', left >= 0)
                    .text(show ? (left > 0 ? 'Balance ' + fmt(left) + ' stays with payroll' : fmt(-left) + ' more than he is owed') : '');
            });
            const $p = $('.ps-pick');
            $('#psAll').prop('checked', $p.length > 0 && $p.filter(':checked').length === $p.length);
        }
        function psLoad() {
            if (!$('#paySalaryOn').is(':checked')) { psSync(); recalc(); return; }
            psLoaded = false;
            $('#psRows').html('<tr><td colspan="5" class="text-muted small">Loading guards…</td></tr>');
            $.getJSON(psUrl, { client_id: psClient, month: $('#paySalaryMonth').val(), receipt_id: psReceipt || undefined }).done(function (d) {
                if (!d.guards.length) {
                    $('#psRows').html('<tr><td colspan="5" class="text-muted small">No guard was posted at this client in ' + esc(d.label) + '.</td></tr>');
                    psLoaded = true; psSync(); recalc(); return;
                }
                let h = '', shift = null;
                d.guards.forEach(g => {
                    if (g.shift !== shift) { shift = g.shift; h += '<tr class="ps-shift"><td colspan="5">' + esc(shift ? shift + ' shift' : 'Shift not set') + '</td></tr>'; }
                    const ticked = psOld ? !!psOld.pick[g.key] : g.checked;
                    const amount = psOld && psOld.amount[g.key] !== undefined ? psOld.amount[g.key] : (g.amount !== null ? g.amount.toFixed(2) : '');
                    const status = g.state === 'awaiting' || (g.state === 'mine' && !g.salary_id) ? '<span class="badge bg-label-warning">not generated</span>'
                        : g.state === 'mine' ? '<span class="badge bg-label-primary">paid with this receipt</span>'
                        : g.state === 'open' ? '<span class="badge bg-label-secondary">' + esc(g.status) + '</span>'
                        : '<span class="badge bg-label-dark">' + esc(g.state === 'paid' ? 'paid' : (g.state === 'rejected' ? 'rejected' : 'other receipt')) + '</span>';
                    h += '<tr class="' + (g.pickable ? '' : 'ps-no') + '" data-key="' + esc(g.key) + '">'
                        + '<td>' + (g.pickable ? '<input type="checkbox" class="form-check-input ps-pick" name="pay_salary[pick][' + esc(g.key) + ']" value="1"' + (ticked ? ' checked' : '') + '>' : '') + '</td>'
                        + '<td><strong>' + esc(g.name) + '</strong> <span class="text-muted small">' + esc(g.staff_no) + '</span>'
                        + (g.elsewhere ? ' <span class="badge bg-label-info" title="This salary is under another client">other client</span>' : '')
                        + (g.note ? '<div class="small text-muted ps-note-cell">' + esc(g.note) + '</div>' : '') + '</td>'
                        + '<td>' + status + '</td>'
                        + '<td class="text-end mi-num">' + (g.net !== null ? fmt(g.net) : '–') + '</td>'
                        + '<td>' + (g.pickable ? '<input type="number" step="0.01" min="0" class="form-control form-control-sm ps-amount" name="pay_salary[amount][' + esc(g.key) + ']" value="' + esc(amount) + '"' + (g.max !== null ? ' data-max="' + g.max.toFixed(2) + '" title="What the client paid him. Less than his net if he also worked at another location."' : ' placeholder="amount"') + '><div class="small text-end ps-left"></div>' : '') + '</td>'
                        + '</tr>';
                });
                $('#psRows').html(h);
                psOld = null;      // only the first list after an error
                psLoaded = true; psSync(); recalc();
            }).fail(function () {
                $('#psRows').html('<tr><td colspan="5" class="text-danger small">Could not load the guards. Check your connection and switch Pay salary off and on again.</td></tr>');
            });
        }
        $('#paySalaryOn').on('change', psLoad);
        $('#paySalaryMonth').on('change', function () { psOld = null; psLoad(); });
        $(document).on('change', '.ps-pick', function () { psSync(); recalc(); });
        $(document).on('input', '.ps-amount', function () { psSync(); recalc(); });
        $('#psAll').on('change', function () { $('.ps-pick').prop('checked', this.checked); psSync(); recalc(); });
        $('#description').on('input', function () { $(this).data('auto', false); });
        psSync();
        if ($('#paySalaryOn').is(':checked')) psLoad();

        // typing an amount pins it; clearing it hands the row back to auto
        $('.mi-applied').on('input', function () { $(this).data('typed', this.value !== ''); recalc(); });
        $('.mi-applied').each(function () { if (this.value !== '') $(this).data('typed', true); });
        $(document).on('input', '.mi-money, .mi-wht, .mi-vat, .mi-ded', recalc);
        $('.mi-pick').on('change', function () {
            const $tr = $(this).closest('tr');
            if (this.checked) {
                if ($('#applyWht').is(':checked') && !$tr.find('.mi-wht').val()) $tr.find('.mi-wht').val(r2($tr.data('wht')).toFixed(2));
                if ($('#applyVat').is(':checked') && !$tr.find('.mi-vat').val()) $tr.find('.mi-vat').val(r2($tr.data('vat')).toFixed(2));
            } else {
                $tr.find('input[type=number]').val('').data('typed', false);
                $tr.find('.mi-sal-held').val(0);
            }
            recalc();
        });
        $('#selectAll').on('change', function () {
            $('.mi-pick').prop('checked', this.checked).trigger('change');
        });
        // "Select all" shows ticked when every invoice is ticked (e.g. editing a receipt that pays them all).
        function syncSelectAll() {
            const $p = $('.mi-pick');
            $('#selectAll').prop('checked', $p.length > 0 && $p.filter(':checked').length === $p.length);
        }
        $(document).on('change', '.mi-pick', syncSelectAll);
        syncSelectAll();
        $('#autoAllocate').on('click', function () {
            $('.mi-applied').data('typed', false);
            recalc();
        });
        // WHT / VAT switches fill each ticked invoice with the standard amount (editable)
        $('#applyWht, #applyVat').on('change', function () {
            const isWht = this.id === 'applyWht';
            const on = this.checked;
            $('.mi-row').each(function () {
                const $tr = $(this);
                if (!$tr.find('.mi-pick').is(':checked')) return;
                const $in = $tr.find(isWht ? '.mi-wht' : '.mi-vat');
                $in.val(on ? r2($tr.data(isWht ? 'wht' : 'vat')).toFixed(2) : '');
            });
            recalc();
        });

        $('#multiForm').on('submit', function (e) {
            const salaries = salaryTotal();
            if (!$('.mi-mode:checked').length && salaries <= 0) {
                e.preventDefault();
                alert('Tick at least one payment mode.');
                return;
            }
            if (salaries > 0 && $('#psOver').is(':visible')) {
                e.preventDefault();
                alert($('#psOver').text());
                return;
            }
            const picked = $('.mi-pick:checked').length;
            const withSalaries = salaries > 0 ? ' and salaries of ' + $('.ps-pick:checked').length + ' guard(s) paid by the client (GH₵ ' + fmt(salaries) + ')' : '';
            const msg = editing
                ? 'Save the changes to this receipt (GH₵ ' + $('#sumMoney').text() + withSalaries + ', ' + picked + ' invoice(s))?'
                : picked
                ? 'Generate ONE receipt for GH₵ ' + $('#sumMoney').text() + withSalaries + ' covering ' + picked + ' invoice(s)?'
                : 'Record GH₵ ' + $('#sumMoney').text() + ' as an advance (client credit) with no invoice?';
            if (!confirm(msg)) e.preventDefault();
        });

        recalc();
    });
    </script>
    @endsection
</x-sales-dashboard>
