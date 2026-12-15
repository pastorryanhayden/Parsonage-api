import { Repeat } from 'lucide-react'

import { formatTime, wallTime } from '@/lib/dates'
import { cn } from '@/lib/utils'
import type { Occurrence } from '@/lib/types'
import { cssColor } from '@/components/common'

/** What a calendar shows for an event: its title without the person's name in front. */
export function eventTitle(occurrence: Occurrence): string {
  return occurrence.display_title || occurrence.title
}

/** The person's name and the title, for hover and screen readers ("Noah: Renflexus"). */
export function eventDescription(occurrence: Occurrence): string {
  const title = eventTitle(occurrence)
  return occurrence.who ? `${occurrence.who}: ${title}` : title
}

/** One event as a row: color bar, time and title. Hovering shows whose it is. */
export function EventLine({ occurrence, onClick, compact }: { occurrence: Occurrence; onClick?: () => void; compact?: boolean }) {
  const colors = occurrence.colors.length ? occurrence.colors : [null]
  const time = occurrence.all_day ? null : formatTime(wallTime(occurrence.starts_at!))
  const description = eventDescription(occurrence)

  return (
    <button
      type="button"
      onClick={onClick}
      title={description}
      aria-label={[time, description, occurrence.repeats && 'repeats'].filter(Boolean).join(', ')}
      className={cn(
        'hover:bg-accent flex w-full min-w-0 items-center gap-2 rounded-md text-left transition-colors',
        compact ? 'px-1 py-0.5 text-xs' : 'px-2 py-1.5 text-sm',
        occurrence.all_day && 'bg-muted/60',
      )}
    >
      <span className="flex h-4 shrink-0 gap-0.5" aria-hidden>
        {colors.slice(0, 4).map((c, i) => (
          <span key={i} className="w-1 rounded-full" style={{ backgroundColor: cssColor(c) }} />
        ))}
      </span>
      {time && <span className="text-muted-foreground shrink-0 tabular-nums">{time}</span>}
      <span className="truncate">{eventTitle(occurrence)}</span>
      {!compact && occurrence.repeats && <Repeat className="text-muted-foreground ml-auto size-3 shrink-0" aria-label="Repeats" />}
    </button>
  )
}
