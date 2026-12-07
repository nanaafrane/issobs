{{-- One cheque in hand on the Cheques page. $c: ChequeBook::inHand() row; $selectable: can be ticked to deposit / reschedule. --}}
<tr class="{{ $cls }}">
    <td>
        @if($selectable && ($can['deposit'] || $can['reschedule']))
            <input type="checkbox" class="form-check-input js-cq-pick" value="{{ $c->id }}" data-amount="{{ (float) $c->cheque_amount }}" aria-label="Tick cheque on receipt {{ receipt_no($c->id) }}">
        @endif
    </td>
    <td class="text-nowrap">
        {{ $c->cheque_deposit_on?->format('d M Y') ?? '—' }}
        @if($c->due === 'overdue')<span class="badge bg-label-danger ms-1">{{ abs($c->days) }}d late</span>
        @elseif($c->due === 'today')<span class="badge bg-label-warning ms-1">today</span>@endif
    </td>
    <td class="text-nowrap">
        {{ $c->cheque_date?->format('d M Y') ?? '—' }}
        @if($c->post_dated)<span class="badge bg-label-info ms-1" title="Cannot be presented before the date on the cheque">post-dated</span>@endif
    </td>
    <td class="text-nowrap"><a href="{{ url('receipt/' . $c->id) }}">{{ receipt_no($c->id) }}</a></td>
    <td>{{ $c->client_name }}<x-client-type-badge :client="$c" /></td>
    <td>{{ $c->office }}</td>
    <td>{{ $c->cheque_reference }}</td>
    <td>{{ $c->cheque_bank }}</td>
    <td>{{ $c->into_bank ?? '—' }}</td>
    <td class="cq-num">{{ number_format((float) $c->cheque_amount, 2) }}</td>
    <td class="text-end text-nowrap">
        @if(! $c->approved)<span class="badge bg-label-secondary">awaiting approval</span>@endif
        @if($can['reverse'])@include('banks.partials.cheque_bounce_button', ['c' => $c])@endif
    </td>
</tr>
