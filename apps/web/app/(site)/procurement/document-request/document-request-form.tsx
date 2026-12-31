"use client"

import { CheckCircle2Icon } from "lucide-react"
import Link from "next/link"
import { useSearchParams } from "next/navigation"
import { useActionState } from "react"

import { SubmitButton } from "@/components/forms"
import { AntiSpam, ErrorSummary, Field, PrivacyAcknowledgement, fieldAria, inputClass, useFormBehaviour } from "@/components/procurement/form-parts"
import { COUNTRIES } from "@/lib/countries"
import { cn } from "@/lib/utils"

import { submitDocumentRequest, type FormState } from "../actions"

const initial: FormState = { status: "idle" }
const P = "dreq"

/**
 * Restricted document request (Sprint 4 §15). Collects only what is needed to decide the
 * request. The confirmation is shown in place (no separate, indexable confirmation URL).
 */
export function DocumentRequestForm({ documents, privacyNoticePublished }: { documents: Array<{ slug: string; title: string }>; privacyNoticePublished: boolean }) {
  const [state, action, pending] = useActionState(submitDocumentRequest, initial)
  const { elapsedRef, errorRef, successRef, onSubmit } = useFormBehaviour(state.status)
  const requested = useSearchParams().get("document")
  const preselected = documents.some((d) => d.slug === requested) ? requested ?? "" : ""

  if (state.status === "success") {
    return (
      <div className="flex flex-col gap-5 border-l-4 border-success bg-success-surface p-6 md:p-8" role="status">
        <CheckCircle2Icon aria-hidden className="size-8 text-success" />
        <h2 ref={successRef} tabIndex={-1} className="type-h3 focus:outline-none">Your request has been received</h2>
        <p className="type-body">Your reference is <strong className="font-semibold">{state.reference}</strong>.</p>
        <p className="type-body">
          We review every request. If it&apos;s approved, we&apos;ll email a secure, time-limited download link to the address you gave. Documents are never
          sent as email attachments.
        </p>
        <div><Link href="/procurement/documents" className="type-body font-semibold text-blue underline underline-offset-4">Back to the document library</Link></div>
      </div>
    )
  }

  const v = state.values ?? {}
  const err = state.fieldErrors ?? {}

  return (
    <form action={action} noValidate onSubmit={onSubmit} aria-describedby={`${P}-intro`} className="flex flex-col gap-7">
      <p id={`${P}-intro`} className="type-small text-muted-foreground">Fields are required unless marked optional.</p>
      {state.status === "error" ? <ErrorSummary prefix={P} message={state.message} errors={err} summaryRef={errorRef} /> : null}

      <Field prefix={P} id="document" label="Document" error={err.document}>
        <select name="document" required defaultValue={v.document ?? preselected} {...fieldAria(P, "document", err)} className={inputClass}>
          <option value="" disabled>Select a document</option>
          {documents.map((d) => <option key={d.slug} value={d.slug}>{d.title}</option>)}
        </select>
      </Field>
      <div className="grid gap-6 md:grid-cols-2">
        <Field prefix={P} id="full_name" label="Full name" error={err.full_name}>
          <input name="full_name" type="text" autoComplete="name" required maxLength={120} defaultValue={v.full_name} {...fieldAria(P, "full_name", err)} className={inputClass} />
        </Field>
        <Field prefix={P} id="email" label="Work email address" hint="The secure link is sent only to this address." error={err.email}>
          <input name="email" type="email" autoComplete="email" required maxLength={254} defaultValue={v.email} {...fieldAria(P, "email", err, true)} className={inputClass} />
        </Field>
        <Field prefix={P} id="organisation" label="Organisation" error={err.organisation}>
          <input name="organisation" type="text" autoComplete="organization" required maxLength={160} defaultValue={v.organisation} {...fieldAria(P, "organisation", err)} className={inputClass} />
        </Field>
        <Field prefix={P} id="job_title" label="Job title" optional error={err.job_title}>
          <input name="job_title" type="text" autoComplete="organization-title" maxLength={120} defaultValue={v.job_title} {...fieldAria(P, "job_title", err)} className={inputClass} />
        </Field>
        <Field prefix={P} id="country" label="Country" optional error={err.country}>
          <select name="country" autoComplete="country" defaultValue={v.country ?? ""} {...fieldAria(P, "country", err)} className={inputClass}>
            <option value="">Not specified</option>
            {COUNTRIES.map(([code, name]) => <option key={code} value={code}>{name}</option>)}
          </select>
        </Field>
        <Field prefix={P} id="procurement_reference" label="Procurement reference" optional error={err.procurement_reference}>
          <input name="procurement_reference" type="text" maxLength={120} defaultValue={v.procurement_reference} {...fieldAria(P, "procurement_reference", err)} className={inputClass} />
        </Field>
      </div>
      <Field prefix={P} id="purpose" label="Why do you need this document?" hint="For example, the procurement or due-diligence process it's for." error={err.purpose}>
        <textarea name="purpose" required minLength={20} maxLength={2000} rows={5} defaultValue={v.purpose} {...fieldAria(P, "purpose", err, true)} className={cn(inputClass, "h-auto py-3")} />
      </Field>

      <PrivacyAcknowledgement prefix={P} error={err.privacy_acknowledged} privacyNoticePublished={privacyNoticePublished}>
        We&apos;ll use these details only to review this request, send the document if it&apos;s approved, and keep a record of access. Declined requests are
        deleted after a set period.
      </PrivacyAcknowledgement>

      <AntiSpam prefix={P} elapsedRef={elapsedRef} />
      <div><SubmitButton pending={pending} pendingLabel="Sending your request…" size="lg">Request document</SubmitButton></div>
    </form>
  )
}
