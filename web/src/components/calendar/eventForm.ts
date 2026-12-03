// Turning the event form into what the API takes, and an event back into the form.

import { addDays, wallDate, wallTime } from '@/lib/dates'
import { buildRule, choiceFor, type RepeatChoice } from '@/lib/rrule'
import type { CalendarEvent, EventKind } from '@/lib/types'
import type { EventInput } from '@/hooks/queries'

export interface EventFormState {
  title: string
  kind: EventKind
  allDay: boolean
  startDate: string
  startTime: string
  endDate: string
  endTime: string
  repeat: RepeatChoice
  customRule: string | null
  memberIds: number[]
  calendarId: number | null
  location: string
  notes: string
}

export function blankForm(date: string): EventFormState {
  return {
    title: '',
    kind: 'event',
    allDay: false,
    startDate: date,
    startTime: '18:00',
    endDate: date,
    endTime: '19:00',
    repeat: 'none',
    customRule: null,
    memberIds: [],
    calendarId: null,
    location: '',
    notes: '',
  }
}

export function formFromEvent(event: CalendarEvent): EventFormState {
  const base = blankForm(event.start_date ?? (event.starts_at ? wallDate(event.starts_at) : ''))
  if (event.all_day) {
    base.allDay = true
    base.startDate = event.start_date ?? base.startDate
    base.endDate = event.end_date ?? base.startDate
  } else if (event.starts_at) {
    base.startDate = wallDate(event.starts_at)
    base.startTime = wallTime(event.starts_at)
    base.endDate = event.ends_at ? wallDate(event.ends_at) : base.startDate
    base.endTime = event.ends_at ? wallTime(event.ends_at) : addHour(base.startTime)
  }
  return {
    ...base,
    title: event.title,
    kind: event.kind,
    repeat: choiceFor(event.rrule),
    customRule: event.rrule,
    memberIds: event.member_ids ?? [],
    calendarId: event.named_calendar_id ?? null,
    location: event.location ?? '',
    notes: event.notes ?? '',
  }
}

export function addHour(hhmm: string): string {
  const [h, m] = hhmm.split(':').map(Number)
  return `${String(Math.min(h + 1, 23)).padStart(2, '0')}:${String(m).padStart(2, '0')}`
}

/** Checks the form; returns a message for the first problem, or null. */
export function validate(form: EventFormState): string | null {
  if (!form.title.trim()) return 'Give it a name.'
  if (!form.startDate) return 'Pick a day.'
  if (form.allDay) {
    if (form.endDate && form.endDate < form.startDate) return 'The last day can’t be before the first.'
  } else {
    if (!form.startTime) return 'Pick a start time.'
    const end = `${form.endDate || form.startDate} ${form.endTime || form.startTime}`
    if (end < `${form.startDate} ${form.startTime}`) return 'The end can’t be before the start.'
  }
  return null
}

/** Times go without an offset: the API reads them in the family's time zone. */
export function toInput(form: EventFormState): EventInput {
  const input: EventInput = {
    title: form.title.trim(),
    kind: form.kind,
    all_day: form.allDay,
    rrule: buildRule(form.repeat, form.startDate, form.customRule),
    member_ids: form.memberIds,
    named_calendar_id: form.calendarId,
    location: form.location.trim() || null,
    notes: form.notes.trim() || null,
  }

  if (form.allDay) {
    input.start_date = form.startDate
    input.end_date = form.endDate && form.endDate > form.startDate ? form.endDate : null
    input.starts_at = null
    input.ends_at = null
  } else {
    input.starts_at = `${form.startDate} ${form.startTime}`
    input.ends_at = form.endTime ? `${form.endDate || form.startDate} ${form.endTime}` : null
  }

  return input
}

/** Keep the end on or after the start when the start moves. */
export function moveStart(form: EventFormState, startDate: string): EventFormState {
  const span = form.endDate && form.startDate ? daysApart(form.startDate, form.endDate) : 0
  return { ...form, startDate, endDate: addDays(startDate, Math.max(0, span)) }
}

function daysApart(a: string, b: string): number {
  return Math.round((Date.parse(b) - Date.parse(a)) / 86_400_000)
}
