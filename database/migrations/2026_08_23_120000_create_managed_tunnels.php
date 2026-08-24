<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('managed_tunnels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('ssh_gateway_id')->constrained('ssh_gateways')->restrictOnDelete();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->string('environment', 30)->default('PRODUCTION');
            $table->string('tunnel_type', 20);
            $table->string('service_type', 30);
            $table->string('database_engine', 30)->nullable();
            $table->string('target_host', 255);
            $table->unsignedInteger('target_port');
            $table->string('database_username', 255)->nullable();
            $table->text('encrypted_database_credential')->nullable();
            $table->string('access_mode', 30)->default('MONITORING');
            $table->boolean('desired_enabled')->default(false);
            $table->string('runtime_state', 30)->default('OFF');
            $table->string('runtime_bind_address', 45)->default('127.0.0.1');
            $table->unsignedInteger('runtime_port')->nullable();
            $table->unsignedInteger('server_alive_interval')->default(60);
            $table->unsignedSmallInteger('server_alive_count_max')->default(3);
            $table->unsignedInteger('connect_timeout_seconds')->default(10);
            $table->unsignedInteger('process_identifier')->nullable();
            $table->timestampTz('last_started_at')->nullable();
            $table->timestampTz('last_stopped_at')->nullable();
            $table->timestampTz('last_healthy_at')->nullable();
            $table->timestampTz('last_checked_at')->nullable();
            $table->timestampTz('next_retry_at')->nullable();
            $table->timestampTz('last_failure_at')->nullable();
            $table->string('last_error_code', 80)->nullable();
            $table->text('last_error_message')->nullable();
            $table->unsignedInteger('restart_count')->default(0);
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->unique(['created_by', 'name']);
            $table->unique('runtime_port');
            $table->index(['desired_enabled', 'runtime_state']);
        });

        Schema::create('tunnel_audit_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('managed_tunnel_id')->nullable()->constrained('managed_tunnels')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type', 80);
            $table->string('ip_address', 45)->nullable();
            $table->jsonb('metadata')->nullable();
            $table->timestampsTz();
            $table->index(['managed_tunnel_id', 'created_at']);
        });

        Schema::table('monitored_database_servers', function (Blueprint $table): void {
            $table->foreignId('managed_tunnel_id')->nullable()->after('linked_server_id')->constrained('managed_tunnels')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('monitored_database_servers', fn (Blueprint $table) => $table->dropConstrainedForeignId('managed_tunnel_id'));
        Schema::dropIfExists('tunnel_audit_events');
        Schema::dropIfExists('managed_tunnels');
    }
};
