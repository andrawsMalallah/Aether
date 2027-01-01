<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->index();
            $table->foreignUuid('client_id')->nullable()->index();
            $table->string('event');
            $table->timestamp('created_at')->index();
            // The account something was done to, when that is not the account that did it.
            $table->foreignId('target_user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->string('browser', 60)->nullable();
            $table->json('details')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
