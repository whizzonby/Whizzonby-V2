"use client"

import { useRouter } from "next/navigation"
import * as React from "react"
import { useActionState } from "react"

import { SubmitButton } from "@/components/forms"
import { Message } from "@/components/system"

import { requestAccessCode, verifyAccessCode, type AccessState } from "../../actions"

/** One-time code flow for documents that require email verification (Sprint 4 §16). */
export function VerifyAccess({ token }: { token: string }) {
  const router = useRouter()
  const [sendState, sendCode, sending] = useActionState(requestAccessCode.bind(null, token), { status: "idle" } as AccessState)
  const [verifyState, verify, verifying] = useActionState(verifyAccessCode.bind(null, token), { status: "idle" } as AccessState)
  const codeRef = React.useRef<HTMLInputElement>(null)

  React.useEffect(() => {
    if (verifyState.status === "verified") router.refresh()
  }, [verifyState.status, router])
  React.useEffect(() => {
    if (sendState.status === "code-sent") codeRef.current?.focus()
  }, [sendState.status])

  const codeSent = sendState.status === "code-sent" || verifyState.status === "code-sent"
  const message = verifyState.message ?? sendState.message

  return (
    <div className="flex flex-col gap-4">
      {message ? (
        <Message tone={sendState.status === "error" || (verifyState.status === "code-sent" && verifyState.message?.includes("not valid")) ? "error" : "info"}>{message}</Message>
      ) : null}
      {!codeSent ? (
        <form action={sendCode}>
          <SubmitButton pending={sending} pendingLabel="Sending a code…">Send me a code</SubmitButton>
        </form>
      ) : (
        <form action={verify} className="flex flex-col gap-3" noValidate>
          <label htmlFor="access-code" className="type-label">6-digit code</label>
          <input
            ref={codeRef} id="access-code" name="code" inputMode="numeric" autoComplete="one-time-code" pattern="[0-9]*" maxLength={6} required
            className="block h-11 w-40 rounded-md border border-input bg-background px-3 type-body tracking-[0.3em]"
          />
          <div className="flex flex-wrap gap-3">
            <SubmitButton pending={verifying} pendingLabel="Checking…">Confirm code</SubmitButton>
          </div>
        </form>
      )}
      {codeSent ? (
        <form action={sendCode}>
          <button type="submit" disabled={sending} className="type-small text-blue underline underline-offset-4">Send a new code</button>
        </form>
      ) : null}
    </div>
  )
}
