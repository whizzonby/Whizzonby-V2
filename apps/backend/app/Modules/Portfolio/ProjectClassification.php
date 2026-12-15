<?php

namespace App\Modules\Portfolio;

/** Spec §8. Shown publicly with every project so readers can tell an internal product from client work. */
enum ProjectClassification: string
{
    case InternalProduct = 'internal_product';
    case ClientEngagement = 'client_engagement';
    case EngineeringProject = 'engineering_project';
    case ResearchDevelopment = 'research_development';
    case TechnologyPrototype = 'technology_prototype';
    case TechnologyAdaptation = 'technology_adaptation';

    public function label(): string
    {
        return match ($this) {
            self::InternalProduct => 'Internal Product',
            self::ClientEngagement => 'Client Engagement',
            self::EngineeringProject => 'Engineering Project',
            self::ResearchDevelopment => 'Research & Development',
            self::TechnologyPrototype => 'Technology Prototype',
            self::TechnologyAdaptation => 'Technology Adaptation',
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
