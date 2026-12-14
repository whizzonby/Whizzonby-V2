import { LogoLink } from "@/components/brand/logo"
import { Container } from "@/components/layout"
import { DesktopNav } from "@/components/navigation/desktop-nav"
import { MobileNav } from "@/components/navigation/mobile-nav"
import type { NavItem } from "@/types/api"

/**
 * Corporate header. Navigation items come only from the CMS (published pages and safe
 * URLs), so unfinished routes are never linked. With no published items, the header shows
 * just the logo.
 */
export function SiteHeader({ items, brand }: { items: NavItem[]; brand: string }) {
  return (
    <header className="sticky top-0 z-40 border-b border-border bg-background">
      <Container className="flex h-18 items-center justify-between gap-6">
        <LogoLink alt={brand} />
        <DesktopNav items={items} />
        <MobileNav items={items} brand={brand} />
      </Container>
    </header>
  )
}
