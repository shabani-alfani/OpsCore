<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMonitoredDatabaseServerRequest;
use App\Http\Requests\TestSshGatewayRequest;
use App\Models\DatabaseServerTunnel;
use App\Models\ManagedTunnel;
use App\Models\MonitoredDatabaseServer;
use App\Models\MonitoredServer;
use App\Models\SshGateway;
use App\Services\DatabaseMonitoring\DatabaseMonitorNotificationService;
use App\Services\DatabaseMonitoring\DatabaseMonitorService;
use App\Services\DatabaseMonitoring\SshGatewayService;
use App\Services\DatabaseMonitoring\SshHostKeyInspector;
use App\Services\DatabaseMonitoring\SshTunnelManager;
use App\Services\DatabaseMonitoring\SshTunnelUnavailableException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Throwable;

class DatabaseMonitorController extends Controller
{
    public function index(Request $request): Response
    {
        $base = MonitoredDatabaseServer::query()->where('created_by', $request->user()->id)->where('is_active', true);
        $servers = (clone $base)->with('tunnel')->when($request->filled('search'), fn ($query) => $query->where(fn ($search) => $search->where('name', 'ilike', '%'.$request->string('search').'%')->orWhere('host', 'ilike', '%'.$request->string('search').'%')))->when($request->filled('health'), fn ($query) => $query->where('health_status', $request->string('health')))->latest('updated_at')->get();
        $gateways = SshGateway::query()->where('created_by', $request->user()->id)->orderBy('name')->get();
        $managedTunnels = ManagedTunnel::query()->where('created_by', $request->user()->id)->where('tunnel_type', 'DATABASE')->with('gateway')->orderBy('name')->get();
        $page = view('database-monitor', ['servers' => $servers, 'summary' => $this->summary($request->user()->id), 'linkedServers' => MonitoredServer::query()->where('created_by', $request->user()->id)->where('is_active', true)->orderBy('name')->get(['id', 'name'])])->render();
        $page = str_replace('<form id="database-form"', '<form method="POST" id="database-form"', $page);
        $page = str_replace('Password / credential</label><input name="password" type="password" class="form-control" autocomplete="new-password" required>', 'Password / credential (optional)</label><input name="password" type="password" class="form-control" autocomplete="new-password">', $page);

        return response(str_replace('</body>', view('database-monitor-enhancements', compact('gateways'))->render().view('database-monitor-ssh-enhancements', compact('gateways', 'managedTunnels'))->render().'</body>', $page));
    }

    public function store(StoreMonitoredDatabaseServerRequest $request, SshGatewayService $gateways): JsonResponse
    {
        Gate::authorize('create', MonitoredDatabaseServer::class);
        $data = $request->validated();
        $server = new MonitoredDatabaseServer(['created_by' => $request->user()->id, ...$this->serverAttributes($data)]);
        $server->setMonitoringPassword((string) ($data['password'] ?? ''));
        $server->save();
        $this->configureTunnel($server, $request->user(), $data, $gateways);

        return response()->json(['message' => $server->connection_mode === 'SSH_TUNNEL' ? 'Database server registered. Inspect and trust the SSH host key before starting monitoring.' : 'Database server registered. Run a check to establish health.', 'server' => $this->payload($server->fresh())], 201);
    }

    public function testConnection(StoreMonitoredDatabaseServerRequest $request, DatabaseMonitorService $monitor): JsonResponse
    {
        Gate::authorize('create', MonitoredDatabaseServer::class);
        $data = $request->validated();
        if ($data['connection_mode'] === 'SSH_TUNNEL') {
            return response()->json(['message' => 'Save the SSH configuration, inspect and trust its host key, then use Test Database Through Tunnel from the connection tab.'], 422);
        }
        $server = new MonitoredDatabaseServer($this->serverAttributes($data));
        $server->setMonitoringPassword((string) ($data['password'] ?? ''));
        $result = $monitor->testConnection($server);

        return response()->json(['message' => $result['connection_success'] ? 'Connection successful.' : 'Connection failed.', 'result' => collect($result)->only(['connection_success', 'connection_latency_ms', 'connectivity_status', 'server_version', 'error_message'])->all()], $result['connection_success'] ? 200 : 422);
    }

    public function testSshConfiguration(TestSshGatewayRequest $request, SshGatewayService $gateways, SshTunnelManager $manager): JsonResponse
    {
        Gate::authorize('create', MonitoredDatabaseServer::class);
        $gateway = $gateways->buildForTest($request->user(), $request->validated());
        $result = $manager->testGateway($gateway);

        return response()->json(['message' => $result['success'] ? $result['message'] : 'SSH jumper connection failed: '.$result['message'], 'result' => Arr::only($result, ['success', 'latency_ms', 'fingerprint', 'failure_code'])], $result['success'] ? 200 : 422);
    }

    public function show(MonitoredDatabaseServer $databaseServer): JsonResponse
    {
        Gate::authorize('view', $databaseServer);
        $databaseServer->load(['snapshots' => fn ($query) => $query->latest('captured_at')->limit(48), 'incidents' => fn ($query) => $query->latest('started_at')->limit(20), 'alerts' => fn ($query) => $query->latest()->limit(20), 'databases' => fn ($query) => $query->orderBy('name'), 'tunnel.gateway']);

        return response()->json(['server' => $this->payload($databaseServer, true)]);
    }

    public function update(StoreMonitoredDatabaseServerRequest $request, MonitoredDatabaseServer $databaseServer, SshGatewayService $gateways): JsonResponse
    {
        Gate::authorize('update', $databaseServer);
        $data = $request->validated();
        $databaseServer->update($this->serverAttributes($data));
        if (! empty($data['password'])) {
            $databaseServer->setMonitoringPassword($data['password']);
            $databaseServer->save();
        }
        $this->configureTunnel($databaseServer, $request->user(), $data, $gateways);

        return response()->json(['message' => 'Database monitor configuration updated.', 'server' => $this->payload($databaseServer->fresh())]);
    }

    public function destroy(MonitoredDatabaseServer $databaseServer): JsonResponse
    {
        Gate::authorize('delete', $databaseServer);
        $databaseServer->update(['is_active' => false, 'monitoring_enabled' => false]);
        $databaseServer->delete();

        return response()->json(['message' => 'Database monitor disabled. Historical metrics and incidents were retained.']);
    }

    public function check(Request $request, MonitoredDatabaseServer $databaseServer, DatabaseMonitorService $monitor): JsonResponse
    {
        Gate::authorize('update', $databaseServer);
        $snapshot = $monitor->collect($databaseServer, 'FAST', true);

        return response()->json(['message' => $snapshot ? 'Database health check completed.' : 'A database check is already running.', 'server' => $this->payload($databaseServer->refresh()), 'summary' => $this->summary($request->user()->id)]);
    }

    public function checkAll(Request $request, DatabaseMonitorService $monitor): JsonResponse
    {
        $checked = 0;
        MonitoredDatabaseServer::query()->where('created_by', $request->user()->id)->where('is_active', true)->where('monitoring_enabled', true)->each(function (MonitoredDatabaseServer $server) use (&$checked, $monitor): void {
            if ($monitor->collect($server, 'FAST', true)) {
                $checked++;
            }
        });

        return response()->json(['message' => "Completed checks for {$checked} database server(s).", 'summary' => $this->summary($request->user()->id)]);
    }

    public function sendNotification(Request $request, MonitoredDatabaseServer $databaseServer, DatabaseMonitorNotificationService $notifier): JsonResponse
    {
        Gate::authorize('update', $databaseServer);
        $data = $request->validate(['channel' => ['required', 'in:EMAIL,SMS'], 'recipient' => ['required', 'string', 'max:255']]);
        if ($data['channel'] === 'EMAIL') {
            validator($data, ['recipient' => ['email']])->validate();
        }
        if ($data['channel'] === 'SMS') {
            validator($data, ['recipient' => ['regex:/^\\+[1-9]\\d{7,29}$/']])->validate();
        }
        $alert = $notifier->sendManual($databaseServer, $data['channel'], $data['recipient']);
        $message = match ($alert->delivery_status) {
            'SENT' => "{$data['channel']} notification sent successfully to {$alert->recipient}.", 'SKIPPED' => $alert->provider_response, default => "{$data['channel']} notification failed: ".($alert->provider_response ?: 'Unknown provider error.')
        };

        return response()->json(['message' => $message, 'notification' => Arr::only($alert->toArray(), ['id', 'channel', 'recipient', 'delivery_status', 'provider_response'])]);
    }

    public function inspectTunnelHostKey(MonitoredDatabaseServer $databaseServer, SshHostKeyInspector $inspector): JsonResponse
    {
        Gate::authorize('update', $databaseServer);
        $gateway = $databaseServer->tunnel()->with('gateway')->first()?->gateway;
        abort_unless($gateway, 422, 'Configure and save an SSH gateway before inspecting its host key.');
        try {
            $key = $inspector->inspect($gateway->host, $gateway->port);
        } catch (Throwable $exception) {
            $gateway->update(['status' => $exception instanceof SshTunnelUnavailableException && $exception->reason === 'SSH_BASTION_UNREACHABLE' ? 'DOWN' : 'UNKNOWN', 'last_checked_at' => now()]);

            return response()->json(['message' => mb_substr($exception->getMessage(), 0, 1000), 'error_code' => $exception instanceof SshTunnelUnavailableException ? $exception->reason : 'SSH_HOST_KEY_INSPECTION_FAILED'], 422);
        }

        return response()->json(['host_key' => ['fingerprint' => $key['fingerprint'], 'type' => $key['type'], 'verified' => hash_equals((string) $gateway->host_key_fingerprint, $key['fingerprint']) && $gateway->isHostKeyVerified()]]);
    }

    public function trustTunnelHostKey(Request $request, MonitoredDatabaseServer $databaseServer, SshHostKeyInspector $inspector): JsonResponse
    {
        Gate::authorize('update', $databaseServer);
        $request->validate(['fingerprint' => ['required', 'string', 'max:255']]);
        $gateway = $databaseServer->tunnel()->with('gateway')->first()?->gateway;
        abort_unless($gateway, 422, 'Configure and save an SSH gateway before trusting its host key.');
        try {
            $key = $inspector->inspect($gateway->host, $gateway->port);
        } catch (Throwable $exception) {
            return response()->json(['message' => mb_substr($exception->getMessage(), 0, 1000), 'error_code' => $exception instanceof SshTunnelUnavailableException ? $exception->reason : 'SSH_HOST_KEY_INSPECTION_FAILED'], 422);
        }
        abort_unless(hash_equals($key['fingerprint'], (string) $request->input('fingerprint')), 422, 'The supplied fingerprint no longer matches the bastion host key.');
        $gateway->update(['trusted_host_key' => $key['key'], 'host_key_type' => $key['type'], 'host_key_fingerprint' => $key['fingerprint'], 'host_key_verified_at' => now(), 'host_key_verified_by' => $request->user()->id, 'status' => 'UNKNOWN']);

        return response()->json(['message' => 'SSH host-key fingerprint trusted. The tunnel manager can now connect.', 'gateway' => app(SshGatewayService::class)->safePayload($gateway->refresh())]);
    }

    public function testTunnelSsh(MonitoredDatabaseServer $databaseServer, SshTunnelManager $manager): JsonResponse
    {
        Gate::authorize('update', $databaseServer);
        $tunnel = $databaseServer->tunnel()->with('gateway')->first();
        abort_unless($tunnel, 422, 'Configure an SSH tunnel first.');
        $result = $manager->testSsh($tunnel);

        return response()->json(['message' => $result['success'] ? 'SSH connection successful.' : 'SSH connection failed.', 'result' => $result], $result['success'] ? 200 : 422);
    }

    public function testTunnelDatabase(MonitoredDatabaseServer $databaseServer, SshTunnelManager $manager): JsonResponse
    {
        Gate::authorize('update', $databaseServer);
        try {
            $result = $manager->testDatabase($databaseServer);
        } catch (Throwable $exception) {
            $result = ['connection_success' => false, 'connection_latency_ms' => 0, 'connectivity_status' => 'UNKNOWN', 'server_version' => null, 'error_message' => mb_substr($exception->getMessage(), 0, 1000), 'tunnel_status' => 'DOWN', 'failure_code' => $exception instanceof SshTunnelUnavailableException ? $exception->reason : 'SSH_TUNNEL_FAILED'];
        }

        return response()->json(['message' => $result['connection_success'] ? 'Database connection through SSH tunnel successful.' : 'Database connection through SSH tunnel failed.', 'result' => $result], $result['connection_success'] ? 200 : 422);
    }

    public function controlTunnel(Request $request, MonitoredDatabaseServer $databaseServer, SshTunnelManager $manager): JsonResponse
    {
        Gate::authorize('update', $databaseServer);
        $action = $request->validate(['action' => ['required', 'in:start,stop,restart']])['action'];
        $tunnel = $databaseServer->tunnel()->first();
        abort_unless($tunnel, 422, 'Configure an SSH tunnel first.');
        match ($action) {
            'start' => $manager->requestStart($tunnel), 'stop' => $manager->requestStop($tunnel), 'restart' => $manager->requestRestart($tunnel)
        };

        return response()->json(['message' => "Tunnel {$action} requested. The backend tunnel manager will apply it.", 'tunnel' => $this->tunnelPayload($tunnel->fresh()->load('gateway'))]);
    }

    public function discover(MonitoredDatabaseServer $databaseServer, DatabaseMonitorService $monitor): JsonResponse
    {
        Gate::authorize('update', $databaseServer);
        $count = $monitor->discover($databaseServer);

        return response()->json(['message' => "Discovered {$count} database/schema record(s).", 'server' => $this->payload($databaseServer->fresh()->load('databases'), true)]);
    }

    public function sessions(MonitoredDatabaseServer $databaseServer, DatabaseMonitorService $monitor): JsonResponse
    {
        Gate::authorize('view', $databaseServer);

        return response()->json(['sessions' => $monitor->sessions($databaseServer)]);
    }

    public function locks(MonitoredDatabaseServer $databaseServer, DatabaseMonitorService $monitor): JsonResponse
    {
        Gate::authorize('view', $databaseServer);

        return response()->json(['locks' => $monitor->locks($databaseServer)]);
    }

    public function toggle(MonitoredDatabaseServer $databaseServer): JsonResponse
    {
        Gate::authorize('update', $databaseServer);
        $databaseServer->update(['monitoring_enabled' => ! $databaseServer->monitoring_enabled]);

        return response()->json(['message' => $databaseServer->monitoring_enabled ? 'Database monitoring enabled.' : 'Database monitoring paused.', 'server' => $this->payload($databaseServer->refresh())]);
    }

    private function serverAttributes(array $data): array
    {
        return Arr::only($data, ['linked_server_id', 'managed_tunnel_id', 'name', 'engine', 'connection_mode', 'host', 'port', 'username', 'default_database', 'ssl_mode', 'environment', 'description', 'email', 'phone', 'monitoring_enabled', 'fast_interval_seconds', 'performance_interval_seconds', 'maintenance_interval_seconds', 'connection_timeout_seconds', 'query_timeout_seconds', 'thresholds']);
    }

    private function configureTunnel(MonitoredDatabaseServer $server, $user, array $data, SshGatewayService $gateways): void
    {
        if ($server->connection_mode === 'DIRECT') {
            $server->tunnel()?->delete();

            return;
        }
        if (! empty($data['managed_tunnel_id'])) {
            $managed = ManagedTunnel::query()->whereKey($data['managed_tunnel_id'])->where('created_by', $user->id)->where('tunnel_type', 'DATABASE')->with('gateway')->firstOrFail();
            DatabaseServerTunnel::updateOrCreate(['database_server_id' => $server->id], ['ssh_gateway_id' => $managed->ssh_gateway_id, 'remote_db_host' => $managed->target_host, 'remote_db_port' => $managed->target_port, 'local_bind_host' => '127.0.0.1', 'server_alive_interval' => $managed->server_alive_interval, 'server_alive_count_max' => $managed->server_alive_count_max, 'connect_timeout_seconds' => $managed->connect_timeout_seconds, 'desired_state' => 'ENABLED', 'current_state' => $managed->gateway->isHostKeyVerified() ? 'STARTING' : 'STOPPED']);

            return;
        }
        $gateway = $gateways->resolveFor($user, $data);
        DatabaseServerTunnel::updateOrCreate(['database_server_id' => $server->id], ['ssh_gateway_id' => $gateway->id, 'remote_db_host' => $server->host, 'remote_db_port' => $server->port, 'local_bind_host' => '127.0.0.1', 'server_alive_interval' => $data['server_alive_interval'] ?? 60, 'server_alive_count_max' => $data['server_alive_count_max'] ?? 3, 'connect_timeout_seconds' => $data['ssh_connect_timeout_seconds'] ?? 10, 'desired_state' => 'ENABLED', 'current_state' => $gateway->isHostKeyVerified() ? 'STARTING' : 'STOPPED']);
    }

    private function payload(MonitoredDatabaseServer $server, bool $details = false): array
    {
        $zone = config('app.timezone');
        $value = ['id' => $server->id, 'name' => $server->name, 'engine' => $server->engine, 'connection_mode' => $server->connection_mode, 'host' => $server->host, 'port' => $server->port, 'default_database' => $server->default_database, 'ssl_mode' => $server->ssl_mode, 'environment' => $server->environment, 'description' => $server->description, 'email' => $server->email, 'phone' => $server->phone, 'linked_server_id' => $server->linked_server_id, 'monitoring_enabled' => $server->monitoring_enabled, 'fast_interval_seconds' => $server->fast_interval_seconds, 'performance_interval_seconds' => $server->performance_interval_seconds, 'maintenance_interval_seconds' => $server->maintenance_interval_seconds, 'connection_timeout_seconds' => $server->connection_timeout_seconds, 'query_timeout_seconds' => $server->query_timeout_seconds, 'connectivity_status' => $server->connectivity_status, 'health_status' => $server->health_status, 'stress_score' => $server->stress_score, 'server_version' => $server->server_version, 'last_checked_at' => $server->last_checked_at?->timezone($zone)->format('Y-m-d H:i:s'), 'tunnel' => $this->tunnelPayload($server->relationLoaded('tunnel') ? $server->tunnel : $server->tunnel()->with('gateway')->first())];
        if ($details) {
            $value['snapshots'] = $server->snapshots->map(fn ($snapshot) => ['captured_at' => $snapshot->captured_at->timezone($zone)->format('Y-m-d H:i:s'), 'connections_current' => $snapshot->connections_current, 'connections_max' => $snapshot->connections_max, 'active_sessions' => $snapshot->active_sessions, 'blocked_sessions' => $snapshot->blocked_sessions, 'stress_score' => $snapshot->stress_score, 'health_status' => $snapshot->health_status, 'metrics' => $snapshot->metrics]);
            $value['databases'] = $server->databases->map(fn ($database) => ['name' => $database->name, 'size_bytes' => $database->size_bytes, 'is_system' => $database->is_system]);
            $value['incidents'] = $server->incidents->map(fn ($incident) => ['type' => $incident->incident_type, 'severity' => $incident->severity, 'status' => $incident->status, 'title' => $incident->title, 'summary' => $incident->summary, 'started_at' => $incident->started_at->timezone($zone)->format('Y-m-d H:i:s')]);
        }

        return $value;
    }

    private function tunnelPayload(?DatabaseServerTunnel $tunnel): ?array
    {
        if (! $tunnel) {
            return null;
        }
        $gateway = $tunnel->relationLoaded('gateway') ? $tunnel->gateway : $tunnel->gateway()->first();

        return ['id' => $tunnel->id, 'remote_db_host' => $tunnel->remote_db_host, 'remote_db_port' => $tunnel->remote_db_port, 'local_bind_host' => '127.0.0.1', 'local_port' => $tunnel->local_port, 'current_state' => $tunnel->current_state, 'desired_state' => $tunnel->desired_state, 'server_alive_interval' => $tunnel->server_alive_interval, 'server_alive_count_max' => $tunnel->server_alive_count_max, 'connect_timeout_seconds' => $tunnel->connect_timeout_seconds, 'process_identifier' => $tunnel->process_identifier ? '[managed]' : null, 'last_error_code' => $tunnel->last_error_code, 'last_error_message' => $tunnel->last_error_message, 'last_healthy_at' => $tunnel->last_healthy_at?->timezone(config('app.timezone'))->format('Y-m-d H:i:s'), 'last_checked_at' => $tunnel->last_checked_at?->timezone(config('app.timezone'))->format('Y-m-d H:i:s'), 'next_retry_at' => $tunnel->next_retry_at?->timezone(config('app.timezone'))->format('Y-m-d H:i:s'), 'gateway' => $gateway ? app(SshGatewayService::class)->safePayload($gateway) : null];
    }

    private function summary(int $userId): array
    {
        $base = MonitoredDatabaseServer::query()->where('created_by', $userId)->where('is_active', true);

        return ['total' => (clone $base)->count(), 'healthy' => (clone $base)->where('health_status', 'HEALTHY')->count(), 'warning' => (clone $base)->whereIn('health_status', ['WARNING', 'HIGH'])->count(), 'critical' => (clone $base)->where('health_status', 'CRITICAL')->count(), 'down' => (clone $base)->where('connectivity_status', 'DOWN')->count()];
    }
}
