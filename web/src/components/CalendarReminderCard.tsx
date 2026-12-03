import { useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'

import { api, errorMessage } from '@/lib/api'
import { useAuth } from '@/lib/auth'
import { reminderTiming } from '@/lib/reminders'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import { ErrorAlert, Field, Spinner } from '@/components/common'

interface ReminderSettings {
  household_id: number
  sms: boolean
  email: boolean
  phone: string | null
  minutes: number
  sms_available: boolean
  email_available: boolean
}

export function CalendarReminderCard({ householdId }: { householdId: number }) {
  const settings = useQuery({
    queryKey: ['reminder-settings', householdId],
    queryFn: () => api<ReminderSettings>('/reminder-settings'),
  })

  return (
    <Card>
      <CardHeader>
        <CardTitle>Your calendar reminders</CardTitle>
        <CardDescription>Set your available channels. Choose which events remind you from the calendar.</CardDescription>
      </CardHeader>
      <CardContent>
        {settings.isPending && <Spinner />}
        {settings.isError && <ErrorAlert error={settings.error} onRetry={() => settings.refetch()} />}
        {settings.data && <ReminderForm key={householdId} settings={settings.data} />}
      </CardContent>
    </Card>
  )
}

function ReminderForm({ settings }: { settings: ReminderSettings }) {
  const { user } = useAuth()
  const cache = useQueryClient()
  const [sms, setSms] = useState(settings.sms)
  const [email, setEmail] = useState(settings.email)
  const [phone, setPhone] = useState(settings.phone ?? '')
  const [minutes, setMinutes] = useState(settings.minutes)
  const save = useMutation({
    mutationFn: () => api<ReminderSettings>('/reminder-settings', {
      method: 'PUT',
      body: { sms, email, phone: sms ? phone.trim() : null, minutes },
    }),
    onSuccess: (saved) => cache.setQueryData(['reminder-settings', settings.household_id], saved),
  })

  function submit(event: FormEvent) {
    event.preventDefault()
    save.mutate(undefined, { onSuccess: () => toast.success('Reminder preferences saved') })
  }

  return (
    <form onSubmit={submit} className="grid max-w-md gap-4">
      {(!settings.sms_available || !settings.email_available) && (
        <p className="text-muted-foreground text-sm">
          {settings.sms_available ? 'Email delivery' : settings.email_available ? 'Text delivery' : 'Text and email delivery'} needs server setup.
          {' '}Family ID {settings.household_id}.
        </p>
      )}
      <label className="flex items-center gap-2 text-sm">
        <Switch checked={sms} onCheckedChange={setSms} />
        Allow text reminders
      </label>
      {sms && (
        <Field label="Your mobile number" htmlFor="reminder-phone" hint="Include the country code, like +12175550123. Use your own number. Message frequency varies, and message and data rates may apply. Turn texts off here or reply STOP.">
          <Input id="reminder-phone" type="tel" autoComplete="tel" value={phone} onChange={(event) => setPhone(event.target.value)} required />
        </Field>
      )}
      <label className="flex items-center gap-2 text-sm">
        <Switch checked={email} onCheckedChange={setEmail} disabled={!user?.email_verified && !email} />
        Allow email reminders
      </label>
      {!user?.email_verified && <p className="text-muted-foreground text-sm">Confirm your email in your account settings to receive reminders.</p>}
      {(sms || email) && (
        <Field label="Default reminder timing" htmlFor="reminder-timing" hint="All-day events use 9 AM in your family’s time zone.">
          <Select value={String(minutes)} onValueChange={(value) => setMinutes(Number(value))}>
            <SelectTrigger id="reminder-timing"><SelectValue /></SelectTrigger>
            <SelectContent>
              {reminderTiming.map(([value, label]) => <SelectItem key={value} value={String(value)}>{label}</SelectItem>)}
            </SelectContent>
          </Select>
        </Field>
      )}
      {save.error && <p role="alert" className="text-destructive text-sm">{errorMessage(save.error)}</p>}
      <Button className="justify-self-start" disabled={save.isPending}>
        {save.isPending && <Spinner />} Save reminders
      </Button>
    </form>
  )
}
