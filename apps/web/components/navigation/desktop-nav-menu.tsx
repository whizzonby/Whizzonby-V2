"use client"

import { NavigationMenu as NM } from "radix-ui"
import { ArrowRightIcon, ChevronDownIcon } from "lucide-react"

import { NavLink } from "@/components/navigation/nav-link"
import { cn } from "@/lib/utils"
import type { NavItem } from "@/types/api"

/**
 * Desktop primary navigation on Radix NavigationMenu: keyboard support (Tab, arrow keys,
 * Escape), focus management and aria-expanded come from Radix. Items with children open a
 * mega-menu panel. Descriptions (e.g. service summaries) are shown when available.
 */
export function DesktopNavMenu({ items, descriptions = {} }: { items: NavItem[]; descriptions?: Record<string, string> }) {
  const links = items.filter((i) => i.style !== "cta")
  if (links.length === 0) return null

  return (
    <NM.Root aria-label="Main" className="hidden lg:flex" delayDuration={80}>
      <NM.List className="flex items-center gap-1">
        {links.map((item) =>
          item.children.length > 0 ? (
            <NM.Item key={item.href + item.label}>
              <NM.Trigger className="group inline-flex h-11 items-center gap-1 rounded-md px-3 type-nav text-foreground hover:bg-foreground/5 data-[state=open]:bg-foreground/5">
                {item.label}
                <ChevronDownIcon aria-hidden className="size-4 transition-transform duration-150 group-data-[state=open]:rotate-180" />
              </NM.Trigger>
              <NM.Content className="w-full">
                <MegaPanel item={item} descriptions={descriptions} />
              </NM.Content>
            </NM.Item>
          ) : (
            <NM.Item key={item.href + item.label}>
              <NM.Link asChild>
                <NavLink item={item} className="inline-flex h-11 items-center rounded-md px-3 type-nav text-foreground hover:bg-foreground/5" />
              </NM.Link>
            </NM.Item>
          ),
        )}
      </NM.List>
      {/* Anchored to the full-width sticky header (the nav root is static), so the panel never overflows the viewport. */}
      <div className="absolute inset-x-0 top-full flex justify-center px-10">
        <NM.Viewport data-slot="mega-viewport" className="mt-2 w-full max-w-[60rem] origin-top overflow-hidden border border-border border-t-2 border-t-violet bg-popover text-popover-foreground shadow-[0_12px_32px_rgba(16,36,58,0.12)]" />
      </div>
    </NM.Root>
  )
}

function MegaPanel({ item, descriptions }: { item: NavItem; descriptions: Record<string, string> }) {
  const described = item.children.some((c) => descriptions[c.href])
  return (
    <div className="grid gap-8 p-7 md:grid-cols-[15rem_1fr]">
      <div className="flex flex-col gap-3 border-b border-border pb-6 md:border-r md:border-b-0 md:pr-7 md:pb-0">
        <p className="type-eyebrow text-accent-ink">{item.label}</p>
        <NM.Link asChild>
          <NavLink item={item} className="group inline-flex items-center gap-2 type-small font-semibold text-blue underline underline-offset-4">
            View all {item.label.toLowerCase()}
            <ArrowRightIcon aria-hidden className="size-4 transition-transform group-hover:translate-x-0.5" />
          </NavLink>
        </NM.Link>
      </div>
      <ul className={cn("grid gap-1", described ? "sm:grid-cols-2" : "sm:grid-cols-2")}>
        {item.children.map((child) => (
          <li key={child.href + child.label}>
            <NM.Link asChild>
              <NavLink item={child} className="flex flex-col gap-1 rounded-md px-3 py-3 hover:bg-muted">
                <span className="type-nav font-semibold text-foreground">{child.label}</span>
                {descriptions[child.href] ? (
                  <span className="line-clamp-2 type-small text-muted-foreground">{descriptions[child.href]}</span>
                ) : null}
              </NavLink>
            </NM.Link>
          </li>
        ))}
      </ul>
    </div>
  )
}
