"use client"

import { CheckCircle2Icon } from "lucide-react"
import Link from "next/link"
import * as React from "react"
import { useActionState } from "react"

import { subscribeNewsletter, type NewsletterFormState } from "@/app/(site)/newsletter/actions"
import { SubmitButton } from "@/components/forms"
import { Message } from "@/components/system"
import type { TopicRef } from "@/types/insights"

const initial: NewsletterFormState = { status: "idle" }

/**
 * Newsletter sign-up (Sprint 6 §20). Unticked consent box, double opt-in, clear wording about
 * what is sent and how to stop. The same "check your email" answer whatever the address.
 */
export function NewsletterSignup({ source, topics = [], campaign, headingId = "newsletter-signup-title", compact = false }: {
  source: "newsletter_page" | "article" | "footer" | "campaign" | "insights"
  topics?: TopicRef[]
  campaign?: string
  headingId?: string
  compact?: boolean
}) {
  const [state, action, pending] = useActionState(subscribeNewsletter, initial)
  const started = React.useRef(0)
  const elapsed = React.useRef<HTMLInputElement>(null)
  const done = React.useRef<HTMLHeadingElement>(null)
  const id = React.useId()

  React.useEffect(() => { started.current = Date.now() }, [])
  React.useEffect(() => { if (state.status === "success") done.current?.focus() }, [state])

  if (state.status === "success") {
    return (
      <div className="flex flex-col gap-3 border-l-4 border-success bg-success-surface p-6" role="status">
        <CheckCircle2Icon aria-hidden className="size-7 text-success" />
        <h2 ref={done} tabIndex={-1} id={headingId} className="type-h4 focus:outline-none">Check your email</h2>
        <p className="type-body">If the address can receive our newsletter, we&apos;ve sent a link to confirm your subscription. Nothing is sent until you confirm. The link lasts 7 days.</p>
      </div>
    )
  }

  const err = state.fieldErrors ?? {}
  return (
    <form
      action={action}
      onSubmit={() => { if (elapsed.current) elapsed.current.value = String(Date.now() - started.current) }}
      aria-labelledby={headingId}
      className="flex flex-col gap-5"
      noValidate
    >
      <div className="flex flex-col gap-2">
        <h2 id={headingId} className={compact ? "type-h4" : "type-h3"}>Get new articles by email</h2>
        <p className="type-body text-muted-foreground">An occasional email when we publish something new. No sales sequences, and you can stop at any time.</p>
      </div>
      {state.status === "error" && state.message ? <Message tone="error">{state.message}</Message> : null}

      <div className={compact ? "grid gap-4 md:grid-cols-2" : "flex flex-col gap-4"}>
        <div className="flex flex-col gap-1.5">
          <label htmlFor={`${id}-email`} className="type-small font-semibold">Email address <span className="font-normal text-muted-foreground">(required)</span></label>
          <input id={`${id}-email`} name="email" type="email" autoComplete="email" required maxLength={254}
            aria-invalid={err.email ? true : undefined} aria-describedby={err.email ? `${id}-email-error` : undefined}
            className="h-11 border border-input bg-background px-3 type-body focus-visible:outline-2 focus-visible:outline-ring" />
          {err.email ? <p id={`${id}-email-error`} className="type-small text-error">{err.email}</p> : null}
        </div>
        <div className="flex flex-col gap-1.5">
          <label htmlFor={`${id}-name`} className="type-small font-semibold">First name <span className="font-normal text-muted-foreground">(optional)</span></label>
          <input id={`${id}-name`} name="first_name" type="text" autoComplete="given-name" maxLength={80}
            className="h-11 border border-input bg-background px-3 type-body focus-visible:outline-2 focus-visible:outline-ring" />
        </div>
      </div>

      {topics.length > 0 && !compact ? (
        <fieldset className="flex flex-col gap-3">
          <legend className="type-small font-semibold">Topics <span className="font-normal text-muted-foreground">(optional: choose none to receive everything)</span></legend>
          <div className="grid gap-2 sm:grid-cols-2">
            {topics.map((t) => (
              <label key={t.slug} className="flex items-center gap-3 type-small">
                <input type="checkbox" name="topics" value={t.slug} className="size-5 accent-navy" />{t.title}
              </label>
            ))}
          </div>
        </fieldset>
      ) : null}

      <div className="flex flex-col gap-1.5">
        <label className="flex items-start gap-3 type-small">
          <input type="checkbox" name="consent" required className="mt-0.5 size-5 accent-navy" aria-invalid={err.consent ? true : undefined}
            aria-describedby={err.consent ? `${id}-consent-error` : undefined} />
          <span>I&apos;d like to receive the Whizzonby newsletter by email. I can unsubscribe at any time using the link in every email.
            {" "}<Link href="/privacy" className="underline underline-offset-4">How we use your details</Link>.</span>
        </label>
        {err.consent ? <p id={`${id}-consent-error`} className="type-small text-error">{err.consent}</p> : null}
      </div>

      <div aria-hidden="true" className="absolute -left-[9999px] h-px w-px overflow-hidden">
        <label>Leave this empty<input type="text" name="website" tabIndex={-1} autoComplete="off" /></label>
      </div>
      <input ref={elapsed} type="hidden" name="form_elapsed_ms" defaultValue="0" />
      <input type="hidden" name="source" value={source} />
      {campaign ? <input type="hidden" name="campaign" value={campaign} /> : null}

      <div><SubmitButton pending={pending} pendingLabel="Subscribing…">Subscribe</SubmitButton></div>
    </form>
  )
}
