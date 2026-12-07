{{-- "Bounced" for a cheque on the Cheques page (opens #cq-bounce-modal). Only cheque-only receipts; others are edited. --}}
@if($c->only_cheque)
    <button type="button" class="btn btn-sm btn-outline-danger py-0 js-cq-bounce"
        data-action="{{ route('cheques.bounce', $c->id) }}"
        data-what="Receipt {{ receipt_no($c->id) }} · {{ $c->client_name }} · cheque {{ $c->cheque_reference }} ({{ $c->cheque_bank }}) · GH₵ {{ number_format((float) $c->cheque_amount, 2) }}">Bounced</button>
@else
    <span class="text-muted small" title="Also paid by cash, MoMo, transfer or other: edit the receipt and untick Cheque">part cheque</span>
@endif
