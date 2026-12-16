<x-sales-dashboard>

  @php
      $user = Auth::user();
  @endphp

    @section('css')
    <style>tr.ot-highlight > td { background: #fff4d6 !important; } tr.ot-highlight { outline: 2px solid #f0ad4e; outline-offset: -2px; } tr[id^="ot-"] { scroll-margin-top: 120px; }</style>
    <link href="{{ asset('libs/select2/4.1.0-rc.0/css/select2.min.css') }}" rel="stylesheet" />
    <style>
        .ot-card { border-radius: 12px; border: 1px solid #e5e7eb; }
        .ot-card .card-header { background: #f9fafb; border-bottom: 1px solid #e5e7eb; }
        .shift-total { font-size: 1.4rem; font-weight: 700; }
        .ot-kpi { border-radius: 10px; padding: .9rem 1.1rem; color: #fff; }
        .ot-kpi small { opacity: .85; }
        .ot-kpi .value { font-size: 1.35rem; font-weight: 700; }
        .quick-row td { vertical-align: middle; padding: .35rem; }
        .quick-row .form-control, .quick-row .select2-container { min-width: 130px; }
        table.ot-table td, table.ot-table th { white-space: nowrap; font-size: .85rem; }
        .badge-shift-day { background: #fef3c7; color: #92400e; }
        .badge-shift-night { background: #1f2937; color: #fff; }
        .stage-dot { width: 9px; height: 9px; border-radius: 50%; display:inline-block; }
        .stage-dot.approved { background:#16a34a; } .stage-dot.rejected{background:#dc2626;}
        .stage-dot.pending{background:#f59e0b;} .stage-dot.waiting{background:#d1d5db;}
    </style>
    @endsection

    @section('side_nav')
        @if(!empty($hrLayout))
            @include('partials.side_nav')
        @else
            @include('partials.bank_side_nav')
        @endif
    @endsection

    @section('content')
    <div class="container-xxl flex-grow-1 container-p-y">

        <div class="row mb-4">
            <div class="col-12 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h3 class="mb-0"><i class="bx bx-time-five"></i> Overtime — Daily Entry</h3>
                <a href="{{ url('overtime-report') }}" class="btn btn-outline-dark btn-sm"><i class="bx bx-bar-chart-alt-2"></i> View Reports</a>
                @if(empty($hrLayout))
                <a href="{{ route('overtime.payouts') }}" class="btn btn-outline-primary btn-sm"><i class="bx bx-money-withdraw"></i> Pay-outs</a>
                @endif
            </div>
        </div>

        <div class="card-header ml-2 d-none d-lg-block">
            @include('flash-messages')
        </div>

        @include('overtime._shortage_banner')

        <form method="GET" action="{{ url('overtime') }}" class="row g-2 align-items-end mb-4">
            <div class="col-auto">
                <label class="form-label small mb-0">Date</label>
                <input type="date" name="date" value="{{ $date->format('Y-m-d') }}" class="form-control form-control-sm" max="{{ now()->format('Y-m-d') }}" onchange="this.form.submit()">
            </div>
            @if($fields->count() > 1 || Auth::user()->seesEveryOffice('overtime'))
            <div class="col-auto">
                <label class="form-label small mb-0">Field Office</label>
                <select name="field_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    @foreach(\App\Models\Field::all() as $f)
                        <option value="{{ $f->id }}" @selected($fieldId == $f->id)>{{ $f->name }}</option>
                    @endforeach
                </select>
            </div>
            @endif
        </form>

        <div class="row g-3 mb-4">
            <div class="col-lg-3 col-6"><div class="ot-kpi" style="background:#111827;"><small>DAY TOTAL — {{ $date->format('d M') }}</small><div class="value">GH&#x20B5; {{ number_format($dayTotal,2) }}</div></div></div>
            <div class="col-lg-3 col-6"><div class="ot-kpi" style="background:#374151;"><small>NIGHT TOTAL — {{ $date->format('d M') }}</small><div class="value">GH&#x20B5; {{ number_format($nightTotal,2) }}</div></div></div>
            <div class="col-lg-3 col-6"><div class="ot-kpi" style="background:#b45309;"><small>THIS WEEK</small><div class="value">GH&#x20B5; {{ number_format($weekTotal,2) }}</div></div></div>
            <div class="col-lg-3 col-6"><div class="ot-kpi" style="background:#7c3aed;"><small>THIS MONTH</small><div class="value">GH&#x20B5; {{ number_format($monthTotal,2) }}</div></div></div>
        </div>

        @foreach(['day' => ['label' => 'Day Shift', 'rows' => $day, 'total' => $dayTotal, 'badge' => 'badge-shift-day'],
                  'night' => ['label' => 'Night Shift', 'rows' => $night, 'total' => $nightTotal, 'badge' => 'badge-shift-night']] as $shiftKey => $shiftData)
        <div class="card ot-card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong><span class="badge {{ $shiftData['badge'] }}">{{ $shiftData['label'] }}</span></strong>
                <span class="shift-total">GH&#x20B5; {{ number_format($shiftData['total'], 2) }}</span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm ot-table mb-0" id="ot-table-{{ $shiftKey }}">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Absent / Post Vacant</th>
                            <th>Client / Site</th>
                            <th>O.T Employee</th>
                            <th>Officer On Duty</th>
                            <th>Reason</th>
                            <th>Amount</th>
                            <th>Phone</th>
                            <th>Approval</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($shiftData['rows'] as $key => $row)
                        @php($editable = $row->isEditableBy(Auth::user()))
                        <tr data-id="{{ $row->id }}" id="ot-{{ $row->id }}" @class(['ot-highlight' => (int) request('highlight') === $row->id])>
                            <td>{{ $key + 1 }}</td>
                            <td>{{ $row->absentLabel() }}@if($row->absentEmployee)<div>@include('partials.guard_contact', ['emp' => $row->absentEmployee])</div>@endif</td>
                            <td>{{ $row->clientLabel() }}</td>
                            <td><strong>{{ $row->otEmployee?->name }}</strong><div>@include('partials.guard_contact', ['emp' => $row->otEmployee])</div></td>
                            <td>{{ $row->officer?->name }}<div>@include('partials.guard_contact', ['emp' => $row->officer])</div></td>
                            <td>
                                <span class="badge ot-type ot-type-{{ $row->type ?? 'other' }}">{{ $row->typeLabel() }}</span>
                                {{ $row->reason }}@include('overtime._attendance_badge')
                                @if($own = $ownOpen[$row->id] ?? null)
                                    @php($ownClient = $own['client']->business_name ?: $own['client']->name)
                                    <div class="ot-own mt-1">
                                        <div class="small"><i class="bx bx-error"></i> {{ $row->otEmployee?->name }}: own <strong>{{ $own['shift'] }}</strong> shift at {{ $ownClient }} not marked</div>
                                        @if($own['can_mark'])
                                        <form method="POST" action="{{ route('overtime.ownShift', $row->id) }}" class="d-flex flex-wrap gap-1 mt-1">@csrf
                                            @foreach(['present' => ['P', 'success', 'Present'], 'off' => ['OFF', 'secondary', 'Off Duty'], 'absent' => ['A', 'danger', 'Absent'], 'sick' => ['S', 'secondary', 'Sick'], 'pass' => ['PS', 'secondary', 'Pass']] as $k => [$code, $colour, $label])
                                                <button name="own_status" value="{{ $k }}" class="btn btn-sm btn-outline-{{ $colour }} py-0 px-1" title="Mark his own {{ $own['shift'] }} shift: {{ $label }}">{{ $code }}</button>
                                            @endforeach
                                        </form>
                                        @endif
                                    </div>
                                @endif
                                @foreach((array) $row->checks as $check)
                                    <div class="small ot-warn"><i class="bx bx-error"></i> {{ $check }}</div>
                                @endforeach
                            </td>
                            <td class="text-nowrap">GH&#x20B5; {{ number_format($row->amount, 2) }}
                                <div class="small {{ $row->pay_by === 'salary' ? 'text-primary' : 'text-muted' }}">{{ $row->payByLabel() }}{{ $row->payout_id ? ' · pay-out #' . $row->payout_id : '' }}</div>
                                @if($row->pay_note)<div class="small text-muted" title="Why cash">{{ $row->pay_note }}</div>@endif
                            </td>
                            <td>{{ $row->phone_number }}</td>
                            <td>
                                @foreach($row->approvalTimeline() as $stage)
                                    <span class="stage-dot {{ $stage['status'] }}" title="{{ $stage['label'] }}: {{ $stage['status'] }}"></span>
                                @endforeach
                                @if($row->currentStage() && $row->canActOnStage(Auth::user(), $row->currentStage()))
                                    <form action="{{ url('overtime/'.$row->id.'/approve') }}" method="POST" class="d-inline">@csrf<button class="btn btn-link btn-sm p-0 text-success" title="Approve"><i class="bx bx-check"></i></button></form>
                                @endif
                            </td>
                            <td class="text-nowrap">
                                @if($editable)
                                <a href="{{ route('overtime.edit', $row->id) }}" class="btn btn-link btn-sm p-0 ot-edit" data-id="{{ $row->id }}" title="Edit (until Finance approves)"><i class="bx bx-edit-alt"></i><span class="ot-btn-text">Edit</span></a>
                                <form action="{{ url('overtime/'.$row->id) }}" method="POST" onsubmit="return confirm('Delete overtime entry #{{ $row->id }}?');" class="d-inline">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-link btn-sm p-0 text-danger" title="Delete (until Finance approves)"><i class="bx bx-trash"></i></button>
                                </form>
                                @elseif($row->isVoidableBy(Auth::user()))
                                <a href="{{ route('overtime.voidForm', $row->id) }}" class="btn btn-sm btn-outline-danger py-0 px-1 ot-void" data-id="{{ $row->id }}"
                                        data-label="#{{ $row->id }} · {{ $row->otEmployee?->name }} · GH&#x20B5; {{ number_format($row->amount, 2) }}" title="Approved by Finance: void instead of delete">Void</a>
                                @elseif($row->isFinanceApproved())
                                <i class="bx bx-lock-alt text-muted" title="{{ $row->isLockedForPay() ? 'On a pay-out or paid: take it off the pay-out before voiding' : 'Approved by Finance: only Finance / head office can void it' }}"></i>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                        @foreach(($voided[$shiftKey] ?? collect()) as $row)
                        <tr id="ot-{{ $row->id }}" @class(['ot-voided', 'ot-highlight' => (int) request('highlight') === $row->id])>
                            <td><span class="badge bg-label-danger">Void</span></td>
                            <td><s>{{ $row->absentLabel() }}</s></td>
                            <td><s>{{ $row->clientLabel() }}</s></td>
                            <td><s>{{ $row->otEmployee?->name }}</s></td>
                            <td colspan="2" class="small text-wrap" style="min-width:220px">Voided {{ $row->voided_at?->format('d M Y H:i') }}{{ $row->voidedBy ? ' by ' . $row->voidedBy->name : '' }}: {{ $row->void_reason }}</td>
                            <td><s>GH&#x20B5; {{ number_format($row->amount, 2) }}</s></td>
                            <td colspan="3" class="small text-muted">Not counted, not paid</td>
                        </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="quick-row table-light">
                            <td colspan="10">
                                <form class="ot-quick-form ot-entry-form" data-shift="{{ $shiftKey }}" id="ot-form-{{ $shiftKey }}">
                                    @csrf
                                    <input type="hidden" name="entry_date" value="{{ $date->format('Y-m-d') }}">
                                    <input type="hidden" name="shift" value="{{ $shiftKey }}">
                                    <input type="hidden" name="field_id" value="{{ $fieldId }}">

                                    @include('overtime._entry_steps', ['p' => $shiftKey, 'edit' => false])
                                </form>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
        @endforeach

    </div>

    {{-- Edit an entry (until Finance approves it). Loaded from the server when it opens. --}}
    <div class="modal ot-modal" id="ot-edit-modal" tabindex="-1" role="dialog" aria-modal="true" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <form class="modal-content ot-entry-form" id="ot-edit-form" novalidate>
                @csrf
                <div class="modal-header">
                    <h6 class="modal-title mb-0">Edit overtime entry <span class="ot-edit-no"></span></h6>
                    <button type="button" class="btn-close" data-ot-close aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="ot-edit-loading text-center text-muted py-5"><span class="spinner-border spinner-border-sm me-1"></span> Loading the entry…</div>
                    <div class="ot-edit-failed alert alert-danger d-none"></div>
                    <div class="ot-edit-body d-none">
                        <div class="ot-edit-note alert alert-warning py-1 px-2 small d-none"></div>
                        <div class="ot-edit-errors alert alert-danger py-1 px-2 small d-none"></div>
                        <div class="row g-2 mb-2">
                            <div class="col-auto"><label class="form-label small mb-0">Date</label>
                                <input type="date" name="entry_date" class="form-control form-control-sm" max="{{ now()->format('Y-m-d') }}" required></div>
                            <div class="col-auto"><label class="form-label small mb-0">Shift</label>
                                <select name="shift" class="form-select form-select-sm" required><option value="day">Day</option><option value="night">Night</option></select></div>
                            <input type="hidden" name="field_id">
                        </div>
                        @include('overtime._entry_steps', ['p' => 'edit', 'edit' => true])
                    </div>
                </div>
                <div class="modal-footer justify-content-between">
                    <button type="button" class="btn btn-sm btn-outline-danger ot-edit-delete" disabled><i class="bx bx-trash"></i> Delete entry</button>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-ot-close>Cancel</button>
                        <button type="submit" class="btn btn-sm btn-dark ot-edit-save" disabled><i class="bx bx-save"></i> Save changes</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
    <form method="POST" id="ot-delete-form" class="d-none">@csrf @method('DELETE')</form>

    {{-- Void a Finance-approved entry --}}
    <div class="modal ot-modal" id="ot-void-modal" tabindex="-1" role="dialog" aria-modal="true" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" class="modal-content" id="ot-void-form">
                @csrf
                <div class="modal-header"><h6 class="modal-title">Void overtime entry <span id="ot-void-label"></span></h6>
                    <button type="button" class="btn-close" data-ot-close aria-label="Close"></button></div>
                <div class="modal-body">
                    <p class="small text-muted mb-2">Finance has approved this entry, so it can't be edited or deleted. Voiding keeps it on this page, struck through:
                        it no longer counts, is never paid, and the attendance sheet goes back to what it was before.</p>
                    <label class="form-label small mb-0">Reason</label>
                    <input type="text" name="void_reason" class="form-control form-control-sm" minlength="5" maxlength="255" required placeholder="e.g. entered twice, wrong guard">
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-ot-close>Cancel</button>
                    <button class="btn btn-sm btn-danger">Void entry</button></div>
            </form>
        </div>
    </div>
    @endsection

    @section('scripts')
    <script src="{{ asset('libs/jquery/3.7.1/jquery.js') }}"></script>
    <script src="{{ asset('libs/select2/4.1.0-rc.0/js/select2.min.js') }}"></script>
    <style>
        .ot-steps { display: grid; grid-template-columns: repeat(4, minmax(200px, 1fr)); gap: .75rem; align-items: start; white-space: normal; }
        @media (max-width: 1100px) { .ot-steps { grid-template-columns: repeat(2, minmax(200px, 1fr)); } }
        .ot-step { background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; padding: .5rem .6rem; min-width: 0; }
        .ot-step.ot-off { opacity: .55; }
        .ot-step-label { display: block; font-size: .75rem; font-weight: 600; color: #374151; margin-bottom: .3rem; text-transform: none; }
        .ot-num { display: inline-block; width: 1.25rem; height: 1.25rem; line-height: 1.25rem; text-align: center; border-radius: 50%; background: #111827; color: #fff; font-size: .7rem; margin-right: .25rem; }
        .ot-step .select2-container { width: 100% !important; }
        .ot-types { white-space: normal; }
        .ot-type { font-weight: 500; margin-right: .25rem; }
        .ot-warn { color: #a16207; }
        .badge.ot-type-replacement { background: #e0f2fe; color: #075985; }
        .badge.ot-type-shortage { background: #fef3c7; color: #92400e; }
        .badge.ot-type-off_day { background: #ede9fe; color: #5b21b6; }
        .badge.ot-type-other { background: #f3f4f6; color: #374151; }
        tr.ot-voided > td { color: #9ca3af; background: #fafafa; }
        tr.ot-editing > td { background: #e0f2fe !important; }
        .ot-own { border: 1px solid #f0ad4e; background: #fff8e6; color: #7a4b00; border-radius: 6px; padding: .35rem .45rem; white-space: normal; max-width: 320px; }
        .ot-step .ot-own { margin-top: .4rem; max-width: none; }
        .ot-own .btn-sm { font-size: .72rem; background-color: #fff; }
        .ot-own .btn-check:checked + .btn { background-color: #374151; border-color: #374151; color: #fff; }
        .ot-btn-text { font-size: .75rem; margin-left: .15rem; }
    </style>
    <script>
    $(function () {
        // Same scheme and host as this page: behind a proxy / SSL the server can write "http://" or
        // another host into its links, and the browser then blocks every request the page makes.
        const here = u => { const a = new URL(u, window.location.href); return window.location.origin + a.pathname; };
        const employeeUrl = here(@json(route('overtime.lookup.employees')));
        const clientUrl = here(@json(route('overtime.lookup.clients')));
        const clientGuardsUrl = here(@json(route('overtime.lookup.clientGuards')));
        const availableUrl = here(@json(route('overtime.lookup.availableGuards')));
        const ownShiftUrl = here(@json(route('overtime.lookup.ownShift')));
        const storeUrl = here(@json(route('overtime.store')));
        const csrf = @json(csrf_token());

        // The two pop-ups (Edit, Void) are opened by this page itself, not by the theme's Bootstrap
        // script: an older copy of it (no Modal.getOrCreateInstance) made the buttons do nothing.
        // They are moved to the end of <body>, so nothing in the page layout can cover them.
        const $modals = $('.ot-modal').appendTo('body');
        function modal(el) {
            const $m = $(el);
            return {
                show() {
                    if (!$('#ot-backdrop').length) { $('<div id="ot-backdrop" class="modal-backdrop show"></div>').css({ zIndex: 1990, opacity: .5 }).appendTo('body'); }
                    $m.css({ display: 'block', zIndex: 2000 }).addClass('show').attr('aria-hidden', 'false');
                    $('body').addClass('modal-open').css('overflow', 'hidden');
                },
                hide() {
                    $m.removeClass('show').css('display', 'none').attr('aria-hidden', 'true');
                    if (!$modals.filter('.show').length) { $('#ot-backdrop').remove(); $('body').removeClass('modal-open').css('overflow', ''); }
                }
            };
        }
        $(document).on('click', '[data-ot-close]', function () { modal($(this).closest('.ot-modal')[0]).hide(); });
        $modals.on('mousedown', function (e) { if (e.target === this) modal(this).hide(); });   // click outside the box
        $(document).on('keydown', function (e) {
            // Escape closes the pop-up, unless a guard / client list is open in it.
            if (e.key === 'Escape' && !$('.select2-container--open').length) { $modals.filter('.show').each(function () { modal(this).hide(); }); }
        });
        const esc = t => $('<div>').text(t == null ? '' : String(t)).html();
        function errorText(xhr, what) {
            const errs = xhr.responseJSON && xhr.responseJSON.errors;
            if (errs) { return Object.values(errs).flat().join('\n'); }
            const msg = xhr.responseJSON && xhr.responseJSON.message;
            const where = what ? ' [' + what + ']' : '';
            if (xhr.status === 401 || xhr.status === 419) { return 'Your session has expired. Reload the page and sign in again.'; }
            if (xhr.status === 403) { return (msg || 'You are not allowed to do this.') + where; }
            if (xhr.status === 404) { return 'Not found (404): the entry was removed, or the server is still running old routes (php artisan optimize:clear).' + where; }
            if (xhr.status === 500) { return 'Server error (500)' + (msg && msg !== 'Server Error' ? ': ' + msg : '') + '. See storage/logs/laravel.log.' + where; }
            if (xhr.statusText === 'timeout') { return 'The server did not answer in time. Try again.' + where; }
            if (xhr.statusText === 'parsererror' || (xhr.status === 200 && !xhr.responseJSON)) { return 'The server sent a page instead of data: your session may have expired. Reload the page.' + where; }
            if (xhr.status === 0) { return 'The request did not reach the server (network, or blocked by the browser).' + where; }
            return (msg || 'Something went wrong (' + xhr.status + ').') + where;
        }
        // Problems setting up the page are shown, not swallowed (nobody opens the console).
        function pageProblem(text) {
            console.error('[overtime]', text);
            let box = $('#ot-page-problem');
            if (!box.length) { box = $('<div id="ot-page-problem" class="alert alert-danger small"></div>').prependTo($('.container-xxl').first()); }
            box.append($('<div>').text(text));
        }
        if (!$.fn.select2) { pageProblem('The guard / client pickers did not load (select2 is missing). Reload the page; if it stays, check public/libs/select2.'); }

        // Edit: open the modal at once, load the entry from the server, then show the form.
        const $editModal = $('#ot-edit-modal'), $editForm = $('#ot-edit-form');
        $(document).on('click', '.ot-edit', function (ev) {
            // The link opens the edit page; the pop-up only when it is ready (else the link just works).
            if (!$editForm.data('fill')) { return; }
            ev.preventDefault();
            const id = $(this).data('id'), page = this.href;
          try {
            $editForm.removeData('editId');
            $editModal.find('.ot-edit-no').text('#' + id);
            $editModal.find('.ot-edit-loading').removeClass('d-none');
            $editModal.find('.ot-edit-failed, .ot-edit-body').addClass('d-none');
            $editModal.find('.ot-edit-save, .ot-edit-delete').prop('disabled', true);
            modal($editModal[0]).show();
            const url = storeUrl + '/' + id + '/edit';
            $.ajax({ url: url, headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, dataType: 'json', timeout: 20000, cache: false })
                .done(function (e) {
                    $editModal.find('.ot-edit-loading').addClass('d-none');
                    const fill = $editForm.data('fill');
                    if (!e || typeof e !== 'object' || !e.id) {
                        $editModal.find('.ot-edit-failed').removeClass('d-none').text('The server sent a page instead of the entry: your session may have expired. Reload the page. [GET ' + url + ']');
                        return;
                    }
                    if (!fill) {
                        $editModal.find('.ot-edit-failed').removeClass('d-none').text('The edit form could not be set up on this page (see the red note at the top). Reload the page.');
                        return;
                    }
                    try { fill(e); } catch (err) {
                        $editModal.find('.ot-edit-failed').removeClass('d-none').text('Could not put the entry in the form: ' + err.message);
                        console.error(err);
                        return;
                    }
                    $editModal.find('.ot-edit-body').removeClass('d-none');
                    $editModal.find('.ot-edit-note').toggleClass('d-none', !e.reviewed)
                        .text(e.reviewed ? 'This entry has been reviewed. Saving a change sends it back to Branch Review.' : '');
                    $editModal.find('.ot-edit-save, .ot-edit-delete').prop('disabled', false);
                })
                .fail(function (xhr) {
                    $editModal.find('.ot-edit-loading').addClass('d-none');
                    $editModal.find('.ot-edit-failed').removeClass('d-none').text(errorText(xhr, 'GET ' + url))
                        .append(' ', $('<a>').attr('href', page).text('Open the edit page instead'));
                });
          } catch (err) {
            console.error('[overtime] edit pop-up', err);
            window.location.href = page;   // the edit page works without the pop-up
          }
        });

        // Delete, from the row or from the modal.
        $editModal.find('.ot-edit-delete').on('click', function () {
            const id = $editForm.data('editId');
            if (id && confirm('Delete overtime entry #' + id + '?')) {
                $(this).prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Deleting…');
                $('#ot-delete-form').attr('action', storeUrl + '/' + id).trigger('submit');
            }
        });

        // Void (after Finance approval): reason in a modal.
        $(document).on('click', '.ot-void', function (ev) {
            ev.preventDefault();
          try {
            $('#ot-void-form').attr('action', storeUrl + '/' + $(this).data('id') + '/void').find('[name=void_reason]').val('');
            $('#ot-void-label').text($(this).data('label'));
            modal(document.getElementById('ot-void-modal')).show();
          } catch (err) {
            console.error('[overtime] void pop-up', err);
            window.location.href = this.href;   // the void page works without the pop-up
          }
        });

        $('.ot-entry-form').each(function () {
          try {
            const form = $(this);
            const inModal = form.is('#ot-edit-form');
            // In a modal, select2's dropdown has to live inside it or its search box can't be typed in.
            const s2 = o => $.extend({ width: '100%' }, inModal ? { dropdownParent: $('#ot-edit-modal') } : {}, o);
            const val = n => form.find('[name=' + n + ']').val();
            const $client = form.find('.ot-select-client');
            const $absent = form.find('.ot-select-absent');
            const $cover = form.find('.ot-select-cover');
            const $officer = form.find('.ot-select-employee');
            const $reason = form.find('.ot-reason');
            const $note = form.find('[name=absent_employee_note]');
            const $site = form.find('[name=client_site_note]');
            const step = n => form.find('.ot-step').eq(n - 1);
            let filling = false;   // true while an entry is being put into the form: no knock-on changes

            // 1. Client
            $client.select2(s2({
                placeholder: $client.data('placeholder'), allowClear: true,
                ajax: { url: clientUrl, dataType: 'json', delay: 200,
                    data: p => ({ q: p.term, field_id: val('field_id') }), processResults: d => ({ results: d }) }
            }));

            // 2. Guards posted to that client, with what the sheet says for this date/shift
            $absent.select2(s2({ placeholder: 'Choose the client first', allowClear: true, data: [] }));

            // 3. Guards free for this shift
            $cover.select2(s2({
                placeholder: 'Choose the guard covering', allowClear: true,
                ajax: { url: availableUrl, dataType: 'json', delay: 200,
                    data: p => ({ q: p.term, date: val('entry_date'), shift: val('shift'), field_id: val('field_id'), exclude: /^\d+$/.test($absent.val() || '') ? $absent.val() : '',
                        reason: $reason.val() || '', except: form.data('editId') || '' }),
                    processResults: d => ({ results: d }) }
            }));

            $officer.select2(s2({
                placeholder: 'Officer on duty', allowClear: true,
                ajax: { url: employeeUrl, dataType: 'json', delay: 200,
                    data: p => ({ q: p.term, select_name: 'officer_id', field_id: val('field_id') }), processResults: d => ({ results: d }) }
            }));

            function refreshSteps() {
                const hasPost = !!$client.val() || !!$site.val().trim();
                step(2).toggleClass('ot-off', !hasPost);
                step(3).toggleClass('ot-off', !hasPost);
                $cover.prop('disabled', !hasPost);
            }

            const baseAbsent = [{ id: '', text: '' }, { id: 'vacant', text: 'Nobody (post vacant / shortage)' }];
            // keep: leave the guard already chosen selected (editing, or the date / shift changed).
            function loadAbsent(clientId, keep) {
                const kept = keep ? { id: $absent.val(), text: $absent.find('option:selected').text() } : null;
                if (!keep) { $absent.empty().prop('disabled', true); }
                if (!clientId) { $absent.empty().select2(s2({ placeholder: 'Choose the client first', data: [] })); refreshSteps(); return $.Deferred().resolve(); }
                return $.getJSON(clientGuardsUrl, { client_id: clientId, date: val('entry_date'), shift: val('shift'), except: form.data('editId') || '' })
                    .done(function (groups) {
                        let data = baseAbsent.concat(groups);
                        const has = (list, id) => list.some(o => String(o.id) === id || (o.children && has(o.children, id)));
                        if (kept && kept.id && kept.id !== 'vacant' && !has(data, kept.id)) {
                            data = data.concat([{ id: kept.id, text: kept.text }]);   // no longer posted there: keep him anyway
                        }
                        $absent.empty().select2(s2({ placeholder: groups.length ? 'Choose the guard who didn’t show' : 'No guards posted here: post vacant', allowClear: true, data: data }));
                        $absent.prop('disabled', false);
                        if (kept) { $absent.val(kept.id || null).trigger('change.select2'); }
                        else { $absent.val(null).trigger('change'); }
                        refreshSteps();
                    })
                    .fail(function (xhr) { $absent.prop('disabled', false); form.find('.ot-edit-errors').removeClass('d-none').text('Could not load the guards of this client: ' + errorText(xhr, 'GET ' + clientGuardsUrl)); });
            }

            $client.on('change', function () { if (filling) return; loadAbsent($client.val()); $cover.val(null).trigger('change'); });
            form.find('[name=entry_date], [name=shift]').on('change', function () { if (inModal && $client.val()) loadAbsent($client.val(), true); });
            form.find('.ot-site-toggle').on('click', function (e) { e.preventDefault(); $site.toggleClass('d-none').trigger('focus'); });
            $site.on('input', refreshSteps);

            $absent.on('change', function () {
                if (filling) return;
                const v = $absent.val();
                const vacant = v === 'vacant';
                $note.toggleClass('d-none', !vacant);
                if (vacant && !$note.val()) { $note.val('POST VACANT'); }
                if (!vacant) { $note.val(''); }
                // Sensible default reason for what was picked.
                const guardReasons = @json(\App\Support\Attendance\ShiftReasons::guardReasons());
                const r = $reason.val();
                if (v && !vacant && (!r || !guardReasons.includes(r))) { $reason.val('Absent'); }
                if (vacant && (!r || guardReasons.includes(r))) { $reason.val('Shortage'); }
                // The absent guard can't cover - unless he is only off duty (then he can work it himself).
                if (v && $cover.val() === v && $reason.val() !== 'Off Duty') { $cover.val(null).trigger('change'); }
                // "Nobody (post vacant / shortage)" under Replacement: it is a shortage.
                if (vacant && form.find('[name=type]:checked').val() === 'replacement') {
                    form.find('[name=type][value=shortage]').prop('checked', true).trigger('change');
                }
            });

            // Guard taken off his own active shift: it's a move. His post shows "M", not absent, and is one short.
            const $moveNote = form.find('.ot-move-note');
            $cover.on('select2:select', function (e) {
                const phone = e.params.data.phone;
                const $phone = form.find('[name=phone_number]');
                if (phone && !$phone.val()) { $phone.val(phone); }
                const from = e.params.data.moved_from;
                $moveNote.toggleClass('d-none', !from).html(from
                    ? '<strong>Moved</strong> off his own ' + val('shift') + ' shift at ' + esc(from)
                      + '. That post shows <strong>M</strong> (not absent) and will be one guard short. Moving a guard on duty is usually not extra pay: check the amount.'
                    : '');
            });
            $cover.on('select2:clear', () => $moveNote.addClass('d-none').empty());

            // His own shift that day: if nobody marked it yet, ask here. An answer is needed ("Mark later" is one).
            const $own = form.find('.ot-own');
            let ownAsked = 0;
            function askOwn() {
                const n = ++ownAsked, id = $cover.val();
                $own.addClass('d-none').find('[name=own_status]').prop({ checked: false, disabled: true, required: false });
                if (inModal || !id || !$own.length) { return; }
                $.getJSON(ownShiftUrl, { employee_id: id, date: val('entry_date'), shift: val('shift') }).done(function (r) {
                    const a = r && r.ask;
                    if (n !== ownAsked || !a) { return; }   // another guard was picked meanwhile, or nothing to ask
                    const ask = a.started && a.can_mark;
                    const where = '<strong>' + esc(a.shift) + '</strong> shift at <strong>' + esc(a.client) + '</strong>';
                    $own.find('.ot-own-text').html(ask
                        ? (a.fixed ? 'His own ' + where + ' that day is not marked yet. Was he there?'
                                   : 'He has no fixed shift, and his ' + where + ' that day is not marked. Did he work it?')
                        : 'His own ' + where + ' that day ' + (a.started ? 'is not marked yet. Ask whoever takes attendance there to mark it.'
                                                                          : 'has not started yet. Mark it when it has: this page will remind you.'));
                    $own.find('.ot-own-pick').toggleClass('d-none', !ask);
                    $own.find('[name=own_status]').prop({ disabled: !ask, required: ask });
                    $own.removeClass('d-none');
                });
            }
            $cover.on('change', function () { if (!filling) askOwn(); });

            // Type: what the form asks for.
            const help = {
                replacement: 'A guard was absent, sick or on pass, and another covered. Cash today or with salary.',
                shortage: 'Nobody absent, the post was short: a guard worked it after his own shift. Paid with the salary.',
                off_day: 'The guard worked his own weekly day off. Cash today or with salary.',
                other: 'Extra post, event, ...'
            };
            const $payBy = form.find('.ot-pay-by');
            const $payNote = form.find('.ot-pay-note');
            const type = () => form.find('[name=type]:checked').val();
            function applyPay() {
                const exception = type() === 'shortage' && $payBy.val() === 'cash';
                $payNote.toggleClass('d-none', !exception).prop('required', exception);
            }
            function applyType() {
                const t = type();
                const noAbsent = t === 'shortage' || t === 'off_day';
                form.find('.ot-type-help').text(help[t] || '');
                form.find('.ot-absent-label').text(t === 'off_day' ? 'His off day' : (t === 'shortage' ? 'Shortage' : 'Who didn’t show up?'));
                form.find('.ot-cover-label').text(t === 'off_day' ? 'Guard working his off day' : (t === 'shortage' ? 'Guard doing the double duty' : 'Who fills the gap?'));
                $absent.next('.select2').toggleClass('d-none', noAbsent);
                $reason.toggleClass('d-none', noAbsent);
                form.find('.ot-noabsent').toggleClass('d-none', !noAbsent).text(t === 'off_day' ? 'Nobody absent: his own post, on his day off.' : 'Nobody absent: the post was one guard short.');
                if (noAbsent) { $absent.val(null).trigger('change.select2'); $note.addClass('d-none').val(t === 'off_day' ? 'OFF-DAY WORK' : 'SHORTAGE'); $reason.val(t === 'off_day' ? 'Off-day work' : 'Shortage'); }
                else if ($note.val() === 'OFF-DAY WORK' || $note.val() === 'SHORTAGE') { $note.val(''); }
                if (t === 'shortage' && !$payBy.val()) { $payBy.val('salary'); }
                applyPay();
            }
            form.find('[name=type]').on('change', function () { if (!filling) applyType(); });
            $payBy.on('change', applyPay);
            applyType();

            refreshSteps();

            // Off duty: the same guard can work the shift himself.
            function offDutyHint() {
                const off = $reason.val() === 'Off Duty' && /^\d+$/.test($absent.val() || '');
                form.find('.ot-cover-hint').remove();
                if (off) {
                    $cover.closest('.ot-step').append('<div class="small text-muted mt-1 ot-cover-hint">Off duty: he can also be picked here to work the shift himself. He stays OFF on the sheet and shows again below it as O.T cover.</div>');
                }
                return off;
            }
            $reason.on('change', function () {
                if (!offDutyHint() && $cover.val() && $cover.val() === $absent.val()) { $cover.val(null).trigger('change'); }
            });

            // Put a saved entry into the form (the Edit modal), exactly as it was saved.
            const setOption = ($sel, id, text) => {
                $sel.empty();
                if (id) { $sel.append(new Option(text || ('#' + id), String(id), true, true)); }
                $sel.trigger('change.select2');
            };
            form.data('fill', function (e) {
                filling = true;
                form.data('editId', e.id);
                form.find('.ot-edit-errors').addClass('d-none').empty();
                form.find('[name=entry_date]').val(e.entry_date);
                form.find('[name=shift]').val(e.shift);
                form.find('[name=field_id]').val(e.field_id);
                form.find('[name=type][value="' + (e.type || 'other') + '"]').prop('checked', true);
                applyType();
                setOption($client, e.client_id, e.client_text);
                $site.val(e.client_site_note || '').toggleClass('d-none', !e.client_site_note);
                const absentId = e.absent_employee_id ? String(e.absent_employee_id) : (e.type === 'replacement' || e.type === 'other' ? 'vacant' : null);
                $absent.empty().select2(s2({ placeholder: 'Choose the guard who didn’t show', allowClear: true,
                    data: baseAbsent.concat(e.absent_employee_id ? [{ id: String(e.absent_employee_id), text: e.absent_text }] : []) }));
                $absent.prop('disabled', false).val(absentId).trigger('change.select2');
                $note.val(e.absent_employee_note || '').toggleClass('d-none', absentId !== 'vacant');
                $reason.val(e.reason || '');
                setOption($cover, e.ot_employee_id, e.ot_text);
                setOption($officer, e.officer_id, e.officer_text);
                form.find('[name=amount]').val(e.amount);
                form.find('[name=phone_number]').val(e.phone_number || '');
                $payBy.val(e.pay_by || 'cash');
                $payNote.val(e.pay_note || '');
                $moveNote.addClass('d-none').empty();
                applyPay(); refreshSteps(); offDutyHint();
                filling = false;
                // The full list of guards at that client, keeping the one saved.
                if (e.client_id) { loadAbsent(e.client_id, true); }
            });

            // Save via AJAX. New entries reload the page; an edited one opens on its own date, highlighted.
            form.on('submit', function (ev) {
                ev.preventDefault();
                const editId = form.data('editId');
                const $btn = form.find('button[type=submit]');
                const idle = $btn.html();
                const payload = form.serializeArray().filter(f => !(f.name === 'absent_employee_id' && (f.value === 'vacant' || f.value === '' || type() === 'shortage' || type() === 'off_day')));
                if (editId) { payload.push({ name: '_method', value: 'PUT' }); }
                $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Saving…');
                $.ajax({ url: editId ? storeUrl + '/' + editId : storeUrl, method: 'POST', data: $.param(payload),
                         headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' } })
                    .done(function () {
                        if (editId) { window.location.href = storeUrl + '/' + editId + '/open'; } else { window.location.reload(); }
                    })
                    .fail(function (xhr) {
                        $btn.prop('disabled', false).html(idle);
                        if (inModal) {
                            form.find('.ot-edit-errors').removeClass('d-none').html(esc(errorText(xhr, 'PUT ' + storeUrl + '/' + editId)).replace(/\n/g, '<br>'));
                            form.find('.modal-body').scrollTop(0);
                        } else {
                            alert(errorText(xhr, 'POST ' + storeUrl));
                        }
                    });
            });
          } catch (err) {
            pageProblem('Part of the overtime page could not be set up (' + (this.id || 'form') + '): ' + err.message);
          }
        });
    });
    </script>
    @endsection

</x-sales-dashboard>
