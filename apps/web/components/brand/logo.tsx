import Image from "next/image"
import Link from "next/link"

import { cn } from "@/lib/utils"

/**
 * The existing Whizzonby logo (violet mark and wordmark), used as supplied.
 * Per the brand decision recorded in docs/design/BRAND_GUIDELINES.md, it is the only violet element.
 * Source files: brand-assets/source/. The intrinsic size is 414×100.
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
      priority={priority}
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
