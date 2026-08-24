<?php

namespace App\Services\FileManager;

use RuntimeException;

class ProtectedStagingService
{
    public function directory(string $prefix): string
    {
        $root = (string) config('file_manager.staging_path');
        if (! is_dir($root) && ! mkdir($root, 0700, true) && ! is_dir($root)) {
            throw new RuntimeException('Unable to create the protected File Manager staging root.');
        }
        $path = $root.'/'.$prefix.'-'.bin2hex(random_bytes(12));
        if (! mkdir($path, 0700, true)) {
            throw new RuntimeException('Unable to allocate protected transfer staging.');
        }

        return $path;
    }

    public function ensureCapacity(int $requiredBytes): void
    {
        if ($requiredBytes > (int) config('file_manager.max_staging_bytes')) {
            throw new RuntimeException('The transfer exceeds the configured OpsCore staging quota.');
        }
        $free = disk_free_space((string) config('file_manager.staging_path'));
        if ($free !== false && $free < $requiredBytes + 100 * 1024 * 1024) {
            throw new RuntimeException('OpsCore staging has insufficient free disk space.');
        }
    }

    public function remove(string $path): void
    {
        $root = realpath((string) config('file_manager.staging_path'));
        $resolved = realpath($path);
        if (! $root || ! $resolved || ($resolved !== $root && ! str_starts_with($resolved, $root.DIRECTORY_SEPARATOR))) {
            return;
        }
        if (is_file($resolved) || is_link($resolved)) {
            @unlink($resolved);

            return;
        }
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($resolved, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $item) {
            if ($item->isLink() || $item->isFile()) {
                @unlink($item->getPathname());
            } else {
                @rmdir($item->getPathname());
            }
        }
        @rmdir($resolved);
    }
}
