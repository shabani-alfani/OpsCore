<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ssh_gateways', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('host', 255);
            $table->unsignedSmallInteger('port')->default(22);
            $table->string('username', 255);
            $table->string('authentication_method', 30)->default('PRIVATE_KEY');
            $table->text('encrypted_credential')->nullable();
            $table->text('trusted_host_key')->nullable();
            $table->string('host_key_type', 40)->nullable();
            $table->string('host_key_fingerprint', 255)->nullable();
            $table->timestampTz('host_key_verified_at')->nullable();
            $table->foreignId('host_key_verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('UNKNOWN');
            $table->timestampTz('last_checked_at')->nullable();
            $table->timestampsTz();
            $table->unique(['created_by', 'name']);
            $table->index(['created_by', 'host']);
        });

        Schema::create('database_server_tunnels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('database_server_id')->constrained('monitored_database_servers')->cascadeOnDelete();
            $table->foreignId('ssh_gateway_id')->constrained('ssh_gateways')->restrictOnDelete();
            $table->string('remote_db_host', 255);
            $table->unsignedSmallInteger('remote_db_port');
            $table->string('local_bind_host', 45)->default('127.0.0.1');
            $table->unsignedSmallInteger('local_port')->nullable();
            $table->unsignedInteger('server_alive_interval')->default(60);
            $table->unsignedSmallInteger('server_alive_count_max')->default(3);
            $table->unsignedInteger('connect_timeout_seconds')->default(10);
            $table->string('desired_state', 20)->default('ENABLED');
            $table->string('current_state', 20)->default('STOPPED');
            $table->unsignedInteger('process_identifier')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('last_healthy_at')->nullable();
            $table->timestampTz('last_failure_at')->nullable();
            $table->string('last_error_code', 60)->nullable();
            $table->text('last_error_message')->nullable();
            $table->unsignedInteger('restart_count')->default(0);
            $table->timestampsTz();
            $table->unique('database_server_id');
            $table->unique('local_port');
            $table->index(['desired_state', 'current_state']);
        });

        Schema::table('monitored_database_servers', function (Blueprint $table): void {
            $table->string('connection_mode', 20)->default('DIRECT')->after('engine');
            $table->index(['connection_mode', 'monitoring_enabled']);
        });
    }

    public function down(): void
    {
        Schema::table('monitored_database_servers', function (Blueprint $table): void {
            $table->dropIndex(['connection_mode', 'monitoring_enabled']);
            $table->dropColumn('connection_mode');
        });
        Schema::dropIfExists('database_server_tunnels');
        Schema::dropIfExists('ssh_gateways');
    }
};
