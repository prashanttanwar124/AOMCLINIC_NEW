<?php

namespace App\Http\Requests\Admin;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Throwable;

class SendFollowUpRemindersRequest extends FormRequest
{
    public const MAX_DATE_RANGE_DAYS = 31;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('manage patients') ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
        ];
    }

    /**
     * Get the "after" validation callables for the request.
     *
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                try {
                    $fromDate = CarbonImmutable::parse((string) $this->input('from_date'))->startOfDay();
                    $toDate = CarbonImmutable::parse((string) $this->input('to_date'))->startOfDay();
                } catch (Throwable) {
                    return;
                }

                if ($toDate->greaterThan($fromDate->addDays(self::MAX_DATE_RANGE_DAYS))) {
                    $validator->errors()->add(
                        'to_date',
                        'The date range cannot exceed '.self::MAX_DATE_RANGE_DAYS.' days.',
                    );
                }
            },
        ];
    }

    /**
     * Get custom validation messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'to_date.after_or_equal' => 'The end date must be on or after the start date.',
        ];
    }
}
