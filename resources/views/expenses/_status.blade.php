@php
    $key = $expense->statusKey();
    $color = ['waiting' => 'warning', 'unpaid' => 'info', 'paid' => 'success', 'rejected' => 'danger'][$key];
    $steps = collect($expense->approvalTimeline())->map(fn ($s) => $s['label'] . ': ' . $s['status'] . ($s['date'] ? ' ' . $s['date']->format('d M Y') : ''))->implode("\n");
    $link = match (true) {
        (bool) $expense->payment_id => Auth::user()?->canDo('banking.view') ? [route('money.payments.show', $expense->payment_id), 'Payment'] : null,
        (bool) $expense->creditor_entry_id => Auth::user()?->canDo('creditors.view') ? [route('creditors.entry', $expense->creditor_entry_id), 'By a creditor'] : null,
        default => null,
    };
@endphp
<span class="badge bg-label-{{ $color }}" title="{{ $steps }}">{{ \App\Models\Expense::STATUSES[$key] }}</span>
@if($key === 'waiting' && $expense->currentStage())
    <div class="small text-muted">{{ $expense->currentStage() === 2 ? 'Branch' : 'Head office' }}</div>
@elseif($link)
    <div class="small"><a href="{{ $link[0] }}">{{ $link[1] }}</a></div>
@endif
