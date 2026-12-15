"use client"

import * as React from "react"

import { NavLink } from "@/components/navigation/nav-link"
import { Accordion, AccordionContent, AccordionItem, AccordionTrigger } from "@/components/ui/accordion"
import { Button } from "@/components/ui/button"
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from "@/components/ui/sheet"
import type { NavItem } from "@/types/api"

/**
 * The mobile menu panel: a modal side sheet (Radix Dialog: focus is trapped and Escape closes
 * it). Child items are expandable sections and the contact call to action stays at the bottom.
 *
 * Loaded on demand by MobileNav (Sprint 3 performance work): the dialog and accordion code is
 * not needed to render the page, so it is kept off the critical rendering path.
 */
export function MobileNavSheet({
  items, brand, open, onOpenChange, returnFocusTo,
}: {
  items: NavItem[]
  brand: string
  open: boolean
  onOpenChange: (open: boolean) => void
  returnFocusTo: React.RefObject<HTMLButtonElement | null>
}) {
  const links = items.filter((i) => i.style !== "cta")
  const cta = items.find((i) => i.style === "cta")

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent
        side="right"
        className="flex w-full max-w-sm flex-col gap-0 rounded-none p-0"
        // The trigger lives outside this lazily loaded component, so focus is returned explicitly.
        onCloseAutoFocus={(e) => {
          e.preventDefault()
          returnFocusTo.current?.focus()
        }}
      >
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
