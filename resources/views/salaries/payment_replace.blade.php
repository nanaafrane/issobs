<x-hr-dashboard>

  @section('side_nav')
    @include('partials.payroll_side_nav')
  @endsection

  @section('content')
  @php
      $money = fn ($v) => number_format((float) $v, 2);
      $who = fn ($s) => trim(($s->employee?->name ?? 'Salary ' . $s->id) . ' ' . employee_no($s->employee_id));
      $where = fn ($s) => \App\Support\SalaryFunding::channelOf($s) === 'bank' ? ($s->bank?->name ?: 'Bank not set') : 'MoMo';
  @endphp
  <div class="container-xxl flex-grow-1 container-p-y">
      <x-back-link :href="route('salary-payments.index', ['month' => \App\Support\PaymentRuns::month($run->salary_month)->format('Y-m')]) . '#payment-' . $run->number" label="Salary payments" />
      <h4 class="mt-1 mb-1">Replace a guard · {{ $label }}</h4>
      <p class="text-muted small mb-3">A guard was ticked by mistake on this payment's pay list and the payment portal paid someone else.
          Take the wrong guard out (he goes back to pending) and record the guard who was really paid in this payment instead.
          Only the difference between their salaries moves on the account.</p>

      @include('flash-messages')
      @if($errors->any())<div class="alert alert-danger">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

      @if($problem)
          <div class="alert alert-warning">{{ $problem }}</div>
      @else
          <form method="POST" action="{{ route('salary-payments.replace.store', $run->id) }}" class="card" id="rpForm">
              @csrf
              <div class="card-body">
                  <div class="row g-3">
                      <div class="col-lg-6">
                          <label class="form-label fw-semibold" for="rpOut">Paid by mistake: take out</label>
                          <input type="search" class="form-control form-control-sm mb-1" placeholder="Search name or ID" data-filter="rpOut">
                          <select name="out_salary" id="rpOut" class="form-select" size="10" required>
                              @foreach($outs as $s)
                                  <option value="{{ $s->id }}" data-net="{{ $s->paid }}" data-channel="{{ \App\Support\SalaryFunding::channelOf($s) }}" @selected(old('out_salary') == $s->id)>
                                      {{ $who($s) }} · {{ $s->field?->name }} · {{ $where($s) }} · {{ $money($s->paid) }}</option>
                              @endforeach
                          </select>
                          <div class="small text-muted">{{ $outs->count() }} guards approved in this payment.</div>
                      </div>
                      <div class="col-lg-6">
                          <label class="form-label fw-semibold" for="rpIn">Really paid: put in</label>
                          <input type="search" class="form-control form-control-sm mb-1" placeholder="Search name or ID" data-filter="rpIn">
                          <select name="in_salary" id="rpIn" class="form-select" size="10" required>
                              @foreach($ins as $s)
                                  <option value="{{ $s->id }}" data-net="{{ $s->toPay() }}" data-channel="{{ \App\Support\SalaryFunding::channelOf($s) }}" @selected(old('in_salary') == $s->id)>
                                      {{ $who($s) }} · {{ $s->field?->name }} · {{ $where($s) }} · {{ $money($s->toPay()) }}</option>
                              @endforeach
                          </select>
                          <div class="small text-muted">Pending, unpaid guards of {{ \App\Support\PaymentRuns::month($run->salary_month)->format('F Y') }}, paid the same way (Bank or MoMo).</div>
                      </div>
                  </div>
                  <div class="alert alert-secondary small mt-3 mb-2" id="rpSum">Choose both guards.</div>
                  <div class="d-flex flex-wrap gap-2 align-items-center">
                      <input type="text" name="note" id="rpNote" class="form-control" style="max-width:32rem" maxlength="{{ \App\Support\SalaryUnapproval::MAX_NOTE }}"
                             minlength="{{ \App\Support\SalaryUnapproval::MIN_NOTE }}" required placeholder="Note: what the payment portal showed" value="{{ old('note') }}">
                      <button class="btn btn-warning" data-loading><i class="bx bx-transfer"></i> Replace</button>
                  </div>
              </div>
          </form>
      @endif

      @if($done->isNotEmpty())
          <div class="card mt-3">
              <div class="card-header py-2"><strong>Replaced in this payment</strong></div>
              <div class="table-responsive"><table class="table table-sm mb-0">
                  <thead><tr><th>#</th><th>Taken out</th><th class="text-end">Amount</th><th>Put in</th><th class="text-end">Amount</th><th>Note</th><th>By</th></tr></thead>
                  <tbody>
                  @foreach($done as $u)
                      <tr>
                          <td class="text-muted">{{ $loop->iteration }}</td>
                          <td>{{ $u->employee_name }} <span class="text-muted small">{{ employee_no($u->employee_id) }}</span></td>
                          <td class="text-end">{{ $money($u->amount) }}</td>
                          <td>{{ $u->replaced_name }} <span class="text-muted small">{{ employee_no($u->replaced_employee_id) }}</span></td>
                          <td class="text-end">{{ $money($u->replaced_amount) }}</td>
                          <td class="text-wrap">{{ $u->note }}</td>
                          <td class="small">{{ $u->by_name }}<br><span class="text-muted">{{ \Carbon\Carbon::parse($u->created_at)->format('d M Y H:i') }}</span></td>
                      </tr>
                  @endforeach
                  </tbody>
              </table></div>
          </div>
      @endif
  </div>
  @endsection

  @section('scripts')
  <script>
  (function () {
      var form = document.getElementById('rpForm');
      if (!form) { return; }
      var out = document.getElementById('rpOut'), inn = document.getElementById('rpIn'), sum = document.getElementById('rpSum');
      var fmt = function (n) { return n.toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
      form.querySelectorAll('[data-filter]').forEach(function (box) {
          box.addEventListener('input', function () {
              var words = box.value.toLowerCase().split(/\s+/).filter(Boolean);
              document.getElementById(box.dataset.filter).querySelectorAll('option').forEach(function (o) {
                  var t = o.textContent.toLowerCase();
                  o.hidden = !words.every(function (w) { return t.indexOf(w) > -1; });
              });
          });
      });
      function pick(sel) { return sel.selectedOptions[0] || null; }
      function update() {
          var a = pick(out), b = pick(inn);
          // Only guards paid the same way as the one taken out.
          inn.querySelectorAll('option').forEach(function (o) { o.disabled = !!a && o.dataset.channel !== a.dataset.channel; });
          if (b && b.disabled) { inn.value = ''; b = null; }
          if (!a || !b) { sum.textContent = 'Choose both guards.'; return; }
          var d = parseFloat(b.dataset.net) - parseFloat(a.dataset.net);
          sum.innerHTML = 'Out: <strong>' + a.textContent.trim() + '</strong><br>In: <strong>' + b.textContent.trim() + '</strong><br>'
              + (Math.abs(d) < 0.005 ? 'Same amount: nothing changes on the account.'
                 : 'The payment pays GH₵ <strong>' + fmt(Math.abs(d)) + '</strong> ' + (d > 0 ? 'more (taken from the account)' : 'less (back on the account)') + '.');
      }
      out.addEventListener('change', update); inn.addEventListener('change', update);
      form.addEventListener('submit', function (e) {
          if (!confirm(sum.innerText + '\n\nReplace?')) { e.preventDefault(); }
      });
      update();
  })();
  </script>
  @endsection
</x-hr-dashboard>
