<?php

namespace App\Modules\BusinessDevelopment\Enums;

/** Sales pipeline stages (spec §14). */
enum PipelineStage: string
{
    use HasOptions;

    case New = 'new';
    case Qualification = 'qualification';
    case Discovery = 'discovery';
    case SolutionDesign = 'solution_design';
    case ProposalPreparation = 'proposal_preparation';
    case ProposalSubmitted = 'proposal_submitted';
    case Negotiation = 'negotiation';
    case ClosedWon = 'closed_won';
    case ClosedLost = 'closed_lost';
    case OnHold = 'on_hold';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New opportunity',
            self::Qualification => 'Qualification',
            self::Discovery => 'Discovery',
            self::SolutionDesign => 'Solution design',
            self::ProposalPreparation => 'Proposal preparation',
            self::ProposalSubmitted => 'Proposal submitted',
            self::Negotiation => 'Negotiation',
            self::ClosedWon => 'Closed won',
            self::ClosedLost => 'Closed lost',
            self::OnHold => 'On hold',
            self::Withdrawn => 'Withdrawn',
        };
    }

    /** Filament badge colour. The label always carries the meaning; colour is secondary. */
    public function color(): string
    {
        return match ($this) {
            self::New => 'gray',
            self::Qualification => 'info',
            self::Discovery => 'info',
            self::SolutionDesign => 'info',
            self::ProposalPreparation => 'warning',
            self::ProposalSubmitted => 'warning',
            self::Negotiation => 'warning',
            self::ClosedWon => 'success',
            self::ClosedLost => 'danger',
            self::OnHold => 'gray',
            self::Withdrawn => 'gray',
        };
    }

    /** Stages that end an opportunity. Closed stages are excluded from the open pipeline (spec §31). */
    public static function closed(): array
    {
        return [self::ClosedWon, self::ClosedLost, self::Withdrawn];
    }

    /** The working stages, in pipeline order (On hold is open but paused). */
    public static function open(): array
    {
        return [self::New, self::Qualification, self::Discovery, self::SolutionDesign, self::ProposalPreparation,
            self::ProposalSubmitted, self::Negotiation, self::OnHold];
    }

    public function isClosed(): bool
    {
        return in_array($this, self::closed(), true);
    }

    /** Closing as lost or withdrawn needs a reason; won needs commercial evidence (spec §14). */
    public function requiresReason(): bool
    {
        return in_array($this, [self::ClosedLost, self::Withdrawn], true);
    }
}
