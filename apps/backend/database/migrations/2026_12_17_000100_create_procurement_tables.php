<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 4: procurement and supplier resource centre.
 *
 * - Documents have immutable versions. A version's file, checksum and dates can't change once
 *   it is submitted for approval: a change means a new version (enforced in the model, and the
 *   approval history is append-only).
 * - Visibility (public / on request / internal) is independent of the lifecycle status.
 * - Restricted documents are reached only through access grants: hashed tokens bound to one
 *   request and one document version.
 * - Registrations, credentials and insurance are private by default and need verification
 *   before any public display.
 * - Opportunities are internal only.
 * - Deadlines from every source are normalised into one table so reminders are generated once,
 *   idempotently.
 *
 * Deletion policies are explicit: approval history and download events restrict deletion of what
 * they describe; request erasure cascades to its grants. See docs/architecture/DATABASE_ARCHITECTURE.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── Document library ────────────────────────────────────────────────────────────
        Schema::create('procurement_documents', function (Blueprint $table) {
            $table->id();
            $table->string('title', 160);
            $table->string('slug', 100)->unique();
            $table->string('description', 600)->nullable();
            $table->string('category', 24)->index();            // corporate | technical | policy | assurance
            $table->string('visibility', 16)->default('internal')->index(); // public | on_request | internal
            $table->boolean('requires_email_verification')->default(false);
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('display_order')->default(0);
            $table->timestamp('withdrawn_at')->nullable();
            $table->foreignId('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('withdrawal_reason', 600)->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->boolean('is_fixture')->default(false);
            $table->timestamps();
        });

        Schema::create('procurement_document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procurement_document_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->unsignedInteger('version_number');
            $table->string('version_label', 24);
            $table->string('status', 24)->default('draft')->index();
            $table->string('source', 16)->default('upload'); // upload | generated

            // File (private disk, UUID name). Immutable after submission.
            $table->string('disk', 32);
            $table->string('path', 255);
            $table->string('original_filename', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->unsignedSmallInteger('page_count')->nullable();

            // Upload safety: no malware scanner is available locally, so every upload is
            // quarantined until an authorised security review is recorded.
            $table->string('scan_status', 24)->default('quarantined')->index(); // quarantined | cleared | rejected
            $table->jsonb('content_flags')->nullable();
            $table->foreignId('security_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('security_reviewed_at')->nullable();
            $table->string('security_review_note', 600)->nullable();

            $table->date('issue_date')->nullable();
            $table->date('review_date')->nullable()->index();
            $table->date('expiry_date')->nullable()->index();
            $table->text('change_summary')->nullable();

            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('retired_at')->nullable(); // superseded, withdrawn, expired or archived
            $table->string('retirement_reason', 600)->nullable();
            $table->timestamps();

            $table->unique(['procurement_document_id', 'version_number']);
            $table->index(['procurement_document_id', 'status']);
        });

        Schema::create('procurement_document_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procurement_document_version_id')->constrained()->restrictOnDelete();
            $table->string('action', 32);
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 1000)->nullable();
            $table->char('sha256', 64);
            $table->timestamp('created_at')->useCurrent();
        });

        // ── Restricted document requests and delivery ──────────────────────────────────
        Schema::create('procurement_document_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 16)->unique();
            $table->foreignId('procurement_document_id')->constrained()->restrictOnDelete();
            $table->string('full_name', 120);
            $table->string('email', 254);
            $table->string('organisation', 160);
            $table->string('job_title', 120)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('procurement_reference', 120)->nullable();
            $table->text('purpose');
            $table->string('status', 24)->default('pending')->index(); // pending | approved | declined | revoked | spam
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 1000)->nullable(); // internal
            $table->text('internal_notes')->nullable();
            $table->string('privacy_notice_version', 40);
            $table->string('ip_hash', 64)->nullable();
            $table->char('fingerprint', 64)->index();
            $table->string('spam_reason', 40)->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('internal_notified_at')->nullable();
            $table->timestamps();
            $table->index('created_at');
        });

        Schema::create('procurement_access_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procurement_document_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('procurement_document_version_id')->constrained()->restrictOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->string('recipient_email', 254);
            $table->timestamp('expires_at')->index();
            $table->unsignedSmallInteger('max_downloads')->nullable();
            $table->unsignedInteger('download_count')->default(0);
            $table->timestamp('first_downloaded_at')->nullable();
            $table->timestamp('last_downloaded_at')->nullable();
            $table->boolean('requires_email_verification')->default(false);
            $table->char('verification_code_hash', 64)->nullable();
            $table->timestamp('verification_code_expires_at')->nullable();
            $table->unsignedSmallInteger('verification_attempts')->default(0);
            $table->unsignedSmallInteger('codes_sent')->default(0);
            $table->char('session_hash', 64)->nullable();
            $table->timestamp('session_expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('revocation_reason', 600)->nullable();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('access_email_sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('procurement_document_downloads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procurement_document_version_id')->constrained()->restrictOnDelete();
            $table->foreignId('procurement_access_grant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 16); // public | grant | admin
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('downloaded_at')->useCurrent()->index();
        });

        // ── Supplier information ───────────────────────────────────────────────────────
        Schema::create('supplier_registrations', function (Blueprint $table) {
            $table->id();
            $table->string('platform_name', 160);
            $table->string('official_url', 2048)->nullable();
            $table->string('jurisdiction', 120)->nullable();
            $table->string('registration_type', 120)->nullable();
            $table->string('supplier_identifier', 120)->nullable(); // private unless shown publicly
            $table->string('status', 24)->default('not_started')->index();
            $table->date('registration_date')->nullable();
            $table->date('renewal_date')->nullable()->index();
            $table->date('expiry_date')->nullable()->index();
            $table->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('evidence_path', 255)->nullable();
            $table->string('evidence_filename', 255)->nullable();
            $table->text('internal_notes')->nullable();
            $table->boolean('is_public')->default(false);
            $table->boolean('show_identifier')->default(false);
            $table->string('verification_status', 16)->default('unverified')->index();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->boolean('is_fixture')->default(false);
            $table->timestamps();
        });

        Schema::create('supplier_credentials', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('issuer', 160);
            $table->string('credential_type', 32)->index(); // certification | accreditation | membership | individual_qualification | other
            $table->string('holder_type', 16)->default('company'); // company | individual
            $table->string('holder_name', 120)->nullable();
            $table->string('scope', 600)->nullable();
            $table->string('reference_number', 120)->nullable();
            $table->date('issue_date')->nullable();
            $table->date('expiry_date')->nullable()->index();
            $table->string('verification_url', 2048)->nullable();
            $table->string('evidence_path', 255)->nullable();
            $table->string('evidence_filename', 255)->nullable();
            $table->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 16)->default('active')->index(); // active | revoked | withdrawn
            $table->string('verification_status', 16)->default('unverified')->index();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->boolean('is_public')->default(false);
            $table->text('internal_notes')->nullable();
            $table->boolean('is_fixture')->default(false);
            $table->timestamps();
        });

        Schema::create('insurance_policies', function (Blueprint $table) {
            $table->id();
            $table->string('insurance_type', 32)->index();
            $table->string('provider', 160)->nullable();
            $table->string('policy_reference', 120)->nullable(); // never public
            $table->decimal('coverage_amount', 15, 2)->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('territorial_scope', 300)->nullable();
            $table->date('start_date')->nullable();
            $table->date('expiry_date')->nullable()->index();
            $table->string('evidence_path', 255)->nullable();
            $table->string('evidence_filename', 255)->nullable();
            $table->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('verification_status', 16)->default('unverified')->index();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->boolean('disclosure_approved')->default(false);
            $table->boolean('disclose_amount')->default(false);
            $table->foreignId('disclosure_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('disclosure_approved_at')->nullable();
            $table->text('internal_notes')->nullable();
            $table->boolean('is_fixture')->default(false);
            $table->timestamps();
        });

        Schema::create('procurement_readiness_requirements', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('category', 32)->index();
            $table->string('applicability', 24)->default('applicable')->index(); // applicable | under_assessment | not_applicable
            $table->string('status', 24)->default('missing')->index();
            $table->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('evidence_reference', 600)->nullable();
            $table->foreignId('procurement_document_id')->nullable()->constrained()->nullOnDelete();
            $table->date('review_date')->nullable();
            $table->date('expiry_date')->nullable()->index();
            $table->text('internal_notes')->nullable();
            $table->string('procurement_context', 600)->nullable();
            $table->string('source_url', 2048)->nullable();
            $table->unsignedSmallInteger('display_order')->default(0);
            $table->timestamps();
        });

        Schema::create('compliance_topics', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('title', 160);
            $table->string('basis', 32); // approved_policy | internal_commitment | implemented_control | independent_credential
            $table->string('summary', 600);
            $table->text('body')->nullable();
            $table->foreignId('procurement_document_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 16)->default('draft')->index(); // draft | approved | published
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->char('approved_fingerprint', 64)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->unsignedSmallInteger('display_order')->default(0);
            $table->timestamps();
        });

        // ── Capability statements ──────────────────────────────────────────────────────
        Schema::create('capability_statement_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('name', 160);
            $table->string('audience', 300);
            $table->string('description', 600)->nullable();
            $table->string('focus', 600)->nullable(); // used as the default positioning paragraph
            $table->jsonb('default_service_slugs')->nullable();
            $table->jsonb('default_industry_slugs')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('display_order')->default(0);
            $table->timestamps();
        });

        Schema::create('capability_statements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('capability_statement_template_id')->constrained()->restrictOnDelete();
            $table->string('title', 160);
            $table->string('slug', 100)->unique();
            $table->string('intended_audience', 300)->nullable();
            $table->text('positioning')->nullable();
            $table->text('methodology')->nullable();
            $table->text('security_quality')->nullable();
            $table->string('contact_setting', 32)->default('procurement_email'); // procurement_email | general_email
            $table->string('status', 24)->default('draft')->index();
            $table->string('review_reason', 1000)->nullable();
            $table->timestamp('flagged_at')->nullable();
            $table->foreignId('procurement_document_id')->nullable()->constrained()->nullOnDelete();
            $table->string('library_visibility', 16)->default('public');
            $table->boolean('is_fixture')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        foreach (['service' => 'services', 'industry' => 'industries', 'project' => 'projects', 'supplier_credential' => 'supplier_credentials'] as $single => $tableName) {
            Schema::create("capability_statement_{$single}", function (Blueprint $table) use ($single, $tableName) {
                $table->foreignId('capability_statement_id')->constrained()->cascadeOnDelete();
                $table->foreignId("{$single}_id")->constrained($tableName)->cascadeOnDelete();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->primary(['capability_statement_id', "{$single}_id"]);
            });
        }

        Schema::create('capability_statement_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('capability_statement_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('version_label', 24);
            $table->jsonb('source_snapshot');
            $table->char('snapshot_sha256', 64);
            $table->foreignId('procurement_document_version_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['capability_statement_id', 'version_number']);
        });

        // ── Opportunities (internal) ───────────────────────────────────────────────────
        Schema::create('procurement_opportunities', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 16)->unique();
            $table->string('title', 200);
            $table->string('procuring_organisation', 200);
            $table->char('country', 2)->nullable();
            $table->string('jurisdiction', 120)->nullable();
            $table->string('portal', 160)->nullable();
            $table->string('official_url', 2048)->nullable();
            $table->string('tender_reference', 120)->nullable();
            $table->string('procedure_type', 120)->nullable();
            $table->text('description')->nullable();
            $table->decimal('estimated_value', 15, 2)->nullable();
            $table->char('currency', 3)->nullable();
            $table->date('publication_date')->nullable();
            $table->timestampTz('clarification_deadline')->nullable();
            $table->timestampTz('submission_deadline')->nullable()->index();
            $table->string('deadline_timezone', 64)->default('Europe/London');
            $table->date('expected_award_date')->nullable();
            $table->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('priority', 16)->default('medium');
            $table->string('status', 24)->default('identified')->index();
            $table->string('decision', 16)->nullable(); // go | no_go
            $table->foreignId('decision_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decision_at')->nullable();
            $table->text('decision_rationale')->nullable();
            $table->text('supplier_requirements')->nullable();
            $table->text('internal_notes')->nullable();
            $table->foreignId('enquiry_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_fixture')->default(false);
            $table->timestamps();
        });

        foreach (['service' => 'services', 'industry' => 'industries'] as $single => $tableName) {
            Schema::create("procurement_opportunity_{$single}", function (Blueprint $table) use ($single, $tableName) {
                $table->foreignId('procurement_opportunity_id')->constrained()->cascadeOnDelete();
                $table->foreignId("{$single}_id")->constrained($tableName)->cascadeOnDelete();
                $table->primary(['procurement_opportunity_id', "{$single}_id"]);
            });
        }

        Schema::create('procurement_opportunity_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procurement_opportunity_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('note')->nullable();
            $table->string('evidence', 1000)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('procurement_qualification_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procurement_opportunity_id')->constrained()->cascadeOnDelete();
            $table->string('area', 40);
            $table->string('question', 300)->nullable();
            $table->boolean('is_mandatory')->default(false);
            $table->string('outcome', 16)->default('unknown'); // met | not_met | unknown | not_applicable
            $table->string('evidence', 1000)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('assessed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assessed_at')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('procurement_opportunity_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procurement_opportunity_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->boolean('is_mandatory')->default(true);
            $table->string('category', 24);
            $table->string('source_document', 200)->nullable();
            $table->string('source_reference', 120)->nullable();
            $table->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 24)->default('not_started');
            $table->string('evidence', 1000)->nullable();
            $table->foreignId('procurement_document_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampTz('due_at')->nullable();
            $table->text('internal_notes')->nullable();
            $table->timestamps();
        });

        // ── Deadlines and reminders ────────────────────────────────────────────────────
        Schema::create('procurement_deadlines', function (Blueprint $table) {
            $table->id();
            $table->morphs('deadlineable');
            $table->string('kind', 32);
            $table->string('title', 255);
            $table->timestampTz('due_at')->index();
            $table->string('timezone', 64)->default('Europe/London');
            $table->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('reminder_offsets')->nullable();
            $table->boolean('is_managed')->default(true); // synced from its source record
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->unique(['deadlineable_type', 'deadlineable_id', 'kind']);
        });

        Schema::create('procurement_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procurement_deadline_id')->constrained()->cascadeOnDelete();
            $table->string('offset_key', 8);
            $table->timestampTz('deadline_due_at'); // the due date this reminder was for
            $table->string('outcome', 16); // sent | skipped
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['procurement_deadline_id', 'offset_key', 'deadline_due_at'], 'procurement_reminders_once');
        });

        // Idempotency ledger for procurement emails: one row per logical message, written in the
        // same step as the send, so a retried job never sends twice. No addresses are stored.
        Schema::create('procurement_mail_log', function (Blueprint $table) {
            $table->id();
            $table->string('idempotency_key', 191)->unique();
            $table->string('message', 60);
            $table->timestamp('sent_at')->useCurrent();
        });

        // ── Procurement enquiries (an extension of the existing enquiries module) ─────────
        Schema::create('enquiry_procurement_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enquiry_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('organisation_type', 40);
            $table->string('job_title', 120)->nullable();
            $table->string('requirement_type', 40);
            $table->jsonb('service_slugs')->nullable();
            $table->string('opportunity_title', 200)->nullable();
            $table->string('tender_reference', 120)->nullable();
            $table->decimal('estimated_value', 15, 2)->nullable();
            $table->char('currency', 3)->nullable();
            $table->date('submission_deadline')->nullable();
            $table->string('procurement_stage', 40)->nullable();
            $table->string('engagement_model', 40)->nullable();
        });
    }

    public function down(): void
    {
        foreach ([
            'enquiry_procurement_details', 'procurement_mail_log', 'procurement_reminders', 'procurement_deadlines',
            'procurement_opportunity_requirements', 'procurement_qualification_checks', 'procurement_opportunity_status_history',
            'procurement_opportunity_industry', 'procurement_opportunity_service', 'procurement_opportunities',
            'capability_statement_versions', 'capability_statement_supplier_credential', 'capability_statement_project',
            'capability_statement_industry', 'capability_statement_service', 'capability_statements', 'capability_statement_templates',
            'compliance_topics', 'procurement_readiness_requirements', 'insurance_policies', 'supplier_credentials', 'supplier_registrations',
            'procurement_document_downloads', 'procurement_access_grants', 'procurement_document_requests',
            'procurement_document_approvals', 'procurement_document_versions', 'procurement_documents',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
