{{-- Shared by create.blade.php and edit.blade.php. $offices: the ones the user may record for. --}}
@php $receiptFrom = config('expenses.receipt_required_from'); @endphp
<style>
    .expense-form-section { background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; padding: 1.25rem 1.5rem; margin-bottom: 1.25rem; }
    .expense-form-section h6 { font-size: .75rem; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: #6b7280; margin-bottom: 1rem; }
</style>

<div class="expense-form-section">
    <h6>Where &amp; what</h6>
    <div class="row g-3">
        <div class="col-md-6">
            <label for="field_id" class="form-label">Office</label>
            <select name="field_id" id="field_id" class="form-select" required>
                @foreach($offices as $office)
                    <option value="{{ $office->id }}" @selected((int) old('field_id', $selectedFieldId) === $office->id)>{{ $office->name }}{{ $office->parent_field_id ? ' (sub-office)' : '' }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-6">
            <label for="expense_type_id" class="form-label">Expense type</label>
            <select id="expense_type_id" name="expense_type_id" class="form-select" required>
                <option value="">Choose…</option>
                @foreach($types as $category => $list)
                    <optgroup label="{{ $category }}">
                        @foreach($list as $type)<option value="{{ $type->id }}" @selected((int) old('expense_type_id', $expense->expense_type_id ?? 0) === $type->id)>{{ $type->name }}</option>@endforeach
                    </optgroup>
                @endforeach
            </select>
            @can('manage-expense-types')
                <div class="form-text">Not in the list? <a href="{{ route('expense-types.index') }}">Add a type</a>.</div>
            @else
                <div class="form-text">Not in the list? Ask Finance to add it.</div>
            @endcan
            <div id="unusualTypeWarning" class="alert alert-warning mt-2 d-none py-2 px-3 small mb-0">This type isn't usually used at this office. You can still save it if that's correct.</div>
        </div>
    </div>
</div>

<div class="expense-form-section">
    <h6>Details</h6>
    <div class="row g-3">
        <div class="col-12">
            <label for="description" class="form-label">Description</label>
            <textarea name="description" id="description" class="form-control" rows="2" maxlength="255" required>{{ old('description', $expense->description ?? '') }}</textarea>
        </div>
        <div class="col-md-6">
            <label for="amount" class="form-label">Amount</label>
            <div class="input-group">
                <span class="input-group-text">GH₵</span>
                <input type="number" step="0.01" min="0.01" name="amount" id="amount" class="form-control" value="{{ old('amount', $expense->amount ?? '') }}" required>
            </div>
        </div>
        <div class="col-md-6">
            <label for="expense_date" class="form-label">Expense date</label>
            <input type="date" name="expense_date" id="expense_date" class="form-control" max="{{ now()->format('Y-m-d') }}"
                   value="{{ old('expense_date', isset($expense) ? $expense->expense_date?->format('Y-m-d') : now()->format('Y-m-d')) }}" required>
            <div class="form-text">The day it happened. Reports go by this date.</div>
        </div>
        <div class="col-md-6">
            <label for="payee" class="form-label">Paid to <span class="text-muted">(optional)</span></label>
            <input name="payee" id="payee" class="form-control" maxlength="150" value="{{ old('payee', $expense->payee ?? '') }}" placeholder="Supplier or person">
        </div>
        <div class="col-md-6">
            <label for="reference" class="form-label">Invoice / receipt no. <span class="text-muted">(optional)</span></label>
            <input name="reference" id="reference" class="form-control" maxlength="60" value="{{ old('reference', $expense->reference ?? '') }}">
        </div>
        <div class="col-12">
            <label for="image" class="form-label">Picture of the receipt</label>
            <input type="file" name="image" id="image" class="form-control" accept="image/*">
            <div class="form-text">
                @if(isset($expense) && $expense->image)<a href="{{ Storage::disk('public')->url($expense->image) }}" target="_blank" rel="noopener">Current picture</a>. Leave empty to keep it.
                @elseif($receiptFrom !== null)Needed from GH₵ {{ number_format($receiptFrom, 2) }}.
                @else Optional. @endif
            </div>
        </div>
    </div>
</div>

<button type="submit" class="btn btn-primary px-4">{{ isset($expense) ? 'Save changes' : 'Save expense' }}</button>
<a href="{{ isset($expense) ? route('expense.show', $expense) : route('expense.index') }}" class="btn btn-link text-secondary">Cancel</a>

<script>
(function () {
    const typical = @json($typicalTypesByField);   // office id => type ids it usually uses
    const office = document.getElementById('field_id'), type = document.getElementById('expense_type_id'), warning = document.getElementById('unusualTypeWarning');
    function check() {
        const usual = typical[office.value] || [];
        warning.classList.toggle('d-none', !type.value || !usual.length || usual.includes(Number(type.value)));
    }
    office.addEventListener('change', check);
    type.addEventListener('change', check);
    check();
})();
</script>
