<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('suspended_at')->nullable()->index();
        });
        Schema::table('audit_logs', function (Blueprint $table): void {
            // The account something was done to, when that is not the account that did it.
            $table->foreignId('target_user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->string('browser', 60)->nullable();
            $table->json('details')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->dropColumn(['target_user_id', 'ip_address', 'browser', 'details']);
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('suspended_at');
        });
    }
};
