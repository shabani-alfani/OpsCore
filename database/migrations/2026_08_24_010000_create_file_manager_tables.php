<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('file_servers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('monitored_server_id')->nullable()->constrained('monitored_servers')->nullOnDelete();
            $table->foreignId('ssh_gateway_id')->nullable()->constrained('ssh_gateways')->restrictOnDelete();
            $table->foreignId('managed_tunnel_id')->nullable()->constrained('managed_tunnels')->restrictOnDelete();
            $table->foreignId('target_credential_id')->nullable()->constrained('deployment_credentials')->restrictOnDelete();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->string('environment', 30);
            $table->string('operating_system', 40)->default('LINUX');
            $table->string('connection_mode', 30);
            $table->string('host', 255);
            $table->unsignedSmallInteger('ssh_port')->default(22);
            $table->string('ssh_username', 255);
            $table->text('trusted_host_key')->nullable();
            $table->string('host_key_type', 60)->nullable();
            $table->string('host_key_fingerprint', 255)->nullable();
            $table->timestampTz('host_key_verified_at')->nullable();
            $table->foreignId('host_key_verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 30)->default('UNKNOWN');
            $table->boolean('sftp_available')->default(false);
            $table->string('access_mode', 20)->default('UNKNOWN');
            $table->timestampTz('last_checked_at')->nullable();
            $table->text('last_error_message')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->unique(['created_by', 'name']);
            $table->index(['created_by', 'status']);
        });

        Schema::create('file_server_roots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('file_server_id')->constrained('file_servers')->cascadeOnDelete();
            $table->string('path', 2048);
            $table->string('label', 120)->nullable();
            $table->boolean('can_read')->default(true);
            $table->boolean('can_write')->default(false);
            $table->boolean('can_delete')->default(false);
            $table->timestampsTz();
            $table->unique(['file_server_id', 'path']);
        });

        Schema::create('file_sync_jobs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('source_server_id')->constrained('file_servers')->restrictOnDelete();
            $table->foreignId('destination_server_id')->constrained('file_servers')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('source_path', 2048);
            $table->string('destination_path', 2048);
            $table->string('sync_type', 30)->default('CONTINUOUS');
            $table->string('sync_direction', 20)->default('ONE_WAY');
            $table->unsignedInteger('interval_seconds')->default(300);
            $table->string('conflict_policy', 30)->default('FAIL_ON_CONFLICT');
            $table->boolean('delete_destination_extras')->default(false);
            $table->boolean('checksum_verification')->default(true);
            $table->json('include_patterns')->nullable();
            $table->json('exclude_patterns')->nullable();
            $table->string('desired_state', 20)->default('STOPPED');
            $table->string('runtime_state', 20)->default('STOPPED');
            $table->timestampTz('last_started_at')->nullable();
            $table->timestampTz('last_run_at')->nullable();
            $table->timestampTz('last_success_at')->nullable();
            $table->timestampTz('last_failure_at')->nullable();
            $table->timestampTz('next_run_at')->nullable();
            $table->text('last_error_message')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->unique(['created_by', 'name']);
            $table->index(['desired_state', 'next_run_at']);
        });

        Schema::create('file_transfer_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('source_server_id')->constrained('file_servers')->restrictOnDelete();
            $table->foreignId('destination_server_id')->constrained('file_servers')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('source_path', 2048);
            $table->string('destination_path', 2048);
            $table->string('schedule_type', 30);
            $table->string('schedule_expression', 120)->nullable();
            $table->string('timezone', 80)->default('UTC');
            $table->boolean('compression_enabled')->default(false);
            $table->string('compression_format', 20)->nullable();
            $table->string('archive_name_template', 255)->nullable();
            $table->boolean('checksum_verification')->default(true);
            $table->string('existing_file_policy', 20)->default('FAIL');
            $table->string('retention_type', 20)->nullable();
            $table->unsignedInteger('retention_value')->nullable();
            $table->boolean('delete_source_after_success')->default(false);
            $table->string('notification_policy', 30)->default('ON_FAILURE');
            $table->boolean('enabled')->default(true);
            $table->timestampTz('last_run_at')->nullable();
            $table->timestampTz('last_success_at')->nullable();
            $table->timestampTz('last_failure_at')->nullable();
            $table->timestampTz('next_run_at')->nullable();
            $table->unsignedInteger('total_runs')->default(0);
            $table->unsignedInteger('successful_runs')->default(0);
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->unique(['created_by', 'name']);
            $table->index(['enabled', 'next_run_at']);
        });

        Schema::create('file_transfers', function (Blueprint $table): void {
            $table->id();
            $table->string('transfer_number', 40)->unique();
            $table->foreignId('source_server_id')->constrained('file_servers')->restrictOnDelete();
            $table->foreignId('destination_server_id')->constrained('file_servers')->restrictOnDelete();
            $table->foreignId('sync_job_id')->nullable()->constrained('file_sync_jobs')->nullOnDelete();
            $table->foreignId('schedule_id')->nullable()->constrained('file_transfer_schedules')->nullOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source_path', 2048);
            $table->string('destination_path', 2048);
            $table->string('transfer_method', 30)->default('STAGED_SFTP');
            $table->string('trigger_type', 20)->default('MANUAL');
            $table->string('status', 30)->default('PENDING');
            $table->string('existing_file_policy', 20)->default('FAIL');
            $table->boolean('checksum_verification')->default(true);
            $table->boolean('compression_enabled')->default(false);
            $table->string('compression_format', 20)->nullable();
            $table->boolean('delete_source_after_success')->default(false);
            $table->unsignedBigInteger('bytes_total')->nullable();
            $table->unsignedBigInteger('bytes_transferred')->default(0);
            $table->unsignedInteger('files_total')->default(1);
            $table->unsignedInteger('files_completed')->default(0);
            $table->unsignedInteger('files_skipped')->default(0);
            $table->unsignedInteger('files_failed')->default(0);
            $table->string('checksum_algorithm', 20)->default('SHA256');
            $table->string('source_checksum', 128)->nullable();
            $table->string('destination_checksum', 128)->nullable();
            $table->unsignedSmallInteger('attempt')->default(0);
            $table->boolean('resume_supported')->default(false);
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->text('error_code')->nullable();
            $table->text('error_message')->nullable();
            $table->json('metadata')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'created_at']);
            $table->index(['source_server_id', 'destination_server_id']);
        });

        Schema::create('file_manager_audit_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('file_server_id')->nullable()->constrained('file_servers')->nullOnDelete();
            $table->foreignId('file_transfer_id')->nullable()->constrained('file_transfers')->nullOnDelete();
            $table->foreignId('sync_job_id')->nullable()->constrained('file_sync_jobs')->nullOnDelete();
            $table->foreignId('schedule_id')->nullable()->constrained('file_transfer_schedules')->nullOnDelete();
            $table->string('event_type', 80);
            $table->string('ip_address', 64)->nullable();
            $table->json('metadata')->nullable();
            $table->timestampsTz();
            $table->index(['event_type', 'created_at']);
        });

        Schema::create('file_manager_notification_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('file_transfer_id')->nullable()->constrained('file_transfers')->nullOnDelete();
            $table->string('event_type', 80);
            $table->string('channel', 20);
            $table->string('recipient', 255);
            $table->string('delivery_status', 20)->default('QUEUED');
            $table->text('provider_response')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('file_manager_notification_events');
        Schema::dropIfExists('file_manager_audit_events');
        Schema::dropIfExists('file_transfers');
        Schema::dropIfExists('file_transfer_schedules');
        Schema::dropIfExists('file_sync_jobs');
        Schema::dropIfExists('file_server_roots');
        Schema::dropIfExists('file_servers');
    }
};
