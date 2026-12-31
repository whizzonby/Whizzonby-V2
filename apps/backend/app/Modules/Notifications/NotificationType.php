<?php

namespace App\Modules\Notifications;

/**
 * Internal notification types (spec §34). Each type has a default: in-app on, email off.
 * Users change these under Administration → My notifications. Routine edits never notify.
 */
enum NotificationType: string
{
    case EnquiryNew = 'enquiry_new';
    case LeadAssigned = 'lead_assigned';
    case OpportunityAssigned = 'opportunity_assigned';
    case TaskAssigned = 'task_assigned';
    case TaskDue = 'task_due';
    case TaskOverdue = 'task_overdue';
    case ProposalReview = 'proposal_review';
    case ProposalApproved = 'proposal_approved';
    case ProposalExpiry = 'proposal_expiry';
    case QuotationReview = 'quotation_review';
    case TenderDeadline = 'tender_deadline';
    case ContractDeadline = 'contract_deadline';
    case DocumentApproval = 'document_approval';
    case ProcurementRenewal = 'procurement_renewal';
    case PartnershipReview = 'partnership_review';

    public function label(): string
    {
        return match ($this) {
            self::EnquiryNew => 'New enquiry',
            self::LeadAssigned => 'Lead assigned to me',
            self::OpportunityAssigned => 'Opportunity assigned to me',
            self::TaskAssigned => 'Task assigned to me',
            self::TaskDue => 'Upcoming follow-up',
            self::TaskOverdue => 'Overdue task',
            self::ProposalReview => 'Proposal awaiting review',
            self::ProposalApproved => 'Proposal approved',
            self::ProposalExpiry => 'Proposal validity ending',
            self::QuotationReview => 'Quotation awaiting review',
            self::TenderDeadline => 'Upcoming tender deadline',
            self::ContractDeadline => 'Contract renewal, expiry or notice date',
            self::DocumentApproval => 'Document approval request',
            self::ProcurementRenewal => 'Credential, insurance or registration renewal',
            self::PartnershipReview => 'Partnership review due',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::EnquiryNew => 'heroicon-o-inbox',
            self::LeadAssigned, self::OpportunityAssigned => 'heroicon-o-user-plus',
            self::TaskAssigned, self::TaskDue => 'heroicon-o-clipboard-document-check',
            self::TaskOverdue => 'heroicon-o-exclamation-triangle',
            self::ProposalReview, self::ProposalApproved, self::ProposalExpiry, self::QuotationReview => 'heroicon-o-document-text',
            self::TenderDeadline, self::ContractDeadline, self::ProcurementRenewal, self::PartnershipReview => 'heroicon-o-calendar-days',
            self::DocumentApproval => 'heroicon-o-check-badge',
        };
    }

    /** @return array<string,string> */
    public static function options(): array
    {
        $out = [];
        foreach (self::cases() as $c) {
            $out[$c->value] = $c->label();
        }

        return $out;
    }
}
