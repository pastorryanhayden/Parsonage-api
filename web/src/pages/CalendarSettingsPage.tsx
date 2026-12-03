import { useState, type FormEvent } from 'react'
import { Link } from 'react-router'
import { toast } from 'sonner'
import { ArrowLeft, Copy, Link2Off, Plus, RefreshCw, Trash2 } from 'lucide-react'

import { ApiError, errorMessage } from '@/lib/api'
import {
  useCreateFeed,
  useCreateNamedCalendar,
  useImportCalendars,
  useNamedCalendars,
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
        <NamedCalendarsCard />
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

function NamedCalendarsCard() {
  const { canManage } = useFamily()
  const calendars = useNamedCalendars()
  const create = useCreateNamedCalendar()
  const upload = useImportCalendars()
  const [mode, setMode] = useState<'create' | 'import' | null>(null)
  const [name, setName] = useState('')
  const [url, setUrl] = useState('')
  const [file, setFile] = useState<File | null>(null)
  const [problem, setProblem] = useState('')
  const [reading, setReading] = useState(false)

  function open(next: 'create' | 'import') {
    setName('')
    setUrl('')
    setFile(null)
    setProblem('')
    setMode(next)
  }

  async function submit(event: FormEvent) {
    event.preventDefault()
    setProblem('')
    setReading(true)
    try {
      if (mode === 'create') {
        const calendar = await create.mutateAsync(name.trim())
        toast.success(`${calendar.name} is ready`)
      } else {
        if (file && file.size > 5 * 1024 * 1024) throw new Error('Choose an iCal file up to 5 MB.')
        const results = await upload.mutateAsync({
          name: name.trim() || undefined,
          ...(file ? { ics: await file.text() } : { url: url.trim() }),
        })
        for (const result of results) {
          toast.success(`${result.name} · ${result.added} events added${result.existing ? `, ${result.existing} already imported` : ''}`)
        }
      }
      setMode(null)
    } catch (error) {
      setProblem(errorMessage(error))
    } finally {
      setReading(false)
    }
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>Named calendars</CardTitle>
        <CardDescription>Organize editable events into calendars you can share individually.</CardDescription>
      </CardHeader>
      <CardContent className="grid gap-3">
        {calendars.isError && <ErrorAlert error={calendars.error} />}
        {calendars.data?.length === 0 && <EmptyState>No named calendars yet.</EmptyState>}
        {calendars.data?.map((calendar) => (
          <div className="rounded-md border px-3 py-2 text-sm font-medium" key={calendar.id}>{calendar.name}</div>
        ))}
        {canManage && (
          <div className="flex flex-wrap gap-2">
            <Button variant="outline" onClick={() => open('create')}><Plus /> New calendar</Button>
            <Button onClick={() => open('import')}>Import iCal</Button>
          </div>
        )}
      </CardContent>
      <Dialog open={mode !== null} onOpenChange={(isOpen) => { if (!isOpen && !reading) setMode(null) }}>
        <DialogContent>
          <form onSubmit={submit} className="grid gap-4">
            <DialogHeader>
              <DialogTitle>{mode === 'import' ? 'Import iCal' : 'New calendar'}</DialogTitle>
              <DialogDescription>
                {mode === 'import'
                  ? 'Copy events into Parsonage once. Enter a calendar name to choose where they go, or leave it blank to use the source name.'
                  : 'Create a calendar for your family’s events.'}
              </DialogDescription>
            </DialogHeader>
            <Field label={mode === 'import' ? 'Calendar name (optional)' : 'Calendar name'} htmlFor="named-calendar-name">
              <Input id="named-calendar-name" value={name} onChange={(event) => setName(event.target.value)} maxLength={120} />
            </Field>
            {mode === 'import' && (
              <>
                <Field label="iCal or Google Calendar link" htmlFor="calendar-import-url">
                  <Input id="calendar-import-url" value={url} onChange={(event) => setUrl(event.target.value)} disabled={!!file} />
                </Field>
                <Field label="Or choose an iCal file" htmlFor="calendar-import-file">
                  <Input id="calendar-import-file" type="file" accept=".ics,text/calendar" onChange={(event) => setFile(event.target.files?.[0] ?? null)} />
                </Field>
              </>
            )}
            {problem && <p role="alert" className="text-destructive text-sm">{problem}</p>}
            <DialogFooter>
              <Button disabled={reading || (mode === 'import' ? !file && !url.trim() : !name.trim())}>
                {reading && <Spinner />}
                {mode === 'import' ? 'Import events' : 'Create calendar'}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </Card>
  )
}

function FeedsCard() {
  const { members, me, canManage } = useFamily()
  const feeds = useFeeds()
  const calendars = useNamedCalendars()
  const create = useCreateFeed()
  const revoke = useRevokeFeed()
  const [who, setWho] = useState<string>(canManage ? FAMILY : String(me?.id ?? ''))
  const [meals, setMeals] = useState(true)

  const choices = canManage ? members : members.filter((m) => m.id === me?.id)

  const namedId = who.startsWith('calendar-') ? Number(who.slice(9)) : undefined

  function make() {
    create.mutate(
      namedId ? { named_calendar_id: namedId } : { member_id: who === FAMILY ? null : Number(who), include_meals: meals },
      { onSuccess: () => toast.success('Calendar link made'), onError: (e) => toast.error(errorMessage(e)) },
    )
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>Parsonage in other calendars</CardTitle>
        <CardDescription>
          A private link to subscribe to in Apple, Google, Outlook or HEY Calendar. Anyone with the link can see it, so turn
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
                {canManage && calendars.data?.map((calendar) => (
                  <SelectItem key={calendar.id} value={`calendar-${calendar.id}`}>{calendar.name}</SelectItem>
                ))}
                {choices.map((m) => (
                  <SelectItem key={m.id} value={String(m.id)}>
                    {m.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </Field>
          {!namedId && <label className="flex h-9 items-center gap-2 text-sm">
            <Switch checked={meals} onCheckedChange={setMeals} />
            Include dinners
          </label>}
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
