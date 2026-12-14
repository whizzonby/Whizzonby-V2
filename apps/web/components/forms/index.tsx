"use client"

import { Loader2Icon } from "lucide-react"
import * as React from "react"

import { Button, type ButtonProps } from "@/components/ui/button"
import { Checkbox } from "@/components/ui/checkbox"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { RadioGroup, RadioGroupItem } from "@/components/ui/radio-group"
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select"
import { Textarea } from "@/components/ui/textarea"
import { cn } from "@/lib/utils"

/*
 * Accessible form fields. Each field:
 *  - has a visible <label> linked to the control
 *  - links its hint and error text through aria-describedby
 *  - sets aria-invalid when it has an error, and shows the error as text with an icon-free prefix
 *  - marks required fields in the label text, not by colour alone
 */

interface FieldProps {
  label: string
  name: string
  hint?: string
  error?: string
  required?: boolean
  className?: string
}

function useFieldIds(name: string) {
  const id = React.useId()
  return { inputId: `${name}-${id}`, hintId: `${name}-${id}-hint`, errorId: `${name}-${id}-error` }
}

function describedBy(ids: ReturnType<typeof useFieldIds>, hint?: string, error?: string) {
  return [hint ? ids.hintId : null, error ? ids.errorId : null].filter(Boolean).join(" ") || undefined
}

function FieldShell({ label, hint, error, required, ids, children, className }: Omit<FieldProps, "name"> & { ids: ReturnType<typeof useFieldIds>; children: React.ReactNode }) {
  return (
    <div className={cn("flex flex-col gap-2", className)}>
      <Label htmlFor={ids.inputId} className="type-label">
        {label}
        {required ? <span className="font-normal text-muted-foreground"> (required)</span> : <span className="font-normal text-muted-foreground"> (optional)</span>}
      </Label>
      {hint ? <p id={ids.hintId} className="type-small text-muted-foreground">{hint}</p> : null}
      {children}
      <ValidationMessage id={ids.errorId} message={error} />
    </div>
  )
}

export function ValidationMessage({ id, message }: { id: string; message?: string }) {
  if (!message) return null
  return (
    <p id={id} className="type-small font-semibold text-error">
      <span className="sr-only">Error: </span>
      {message}
    </p>
  )
}

const controlClasses = "h-11 rounded-md border-input bg-background text-base shadow-none aria-invalid:border-error aria-invalid:border-2"

export function TextField({ type = "text", autoComplete, ...p }: FieldProps & { type?: "text" | "email" | "tel" | "url"; autoComplete?: string; defaultValue?: string }) {
  const ids = useFieldIds(p.name)
  return (
    <FieldShell {...p} ids={ids}>
      <Input
        id={ids.inputId} name={p.name} type={type} required={p.required} autoComplete={autoComplete} defaultValue={p.defaultValue}
        aria-invalid={p.error ? true : undefined} aria-describedby={describedBy(ids, p.hint, p.error)}
        className={controlClasses}
      />
    </FieldShell>
  )
}

export function EmailField(p: FieldProps & { defaultValue?: string }) {
  return <TextField {...p} type="email" autoComplete="email" />
}

export function TextAreaField({ rows = 5, maxLength, ...p }: FieldProps & { rows?: number; maxLength?: number }) {
  const ids = useFieldIds(p.name)
  return (
    <FieldShell {...p} ids={ids}>
      <Textarea
        id={ids.inputId} name={p.name} rows={rows} maxLength={maxLength} required={p.required}
        aria-invalid={p.error ? true : undefined} aria-describedby={describedBy(ids, p.hint, p.error)}
        className={cn(controlClasses, "h-auto min-h-28 py-2.5")}
      />
    </FieldShell>
  )
}

export function SelectField({ options, placeholder = "Select an option", ...p }: FieldProps & { options: Array<{ value: string; label: string }>; placeholder?: string }) {
  const ids = useFieldIds(p.name)
  return (
    <FieldShell {...p} ids={ids}>
      <Select name={p.name} required={p.required}>
        <SelectTrigger id={ids.inputId} aria-invalid={p.error ? true : undefined} aria-describedby={describedBy(ids, p.hint, p.error)} className={cn(controlClasses, "w-full data-[size=default]:h-11")}>
          <SelectValue placeholder={placeholder} />
        </SelectTrigger>
        <SelectContent className="rounded-md">
          {options.map((o) => <SelectItem key={o.value} value={o.value}>{o.label}</SelectItem>)}
        </SelectContent>
      </Select>
    </FieldShell>
  )
}

export function CheckboxField({ label, name, hint, error, required }: FieldProps) {
  const ids = useFieldIds(name)
  return (
    <div className="flex flex-col gap-2">
      <div className="flex items-start gap-3">
        <Checkbox id={ids.inputId} name={name} required={required} aria-invalid={error ? true : undefined} aria-describedby={describedBy(ids, hint, error)} className="mt-0.5 size-5 rounded-sm border-input" />
        <div className="flex flex-col gap-1">
          <Label htmlFor={ids.inputId} className="type-body font-normal leading-snug">{label}</Label>
          {hint ? <p id={ids.hintId} className="type-small text-muted-foreground">{hint}</p> : null}
        </div>
      </div>
      <ValidationMessage id={ids.errorId} message={error} />
    </div>
  )
}

export function RadioField({ label, name, hint, error, required, options }: FieldProps & { options: Array<{ value: string; label: string }> }) {
  const ids = useFieldIds(name)
  return (
    <fieldset className="flex flex-col gap-3" aria-describedby={describedBy(ids, hint, error)}>
      <legend className="type-label">{label}{required ? <span className="font-normal text-muted-foreground"> (required)</span> : null}</legend>
      {hint ? <p id={ids.hintId} className="type-small text-muted-foreground">{hint}</p> : null}
      <RadioGroup name={name} required={required} aria-invalid={error ? true : undefined} className="gap-3">
        {options.map((o) => {
          const id = `${ids.inputId}-${o.value}`
          return (
            <div key={o.value} className="flex items-center gap-3">
              <RadioGroupItem value={o.value} id={id} className="size-5 border-input" />
              <Label htmlFor={id} className="type-body font-normal">{o.label}</Label>
            </div>
          )
        })}
      </RadioGroup>
      <ValidationMessage id={ids.errorId} message={error} />
    </fieldset>
  )
}

/**
 * File input foundation. Client-side limits are hints only: the server must validate
 * type, size and content again. Uploads will go to private storage (Sprint 4).
 */
export function FileField({ accept, maxSizeMb = 10, ...p }: FieldProps & { accept?: string; maxSizeMb?: number }) {
  const ids = useFieldIds(p.name)
  const [clientError, setClientError] = React.useState<string>()
  return (
    <FieldShell {...p} error={p.error ?? clientError} hint={p.hint ?? `Maximum ${maxSizeMb} MB.`} ids={ids}>
      <input
        id={ids.inputId} name={p.name} type="file" accept={accept} required={p.required}
        aria-invalid={p.error || clientError ? true : undefined} aria-describedby={describedBy(ids, p.hint ?? "hint", p.error ?? clientError)}
        onChange={(e) => {
          const f = e.currentTarget.files?.[0]
          setClientError(f && f.size > maxSizeMb * 1024 * 1024 ? `The file must be ${maxSizeMb} MB or smaller.` : undefined)
        }}
        className="block w-full type-small file:mr-4 file:h-11 file:cursor-pointer file:rounded-md file:border file:border-navy file:bg-background file:px-4 file:type-button file:text-navy"
      />
    </FieldShell>
  )
}

/** Submit button with a loading state. While pending it stays focusable and sets aria-busy. */
export function SubmitButton({ pending, children, pendingLabel = "Submitting…", ...props }: ButtonProps & { pending?: boolean; pendingLabel?: string }) {
  return (
    <Button type="submit" aria-busy={pending || undefined} aria-disabled={pending || undefined} {...props}>
      {pending ? <Loader2Icon className="size-4 animate-spin" aria-hidden /> : null}
      {pending ? pendingLabel : children}
    </Button>
  )
}
