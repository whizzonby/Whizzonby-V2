<?php

namespace App\Filament\Pages\Administration;

use App\Modules\Identity\Approvals\ApprovalDomain;
use App\Modules\Identity\Approvals\ApprovalPolicy;
use App\Modules\Identity\Permission;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Administration → Approval Policies (Sprint 5 §3.6). Turn four-eyes approval and separate
 * publication on per domain. Off by default because a one-person team can't separate duties;
 * while off, self-approval is recorded and shown openly. Changes are audited.
 */
class ApprovalPolicies extends Page
{
    protected string $view = 'filament.pages.administration.approval-policies';

    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 80;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?string $navigationLabel = 'Approval Policies';

    protected static ?string $slug = 'approval-policies';

    /** @var array<string, array{four_eyes:bool, separate_publisher:bool}> */
    public array $policies = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(Permission::ApprovalPoliciesManage->value);
    }

    public function mount(): void
    {
        $service = app(\App\Modules\Identity\Approvals\ApprovalPolicies::class);
        foreach (ApprovalDomain::cases() as $d) {
            $p = $service->for($d);
            $this->policies[$d->value] = ['four_eyes' => $p->four_eyes, 'separate_publisher' => $p->separate_publisher];
        }
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        foreach (ApprovalDomain::cases() as $d) {
            $row = $this->policies[$d->value] ?? ['four_eyes' => false, 'separate_publisher' => false];
            $p = ApprovalPolicy::query()->where('domain', $d->value)->first() ?? new ApprovalPolicy;
            $p->domain = $d;
            $p->four_eyes = (bool) $row['four_eyes'];
            $p->separate_publisher = (bool) $row['separate_publisher'];
            $p->forceFill(['updated_by' => auth()->id()])->save();
        }
        Notification::make()->title('Approval policies saved')->success()->send();
    }

    /** @return array<string,mixed> */
    protected function getViewData(): array
    {
        return ['domains' => ApprovalDomain::cases()];
    }
}
