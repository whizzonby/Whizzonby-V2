"use client"

import { ChevronLeftIcon, ChevronRightIcon, ExpandIcon } from "lucide-react"
import * as React from "react"

import { Button } from "@/components/ui/button"
import { Dialog, DialogContent, DialogDescription, DialogTitle } from "@/components/ui/dialog"
import { cn } from "@/lib/utils"
import type { PortfolioImage } from "@/types/portfolio"

/**
 * Screenshot gallery with an accessible enlargement dialog (spec §13 section 10, §43):
 * - every thumbnail is a real <button> with a descriptive name;
 * - the dialog traps focus, closes with Escape and returns focus to the thumbnail (Radix);
 * - Previous / Next buttons and the arrow keys move between images, with a live position label;
 * - captions are visible, not only in alt text;
 * - no autoplay or motion (respects reduced motion by having none).
 * Images are plain <img> elements: the dialog shows the original, and preview images must not
 * pass through the image optimiser.
 */
export function Gallery({ images, label = "Screenshots" }: { images: PortfolioImage[]; label?: string }) {
  const [open, setOpen] = React.useState<number | null>(null)
  const opener = React.useRef<HTMLButtonElement | null>(null)
  const count = images.length
  const go = React.useCallback((delta: number) => setOpen((i) => (i === null ? i : (i + delta + count) % count)), [count])

  if (count === 0) return null
  const current = open !== null ? images[open] : null

  return (
    <>
      <ul aria-label={label} className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
        {images.map((img, i) => {
          const mobile = img.kind === "mobile_screenshot"
          return (
            <li key={img.url} className="flex flex-col gap-3">
              <button
                type="button"
                onClick={(e) => {
                  opener.current = e.currentTarget
                  setOpen(i)
                }}
                className="group relative block overflow-hidden border border-foreground/10 bg-muted text-left focus-visible:outline-3 focus-visible:outline-offset-2"
                aria-label={`Enlarge image ${i + 1} of ${count}: ${img.alt || img.caption || "screenshot"}`}
              >
                <span className={cn("relative block", mobile ? "aspect-[9/16] mx-auto max-h-80" : "aspect-[16/10]")}>
                  {/* eslint-disable-next-line @next/next/no-img-element -- see component note */}
                  <img src={img.url} alt="" loading="lazy" decoding="async" className="absolute inset-0 size-full object-contain" />
                </span>
                <span aria-hidden className="absolute right-2 bottom-2 flex size-8 items-center justify-center bg-navy text-white opacity-90 group-hover:opacity-100">
                  <ExpandIcon className="size-4" />
                </span>
              </button>
              {img.caption ? <p className="type-small text-muted-foreground">{img.caption}</p> : null}
            </li>
          )
        })}
      </ul>

      <Dialog open={open !== null} onOpenChange={(o) => !o && setOpen(null)}>
        <DialogContent
          className="flex max-h-[92vh] w-[min(1200px,calc(100%-2rem))] max-w-none flex-col gap-4 rounded-none bg-background p-4 sm:max-w-none md:p-6"
          onCloseAutoFocus={(e) => {
            // Opened programmatically (no DialogTrigger), so return focus to the thumbnail ourselves.
            e.preventDefault()
            opener.current?.focus()
          }}
          onKeyDown={(e) => {
            if (e.key === "ArrowRight") { e.preventDefault(); go(1) }
            if (e.key === "ArrowLeft") { e.preventDefault(); go(-1) }
          }}
        >
          {current ? (
            <>
              <DialogTitle className="pr-10 type-h5">{current.title ?? current.alt ?? "Screenshot"}</DialogTitle>
              <div className="relative min-h-0 flex-1">
                {/* eslint-disable-next-line @next/next/no-img-element -- see component note */}
                <img src={current.url} alt={current.alt} className="mx-auto max-h-[70vh] w-auto max-w-full object-contain" />
              </div>
              <div className="flex flex-wrap items-center justify-between gap-3">
                <DialogDescription className="type-small text-muted-foreground">
                  {current.caption ?? ""}
                  <span className="sr-only"> Use the left and right arrow keys to move between images.</span>
                </DialogDescription>
                {count > 1 ? (
                  <div className="flex items-center gap-2">
                    <Button type="button" variant="outline" size="sm" onClick={() => go(-1)}>
                      <ChevronLeftIcon aria-hidden className="size-4" />Previous
                    </Button>
                    <span aria-live="polite" className="type-small tabular-nums">{(open ?? 0) + 1} of {count}</span>
                    <Button type="button" variant="outline" size="sm" onClick={() => go(1)}>
                      Next<ChevronRightIcon aria-hidden className="size-4" />
                    </Button>
                  </div>
                ) : null}
              </div>
            </>
          ) : null}
        </DialogContent>
      </Dialog>
    </>
  )
}
