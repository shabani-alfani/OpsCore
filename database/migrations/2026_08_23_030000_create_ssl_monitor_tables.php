<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ssl_monitors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('domain', 255);
            $table->unsignedSmallInteger('port')->default(443);
            $table->unsignedInteger('check_interval_minutes')->default(60);
            $table->unsignedInteger('timeout_seconds')->default(15);
            $table->unsignedInteger('expiry_warning_days')->default(30);
            $table->string('monitoring_status', 20)->default('ACTIVE');
            $table->string('current_status', 20)->default('UNKNOWN');
            $table->string('issuer')->nullable();
            $table->timestampTz('valid_from_at')->nullable();
            $table->timestampTz('valid_to_at')->nullable();
            $table->integer('days_remaining')->nullable();
            $table->timestampTz('last_checked_at')->nullable();
            $table->text('last_error')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['created_by', 'is_active']);
            $table->index(['monitoring_status', 'last_checked_at']);
        });

        Schema::create('ssl_monitor_check_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ssl_monitor_id')->constrained('ssl_monitors')->cascadeOnDelete();
            $table->timestampTz('checked_at')->useCurrent();
            $table->string('status', 20);
            $table->string('issuer')->nullable();
            $table->timestampTz('valid_from_at')->nullable();
            $table->timestampTz('valid_to_at')->nullable();
            $table->integer('days_remaining')->nullable();
            $table->text('error_message')->nullable();
            $table->timestampsTz();
            $table->index(['ssl_monitor_id', 'checked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ssl_monitor_check_results');
        Schema::dropIfExists('ssl_monitors');
    }
};
