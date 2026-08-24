<?php

namespace App\Services\Deployment;

class DeploymentRedactor
{
    /** @param array<int,string> $secrets */
    public function clean(?string $value, array $secrets = []): string
    {
        $value = (string) $value;
        foreach ($secrets as $secret) {
            if ($secret !== '') {
                $value = str_replace($secret, '[REDACTED]', $value);
            }
        }
        $patterns = [
            '/(?i)(authorization:\s*(?:bearer|basic)\s+)\S+/',
            '/(?i)(password|passwd|token|secret|api[_-]?key)\s*[=:]\s*[^\s]+/',
            '/(?m)^\s*[A-Z][A-Z0-9_]*(?:PASSWORD|TOKEN|SECRET|KEY)[A-Z0-9_]*\s*=.*$/',
            '#https://[^\s/@:]+:[^\s/@]+@#i',
        ];
        $value = preg_replace($patterns, '$1[REDACTED]', $value) ?? '[REDACTION_ERROR]';

        return mb_substr($value, 0, (int) config('deployment.max_log_bytes', 200000));
    }
}
