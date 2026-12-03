import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link } from 'react-router'
import { toast } from 'sonner'

import { api, errorMessage } from '@/lib/api'
import { useAuth } from '@/lib/auth'
import { reminderTiming } from '@/lib/reminders'
import { Button } from '@/components/ui/button'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import { Field, Spinner } from '@/components/common'

interface Preference {
  sms: boolean
  email: boolean
  minutes: number | null
}

interface ReminderDetails extends Preference {
  can_set: boolean
  sms_enabled: boolean
  email_enabled: boolean
}

export function EventReminder({ eventId, repeats = false }: { eventId: number; repeats?: boolean }) {
  const [open, setOpen] = useState(false)
  return (
    <details className="rounded-md border px-3 py-2 text-sm" onToggle={(event) => setOpen(event.currentTarget.open)}>
      <summary className="cursor-pointer font-medium">My reminder</summary>
      {open && <EventReminderSettings eventId={eventId} repeats={repeats} />}
    </details>
  )
}

function EventReminderSettings({ eventId, repeats }: { eventId: number; repeats: boolean }) {
  const { householdId } = useAuth()
  const cache = useQueryClient()
  const path = `/events/${eventId}/my-reminder`
  const queryKey = ['event-reminder', householdId, eventId]
  const settings = useQuery({
    queryKey,
    queryFn: () => api<ReminderDetails>(path),
  })
  const [draft, setDraft] = useState<Preference>()
  const saved = settings.data
  const current = draft ?? saved

  const save = useMutation({
    mutationFn: (body: Preference) => api<ReminderDetails>(path, { method: 'PUT', body }),
    onSuccess: (result) => {
      cache.setQueryData(queryKey, result)
      setDraft(undefined)
      toast.success(result.sms || result.email ? 'Your reminder is saved' : 'Your reminder is off')
    },
  })

  if (settings.isPending) return <Spinner className="mt-2" />
  if (settings.isError) return <p role="alert" className="text-destructive mt-2">{errorMessage(settings.error)}</p>
  if (!saved || !current) return null
  if (!saved.can_set && !saved.sms && !saved.email) {
    return <p className="text-muted-foreground mt-2">Reminders are available for your events and whole-family events.</p>
  }

  const canSave = !!draft && (!current.sms || (saved.can_set && saved.sms_enabled))
    && (!current.email || (saved.can_set && saved.email_enabled))

  return (
    <div className="mt-3 grid gap-3">
      {repeats && <p className="text-muted-foreground">Applies to every occurrence in this series.</p>}
      <label className="flex items-center gap-2">
        <Switch checked={current.sms} disabled={!current.sms && (!saved.can_set || !saved.sms_enabled)} onCheckedChange={(sms) => setDraft({ sms, email: current.email, minutes: current.minutes })} />
        Text me for this event
      </label>
      <label className="flex items-center gap-2">
        <Switch checked={current.email} disabled={!current.email && (!saved.can_set || !saved.email_enabled)} onCheckedChange={(email) => setDraft({ sms: current.sms, email, minutes: current.minutes })} />
        Email me for this event
      </label>
      {(!saved.sms_enabled || !saved.email_enabled) && (
        <Link to="/family" className="text-muted-foreground underline">Manage available channels in Family settings</Link>
      )}
      {(current.sms || current.email) && (
        <Field label="When to remind me" htmlFor="event-reminder-timing">
          <Select value={current.minutes === null ? 'default' : String(current.minutes)} onValueChange={(value) => setDraft({
            sms: current.sms, email: current.email, minutes: value === 'default' ? null : Number(value),
          })}>
            <SelectTrigger id="event-reminder-timing"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value="default">Use my default timing</SelectItem>
              {reminderTiming.map(([value, label]) => <SelectItem key={value} value={String(value)}>{label}</SelectItem>)}
            </SelectContent>
          </Select>
        </Field>
      )}
      {save.error && <p role="alert" className="text-destructive">{errorMessage(save.error)}</p>}
      <Button type="button" variant="outline" size="sm" className="justify-self-start" disabled={!canSave || save.isPending}
        onClick={() => save.mutate({ sms: current.sms, email: current.email, minutes: current.minutes })}>
        {save.isPending && <Spinner />} Save my reminder
      </Button>
    </div>
  )
}
