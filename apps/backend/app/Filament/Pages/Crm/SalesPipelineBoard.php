<?php

namespace App\Filament\Pages\Crm;

use App\Filament\Crm\CrmUi;
use App\Filament\Resources\Crm\Opportunities\OpportunityResource;
use App\Modules\BusinessDevelopment\Enums\PipelineStage;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\BusinessDevelopment\PipelineWorkflow;
use App\Modules\Commercial\Money;
use App\Modules\Content\Models\Service;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Business Development → Pipeline board (spec §14). A Kanban view of open opportunities.
 * Accessible without drag and drop: every card has a "Move to" control and button, operable by
 * keyboard and announced to screen readers. Closing (won/lost/withdrawn) needs a reason or
 * evidence, so it happens on the opportunity page.
 */
class SalesPipelineBoard extends Page
{
    protected string $view = 'filament.pages.crm.sales-pipeline-board';

    protected static string|\UnitEnum|null $navigationGroup = CrmUi::BD;

    protected static ?int $navigationSort = 51;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedViewColumns;

    protected static ?string $navigationLabel = 'Pipeline board';

    protected static ?string $title = 'Sales pipeline';

    protected static ?string $slug = 'business-development/pipeline-board';

    public ?string $assignedTo = null;

    public ?string $serviceId = null;

    /** @var array<int,string> card id => chosen target stage */
    public array $targets = [];

    public ?string $announcement = null;

    public static function canAccess(): bool
    {
        return CrmUi::can(Permission::CrmOpportunitiesView);
    }

    public function move(int $id): void
    {
        $stage = PipelineStage::tryFrom((string) ($this->targets[$id] ?? ''));
        $opportunity = CommercialOpportunity::query()->find($id);
        if ($stage === null || $opportunity === null || $stage->isClosed()) {
            return;
        }
        if (CrmUi::run(fn () => app(PipelineWorkflow::class)->move($opportunity, CrmUi::user(), $stage), "{$opportunity->reference} moved to {$stage->label()}")) {
            $this->announcement = "{$opportunity->reference} moved to {$stage->label()}.";
            unset($this->targets[$id]);
        }
    }

    /** Cards shown per stage; the rest are reached through the filtered list (Sprint 5 §41). */
    public const CARDS_PER_STAGE = 25;

    /** @return array<string,mixed> */
    protected function getViewData(): array
    {
        $base = fn () => CommercialOpportunity::query()->open()
            ->when($this->assignedTo, fn ($q, $v) => $q->where('assigned_to', $v))
            ->when($this->serviceId, fn ($q, $v) => $q->whereHas('services', fn ($s) => $s->where('services.id', $v)));
        $counts = $base()->toBase()->selectRaw('stage, count(*) as c')->groupBy('stage')->pluck('c', 'stage');
        // Summed in PostgreSQL numeric (exact), per stage and currency; never across currencies.
        $sums = $base()->toBase()->whereNotNull('estimated_value')->selectRaw('stage, currency, sum(estimated_value) as total')
            ->groupBy('stage', 'currency')->get()->groupBy('stage');

        return [
            'columns' => collect(PipelineStage::open())->map(fn (PipelineStage $s) => [
                'stage' => $s,
                'count' => (int) ($counts[$s->value] ?? 0),
                'cards' => (int) ($counts[$s->value] ?? 0) === 0 ? collect() : $base()->where('stage', $s)->with(['organisation', 'assignee'])
                    ->orderByRaw('expected_close_on is null')->orderBy('expected_close_on')->limit(self::CARDS_PER_STAGE)->get(),
                'totals' => Money::totalsByCurrency(($sums[$s->value] ?? collect())->map(fn ($r) => [(string) $r->total, $r->currency])),
                'listUrl' => OpportunityResource::getUrl('index', ['filters' => ['stage' => ['values' => [$s->value]]]]),
            ]),
            'stages' => PipelineStage::open(),
            'canMove' => CrmUi::can(Permission::CrmOpportunitiesManage),
            'canSeeMoney' => CrmUi::canSeeMoney(),
            'users' => User::query()->active()->orderBy('name')->get()->filter(fn (User $u) => $u->canDo(Permission::CrmOpportunitiesView))->pluck('name', 'id'),
            'services' => Service::query()->published()->orderBy('display_order')->pluck('title', 'id'),
            'viewUrl' => fn (CommercialOpportunity $o) => OpportunityResource::getUrl('view', ['record' => $o]),
            'money' => fn ($v, $c) => Money::format($v === null ? null : (string) $v, $c),
        ];
    }
}
