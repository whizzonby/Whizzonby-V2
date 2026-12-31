"use client"

import * as React from "react"

import type { NavItem } from "@/types/api"

type Menu = React.ComponentType<{ items: NavItem[]; descriptions?: Record<string, string> }>

const DESKTOP = "(min-width: 1024px)"

/**
 * Loads the interactive mega-menu only on desktop-width screens (Sprint 4 §3.6). Until then (and
 * always on smaller screens, where the mobile menu is used) the server-rendered link list in
 * `children` is shown. The dynamic import is a separate chunk, so small screens never fetch it.
 *
 * If focus is inside the static links when the menu arrives, the swap waits until focus leaves,
 * so a keyboard user is never pulled out of the navigation.
 */
export function DesktopNavLoader({ items, descriptions, children }: { items: NavItem[]; descriptions?: Record<string, string>; children: React.ReactNode }) {
  const [Menu, setMenu] = React.useState<Menu | null>(null)
  const staticRef = React.useRef<HTMLDivElement>(null)

  React.useEffect(() => {
    const query = window.matchMedia(DESKTOP)
    let cancelled = false
    const load = () => {
      if (!query.matches) return
      void import("@/components/navigation/desktop-nav-menu").then((m) => {
        if (cancelled) return
        const swap = () => setMenu(() => m.DesktopNavMenu)
        const host = staticRef.current
        if (host && host.contains(document.activeElement)) {
          host.addEventListener("focusout", swap, { once: true })
        } else {
          swap()
        }
      })
    }
    load()
    query.addEventListener("change", load)
    return () => {
      cancelled = true
      query.removeEventListener("change", load)
    }
  }, [])

  if (Menu) return <Menu items={items} descriptions={descriptions} />
  return <div ref={staticRef} className="contents">{children}</div>
}
