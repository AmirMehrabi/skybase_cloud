<?php

namespace App\Http\Requests\Billing;

use Illuminate\Foundation\Http\FormRequest;

class InvoiceFiltersRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:150'],
            'customer' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'in:draft,issued,partially_paid,paid,overdue,void'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', ...($this->filled('date_from') ? ['after_or_equal:date_from'] : [])],
        ];
    }

    public function messages(): array
    {
        return ['date_to.after_or_equal' => 'The end date must be on or after the start date.'];
    }
}
