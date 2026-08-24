<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ssh_gateways', function (Blueprint $table): void {
            $table->text('encrypted_credential_path')->nullable()->after('encrypted_credential');
        });
    }

    public function down(): void
    {
        Schema::table('ssh_gateways', function (Blueprint $table): void {
            $table->dropColumn('encrypted_credential_path');
        });
    }
};
