<?php

namespace App\Filament\Resources\Marketing\EmailCampaigns;

use App\Filament\Marketing\GatedByPermission;
use App\Filament\Marketing\MarketingUi;
use App\Modules\Identity\Permission;
use App\Modules\Insights\PublicInsights;
use App\Modules\Marketing\Audience;
use App\Modules\Marketing\EmailContent;
use App\Modules\Marketing\EmailWorkflow;
use App\Modules\Marketing\Enums\EmailCampaignStatus;
use App\Modules\Marketing\Mail\CampaignMail;
use App\Modules\Marketing\Models\AudienceSegment;
use App\Modules\Marketing\Models\Campaign;
use App\Modules\Marketing\Models\EmailCampaign;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/**
 * Marketing → Email campaigns (spec §26–§30). Prepare, review, approve (audience frozen), test,
 * then send with a separate permission. Sending to subscribers is disabled unless the environment
 * enables it (MARKETING_SENDING_ENABLED), so development never reaches real people.
 */
class EmailCampaignResource extends Resource
{
    use GatedByPermission;

    protected static ?string $model = EmailCampaign::class;

    protected static ?string $slug = 'marketing/email-campaigns';

    protected static string|\UnitEnum|null $navigationGroup = MarketingUi::MARKETING;

    protected static ?int $navigationSort = 40;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static ?string $recordTitleAttribute = 'name';

    protected static function viewPermission(): Permission
    {
        return Permission::CampaignsView;
    }

    protected static function managePermission(): Permission
    {
        return Permission::EmailCampaignsManage;
    }

    public static function canEdit(Model $record): bool
    {
        return MarketingUi::can(Permission::EmailCampaignsManage);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make()->visibleOn('edit')->columnSpanFull()->columns(4)->schema([
                TextEntry::make('status')->badge()->formatStateUsing(fn (EmailCampaignStatus $state) => $state->label())->color(fn (EmailCampaignStatus $state) => $state->color()),
                TextEntry::make('audience')->label('Eligible now')->state(fn (?EmailCampaign $record) => $record?->segment
                    ? app(Audience::class)->preview($record->segment->rules)['eligible'].' subscriber(s)' : 'Choose a segment'),
                TextEntry::make('frozen')->label('Eligible at approval')->state(fn (?EmailCampaign $record) => $record?->audience_snapshot['eligible_at_approval'] ?? null)->placeholder('Not approved'),
                TextEntry::make('sent')->label('Recipients')->state(fn (?EmailCampaign $record) => $record ? self::deliverySummary($record) : null),
            ]),
            Section::make()->columnSpanFull()->schema([
                Callout::make('Nothing is sent from development')->info()
                    ->description('Approval freezes the audience. Test sends go only to authorised internal addresses. Sending to subscribers needs the send permission and is enabled only where verified email delivery exists.'),
            ]),
            Section::make('Email')->columnSpan(2)->columns(2)->schema([
                TextInput::make('name')->label('Internal name')->required()->maxLength(160)->columnSpanFull(),
                Select::make('kind')->options(EmailCampaign::KINDS)->required()->native(false),
                Select::make('template')->options(EmailContent::TEMPLATES)->required()->native(false)->default('insights_digest'),
                TextInput::make('subject')->required()->maxLength(150)->columnSpanFull()->helperText('Accurate and specific. No fake urgency.'),
                TextInput::make('preview_text')->maxLength(200)->columnSpanFull(),
                RichEditor::make('content.intro')->label('Introduction')->toolbarButtons([['bold', 'italic', 'link']])->columnSpanFull(),
                Repeater::make('content.sections')->label('Sections')->defaultItems(0)->columnSpanFull()->schema([
                    TextInput::make('heading')->maxLength(160),
                    RichEditor::make('html')->label('Text')->toolbarButtons([['bold', 'italic', 'link']]),
                ]),
                Select::make('content.article_slugs')->label('Featured articles')->multiple()->maxItems(6)->columnSpanFull()
                    ->options(fn () => collect(app(PublicInsights::class)->snapshot()['articles'])->mapWithKeys(fn ($a, $slug) => [$slug => $a['title']])->all())
                    ->helperText('Only published articles are offered.'),
                TextInput::make('content.cta.label')->label('Button label')->maxLength(40),
                TextInput::make('content.cta.path')->label('Button link (page on this site)')->placeholder('/contact')->maxLength(200),
                Textarea::make('content.closing')->label('Closing line')->rows(2)->maxLength(400)->columnSpanFull(),
            ]),
            Section::make('Audience and sender')->columnSpan(1)->schema([
                Select::make('audience_segment_id')->label('Segment')->native(false)->options(fn () => AudienceSegment::query()->pluck('name', 'id')),
                Select::make('marketing_campaign_id')->label('Campaign')->native(false)->options(fn () => Campaign::query()->pluck('name', 'id')),
                TextInput::make('sender_name')->required()->default('Whizzonby')->maxLength(80),
                TextInput::make('reply_to')->email()->maxLength(254),
            ]),
        ]);
    }

    public static function deliverySummary(EmailCampaign $c): string
    {
        $counts = $c->recipients()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        if ($counts->isEmpty()) {
            return 'None yet';
        }

        return collect(['queued' => 'queued', 'accepted' => 'accepted by provider', 'delivered' => 'delivered', 'bounced' => 'bounced',
            'complained' => 'complaints', 'skipped' => 'skipped', 'failed' => 'failed'])
            ->filter(fn ($l, $k) => isset($counts[$k]))->map(fn ($l, $k) => $counts[$k].' '.$l)->implode(', ');
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('updated_at', 'desc')->columns([
            TextColumn::make('name')->weight('medium')->searchable()->description(fn (EmailCampaign $r) => $r->subject),
            TextColumn::make('kind')->formatStateUsing(fn (string $state) => EmailCampaign::KINDS[$state] ?? $state),
            TextColumn::make('status')->badge()->formatStateUsing(fn (EmailCampaignStatus $state) => $state->label())->color(fn (EmailCampaignStatus $state) => $state->color()),
            TextColumn::make('segment.name')->label('Audience')->placeholder('—'),
            TextColumn::make('updated_at')->label('Updated')->since(),
        ])->recordActions([EditAction::make()])
            ->emptyStateHeading('No email campaigns')->emptyStateDescription('Email campaigns need approval, and sending is disabled in development.');
    }

    /** @return list<Action|ActionGroup> */
    public static function workflowActions(): array
    {
        $wf = fn () => app(EmailWorkflow::class);

        return [
            Action::make('previewEmail')->label('Preview email')->icon(Heroicon::OutlinedEye)->color('gray')
                ->modalSubmitAction(false)->modalCancelActionLabel('Close')->modalWidth('4xl')
                ->modalContent(fn (EmailCampaign $record) => new HtmlString('<iframe title="Email preview" sandbox="" style="width:100%;height:70vh;border:1px solid #E3E6EA;border-radius:8px;background:#fff" srcdoc="'
                    .e((new CampaignMail($record, $wf()->articles($record), str_repeat('x', 48), 'Sam'))->render()).'"></iframe>'
                    .'<p style="margin-top:8px;font-size:12px;color:#6b7280">Sample recipient. Links in the preview are disabled.</p>')),
            Action::make('test')->label('Send test')->icon(Heroicon::OutlinedBeaker)->color('gray')
                ->authorize(fn () => MarketingUi::can(Permission::EmailCampaignsManage))->requiresConfirmation()
                ->modalDescription(fn () => 'A [TEST] copy goes only to: '.(implode(', ', (array) config('whizzonby.marketing.test_recipients')) ?: 'no authorised addresses configured'))
                ->action(fn (EmailCampaign $record, $livewire) => MarketingUi::run(fn () => $wf()->sendTest($record, MarketingUi::user()), 'Test sent', $livewire)),
            Action::make('submit')->label('Submit for approval')->icon(Heroicon::OutlinedPaperAirplane)
                ->authorize(fn () => MarketingUi::can(Permission::EmailCampaignsManage))->visible(fn (EmailCampaign $record) => $record->status === EmailCampaignStatus::Draft)
                ->requiresConfirmation()->action(fn (EmailCampaign $record, $livewire) => MarketingUi::run(fn () => $wf()->submit($record, MarketingUi::user()), 'Submitted', $livewire)),
            Action::make('approve')->label('Approve')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                ->authorize(fn () => MarketingUi::can(Permission::EmailCampaignsApprove))->visible(fn (EmailCampaign $record) => $record->status === EmailCampaignStatus::InReview)
                ->modalDescription(fn (EmailCampaign $record) => 'Approval freezes the audience definition. Eligible now: '
                    .($record->segment ? app(Audience::class)->preview($record->segment->rules)['eligible'] : 0).'. Eligibility is checked again before every message.')
                ->requiresConfirmation()->action(fn (EmailCampaign $record, $livewire) => MarketingUi::run(fn () => $wf()->approve($record, MarketingUi::user()), 'Approved', $livewire)),
            Action::make('return')->label('Return to draft')->color('danger')
                ->authorize(fn () => MarketingUi::can(Permission::EmailCampaignsApprove))->visible(fn (EmailCampaign $record) => $record->status === EmailCampaignStatus::InReview)
                ->schema([Textarea::make('note')->required()->maxLength(500)])
                ->action(fn (EmailCampaign $record, array $data, $livewire) => MarketingUi::run(fn () => $wf()->returnToDraft($record, MarketingUi::user(), $data['note']), 'Returned', $livewire)),
            Action::make('send')->label('Send to subscribers')->icon(Heroicon::OutlinedRocketLaunch)->color('warning')
                ->authorize(fn () => MarketingUi::can(Permission::EmailCampaignsSend))
                ->visible(fn (EmailCampaign $record) => in_array($record->status, [EmailCampaignStatus::Approved, EmailCampaignStatus::Scheduled], true))
                ->requiresConfirmation()->modalDescription(fn () => config('whizzonby.marketing.sending_enabled')
                    ? 'Messages are queued for every eligible subscriber. Suppressions are rechecked before each one.'
                    : 'Sending is disabled in this environment. Nothing will be sent.')
                ->action(fn (EmailCampaign $record, $livewire) => MarketingUi::run(fn () => $wf()->send($record, MarketingUi::user()), 'Queued for sending', $livewire)),
            Action::make('cancel')->label('Cancel')->color('gray')
                ->authorize(fn () => MarketingUi::can(Permission::EmailCampaignsManage))
                ->visible(fn (EmailCampaign $record) => in_array($record->status, [EmailCampaignStatus::Draft, EmailCampaignStatus::InReview, EmailCampaignStatus::Approved, EmailCampaignStatus::Scheduled], true))
                ->schema([Textarea::make('reason')->required()->maxLength(500)])
                ->action(fn (EmailCampaign $record, array $data, $livewire) => MarketingUi::run(fn () => $wf()->cancel($record, MarketingUi::user(), $data['reason']), 'Cancelled', $livewire)),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmailCampaigns::route('/'),
            'create' => Pages\CreateEmailCampaign::route('/create'),
            'edit' => Pages\EditEmailCampaign::route('/{record}/edit'),
        ];
    }
}
