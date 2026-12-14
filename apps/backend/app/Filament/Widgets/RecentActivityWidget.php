<?php

namespace App\Filament\Widgets;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Permission;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class RecentActivityWidget extends TableWidget
{
    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Recent administrative activity';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can(Permission::AuditLogsView->value);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(AuditLog::query()->with('user')->latest('created_at')->latest('id'))
            ->defaultPaginationPageOption(5)
            ->paginated([5])
            ->columns([
                TextColumn::make('created_at')->label('When')->since()->dateTimeTooltip('j M Y, H:i:s T'),
                TextColumn::make('user.name')->label('Who')->placeholder('System'),
                TextColumn::make('event')->badge(),
                TextColumn::make('description')->limit(60)->placeholder('—'),
            ])
            ->emptyStateHeading('No activity recorded yet')
            ->emptyStateDescription('Sign-ins and administrative changes will appear here.');
    }
}
