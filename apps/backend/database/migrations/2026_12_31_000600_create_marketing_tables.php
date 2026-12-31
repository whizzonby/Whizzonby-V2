<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 6: marketing (§19–§37).
 *
 * Personal data is kept to what each feature needs. Subscribers are not CRM contacts (an
 * enquirer is never subscribed automatically); consent is synchronised with CRM contacts by
 * email, and opt-outs use the shared hashed suppression list (crm_suppressions), so they survive
 * erasure (ADR-049). Analytics events carry no personal data, no IP address and no visitor id
 * (ADR-050). Attribution is stored on the enquiry and copied to the lead and opportunity.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketing_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('slug', 120)->unique(); // matched against utm_campaign
            $table->text('objective')->nullable();
            $table->string('audience', 300)->nullable();
            $table->string('channel', 24); // organic, email, social, paid, partnership, event, procurement, referral, other
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->decimal('budget', 15, 2)->nullable();
            $table->char('budget_currency', 3)->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 16)->default('draft')->index();
            $table->json('tracking')->nullable(); // allowed utm values
            $table->text('notes')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->boolean('is_fixture')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('marketing_campaign_service', function (Blueprint $table) {
            $table->foreignId('marketing_campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->primary(['marketing_campaign_id', 'service_id']);
        });

        Schema::create('marketing_campaign_industry', function (Blueprint $table) {
            $table->foreignId('marketing_campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('industry_id')->constrained()->cascadeOnDelete();
            $table->primary(['marketing_campaign_id', 'industry_id']);
        });

        Schema::create('landing_pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->foreignId('marketing_campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 200);
            $table->string('audience_label', 160)->nullable();
            $table->json('content'); // hero, problem, capabilities, approach, experience, faqs, cta (validated)
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('industry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('hero_media_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->boolean('indexable')->default(false);
            $table->string('status', 16)->default('draft')->index();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->boolean('is_fixture')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('newsletter_subscribers', function (Blueprint $table) {
            $table->id();
            $table->string('email', 254)->unique();
            $table->string('first_name', 80)->nullable();
            $table->json('topics')->nullable(); // topic slugs
            $table->string('status', 16)->default('pending')->index();
            $table->string('source', 40); // newsletter_page, article, campaign:{slug}, footer, import:{reference}
            $table->foreignId('marketing_campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('consent_at')->nullable();
            $table->string('consent_text_version', 40)->nullable();
            $table->string('privacy_notice_version', 40)->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->char('confirm_token_hash', 64)->nullable()->unique();
            $table->timestamp('confirm_expires_at')->nullable();
            $table->timestamp('confirmation_sent_at')->nullable();
            $table->char('manage_token_hash', 64)->nullable()->unique();
            // The same token encrypted with the app key, so each marketing email can carry its unsubscribe link.
            $table->text('manage_token')->nullable();
            $table->boolean('is_fixture')->default(false);
            $table->timestamps();
        });

        Schema::create('subscription_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('newsletter_subscriber_id')->constrained()->cascadeOnDelete();
            $table->string('action', 32); // subscribed, confirmation_sent, confirmed, preferences_updated, unsubscribed, suppressed, bounced, complained, erased
            $table->string('detail', 300)->nullable();
            $table->string('actor', 16)->default('subscriber'); // subscriber | staff | system | provider
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index(['newsletter_subscriber_id', 'created_at']);
        });

        Schema::create('audience_segments', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->text('description')->nullable();
            $table->json('rules'); // topics (any), sources, campaign_ids; never sensitive characteristics
            $table->boolean('is_fixture')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('email_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('kind', 32); // newsletter, announcement, insights_digest, event, service_announcement, marketing
            $table->string('template', 40);
            $table->string('subject', 150);
            $table->string('preview_text', 200)->nullable();
            $table->string('sender_name', 80);
            $table->string('reply_to', 254)->nullable();
            $table->foreignId('audience_segment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('marketing_campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->json('content'); // intro, sections, article ids, cta (validated)
            $table->string('status', 16)->default('draft')->index();
            $table->json('audience_snapshot')->nullable(); // rules + eligible count frozen at approval
            $table->timestamp('scheduled_for')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sending_started_at')->nullable();
            $table->timestamp('sending_finished_at')->nullable();
            $table->boolean('is_fixture')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('email_campaign_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('newsletter_subscriber_id')->nullable()->constrained()->nullOnDelete();
            // queued → accepted (by the provider) → delivered | bounced | complained; or skipped | failed
            $table->string('status', 16)->default('queued')->index();
            $table->string('skip_reason', 120)->nullable();
            $table->string('provider_message_id', 200)->nullable()->unique();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('bounced_at')->nullable();
            $table->timestamp('complained_at')->nullable();
            $table->timestamps();
            $table->unique(['email_campaign_id', 'newsletter_subscriber_id']);
        });

        Schema::create('email_delivery_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 16)->default('ses');
            $table->string('provider_event_id', 200)->unique(); // SNS MessageId: replay protection
            $table->string('event_type', 24); // delivery, bounce, complaint, reject, other
            $table->string('provider_message_id', 200)->nullable()->index();
            $table->string('bounce_type', 32)->nullable();
            $table->foreignId('email_campaign_recipient_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('occurred_at')->nullable();
            $table->boolean('is_fixture')->default(false);
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('analytics_events', function (Blueprint $table) {
            $table->id();
            $table->string('event', 40)->index();
            $table->string('path', 300)->nullable();
            $table->string('referrer_host', 120)->nullable();
            $table->string('utm_source', 100)->nullable();
            $table->string('utm_medium', 100)->nullable();
            $table->string('utm_campaign', 100)->nullable();
            $table->string('utm_content', 100)->nullable();
            $table->string('utm_term', 100)->nullable();
            $table->foreignId('marketing_campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject_slug', 160)->nullable(); // service/article/etc. slug when relevant
            $table->string('dedupe_key', 120)->nullable()->unique(); // server-confirmed conversions only
            $table->boolean('is_fixture')->default(false)->index();
            $table->timestamp('created_at')->index();
        });

        Schema::create('analytics_daily', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->string('event', 40);
            $table->string('path', 300)->default('');
            $table->string('source', 100)->default('');
            $table->string('medium', 100)->default('');
            $table->string('campaign', 100)->default('');
            $table->unsignedInteger('count');
            $table->boolean('is_fixture')->default(false);
            $table->unique(['day', 'event', 'path', 'source', 'medium', 'campaign', 'is_fixture'], 'analytics_daily_unique');
        });

        // Attribution on the enquiry (the only place it is captured), carried into the CRM.
        Schema::table('enquiries', function (Blueprint $table) {
            $table->foreignId('marketing_campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('landing_page_id')->nullable()->constrained()->nullOnDelete();
            $table->json('attribution')->nullable(); // {first_touch:{source,medium,campaign,content,term,landing_path}, last_touch:{...}}
            $table->string('channel', 24)->nullable(); // derived, or "unknown"
        });
        foreach (['leads', 'commercial_opportunities'] as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->foreignId('marketing_campaign_id')->nullable()->constrained()->nullOnDelete();
                $table->string('channel', 24)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['leads', 'commercial_opportunities'] as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->dropConstrainedForeignId('marketing_campaign_id');
                $table->dropColumn('channel');
            });
        }
        Schema::table('enquiries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('marketing_campaign_id');
            $table->dropConstrainedForeignId('landing_page_id');
            $table->dropColumn(['attribution', 'channel']);
        });
        foreach (['analytics_daily', 'analytics_events', 'email_delivery_events', 'email_campaign_recipients', 'email_campaigns', 'audience_segments',
            'subscription_events', 'newsletter_subscribers', 'landing_pages', 'marketing_campaign_industry', 'marketing_campaign_service', 'marketing_campaigns'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
