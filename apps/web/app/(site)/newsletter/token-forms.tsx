"use client"

import Link from "next/link"
import * as React from "react"
import { useActionState } from "react"

import { SubmitButton } from "@/components/forms"
import { Message } from "@/components/system"
import type { NewsletterPreferences } from "@/types/insights"

import { confirmNewsletter, type ConfirmState } from "./confirm-action"
import { savePreferences, unsubscribeNewsletter, type PreferencesState } from "./actions"

/*
 * Forms behind the personal links in newsletter emails (Sprint 6 §21). Confirming and
 * unsubscribing need a button press (a POST), so link scanners that open emails never act on them.
 */

function useFocusOnChange<T>(value: T) {
  const ref = React.useRef<HTMLHeadingElement>(null)
  React.useEffect(() => { ref.current?.focus() }, [value])
  return ref
}

export function ConfirmForm({ token }: { token: string }) {
  const [state, action, pending] = useActionState<ConfirmState, FormData>(confirmNewsletter, { status: "idle" })
  const heading = useFocusOnChange(state.status)

  if (state.status === "confirmed") {
    return (
      <div className="flex flex-col gap-4" role="status">
        <h2 ref={heading} tabIndex={-1} className="type-h3 focus:outline-none">You&apos;re subscribed</h2>
        <p className="type-body">Thank you for confirming. We&apos;ve sent a short email with links to change your topics or unsubscribe.</p>
        {state.manageToken ? <p><Link href={`/newsletter/preferences?token=${state.manageToken}`} className="font-semibold underline underline-offset-4">Choose your topics</Link></p> : null}
        <p><Link href="/insights" className="underline underline-offset-4">Read the latest insights</Link></p>
      </div>
    )
  }
  return (
    <form action={action} className="flex flex-col gap-5">
      {state.status === "invalid" ? (
        <Message tone="warning" title="This confirmation link has expired or has already been used">
          Links last 7 days. <Link href="/newsletter" className="underline underline-offset-4">Subscribe again</Link> to get a new one.
        </Message>
      ) : null}
      <p className="type-body">Press the button to confirm you want to receive the Whizzonby newsletter at this address.</p>
      <input type="hidden" name="token" value={token} />
      <div><SubmitButton pending={pending} pendingLabel="Confirming…">Confirm my subscription</SubmitButton></div>
    </form>
  )
}

export function PreferencesForm({ token, prefs }: { token: string; prefs: NewsletterPreferences }) {
  const [state, action, pending] = useActionState<PreferencesState, FormData>(savePreferences, { status: "idle" })
  return (
    <form action={action} className="flex flex-col gap-6">
      {state.status === "saved" ? <Message tone="success">Your topics have been saved.</Message> : null}
      {state.status === "error" ? <Message tone="error">{state.message}</Message> : null}
      <p className="type-body">Subscribed as <strong>{prefs.email}</strong>{prefs.subscribed_since ? <> since {new Date(prefs.subscribed_since).toLocaleDateString("en-GB", { day: "numeric", month: "long", year: "numeric", timeZone: "UTC" })}</> : null}.</p>
      <fieldset className="flex flex-col gap-3">
        <legend className="type-small font-semibold">Topics (choose none to receive everything)</legend>
        <div className="grid gap-2 sm:grid-cols-2">
          {prefs.choices.map((t) => (
            <label key={t.slug} className="flex items-center gap-3 type-small">
              <input type="checkbox" name="topics" value={t.slug} defaultChecked={prefs.topics.includes(t.slug)} className="size-5 accent-navy" />{t.title}
            </label>
          ))}
        </div>
      </fieldset>
      <input type="hidden" name="token" value={token} />
      <div className="flex flex-wrap gap-4">
        <SubmitButton pending={pending} pendingLabel="Saving…">Save my topics</SubmitButton>
        <Link href={`/newsletter/unsubscribe?token=${token}`} className="self-center type-small underline underline-offset-4">Unsubscribe instead</Link>
      </div>
    </form>
  )
}

export function UnsubscribeForm({ token }: { token: string }) {
  const [state, action, pending] = useActionState<PreferencesState, FormData>(unsubscribeNewsletter, { status: "idle" })
  const heading = useFocusOnChange(state.status)
  if (state.status === "unsubscribed") {
    return (
      <div className="flex flex-col gap-4" role="status">
        <h2 ref={heading} tabIndex={-1} className="type-h3 focus:outline-none">You&apos;ve been unsubscribed</h2>
        <p className="type-body">We won&apos;t send you the newsletter again. Your address is kept only as a protected record that you opted out, so it is never added back by mistake.</p>
      </div>
    )
  }
  return (
    <form action={action} className="flex flex-col gap-5">
      {state.status === "error" ? <Message tone="error">{state.message}</Message> : null}
      <p className="type-body">Press the button to stop receiving the Whizzonby newsletter.</p>
      <input type="hidden" name="token" value={token} />
      <div><SubmitButton pending={pending} pendingLabel="Unsubscribing…">Unsubscribe</SubmitButton></div>
    </form>
  )
}
