<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Services module (Sprint 2 §24). List-type content (capabilities, challenges, deliverables,
 * technologies, FAQs, engagement models) is stored as validated JSON arrays: they're always
 * read and edited together with their service, and never queried on their own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->string('slug', 80)->unique();
            $table->string('eyebrow', 80)->nullable();
            $table->string('headline', 200)->nullable();
            $table->string('summary', 400);
            $table->text('description')->nullable(); // sanitised HTML
            $table->foreignId('featured_image_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->jsonb('challenges')->nullable();
            $table->jsonb('capabilities')->nullable();
            $table->jsonb('deliverables')->nullable();
            $table->jsonb('technologies')->nullable();
            $table->jsonb('engagement_models')->nullable();
            $table->jsonb('faqs')->nullable();
            $table->unsignedSmallInteger('display_order')->default(0);
            $table->string('status', 16)->default('draft'); // draft | published
            $table->timestamp('published_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'display_order']);
        });

        Schema::create('service_related', function (Blueprint $table) {
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->foreignId('related_service_id')->constrained('services')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->primary(['service_id', 'related_service_id']);
        });

        // Navigation can link to a service. Deleting a linked service is blocked (restrict);
        // unpublishing it hides the link automatically, so navigation never breaks.
        Schema::table('navigation_items', function (Blueprint $table) {
            $table->foreignId('service_id')->nullable()->after('page_id')->constrained('services')->restrictOnDelete();
            $table->string('style', 16)->default('link')->after('open_in_new_tab'); // link | cta
        });
    }

    public function down(): void
    {
        Schema::table('navigation_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('service_id');
            $table->dropColumn('style');
        });
        Schema::dropIfExists('service_related');
        Schema::dropIfExists('services');
    }
};
