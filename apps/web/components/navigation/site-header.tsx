import { LogoLink } from "@/components/brand/logo"
import { Container } from "@/components/layout"
import { DesktopNav } from "@/components/navigation/desktop-nav"
import { MobileNav } from "@/components/navigation/mobile-nav"
import { NavLink } from "@/components/navigation/nav-link"
import { Button } from "@/components/ui/button"
import type { NavItem } from "@/types/api"

/**
 * Corporate header. Navigation comes only from the CMS (published pages, published services and
 * safe URLs), so unfinished routes are never linked. A navigation item styled "cta" renders
 * as the header button.
 */
export function SiteHeader({ items, brand, descriptions }: { items: NavItem[]; brand: string; descriptions?: Record<string, string> }) {
  const cta = items.find((i) => i.style === "cta")
  return (
    <header className="sticky top-0 z-40 border-b border-border bg-background">
      <Container className="flex h-18 items-center justify-between gap-6">
        <LogoLink alt={brand} />
        <div className="flex items-center gap-3">
          <DesktopNav items={items} descriptions={descriptions} />
          {cta ? (
            <Button asChild size="md" className="hidden sm:inline-flex">
              <NavLink item={cta} />
            </Button>
          ) : null}
          <MobileNav items={items} brand={brand} />
        </div>
      </Container>
    </header>
  )
}
