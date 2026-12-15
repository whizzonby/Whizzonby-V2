import Image from "next/image"
import Link from "next/link"

import { cn } from "@/lib/utils"

/**
 * The existing Whizzonby logo (violet mark and wordmark), used as supplied.
 * Brand decisions: docs/design/BRAND_GUIDELINES.md (Sprint 2 adds restrained violet accents that echo the mark).
 * Source files: brand-assets/source/. The intrinsic size is 414×100.
 * "priority" loads the logo eagerly without a preload hint, so it never competes with a page's hero (LCP) image.
 */
export function Logo({
  variant = "dark-text",
  alt = "Whizzonby",
  className,
  priority = false,
}: {
  variant?: "dark-text" | "light-text"
  alt?: string
  className?: string
  priority?: boolean
}) {
  return (
    <Image
      src={`/brand/whizzonby-logo-${variant}.png`}
      alt={alt}
      width={414}
      height={100}
      loading={priority ? "eager" : undefined}
      className={cn("h-8 w-auto", className)}
    />
  )
}

export function LogoLink({ variant, alt, className }: { variant?: "dark-text" | "light-text"; alt?: string; className?: string }) {
  return (
    <Link href="/" className={cn("inline-flex shrink-0 items-center rounded-sm", className)} aria-label={`${alt ?? "Whizzonby"}, home`}>
      <Logo variant={variant} alt="" priority />
    </Link>
  )
}
