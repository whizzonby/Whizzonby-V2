<?php

namespace App\Modules\Insights\Enums;

/** One editorial model with layout variations, not a module per type (spec §9). */
enum ArticleType: string
{
    case TechnicalArticle = 'technical_article';
    case EngineeringInsight = 'engineering_insight';
    case IndustryPerspective = 'industry_perspective';
    case PracticalGuide = 'practical_guide';
    case ResearchCommentary = 'research_commentary';
    case CompanyAnnouncement = 'company_announcement';
    case TechnicalTutorial = 'technical_tutorial';
    case TechnologyExplainer = 'technology_explainer';

    public function label(): string
    {
        return match ($this) {
            self::TechnicalArticle => 'Technical article',
            self::EngineeringInsight => 'Engineering insight',
            self::IndustryPerspective => 'Industry perspective',
            self::PracticalGuide => 'Practical guide',
            self::ResearchCommentary => 'Research commentary',
            self::CompanyAnnouncement => 'Company announcement',
            self::TechnicalTutorial => 'Technical tutorial',
            self::TechnologyExplainer => 'Technology explainer',
        };
    }

    /** Structured data type: announcements are BlogPosting, everything else Article. */
    public function schemaType(): string
    {
        return $this === self::CompanyAnnouncement ? 'BlogPosting' : 'Article';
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
