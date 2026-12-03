import { useState } from 'react'
import { Link } from 'react-router'
import { ChevronLeft, ChevronRight, Plus, UtensilsCrossed } from 'lucide-react'

import { addDays, rangeTitle, shortDate } from '@/lib/dates'
import { cn } from '@/lib/utils'
import type { MealPlanEntry } from '@/lib/types'
import { useWeek } from '@/hooks/queries'
import { useFamily } from '@/hooks/useFamily'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { ErrorAlert, PageHeader } from '@/components/common'
import { MemberFilter } from '@/components/MemberFilter'
import { EventDialog, type EventDialogTarget } from '@/components/calendar/EventDialog'
import { EventLine } from '@/components/calendar/EventLine'

export function mealLabel(entry: MealPlanEntry | undefined): string | null {
  if (!entry) return null
  return entry.recipe?.name ?? entry.text ?? null
}

export function WeekPage() {
  const { members, today } = useFamily()
  const [start, setStart] = useState<string | null>(null)
  const [memberId, setMemberId] = useState<number | null>(null)
  const [dialog, setDialog] = useState<EventDialogTarget | null>(null)
  const first = start ?? today
  const week = useWeek(first, 7, memberId)

  return (
    <>
      <PageHeader
        title="This week"
        subtitle={rangeTitle(first, addDays(first, 6))}
        actions={
          <>
            <Button variant="outline" size="icon" aria-label="Previous week" onClick={() => setStart(addDays(first, -7))}>
              <ChevronLeft />
            </Button>
            <Button variant="outline" onClick={() => setStart(null)} disabled={first === today}>
              Today
            </Button>
            <Button variant="outline" size="icon" aria-label="Next week" onClick={() => setStart(addDays(first, 7))}>
              <ChevronRight />
            </Button>
          </>
        }
      />

      {members.length > 1 && (
        <div className="mb-4">
          <MemberFilter members={members} value={memberId} onChange={setMemberId} />
        </div>
      )}

      {week.isError && <ErrorAlert error={week.error} onRetry={() => week.refetch()} />}

      <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
        {week.isPending
          ? Array.from({ length: 6 }, (_, i) => <Skeleton key={i} className="h-36" />)
          : week.data?.days.map((day) => {
              const dinner = mealLabel(day.meals.find((m) => m.meal === 'dinner'))
              const isToday = day.date === today
              return (
                <Card key={day.date} className={cn('gap-2 py-3', isToday && 'ring-primary/40 ring-2')}>
                  <div className="flex items-center justify-between px-3">
                    <h2 className="text-sm font-semibold">
                      {isToday ? 'Today' : shortDate(day.date).split(',')[0]}
                      <span className="text-muted-foreground ml-1.5 font-normal">{shortDate(day.date).split(', ')[1]}</span>
                    </h2>
                    <Button variant="ghost" size="icon-sm" aria-label={`Add event on ${shortDate(day.date)}`} onClick={() => setDialog({ mode: 'new', date: day.date })}>
                      <Plus />
                    </Button>
                  </div>
                  <div className="grid gap-0.5 px-1">
                    {day.events.length === 0 && <p className="text-muted-foreground px-2 py-1 text-sm">Nothing on the calendar</p>}
                    {day.events.map((o) => (
                      <EventLine key={o.id} occurrence={o} onClick={() => setDialog({ mode: 'open', occurrence: o })} />
                    ))}
                  </div>
                  <Link
                    to={`/meals?start=${first}`}
                    className="text-muted-foreground hover:text-foreground mx-3 flex items-center gap-2 border-t pt-2 text-sm"
                  >
                    <UtensilsCrossed className="size-4 shrink-0" />
                    <span className={cn('truncate', dinner && 'text-foreground')}>{dinner ?? 'No dinner planned'}</span>
                  </Link>
                </Card>
              )
            })}
      </div>

      <EventDialog target={dialog} onClose={() => setDialog(null)} />
    </>
  )
}
