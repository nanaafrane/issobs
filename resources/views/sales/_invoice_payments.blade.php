{{-- One cell of the invoice list's payment columns; each payment line keeps the same row across the four cells.
     $payments (InvoicePayments::forInvoices), $part: date | mode | ref | where --}}
@foreach($payments as $p)
    @forelse($p['lines'] as $l)
        <div class="inv-line">
        @if($part === 'date')
            {{ $p['date']?->format('d M Y') }} <a href="{{ url('receipt/' . $p['receipt_id']) }}">{{ receipt_prefix() . $p['receipt_id'] }}</a>
        @elseif($part === 'mode')
            <span class="badge bg-label-{{ ['cash' => 'success', 'cheque' => 'warning', 'transfer' => 'primary', 'momo' => 'info'][$l['mode']] ?? 'secondary' }}">{{ $l['label'] }}</span>
            {{ number_format($l['amount'], 2) }}@if($p['invoices'] > 1) <span class="text-muted" title="One payment for {{ $p['invoices'] }} invoices: the bank statement shows it once, in full">({{ $p['invoices'] }} invoices)</span>@endif
        @elseif($part === 'ref')
            {{ implode(' · ', array_filter([$l['ref'], $l['payer']])) ?: '–' }}
        @elseif(! $p['approved'])
            <span class="text-warning">Awaiting approval{{ $l['bank'] ? ', for ' . $l['bank'] : '' }}</span>
        @else
            <span class="{{ $l['waiting'] ? 'text-danger' : '' }}">{{ $l['where'] ?: '–' }}{{ $l['banked'] ? ', ' . $l['banked']->format('d M Y') : '' }}</span>
        @endif
        </div>
    @empty
        <div class="inv-line">
        @if($part === 'date'){{ $p['date']?->format('d M Y') }} <a href="{{ url('receipt/' . $p['receipt_id']) }}">{{ receipt_prefix() . $p['receipt_id'] }}</a>
        @elseif($part === 'mode')<span class="badge bg-label-secondary">{{ $p['opening'] ? 'Old-system credit' : 'No money received' }}</span>
        @else – @endif
        </div>
    @endforelse
@endforeach
