<?php

use App\Modules\Identity\Role;
use App\Modules\Procurement\Enums\CheckOutcome;
use App\Modules\Procurement\Enums\DeadlineKind;
use App\Modules\Procurement\Enums\OpportunityStatus as S;
use App\Modules\Procurement\Enums\VerificationStatus;
use App\Modules\Procurement\Mail\ProcurementMessage;
use App\Modules\Procurement\Models\Deadline;
use App\Modules\Procurement\Models\InsurancePolicy;
use App\Modules\Procurement\Models\Opportunity;
use App\Modules\Procurement\Models\Reminder;
use App\Modules\Procurement\Models\SupplierCredential;
use App\Modules\Procurement\OpportunityWorkflow;
use App\Modules\Procurement\ReminderEngine;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/*
| Sprint 4 §28–§32: opportunity register, qualification, decisions, deadlines and reminders.
*/

beforeEach(fn () => Mail::fake());

function opportunity(array $attributes = []): Opportunity
{
    return Opportunity::query()->create($attributes + ['title' => '[TEST] Digital service rebuild', 'procuring_organisation' => '[TEST] Example Council']);
}

function opWorkflow(): OpportunityWorkflow
{
    return app(OpportunityWorkflow::class);
}

function toGoNoGo(Opportunity $o, $actor): void
{
    foreach ([S::UnderReview, S::Qualification, S::GoNoGo] as $s) {
        opWorkflow()->move($o, $actor, $s);
    }
}

describe('register and lifecycle', function () {
    it('creates opportunities as Identified with a random reference', function () {
        $o = opportunity();
        expect($o->refresh()->status)->toBe(S::Identified)->and($o->reference)->toMatch('/^OP-[A-Z0-9]{8}$/');
    });

    it('changes status only through the workflow, and records history', function () {
        $o = opportunity();
        $o->status = S::Awarded;
        expect(fn () => $o->save())->toThrow(LogicException::class);

        $actor = admin(Role::ProcurementManager);
        opWorkflow()->move($o->refresh(), $actor, S::UnderReview, 'Looks relevant');
        expect($o->statusHistory()->first()->to_status)->toBe(S::UnderReview)
            ->and($o->statusHistory()->first()->user_id)->toBe($actor->id);
    });

    it('refuses impossible transitions', function () {
        $o = opportunity();
        expect(fn () => opWorkflow()->move($o, admin(), S::Submitted, 'x', 'y'))->toThrow(ValidationException::class)
            ->and(fn () => opWorkflow()->move($o, admin(), S::PreparingResponse))->toThrow(ValidationException::class);
    });

    it('records a submission or award only with the decide permission and evidence', function () {
        $o = opportunity();
        $admin = admin();
        toGoNoGo($o, $admin);
        opWorkflow()->decide($o, $admin, true, 'Strong fit');

        $bd = admin(Role::BusinessDevelopmentManager);
        expect(fn () => opWorkflow()->move($o, $bd, S::Submitted, 'Sent', 'Portal receipt 123'))->toThrow(AuthorizationException::class)
            ->and(fn () => opWorkflow()->move($o, $admin, S::Submitted, 'Sent'))->toThrow(ValidationException::class);
        opWorkflow()->move($o, $admin, S::Submitted, 'Submitted on the portal', 'Portal receipt 123');
        expect($o->refresh()->status)->toBe(S::Submitted);
    });
});

describe('qualification and the go/no-go decision', function () {
    it('never declares eligibility: unresolved mandatory checks need explicit acknowledgement', function () {
        $o = opportunity();
        $actor = admin();
        $o->qualificationChecks()->create(['area' => 'certifications', 'question' => 'Cyber Essentials Plus required', 'is_mandatory' => true, 'outcome' => CheckOutcome::Unknown]);
        $o->qualificationChecks()->create(['area' => 'technical_capability', 'is_mandatory' => true, 'outcome' => CheckOutcome::Met]);
        toGoNoGo($o, $actor);

        expect($o->unresolvedMandatoryChecks())->toHaveCount(1)
            ->and(fn () => opWorkflow()->decide($o, $actor, true, 'Proceed'))->toThrow(ValidationException::class);

        opWorkflow()->decide($o, $actor, true, 'Proceed: certification expected before award', acknowledgeUnresolved: true);
        expect($o->refresh()->status)->toBe(S::PreparingResponse)->and($o->decision)->toBe('go')
            ->and($o->statusHistory()->first()->note)->toContain('Cyber Essentials Plus required');
    });

    it('lets only an authorised decision maker decide', function () {
        $o = opportunity();
        toGoNoGo($o, admin());
        expect(fn () => opWorkflow()->decide($o, admin(Role::BusinessDevelopmentManager), false, 'No'))->toThrow(AuthorizationException::class);
        opWorkflow()->decide($o, admin(Role::ProcurementManager), false, 'Outside our capacity');
        expect($o->refresh()->status)->toBe(S::Withdrawn)->and($o->decision)->toBe('no_go');
    });

    it('records who assessed each check', function () {
        $this->actingAs($u = admin());
        $c = opportunity()->qualificationChecks()->create(['area' => 'insurance', 'outcome' => CheckOutcome::Unknown]);
        $c->update(['outcome' => CheckOutcome::Met]);
        expect($c->refresh()->assessed_by)->toBe($u->id)->and($c->assessed_at)->not->toBeNull();
    });
});

describe('deadlines and timezones', function () {
    it('stores deadlines as UTC instants and shows them in the buyer\'s timezone', function () {
        $due = Carbon::parse('2027-03-15 12:00', 'America/New_York');
        $o = opportunity(['submission_deadline' => $due, 'deadline_timezone' => 'America/New_York']);

        expect($o->refresh()->submission_deadline->utc()->format('Y-m-d H:i'))->toBe('2027-03-15 16:00')
            ->and($o->localDeadline($o->submission_deadline))->toBe('15 Mar 2027, 12:00 (America/New_York)');
        $d = Deadline::query()->where('kind', DeadlineKind::Submission)->firstOrFail();
        expect($d->due_at->utc()->format('H:i'))->toBe('16:00')->and($d->localDueAt())->toBe('15 Mar 2027, 12:00 (America/New_York)');
    });

    it('falls back to UK time for an unknown timezone', function () {
        $o = opportunity(['deadline_timezone' => 'Mars/Olympus']);
        expect($o->refresh()->deadline_timezone)->toBe('Europe/London');
    });

    it('syncs renewal dates from credentials and insurance', function () {
        $this->actingAs(admin());
        $c = SupplierCredential::query()->create(['name' => 'Cert', 'issuer' => 'Issuer', 'credential_type' => 'certification', 'expiry_date' => '2027-06-30']);
        InsurancePolicy::query()->create(['insurance_type' => 'cyber', 'expiry_date' => '2027-07-01']);
        expect(Deadline::query()->pluck('kind')->map->value->sort()->values()->all())->toBe(['credential_renewal', 'insurance_renewal'])
            ->and(Deadline::query()->where('kind', DeadlineKind::CredentialRenewal)->firstOrFail()->localDueAt())->toBe('30 Jun 2027, 09:00 (Europe/London)');

        $c->update(['status' => 'revoked']);
        expect(Deadline::query()->where('kind', DeadlineKind::CredentialRenewal)->firstOrFail()->cancelled_at)->not->toBeNull();
    });
});

describe('reminders', function () {
    it('sends each reminder window once, however often the scheduler runs', function () {
        $user = admin(Role::ProcurementManager);
        opportunity(['submission_deadline' => now()->addDays(10)->setTime(12, 0), 'responsible_user_id' => $user->id]);

        $first = app(ReminderEngine::class)->run();
        $second = app(ReminderEngine::class)->run();
        $this->artisan('procurement:reminders')->assertSuccessful();

        expect($first)->toBe(['sent' => 1, 'skipped' => 1])->and($second)->toBe(['sent' => 0, 'skipped' => 0])
            ->and(Reminder::query()->where('outcome', 'sent')->pluck('offset_key')->all())->toBe(['14d']);
        Mail::assertSent(ProcurementMessage::class, 1);
        Mail::assertSent(ProcurementMessage::class, fn (ProcurementMessage $m) => $m->hasTo($user->email) && str_contains($m->subjectLine, 'Upcoming tender deadline'));
    });

    it('sends the next window when it opens, and new windows when the deadline moves', function () {
        admin(Role::ProcurementManager);
        $o = opportunity(['submission_deadline' => now()->addDays(10)->setTime(12, 0)]);
        app(ReminderEngine::class)->run();

        $this->travel(4)->days();
        expect(app(ReminderEngine::class)->run()['sent'])->toBe(1); // 7d window

        $o->update(['submission_deadline' => now()->addDays(20)->setTime(12, 0)]);
        expect(app(ReminderEngine::class)->run()['sent'])->toBe(1); // a new 30d window for the new date
    });

    it('sends no reminders for closed, archived or cancelled work', function () {
        $actor = admin();
        $o = opportunity(['submission_deadline' => now()->addDays(2)]);
        opWorkflow()->move($o, $actor, S::Withdrawn, 'Not pursuing');
        $o2 = opportunity(['submission_deadline' => now()->addDays(2)]);
        opWorkflow()->move($o2, $actor, S::Archived);

        expect(app(ReminderEngine::class)->run()['sent'])->toBe(0);
        Mail::assertNothingSent();
    });

    it('reminds the procurement team about credential and insurance expiry', function () {
        $this->actingAs(admin());
        $manager = admin(Role::ProcurementManager);
        $c = SupplierCredential::query()->create(['name' => 'Cert', 'issuer' => 'Issuer', 'credential_type' => 'certification', 'expiry_date' => today()->addDays(5)]);
        $c->forceFill(['verification_status' => VerificationStatus::Verified])->save();

        app(ReminderEngine::class)->run();
        Mail::assertSent(ProcurementMessage::class, fn (ProcurementMessage $m) => $m->hasTo($manager->email) && str_contains($m->subjectLine, 'credential expiry'));
    });

    it('parses reminder offsets safely', function () {
        expect(ReminderEngine::minutes('30d'))->toBe(43200)->and(ReminderEngine::minutes('24h'))->toBe(1440)
            ->and(ReminderEngine::minutes('1w'))->toBeNull()->and(ReminderEngine::minutes('-3d'))->toBeNull();
    });
});
