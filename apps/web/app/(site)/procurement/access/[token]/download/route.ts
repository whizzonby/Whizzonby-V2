import { cookies } from "next/headers"

import { fetchDocumentFile, isAccessToken } from "@/lib/procurement-data"

/**
 * Streams a restricted document for a valid access link (Sprint 4 §16). The API re-checks the
 * grant, the download limit and (where required) the verified session on every request and
 * records the download. Any failure sends the visitor back to the access page, which explains
 * the state or returns 404 for links that no longer work.
 */
export async function GET(request: Request, { params }: { params: Promise<{ token: string }> }): Promise<Response> {
  const { token } = await params
  if (!isAccessToken(token)) return new Response("Not found", { status: 404, headers: { "Cache-Control": "no-store" } })

  const session = (await cookies()).get("wz_access")?.value
  const file = await fetchDocumentFile(`/procurement/access/${token}/file`, session ? { "X-Access-Session": session } : {})
  if (!file) {
    return new Response(null, {
      status: 303,
      headers: { Location: new URL(`/procurement/access/${token}`, request.url).toString(), "Cache-Control": "no-store", "Referrer-Policy": "no-referrer" },
    })
  }

  return new Response(file.body, {
    status: 200,
    headers: {
      "Content-Type": "application/pdf",
      "Content-Disposition": file.headers.get("content-disposition") ?? "attachment; filename=document.pdf",
      "Cache-Control": "private, no-store, max-age=0",
      "X-Content-Type-Options": "nosniff",
      "X-Robots-Tag": "noindex, nofollow, noarchive",
      "Referrer-Policy": "no-referrer",
      "Content-Security-Policy": "default-src 'none'; sandbox",
    },
  })
}
