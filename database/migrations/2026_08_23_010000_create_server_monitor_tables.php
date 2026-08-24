<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monitored_servers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('domain', 255)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('site', 120)->default('OpsCore');
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->text('description')->nullable();
            $table->string('check_method', 10)->default('PING');
            $table->unsignedSmallInteger('expected_port')->nullable();
            $table->unsignedInteger('check_interval_minutes')->default(5);
            $table->unsignedInteger('timeout_seconds')->default(10);
            $table->unsignedInteger('failure_threshold')->default(3);
            $table->unsignedInteger('recovery_threshold')->default(2);
            $table->boolean('notifications_enabled')->default(true);
            $table->boolean('recovery_notification_enabled')->default(true);
            $table->boolean('maintenance_mode')->default(false);
            $table->timestampTz('maintenance_start_at')->nullable();
            $table->timestampTz('maintenance_end_at')->nullable();
            $table->string('current_status', 20)->default('UNKNOWN');
            $table->string('monitoring_status', 20)->default('ACTIVE');
            $table->timestampTz('last_checked_at')->nullable();
            $table->timestampTz('last_up_at')->nullable();
            $table->timestampTz('last_down_at')->nullable();
            $table->unsignedInteger('last_response_time_ms')->nullable();
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->unsignedInteger('consecutive_successes')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->index(['created_by', 'is_active']);
            $table->index('current_status');
            $table->index('monitoring_status');
        });
        Schema::create('server_check_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('server_id')->constrained('monitored_servers')->cascadeOnDelete();
            $table->timestampTz('checked_at')->useCurrent();
            $table->string('status', 20);
            $table->unsignedInteger('response_time_ms')->nullable();
            $table->text('error_message')->nullable();
            $table->text('raw_output')->nullable();
            $table->unsignedSmallInteger('http_status_code')->nullable();
            $table->decimal('packet_loss', 5, 2)->nullable();
            $table->index(['server_id', 'checked_at']);
        });
        Schema::create('server_incidents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('server_id')->constrained('monitored_servers')->cascadeOnDelete();
            $table->string('incident_type', 20);
            $table->timestampTz('started_at')->useCurrent();
            $table->timestampTz('ended_at')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->text('root_summary')->nullable();
            $table->timestampsTz();
            $table->index(['server_id', 'started_at']);
        });
        Schema::create('server_notification_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('server_id')->constrained('monitored_servers')->cascadeOnDelete();
            $table->foreignId('incident_id')->nullable()->constrained('server_incidents')->nullOnDelete();
            $table->string('type', 20);
            $table->string('channel', 10);
            $table->string('recipient');
            $table->text('message');
            $table->string('delivery_status', 20)->default('QUEUED');
            $table->text('provider_response')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampsTz();
            $table->index(['server_id', 'created_at']);
            $table->index('incident_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('server_notification_logs');
        Schema::dropIfExists('server_incidents');
        Schema::dropIfExists('server_check_results');
        Schema::dropIfExists('monitored_servers');
    }
};
