import { useMemo, useState } from 'react'
import { Link } from 'react-router'
import { ChevronLeft, ChevronRight, Plus, Settings } from 'lucide-react'

import { addMonths, monthGrid, monthTitle, shortDate, startOfMonth } from '@/lib/dates'
import { cn } from '@/lib/utils'
import type { Occurrence } from '@/lib/types'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { useEvents, useNamedCalendars } from '@/hooks/queries'
import { useFamily } from '@/hooks/useFamily'
import { Button } from '@/components/ui/button'
import { cssColor, ErrorAlert, PageHeader, Spinner } from '@/components/common'
import { MemberFilter } from '@/components/MemberFilter'
import { EventDialog, type EventDialogTarget } from '@/components/calendar/EventDialog'
import { EventLine } from '@/components/calendar/EventLine'

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']

/** Spreads each occurrence over every day it covers (multi-day events). */
export function byDay(occurrences: Occurrence[], days: string[]): Map<string, Occurrence[]> {
  const map = new Map<string, Occurrence[]>(days.map((d) => [d, []]))
  for (const o of occurrences) {
    for (const d of days) {
      if (o.date <= d && o.end_date >= d) map.get(d)!.push(o)
    }
  }
  return map
}

export function CalendarPage() {
  const { members, today } = useFamily()
  const [month, setMonth] = useState(() => startOfMonth(today))
  const [selected, setSelected] = useState<string>(today)
  const [memberId, setMemberId] = useState<number | null>(null)
  const calendars = useNamedCalendars()
  const [calendarId, setCalendarId] = useState<number | null>(null)
  const [dialog, setDialog] = useState<EventDialogTarget | null>(null)

  const days = useMemo(() => monthGrid(month), [month])
  const events = useEvents(days[0], days[days.length - 1], memberId, calendarId)
  const grouped = useMemo(() => byDay(events.data ?? [], days), [events.data, days])
  const selectedEvents = grouped.get(selected) ?? []

  function goTo(m: string) {
    setMonth(m)
    setSelected(m)
  }

  return (
    <>
      <PageHeader
        title={monthTitle(month)}
        actions={
          <>
            <Button variant="outline" size="icon" aria-label="Previous month" onClick={() => goTo(addMonths(month, -1))}>
              <ChevronLeft />
            </Button>
            <Button
              variant="outline"
              onClick={() => {
                setMonth(startOfMonth(today))
                setSelected(today)
              }}
            >
              Today
            </Button>
            <Button variant="outline" size="icon" aria-label="Next month" onClick={() => goTo(addMonths(month, 1))}>
              <ChevronRight />
            </Button>
            <Button onClick={() => setDialog({ mode: 'new', date: selected, calendarId })}>
              <Plus />
              Event
            </Button>
            <Button variant="ghost" size="icon" asChild>
              <Link to="/calendar/settings" aria-label="Calendar links and outside calendars">
                <Settings />
              </Link>
            </Button>
          </>
        }
      />

      {members.length > 1 && (
        <div className="mb-4">
          <MemberFilter members={members} value={memberId} onChange={setMemberId} />
        </div>
      )}

      {!!calendars.data?.length && (
        <Select value={calendarId === null ? 'all' : String(calendarId)} onValueChange={(value) => setCalendarId(value === 'all' ? null : Number(value))}>
          <SelectTrigger aria-label="Filter by calendar" className="mb-4 w-56"><SelectValue /></SelectTrigger>
          <SelectContent>
            <SelectItem value="all">All calendars</SelectItem>
            {calendars.data.map((calendar) => <SelectItem key={calendar.id} value={String(calendar.id)}>{calendar.name}</SelectItem>)}
          </SelectContent>
        </Select>
      )}

      {events.isError && <ErrorAlert error={events.error} onRetry={() => events.refetch()} />}

      <div className="relative overflow-hidden rounded-lg border">
        {events.isFetching && (
          <div className="absolute top-2 right-2">
            <Spinner className="text-muted-foreground" />
          </div>
        )}
        <div className="bg-muted/50 grid grid-cols-7 border-b text-center text-xs font-medium">
          {WEEKDAYS.map((d) => (
            <div key={d} className="py-1.5">
              {d}
            </div>
          ))}
        </div>
        <div className="grid grid-cols-7" role="grid" aria-label={monthTitle(month)}>
          {days.map((day) => {
            const items = grouped.get(day) ?? []
            const inMonth = day.slice(0, 7) === month.slice(0, 7)
            return (
              <div
                key={day}
                role="gridcell"
                aria-selected={day === selected}
                onClick={() => setSelected(day)}
                onDoubleClick={() => setDialog({ mode: 'new', date: day })}
                className={cn(
                  'min-h-16 cursor-pointer border-r border-b p-1 last:border-r-0 md:min-h-28 [&:nth-child(7n)]:border-r-0',
                  !inMonth && 'bg-muted/30 text-muted-foreground',
                  day === selected && 'bg-accent/60',
                )}
              >
                <div
                  className={cn(
                    'mb-0.5 flex size-6 items-center justify-center rounded-full text-xs',
                    day === today && 'bg-primary text-primary-foreground font-semibold',
                  )}
                >
                  {Number(day.slice(8, 10))}
                </div>
                {/* Phones get dots; wider screens get the titles. */}
                <div className="flex flex-wrap gap-0.5 md:hidden">
                  {items.slice(0, 4).map((o) => (
                    <span key={o.id} className="size-1.5 rounded-full" style={{ backgroundColor: cssColor(o.colors[0]) }} />
                  ))}
                </div>
                <div className="hidden md:grid md:gap-0.5">
                  {items.slice(0, 3).map((o) => (
                    <EventLine
                      key={o.id}
                      compact
                      occurrence={o}
                      onClick={() => {
                        setDialog({ mode: 'open', occurrence: o })
                      }}
                    />
                  ))}
                  {items.length > 3 && <span className="text-muted-foreground px-1 text-xs">+{items.length - 3} more</span>}
                </div>
              </div>
            )
          })}
        </div>
      </div>

      <section className="mt-4">
        <div className="mb-2 flex items-center justify-between">
          <h2 className="font-semibold">{selected === today ? 'Today' : shortDate(selected)}</h2>
          <Button variant="ghost" size="sm" onClick={() => setDialog({ mode: 'new', date: selected, calendarId })}>
            <Plus />
            Add
          </Button>
        </div>
        {selectedEvents.length === 0 ? (
          <p className="text-muted-foreground text-sm">Nothing on the calendar.</p>
        ) : (
          <div className="grid gap-0.5">
            {selectedEvents.map((o) => (
              <EventLine key={o.id} occurrence={o} onClick={() => setDialog({ mode: 'open', occurrence: o })} />
            ))}
          </div>
        )}
      </section>

      <EventDialog target={dialog} onClose={() => setDialog(null)} />
    </>
  )
}
