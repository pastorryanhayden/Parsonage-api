import { useState, type FormEvent } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { Copy, KeyRound, ShieldCheck } from 'lucide-react'

import { api, ApiError, errorMessage } from '@/lib/api'
import { useAuth } from '@/lib/auth'
import type { TwoFactorSetup, User } from '@/lib/types'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { ErrorAlert, Field, PageHeader, Spinner } from '@/components/common'

/** Your own sign-in settings: name, email, password and two-factor codes. */
export function AccountPage() {
  return (
    <>
      <PageHeader title="Your account" subtitle="How you sign in to Parsonage." />
      <div className="grid gap-4">
        <ProfileCard />
        <PasswordCard />
        <TwoFactorCard />
      </div>
    </>
  )
}

function useSubmit() {
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<ApiError | Error | null>(null)
  async function run(fn: () => Promise<void>) {
    setError(null)
    setBusy(true)
    try {
      await fn()
    } catch (e) {
      setError(e instanceof Error ? e : new Error('Something went wrong.'))
    } finally {
      setBusy(false)
    }
  }
  return { busy, error, apiError: error instanceof ApiError ? error : null, run, clear: () => setError(null) }
}

function ProfileCard() {
  const { user, setUser } = useAuth()
  const [name, setName] = useState(user?.name ?? '')
  const [email, setEmail] = useState(user?.email ?? '')
  const [currentPassword, setCurrentPassword] = useState('')
  const { busy, error, apiError, run } = useSubmit()
  const [resending, setResending] = useState(false)

  if (!user) return null
  const emailChanged = email.trim().toLowerCase() !== (user.email ?? '').toLowerCase()
  const changed = name.trim() !== user.name || emailChanged

  function save(e: FormEvent) {
    e.preventDefault()
    void run(async () => {
      const body: Record<string, string> = { name: name.trim() }
      if (emailChanged) body.email = email.trim()
      if (emailChanged && user!.has_password) body.current_password = currentPassword
      const next = await api<User>('/account', { method: 'PATCH', noHousehold: true, body })
      setUser(next)
      setCurrentPassword('')
      toast.success(emailChanged ? 'Saved. Check your email for a link to confirm the new address.' : 'Saved')
    })
  }

  async function resend() {
    setResending(true)
    try {
      const r = await api<{ message: string }>('/account/email/verification', { method: 'POST', noHousehold: true })
      toast.success(r.message)
    } catch (e) {
      toast.error(errorMessage(e))
    } finally {
      setResending(false)
    }
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>Name and email</CardTitle>
        <CardDescription>Your email is your username when you sign in with a password.</CardDescription>
      </CardHeader>
      <CardContent>
        <form onSubmit={save} className="grid max-w-md gap-3">
          <Field label="Name" htmlFor="account-name" error={apiError?.field('name')}>
            <Input id="account-name" value={name} onChange={(e) => setName(e.target.value)} required />
          </Field>
          <Field
            label="Email"
            htmlFor="account-email"
            error={apiError?.field('email')}
            hint={
              user.email && !user.email_verified && !emailChanged ? (
                <span>
                  Not confirmed yet.{' '}
                  <button type="button" className="text-foreground underline underline-offset-4" onClick={resend} disabled={resending}>
                    Send the link again
                  </button>
                </span>
              ) : undefined
            }
          >
            <Input id="account-email" type="email" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} />
          </Field>
          {emailChanged && user.has_password && (
            <Field label="Current password" htmlFor="account-current" error={apiError?.field('current_password')}>
              <Input
                id="account-current"
                type="password"
                autoComplete="current-password"
                value={currentPassword}
                onChange={(e) => setCurrentPassword(e.target.value)}
                required
              />
            </Field>
          )}
          {error && !apiError?.field('name') && !apiError?.field('email') && !apiError?.field('current_password') && (
            <p className="text-destructive text-sm">{errorMessage(error)}</p>
          )}
          <div>
            <Button type="submit" disabled={busy || !changed || !name.trim()}>
              {busy && <Spinner />}
              Save
            </Button>
          </div>
        </form>
      </CardContent>
    </Card>
  )
}

function PasswordCard() {
  const { user, setUser } = useAuth()
  const [current, setCurrent] = useState('')
  const [password, setPassword] = useState('')
  const [confirm, setConfirm] = useState('')
  const { busy, error, apiError, run } = useSubmit()

  if (!user) return null
  const adding = !user.has_password
  const mismatch = confirm.length > 0 && password !== confirm

  function save(e: FormEvent) {
    e.preventDefault()
    void run(async () => {
      const r = await api<{ message: string; user: User }>('/account/password', {
        method: 'PUT',
        noHousehold: true,
        body: { current_password: adding ? undefined : current, password, password_confirmation: confirm },
      })
      setUser(r.user)
      setCurrent('')
      setPassword('')
      setConfirm('')
      toast.success(r.message)
    })
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2">
          <KeyRound className="size-4" />
          Password
        </CardTitle>
        <CardDescription>
          {adding
            ? 'Add a password so you can sign in with your email, without Apple. Apple sign-in keeps working.'
            : 'Changing it signs you out on your other devices.'}
        </CardDescription>
      </CardHeader>
      <CardContent>
        <form onSubmit={save} className="grid max-w-md gap-3">
          {/* Lets password managers save the login with the right username. */}
          <input type="email" autoComplete="username" value={user.email ?? ''} readOnly hidden />
          {!adding && (
            <Field label="Current password" htmlFor="pw-current" error={apiError?.field('current_password')}>
              <Input id="pw-current" type="password" autoComplete="current-password" value={current} onChange={(e) => setCurrent(e.target.value)} required />
            </Field>
          )}
          <Field label={adding ? 'Password' : 'New password'} htmlFor="pw-new" error={apiError?.field('password')} hint="At least 10 characters.">
            <Input id="pw-new" type="password" autoComplete="new-password" value={password} onChange={(e) => setPassword(e.target.value)} required />
          </Field>
          <Field label="Again" htmlFor="pw-confirm" error={mismatch ? 'The passwords don’t match.' : undefined}>
            <Input id="pw-confirm" type="password" autoComplete="new-password" value={confirm} onChange={(e) => setConfirm(e.target.value)} required />
          </Field>
          {error && !apiError?.field('password') && !apiError?.field('current_password') && (
            <p className="text-destructive text-sm">{errorMessage(error)}</p>
          )}
          <div>
            <Button type="submit" disabled={busy || !password || mismatch || (!adding && !current)}>
              {busy && <Spinner />}
              {adding ? 'Add password' : 'Change password'}
            </Button>
          </div>
        </form>
      </CardContent>
    </Card>
  )
}

type Step = { kind: 'idle' } | { kind: 'password' } | { kind: 'scan'; setup: TwoFactorSetup } | { kind: 'codes'; codes: string[] }

function TwoFactorCard() {
  const { user, refreshUser } = useAuth()
  const queryClient = useQueryClient()
  const status = useQuery({
    queryKey: ['account', 'two-factor'],
    queryFn: () => api<{ enabled: boolean; recovery_codes_left: number }>('/account/two-factor', { noHousehold: true }),
    enabled: !!user?.has_password,
  })
  const [step, setStep] = useState<Step>({ kind: 'idle' })
  const [mode, setMode] = useState<'none' | 'new-codes' | 'turn-off'>('none')
  const [password, setPassword] = useState('')
  const [code, setCode] = useState('')
  const { busy, error, apiError, run, clear } = useSubmit()

  if (!user) return null

  function reset() {
    setStep({ kind: 'idle' })
    setMode('none')
    setPassword('')
    setCode('')
    clear()
  }

  async function changed() {
    await queryClient.invalidateQueries({ queryKey: ['account', 'two-factor'] })
    await refreshUser()
  }

  function start(e: FormEvent) {
    e.preventDefault()
    void run(async () => {
      const setup = await api<TwoFactorSetup>('/account/two-factor', { method: 'POST', noHousehold: true, body: { current_password: password } })
      setPassword('')
      setStep({ kind: 'scan', setup })
    })
  }

  function confirm(e: FormEvent) {
    e.preventDefault()
    void run(async () => {
      const r = await api<{ recovery_codes: string[] }>('/account/two-factor/confirm', {
        method: 'POST',
        noHousehold: true,
        body: { code: code.replace(/\D/g, '') },
      })
      setCode('')
      setStep({ kind: 'codes', codes: r.recovery_codes })
      await changed()
    })
  }

  function newCodes(e: FormEvent) {
    e.preventDefault()
    void run(async () => {
      const r = await api<{ recovery_codes: string[] }>('/account/two-factor/recovery-codes', {
        method: 'POST',
        noHousehold: true,
        body: { current_password: password },
      })
      setPassword('')
      setMode('none')
      setStep({ kind: 'codes', codes: r.recovery_codes })
      await changed()
    })
  }

  function turnOff(e: FormEvent) {
    e.preventDefault()
    void run(async () => {
      await api('/account/two-factor', { method: 'DELETE', noHousehold: true, body: { current_password: password, code: code.trim() } })
      reset()
      await changed()
      toast.success('Two-factor is off')
    })
  }

  const enabled = status.data?.enabled ?? user.two_factor_enabled

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2">
          <ShieldCheck className="size-4" />
          Two-factor codes
          {user.has_password && <Badge variant={enabled ? 'default' : 'secondary'}>{enabled ? 'On' : 'Off'}</Badge>}
        </CardTitle>
        <CardDescription>
          When you sign in with your password, Parsonage also asks for a 6-digit code from an authenticator app, like the Passwords app on
          iPhone, 1Password, or Google Authenticator. Sign in with Apple uses Apple’s own checks instead.
        </CardDescription>
      </CardHeader>
      <CardContent className="grid max-w-md gap-3">
        {!user.has_password ? (
          <p className="text-muted-foreground text-sm">Add a password above first.</p>
        ) : status.isError ? (
          <ErrorAlert error={status.error} onRetry={() => status.refetch()} />
        ) : step.kind === 'codes' ? (
          <RecoveryCodes codes={step.codes} onDone={reset} />
        ) : step.kind === 'scan' ? (
          <form onSubmit={confirm} className="grid gap-3">
            <p className="text-sm">Scan this with your authenticator app, then type the code it shows.</p>
            <img
              src={`data:image/svg+xml;base64,${btoa(step.setup.qr_svg)}`}
              alt="QR code for your authenticator app"
              className="size-48 rounded-md border bg-white p-2"
            />
            <p className="text-muted-foreground text-xs">
              Can’t scan it? On this device, <a className="underline underline-offset-4" href={step.setup.otpauth_url}>open it in your app</a>, or
              type this key: <code className="text-foreground break-all">{step.setup.secret.replace(/(.{4})/g, '$1 ').trim()}</code>
            </p>
            <Field label="Code from the app" htmlFor="tf-code" error={apiError?.field('code')}>
              <Input
                id="tf-code"
                inputMode="numeric"
                autoComplete="one-time-code"
                className="font-mono tracking-[0.3em]"
                maxLength={7}
                value={code}
                onChange={(e) => setCode(e.target.value)}
                autoFocus
              />
            </Field>
            <div className="flex gap-2">
              <Button type="submit" disabled={busy || code.replace(/\D/g, '').length !== 6}>
                {busy && <Spinner />}
                Turn on
              </Button>
              <Button type="button" variant="ghost" onClick={reset}>
                Cancel
              </Button>
            </div>
          </form>
        ) : step.kind === 'password' ? (
          <form onSubmit={start} className="grid gap-3">
            <PasswordField value={password} onChange={setPassword} error={apiError?.field('current_password') ?? (error && !apiError?.field('current_password') ? errorMessage(error) : undefined)} />
            <div className="flex gap-2">
              <Button type="submit" disabled={busy || !password}>
                {busy && <Spinner />}
                Continue
              </Button>
              <Button type="button" variant="ghost" onClick={reset}>
                Cancel
              </Button>
            </div>
          </form>
        ) : !enabled ? (
          <div>
            <Button onClick={() => setStep({ kind: 'password' })} disabled={status.isPending}>
              Set up two-factor
            </Button>
          </div>
        ) : mode === 'new-codes' ? (
          <form onSubmit={newCodes} className="grid gap-3">
            <p className="text-sm">New recovery codes replace the ones you have now.</p>
            <PasswordField value={password} onChange={setPassword} error={apiError?.field('current_password')} />
            <div className="flex gap-2">
              <Button type="submit" disabled={busy || !password}>
                {busy && <Spinner />}
                Make new codes
              </Button>
              <Button type="button" variant="ghost" onClick={reset}>
                Cancel
              </Button>
            </div>
          </form>
        ) : mode === 'turn-off' ? (
          <form onSubmit={turnOff} className="grid gap-3">
            <PasswordField value={password} onChange={setPassword} error={apiError?.field('current_password')} />
            <Field label="Code from the app, or a recovery code" htmlFor="tf-off-code" error={apiError?.field('code')}>
              <Input id="tf-off-code" autoComplete="one-time-code" value={code} onChange={(e) => setCode(e.target.value)} />
            </Field>
            <div className="flex gap-2">
              <Button type="submit" variant="destructive" disabled={busy || !password || !code.trim()}>
                {busy && <Spinner />}
                Turn off two-factor
              </Button>
              <Button type="button" variant="ghost" onClick={reset}>
                Cancel
              </Button>
            </div>
          </form>
        ) : (
          <>
            <p className="text-sm">
              {status.data ? `${status.data.recovery_codes_left} of 8 recovery codes left.` : 'Two-factor is on.'}
            </p>
            <div className="flex flex-wrap gap-2">
              <Button variant="outline" onClick={() => setMode('new-codes')}>
                New recovery codes
              </Button>
              <Button variant="ghost" onClick={() => setMode('turn-off')}>
                Turn off
              </Button>
            </div>
          </>
        )}
      </CardContent>
    </Card>
  )
}

function PasswordField({ value, onChange, error }: { value: string; onChange: (v: string) => void; error?: string }) {
  return (
    <Field label="Your password" htmlFor="tf-password" error={error}>
      <Input id="tf-password" type="password" autoComplete="current-password" value={value} onChange={(e) => onChange(e.target.value)} autoFocus />
    </Field>
  )
}

function RecoveryCodes({ codes, onDone }: { codes: string[]; onDone: () => void }) {
  async function copy() {
    try {
      await navigator.clipboard.writeText(codes.join('\n'))
      toast.success('Codes copied')
    } catch {
      toast.error('Couldn’t copy. Select the codes and copy them yourself.')
    }
  }

  return (
    <div className="grid gap-3">
      <p className="text-sm">
        Save these recovery codes somewhere safe, like your password manager. Each one signs you in once if you lose your phone. You
        won’t see them again.
      </p>
      <ul aria-label="Recovery codes" className="bg-muted grid grid-cols-2 gap-1 rounded-md p-3 font-mono text-sm">
        {codes.map((c) => (
          <li key={c}>{c}</li>
        ))}
      </ul>
      <div className="flex gap-2">
        <Button variant="outline" onClick={copy}>
          <Copy />
          Copy codes
        </Button>
        <Button onClick={onDone}>I saved them</Button>
      </div>
    </div>
  )
}
