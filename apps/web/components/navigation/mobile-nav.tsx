"use client"

import { MenuIcon } from "lucide-react"
import { usePathname } from "next/navigation"
import * as React from "react"

import { Accordion, AccordionContent, AccordionItem, AccordionTrigger } from "@/components/ui/accordion"
import { Button } from "@/components/ui/button"
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle, SheetTrigger } from "@/components/ui/sheet"
import { NavLink } from "@/components/navigation/nav-link"
import type { NavItem } from "@/types/api"

/**
 * Mobile and tablet navigation: a modal side sheet (Radix Dialog, so focus is trapped, Escape
 * closes it and focus returns to the trigger). Child items are expandable sections. The contact
 * call to action stays visible at the bottom. The sheet closes when the route changes.
 */
export function MobileNav({ items, brand }: { items: NavItem[]; brand: string }) {
  const [open, setOpen] = React.useState(false)
  const pathname = usePathname()
  const [lastPath, setLastPath] = React.useState(pathname)

  // Close the sheet when the route changes. State is adjusted during render, not in an effect.
  if (pathname !== lastPath) {
    setLastPath(pathname)
    setOpen(false)
  }

  if (items.length === 0) return null
  const links = items.filter((i) => i.style !== "cta")
  const cta = items.find((i) => i.style === "cta")

  return (
    <Sheet open={open} onOpenChange={setOpen}>
      <SheetTrigger asChild>
        <Button variant="ghost" size="icon" className="lg:hidden" aria-label="Open menu">
          <MenuIcon aria-hidden className="size-6" />
        </Button>
      </SheetTrigger>
      <SheetContent side="right" className="flex w-full max-w-sm flex-col gap-0 rounded-none p-0">
        <SheetHeader className="border-b border-border px-5 py-4">
          <SheetTitle className="type-h5">{brand}</SheetTitle>
          <SheetDescription className="sr-only">Site navigation</SheetDescription>
        </SheetHeader>
        <nav aria-label="Main" className="flex-1 overflow-y-auto px-2 py-3">
          <ul className="flex flex-col">
            {links.map((item) =>
              item.children.length > 0 ? (
                <li key={item.href + item.label}>
                  <Accordion type="single" collapsible>
                    <AccordionItem value={item.label} className="border-0">
                      <AccordionTrigger className="min-h-12 rounded-md px-3 type-nav hover:no-underline">{item.label}</AccordionTrigger>
                      <AccordionContent className="[&_a]:no-underline">
                        <ul className="ml-4 flex flex-col border-l-2 border-violet pl-2">
                          <li>
                            <NavLink item={item} className="flex min-h-11 items-center rounded-md px-3 type-nav font-semibold">
                              All {item.label.toLowerCase()}
                            </NavLink>
                          </li>
                          {item.children.map((child) => (
                            <li key={child.href + child.label}>
                              <NavLink item={child} className="flex min-h-11 items-center rounded-md px-3 type-nav" />
                            </li>
                          ))}
                        </ul>
                      </AccordionContent>
                    </AccordionItem>
                  </Accordion>
                </li>
              ) : (
                <li key={item.href + item.label}>
                  <NavLink item={item} className="flex min-h-12 items-center rounded-md px-3 type-nav hover:bg-muted" />
                </li>
              ),
            )}
          </ul>
        </nav>
        {cta ? (
          <div className="border-t border-border p-5">
            <Button asChild size="lg" className="w-full">
              <NavLink item={cta} />
            </Button>
          </div>
        ) : null}
      </SheetContent>
    </Sheet>
  )
}
