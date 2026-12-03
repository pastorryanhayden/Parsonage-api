import { useState, type FormEvent } from 'react'
import { toast } from 'sonner'
import { ArrowDown, ArrowUp, Copy, Plus, Trash2, UserPlus } from 'lucide-react'

import { errorMessage } from '@/lib/api'
import { timeZones } from '@/lib/dates'
import { cn } from '@/lib/utils'
import type { Invitation, Member, Section } from '@/lib/types'
import {
  useCreateInvitation,
  useDeleteMember,
  useDeleteSection,
  useDeleteStore,
  useReorderSections,
  useSaveMember,
  useSaveSection,
  useSaveStore,
  useUpdateHousehold,
} from '@/hooks/queries'
import { useFamily } from '@/hooks/useFamily'
import { AssistantsCard } from '@/components/AssistantsCard'
import { CalendarReminderCard } from '@/components/CalendarReminderCard'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { COLOR_CHOICES, ColorDot, cssColor, ErrorAlert, Field, FullPageSpinner, PageHeader, Spinner } from '@/components/common'

const ROLE_LABELS: Record<Member['role'], string> = { owner: 'Owner', adult: 'Parent', teen: 'Teen', kid: 'Kid' }

export function FamilyPage() {
  const { query, household, canManage } = useFamily()
  if (query.isPending) return <FullPageSpinner />
  if (query.isError || !household) return <ErrorAlert error={query.error} onRetry={() => query.refetch()} />

  return (
    <>
      <PageHeader title="Family" subtitle={household.name} />
      <div className="grid gap-4">
        <MembersCard />
        <CalendarReminderCard householdId={household.id} />
        {canManage && <InviteCard />}
        <StoresCard />
        <SectionsCard />
        {canManage && <AssistantsCard />}
        {canManage && <SettingsCard />}
      </div>
    </>
  )
}

function ColorPicker({ value, onChange, label }: { value: string | null; onChange: (c: string) => void; label: string }) {
  return (
    <div className="flex flex-wrap gap-1.5" role="radiogroup" aria-label={label}>
      {COLOR_CHOICES.map((c) => (
        <button
          key={c}
          type="button"
          role="radio"
          aria-checked={value?.toLowerCase() === c.toLowerCase()}
          aria-label={c}
          onClick={() => onChange(c)}
          className={cn('size-6 rounded-full ring-offset-2', value?.toLowerCase() === c.toLowerCase() && 'ring-foreground ring-2')}
          style={{ backgroundColor: cssColor(c) }}
        />
      ))}
    </div>
  )
}

function MembersCard() {
  const { members, me, canManage } = useFamily()
  const save = useSaveMember()
  const remove = useDeleteMember()
  const [editing, setEditing] = useState<number | null>(null)
  const [newKid, setNewKid] = useState('')

  function addKid(e: FormEvent) {
    e.preventDefault()
    save.mutate(
      { name: newKid.trim(), role: 'kid' },
      { onSuccess: (m) => (setNewKid(''), toast.success(`${m.name} added`)), onError: (err) => toast.error(errorMessage(err)) },
    )
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>People</CardTitle>
        <CardDescription>Each person’s color shows on the calendar.</CardDescription>
      </CardHeader>
      <CardContent className="grid gap-2">
        {members.map((m) => {
          const canEdit = canManage || m.id === me?.id
          return (
            <div key={m.id} className="rounded-md border">
              <div className="flex items-center gap-3 px-3 py-2">
                <ColorDot color={m.color} className="size-3.5" />
                <span className="flex-1 font-medium">
                  {m.name}
                  {m.id === me?.id && <span className="text-muted-foreground font-normal"> (you)</span>}
                </span>
                <Badge variant="outline">{ROLE_LABELS[m.role]}</Badge>
                {!m.has_login && <Badge variant="secondary">no login</Badge>}
                {canEdit && (
                  <Button variant="ghost" size="sm" onClick={() => setEditing(editing === m.id ? null : m.id)}>
                    {editing === m.id ? 'Done' : 'Edit'}
                  </Button>
                )}
              </div>
              {editing === m.id && (
                <MemberEditor
                  member={m}
                  canManage={canManage}
                  onSave={(patch) => save.mutate({ id: m.id, ...patch }, { onError: (e) => toast.error(errorMessage(e)) })}
                  onRemove={
                    canManage && m.role !== 'owner'
                      ? () => {
                          if (confirm(`Remove ${m.name} from the family?`)) {
                            remove.mutate(m.id, { onSuccess: () => setEditing(null), onError: (e) => toast.error(errorMessage(e)) })
                          }
                        }
                      : undefined
                  }
                />
              )}
            </div>
          )
        })}

        {canManage && (
          <form onSubmit={addKid} className="mt-2 flex gap-2">
            <Input value={newKid} onChange={(e) => setNewKid(e.target.value)} placeholder="Add someone without a login, like Darci" aria-label="New family member's name" />
            <Button type="submit" variant="outline" disabled={!newKid.trim() || save.isPending}>
              <Plus />
              Add
            </Button>
          </form>
        )}
      </CardContent>
    </Card>
  )
}

function MemberEditor({
  member,
  canManage,
  onSave,
  onRemove,
}: {
  member: Member
  canManage: boolean
  onSave: (patch: Partial<Pick<Member, 'name' | 'color' | 'role'>>) => void
  onRemove?: () => void
}) {
  const [name, setName] = useState(member.name)

  return (
    <div className="grid gap-3 border-t px-3 py-3">
      <div className="flex gap-2">
        <Input value={name} onChange={(e) => setName(e.target.value)} aria-label="Name" />
        <Button variant="outline" disabled={!name.trim() || name === member.name} onClick={() => onSave({ name: name.trim() })}>
          Rename
        </Button>
      </div>
      <ColorPicker label={`${member.name}'s color`} value={member.color} onChange={(color) => onSave({ color })} />
      {canManage && member.role !== 'owner' && (
        <div className="flex items-center justify-between gap-2">
          <Select value={member.role} onValueChange={(role) => onSave({ role: role as Member['role'] })}>
            <SelectTrigger className="w-32" aria-label="Role">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="adult">Parent</SelectItem>
              <SelectItem value="teen">Teen</SelectItem>
              <SelectItem value="kid">Kid</SelectItem>
            </SelectContent>
          </Select>
          {onRemove && (
            <Button variant="ghost" className="text-destructive" onClick={onRemove}>
              <Trash2 />
              Remove
            </Button>
          )}
        </div>
      )}
    </div>
  )
}

function InviteCard() {
  const { household } = useFamily()
  const create = useCreateInvitation()
  const [role, setRole] = useState<'adult' | 'teen'>('adult')
  const [invite, setInvite] = useState<Invitation | null>(null)

  const message = invite
    ? `Join ${household?.name} on Parsonage with the code ${invite.code}. New to Parsonage? Make an account here: ${window.location.origin}/app/create-account?code=${invite.code}`
    : ''

  return (
    <Card>
      <CardHeader>
        <CardTitle>Invite someone</CardTitle>
        <CardDescription>They sign in, choose Join with a code, and type this. Codes last two weeks and work once.</CardDescription>
      </CardHeader>
      <CardContent className="grid gap-3">
        <div className="flex flex-wrap gap-2">
          <Select value={role} onValueChange={(v) => setRole(v as 'adult' | 'teen')}>
            <SelectTrigger className="w-32" aria-label="Invite as">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="adult">A parent</SelectItem>
              <SelectItem value="teen">A teen</SelectItem>
            </SelectContent>
          </Select>
          <Button
            onClick={() => create.mutate(role, { onSuccess: setInvite, onError: (e) => toast.error(errorMessage(e)) })}
            disabled={create.isPending}
          >
            {create.isPending ? <Spinner /> : <UserPlus />}
            Make a code
          </Button>
        </div>
        {invite && (
          <div className="flex items-center gap-3 rounded-md border p-3">
            <span className="font-mono text-2xl tracking-widest">{invite.code}</span>
            <Button
              variant="outline"
              size="sm"
              onClick={() =>
                navigator.clipboard.writeText(message).then(
                  () => toast.success('Invite copied'),
                  () => toast.error('Couldn’t copy'),
                )
              }
            >
              <Copy />
              Copy invite
            </Button>
          </div>
        )}
      </CardContent>
    </Card>
  )
}

function StoresCard() {
  const { stores, canManage } = useFamily()
  const save = useSaveStore()
  const remove = useDeleteStore()
  const [name, setName] = useState('')

  return (
    <Card>
      <CardHeader>
        <CardTitle>Stores</CardTitle>
        <CardDescription>Each store gets its own run, sorted the way you walk it.</CardDescription>
      </CardHeader>
      <CardContent className="grid gap-2">
        {stores.map((s) => (
          <div key={s.id} className="flex items-center gap-2 rounded-md border px-3 py-2">
            <span className="flex-1 font-medium">{s.name}</span>
            <Select
              value={s.walk_from}
              disabled={!canManage}
              onValueChange={(v) => save.mutate({ id: s.id, walk_from: v as 'front' | 'back' })}
            >
              <SelectTrigger size="sm" className="w-36" aria-label={`How you walk ${s.name}`}>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="front">Front to back</SelectItem>
                <SelectItem value="back">Back to front</SelectItem>
              </SelectContent>
            </Select>
            {canManage && (
              <Button
                variant="ghost"
                size="icon-sm"
                aria-label={`Remove ${s.name}`}
                onClick={() => confirm(`Remove ${s.name}? Its items go back to Either.`) && remove.mutate(s.id)}
              >
                <Trash2 className="text-muted-foreground" />
              </Button>
            )}
          </div>
        ))}
        {canManage && (
          <form
            className="mt-2 flex gap-2"
            onSubmit={(e) => {
              e.preventDefault()
              save.mutate({ name: name.trim() }, { onSuccess: () => setName(''), onError: (err) => toast.error(errorMessage(err)) })
            }}
          >
            <Input value={name} onChange={(e) => setName(e.target.value)} placeholder="Add a store" aria-label="New store name" />
            <Button type="submit" variant="outline" disabled={!name.trim()}>
              <Plus />
              Add
            </Button>
          </form>
        )}
      </CardContent>
    </Card>
  )
}

export function move(ids: number[], index: number, by: -1 | 1): number[] {
  const next = [...ids]
  const to = index + by
  if (to < 0 || to >= next.length) return next
  ;[next[index], next[to]] = [next[to], next[index]]
  return next
}

function SectionsCard() {
  const { sections, canManage } = useFamily()
  const reorder = useReorderSections()
  const save = useSaveSection()
  const remove = useDeleteSection()
  const [name, setName] = useState('')
  const ids = sections.map((s: Section) => s.id)

  return (
    <Card>
      <CardHeader>
        <CardTitle>Sections</CardTitle>
        <CardDescription>Listed front of the store to back. A run walked back to front reads them the other way.</CardDescription>
      </CardHeader>
      <CardContent className="grid gap-1">
        {sections.map((s, i) => (
          <div key={s.id} className="flex items-center gap-1 rounded-md border px-3 py-1.5">
            <span className="text-muted-foreground w-6 text-xs tabular-nums">{i + 1}</span>
            <span className="flex-1 text-sm">{s.name}</span>
            {canManage && (
              <>
                <Button variant="ghost" size="icon-sm" aria-label={`Move ${s.name} up`} disabled={i === 0 || reorder.isPending} onClick={() => reorder.mutate(move(ids, i, -1))}>
                  <ArrowUp />
                </Button>
                <Button
                  variant="ghost"
                  size="icon-sm"
                  aria-label={`Move ${s.name} down`}
                  disabled={i === sections.length - 1 || reorder.isPending}
                  onClick={() => reorder.mutate(move(ids, i, 1))}
                >
                  <ArrowDown />
                </Button>
                <Button
                  variant="ghost"
                  size="icon-sm"
                  aria-label={`Remove ${s.name}`}
                  onClick={() => confirm(`Remove the ${s.name} section?`) && remove.mutate(s.id)}
                >
                  <Trash2 className="text-muted-foreground" />
                </Button>
              </>
            )}
          </div>
        ))}
        {canManage && (
          <form
            className="mt-2 flex gap-2"
            onSubmit={(e) => {
              e.preventDefault()
              save.mutate({ name: name.trim() }, { onSuccess: () => setName(''), onError: (err) => toast.error(errorMessage(err)) })
            }}
          >
            <Input value={name} onChange={(e) => setName(e.target.value)} placeholder="Add a section" aria-label="New section name" />
            <Button type="submit" variant="outline" disabled={!name.trim()}>
              <Plus />
              Add
            </Button>
          </form>
        )}
      </CardContent>
    </Card>
  )
}

function SettingsCard() {
  const { household } = useFamily()
  const update = useUpdateHousehold()
  const [name, setName] = useState(household?.name ?? '')
  const [tz, setTz] = useState(household?.timezone ?? 'America/Chicago')

  function submit(e: FormEvent) {
    e.preventDefault()
    update.mutate(
      { name: name.trim(), timezone: tz },
      { onSuccess: () => toast.success('Saved'), onError: (err) => toast.error(errorMessage(err)) },
    )
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>Family settings</CardTitle>
      </CardHeader>
      <CardContent>
        <form onSubmit={submit} className="grid gap-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
          <Field label="Family name" htmlFor="household-name">
            <Input id="household-name" value={name} onChange={(e) => setName(e.target.value)} />
          </Field>
          <Field label="Time zone" htmlFor="household-tz">
            <Select value={tz} onValueChange={setTz}>
              <SelectTrigger id="household-tz" className="w-full">
                <SelectValue />
              </SelectTrigger>
              <SelectContent className="max-h-72">
                {timeZones().map((z) => (
                  <SelectItem key={z} value={z}>
                    {z.replace(/_/g, ' ')}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </Field>
          <Button type="submit" disabled={update.isPending || !name.trim()}>
            {update.isPending && <Spinner />}
            Save
          </Button>
        </form>
      </CardContent>
    </Card>
  )
}
