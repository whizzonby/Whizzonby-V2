import Image from "next/image"
import Link from "next/link"

import { Eyebrow } from "@/components/editorial"
import { Container, Section } from "@/components/layout"
import { ukDate } from "@/lib/insights-data"
import { cn } from "@/lib/utils"
import type { ApiImage } from "@/types/api"
import type { ArticleBlock, ArticleDetail, ArticleReference, ArticleSummary } from "@/types/insights"

/*
 * Insights components (Sprint 6 §13–§15). All HTML arrives sanitised by the API (inline allowlist:
 * strong, em, code, br, links), and every block type is rendered by a trusted component here;
 * unknown block types are ignored.
 */

const linkStyles = "[&_a]:text-blue [&_a]:underline [&_a]:underline-offset-4 [&_code]:rounded-sm [&_code]:bg-muted [&_code]:px-1 [&_code]:font-mono [&_code]:text-[0.9em] [.surface-dark_&_a]:text-warm"

function InlineHtml({ html, as: Tag = "p", className }: { html: string; as?: "p" | "span" | "div"; className?: string }) {
  return <Tag className={cn(linkStyles, className)} dangerouslySetInnerHTML={{ __html: html }} />
}

function ApiPicture({ image, sizes, priority, className }: { image: ApiImage; sizes: string; priority?: boolean; className?: string }) {
  if (!image.width || !image.height) return null
  return <Image src={image.url} alt={image.alt} width={image.width} height={image.height} sizes={sizes} priority={priority} className={cn("h-auto w-full", className)} />
}

/** Meta line: type, topic, date and reading time (all real values from the published version). */
export function ArticleMeta({ article, className }: { article: ArticleSummary; className?: string }) {
  const published = ukDate(article.published_at)
  return (
    <p className={cn("type-caption flex flex-wrap gap-x-2", className)}>
      <span className="font-semibold text-foreground">{article.type.label}</span>
      {article.primary_topic ? <><span aria-hidden>·</span><span>{article.primary_topic.title}</span></> : null}
      {published && article.published_at ? <><span aria-hidden>·</span><time dateTime={article.published_at}>{published}</time></> : null}
      <span aria-hidden>·</span>
      <span>{article.reading_minutes} min read</span>
    </p>
  )
}

/** One article in a list: a single link (the title) covering the row. */
export function ArticleListItem({ article, as: H = "h3" }: { article: ArticleSummary; as?: "h2" | "h3" }) {
  return (
    <article className="relative flex h-full flex-col gap-3 border-t border-border pt-5">
      <ArticleMeta article={article} />
      <H className="type-h4">
        <Link href={article.href} className="after:absolute after:inset-0 hover:underline hover:underline-offset-4">{article.title}</Link>
      </H>
      {article.summary ? <p className="type-body text-muted-foreground">{article.summary}</p> : null}
    </article>
  )
}

export function ArticleGrid({ articles, as }: { articles: ArticleSummary[]; as?: "h2" | "h3" }) {
  return (
    <ul className="grid gap-x-8 gap-y-10 md:grid-cols-2 lg:grid-cols-3">
      {articles.map((a) => <li key={a.slug}><ArticleListItem article={a} as={as} /></li>)}
    </ul>
  )
}

/** "Related insights" band for service, industry, case study and procurement pages. Renders nothing when empty. */
export function RelatedInsights({ articles, title = "Related insights", id = "related-insights-title", surface = "white" }: {
  articles: ArticleSummary[]; title?: string; id?: string; surface?: "white" | "warm"
}) {
  if (articles.length === 0) return null
  return (
    <Section surface={surface} aria-labelledby={id}>
      <Container className="flex flex-col gap-8">
        <div className="flex flex-wrap items-end justify-between gap-4">
          <div className="flex flex-col gap-4">
            <Eyebrow>Insights</Eyebrow>
            <h2 id={id} className="type-h2">{title}</h2>
          </div>
          <Link href="/insights" className="type-small font-semibold underline underline-offset-4">All insights</Link>
        </div>
        <ArticleGrid articles={articles} />
      </Container>
    </Section>
  )
}

/** Table of contents from the article's level-2 and level-3 headings. */
export function TableOfContents({ toc }: { toc: ArticleDetail["toc"] }) {
  if (toc.length < 2) return null
  return (
    <nav aria-labelledby="toc-title" className="border-l-2 border-border pl-4">
      <h2 id="toc-title" className="type-caption mb-3 font-semibold text-foreground uppercase tracking-wide">On this page</h2>
      <ol className="flex flex-col gap-2 type-small">
        {toc.map((t) => (
          <li key={t.id} className={t.level === 3 ? "pl-4" : undefined}>
            <a href={`#${t.id}`} className="text-muted-foreground hover:text-foreground hover:underline hover:underline-offset-4">{t.text}</a>
          </li>
        ))}
      </ol>
    </nav>
  )
}

const calloutLabel = { note: "Note", warning: "Warning", limitation: "Limitation" } as const

function Block({ block, index }: { block: ArticleBlock; index: number }) {
  switch (block.type) {
    case "heading":
      return block.level === 2
        ? <h2 id={block.id} className="type-h3 mt-6 scroll-mt-24">{block.text}</h2>
        : <h3 id={block.id} className="type-h4 mt-4 scroll-mt-24">{block.text}</h3>
    case "paragraph":
      return <InlineHtml html={block.html} className="type-body" />
    case "list": {
      const L = block.ordered ? "ol" : "ul"
      return (
        <L className={cn("ml-5 flex flex-col gap-2 type-body", block.ordered ? "list-decimal" : "list-disc")}>
          {block.items.map((item, i) => <li key={i} className={linkStyles} dangerouslySetInnerHTML={{ __html: item }} />)}
        </L>
      )
    }
    case "table":
      return (
        // Focusable so keyboard users can scroll wide tables; labelled by the caption.
        <div className="overflow-x-auto" tabIndex={0} role="region" aria-labelledby={block.caption ? `table-${index}` : undefined} aria-label={block.caption ? undefined : "Table"}>
          <table className="w-full border-collapse type-small">
            {block.caption ? <caption id={`table-${index}`} className="mb-2 text-left type-caption">{block.caption}</caption> : null}
            {block.header.length > 0 ? (
              <thead><tr>{block.header.map((h, i) => <th key={i} scope="col" className="border-b-2 border-border px-3 py-2 text-left font-semibold">{h}</th>)}</tr></thead>
            ) : null}
            <tbody>
              {block.rows.map((row, r) => (
                <tr key={r} className="border-b border-border">
                  {row.map((cell, c) => <td key={c} className="px-3 py-2 align-top">{cell}</td>)}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )
    case "code":
      return (
        <figure className="flex flex-col gap-1">
          {block.language ? <figcaption className="type-caption font-mono">{block.language}</figcaption> : null}
          <pre className="overflow-x-auto bg-navy p-4 text-[0.85rem] leading-relaxed text-white" tabIndex={0} aria-label={block.language ? `${block.language} code example` : "Code example"}>
            <code>{block.code}</code>
          </pre>
        </figure>
      )
    case "quote":
      return (
        <figure className="border-l-4 border-teal pl-5">
          <blockquote className="type-lead">{block.text}</blockquote>
          {block.source ? <figcaption className="mt-2 type-small text-muted-foreground">{block.source}</figcaption> : null}
        </figure>
      )
    case "image":
      return (
        <figure className="flex flex-col gap-2">
          <ApiPicture image={{ ...block.image, alt: block.alt }} sizes="(min-width: 1024px) 720px, 100vw" className={block.diagram ? "bg-white p-2" : undefined} />
          {block.caption ? <figcaption className="type-caption">{block.caption}</figcaption> : null}
        </figure>
      )
    case "callout":
      return (
        <aside className={cn("flex flex-col gap-2 border-l-4 p-5", block.variant === "warning" ? "border-warning bg-warning-surface" : "border-teal bg-muted")} aria-label={calloutLabel[block.variant]}>
          <p className="type-small font-semibold">{block.title ?? calloutLabel[block.variant]}</p>
          <InlineHtml html={block.html} className="type-body" />
        </aside>
      )
    case "cta":
      return (
        <div className="flex flex-col gap-3 border-y border-border py-6">
          <p className="type-body">{block.text}</p>
          <p><Link href={block.href} className="type-small font-semibold underline underline-offset-4">{block.label}</Link></p>
        </div>
      )
    default:
      return null
  }
}

export function ArticleBody({ blocks }: { blocks: ArticleBlock[] }) {
  return <div className="prose-measure flex flex-col gap-5">{blocks.map((b, i) => <Block key={i} block={b} index={i} />)}</div>
}

/** Sources and further reading, with access dates. External links open normally (no tracking). */
export function References({ references }: { references: ArticleReference[] }) {
  if (references.length === 0) return null
  return (
    <section aria-labelledby="references-title" className="prose-measure flex flex-col gap-4 border-t border-border pt-8">
      <h2 id="references-title" className="type-h4">References</h2>
      <ol className="ml-5 flex list-decimal flex-col gap-3 type-small">
        {references.map((r, i) => (
          <li key={i}>
            {r.url ? <a href={r.url} rel="noopener noreferrer" className="text-blue underline underline-offset-4">{r.title}</a> : <span>{r.title}</span>}
            {r.publisher ? <span>, {r.publisher}</span> : null}
            {r.accessed_on ? <span className="text-muted-foreground"> (accessed {ukDate(r.accessed_on)})</span> : null}
            {r.note ? <span className="block text-muted-foreground">{r.note}</span> : null}
          </li>
        ))}
      </ol>
    </section>
  )
}

/** Previous / next pagination for listings. */
export function Pager({ page, last, base }: { page: number; last: number; base: string }) {
  if (last <= 1) return null
  const href = (p: number) => (p <= 1 ? base : `${base}?page=${p}`)
  return (
    <nav aria-label="Pages" className="flex items-center gap-4 type-small">
      {page > 1 ? <Link href={href(page - 1)} rel="prev" className="underline underline-offset-4">Previous page</Link> : null}
      <span>Page {page} of {last}</span>
      {page < last ? <Link href={href(page + 1)} rel="next" className="underline underline-offset-4">Next page</Link> : null}
    </nav>
  )
}

export { ApiPicture }
