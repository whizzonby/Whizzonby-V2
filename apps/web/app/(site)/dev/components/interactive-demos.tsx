"use client"

import { ChevronDownIcon, InfoIcon } from "lucide-react"
import { toast } from "sonner"

import { Accordion, AccordionContent, AccordionItem, AccordionTrigger } from "@/components/ui/accordion"
import { Button } from "@/components/ui/button"
import { Toaster } from "@/components/ui/sonner"
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from "@/components/ui/dialog"
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from "@/components/ui/dropdown-menu"
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs"
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip"

export function InteractiveDemos() {
  return (
    // Tooltips and toasts are only used on this showcase, so their providers live here, not in the root layout.
    <TooltipProvider delayDuration={200}>
    <div className="grid gap-10 md:grid-cols-2">
      {/* Toasts are only used here (the public site has none), so the Toaster isn't in the root layout. */}
      <Toaster />
      <div className="flex flex-wrap items-start gap-3">
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <Button variant="outline">Dropdown <ChevronDownIcon aria-hidden /></Button>
          </DropdownMenuTrigger>
          <DropdownMenuContent className="rounded-md">
            <DropdownMenuItem>First option</DropdownMenuItem>
            <DropdownMenuItem>Second option</DropdownMenuItem>
          </DropdownMenuContent>
        </DropdownMenu>

        <Dialog>
          <DialogTrigger asChild><Button variant="secondary">Open dialog</Button></DialogTrigger>
          <DialogContent className="rounded-md">
            <DialogHeader>
              <DialogTitle>Dialog title</DialogTitle>
              <DialogDescription>Focus is trapped inside the dialog and returns to the trigger when it closes. Escape closes it.</DialogDescription>
            </DialogHeader>
            <DialogFooter>
              <DialogClose asChild><Button>Close</Button></DialogClose>
            </DialogFooter>
          </DialogContent>
        </Dialog>

        <Tooltip>
          <TooltipTrigger asChild>
            <Button variant="ghost" size="icon" aria-label="More information"><InfoIcon aria-hidden /></Button>
          </TooltipTrigger>
          <TooltipContent>Tooltips supplement text, never replace it.</TooltipContent>
        </Tooltip>

        <Button variant="outline" onClick={() => toast.success("Notification example", { description: "Announced to screen readers." })}>
          Show notification
        </Button>
      </div>

      <Tabs defaultValue="one">
        <TabsList className="rounded-md">
          <TabsTrigger value="one">Overview</TabsTrigger>
          <TabsTrigger value="two">Approach</TabsTrigger>
        </TabsList>
        <TabsContent value="one" className="pt-4 type-body">Tab panels use arrow-key navigation between tabs.</TabsContent>
        <TabsContent value="two" className="pt-4 type-body">Second panel content.</TabsContent>
      </Tabs>

      <Accordion type="single" collapsible className="md:col-span-2">
        <AccordionItem value="a">
          <AccordionTrigger className="type-h6">How is the accordion operated?</AccordionTrigger>
          <AccordionContent className="type-body">With Enter or Space on the heading button. The expanded state is exposed via aria-expanded.</AccordionContent>
        </AccordionItem>
        <AccordionItem value="b">
          <AccordionTrigger className="type-h6">Second question</AccordionTrigger>
          <AccordionContent className="type-body">Answer content.</AccordionContent>
        </AccordionItem>
      </Accordion>
    </div>
    </TooltipProvider>
  )
}
