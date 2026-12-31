"use client"

import { CheckCircle2Icon } from "lucide-react"
import Link from "next/link"
import { useSearchParams } from "next/navigation"
import * as React from "react"
import { useActionState } from "react"

import { SubmitButton } from "@/components/forms"
import { Message } from "@/components/system"
import { readAttribution } from "@/lib/attribution"
import { budgetOptions, enquiryCategories, isEnquiryCategory } from "@/lib/content/site"
import { COUNTRIES } from "@/lib/countries"
import { cn } from "@/lib/utils"

import { submitEnquiry, type EnquiryFormState } from "./actions"

const initialState: EnquiryFormState = { status: "idle" }

/** A validated reference to the published page the visitor came from (Sprint 3 §37). */
export interface EnquiryContextItem {
  key: "service" | "project" | "case_study" | "product" | "industry"
  slug: string
  label: string
  hidden?: boolean
}

const SOURCE_FOR: Record<EnquiryContextItem["key"], string> = {
  case_study: "case_study_page", project: "portfolio_page", product: "product_page", industry: "industry_page", service: "service_page",
}

/** Enquiry form (Sprint 2 §19). Accessible validation, preserved values, duplicate-submit protection. */
export function EnquiryForm({ privacyNoticePublished, context = [], campaign }: { privacyNoticePublished: boolean; context?: EnquiryContextItem[]; campaign?: string }) {
  const [state, formAction, pending] = useActionState(submitEnquiry, initialState)
  const search = useSearchParams()
  const startedAt = React.useRef<number>(0)
  const elapsedRef = React.useRef<HTMLInputElement>(null)
  const attributionRef = React.useRef<HTMLInputElement>(null)
  const errorSummaryRef = React.useRef<HTMLDivElement>(null)
  const successRef = React.useRef<HTMLHeadingElement>(null)

  React.useEffect(() => {
    startedAt.current = Date.now()
  }, [])

  // Move focus to the result so screen-reader and keyboard users notice it.
  React.useEffect(() => {
    if (state.status === "error") errorSummaryRef.current?.focus()
    if (state.status === "success") successRef.current?.focus()
  }, [state])

  // Preselection: ?service=<slug> or ?category=<value>, accepted only if it's a known category.
  const requested = search.get("service") ?? search.get("category")
  const preselected = isEnquiryCategory(requested) ? requested : ""

  if (state.status === "success") {
    return (
      <div className="flex flex-col gap-5 border-l-4 border-success bg-success-surface p-6 md:p-8" role="status">
        <CheckCircle2Icon aria-hidden className="size-8 text-success" />
        <h2 ref={successRef} tabIndex={-1} className="type-h3 text-foreground focus:outline-none">Thank you, your enquiry has been sent</h2>
        <p className="type-body">
          Your reference is <strong className="font-semibold">{state.reference}</strong>. Please quote it if you contact us about this enquiry.
        </p>
        <p className="type-body">A member of our team will review your enquiry. If email delivery is available, you&apos;ll also receive an acknowledgement.</p>
        <div><Link href="/services" className="type-body font-semibold text-blue underline underline-offset-4">Continue exploring our services</Link></div>
      </div>
    )
  }

  const v = state.values ?? {}
  const err = state.fieldErrors ?? {}
  const errorEntries = Object.entries(err)

  return (
    <form
      action={formAction}
      noValidate
      aria-describedby="form-intro"
      onSubmit={() => {
        if (elapsedRef.current) elapsedRef.current.value = String(Date.now() - startedAt.current)
        // Campaign attribution, only with marketing consent (Sprint 6 §34). Empty otherwise.
        if (attributionRef.current) attributionRef.current.value = JSON.stringify(readAttribution())
      }}
      className="flex flex-col gap-7"
    >
      <p id="form-intro" className="type-small text-muted-foreground">All fields are required unless marked optional.</p>

      {context.some((c) => !c.hidden) ? (
        <div className="flex flex-col gap-2 border-l-4 border-violet bg-warm p-4">
          <p className="type-h6">Your enquiry relates to</p>
          <ul className="flex flex-col gap-1 type-body">
            {context.filter((c) => !c.hidden).map((c) => <li key={c.key}>{c.label}</li>)}
          </ul>
          <p className="type-small text-muted-foreground">
            We&apos;ll include this with your enquiry. <Link href="/contact" className="underline underline-offset-4">Make a general enquiry instead</Link>.
          </p>
        </div>
      ) : null}
      {context.map((c) => <input key={c.key} type="hidden" name={`context_${c.key}`} value={c.slug} />)}

      {state.status === "error" ? (
        <div ref={errorSummaryRef} tabIndex={-1} className="focus:outline-none">
          <Message tone="error" title={state.message}>
            {errorEntries.length > 0 ? (
              <ul className="mt-1 list-disc pl-5">
                {errorEntries.map(([field, msg]) => (
                  <li key={field}><a href={`#enq-${field}`} className="inline-block py-1 underline">{msg}</a></li>
                ))}
              </ul>
            ) : null}
          </Message>
        </div>
      ) : null}

      <div className="grid gap-6 md:grid-cols-2">
        <Field id="full_name" label="Full name" error={err.full_name}>
          <input id="enq-full_name" name="full_name" type="text" autoComplete="name" required maxLength={120} defaultValue={v.full_name} {...invalid("full_name", err)} className={input} />
        </Field>
        <Field id="organisation" label="Organisation" optional error={err.organisation}>
          <input id="enq-organisation" name="organisation" type="text" autoComplete="organization" maxLength={160} defaultValue={v.organisation} {...invalid("organisation", err)} className={input} />
        </Field>
        <Field id="email" label="Email address" hint="Personal email addresses are welcome." error={err.email}>
          <input id="enq-email" name="email" type="email" autoComplete="email" required maxLength={254} defaultValue={v.email} {...invalid("email", err, true)} className={input} />
        </Field>
        <Field id="phone" label="Telephone number" optional error={err.phone}>
          <input id="enq-phone" name="phone" type="tel" autoComplete="tel" maxLength={40} defaultValue={v.phone} {...invalid("phone", err)} className={input} />
        </Field>
        <Field id="country" label="Country" error={err.country}>
          <select id="enq-country" name="country" required autoComplete="country" defaultValue={v.country ?? ""} {...invalid("country", err)} className={input}>
            <option value="" disabled>Select a country</option>
            {COUNTRIES.map(([code, name]) => <option key={code} value={code}>{name}</option>)}
          </select>
        </Field>
        <Field id="category" label="What is your enquiry about?" error={err.category}>
          <select id="enq-category" name="category" required defaultValue={v.category ?? preselected} {...invalid("category", err)} className={input}>
            <option value="" disabled>Select an enquiry type</option>
            {enquiryCategories.map((c) => <option key={c.value} value={c.value}>{c.label}</option>)}
          </select>
        </Field>
        <Field id="budget" label="Estimated budget" optional hint="For routing your enquiry only, not a minimum or a price." error={err.budget}>
          <select id="enq-budget" name="budget" defaultValue={v.budget ?? ""} {...invalid("budget", err, true)} className={input}>
            <option value="">Prefer not to say</option>
            {budgetOptions.map((b) => <option key={b.value} value={b.value}>{b.label}</option>)}
          </select>
        </Field>
        <Field id="expected_start" label="Expected start date" optional error={err.expected_start}>
          <input id="enq-expected_start" name="expected_start" type="date" defaultValue={v.expected_start} {...invalid("expected_start", err)} className={input} />
        </Field>
      </div>

      <Field id="description" label="Tell us about your project or enquiry" hint="What would you like to achieve? Include any constraints or timescales you know about." error={err.description}>
        <textarea id="enq-description" name="description" required minLength={20} maxLength={5000} rows={7} defaultValue={v.description} {...invalid("description", err, true)} className={cn(input, "h-auto py-3")} />
      </Field>

      <fieldset className="flex flex-col gap-3 border border-border bg-warm/60 p-5">
        <legend className="px-1 type-label">How we&apos;ll use your information</legend>
        <p className="type-small text-muted-foreground">
          We&apos;ll use the details you provide only to respond to your enquiry and to keep a record of it. We don&apos;t add you to any mailing list. Spam
          is deleted after 30 days and other enquiries are deleted after a set period, unless they lead to a contract.
          {privacyNoticePublished ? <> Read our <Link href="/privacy" className="underline">privacy notice</Link> for full details.</> : null}
        </p>
        <div className="flex items-start gap-3">
          <input id="enq-privacy_acknowledged" name="privacy_acknowledged" type="checkbox" required className="mt-1 size-5 accent-navy" {...invalid("privacy_acknowledged", err)} />
          <label htmlFor="enq-privacy_acknowledged" className="type-body">I understand how my information will be used.</label>
        </div>
        {err.privacy_acknowledged ? <p id="enq-privacy_acknowledged-error" className="type-small font-semibold text-error"><span className="sr-only">Error: </span>{err.privacy_acknowledged}</p> : null}
      </fieldset>

      {/* Anti-spam: honeypot hidden from people and assistive technology, plus form fill time. */}
      <div aria-hidden="true" className="absolute -left-[9999px] h-px w-px overflow-hidden">
        <label htmlFor="enq-website">Leave this field empty</label>
        <input id="enq-website" name="website" type="text" tabIndex={-1} autoComplete="off" defaultValue="" />
      </div>
      <input ref={elapsedRef} type="hidden" name="form_elapsed_ms" defaultValue="0" />
      <input ref={attributionRef} type="hidden" name="attribution" defaultValue="{}" />
      {campaign ? <input type="hidden" name="campaign" value={campaign} /> : null}
      <input type="hidden" name="source" value={context.length > 0 ? SOURCE_FOR[context.find((c) => !c.hidden)?.key ?? context[0].key] : preselected && preselected !== "general" ? "service_page" : "website_contact"} />

      <div>
        <SubmitButton pending={pending} pendingLabel="Sending your enquiry…" size="lg">Send enquiry</SubmitButton>
      </div>
    </form>
  )
}

const input =
  "block h-11 w-full rounded-md border border-input bg-background px-3 type-body text-foreground aria-invalid:border-2 aria-invalid:border-error"

function invalid(field: string, errors: Record<string, string>, describedByHint = false) {
  const describedBy = [describedByHint ? `enq-${field}-hint` : null, errors[field] ? `enq-${field}-error` : null].filter(Boolean).join(" ")
  return {
    "aria-invalid": errors[field] ? (true as const) : undefined,
    "aria-describedby": describedBy || undefined,
  }
}

function Field({ id, label, hint, optional = false, error, children }: { id: string; label: string; hint?: string; optional?: boolean; error?: string; children: React.ReactNode }) {
  return (
    <div className="flex flex-col gap-2">
      <label htmlFor={`enq-${id}`} className="type-label">
        {label}
        {optional ? <span className="font-normal text-muted-foreground"> (optional)</span> : null}
      </label>
      {hint ? <p id={`enq-${id}-hint`} className="type-small text-muted-foreground">{hint}</p> : null}
      {children}
      {error ? (
        <p id={`enq-${id}-error`} className="type-small font-semibold text-error">
          <span className="sr-only">Error: </span>{error}
        </p>
      ) : null}
    </div>
  )
}

