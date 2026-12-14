import Link from "next/link"
import * as React from "react"

import type { NavItem } from "@/types/api"

/** Renders a CMS navigation item as an internal Next.js link or a hardened external link. */
export function NavLink({ item, className, children, ...rest }: { item: NavItem; className?: string; children?: React.ReactNode } & Omit<React.ComponentProps<"a">, "href">) {
  const content = children ?? item.label

  if (item.external || item.open_in_new_tab) {
    return (
      <a
        href={item.href}
        className={className}
        {...(item.open_in_new_tab ? { target: "_blank", rel: "noopener noreferrer" } : { rel: "noopener" })}
        {...rest}
      >
        {content}
        {item.open_in_new_tab ? <span className="sr-only"> (opens in a new tab)</span> : null}
      </a>
    )
  }

  return (
    <Link href={item.href} className={className} {...rest}>
      {content}
    </Link>
  )
}
