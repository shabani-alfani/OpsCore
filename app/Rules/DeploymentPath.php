<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class DeploymentPath implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! str_starts_with($value, '/') || str_contains($value, "\0") || preg_match('#(^|/)\.\.(/|$)#', $value)) {
            $fail('The project path must be an absolute path without traversal segments.');

            return;
        }
        $path = rtrim(preg_replace('#/+#', '/', $value), '/') ?: '/';
        foreach ((array) config('deployment.allowed_roots', []) as $root) {
            $root = rtrim((string) $root, '/');
            if ($root !== '' && ($path === $root || str_starts_with($path, $root.'/'))) {
                return;
            }
        }
        $fail('The project path is outside the approved deployment roots.');
    }
}
