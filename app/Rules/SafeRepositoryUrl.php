<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class SafeRepositoryUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/[\x00-\x1F\x7F]/', $value)) {
            $fail('The repository URL is invalid.');

            return;
        }
        if (preg_match('#^https://#i', $value)) {
            $parts = parse_url($value);
            if ($parts && empty($parts['user']) && empty($parts['pass']) && ! empty($parts['host'])) {
                return;
            }
        }
        if (preg_match('/^(?:ssh:\/\/)?[A-Za-z0-9._-]+@[A-Za-z0-9.-]+(?::\d+)?[\/:][A-Za-z0-9._~\/-]+(?:\.git)?$/', $value)) {
            return;
        }
        $fail('Use an HTTPS or SSH Git URL without embedded credentials.');
    }
}
