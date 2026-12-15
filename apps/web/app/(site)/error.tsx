"use client"

import { Container, Section, Stack } from "@/components/layout"
import { Button } from "@/components/ui/button"

/**
 * Route-level error page. Shows a generic message only: no stack trace, error message or
 * internals. The digest lets support match the incident to server logs.
 */
export default function ErrorPage({ error, retry }: { error: unknown; retry: () => void }) {
  const digest = error instanceof Error && "digest" in error ? String((error as Error & { digest?: string }).digest ?? "") : ""
  return (
    <Section spacing="spacious">
      <Container size="prose">
        <Stack gap="md">
          <p className="type-eyebrow text-accent-ink">Something went wrong</p>
          <h1 className="type-h1">We couldn&apos;t load this page</h1>
          <p className="type-lead text-muted-foreground">Please try again. If the problem continues, try again later.</p>
          {digest ? <p className="type-caption">Reference: <code>{digest}</code></p> : null}
          <div><Button onClick={() => retry()}>Try again</Button></div>
        </Stack>
      </Container>
    </Section>
  )
}
