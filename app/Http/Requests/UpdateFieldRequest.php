<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateFieldRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = $this->route('field')?->id;

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('fields', 'name')->ignore($id)],
            // Sub-offices are one level deep: the parent must be a top-level office.
            'parent_field_id' => ['nullable', 'integer', Rule::exists('fields', 'id')->whereNull('parent_field_id'), Rule::notIn(array_filter([$id]))],
            'bank_id' => ['nullable', 'integer', 'exists:banks,id'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            $id = $this->route('field')?->id;
            if ($id && $this->filled('parent_field_id') && \App\Models\Field::where('parent_field_id', $id)->exists()) {
                $v->errors()->add('parent_field_id', 'This office has sub-offices of its own, so it cannot become a sub-office.');
            }
        }];
    }

    public function attributes(): array
    {
        return ['parent_field_id' => 'parent office', 'bank_id' => 'bank'];
    }
}
