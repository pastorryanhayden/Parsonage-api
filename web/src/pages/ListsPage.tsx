import { useState, type FormEvent } from 'react'
import { Link, useNavigate } from 'react-router'
import { toast } from 'sonner'
import { ArrowLeft, Plus } from 'lucide-react'

import { errorMessage } from '@/lib/api'
import type { ListKind } from '@/lib/types'
import { useLists, useSaveList } from '@/hooks/queries'
import { useFamily } from '@/hooks/useFamily'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Skeleton } from '@/components/ui/skeleton'
import { ErrorAlert, Field, PageHeader, Spinner } from '@/components/common'

export const KIND_LABELS: Record<ListKind, string> = {
  groceries: 'Groceries',
  person: 'For someone',
  event: 'For an event',
  other: 'Other',
}

export function ListsPage() {
  const [archived, setArchived] = useState(false)
  const lists = useLists(archived)
  const { memberById } = useFamily()
  const [adding, setAdding] = useState(false)

  return (
    <>
      <Button variant="ghost" size="sm" asChild className="-ml-2 mb-2">
        <Link to="/groceries">
          <ArrowLeft />
          Groceries
        </Link>
      </Button>
      <PageHeader
        title="Lists"
        subtitle="Everything on an open list shows on the store runs."
        actions={
          <>
            <Button variant="outline" onClick={() => setArchived(!archived)}>
              {archived ? 'Hide archived' : 'Show archived'}
            </Button>
            <Button onClick={() => setAdding(true)}>
              <Plus />
              List
            </Button>
          </>
        }
      />
      {lists.isError && <ErrorAlert error={lists.error} onRetry={() => lists.refetch()} />}
      {lists.isPending && <Skeleton className="h-32" />}
      <div className="divide-y rounded-lg border">
        {lists.data?.map((list) => (
          <Link key={list.id} to={`/lists/${list.id}`} className="hover:bg-accent flex items-center justify-between gap-2 px-4 py-3">
            <span className="font-medium">{list.name}</span>
            <span className="flex items-center gap-2">
              {list.owner_membership_id && <span className="text-muted-foreground text-xs">{memberById(list.owner_membership_id)?.name}</span>}
              <Badge variant="outline">{KIND_LABELS[list.kind]}</Badge>
              {list.archived_at && <Badge variant="secondary">archived</Badge>}
            </span>
          </Link>
        ))}
      </div>
      <NewListDialog open={adding} onClose={() => setAdding(false)} />
    </>
  )
}

function NewListDialog({ open, onClose }: { open: boolean; onClose: () => void }) {
  const { members } = useFamily()
  const navigate = useNavigate()
  const save = useSaveList()
  const [name, setName] = useState('')
  const [kind, setKind] = useState<ListKind>('other')
  const [owner, setOwner] = useState<string>('none')

  function submit(e: FormEvent) {
    e.preventDefault()
    save.mutate(
      { name: name.trim(), kind, owner_membership_id: owner === 'none' ? null : Number(owner) },
      {
        onSuccess: (list) => {
          onClose()
          setName('')
          navigate(`/lists/${list.id}`)
        },
        onError: (err) => toast.error(errorMessage(err)),
      },
    )
  }

  return (
    <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <form onSubmit={submit} className="grid gap-4">
          <DialogHeader>
            <DialogTitle>New list</DialogTitle>
          </DialogHeader>
          <Field label="Name" htmlFor="list-name">
            <Input id="list-name" value={name} onChange={(e) => setName(e.target.value)} placeholder="Georgia trip" required autoFocus />
          </Field>
          <div className="grid grid-cols-2 gap-3">
            <Field label="Kind">
              <Select value={kind} onValueChange={(v) => setKind(v as ListKind)}>
                <SelectTrigger className="w-full" aria-label="Kind">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {(Object.keys(KIND_LABELS) as ListKind[]).map((k) => (
                    <SelectItem key={k} value={k}>
                      {KIND_LABELS[k]}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </Field>
            <Field label="Whose">
              <Select value={owner} onValueChange={setOwner}>
                <SelectTrigger className="w-full" aria-label="Whose">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="none">Everyone’s</SelectItem>
                  {members.map((m) => (
                    <SelectItem key={m.id} value={String(m.id)}>
                      {m.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </Field>
          </div>
          <DialogFooter>
            <Button type="submit" disabled={save.isPending || !name.trim()}>
              {save.isPending && <Spinner />}
              Make list
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
