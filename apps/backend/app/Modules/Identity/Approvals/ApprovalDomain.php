<?php

namespace App\Modules\Identity\Approvals;

/** Records whose approval can require a second person (Sprint 5 §3.6, ADR-040). */
enum ApprovalDomain: string
{
    case ProcurementDocuments = 'procurement_documents';
    case CapabilityStatements = 'capability_statements';
    case Proposals = 'proposals';
    case Quotations = 'quotations';

    public function label(): string
    {
        return match ($this) {
            self::ProcurementDocuments => 'Procurement documents',
            self::CapabilityStatements => 'Capability statements',
            self::Proposals => 'Commercial proposals',
            self::Quotations => 'Quotations',
        };
    }

    /** What "author" means for this domain, shown on the policy screen. */
    public function authorDescription(): string
    {
        return match ($this) {
            self::ProcurementDocuments => 'the person who uploaded or submitted the version (and, for uploads, the security reviewer)',
            self::CapabilityStatements => 'the person who last edited or submitted the statement',
            self::Proposals => 'the person who prepared or submitted the proposal version',
            self::Quotations => 'the person who prepared or submitted the quotation version',
        };
    }
}
