import { Logo } from "@/components/brand/logo"
import { Container } from "@/components/layout"
import { NavLink } from "@/components/navigation/nav-link"
import type { NavItem, PublicSettings } from "@/types/api"

/**
 * Corporate footer. Every company fact shown here (legal name, registration number,
 * registered office, contact details, social profiles) comes from the settings API. It only
 * appears once an administrator has verified and published it. Nothing is hardcoded.
 */
export function SiteFooter({ settings, items, brand, year }: { settings: PublicSettings; items: NavItem[]; brand: string; year: number }) {
  const { legal, contact, company, social } = settings
  const legalLine = [
    legal.legal_name && company.country_of_incorporation ? `${legal.legal_name} is registered in ${company.country_of_incorporation}` : null,
    legal.company_number ? `Company number ${legal.company_number}` : null,
    legal.registered_office ? `Registered office: ${legal.registered_office}` : null,
    legal.vat_number ? `VAT ${legal.vat_number}` : null,
  ].filter(Boolean)

  return (
    <footer className="surface-dark mt-auto">
      <Container className="flex flex-col gap-12 py-14 md:py-16">
        <div className="grid gap-10 md:grid-cols-12">
          <div className="flex flex-col gap-4 md:col-span-5">
            <Logo variant="light-text" alt={brand} className="h-7 self-start" />
            {settings.branding.positioning ? <p className="type-small text-muted-foreground">{settings.branding.positioning}</p> : null}
            {company.description ? <p className="type-small max-w-md text-muted-foreground">{company.description}</p> : null}
          </div>

          {items.length > 0 ? (
            <nav aria-label="Footer" className="md:col-span-4">
              <ul className="grid gap-x-8 gap-y-2 sm:grid-cols-2">
                {items.map((item) => (
                  <li key={item.href + item.label}>
                    <NavLink item={item} className="type-small text-foreground underline-offset-4 hover:underline" />
                  </li>
                ))}
              </ul>
            </nav>
          ) : null}

          {contact.general_email || contact.phone || contact.postal_address ? (
            <address className="flex flex-col gap-2 type-small not-italic md:col-span-3">
              <p className="type-label">Contact</p>
              {contact.general_email ? <a className="underline underline-offset-4" href={`mailto:${contact.general_email}`}>{contact.general_email}</a> : null}
              {contact.phone ? <a className="underline underline-offset-4" href={`tel:${contact.phone.replace(/\s+/g, "")}`}>{contact.phone}</a> : null}
              {contact.postal_address ? <span className="whitespace-pre-line text-muted-foreground">{contact.postal_address}</span> : null}
            </address>
          ) : null}
        </div>

        {social.length > 0 ? (
          <ul aria-label="Social media" className="flex flex-wrap gap-x-6 gap-y-2 type-small">
            {social.map((s) => (
              <li key={s.platform}>
                <a href={s.url} rel="noopener noreferrer me" target="_blank" className="underline underline-offset-4">
                  {s.label}<span className="sr-only"> (opens in a new tab)</span>
                </a>
              </li>
            ))}
          </ul>
        ) : null}

        <div className="flex flex-col gap-2 border-t border-border pt-6 type-caption">
          <p>© {year} {legal.legal_name ?? brand}</p>
          {legalLine.length > 0 ? <p>{legalLine.join(" · ")}</p> : null}
        </div>
      </Container>
    </footer>
  )
}
