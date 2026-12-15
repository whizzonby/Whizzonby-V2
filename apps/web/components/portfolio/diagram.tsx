import type { PortfolioImage } from "@/types/portfolio"

/**
 * An approved architecture diagram (spec §14). Rendered through <img>, where browsers never
 * execute SVG scripts (the upload is also sanitised server-side and served with a sandboxing
 * CSP). The full text description is always available for people who can't see the diagram.
 */
export function DiagramFigure({ diagram, index }: { diagram: PortfolioImage; index: number }) {
  const descId = `diagram-desc-${index}`
  return (
    <figure className="flex flex-col gap-4">
      <div className="overflow-x-auto border border-foreground/15 bg-background p-4">
        {/* eslint-disable-next-line @next/next/no-img-element -- SVG diagrams are rendered as images, never inline */}
        <img
          src={diagram.url}
          alt={diagram.title ? `Architecture diagram: ${diagram.title}` : diagram.alt}
          aria-describedby={diagram.description ? descId : undefined}
          loading="lazy"
          className="mx-auto h-auto max-w-full min-w-[36rem] md:min-w-0"
        />
      </div>
      <figcaption className="flex flex-col gap-2">
        <span className="type-h6">
          {diagram.title ?? "Architecture diagram"}
          {diagram.version ? <span className="ml-2 font-normal text-muted-foreground">({diagram.version})</span> : null}
        </span>
        {diagram.caption ? <span className="type-small text-muted-foreground">{diagram.caption}</span> : null}
        {diagram.description ? (
          <details className="border-l-2 border-violet pl-4">
            <summary className="cursor-pointer type-small font-semibold">Text description of this diagram</summary>
            <p id={descId} className="mt-2 type-small whitespace-pre-line">{diagram.description}</p>
          </details>
        ) : null}
        <a href={diagram.url} className="self-start type-small text-blue underline underline-offset-4">Open the diagram at full size</a>
      </figcaption>
    </figure>
  )
}
