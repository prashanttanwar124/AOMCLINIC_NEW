<?php

namespace App\Http\Requests\Admin\Balances;

use App\Models\PaymentTransaction;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SettleBalanceRequest extends FormRequest
{
    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'payment_method' => $this->filled('payment_method') ? trim((string) $this->input('payment_method')) : null,
            'notes' => $this->filled('notes') ? trim((string) $this->input('notes')) : null,
        ]);
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('manage patients');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999.99'],
            'payment_method' => ['required', 'string', Rule::in(PaymentTransaction::SETTLEMENT_METHODS)],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Custom error messages for balance settlement.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.required' => 'Please enter the amount being collected.',
            'amount.gt' => 'Collection amount must be greater than ₹0.',
            'payment_method.required' => 'Please choose how the balance was collected.',
            'payment_method.in' => 'Balance must be collected via Cash, UPI, or Net Banking.',
        ];
    }
}
