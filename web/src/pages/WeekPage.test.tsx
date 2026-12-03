import { afterEach, describe, expect, it, vi } from 'vitest'
import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import { App } from '@/App'
import type { Week } from '@/lib/types'
import { haydens, mockApi, renderApp, ryan, signedIn } from '@/test/utils'

afterEach(() => vi.unstubAllGlobals())

const week: Week = {
  start: '2026-12-03',
  end: '2026-12-04',
  timezone: 'America/Chicago',
  days: [
    {
      date: '2026-12-03',
      weekday: 'Thursday',
      events: [],
      meals: [{ id: 1, date: '2026-12-03', meal: 'dinner', kind: 'out', recipe: null, text: 'Christmas party', servings: null }],
      dinner_events: [],
    },
    {
      date: '2026-12-04',
      weekday: 'Friday',
      events: [],
      meals: [{ id: 2, date: '2026-12-04', meal: 'lunch', kind: 'meal', recipe: null, text: 'Sandwiches', servings: null }],
      dinner_events: [{ event_id: 8, title: 'Molly game', starts_at: '2026-12-04T17:00:00-06:00' }],
    },
  ],
}

describe('this week', () => {
  it('shows nights out, planned lunches, and offers dinnertime events as nights out', async () => {
    signedIn()
    const { calls } = mockApi({
      'GET /me': () => ({ data: ryan }),
      'GET /household': () => ({ data: haydens }),
      'GET /week': () => week,
      'PUT /meal-plan/:date': (call) => ({ data: { id: 3, date: '2026-12-04', ...(call.body as object) } }),
    })
    renderApp(<App />, { route: '/' })

    expect(await screen.findByText('Out: Christmas party')).toBeInTheDocument()
    expect(screen.getByText('Sandwiches')).toBeInTheDocument()
    expect(screen.getByText('Molly game at 5 PM')).toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: 'Mark eating out' }))
    await waitFor(() => expect(calls.find((c) => c.method === 'PUT')?.body).toEqual({ meal: 'dinner', kind: 'out', text: 'Molly game' }))
    expect(calls.find((c) => c.method === 'PUT')!.path).toBe('/meal-plan/2026-12-04')
  })
})
