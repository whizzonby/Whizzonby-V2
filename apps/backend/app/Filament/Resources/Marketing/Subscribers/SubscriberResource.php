<?php

namespace App\Filament\Resources\Marketing\Subscribers;

use App\Filament\Marketing\GatedByPermission;
use App\Filament\Marketing\MarketingUi;
use App\Modules\Audit\AuditLogger;
use App\Modules\BusinessDevelopment\Reporting\CsvExport;
use App\Modules\Identity\Permission;
use App\Modules\Marketing\Enums\SubscriberStatus;
use App\Modules\Marketing\Models\NewsletterSubscriber;
use App\Modules\Marketing\Newsletter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Marketing → Newsletter subscribers (spec §22). Consent evidence and history for every change.
 * Staff can't subscribe anyone or lift a suppression here; export needs its own permission.
 */
class SubscriberResource extends Resource
{
    use GatedByPermission;

    protected static ?string $model = NewsletterSubscriber::class;

    protected static ?string $slug = 'marketing/subscribers';

    protected static string|\UnitEnum|null $navigationGroup = MarketingUi::MARKETING;

    protected static ?int $navigationSort = 50;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $navigationLabel = 'Newsletter subscribers';

    protected static bool $isGloballySearchable = false;

    protected static function viewPermission(): Permission
    {
        return Permission::SubscribersView;
    }

    protected static function managePermission(): Permission
    {
        return Permission::SuppressionsManage;
    }

    public static function canCreate(): bool
    {
        return false; // only double opt-in creates subscribers; no imports here
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make('Subscription')->columns(2)->schema([
                TextEntry::make('email'),
                TextEntry::make('first_name')->placeholder('—'),
                TextEntry::make('status')->badge()->formatStateUsing(fn (SubscriberStatus $state) => $state->label())->color(fn (SubscriberStatus $state) => $state->color()),
                TextEntry::make('topics')->state(fn (NewsletterSubscriber $r) => $r->topics ? implode(', ', $r->topics) : 'All topics'),
                TextEntry::make('source'),
                TextEntry::make('campaign.name')->label('Campaign')->placeholder('—'),
            ]),
            Section::make('Consent evidence')->columns(2)->schema([
                TextEntry::make('consent_at')->label('Consent given')->dateTime('j M Y, H:i'),
                TextEntry::make('confirmed_at')->label('Confirmed (double opt-in)')->dateTime('j M Y, H:i')->placeholder('Not confirmed'),
                TextEntry::make('consent_text_version')->label('Consent wording version'),
                TextEntry::make('privacy_notice_version')->label('Privacy notice version'),
                TextEntry::make('unsubscribed_at')->label('Stopped')->dateTime('j M Y, H:i')->placeholder('—'),
            ]),
            Section::make('History')->columnSpanFull()->schema([
                RepeatableEntry::make('events')->hiddenLabel()->columns(4)->contained(false)->schema([
                    TextEntry::make('created_at')->hiddenLabel()->dateTime('j M Y, H:i'),
                    TextEntry::make('action')->hiddenLabel()->formatStateUsing(fn (string $state) => ucfirst(str_replace('_', ' ', $state))),
                    TextEntry::make('actor')->hiddenLabel(),
                    TextEntry::make('detail')->hiddenLabel(),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('email')->searchable()->weight('medium'),
                TextColumn::make('status')->badge()->formatStateUsing(fn (SubscriberStatus $state) => $state->label())->color(fn (SubscriberStatus $state) => $state->color()),
                TextColumn::make('source'),
                TextColumn::make('topics')->state(fn (NewsletterSubscriber $r) => $r->topics ? implode(', ', $r->topics) : 'All')->toggleable(),
                TextColumn::make('confirmed_at')->label('Confirmed')->date('j M Y')->placeholder('—'),
            ])
            ->filters([SelectFilter::make('status')->options(SubscriberStatus::options()), SelectFilter::make('source')->options(fn () => NewsletterSubscriber::query()->distinct()->pluck('source', 'source')->all())])
            ->headerActions([
                Action::make('export')->label('Export CSV')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                    ->visible(fn () => MarketingUi::can(Permission::SubscribersExport))
                    ->action(fn () => app(CsvExport::class)->download(MarketingUi::user(), 'Newsletter subscribers', ['Subscribed readers only'],
                        [['Email', 'First name', 'Topics', 'Source', 'Confirmed'], ...NewsletterSubscriber::query()->subscribed()->get()
                            ->map(fn (NewsletterSubscriber $s) => [$s->email, $s->first_name, implode(' ', $s->topics ?? []), $s->source, $s->confirmed_at?->toDateString()])->all()],
                        Permission::SubscribersExport)),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('suppress')->label('Suppress')->color('danger')->authorize(fn () => MarketingUi::can(Permission::SuppressionsManage))
                    ->visible(fn (NewsletterSubscriber $r) => in_array($r->status, [SubscriberStatus::Pending, SubscriberStatus::Subscribed], true))
                    ->schema([Textarea::make('reason')->required()->maxLength(255)])
                    ->action(fn (NewsletterSubscriber $record, array $data) => app(Newsletter::class)->staffSuppress($record, MarketingUi::user(), $data['reason'])),
                Action::make('erase')->label('Erase personal data')->color('danger')->authorize(fn () => MarketingUi::can(Permission::SuppressionsManage))
                    ->requiresConfirmation()->modalDescription('Deletes the subscriber and their history. A hashed suppression is kept so they are never re-added.')
                    ->action(function (NewsletterSubscriber $record) {
                        app(Newsletter::class)->erase($record, MarketingUi::user());
                        app(AuditLogger::class)->record('newsletter.erase_requested', null, 'Subscriber erased by staff');
                    }),
            ])
            ->emptyStateHeading('No subscribers yet')
            ->emptyStateDescription('People subscribe themselves through the newsletter form and confirm by email. Purchased or scraped lists are never imported.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSubscribers::route('/'),
            'view' => Pages\ViewSubscriber::route('/{record}'),
        ];
    }
}
