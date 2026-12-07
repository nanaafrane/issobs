<x-sales-dashboard>

    @section('side_nav')
        @include('partials.receipt_side_nav')
    @endsection

    @section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        <h3 class="text-primary mb-1"><i class="icon-base bx bx-block me-2"></i> Voided receipts</h3>
        <p class="text-muted">Receipts are never removed without a trace: each voided receipt, and each one deleted before head office approved it, is kept here with the reason. Its payments were reversed on the day shown. Open one to see everything it recorded: how it was paid, references, the invoices it paid, and the bank and ledger reversals.</p>

        @include('flash-messages')
        @include('partials.client_type_bar', ['typeCounts' => $typeCounts, 'typeSplit' => $typeSplit, 'key' => 'amount', 'label' => 'Voided'])

        <div class="card">
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Receipt</th>
                            <th>Client</th>
                            <th>Receipt date</th>
                            <th class="text-end">Money</th>
                            <th>Paid invoices</th>
                            <th>Reason</th>
                            <th>Voided by</th>
                            <th>Voided on</th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse($voids as $v)
                        @php $r = $v->snapshot['receipt'] ?? []; @endphp
                        <tr>
                            <td><a href="{{ route('receipt.voided.show', $v) }}"><strong>{{ receipt_no($v->receipt_id) }}</strong></a></td>
                            <td>
                                @if($v->client)
                                    <a href="{{ route('receipt.voided.show', $v) }}">{{ $v->client->business_name ?: $v->client->name }}</a><x-client-type-badge :client="$v->client" />
                                @endif
                            </td>
                            <td>{{ !empty($r['receipt_month']) ? \Carbon\Carbon::parse($r['receipt_month'])->format('d M Y') : '' }}</td>
                            <td class="text-end">{{ number_format($v->amount, 2) }}</td>
                            <td class="small">{{ collect($v->snapshot['allocations'] ?? [])->map(fn ($a) => invoice_prefix() . $a['invoice_id'] . ' ' . number_format((float) $a['settled'], 2))->implode(', ') ?: '—' }}</td>
                            <td class="small">
                                @if(($v->kind ?? 'void') === \App\Models\ReceiptVoid::DELETED)
                                    <span class="badge bg-label-warning me-1">Deleted before approval</span>
                                @elseif(($v->kind ?? 'void') === \App\Models\ReceiptVoid::BOUNCED)
                                    <span class="badge bg-label-danger me-1">Cheque bounced</span>
                                @endif
                                {{ $v->reason }}
                            </td>
                            <td>{{ $v->voidedBy?->name }}</td>
                            <td>{{ $v->created_at->format('d M Y H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-muted">No receipts have been voided.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @endsection
</x-sales-dashboard>
