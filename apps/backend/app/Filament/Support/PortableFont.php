<?php

namespace App\Filament\Support;

use Filament\Support\Assets\AssetManager;
use Filament\Support\Assets\Css;
use Filament\Support\Assets\Font;

/**
 * Works around a Windows-only Filament bug (Sprint 4 §3.5).
 *
 * Filament\Support\Assets\Font::getStyle() joins the stylesheet's public URL with
 * DIRECTORY_SEPARATOR, so on Windows the admin panel links to "fonts/filament/filament/inter\index.css".
 * When the panel loads that URL from JavaScript the backslash is consumed as an escape, the browser
 * requests ".../interindex.css" (404) and the panel falls back to the system font. On Linux, which
 * production runs, the separator is "/" and nothing goes wrong.
 *
 * Vendor code is left untouched. On Windows only, the registered font assets are swapped for this
 * subclass, which builds the URL with "/". Remove this class when Filament fixes the upstream code.
 */
class PortableFont extends Font
{
    public function getStyle(): Css
    {
        return Css::make($this->getId(), path: $this->getPath().DIRECTORY_SEPARATOR.'index.css')
            ->package($this->getPackage())
            ->relativePublicPath($this->getRelativePublicPath().'/index.css');
    }

    /** Replaces every registered Font with a PortableFont. Call after Filament has registered its assets. */
    public static function install(AssetManager $assets): void
    {
        (new class extends AssetManager
        {
            public function swapFonts(AssetManager $target): void
            {
                foreach ($target->fonts as $package => $fonts) {
                    $target->fonts[$package] = array_map(
                        fn (Font $font) => $font instanceof PortableFont
                            ? $font
                            : PortableFont::make($font->getId(), $font->getPath())->package($font->getPackage()),
                        $fonts,
                    );
                }
            }
        })->swapFonts($assets);
    }
}
