"use client"

import { NavigationMenu as NM } from "radix-ui"
import { ChevronDownIcon } from "lucide-react"

import { NavLink } from "@/components/navigation/nav-link"
import { cn } from "@/lib/utils"
import type { NavItem } from "@/types/api"

/**
 * Desktop primary navigation on Radix NavigationMenu, which handles keyboard support,
 * focus management and aria-expanded.
 *
 * Items with children open a panel: the foundation for the mega menu. Sprint 2 adds
 * the descriptive content (service summaries, featured links) inside the panel.
 */
export function DesktopNav({ items }: { items: NavItem[] }) {
  if (items.length === 0) return null

  return (
    <NM.Root aria-label="Main" className="relative hidden lg:flex" delayDuration={80}>
      <NM.List className="flex items-center gap-1">
        {items.map((item) =>
          item.children.length > 0 ? (
            <NM.Item key={item.href + item.label}>
              <NM.Trigger className="group inline-flex h-11 items-center gap-1 rounded-md px-3 type-nav text-foreground hover:bg-foreground/5 data-[state=open]:bg-foreground/5">
                {item.label}
                <ChevronDownIcon aria-hidden className="size-4 transition-transform duration-150 group-data-[state=open]:rotate-180" />
              </NM.Trigger>
              <NM.Content className="absolute top-full left-0 w-full pt-2">
                <MegaPanel item={item} />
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
      <div className="absolute top-full right-0 flex justify-end">
        <NM.Viewport className="mt-2 w-[min(44rem,calc(100vw-4rem))] origin-top overflow-hidden rounded-md border border-border bg-popover text-popover-foreground shadow-[0_8px_24px_rgba(16,36,58,0.10)]" />
      </div>
    </NM.Root>
  )
}

function MegaPanel({ item }: { item: NavItem }) {
  return (
    <div className="grid gap-8 p-6 md:grid-cols-[14rem_1fr]">
      <div className="flex flex-col gap-3 border-b border-border pb-6 md:border-r md:border-b-0 md:pr-6 md:pb-0">
        <p className="type-eyebrow text-teal">{item.label}</p>
        <NM.Link asChild>
          <NavLink item={item} className="type-small font-semibold text-blue underline underline-offset-4">
            View all {item.label.toLowerCase()}
          </NavLink>
        </NM.Link>
      </div>
      <ul className="grid gap-1 sm:grid-cols-2">
        {item.children.map((child) => (
          <li key={child.href + child.label}>
            <NM.Link asChild>
              <NavLink item={child} className={cn("block rounded-md px-3 py-2.5 type-nav text-foreground hover:bg-muted")} />
            </NM.Link>
          </li>
        ))}
      </ul>
    </div>
  )
}
