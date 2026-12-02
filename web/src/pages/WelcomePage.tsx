import { useState, type FormEvent } from 'react'
import { useNavigate } from 'react-router'

import { useAuth } from '@/lib/auth'
import { ApiError } from '@/lib/api'
import { browserTimeZone } from '@/lib/dates'
import { useAcceptInvitation, useCreateHousehold } from '@/hooks/queries'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { Field, Spinner } from '@/components/common'

export function WelcomePage() {
  const { user, refreshUser, switchHousehold, signOut } = useAuth()
  const navigate = useNavigate()
  const create = useCreateHousehold()
  const accept = useAcceptInvitation()

  const [familyName, setFamilyName] = useState('')
  const [yourName, setYourName] = useState(user?.name ?? '')
  const [code, setCode] = useState('')

  async function finish(householdId: number) {
    switchHousehold(householdId)
    await refreshUser()
    navigate('/', { replace: true })
  }

  function start(e: FormEvent) {
    e.preventDefault()
    create.mutate(
      { name: familyName.trim(), your_name: yourName.trim() || undefined, timezone: browserTimeZone() },
      { onSuccess: (r) => void finish(r.household.id) },
    )
  }

  function join(e: FormEvent) {
    e.preventDefault()
    accept.mutate(
      { code, name: yourName.trim() || undefined },
      { onSuccess: (r) => void finish(r.household.id) },
    )
  }

  const createError = create.error instanceof ApiError ? create.error : null
  const acceptError = accept.error instanceof ApiError ? accept.error : null

  return (
    <div className="flex min-h-dvh items-center justify-center p-4">
      <Card className="w-full max-w-md">
        <CardHeader>
          <CardTitle className="text-xl">Welcome{user?.name ? `, ${user.name}` : ''}</CardTitle>
          <CardDescription>Start your family, or join one with the code someone sent you.</CardDescription>
        </CardHeader>
        <CardContent>
          <Tabs defaultValue="start">
            <TabsList className="w-full">
              <TabsTrigger value="start">Start a family</TabsTrigger>
              <TabsTrigger value="join">Join with a code</TabsTrigger>
            </TabsList>

            <TabsContent value="start">
              <form onSubmit={start} className="mt-3 grid gap-4">
                <Field label="Family name" htmlFor="family-name" error={createError?.field('name')}>
                  <Input
                    id="family-name"
                    value={familyName}
                    onChange={(e) => setFamilyName(e.target.value)}
                    placeholder="The Haydens"
                    required
                  />
                </Field>
                <Field label="Your name" htmlFor="your-name" hint="How the family sees you.">
                  <Input id="your-name" value={yourName} onChange={(e) => setYourName(e.target.value)} />
                </Field>
                {createError && !createError.field('name') && <p className="text-destructive text-sm">{createError.message}</p>}
                <Button type="submit" disabled={create.isPending || !familyName.trim()}>
                  {create.isPending && <Spinner />}
                  Start our family
                </Button>
                <p className="text-muted-foreground text-xs">
                  It comes with Walmart and Aldi, your grocery sections and a Groceries list. You can change all of it later.
                </p>
              </form>
            </TabsContent>

            <TabsContent value="join">
              <form onSubmit={join} className="mt-3 grid gap-4">
                <Field label="Invite code" htmlFor="code" error={acceptError?.message}>
                  <Input
                    id="code"
                    value={code}
                    onChange={(e) => setCode(e.target.value.toUpperCase())}
                    placeholder="ABCD2345"
                    autoCapitalize="characters"
                    className="font-mono tracking-widest"
                    required
                  />
                </Field>
                <Field label="Your name" htmlFor="join-name">
                  <Input id="join-name" value={yourName} onChange={(e) => setYourName(e.target.value)} />
                </Field>
                <Button type="submit" disabled={accept.isPending || !code.trim()}>
                  {accept.isPending && <Spinner />}
                  Join family
                </Button>
              </form>
            </TabsContent>
          </Tabs>

          <Button variant="link" size="sm" className="mt-4 w-full" onClick={() => void signOut()}>
            Sign out
          </Button>
        </CardContent>
      </Card>
    </div>
  )
}
