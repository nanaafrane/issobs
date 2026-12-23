@php
    $stage = $expense->currentStage();
    $canDecide = $stage && $expense->canActOnStage($user, $stage) && \App\Support\Access\Reach::route('expense.approve', $expense);
    $canPay = $expense->statusKey() === 'unpaid' && $user->canDo('banking.create');
    $canEdit = $expense->isEditableBy($user) && \App\Support\Access\Reach::route('expense.edit', $expense);
    $canDelete = $expense->isDeletableBy($user) && \App\Support\Access\Reach::route('expense.destroy', $expense);
@endphp
<div class="dropdown">
    <button type="button" class="btn p-0 dropdown-toggle hide-arrow" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-label="Actions for expense #{{ $expense->id }}"><i class="icon-base bx bx-dots-vertical-rounded text-primary"></i></button>
    <div class="dropdown-menu">
        <a class="dropdown-item" href="{{ route('expense.show', $expense) }}"><i class="icon-base bx bx-bullseye me-2 text-primary"></i> View</a>
        @if($canDecide)
            <form action="{{ route('expense.approve', $expense) }}" method="POST">@csrf
                <button type="submit" class="dropdown-item"><i class="icon-base bx bx-check me-2 text-success"></i> Approve</button></form>
            <form action="{{ route('expense.reject', $expense) }}" method="POST" onsubmit="var r = prompt('Why is expense #{{ $expense->id }} rejected?'); if (!r || r.trim().length < 5) { if (r !== null) alert('Please give a reason (at least 5 characters).'); return false; } this.rejection_reason.value = r;">@csrf
                <input type="hidden" name="rejection_reason">
                <button type="submit" class="dropdown-item"><i class="icon-base bx bx-x me-2 text-danger"></i> Reject</button></form>
        @endif
        @if($canPay)
            <a class="dropdown-item" href="{{ route('money.payments.create', ['expenses' => [$expense->id]]) }}"><i class="icon-base bx bx-money-withdraw me-2 text-primary"></i> Pay</a>
        @endif
        @if($canEdit)
            <a class="dropdown-item" href="{{ route('expense.edit', $expense) }}"><i class="icon-base bx bx-edit-alt me-2 text-primary"></i> Edit</a>
        @endif
        @if($canDelete)
            <form action="{{ route('expense.destroy', $expense) }}" method="POST" onsubmit="return confirm('Delete this expense?');">@csrf @method('DELETE')
                <button type="submit" class="dropdown-item"><i class="icon-base bx bx-trash me-2 text-danger"></i> Delete</button></form>
        @endif
    </div>
</div>
