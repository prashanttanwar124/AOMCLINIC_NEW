<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class ValidPhoneNumber implements ValidationRule
{
    public function __construct(
        public int $minDigits = 7,
        public int $maxDigits = 15,
    ) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('Please enter a valid phone number.');

            return;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return;
        }

        if (preg_match('/^\+?[0-9\-\s()]+$/', $trimmed) !== 1) {
            $fail('Phone number may only contain digits, spaces, hyphens, parentheses, and a leading +.');

            return;
        }

        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';
        $digitCount = strlen($digits);

        if ($digitCount < $this->minDigits || $digitCount > $this->maxDigits) {
            $fail("Please enter a valid phone number with {$this->minDigits} to {$this->maxDigits} digits.");
        }
    }
}
