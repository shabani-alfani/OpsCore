<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('file_servers', function (Blueprint $table): void {
            $table->string('notification_email', 255)->nullable()->after('description');
            $table->string('notification_phone', 40)->nullable()->after('notification_email');
        });
    }

    public function down(): void
    {
        Schema::table('file_servers', function (Blueprint $table): void {
            $table->dropColumn(['notification_email', 'notification_phone']);
        });
    }
};
