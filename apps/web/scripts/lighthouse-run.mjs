/**
 * Lighthouse lab measurements (Sprint 4 §3.6, §45). Runs each page several times and records the
 * median run, in the same summary format as Sprint 3, so results are comparable.
 *
 *   CHROME_PATH=.../chrome.exe node scripts/lighthouse-run.mjs <outDir> <preset: mobile|desktop> <runs> <page> [page...]
 *
 * Pages are given without a leading slash ("" for the home page), because Git Bash rewrites
 * "/path" arguments. Uses Lighthouse 12 via npx, default settings (simulated throttling for
 * mobile): nothing is tuned to improve the score.
 */
import { execFileSync } from "node:child_process"
import { mkdirSync, readFileSync, rmSync, writeFileSync } from "node:fs"
import path from "node:path"

const [outDir, preset = "mobile", runsArg = "3", ...pages] = process.argv.slice(2)
const runs = Number(runsArg)
const base = process.env.BASE_URL ?? "http://localhost:3100"
mkdirSync(outDir, { recursive: true })

const median = (xs) => [...xs].sort((a, b) => a - b)[Math.floor(xs.length / 2)]
const summaries = []

for (const raw of pages) {
  const page = `/${raw.replace(/^\/+/, "")}`
  const name = `${preset}-${page === "/" ? "home" : page.slice(1).replaceAll("/", "-")}`
  const results = []
  for (let i = 0; i < runs; i++) {
    const file = path.join(outDir, `${name}-run${i}.json`)
    const args = ["-y", "lighthouse@12.8.2", base + page, "--quiet", "--output=json", `--output-path="${file}"`,
      "--chrome-flags=\"--headless=new --no-sandbox\"", "--only-categories=performance,accessibility,best-practices,seo"]
    if (preset === "desktop") args.push("--preset=desktop")
    // Lighthouse occasionally fails to record the trace (NO_NAVSTART) on Windows. A failed run is
    // retried (up to three attempts) and never counted; successful runs are never discarded.
    let report = null
    for (let attempt = 1; attempt <= 3 && !report; attempt++) {
      try {
        execFileSync("npx", args, { stdio: "inherit", shell: true })
      } catch {
        // The JSON is usually still written; it is checked below.
      }
      try {
        const parsed = JSON.parse(readFileSync(file, "utf8"))
        if (!parsed.runtimeError && parsed.categories.performance.score !== null) report = parsed
        else console.warn(`[lighthouse] ${page} run ${i}: ${parsed.runtimeError?.code ?? "no performance score"}, retrying`)
      } catch {
        console.warn(`[lighthouse] ${page} run ${i}: no report, retrying`)
      }
    }
    if (!report) throw new Error(`Lighthouse failed three times on ${page}`)
    results.push(report)
  }
  const perf = results.map((r) => Math.round(r.categories.performance.score * 100))
  const medIdx = perf.indexOf(median(perf))
  const r = results[medIdx]
  const a = r.audits
  const js = (a["resource-summary"]?.details?.items ?? []).find((x) => x.resourceType === "script")
  const summary = {
    page, preset,
    scores: Object.fromEntries(Object.entries(r.categories).map(([k, c]) => [k, Math.round(c.score * 100)])),
    perf_runs: perf,
    lcp_ms: Math.round(a["largest-contentful-paint"].numericValue),
    cls: Number(a["cumulative-layout-shift"].numericValue.toFixed(3)),
    tbt_ms: Math.round(a["total-blocking-time"].numericValue),
    fcp_ms: Math.round(a["first-contentful-paint"].numericValue),
    js_kb: js ? Math.round(js.transferSize / 1024) : null,
    main_thread_ms: Math.round(a["mainthread-work-breakdown"]?.numericValue ?? 0),
    bootup_ms: Math.round(a["bootup-time"]?.numericValue ?? 0),
  }
  summaries.push(summary)
  // Keep the median report as HTML-equivalent JSON evidence; drop the other runs.
  writeFileSync(path.join(outDir, `${name}.report.json`), JSON.stringify(r))
  for (let i = 0; i < runs; i++) rmSync(path.join(outDir, `${name}-run${i}.json`), { force: true })
  console.log(JSON.stringify(summary))
}
writeFileSync(path.join(outDir, `summary-${preset}.json`), summaries.map((s) => JSON.stringify(s)).join("\n") + "\n")
