"use client"

import { AttributionField } from "@/components/marketing/attribution-field"

import { CheckCircle2Icon } from "lucide-react"
import Link from "next/link"
import { useSearchParams } from "next/navigation"
import { useActionState } from "react"

import { SubmitButton } from "@/components/forms"
import { AntiSpam, ErrorSummary, Field, PrivacyAcknowledgement, fieldAria, inputClass, useFormBehaviour } from "@/components/procurement/form-parts"
import { COUNTRIES } from "@/lib/countries"
import {
  CURRENCIES, ENGAGEMENT_MODELS, ORGANISATION_TYPES, PROCUREMENT_STAGES, REQUIREMENT_TYPES,
} from "@/lib/content/procurement"
import { cn } from "@/lib/utils"

import { submitProcurementEnquiry, type FormState } from "../actions"

const initial: FormState = { status: "idle" }
const P = "penq"

/**
 * Procurement enquiry form (Sprint 4 §26). Only the first part is required; tender details are
 * optional and grouped separately. No attachments: documents are exchanged in a controlled
 * follow-up (spec §27).
 */
export function ProcurementEnquiryForm({ services, privacyNoticePublished }: { services: Array<{ slug: string; title: string }>; privacyNoticePublished: boolean }) {
  const [state, action, pending] = useActionState(submitProcurementEnquiry, initial)
  const { elapsedRef, errorRef, successRef, onSubmit } = useFormBehaviour(state.status)
  const search = useSearchParams()
  const requestedType = search.get("type")
  const presetType = REQUIREMENT_TYPES.some((t) => t.value === requestedType) ? requestedType ?? "" : ""

  if (state.status === "success") {
    return (
      <div className="flex flex-col gap-5 border-l-4 border-success bg-success-surface p-6 md:p-8" role="status">
        <CheckCircle2Icon aria-hidden className="size-8 text-success" />
        <h2 ref={successRef} tabIndex={-1} className="type-h3 focus:outline-none">Thank you, your procurement enquiry has been sent</h2>
        <p className="type-body">Your reference is <strong className="font-semibold">{state.reference}</strong>. Please quote it in any correspondence about this opportunity.</p>
        <p className="type-body">
          A member of our team will review the requirement. If you have tender documents to share, don&apos;t send them by email: we&apos;ll agree a secure way
          to exchange them when we reply.
        </p>
        <div><Link href="/procurement" className="type-body font-semibold text-blue underline underline-offset-4">Back to the procurement centre</Link></div>
      </div>
    )
  }

  const v = state.values ?? {}
  const err = state.fieldErrors ?? {}
  const chosenServices = new Set((v.services ?? "").split(",").filter(Boolean))

  return (
    <form action={action} noValidate onSubmit={onSubmit} aria-describedby={`${P}-intro`} className="flex flex-col gap-8">
      <p id={`${P}-intro`} className="type-small text-muted-foreground">Fields are required unless marked optional.</p>
      {state.status === "error" ? <ErrorSummary prefix={P} message={state.message} errors={err} summaryRef={errorRef} /> : null}

      <fieldset className="flex flex-col gap-6">
        <legend className="type-h4">About you</legend>
        <div className="grid gap-6 md:grid-cols-2">
          <Field prefix={P} id="full_name" label="Full name" error={err.full_name}>
            <input name="full_name" type="text" autoComplete="name" required maxLength={120} defaultValue={v.full_name} {...fieldAria(P, "full_name", err)} className={inputClass} />
          </Field>
          <Field prefix={P} id="email" label="Work email address" error={err.email}>
            <input name="email" type="email" autoComplete="email" required maxLength={254} defaultValue={v.email} {...fieldAria(P, "email", err)} className={inputClass} />
          </Field>
          <Field prefix={P} id="organisation" label="Organisation" error={err.organisation}>
            <input name="organisation" type="text" autoComplete="organization" required maxLength={160} defaultValue={v.organisation} {...fieldAria(P, "organisation", err)} className={inputClass} />
          </Field>
          <Field prefix={P} id="organisation_type" label="Type of organisation" error={err.organisation_type}>
            <select name="organisation_type" required defaultValue={v.organisation_type ?? ""} {...fieldAria(P, "organisation_type", err)} className={inputClass}>
              <option value="" disabled>Select a type</option>
              {ORGANISATION_TYPES.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
            </select>
          </Field>
          <Field prefix={P} id="job_title" label="Job title" optional error={err.job_title}>
            <input name="job_title" type="text" autoComplete="organization-title" maxLength={120} defaultValue={v.job_title} {...fieldAria(P, "job_title", err)} className={inputClass} />
          </Field>
          <Field prefix={P} id="country" label="Country" error={err.country}>
            <select name="country" required autoComplete="country" defaultValue={v.country ?? ""} {...fieldAria(P, "country", err)} className={inputClass}>
              <option value="" disabled>Select a country</option>
              {COUNTRIES.map(([code, name]) => <option key={code} value={code}>{name}</option>)}
            </select>
          </Field>
        </div>
      </fieldset>

      <fieldset className="flex flex-col gap-6">
        <legend className="type-h4">The requirement</legend>
        <Field prefix={P} id="requirement_type" label="What is your enquiry about?" error={err.requirement_type}>
          <select name="requirement_type" required defaultValue={v.requirement_type ?? presetType} {...fieldAria(P, "requirement_type", err)} className={inputClass}>
            <option value="" disabled>Select one</option>
            {REQUIREMENT_TYPES.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
          </select>
        </Field>
        {services.length > 0 ? (
          <fieldset className="flex flex-col gap-3" aria-describedby={err.services ? `${P}-services-error` : undefined}>
            <legend className="type-label">Relevant services <span className="font-normal text-muted-foreground">(optional)</span></legend>
            <div id={`${P}-services`} className="grid gap-2 sm:grid-cols-2">
              {services.map((s) => (
                <label key={s.slug} className="flex min-h-11 items-center gap-3 type-body">
                  <input type="checkbox" name="services" value={s.slug} defaultChecked={chosenServices.has(s.slug)} className="size-5 accent-navy" />
                  {s.title}
                </label>
              ))}
            </div>
            {err.services ? <p id={`${P}-services-error`} className="type-small font-semibold text-error"><span className="sr-only">Error: </span>{err.services}</p> : null}
          </fieldset>
        ) : null}
        <Field prefix={P} id="description" label="Describe the requirement" hint="Scope, outcomes and any constraints you know about. Please don't include confidential tender content." error={err.description}>
          <textarea name="description" required minLength={20} maxLength={5000} rows={7} defaultValue={v.description} {...fieldAria(P, "description", err, true)} className={cn(inputClass, "h-auto py-3")} />
        </Field>
      </fieldset>

      <fieldset className="flex flex-col gap-6 border-t border-border pt-6">
        <legend className="type-h4">Tender details <span className="type-body font-normal text-muted-foreground">(all optional)</span></legend>
        <div className="grid gap-6 md:grid-cols-2">
          <Field prefix={P} id="opportunity_title" label="Opportunity title" optional error={err.opportunity_title}>
            <input name="opportunity_title" type="text" maxLength={200} defaultValue={v.opportunity_title} {...fieldAria(P, "opportunity_title", err)} className={inputClass} />
          </Field>
          <Field prefix={P} id="tender_reference" label="Tender reference" optional error={err.tender_reference}>
            <input name="tender_reference" type="text" maxLength={120} defaultValue={v.tender_reference} {...fieldAria(P, "tender_reference", err)} className={inputClass} />
          </Field>
          <Field prefix={P} id="procurement_stage" label="Procurement stage" optional error={err.procurement_stage}>
            <select name="procurement_stage" defaultValue={v.procurement_stage ?? ""} {...fieldAria(P, "procurement_stage", err)} className={inputClass}>
              <option value="">Not specified</option>
              {PROCUREMENT_STAGES.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
            </select>
          </Field>
          <Field prefix={P} id="submission_deadline" label="Submission deadline" optional error={err.submission_deadline}>
            <input name="submission_deadline" type="date" defaultValue={v.submission_deadline} {...fieldAria(P, "submission_deadline", err)} className={inputClass} />
          </Field>
          <Field prefix={P} id="estimated_value" label="Estimated value" optional hint="As published by the buyer, if known. Numbers only." error={err.estimated_value}>
            <input name="estimated_value" type="text" inputMode="decimal" maxLength={20} defaultValue={v.estimated_value} {...fieldAria(P, "estimated_value", err, true)} className={inputClass} />
          </Field>
          <Field prefix={P} id="currency" label="Currency" optional hint="Required if you give a value." error={err.currency}>
            <select name="currency" defaultValue={v.currency ?? ""} {...fieldAria(P, "currency", err, true)} className={inputClass}>
              <option value="">Select a currency</option>
              {CURRENCIES.map((c) => <option key={c} value={c}>{c}</option>)}
            </select>
          </Field>
          <Field prefix={P} id="engagement_model" label="Preferred engagement model" optional error={err.engagement_model} className="md:col-span-2">
            <select name="engagement_model" defaultValue={v.engagement_model ?? ""} {...fieldAria(P, "engagement_model", err)} className={inputClass}>
              <option value="">Not specified</option>
              {ENGAGEMENT_MODELS.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
            </select>
          </Field>
        </div>
        <p className="type-small text-muted-foreground">
          This form doesn&apos;t accept attachments. If documents are needed, we&apos;ll agree a secure way to exchange them when we reply.
        </p>
      </fieldset>

      <PrivacyAcknowledgement prefix={P} error={err.privacy_acknowledged} privacyNoticePublished={privacyNoticePublished}>
        We&apos;ll use these details only to respond to this enquiry and keep a record of it. We don&apos;t add you to any mailing list. Spam is deleted after
        30 days and other enquiries are deleted after a set period, unless they lead to a contract.
      </PrivacyAcknowledgement>

      <AntiSpam prefix={P} elapsedRef={elapsedRef} />
      <AttributionField />
      <div><SubmitButton pending={pending} pendingLabel="Sending your enquiry…" size="lg">Send procurement enquiry</SubmitButton></div>
    </form>
  )
}
