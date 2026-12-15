<?php

namespace App\Modules\Portfolio;

/** What a project image is. Diagrams carry a title, text description and version. */
enum MediaKind: string
{
    case DesktopScreenshot = 'desktop_screenshot';
    case MobileScreenshot = 'mobile_screenshot';
    case Diagram = 'diagram';
    case Logo = 'logo';
    case Photo = 'photo';

    public function label(): string
    {
        return match ($this) {
            self::DesktopScreenshot => 'Desktop screenshot',
            self::MobileScreenshot => 'Mobile screenshot',
            self::Diagram => 'Architecture diagram',
            self::Logo => 'Logo',
            self::Photo => 'Photograph',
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
