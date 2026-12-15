<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Enquiries module (Sprint 2 §20). Data minimisation:
 *  - no raw IP addresses: only a keyed HMAC (`ip_hash`) for abuse prevention, which is
 *    cleared after ENQUIRY_IP_HASH_RETENTION_DAYS by the scheduled enquiries:prune command
 *  - no user agent, no marketing consent (not requested)
 *  - retention: spam is pruned after ENQUIRY_SPAM_RETENTION_DAYS and closed enquiries after
 *    ENQUIRY_RETENTION_DAYS (configurable)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enquiries', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique(); // e.g. WZ-7K3M9Q2T (random, non-sequential)
            $table->string('full_name', 120);
            $table->string('organisation', 160)->nullable();
            $table->string('email', 254);
            $table->string('phone', 40)->nullable();
            $table->char('country', 2); // ISO 3166-1 alpha-2
            $table->string('category', 40);
            $table->string('service_slug', 80)->nullable();
            $table->string('budget', 24)->nullable();
            $table->date('expected_start')->nullable();
            $table->text('description');
            $table->string('status', 20)->default('new');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('privacy_notice_version', 40);
            $table->string('source', 40)->default('website_contact');
            $table->string('ip_hash', 64)->nullable();
            $table->char('fingerprint', 64); // duplicate-submission detection
            $table->string('spam_reason', 60)->nullable();
            $table->timestamp('internal_notified_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('category');
            $table->index('assigned_to');
            $table->index(['fingerprint', 'created_at']);
            $table->index('email');
        });

        Schema::create('enquiry_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enquiry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['enquiry_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enquiry_notes');
        Schema::dropIfExists('enquiries');
    }
};
