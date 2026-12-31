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
  const close = React.useCallback(() => setOpen(false), [])

  if (items.length === 0) return null

  const prefetch = () => {
    void loadSheet()
  }

  return (
    <>
      {/* Reads the URL in its own Suspense boundary, so the header never blocks prerendering of
          dynamic routes (Sprint 5 §3.2: regenerated pages failed with a blocking-route error). */}
      <React.Suspense fallback={null}>
        <CloseOnRouteChange onChange={close} />
      </React.Suspense>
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

/** Calls onChange whenever the route changes after the first render (closes the open sheet). */
function CloseOnRouteChange({ onChange }: { onChange: () => void }) {
  const pathname = usePathname()
  const first = React.useRef(pathname)
  React.useEffect(() => {
    if (pathname !== first.current) {
      first.current = pathname
      onChange()
    }
  }, [pathname, onChange])
  return null
}
