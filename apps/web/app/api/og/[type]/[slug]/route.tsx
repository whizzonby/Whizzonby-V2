import { ImageResponse } from "next/og"

import { getArticle, getLandingPage } from "@/lib/insights-data"

/*
 * Generated 1200 × 630 sharing image (Sprint 6 §45) for articles and campaign pages without
 * their own image. Text comes only from the published record looked up by slug, never from the
 * query string, so the endpoint can't be used to put arbitrary words on this domain. Brand
 * colours: navy and teal; the violet logo is not redrawn here.
 */

export async function GET(_req: Request, { params }: { params: Promise<{ type: string; slug: string }> }) {
  const { type, slug } = await params
  let title: string | null = null
  let label = "Whizzonby"
  if (type === "article") {
    const a = await getArticle(slug).catch(() => null)
    if (a) { title = a.title; label = a.primary_topic?.title ?? a.type.label }
  } else if (type === "campaign") {
    const p = await getLandingPage(slug).catch(() => null)
    if (p) { title = p.content.hero.headline ?? p.title; label = p.content.hero.eyebrow ?? "Whizzonby" }
  }
  if (!title) return new Response("Not found", { status: 404, headers: { "Cache-Control": "no-store" } })

  return new ImageResponse(
    (
      <div style={{ width: "100%", height: "100%", display: "flex", flexDirection: "column", justifyContent: "space-between", background: "#10243a", color: "#ffffff", padding: "72px 80px", fontFamily: "sans-serif" }}>
        <div style={{ display: "flex", fontSize: 28, letterSpacing: 2, textTransform: "uppercase", color: "#7fd3cf" }}>{label}</div>
        <div style={{ display: "flex", fontSize: title.length > 70 ? 56 : 68, fontWeight: 700, lineHeight: 1.12, maxWidth: 1000 }}>{title}</div>
        <div style={{ display: "flex", alignItems: "center", gap: 20 }}>
          <div style={{ width: 96, height: 6, background: "#2bb3ac" }} />
          <div style={{ fontSize: 30, fontWeight: 600 }}>Whizzonby</div>
        </div>
      </div>
    ),
    { width: 1200, height: 630, headers: { "Cache-Control": "public, max-age=3600, s-maxage=3600" } },
  )
}
