import { afterEach, describe, expect, it, vi } from 'vitest'
import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import { AccountPage } from '@/pages/AccountPage'
import { json, mockApi, renderApp, ryan, signedIn } from '@/test/utils'

afterEach(() => vi.unstubAllGlobals())

describe('your account', () => {
  it('lets an Apple account add a password', async () => {
    signedIn()
    const { calls } = mockApi({
      'GET /me': () => ryan,
      'PUT /account/password': () => ({ message: 'Password added. You can sign in with your email now.', user: { ...ryan, has_password: true } }),
      'GET /account/two-factor': () => ({ enabled: false, recovery_codes_left: 0 }),
    })
    renderApp(<AccountPage />)

    expect(await screen.findByText('Add a password above first.')).toBeInTheDocument()
    await userEvent.type(screen.getByLabelText('Password'), 'correct horse battery')
    await userEvent.type(screen.getByLabelText('Again'), 'correct horse battery')
    await userEvent.click(screen.getByRole('button', { name: 'Add password' }))

    expect(await screen.findByRole('button', { name: 'Set up two-factor' })).toBeInTheDocument()
    const put = calls.find((c) => c.method === 'PUT')
    expect(put?.body).toEqual({ password: 'correct horse battery', password_confirmation: 'correct horse battery' })
  })

  it('sets up two-factor: password, QR code, code, then recovery codes', async () => {
    signedIn()
    let enabled = false
    const { calls } = mockApi({
      'GET /me': () => ({ ...ryan, has_password: true, two_factor_enabled: enabled }),
      'GET /account/two-factor': () => ({ enabled, recovery_codes_left: enabled ? 8 : 0 }),
      'POST /account/two-factor': (call) =>
        (call.body as { current_password: string }).current_password === 'correct horse battery'
          ? { secret: 'ABCDEFGHIJKLMNOP', otpauth_url: 'otpauth://totp/Parsonage:ryan%40example.com?secret=ABCDEFGHIJKLMNOP', qr_svg: '<svg></svg>' }
          : json({ message: 'x', errors: { current_password: ['That isn’t your current password.'] } }, 422),
      'POST /account/two-factor/confirm': () => {
        enabled = true
        return { enabled: true, recovery_codes: ['aaaaa-bbbbb', 'ccccc-ddddd', 'eeeee-fffff', 'ggggg-hhhhh'] }
      },
    })
    renderApp(<AccountPage />)

    await userEvent.click(await screen.findByRole('button', { name: 'Set up two-factor' }))
    await userEvent.type(screen.getByLabelText('Your password'), 'wrong')
    await userEvent.click(screen.getByRole('button', { name: 'Continue' }))
    expect(await screen.findByText('That isn’t your current password.')).toBeInTheDocument()

    await userEvent.clear(screen.getByLabelText('Your password'))
    await userEvent.type(screen.getByLabelText('Your password'), 'correct horse battery')
    await userEvent.click(screen.getByRole('button', { name: 'Continue' }))

    expect(await screen.findByAltText('QR code for your authenticator app')).toBeInTheDocument()
    expect(screen.getByText('ABCD EFGH IJKL MNOP')).toBeInTheDocument()

    await userEvent.type(screen.getByLabelText('Code from the app'), '123456')
    await userEvent.click(screen.getByRole('button', { name: 'Turn on' }))

    const list = await screen.findByRole('list', { name: 'Recovery codes' })
    expect(list).toHaveTextContent('aaaaa-bbbbb')
    expect(calls.find((c) => c.path === '/account/two-factor/confirm')?.body).toEqual({ code: '123456' })

    await userEvent.click(screen.getByRole('button', { name: 'I saved them' }))
    expect(await screen.findByText('8 of 8 recovery codes left.')).toBeInTheDocument()
  })

  it('turns two-factor off with your password and a code', async () => {
    signedIn()
    let enabled = true
    const { calls } = mockApi({
      'GET /me': () => ({ ...ryan, has_password: true, two_factor_enabled: enabled }),
      'GET /account/two-factor': () => ({ enabled, recovery_codes_left: 5 }),
      'DELETE /account/two-factor': () => {
        enabled = false
        return { enabled: false }
      },
    })
    renderApp(<AccountPage />)

    await userEvent.click(await screen.findByRole('button', { name: 'Turn off' }))
    await userEvent.type(screen.getByLabelText('Your password'), 'correct horse battery')
    await userEvent.type(screen.getByLabelText('Code from the app, or a recovery code'), '123456')
    await userEvent.click(screen.getByRole('button', { name: 'Turn off two-factor' }))

    expect(await screen.findByRole('button', { name: 'Set up two-factor' })).toBeInTheDocument()
    expect(calls.find((c) => c.method === 'DELETE')?.body).toEqual({ current_password: 'correct horse battery', code: '123456' })
  })
})
