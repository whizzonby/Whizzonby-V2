import type { Metadata } from "next"
import { notFound } from "next/navigation"

import { ProductView } from "@/components/portfolio/views"
import { env } from "@/lib/env"
import { getProduct, getProducts } from "@/lib/portfolio-data"
import { jsonLdScript, pageMetadata } from "@/lib/seo"

/**
 * Lets this route block on params. Without it, after a revalidation Next.js regenerated a
 * fallback shell with unknown params and every request to the route returned 500 (Sprint 5
 * §3.2). Concrete paths still prerender, so redirects and 404s keep their status codes.
 */
export const instant = false

export async function generateStaticParams() {
  const products = await getProducts()
  return products.length > 0 ? products.map((p) => ({ slug: p.slug })) : [{ slug: "none" }]
}

export async function generateMetadata({ params }: PageProps<"/products/[slug]">): Promise<Metadata> {
  const { slug } = await params
  const p = await getProduct(slug)
  if (!p) return { title: "Product not found", robots: { index: false } }
  return pageMetadata({ title: p.seo?.title ?? p.name, description: p.seo?.description ?? p.summary ?? undefined, path: p.href })
}

const OS: Record<string, string> = { web: "Web", ios: "iOS", android: "Android", desktop: "Desktop" }

export default async function ProductPage({ params }: PageProps<"/products/[slug]">) {
  const { slug } = await params
  const product = await getProduct(slug)
  if (!product) notFound()

  // SoftwareApplication without ratings, prices, offers or download counts (never invented).
  const ld = {
    "@context": "https://schema.org",
    "@type": "SoftwareApplication",
    name: product.name,
    description: product.summary ?? undefined,
    applicationCategory: product.category ?? undefined,
    operatingSystem: product.platforms.map((p) => OS[p.value]).filter(Boolean).join(", ") || undefined,
    url: `${env.siteUrl}${product.href}`,
    publisher: { "@type": "Organization", name: "Whizzonby", url: env.siteUrl },
  }

  return (
    <>
      <ProductView product={product} />
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: jsonLdScript(ld) }} />
    </>
  )
}
