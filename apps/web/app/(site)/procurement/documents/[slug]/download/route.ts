import { fetchDocumentFile, isSlug } from "@/lib/procurement-data"

/**
 * Public download of an approved, published "public" document (Sprint 4 §12). The API checks
 * visibility, publication, expiry and security review on every request: a withdrawn document is
 * unavailable immediately. Browsers may cache briefly; shared caches may not.
 */
export async function GET(_request: Request, { params }: { params: Promise<{ slug: string }> }): Promise<Response> {
  const { slug } = await params
  const file = isSlug(slug) ? await fetchDocumentFile(`/procurement/documents/${slug}/file`) : null
  if (!file) return new Response("Document not found", { status: 404, headers: { "Content-Type": "text/plain; charset=utf-8", "Cache-Control": "no-store" } })

  return new Response(file.body, {
    status: 200,
    headers: {
      "Content-Type": "application/pdf",
      "Content-Disposition": file.headers.get("content-disposition") ?? `attachment; filename="${slug}.pdf"`,
      "Cache-Control": "private, max-age=300",
      "X-Content-Type-Options": "nosniff",
      "X-Robots-Tag": "noindex",
      "Content-Security-Policy": "default-src 'none'; sandbox",
    },
  })
}
