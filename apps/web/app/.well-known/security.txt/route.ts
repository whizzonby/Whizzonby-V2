import { getSecurityContact } from "@/lib/site-data"
import { env } from "@/lib/env"

/**
 * RFC 9116 security.txt. Published ONLY when a security contact has been verified and made
 * public in the admin panel; otherwise 404, so an invented contact is never published.
 */
export async function GET(): Promise<Response> {
  const contact = await getSecurityContact()
  if (!contact) {
    return new Response("Not found\n", { status: 404, headers: { "Content-Type": "text/plain; charset=utf-8" } })
  }

  const expires = new Date(Date.now() + 180 * 24 * 60 * 60 * 1000).toISOString()
  const body = [
    `Contact: ${contact.contact}`,
    `Expires: ${expires}`,
    "Preferred-Languages: en",
    `Canonical: ${env.siteUrl}/.well-known/security.txt`,
    "",
  ].join("\n")

  return new Response(body, { headers: { "Content-Type": "text/plain; charset=utf-8", "Cache-Control": "public, max-age=3600" } })
}
