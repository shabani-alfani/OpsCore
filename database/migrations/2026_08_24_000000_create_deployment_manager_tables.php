<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deployment_credentials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('credential_type', 30);
            $table->string('username', 255)->nullable();
            $table->text('encrypted_secret');
            $table->text('encrypted_passphrase')->nullable();
            $table->jsonb('metadata')->nullable();
            $table->timestampTz('last_used_at')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->unique(['created_by', 'name']);
        });

        Schema::create('deployment_projects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('monitored_server_id')->nullable()->constrained('monitored_servers')->nullOnDelete();
            $table->foreignId('database_server_id')->nullable()->constrained('monitored_database_servers')->nullOnDelete();
            $table->foreignId('ssh_gateway_id')->nullable()->constrained('ssh_gateways')->nullOnDelete();
            $table->foreignId('managed_tunnel_id')->nullable()->constrained('managed_tunnels')->nullOnDelete();
            $table->foreignId('git_credential_id')->nullable()->constrained('deployment_credentials')->nullOnDelete();
            $table->foreignId('target_credential_id')->nullable()->constrained('deployment_credentials')->nullOnDelete();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->string('environment', 30);
            $table->string('technology', 30);
            $table->string('status', 20)->default('ACTIVE');
            $table->string('target_mode', 20)->default('LOCAL');
            $table->string('project_path', 1024);
            $table->string('repository_url', 1024);
            $table->string('repository_provider', 30);
            $table->string('repository_visibility', 20)->default('PUBLIC');
            $table->string('source_type', 20)->default('BRANCH');
            $table->string('source_reference', 255)->default('main');
            $table->string('deployment_strategy', 30)->default('IN_PLACE');
            $table->string('process_manager', 30)->default('NONE');
            $table->string('process_name', 255)->nullable();
            $table->string('queue_system', 40)->default('NONE');
            $table->string('health_check_type', 20)->default('NONE');
            $table->string('health_url', 2048)->nullable();
            $table->string('notification_email', 255)->nullable();
            $table->string('notification_phone', 30)->nullable();
            $table->boolean('email_notifications_enabled')->default(true);
            $table->boolean('sms_notifications_enabled')->default(false);
            $table->unsignedSmallInteger('expected_http_status')->default(200);
            $table->string('expected_response_text', 255)->nullable();
            $table->unsignedInteger('observation_seconds')->default(0);
            $table->boolean('maintenance_mode_enabled')->default(false);
            $table->boolean('migration_enabled')->default(false);
            $table->boolean('backup_before_migration')->default(true);
            $table->boolean('auto_rollback')->default(false);
            $table->boolean('requires_approval')->default(false);
            $table->unsignedSmallInteger('keep_releases')->default(5);
            $table->jsonb('profile_options')->nullable();
            $table->string('current_commit', 64)->nullable();
            $table->string('latest_remote_commit', 64)->nullable();
            $table->timestampTz('last_update_check_at')->nullable();
            $table->timestampTz('last_success_at')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->unique(['created_by', 'name']);
            $table->index(['created_by', 'status']);
        });

        Schema::create('deployments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('deployment_project_id')->constrained('deployment_projects')->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('rollback_of_id')->nullable()->constrained('deployments')->nullOnDelete();
            $table->string('deployment_number', 40)->unique();
            $table->string('deployment_type', 20)->default('DEPLOY');
            $table->string('status', 30)->default('PENDING');
            $table->string('source_reference', 255);
            $table->string('previous_commit', 64)->nullable();
            $table->string('target_commit', 64)->nullable();
            $table->string('previous_release_path', 1024)->nullable();
            $table->string('new_release_path', 1024)->nullable();
            $table->jsonb('plan')->nullable();
            $table->jsonb('pre_metrics')->nullable();
            $table->jsonb('post_metrics')->nullable();
            $table->text('error_code')->nullable();
            $table->text('error_summary')->nullable();
            $table->boolean('cancellation_safe')->default(true);
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->timestampsTz();
            $table->index(['deployment_project_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('deployment_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('deployment_id')->constrained('deployments')->cascadeOnDelete();
            $table->string('step_key', 80);
            $table->string('step_name', 160);
            $table->unsignedSmallInteger('execution_order');
            $table->string('status', 20)->default('PENDING');
            $table->text('command_display')->nullable();
            $table->boolean('stop_on_failure')->default(true);
            $table->unsignedInteger('timeout_seconds')->default(120);
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->integer('exit_code')->nullable();
            $table->text('sanitized_output')->nullable();
            $table->text('sanitized_error')->nullable();
            $table->timestampsTz();
            $table->unique(['deployment_id', 'execution_order']);
        });

        Schema::create('deployment_audit_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('deployment_project_id')->nullable()->constrained('deployment_projects')->nullOnDelete();
            $table->foreignId('deployment_id')->nullable()->constrained('deployments')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type', 100);
            $table->string('ip_address', 45)->nullable();
            $table->jsonb('metadata')->nullable();
            $table->timestampsTz();
            $table->index(['deployment_project_id', 'created_at']);
        });

        Schema::create('deployment_notification_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('deployment_id')->constrained('deployments')->cascadeOnDelete();
            $table->string('event_type', 60);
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
        Schema::dropIfExists('deployment_notification_events');
        Schema::dropIfExists('deployment_audit_events');
        Schema::dropIfExists('deployment_steps');
        Schema::dropIfExists('deployments');
        Schema::dropIfExists('deployment_projects');
        Schema::dropIfExists('deployment_credentials');
    }
};
