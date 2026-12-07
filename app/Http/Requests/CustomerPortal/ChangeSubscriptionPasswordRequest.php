<?php

namespace App\Http\Requests\CustomerPortal;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ChangeSubscriptionPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('customer') !== null;
    }

    protected function getRedirectUrl(): string
    {
        return route('customer.subscriptions.show', ['subscription' => $this->route('subscription')]).'#connection-password';
    }

    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'max:64', Password::min(8), 'confirmed'],
        ];
    }

    public function messages(): array
    {
        return [
            'password.required' => 'Enter a new connection password.',
            'password.confirmed' => 'The two passwords must match.',
        ];
    }
}
