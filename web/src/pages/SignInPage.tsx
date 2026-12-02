import { useState, type FormEvent } from 'react'
import { Apple } from 'lucide-react'

import { useAuth } from '@/lib/auth'
import { appleConfigured, signInWithApple } from '@/lib/apple'
import { errorMessage } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Field, Spinner } from '@/components/common'

export function SignInPage() {
  const { completeAppleSignIn, signInWithToken } = useAuth()
  const [busy, setBusy] = useState<'apple' | 'token' | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [showToken, setShowToken] = useState(!appleConfigured())
  const [token, setToken] = useState('')

  async function apple() {
    setError(null)
    setBusy('apple')
    try {
      const result = await signInWithApple()
      await completeAppleSignIn(result.identityToken, result.name)
    } catch (e) {
      if (!(e instanceof Error && e.message === 'cancelled')) setError(errorMessage(e))
    } finally {
      setBusy(null)
    }
  }

  async function submitToken(e: FormEvent) {
    e.preventDefault()
    if (!token.trim()) return
    setError(null)
    setBusy('token')
    try {
      await signInWithToken(token)
    } catch (err) {
      setError(errorMessage(err))
    } finally {
      setBusy(null)
    }
  }

  return (
    <div className="flex min-h-dvh items-center justify-center p-4">
      <Card className="w-full max-w-sm">
        <CardHeader className="text-center">
          <CardTitle className="text-2xl">Parsonage</CardTitle>
          <CardDescription>The week’s dinners, grocery runs and the family calendar.</CardDescription>
        </CardHeader>
        <CardContent className="grid gap-4">
          {appleConfigured() && (
            <Button size="lg" className="w-full" onClick={apple} disabled={busy !== null}>
              {busy === 'apple' ? <Spinner /> : <Apple className="fill-current" />}
              Sign in with Apple
            </Button>
          )}

          {error && (
            <p role="alert" className="text-destructive text-center text-sm">
              {error}
            </p>
          )}

          {showToken ? (
            <form onSubmit={submitToken} className="grid gap-3">
              <Field
                label="Sign-in token"
                htmlFor="token"
                hint={
                  <>
                    Make one on the server with <code>php artisan parsonage:token you@example.com</code>.
                  </>
                }
              >
                <Input
                  id="token"
                  type="password"
                  autoComplete="off"
                  value={token}
                  onChange={(e) => setToken(e.target.value)}
                  placeholder="1|abc…"
                />
              </Field>
              <Button type="submit" variant={appleConfigured() ? 'outline' : 'default'} disabled={busy !== null || !token.trim()}>
                {busy === 'token' && <Spinner />}
                Sign in with token
              </Button>
            </form>
          ) : (
            <Button variant="link" size="sm" onClick={() => setShowToken(true)}>
              Use a sign-in token instead
            </Button>
          )}
        </CardContent>
      </Card>
    </div>
  )
}
