import { useState, type FormEvent } from 'react'
import { Link, useSearchParams } from 'react-router'
import { MailCheck } from 'lucide-react'

import { api, ApiError, errorMessage } from '@/lib/api'
import { useAuth } from '@/lib/auth'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Field, Spinner } from '@/components/common'
import { AuthCard } from '@/pages/SignInPage'

export function ForgotPasswordPage() {
  const [email, setEmail] = useState('')
  const [busy, setBusy] = useState(false)
  const [sent, setSent] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)

  async function submit(e: FormEvent) {
    e.preventDefault()
    setError(null)
    setBusy(true)
    try {
      const result = await api<{ message: string }>('/auth/forgot-password', { method: 'POST', noHousehold: true, body: { email: email.trim() } })
      setSent(result.message)
    } catch (err) {
      setError(errorMessage(err))
    } finally {
      setBusy(false)
    }
  }

  return (
    <AuthCard title="Reset your password" description="We’ll email you a link to set a new one.">
      {sent ? (
        <p role="status" className="flex items-start gap-2 text-sm">
          <MailCheck className="text-muted-foreground mt-0.5 size-4 shrink-0" />
          {sent}
        </p>
      ) : (
        <form onSubmit={submit} className="grid gap-3">
          <Field label="Email" htmlFor="email">
            <Input id="email" type="email" autoComplete="username" value={email} onChange={(e) => setEmail(e.target.value)} required />
          </Field>
          {error && (
            <p role="alert" className="text-destructive text-sm">
              {error}
            </p>
          )}
          <Button type="submit" disabled={busy || !email.trim()}>
            {busy && <Spinner />}
            Email me a link
          </Button>
        </form>
      )}
      <Link to="/sign-in" className="text-muted-foreground text-center text-sm underline-offset-4 hover:underline">
        Back to sign in
      </Link>
    </AuthCard>
  )
}

/** Opened from the emailed link: /app/reset-password?token=…&email=… */
export function ResetPasswordPage() {
  const [params] = useSearchParams()
  const { status, signOut } = useAuth()
  const token = params.get('token') ?? ''
  const email = params.get('email') ?? ''
  const [password, setPassword] = useState('')
  const [confirm, setConfirm] = useState('')
  const [busy, setBusy] = useState(false)
  const [done, setDone] = useState<string | null>(null)
  const [error, setError] = useState<ApiError | Error | null>(null)

  async function submit(e: FormEvent) {
    e.preventDefault()
    setError(null)
    setBusy(true)
    try {
      const result = await api<{ message: string }>('/auth/reset-password', {
        method: 'POST',
        noHousehold: true,
        body: { token, email, password, password_confirmation: confirm },
      })
      setDone(result.message)
      // A reset signs out every device, this one included.
      if (status === 'signed-in') void signOut()
    } catch (err) {
      setError(err instanceof Error ? err : new Error('Something went wrong.'))
    } finally {
      setBusy(false)
    }
  }

  const apiError = error instanceof ApiError ? error : null
  const mismatch = confirm.length > 0 && password !== confirm

  if (!token || !email) {
    return (
      <AuthCard title="Reset your password" description="This link is missing a piece. Ask for a new one.">
        <Button asChild>
          <Link to="/forgot-password">Ask for a new link</Link>
        </Button>
      </AuthCard>
    )
  }

  return (
    <AuthCard title="Set a new password" description={email}>
      {done ? (
        <>
          <p role="status" className="text-sm">
            {done}
          </p>
          <Button asChild>
            <Link to="/sign-in">Sign in</Link>
          </Button>
        </>
      ) : (
        <form onSubmit={submit} className="grid gap-3">
          <Field label="New password" htmlFor="password" error={apiError?.field('password')} hint="At least 10 characters.">
            <Input id="password" type="password" autoComplete="new-password" value={password} onChange={(e) => setPassword(e.target.value)} required />
          </Field>
          <Field label="New password again" htmlFor="password-confirm" error={mismatch ? 'The passwords don’t match.' : undefined}>
            <Input
              id="password-confirm"
              type="password"
              autoComplete="new-password"
              value={confirm}
              onChange={(e) => setConfirm(e.target.value)}
              required
            />
          </Field>
          {error && !apiError?.field('password') && (
            <p role="alert" className="text-destructive text-sm">
              {errorMessage(error)}
            </p>
          )}
          {apiError?.field('token') && (
            <Link to="/forgot-password" className="text-sm font-medium underline-offset-4 hover:underline">
              Ask for a new link
            </Link>
          )}
          <Button type="submit" disabled={busy || !password || mismatch}>
            {busy && <Spinner />}
            Save new password
          </Button>
        </form>
      )}
    </AuthCard>
  )
}

/** Where the "confirm your email" link lands. */
export function EmailVerifiedPage() {
  const { status } = useAuth()
  return (
    <AuthCard title="Email confirmed" description="Thanks. Your email is confirmed for Parsonage.">
      <Button asChild>
        <Link to={status === 'signed-in' ? '/' : '/sign-in'}>{status === 'signed-in' ? 'Open Parsonage' : 'Sign in'}</Link>
      </Button>
    </AuthCard>
  )
}
