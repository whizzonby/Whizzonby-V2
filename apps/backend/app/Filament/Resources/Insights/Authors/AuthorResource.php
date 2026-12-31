<?php

namespace App\Filament\Resources\Insights\Authors;

use App\Filament\Marketing\GatedByPermission;
use App\Filament\Marketing\MarketingUi;
use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Permission;
use App\Modules\Insights\Models\Author;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Insights → Authors (spec §13). Real people or an approved organisational byline. A profile is
 * public only after an Administrator verifies it; editing the profile clears verification.
 */
class AuthorResource extends Resource
{
    use GatedByPermission;

    protected static ?string $model = Author::class;

    protected static ?string $slug = 'insights/authors';

    protected static string|\UnitEnum|null $navigationGroup = MarketingUi::INSIGHTS;

    protected static ?int $navigationSort = 30;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserCircle;

    protected static bool $isGloballySearchable = false;

    protected static function viewPermission(): Permission
    {
        return Permission::InsightsView;
    }

    protected static function managePermission(): Permission
    {
        return Permission::InsightsEdit;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                Callout::make('Never invent people or credentials')->warning()
                    ->description('Use a real person\'s own words and verifiable links, or the organisational byline "Whizzonby Engineering". A stock photo is never used as a person\'s photo. Changing a profile removes its verification.'),
            ]),
            Section::make('Profile')->columns(2)->schema([
                TextInput::make('display_name')->required()->maxLength(160),
                TextInput::make('slug')->maxLength(120)->helperText('Address: /insights/authors/{slug}'),
                TextInput::make('professional_title')->maxLength(160),
                Toggle::make('is_organisation')->label('Organisational byline (not a person)'),
                Textarea::make('biography')->rows(4)->maxLength(1500)->columnSpanFull(),
                TagsInput::make('expertise')->label('Areas of expertise')->columnSpanFull(),
                MarketingUi::mediaSelect('photo_media_id', 'Approved profile photograph'),
                Repeater::make('links')->label('Verified professional links')->columns(2)->defaultItems(0)->schema([
                    TextInput::make('label')->required()->maxLength(60),
                    TextInput::make('url')->required()->url()->rule('starts_with:https://'),
                ])->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('display_name')->label('Name')->weight('medium')->description(fn (Author $r) => $r->professional_title),
            IconColumn::make('is_organisation')->label('Organisation')->boolean(),
            TextColumn::make('verified_at')->label('Verified')->date('j M Y')->placeholder('Not verified'),
            IconColumn::make('is_public')->label('Public')->boolean(),
        ])->recordActions([
            Action::make('verify')->label('Verify and make public')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                ->authorize(fn () => MarketingUi::can(Permission::AuthorsManage))->visible(fn (Author $r) => ! $r->isVisible())
                ->schema([Checkbox::make('confirm')->label('I have checked this person exists, agreed to be named, and that every detail and link is accurate')->accepted()])
                ->action(function (Author $record) {
                    $record->forceFill(['verified_at' => now(), 'verified_by' => auth()->id(), 'is_public' => true])->saveQuietly();
                    $record->touch();
                    app(AuditLogger::class)->record('author.verified', $record, "Author {$record->display_name} verified");
                }),
            Action::make('hide')->label('Hide')->color('gray')->authorize(fn () => MarketingUi::can(Permission::AuthorsManage))
                ->visible(fn (Author $r) => $r->is_public)->requiresConfirmation()
                ->action(fn (Author $record) => $record->forceFill(['is_public' => false])->save()),
            EditAction::make(),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAuthors::route('/'),
            'create' => Pages\CreateAuthor::route('/create'),
            'edit' => Pages\EditAuthor::route('/{record}/edit'),
        ];
    }
}
