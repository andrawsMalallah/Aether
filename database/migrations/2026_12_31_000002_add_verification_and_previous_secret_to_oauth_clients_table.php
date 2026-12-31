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
        Schema::table('oauth_clients', function (Blueprint $table): void {
            // Since when an administrator vouches for the name and logo. Indexed for the filter on the admin list.
            $table->timestamp('verified_at')->nullable()->index();
            // A hash, like "secret". It is accepted until the time beside it.
            $table->string('previous_secret')->nullable();
            $table->timestamp('previous_secret_expires_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('oauth_clients', function (Blueprint $table): void {
            $table->dropColumn(['verified_at', 'previous_secret', 'previous_secret_expires_at']);
        });
    }
};
