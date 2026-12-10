import { useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { toast } from 'sonner'
import { ArrowDownUp, ClipboardCheck, List } from 'lucide-react'

import { errorMessage } from '@/lib/api'
import type { ListItem, Section, Store } from '@/lib/types'
import { useDeleteItem, useFinishRun, useLists, usePantryCheck, useStoreRun, useUpdateGroceryItem, useUpdateItem } from '@/hooks/queries'
import { useFamily } from '@/hooks/useFamily'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Skeleton } from '@/components/ui/skeleton'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { EmptyState, ErrorAlert, PageHeader, Spinner } from '@/components/common'
import { ItemRow } from '@/components/groceries/ItemRow'
import { QuickAdd } from '@/components/groceries/QuickAdd'

const PANTRY = 'pantry'

export function GroceriesPage() {
  const { stores } = useFamily()
  const lists = useLists()
  const pantry = usePantryCheck()
  const [params, setParams] = useSearchParams()
  const tab = params.get('store') ?? (stores[0] ? String(stores[0].id) : PANTRY)
  const groceries = lists.data?.find((l) => l.kind === 'groceries') ?? null

  return (
    <>
      <PageHeader
        title="Groceries"
        actions={
          <Button variant="outline" asChild>
            <Link to="/lists">
              <List />
              All lists
            </Link>
          </Button>
        }
      />

      <div className="mb-4">
        <QuickAdd listId={groceries?.id ?? null} placeholder="Add to Groceries" />
      </div>

      <Tabs value={tab} onValueChange={(v) => setParams({ store: v }, { replace: true })}>
        <p className="text-muted-foreground mb-1.5 text-sm">I’m at</p>
        <TabsList className="w-full sm:w-fit">
          {stores.map((s) => (
            <TabsTrigger key={s.id} value={String(s.id)}>
              {s.name}
            </TabsTrigger>
          ))}
          <TabsTrigger value={PANTRY}>
            Pantry check
            {(pantry.data?.length ?? 0) > 0 && <Badge variant="secondary">{pantry.data!.length}</Badge>}
          </TabsTrigger>
        </TabsList>

        {stores.map((s) => (
          <TabsContent key={s.id} value={String(s.id)}>
            {tab === String(s.id) && <StoreRunView store={s} />}
          </TabsContent>
        ))}
        <TabsContent value={PANTRY}>
          <PantryCheck />
        </TabsContent>
      </Tabs>
    </>
  )
}

function StoreRunView({ store }: { store: Store }) {
  const { sections } = useFamily()
  const run = useStoreRun(store.id)
  const updateItem = useUpdateItem()
  const updateGrocery = useUpdateGroceryItem()
  const finish = useFinishRun()
  const remove = useDeleteItem()

  // Checking off records this store, so its cart and "Done shopping" only cover what was bought here.
  const toggle = (item: ListItem, inCart: boolean) =>
    updateItem.mutate(
      { id: item.id, status: inCart ? 'in_cart' : 'needed', ...(inCart ? { store_id: store.id } : {}) },
      { onError: (e) => toast.error(errorMessage(e)) },
    )

  const removeItem = (item: ListItem) => remove.mutate(item.id, { onError: (e) => toast.error(errorMessage(e)) })

  if (run.isPending) return <Skeleton className="h-64" />
  if (run.isError) return <ErrorAlert error={run.error} onRetry={() => run.refetch()} />

  const data = run.data
  const nothing = data.remaining === 0 && data.in_cart.length === 0

  return (
    <div className="grid gap-4">
      <p className="text-muted-foreground flex items-center gap-1.5 text-sm">
        <ArrowDownUp className="size-3.5" />
        {data.remaining} to get · in {store.name} order, {store.walk_from === 'back' ? 'back to front' : 'front to back'}
      </p>

      {nothing && <EmptyState>Nothing on the list.</EmptyState>}

      {data.sections.map((group) => (
        <section key={group.section?.id ?? 'none'} className="rounded-lg border">
          <h2 className="bg-muted/50 border-b px-3 py-2 text-sm font-semibold">{group.section?.name ?? 'Not sorted into a section yet'}</h2>
          <div className="divide-y">
            {group.items.map((item) => (
              <ItemRow key={item.id} item={item} showList onToggle={(v) => toggle(item, v)} onRemove={() => removeItem(item)}>
                {!group.section && <SectionPicker sections={sections} onPick={(id) => updateGrocery.mutate({ id: item.grocery_item.id, section_id: id })} />}
              </ItemRow>
            ))}
          </div>
        </section>
      ))}

      {data.in_cart.length > 0 && (
        <section className="rounded-lg border">
          <div className="flex items-center justify-between border-b px-3 py-2">
            <h2 className="text-muted-foreground text-sm font-semibold">In the cart ({data.in_cart.length})</h2>
            <Button
              size="sm"
              onClick={() =>
                finish.mutate(store.id, {
                  onSuccess: (r) => toast.success(`Done at ${store.name}: cleared ${r.cleared} ${r.cleared === 1 ? 'item' : 'items'}`),
                  onError: (e) => toast.error(errorMessage(e)),
                })
              }
              disabled={finish.isPending}
            >
              {finish.isPending && <Spinner />}
              Done shopping
            </Button>
          </div>
          <div className="divide-y">
            {data.in_cart.map((item) => (
              <ItemRow key={item.id} item={item} showList onToggle={(v) => toggle(item, v)} />
            ))}
          </div>
        </section>
      )}
    </div>
  )
}

function SectionPicker({ sections, onPick }: { sections: Section[]; onPick: (id: number) => void }) {
  return (
    <Select onValueChange={(v) => onPick(Number(v))}>
      <SelectTrigger size="sm" className="w-32" aria-label="Section">
        <SelectValue placeholder="Section" />
      </SelectTrigger>
      <SelectContent>
        {sections.map((s) => (
          <SelectItem key={s.id} value={String(s.id)}>
            {s.name}
          </SelectItem>
        ))}
      </SelectContent>
    </Select>
  )
}

function PantryCheck() {
  const pantry = usePantryCheck()
  const update = useUpdateItem()
  const remove = useDeleteItem()
  const [busy, setBusy] = useState<number | null>(null)

  if (pantry.isPending) return <Skeleton className="h-40" />
  if (pantry.isError) return <ErrorAlert error={pantry.error} onRetry={() => pantry.refetch()} />

  if (pantry.data.length === 0) {
    return (
      <EmptyState>
        <ClipboardCheck className="mx-auto mb-2 size-5" />
        No staples to check. Build my list puts them here.
      </EmptyState>
    )
  }

  return (
    <div className="grid gap-3">
      <p className="text-muted-foreground text-sm">Staples from this week’s meals. Check the pantry before you go.</p>
      <div className="divide-y rounded-lg border">
        {pantry.data.map((item) => (
          <div key={item.id} className="flex items-center justify-between gap-2 px-3 py-2">
            <span className="min-w-0 truncate">{item.grocery_item.name}</span>
            <div className="flex shrink-0 gap-1">
              <Button
                size="sm"
                variant="outline"
                disabled={busy === item.id}
                onClick={() => {
                  setBusy(item.id)
                  remove.mutate(item.id, { onSettled: () => setBusy(null) })
                }}
              >
                Have it
              </Button>
              <Button
                size="sm"
                disabled={busy === item.id}
                onClick={() => {
                  setBusy(item.id)
                  update.mutate({ id: item.id, status: 'needed' }, { onSettled: () => setBusy(null) })
                }}
              >
                We’re out
              </Button>
            </div>
          </div>
        ))}
      </div>
    </div>
  )
}
