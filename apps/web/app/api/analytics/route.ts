import { NextResponse, type NextRequest } from "next/server"

import { env } from "@/lib/env"

/*
 * Same-origin relay for consented analytics events (Sprint 6 §29). The browser never talks to
 * the API: this route checks the request came from this site, keeps only allowlisted fields,
 * and forwards with the internal token. Always 204 so it reveals nothing; never cached.
 */

const EVENTS = new Set(["page_view", "service_view", "industry_view", "case_study_view", "article_view", "campaign_landing_view", "contact_cta_click"])
const FIELDS = ["event", "path", "referrer", "subject", "utm_source", "utm_medium", "utm_campaign", "utm_content", "utm_term"] as const

const done = () => new NextResponse(null, { status: 204, headers: { "Cache-Control": "no-store" } })

function sameOrigin(req: NextRequest): boolean {
  const site = req.headers.get("sec-fetch-site")
  if (site && site !== "same-origin") return false
  const origin = req.headers.get("origin")
  if (origin && origin !== req.nextUrl.origin && origin !== env.siteUrl) return false
  return true
}

export async function POST(req: NextRequest) {
  if (!sameOrigin(req) || !env.internalApiToken) return done()
  const text = await req.text().catch(() => "")
  if (text.length === 0 || text.length > 2048) return done()
  let input: Record<string, unknown>
  try {
    input = JSON.parse(text) as Record<string, unknown>
  } catch {
    return done()
  }
  if (typeof input.event !== "string" || !EVENTS.has(input.event)) return done()
  const body: Record<string, string> = {}
  for (const f of FIELDS) {
    const v = input[f]
    if (typeof v === "string" && v.length > 0) body[f] = v.slice(0, f === "path" || f === "referrer" ? 300 : 100)
  }

  const ip = req.headers.get("x-forwarded-for")?.split(",")[0]?.trim() || req.headers.get("x-real-ip") || ""
  await fetch(`${env.apiInternalUrl}/api/v1/analytics/events`, {
    method: "POST",
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      "X-Internal-Token": env.internalApiToken,
      ...(/^[0-9a-fA-F:.]{3,45}$/.test(ip) ? { "X-Client-IP": ip } : {}),
    },
    body: JSON.stringify(body),
    cache: "no-store",
    signal: AbortSignal.timeout(3000),
  }).catch(() => undefined)

  return done()
}
