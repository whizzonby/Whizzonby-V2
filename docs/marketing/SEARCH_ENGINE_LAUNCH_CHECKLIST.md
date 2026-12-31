# Search Engine Launch Checklist

Do these in order at launch. None has been done yet: the site is not deployed, and all environments are `noindex`.

## Before switching indexing on

- [ ] Production deployed with `SITE_ENV=production`; `SITE_URL` is the canonical https origin.
- [ ] Legacy redirects reviewed one by one in SEO → Redirects; only verified moves activated (never "everything to the homepage").
- [ ] SEO → Overview shows no errors; warnings reviewed.
- [ ] Every published page has a sensible search title and description (SEO → Page metadata).
- [ ] Default sharing images chosen (SEO → Social images) or the generated template accepted.
- [ ] Privacy notice and cookie policy published (CMS) and reviewed.
- [ ] Organization structured data shows only verified facts (check the homepage source).
- [ ] At least one Insights article published, so `/insights` and `/newsletter` exist.

## Switch on

- [ ] Set `SITE_INDEXABLE=true` and redeploy; confirm `robots.txt` allows crawling and pages no longer carry `noindex`.
- [ ] Confirm `/sitemap.xml` lists only published, indexable pages.

## Search Console and Bing (owner, needs DNS or HTML verification)

- [ ] Verify the domain property in Google Search Console (DNS TXT record).
- [ ] Submit `/sitemap.xml`.
- [ ] Inspect the homepage, one service page and one article; request indexing.
- [ ] Verify the site in Bing Webmaster Tools (can import from Search Console) and submit the sitemap.

## First four weeks

- [ ] Check Search Console coverage weekly for unexpected 404s, soft 404s or "Duplicate without user-selected canonical".
- [ ] Add real query data to SEO_KEYWORD_MAP.md at the first monthly review.
- [ ] Watch Core Web Vitals once field data appears.
