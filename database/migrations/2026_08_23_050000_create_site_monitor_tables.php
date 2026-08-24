<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_monitors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('target', 2048);
            $table->string('normalized_url', 2048);
            $table->string('host', 255);
            $table->unsignedSmallInteger('port')->nullable();
            $table->string('scheme', 10);
            $table->unsignedInteger('check_interval_minutes')->default(5);
            $table->unsignedInteger('timeout_seconds')->default(15);
            $table->string('monitoring_status', 20)->default('ACTIVE');
            $table->string('current_status', 20)->default('UNKNOWN');
            $table->unsignedSmallInteger('last_http_status')->nullable();
            $table->unsignedInteger('last_response_time_ms')->nullable();
            $table->timestampTz('last_checked_at')->nullable();
            $table->text('last_error')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->index(['created_by', 'is_active']);
            $table->index(['monitoring_status', 'last_checked_at']);
        });

        Schema::create('site_monitor_check_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_monitor_id')->constrained('site_monitors')->cascadeOnDelete();
            $table->timestampTz('checked_at')->useCurrent();
            $table->string('status', 20);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedInteger('response_time_ms')->nullable();
            $table->string('final_url', 2048)->nullable();
            $table->text('error_message')->nullable();
            $table->timestampsTz();
            $table->index(['site_monitor_id', 'checked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_monitor_check_results');
        Schema::dropIfExists('site_monitors');
    }
};
