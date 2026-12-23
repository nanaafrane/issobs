{{ $expense->description }}@if($expense->image) <a href="{{ Storage::disk('public')->url($expense->image) }}" target="_blank" rel="noopener" class="text-nowrap small"><i class="bx bx-paperclip"></i> Receipt</a>@endif
@if($expense->payee || $expense->reference)<div class="small text-muted">{{ implode(' · ', array_filter([$expense->payee, $expense->reference ? 'Ref ' . $expense->reference : null])) }}</div>@endif
@if($expense->rejection_reason)<div class="small text-danger">{{ $expense->rejection_reason }}</div>@endif
