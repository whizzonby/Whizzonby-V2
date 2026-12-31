<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 5 platform tables:
 * - approval_policies: configurable four-eyes and separate-publisher rules per domain (§3.6).
 * - capability_statements.submitted_by: the submitter is one of the statement's authors.
 * - notifications: Laravel's database notifications, used by the admin notification centre (§34).
 * - notification_preferences: per-user opt-outs by notification type and channel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_policies', function (Blueprint $table) {
            $table->id();
            $table->string('domain', 40)->unique();
            $table->boolean('four_eyes')->default(false);
            $table->boolean('separate_publisher')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('capability_statements', function (Blueprint $table) {
            $table->foreignId('submitted_by')->nullable()->after('updated_by')->constrained('users')->nullOnDelete();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->json('data');
            // Deduplication key (e.g. "task.overdue:42:2027-01-05"), so the same event never
            // notifies the same person twice.
            $table->string('dedupe_key', 191)->nullable();
            $table->timestamp('read_at')->nullable()->index();
            $table->timestamps();
            $table->unique(['notifiable_type', 'notifiable_id', 'dedupe_key'], 'notifications_dedupe');
        });

        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 60);
            $table->boolean('in_app')->default(true);
            $table->boolean('email')->default(false);
            $table->timestamps();
            $table->unique(['user_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('notifications');
        Schema::table('capability_statements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('submitted_by');
        });
        Schema::dropIfExists('approval_policies');
    }
};
