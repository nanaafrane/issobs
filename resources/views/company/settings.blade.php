<x-sales-dashboard>

    @section('css')
    <style>
        .cs-section { font-weight: 600; margin: 0 0 .25rem; }
        .cs-hint { font-size: .8rem; }
        .cs-sample { background: #f5f5f9; border-radius: .5rem; padding: .75rem 1rem; font-variant-numeric: tabular-nums; }
        .cs-sample .v { font-size: 1.1rem; font-weight: 600; color: #384551; }
        .cs-logo { max-height: 64px; max-width: 200px; object-fit: contain; background: #fff; border: 1px solid #d9dee3; border-radius: .375rem; padding: .25rem; }
    </style>
    @endsection

    @section('content')
    @php
        $val = fn ($key) => old($key, $values[$key] ?? '');
        $prefixVal = fn ($key) => old($key, $needsPrefixes ? '' : ($values[$key] ?? ''));
        $ro = $canEdit ? '' : 'disabled';
    @endphp
    <div class="container-xxl flex-grow-1 container-p-y">
        <h4 class="fw-bold py-3 mb-1"><span class="text-muted fw-light"><i class="bx bx-buildings"></i> Company setup /</span> Settings</h4>
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <p class="text-muted mb-0">Who the company is and how its documents are numbered. Invoices, receipts, statements, salary sheets, ID cards and posters print these.</p>
            <a href="{{ route('setup.import') }}" class="btn btn-sm btn-outline-primary"><i class="bx bx-import me-1"></i> Import data</a>
        </div>

        @include('flash-messages')
        @if($errors->any())
            <div class="alert alert-danger">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
        @endif
        @if($needsPrefixes)
            <div class="alert alert-primary">
                <strong>First, choose the document prefixes.</strong> Employees, invoices and receipts can be added once they are saved.
            </div>
        @endif
        @unless($canEdit)
            <div class="alert alert-secondary">You can view these settings. Only the Finance Manager can change them.</div>
        @endunless

        <form method="POST" action="{{ route('company.settings.update') }}" enctype="multipart/form-data" onsubmit="var b=this.querySelector('[type=submit]'); if(b){b.disabled=true; b.textContent='Saving…';}">
            @csrf
            @method('PUT')

            {{-- Document numbers --}}
            <div class="card mb-4">
                <div class="card-body">
                    <p class="cs-section">Document numbers</p>
                    <p class="text-muted small mb-3">Each kind of document gets its own prefix, followed by its number. A prefix is locked once a document carries it, so numbers already given to clients and staff never change.</p>
                    <div class="row g-3">
                        @foreach(['employee_prefix' => ['Employees', ' 245', 'e.g. ACM'], 'invoice_prefix' => ['Invoices', '1024', 'e.g. ACMi'], 'receipt_prefix' => ['Receipts', '512', 'e.g. ACMR']] as $key => [$label, $sample, $placeholder])
                            <div class="col-md-4">
                                <label class="form-label" for="{{ $key }}"><strong>{{ $label }} *</strong></label>
                                <input type="text" name="{{ $key }}" id="{{ $key }}" value="{{ $prefixVal($key) }}" placeholder="{{ $placeholder }}" maxlength="10"
                                       class="form-control cs-prefix @error($key) is-invalid @enderror" data-sample="{{ $sample }}" data-target="sample-{{ $key }}"
                                       @if($locks[$key] || ! $canEdit) readonly @endif required autocomplete="off">
                                @if($locks[$key])
                                    <div class="cs-hint text-muted mt-1"><i class="bx bx-lock-alt"></i> Locked: already on {{ $locks[$key] }}.</div>
                                @else
                                    <div class="cs-hint text-muted mt-1">Letters first; letters, digits, "-" or "/". Up to 10.</div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    <div class="row g-3 mt-1">
                        <div class="col-md-4"><div class="cs-sample"><div class="text-muted small">An employee number</div><div class="v" id="sample-employee_prefix">{{ $prefixVal('employee_prefix') ? $prefixVal('employee_prefix') . ' 245' : '—' }}</div></div></div>
                        <div class="col-md-4"><div class="cs-sample"><div class="text-muted small">An invoice number</div><div class="v" id="sample-invoice_prefix">{{ $prefixVal('invoice_prefix') ? $prefixVal('invoice_prefix') . '1024' : '—' }}</div></div></div>
                        <div class="col-md-4"><div class="cs-sample"><div class="text-muted small">A receipt number</div><div class="v" id="sample-receipt_prefix">{{ $prefixVal('receipt_prefix') ? $prefixVal('receipt_prefix') . '512' : '—' }}</div></div></div>
                    </div>
                </div>
            </div>

            {{-- Company --}}
            <div class="card mb-4">
                <div class="card-body">
                    <p class="cs-section">Company</p>
                    <p class="text-muted small mb-3">Printed at the top of invoices, receipts and statements.</p>
                    <div class="row g-3">
                        <div class="col-md-7">
                            <label class="form-label" for="legal_name"><strong>{{ $fields['legal_name'][0] }} *</strong></label>
                            <input type="text" name="legal_name" id="legal_name" value="{{ $val('legal_name') }}" maxlength="120" class="form-control @error('legal_name') is-invalid @enderror" required {{ $ro }}>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label" for="short_name">{{ $fields['short_name'][0] }}</label>
                            <input type="text" name="short_name" id="short_name" value="{{ $val('short_name') }}" maxlength="60" class="form-control" {{ $ro }}>
                            <div class="cs-hint text-muted mt-1">Blank = the registered name.</div>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label" for="address">{{ $fields['address'][0] }}</label>
                            <textarea name="address" id="address" rows="3" maxlength="300" class="form-control" {{ $ro }}>{{ $val('address') }}</textarea>
                            <div class="cs-hint text-muted mt-1">One line per printed line, e.g. P.O. Box, then street and town.</div>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label" for="tin">{{ $fields['tin'][0] }}</label>
                            <input type="text" name="tin" id="tin" value="{{ $val('tin') }}" maxlength="30" class="form-control" {{ $ro }}>
                            <div class="cs-hint text-muted mt-1">Printed on invoices when filled in.</div>
                        </div>
                        @foreach(['phone' => 'tel', 'email' => 'email', 'invoice_email' => 'email', 'website' => 'text'] as $key => $type)
                            <div class="col-md-3">
                                <label class="form-label" for="{{ $key }}">{{ $fields[$key][0] }}</label>
                                <input type="{{ $type }}" name="{{ $key }}" id="{{ $key }}" value="{{ $val($key) }}" maxlength="{{ $fields[$key][1] }}" class="form-control @error($key) is-invalid @enderror" {{ $ro }}>
                            </div>
                        @endforeach
                        <div class="col-md-3">
                            <label class="form-label" for="momo_number">{{ $fields['momo_number'][0] }}</label>
                            <input type="text" name="momo_number" id="momo_number" value="{{ $val('momo_number') }}" maxlength="30" class="form-control" {{ $ro }}>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label" for="momo_name">{{ $fields['momo_name'][0] }}</label>
                            <input type="text" name="momo_name" id="momo_name" value="{{ $val('momo_name') }}" maxlength="120" class="form-control" {{ $ro }}>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Logo and cut-over --}}
            <div class="card mb-4">
                <div class="card-body">
                    <div class="row g-4">
                        <div class="col-md-7">
                            <p class="cs-section">Logo</p>
                            <div class="d-flex align-items-center gap-3 flex-wrap">
                                <img src="{{ \App\Support\Company::logoUrl() }}" alt="Current logo" class="cs-logo">
                                <div class="flex-grow-1">
                                    <label class="form-label" for="logo">Replace (PNG or JPG, up to 1 MB)</label>
                                    <input type="file" name="logo" id="logo" accept=".png,.jpg,.jpeg" class="form-control @error('logo') is-invalid @enderror" {{ $ro }}>
                                    @if($values['logo'] ?? '')
                                        <div class="form-check mt-2">
                                            <input class="form-check-input" type="checkbox" name="remove_logo" value="1" id="remove_logo" {{ $ro }}>
                                            <label class="form-check-label" for="remove_logo">Remove the logo (prints show the ISSOBS logo)</label>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                        <div class="col-md-5">
                            <p class="cs-section">Cut-over date</p>
                            <label class="form-label" for="cutover_date">The day the old system's books close</label>
                            <input type="date" name="cutover_date" id="cutover_date" value="{{ $val('cutover_date') }}" class="form-control @error('cutover_date') is-invalid @enderror" {{ $ro }} @if(\App\Support\GoLive::isLive()) readonly @endif>
                            @if(\App\Support\GoLive::isLive())<div class="cs-hint text-muted mt-1"><i class="bx bx-lock-alt"></i> Locked: the company went live on {{ \App\Support\GoLive::liveSince()->format('j M Y') }}.</div>@endif
                            <div class="cs-hint text-muted mt-1">Opening balances (open invoices, bank, creditors) are imported as at this date. Leave blank on a company already using ISSOBS.</div>
                        </div>
                    </div>
                </div>
            </div>

            @if($canEdit)
                <div class="d-flex justify-content-end gap-2 mb-4">
                    <a href="{{ url('home') }}" class="btn btn-outline-secondary">Cancel</a>
                    <button type="submit" class="btn btn-primary"><i class="bx bx-check me-1"></i> Save settings</button>
                </div>
            @endif
        </form>
    </div>
    @endsection

    @section('scripts')
    <script>
        document.querySelectorAll('.cs-prefix').forEach(function (input) {
            input.addEventListener('input', function () {
                var v = input.value.trim();
                document.getElementById(input.dataset.target).textContent = v ? v + input.dataset.sample : '—';
            });
        });
    </script>
    @endsection

</x-sales-dashboard>
