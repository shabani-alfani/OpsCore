<?php

namespace App\Services;

use RuntimeException;

class EnvironmentSettingsService
{
    public function __construct(private readonly ?string $path = null) {}

    /** @param array<string, string|int|null> $settings */
    public function write(array $settings): void
    {
        $path = $this->path ?? base_path('.env');
        if (! is_file($path) || ! is_writable($path)) {
            throw new RuntimeException('The environment configuration file is not writable.');
        }
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException('Unable to read environment configuration.');
        }
        foreach ($settings as $key => $value) {
            if ($value === null) {
                continue;
            }
            $line = $key.'='.$this->format((string) $value);
            $pattern = '/^'.preg_quote($key, '/').'=.*$/m';
            $contents = preg_match($pattern, $contents) ? preg_replace($pattern, $line, $contents, 1) : rtrim($contents).PHP_EOL.$line.PHP_EOL;
        }
        $temporary = $path.'.tmp';
        if (file_put_contents($temporary, $contents, LOCK_EX) === false || ! rename($temporary, $path)) {
            @unlink($temporary);
            throw new RuntimeException('Unable to save environment configuration.');
        }
    }

    private function format(string $value): string
    {
        return preg_match('/[\s#"\\\\]/', $value) ? '"'.addcslashes($value, '\\"').'"' : $value;
    }
}
