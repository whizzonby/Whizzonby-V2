<?php

namespace App\Filament\Resources\AuditLogs;

use App\Modules\Audit\Models\AuditLog;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Read-only view of the audit trail. There are no create, edit or delete actions. */
class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static ?string $slug = 'audit-logs';

    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 30;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Event')->columns(3)->schema([
                TextEntry::make('event')->badge(),
                TextEntry::make('created_at')->label('When')->dateTime('j M Y, H:i:s T'),
                TextEntry::make('user.name')->label('Who')->placeholder('System / anonymous'),
                TextEntry::make('auditable_type')->label('Record type')->placeholder('—')
                    ->formatStateUsing(fn (?string $state) => $state ? class_basename($state) : null),
                TextEntry::make('auditable_id')->label('Record ID')->placeholder('—'),
                TextEntry::make('description')->placeholder('—'),
                TextEntry::make('ip_address')->label('IP address')->placeholder('—'),
                TextEntry::make('request_id')->label('Request ID')->placeholder('—')->copyable(),
                TextEntry::make('user_agent')->placeholder('—')->columnSpanFull(),
            ]),
            Section::make('Changes')->columns(2)->schema([
                KeyValueEntry::make('old_values')->label('Before')->placeholder('—')
                    ->state(fn (AuditLog $record) => self::stringify($record->old_values)),
                KeyValueEntry::make('new_values')->label('After')->placeholder('—')
                    ->state(fn (AuditLog $record) => self::stringify($record->new_values)),
            ]),
        ]);
    }

    /**
     * @param  array<string,mixed>|null  $values
     * @return array<string,string>|null
     */
    private static function stringify(?array $values): ?array
    {
        return $values === null ? null : array_map(
            fn ($v) => is_string($v) ? $v : (string) json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            $values,
        );
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('j M Y, H:i:s')->sortable(),
                TextColumn::make('user.name')->label('Who')->placeholder('System / anonymous')->searchable(),
                TextColumn::make('event')->badge()->searchable(),
                TextColumn::make('auditable_type')->label('Record')
                    ->formatStateUsing(fn (?string $state, AuditLog $record) => $state ? class_basename($state).' #'.$record->auditable_id : null)
                    ->placeholder('—'),
                TextColumn::make('ip_address')->label('IP')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('event')->options(fn () => AuditLog::query()->distinct()->orderBy('event')->pluck('event', 'event')->all()),
                SelectFilter::make('user_id')->label('User')->relationship('user', 'name')->searchable(),
                Filter::make('created_at')->schema([
                    DatePicker::make('from'),
                    DatePicker::make('until'),
                ])->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
                    ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))),
            ])
            ->recordActions([ViewAction::make()])
            ->toolbarActions([]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('user');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAuditLogs::route('/'),
            'view' => Pages\ViewAuditLog::route('/{record}'),
        ];
    }
}
