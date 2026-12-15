<?php

namespace App\Filament\Portfolio;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Portfolio\Models\PortfolioRecord;
use App\Modules\Portfolio\Models\PreviewToken;
use App\Modules\Portfolio\PublicationStatus;
use App\Modules\Portfolio\PublicationWorkflow;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Header actions for portfolio edit pages. Visibility here is a convenience only: every
 * transition is authorised and validated again by PublicationWorkflow on the server.
 */
final class WorkflowActions
{
    /** @return list<Action|ActionGroup> */
    public static function make(): array
    {
        return [
            self::preview(),
            self::transition('submit', 'Submit for review', Heroicon::OutlinedPaperAirplane, Permission::PortfolioReview, [PublicationStatus::Draft],
                'The record will be locked for review. Material changes after approval reset the approval.', 'Submitted for review', 'primary'),
            self::transition('approve', 'Approve claims', Heroicon::OutlinedCheckBadge, Permission::PortfolioApprove, [PublicationStatus::InReview],
                null, 'Claims approved', 'success'),
            self::transition('publish', 'Publish', Heroicon::OutlinedGlobeAlt, Permission::PortfolioPublish, [PublicationStatus::Approved],
                'The record becomes visible on the website, in the sitemap and in the API.', 'Published', 'success'),
            ActionGroup::make([
                self::returnAction(),
                self::transition('unpublish', 'Unpublish', Heroicon::OutlinedEyeSlash, Permission::PortfolioPublish, [PublicationStatus::Published],
                    'The record is removed from the website. Its approval is kept.', 'Unpublished', 'warning'),
                self::transition('archive', 'Archive', Heroicon::OutlinedArchiveBox, Permission::PortfolioArchive,
                    [PublicationStatus::Draft, PublicationStatus::InReview, PublicationStatus::Approved, PublicationStatus::Published],
                    'Archived records are hidden everywhere and become read-only.', 'Archived', 'gray'),
                self::transition('restore', 'Restore to draft', Heroicon::OutlinedArrowUturnLeft, Permission::PortfolioArchive, [PublicationStatus::Archived],
                    'The record returns to Draft. It needs review and approval again before publication.', 'Restored to draft', 'gray'),
            ])->label('More')->icon(Heroicon::OutlinedEllipsisVertical)->button()->color('gray'),
        ];
    }

    /** @param list<PublicationStatus> $from */
    private static function transition(string $name, string $label, Heroicon $icon, Permission $permission, array $from, ?string $description, string $done, string $color): Action
    {
        return Action::make($name)
            ->label($label)->icon($icon)->color($color)
            ->visible(fn (PortfolioRecord $record) => in_array($record->publication_status, $from, true) && self::user()->canDo($permission))
            ->requiresConfirmation()
            ->modalDescription(function (PortfolioRecord $record) use ($name, $description) {
                if ($name !== 'approve') {
                    return $description;
                }
                $blockers = $record->approvalBlockers();

                return $blockers === []
                    ? 'You confirm that every public claim in this record is accurate and supported by the evidence. Your name and the date are recorded.'
                    : "This record can't be approved yet:\n• ".implode("\n• ", $blockers);
            })
            ->schema([Textarea::make('note')->label('Note (optional)')->maxLength(1000)->rows(2)])
            ->action(function (PortfolioRecord $record, array $data, Component $livewire) use ($name, $done) {
                self::run(fn () => app(PublicationWorkflow::class)->{$name}($record, self::user(), $data['note'] ?? null), $done, $livewire);
            });
    }

    private static function returnAction(): Action
    {
        return Action::make('return')
            ->label('Return for revision')->icon(Heroicon::OutlinedArrowUturnLeft)->color('warning')
            ->visible(fn (PortfolioRecord $record) => in_array($record->publication_status, [PublicationStatus::InReview, PublicationStatus::Approved], true)
                && (self::user()->canDo(Permission::PortfolioReview) || self::user()->canDo(Permission::PortfolioApprove)))
            ->schema([Textarea::make('note')->label('What needs to change?')->required()->maxLength(1000)->rows(3)])
            ->action(function (PortfolioRecord $record, array $data, Component $livewire) {
                self::run(fn () => app(PublicationWorkflow::class)->returnForRevision($record, self::user(), $data['note']), 'Returned for revision', $livewire);
            });
    }

    /**
     * Issues an expiring preview token and opens the draft on the website in a new tab.
     * Tokens are created only when the action is clicked, never on page render.
     */
    private static function preview(): Action
    {
        return Action::make('preview')
            ->label('Preview')->icon(Heroicon::OutlinedEye)->color('gray')
            ->visible(fn (PortfolioRecord $record) => $record->publication_status !== PublicationStatus::Archived && self::user()->canDo(Permission::PortfolioView))
            ->action(function (PortfolioRecord $record, Component $livewire) {
                $url = rtrim((string) config('whizzonby.frontend_url'), '/').'/preview/'.PreviewToken::issue(self::user(), $record);
                $livewire->js('window.open('.json_encode($url).', "_blank", "noopener")');
                Notification::make()->title('Preview opened')
                    ->body('The preview link works for '.PreviewToken::TTL_MINUTES.' minutes and is not indexed or cached.')->info()->send();
            });
    }

    /** Opens a preview of the Our Work layout with every non-archived project (drafts included). */
    public static function portfolioPreview(): Action
    {
        return Action::make('previewPortfolio')
            ->label('Preview portfolio layout')->icon(Heroicon::OutlinedEye)->color('gray')
            ->visible(fn () => self::user()->canDo(Permission::PortfolioView))
            ->action(function (Component $livewire) {
                $url = rtrim((string) config('whizzonby.frontend_url'), '/').'/preview/'.PreviewToken::issue(self::user());
                $livewire->js('window.open('.json_encode($url).', "_blank", "noopener")');
            });
    }

    private static function run(callable $callback, string $done, Component $livewire): void
    {
        try {
            $callback();
            Notification::make()->title($done)->success()->send();
            if (method_exists($livewire, 'refreshFormData')) {
                $livewire->refreshFormData(['publication_status', 'approved_at', 'published_at']);
            }
            $livewire->dispatch('$refresh');
        } catch (ValidationException $e) {
            Notification::make()->title('Not possible yet')->body(implode("\n", Arr::flatten($e->errors())))->danger()->persistent()->send();
        } catch (AuthorizationException $e) {
            Notification::make()->title('Not permitted')->body($e->getMessage())->danger()->send();
        }
    }

    private static function user(): User
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            throw new AuthorizationException;
        }

        return $user;
    }
}
