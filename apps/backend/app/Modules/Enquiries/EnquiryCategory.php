<?php

namespace App\Modules\Enquiries;

/** Enquiry categories offered on the contact form (Sprint 2 §18). */
enum EnquiryCategory: string
{
    case General = 'general';
    case SoftwareEngineering = 'software-engineering';
    case MobileAppDevelopment = 'mobile-app-development';
    case CloudDevops = 'cloud-devops';
    case Cybersecurity = 'cybersecurity';
    case AiData = 'ai-data';
    case DigitalTransformation = 'digital-transformation';
    case ManagedServices = 'managed-services';
    case Procurement = 'procurement';
    case Partnership = 'partnership';

    public function label(): string
    {
        return match ($this) {
            self::General => 'General enquiry',
            self::SoftwareEngineering => 'Software engineering',
            self::MobileAppDevelopment => 'Mobile application development',
            self::CloudDevops => 'Cloud engineering and DevOps',
            self::Cybersecurity => 'Cybersecurity',
            self::AiData => 'AI and data solutions',
            self::DigitalTransformation => 'Digital transformation',
            self::ManagedServices => 'Managed technical services',
            self::Procurement => 'Procurement',
            self::Partnership => 'Partnership opportunities',
        };
    }

    /** The service slug this category relates to, if any (same values as Service::APPROVED_SLUGS). */
    public function serviceSlug(): ?string
    {
        return in_array($this, [self::General, self::Procurement, self::Partnership], true) ? null : $this->value;
    }

    /** @return array<string,string> */
    public static function options(): array
    {
        return array_combine(array_map(fn (self $c) => $c->value, self::cases()), array_map(fn (self $c) => $c->label(), self::cases()));
    }
}
