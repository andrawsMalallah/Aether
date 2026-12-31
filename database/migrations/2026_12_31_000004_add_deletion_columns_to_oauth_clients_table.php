<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('oauth_clients', function (Blueprint $table): void {
            // Indexed for the weekly cleanup. "revoked" still says whether the app is deleted: Passport reads it.
            $table->timestamp('deleted_at')->nullable()->index();
            // Decides who may restore the app. No foreign key, like the people in the audit log.
            $table->foreignId('deleted_by')->nullable();
        });

        // Apps deleted earlier get the full time from today, so the next cleanup does not take them by surprise.
        DB::table('oauth_clients')->where('revoked', true)->update([
            'deleted_at' => now(),
            'deleted_by' => DB::raw("(select user_id from audit_logs where audit_logs.client_id = oauth_clients.id and event = 'client.deleted' order by id desc limit 1)"),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('oauth_clients', function (Blueprint $table): void {
            $table->dropColumn(['deleted_at', 'deleted_by']);
        });
    }
};
