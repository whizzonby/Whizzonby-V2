import { DownloadIcon, ShieldCheckIcon } from "lucide-react"
import type { Metadata } from "next"
import { cookies } from "next/headers"
import { notFound } from "next/navigation"
import { connection } from "next/server"
import { Suspense } from "react"

import { AccentRule, Eyebrow } from "@/components/editorial"
import { Container } from "@/components/layout"
import { FactTable } from "@/components/procurement"
import { LoadingSkeleton } from "@/components/system"
import { describeAccess, formatBytes, formatDate, isAccessToken } from "@/lib/procurement-data"

import { VerifyAccess } from "./verify-access"

/**
 * Secure document access (Sprint 4 §16). The link's token is validated by proxy.ts before
 * rendering (an invalid, expired or revoked link gets a real 404) and again here.
 * - Never prerendered or cached; noindex, noarchive, no-referrer (next.config.ts headers).
 * - No social metadata: nothing about the document leaks into link previews.
 * - The token never reaches analytics (there are none) or logs written by this app.
 */
export const metadata: Metadata = {
  title: "Secure document access",
  robots: { index: false, follow: false, nocache: true },
  openGraph: null,
  twitter: null,
}

/** One placeholder param lets the route shell prerender; the content is always per request. */
export async function generateStaticParams() {
  return [{ token: "placeholder" }]
}

export default function AccessPage({ params }: PageProps<"/procurement/access/[token]">) {
  return (
    <Suspense fallback={<Container className="py-16"><LoadingSkeleton lines={6} label="Checking your link" /></Container>}>
      <Access params={params} />
    </Suspense>
  )
}

async function Access({ params }: { params: PageProps<"/procurement/access/[token]">["params"] }) {
  await connection()
  const { token } = await params
  if (!isAccessToken(token)) notFound()
  const session = (await cookies()).get("wz_access")?.value ?? null
  const access = await describeAccess(token, session)
  if (!access) notFound()

  const d = access.document
  const canDownload = !access.requires_verification || access.verified

  return (
    <section aria-labelledby="access-title">
      <Container className="flex max-w-3xl flex-col gap-8 py-12 md:py-16">
        <div className="flex flex-col gap-4">
          <Eyebrow>Secure document access</Eyebrow>
          <h1 id="access-title" className="type-h1">{d.title}</h1>
          <AccentRule />
          {d.description ? <p className="type-lead text-muted-foreground">{d.description}</p> : null}
        </div>

        <FactTable
          caption="Document details"
          facts={[
            { label: "Request reference", value: access.reference },
            { label: "Version", value: d.version },
            { label: "Issued", value: formatDate(d.issue_date) },
            { label: "Format", value: `${d.file_type}, ${formatBytes(d.size_bytes)}${d.page_count ? `, ${d.page_count} ${d.page_count === 1 ? "page" : "pages"}` : ""}` },
            { label: "Link expires", value: new Intl.DateTimeFormat("en-GB", { dateStyle: "long", timeStyle: "short", timeZone: "Europe/London" }).format(new Date(access.expires_at)) + " (UK time)" },
            { label: "Downloads remaining", value: access.downloads_remaining === null ? null : String(access.downloads_remaining) },
          ]}
        />

        {canDownload ? (
          <div className="flex flex-col gap-3">
            <a
              href={`/procurement/access/${token}/download`}
              className="inline-flex min-h-12 items-center gap-2 self-start bg-navy px-6 type-button text-white hover:bg-navy-900"
            >
              <DownloadIcon aria-hidden className="size-5" />
              Download the document ({d.file_type})
            </a>
            <p className="type-small text-muted-foreground">Each download is recorded. Please don&apos;t forward this link: anyone holding it can use it until it expires.</p>
          </div>
        ) : (
          <div className="flex flex-col gap-4 border-l-4 border-navy bg-warm p-6">
            <div className="flex items-center gap-3">
              <ShieldCheckIcon aria-hidden className="size-6 text-navy" />
              <h2 className="type-h4">Confirm your email address</h2>
            </div>
            <p className="type-body">
              This document needs an extra check. We&apos;ll send a one-time code to the approved address ({access.recipient_hint}).
            </p>
            <VerifyAccess token={token} />
          </div>
        )}

        <p className="type-small text-muted-foreground">
          This link was issued for a specific request. If you weren&apos;t expecting it, please don&apos;t use it and let us know.
        </p>
      </Container>
    </section>
  )
}
