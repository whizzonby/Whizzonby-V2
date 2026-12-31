"use client"

import { usePathname, useSearchParams } from "next/navigation"
import * as React from "react"

import { captureAttribution } from "@/lib/attribution"
import { CHANGE_EVENT, hasConsent } from "@/lib/consent"

/*
 * First-party analytics (Sprint 6 §29–§30). Only with analytics consent; only allowlisted event
 * names; no identifiers, cookies, fingerprinting or session recording. Events go to this site's
 * own /api/analytics route (same origin), which relays them to the API. Excluded paths are
 * dropped here and again on the server.
 */

type ClientEvent = "page_view" | "service_view" | "industry_view" | "case_study_view" | "article_view" | "campaign_landing_view" | "contact_cta_click"

const EXCLUDED = [/^\/preview(\/|$)/, /^\/procurement\/access(\/|$)/, /^\/newsletter\/(confirm|preferences|unsubscribe)/, /^\/dev(\/|$)/, /^\/__invalid-link/]

function send(event: ClientEvent, subject?: string): void {
  if (!hasConsent("analytics")) return
  const { pathname, search } = window.location
  if (EXCLUDED.some((r) => r.test(pathname))) return
  const params = new URLSearchParams(search)
  const body: Record<string, string> = { event, path: pathname }
  if (subject) body.subject = subject
  // Referrer host only, and only from another site (the server keeps just the host).
  if (document.referrer) {
    try {
      const ref = new URL(document.referrer)
      if (ref.host !== window.location.host) body.referrer = ref.origin
    } catch { /* ignore malformed referrer */ }
  }
  for (const k of ["utm_source", "utm_medium", "utm_campaign", "utm_content", "utm_term"]) {
    const v = params.get(k)
    if (v) body[k] = v.slice(0, 100)
  }
  const payload = JSON.stringify(body)
  if (navigator.sendBeacon?.("/api/analytics", new Blob([payload], { type: "application/json" }))) return
  void fetch("/api/analytics", { method: "POST", headers: { "Content-Type": "application/json" }, body: payload, keepalive: true, credentials: "omit" }).catch(() => undefined)
}

/** Records one page view per client-side navigation, and captures campaign attribution. */
export function PageViewTracker() {
  const pathname = usePathname()
  const search = useSearchParams()
  const last = React.useRef<string | null>(null)

  React.useEffect(() => {
    const key = `${pathname}?${search.toString()}`
    if (last.current === key) return
    last.current = key
    captureAttribution(pathname, `?${search.toString()}`)
    send("page_view")
  }, [pathname, search])

  // A visitor who accepts on their first page still has that page counted once.
  React.useEffect(() => {
    const onChange = () => {
      captureAttribution(window.location.pathname, window.location.search)
      send("page_view")
    }
    window.addEventListener(CHANGE_EVENT, onChange, { once: true })
    return () => window.removeEventListener(CHANGE_EVENT, onChange)
  }, [])

  return null
}

/** A content-specific view (article, service, industry, case study, campaign page). */
export function TrackView({ event, subject }: { event: Exclude<ClientEvent, "page_view" | "contact_cta_click">; subject: string }) {
  React.useEffect(() => {
    send(event, subject)
  }, [event, subject])
  return null
}
