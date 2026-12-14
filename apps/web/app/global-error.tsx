"use client"

import "./globals.css"

/** Last-resort error UI, used when the root layout itself fails. It must render its own <html> and <body>. */
export default function GlobalError({ error, retry }: { error: unknown; retry: () => void }) {
  const digest = error instanceof Error && "digest" in error ? String((error as Error & { digest?: string }).digest ?? "") : ""
  return (
    <html lang="en-GB">
      <body>
        <main className="mx-auto flex min-h-dvh max-w-xl flex-col justify-center gap-5 px-6">
          <h1 className="type-h1">Something went wrong</h1>
          <p className="type-lead">The website couldn&apos;t be displayed. Please try again shortly.</p>
          {digest ? <p className="type-caption">Reference: <code>{digest}</code></p> : null}
          <div>
            <button onClick={() => retry()} className="h-11 rounded-md bg-navy px-5 type-button text-white">Try again</button>
          </div>
        </main>
      </body>
    </html>
  )
}
