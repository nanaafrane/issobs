<x-sales-dashboard>

    @section('side_nav')
        @include('partials.bank_side_nav')
    @endsection

    @section('content')
    @php
        $e = $expense;
        $key = $e->statusKey();
        $color = ['waiting' => 'warning', 'unpaid' => 'info', 'paid' => 'success', 'rejected' => 'danger'][$key];
        $canDecide = $stage && $e->canActOnStage($user, $stage) && \App\Support\Access\Reach::route('expense.approve');
        $canEdit = $e->isEditableBy($user) && \App\Support\Access\Access::for($user)->coversField('expenses.edit', $e->field_id);
        $canDelete = $e->isDeletableBy($user) && \App\Support\Access\Access::for($user)->coversField('expenses.delete', $e->field_id);
        $people = [1 => $e->creator, 2 => $e->branchReviewer, 3 => $e->financeApprover];
        $treatment = $e->type?->treatment ?? 'cost';
        $source = $e->source();
    @endphp
    <div class="container-xxl flex-grow-1 container-p-y">
        <x-back-link :href="route('expense.list')" label="Expense entries" />

        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mt-1 mb-3">
            <div>
                <h4 class="mb-1">GH₵ {{ number_format((float) $e->amount, 2) }} · {{ $e->type?->name ?? 'No type' }}
                    <span class="badge bg-label-{{ $color }} align-middle fs-6">{{ \App\Models\Expense::STATUSES[$key] }}</span></h4>
                <div class="text-muted small">Expense #{{ $e->id }} · {{ $e->field?->name ?? 'No office' }} · {{ $e->expense_date?->format('l d M Y') }}</div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                @if($canDecide)
                    <form action="{{ route('expense.approve', $e) }}" method="POST">@csrf<button class="btn btn-sm btn-success">Approve</button></form>
                    <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="collapse" data-bs-target="#rejectBox" aria-expanded="false" aria-controls="rejectBox">Reject</button>
                @endif
                @if($key === 'unpaid' && $user->canDo('banking.create'))
                    <a href="{{ route('money.payments.create', ['expenses' => [$e->id]]) }}" class="btn btn-sm btn-primary">Pay</a>
                @endif
                @if($canEdit)<a href="{{ route('expense.edit', $e) }}" class="btn btn-sm btn-outline-primary">Edit</a>@endif
                @if($canDelete)
                    <form action="{{ route('expense.destroy', $e) }}" method="POST" onsubmit="return confirm('Delete this expense?');">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-secondary">Delete</button></form>
                @endif
            </div>
        </div>

        @include('flash-messages')
        @if($canDecide)
            <form action="{{ route('expense.reject', $e) }}" method="POST" class="collapse mb-3" id="rejectBox">@csrf
                <label class="form-label small mb-0" for="rejection_reason">Why is it rejected?</label>
                <div class="d-flex gap-2"><input name="rejection_reason" id="rejection_reason" class="form-control" minlength="5" maxlength="500" required><button class="btn btn-danger">Reject</button></div>
            </form>
        @endif
        @if($leftToOthers->isNotEmpty())
            <div class="alert alert-info py-2 small">You recorded, changed or already approved this expense, so another approver decides it: {{ $leftToOthers->join(', ', ' or ') }}.</div>
        @endif
        @if($e->isRejected() && $e->rejection_reason)
            <div class="alert alert-danger py-2">Rejected: {{ $e->rejection_reason }}</div>
        @endif

        <div class="row g-3">
            <div class="col-lg-7">
                <div class="card h-100"><div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-4 text-muted fw-normal">Description</dt><dd class="col-8">{{ $e->description }}</dd>
                        <dt class="col-4 text-muted fw-normal">Category</dt><dd class="col-8">{{ $e->type?->category?->name ?? '–' }}
                            @if($treatment !== 'cost')<div class="small text-muted">{{ \App\Support\ExpenseTypeBook::TREATMENTS[$treatment] ?? $treatment }}: not counted as a cost</div>@endif</dd>
                        <dt class="col-4 text-muted fw-normal">Paid to</dt><dd class="col-8">{{ $e->payee ?: '–' }}</dd>
                        <dt class="col-4 text-muted fw-normal">Invoice / receipt no.</dt><dd class="col-8">{{ $e->reference ?: '–' }}</dd>
                        @if($source)
                            <dt class="col-4 text-muted fw-normal">Made by</dt>
                            <dd class="col-8">@if($source['url'])<a href="{{ $source['url'] }}">{{ $source['label'] }}</a>@else{{ $source['label'] }}@endif <span class="small text-muted">· change it there</span></dd>
                        @endif
                        <dt class="col-4 text-muted fw-normal">Payment</dt>
                        <dd class="col-8 mb-0">
                            @if($e->payment_id)
                                @if($user->canDo('banking.view'))<a href="{{ route('money.payments.show', $e->payment_id) }}">Paid {{ $e->payment?->payment_date?->format('d M Y') }}</a>@else Paid {{ $e->payment?->payment_date?->format('d M Y') }}@endif
                                @if($e->payment?->bank) from {{ $e->payment->bank->name }}@endif
                            @elseif($e->creditor_entry_id)
                                @if($user->canDo('creditors.view'))<a href="{{ route('creditors.entry', $e->creditor_entry_id) }}">Paid by a creditor</a>@else Paid by a creditor @endif
                            @else Not paid yet @endif
                        </dd>
                    </dl>
                </div></div>
            </div>
            <div class="col-lg-5">
                <div class="card mb-3"><div class="card-body">
                    <h6>Approval</h6>
                    @foreach($e->approvalTimeline() as $s)
                        <div class="d-flex justify-content-between gap-2 {{ $loop->last ? '' : 'mb-2' }}">
                            <div>{{ $s['label'] }}<div class="small text-muted">{{ $s['date'] || $s['status'] === 'rejected' || $s['status'] === 'approved' ? $people[$s['stage']]?->name : '' }}{{ $s['date'] ? ' · ' . $s['date']->format('d M Y H:i') : '' }}</div></div>
                            <span class="badge align-self-start bg-label-{{ ['approved' => 'success', 'rejected' => 'danger'][$s['status']] ?? 'secondary' }}">{{ $s['stage'] === 1 && $s['status'] === 'approved' ? 'recorded' : ($e->isRejected() && $s['status'] === 'waiting' ? '–' : $s['status']) }}</span>
                        </div>
                    @endforeach
                    @if($e->editor)<div class="small text-muted mt-2">Last changed by {{ $e->editor->name }}</div>@endif
                </div></div>
                <div class="card"><div class="card-body">
                    <h6>Receipt</h6>
                    @if($e->image)
                        <a href="{{ Storage::disk('public')->url($e->image) }}" target="_blank" rel="noopener"><img src="{{ Storage::disk('public')->url($e->image) }}" alt="Receipt for expense #{{ $e->id }}" class="img-fluid rounded" style="max-height: 24rem"></a>
                    @else<span class="text-muted small">No picture attached.</span>@endif
                </div></div>
            </div>
        </div>
    </div>
    @endsection

</x-sales-dashboard>
