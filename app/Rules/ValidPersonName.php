<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;
use Illuminate\Validation\Validator;

class ValidPersonName implements ValidationRule
{
    /**
     * Placeholder, test, title, or gibberish tokens that must not be accepted as a patient's real name.
     *
     * @var list<string>
     */
    private const BLOCKED_WORDS = [
        'test',
        'testing',
        'tester',
        'demo',
        'fake',
        'dummy',
        'sample',
        'example',
        'temp',
        'temporary',
        'trial',
        'asdf',
        'asdfg',
        'asdfgh',
        'qwerty',
        'qwert',
        'zxcv',
        'zxcvb',
        'zxcvbn',
        'hjkl',
        'yuiop',
        'dfgh',
        'fghj',
        'ghjk',
        'vbnm',
        'abc',
        'abcd',
        'abcde',
        'abcdef',
        'xyz',
        'xyza',
        'pqr',
        'pqrs',
        'user',
        'guest',
        'admin',
        'staff',
        'doctor',
        'patient',
        'clinic',
        'unknown',
        'anonymous',
        'anon',
        'nobody',
        'someone',
        'name',
        'firstname',
        'middlename',
        'lastname',
        'surname',
        'fullname',
        'none',
        'null',
        'nil',
        'na',
        'not',
        'nothing',
        'blank',
        'empty',
        'no',
        'yes',
        'ok',
        'okay',
        'hi',
        'hello',
        'hey',
        'bye',
        'lol',
        'lmao',
        'haha',
        'hehe',
        'random',
        'gibberish',
        'spam',
        'bot',
        'check',
        'checking',
        'try',
        'trying',
        'just',
        'pass',
        'password',
        'login',
        'signup',
        'register',
        'mr',
        'mrs',
        'ms',
        'dr',
        'shri',
        'smt',
        'foo',
        'bar',
        'baz',
        'qux',
        'lorem',
        'ipsum',
        'blah',
    ];

    /**
     * Keyboard rows and alphabet runs used to detect split or typed smash sequences.
     *
     * @var list<string>
     */
    private const KEYBOARD_RUNS = [
        'qwertyuiop',
        'poiuytrewq',
        'asdfghjkl',
        'lkjhgfdsa',
        'zxcvbnm',
        'mnbvcxz',
        'abcdefghijklmnopqrstuvwxyz',
        'zyxwvutsrqponmlkjihgfedcba',
    ];

    public function __construct(
        public string $label = 'Name',
    ) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail("Please enter a valid {$this->lowerLabel()}.");

            return;
        }

        $trimmed = trim(preg_replace('/\s+/', ' ', $value) ?? $value);

        if ($trimmed === '') {
            return;
        }

        if (preg_match('/\d/', $trimmed) === 1) {
            $fail("{$this->label} cannot contain numbers. Please enter your real name.");

            return;
        }

        if (preg_match('/^[\p{L}]+(?:[\s\'-][\p{L}]+)*$/u', $trimmed) !== 1) {
            $fail("{$this->label} should contain letters only (no numbers or special symbols).");

            return;
        }

        $lettersOnly = preg_replace('/[^\p{L}]+/u', '', mb_strtolower($trimmed)) ?? '';

        if (mb_strlen($lettersOnly) < 2) {
            $fail("{$this->label} must be at least 2 letters.");

            return;
        }

        $rawWords = preg_split('/[\s-]+/u', mb_strtolower($trimmed), -1, PREG_SPLIT_NO_EMPTY);
        $tokens = is_array($rawWords)
            ? array_values(array_filter(array_map(
                static fn (string $word): string => str_replace("'", '', $word),
                $rawWords,
            ), static fn (string $word): bool => $word !== ''))
            : [];

        if ($tokens === []) {
            $fail("Please enter your real {$this->lowerLabel()}.");

            return;
        }

        if (in_array($lettersOnly, self::BLOCKED_WORDS, true) || self::isKeyboardRun($lettersOnly)) {
            $fail("Please enter your real {$this->lowerLabel()} (test or placeholder names are not allowed).");

            return;
        }

        foreach ($tokens as $token) {
            if (mb_strlen($token) < 2) {
                $fail("{$this->label} must contain full words of at least 2 letters.");

                return;
            }

            if (in_array($token, self::BLOCKED_WORDS, true)) {
                $fail("Please enter your real {$this->lowerLabel()} (test or placeholder names are not allowed).");

                return;
            }

            if (preg_match('/(.)\1{2,}/u', $token) === 1) {
                $fail("Please enter your real {$this->lowerLabel()}.");

                return;
            }

            if (mb_strlen($token) >= 2 && count(array_unique(mb_str_split($token))) < 2) {
                $fail("Please enter your real {$this->lowerLabel()}.");

                return;
            }

            if (preg_match('/^(.{1,2})\1{2,}$/u', $token) === 1) {
                $fail("Please enter your real {$this->lowerLabel()}.");

                return;
            }

            if (preg_match('/^[a-z]+$/', $token) === 1 && preg_match('/[aeiouy]/', $token) !== 1) {
                $fail("Please enter your real {$this->lowerLabel()}.");

                return;
            }

            if (self::isKeyboardRun($token)) {
                $fail("Please enter your real {$this->lowerLabel()}.");

                return;
            }
        }
    }

    /**
     * Cross-field sanity check across first, middle, and last name to block identical or split keyboard fakes.
     */
    public static function validateFullNameParts(
        Validator $validator,
        mixed $firstName,
        mixed $middleName,
        mixed $lastName,
    ): void {
        if (
            $validator->errors()->has('first_name')
            || $validator->errors()->has('middle_name')
            || $validator->errors()->has('last_name')
        ) {
            return;
        }

        $normalize = static fn (mixed $value): string => preg_replace(
            '/[^\p{L}]+/u',
            '',
            mb_strtolower(trim((string) ($value ?? ''))),
        ) ?? '';

        $first = $normalize($firstName);
        $middle = $normalize($middleName);
        $last = $normalize($lastName);

        if ($first === '' || $middle === '' || $last === '') {
            return;
        }

        if ($first === $middle && $middle === $last) {
            $validator->errors()->add(
                'first_name',
                'First, middle, and last name cannot all be identical. Please enter your real full name.',
            );

            return;
        }

        $joined = $first.$middle.$last;
        if (in_array($joined, self::BLOCKED_WORDS, true) || self::isKeyboardRun($joined)) {
            $validator->errors()->add(
                'first_name',
                'Please enter your real full name (test or placeholder names are not allowed).',
            );
        }
    }

    /**
     * Detect sequential keyboard mash or alphabetical runs of 4+ ASCII letters (e.g. qwerty, asdf, abcd).
     */
    private static function isKeyboardRun(string $value): bool
    {
        if (strlen($value) < 4 || preg_match('/^[a-z]+$/', $value) !== 1) {
            return false;
        }

        foreach (self::KEYBOARD_RUNS as $run) {
            if (str_contains($run, $value)) {
                return true;
            }
        }

        return false;
    }

    private function lowerLabel(): string
    {
        return mb_strtolower($this->label);
    }
}
