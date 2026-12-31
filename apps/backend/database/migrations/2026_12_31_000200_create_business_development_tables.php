<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 5: Business Development (CRM). Internal records only; nothing here is ever exposed by
 * a public API. See docs/architecture/DATABASE_ARCHITECTURE.md (Sprint 5).
 *
 * Deletion policy: business records are archived, not deleted. Personal data is erased by
 * anonymising contacts (CrmPrivacy), which keeps the commercial history and a suppression entry.
 * Money is numeric(15,2) with an explicit ISO currency; it is never aggregated across currencies.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organisations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 200)->index();
            $table->string('legal_name', 200)->nullable();
            $table->string('trading_name', 200)->nullable();
            $table->string('organisation_type', 32)->index();
            $table->string('website', 255)->nullable();
            $table->string('website_domain', 160)->nullable()->index(); // normalised, for duplicate detection
            $table->char('country', 2)->nullable()->index();
            $table->string('region', 120)->nullable();
            $table->foreignId('industry_id')->nullable()->constrained('industries')->nullOnDelete();
            $table->string('registration_number', 64)->nullable();
            $table->string('registration_key', 64)->nullable()->index(); // upper-case, no spaces
            $table->string('email', 254)->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('address')->nullable();
            $table->string('relationship_status', 24)->default('prospect')->index();
            $table->foreignId('assigned_to')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->string('lead_source', 32)->nullable();
            $table->json('tags')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_fixture')->default(false);
            $table->timestamp('archived_at')->nullable()->index();
            $table->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('merged_into_id')->nullable()->constrained('organisations')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('organisation_relationships', function (Blueprint $table) {
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32)->index();
            $table->primary(['organisation_id', 'type']);
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->string('first_name', 80);
            $table->string('last_name', 80)->nullable();
            $table->string('job_title', 120)->nullable();
            $table->string('department', 120)->nullable();
            $table->string('email', 254)->nullable();
            $table->string('email_key', 254)->nullable()->index(); // lower-case, trimmed
            $table->string('phone', 40)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('preferred_channel', 16)->nullable();
            $table->string('relationship_role', 32)->default('general');
            $table->foreignId('assigned_to')->nullable()->index()->constrained('users')->nullOnDelete();
            // Source and purpose of the contact information (spec §9, §39).
            $table->string('source', 32);
            $table->string('source_detail', 255)->nullable();
            $table->string('purpose', 255);
            $table->timestamp('last_contacted_at')->nullable();
            $table->date('next_follow_up_on')->nullable()->index();
            $table->boolean('do_not_contact')->default(false);
            $table->string('restriction_note', 500)->nullable();
            $table->string('marketing_status', 16)->default('unknown'); // unknown | opted_in | opted_out
            $table->timestamp('marketing_status_at')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('legal_hold')->default(false);
            $table->boolean('is_fixture')->default(false);
            $table->timestamp('archived_at')->nullable()->index();
            $table->timestamp('erased_at')->nullable();
            $table->foreignId('merged_into_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['last_name', 'first_name']);
        });

        // Kept after a contact is erased, so an opted-out person is never contacted again.
        Schema::create('crm_suppressions', function (Blueprint $table) {
            $table->id();
            $table->char('email_hash', 64)->unique(); // HMAC-SHA256 of the normalised address
            $table->string('scope', 16); // marketing | all
            $table->string('reason', 255);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 16)->unique();
            $table->string('title', 200);
            $table->foreignId('organisation_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->string('source', 32)->index();
            $table->string('source_reference', 120)->nullable();
            // One lead per enquiry: repeated conversions can't create duplicates (spec §12).
            $table->foreignId('enquiry_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->text('description')->nullable();
            $table->decimal('estimated_value', 15, 2)->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('priority', 16)->default('medium');
            $table->foreignId('assigned_to')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->string('status', 16)->default('new')->index();
            $table->string('next_action', 255)->nullable();
            $table->date('next_follow_up_on')->nullable()->index();
            $table->string('disqualification_reason', 1000)->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_fixture')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('lead_service', function (Blueprint $table) {
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->primary(['lead_id', 'service_id']);
        });

        Schema::create('lead_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 1000)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('partnerships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->index()->constrained()->restrictOnDelete();
            $table->string('partnership_type', 32)->index();
            $table->string('status', 24)->default('identified')->index();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('geographic_markets', 500)->nullable();
            $table->text('collaboration_areas')->nullable();
            $table->date('review_on')->nullable()->index();
            // An active partnership needs a recorded approval and evidence (spec §21).
            $table->text('approval_evidence')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_fixture')->default(false);
            $table->timestamps();
        });

        Schema::create('partnership_service', function (Blueprint $table) {
            $table->foreignId('partnership_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->primary(['partnership_id', 'service_id']);
        });

        Schema::create('commercial_opportunities', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 16)->unique();
            $table->string('title', 200);
            $table->foreignId('organisation_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('enquiry_id')->nullable()->index()->constrained()->nullOnDelete();
            // At most one commercial opportunity per tender: it owns the value and forecast (ADR-042).
            $table->foreignId('procurement_opportunity_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('partnership_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->string('opportunity_type', 32)->index();
            $table->text('description')->nullable();
            $table->text('business_requirements')->nullable();
            $table->decimal('estimated_value', 15, 2)->nullable();
            $table->char('currency', 3)->nullable();
            $table->date('expected_decision_on')->nullable();
            $table->date('expected_close_on')->nullable()->index();
            $table->unsignedTinyInteger('probability')->nullable(); // manual assumption, 0–100
            $table->string('stage', 32)->default('new')->index();
            $table->foreignId('assigned_to')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->string('priority', 16)->default('medium');
            $table->string('next_action', 255)->nullable();
            $table->date('next_action_on')->nullable();
            $table->string('close_reason', 1000)->nullable();
            $table->text('won_evidence')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('qualification_decision', 16)->nullable(); // qualified | not_qualified
            $table->string('qualification_note', 1000)->nullable();
            $table->foreignId('qualified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('qualified_at')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_fixture')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('commercial_opportunity_service', function (Blueprint $table) {
            $table->foreignId('commercial_opportunity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->primary(['commercial_opportunity_id', 'service_id']);
        });

        Schema::create('commercial_opportunity_stage_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('commercial_opportunity_id')->constrained()->cascadeOnDelete();
            $table->string('from_stage', 32)->nullable();
            $table->string('to_stage', 32);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason', 1000)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('commercial_qualification_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('commercial_opportunity_id')->constrained()->cascadeOnDelete();
            $table->string('criterion', 40);
            $table->string('outcome', 16)->default('unknown');
            $table->text('notes')->nullable();
            $table->text('evidence')->nullable();
            $table->foreignId('assessed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assessed_at')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->unique(['commercial_opportunity_id', 'criterion']);
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->foreignId('converted_opportunity_id')->nullable()->after('converted_at')->constrained('commercial_opportunities')->nullOnDelete();
        });

        // Sprint 4 tenders gain CRM links (spec §15).
        Schema::table('procurement_opportunities', function (Blueprint $table) {
            $table->foreignId('organisation_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->string('subject', 200);
            $table->string('type', 32)->index();
            $table->timestampTz('occurred_at')->index();
            $table->foreignId('user_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('organisation_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('commercial_opportunity_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('procurement_opportunity_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->string('outcome', 500)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_confidential')->default(false);
            $table->string('next_action', 255)->nullable();
            $table->boolean('is_fixture')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('crm_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->foreignId('assigned_to')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->nullableMorphs('taskable');
            $table->timestampTz('due_at')->index();
            $table->string('due_timezone', 64)->default('Europe/London');
            $table->string('priority', 16)->default('medium');
            $table->string('status', 16)->default('pending')->index();
            $table->json('reminder_offsets')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('completion_notes')->nullable();
            $table->boolean('is_fixture')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('communication_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('name', 160);
            // enquiry_response | existing_business | partnership: never direct marketing (spec §20, §39).
            $table->string('purpose', 24);
            $table->string('subject', 200);
            $table->text('body');
            $table->boolean('is_active')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('communications', function (Blueprint $table) {
            $table->id();
            $table->string('direction', 8); // inbound | outbound
            $table->string('channel', 16); // email | phone | meeting | letter | other
            // draft | recorded | queued | sent | failed. "sent" only from a real mail transport.
            $table->string('status', 16)->index();
            $table->string('subject', 200);
            $table->text('body')->nullable();
            $table->timestampTz('occurred_at')->nullable()->index();
            $table->string('from_address', 254)->nullable();
            $table->json('to_addresses')->nullable();
            $table->foreignId('organisation_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('commercial_opportunity_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('communication_template_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('mail_transport', 32)->nullable(); // e.g. "log": a logged email is not delivered
            $table->string('external_message_id', 255)->nullable(); // future Gmail / Microsoft 365 boundary
            $table->string('failure_reason', 500)->nullable();
            $table->boolean('is_confidential')->default(false);
            $table->boolean('is_fixture')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('communications');
        Schema::dropIfExists('communication_templates');
        Schema::dropIfExists('crm_tasks');
        Schema::dropIfExists('activities');
        Schema::table('procurement_opportunities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contact_id');
            $table->dropConstrainedForeignId('organisation_id');
        });
        Schema::table('leads', fn (Blueprint $table) => $table->dropConstrainedForeignId('converted_opportunity_id'));
        Schema::dropIfExists('commercial_qualification_items');
        Schema::dropIfExists('commercial_opportunity_stage_history');
        Schema::dropIfExists('commercial_opportunity_service');
        Schema::dropIfExists('commercial_opportunities');
        Schema::dropIfExists('partnership_service');
        Schema::dropIfExists('partnerships');
        Schema::dropIfExists('lead_status_history');
        Schema::dropIfExists('lead_service');
        Schema::dropIfExists('leads');
        Schema::dropIfExists('crm_suppressions');
        Schema::dropIfExists('contacts');
        Schema::dropIfExists('organisation_relationships');
        Schema::dropIfExists('organisations');
    }
};
