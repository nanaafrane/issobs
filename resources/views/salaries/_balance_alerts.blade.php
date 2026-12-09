{{-- Salary accounts whose balance in the system does not cover what they pay: never a stop, a reminder to update it. --}}
@php $balAlerts = \App\Support\SalaryFunding::balanceAlerts(); @endphp
@if($balAlerts)
    <div class="alert alert-warning small mb-3" role="alert" id="spBalanceAlerts">
        <div class="fw-semibold mb-1"><i class="bx bx-error"></i> Update these balances before the next salary payment</div>
        <div class="mb-1">Salaries were funded or paid beyond what the system shows in these accounts. Nothing was stopped; the balance in the system is behind the real one.
            Record the money that came in (<a href="{{ route('money.transfers.create') }}">Money › Transfers</a>) or, if the bank statement differs, an adjustment.</div>
        <ul class="mb-0 ps-3">
            @foreach($balAlerts as $a)
                <li><strong>{{ $a['bank'] }}</strong>: shows GH₵ {{ number_format($a['balance'], 2) }}@if($a['reserved'] > 0), GH₵ {{ number_format($a['reserved'], 2) }} reserved for salaries @endif
                    — short by <strong>GH₵ {{ number_format($a['short'], 2) }}</strong></li>
            @endforeach
        </ul>
    </div>
@endif
