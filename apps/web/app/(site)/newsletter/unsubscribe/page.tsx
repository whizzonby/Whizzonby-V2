import type { Metadata } from "next"
import Link from "next/link"
import { Suspense } from "react"

import { AccentRule, Eyebrow } from "@/components/editorial"
import { Container } from "@/components/layout"
import { LoadingSkeleton, Message } from "@/components/system"

import { UnsubscribeForm } from "../token-forms"

export const metadata: Metadata = { title: "Unsubscribe", robots: { index: false, follow: false } }

/** Personal newsletter link (Sprint 6 §21): noindex, no-store and no-referrer (next.config.ts), never prerendered with a token. */
export default function Page({ searchParams }: PageProps<"/newsletter/unsubscribe">) {
  return (
    <section aria-labelledby="page-title">
      <Container className="flex max-w-3xl flex-col gap-6 py-12 md:py-16">
        <div className="flex flex-col gap-4"><Eyebrow>Newsletter</Eyebrow><h1 id="page-title" className="type-h1">Unsubscribe from the newsletter</h1></div>
        <AccentRule />
        <Suspense fallback={<LoadingSkeleton lines={3} label="Loading" />}>
          <Body searchParams={searchParams} />
        </Suspense>
      </Container>
    </section>
  )
}

async function Body({ searchParams }: { searchParams: PageProps<"/newsletter/unsubscribe">["searchParams"] }) {
  const sp = await searchParams
  const token = typeof sp.token === "string" && /^[A-Za-z0-9]{1,64}$/.test(sp.token) ? sp.token : null
  if (!token) return <Message tone="warning" title="This link isn't complete">Open the link from your email again, or <Link href="/newsletter" className="underline underline-offset-4">subscribe again</Link>.</Message>
  return <UnsubscribeForm token={token} />
}
