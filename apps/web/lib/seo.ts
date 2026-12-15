import type { Metadata } from "next"

import { env } from "@/lib/env"
import type { PublicSettings } from "@/types/api"

interface PageSeo {
  title: string
  description?: string
  path: string
  /** Force noindex for this page, for example previews and utility pages. */
  noindex?: boolean
  /** With noindex: still let crawlers follow links (used for filtered listing URLs). */
  follow?: boolean
  ogImage?: string
}

/** Builds consistent page metadata: title, description, canonical URL, Open Graph and robots. */
export function pageMetadata({ title, description, path, noindex, follow, ogImage }: PageSeo): Metadata {
  const canonical = new URL(path, env.siteUrl).toString()
  const index = env.indexable && !noindex

  return {
    title,
    description,
    alternates: { canonical },
    robots: index ? { index: true, follow: true } : { index: false, follow: Boolean(follow && env.indexable) },
    openGraph: {
      type: "website",
      locale: "en_GB",
      url: canonical,
      title,
      description,
      images: ogImage ? [{ url: ogImage }] : undefined,
    },
    twitter: { card: ogImage ? "summary_large_image" : "summary", title, description },
  }
}

/**
 * Organization structured data. Returns null unless the registered legal name has been
 * verified and published. Address, registration number and contact details are only
 * included when each has been verified individually. Never fabricated.
 */
export function organizationJsonLd(settings: PublicSettings): Record<string, unknown> | null {
  const { legal, contact, social } = settings
  if (!legal.legal_name) return null

  return {
    "@context": "https://schema.org",
    "@type": "Organization",
    name: settings.branding.brand_name ?? legal.legal_name,
    legalName: legal.legal_name,
    url: env.siteUrl,
    logo: new URL("/brand/whizzonby-logo-dark-text.png", env.siteUrl).toString(),
    ...(legal.company_number ? { identifier: { "@type": "PropertyValue", propertyID: "Companies House", value: legal.company_number } } : {}),
    ...(contact.general_email ? { email: contact.general_email } : {}),
    ...(contact.phone ? { telephone: contact.phone } : {}),
    ...(social.length ? { sameAs: social.map((s) => s.url) } : {}),
  }
}

/** Serialises JSON-LD safely for inline <script>: escapes "<" so the data can't break out of the tag. */
export function jsonLdScript(data: Record<string, unknown>): string {
  return JSON.stringify(data).replace(/</g, "\\u003c")
}
