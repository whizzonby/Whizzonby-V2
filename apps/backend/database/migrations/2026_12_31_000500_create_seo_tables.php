<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 6: SEO administration (§40–§45).
 *
 * - seo_redirects: managed redirects (301/302/307/308) and 410 Gone, internal destinations only,
 *   validated against loops, chains, conflicts and open redirects (ADR-048). Legacy rows from the
 *   old site are imported inactive until verified.
 * - seo_social_images: the default sharing image per page type (1200 × 630).
 * - seo_metadata gains a content review date and per-record sitemap eligibility.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_redirects', function (Blueprint $table) {
            $table->id();
            $table->string('source_path', 500)->unique();
            $table->string('destination', 500)->nullable();
            $table->unsignedSmallInteger('status_code');
            $table->string('reason', 300);
            $table->string('origin', 16)->default('manual'); // manual | legacy | automatic
            $table->boolean('is_active')->default(false)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('seo_social_images', function (Blueprint $table) {
            $table->id();
            $table->string('page_type', 32)->unique();
            $table->foreignId('media_asset_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('seo_metadata', function (Blueprint $table) {
            $table->date('review_on')->nullable()->after('robots');
            $table->boolean('sitemap_include')->default(true)->after('review_on');
        });
    }

    public function down(): void
    {
        Schema::table('seo_metadata', fn (Blueprint $table) => $table->dropColumn(['review_on', 'sitemap_include']));
        Schema::dropIfExists('seo_social_images');
        Schema::dropIfExists('seo_redirects');
    }
};
