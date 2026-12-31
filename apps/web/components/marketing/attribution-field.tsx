"use client"

import * as React from "react"

import { readAttribution } from "@/lib/attribution"

/**
 * Hidden "attribution" field for any enquiry form (Sprint 6 §34). Filled at submit time from
 * this session's campaign touches, and only with marketing consent; otherwise it stays "{}".
 */
export function AttributionField() {
  const ref = React.useRef<HTMLInputElement>(null)
  React.useEffect(() => {
    const form = ref.current?.form
    if (!form) return
    const fill = () => { if (ref.current) ref.current.value = JSON.stringify(readAttribution()) }
    form.addEventListener("submit", fill, { capture: true })
    return () => form.removeEventListener("submit", fill, { capture: true })
  }, [])
  return <input ref={ref} type="hidden" name="attribution" defaultValue="{}" />
}
