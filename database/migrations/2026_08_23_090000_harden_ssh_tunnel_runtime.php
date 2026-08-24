<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ssh_gateways', function (Blueprint $table): void {
            $table->text('encrypted_passphrase')->nullable()->after('encrypted_credential');
        });

        Schema::table('database_server_tunnels', function (Blueprint $table): void {
            $table->timestampTz('last_checked_at')->nullable()->after('last_healthy_at');
            $table->timestampTz('next_retry_at')->nullable()->after('last_checked_at');
        });
    }

    public function down(): void
    {
        Schema::table('database_server_tunnels', function (Blueprint $table): void {
            $table->dropColumn(['last_checked_at', 'next_retry_at']);
        });

        Schema::table('ssh_gateways', function (Blueprint $table): void {
            $table->dropColumn('encrypted_passphrase');
        });
    }
};
