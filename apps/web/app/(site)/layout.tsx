import { cacheLife } from "next/cache"
import { Suspense } from "react"

import { PageViewTracker } from "@/components/analytics/track-view"
import { ConsentBanner } from "@/components/consent/consent-banner"
import { PageWrapper } from "@/components/layout"
import { SiteFooter } from "@/components/navigation/site-footer"
import { SiteHeader } from "@/components/navigation/site-header"
import { brandName, getNavigation, getPage, getServices, getSiteSettings } from "@/lib/site-data"

/** Copyright year, cached daily so prerendering doesn't read the clock on every request. */
async function currentYear(): Promise<number> {
  "use cache"
  cacheLife("days")
  return new Date().getUTCFullYear()
}

/** Public website shell: header, main content and footer. */
export default async function SiteLayout({ children }: LayoutProps<"/">) {
  const [settings, navigation, services, year, cookiePolicy] = await Promise.all([getSiteSettings(), getNavigation(), getServices(), currentYear(), getPage("cookies").catch(() => null)])
  const brand = brandName(settings)
  const descriptions = Object.fromEntries(services.map((s) => [`/services/${s.slug}`, s.summary]))

  return (
    <div className="flex min-h-dvh flex-col">
      <SiteHeader items={navigation.header} brand={brand} descriptions={descriptions} />
      <PageWrapper>{children}</PageWrapper>
      <SiteFooter settings={settings} items={navigation.footer} services={services} brand={brand} year={year} />
      {/* Consent and first-party analytics (Sprint 6 §29–§33): client-only, nothing optional runs before a choice. */}
      <ConsentBanner cookiePolicyHref={cookiePolicy ? "/cookies" : null} />
      <Suspense fallback={null}><PageViewTracker /></Suspense>
    </div>
  )
}
