import type { Metadata } from "next"
import Link from "next/link"

import { LogoLink } from "@/components/brand/logo"
import { Container, PageWrapper, Stack } from "@/components/layout"
import { Button } from "@/components/ui/button"

export const metadata: Metadata = { title: "Page not found", robots: { index: false } }

/** Global 404 for URLs outside the (site) route group. */
export default function GlobalNotFound() {
  return (
    <div className="flex min-h-dvh flex-col">
      <header className="border-b border-border">
        <Container className="flex h-18 items-center"><LogoLink /></Container>
      </header>
      <PageWrapper className="py-20">
        <Container size="prose">
          <Stack gap="md">
            <p className="type-eyebrow text-accent-ink">Error 404</p>
            <h1 className="type-h1">Page not found</h1>
            <p className="type-lead text-muted-foreground">The page you were looking for doesn&apos;t exist or may have moved.</p>
            <div><Button asChild><Link href="/">Go to the homepage</Link></Button></div>
          </Stack>
        </Container>
      </PageWrapper>
    </div>
  )
}
