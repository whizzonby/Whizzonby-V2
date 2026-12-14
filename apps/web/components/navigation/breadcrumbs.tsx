import Link from "next/link"

import { env } from "@/lib/env"
import { jsonLdScript } from "@/lib/seo"

export interface Crumb {
  label: string
  href?: string
}

/**
 * Breadcrumb trail with matching BreadcrumbList structured data.
 * The last crumb is the current page and is not a link.
 */
export function Breadcrumbs({ items }: { items: Crumb[] }) {
  const trail: Crumb[] = [{ label: "Home", href: "/" }, ...items]
  const jsonLd = {
    "@context": "https://schema.org",
    "@type": "BreadcrumbList",
    itemListElement: trail.map((c, i) => ({
      "@type": "ListItem",
      position: i + 1,
      name: c.label,
      ...(c.href ? { item: new URL(c.href, env.siteUrl).toString() } : {}),
    })),
  }

  return (
    <>
      <nav aria-label="Breadcrumb">
        <ol className="flex flex-wrap items-center gap-x-2 gap-y-1 type-small text-muted-foreground">
          {trail.map((c, i) => {
            const last = i === trail.length - 1
            return (
              <li key={`${c.label}-${i}`} className="flex items-center gap-2">
                {last || !c.href ? (
                  <span aria-current={last ? "page" : undefined} className={last ? "text-foreground" : undefined}>{c.label}</span>
                ) : (
                  <Link href={c.href} className="underline underline-offset-4 hover:text-foreground">{c.label}</Link>
                )}
                {!last ? <span aria-hidden>/</span> : null}
              </li>
            )
          })}
        </ol>
      </nav>
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: jsonLdScript(jsonLd) }} />
    </>
  )
}
