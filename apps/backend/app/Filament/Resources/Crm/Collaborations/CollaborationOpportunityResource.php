<?php

namespace App\Filament\Resources\Crm\Collaborations;

use App\Filament\Crm\CrmUi;
use App\Filament\Resources\Crm\Opportunities\OpportunityResource;
use App\Modules\BusinessDevelopment\Enums\OpportunityType;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Partnerships → Collaboration Opportunities: the same opportunity records, filtered to partnership
 * and subcontracting work or opportunities pursued through a partner. Not a second register.
 */
class CollaborationOpportunityResource extends OpportunityResource
{
    protected static ?string $slug = 'partnerships/collaboration-opportunities';

    protected static string|\UnitEnum|null $navigationGroup = CrmUi::PARTNERSHIPS;

    protected static ?int $navigationSort = 20;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPuzzlePiece;

    protected static ?string $navigationLabel = 'Collaboration Opportunities';

    protected static bool $isGloballySearchable = false;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where(fn (Builder $query) => $query->whereNotNull('partnership_id')
            ->orWhereIn('opportunity_type', [OpportunityType::Partnership->value, OpportunityType::Subcontracting->value]));
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)
            ->recordUrl(fn (Model $record) => OpportunityResource::getUrl('view', ['record' => $record]))
            ->recordActions([])
            ->emptyStateDescription('Opportunities pursued with or through partners, and subcontracting work, appear here.');
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListCollaborationOpportunities::route('/')];
    }
}
