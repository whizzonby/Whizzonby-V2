"use client"

import Link from "next/link"
import * as React from "react"

import { Message } from "@/components/system"
import { cn } from "@/lib/utils"

/*
 * Accessible form building blocks shared by the procurement enquiry and document request forms,
 * following the contact form (Sprint 2): visible labels, hints and errors linked with
 * aria-describedby, an error summary that receives focus, and preserved values.
 */

export const inputClass =
  "block h-11 w-full rounded-md border border-input bg-background px-3 type-body text-foreground aria-invalid:border-2 aria-invalid:border-error"

export function fieldAria(prefix: string, field: string, errors: Record<string, string>, hasHint = false) {
  const describedBy = [hasHint ? `${prefix}-${field}-hint` : null, errors[field] ? `${prefix}-${field}-error` : null].filter(Boolean).join(" ")
  return {
    id: `${prefix}-${field}`,
    "aria-invalid": errors[field] ? (true as const) : undefined,
    "aria-describedby": describedBy || undefined,
  }
}

export function Field({ prefix, id, label, hint, optional = false, error, children, className }: {
  prefix: string; id: string; label: string; hint?: string; optional?: boolean; error?: string; children: React.ReactNode; className?: string
}) {
  return (
    <div className={cn("flex flex-col gap-2", className)}>
      <label htmlFor={`${prefix}-${id}`} className="type-label">
        {label}
        {optional ? <span className="font-normal text-muted-foreground"> (optional)</span> : null}
      </label>
      {hint ? <p id={`${prefix}-${id}-hint`} className="type-small text-muted-foreground">{hint}</p> : null}
      {children}
      {error ? <p id={`${prefix}-${id}-error`} className="type-small font-semibold text-error"><span className="sr-only">Error: </span>{error}</p> : null}
    </div>
  )
}

export function ErrorSummary({ prefix, message, errors, summaryRef }: {
  prefix: string; message?: string; errors: Record<string, string>; summaryRef: React.RefObject<HTMLDivElement | null>
}) {
  const entries = Object.entries(errors)
  return (
    <div ref={summaryRef} tabIndex={-1} className="focus:outline-none">
      <Message tone="error" title={message}>
        {entries.length > 0 ? (
          <ul className="mt-1 list-disc pl-5">
            {entries.map(([field, msg]) => <li key={field}><a href={`#${prefix}-${field}`} className="inline-block py-1 underline">{msg}</a></li>)}
          </ul>
        ) : null}
      </Message>
    </div>
  )
}

export function PrivacyAcknowledgement({ prefix, error, privacyNoticePublished, children }: {
  prefix: string; error?: string; privacyNoticePublished: boolean; children: React.ReactNode
}) {
  return (
    <fieldset className="flex flex-col gap-3 border border-border bg-warm/60 p-5">
      <legend className="px-1 type-label">How we&apos;ll use your information</legend>
      <p className="type-small text-muted-foreground">
        {children}
        {privacyNoticePublished ? <> Read our <Link href="/privacy" className="underline">privacy notice</Link> for full details.</> : null}
      </p>
      <div className="flex items-start gap-3">
        <input id={`${prefix}-privacy_acknowledged`} name="privacy_acknowledged" type="checkbox" required className="mt-1 size-5 accent-navy"
          aria-invalid={error ? true : undefined} aria-describedby={error ? `${prefix}-privacy_acknowledged-error` : undefined} />
        <label htmlFor={`${prefix}-privacy_acknowledged`} className="type-body">I understand how my information will be used.</label>
      </div>
      {error ? <p id={`${prefix}-privacy_acknowledged-error`} className="type-small font-semibold text-error"><span className="sr-only">Error: </span>{error}</p> : null}
    </fieldset>
  )
}

/** Honeypot (hidden from people and assistive technology) plus form fill time. */
export function AntiSpam({ prefix, elapsedRef }: { prefix: string; elapsedRef: React.RefObject<HTMLInputElement | null> }) {
  return (
    <>
      <div aria-hidden="true" className="absolute -left-[9999px] h-px w-px overflow-hidden">
        <label htmlFor={`${prefix}-website`}>Leave this field empty</label>
        <input id={`${prefix}-website`} name="website" type="text" tabIndex={-1} autoComplete="off" defaultValue="" />
      </div>
      <input ref={elapsedRef} type="hidden" name="form_elapsed_ms" defaultValue="0" />
    </>
  )
}

/** Focus management and timing shared by both forms. */
export function useFormBehaviour(status: string) {
  const startedAt = React.useRef(0)
  const elapsedRef = React.useRef<HTMLInputElement>(null)
  const errorRef = React.useRef<HTMLDivElement>(null)
  const successRef = React.useRef<HTMLHeadingElement>(null)
  React.useEffect(() => {
    startedAt.current = Date.now()
  }, [])
  React.useEffect(() => {
    if (status === "error") errorRef.current?.focus()
    if (status === "success") successRef.current?.focus()
  }, [status])
  const onSubmit = () => {
    if (elapsedRef.current) elapsedRef.current.value = String(Date.now() - startedAt.current)
  }
  return { elapsedRef, errorRef, successRef, onSubmit }
}
