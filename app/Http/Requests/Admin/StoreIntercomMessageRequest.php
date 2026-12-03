<?php

namespace App\Http\Requests\Admin;

use App\Models\IntercomMessage;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreIntercomMessageRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() instanceof User && $this->user()->can('access admin panel');
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $body = $this->input('body');
        $targetRole = $this->input('target_role');
        $kind = $this->input('kind');

        $this->merge([
            'body' => is_string($body) ? trim($body) : $body,
            'target_role' => ($targetRole === null || $targetRole === '')
                ? IntercomMessage::TARGET_ALL
                : $targetRole,
            'kind' => ($kind === null || $kind === '')
                ? IntercomMessage::KIND_CUSTOM
                : $kind,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:500'],
            'target_role' => ['nullable', 'string', Rule::in(IntercomMessage::TARGETS)],
            'kind' => ['nullable', 'string', Rule::in(IntercomMessage::KINDS)],
        ];
    }
}
