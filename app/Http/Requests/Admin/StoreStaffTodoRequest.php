<?php

namespace App\Http\Requests\Admin;

use App\Models\StaffTodo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStaffTodoRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('access admin panel') ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
            'priority' => ['nullable', 'string', Rule::in([StaffTodo::PRIORITY_NORMAL, StaffTodo::PRIORITY_HIGH])],
            'is_shared' => ['nullable', 'boolean'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * Prepare incoming values before validation.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('title'))) {
            $this->merge(['title' => trim($this->input('title'))]);
        }

        if (is_string($this->input('notes'))) {
            $trimmed = trim($this->input('notes'));
            $this->merge(['notes' => $trimmed === '' ? null : $trimmed]);
        }

        if ($this->input('due_date') === '') {
            $this->merge(['due_date' => null]);
        }
    }
}
