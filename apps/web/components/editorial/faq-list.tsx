import { Accordion, AccordionContent, AccordionItem, AccordionTrigger } from "@/components/ui/accordion"
import { jsonLdScript } from "@/lib/seo"

/**
 * FAQ accordion (Radix: Enter/Space toggles, aria-expanded exposed). Optionally emits
 * FAQPage structured data. Only use that for genuine questions and answers shown on the page.
 */
export function FaqList({ items, structuredData = false }: { items: Array<{ question: string; answer: string }>; structuredData?: boolean }) {
  if (items.length === 0) return null
  return (
    <>
      <Accordion type="multiple" className="border-t border-foreground/15">
        {items.map((f, i) => (
          <AccordionItem key={f.question} value={`faq-${i}`} className="border-b border-foreground/15">
            <AccordionTrigger className="min-h-14 rounded-none py-5 text-left type-h6 hover:no-underline">{f.question}</AccordionTrigger>
            <AccordionContent className="pb-6 type-body text-muted-foreground prose-measure">{f.answer}</AccordionContent>
          </AccordionItem>
        ))}
      </Accordion>
      {structuredData ? (
        <script
          type="application/ld+json"
          dangerouslySetInnerHTML={{
            __html: jsonLdScript({
              "@context": "https://schema.org",
              "@type": "FAQPage",
              mainEntity: items.map((f) => ({ "@type": "Question", name: f.question, acceptedAnswer: { "@type": "Answer", text: f.answer } })),
            }),
          }}
        />
      ) : null}
    </>
  )
}
