"use client"

import * as React from "react"

import { Message } from "@/components/system"

/**
 * Component-level error boundary. Isolates a failing widget so the rest of the page still renders.
 * Route-level errors are handled by app/error.tsx and app/global-error.tsx.
 */
export class ErrorBoundary extends React.Component<
  { children: React.ReactNode; fallback?: React.ReactNode },
  { hasError: boolean }
> {
  state = { hasError: false }

  static getDerivedStateFromError() {
    return { hasError: true }
  }

  componentDidCatch(error: Error) {
    console.error("[ErrorBoundary]", error.name)
  }

  render() {
    if (this.state.hasError) {
      return this.props.fallback ?? <Message tone="error" title="This section could not be displayed.">Please refresh the page or try again later.</Message>
    }
    return this.props.children
  }
}
