<?php

namespace App\Services\FileManager;

use App\Models\FileServer;
use App\Models\FileServerRoot;
use InvalidArgumentException;
use RuntimeException;

class RemotePathPolicy
{
    public function normalize(string $path): string
    {
        $decoded = $path;
        for ($i = 0; $i < 2; $i++) {
            $next = rawurldecode($decoded);
            if ($next === $decoded) {
                break;
            }
            $decoded = $next;
        }
        if ($decoded === '' || $decoded[0] !== '/' || str_contains($decoded, '\\') || preg_match('/[\x00-\x1F\x7F]/', $decoded)) {
            throw new InvalidArgumentException('A valid absolute POSIX path is required.');
        }
        $segments = explode('/', $decoded);
        foreach ($segments as $segment) {
            if ($segment === '.' || $segment === '..') {
                throw new InvalidArgumentException('Path traversal is not allowed.');
            }
        }
        $normalized = '/'.implode('/', array_values(array_filter($segments, fn (string $segment): bool => $segment !== '')));

        return $normalized === '' ? '/' : $normalized;
    }

    public function authorize(FileServer $server, string $path, string $capability = 'read'): array
    {
        $normalized = $this->normalize($path);
        $flag = match ($capability) {
            'read' => 'can_read',
            'write' => 'can_write',
            'delete' => 'can_delete',
            default => throw new InvalidArgumentException('Unknown path capability.'),
        };
        $server->loadMissing('roots');
        $root = $server->roots->first(function (FileServerRoot $root) use ($normalized, $flag): bool {
            $rootPath = $this->normalize($root->path);

            return $root->{$flag} && ($normalized === $rootPath || str_starts_with($normalized, rtrim($rootPath, '/').'/'));
        });
        if (! $root) {
            throw new RuntimeException("The path is outside an approved {$capability} root.");
        }

        return ['path' => $normalized, 'root' => $root];
    }

    public function assertCanonicalContained(FileServerRoot $root, string $canonical): string
    {
        $normalized = $this->normalize($canonical);
        $rootPath = $this->normalize($root->path);
        if ($normalized !== $rootPath && ! str_starts_with($normalized, rtrim($rootPath, '/').'/')) {
            throw new RuntimeException('The resolved path or symbolic link escapes the approved root.');
        }

        return $normalized;
    }

    public function child(string $directory, string $name): string
    {
        if ($name === '' || $name === '.' || $name === '..' || str_contains($name, '/') || str_contains($name, '\\') || preg_match('/[\x00-\x1F\x7F]/', $name)) {
            throw new InvalidArgumentException('The file or folder name is invalid.');
        }

        return $this->normalize(rtrim($directory, '/').'/'.$name);
    }

    public function isSensitive(string $path): bool
    {
        $name = basename($this->normalize($path));
        foreach (config('file_manager.sensitive_patterns', []) as $pattern) {
            if (fnmatch($pattern, $name, FNM_CASEFOLD)) {
                return true;
            }
        }

        return false;
    }
}
