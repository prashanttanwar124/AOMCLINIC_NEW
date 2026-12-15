<?php

namespace App\Http\Requests\Admin\MedicineTracking;

use App\Models\PaymentTransaction;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateMedicineTrackingBookingRequest extends FormRequest
{
    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $merged = [
            'payment_type' => $this->filled('payment_type') ? trim((string) $this->input('payment_type')) : null,
        ];

        if ($this->has('paid_amount')) {
            $merged['paid_amount'] = $this->filled('paid_amount') ? $this->input('paid_amount') : null;
        }

        if ($this->has('paid_payment_method')) {
            $merged['paid_payment_method'] = $this->filled('paid_payment_method')
                ? trim((string) $this->input('paid_payment_method'))
                : null;
        }

        if ($this->has('delivery_address')) {
            $merged['delivery_address'] = $this->filled('delivery_address')
                ? trim((string) $this->input('delivery_address'))
                : null;
        }

        if ($this->has('staff_notes')) {
            $merged['staff_notes'] = $this->filled('staff_notes')
                ? trim((string) $this->input('staff_notes'))
                : null;
        }

        $this->merge($merged);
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
            'medicines' => ['nullable', 'array'],
            'medicines.*.name' => ['required', 'string', 'max:255'],
            'medicines.*.category' => ['nullable', 'string', 'max:50'],
            'medicines.*.size' => ['nullable', 'string', 'max:50'],
            'medicines.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'amount' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'payment_type' => ['required', 'string', 'max:50'],
            'paid_amount' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999.99'],
            'paid_payment_method' => ['sometimes', 'nullable', 'string', Rule::in(PaymentTransaction::SETTLEMENT_METHODS)],
            'delivery_address' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'staff_notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * Validate partial payment bounds when payment_type is Balance.
     *
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $paymentType = Str::lower(trim((string) $this->input('payment_type', '')));
                $totalAmount = (float) $this->input('amount', 0);
                $paidAmount = $this->filled('paid_amount') ? (float) $this->input('paid_amount') : 0.0;

                if ($paymentType === 'balance' && $paidAmount > 0.0) {
                    if ($paidAmount >= $totalAmount) {
                        $validator->errors()->add(
                            'paid_amount',
                            'Partial payment must be less than the total bill amount. Select Cash, UPI, or Net Banking for full payment.',
                        );
                    }

                    if (! $this->filled('paid_payment_method')) {
                        $validator->errors()->add(
                            'paid_payment_method',
                            'Please choose how the partial amount was received (Cash, UPI, or Net Banking).',
                        );
                    }
                }
            },
        ];
    }
}
