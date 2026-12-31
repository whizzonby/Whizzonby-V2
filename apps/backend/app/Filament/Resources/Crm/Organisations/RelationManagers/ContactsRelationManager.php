<?php

namespace App\Filament\Resources\Crm\Organisations\RelationManagers;

use App\Filament\Resources\Crm\Contacts\ContactResource;
use App\Modules\BusinessDevelopment\Enums\ContactRole;
use App\Modules\BusinessDevelopment\Models\Contact;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Contacts at this organisation. Contacts are created and edited on the Contacts screen. */
class ContactsRelationManager extends RelationManager
{
    protected static string $relationship = 'contacts';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->scopes('active'))
            ->columns([
                TextColumn::make('full_name')->label('Name')->state(fn (Contact $r) => $r->full_name)->weight('medium')->description(fn (Contact $r) => $r->job_title),
                TextColumn::make('relationship_role')->label('Role')->formatStateUsing(fn (ContactRole $state) => $state->label()),
                TextColumn::make('email')->placeholder('—'),
                IconColumn::make('do_not_contact')->label('Do not contact')->boolean()->trueIcon('heroicon-o-no-symbol')->falseIcon('')->trueColor('danger'),
                TextColumn::make('last_contacted_at')->label('Last contacted')->since()->placeholder('Never'),
            ])
            ->headerActions([
                Action::make('new')->label('New contact')->url(fn () => ContactResource::getUrl('create', ['organisation' => $this->getOwnerRecord()->getKey()]))
                    ->visible(fn () => auth()->user()?->can('create', Contact::class)),
            ])
            ->recordUrl(fn (Contact $r) => ContactResource::getUrl('view', ['record' => $r]))
            ->emptyStateHeading('No contacts at this organisation');
    }
}
