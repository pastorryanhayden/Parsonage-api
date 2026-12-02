import { useMemo, useState, type FormEvent } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { toast } from 'sonner'
import { BookOpen, ChevronLeft, ChevronRight, ListChecks, Pencil, X } from 'lucide-react'

import { errorMessage } from '@/lib/api'
import { addDays, rangeTitle, shortDate } from '@/lib/dates'
import { cn } from '@/lib/utils'
import type { MealPlanEntry } from '@/lib/types'
import { useBuildList, useClearMeal, useMealPlan, useRecipes, useSetMeal } from '@/hooks/queries'
import { useFamily } from '@/hooks/useFamily'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { ErrorAlert, Field, PageHeader, Spinner } from '@/components/common'

export function MealsPage() {
  const { today } = useFamily()
  const [params, setParams] = useSearchParams()
  const navigate = useNavigate()
  const start = params.get('start') ?? today
  const end = addDays(start, 6)
  const plan = useMealPlan(start, 7)
  const build = useBuildList()
  const clear = useClearMeal()
  const [editing, setEditing] = useState<{ date: string; entry?: MealPlanEntry } | null>(null)

  const setStart = (d: string) => setParams(d === today ? {} : { start: d })

  function buildList() {
    build.mutate(
      { start, end },
      {
        onSuccess: (r) =>
          toast.success(r.summary || 'Your list is ready', {
            action: { label: 'Open', onClick: () => navigate('/groceries') },
          }),
        onError: (e) => toast.error(errorMessage(e)),
      },
    )
  }

  return (
    <>
      <PageHeader
        title="Meals"
        subtitle={rangeTitle(start, end)}
        actions={
          <>
            <Button variant="outline" size="icon" aria-label="Previous week" onClick={() => setStart(addDays(start, -7))}>
              <ChevronLeft />
            </Button>
            <Button variant="outline" onClick={() => setStart(today)} disabled={start === today}>
              Today
            </Button>
            <Button variant="outline" size="icon" aria-label="Next week" onClick={() => setStart(addDays(start, 7))}>
              <ChevronRight />
            </Button>
            <Button variant="outline" asChild>
              <Link to="/recipes">
                <BookOpen />
                Recipes
              </Link>
            </Button>
            <Button onClick={buildList} disabled={build.isPending}>
              {build.isPending ? <Spinner /> : <ListChecks />}
              Build my list
            </Button>
          </>
        }
      />

      {plan.isError && <ErrorAlert error={plan.error} onRetry={() => plan.refetch()} />}

      <div className="grid gap-2">
        {plan.isPending
          ? Array.from({ length: 7 }, (_, i) => <Skeleton key={i} className="h-16" />)
          : plan.data?.days.map((day) => {
              const dinner = day.meals.find((m) => m.meal === 'dinner')
              return (
                <Card key={day.date} className={cn('flex-row items-center gap-3 px-4 py-3', day.date === today && 'ring-primary/40 ring-2')}>
                  <div className="w-20 shrink-0">
                    <p className="text-sm font-semibold">{day.date === today ? 'Today' : day.weekday.slice(0, 3)}</p>
                    <p className="text-muted-foreground text-xs">{shortDate(day.date).split(', ')[1]}</p>
                  </div>
                  <button
                    type="button"
                    className="hover:bg-accent min-w-0 flex-1 rounded-md px-2 py-1 text-left"
                    onClick={() => setEditing({ date: day.date, entry: dinner })}
                  >
                    {dinner ? (
                      <span className="flex items-center gap-2">
                        <span className="truncate font-medium">{dinner.recipe?.name ?? dinner.text}</span>
                        {dinner.recipe?.kind === 'quick' && <Badge variant="secondary">quick</Badge>}
                        {dinner.servings && <span className="text-muted-foreground text-xs">serves {dinner.servings}</span>}
                      </span>
                    ) : (
                      <span className="text-muted-foreground">Plan dinner</span>
                    )}
                  </button>
                  {dinner ? (
                    <Button
                      variant="ghost"
                      size="icon-sm"
                      aria-label={`Clear dinner on ${shortDate(day.date)}`}
                      onClick={() => clear.mutate(day.date)}
                    >
                      <X />
                    </Button>
                  ) : (
                    <Button variant="ghost" size="icon-sm" aria-label={`Plan dinner on ${shortDate(day.date)}`} onClick={() => setEditing({ date: day.date })}>
                      <Pencil />
                    </Button>
                  )}
                </Card>
              )
            })}
      </div>

      <p className="text-muted-foreground mt-4 text-sm">
        Build my list adds this week’s ingredients to Groceries, split by store. Staples go to the pantry check first.
      </p>

      <MealDialog target={editing} onClose={() => setEditing(null)} />
    </>
  )
}

function MealDialog({ target, onClose }: { target: { date: string; entry?: MealPlanEntry } | null; onClose: () => void }) {
  return (
    <Dialog open={target !== null} onOpenChange={(o) => !o && onClose()}>
      {target && (
        <DialogContent>
          <MealForm key={target.date} date={target.date} entry={target.entry} onDone={onClose} />
        </DialogContent>
      )}
    </Dialog>
  )
}

function MealForm({ date, entry, onDone }: { date: string; entry?: MealPlanEntry; onDone: () => void }) {
  const recipes = useRecipes()
  const save = useSetMeal()
  const [search, setSearch] = useState(entry?.recipe ? '' : (entry?.text ?? ''))
  const [recipeId, setRecipeId] = useState<number | null>(entry?.recipe?.id ?? null)
  const [servings, setServings] = useState(entry?.servings ? String(entry.servings) : '')

  const matches = useMemo(() => {
    const q = search.trim().toLowerCase()
    const all = recipes.data ?? []
    return (q ? all.filter((r) => r.name.toLowerCase().includes(q)) : all).slice(0, 8)
  }, [recipes.data, search])

  const chosen = recipes.data?.find((r) => r.id === recipeId)

  function submit(e: FormEvent) {
    e.preventDefault()
    const body = recipeId
      ? { recipe_id: recipeId, text: null }
      : { recipe_id: null, text: search.trim() }
    if (!body.recipe_id && !body.text) return
    save.mutate(
      { date, ...body, servings: servings ? Number(servings) : null },
      { onSuccess: onDone, onError: (err) => toast.error(errorMessage(err)) },
    )
  }

  return (
    <form onSubmit={submit} className="grid gap-4">
      <DialogHeader>
        <DialogTitle>Dinner, {shortDate(date)}</DialogTitle>
        <DialogDescription>Pick a recipe, or just type something like “leftovers” or “at church”.</DialogDescription>
      </DialogHeader>

      {chosen ? (
        <div className="flex items-center justify-between rounded-md border p-3">
          <span className="font-medium">{chosen.name}</span>
          <Button type="button" variant="ghost" size="sm" onClick={() => setRecipeId(null)}>
            Change
          </Button>
        </div>
      ) : (
        <>
          <Field label="What’s for dinner" htmlFor="meal-search">
            <Input id="meal-search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Search recipes or type a meal" autoFocus />
          </Field>
          <div className="grid max-h-56 gap-1 overflow-y-auto" role="listbox" aria-label="Recipes">
            {recipes.isPending && <Spinner />}
            {matches.map((r) => (
              <button
                key={r.id}
                type="button"
                role="option"
                aria-selected={false}
                className="hover:bg-accent flex items-center justify-between rounded-md px-2 py-1.5 text-left text-sm"
                onClick={() => {
                  setRecipeId(r.id)
                  if (r.servings && !servings) setServings(String(r.servings))
                }}
              >
                {r.name}
                {r.kind === 'quick' && <Badge variant="secondary">quick</Badge>}
              </button>
            ))}
            {recipes.data && matches.length === 0 && search.trim() && (
              <p className="text-muted-foreground px-2 text-sm">No recipe by that name. Save it as written, or add it as a recipe.</p>
            )}
          </div>
        </>
      )}

      <Field label="Servings" htmlFor="meal-servings" hint="Build my list scales the recipe to this.">
        <Input id="meal-servings" type="number" min={1} max={100} value={servings} onChange={(e) => setServings(e.target.value)} className="w-28" />
      </Field>

      <DialogFooter>
        <Button type="submit" disabled={save.isPending || (!recipeId && !search.trim())}>
          {save.isPending && <Spinner />}
          {recipeId ? 'Plan this recipe' : 'Save'}
        </Button>
      </DialogFooter>
    </form>
  )
}
