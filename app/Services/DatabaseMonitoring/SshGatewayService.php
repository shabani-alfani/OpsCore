<?php

namespace App\Services\DatabaseMonitoring;

use App\Models\SshGateway;
use App\Models\User;
use Illuminate\Support\Arr;
use RuntimeException;

class SshGatewayService
{
    public function resolveFor(User $user, array $data): SshGateway
    {
        if ($gatewayId = $data['ssh_gateway_id'] ?? null) {
            $gateway = SshGateway::query()->where('created_by', $user->id)->findOrFail($gatewayId);
            if (! empty($data['ssh_credential'])) {
                $gateway->setCredential($data['ssh_credential']);
                $gateway->setCredentialPath(null);
                if (! empty($data['ssh_authentication_method'])) {
                    $gateway->authentication_method = $data['ssh_authentication_method'];
                }
            }
            if (! empty($data['ssh_credential_path'])) {
                $gateway->setCredentialPath($data['ssh_credential_path']);
                $gateway->encrypted_credential = null;
                if (! empty($data['ssh_authentication_method'])) {
                    $gateway->authentication_method = $data['ssh_authentication_method'];
                }
            }
            if (! empty($data['ssh_passphrase'])) {
                $gateway->setPassphrase((string) $data['ssh_passphrase']);
            }
            $gateway->save();

            return $gateway;
        }

        foreach (['ssh_host', 'ssh_username'] as $required) {
            if (empty($data[$required])) {
                throw new RuntimeException('Enter the bastion host, SSH username, and credential or select an existing SSH gateway.');
            }
        }
        if (($data['ssh_authentication_method'] ?? 'PRIVATE_KEY') === 'PRIVATE_KEY' && empty($data['ssh_credential']) && empty($data['ssh_credential_path'])) {
            throw new RuntimeException('Provide the private key contents or an absolute private-key path on the OpsCore server.');
        }
        if (($data['ssh_authentication_method'] ?? 'PRIVATE_KEY') === 'PASSWORD' && empty($data['ssh_credential'])) {
            throw new RuntimeException('Provide the SSH password.');
        }

        $gateway = new SshGateway([
            'created_by' => $user->id,
            'name' => $data['ssh_gateway_name'] ?: "{$data['ssh_host']}:{$data['ssh_port']}",
            'host' => $data['ssh_host'],
            'port' => $data['ssh_port'],
            'username' => $data['ssh_username'],
            'authentication_method' => $data['ssh_authentication_method'],
            'status' => 'UNKNOWN',
        ]);
        if (! empty($data['ssh_credential'])) {
            $gateway->setCredential($data['ssh_credential']);
        }
        if (! empty($data['ssh_credential_path'])) {
            $gateway->setCredentialPath($data['ssh_credential_path']);
        }
        $gateway->setPassphrase((string) ($data['ssh_passphrase'] ?? ''));
        $gateway->save();

        return $gateway;
    }

    public function buildForTest(User $user, array $data): SshGateway
    {
        if ($gatewayId = $data['ssh_gateway_id'] ?? null) {
            $existing = SshGateway::query()->where('created_by', $user->id)->findOrFail($gatewayId);
            $gateway = $existing->replicate();
            if (! empty($data['ssh_host'])) {
                $gateway->host = $data['ssh_host'];
            }
            if (! empty($data['ssh_port'])) {
                $gateway->port = $data['ssh_port'];
            }
            if (! empty($data['ssh_username'])) {
                $gateway->username = $data['ssh_username'];
            }
            if (! empty($data['ssh_authentication_method'])) {
                $gateway->authentication_method = $data['ssh_authentication_method'];
            }
        } else {
            $gateway = new SshGateway([
                'name' => $data['ssh_gateway_name'] ?: "{$data['ssh_host']}:{$data['ssh_port']}",
                'host' => $data['ssh_host'],
                'port' => $data['ssh_port'],
                'username' => $data['ssh_username'],
                'authentication_method' => $data['ssh_authentication_method'],
            ]);
        }
        if (! empty($data['ssh_credential'])) {
            $gateway->setCredential($data['ssh_credential']);
            $gateway->setCredentialPath(null);
        } elseif (! empty($data['ssh_credential_path'])) {
            $gateway->setCredentialPath($data['ssh_credential_path']);
            $gateway->encrypted_credential = null;
        }
        if (! empty($data['ssh_passphrase'])) {
            $gateway->setPassphrase((string) $data['ssh_passphrase']);
        }

        return $gateway;
    }

    /** @return array<string,mixed> */
    public function safePayload(SshGateway $gateway): array
    {
        return Arr::only($gateway->toArray(), ['id', 'name', 'host', 'port', 'username', 'authentication_method', 'host_key_type', 'host_key_fingerprint', 'host_key_verified_at', 'status', 'last_checked_at']);
    }
}
