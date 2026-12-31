<?php

use App\Modules\BusinessDevelopment\TaskService;
use App\Modules\Identity\Role;
use Database\Seeders\ContentSeeder;
use Filament\Facades\Filament;

/*
| Sprint 5 §33: global admin search covers CRM and commercial records and respects permissions
| and record-level access (own tasks only without crm.tasks.view_all).
*/

beforeEach(function () {
    $this->seed(ContentSeeder::class);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

function searchTitles(string $term): array
{
    $results = Filament::getGlobalSearchProvider()->getResults($term);
    $titles = [];
    foreach ($results?->getCategories() ?? [] as $category => $items) {
        foreach ($items as $item) {
            $titles[] = strip_tags((string) $item->title);
        }
    }

    return $titles;
}

it('finds organisations, opportunities and tasks for a Super Administrator', function () {
    $this->actingAs($u = adminWithMfa());
    crmOrganisation(['name' => '[TEST] Zebrafinch Council']);
    crmOpportunity(['title' => '[TEST] Zebrafinch portal'], $u);
    app(TaskService::class)->create($u, ['title' => '[TEST] Zebrafinch follow-up', 'assigned_to' => $u->id, 'due_at' => now()->addDay(), 'due_timezone' => 'Europe/London']);
    $titles = implode(' | ', searchTitles('Zebrafinch'));
    expect($titles)->toContain('Zebrafinch Council')->toContain('Zebrafinch portal')->toContain('Zebrafinch follow-up');
});

it('returns no CRM records to a Content Manager', function () {
    crmOrganisation(['name' => '[TEST] Kestrelwood Trust']);
    $this->actingAs(adminWithMfa(Role::ContentManager));
    expect(implode(' ', searchTitles('Kestrelwood')))->not->toContain('Kestrelwood');
});

it('hides other people\'s tasks from staff who may only see their own', function () {
    $owner = adminWithMfa(Role::BusinessDevelopmentManager);
    app(TaskService::class)->create($owner, ['title' => '[TEST] Ospreyfield call', 'assigned_to' => $owner->id, 'due_at' => now()->addDay(), 'due_timezone' => 'Europe/London']);
    $viewer = adminWithMfa(Role::Viewer);
    $viewer->givePermissionTo('crm.activities.view');
    $this->actingAs($viewer->refresh());
    app(TaskService::class)->create($owner, ['title' => '[TEST] Ospreyfield own', 'assigned_to' => $viewer->id, 'due_at' => now()->addDay(), 'due_timezone' => 'Europe/London']);
    expect(implode(' ', searchTitles('Ospreyfield')))->toContain('Ospreyfield own');
    expect(implode(' ', searchTitles('Ospreyfield')))->not->toContain('Ospreyfield call');
});
