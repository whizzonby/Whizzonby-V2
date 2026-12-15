<?php

namespace App\Modules\Portfolio;

/** Kinds of private supporting evidence (spec §6). */
enum EvidenceType: string
{
    case Repository = 'repository';
    case Screenshot = 'screenshot';
    case DeploymentRecord = 'deployment_record';
    case Documentation = 'documentation';
    case ProductWebsite = 'product_website';
    case AppStoreListing = 'app_store_listing';
    case OwnerConfirmation = 'owner_confirmation';
    case ClientApproval = 'client_approval';
    case ImplementationReport = 'implementation_report';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Repository => 'Source repository',
            self::Screenshot => 'Application screenshot',
            self::DeploymentRecord => 'Deployment record',
            self::Documentation => 'Technical documentation',
            self::ProductWebsite => 'Product website',
            self::AppStoreListing => 'App store listing',
            self::OwnerConfirmation => 'Owner confirmation',
            self::ClientApproval => 'Client publication approval',
            self::ImplementationReport => 'Engineering implementation report',
            self::Other => 'Other',
        };
    }

    /** @return array<string,string> */
    public static function options(): array
    {
        return array_combine(
            array_map(fn (self $c) => $c->value, self::cases()),
            array_map(fn (self $c) => $c->label(), self::cases()),
        );
    }
}
