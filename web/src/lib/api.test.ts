import { afterEach, describe, expect, it, vi } from 'vitest'

import { api, ApiError, apiData, buildUrl, session, setUnauthorizedHandler } from './api'
import { json, mockApi } from '@/test/utils'

afterEach(() => {
  vi.unstubAllGlobals()
  setUnauthorizedHandler(null)
})

describe('api', () => {
  it('sends the token and the family on every call', async () => {
    session.setToken('1|abc')
    session.setHouseholdId(5)
    const { calls } = mockApi({ 'GET /household': () => ({ data: { id: 5 } }) })

    expect(await apiData('/household')).toEqual({ id: 5 })
    expect(calls[0].headers.Authorization).toBe('Bearer 1|abc')
    expect(calls[0].headers['X-Household-Id']).toBe('5')
    expect(calls[0].headers.Accept).toBe('application/json')
  })

  it('leaves the family out when asked (starting or joining one)', async () => {
    session.setToken('1|abc')
    session.setHouseholdId(5)
    const { calls } = mockApi({ 'POST /households': () => ({ household: { id: 6 } }) })

    await api('/households', { method: 'POST', body: { name: 'X' }, noHousehold: true })
    expect(calls[0].headers['X-Household-Id']).toBeUndefined()
    expect(calls[0].headers['Content-Type']).toBe('application/json')
    expect(calls[0].body).toEqual({ name: 'X' })
  })

  it('turns Laravel validation errors into ApiError with fields', async () => {
    mockApi({
      'POST /events': () => json({ message: 'Pick a day.', errors: { start_date: ['Pick a day.'] } }, 422),
    })

    const error = (await api('/events', { method: 'POST', body: {} }).catch((e) => e)) as ApiError
    expect(error).toBeInstanceOf(ApiError)
    expect(error.status).toBe(422)
    expect(error.field('start_date')).toBe('Pick a day.')
  })

  it('signs out when the token is no longer good', async () => {
    session.setToken('1|old')
    const handler = vi.fn()
    setUnauthorizedHandler(handler)
    mockApi({ 'GET /me': () => json({ message: 'Unauthenticated.' }, 401) })

    await expect(api('/me')).rejects.toBeInstanceOf(ApiError)
    expect(handler).toHaveBeenCalledOnce()
  })

  it('returns nothing for 204', async () => {
    mockApi({ 'DELETE /recipes/:id': () => undefined })
    expect(await api('/recipes/3', { method: 'DELETE' })).toBeUndefined()
  })

  it('builds query strings and skips empty values', () => {
    expect(buildUrl('/events', { start: '2026-12-01', end: '2026-12-31', member_id: null, following: true })).toBe(
      '/api/events?start=2026-12-01&end=2026-12-31&following=1',
    )
  })
})
