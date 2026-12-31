<?php

namespace App\Filament\Crm;

use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Filament\Resources\Crm\Opportunities\OpportunityResource;
use App\Modules\BusinessDevelopment\DuplicateDetector;
use App\Modules\BusinessDevelopment\EnquiryConversion;
use App\Modules\BusinessDevelopment\Enums\OrganisationType;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Permission;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * "Convert to lead / opportunity" on an enquiry (spec §12). Bridges the Enquiries and Business
 * Development modules in the admin layer. Shows the records already created when the enquiry has
 * been converted (idempotent), and possible duplicate organisations and contacts before creating.
 */
final class EnquiryConversionAction
{
    public static function make(): Action
    {
        return Action::make('convert')->label('Convert')->icon(Heroicon::OutlinedArrowRightCircle)
            ->visible(fn (Enquiry $record) => CrmUi::can(Permission::CrmLeadsConvert) && ! $record->isSpam() && self::existingUrl($record) === null)
            ->modalHeading(fn (Enquiry $record) => "Convert enquiry {$record->reference}")
            ->modalDescription('Creates CRM records from this enquiry. The enquiry itself is kept unchanged. No email is sent to the enquirer.')
            ->schema(fn (Enquiry $record) => self::schema($record))
            ->action(function (Enquiry $record, array $data, Action $action) {
                try {
                    $due = ! empty($data['follow_up_at']) ? Carbon::parse((string) $data['follow_up_at'], 'UTC')->setTimezone('Europe/London')->format('Y-m-d H:i:s') : null;
                    $result = app(EnquiryConversion::class)->convert($record, CrmUi::user(), [
                        'organisation_mode' => $data['organisation_mode'],
                        'organisation_id' => $data['organisation_id'] ?? null,
                        'organisation_name' => $data['organisation_name'] ?? null,
                        'organisation_type' => $data['organisation_type'] ?? null,
                        'contact_mode' => $data['contact_mode'],
                        'contact_id' => $data['contact_id'] ?? null,
                        'allow_duplicate_contact' => (bool) ($data['allow_duplicate_contact'] ?? false),
                        'create' => $data['create'],
                        'title' => $data['title'] ?? null,
                        'assigned_to' => $data['assigned_to'] ?? null,
                        'follow_up_at' => $due,
                        'follow_up_timezone' => 'Europe/London',
                    ]);
                } catch (ValidationException|AuthorizationException $e) {
                    Notification::make()->title('Not converted')->body($e->getMessage())->danger()->send();
                    $action->halt();

                    return;
                }
                $target = $result['opportunity'] ? OpportunityResource::getUrl('view', ['record' => $result['opportunity']])
                    : ($result['lead'] ? LeadResource::getUrl('view', ['record' => $result['lead']]) : null);
                Notification::make()->title($result['created'] ? 'Enquiry converted' : 'Already converted: showing the existing record')->success()->send();
                if ($target) {
                    $action->redirect($target);
                }
            });
    }

    /** Link to the lead/opportunity made from this enquiry, shown instead of the action. */
    public static function viewConverted(): Action
    {
        return Action::make('viewConverted')->label('View CRM record')->icon(Heroicon::OutlinedEye)->color('gray')
            ->visible(fn (Enquiry $record) => CrmUi::can(Permission::CrmLeadsView) && self::existingUrl($record) !== null)
            ->url(fn (Enquiry $record) => self::existingUrl($record));
    }

    private static function existingUrl(Enquiry $e): ?string
    {
        $x = app(EnquiryConversion::class)->existing($e);

        return match (true) {
            $x['opportunity'] !== null => OpportunityResource::getUrl('view', ['record' => $x['opportunity']]),
            $x['lead'] !== null => LeadResource::getUrl('view', ['record' => $x['lead']]),
            default => null,
        };
    }

    /** @return array<int, mixed> */
    private static function schema(Enquiry $e): array
    {
        $dup = app(DuplicateDetector::class);
        $orgMatches = $dup->organisations(['name' => $e->organisation, 'email' => $e->email]);
        $contactMatches = $dup->contactsByEmail($e->email);
        $hints = [];
        foreach (array_slice($orgMatches, 0, 3) as $m) {
            $hints[] = 'Possible existing organisation: '.$m['organisation']->name.' ('.implode(', ', $m['reasons']).')';
        }
        foreach ($contactMatches->take(3) as $c) {
            $hints[] = "A contact already uses {$e->email}: {$c->full_name}";
        }

        return [
            ...($hints === [] ? [] : [Callout::make('Check for duplicates')->description(implode(' · ', $hints))->warning()]),
            Radio::make('create')->label('Create')->required()->default('lead')->inline()
                ->options(['lead' => 'A lead (to qualify)', 'opportunity' => 'An opportunity (already qualified)']),
            TextInput::make('title')->maxLength(200)->placeholder('Defaults to the enquiry and organisation'),
            Radio::make('organisation_mode')->label('Organisation')->required()->live()
                ->default($orgMatches !== [] ? 'existing' : ($e->organisation ? 'new' : 'none'))
                ->options(['existing' => 'Link an existing organisation', 'new' => 'Create from the enquiry', 'none' => 'No organisation']),
            CrmUi::organisationSelect()->visible(fn (Get $get) => $get('organisation_mode') === 'existing')->required(fn (Get $get) => $get('organisation_mode') === 'existing')
                ->default(isset($orgMatches[0]) ? $orgMatches[0]['organisation']->id : null),
            TextInput::make('organisation_name')->default($e->organisation)->maxLength(200)
                ->visible(fn (Get $get) => $get('organisation_mode') === 'new')->required(fn (Get $get) => $get('organisation_mode') === 'new'),
            Select::make('organisation_type')->options(OrganisationType::options())->native(false)->visible(fn (Get $get) => $get('organisation_mode') === 'new'),
            Radio::make('contact_mode')->label('Contact')->required()->live()
                ->default($contactMatches->isNotEmpty() ? 'existing' : 'new')
                ->options(['existing' => 'Link an existing contact', 'new' => "Create {$e->full_name} from the enquiry", 'none' => 'No contact']),
            Select::make('contact_id')->label('Existing contact')->native(false)->searchable()
                ->options(fn () => $contactMatches->mapWithKeys(fn ($c) => [$c->id => "{$c->full_name} ({$c->email})"])->all())
                ->default($contactMatches->first()?->id)
                ->visible(fn (Get $get) => $get('contact_mode') === 'existing')->required(fn (Get $get) => $get('contact_mode') === 'existing'),
            Toggle::make('allow_duplicate_contact')->label('Create a separate contact even though the email is already used')
                ->visible(fn (Get $get) => $get('contact_mode') === 'new' && $contactMatches->isNotEmpty()),
            CrmUi::userSelect('assigned_to', 'Responsible person', Permission::CrmLeadsView)->default(auth()->id()),
            DateTimePicker::make('follow_up_at')->label('Schedule a follow-up (UK time)')->seconds(false)->timezone('Europe/London')
                ->helperText('Optional. Creates a task for the responsible person.'),
        ];
    }
}
