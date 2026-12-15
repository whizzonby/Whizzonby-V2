<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 3: engineering portfolio (projects, evidence, media, case studies, products),
 * industries, technologies, approval history and preview tokens.
 *
 * Claims live on projects, case studies and products. Each has an independent publication
 * workflow; implementation status is a separate field. Evidence is private and never part of
 * any public payload. See docs/architecture/DATABASE_ARCHITECTURE.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_assets', function (Blueprint $table) {
            // Development fixtures (labelled placeholder images) can never be made public.
            $table->boolean('is_fixture')->default(false)->after('visibility');
        });

        Schema::create('technologies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('slug', 80)->unique();
            $table->string('category', 32)->index();
            $table->string('description', 300)->nullable();
            $table->foreignId('logo_media_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->string('website_url', 2048)->nullable();
            $table->timestamps();
        });

        Schema::create('industries', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->string('slug', 80)->unique();
            $table->string('eyebrow', 80)->nullable();
            $table->string('headline', 200)->nullable();
            $table->string('summary', 400);
            $table->text('introduction')->nullable();
            $table->jsonb('challenges')->nullable();
            $table->jsonb('opportunities')->nullable();
            $table->jsonb('solutions')->nullable();
            $table->jsonb('considerations')->nullable();
            $table->text('delivery_note')->nullable();
            $table->jsonb('faqs')->nullable();
            $table->string('cta_heading', 160)->nullable();
            $table->string('cta_text', 400)->nullable();
            $table->foreignId('featured_image_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->unsignedSmallInteger('display_order')->default(0);
            $table->string('status', 16)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'published_at']);
        });

        Schema::create('industry_service', function (Blueprint $table) {
            $table->foreignId('industry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->primary(['industry_id', 'service_id']);
        });

        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->string('slug', 80)->unique();
            $table->string('classification', 32)->index();
            $table->string('implementation_status', 32)->index();
            $table->string('publication_status', 16)->default('draft');
            $table->boolean('is_featured')->default(false);
            $table->unsignedSmallInteger('display_order')->default(0);

            // Public claims (only exposed once approved and published).
            $table->string('summary', 400)->nullable();
            $table->text('overview')->nullable();
            $table->jsonb('capabilities')->nullable();
            $table->string('role_summary', 400)->nullable();
            $table->string('attribution_note', 600)->nullable();
            $table->string('duration', 80)->nullable();
            $table->string('client_name', 160)->nullable();
            $table->string('status_note', 600)->nullable();

            // Internal verification record (never public).
            $table->text('ownership')->nullable();
            $table->text('engineering_contribution')->nullable();
            $table->text('third_party_components')->nullable();
            $table->text('deployment_details')->nullable();
            $table->text('internal_notes')->nullable();
            $table->boolean('permission_publish')->default(false);
            $table->boolean('permission_screenshots')->default(false);
            $table->boolean('permission_client_identity')->default(false);

            // Workflow.
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->char('approved_fingerprint', 64)->nullable();
            $table->timestamp('approval_reset_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['publication_status', 'published_at']);
            $table->index(['is_featured', 'display_order']);
        });

        foreach (['service' => 'services', 'industry' => 'industries', 'technology' => 'technologies'] as $singular => $tableName) {
            Schema::create("project_{$singular}", function (Blueprint $table) use ($singular, $tableName) {
                $table->foreignId('project_id')->constrained()->cascadeOnDelete();
                // Restrict: a technology, service or industry used by a project can't vanish silently.
                $table->foreignId("{$singular}_id")->constrained($tableName)->restrictOnDelete();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->primary(['project_id', "{$singular}_id"]);
                $table->index("{$singular}_id");
            });
        }

        Schema::create('project_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_asset_id')->constrained('media_assets')->restrictOnDelete();
            $table->string('kind', 24);
            $table->string('title', 160)->nullable();
            $table->string('caption', 400)->nullable();
            $table->text('description')->nullable();
            $table->string('version', 40)->nullable();
            $table->boolean('is_cover')->default(false);
            $table->boolean('publish_permitted')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['project_id', 'media_asset_id']);
            $table->index(['project_id', 'kind', 'sort_order']);
        });

        Schema::create('project_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32);
            $table->string('title', 160);
            $table->text('reference')->nullable();
            $table->string('file_path', 255)->nullable();
            $table->string('file_name', 255)->nullable();
            $table->string('file_mime', 100)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['project_id', 'type']);
        });

        Schema::create('case_studies', function (Blueprint $table) {
            $table->id();
            // One canonical case study per project (avoids near-duplicate indexable pages).
            $table->foreignId('project_id')->unique()->constrained()->restrictOnDelete();
            $table->string('title', 160);
            $table->string('slug', 80)->unique();
            $table->string('summary', 400)->nullable();
            $table->text('overview')->nullable();
            $table->text('challenge')->nullable();
            $table->jsonb('objectives')->nullable();
            $table->text('solution')->nullable();
            $table->jsonb('architecture')->nullable();
            $table->jsonb('technology_rationale')->nullable();
            $table->jsonb('considerations')->nullable();
            $table->text('implementation_status_detail')->nullable();
            $table->jsonb('outcomes')->nullable();
            $table->jsonb('sections')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->string('publication_status', 16)->default('draft');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->char('approved_fingerprint', 64)->nullable();
            $table->timestamp('approval_reset_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['publication_status', 'published_at']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('slug', 80)->unique();
            $table->foreignId('logo_media_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->string('category', 120)->nullable();
            $table->string('summary', 400)->nullable();
            $table->text('description')->nullable();
            $table->text('problem')->nullable();
            $table->string('audience', 400)->nullable();
            $table->jsonb('features')->nullable();
            $table->jsonb('platforms')->nullable();
            $table->string('availability', 24)->default('in_development');
            $table->string('availability_note', 400)->nullable();
            $table->jsonb('highlights')->nullable();
            $table->string('website_url', 2048)->nullable();
            $table->boolean('website_verified')->default(false);
            $table->string('app_store_url', 2048)->nullable();
            $table->boolean('app_store_verified')->default(false);
            $table->string('play_store_url', 2048)->nullable();
            $table->boolean('play_store_verified')->default(false);
            $table->boolean('permission_publish')->default(false);
            $table->unsignedSmallInteger('display_order')->default(0);
            $table->string('publication_status', 16)->default('draft');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->char('approved_fingerprint', 64)->nullable();
            $table->timestamp('approval_reset_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['publication_status', 'published_at']);
        });

        Schema::create('content_approvals', function (Blueprint $table) {
            $table->id();
            $table->morphs('approvable');
            $table->string('action', 24);
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->char('fingerprint', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['approvable_type', 'approvable_id', 'created_at']);
        });

        Schema::create('preview_tokens', function (Blueprint $table) {
            $table->id();
            $table->char('token_hash', 64)->unique();
            $table->string('scope', 24);
            $table->nullableMorphs('previewable');
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamp('expires_at')->index();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::table('enquiries', function (Blueprint $table) {
            // Optional validated context: where the enquiry came from (Sprint 3 §37).
            $table->foreignId('project_id')->nullable()->after('service_slug')->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->after('project_id')->constrained()->nullOnDelete();
            $table->foreignId('case_study_id')->nullable()->after('product_id')->constrained('case_studies')->nullOnDelete();
            $table->foreignId('industry_id')->nullable()->after('case_study_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('enquiries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('industry_id');
            $table->dropConstrainedForeignId('case_study_id');
            $table->dropConstrainedForeignId('product_id');
            $table->dropConstrainedForeignId('project_id');
        });
        Schema::dropIfExists('preview_tokens');
        Schema::dropIfExists('content_approvals');
        Schema::dropIfExists('products');
        Schema::dropIfExists('case_studies');
        Schema::dropIfExists('project_evidence');
        Schema::dropIfExists('project_media');
        Schema::dropIfExists('project_technology');
        Schema::dropIfExists('project_industry');
        Schema::dropIfExists('project_service');
        Schema::dropIfExists('projects');
        Schema::dropIfExists('industry_service');
        Schema::dropIfExists('industries');
        Schema::dropIfExists('technologies');
        Schema::table('media_assets', fn (Blueprint $table) => $table->dropColumn('is_fixture'));
    }
};
