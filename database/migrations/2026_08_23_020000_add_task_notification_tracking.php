<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->timestampTz('scheduled_reminder_sent_at')->nullable();
            $table->timestampTz('deadline_escalation_sent_at')->nullable();
            $table->index('scheduled_reminder_sent_at');
            $table->index('deadline_escalation_sent_at');
        });

        Schema::create('task_notification_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('channel', 10);
            $table->string('recipient');
            $table->text('message');
            $table->string('delivery_status', 20)->default('QUEUED');
            $table->text('provider_response')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampsTz();

            $table->index(['task_id', 'type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_notification_logs');

        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropIndex(['scheduled_reminder_sent_at']);
            $table->dropIndex(['deadline_escalation_sent_at']);
            $table->dropColumn(['scheduled_reminder_sent_at', 'deadline_escalation_sent_at']);
        });
    }
};
