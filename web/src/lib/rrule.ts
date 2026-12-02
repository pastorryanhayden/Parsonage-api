// The few repeat choices the event form offers, as RFC 5545 rules the API accepts.

import { weekday } from './dates'

export type RepeatChoice = 'none' | 'daily' | 'weekdays' | 'weekly' | 'biweekly' | 'monthly' | 'yearly' | 'custom'

const DAY_CODES = ['SU', 'MO', 'TU', 'WE', 'TH', 'FR', 'SA']
const DAY_NAMES = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']

export const REPEAT_LABELS: Record<Exclude<RepeatChoice, 'custom'>, string> = {
  none: 'Doesn’t repeat',
  daily: 'Every day',
  weekdays: 'Every weekday (Mon–Fri)',
  weekly: 'Every week',
  biweekly: 'Every other week',
  monthly: 'Every month',
  yearly: 'Every year',
}

function parts(rule: string): Record<string, string> {
  const out: Record<string, string> = {}
  for (const piece of rule.replace(/^RRULE:/i, '').split(';')) {
    const [k, v] = piece.split('=')
    if (k && v) out[k.toUpperCase()] = v.toUpperCase()
  }
  return out
}

/** Builds the rule for a choice, anchored on the event's first day. */
export function buildRule(choice: RepeatChoice, startDate: string, custom?: string | null): string | null {
  const code = DAY_CODES[weekday(startDate)]
  switch (choice) {
    case 'none':
      return null
    case 'daily':
      return 'FREQ=DAILY'
    case 'weekdays':
      return 'FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR'
    case 'weekly':
      return `FREQ=WEEKLY;BYDAY=${code}`
    case 'biweekly':
      return `FREQ=WEEKLY;INTERVAL=2;BYDAY=${code}`
    case 'monthly':
      return `FREQ=MONTHLY;BYMONTHDAY=${Number(startDate.slice(8, 10))}`
    case 'yearly':
      return 'FREQ=YEARLY'
    case 'custom':
      return custom ?? null
  }
}

/** Which simple choice a stored rule matches, or 'custom' (kept as is). */
export function choiceFor(rule: string | null | undefined): RepeatChoice {
  if (!rule) return 'none'
  const p = parts(rule)
  if (p.COUNT || p.UNTIL) return 'custom'
  const interval = Number(p.INTERVAL ?? '1')
  const keys = Object.keys(p).filter((k) => k !== 'INTERVAL' && k !== 'WKST')
  if (p.FREQ === 'DAILY' && interval === 1 && keys.length === 1) return 'daily'
  if (p.FREQ === 'YEARLY' && interval === 1 && keys.length === 1) return 'yearly'
  if (p.FREQ === 'MONTHLY' && interval === 1 && keys.every((k) => k === 'FREQ' || k === 'BYMONTHDAY')) return 'monthly'
  if (p.FREQ === 'WEEKLY' && keys.every((k) => k === 'FREQ' || k === 'BYDAY')) {
    if (p.BYDAY === 'MO,TU,WE,TH,FR' && interval === 1) return 'weekdays'
    const oneDay = !p.BYDAY || !p.BYDAY.includes(',')
    if (oneDay && interval === 1) return 'weekly'
    if (oneDay && interval === 2) return 'biweekly'
  }
  return 'custom'
}

/** A plain-words version of a rule, for an event's details. */
export function describeRule(rule: string | null | undefined): string {
  if (!rule) return REPEAT_LABELS.none
  const p = parts(rule)
  const interval = Number(p.INTERVAL ?? '1')
  const days = (p.BYDAY ?? '')
    .split(',')
    .filter(Boolean)
    .map((d) => DAY_NAMES[DAY_CODES.indexOf(d.replace(/^[+-]?\d+/, ''))] ?? d)

  let text: string
  switch (p.FREQ) {
    case 'DAILY':
      text = interval === 1 ? 'Every day' : `Every ${interval} days`
      break
    case 'WEEKLY':
      if (p.BYDAY === 'MO,TU,WE,TH,FR' && interval === 1) {
        text = 'Every weekday'
      } else {
        const every = interval === 1 ? 'Every week' : interval === 2 ? 'Every other week' : `Every ${interval} weeks`
        text = days.length ? `${every} on ${joinWords(days)}` : every
      }
      break
    case 'MONTHLY':
      text = interval === 1 ? 'Every month' : `Every ${interval} months`
      if (p.BYMONTHDAY) text += ` on the ${ordinal(Number(p.BYMONTHDAY))}`
      break
    case 'YEARLY':
      text = interval === 1 ? 'Every year' : `Every ${interval} years`
      break
    default:
      text = 'Repeats'
  }

  if (p.COUNT) text += `, ${p.COUNT} times`
  if (p.UNTIL) {
    const u = p.UNTIL
    text += `, until ${Number(u.slice(4, 6))}/${Number(u.slice(6, 8))}/${u.slice(0, 4)}`
  }
  return text
}

function joinWords(words: string[]): string {
  if (words.length <= 1) return words.join('')
  return `${words.slice(0, -1).join(', ')} and ${words[words.length - 1]}`
}

function ordinal(n: number): string {
  const s = ['th', 'st', 'nd', 'rd']
  const v = n % 100
  return n + (s[(v - 20) % 10] || s[v] || s[0])
}
