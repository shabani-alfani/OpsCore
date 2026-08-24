<?php

namespace App\Services\Deployment;

use App\Models\DeploymentCredential;
use App\Models\DeploymentProject;
use RuntimeException;

class GitRepositoryService
{
    public function __construct(private DeploymentProcessRunnerContract $runner) {}

    public function test(DeploymentProject $project): array
    {
        return $this->withEnvironment($project->gitCredential, function (array $environment, array $secrets) use ($project): array {
            $reference = $this->remoteReference($project);
            $result = $this->runner->run([config('deployment.git_binary'), 'ls-remote', '--exit-code', $project->repository_url, $reference], base_path(), 60, $environment, $secrets);
            if (! $result['successful']) {
                throw new RuntimeException('Repository connection failed: '.($result['error'] ?: 'requested source was not found.'));
            }
            $sha = strtolower((string) strtok(trim($result['output']), "\t "));
            if (! preg_match('/^[a-f0-9]{40}$/', $sha)) {
                throw new RuntimeException('Git did not return a valid commit SHA for the requested source.');
            }

            return ['provider' => $project->repository_provider, 'repository' => $this->safeRepositoryName($project->repository_url), 'reference' => $project->source_reference, 'commit' => $sha];
        });
    }

    public function resolve(DeploymentProject $project): string
    {
        if ($project->source_type === 'COMMIT') {
            if (! preg_match('/^[a-f0-9]{40}$/i', $project->source_reference)) {
                throw new RuntimeException('A specific commit must be a full 40-character SHA.');
            }

            return strtolower($project->source_reference);
        }

        return $this->test($project)['commit'];
    }

    public function run(DeploymentProject $project, array $command, string $workingDirectory, int $timeout): array
    {
        return $this->withEnvironment($project->gitCredential, fn (array $environment, array $secrets) => $this->runner->run($command, $workingDirectory, $timeout, $environment, $secrets));
    }

    private function remoteReference(DeploymentProject $project): string
    {
        return match ($project->source_type) {
            'BRANCH' => 'refs/heads/'.$project->source_reference, 'TAG' => 'refs/tags/'.$project->source_reference.'^{}', default => $project->source_reference
        };
    }

    private function safeRepositoryName(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH) ?: preg_replace('/^[^:]+:/', '', $url);

        return trim(preg_replace('/\.git$/', '', (string) $path), '/');
    }

    private function withEnvironment(?DeploymentCredential $credential, callable $callback): mixed
    {
        $environment = ['GIT_TERMINAL_PROMPT' => '0'];
        $secrets = [];
        $temporary = [];
        try {
            if ($credential) {
                $secret = $credential->secret();
                $secrets[] = $secret;
                if ($credential->credential_type === 'GIT_TOKEN') {
                    $askpass = tempnam(sys_get_temp_dir(), 'opscore-git-');
                    file_put_contents($askpass, <<<'SH'
#!/bin/sh
case "$1" in
  *Username*) printf '%s' "$OPscoreGitUser" ;;
  *) printf '%s' "$OPscoreGitToken" ;;
esac
SH);
                    chmod($askpass, 0700);
                    $temporary[] = $askpass;
                    $environment += ['GIT_ASKPASS' => $askpass, 'OPscoreGitUser' => $credential->username ?: 'oauth2', 'OPscoreGitToken' => $secret];
                } elseif ($credential->credential_type === 'GIT_SSH_KEY') {
                    $key = tempnam(sys_get_temp_dir(), 'opscore-key-');
                    file_put_contents($key, $secret);
                    chmod($key, 0600);
                    $temporary[] = $key;
                    $environment['GIT_SSH_COMMAND'] = 'ssh -i '.escapeshellarg($key).' -o IdentitiesOnly=yes -o BatchMode=yes -o StrictHostKeyChecking=yes';
                    if ($credential->passphrase() !== '') {
                        $passphrase = $credential->passphrase();
                        $secrets[] = $passphrase;
                        $sshAskpass = tempnam(sys_get_temp_dir(), 'opscore-ssh-');
                        file_put_contents($sshAskpass, "#!/bin/sh\nprintf '%s' \"\$OPscoreSshPassphrase\"\n");
                        chmod($sshAskpass, 0700);
                        $temporary[] = $sshAskpass;
                        $environment += ['SSH_ASKPASS' => $sshAskpass, 'SSH_ASKPASS_REQUIRE' => 'force', 'DISPLAY' => 'opscore', 'OPscoreSshPassphrase' => $passphrase];
                    }
                } else {
                    throw new RuntimeException('The selected credential type cannot authenticate a Git repository.');
                }
                $credential->forceFill(['last_used_at' => now()])->save();
            }

            return $callback($environment, $secrets);
        } finally {
            foreach ($temporary as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
        }
    }
}
