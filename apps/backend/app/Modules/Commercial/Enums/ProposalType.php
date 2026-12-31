<?php

namespace App\Modules\Commercial\Enums;

/** Proposal types (spec §22). */
enum ProposalType: string
{
    use HasOptions;

    case SoftwareDevelopment = 'software_development';
    case TechnicalConsultancy = 'technical_consultancy';
    case CloudDevops = 'cloud_devops';
    case Cybersecurity = 'cybersecurity';
    case AiData = 'ai_data';
    case DigitalTransformation = 'digital_transformation';
    case ManagedServices = 'managed_services';
    case ProcurementResponse = 'procurement_response';
    case Partnership = 'partnership';
    case Custom = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::SoftwareDevelopment => 'Software development',
            self::TechnicalConsultancy => 'Technical consultancy',
            self::CloudDevops => 'Cloud and DevOps',
            self::Cybersecurity => 'Cybersecurity',
            self::AiData => 'AI and data',
            self::DigitalTransformation => 'Digital transformation',
            self::ManagedServices => 'Managed services',
            self::ProcurementResponse => 'Procurement response',
            self::Partnership => 'Partnership proposal',
            self::Custom => 'Custom proposal',
        };
    }
}
