<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monitored_database_servers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('linked_server_id')->nullable()->constrained('monitored_servers')->nullOnDelete();
            $table->string('name', 120);
            $table->string('engine', 20);
            $table->string('host', 255);
            $table->unsignedSmallInteger('port');
            $table->string('username', 255);
            $table->text('encrypted_password');
            $table->string('default_database', 255)->nullable();
            $table->string('ssl_mode', 30)->default('prefer');
            $table->string('environment', 30)->default('PRODUCTION');
            $table->text('description')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 30)->nullable();
            $table->boolean('monitoring_enabled')->default(true);
            $table->unsignedInteger('fast_interval_seconds')->default(60);
            $table->unsignedInteger('performance_interval_seconds')->default(300);
            $table->unsignedInteger('maintenance_interval_seconds')->default(1800);
            $table->unsignedInteger('connection_timeout_seconds')->default(10);
            $table->unsignedInteger('query_timeout_seconds')->default(15);
            $table->jsonb('thresholds')->nullable();
            $table->string('connectivity_status', 20)->default('UNKNOWN');
            $table->string('health_status', 20)->default('UNKNOWN');
            $table->unsignedSmallInteger('stress_score')->default(0);
            $table->string('server_version', 120)->nullable();
            $table->timestampTz('last_checked_at')->nullable();
            $table->timestampTz('last_success_at')->nullable();
            $table->timestampTz('last_failure_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->index(['created_by', 'is_active']);
            $table->index(['monitoring_enabled', 'last_checked_at']);
        });

        Schema::create('database_server_databases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('database_server_id')->constrained('monitored_database_servers')->cascadeOnDelete();
            $table->string('name', 255);
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->boolean('is_system')->default(false);
            $table->boolean('monitoring_enabled')->default(true);
            $table->timestampTz('discovered_at')->useCurrent();
            $table->timestampTz('last_seen_at')->useCurrent();
            $table->timestampsTz();
            $table->unique(['database_server_id', 'name']);
        });

        Schema::create('database_metric_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('database_server_id')->constrained('monitored_database_servers')->cascadeOnDelete();
            $table->string('collector', 20)->default('FAST');
            $table->timestampTz('captured_at')->useCurrent();
            $table->boolean('connection_success')->default(false);
            $table->unsignedInteger('connection_latency_ms')->nullable();
            $table->unsignedInteger('connections_current')->nullable();
            $table->unsignedInteger('connections_max')->nullable();
            $table->decimal('connection_utilization', 6, 2)->nullable();
            $table->unsignedInteger('active_sessions')->nullable();
            $table->unsignedInteger('idle_sessions')->nullable();
            $table->unsignedInteger('idle_in_transaction')->nullable();
            $table->unsignedInteger('blocked_sessions')->nullable();
            $table->unsignedInteger('long_running_queries')->nullable();
            $table->unsignedInteger('deadlocks_delta')->nullable();
            $table->decimal('transactions_per_second', 14, 4)->nullable();
            $table->decimal('rollback_ratio', 7, 4)->nullable();
            $table->decimal('cache_efficiency', 7, 4)->nullable();
            $table->unsignedBigInteger('database_size_bytes')->nullable();
            $table->decimal('query_latency_ms', 14, 4)->nullable();
            $table->decimal('dead_tuple_ratio', 7, 4)->nullable();
            $table->string('connectivity_status', 20)->default('UNKNOWN');
            $table->string('health_status', 20)->default('UNKNOWN');
            $table->unsignedSmallInteger('stress_score')->default(0);
            $table->jsonb('metrics')->nullable();
            $table->text('error_message')->nullable();
            $table->timestampsTz();
            $table->index(['database_server_id', 'captured_at']);
            $table->index(['collector', 'captured_at']);
        });

        Schema::create('database_incidents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('database_server_id')->constrained('monitored_database_servers')->cascadeOnDelete();
            $table->string('incident_type', 60);
            $table->string('severity', 20);
            $table->string('status', 20)->default('PENDING');
            $table->string('title', 255);
            $table->text('summary')->nullable();
            $table->jsonb('evidence')->nullable();
            $table->unsignedInteger('breach_count')->default(1);
            $table->unsignedInteger('recovery_count')->default(0);
            $table->timestampTz('started_at')->useCurrent();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
            $table->index(['database_server_id', 'status']);
            $table->index(['incident_type', 'status']);
        });

        Schema::create('database_alert_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('database_server_id')->constrained('monitored_database_servers')->cascadeOnDelete();
            $table->foreignId('database_incident_id')->nullable()->constrained('database_incidents')->nullOnDelete();
            $table->string('type', 30);
            $table->string('channel', 10);
            $table->string('recipient');
            $table->text('message');
            $table->string('delivery_status', 20)->default('QUEUED');
            $table->text('provider_response')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampsTz();
            $table->index(['database_server_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('database_alert_events');
        Schema::dropIfExists('database_incidents');
        Schema::dropIfExists('database_metric_snapshots');
        Schema::dropIfExists('database_server_databases');
        Schema::dropIfExists('monitored_database_servers');
    }
};
