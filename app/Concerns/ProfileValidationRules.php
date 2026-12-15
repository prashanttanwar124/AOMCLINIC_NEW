<?php

namespace App\Concerns;

use App\Models\User;
use App\Rules\ValidPhoneNumber;
use App\Services\SmsGatewayService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

trait ProfileValidationRules
{
    /**
     * Get the validation rules used to validate user profiles.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string|Closure>>
     */
    protected function profileRules(?int $userId = null): array
    {
        return [
            'name' => $this->nameRules(),
            'email' => $this->emailRules($userId),
            'phone' => $this->phoneRules($userId),
        ];
    }

    /**
     * Get the validation rules used to validate optional user mobile numbers.
     *
     * @return array<int, ValidationRule|array<mixed>|string|Closure>
     */
    protected function phoneRules(?int $userId = null): array
    {
        return [
            'nullable',
            'string',
            'max:30',
            new ValidPhoneNumber(10, 15),
            function (string $attribute, mixed $value, Closure $fail) use ($userId): void {
                if (! filled($value)) {
                    return;
                }

                $smsGateway = app(SmsGatewayService::class);
                $normalizedPhone = $smsGateway->normalizeMobile((string) $value);

                if ($normalizedPhone === null) {
                    $fail('Please enter a valid 10-digit mobile number.');

                    return;
                }

                $duplicateExists = User::query()
                    ->select(['id', 'phone'])
                    ->whereNotNull('phone')
                    ->where('phone', '!=', '')
                    ->when($userId !== null, fn ($query) => $query->whereKeyNot($userId))
                    ->get()
                    ->contains(fn (User $existingUser): bool => $smsGateway->normalizeMobile($existingUser->phone) === $normalizedPhone);

                if ($duplicateExists) {
                    $fail('This mobile number is already associated with another staff account.');
                }
            },
        ];
    }

    /**
     * Get the validation rules used to validate user names.
     *
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function nameRules(): array
    {
        return ['required', 'string', 'max:255'];
    }

    /**
     * Get the validation rules used to validate user emails.
     *
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function emailRules(?int $userId = null): array
    {
        return [
            'required',
            'string',
            'email',
            'max:255',
            $userId === null
                ? Rule::unique(User::class)
                : Rule::unique(User::class)->ignore($userId),
        ];
    }
}
