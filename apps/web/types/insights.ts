import type { ApiImage, SeoOverrides } from "@/types/api"
import type { Pagination } from "@/types/portfolio"

/* Sprint 6: Insights, campaign landing pages and the newsletter (shapes from the Laravel API). */

export interface TopicRef {
  title: string
  slug: string
}

export interface ArticleAuthorRef {
  name: string
  slug: string
  title: string | null
  is_organisation: boolean
}

export interface ArticleSummary {
  title: string
  slug: string
  href: string
  subtitle: string | null
  summary: string | null
  type: { value: string; label: string; schema: string }
  primary_topic: TopicRef | null
  author: ArticleAuthorRef | null
  image: ApiImage | null
  published_at: string | null
  updated_at: string | null
  reading_minutes: number
  is_featured: boolean
}

export type ArticleBlock =
  | { type: "heading"; level: 2 | 3; text: string; id: string }
  | { type: "paragraph"; html: string }
  | { type: "list"; ordered: boolean; items: string[] }
  | { type: "table"; caption: string | null; header: string[]; rows: string[][] }
  | { type: "code"; language: string; code: string }
  | { type: "quote"; text: string; source: string | null }
  | { type: "image"; image: ApiImage; alt: string; caption: string | null; diagram: boolean }
  | { type: "callout"; variant: "note" | "warning" | "limitation"; title: string | null; html: string }
  | { type: "cta"; text: string; label: string; href: string }

export interface ArticleReference {
  title: string
  publisher: string | null
  url: string | null
  accessed_on: string | null
  note: string | null
}

export interface LinkRef {
  title: string
  slug: string
  href: string
}

export interface ArticleDetail extends ArticleSummary {
  topics: TopicRef[]
  image_caption: string | null
  body: ArticleBlock[]
  toc: Array<{ id: string; text: string; level: 2 | 3 }>
  references: ArticleReference[]
  tags: string[]
  related_services: LinkRef[]
  related_industries: LinkRef[]
  related_case_studies: LinkRef[]
  related_articles: ArticleSummary[]
  seo: SeoOverrides & { og_title?: string; og_description?: string; og_image?: ApiImage | null }
}

export interface TopicSummary extends TopicRef {
  description: string | null
  article_count: number
}

export interface TopicDetail extends TopicSummary {
  indexable: boolean
  items: ArticleSummary[]
  pagination: Pagination
}

export interface AuthorDetail {
  name: string
  slug: string
  title: string | null
  biography: string | null
  expertise: string[]
  links: Array<{ label: string; url: string }>
  is_organisation: boolean
  photo: ApiImage | null
  articles: ArticleSummary[]
  indexable: boolean
}

export interface LandingPage {
  slug: string
  title: string
  audience_label: string | null
  campaign: string | null
  service: { title: string; slug: string } | null
  industry: { title: string; slug: string } | null
  image: ApiImage | null
  indexable: boolean
  updated_at: string | null
  seo: SeoOverrides & { og_title?: string; og_description?: string; og_image?: ApiImage | null }
  content: {
    hero: { eyebrow: string | null; headline: string | null; intro: string | null }
    problem: { heading: string | null; html: string | null }
    capabilities: { heading: string | null; items: Array<{ title: string; text: string }> }
    approach: { heading: string | null; steps: Array<{ title: string; text: string }> }
    experience: { heading: string | null; items: Array<{ title: string; summary: string | null; href: string }> }
    faqs: Array<{ question: string; answer: string }>
    cta: { heading: string; text: string | null; label: string }
  }
}

export interface NewsletterPreferences {
  email: string
  status: string
  topics: string[]
  choices: TopicRef[]
  subscribed_since: string | null
}
