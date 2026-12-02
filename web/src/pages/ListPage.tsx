import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { toast } from 'sonner'
import { Archive, ArchiveRestore, ArrowLeft, MoreHorizontal, Pencil, Trash2 } from 'lucide-react'

import { errorMessage } from '@/lib/api'
import type { ListItem } from '@/lib/types'
import { useDeleteItem, useDeleteList, useList, useSaveList, useUpdateItem } from '@/hooks/queries'
import { useFamily } from '@/hooks/useFamily'
import { Button } from '@/components/ui/button'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Skeleton } from '@/components/ui/skeleton'
import { EmptyState, ErrorAlert, PageHeader } from '@/components/common'
import { ItemRow } from '@/components/groceries/ItemRow'
import { QuickAdd } from '@/components/groceries/QuickAdd'

const EITHER = 'either'

export function ListPage() {
  const { id } = useParams()
  const listId = Number(id)
  const navigate = useNavigate()
  const { stores } = useFamily()
  const list = useList(listId)
  const save = useSaveList()
  const removeList = useDeleteList()
  const update = useUpdateItem()
  const remove = useDeleteItem()
  const [storeFilter, setStoreFilter] = useState<string>('all')

  if (list.isPending) return <Skeleton className="h-64" />
  if (list.isError) return <ErrorAlert error={list.error} onRetry={() => list.refetch()} />

  const data = list.data
  const items = (data.items ?? []).filter((i) =>
    storeFilter === 'all' ? true : storeFilter === EITHER ? i.store_id === null : String(i.store_id) === storeFilter,
  )
  const needed = items.filter((i) => i.status !== 'in_cart')
  const inCart = items.filter((i) => i.status === 'in_cart')

  const toggle = (item: ListItem, v: boolean) =>
    update.mutate({ id: item.id, status: v ? 'in_cart' : 'needed' }, { onError: (e) => toast.error(errorMessage(e)) })

  function rename() {
    const name = prompt('Rename list', data.name)?.trim()
    if (name && name !== data.name) save.mutate({ id: data.id, name })
  }

  function destroy() {
    if (!confirm(`Delete ${data.name} and everything on it?`)) return
    removeList.mutate(data.id, {
      onSuccess: () => {
        toast.success(`${data.name} deleted`)
        navigate('/lists')
      },
    })
  }

  return (
    <>
      <Button variant="ghost" size="sm" asChild className="-ml-2 mb-2">
        <Link to="/lists">
          <ArrowLeft />
          Lists
        </Link>
      </Button>
      <PageHeader
        title={data.name}
        subtitle={data.archived_at ? 'Archived: its items are off the store runs.' : undefined}
        actions={
          <DropdownMenu>
            <DropdownMenuTrigger asChild>
              <Button variant="outline" size="icon" aria-label="List options">
                <MoreHorizontal />
              </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
              <DropdownMenuItem onSelect={rename}>
                <Pencil />
                Rename
              </DropdownMenuItem>
              <DropdownMenuItem onSelect={() => save.mutate({ id: data.id, archived: !data.archived_at })}>
                {data.archived_at ? <ArchiveRestore /> : <Archive />}
                {data.archived_at ? 'Unarchive' : 'Archive'}
              </DropdownMenuItem>
              <DropdownMenuItem variant="destructive" onSelect={destroy}>
                <Trash2 />
                Delete
              </DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
        }
      />

      <div className="mb-4 flex flex-wrap gap-2">
        <div className="min-w-60 flex-1">
          <QuickAdd listId={data.archived_at ? null : data.id} placeholder={`Add to ${data.name}`} />
        </div>
        <Select value={storeFilter} onValueChange={setStoreFilter}>
          <SelectTrigger className="w-36" aria-label="Show store">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">All stores</SelectItem>
            {stores.map((s) => (
              <SelectItem key={s.id} value={String(s.id)}>
                {s.name}
              </SelectItem>
            ))}
            <SelectItem value={EITHER}>Either</SelectItem>
          </SelectContent>
        </Select>
      </div>

      {needed.length === 0 && inCart.length === 0 && <EmptyState>Nothing on this list.</EmptyState>}

      {needed.length > 0 && (
        <div className="divide-y rounded-lg border">
          {needed.map((item) => (
            <ItemRow key={item.id} item={item} onToggle={(v) => toggle(item, v)} onRemove={() => remove.mutate(item.id)}>
              <Select
                value={item.store_id ? String(item.store_id) : EITHER}
                onValueChange={(v) =>
                  update.mutate({ id: item.id, store_id: v === EITHER ? null : Number(v), remember_store: v !== EITHER })
                }
              >
                <SelectTrigger size="sm" className="w-28" aria-label={`Store for ${item.grocery_item.name}`}>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {stores.map((s) => (
                    <SelectItem key={s.id} value={String(s.id)}>
                      {s.name}
                    </SelectItem>
                  ))}
                  <SelectItem value={EITHER}>Either</SelectItem>
                </SelectContent>
              </Select>
            </ItemRow>
          ))}
        </div>
      )}

      {inCart.length > 0 && (
        <>
          <h2 className="text-muted-foreground mt-6 mb-2 text-sm font-semibold">In the cart</h2>
          <div className="divide-y rounded-lg border">
            {inCart.map((item) => (
              <ItemRow key={item.id} item={item} onToggle={(v) => toggle(item, v)} onRemove={() => remove.mutate(item.id)} />
            ))}
          </div>
        </>
      )}
    </>
  )
}
