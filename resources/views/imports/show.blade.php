<x-sales-dashboard>

    @section('css')
    <style>
        .imp-steps { display:flex; flex-wrap:wrap; gap:.5rem; align-items:center; list-style:none; padding:0; margin:0 0 1.25rem; }
        .imp-steps li { display:flex; align-items:center; gap:.5rem; font-size:.9rem; color:#6d7b88; }
        .imp-steps .n { width:1.6rem; height:1.6rem; border-radius:50%; background:#eceef1; display:inline-flex; align-items:center; justify-content:center; font-weight:600; font-size:.8rem; }
        .imp-steps .done { color:#3a8a12; font-weight:600; } .imp-steps .done .n { background:#e8fadf; }
        .imp-steps .now { color:#696cff; font-weight:600; } .imp-steps .now .n { background:#696cff; color:#fff; }
        .imp-steps .bar { width:2.5rem; height:1px; background:#d9dee3; }
        .imp-metric { background:#fff; border-radius:.5rem; box-shadow:0 2px 6px rgba(67,89,113,.12); padding:.9rem 1.1rem; height:100%; }
        .imp-metric .v { font-size:1.5rem; font-weight:600; color:#384551; font-variant-numeric:tabular-nums; }
        #impRows td { vertical-align:top; font-size:.875rem; }
        #impRows .num { text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap; }
        .imp-msg { display:block; font-size:.8rem; }
        .imp-msg.text-warning { color:#9a5b00 !important; }
        .imp-filter.active { background:#696cff; color:#fff; border-color:#696cff; }
        .imp-control { border-radius:.5rem; padding:1rem 1.25rem; }
        .imp-control.ok { background:#e8fadf; border:1px solid #b9eca0; }
        .imp-control.off { background:#fff8ec; border:1px solid #ffd89a; }
    </style>
    @endsection

    @section('content')
    @php
        [$singular, $plural] = $importer->noun();
        $previewing = isset($import);
        $control = $summary['control'] ?? null;
        $money = fn ($v) => number_format((float) $v, 2);
        $finished = ! $previewing && session('completed_import');
        $rowsWord = fn ($n) => $n === 1 ? '1 row that needs fixing is' : "$n rows that need fixing are";
    @endphp
    <div class="container-xxl flex-grow-1 container-p-y">
        <x-back-link :href="route('setup.import')" label="Import data" />
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 py-3 mb-1">
            <h4 class="fw-bold mb-0"><span class="text-muted fw-light"><i class="bx bx-buildings"></i> Import data /</span> {{ $importer->label() }}</h4>
            @if($previewing)<span class="text-muted small">{{ $import->original_name }} · {{ $summary['total'] }} rows</span>@endif
        </div>

        <ol class="imp-steps" aria-label="Import steps">
            <li class="done"><span class="n"><i class="bx bx-check"></i></span>Download template</li>
            <li class="bar" aria-hidden="true"></li>
            <li class="{{ $previewing || $finished ? 'done' : 'now' }}" @unless($previewing || $finished) aria-current="step" @endunless><span class="n">@if($previewing || $finished)<i class="bx bx-check"></i>@else 2 @endif</span>Upload</li>
            <li class="bar" aria-hidden="true"></li>
            <li class="{{ $finished ? 'done' : ($previewing ? 'now' : '') }}" @if($previewing) aria-current="step" @endif><span class="n">@if($finished)<i class="bx bx-check"></i>@else 3 @endif</span>Review</li>
            <li class="bar" aria-hidden="true"></li>
            <li class="{{ $finished ? 'done' : '' }}" @if($finished) aria-current="step" @endif><span class="n">@if($finished)<i class="bx bx-check"></i>@else 4 @endif</span>Done</li>
        </ol>

        @include('flash-messages')
        @if(session('completed_import'))
            @php $doneImport = \App\Models\DataImport::where('type', $type)->find(session('completed_import')); @endphp
            @if($doneImport && $doneImport->skipped_count)
                <div class="alert alert-warning">
                    {{ $doneImport->skipped_count }} {{ $doneImport->skipped_count === 1 ? 'row was' : 'rows were' }} skipped.
                    <a href="{{ route('setup.import.errors', [$type, $doneImport]) }}" class="alert-link">Download {{ $doneImport->skipped_count === 1 ? 'it' : 'them' }} with the reasons</a>, fix and upload again.
                </div>
            @endif
            <div class="card mb-4"><div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
                @if($next)
                    <span><strong>Next: {{ $next->label() }}.</strong> <span class="text-muted">{{ $next->description() }}</span></span>
                    <a href="{{ route('setup.import.type', $next->type()) }}" class="btn btn-primary">Next: {{ $next->label() }} →</a>
                @else
                    <span><strong>Next: Employees.</strong> <span class="text-muted">Staff, pay details and the clients they are posted to.</span></span>
                    <a href="{{ route('employees.import') }}" class="btn btn-primary">Next: Employees →</a>
                @endif
            </div></div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
        @endif

        @if($refusal)
            <div class="alert alert-secondary">{{ $refusal }}</div>
        @else

        @if($finished)
            {{-- Done: the next step (above) and the earlier uploads (below). --}}
        @elseif(! $previewing)
            {{-- Upload --}}
            @foreach($pendingDependencies as $depType => $why)
                <div class="alert alert-primary small">Usually done after <a href="{{ route('setup.import.type', $depType) }}" class="alert-link">{{ $allTypes[$depType]->label() }}</a>: {{ $why }}</div>
            @endforeach
            <div class="card mb-4">
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                        <div>
                            <h5 class="mb-1">{{ $importer->label() }}</h5>
                            <p class="text-muted mb-0 small">{{ $importer->description() }} The template's dropdowns list what already exists in ISSOBS. Up to {{ number_format($importer->maxRows()) }} rows per file.</p>
                        </div>
                        <a href="{{ route('setup.import.template', $type) }}" class="btn btn-outline-primary"><i class="bx bx-download me-1"></i> Download template</a>
                    </div>
                    <form action="{{ route('setup.import.preview', $type) }}" method="POST" enctype="multipart/form-data" class="row g-3 align-items-end"
                          onsubmit="var b=this.querySelector('[type=submit]'); b.disabled=true; b.innerHTML='Checking the file…';">
                        @csrf
                        <div class="col-md-6">
                            <label class="form-label" for="file"><strong>Completed template (.xlsx) *</strong></label>
                            <input type="file" name="file" id="file" accept=".xlsx" class="form-control @error('file') is-invalid @enderror" required>
                        </div>
                        @if($importer instanceof \App\Support\Imports\HasControlTotal)
                            <div class="col-md-3">
                                <label class="form-label" for="expected_total">{{ $importer->controlLabel() }} per your records (GH₵)</label>
                                <input type="text" inputmode="decimal" name="expected_total" id="expected_total" value="{{ old('expected_total') }}" placeholder="Optional" class="form-control @error('expected_total') is-invalid @enderror">
                            </div>
                        @endif
                        <div class="col-md-3">
                            <button type="submit" class="btn btn-primary w-100"><i class="bx bx-search-alt me-1"></i> Preview</button>
                        </div>
                        @foreach($importer->options() as $option)
                            <div class="col-12">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="{{ $option['name'] }}" value="1" id="opt_{{ $option['name'] }}" @checked(old($option['name']))>
                                    <label class="form-check-label" for="opt_{{ $option['name'] }}">{{ $option['label'] }}</label>
                                    @if(! empty($option['help']))<div class="text-muted small">{{ $option['help'] }}</div>@endif
                                </div>
                            </div>
                        @endforeach
                    </form>
                    <p class="text-muted small mb-0 mt-3">What happens: the file is checked row by row and shown to you. Nothing is saved until you confirm.</p>
                </div>
            </div>
        @else
            {{-- Review --}}
            <div class="row g-3 mb-3">
                <div class="col-6 col-lg-3"><div class="imp-metric"><div class="text-muted small">Rows</div><div class="v">{{ $summary['total'] }}</div></div></div>
                <div class="col-6 col-lg-3"><div class="imp-metric"><div class="text-muted small">Ready</div><div class="v text-success">{{ $summary['valid'] }}</div></div></div>
                <div class="col-6 col-lg-3"><div class="imp-metric"><div class="text-muted small">Need fixing</div><div class="v {{ $summary['errors'] ? 'text-danger' : '' }}">{{ $summary['errors'] }}</div></div></div>
                <div class="col-6 col-lg-3"><div class="imp-metric">
                    @if($control)
                        <div class="text-muted small">{{ $control['label'] }} (ready rows)</div><div class="v">GH₵ {{ $money($control['actual']) }}</div>
                    @else
                        <div class="text-muted small">Warnings</div><div class="v {{ $summary['warnings'] ? 'text-warning' : '' }}">{{ $summary['warnings'] }}</div>
                    @endif
                </div></div>
            </div>

            @if($control && $control['expected'] !== null)
                @php $ok = abs($control['difference']) < 0.005; @endphp
                <div class="imp-control {{ $ok ? 'ok' : 'off' }} mb-3">
                    @if($ok)
                        <strong>Matches your records:</strong> GH₵ {{ $money($control['expected']) }}.
                    @else
                        <strong>GH₵ {{ $money(abs($control['difference'])) }} {{ $control['difference'] < 0 ? 'short of' : 'more than' }} your records.</strong>
                        You entered GH₵ {{ $money($control['expected']) }}; the ready rows add up to GH₵ {{ $money($control['actual']) }}.
                        @if($control['with_errors'] != 0)
                            The rows that need fixing add up to GH₵ {{ $money($control['with_errors']) }}.
                        @endif
                    @endif
                </div>
            @endif

            @php
                $keys = $importer->previewKeys();
            @endphp
            <div class="card mb-3">
                <div class="d-flex flex-wrap gap-2 align-items-center p-3 border-bottom">
                    <button type="button" class="btn btn-sm btn-outline-secondary imp-filter active" data-filter="all">All {{ $summary['total'] }}</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary imp-filter" data-filter="ok">Ready {{ $summary['valid'] }}</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary imp-filter" data-filter="error">Need fixing {{ $summary['errors'] }}</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary imp-filter" data-filter="warning">Warnings {{ $summary['warnings'] }}</button>
                    <span class="flex-grow-1"></span>
                    @if($summary['errors'])
                        <a href="{{ route('setup.import.errors', [$type, $import]) }}" class="small fw-semibold"><i class="bx bx-download"></i> Download rows to fix (.xlsx)</a>
                    @endif
                </div>
                <div class="table-responsive">
                    <table class="table mb-0" id="impRows">
                        <thead><tr>
                            <th>Row</th>
                            @foreach($keys as $key)
                                <th class="{{ in_array($columns[$key]->kind, ['money', 'number']) ? 'text-end' : '' }}">{{ $columns[$key]->header }}</th>
                            @endforeach
                            <th>Check</th>
                        </tr></thead>
                        <tbody>
                        @foreach($results as $r)
                            @php $state = $r['errors'] ? 'error' : ($r['warnings'] ? 'warning' : 'ok'); @endphp
                            <tr data-state="{{ $state }}" class="{{ $r['errors'] ? 'table-danger' : '' }}">
                                <td class="text-muted">{{ $r['row'] }}</td>
                                @foreach($keys as $key)
                                    @php $value = $r['values'][$key] ?? null; $kind = $columns[$key]->kind; @endphp
                                    <td class="{{ in_array($kind, ['money', 'number']) ? 'num' : '' }}">
                                        @if($value === null)<span class="text-muted">—</span>
                                        @elseif($kind === 'money' && is_numeric(str_replace([',', ' '], '', $value))){{ $money(str_replace([',', ' '], '', $value)) }}
                                        @else{{ \Illuminate\Support\Str::limit($value, 40) }}@endif
                                    </td>
                                @endforeach
                                <td style="min-width:220px">
                                    @foreach($r['errors'] as $msg)<span class="imp-msg text-danger"><i class="bx bx-x-circle"></i> {{ $msg }}</span>@endforeach
                                    @foreach($r['warnings'] as $msg)<span class="imp-msg text-warning"><i class="bx bx-error"></i> {{ $msg }}</span>@endforeach
                                    @unless($r['errors'] || $r['warnings'])<span class="imp-msg text-success"><i class="bx bx-check-circle"></i> Ready</span>@endunless
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-body d-flex flex-wrap gap-3 align-items-center justify-content-between">
                    <div class="text-muted small" style="max-width:640px">
                        @if($summary['valid'])
                            What happens: {{ $summary['valid'] === 1 ? '1 ' . $singular . ' is' : $summary['valid'] . ' ' . $plural . ' are' }} added in one go.
                            @if($summary['errors']) The {{ $rowsWord($summary['errors']) }} skipped and listed for you to fix. @endif
                            Every row is checked again first.
                            @foreach($importer->options() as $option)
                                @if($import->option($option['name']))<br><i class="bx bx-check"></i> {{ $option['label'] }}.@endif
                            @endforeach
                        @else
                            No rows are ready. Fix the file (or download the rows to fix) and upload it again.
                        @endif
                    </div>
                    <div class="d-flex gap-2 flex-wrap">
                        <a href="{{ route('setup.import.type', $type) }}" class="btn btn-outline-secondary">Upload a different file</a>
                        @if($summary['valid'])
                            <form method="POST" action="{{ route('setup.import.confirm', [$type, $import]) }}"
                                  onsubmit="var b=this.querySelector('button'); b.disabled=true; b.innerHTML='Importing…';">
                                @csrf
                                <button type="submit" class="btn btn-primary">
                                    Import {{ $summary['valid'] }} {{ $summary['valid'] === 1 ? $singular : $plural }}{{ $control ? ' · GH₵ ' . $money($control['actual']) : '' }}
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        @if($finished)
            <p class="mb-4"><a href="{{ route('setup.import.type', $type) }}"><i class="bx bx-upload"></i> Import another {{ \Illuminate\Support\Str::lower($importer->label()) }} file</a></p>
        @endif

        @if($recent->count())
            <div class="card">
                <div class="card-body">
                    <h6 class="mb-3">Your earlier {{ \Illuminate\Support\Str::lower($importer->label()) }} imports</h6>
                    <ul class="list-unstyled mb-0 small">
                        @foreach($recent as $past)
                            <li class="mb-1">
                                <strong>{{ $past->original_name }}</strong> · {{ $past->completed_at?->format('j M Y, H:i') }} ·
                                {{ $past->created_count }} imported
                                @if($past->skipped_count)
                                    · {{ $past->skipped_count }} skipped (<a href="{{ route('setup.import.errors', [$type, $past]) }}">rows to fix</a>)
                                @endif
                                @if($past->actual_total !== null) · GH₵ {{ $money($past->actual_total) }}@endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif
        @endif
    </div>
    @endsection

    @section('scripts')
    <script>
        document.querySelectorAll('.imp-filter').forEach(function (btn) {
            btn.addEventListener('click', function () {
                document.querySelectorAll('.imp-filter').forEach(function (b) { b.classList.remove('active'); });
                btn.classList.add('active');
                var f = btn.dataset.filter;
                document.querySelectorAll('#impRows tbody tr').forEach(function (tr) {
                    tr.style.display = (f === 'all' || tr.dataset.state === f) ? '' : 'none';
                });
            });
        });
    </script>
    @endsection

</x-sales-dashboard>
