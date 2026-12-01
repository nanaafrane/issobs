{{-- Link to the document that posted this ledger line (plain text when the user may not open it).
     @include('banks.partials.ledger_source', ['t' => $line]) --}}
@php
    $src = match (true) {
        (bool) $t->receipt_id => ['Receipt ' . receipt_prefix() . $t->receipt_id, url('receipt', $t->receipt_id), \App\Support\Access\Reach::url('/receipt/' . $t->receipt_id)],
        (bool) $t->deposit_id => ['Deposit #' . $t->deposit_id, route('deposit.show', $t->deposit_id), \App\Support\Access\Reach::route('deposit.show')],
        (bool) $t->payment_id => ['Payment #' . $t->payment_id, route('money.payments.show', $t->payment_id), \App\Support\Access\Reach::route('money.payments.show')],
        (bool) $t->creditor_entry_id => ['Creditor entry #' . $t->creditor_entry_id, route('creditors.entry', $t->creditor_entry_id), \App\Support\Access\Reach::route('creditors.entry')],
        (bool) $t->transfer_id => ['Transfer #' . $t->transfer_id, route('money.transfers.show', $t->transfer_id), \App\Support\Access\Reach::route('money.transfers.show')],
        default => null,
    };
@endphp
@if($src)
    @if($src[2])<a href="{{ $src[1] }}">{{ $src[0] }}</a>@else{{ $src[0] }}@endif
@elseif($t->expense_id)Expense #{{ $t->expense_id }}
@else <span class="text-muted">{{ $t->channel === 'adjustment' ? 'Adjustment' : 'Manual' }}</span>@endif
