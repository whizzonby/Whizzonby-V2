"use client"

import { MenuIcon } from "lucide-react"
import dynamic from "next/dynamic"
import { usePathname } from "next/navigation"
import * as React from "react"

import { Button } from "@/components/ui/button"
import type { NavItem } from "@/types/api"

/*
 * The panel (Radix Dialog + Accordion) is loaded on demand. Its code is prefetched as soon as the
 * visitor points at, focuses or touches the menu button, and loaded at the latest on the first
 * click, so it never competes with the page's first render (Sprint 3 mobile LCP work).
 */
const loadSheet = () => import("./mobile-nav-sheet").then((m) => m.MobileNavSheet)
const MobileNavSheet = dynamic(loadSheet, { ssr: false })

/**
 * Mobile and tablet navigation. The trigger is rendered on the server and works as soon as the
 * page is interactive; the sheet closes when the route changes and returns focus to the trigger.
 */
export function MobileNav({ items, brand }: { items: NavItem[]; brand: string }) {
  const [open, setOpen] = React.useState(false)
  const [requested, setRequested] = React.useState(false)
  const trigger = React.useRef<HTMLButtonElement>(null)
  const pathname = usePathname()
  const [lastPath, setLastPath] = React.useState(pathname)

  // Close the sheet when the route changes. State is adjusted during render, not in an effect.
  if (pathname !== lastPath) {
    setLastPath(pathname)
    setOpen(false)
  }

  if (items.length === 0) return null

  const prefetch = () => {
    void loadSheet()
  }

  return (
    <>
      <Button
        ref={trigger}
        variant="ghost"
        size="icon"
        className="lg:hidden"
        aria-label="Open menu"
        aria-haspopup="dialog"
        aria-expanded={open}
        onPointerEnter={prefetch}
        onFocus={prefetch}
        onTouchStart={prefetch}
        onClick={() => {
          setRequested(true)
          setOpen(true)
        }}
      >
        <MenuIcon aria-hidden className="size-6" />
      </Button>
      {requested ? <MobileNavSheet items={items} brand={brand} open={open} onOpenChange={setOpen} returnFocusTo={trigger} /> : null}
    </>
  )
}
