import { toast } from 'sonner'
import { CalendarClock } from 'lucide-react'

import { errorMessage } from '@/lib/api'
import { dinnerEventLabel } from '@/lib/meals'
import { cn } from '@/lib/utils'
import type { DinnerEvent } from '@/lib/types'
import { useSetMeal } from '@/hooks/queries'
import { Button } from '@/components/ui/button'
import { Spinner } from '@/components/common'

/**
 * A calendar event lands on dinnertime: offer to mark the night out, with
 * the event's name as the note. Only a suggestion; nothing changes until tapped.
 */
export function DinnerSuggestion({ date, events, className }: { date: string; events: DinnerEvent[]; className?: string }) {
  const save = useSetMeal()
  if (events.length === 0) return null
  const first = events[0]

  function markOut() {
    save.mutate(
      { date, meal: 'dinner', kind: 'out', text: first.title },
      { onError: (e) => toast.error(errorMessage(e)) },
    )
  }

  return (
    <div className={cn('text-muted-foreground flex items-center gap-2 text-xs', className)}>
      <CalendarClock className="size-3.5 shrink-0" aria-hidden />
      <span className="min-w-0 truncate">
        {dinnerEventLabel(first)}
        {events.length > 1 && ` and ${events.length - 1} more`}
      </span>
      <Button variant="outline" size="sm" className="ml-auto h-7 shrink-0 px-2 text-xs" onClick={markOut} disabled={save.isPending}>
        {save.isPending && <Spinner />}
        Mark eating out
      </Button>
    </div>
  )
}
