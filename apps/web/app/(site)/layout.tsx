import { cacheLife } from "next/cache"

import { PageWrapper } from "@/components/layout"
import { SiteFooter } from "@/components/navigation/site-footer"
import { SiteHeader } from "@/components/navigation/site-header"
import { brandName, getNavigation, getSiteSettings } from "@/lib/site-data"

/** Copyright year, cached daily so prerendering doesn't read the clock on every request. */
async function currentYear(): Promise<number> {
  "use cache"
  cacheLife("days")
  return new Date().getUTCFullYear()
}

/** Public website shell: header, main content and footer. */
export default async function SiteLayout({ children }: LayoutProps<"/">) {
  const [settings, navigation, year] = await Promise.all([getSiteSettings(), getNavigation(), currentYear()])
  const brand = brandName(settings)

  return (
    <div className="flex min-h-dvh flex-col">
      <SiteHeader items={navigation.header} brand={brand} />
      <PageWrapper>{children}</PageWrapper>
      <SiteFooter settings={settings} items={navigation.footer} brand={brand} year={year} />
    </div>
  )
}
