<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class EmployeeClientRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // The first day at the new client (attendance follows it: docs/guard-attendance.md).
            'moved_from' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today',
                'after_or_equal:' . now()->subMonthNoOverflow()->startOfMonth()->toDateString()],
            // 'client_id'=> 'nullable|exists:clients,id',
            // 'location'=> 'nullable|string|max:255',
        ];
    }
}
