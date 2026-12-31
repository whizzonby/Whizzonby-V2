<?php

namespace App\Filament\Resources\Enquiries;

use App\Modules\Audit\AuditLogger;
use App\Modules\Enquiries\EnquiryBudget;
use App\Modules\Enquiries\EnquiryCategory;
use App\Modules\Enquiries\EnquiryStatus;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Business Development → Enquiries. Read and triage only: enquiries arrive through the public
 * form, and administrators change status and assignment and add notes. Submitted content is
 * never editable here.
 */
class EnquiryResource extends Resource
{
    protected static ?string $model = Enquiry::class;

    protected static ?string $slug = 'enquiries';

    protected static string|\UnitEnum|null $navigationGroup = 'Business Development';

    protected static ?int $navigationSort = 10;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInbox;

    protected static ?string $recordTitleAttribute = 'reference';

    public static function getNavigationBadge(): ?string
    {
        if (! auth()->user()?->can(Permission::EnquiriesView->value)) {
            return null;
        }
        $new = Enquiry::query()->where('status', EnquiryStatus::New)->count();

        return $new > 0 ? (string) $new : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Enquiry')->columnSpan(2)->columns(2)->schema([
                TextEntry::make('reference')->copyable()->weight('bold'),
                TextEntry::make('created_at')->label('Received')->dateTime('j M Y, H:i'),
                TextEntry::make('category')->formatStateUsing(fn (EnquiryCategory $state) => $state->label())->badge(),
                TextEntry::make('budget')->formatStateUsing(fn (?EnquiryBudget $state) => $state?->label())->placeholder('Not provided'),
                TextEntry::make('expected_start')->date('j M Y')->placeholder('Not provided'),
                TextEntry::make('source')->formatStateUsing(fn (string $state) => str_replace('_', ' ', ucfirst($state))),
                TextEntry::make('context')->label('Came from')->columnSpanFull()
                    ->state(fn (Enquiry $record) => collect($record->contextLines())->map(fn ($v, $k) => "$k: $v")->values()->all() ?: null)
                    ->listWithLineBreaks()->placeholder('No page context'),
                TextEntry::make('description')->label('Project or enquiry description')->columnSpanFull()
                    ->extraAttributes(['class' => 'whitespace-pre-line']),
            ]),
            Section::make('Contact')->columnSpan(1)->schema([
                TextEntry::make('full_name')->label('Name'),
                TextEntry::make('organisation')->placeholder('Not provided'),
                TextEntry::make('email')->copyable()->url(fn (Enquiry $record) => 'mailto:'.$record->email),
                TextEntry::make('phone')->placeholder('Not provided'),
                TextEntry::make('country')->formatStateUsing(fn (string $state) => config("countries.$state", $state)),
            ]),
            // Sprint 4: procurement enquiries carry structured details.
            Section::make('Procurement details')->columnSpan(2)
                ->visible(fn (?Enquiry $record) => $record?->procurementDetail !== null)
                ->schema([
                    TextEntry::make('procurement_lines')->hiddenLabel()
                        ->state(fn (?Enquiry $record) => collect($record?->procurementDetail?->lines() ?? [])->map(fn ($v, $k) => "$k: $v")->values()->all())
                        ->listWithLineBreaks(),
                ]),
            Section::make('Handling')->columnSpan(2)->columns(3)->schema([
                TextEntry::make('status')->badge()
                    ->formatStateUsing(fn (EnquiryStatus $state) => $state->label())
                    ->color(fn (EnquiryStatus $state) => $state->color()),
                TextEntry::make('assignee.name')->label('Assigned to')->placeholder('Unassigned'),
                TextEntry::make('spam_reason')->label('Spam signal')->placeholder('—')
                    ->visible(fn (Enquiry $record) => $record->isSpam()),
                TextEntry::make('internal_notified_at')->label('Team notified')->dateTime('j M Y, H:i')->placeholder('Not sent'),
                TextEntry::make('acknowledged_at')->label('Acknowledgement sent')->dateTime('j M Y, H:i')->placeholder('Not sent'),
                TextEntry::make('privacy_notice_version')->label('Privacy notice version'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('reference')->searchable()->weight('medium')->copyable(),
                TextColumn::make('full_name')->label('Name')->searchable()
                    ->description(fn (Enquiry $record) => $record->organisation),
                TextColumn::make('email')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('category')->badge()->formatStateUsing(fn (EnquiryCategory $state) => $state->label()),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (EnquiryStatus $state) => $state->label())
                    ->color(fn (EnquiryStatus $state) => $state->color()),
                TextColumn::make('assignee.name')->label('Assigned to')->placeholder('—'),
                TextColumn::make('created_at')->label('Received')->since()->dateTimeTooltip('j M Y, H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(EnquiryStatus::options())
                    ->default(null),
                SelectFilter::make('category')->options(EnquiryCategory::options()),
                SelectFilter::make('assigned_to')->label('Assigned to')->relationship('assignee', 'name'),
                Filter::make('created_at')->label('Received')->schema([
                    DatePicker::make('from'),
                    DatePicker::make('until'),
                ])->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
                    ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))),
            ])
            ->recordActions([ViewAction::make()])
            ->toolbarActions([])
            ->emptyStateHeading('No enquiries yet')
            ->emptyStateDescription('Enquiries submitted through the website contact form appear here.');
    }

    /** Header actions shared by the view page. */
    public static function statusAction(): Action
    {
        return Action::make('changeStatus')
            ->label('Change status')->icon(Heroicon::OutlinedArrowPath)
            ->authorize(fn (Enquiry $record) => auth()->user()?->can('update', $record))
            ->schema([
                Select::make('status')->options(EnquiryStatus::options())->required()->native(false),
            ])
            ->fillForm(fn (Enquiry $record) => ['status' => $record->status->value])
            ->action(function (Enquiry $record, array $data) {
                $record->update(['status' => EnquiryStatus::from($data['status'])]);
                Notification::make()->title('Status updated')->success()->send();
            });
    }

    public static function assignAction(): Action
    {
        return Action::make('assign')
            ->label('Assign')->icon(Heroicon::OutlinedUserPlus)
            ->authorize(fn (Enquiry $record) => auth()->user()?->can('update', $record))
            ->schema([
                Select::make('assigned_to')->label('Administrator')
                    // Only active administrators who are themselves allowed to see enquiries.
                    ->options(fn () => User::query()->active()->get()
                        ->filter(fn (User $u) => $u->can(Permission::EnquiriesView->value))
                        ->pluck('name', 'id'))
                    ->native(false)->nullable()->placeholder('Unassigned'),
            ])
            ->fillForm(fn (Enquiry $record) => ['assigned_to' => $record->assigned_to])
            ->action(function (Enquiry $record, array $data) {
                $assignee = $data['assigned_to'] ? User::query()->find($data['assigned_to']) : null;
                if ($assignee !== null && (! $assignee->is_active || ! $assignee->can(Permission::EnquiriesView->value))) {
                    Notification::make()->title('That administrator cannot be assigned enquiries')->danger()->send();

                    return;
                }
                $record->update(['assigned_to' => $assignee?->id]);
                Notification::make()->title($assignee ? "Assigned to {$assignee->name}" : 'Unassigned')->success()->send();
            });
    }

    public static function eraseAction(): Action
    {
        return Action::make('erase')
            ->label('Erase')->icon(Heroicon::OutlinedTrash)->color('danger')
            ->authorize(fn (Enquiry $record) => auth()->user()?->can('delete', $record))
            ->requiresConfirmation()
            ->modalHeading('Erase this enquiry permanently?')
            ->modalDescription('Use for data-subject deletion requests or clear spam. The enquiry and its notes are deleted permanently. Only the reference is kept in the audit log.')
            ->action(function (Enquiry $record) {
                app(AuditLogger::class)->record('enquiry.erased', null, "Enquiry {$record->reference} erased", old: ['reference' => $record->reference]);
                $record->deleteQuietly();
                Notification::make()->title('Enquiry erased')->success()->send();
            })
            ->successRedirectUrl(fn () => static::getUrl('index'));
    }

    public static function getRelations(): array
    {
        return [RelationManagers\NotesRelationManager::class];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('assignee');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEnquiries::route('/'),
            'view' => Pages\ViewEnquiry::route('/{record}'),
        ];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record->getAttribute('reference');
    }
}
