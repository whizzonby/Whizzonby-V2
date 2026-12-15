<?php

namespace App\Modules\Portfolio;

/** Spec §8. Independent of publication: a prototype can be published as a prototype. */
enum ImplementationStatus: string
{
    case Concept = 'concept';
    case Research = 'research';
    case Prototype = 'prototype';
    case InDevelopment = 'in_development';
    case Beta = 'beta';
    case Implemented = 'implemented';
    case ProductionDeployed = 'production_deployed';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Concept => 'Concept',
            self::Research => 'Research',
            self::Prototype => 'Prototype',
            self::InDevelopment => 'In Development',
            self::Beta => 'Beta',
            self::Implemented => 'Implemented',
            self::ProductionDeployed => 'Production Deployed',
            self::Archived => 'Archived',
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
