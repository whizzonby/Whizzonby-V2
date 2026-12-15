import Link from "next/link"

import type { ProjectFacets, ProjectFilters } from "@/types/portfolio"

const FIELDS: Array<{ key: keyof ProjectFacets; label: string; any: string }> = [
  { key: "service", label: "Service", any: "All services" },
  { key: "industry", label: "Industry", any: "All industries" },
  { key: "classification", label: "Project type", any: "All types" },
  { key: "technology", label: "Technology", any: "All technologies" },
  { key: "status", label: "Status", any: "Any status" },
]

/**
 * Portfolio filters (spec §10). A plain GET form: works without JavaScript, every state is a
 * shareable URL, and the browser's own controls give full keyboard and screen-reader support.
 * Only options that have published projects behind them are offered, and a filter is hidden
 * entirely when it couldn't narrow the list. Deliberately simple for a small portfolio.
 */
export function PortfolioFilters({ action, facets, active, total }: { action: string; facets: ProjectFacets; active: ProjectFilters; total: number }) {
  const fields = FIELDS.filter((f) => facets[f.key].length > 1 || active[f.key])
  const hasActive = Object.entries(active).some(([k, v]) => k !== "page" && v)

  return (
    <form method="get" action={action} role="search" aria-label="Filter and search projects" className="flex flex-col gap-5 border-y border-foreground/15 py-6">
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-6">
        <div className="flex min-w-0 flex-col gap-1.5 sm:col-span-2 lg:col-span-2">
          <label htmlFor="filter-q" className="type-small font-semibold">Search projects</label>
          <input
            id="filter-q" name="q" type="search" defaultValue={active.q ?? ""} maxLength={100}
            placeholder="Title or description"
            className="h-11 w-full min-w-0 border border-input bg-background px-3 type-body focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-ring"
          />
        </div>
        {fields.map((f) => (
          <div key={f.key} className="flex min-w-0 flex-col gap-1.5">
            <label htmlFor={`filter-${f.key}`} className="type-small font-semibold">{f.label}</label>
            <select
              id={`filter-${f.key}`} name={f.key} defaultValue={active[f.key] ?? ""}
              className="h-11 w-full min-w-0 border border-input bg-background px-2 type-body focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-ring"
            >
              <option value="">{f.any}</option>
              {facets[f.key].map((o) => <option key={o.value} value={o.value}>{o.label} ({o.count})</option>)}
            </select>
          </div>
        ))}
      </div>
      <div className="flex flex-wrap items-center gap-4">
        <button type="submit" className="inline-flex h-11 items-center bg-navy px-5 type-button text-white hover:bg-navy-900 focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-ring">
          Apply filters
        </button>
        {hasActive ? <Link href={action} className="type-body underline underline-offset-4">Clear filters</Link> : null}
        <p className="type-small text-muted-foreground" aria-live="polite">
          {total === 1 ? "1 project" : `${total} projects`}{hasActive ? " match your filters" : ""}
        </p>
      </div>
    </form>
  )
}
