<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitored_database_servers', function (Blueprint $table): void {
            $table->integer('port')->change();
        });
        Schema::table('ssh_gateways', function (Blueprint $table): void {
            $table->integer('port')->default(22)->change();
        });
        Schema::table('database_server_tunnels', function (Blueprint $table): void {
            $table->integer('remote_db_port')->change();
            $table->integer('local_port')->nullable()->change();
        });
        Schema::table('ssl_monitors', function (Blueprint $table): void {
            $table->integer('port')->default(443)->change();
        });
        Schema::table('site_monitors', function (Blueprint $table): void {
            $table->integer('port')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('monitored_database_servers', function (Blueprint $table): void {
            $table->smallInteger('port')->change();
        });
        Schema::table('ssh_gateways', function (Blueprint $table): void {
            $table->smallInteger('port')->default(22)->change();
        });
        Schema::table('database_server_tunnels', function (Blueprint $table): void {
            $table->smallInteger('remote_db_port')->change();
            $table->smallInteger('local_port')->nullable()->change();
        });
        Schema::table('ssl_monitors', function (Blueprint $table): void {
            $table->smallInteger('port')->default(443)->change();
        });
        Schema::table('site_monitors', function (Blueprint $table): void {
            $table->smallInteger('port')->nullable()->change();
        });
    }
};
