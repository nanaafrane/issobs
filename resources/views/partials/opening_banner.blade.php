{{-- An invoice or receipt brought from the company's old system (Company setup › Import data). --}}
@if(isset($invoice) && $invoice instanceof \App\Models\Invoice && $invoice->isOpening())
    <div class="alert alert-info d-print-none">
        <strong><i class="bx bx-history"></i> Brought from the old system</strong>
        @if($invoice->legacy_number) as {{ $invoice->legacy_number === 'B/F' ? 'a balance brought forward' : 'invoice ' . $invoice->legacy_number }}@endif.
        Its total is what was still owed at the cut-over date.
        <div class="small mt-1">
            @if($invoice->original_total !== null)Invoiced GH₵{{ number_format($invoice->original_total, 2) }}@endif
            @if((float) $invoice->paid_before_golive > 0) · paid before GH₵{{ number_format($invoice->paid_before_golive, 2) }}@endif
            @if((float) $invoice->wht_before_golive > 0) · WHT withheld GH₵{{ number_format($invoice->wht_before_golive, 2) }}
                ({{ $invoice->wht_certificate_ref ? 'certificate ' . $invoice->wht_certificate_ref : 'certificate still to collect' }})@endif
            @if((float) $invoice->vat7_before_golive > 0) · 7% VAT withheld GH₵{{ number_format($invoice->vat7_before_golive, 2) }}@endif
            @if((float) $invoice->wht_expected > 0 || (float) $invoice->vat7_expected > 0)
                · still to withhold: WHT GH₵{{ number_format((float) $invoice->wht_expected, 2) }}@if((float) $invoice->vat7_expected > 0), 7% VAT GH₵{{ number_format((float) $invoice->vat7_expected, 2) }}@endif
            @endif
            @if($invoice->opening_note) · {{ $invoice->opening_note }}@endif
        </div>
    </div>
@endif
@if(isset($receipt) && $receipt instanceof \App\Models\Receipt && $receipt->isOpening())
    <div class="alert alert-info d-print-none">
        <strong><i class="bx bx-history"></i> Client credit brought from the old system:</strong>
        GH₵{{ number_format((float) $receipt->opening_amount, 2) }}, of which GH₵{{ number_format((float) $receipt->unapplied_amount, 2) }} is still unused.
        No money was received in ISSOBS: it is not in any bank, cash or collection.
        @if($receipt->description)<div class="small mt-1">{{ $receipt->description }}</div>@endif
    </div>
@endif
