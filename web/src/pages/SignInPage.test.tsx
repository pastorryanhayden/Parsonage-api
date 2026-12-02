import { afterEach, describe, expect, it, vi } from 'vitest'
import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import { App } from '@/App'
import { json, mockApi, renderApp, ryan } from '@/test/utils'

afterEach(() => vi.unstubAllGlobals())

describe('signing in', () => {
  it('signs in with a token and lands a new person on family setup', async () => {
    const { calls } = mockApi({
      'GET /me': (call) =>
        call.headers.Authorization === 'Bearer 1|good' ? { data: { ...ryan, memberships: [] } } : json({ message: 'Unauthenticated.' }, 401),
    })
    renderApp(<App />, { route: '/sign-in' })

    await userEvent.type(await screen.findByLabelText('Sign-in token'), '1|good')
    await userEvent.click(screen.getByRole('button', { name: 'Sign in with token' }))

    expect(await screen.findByText(/Start a family/)).toBeInTheDocument()
    expect(localStorage.getItem('parsonage.token')).toBe('1|good')
    expect(calls[0].headers['X-Household-Id']).toBeUndefined()
  })

  it('says so when the token is wrong', async () => {
    mockApi({ 'GET /me': () => json({ message: 'Unauthenticated.' }, 401) })
    renderApp(<App />, { route: '/sign-in' })

    await userEvent.type(await screen.findByLabelText('Sign-in token'), '1|bad')
    await userEvent.click(screen.getByRole('button', { name: 'Sign in with token' }))

    expect(await screen.findByRole('alert')).toHaveTextContent(/Unauthenticated/)
    expect(localStorage.getItem('parsonage.token')).toBeNull()
  })
})
