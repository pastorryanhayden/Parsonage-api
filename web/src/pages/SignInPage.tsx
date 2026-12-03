import { useState, type FormEvent, type ReactNode } from 'react'
import { Link } from 'react-router'
import { Apple } from 'lucide-react'

import { useAuth } from '@/lib/auth'
import { appleConfigured, signInWithApple } from '@/lib/apple'
import { ApiError, errorMessage } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Separator } from '@/components/ui/separator'
import { Field, Spinner } from '@/components/common'

/** The card every signed-out page sits in. */
export function AuthCard({ title, description, children }: { title: string; description?: ReactNode; children: ReactNode }) {
  return (
    <div className="flex min-h-dvh items-center justify-center p-4">
      <Card className="w-full max-w-sm">
        <CardHeader className="text-center">
          <CardTitle className="text-2xl">{title}</CardTitle>
          {description && <CardDescription>{description}</CardDescription>}
        </CardHeader>
        <CardContent className="grid gap-4">{children}</CardContent>
      </Card>
    </div>
  )
}

export function SignInPage() {
  const { completeAppleSignIn, signInWithToken, signInWithPassword } = useAuth()
  const [challenge, setChallenge] = useState<string | null>(null)

  if (challenge) return <TwoFactorStep challenge={challenge} onRestart={() => setChallenge(null)} />

  return (
    <AuthCard title="Parsonage" description="The week’s dinners, grocery runs and the family calendar.">
      <PasswordForm
        onSignIn={async (email, password) => {
          const result = await signInWithPassword(email, password)
          if ('challenge' in result) setChallenge(result.challenge)
        }}
      />

      <p className="text-muted-foreground text-center text-sm">
        New here?{' '}
        <Link to="/create-account" className="text-foreground font-medium underline-offset-4 hover:underline">
          Make an account
        </Link>
      </p>

      {appleConfigured() && (
        <>
          <Separator />
          <AppleButton onSignIn={completeAppleSignIn} />
        </>
      )}

      <TokenSignIn onSignIn={signInWithToken} />
    </AuthCard>
  )
}

function PasswordForm({ onSignIn }: { onSignIn: (email: string, password: string) => Promise<void> }) {
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)

  async function submit(e: FormEvent) {
    e.preventDefault()
    setError(null)
    setBusy(true)
    try {
      await onSignIn(email, password)
    } catch (err) {
      setError(errorMessage(err))
      setBusy(false)
    }
  }

  return (
    <form onSubmit={submit} className="grid gap-3">
      <Field label="Email" htmlFor="email">
        <Input id="email" type="email" autoComplete="username" value={email} onChange={(e) => setEmail(e.target.value)} required />
      </Field>
      <Field label="Password" htmlFor="password">
        <Input
          id="password"
          type="password"
          autoComplete="current-password"
          value={password}
          onChange={(e) => setPassword(e.target.value)}
          required
        />
      </Field>
      {error && (
        <p role="alert" className="text-destructive text-sm">
          {error}
        </p>
      )}
      <Button type="submit" size="lg" disabled={busy || !email.trim() || !password}>
        {busy && <Spinner />}
        Sign in
      </Button>
      <Link to="/forgot-password" className="text-muted-foreground text-center text-sm underline-offset-4 hover:underline">
        Forgot your password?
      </Link>
    </form>
  )
}

function TwoFactorStep({ challenge, onRestart }: { challenge: string; onRestart: () => void }) {
  const { completeTwoFactor } = useAuth()
  const [useRecovery, setUseRecovery] = useState(false)
  const [value, setValue] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [expired, setExpired] = useState(false)

  async function submit(e: FormEvent) {
    e.preventDefault()
    setError(null)
    setBusy(true)
    try {
      await completeTwoFactor(challenge, useRecovery ? { recovery_code: value.trim() } : { code: value.replace(/\D/g, '') })
    } catch (err) {
      setError(errorMessage(err))
      // The challenge is gone (timed out or too many tries): start over.
      if (err instanceof ApiError && (err.field('challenge') || /again/i.test(errorMessage(err)))) setExpired(true)
      setValue('')
      setBusy(false)
    }
  }

  return (
    <AuthCard
      title="Two-factor code"
      description={
        useRecovery
          ? 'Type one of the recovery codes you saved when you turned on two-factor.'
          : 'Open your authenticator app and type the 6-digit code for Parsonage.'
      }
    >
      <form onSubmit={submit} className="grid gap-3">
        {useRecovery ? (
          <Field label="Recovery code" htmlFor="recovery-code">
            <Input
              id="recovery-code"
              autoComplete="off"
              autoCapitalize="none"
              className="font-mono"
              value={value}
              onChange={(e) => setValue(e.target.value)}
              placeholder="abcde-fghjk"
              disabled={expired}
              autoFocus
            />
          </Field>
        ) : (
          <Field label="Code" htmlFor="code">
            <Input
              id="code"
              inputMode="numeric"
              autoComplete="one-time-code"
              className="font-mono text-lg tracking-[0.3em]"
              maxLength={7}
              value={value}
              onChange={(e) => setValue(e.target.value)}
              placeholder="123456"
              disabled={expired}
              autoFocus
            />
          </Field>
        )}
        {error && (
          <p role="alert" className="text-destructive text-sm">
            {error}
          </p>
        )}
        {expired ? (
          <Button type="button" onClick={onRestart}>
            Start over
          </Button>
        ) : (
          <Button type="submit" disabled={busy || !value.trim()}>
            {busy && <Spinner />}
            Verify
          </Button>
        )}
      </form>
      {!expired && (
        <Button
          variant="link"
          size="sm"
          onClick={() => {
            setUseRecovery(!useRecovery)
            setValue('')
            setError(null)
          }}
        >
          {useRecovery ? 'Use a code from the app instead' : 'Lost your phone? Use a recovery code'}
        </Button>
      )}
    </AuthCard>
  )
}

function AppleButton({ onSignIn }: { onSignIn: (identityToken: string, name: string | null) => Promise<unknown> }) {
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)

  async function apple() {
    setError(null)
    setBusy(true)
    try {
      const result = await signInWithApple()
      await onSignIn(result.identityToken, result.name)
    } catch (e) {
      if (!(e instanceof Error && e.message === 'cancelled')) setError(errorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="grid gap-2">
      <Button size="lg" variant="outline" className="w-full" onClick={apple} disabled={busy}>
        {busy ? <Spinner /> : <Apple className="fill-current" />}
        Sign in with Apple
      </Button>
      {error && (
        <p role="alert" className="text-destructive text-center text-sm">
          {error}
        </p>
      )}
    </div>
  )
}

/** For testing with a token made on the server (php artisan parsonage:token). */
function TokenSignIn({ onSignIn }: { onSignIn: (token: string) => Promise<unknown> }) {
  const [open, setOpen] = useState(false)
  const [token, setToken] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)

  if (!open) {
    return (
      <Button variant="link" size="sm" className="text-muted-foreground" onClick={() => setOpen(true)}>
        Use a sign-in token instead
      </Button>
    )
  }

  async function submit(e: FormEvent) {
    e.preventDefault()
    if (!token.trim()) return
    setError(null)
    setBusy(true)
    try {
      await onSignIn(token)
    } catch (err) {
      setError(errorMessage(err))
      setBusy(false)
    }
  }

  return (
    <form onSubmit={submit} className="grid gap-3">
      <Field
        label="Sign-in token"
        htmlFor="token"
        hint={
          <>
            Make one on the server with <code>php artisan parsonage:token you@example.com</code>.
          </>
        }
      >
        <Input id="token" type="password" autoComplete="off" value={token} onChange={(e) => setToken(e.target.value)} placeholder="1|abc…" />
      </Field>
      {error && (
        <p role="alert" className="text-destructive text-sm">
          {error}
        </p>
      )}
      <Button type="submit" variant="outline" disabled={busy || !token.trim()}>
        {busy && <Spinner />}
        Sign in with token
      </Button>
    </form>
  )
}
