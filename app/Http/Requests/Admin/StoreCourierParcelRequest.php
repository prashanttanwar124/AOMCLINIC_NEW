<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCourierParcelRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() instanceof User && $this->user()->can('manage patients');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'patient_id' => ['required', 'integer', 'exists:patients,id'],
            'parcel_status' => ['required', 'string', Rule::in(['order_received', 'packed', 'dispatched', 'in_transit', 'delivered', 'returned'])],
            'parcel_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0'],
            'payment_status' => ['required', 'string', Rule::in(['unpaid', 'partial', 'paid'])],
            'payment_type' => ['nullable', 'string', Rule::in(['Cash', 'UPI', 'Net Banking', 'Balance'])],
            'medicines' => ['nullable', 'array'],
            'medicines.*' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string'],
            'complaints' => ['nullable', 'string'],
            'days_prescription' => ['nullable', 'integer', 'min:1', 'max:365'],
            'notes' => ['nullable', 'string'],
            'delivered_date' => ['nullable', 'date'],
            'instructions_given' => ['nullable', 'boolean'],
            'instruction_note' => ['nullable', 'string'],
        ];
    }
}
