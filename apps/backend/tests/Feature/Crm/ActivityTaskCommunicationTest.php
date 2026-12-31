<?php

use App\Modules\BusinessDevelopment\CommunicationService;
use App\Modules\BusinessDevelopment\CrmNotifications;
use App\Modules\BusinessDevelopment\CrmPrivacy;
use App\Modules\BusinessDevelopment\Enums\CommunicationStatus;
use App\Modules\BusinessDevelopment\Models\Activity;
use App\Modules\BusinessDevelopment\Models\CommunicationTemplate;
use App\Modules\BusinessDevelopment\TaskService;
use App\Modules\Enquiries\EnquiryService;
use App\Modules\Identity\Role;
use App\Modules\Notifications\Mail\InternalNotificationMail;
use App\Modules\Notifications\NotificationCentre;
use App\Modules\Notifications\NotificationPreference;
use App\Modules\Notifications\NotificationType;
use App\Modules\Procurement\ReminderEngine;
use Database\Seeders\CrmSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/*
| Sprint 5 §17–§20, §34: activities, tasks and reminders, communications, templates, notifications.
*/

beforeEach(function () {
    $this->actingAs(admin());
    Mail::fake();
});

describe('activities', function () {
    it('hides confidential activities from users without the confidential permission, except their author', function () {
        $author = admin(Role::BusinessDevelopmentManager);
        $this->actingAs($author);
        $secret = Activity::query()->create(['subject' => 'Pricing strategy', 'type' => 'internal_note', 'occurred_at' => now(), 'is_confidential' => true]);
        $open = Activity::query()->create(['subject' => 'Intro call', 'type' => 'call', 'occurred_at' => now()]);

        $colleague = admin(Role::ProcurementManager);
        expect(Activity::query()->visibleTo($colleague)->pluck('id')->all())->toBe([$open->id])
            ->and(Activity::query()->visibleTo($author)->count())->toBe(2)
            ->and(Activity::query()->visibleTo(admin())->count())->toBe(2)
            ->and($secret->isVisibleTo($colleague))->toBeFalse();
    });
});

describe('tasks and reminders', function () {
    it('reminds the assignee once per window through the notification centre, and never for completed tasks', function () {
        $assignee = admin(Role::BusinessDevelopmentManager);
        $task = app(TaskService::class)->create(admin(), ['title' => 'Send revised scope', 'assigned_to' => $assignee->id,
            'due_at' => now()->addMinutes(50)->format('Y-m-d H:i:s'), 'due_timezone' => 'Europe/London']);
        // One "task assigned" notification.
        expect($assignee->notifications()->count())->toBe(1);

        $first = app(ReminderEngine::class)->run();
        $second = app(ReminderEngine::class)->run();
        expect($first['sent'])->toBe(1)->and($second['sent'])->toBe(0)
            ->and($assignee->notifications()->count())->toBe(2)
            ->and($assignee->notifications()->get()->pluck('data.notification_type')->sort()->values()->all())->toBe(['task_assigned', 'task_due']);

        $done = app(TaskService::class)->create(admin(), ['title' => 'Already done', 'assigned_to' => $assignee->id, 'due_at' => now()->addMinutes(30)->format('Y-m-d H:i:s')]);
        app(TaskService::class)->complete($done, $assignee, 'Done early');
        app(ReminderEngine::class)->run();
        expect($assignee->notifications()->count())->toBe(3); // only the assignment notice for the second task
    });

    it('notifies overdue tasks once per due date, however often it runs', function () {
        $assignee = admin(Role::BusinessDevelopmentManager);
        $task = app(TaskService::class)->create(admin(), ['title' => 'Follow up', 'assigned_to' => $assignee->id, 'due_at' => now()->subHour()->format('Y-m-d H:i:s')]);
        expect($task->isOverdue())->toBeTrue();
        expect(app(CrmNotifications::class)->overdueTasks())->toBe(1)
            ->and(app(CrmNotifications::class)->overdueTasks())->toBe(0);
    });

    it('lets assignees update their own tasks but not other people\'s', function () {
        $owner = admin(Role::ProcurementManager);
        $task = app(TaskService::class)->create(admin(), ['title' => 'Mine', 'assigned_to' => $owner->id, 'due_at' => now()->addDay()->format('Y-m-d H:i:s')]);
        app(TaskService::class)->start($task, $owner);
        expect(fn () => app(TaskService::class)->complete($task, admin(Role::Viewer), 'x'))->toThrow(AuthorizationException::class);
    });
});

describe('notification centre', function () {
    it('deduplicates, respects preferences and skips inactive users', function () {
        $u = admin(Role::BusinessDevelopmentManager);
        $inactive = admin(Role::BusinessDevelopmentManager);
        $inactive->forceFill(['is_active' => false])->saveQuietly();
        $centre = app(NotificationCentre::class);

        expect($centre->send([$u, $inactive], NotificationType::LeadAssigned, 'Lead', null, null, 'lead:1'))->toBe(1)
            ->and($centre->send([$u], NotificationType::LeadAssigned, 'Lead', null, null, 'lead:1'))->toBe(0)
            ->and($inactive->notifications()->count())->toBe(0);

        NotificationPreference::query()->create(['user_id' => $u->id, 'type' => 'proposal_review', 'in_app' => false, 'email' => true]);
        $centre->send([$u], NotificationType::ProposalReview, 'Review', null, null, 'p:1');
        expect($u->unreadNotifications()->count())->toBe(1); // the review notice is stored read, not shown as unread
        Mail::assertQueued(InternalNotificationMail::class, 1);
    });

    it('notifies enquiry handlers when a genuine enquiry arrives', function () {
        $handler = admin(Role::BusinessDevelopmentManager);
        admin(Role::ContentManager);
        app(EnquiryService::class)->submit(['full_name' => 'Grace Hopper', 'email' => 'grace@example.test', 'country' => 'GB', 'category' => 'general',
            'description' => 'We would like to discuss a new platform for our team.', 'privacy_acknowledged' => true], 'iphash');
        expect($handler->notifications()->count())->toBe(1)
            ->and(DB::table('notifications')->count())->toBe(2); // the handler and the signed-in administrator; never the content manager
    });

    it('prunes old read notifications', function () {
        $u = admin();
        app(NotificationCentre::class)->send([$u], NotificationType::TaskDue, 'Old', null, null, 'old:1');
        DB::table('notifications')->update(['read_at' => now()->subDays(200)]);
        expect(app(NotificationCentre::class)->prune())->toBe(1);
    });
});

describe('communications', function () {
    beforeEach(fn () => $this->seed(CrmSeeder::class));

    it('drafts from a template with verified company values only, and blocks sending while values are missing', function () {
        $contact = crmContact(['first_name' => 'Kwame']);
        $template = CommunicationTemplate::query()->where('key', 'introduction')->firstOrFail();
        $draft = app(CommunicationService::class)->draftFromTemplate(admin(), $template, $contact);
        expect($draft->status)->toBe(CommunicationStatus::Draft)->and($draft->body)->toContain('Dear Kwame')
            ->and($draft->body)->toContain('[missing: company.website]');
        expect(app(CommunicationService::class)->sendBlockers($draft))->toContain('Fill in the missing values marked [missing: …].');

        verifiedCompanyFacts();
        $draft2 = app(CommunicationService::class)->draftFromTemplate(admin(), $template, $contact);
        expect($draft2->body)->toContain('https://example.test')->and(app(CommunicationService::class)->sendBlockers($draft2))->toBe([]);
    });

    it('never reports a logged email as sent', function () {
        verifiedCompanyFacts();
        config(['mail.default' => 'log']);
        $contact = crmContact();
        $draft = app(CommunicationService::class)->draftFromTemplate(admin(), CommunicationTemplate::query()->where('key', 'proposal_follow_up')->firstOrFail(), $contact);
        $draft->update(['body' => str_replace('[missing: opportunity.title]', 'the portal project', (string) $draft->body),
            'subject' => str_replace('[missing: opportunity.title]', 'the portal project', $draft->subject)]);
        app(CommunicationService::class)->queue($draft->refresh(), admin());

        $draft->refresh();
        expect($draft->status)->toBe(CommunicationStatus::Queued)->and($draft->mail_transport)->toBe('log')->and($draft->reviewed_by)->not->toBeNull();
    });

    it('blocks drafting and sending to contacts who must not be contacted', function () {
        $contact = crmContact();
        app(CrmPrivacy::class)->doNotContact($contact, admin(), 'Asked us to stop');
        expect(fn () => app(CommunicationService::class)->draftFromTemplate(admin(), CommunicationTemplate::query()->firstOrFail(), $contact->refresh()))
            ->toThrow(ValidationException::class);
    });

    it('records manual communications without sending anything', function () {
        $c = app(CommunicationService::class)->record(admin(), ['direction' => 'inbound', 'channel' => 'email', 'subject' => 'Re: scope', 'body' => 'Thanks', 'contact_id' => crmContact()->id]);
        expect($c->status)->toBe(CommunicationStatus::Recorded);
        Mail::assertNothingQueued();
    });

    it('locks queued communications against edits', function () {
        verifiedCompanyFacts();
        $draft = app(CommunicationService::class)->draftFromTemplate(admin(), CommunicationTemplate::query()->where('key', 'enquiry_acknowledgement')->firstOrFail(), crmContact());
        app(CommunicationService::class)->queue($draft, admin());
        expect(fn () => $draft->refresh()->update(['body' => 'changed']))->toThrow(LogicException::class);
    });
});

it('stores task due times as instants and shows them in their own timezone', function () {
    $task = app(TaskService::class)->create(admin(), ['title' => 'Nairobi call', 'due_at' => '2027-03-01 09:00', 'due_timezone' => 'Africa/Nairobi']);
    expect($task->due_at->utc()->format('H:i'))->toBe('06:00')->and($task->dueLabel())->toBe('1 Mar 2027, 09:00 (Africa/Nairobi)');
    Carbon::setTestNow();
});
