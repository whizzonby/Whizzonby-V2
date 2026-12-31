<?php

namespace App\Filament\Crm;

use App\Filament\Procurement\ProcurementUi;
use App\Modules\BusinessDevelopment\Models\Contact;
use App\Modules\BusinessDevelopment\Models\Organisation;
use App\Modules\Commercial\Money;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

/**
 * Shared building blocks for the Sprint 5 admin screens: navigation groups, user, organisation
 * and contact pickers, and money columns that only users with commercial.financials.view see
 * (spec §35 "financial field permissions").
 */
final class CrmUi
{
    public const BD = 'Business Development';

    public const COMMERCIAL = 'Commercial Management';

    public const PARTNERSHIPS = 'Partnerships';

    public const REPORTS = 'Reports';

    public static function user(): User
    {
        return ProcurementUi::user();
    }

    public static function can(Permission $permission): bool
    {
        return ProcurementUi::can($permission);
    }

    public static function canSeeMoney(): bool
    {
        return self::can(Permission::CommercialFinancialsView);
    }

    /** Runs a workflow step and reports the outcome (validation messages shown in full). */
    public static function run(callable $callback, string $done, ?Component $livewire = null): bool
    {
        return ProcurementUi::run($callback, $done, $livewire);
    }

    /** Active users who hold the given permission (assignment pickers never list others). */
    public static function userSelect(string $name, string $label, Permission $permission): Select
    {
        return Select::make($name)->label($label)->native(false)->searchable()->nullable()
            ->options(fn () => User::query()->active()->orderBy('name')->get()->filter(fn (User $u) => $u->canDo($permission))->pluck('name', 'id'));
    }

    public static function organisationSelect(string $name = 'organisation_id', string $label = 'Organisation'): Select
    {
        return Select::make($name)->label($label)->native(false)->searchable()->nullable()->live()
            ->getSearchResultsUsing(fn (string $search) => Organisation::query()->active()
                ->whereRaw('lower(name) like ?', ['%'.mb_strtolower($search).'%'])->orderBy('name')->limit(25)->pluck('name', 'id'))
            ->getOptionLabelUsing(fn ($value) => Organisation::query()->find($value)?->name)
            ->options(fn () => Organisation::query()->active()->orderBy('name')->limit(25)->pluck('name', 'id'));
    }

    /** Contacts, narrowed to the chosen organisation when one is selected. Erased contacts never appear. */
    public static function contactSelect(string $name = 'contact_id', string $organisationField = 'organisation_id'): Select
    {
        return Select::make($name)->label('Contact')->native(false)->searchable()->nullable()
            ->options(function (Get $get) use ($organisationField) {
                return Contact::query()->active()->when($get($organisationField), fn ($q, $org) => $q->where('organisation_id', $org))
                    ->orderBy('first_name')->limit(50)->get()->mapWithKeys(fn (Contact $c) => [$c->id => $c->full_name.($c->job_title ? " ({$c->job_title})" : '')]);
            })
            ->getOptionLabelUsing(fn ($value) => Contact::query()->find($value)?->full_name);
    }

    /** A money column: hidden from users without commercial.financials.view; never mixes currencies. */
    public static function moneyColumn(string $field, string $label, string $currencyField = 'currency'): TextColumn
    {
        return TextColumn::make($field)->label($label)->alignEnd()
            ->visible(fn () => self::canSeeMoney())
            ->formatStateUsing(fn ($state, Model $record) => Money::format($state === null ? null : (string) $state, $record->getAttribute($currencyField)))
            ->placeholder('Not recorded');
    }

    /** @return array<string,string> */
    public static function currencies(): array
    {
        return Money::options();
    }
}
