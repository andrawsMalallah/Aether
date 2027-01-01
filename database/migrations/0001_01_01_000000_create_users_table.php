<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
            $table->string('avatar_path')->nullable();
            $table->string('pending_email')->nullable();
            $table->timestamp('pending_email_requested_at')->nullable();
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            // The secret for a new phone. The old phone keeps working until the new one has shown a right code.
            $table->text('two_factor_replacement_secret')->nullable();
            // Privileged flags are assigned by application actions, never profile input.
            $table->boolean('is_developer')->default(false);
            $table->boolean('is_admin')->default(false)->index();
            // Set for accounts that someone else made, until their person takes them over.
            $table->boolean('must_change_password')->default(false);
            $table->boolean('must_change_email')->default(false);
            $table->timestamp('deletion_requested_at')->nullable();
            $table->timestamp('deletion_due_at')->nullable()->index();
            $table->timestamp('anonymized_at')->nullable();
            // The ID that apps receive. `users.id` is a counter: it would show apps how many people use Aether.
            $table->uuid('public_id')->default(DB::raw('gen_random_uuid()'))->unique();
            $table->timestamp('suspended_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
