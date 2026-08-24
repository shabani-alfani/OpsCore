<?php

namespace App\Services\FileManager;

use App\Models\FileServer;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class SftpRemoteFileService
{
    public function __construct(private FileServerConnectionResolver $connections, private RemotePathPolicy $paths) {}

    public function test(FileServer $server): array
    {
        $connection = $this->connections->resolve($server);
        $started = hrtime(true);
        try {
            $output = $this->runBatch($connection, ['pwd']);
            foreach ($server->roots as $root) {
                $authorized = $this->paths->authorize($server, $root->path, 'read');
                $canonical = $this->canonicalDirectoryWithConnection($connection, $authorized['path']);
                $this->paths->assertCanonicalContained($authorized['root'], $canonical);
            }

            return ['success' => true, 'latency_ms' => max(1, (int) round((hrtime(true) - $started) / 1_000_000)), 'sftp' => 'AVAILABLE', 'access' => $server->roots->contains('can_write', true) ? 'READ_WRITE' : 'READ_ONLY', 'message' => 'SSH authentication, host-key validation, SFTP, and allowed roots succeeded.', 'diagnostic' => trim($output)];
        } finally {
            $connection->close();
        }
    }

    public function canonical(FileServer $server, string $path, string $capability = 'read'): string
    {
        $authorized = $this->paths->authorize($server, $path, $capability);
        $connection = $this->connections->resolve($server);
        try {
            return $this->paths->assertCanonicalContained($authorized['root'], $this->canonicalWithConnection($connection, $authorized['path']));
        } finally {
            $connection->close();
        }
    }

    public function listDirectory(FileServer $server, string $path, bool $showHidden = false): array
    {
        $authorized = $this->paths->authorize($server, $path, 'read');
        $connection = $this->connections->resolve($server);
        try {
            $canonical = $this->paths->assertCanonicalContained($authorized['root'], $this->canonicalDirectoryWithConnection($connection, $authorized['path']));
            $output = $this->runBatch($connection, ['ls -la '.$this->quote($canonical)]);
            $entries = $this->parseListing($output, $canonical, $showHidden);
            if (count($entries) > config('file_manager.max_directory_entries', 10000)) {
                throw new RuntimeException('The directory exceeds the configured listing limit. Refine the path.');
            }

            return ['path' => $canonical, 'root' => $authorized['root']->path, 'entries' => $entries];
        } finally {
            $connection->close();
        }
    }

    public function stat(FileServer $server, string $path, string $capability = 'read'): array
    {
        $authorized = $this->paths->authorize($server, $path, $capability);
        $connection = $this->connections->resolve($server);
        try {
            $entry = $this->existingEntryWithConnection($connection, $authorized['path']);
            $entry['path'] = $this->paths->assertCanonicalContained($authorized['root'], $entry['path']);

            return $entry;
        } finally {
            $connection->close();
        }
    }

    public function createDirectory(FileServer $server, string $directory, string $name): string
    {
        $path = $this->paths->child($directory, $name);
        $authorized = $this->paths->authorize($server, $path, 'write');
        $connection = $this->connections->resolve($server);
        try {
            $parent = $this->paths->assertCanonicalContained($authorized['root'], $this->canonicalDirectoryWithConnection($connection, dirname($path)));
            $target = $this->paths->child($parent, basename($path));
            $this->runBatch($connection, ['mkdir '.$this->quote($target)]);

            return $target;
        } finally {
            $connection->close();
        }
    }

    public function rename(FileServer $server, string $source, string $destination): void
    {
        $from = $this->paths->authorize($server, $source, 'write');
        $to = $this->paths->authorize($server, $destination, 'write');
        $connection = $this->connections->resolve($server);
        try {
            $source = $this->existingEntryWithConnection($connection, $from['path']);
            $canonical = $this->paths->assertCanonicalContained($from['root'], $source['path']);
            $parent = $this->paths->assertCanonicalContained($to['root'], $this->canonicalDirectoryWithConnection($connection, dirname($to['path'])));
            $target = $this->paths->child($parent, basename($to['path']));
            $this->runBatch($connection, ['rename '.$this->quote($canonical).' '.$this->quote($target)]);
        } finally {
            $connection->close();
        }
    }

    public function delete(FileServer $server, string $path, bool $directory = false): void
    {
        $authorized = $this->paths->authorize($server, $path, 'delete');
        $connection = $this->connections->resolve($server);
        try {
            $entry = $this->existingEntryWithConnection($connection, $authorized['path']);
            if ($directory && $entry['type'] !== 'DIRECTORY') {
                throw new RuntimeException('The selected path is not a directory.');
            }
            if (! $directory && $entry['type'] === 'DIRECTORY') {
                throw new RuntimeException('A directory must be removed with the directory action.');
            }
            $canonical = $this->paths->assertCanonicalContained($authorized['root'], $entry['path']);
            if ($canonical === $this->paths->normalize($authorized['root']->path)) {
                throw new RuntimeException('An approved root itself cannot be deleted.');
            }
            $this->runBatch($connection, [($directory ? 'rmdir ' : 'rm ').$this->quote($canonical)]);
        } finally {
            $connection->close();
        }
    }

    public function downloadToLocal(FileServer $server, string $remotePath, string $localPath): array
    {
        $authorized = $this->paths->authorize($server, $remotePath, 'read');
        $connection = $this->connections->resolve($server);
        try {
            $entry = $this->existingEntryWithConnection($connection, $authorized['path']);
            if ($entry['type'] !== 'FILE') {
                throw new RuntimeException('Only regular files can be downloaded.');
            }
            $canonical = $this->paths->assertCanonicalContained($authorized['root'], $entry['path']);
            $this->runBatch($connection, ['get '.$this->quote($canonical).' '.$this->quoteLocal($localPath)], max(300, (int) config('file_manager.operation_timeout_seconds', 300)));
            if (! is_file($localPath)) {
                throw new RuntimeException('The remote file was not downloaded.');
            }

            return ['path' => $canonical, 'size' => filesize($localPath) ?: 0, 'checksum' => hash_file('sha256', $localPath)];
        } finally {
            $connection->close();
        }
    }

    public function uploadFromLocal(FileServer $server, string $localPath, string $remotePath, bool $overwrite = false): array
    {
        if (! is_file($localPath) || ! is_readable($localPath)) {
            throw new RuntimeException('The protected staging file is unavailable.');
        }
        $authorized = $this->paths->authorize($server, $remotePath, 'write');
        $connection = $this->connections->resolve($server);
        try {
            $parent = $this->paths->assertCanonicalContained($authorized['root'], $this->canonicalDirectoryWithConnection($connection, dirname($authorized['path'])));
            $target = $this->paths->child($parent, basename($authorized['path']));
            if (! $overwrite && $this->existsWithConnection($connection, $target)) {
                throw new RuntimeException('The destination already exists.');
            }
            $this->runBatch($connection, ['put '.$this->quoteLocal($localPath).' '.$this->quote($target)], max(300, (int) config('file_manager.operation_timeout_seconds', 300)));

            return ['path' => $target, 'size' => filesize($localPath) ?: 0];
        } finally {
            $connection->close();
        }
    }

    public function downloadDirectoryToLocal(FileServer $server, string $remotePath, string $localDirectory): array
    {
        $authorized = $this->paths->authorize($server, $remotePath, 'read');
        if (! is_dir($localDirectory) && ! mkdir($localDirectory, 0700, true) && ! is_dir($localDirectory)) {
            throw new RuntimeException('Unable to create the protected staging directory.');
        }
        $connection = $this->connections->resolve($server);
        try {
            $canonical = $this->paths->assertCanonicalContained($authorized['root'], $this->canonicalDirectoryWithConnection($connection, $authorized['path']));
            $this->runBatch($connection, ['get -r '.$this->quote($canonical).' '.$this->quoteLocal($localDirectory)], max(300, (int) config('file_manager.operation_timeout_seconds', 300)));
            $downloaded = rtrim($localDirectory, '/').'/'.basename($canonical);
            if (! is_dir($downloaded)) {
                throw new RuntimeException('The remote directory was not downloaded.');
            }

            return ['path' => $canonical, 'local_path' => $downloaded, 'size' => $this->directorySize($downloaded)];
        } finally {
            $connection->close();
        }
    }

    public function uploadDirectoryFromLocal(FileServer $server, string $localDirectory, string $remotePath): array
    {
        if (! is_dir($localDirectory) || ! is_readable($localDirectory)) {
            throw new RuntimeException('The protected staged directory is unavailable.');
        }
        $authorized = $this->paths->authorize($server, $remotePath, 'write');
        $connection = $this->connections->resolve($server);
        try {
            $parent = $this->paths->assertCanonicalContained($authorized['root'], $this->canonicalDirectoryWithConnection($connection, dirname($authorized['path'])));
            $target = $this->paths->child($parent, basename($authorized['path']));
            if ($this->existsWithConnection($connection, $target)) {
                throw new RuntimeException('The destination already exists.');
            }
            $this->runBatch($connection, ['put -r '.$this->quoteLocal($localDirectory).' '.$this->quote($target)], max(300, (int) config('file_manager.operation_timeout_seconds', 300)));

            return ['path' => $target, 'size' => $this->directorySize($localDirectory)];
        } finally {
            $connection->close();
        }
    }

    public function checksum(FileServer $server, string $path): string
    {
        $temporary = $this->temporaryPath('checksum-');
        try {
            return $this->downloadToLocal($server, $path, $temporary)['checksum'];
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    public function readSmallText(FileServer $server, string $path): string
    {
        if ($this->paths->isSensitive($path)) {
            throw new RuntimeException('Sensitive files cannot be previewed.');
        }
        $stat = $this->stat($server, $path);
        if (($stat['size'] ?? 0) > config('file_manager.max_preview_bytes', 262144)) {
            throw new RuntimeException('The file exceeds the preview-size policy.');
        }
        $temporary = $this->temporaryPath('preview-');
        try {
            $this->downloadToLocal($server, $path, $temporary);
            $contents = file_get_contents($temporary);
            if ($contents === false || str_contains($contents, "\0")) {
                throw new RuntimeException('Only small text files can be previewed.');
            }

            return $contents;
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    public function listRecursive(FileServer $server, string $root): array
    {
        $pending = [$this->paths->normalize($root)];
        $files = [];
        $limit = (int) config('file_manager.max_directory_entries', 10000);
        while ($pending) {
            $directory = array_shift($pending);
            foreach ($this->listDirectory($server, $directory, true)['entries'] as $entry) {
                if ($entry['type'] === 'SYMLINK') {
                    continue;
                }
                if ($entry['type'] === 'DIRECTORY') {
                    $pending[] = $entry['path'];
                } else {
                    $files[] = $entry;
                }
                if (count($files) + count($pending) > $limit) {
                    throw new RuntimeException('The recursive listing exceeds the configured safety limit.');
                }
            }
        }

        return $files;
    }

    private function canonicalWithConnection(ResolvedFileConnection $connection, string $path): string
    {
        return $this->existingEntryWithConnection($connection, $path)['path'];
    }

    private function canonicalDirectoryWithConnection(ResolvedFileConnection $connection, string $path): string
    {
        $output = $this->runBatch($connection, ['cd '.$this->quote($path), 'pwd']);
        if (preg_match('/Remote working directory:\s*(\/[^\r\n]*)/i', $output, $matches)) {
            return $this->paths->normalize(trim($matches[1]));
        }

        throw new RuntimeException('Unable to resolve the canonical remote directory.');
    }

    private function existingEntryWithConnection(ResolvedFileConnection $connection, string $path): array
    {
        $requested = $this->paths->normalize($path);
        try {
            $canonical = $this->canonicalDirectoryWithConnection($connection, $requested);

            return [
                'name' => $canonical === '/' ? '/' : basename($canonical),
                'path' => $canonical,
                'type' => 'DIRECTORY',
                'size' => 0,
                'owner' => null,
                'group' => null,
                'permissions' => 'directory',
                'modified' => null,
                'sensitive' => $this->paths->isSensitive($canonical),
            ];
        } catch (Throwable) {
            $parent = $this->canonicalDirectoryWithConnection($connection, dirname($requested));
            $target = $this->paths->child($parent, basename($requested));
            $entries = $this->parseListing($this->runBatch($connection, ['ls -l '.$this->quote($target)]), $parent, true);
            foreach ($entries as $entry) {
                if ($entry['path'] === $target) {
                    return $entry;
                }
            }
        }

        throw new RuntimeException('The remote path does not exist or cannot be inspected.');
    }

    private function existsWithConnection(ResolvedFileConnection $connection, string $path): bool
    {
        try {
            $this->existingEntryWithConnection($connection, $path);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function parseListing(string $output, string $directory, bool $showHidden): array
    {
        $entries = [];
        foreach (preg_split('/\R/', $output) as $line) {
            $line = trim($line);
            if (! preg_match('/^([bcdlps-][rwxStTs-]{9})\s+\d+\s+(\S+)\s+(\S+)\s+(\d+)\s+(\S+\s+\d{1,2}\s+(?:\d{4}|\d{1,2}:\d{2}))\s+(.+)$/', $line, $parts)) {
                continue;
            }
            $listedName = preg_replace('/\s+->\s+.*$/', '', $parts[6]);
            $name = str_starts_with($listedName, '/') ? basename($listedName) : $listedName;
            if ($name === '.' || $name === '..' || (! $showHidden && str_starts_with($name, '.'))) {
                continue;
            }
            $type = match ($parts[1][0]) {
                'd' => 'DIRECTORY', 'l' => 'SYMLINK', '-' => 'FILE', default => 'SPECIAL'
            };
            $path = $this->paths->child($directory, $name);
            $entries[] = ['name' => $name, 'path' => $path, 'type' => $type, 'size' => (int) $parts[4], 'owner' => $parts[2], 'group' => $parts[3], 'permissions' => $parts[1], 'modified' => $parts[5], 'sensitive' => $this->paths->isSensitive($path)];
        }

        return $entries;
    }

    private function runBatch(ResolvedFileConnection $connection, array $commands, ?int $timeout = null): string
    {
        $temporary = [];
        try {
            $batch = $this->temporaryFile('fm-sftp-batch-', implode("\n", $commands)."\n");
            $knownHosts = $this->temporaryFile('fm-known-hosts-', $this->knownHostsLine($connection)."\n");
            $temporary = [$batch, $knownHosts];
            $arguments = [(string) config('file_manager.sftp_binary', '/usr/bin/sftp'), '-q', '-b', $batch, '-P', (string) $connection->port, '-o', 'StrictHostKeyChecking=yes', '-o', 'UserKnownHostsFile='.$knownHosts, '-o', 'GlobalKnownHostsFile=/dev/null', '-o', 'IdentitiesOnly=yes', '-o', 'ConnectTimeout='.(int) config('file_manager.connection_timeout_seconds', 15), '-o', 'NumberOfPasswordPrompts=1'];
            $environment = [];
            if ($connection->authenticationMethod === 'PRIVATE_KEY') {
                $keyPath = $connection->credentialPath;
                if ($keyPath !== '') {
                    $resolved = realpath($keyPath);
                    if (! $resolved || ! is_readable($resolved)) {
                        throw new RuntimeException('The configured SSH key path is not readable by OpsCore.');
                    }
                    $keyPath = $resolved;
                } else {
                    $keyPath = $this->temporaryFile('fm-key-', $connection->secret);
                    chmod($keyPath, 0600);
                    $temporary[] = $keyPath;
                }
                $arguments = [...$arguments, '-i', $keyPath, '-o', 'PasswordAuthentication=no', '-o', 'BatchMode='.($connection->passphrase !== '' ? 'no' : 'yes')];
                if ($connection->passphrase !== '') {
                    $askpass = $this->askpass($connection->passphrase);
                    $temporary[] = $askpass;
                    $environment = ['SSH_ASKPASS' => $askpass, 'SSH_ASKPASS_REQUIRE' => 'force', 'DISPLAY' => ':0'];
                }
            } elseif ($connection->authenticationMethod === 'PASSWORD') {
                $askpass = $this->askpass($connection->secret);
                $temporary[] = $askpass;
                $environment = ['SSH_ASKPASS' => $askpass, 'SSH_ASKPASS_REQUIRE' => 'force', 'DISPLAY' => ':0'];
                $arguments = [...$arguments, '-o', 'PubkeyAuthentication=no', '-o', 'PreferredAuthentications=password', '-o', 'BatchMode=no'];
            } else {
                throw new RuntimeException('Unsupported SSH authentication method.');
            }
            $arguments[] = $connection->username.'@'.$connection->host;
            $process = new Process($arguments, null, $environment);
            $process->setTimeout($timeout ?? (int) config('file_manager.operation_timeout_seconds', 300));
            $process->run();
            if (! $process->isSuccessful()) {
                throw new RuntimeException($this->safeError($process->getErrorOutput() ?: $process->getOutput()));
            }

            return $process->getOutput();
        } finally {
            foreach ($temporary as $file) {
                if (is_string($file) && is_file($file)) {
                    @unlink($file);
                }
            }
        }
    }

    private function knownHostsLine(ResolvedFileConnection $connection): string
    {
        $parts = preg_split('/\s+/', trim($connection->trustedHostKey));
        if (count($parts) < 3) {
            throw new RuntimeException('The stored SSH host key is invalid.');
        }
        $host = $connection->port === 22 ? $connection->host : '['.$connection->host.']:'.$connection->port;

        return $host.' '.$parts[1].' '.$parts[2];
    }

    private function quote(string $value): string
    {
        return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
    }

    private function quoteLocal(string $value): string
    {
        $resolvedParent = realpath(dirname($value));
        if (! $resolvedParent) {
            throw new RuntimeException('The local protected staging directory is unavailable.');
        }

        return $this->quote($resolvedParent.'/'.basename($value));
    }

    private function temporaryPath(string $prefix): string
    {
        $directory = (string) config('file_manager.staging_path');
        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('Unable to create the protected staging directory.');
        }
        $path = tempnam($directory, $prefix);
        if (! $path) {
            throw new RuntimeException('Unable to allocate a protected staging file.');
        }
        chmod($path, 0600);

        return $path;
    }

    private function temporaryFile(string $prefix, string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), $prefix);
        if (! $path) {
            throw new RuntimeException('Unable to create a secure temporary file.');
        }
        chmod($path, 0600);
        file_put_contents($path, $contents, LOCK_EX);

        return $path;
    }

    private function askpass(string $secret): string
    {
        $script = $this->temporaryFile('fm-askpass-', "#!/bin/sh\nprintf '%s\\n' ".escapeshellarg($secret)."\n");
        chmod($script, 0700);

        return $script;
    }

    private function safeError(string $message): string
    {
        $message = preg_replace('/\s+/', ' ', trim($message));

        return mb_substr($message === '' ? 'SFTP operation failed.' : $message, 0, 1000);
    }

    private function directorySize(string $directory): int
    {
        $size = 0;
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile() && ! $file->isLink()) {
                $size += $file->getSize();
            }
        }

        return $size;
    }
}
