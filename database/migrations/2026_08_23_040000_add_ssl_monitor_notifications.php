<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ssl_monitors', function (Blueprint $table): void {
            $table->string('email')->nullable();
            $table->string('phone', 30)->nullable();
        });

        Schema::create('ssl_monitor_notification_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ssl_monitor_id')->constrained('ssl_monitors')->cascadeOnDelete();
            $table->string('channel', 10);
            $table->string('recipient');
            $table->text('message');
            $table->string('delivery_status', 20)->default('QUEUED');
            $table->text('provider_response')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampsTz();
            $table->index(['ssl_monitor_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ssl_monitor_notification_logs');
        Schema::table('ssl_monitors', function (Blueprint $table): void {
            $table->dropColumn(['email', 'phone']);
        });
    }
};
