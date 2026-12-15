import Link from "next/link"

import { Container, Section, Stack } from "@/components/layout"
import { Button } from "@/components/ui/button"

export default function NotFound() {
  return (
    <Section spacing="spacious">
      <Container size="prose">
        <Stack gap="md">
          <p className="type-eyebrow text-accent-ink">Error 404</p>
          <h1 className="type-h1">Page not found</h1>
          <p className="type-lead text-muted-foreground">
            The page you were looking for doesn&apos;t exist or may have moved. If you typed the address, check that it is spelled correctly.
          </p>
          <div>
            <Button asChild><Link href="/">Go to the homepage</Link></Button>
          </div>
        </Stack>
      </Container>
    </Section>
  )
}
