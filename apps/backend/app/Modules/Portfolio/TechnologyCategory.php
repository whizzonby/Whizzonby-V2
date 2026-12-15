<?php

namespace App\Modules\Portfolio;

/** Spec §31. */
enum TechnologyCategory: string
{
    case Language = 'language';
    case Frontend = 'frontend';
    case Backend = 'backend';
    case Database = 'database';
    case Cloud = 'cloud';
    case DevOps = 'devops';
    case Mobile = 'mobile';
    case AiMl = 'ai_ml';
    case Security = 'security';
    case Integration = 'integration';

    public function label(): string
    {
        return match ($this) {
            self::Language => 'Programming Languages',
            self::Frontend => 'Frontend Frameworks',
            self::Backend => 'Backend Frameworks',
            self::Database => 'Databases',
            self::Cloud => 'Cloud Infrastructure',
            self::DevOps => 'DevOps',
            self::Mobile => 'Mobile Development',
            self::AiMl => 'AI and Machine Learning',
            self::Security => 'Security',
            self::Integration => 'Integration',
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
