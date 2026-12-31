"use server"

import { apiPost } from "@/lib/api/client"

export interface ConfirmState { status: "idle" | "confirmed" | "invalid"; manageToken?: string }

export async function confirmNewsletter(_prev: ConfirmState, formData: FormData): Promise<ConfirmState> {
  const token = String(formData.get("token") ?? "")
  if (!/^[A-Za-z0-9]{20,128}$/.test(token)) return { status: "invalid" }
  try {
    const res = await apiPost<{ confirmed: boolean; manage_token: string | null }>("/newsletter/confirm", { token }, null)
    return res.confirmed ? { status: "confirmed", manageToken: res.manage_token ?? undefined } : { status: "invalid" }
  } catch {
    return { status: "invalid" }
  }
}
