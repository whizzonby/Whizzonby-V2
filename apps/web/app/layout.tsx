import type { Metadata, Viewport } from "next"
import { Inter, Manrope } from "next/font/google"

import { SkipLink } from "@/components/navigation/skip-link"
import { Toaster } from "@/components/ui/sonner"
import { TooltipProvider } from "@/components/ui/tooltip"
import { env } from "@/lib/env"

import "./globals.css"

/*
 * Fonts: Manrope for headings and Inter for body text. Both are SIL Open Font License.
 * next/font downloads them at build time and serves them from this origin, so visitors
 * make no request to Google. See docs/design/BRAND_GUIDELINES.md.
 */
const inter = Inter({ subsets: ["latin"], variable: "--font-inter", display: "swap" })
const manrope = Manrope({ subsets: ["latin"], variable: "--font-manrope", weight: ["600", "700"], display: "swap" })

export const metadata: Metadata = {
  metadataBase: new URL(env.siteUrl),
  title: { default: "Whizzonby", template: "%s | Whizzonby" },
  applicationName: "Whizzonby",
  // Default robots policy: blocked unless this is an explicitly indexable production build.
  robots: env.indexable ? { index: true, follow: true } : { index: false, follow: false, nocache: true },
  formatDetection: { telephone: false, email: false, address: false },
}

export const viewport: Viewport = {
  themeColor: "#10243a",
  width: "device-width",
  initialScale: 1,
}

export default function RootLayout({ children }: LayoutProps<"/">) {
  return (
    <html lang="en-GB" className={`${inter.variable} ${manrope.variable}`}>
      <body>
        <SkipLink />
        <TooltipProvider delayDuration={200}>{children}</TooltipProvider>
        <Toaster />
      </body>
    </html>
  )
}
