<?php

namespace App\Services\FileManager;

use RuntimeException;
use Symfony\Component\Process\Process;

class LocalArchiveService
{
    public function create(string $source, string $destination, string $format): string
    {
        $source = realpath($source) ?: throw new RuntimeException('The staged source is unavailable.');
        $parent = realpath(dirname($source)) ?: throw new RuntimeException('The staging parent is unavailable.');
        $name = basename($source);
        $arguments = match ($format) {
            'TAR' => ['/usr/bin/tar', '-C', $parent, '-cf', $destination, $name],
            'TAR_GZ' => ['/usr/bin/tar', '-C', $parent, '-czf', $destination, $name],
            'ZIP' => ['/usr/bin/zip', '-q', '-r', $destination, $name],
            default => throw new RuntimeException('Unsupported archive format.'),
        };
        $process = new Process($arguments, $format === 'ZIP' ? $parent : null);
        $process->setTimeout((int) config('file_manager.operation_timeout_seconds', 300));
        $process->run();
        if (! $process->isSuccessful() || ! is_file($destination)) {
            throw new RuntimeException('Archive creation failed: '.mb_substr(trim($process->getErrorOutput()), 0, 500));
        }
        chmod($destination, 0600);

        return $destination;
    }

    public function extract(string $archive, string $destination): string
    {
        $archive = realpath($archive) ?: throw new RuntimeException('The staged archive is unavailable.');
        if (! is_dir($destination) && ! mkdir($destination, 0700, true) && ! is_dir($destination)) {
            throw new RuntimeException('Unable to create the extraction staging directory.');
        }
        $extension = strtolower($archive);
        $listArguments = str_ends_with($extension, '.zip') ? ['/usr/bin/unzip', '-Z1', $archive] : ['/usr/bin/tar', '-tf', $archive];
        $listing = new Process($listArguments);
        $listing->setTimeout(120);
        $listing->run();
        if (! $listing->isSuccessful()) {
            throw new RuntimeException('The archive could not be inspected.');
        }
        foreach (preg_split('/\R/', trim($listing->getOutput())) as $entry) {
            if ($entry === '') {
                continue;
            }
            $decoded = rawurldecode($entry);
            if (str_starts_with($decoded, '/') || str_contains($decoded, '\\') || preg_match('#(^|/)\.\.(/|$)#', $decoded) || preg_match('/[\x00-\x1F\x7F]/', $decoded)) {
                throw new RuntimeException('Archive extraction blocked: an entry escapes the destination.');
            }
        }
        $arguments = str_ends_with($extension, '.zip') ? ['/usr/bin/unzip', '-q', $archive, '-d', $destination] : ['/usr/bin/tar', '-xf', $archive, '-C', $destination, '--no-same-owner', '--no-same-permissions'];
        $extract = new Process($arguments);
        $extract->setTimeout((int) config('file_manager.operation_timeout_seconds', 300));
        $extract->run();
        if (! $extract->isSuccessful()) {
            throw new RuntimeException('Archive extraction failed: '.mb_substr(trim($extract->getErrorOutput()), 0, 500));
        }

        return $destination;
    }
}
