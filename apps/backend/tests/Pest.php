<?php

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Role;
use App\Modules\Portfolio\Models\PortfolioRecord;
use App\Modules\Portfolio\Models\Project;
use App\Modules\Portfolio\Models\Technology;
use App\Modules\Portfolio\PublicationWorkflow;
use App\Modules\Portfolio\TechnologyCategory;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/*
| Feature tests run against PostgreSQL (database `whizzonby_test`) in a transaction per test.
| Structural seed data (roles, permissions, menus) is loaded for every feature test.
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        $this->seed(DatabaseSeeder::class);
    })
    ->in('Feature');

pest()->extend(TestCase::class)->in('Unit');

/** Creates an active administrator with the given built-in role. */
function admin(Role $role = Role::SuperAdministrator, array $attributes = []): User
{
    return User::factory()->withRole($role->value)->create($attributes);
}

/**
 * Sprint 3: a project that satisfies every approval condition (verified evidence, permissions,
 * a technology), still in Draft. Pass $publish to run it through the real workflow.
 *
 * @param  array<string,mixed>  $attributes
 */
function portfolioProject(array $attributes = [], bool $publish = false, ?User $actor = null): Project
{
    $slug = $attributes['slug'] ?? 'project-'.Str::lower(Str::random(8));
    $technology = Technology::query()->firstOrCreate(
        ['slug' => 'laravel'], ['name' => 'Laravel', 'category' => TechnologyCategory::Backend],
    );
    $project = Project::query()->create($attributes + [
        'title' => 'Project '.$slug, 'slug' => $slug,
        'classification' => 'internal_product', 'implementation_status' => 'implemented',
        'summary' => 'An approved summary of '.$slug, 'overview' => '<p>Overview of '.$slug.'</p>',
        'role_summary' => 'Designed and built the platform.',
        'ownership' => 'Owned by Whizzonby.', 'engineering_contribution' => 'All engineering.',
        'deployment_details' => 'Deployed and confirmed.', 'internal_notes' => 'SECRET-INTERNAL-NOTE',
        'permission_publish' => true,
    ]);
    $project->technologies()->sync([$technology->id]);
    $evidence = $project->evidence()->create(['type' => 'repository', 'title' => 'Repo', 'reference' => 'https://git.example.test/private-repo']);
    $evidence->forceFill(['verified_at' => now()])->save();

    if ($publish) {
        $actor ??= admin();
        $workflow = app(PublicationWorkflow::class);
        $workflow->submit($project, $actor);
        $workflow->approve($project, $actor);
        $workflow->publish($project, $actor);
    }

    return $project->refresh();
}

/** Runs a draft record through submit, approve and publish. */
function publishRecord(PortfolioRecord $record, ?User $actor = null): void
{
    $actor ??= admin();
    $workflow = app(PublicationWorkflow::class);
    $workflow->submit($record, $actor);
    $workflow->approve($record, $actor);
    $workflow->publish($record, $actor);
}

/** A user with MFA already set up, so panel tests aren't redirected to MFA setup. */
function adminWithMfa(Role $role = Role::SuperAdministrator): User
{
    $user = admin($role);
    $user->forceFill([
        'app_authentication_secret' => 'JBSWY3DPEHPK3PXP',
        'app_authentication_recovery_codes' => ['test-recovery-code'],
    ])->saveQuietly();

    return $user->refresh();
}
