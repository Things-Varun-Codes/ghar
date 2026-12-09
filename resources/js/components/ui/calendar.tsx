import { ChevronDownIcon, ChevronLeftIcon, ChevronRightIcon } from "lucide-react"
import * as React from "react"
import { DayPicker } from "react-day-picker"

import { cn } from "@/lib/utils"

/*
 * react-day-picker's own markup and class names (rdp-*), styled by .shell-calendar in app.css.
 * Days are its plain buttons, not Button: the shell button's hover lift would jitter the grid.
 */
function Calendar({
  className,
  showOutsideDays = false,
  ...props
}: React.ComponentProps<typeof DayPicker>) {
  return (
    <DayPicker
      showOutsideDays={showOutsideDays}
      className={cn("shell-calendar", className)}
      components={{
        Chevron: ({ orientation, className }) => {
          const Icon =
            orientation === "left"
              ? ChevronLeftIcon
              : orientation === "right"
                ? ChevronRightIcon
                : ChevronDownIcon
          return <Icon aria-hidden="true" className={cn("size-4", className)} />
        },
      }}
      {...props}
    />
  )
}

export { Calendar }
