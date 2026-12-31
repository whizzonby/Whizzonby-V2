<?php

namespace App\Filament\Pages\Marketing;

use App\Filament\Marketing\MarketingUi;
use App\Modules\Audit\AuditLogger;
use App\Modules\BusinessDevelopment\Models\Suppression;
use App\Modules\Identity\Permission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Marketing → Suppression records (spec §22–§24). The shared list used by the CRM and the
 * newsletter. Addresses are stored only as keyed hashes, so this screen can't reveal who is
 * suppressed; you can check an address, add one, or (with a reason, audited) lift a marketing
 * suppression when the person asks to receive email again.
 */
class Suppressions extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.marketing.suppressions';

    protected static string|\UnitEnum|null $navigationGroup = MarketingUi::MARKETING;

    protected static ?int $navigationSort = 70;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNoSymbol;

    protected static ?string $navigationLabel = 'Suppression records';

    protected static ?string $slug = 'marketing/suppressions';

    public static function canAccess(): bool
    {
        return MarketingUi::can(Permission::SubscribersView) || MarketingUi::can(Permission::SuppressionsManage);
    }

    public function table(Table $table): Table
    {
        return $table->query(Suppression::query()->latest())
            ->columns([
                TextColumn::make('email_hash')->label('Address (keyed hash)')->limit(16)->fontFamily('mono'),
                TextColumn::make('scope')->badge()->formatStateUsing(fn (string $state) => $state === 'all' ? 'All contact' : 'Marketing')
                    ->color(fn (string $state) => $state === 'all' ? 'danger' : 'warning'),
                TextColumn::make('reason')->wrap(),
                TextColumn::make('created_at')->label('Recorded')->dateTime('j M Y, H:i'),
            ])
            ->filters([SelectFilter::make('scope')->options(['marketing' => 'Marketing', 'all' => 'All contact'])])
            ->headerActions([
                Action::make('check')->label('Check an address')->icon(Heroicon::OutlinedMagnifyingGlass)->color('gray')
                    ->schema([TextInput::make('email')->email()->required()])
                    ->action(function (array $data) {
                        $blocked = Suppression::blocks($data['email'], 'marketing');
                        Notification::make()->title($blocked ? 'This address is suppressed' : 'This address is not suppressed')->{$blocked ? 'warning' : 'success'}()->send();
                    }),
                Action::make('add')->label('Suppress an address')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                    ->authorize(fn () => MarketingUi::can(Permission::SuppressionsManage))
                    ->schema([TextInput::make('email')->email()->required(), Select::make('scope')->options(['marketing' => 'Marketing only', 'all' => 'All contact'])->default('marketing')->required(),
                        Textarea::make('reason')->required()->maxLength(255)])
                    ->action(function (array $data) {
                        Suppression::record($data['email'], $data['scope'], $data['reason']);
                        app(AuditLogger::class)->record('suppression.added', null, 'Address suppressed ('.$data['scope'].')');
                        Notification::make()->title('Address suppressed')->success()->send();
                    }),
            ])
            ->recordActions([
                Action::make('lift')->label('Lift (person asked to receive email)')->color('gray')
                    ->authorize(fn () => MarketingUi::can(Permission::SuppressionsManage))
                    ->visible(fn (Suppression $r) => $r->scope === 'marketing')
                    ->schema([TextInput::make('email')->label('Confirm the address')->email()->required(),
                        Textarea::make('reason')->label('Evidence of the request')->required()->maxLength(255)])
                    ->action(function (Suppression $record, array $data) {
                        if (! hash_equals($record->email_hash, Suppression::hash($data['email']))) {
                            Notification::make()->title('That address does not match this record')->danger()->send();

                            return;
                        }
                        $record->delete();
                        app(AuditLogger::class)->record('suppression.lifted', null, 'Marketing suppression lifted: '.mb_substr($data['reason'], 0, 200));
                        Notification::make()->title('Suppression lifted. The person must still subscribe and confirm again.')->success()->send();
                    }),
            ])
            ->emptyStateHeading('No suppressions')
            ->emptyStateDescription('Opt-outs from the newsletter or the CRM appear here as hashes.');
    }
}
