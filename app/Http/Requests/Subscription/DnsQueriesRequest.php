<?php

namespace App\Http\Requests\Subscription;

use Illuminate\Foundation\Http\FormRequest;

class DnsQueriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'required_with:to', 'date'],
            'to' => ['nullable', 'required_with:from', 'date', 'after:from', 'before_or_equal:'.now()->addMinute()->toIso8601String()],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ];
    }

    public function messages(): array
    {
        return [
            'from.required_with' => 'Choose both a start and an end time.',
            'to.required_with' => 'Choose both a start and an end time.',
            'to.after' => 'The end must be after the start.',
            'to.before_or_equal' => 'The end must be in the past.',
        ];
    }
}
