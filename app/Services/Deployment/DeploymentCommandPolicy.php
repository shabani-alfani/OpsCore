<?php

namespace App\Services\Deployment;

use RuntimeException;

class DeploymentCommandPolicy
{
    private const BLOCKED = ['migrate:fresh', 'migrate:refresh', 'db:wipe', 'schema:drop', 'reset --hard', 'clean -fd', 'rm -rf', 'sudo', 'su'];

    private const ALLOWED_PROGRAMS = ['git', 'php', 'composer', 'npm', 'pnpm', 'yarn', 'pm2'];

    /** @param array<int,string> $command */
    public function assertAllowed(array $command): void
    {
        if ($command === [] || array_filter($command, fn ($part) => ! is_string($part) || str_contains($part, "\0"))) {
            throw new RuntimeException('The generated deployment command is invalid.');
        }
        $program = basename($command[0]);
        if (! in_array($program, self::ALLOWED_PROGRAMS, true)) {
            throw new RuntimeException("Deployment program [{$program}] is not approved.");
        }
        $display = strtolower(implode(' ', $command));
        foreach (self::BLOCKED as $blocked) {
            if (str_contains($display, $blocked)) {
                throw new RuntimeException("Blocked dangerous deployment command: {$blocked}.");
            }
        }
    }
}
