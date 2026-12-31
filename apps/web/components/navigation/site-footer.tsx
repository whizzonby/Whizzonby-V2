import Link from "next/link"

import { Logo } from "@/components/brand/logo"
import { CookieSettingsLink } from "@/components/consent/consent-banner"
import { Container } from "@/components/layout"
import { NavLink } from "@/components/navigation/nav-link"
import type { NavItem, PublicSettings, ServiceSummary } from "@/types/api"

const LEGAL_PATHS = new Set(["/privacy", "/cookies", "/terms", "/accessibility"])

/**
 * Corporate footer. Every company fact shown here (legal name, registration number, registered
 * office, contact details, social profiles) comes from the settings API and only appears once
 * an administrator has verified and published it. Legal links appear only when the notice is
 * published. Nothing is hardcoded.
 */
export function SiteFooter({
  settings, items, services, brand, year,
}: { settings: PublicSettings; items: NavItem[]; services: ServiceSummary[]; brand: string; year: number }) {
  const { legal, contact, company, social } = settings
  const companyLinks = items.filter((i) => !LEGAL_PATHS.has(i.href))
  const legalLinks = items.filter((i) => LEGAL_PATHS.has(i.href))
  const legalLine = [
    legal.legal_name && company.country_of_incorporation ? `${legal.legal_name} is registered in ${company.country_of_incorporation}` : null,
    legal.company_number ? `Company number ${legal.company_number}` : null,
    legal.registered_office ? `Registered office: ${legal.registered_office}` : null,
    legal.vat_number ? `VAT ${legal.vat_number}` : null,
  ].filter(Boolean)

  return (
    <footer className="surface-dark mt-auto">
      <Container className="flex flex-col gap-12 py-14 md:py-20">
        <div className="grid gap-12 md:grid-cols-2 lg:grid-cols-12">
          <div className="flex flex-col gap-5 lg:col-span-4">
            <Logo variant="light-text" alt={brand} className="h-7 self-start" />
            <p className="type-small max-w-sm text-muted-foreground">
              {company.description ?? "Technology consulting and engineering: we design, build, secure and operate digital solutions."}
            </p>
            <Link href="/contact" className="type-small font-semibold text-foreground underline decoration-violet-light decoration-2 underline-offset-6 hover:decoration-warm">
              Discuss your project
            </Link>
          </div>

          {services.length > 0 ? (
            <nav aria-labelledby="footer-services" className="lg:col-span-3">
              <p id="footer-services" className="type-eyebrow mb-4 text-accent-ink">Services</p>
              <ul className="flex flex-col gap-2.5">
                {services.map((s) => (
                  <li key={s.slug}>
                    <Link href={`/services/${s.slug}`} className="type-small text-foreground underline-offset-4 hover:underline">{s.title}</Link>
                  </li>
                ))}
              </ul>
            </nav>
          ) : null}

          {companyLinks.length > 0 ? (
            <nav aria-labelledby="footer-company" className="lg:col-span-2">
              <p id="footer-company" className="type-eyebrow mb-4 text-accent-ink">Company</p>
              <ul className="flex flex-col gap-2.5">
                {companyLinks.map((item) => (
                  <li key={item.href + item.label}>
                    <NavLink item={item} className="type-small text-foreground underline-offset-4 hover:underline" />
                  </li>
                ))}
              </ul>
            </nav>
          ) : null}

          <div className="flex flex-col gap-4 lg:col-span-3">
            <p className="type-eyebrow text-accent-ink">Get in touch</p>
            <address className="flex flex-col gap-2.5 type-small not-italic">
              <Link href="/contact" className="text-foreground underline-offset-4 hover:underline">Contact form</Link>
              {contact.general_email ? <a className="underline underline-offset-4" href={`mailto:${contact.general_email}`}>{contact.general_email}</a> : null}
              {contact.procurement_email ? (
                <span>Procurement: <a className="underline underline-offset-4" href={`mailto:${contact.procurement_email}`}>{contact.procurement_email}</a></span>
              ) : null}
              {contact.phone ? <a className="underline underline-offset-4" href={`tel:${contact.phone.replace(/\s+/g, "")}`}>{contact.phone}</a> : null}
              {contact.postal_address ? <span className="whitespace-pre-line text-muted-foreground">{contact.postal_address}</span> : null}
            </address>
            {social.length > 0 ? (
              <ul aria-label="Social media" className="flex flex-wrap gap-x-5 gap-y-2 pt-2 type-small">
                {social.map((s) => (
                  <li key={s.platform}>
                    <a href={s.url} rel="noopener noreferrer me" target="_blank" className="underline underline-offset-4">
                      {s.label}<span className="sr-only"> (opens in a new tab)</span>
                    </a>
                  </li>
                ))}
              </ul>
            ) : null}
          </div>
        </div>

        <div className="flex flex-col gap-3 border-t border-border pt-6 type-caption md:flex-row md:items-start md:justify-between">
          <div className="flex flex-col gap-1">
            <p>© {year} {legal.legal_name ?? brand}</p>
            {legalLine.length > 0 ? <p>{legalLine.join(" · ")}</p> : null}
          </div>
          <nav aria-label="Legal">
            <ul className="flex flex-wrap gap-x-5 gap-y-1">
              {legalLinks.map((item) => (
                <li key={item.href}><NavLink item={item} className="underline-offset-4 hover:underline" /></li>
              ))}
              {/* Always available, so a cookie choice can be changed at any time (Sprint 6 §33). */}
              <li><CookieSettingsLink className="underline-offset-4 hover:underline" /></li>
            </ul>
          </nav>
        </div>
      </Container>
    </footer>
  )
}
