/** First focusable element on every page (WCAG 2.4.1 Bypass Blocks). */
export function SkipLink({ href = "#main-content" }: { href?: string }) {
  return (
    <a
      href={href}
      className="sr-only z-50 rounded-md bg-navy px-4 py-3 type-button text-white focus:not-sr-only focus:fixed focus:top-3 focus:left-3"
    >
      Skip to main content
    </a>
  )
}
