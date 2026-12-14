import * as React from "react"
import { cva, type VariantProps } from "class-variance-authority"
import { Slot } from "radix-ui"

import { cn } from "@/lib/utils"

/**
 * Whizzonby buttons. Square-ish corners (4px), solid fills, no gradients or glows.
 * Every size gives a touch target of at least 44px, except `sm`, which is for dense admin-style lists only.
 */
const buttonVariants = cva(
  "inline-flex shrink-0 items-center justify-center gap-2 rounded-md border type-button whitespace-nowrap transition-colors duration-150 disabled:pointer-events-none disabled:border-transparent disabled:bg-disabled-surface disabled:text-disabled aria-disabled:pointer-events-none aria-disabled:bg-disabled-surface aria-disabled:text-disabled [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*='size-'])]:size-4",
  {
    variants: {
      variant: {
        /** Main call to action. Navy on light surfaces. */
        primary: "border-navy bg-navy text-white hover:border-navy-900 hover:bg-navy-900",
        /** Secondary action in Corporate Blue. */
        secondary: "border-blue bg-blue text-white hover:border-blue-700 hover:bg-blue-700",
        /** Low emphasis. Inherits the surface colour, so it works on light and dark sections. */
        outline: "border-current bg-transparent text-foreground hover:bg-foreground/5",
        /** Inverse primary for dark (navy) sections. */
        inverse: "border-warm bg-warm text-navy hover:border-white hover:bg-white",
        ghost: "border-transparent bg-transparent text-foreground hover:bg-foreground/5",
        destructive: "border-error bg-error text-white hover:opacity-90",
        /** Text link styled as an action. */
        link: "h-auto border-transparent px-0 text-blue underline underline-offset-4 decoration-1 hover:decoration-2",
      },
      size: {
        sm: "h-9 px-3 text-sm",
        md: "h-11 px-5",
        lg: "h-12 px-6 text-base",
        icon: "size-11",
      },
    },
    compoundVariants: [{ variant: "link", class: "h-auto px-0" }],
    defaultVariants: { variant: "primary", size: "md" },
  }
)

type ButtonProps = React.ComponentProps<"button"> &
  VariantProps<typeof buttonVariants> & {
    /** Render as the child element (for example a Next.js <Link>) while keeping button styling. */
    asChild?: boolean
  }

function Button({ className, variant, size, asChild = false, ...props }: ButtonProps) {
  const Comp = asChild ? Slot.Root : "button"
  return <Comp data-slot="button" className={cn(buttonVariants({ variant, size, className }))} {...props} />
}

export { Button, buttonVariants, type ButtonProps }
