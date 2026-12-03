import { describe, expect, it } from 'vitest'

import { blankForm, formFromEvent, toInput, validate, moveStart } from '@/components/calendar/eventForm'
import { amount } from '@/components/groceries/ItemRow'
import { byDay } from '@/pages/CalendarPage'
import { move } from '@/pages/FamilyPage'
import { formToInput, recipeToForm } from '@/pages/RecipeEditPage'
import { dinnerEventLabel, mealLabel } from '@/lib/meals'
import type { CalendarEvent, Occurrence } from '@/lib/types'

describe('event form', () => {
  it('sends timed events as family wall-clock times with no offset', () => {
    const form = { ...blankForm('2026-12-08'), title: ' Piano ', repeat: 'weekly' as const, memberIds: [12] }
    expect(toInput(form)).toMatchObject({
      title: 'Piano',
      all_day: false,
      starts_at: '2026-12-08 18:00',
      ends_at: '2026-12-08 19:00',
      rrule: 'FREQ=WEEKLY;BYDAY=TU',
      member_ids: [12],
      location: null,
    })
  })

  it('sends all-day events as dates, dropping a same-day end', () => {
    const one = { ...blankForm('2026-12-24'), title: 'Christmas Eve', allDay: true }
    expect(toInput(one)).toMatchObject({ start_date: '2026-12-24', end_date: null, starts_at: null })
    const trip = { ...one, endDate: '2026-12-27' }
    expect(toInput(trip).end_date).toBe('2026-12-27')
  })

  it('catches the common mistakes', () => {
    expect(validate(blankForm('2026-12-08'))).toBe('Give it a name.')
    const backwards = { ...blankForm('2026-12-08'), title: 'x', endTime: '17:00' }
    expect(validate(backwards)).toMatch(/end can’t be before/)
    expect(validate({ ...backwards, endTime: '20:00' })).toBeNull()
  })

  it('keeps a multi-day span when the start moves', () => {
    const form = { ...blankForm('2026-12-24'), endDate: '2026-12-27' }
    expect(moveStart(form, '2026-12-26')).toMatchObject({ startDate: '2026-12-26', endDate: '2026-12-29' })
  })

  it('reads an event back into the form in family time', () => {
    const event = {
      id: 1,
      title: 'Small group',
      kind: 'event',
      all_day: false,
      start_date: null,
      end_date: null,
      starts_at: '2026-12-09T18:30:00-06:00',
      ends_at: '2026-12-09T20:00:00-06:00',
      rrule: 'FREQ=WEEKLY;BYDAY=WE',
      member_ids: [10, 11],
      location: null,
      notes: null,
    } as unknown as CalendarEvent
    expect(formFromEvent(event)).toMatchObject({
      startDate: '2026-12-09',
      startTime: '18:30',
      endTime: '20:00',
      repeat: 'weekly',
      memberIds: [10, 11],
    })
  })
})

describe('calendar days', () => {
  it('spreads a multi-day event over each day it covers', () => {
    const trip = { id: '1:2026-12-24', date: '2026-12-24', end_date: '2026-12-26', title: 'Grandma’s' } as Occurrence
    const days = byDay([trip], ['2026-12-23', '2026-12-24', '2026-12-25', '2026-12-26', '2026-12-27'])
    expect([...days.values()].map((list) => list.length)).toEqual([0, 1, 1, 1, 0])
  })
})

describe('small helpers', () => {
  it('moves sections up and down within bounds', () => {
    expect(move([1, 2, 3], 1, -1)).toEqual([2, 1, 3])
    expect(move([1, 2, 3], 2, 1)).toEqual([1, 2, 3])
  })

  it('shows amounts the way people write them', () => {
    expect(amount({ qty: '2.00', unit: 'lb' })).toBe('2 lb')
    expect(amount({ qty: '0.333', unit: null })).toBe('0.33')
    expect(amount({ qty: null, unit: 'bunch' })).toBe('bunch')
  })

  it('labels a dinner by recipe or free text', () => {
    expect(mealLabel(undefined)).toBeNull()
    expect(
      mealLabel({ id: 1, date: '2026-12-08', meal: 'dinner', kind: 'meal', recipe: { id: 3, name: 'Tacos', kind: 'full' }, text: null, servings: null }),
    ).toBe('Tacos')
    expect(mealLabel({ id: 2, date: '2026-12-09', meal: 'dinner', kind: 'meal', recipe: null, text: 'Leftovers', servings: null })).toBe('Leftovers')
  })

  it('labels a meal out with its note, or plainly without one', () => {
    const out = { id: 3, date: '2026-12-03', meal: 'dinner' as const, kind: 'out' as const, recipe: null, servings: null }
    expect(mealLabel({ ...out, text: 'Christmas party' })).toBe('Out: Christmas party')
    expect(mealLabel({ ...out, text: null })).toBe('Eating out')
  })

  it('reads an event at dinnertime in the family’s own clock', () => {
    expect(dinnerEventLabel({ event_id: 9, title: 'Christmas party', starts_at: '2026-12-03T18:00:00-06:00' })).toBe('Christmas party at 6 PM')
  })

  it('turns the recipe form into the API shape, skipping blank rows', () => {
    const form = recipeToForm(undefined)
    form.name = ' Chili '
    form.tags = 'beef, , easy'
    form.rows = [
      { key: 1, name: 'Ground beef', qty: '2', unit: 'lb', note: '' },
      { key: 2, name: '  ', qty: '', unit: '', note: '' },
    ]
    expect(formToInput(form)).toEqual({
      name: 'Chili',
      kind: 'full',
      servings: null,
      source_url: null,
      notes: null,
      tags: ['beef', 'easy'],
      ingredients: [{ name: 'Ground beef', qty: 2, unit: 'lb', note: null }],
    })
  })
})
