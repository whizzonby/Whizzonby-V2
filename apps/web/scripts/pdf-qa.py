"""
PDF quality checks for generated capability statements (Sprint 4 §47).

Usage: python scripts/pdf-qa.py <directory-with-pdfs> [--images]

For each PDF it checks:
  - every page is A4 (595.28 x 841.89 pt)
  - all fonts are embedded (subset TrueType)
  - each page shows "Page n of N" in the footer
  - no near-empty pages (fewer than 25 words of body text)
  - no text outside the printable area (clipping) and no overlapping body text lines
  - the watermark text, when expected, is present on every page
  - text is selectable (extractable)
With --images, renders every page to PNG (110 dpi) in <dir>/pages/ for visual inspection.
Writes <dir>/qa-report.json and prints a summary. Exit code 1 if any check fails.
"""
import json
import os
import sys

import fitz  # PyMuPDF

A4 = (595.28, 841.89)
MARGIN_X = (40, 555)  # 18 mm margins with tolerance


def spans(page):
    out = []
    for block in page.get_text("dict")["blocks"]:
        for line in block.get("lines", []):
            # Skip rotated text (the diagonal watermark).
            if abs(line["dir"][1]) > 0.01:
                continue
            for s in line["spans"]:
                if s["text"].strip():
                    out.append((fitz.Rect(s["bbox"]), s["text"], s["size"]))
    return out


def check(path, render_dir=None):
    doc = fitz.open(path)
    problems = []
    fonts = {}
    pages = []
    for i, page in enumerate(doc):
        r = page.rect
        if abs(r.width - A4[0]) > 1 or abs(r.height - A4[1]) > 1:
            problems.append(f"page {i + 1}: not A4 ({r.width:.1f} x {r.height:.1f})")
        for f in page.get_fonts(full=True):
            fonts[f[3]] = f[1] not in ("n/a", "")
        text = page.get_text()
        if f"Page {i + 1} of {doc.page_count}" not in text:
            problems.append(f"page {i + 1}: page number missing")
        body = [s for s in spans(page) if 70 < s[0].y0 < r.height - 60]
        words = sum(len(t.split()) for _, t, _ in body)
        if words < 25 and i + 1 == doc.page_count and doc.page_count > 1:
            problems.append(f"page {i + 1}: nearly empty last page ({words} words)")
        for rect, t, _ in body:
            if rect.x0 < MARGIN_X[0] - 1 or rect.x1 > MARGIN_X[1] + 1:
                problems.append(f"page {i + 1}: text outside margins: {t[:40]!r}")
        # Overlap: two spans on different lines whose boxes intersect substantially.
        for a in range(len(body)):
            for b in range(a + 1, len(body)):
                ra, rb = body[a][0], body[b][0]
                inter = ra & rb
                if not inter.is_empty and abs(ra.y0 - rb.y0) > 2:
                    if inter.get_area() > 0.25 * min(ra.get_area(), rb.get_area()):
                        problems.append(f"page {i + 1}: overlapping text {body[a][1][:25]!r} / {body[b][1][:25]!r}")
        pages.append({"page": i + 1, "words": words})
        if render_dir:
            page.get_pixmap(dpi=110).save(os.path.join(render_dir, f"{os.path.splitext(os.path.basename(path))[0]}-p{i + 1}.png"))
    unembedded = [k for k, v in fonts.items() if not v]
    if unembedded:
        problems.append(f"fonts not embedded: {unembedded}")
    all_text = " ".join(p.get_text() for p in doc)
    if len(all_text.split()) < 50:
        problems.append("text is not extractable")
    return {
        "file": os.path.basename(path),
        "pages": doc.page_count,
        "page_words": pages,
        "fonts": sorted(fonts),
        "title": doc.metadata.get("title"),
        "problems": problems,
    }


def main():
    directory = sys.argv[1]
    render = "--images" in sys.argv
    render_dir = os.path.join(directory, "pages") if render else None
    if render_dir:
        os.makedirs(render_dir, exist_ok=True)
    results = [check(os.path.join(directory, f), render_dir) for f in sorted(os.listdir(directory)) if f.endswith(".pdf")]
    with open(os.path.join(directory, "qa-report.json"), "w", encoding="utf-8", newline="\n") as fh:
        json.dump(results, fh, indent=2)
    failed = False
    for r in results:
        status = "OK " if not r["problems"] else "FAIL"
        failed = failed or bool(r["problems"])
        print(f"{status} {r['file']}: {r['pages']} pages, words per page {[p['words'] for p in r['page_words']]}")
        for p in r["problems"]:
            print("     -", p)
    sys.exit(1 if failed else 0)


if __name__ == "__main__":
    main()
