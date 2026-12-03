import { afterEach, describe, expect, it, vi } from 'vitest'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import { App } from '@/App'
import type { MealPlan, MealPlanEntry } from '@/lib/types'
import { haydens, mockApi, renderApp, ryan, signedIn } from '@/test/utils'

afterEach(() => vi.unstubAllGlobals())

const weekdays = ['Thursday', 'Friday', 'Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday']

function entry(id: number, date: string, extra: Partial<MealPlanEntry> = {}): MealPlanEntry {
  return { id, date, meal: 'dinner', kind: 'meal', recipe: null, text: null, servings: null, ...extra }
}

function plan(meals: MealPlanEntry[] = [], dinnerEvents: MealPlan['days'][number]['dinner_events'] = []): MealPlan {
  return {
    start: '2026-12-03',
    end: '2026-12-09',
    days: weekdays.map((weekday, i) => {
      const date = `2026-12-0${3 + i}`
      return { date, weekday, meals: meals.filter((m) => m.date === date), dinner_events: i === 0 ? dinnerEvents : [] }
    }),
  }
}

function setup(week: MealPlan) {
  signedIn()
  return mockApi({
    'GET /me': () => ({ data: ryan }),
    'GET /household': () => ({ data: haydens }),
    'GET /meal-plan': () => week,
    'GET /recipes': () => ({ data: [] }),
    'PUT /meal-plan/:date': (call) => ({ data: entry(99, call.path.split('/')[2], call.body as Partial<MealPlanEntry>) }),
    'DELETE /meal-plan/:date': () => undefined,
  })
}

const route = '/meals?start=2026-12-03'

describe('meals', () => {
  it('shows a night out with its note, and lunch only where it’s planned', async () => {
    setup(
      plan([
        entry(1, '2026-12-03', { kind: 'out', text: 'Christmas party' }),
        entry(2, '2026-12-04', { meal: 'lunch', text: 'Sandwiches' }),
        entry(3, '2026-12-04', { recipe: { id: 7, name: 'Tacos', kind: 'full' } }),
      ]),
    )
    renderApp(<App />, { route })

    expect(await screen.findByText('Out: Christmas party')).toBeInTheDocument()
    expect(screen.getByText('Sandwiches')).toBeInTheDocument()
    expect(screen.getByText('Tacos')).toBeInTheDocument()
    expect(screen.getAllByText('Lunch')).toHaveLength(1)
    expect(screen.queryByText('Breakfast')).not.toBeInTheDocument()
    // A night already out doesn't offer to be marked out again.
    expect(screen.queryByRole('button', { name: /Eating out for dinner on Thu, Dec 3/ })).not.toBeInTheDocument()
  })

  it('marks a night out in one tap', async () => {
    const { calls } = setup(plan())
    renderApp(<App />, { route })

    await userEvent.click(await screen.findByRole('button', { name: /Eating out for dinner on Fri, Dec 4/ }))

    await waitFor(() => expect(calls.find((c) => c.method === 'PUT')).toBeTruthy())
    const put = calls.find((c) => c.method === 'PUT')!
    expect(put.path).toBe('/meal-plan/2026-12-04')
    expect(put.body).toEqual({ meal: 'dinner', kind: 'out', text: null })
  })

  it('offers an event at dinnertime as a reason to skip dinner, and only acts when tapped', async () => {
    const { calls } = setup(plan([], [{ event_id: 4, title: 'Christmas party', starts_at: '2026-12-03T18:00:00-06:00' }]))
    renderApp(<App />, { route })

    expect(await screen.findByText('Christmas party at 6 PM')).toBeInTheDocument()
    expect(calls.some((c) => c.method === 'PUT')).toBe(false)

    await userEvent.click(screen.getByRole('button', { name: 'Mark eating out' }))

    await waitFor(() => expect(calls.find((c) => c.method === 'PUT')?.body).toEqual({ meal: 'dinner', kind: 'out', text: 'Christmas party' }))
  })

  it('plans lunch from the dialog', async () => {
    const { calls } = setup(plan())
    renderApp(<App />, { route })

    await userEvent.click(await screen.findByRole('button', { name: /Plan dinner on Sat, Dec 5/ }))
    const dialog = await screen.findByRole('dialog')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Lunch' }))
    expect(within(dialog).getByRole('heading', { name: /Lunch, Sat, Dec 5/ })).toBeInTheDocument()

    await userEvent.type(within(dialog).getByLabelText('What’s for lunch'), 'Sandwiches')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save' }))

    await waitFor(() => expect(calls.find((c) => c.method === 'PUT')).toBeTruthy())
    expect(calls.find((c) => c.method === 'PUT')!.body).toEqual({ meal: 'lunch', kind: 'meal', recipe_id: null, text: 'Sandwiches', servings: null })
  })

  it('sets eating out with a note from the dialog, and clears a meal by slot', async () => {
    const { calls } = setup(plan([entry(5, '2026-12-06', { meal: 'breakfast', text: 'Pancakes' })]))
    renderApp(<App />, { route })

    await userEvent.click(await screen.findByRole('button', { name: /Plan dinner on Sun, Dec 6/ }))
    const dialog = await screen.findByRole('dialog')
    await userEvent.click(within(dialog).getByRole('switch'))
    await userEvent.type(within(dialog).getByLabelText('Note'), 'Grandma’s')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save' }))

    await waitFor(() => expect(calls.find((c) => c.method === 'PUT')?.body).toEqual({ meal: 'dinner', kind: 'out', text: 'Grandma’s' }))

    await userEvent.click(screen.getByRole('button', { name: /Clear breakfast on Sun, Dec 6/ }))
    await waitFor(() => expect(calls.find((c) => c.method === 'DELETE')).toBeTruthy())
    expect(calls.find((c) => c.method === 'DELETE')!.url.searchParams.get('meal')).toBe('breakfast')
  })
})
