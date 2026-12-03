import { useState, type FormEvent } from 'react'
import { Link, useSearchParams } from 'react-router'

import { useAuth } from '@/lib/auth'
import { ApiError } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Field, Spinner } from '@/components/common'
import { AuthCard } from '@/pages/SignInPage'

/** Make an account with email and password, joining a family with an invite code if there is one. */
export function CreateAccountPage() {
  const { createAccount } = useAuth()
  const [params] = useSearchParams()
  const [name, setName] = useState('')
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [confirm, setConfirm] = useState('')
  const [code, setCode] = useState((params.get('code') ?? '').toUpperCase())
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<ApiError | Error | null>(null)

  async function submit(e: FormEvent) {
    e.preventDefault()
    setError(null)
    setBusy(true)
    try {
      await createAccount({ name: name.trim(), email, password, password_confirmation: confirm, invite_code: code || undefined })
    } catch (err) {
      setError(err instanceof Error ? err : new Error('Something went wrong.'))
      setBusy(false)
    }
  }

  const apiError = error instanceof ApiError ? error : null
  const mismatch = confirm.length > 0 && password !== confirm
  const general = error && !(apiError && (apiError.field('name') || apiError.field('email') || apiError.field('password') || apiError.field('invite_code')))

  return (
    <AuthCard title="Make an account" description="You’ll sign in with your email and password.">
      <form onSubmit={submit} className="grid gap-3">
        <Field label="Your name" htmlFor="name" error={apiError?.field('name')}>
          <Input id="name" autoComplete="name" value={name} onChange={(e) => setName(e.target.value)} required />
        </Field>
        <Field label="Email" htmlFor="email" error={apiError?.field('email')}>
          <Input id="email" type="email" autoComplete="username" value={email} onChange={(e) => setEmail(e.target.value)} required />
        </Field>
        <Field label="Password" htmlFor="password" error={apiError?.field('password')} hint="At least 10 characters. A short sentence works well.">
          <Input
            id="password"
            type="password"
            autoComplete="new-password"
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            required
          />
        </Field>
        <Field label="Password again" htmlFor="password-confirm" error={mismatch ? 'The passwords don’t match.' : undefined}>
          <Input
            id="password-confirm"
            type="password"
            autoComplete="new-password"
            value={confirm}
            onChange={(e) => setConfirm(e.target.value)}
            required
          />
        </Field>
        <Field
          label="Invite code"
          htmlFor="invite-code"
          error={apiError?.field('invite_code')}
          hint="If someone sent you one. Without it, you can start your own family next."
        >
          <Input
            id="invite-code"
            value={code}
            onChange={(e) => setCode(e.target.value.toUpperCase())}
            placeholder="ABCD2345"
            autoCapitalize="characters"
            className="font-mono tracking-widest"
          />
        </Field>
        {general && (
          <p role="alert" className="text-destructive text-sm">
            {error.message}
          </p>
        )}
        <Button type="submit" size="lg" disabled={busy || !name.trim() || !email.trim() || !password || mismatch}>
          {busy && <Spinner />}
          Make my account
        </Button>
      </form>
      <p className="text-muted-foreground text-center text-sm">
        Already have one?{' '}
        <Link to="/sign-in" className="text-foreground font-medium underline-offset-4 hover:underline">
          Sign in
        </Link>
      </p>
    </AuthCard>
  )
}
