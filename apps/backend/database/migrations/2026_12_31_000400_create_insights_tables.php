<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 6: Insights (articles, topics, authors) with an editorial workflow.
 *
 * Public pages render an article's *live version* (an immutable, approved snapshot), never the
 * working copy, so editing a published article can't leak unreviewed text, and scheduled
 * articles have no live version until they are due (ADR-047).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authors', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->string('display_name', 160);
            $table->string('professional_title', 160)->nullable();
            $table->text('biography')->nullable();
            $table->json('expertise')->nullable();
            // Verified professional links only: [{label, url}] (https).
            $table->json('links')->nullable();
            $table->foreignId('photo_media_id')->nullable()->constrained('media_assets')->nullOnDelete();
            // An approved organisational byline such as "Whizzonby Engineering".
            $table->boolean('is_organisation')->default(false);
            $table->boolean('is_public')->default(false);
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_fixture')->default(false);
            $table->timestamps();
        });

        Schema::create('topics', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('display_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('slug', 160)->unique();
            $table->string('title', 200);
            $table->string('subtitle', 300)->nullable();
            $table->text('summary')->nullable();
            $table->string('article_type', 32)->index();
            $table->foreignId('primary_topic_id')->nullable()->constrained('topics')->nullOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('authors')->nullOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('featured_media_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->string('image_caption', 300)->nullable();
            $table->json('body')->nullable();
            $table->json('references')->nullable();
            $table->json('tags')->nullable();
            $table->text('editorial_notes')->nullable();
            $table->boolean('is_featured')->default(false)->index();
            $table->string('status', 24)->default('draft')->index();
            $table->timestamp('scheduled_for')->nullable()->index();
            $table->timestamp('published_at')->nullable()->index();
            $table->date('last_reviewed_on')->nullable();
            $table->timestamp('content_updated_at')->nullable();
            $table->unsignedBigInteger('live_version_id')->nullable()->index();
            // The slug readers currently see (from the live version); the working copy may differ until approved.
            $table->string('live_slug', 160)->nullable()->unique();
            $table->unsignedBigInteger('approved_version_id')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->string('withdrawal_reason', 500)->nullable();
            $table->boolean('is_fixture')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('article_topic', function (Blueprint $table) {
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->primary(['article_id', 'topic_id']);
        });

        // Explicitly configured relationships (services, industries, case studies, articles).
        Schema::create('article_relations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->morphs('related');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->unique(['article_id', 'related_type', 'related_id']);
        });

        Schema::create('article_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version_number');
            $table->json('snapshot');
            $table->char('content_hash', 64);
            $table->string('change_summary', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->unique(['article_id', 'version_number']);
        });

        Schema::create('article_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->foreignId('article_version_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 32);
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index(['article_id', 'created_at']);
        });

        Schema::table('articles', function (Blueprint $table) {
            $table->foreign('live_version_id')->references('id')->on('article_versions')->nullOnDelete();
            $table->foreign('approved_version_id')->references('id')->on('article_versions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->dropForeign(['live_version_id']);
            $table->dropForeign(['approved_version_id']);
        });
        Schema::dropIfExists('article_events');
        Schema::dropIfExists('article_versions');
        Schema::dropIfExists('article_relations');
        Schema::dropIfExists('article_topic');
        Schema::dropIfExists('articles');
        Schema::dropIfExists('topics');
        Schema::dropIfExists('authors');
    }
};
