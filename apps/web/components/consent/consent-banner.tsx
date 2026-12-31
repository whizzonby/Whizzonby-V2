"use client"

import Link from "next/link"
import * as React from "react"

import { Button } from "@/components/ui/button"
import { CHANGE_EVENT, OPEN_EVENT, readConsent, saveConsent } from "@/lib/consent"

/**
 * Cookie consent banner and settings (Sprint 6 §31–§33). Accept and Reject are equally prominent
 * and one click each; nothing optional runs before a choice. "Cookie settings" in the footer
 * reopens it. A non-modal region at the bottom of the screen: it never blocks the page, never
 * shifts layout, and keyboard focus moves into it only when the visitor opens it.
 */
function subscribe(onChange: () => void): () => void {
  window.addEventListener(CHANGE_EVENT, onChange)
  return () => window.removeEventListener(CHANGE_EVENT, onChange)
}

export function ConsentBanner({ cookiePolicyHref }: { cookiePolicyHref: string | null }) {
  // Shown until a choice exists for the current version (read from the cookie, not stored in state).
  const needsChoice = React.useSyncExternalStore(subscribe, () => readConsent() === null, () => false)
  const [reopened, setReopened] = React.useState(false)
  const [details, setDetails] = React.useState(false)
  const [analytics, setAnalytics] = React.useState(false)
  const [marketing, setMarketing] = React.useState(false)
  const headingRef = React.useRef<HTMLHeadingElement>(null)
  const returnFocus = React.useRef<HTMLElement | null>(null)
  const open = needsChoice || reopened

  React.useEffect(() => {
    const onOpen = () => {
      const c = readConsent()
      setAnalytics(c?.analytics ?? false)
      setMarketing(c?.marketing ?? false)
      returnFocus.current = document.activeElement as HTMLElement | null
      setDetails(true)
      setReopened(true)
      requestAnimationFrame(() => headingRef.current?.focus())
    }
    window.addEventListener(OPEN_EVENT, onOpen)
    return () => window.removeEventListener(OPEN_EVENT, onOpen)
  }, [])

  const close = () => {
    setReopened(false)
    setDetails(false)
    returnFocus.current?.focus?.()
  }

  const finish = (choice: { analytics: boolean; marketing: boolean }) => {
    saveConsent(choice)
    close()
  }

  React.useEffect(() => {
    if (!open) return
    const onKey = (e: KeyboardEvent) => { if (e.key === "Escape" && readConsent() !== null) close() }
    window.addEventListener("keydown", onKey)
    return () => window.removeEventListener("keydown", onKey)
  }, [open])

  if (!open) return null

  return (
    <section
      role="region"
      aria-labelledby="consent-title"
      className="fixed inset-x-0 bottom-0 z-50 border-t-2 border-navy bg-background shadow-[0_-8px_24px_rgba(16,36,58,0.12)]"
    >
      <div className="mx-auto flex max-h-[80dvh] max-w-6xl flex-col gap-4 overflow-y-auto px-4 py-5 md:px-8">
        <h2 id="consent-title" ref={headingRef} tabIndex={-1} className="type-h5 focus:outline-none">Cookies on this website</h2>
        <p className="type-small max-w-3xl">
          We use essential cookies to make this site work. With your permission we&apos;d also like to count page visits (analytics) and remember
          which campaign link brought you here (marketing), to understand what is useful. We don&apos;t use advertising cookies or share this with
          advertisers.{cookiePolicyHref ? <> <Link href={cookiePolicyHref} className="underline underline-offset-4">Read the cookie policy</Link>.</> : null}
        </p>

        {details ? (
          <fieldset className="flex flex-col gap-4 border-y border-border py-4">
            <legend className="sr-only">Cookie categories</legend>
            <div className="flex flex-col gap-1">
              <p className="type-small font-semibold">Essential <span className="font-normal text-muted-foreground">(always on)</span></p>
              <p className="type-caption">Remember this choice and protect forms against abuse.</p>
            </div>
            <label className="flex items-start gap-3">
              <input type="checkbox" checked={analytics} onChange={(e) => setAnalytics(e.target.checked)} className="mt-1 size-5 accent-navy" />
              <span className="flex flex-col gap-1">
                <span className="type-small font-semibold">Analytics</span>
                <span className="type-caption">Count page and article views on our own servers. No identifiers, no third parties, kept in aggregate.</span>
              </span>
            </label>
            <label className="flex items-start gap-3">
              <input type="checkbox" checked={marketing} onChange={(e) => setMarketing(e.target.checked)} className="mt-1 size-5 accent-navy" />
              <span className="flex flex-col gap-1">
                <span className="type-small font-semibold">Marketing</span>
                <span className="type-caption">Remember the campaign link that brought you here, for this browser session only, so an enquiry can be matched to it.</span>
              </span>
            </label>
          </fieldset>
        ) : null}

        <div className="flex flex-wrap gap-3">
          {details ? (
            <>
              <Button type="button" variant="primary" onClick={() => finish({ analytics, marketing })}>Save my choices</Button>
              <Button type="button" variant="outline" onClick={() => finish({ analytics: true, marketing: true })}>Accept all</Button>
              <Button type="button" variant="outline" onClick={() => finish({ analytics: false, marketing: false })}>Reject all</Button>
            </>
          ) : (
            <>
              <Button type="button" variant="primary" onClick={() => finish({ analytics: true, marketing: true })}>Accept optional cookies</Button>
              <Button type="button" variant="primary" onClick={() => finish({ analytics: false, marketing: false })}>Reject optional cookies</Button>
              <Button type="button" variant="link" onClick={() => setDetails(true)}>Choose cookies</Button>
            </>
          )}
        </div>
      </div>
    </section>
  )
}

/** Footer link that reopens the settings. */
export function CookieSettingsLink({ className }: { className?: string }) {
  return (
    <button type="button" className={className} onClick={() => window.dispatchEvent(new Event(OPEN_EVENT))}>
      Cookie settings
    </button>
  )
}
