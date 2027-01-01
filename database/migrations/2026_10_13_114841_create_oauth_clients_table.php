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
        Schema::create('oauth_clients', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->nullableMorphs('owner');
            $table->string('name');
            $table->string('secret')->nullable();
            $table->string('provider')->nullable();
            $table->text('redirect_uris');
            $table->text('grant_types');
            $table->boolean('revoked');
            $table->timestamps();
            $table->boolean('first_party')->default(false);
            $table->string('logo_path')->nullable();
            $table->string('homepage_url')->nullable();
            $table->string('status')->default('testing')->index();
            $table->string('app_type')->default('web');
            $table->json('allowed_scopes')->nullable();
            // Resource permissions remain privileged, outside developer settings input.
            $table->json('introspection_client_ids')->nullable();
            // Since when an administrator vouches for the name and logo.
            $table->timestamp('verified_at')->nullable()->index();
            // A hash, like "secret". Accepted until the time below.
            $table->string('previous_secret')->nullable();
            $table->timestamp('previous_secret_expires_at')->nullable();
            // "revoked" still says whether the app is deleted: Passport reads it.
            $table->timestamp('deleted_at')->nullable()->index();
            // Decides who may restore the app. No foreign key, like the people in the audit log.
            $table->foreignId('deleted_by')->nullable();
            $table->text('post_logout_redirect_uris')->nullable();
            $table->string('privacy_url')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('oauth_clients');
    }

    /**
     * Get the migration connection name.
     */
    public function getConnection(): ?string
    {
        return $this->connection ?? config('passport.connection');
    }
};
