<x-sales-dashboard>
    
    @section('side_nav')
        @include('partials.receipt_side_nav')
    @endsection

    @section('css')
    <style>
        .receipt-show-page .card {
            border-radius: 1rem;
        }

        .receipt-show-page .card-body {
            padding: 1.4rem;
        }

        .receipt-show-page .receipt-header {
            border-bottom: 1px solid rgba(0, 0, 0, 0.08);
            margin-bottom: 1rem;
            padding-bottom: 0.75rem;
        }

        .receipt-show-page .receipt-summary-label {
            color: #6c757d;
            font-size: 0.95rem;
        }

        .receipt-show-page .receipt-summary-value {
            font-size: 1rem;
        }

        .receipt-show-page .receipt-status-badge {
            min-width: 90px;
        }

        .receipt-show-page .table-sm td {
            padding: 0.7rem 0.75rem;
        }

        .receipt-show-page .card.bg-light {
            border: 1px solid #e9ecef;
        }

        .receipt-show-page .btn-outline-secondary {
            min-width: 120px;
        }

        .receipt-show-page .offcanvas-body {
            padding-top: 0;
        }

        /* Credit/Master card style for cash amount */
        .receipt-show-page .cash-card {
            background: linear-gradient(135deg,#1e3c72 0%,#2a5298 100%);
            border: none;
            color: #fff;
            overflow: hidden;
            position: relative;
            box-shadow: 0 6px 18px rgba(28, 51, 84, 0.25);
        }

        .receipt-show-page .cash-card .amount-display {
            font-size: 1.35rem;
            font-weight: 700;
            letter-spacing: 0.6px;
        }

        .receipt-show-page .cash-card::after {
            content: '';
            position: absolute;
            right: -40px;
            top: -40px;
            width: 120px;
            height: 120px;
            background: rgba(255,255,255,0.06);
            transform: rotate(45deg);
            border-radius: 8px;
        }

        /* Generic payment card base */
        .receipt-show-page .payment-card {
            border: none;
            border-radius: 0.75rem;
            overflow: hidden;
            position: relative;
            color: #fff;
            box-shadow: 0 6px 18px rgba(0,0,0,0.12);
        }

        .receipt-show-page .payment-card .amount-display {
            font-size: 1.25rem;
            font-weight: 700;
            letter-spacing: 0.4px;
        }

        .receipt-show-page .payment-card.momo {
            background: linear-gradient(135deg,#ffd89b 0%,#19547b 100%);
            color: #1f2937;
        }

        .receipt-show-page .payment-card.transfer {
            background: linear-gradient(135deg,#4b5563 0%,#111827 100%);
        }

        .receipt-show-page .payment-card.cheque {
            background: linear-gradient(135deg,#4dd0e1 0%,#006064 100%);
        }

        .receipt-show-page .payment-card.other {
            background: linear-gradient(135deg,#6a11cb 0%,#2575fc 100%);
        }

        @media (max-width: 991px) {
            .receipt-show-page .receipt-header-actions {
                flex-direction: column;
                gap: 0.75rem;
                align-items: stretch;
            }
        }

    </style>
    @endsection

    @section('content')
        <div class="container-xxl flex-grow-1 container-p-y receipt-show-page">
            <x-back-link :href="route('receipt.index')" label="Receipts" />

            <div class="d-flex align-items-center justify-content-between mb-3 receipt-header">
                <div class="d-flex align-items-center">
                    <img src="{{asset('img/icons/brands/issobs.png')}}" alt="ISSOBS" width="48" class="me-3">
                    <div>
                        <h3 class="mb-0">Receipt # : {{ receipt_no($receipt->id) }} </h3>
                        <div class="text-muted small">Generated {{$receipt->created_at->format('F d, Y')}}</div>
                    </div>
                </div>
                @if(Auth::user()->canDo('receipts.void'))
                <div class="d-flex gap-2 receipt-header-actions">
                    <a href="/receipt/{{$receipt->id}}/edit" class="btn btn-danger"><i class="bx bx-edit-alt me-1"></i> Edit</a>
                    @if(! $receipt->isOpening())
                    <a href="{{ route('receipt.salaries.edit', $receipt->id) }}" class="btn btn-outline-primary" title="The client paid guards' salaries out of this payment"><i class="bx bx-user-check me-1"></i> Pay salary</a>
                    @endif
                    <button class="btn btn-outline-secondary" onclick="window.print()"><i class="bx bx-printer me-1"></i> Print</button>
                    <button class="btn btn-outline-danger" type="button" data-bs-toggle="collapse" data-bs-target="#voidBox"><i class="bx bx-block me-1"></i> Void</button>
                </div>
                @elseif($receipt->ho_status !== 'approved' && (Auth::user()->canDo('receipts.create') || Auth::user()->canDo('receipts.edit')))
                {{-- Not approved by head office yet: whoever makes receipts can still delete it. --}}
                <div class="d-flex gap-2 receipt-header-actions">
                    @if(! $receipt->isOpening())
                    <a href="{{ route('receipt.salaries.edit', $receipt->id) }}" class="btn btn-outline-primary"><i class="bx bx-user-check me-1"></i> Pay salary</a>
                    @endif
                    <button class="btn btn-outline-secondary" onclick="window.print()"><i class="bx bx-printer me-1"></i> Print</button>
                    <button class="btn btn-outline-danger" type="button" data-bs-toggle="collapse" data-bs-target="#deleteBox"><i class="bx bx-trash me-1"></i> Delete</button>
                </div>
                @endif
            </div>

            <script>document.addEventListener('DOMContentLoaded', () => { if (location.hash === '#deleteBox') document.getElementById('deleteBox')?.classList.add('show'); });</script>
            @if(! Auth::user()->canDo('receipts.void') && $receipt->ho_status !== 'approved' && (Auth::user()->canDo('receipts.create') || Auth::user()->canDo('receipts.edit')))
            <div class="collapse mt-2" id="deleteBox">
                <div class="card border border-danger"><div class="card-body">
                    <form method="POST" action="{{ route('receipt.deletePending', $receipt) }}" onsubmit="return confirm('Delete receipt {{ receipt_no($receipt->id) }}? Its payments will be reversed.')">
                        @csrf
                        {!! \App\Support\SubmissionGuard::field() !!}
                        @method('DELETE')
                        <label class="form-label" for="delete_reason">Why is this receipt being deleted?</label>
                        <textarea class="form-control mb-2" name="void_reason" id="delete_reason" rows="2" required minlength="5" maxlength="500" placeholder="e.g. Entered twice; wrong client"></textarea>
                        <small class="text-muted d-block mb-2">Head office has not approved it yet, so it can be deleted. The invoices it paid are reopened, any bank lines reversed, and a copy is kept under Receipts › Voided marked "Deleted before approval".</small>
                        <button class="btn btn-danger" type="submit" data-loading>Delete receipt</button>
                    </form>
                </div></div>
            </div>
            @endif

            <div class="card-header  ml-2  d-none d-lg-block">
                @include('flash-messages')
                        @include('partials.opening_banner')
            </div>
            @if(Auth::user()->canDo('receipts.void'))
            <div class="collapse mt-2" id="voidBox">
                <div class="card border border-danger"><div class="card-body">
                    <form method="POST" action="{{ url('receipt/' . $receipt->id) }}" onsubmit="return confirm('Void receipt {{ receipt_no($receipt->id) }}? Its payments will be reversed.')">
                        @csrf
                        {!! \App\Support\SubmissionGuard::field() !!}
                        @method('DELETE')
                        <label class="form-label" for="void_reason">Why is this receipt being voided?</label>
                        <textarea class="form-control mb-2" name="void_reason" id="void_reason" rows="2" required minlength="5" maxlength="500" placeholder="e.g. Cheque returned unpaid; entered against the wrong client"></textarea>
                        <small class="text-muted d-block mb-2">The receipt is kept under Receipts › Voided with this reason. Cheque/transfer money is reversed out of the bank, the invoices it paid are reopened, and the client's statement shows the reversal today.</small>
                        <button class="btn btn-danger" type="submit" data-loading>Void receipt</button>
                    </form>
                </div></div>
            </div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger mt-2"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif

            <div class="row g-3 mt-2">
                <div class="col-lg-3">
                    <div class="card">
                        <div class="card-body">
                            <h5 class="card-title mb-2">Client</h5>
                            <p class="mb-1"><strong>{{$receipt->client->name}}</strong></p>
                            <p class="text-muted mb-1 small">{{$receipt->client->business_name}}</p>
                            <p class="text-muted mb-1 small"> {{$receipt->client->phone_number}} | {{$receipt->client->phone_number1}} </p>
                            <p class="text-muted mb-1 small">{{$receipt->client->field->name}} </p>
                            <p class="text-muted mb-1 small"> {{$receipt->client->address}} </p>
                        </div>
                    </div>
                 
                    @if($receipt->cash_amount > 0)
                    <div class="card cash-card mt-3 text-white">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <small class="text-muted d-block">Payment</small>
                                </div>
                                <div class="text-end">
                                    <small class="small">CASH</small>
                                </div>
                            </div>

                            <div class="mt-3">
                                <div class="amount-display">GH&#8373; {{ number_format($receipt->cash_amount, 2) }}</div>
                                <div class="text-muted small">Amount received</div>
                            </div>
                        </div>
                    </div>
                    @endif

                    @if($receipt->momo_amount > 0.00)
                    <div class="card payment-card momo mt-3 text-dark">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <small class="text-muted d-block">Payment</small>
                                </div>
                                <div class="text-end">
                                    <small class="small">MOMO</small>
                                </div>
                            </div>

                            <div class="mt-3">
                                <div class="amount-display">GH&#8373; {{number_format($receipt->momo_amount, 2) }}</div>
                                <div class="text-muted small mt-1">Trans ID: {{$receipt->momo_transactin_id}}</div>
                                @if($receipt->momoWallet)
                                <div class="small mt-1"><i class="bx bx-mobile-alt"></i> Paid into <strong>{{ $receipt->momoWallet->name }}</strong> {{ $receipt->momoWallet->acc_number }}</div>
                                @endif
                            </div>
                        </div>
                    </div>
                    @endif

                    @if($receipt->transfer_amount > 0.00)
                    <div class="card payment-card transfer mt-3 text-white">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <small class="text-muted d-block text-white-50">Payment</small>
                                </div>
                                <div class="text-end">
                                    <small class="small text-white-50">BANK TRANSFER</small>
                                </div>
                            </div>

                            <div class="mt-3">
                                <div class="amount-display">GH&#8373; {{ number_format($receipt->transfer_amount, 2) }}</div>
                                <div class="text-white-50 small mt-1">Ref: {{$receipt->transfer_reference}} • {{$receipt->transfer_bank}}</div>
                                @if($receipt->transferToBank)
                                <div class="small mt-1"><i class="bx bx-bank"></i> Received into <strong>{{ $receipt->transferToBank->name }}</strong> {{ $receipt->transferToBank->acc_number }}</div>
                                @endif
                            </div>
                        </div>
                    </div>
                    @endif

                    @if($receipt->cheque_amount > 0.00)
                    <div class="card payment-card cheque mt-3 text-white">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <small class="text-muted d-block text-white-50">Payment</small>
                                </div>
                                <div class="text-end">
                                    <small class="small text-white-50">CHEQUE</small>
                                </div>
                            </div>

                            <div class="mt-3">
                                <div class="amount-display">GH&#8373; {{ number_format($receipt->cheque_amount, 2) }}</div>
                                <div class="text-white-50 small mt-1">Ref: {{$receipt->cheque_reference}} • {{$receipt->cheque_bank}}</div>
                                @if($receipt->chequeToBank)
                                <div class="small mt-1"><i class="bx bx-bank"></i> Paid into <strong>{{ $receipt->chequeToBank->name }}</strong> {{ $receipt->chequeToBank->acc_number }}</div>
                                @endif
                                @if($receipt->cheque_date)
                                <div class="small mt-1">Dated {{ $receipt->cheque_date->format('d M Y') }}@if($receipt->cheque_date->isFuture()) (post-dated)@endif</div>
                                @endif
                                @if($receipt->cheque_status === \App\Models\Receipt::CHEQUE_IN_HAND)
                                <div class="small mt-1"><i class="bx bx-time-five"></i> <strong>In hand</strong>, to deposit on {{ $receipt->cheque_deposit_on?->format('d M Y') ?? '—' }} · not in the bank yet · <a href="{{ route('cheques.index') }}" class="text-white text-decoration-underline">Cheques</a></div>
                                @elseif($receipt->cheque_status === \App\Models\Receipt::CHEQUE_DEPOSITED)
                                <div class="small mt-1"><i class="bx bx-check-double"></i> Deposited {{ $receipt->cheque_deposited_on?->format('d M Y') }}</div>
                                @endif
                            </div>
                        </div>
                        @if($receipt->image)
                        <img class="card-img-top" src="@if($receipt->image) {{asset('storage/'.$receipt->image)}}  @endif" alt="Receipt image" />
                        @endif
                    </div>
                    @endif

                    @if($receipt->other_payment_amnt > 0.00 )
                    <div class="card payment-card other mt-3 text-white">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <small class="text-muted d-block text-white-50">Payment</small>
                                </div>
                                <div class="text-end">
                                    <small class="small text-white-50">OTHER</small>
                                </div>
                            </div>

                            <div class="mt-3">
                                <div class="amount-display">GH&#8373; {{ number_format($receipt->other_payment_amnt, 2) }}</div>
                                <div class="text-white-50 small mt-1">{{ $receipt->other_payment_descri }}</div>
                            </div>
                        </div>
                    </div>
                    @endif

                </div>

                <div class="col-lg-6">
                    <div class="card">
                        <div class="card-body">
                            <h5>Receipt details <span class="badge bg-info ms-2">{{$receipt->status}}</span></h5>
                            <hr>
                            <div class="row mb-2">
                                <div class="col-sm-6 text-muted">From</div>
                                <div class="col-sm-6"><strong>{{$receipt->from}}</strong></div>

                                <div class="col-sm-6 text-muted">Receipt Date</div>
                                <div class="col-sm-6"><strong>{{$receipt->receipt_month?->format('F d, Y')}}</strong></div>

                                <div class="col-sm-6 text-muted">Generated</div>
                                <div class="col-sm-6"><strong>{{$receipt->created_at->format('F d, Y, H:i A')}}</strong></div>

                                 <div class="col-sm-6 text-muted">Updated</div>
                                <div class="col-sm-6 text-muted"><strong>{{$receipt->updated_at->format('F d, Y, H:i A')}}</strong></div>
                            </div>

                            <hr>

                            <table class="table table-sm mb-0">
                                <tbody>
                                    <tr>
                                        <td class="text-muted">Withholding ({{$wht->wht_rate * 100}}%)</td>
                                        <td class="text-end">GH&#8373; {{number_format($receipt->wht_amount,2)}}</td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">After WHT</td>
                                        <td class="text-end">GH&#8373; {{number_format($receipt->amount_received,2)}}</td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">7% VAT</td>
                                        <td class="text-end">GH&#8373; {{number_format($receipt->vat7_value,2)}}</td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">After VAT</td>
                                        <td class="text-end">GH&#8373; {{number_format($receipt->vat7_amount,2)}}</td>
                                    </tr>
                                    @if((float) $receipt->salary_amount > 0)
                                    <tr>
                                        <td class="text-muted">Salaries paid by client</td>
                                        <td class="text-end">GH&#8373; {{ number_format($receipt->salary_amount, 2) }}</td>
                                    </tr>
                                    @endif
                                    <tr>
                                        <td class="text-muted">Other Deductions <br> Description </td>
                                        <td class="text-end">GH&#8373; {{number_format((float) $receipt->dAmount - (float) $receipt->salary_amount,2)}} <br> {{ strtoupper($receipt->description) }} </td>

                                    </tr>
                                    <tr class="table-active">
                                        <td class="fw-bold">Total</td>
                                        <td class="fw-bold text-end">GH&#8373; {{number_format($receipt->total + $receipt->dAmount,2)}}</td>
                                    </tr>
                                </tbody>
                            </table>

                        </div>
                    </div>
                </div>

                <div class="col-lg-3">
                    <div class="card bg-dark text-white h-100">
                        <div class="card-body">
                            @php $allocs = $receipt->allocations; @endphp
                            @if($allocs->count() > 1 || ($allocs->isEmpty() && ! $receipt->invoice_id))
                                <h6 class="text-white">Invoices paid <span class="badge bg-primary ms-2">{{ $allocs->unique('invoice_id')->count() }}</span></h6>
                                <hr>
                                @forelse($allocs as $alloc)
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <div>
                                            <a class="text-white" href="{{ url('invoice/' . $alloc->invoice_id) }}">#{{ invoice_no($alloc->invoice_id) }}</a>
                                            <div class="small text-white-50">{{ $alloc->invoice?->invoice_month?->format('M Y') }}
                                                · {{ $alloc->invoice?->status === 'completed' ? 'paid' : 'bal ' . number_format((float) $alloc->invoice?->balance, 2) }}
                                                @if($alloc->source === 'credit') · from credit @endif
                                            </div>
                                        </div>
                                        <div class="text-end">
                                            <strong>{{ number_format($alloc->settled, 2) }}</strong>
                                            @if($alloc->wht_amount + $alloc->vat7_amount + $alloc->deduction_amount > 0)
                                            <div class="small text-white-50">cash {{ number_format($alloc->amount_applied, 2) }}</div>
                                            @endif
                                        </div>
                                    </div>
                                @empty
                                    <p class="small text-white-50 mb-0">Advance payment — not applied to any invoice yet.</p>
                                @endforelse
                            @else
                                <h6 class="text-white">Invoice details <span class="badge bg-danger ms-2">payment {{$receipt->invoice?->status }}</span> </h6>
                                <hr>
                                <p class="mb-1">#{{ invoice_no($receipt->invoice_id) }}</p>
                                <p class="mb-1">Month : {{ $receipt->invoice?->invoice_month?->format('F Y') }}</p>
                                <p class="mb-1">Amount : GH&#8373; {{ number_format((float) $receipt->invoice?->total,2) }}</p>
                                <p class="mb-1">Balance : <strong>GH&#8373; {{ number_format((float) $receipt->invoice?->balance,2) }}</strong></p>
                                <p class="small text-muted">Due: {{$receipt->invoice?->due_date?->format('F d, Y')}}</p>
                            @endif

                            @if($receipt->hasUnappliedCredit())
                                <hr>
                                <p class="mb-1 text-warning"><i class="bx bx-wallet"></i> Client credit on this receipt</p>
                                <p class="mb-0 fs-5"><strong>GH&#8373; {{ number_format($receipt->unapplied_amount, 2) }}</strong></p>
                            @endif
                        </div>
                    </div>
                </div>

            </div>

            @php $salaryLines = app(\App\Services\Receipts\ReceiptSalaries::class)->linesOf($receipt->id); @endphp
            @if($salaryLines->isNotEmpty())
            <div class="card mt-3 border border-primary">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h5 class="mb-0"><i class="bx bx-user-check text-primary me-1"></i> Salaries paid with this receipt
                            <span class="badge bg-label-primary ms-1">{{ \Carbon\Carbon::parse($salaryLines->first()->salary_month)->format('F Y') }}</span></h5>
                        <small class="text-muted">The client paid these guards and deducted it. They are paid: no bank or MoMo money goes out for them (Salary payments › "Paid with receipts").</small>
                    </div>
                    <a href="{{ route('receipt.salaries.edit', $receipt->id) }}" class="btn btn-sm btn-outline-primary"><i class="bx bx-edit-alt me-1"></i> Change</a>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Guard</th><th>Shift</th><th>Status</th><th class="text-end">Net salary</th><th class="text-end">Paid by client</th></tr></thead>
                        <tbody>
                        @foreach($salaryLines as $l)
                            <tr>
                                <td>{{ $l->name }} <span class="text-muted small">{{ employee_no($l->employee_id) }}</span></td>
                                <td>{{ $l->shift ?: '—' }}</td>
                                <td>
                                    @if($l->status === 'paid')<span class="badge bg-label-success">salary paid</span>
                                    @elseif($l->status === 'awaiting')<span class="badge bg-label-warning">awaiting salary</span>
                                    @else<span class="badge bg-label-danger" title="{{ $l->note }}">already paid — check</span>@endif
                                    @if($l->status === 'paid' && $l->net_salary !== null && abs((float) $l->net_salary - (float) $l->amount) >= 0.01)
                                        <div class="small text-muted">net is now {{ number_format($l->net_salary, 2) }}: see Changed after payment</div>
                                    @endif
                                </td>
                                <td class="text-end">{{ $l->net_salary !== null ? number_format($l->net_salary, 2) : '—' }}</td>
                                <td class="text-end">{{ number_format($l->amount, 2) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><th colspan="4" class="text-end">{{ $salaryLines->count() }} {{ $salaryLines->count() === 1 ? 'guard' : 'guards' }}</th><th class="text-end">{{ number_format($salaryLines->sum('amount'), 2) }}</th></tr></tfoot>
                    </table>
                </div>
            </div>
            @endif

            @if($receipt->hasUnappliedCredit() && Auth::user()->canDo('receipts.create'))
            <div class="card mt-3 border border-warning">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bx bx-wallet text-warning me-1"></i> Apply credit to invoices</h5>
                    <small class="text-muted">GH&#8373; {{ number_format($receipt->unapplied_amount, 2) }} from this receipt is not yet applied. Tick invoices to settle them from it — no new money is recorded.</small>
                </div>
                @if($creditInvoices->isEmpty())
                    <div class="card-body"><p class="mb-0 text-muted">This client has no unpaid invoices yet. Come back here once the next invoice is raised.</p></div>
                @else
                <form method="POST" action="{{ route('receipt.applyCredit', $receipt->id) }}" onsubmit="return confirm('Apply credit to the ticked invoices?')">
                    @csrf
                    {!! \App\Support\SubmissionGuard::field() !!}
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead><tr><th></th><th>Invoice</th><th>Month</th><th class="text-end">Outstanding</th><th class="text-end" style="width:180px">Apply <small class="text-muted">(blank = as much as possible)</small></th></tr></thead>
                            <tbody>
                            @foreach($creditInvoices as $inv)
                                @php $owed = max(0, round((float) $inv->total - (float) $inv->settled_sum, 2)); @endphp
                                <tr>
                                    <td><input type="checkbox" class="form-check-input" name="invoices[{{ $inv->id }}][selected]" value="1"></td>
                                    <td>{{ invoice_no($inv->id) }}</td>
                                    <td>{{ $inv->invoice_month?->format('M Y') }}</td>
                                    <td class="text-end">{{ number_format($owed, 2) }}</td>
                                    <td><input type="number" step="0.01" min="0" class="form-control form-control-sm text-end" name="invoices[{{ $inv->id }}][applied]" placeholder="auto"></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="card-body pt-3"><button class="btn btn-warning" type="submit" data-loading><i class="bx bx-check me-1"></i> Apply credit</button></div>
                </form>
                @endif
            </div>
            @endif

        </div>

         @include('partials.receipt_print')

    @endsection





</x-sales-dashboard>