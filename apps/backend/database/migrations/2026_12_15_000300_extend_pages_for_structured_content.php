<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 2 §23: pages gain typed content sections (validated against a schema on save),
 * an introduction, a featured image and a page type. Legal pages are pages of type `legal`
 * with an explicit review state, so an unreviewed notice can never be published.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->string('type', 16)->default('standard')->after('slug'); // standard | legal
            $table->text('introduction')->nullable()->after('summary');
            $table->jsonb('sections')->nullable()->after('body');
            $table->foreignId('featured_image_id')->nullable()->after('sections')->constrained('media_assets')->nullOnDelete();
            // Legal pages only: draft | in_review | approved. Publishing requires `approved`.
            $table->string('legal_review_status', 16)->nullable()->after('featured_image_id');
            $table->string('legal_reviewed_by', 160)->nullable()->after('legal_review_status');
            $table->date('legal_reviewed_on')->nullable()->after('legal_reviewed_by');

            $table->index('type');
        });
    }

    public function down(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->dropIndex(['type']);
            $table->dropConstrainedForeignId('featured_image_id');
            $table->dropColumn(['type', 'introduction', 'sections', 'legal_review_status', 'legal_reviewed_by', 'legal_reviewed_on']);
        });
    }
};
