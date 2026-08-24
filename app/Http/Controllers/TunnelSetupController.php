<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreManagedTunnelRequest;
use App\Models\ManagedTunnel;
use App\Models\SshGateway;
use App\Services\DatabaseMonitoring\SshGatewayService;
use App\Services\DatabaseMonitoring\SshHostKeyInspector;
use App\Services\DatabaseMonitoring\SshTunnelManager;
use App\Services\ManagedTunnelManager;
use App\Services\TunnelAuditService;
use App\Services\TunnelCommandGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Throwable;

class TunnelSetupController extends Controller
{
    public function index(Request $request): Response
    {
        $tunnels = ManagedTunnel::query()->where('created_by', $request->user()->id)->with('gateway')->latest()->get();
        $gateways = SshGateway::query()->where('created_by', $request->user()->id)->orderBy('name')->get();

        return response()->view('tunnel-setup', compact('tunnels', 'gateways'));
    }

    public function store(StoreManagedTunnelRequest $request, SshGatewayService $gateways, ManagedTunnelManager $manager, TunnelAuditService $audit): JsonResponse
    {
        Gate::authorize('create', ManagedTunnel::class);
        $data = $request->validated();
        $gateway = $gateways->resolveFor($request->user(), $data);
        $tunnel = new ManagedTunnel(['created_by' => $request->user()->id, 'ssh_gateway_id' => $gateway->id, ...Arr::only($data, ['name', 'description', 'environment', 'tunnel_type', 'service_type', 'database_engine', 'target_host', 'target_port', 'database_username', 'access_mode', 'server_alive_interval', 'server_alive_count_max', 'connect_timeout_seconds'])]);
        $tunnel->setDatabaseCredential($data['database_credential'] ?? null);
        $tunnel->save();
        $audit->record($tunnel, $request->user(), 'TUNNEL_CREATED', ['type' => $tunnel->tunnel_type, 'target' => $tunnel->target_host.':'.$tunnel->target_port], $request->ip());
        $message = 'Tunnel saved in OFF state.';
        if ($data['switch_on'] && $gateway->isHostKeyVerified()) {
            $manager->requestStart($tunnel->load('gateway'));
            $message = 'Tunnel saved and start requested. Run the tunnel manager under your process supervisor.';
        } elseif ($data['switch_on']) {
            $message = 'Tunnel saved in OFF state. Inspect and trust the SSH host-key fingerprint before switching it on.';
        }

        return response()->json(['message' => $message, 'tunnel' => $this->payload($tunnel->fresh('gateway'))], 201);
    }

    public function show(ManagedTunnel $tunnel): JsonResponse
    {
        Gate::authorize('view', $tunnel);

        return response()->json(['tunnel' => $this->payload($tunnel->load('gateway'))]);
    }

    public function update(StoreManagedTunnelRequest $request, ManagedTunnel $tunnel, SshGatewayService $gateways, TunnelAuditService $audit): JsonResponse
    {
        Gate::authorize('update', $tunnel);
        $data = $request->validated();
        abort_if($tunnel->desired_enabled, 422, 'Switch the tunnel OFF before changing its forwarding configuration.');
        $gateway = $gateways->resolveFor($request->user(), $data);
        $tunnel->update(['ssh_gateway_id' => $gateway->id, ...Arr::only($data, ['name', 'description', 'environment', 'tunnel_type', 'service_type', 'database_engine', 'target_host', 'target_port', 'database_username', 'access_mode', 'server_alive_interval', 'server_alive_count_max', 'connect_timeout_seconds'])]);
        $tunnel->setDatabaseCredential($data['database_credential'] ?? null);
        $tunnel->save();
        $audit->record($tunnel, $request->user(), 'TUNNEL_UPDATED', [], $request->ip());

        return response()->json(['message' => 'Tunnel configuration updated.', 'tunnel' => $this->payload($tunnel->fresh('gateway'))]);
    }

    public function destroy(Request $request, ManagedTunnel $tunnel, TunnelAuditService $audit): JsonResponse
    {
        Gate::authorize('delete', $tunnel);
        abort_if($tunnel->desired_enabled, 422, 'Switch the tunnel OFF before disabling it.');
        $audit->record($tunnel, $request->user(), 'TUNNEL_DISABLED', [], $request->ip());
        $tunnel->update(['runtime_state' => 'DISABLED']);
        $tunnel->delete();

        return response()->json(['message' => 'Tunnel disabled. Audit history was retained.']);
    }

    public function control(Request $request, ManagedTunnel $tunnel, ManagedTunnelManager $manager, TunnelAuditService $audit): JsonResponse
    {
        Gate::authorize('update', $tunnel);
        $action = $request->validate(['action' => ['required', 'in:start,stop,restart']])['action'];
        $tunnel->load('gateway');
        try {
            match ($action) {
                'start' => $manager->requestStart($tunnel), 'stop' => $manager->requestStop($tunnel), 'restart' => $manager->requestRestart($tunnel)
            };
        } catch (Throwable $exception) {
            return response()->json(['message' => mb_substr($exception->getMessage(), 0, 1000)], 422);
        }
        $audit->record($tunnel, $request->user(), 'TUNNEL_'.strtoupper($action).'_REQUESTED', [], $request->ip());

        return response()->json(['message' => "Tunnel {$action} requested. The backend manager will reconcile it.", 'tunnel' => $this->payload($tunnel->fresh('gateway'))]);
    }

    public function test(ManagedTunnel $tunnel, ManagedTunnelManager $manager, TunnelAuditService $audit, Request $request): JsonResponse
    {
        Gate::authorize('update', $tunnel);
        try {
            $result = $manager->test($tunnel->load('gateway'));
            $audit->record($tunnel, $request->user(), 'TUNNEL_TEST_SUCCEEDED', [], $request->ip());

            return response()->json(['message' => $result['message'], 'result' => $result]);
        } catch (Throwable $e) {
            $audit->record($tunnel, $request->user(), 'TUNNEL_TEST_FAILED', ['error_code' => 'TUNNEL_TEST_FAILED'], $request->ip());

            return response()->json(['message' => mb_substr($e->getMessage(), 0, 1000)], 422);
        }
    }

    public function testGateway(Request $request, SshGatewayService $gateways, SshTunnelManager $manager): JsonResponse
    {
        Gate::authorize('create', ManagedTunnel::class);
        $data = $request->validate(['ssh_gateway_id' => ['nullable', 'integer', 'exists:ssh_gateways,id'], 'ssh_gateway_name' => ['nullable', 'string', 'max:120'], 'ssh_host' => ['nullable', 'string', 'max:255'], 'ssh_port' => ['required', 'integer', 'between:1,65535'], 'ssh_username' => ['nullable', 'string', 'max:255'], 'ssh_authentication_method' => ['required', 'in:PRIVATE_KEY,PASSWORD'], 'ssh_credential' => ['nullable', 'string', 'max:20000'], 'ssh_credential_path' => ['nullable', 'string', 'max:4096'], 'ssh_passphrase' => ['nullable', 'string', 'max:2048']]);
        $gateway = ! empty($data['ssh_gateway_id']) ? SshGateway::query()->whereKey($data['ssh_gateway_id'])->where('created_by', $request->user()->id)->firstOrFail() : $gateways->buildForTest($request->user(), $data);
        $result = $manager->testGateway($gateway);

        return response()->json(['message' => $result['message'], 'result' => $result], $result['success'] ? 200 : 422);
    }

    public function inspect(Request $request, ManagedTunnel $tunnel, SshHostKeyInspector $inspector): JsonResponse
    {
        Gate::authorize('update', $tunnel);
        $gateway = $tunnel->gateway;
        try {
            $key = $inspector->inspect($gateway->host, $gateway->port);

            return response()->json(['host_key' => ['type' => $key['type'], 'fingerprint' => $key['fingerprint'], 'verified' => $gateway->isHostKeyVerified() && hash_equals((string) $gateway->host_key_fingerprint, $key['fingerprint'])]]);
        } catch (Throwable $e) {
            return response()->json(['message' => mb_substr($e->getMessage(), 0, 1000)], 422);
        }
    }

    public function trust(Request $request, ManagedTunnel $tunnel, SshHostKeyInspector $inspector, TunnelAuditService $audit): JsonResponse
    {
        Gate::authorize('update', $tunnel);
        $fingerprint = $request->validate(['fingerprint' => ['required', 'string', 'max:255']])['fingerprint'];
        $key = $inspector->inspect($tunnel->gateway->host, $tunnel->gateway->port);
        abort_unless(hash_equals($key['fingerprint'], $fingerprint), 422, 'The supplied fingerprint no longer matches the bastion.');
        $tunnel->gateway->update(['trusted_host_key' => $key['key'], 'host_key_type' => $key['type'], 'host_key_fingerprint' => $key['fingerprint'], 'host_key_verified_at' => now(), 'host_key_verified_by' => $request->user()->id, 'status' => 'UNKNOWN']);
        $audit->record($tunnel, $request->user(), 'SSH_HOST_KEY_TRUSTED', ['fingerprint' => $key['fingerprint']], $request->ip());

        return response()->json(['message' => 'SSH host-key fingerprint trusted.']);
    }

    public function command(Request $request, ManagedTunnel $tunnel, TunnelCommandGenerator $generator, TunnelAuditService $audit): JsonResponse
    {
        Gate::authorize('view', $tunnel);
        $data = $request->validate(['local_port' => ['required', 'integer', 'between:1024,65535'], 'local_key_path' => ['nullable', 'string', 'max:4096']]);
        $result = $generator->generate($tunnel->load('gateway'), $data['local_port'], $data['local_key_path'] ?? null);
        $audit->record($tunnel, $request->user(), 'TUNNEL_COMMAND_GENERATED', ['local_port' => $data['local_port']], $request->ip());

        return response()->json($result);
    }

    private function payload(ManagedTunnel $tunnel): array
    {
        return Arr::except($tunnel->toArray(), ['encrypted_database_credential', 'process_identifier']) + ['gateway' => app(SshGatewayService::class)->safePayload($tunnel->gateway), 'database_credential_configured' => (bool) $tunnel->encrypted_database_credential, 'temporary_client_access_available' => (bool) config('tunnels.temporary_client_access.enabled'), 'temporary_client_access_reason' => config('tunnels.temporary_client_access.reason')];
    }
}
