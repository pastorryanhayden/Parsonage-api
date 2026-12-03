import { afterEach, describe, expect, it, vi } from 'vitest'
import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import { App } from '@/App'
import { json, mockApi, renderApp, ryan } from '@/test/utils'

afterEach(() => vi.unstubAllGlobals())

describe('signing in', () => {
  it('signs in with email and password', async () => {
    const { calls } = mockApi({
      'POST /auth/login': () => ({ token: '2|pw', user: ryan }),
      'GET /household': () => json({ message: 'skip' }, 500),
      'GET /week': () => json({ message: 'skip' }, 500),
    })
    renderApp(<App />, { route: '/sign-in' })

    await userEvent.type(await screen.findByLabelText('Email'), 'ryan@example.com')
    await userEvent.type(screen.getByLabelText('Password'), 'correct horse battery')
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }))

    await vi.waitFor(() => expect(localStorage.getItem('parsonage.token')).toBe('2|pw'))
    expect(calls[0].body).toMatchObject({ email: 'ryan@example.com', password: 'correct horse battery' })
    expect(calls[0].headers.Authorization).toBeUndefined()
  })

  it('asks for the authenticator code when two-factor is on', async () => {
    const { calls } = mockApi({
      'POST /auth/login': () => ({ two_factor: true, challenge: 'chal-1', expires_in: 300 }),
      'POST /auth/two-factor': (call) =>
        (call.body as { code?: string }).code === '654321'
          ? { token: '3|tf', user: { ...ryan, memberships: [] } }
          : json({ message: 'bad', errors: { code: ['That code didn’t work. Try the newest one.'] } }, 422),
    })
    renderApp(<App />, { route: '/sign-in' })

    await userEvent.type(await screen.findByLabelText('Email'), 'ryan@example.com')
    await userEvent.type(screen.getByLabelText('Password'), 'correct horse battery')
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }))

    expect(localStorage.getItem('parsonage.token')).toBeNull()
    await userEvent.type(await screen.findByLabelText('Code'), '111111')
    await userEvent.click(screen.getByRole('button', { name: 'Verify' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('That code didn’t work')

    await userEvent.type(screen.getByLabelText('Code'), '654 321')
    await userEvent.click(screen.getByRole('button', { name: 'Verify' }))

    expect(await screen.findByText(/Start a family/)).toBeInTheDocument()
    expect(localStorage.getItem('parsonage.token')).toBe('3|tf')
    expect(calls.at(-1)?.body).toEqual({ challenge: 'chal-1', code: '654321' })
  })

  it('takes a recovery code instead', async () => {
    const { calls } = mockApi({
      'POST /auth/login': () => ({ two_factor: true, challenge: 'chal-1', expires_in: 300 }),
      'POST /auth/two-factor': () => ({ token: '3|tf', user: { ...ryan, memberships: [] }, recovery_codes_left: 7 }),
    })
    renderApp(<App />, { route: '/sign-in' })

    await userEvent.type(await screen.findByLabelText('Email'), 'ryan@example.com')
    await userEvent.type(screen.getByLabelText('Password'), 'pw')
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }))
    await userEvent.click(await screen.findByRole('button', { name: /Use a recovery code/ }))
    await userEvent.type(screen.getByLabelText('Recovery code'), 'abcde-fghjk')
    await userEvent.click(screen.getByRole('button', { name: 'Verify' }))

    expect(await screen.findByText(/Start a family/)).toBeInTheDocument()
    expect(calls.at(-1)?.body).toEqual({ challenge: 'chal-1', recovery_code: 'abcde-fghjk' })
  })

  it('says so when the email and password don’t match', async () => {
    mockApi({
      'POST /auth/login': () => json({ message: 'x', errors: { email: ['That email and password don’t match an account.'] } }, 422),
    })
    renderApp(<App />, { route: '/sign-in' })

    await userEvent.type(await screen.findByLabelText('Email'), 'ryan@example.com')
    await userEvent.type(screen.getByLabelText('Password'), 'wrong')
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }))

    expect(await screen.findByRole('alert')).toHaveTextContent('don’t match an account')
  })

  it('signs in with a token and lands a new person on family setup', async () => {
    const { calls } = mockApi({
      'GET /me': (call) =>
        call.headers.Authorization === 'Bearer 1|good' ? { ...ryan, memberships: [] } : json({ message: 'Unauthenticated.' }, 401),
    })
    renderApp(<App />, { route: '/sign-in' })

    await userEvent.click(await screen.findByRole('button', { name: 'Use a sign-in token instead' }))
    await userEvent.type(screen.getByLabelText('Sign-in token'), '1|good')
    await userEvent.click(screen.getByRole('button', { name: 'Sign in with token' }))

    expect(await screen.findByText(/Start a family/)).toBeInTheDocument()
    expect(localStorage.getItem('parsonage.token')).toBe('1|good')
    expect(calls[0].headers['X-Household-Id']).toBeUndefined()
  })

  it('says so when the token is wrong', async () => {
    mockApi({ 'GET /me': () => json({ message: 'Unauthenticated.' }, 401) })
    renderApp(<App />, { route: '/sign-in' })

    await userEvent.click(await screen.findByRole('button', { name: 'Use a sign-in token instead' }))
    await userEvent.type(screen.getByLabelText('Sign-in token'), '1|bad')
    await userEvent.click(screen.getByRole('button', { name: 'Sign in with token' }))

    expect(await screen.findByRole('alert')).toHaveTextContent(/Unauthenticated/)
    expect(localStorage.getItem('parsonage.token')).toBeNull()
  })
})

describe('making an account', () => {
  it('makes an account with an invite code from the link and joins the family', async () => {
    const { calls } = mockApi({
      'POST /auth/register': () => ({ token: '4|new', is_new: true, user: { ...ryan, name: 'Amanda', has_password: true } }),
      'GET /household': () => json({ message: 'skip' }, 500),
      'GET /week': () => json({ message: 'skip' }, 500),
    })
    renderApp(<App />, { route: '/create-account?code=abcd2345' })

    expect(await screen.findByLabelText('Invite code')).toHaveValue('ABCD2345')
    await userEvent.type(screen.getByLabelText('Your name'), 'Amanda')
    await userEvent.type(screen.getByLabelText('Email'), 'amanda@example.com')
    await userEvent.type(screen.getByLabelText('Password'), 'correct horse battery')
    await userEvent.type(screen.getByLabelText('Password again'), 'correct horse battery')
    await userEvent.click(screen.getByRole('button', { name: 'Make my account' }))

    await vi.waitFor(() => expect(localStorage.getItem('parsonage.token')).toBe('4|new'))
    expect(calls[0].body).toMatchObject({
      name: 'Amanda',
      email: 'amanda@example.com',
      password: 'correct horse battery',
      password_confirmation: 'correct horse battery',
      invite_code: 'ABCD2345',
    })
  })

  it('shows the server’s answer under the field', async () => {
    mockApi({
      'POST /auth/register': () =>
        json({ message: 'x', errors: { email: ['There’s already an account with that email. Sign in, or reset your password.'] } }, 422),
    })
    renderApp(<App />, { route: '/create-account' })

    await userEvent.type(await screen.findByLabelText('Your name'), 'Ryan')
    await userEvent.type(screen.getByLabelText('Email'), 'ryan@example.com')
    await userEvent.type(screen.getByLabelText('Password'), 'correct horse battery')
    await userEvent.type(screen.getByLabelText('Password again'), 'correct horse battery')
    await userEvent.click(screen.getByRole('button', { name: 'Make my account' }))

    expect(await screen.findByText(/already an account with that email/)).toBeInTheDocument()
  })
})

describe('forgetting a password', () => {
  it('asks for a link, then sets a new password from it', async () => {
    const { calls } = mockApi({
      'POST /auth/forgot-password': () => ({ message: 'If there’s an account with that email, a reset link is on its way.' }),
      'POST /auth/reset-password': () => ({ message: 'Your password is changed. Sign in with it now.' }),
    })
    const first = renderApp(<App />, { route: '/forgot-password' })
    await userEvent.type(await screen.findByLabelText('Email'), 'ryan@example.com')
    await userEvent.click(screen.getByRole('button', { name: 'Email me a link' }))
    expect(await screen.findByRole('status')).toHaveTextContent('reset link is on its way')
    first.unmount()

    renderApp(<App />, { route: '/reset-password?token=tok123&email=ryan%40example.com' })
    await userEvent.type(await screen.findByLabelText('New password'), 'a brand new password')
    await userEvent.type(screen.getByLabelText('New password again'), 'a brand new password')
    await userEvent.click(screen.getByRole('button', { name: 'Save new password' }))

    expect(await screen.findByRole('status')).toHaveTextContent('Your password is changed')
    expect(calls.at(-1)?.body).toEqual({
      token: 'tok123',
      email: 'ryan@example.com',
      password: 'a brand new password',
      password_confirmation: 'a brand new password',
    })
  })
})
