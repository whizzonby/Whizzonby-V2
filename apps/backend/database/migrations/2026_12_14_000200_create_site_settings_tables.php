<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Company, branding, contact, legal and system settings.
 *
 * Keys are defined in code (App\Modules\Settings\SettingsRegistry), not by administrators.
 * The public API returns a value only when all of these hold:
 *   1. the registry marks the key as publishable,
 *   2. is_public = true,
 *   3. is_verified = true,
 *   4. the value is not empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_settings', function (Blueprint $table) {
            $table->id();
            $table->string('group', 32);
            $table->string('key', 64);
            $table->json('value')->nullable();
            $table->boolean('is_public')->default(false);
            $table->boolean('is_verified')->default(false);
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['group', 'key']);
            $table->index(['is_public', 'is_verified']);
        });

        Schema::create('social_links', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 32);
            $table->string('label', 64);
            $table->string('url', 2048);
            $table->boolean('is_published')->default(false)->index();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique('platform');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_links');
        Schema::dropIfExists('site_settings');
    }
};
