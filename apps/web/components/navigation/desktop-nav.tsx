import { ChevronDownIcon } from "lucide-react"

import { DesktopNavLoader } from "@/components/navigation/desktop-nav-loader"
import { NavLink } from "@/components/navigation/nav-link"
import type { NavItem } from "@/types/api"

/**
 * Desktop primary navigation (Sprint 4 §3.6).
 *
 * The server renders a plain list of links, visible from the lg breakpoint. It works without
 * JavaScript: section items link to their index page. On desktop-width screens only,
 * DesktopNavLoader then loads the interactive Radix mega-menu (desktop-nav-menu.tsx) and swaps it
 * in, with identical styling. Phones and tablets never download or hydrate the mega-menu code,
 * which was the largest avoidable main-thread cost found in Sprint 3.
 */
export function DesktopNav({ items, descriptions = {} }: { items: NavItem[]; descriptions?: Record<string, string> }) {
  const links = items.filter((i) => i.style !== "cta")
  if (links.length === 0) return null

  return (
    <DesktopNavLoader items={items} descriptions={descriptions}>
      <nav aria-label="Main" className="hidden lg:flex">
        <ul className="flex items-center gap-1">
          {links.map((item) => (
            <li key={item.href + item.label}>
              <NavLink item={item} className="inline-flex h-11 items-center gap-1 rounded-md px-3 type-nav text-foreground hover:bg-foreground/5">
                {item.label}
                {item.children.length > 0 ? <ChevronDownIcon aria-hidden className="size-4" /> : null}
              </NavLink>
            </li>
          ))}
        </ul>
      </nav>
    </DesktopNavLoader>
  )
}
