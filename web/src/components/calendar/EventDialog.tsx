import { useEffect, useState, type FormEvent } from 'react'
import { toast } from 'sonner'
import { Lock, MapPin, Repeat, Trash2, Users } from 'lucide-react'

import { errorMessage } from '@/lib/api'
import { formatTime, shortDate, wallTime } from '@/lib/dates'
import { describeRule, REPEAT_LABELS, type RepeatChoice } from '@/lib/rrule'
import type { Occurrence } from '@/lib/types'
import { useDeleteEvent, useEvent, useNamedCalendars, useSaveEvent } from '@/hooks/queries'
import { useFamily } from '@/hooks/useFamily'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import { ColorDot, Field, Spinner } from '@/components/common'
import { EventReminder } from './EventReminder'
import { eventTitle } from './EventLine'
import { addHour, blankForm, formFromEvent, moveStart, toInput, validate, type EventFormState } from './eventForm'

export type EventDialogTarget = { mode: 'new'; date: string; calendarId?: number | null } | { mode: 'open'; occurrence: Occurrence }

export function EventDialog({ target, onClose }: { target: EventDialogTarget | null; onClose: () => void }) {
  return (
    <Dialog open={target !== null} onOpenChange={(open) => !open && onClose()}>
      {target && (
        <DialogContent className="sm:max-w-lg">
          {target.mode === 'open' && target.occurrence.read_only ? (
            <ReadOnlyEvent occurrence={target.occurrence} />
          ) : (
            <EventEditor key={target.mode === 'new' ? `new-${target.date}` : target.occurrence.id} target={target} onDone={onClose} />
          )}
        </DialogContent>
      )}
    </Dialog>
  )
}

function When({ occurrence }: { occurrence: Occurrence }) {
  if (occurrence.all_day) {
    return (
      <>
        {shortDate(occurrence.date)}
        {occurrence.end_date !== occurrence.date && ` – ${shortDate(occurrence.end_date)}`}, all day
      </>
    )
  }
  return (
    <>
      {shortDate(occurrence.date)}, {formatTime(wallTime(occurrence.starts_at!))}
      {occurrence.ends_at && ` – ${formatTime(wallTime(occurrence.ends_at))}`}
    </>
  )
}

function ReadOnlyEvent({ occurrence }: { occurrence: Occurrence }) {
  return (
    <>
      <DialogHeader>
        <DialogTitle>{eventTitle(occurrence)}</DialogTitle>
        <DialogDescription>
          <When occurrence={occurrence} />
        </DialogDescription>
      </DialogHeader>
      <div className="grid gap-2 text-sm">
        {occurrence.who && (
          <p className="flex items-center gap-2">
            <Users className="text-muted-foreground size-4" />
            {occurrence.who}
          </p>
        )}
        {occurrence.location && (
          <p className="flex items-center gap-2">
            <MapPin className="text-muted-foreground size-4" />
            {occurrence.location}
          </p>
        )}
        {occurrence.notes && <p className="text-muted-foreground whitespace-pre-wrap">{occurrence.notes}</p>}
        <p className="text-muted-foreground flex items-center gap-2">
          <Lock className="size-4" />
          From {occurrence.calendar ?? 'another calendar'}, so change it there.
        </p>
      </div>
      <EventReminder eventId={occurrence.event_id} />
    </>
  )
}

function EventEditor({ target, onDone }: { target: EventDialogTarget; onDone: () => void }) {
  const { members } = useFamily()
  const eventId = target.mode === 'open' ? target.occurrence.event_id : null
  const event = useEvent(eventId)
  const save = useSaveEvent()
  const calendars = useNamedCalendars()
  const remove = useDeleteEvent()

  const [form, setForm] = useState<EventFormState>(() => target.mode === 'new'
    ? { ...blankForm(target.date), calendarId: target.calendarId ?? null }
    : blankForm(target.occurrence.date))
  const [loaded, setLoaded] = useState(target.mode === 'new')
  const [problem, setProblem] = useState<string | null>(null)
  const [confirmDelete, setConfirmDelete] = useState(false)

  useEffect(() => {
    if (event.data && !loaded) {
      setForm(formFromEvent(event.data))
      setLoaded(true)
    }
  }, [event.data, loaded])

  const set = <K extends keyof EventFormState>(key: K, value: EventFormState[K]) => setForm((f) => ({ ...f, [key]: value }))

  function submit(e: FormEvent) {
    e.preventDefault()
    const issue = validate(form)
    setProblem(issue)
    if (issue) return
    save.mutate(
      { id: eventId ?? undefined, ...toInput(form) },
      {
        onSuccess: () => {
          toast.success(eventId ? 'Event saved' : 'Event added')
          onDone()
        },
        onError: (err) => setProblem(errorMessage(err)),
      },
    )
  }

  function destroy(scope: 'one' | 'following' | 'all') {
    if (!eventId || target.mode !== 'open') return
    const date = target.occurrence.date
    remove.mutate(
      { id: eventId, date: scope === 'all' ? undefined : date, following: scope === 'following' },
      {
        onSuccess: () => {
          toast.success(scope === 'one' ? `Skipped ${shortDate(date)}` : 'Event deleted')
          onDone()
        },
        onError: (err) => toast.error(errorMessage(err)),
      },
    )
  }

  const repeats = Boolean(event.data?.rrule)
  const repeatOptions = Object.entries(REPEAT_LABELS) as [RepeatChoice, string][]

  if (!loaded) {
    return (
      <div className="flex justify-center py-10">
        <DialogTitle className="sr-only">Loading event</DialogTitle>
        <Spinner className="size-6" />
      </div>
    )
  }

  return (
    <form onSubmit={submit} className="grid gap-4">
      <DialogHeader>
        <DialogTitle>{eventId ? 'Edit event' : 'New event'}</DialogTitle>
        {repeats && (
          <DialogDescription className="flex items-center gap-1.5">
            <Repeat className="size-3.5" />
            {describeRule(event.data?.rrule)}. Changes apply to every repeat.
          </DialogDescription>
        )}
      </DialogHeader>

      {!!calendars.data?.length && (
        <Field label="Calendar" htmlFor="event-calendar">
          <Select value={form.calendarId === null ? 'household' : String(form.calendarId)} onValueChange={(value) => set('calendarId', value === 'household' ? null : Number(value))}>
            <SelectTrigger id="event-calendar"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value="household">Household</SelectItem>
              {calendars.data.map((calendar) => <SelectItem key={calendar.id} value={String(calendar.id)}>{calendar.name}</SelectItem>)}
            </SelectContent>
          </Select>
        </Field>
      )}

      <Field label="What" htmlFor="event-title">
        <Input id="event-title" value={form.title} onChange={(e) => set('title', e.target.value)} placeholder="Molly vs. Calvary" autoFocus />
      </Field>

      <div className="flex items-center gap-2">
        <Switch id="all-day" checked={form.allDay} onCheckedChange={(v) => set('allDay', v)} />
        <label htmlFor="all-day" className="text-sm">
          All day
        </label>
      </div>

      <div className="grid grid-cols-2 gap-3">
        <Field label={form.allDay ? 'First day' : 'Starts'} htmlFor="start-date">
          <Input id="start-date" type="date" value={form.startDate} onChange={(e) => setForm((f) => moveStart(f, e.target.value))} />
        </Field>
        {!form.allDay && (
          <Field label="At" htmlFor="start-time">
            <Input
              id="start-time"
              type="time"
              value={form.startTime}
              onChange={(e) => setForm((f) => ({ ...f, startTime: e.target.value, endTime: f.endTime > e.target.value ? f.endTime : addHour(e.target.value) }))}
            />
          </Field>
        )}
        <Field label={form.allDay ? 'Last day' : 'Ends'} htmlFor="end-date">
          <Input id="end-date" type="date" value={form.endDate} min={form.startDate} onChange={(e) => set('endDate', e.target.value)} />
        </Field>
        {!form.allDay && (
          <Field label="At" htmlFor="end-time">
            <Input id="end-time" type="time" value={form.endTime} onChange={(e) => set('endTime', e.target.value)} />
          </Field>
        )}
      </div>

      <div className="grid grid-cols-2 gap-3">
        <Field label="Repeats">
          <Select value={form.repeat} onValueChange={(v) => set('repeat', v as RepeatChoice)}>
            <SelectTrigger className="w-full" aria-label="Repeats">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {repeatOptions.map(([value, label]) => (
                <SelectItem key={value} value={value}>
                  {label}
                </SelectItem>
              ))}
              {form.customRule && form.repeat === 'custom' && <SelectItem value="custom">{describeRule(form.customRule)}</SelectItem>}
            </SelectContent>
          </Select>
        </Field>
        <Field label="Kind">
          <Select value={form.kind} onValueChange={(v) => set('kind', v as EventFormState['kind'])}>
            <SelectTrigger className="w-full" aria-label="Kind">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="event">Event</SelectItem>
              <SelectItem value="birthday">Birthday</SelectItem>
              <SelectItem value="anniversary">Anniversary</SelectItem>
            </SelectContent>
          </Select>
        </Field>
      </div>

      <fieldset className="grid gap-2">
        <legend className="mb-1.5 text-sm font-medium">Who</legend>
        <div className="flex flex-wrap gap-x-4 gap-y-2">
          {members.map((m) => (
            <label key={m.id} className="flex items-center gap-2 text-sm">
              <Checkbox
                checked={form.memberIds.includes(m.id)}
                onCheckedChange={(checked) =>
                  set('memberIds', checked ? [...form.memberIds, m.id] : form.memberIds.filter((id) => id !== m.id))
                }
              />
              <ColorDot color={m.color} />
              {m.name}
            </label>
          ))}
        </div>
        <p className="text-muted-foreground text-xs">Leave everyone unticked for the whole family.</p>
      </fieldset>

      <Field label="Where" htmlFor="event-location">
        <Input id="event-location" value={form.location} onChange={(e) => set('location', e.target.value)} />
      </Field>
      <Field label="Notes" htmlFor="event-notes">
        <Textarea id="event-notes" value={form.notes} onChange={(e) => set('notes', e.target.value)} rows={2} />
      </Field>

      {problem && (
        <p role="alert" className="text-destructive text-sm">
          {problem}
        </p>
      )}

      {eventId !== null && <EventReminder eventId={eventId} repeats={repeats} />}

      {confirmDelete && target.mode === 'open' ? (
        <div className="bg-muted/50 grid gap-2 rounded-md border p-3">
          <p className="text-sm font-medium">Delete “{form.title}”?</p>
          <div className="flex flex-wrap gap-2">
            {repeats ? (
              <>
                <Button type="button" size="sm" variant="outline" onClick={() => destroy('one')} disabled={remove.isPending}>
                  Just {shortDate(target.occurrence.date)}
                </Button>
                <Button type="button" size="sm" variant="outline" onClick={() => destroy('following')} disabled={remove.isPending}>
                  This and later ones
                </Button>
                <Button type="button" size="sm" variant="destructive" onClick={() => destroy('all')} disabled={remove.isPending}>
                  Every one
                </Button>
              </>
            ) : (
              <Button type="button" size="sm" variant="destructive" onClick={() => destroy('all')} disabled={remove.isPending}>
                Delete
              </Button>
            )}
            <Button type="button" size="sm" variant="ghost" onClick={() => setConfirmDelete(false)}>
              Keep it
            </Button>
          </div>
        </div>
      ) : (
        <DialogFooter className="sm:justify-between">
          {eventId ? (
            <Button type="button" variant="ghost" className="text-destructive" onClick={() => setConfirmDelete(true)}>
              <Trash2 />
              Delete
            </Button>
          ) : (
            <span />
          )}
          <Button type="submit" disabled={save.isPending}>
            {save.isPending && <Spinner />}
            {eventId ? 'Save' : 'Add event'}
          </Button>
        </DialogFooter>
      )}
    </form>
  )
}
