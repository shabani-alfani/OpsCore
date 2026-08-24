<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->string('recipient_email')->nullable();
            $table->string('recipient_phone', 30)->nullable();
            $table->timestampTz('scheduled_at');
            $table->timestampTz('deadline_at');
            $table->string('priority', 20)->default('medium');
            $table->string('status', 20)->default('pending');
            $table->string('recurrence', 20)->default('none');
            $table->unsignedInteger('repeat_interval')->nullable();
            $table->timestampTz('repeat_until')->nullable();
            $table->boolean('email_enabled')->default(false);
            $table->boolean('sms_enabled')->default(false);
            $table->timestampsTz();

            $table->index(['created_by', 'scheduled_at']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
