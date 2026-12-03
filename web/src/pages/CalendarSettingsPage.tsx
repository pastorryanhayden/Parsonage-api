import { useState, type FormEvent } from 'react'
import { Link } from 'react-router'
import { toast } from 'sonner'
import { ArrowLeft, Copy, Link2Off, Plus, RefreshCw, Trash2 } from 'lucide-react'

import { ApiError, errorMessage } from '@/lib/api'
import {
  useCreateFeed,
  useCreateSubscription,
  useDeleteSubscription,
  useFeeds,
  useRevokeFeed,
  useSubscriptions,
  useSyncSubscription,
} from '@/hooks/queries'
import { useFamily } from '@/hooks/useFamily'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import { ColorDot, EmptyState, ErrorAlert, Field, PageHeader, Spinner } from '@/components/common'

const FAMILY = 'family'

export function CalendarSettingsPage() {
  return (
    <>
      <Button variant="ghost" size="sm" asChild className="-ml-2 mb-2">
        <Link to="/calendar">
          <ArrowLeft />
          Calendar
        </Link>
      </Button>
      <PageHeader title="Calendar links" subtitle="Share Parsonage out to other calendars, and bring other calendars in." />
      <div className="grid gap-4">
        <FeedsCard />
        <SubscriptionsCard />
      </div>
    </>
  )
}

async function copy(text: string) {
  try {
    await navigator.clipboard.writeText(text)
    toast.success('Link copied')
  } catch {
    toast.error('Couldn’t copy. Select the link and copy it yourself.')
  }
}

function FeedsCard() {
  const { members, me, canManage } = useFamily()
  const feeds = useFeeds()
  const create = useCreateFeed()
  const revoke = useRevokeFeed()
  const [who, setWho] = useState<string>(canManage ? FAMILY : String(me?.id ?? ''))
  const [meals, setMeals] = useState(true)

  const choices = canManage ? members : members.filter((m) => m.id === me?.id)

  function make() {
    create.mutate(
      { member_id: who === FAMILY ? null : Number(who), include_meals: meals },
      { onSuccess: () => toast.success('Calendar link made'), onError: (e) => toast.error(errorMessage(e)) },
    )
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>Parsonage in other calendars</CardTitle>
        <CardDescription>
          A private link to subscribe to in Apple, Google or Outlook Calendar. Anyone with the link can see it, so turn
          one off if it gets out.
        </CardDescription>
      </CardHeader>
      <CardContent className="grid gap-4">
        {feeds.isError && <ErrorAlert error={feeds.error} />}
        {feeds.data?.length === 0 && <EmptyState>No calendar links yet.</EmptyState>}
        {feeds.data?.map((feed) => (
          <div key={feed.id} className="grid gap-2 rounded-md border p-3">
            <div className="flex items-center justify-between gap-2">
              <p className="font-medium">
                {feed.name}
                {feed.include_meals && <span className="text-muted-foreground font-normal"> · with dinners</span>}
              </p>
              <Button
                variant="ghost"
                size="sm"
                className="text-destructive"
                onClick={() => revoke.mutate(feed.id, { onSuccess: () => toast.success('Link turned off') })}
              >
                <Link2Off />
                Turn off
              </Button>
            </div>
            <div className="flex gap-2">
              <Input readOnly value={feed.url} onFocus={(e) => e.currentTarget.select()} className="font-mono text-xs" aria-label={`${feed.name} link`} />
              <Button variant="outline" size="icon" aria-label="Copy link" onClick={() => void copy(feed.url)}>
                <Copy />
              </Button>
            </div>
            <a href={feed.webcal_url} className="text-sm underline underline-offset-4">
              Open in Apple Calendar
            </a>
          </div>
        ))}

        <div className="flex flex-wrap items-end gap-3 border-t pt-4">
          <Field label="Whose calendar">
            <Select value={who} onValueChange={setWho}>
              <SelectTrigger className="w-48" aria-label="Whose calendar">
                <SelectValue placeholder="Pick one" />
              </SelectTrigger>
              <SelectContent>
                {canManage && <SelectItem value={FAMILY}>Whole family</SelectItem>}
                {choices.map((m) => (
                  <SelectItem key={m.id} value={String(m.id)}>
                    {m.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </Field>
          <label className="flex h-9 items-center gap-2 text-sm">
            <Switch checked={meals} onCheckedChange={setMeals} />
            Include dinners
          </label>
          <Button onClick={make} disabled={create.isPending || !who}>
            {create.isPending ? <Spinner /> : <Plus />}
            Make a link
          </Button>
        </div>
      </CardContent>
    </Card>
  )
}

function SubscriptionsCard() {
  const { memberById } = useFamily()
  const subs = useSubscriptions()
  const sync = useSyncSubscription()
  const remove = useDeleteSubscription()
  const [adding, setAdding] = useState(false)

  return (
    <Card>
      <CardHeader>
        <CardTitle>Other calendars in Parsonage</CardTitle>
        <CardDescription>
          A school’s sports schedule, a work calendar, or Cozi while you move over. They show here read-only and refresh
          every hour.
        </CardDescription>
      </CardHeader>
      <CardContent className="grid gap-3">
        {subs.isError && <ErrorAlert error={subs.error} />}
        {subs.data?.length === 0 && <EmptyState>No outside calendars yet.</EmptyState>}
        {subs.data?.map((sub) => {
          const member = memberById(sub.member_id)
          return (
            <div key={sub.id} className="flex flex-wrap items-center justify-between gap-2 rounded-md border p-3">
              <div className="min-w-0">
                <p className="flex items-center gap-2 font-medium">
                  <ColorDot color={sub.color} />
                  {sub.name}
                </p>
                <p className="text-muted-foreground text-xs">
                  {member ? `${member.name}’s` : 'Whole family'} · {sub.event_count ?? 0} events
                  {sub.last_synced_at && ` · synced ${new Date(sub.last_synced_at).toLocaleString()}`}
                </p>
                {sub.last_error && <p className="text-destructive text-xs">{sub.last_error}</p>}
              </div>
              <div className="flex gap-1">
                <Button
                  variant="ghost"
                  size="icon"
                  aria-label={`Refresh ${sub.name}`}
                  disabled={sync.isPending && sync.variables === sub.id}
                  onClick={() =>
                    sync.mutate(sub.id, {
                      onSuccess: () => toast.success(`${sub.name} is up to date`),
                      onError: (e) => toast.error(errorMessage(e)),
                    })
                  }
                >
                  <RefreshCw className={sync.isPending && sync.variables === sub.id ? 'animate-spin' : ''} />
                </Button>
                <Button
                  variant="ghost"
                  size="icon"
                  className="text-destructive"
                  aria-label={`Remove ${sub.name}`}
                  onClick={() => {
                    if (confirm(`Remove ${sub.name} and all its events from Parsonage?`)) {
                      remove.mutate(sub.id, { onSuccess: () => toast.success(`${sub.name} removed`) })
                    }
                  }}
                >
                  <Trash2 />
                </Button>
              </div>
            </div>
          )
        })}
        <Button variant="outline" className="justify-self-start" onClick={() => setAdding(true)}>
          <Plus />
          Add a calendar
        </Button>
      </CardContent>
      <AddSubscriptionDialog open={adding} onClose={() => setAdding(false)} />
    </Card>
  )
}

function AddSubscriptionDialog({ open, onClose }: { open: boolean; onClose: () => void }) {
  const { members, me, canManage } = useFamily()
  const create = useCreateSubscription()
  const [name, setName] = useState('')
  const [url, setUrl] = useState('')
  const [who, setWho] = useState<string>(canManage ? FAMILY : String(me?.id ?? ''))
  const error = create.error instanceof ApiError ? create.error : null

  function submit(e: FormEvent) {
    e.preventDefault()
    create.mutate(
      { name: name.trim(), url: url.trim(), member_id: who === FAMILY ? null : Number(who) },
      {
        onSuccess: (sub) => {
          toast.success(`${sub.name} added`)
          setName('')
          setUrl('')
          create.reset()
          onClose()
        },
      },
    )
  }

  return (
    <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <form onSubmit={submit} className="grid gap-4">
          <DialogHeader>
            <DialogTitle>Add a calendar</DialogTitle>
            <DialogDescription>Paste its iCal link (it starts with https:// or webcal://).</DialogDescription>
          </DialogHeader>
          <Field label="Name" htmlFor="sub-name" error={error?.field('name')}>
            <Input id="sub-name" value={name} onChange={(e) => setName(e.target.value)} placeholder="MCA Athletics" required />
          </Field>
          <Field label="iCal link" htmlFor="sub-url" error={error?.field('url')}>
            <Input id="sub-url" value={url} onChange={(e) => setUrl(e.target.value)} placeholder="webcal://…" required />
          </Field>
          <Field label="Whose">
            <Select value={who} onValueChange={setWho}>
              <SelectTrigger className="w-full" aria-label="Whose">
                <SelectValue placeholder="Pick one" />
              </SelectTrigger>
              <SelectContent>
                {canManage && <SelectItem value={FAMILY}>Whole family</SelectItem>}
                {(canManage ? members : members.filter((m) => m.id === me?.id)).map((m) => (
                  <SelectItem key={m.id} value={String(m.id)}>
                    {m.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </Field>
          {error && !error.field('url') && !error.field('name') && <p className="text-destructive text-sm">{error.message}</p>}
          <DialogFooter>
            <Button type="submit" disabled={create.isPending || !name.trim() || !url.trim()}>
              {create.isPending && <Spinner />}
              {create.isPending ? 'Checking the link…' : 'Add calendar'}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
