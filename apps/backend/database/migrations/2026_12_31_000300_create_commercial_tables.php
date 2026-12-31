<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 5: Commercial management (proposals, quotations, contracts, commercial documents).
 *
 * - Approved proposal and quotation versions are immutable snapshots with a SHA-256 and the
 *   generated PDF (a commercial document version). Working copies stay editable only in Draft.
 * - Money: numeric(15,2) amounts, numeric(12,2) quantities, numeric(5,2) percentages, each with an
 *   explicit currency. Calculations use decimal arithmetic in code (QuotationCalculator), never floats.
 * - Tax rates must be explicitly configured and approved before use; no VAT is assumed (spec §26).
 * - Commercial documents are private (their own disk) and never enter the public procurement library.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commercial_documents', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('document_type', 32)->index();
            $table->foreignId('organisation_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('commercial_opportunity_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('partnership_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->boolean('is_confidential')->default(true);
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('legal_hold')->default(false);
            $table->date('retention_review_on')->nullable()->index();
            $table->timestamp('archived_at')->nullable()->index();
            $table->boolean('is_fixture')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('commercial_document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('commercial_document_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->unsignedInteger('version_number');
            $table->string('source', 16); // upload | generated
            $table->string('disk', 40);
            $table->string('path', 255);
            $table->string('original_filename', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->unsignedInteger('page_count')->nullable();
            $table->string('scan_status', 24)->index(); // quarantined | cleared | rejected
            $table->string('scan_note', 500)->nullable();
            $table->foreignId('security_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('security_reviewed_at')->nullable();
            $table->string('change_summary', 500)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['commercial_document_id', 'version_number']);
        });

        Schema::create('commercial_tax_rates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->decimal('rate', 5, 2);
            $table->string('jurisdiction', 120);
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('proposals', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 16)->unique();
            $table->string('title', 200);
            $table->foreignId('organisation_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('commercial_opportunity_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->string('proposal_type', 32)->index();
            $table->char('currency', 3)->nullable();
            $table->date('validity_on')->nullable()->index();
            $table->foreignId('responsible_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 24)->default('draft')->index();
            // Working copy (editable only while Draft or Returned). Approval freezes it into a version.
            $table->text('executive_summary')->nullable();
            $table->text('client_requirements')->nullable();
            $table->text('proposed_solution')->nullable();
            $table->text('scope_of_work')->nullable();
            $table->json('deliverables')->nullable();
            $table->text('methodology')->nullable();
            $table->json('milestones')->nullable();
            $table->text('assumptions')->nullable();
            $table->text('client_responsibilities')->nullable();
            $table->text('exclusions')->nullable();
            $table->text('commercial_terms')->nullable();
            $table->text('pricing_summary')->nullable();
            $table->text('security_quality')->nullable();
            $table->text('next_steps')->nullable();
            $table->foreignId('quotation_id')->nullable(); // FK added after quotations exists
            $table->string('change_summary', 500)->nullable();
            $table->foreignId('content_updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('submitted_for_review_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('submission_recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('submission_evidence')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->text('acceptance_evidence')->nullable();
            $table->string('close_reason', 1000)->nullable();
            $table->boolean('is_fixture')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('proposal_project', function (Blueprint $table) {
            $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->primary(['proposal_id', 'project_id']);
        });

        Schema::create('proposal_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version_number');
            $table->json('snapshot');
            $table->char('snapshot_sha256', 64);
            $table->string('change_summary', 500)->nullable();
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at');
            $table->string('approval_note', 500)->nullable();
            $table->foreignId('commercial_document_version_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['proposal_id', 'version_number']);
        });

        Schema::create('proposal_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('proposal_version_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 32);
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 1000)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 16)->unique();
            $table->string('title', 200);
            $table->foreignId('organisation_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('commercial_opportunity_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('proposal_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->char('currency', 3);
            $table->string('pricing_model', 24);
            $table->date('issue_on')->nullable();
            $table->date('validity_on')->nullable()->index();
            $table->text('payment_terms')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 24)->default('draft')->index();
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('discount_total', 15, 2)->default(0);
            $table->decimal('tax_total', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->foreignId('content_updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('submitted_for_review_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->string('close_reason', 1000)->nullable();
            $table->boolean('is_fixture')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('quotation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->string('description', 500);
            $table->string('unit', 16); // fixed | hour | day | month | milestone | item
            $table->decimal('quantity', 12, 2);
            $table->decimal('unit_price', 15, 2);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->foreignId('commercial_tax_rate_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('tax_percent', 5, 2)->default(0); // snapshot of the approved rate
            $table->decimal('line_subtotal', 15, 2)->default(0);
            $table->decimal('line_discount', 15, 2)->default(0);
            $table->decimal('line_tax', 15, 2)->default(0);
            $table->decimal('line_total', 15, 2)->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
        });

        Schema::create('quotation_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version_number');
            $table->json('snapshot');
            $table->char('snapshot_sha256', 64);
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at');
            $table->string('approval_note', 500)->nullable();
            $table->foreignId('commercial_document_version_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['quotation_id', 'version_number']);
        });

        Schema::table('proposals', function (Blueprint $table) {
            $table->foreign('quotation_id')->references('id')->on('quotations')->nullOnDelete();
        });

        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 16)->unique();
            $table->string('title', 200);
            $table->foreignId('organisation_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('commercial_opportunity_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('proposal_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('quotation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('contract_type', 32);
            $table->decimal('agreed_value', 15, 2)->nullable();
            $table->char('currency', 3)->nullable();
            $table->date('start_on')->nullable();
            $table->date('end_on')->nullable()->index();
            $table->date('renewal_on')->nullable()->index();
            $table->unsignedSmallInteger('notice_period_days')->nullable();
            $table->date('review_on')->nullable();
            $table->foreignId('responsible_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 24)->default('draft')->index();
            // Executed only with an authorised confirmation and evidence (spec §28).
            $table->timestamp('executed_at')->nullable();
            $table->foreignId('execution_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('execution_evidence')->nullable();
            $table->foreignId('signed_document_id')->nullable()->constrained('commercial_documents')->nullOnDelete();
            $table->string('close_reason', 1000)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_fixture')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('contract_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->date('due_on');
            $table->timestamp('completed_at')->nullable();
        });

        Schema::create('contract_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 1000)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        // Links documents to the records they support (one document can support several).
        Schema::table('commercial_documents', function (Blueprint $table) {
            $table->foreignId('proposal_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('quotation_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('contract_id')->nullable()->index()->constrained()->nullOnDelete();
        });

        Schema::create('communication_attachments', function (Blueprint $table) {
            $table->foreignId('communication_id')->constrained()->cascadeOnDelete();
            $table->foreignId('commercial_document_version_id')->constrained()->restrictOnDelete();
            $table->primary(['communication_id', 'commercial_document_version_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('communication_attachments');
        Schema::table('commercial_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contract_id');
            $table->dropConstrainedForeignId('quotation_id');
            $table->dropConstrainedForeignId('proposal_id');
        });
        Schema::dropIfExists('contract_events');
        Schema::dropIfExists('contract_milestones');
        Schema::dropIfExists('contracts');
        Schema::table('proposals', fn (Blueprint $table) => $table->dropForeign(['quotation_id']));
        Schema::dropIfExists('quotation_versions');
        Schema::dropIfExists('quotation_items');
        Schema::dropIfExists('quotations');
        Schema::dropIfExists('proposal_events');
        Schema::dropIfExists('proposal_versions');
        Schema::dropIfExists('proposal_project');
        Schema::dropIfExists('proposals');
        Schema::dropIfExists('commercial_tax_rates');
        Schema::dropIfExists('commercial_document_versions');
        Schema::dropIfExists('commercial_documents');
    }
};
