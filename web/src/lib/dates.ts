// Calendar dates as 'YYYY-MM-DD' strings. Arithmetic runs in UTC so a
// daylight-saving change never moves a day.

const WEEKDAYS_SHORT = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']
const MONTHS = [
  'January',
  'February',
  'March',
  'April',
  'May',
  'June',
  'July',
  'August',
  'September',
  'October',
  'November',
  'December',
]

function toUtc(date: string): Date {
  const [y, m, d] = date.split('-').map(Number)
  return new Date(Date.UTC(y, m - 1, d))
}

function fromUtc(d: Date): string {
  return d.toISOString().slice(0, 10)
}

export function addDays(date: string, days: number): string {
  const d = toUtc(date)
  d.setUTCDate(d.getUTCDate() + days)
  return fromUtc(d)
}

export function addMonths(date: string, months: number): string {
  const d = toUtc(date)
  const day = d.getUTCDate()
  d.setUTCDate(1)
  d.setUTCMonth(d.getUTCMonth() + months)
  const last = new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + 1, 0)).getUTCDate()
  d.setUTCDate(Math.min(day, last))
  return fromUtc(d)
}

export function weekday(date: string): number {
  return toUtc(date).getUTCDay()
}

/** Sunday on or before the date (the family's week starts on Sunday). */
export function startOfWeek(date: string): string {
  return addDays(date, -weekday(date))
}

export function startOfMonth(date: string): string {
  return date.slice(0, 8) + '01'
}

export function daysBetween(from: string, to: string): number {
  return Math.round((toUtc(to).getTime() - toUtc(from).getTime()) / 86_400_000)
}

/** Six full weeks covering the month, Sunday first, for a month grid. */
export function monthGrid(date: string): string[] {
  const first = startOfWeek(startOfMonth(date))
  return Array.from({ length: 42 }, (_, i) => addDays(first, i))
}

/** Today's date in a time zone (the family's, not the browser's). */
export function today(timeZone?: string): string {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(new Date())
  const get = (t: string) => parts.find((p) => p.type === t)?.value ?? ''
  return `${get('year')}-${get('month')}-${get('day')}`
}

export function monthName(date: string): string {
  return MONTHS[toUtc(date).getUTCMonth()]
}

export function monthTitle(date: string): string {
  return `${monthName(date)} ${date.slice(0, 4)}`
}

export function shortWeekday(date: string): string {
  return WEEKDAYS_SHORT[weekday(date)]
}

/** "Sat, Dec 5" */
export function shortDate(date: string): string {
  return `${shortWeekday(date)}, ${monthName(date).slice(0, 3)} ${Number(date.slice(8, 10))}`
}

/** "Dec 5 – 11" or "Dec 27 – Jan 2" */
export function rangeTitle(start: string, end: string): string {
  const sm = monthName(start).slice(0, 3)
  const em = monthName(end).slice(0, 3)
  const sd = Number(start.slice(8, 10))
  const ed = Number(end.slice(8, 10))
  return sm === em ? `${sm} ${sd} – ${ed}` : `${sm} ${sd} – ${em} ${ed}`
}

/**
 * The family-time clock reading of an API timestamp. The API sends times in
 * the family's zone ("2026-12-05T18:00:00-06:00"), so the wall time is the
 * text itself; no browser time-zone conversion.
 */
export function wallTime(iso: string): string {
  return iso.slice(11, 16)
}

export function wallDate(iso: string): string {
  return iso.slice(0, 10)
}

/** "6 PM", "6:30 PM" */
export function formatTime(hhmm: string): string {
  const [h, m] = hhmm.split(':').map(Number)
  const suffix = h >= 12 ? 'PM' : 'AM'
  const hour = h % 12 === 0 ? 12 : h % 12
  return m === 0 ? `${hour} ${suffix}` : `${hour}:${String(m).padStart(2, '0')} ${suffix}`
}

/** Every IANA zone the browser knows, for the family's time zone picker. */
export function timeZones(): string[] {
  const intl = Intl as unknown as { supportedValuesOf?: (key: string) => string[] }
  return intl.supportedValuesOf?.('timeZone') ?? ['America/Chicago', 'America/New_York', 'America/Denver', 'America/Los_Angeles']
}

export function browserTimeZone(): string {
  return Intl.DateTimeFormat().resolvedOptions().timeZone || 'America/Chicago'
}
