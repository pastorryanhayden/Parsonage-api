import { useMemo, useState, type FormEvent } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { toast } from 'sonner'
import { BookOpen, ChevronLeft, ChevronRight, DoorOpen, ListChecks, Pencil, X } from 'lucide-react'

import { errorMessage } from '@/lib/api'
import { addDays, rangeTitle, shortDate } from '@/lib/dates'
import { cn } from '@/lib/utils'
import { MEAL_NAMES, MEAL_SLOTS, mealFor, mealLabel } from '@/lib/meals'
import type { MealPlanEntry, MealSlot } from '@/lib/types'
import { useBuildList, useClearMeal, useMealPlan, useRecipes, useSetMeal } from '@/hooks/queries'
import { useFamily } from '@/hooks/useFamily'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { Switch } from '@/components/ui/switch'
import { ErrorAlert, Field, PageHeader, Spinner } from '@/components/common'
import { DinnerSuggestion } from '@/components/meals/DinnerSuggestion'

export function MealsPage() {
  const { today } = useFamily()
  const [params, setParams] = useSearchParams()
  const navigate = useNavigate()
  const start = params.get('start') ?? today
  const end = addDays(start, 6)
  const plan = useMealPlan(start, 7)
  const build = useBuildList()
    const [editing, setEditing] = useState<MealTarget | null>(null)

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
              // Dinner always has a row; breakfast and lunch show once planned.
              const slots = MEAL_SLOTS.filter((slot) => slot === 'dinner' || mealFor(day.meals, slot))
              return (
                <Card key={day.date} className={cn('flex-row items-start gap-3 px-4 py-3', day.date === today && 'ring-primary/40 ring-2')}>
                  <div className="w-20 shrink-0 pt-1">
                    <p className="text-sm font-semibold">{day.date === today ? 'Today' : day.weekday.slice(0, 3)}</p>
                    <p className="text-muted-foreground text-xs">{shortDate(day.date).split(', ')[1]}</p>
                  </div>
                  <div className="grid min-w-0 flex-1 gap-1">
                    {slots.map((slot) => (
                      <MealRow
                        key={slot}
                        date={day.date}
                        slot={slot}
                        entry={mealFor(day.meals, slot)}
                        showName={slots.length > 1}
                        onEdit={() => setEditing({ date: day.date, slot, meals: day.meals })}
                      />
                    ))}
                    <DinnerSuggestion date={day.date} events={day.dinner_events} className="px-2" />
                  </div>
                </Card>
              )
            })}
      </div>

      <p className="text-muted-foreground mt-4 text-sm">
        Build my list adds this week’s ingredients to Groceries, split by store, and skips meals you’re eating out. Staples
        go to the pantry check first. Tap a day to plan breakfast or lunch too.
      </p>

      <MealDialog target={editing} onClose={() => setEditing(null)} />
    </>
  )
}

interface MealTarget {
  date: string
  slot: MealSlot
  meals: MealPlanEntry[]
}

/** One meal of a day: tap to plan or change it, with quick buttons to mark it out or clear it. */
function MealRow({ date, slot, entry, showName, onEdit }: { date: string; slot: MealSlot; entry?: MealPlanEntry; showName: boolean; onEdit: () => void }) {
  const save = useSetMeal()
  const clear = useClearMeal()
  const name = MEAL_NAMES[slot].toLowerCase()
  const when = shortDate(date)
  const out = entry?.kind === 'out'

  return (
    <div className="flex items-center gap-1">
      <button type="button" className="hover:bg-accent flex min-w-0 flex-1 items-center gap-2 rounded-md px-2 py-1 text-left" onClick={onEdit}>
        {showName && <span className="text-muted-foreground w-16 shrink-0 text-xs">{MEAL_NAMES[slot]}</span>}
        {entry ? (
          <span className={cn('flex min-w-0 items-center gap-2', out && 'text-muted-foreground')}>
            {out && <DoorOpen className="size-4 shrink-0" aria-hidden />}
            <span className={cn('truncate', !out && 'font-medium')}>{mealLabel(entry)}</span>
            {entry.recipe?.kind === 'quick' && <Badge variant="secondary">quick</Badge>}
            {entry.servings && <span className="text-muted-foreground text-xs">serves {entry.servings}</span>}
          </span>
        ) : (
          <span className="text-muted-foreground">Plan {name}</span>
        )}
      </button>
      {!out && (
        <Button
          variant="ghost"
          size="icon-sm"
          aria-label={`Eating out for ${name} on ${when}`}
          title="Eating out"
          disabled={save.isPending}
          onClick={() =>
            save.mutate({ date, meal: slot, kind: 'out', text: null }, { onError: (e) => toast.error(errorMessage(e)) })
          }
        >
          <DoorOpen />
        </Button>
      )}
      {entry ? (
        <Button variant="ghost" size="icon-sm" aria-label={`Clear ${name} on ${when}`} onClick={() => clear.mutate({ date, meal: slot })}>
          <X />
        </Button>
      ) : (
        <Button variant="ghost" size="icon-sm" aria-label={`Plan ${name} on ${when}`} onClick={onEdit}>
          <Pencil />
        </Button>
      )}
    </div>
  )
}

function MealDialog({ target, onClose }: { target: MealTarget | null; onClose: () => void }) {
  const [slot, setSlot] = useState<MealSlot>('dinner')
  const [openFor, setOpenFor] = useState<MealTarget | null>(null)

  // Start on the meal that was tapped each time the dialog opens.
  if (target !== openFor) {
    setOpenFor(target)
    if (target) setSlot(target.slot)
  }

  return (
    <Dialog open={target !== null} onOpenChange={(o) => !o && onClose()}>
      {target && (
        <DialogContent>
          <div className="flex gap-1" role="group" aria-label="Which meal">
            {MEAL_SLOTS.map((s) => (
              <Button key={s} type="button" size="sm" variant={s === slot ? 'secondary' : 'ghost'} aria-pressed={s === slot} onClick={() => setSlot(s)}>
                {MEAL_NAMES[s]}
              </Button>
            ))}
          </div>
          <MealForm key={`${target.date}-${slot}`} date={target.date} slot={slot} entry={mealFor(target.meals, slot)} onDone={onClose} />
        </DialogContent>
      )}
    </Dialog>
  )
}

function MealForm({ date, slot, entry, onDone }: { date: string; slot: MealSlot; entry?: MealPlanEntry; onDone: () => void }) {
  const recipes = useRecipes()
  const save = useSetMeal()
  const [out, setOut] = useState(entry?.kind === 'out')
  const [note, setNote] = useState(entry?.kind === 'out' ? (entry.text ?? '') : '')
  const [search, setSearch] = useState(entry?.kind === 'meal' && !entry.recipe ? (entry.text ?? '') : '')
  const [recipeId, setRecipeId] = useState<number | null>(entry?.recipe?.id ?? null)
  const [servings, setServings] = useState(entry?.servings ? String(entry.servings) : '')
  const name = MEAL_NAMES[slot].toLowerCase()

  const matches = useMemo(() => {
    const q = search.trim().toLowerCase()
    const all = recipes.data ?? []
    return (q ? all.filter((r) => r.name.toLowerCase().includes(q)) : all).slice(0, 8)
  }, [recipes.data, search])

  const chosen = recipes.data?.find((r) => r.id === recipeId)

  function submit(e: FormEvent) {
    e.preventDefault()
    const onError = (err: unknown) => toast.error(errorMessage(err))

    if (out) {
      save.mutate({ date, meal: slot, kind: 'out', text: note.trim() || null }, { onSuccess: onDone, onError })
      return
    }

    const body = recipeId ? { recipe_id: recipeId, text: null } : { recipe_id: null, text: search.trim() }
    if (!body.recipe_id && !body.text) return
    save.mutate({ date, meal: slot, kind: 'meal', ...body, servings: servings ? Number(servings) : null }, { onSuccess: onDone, onError })
  }

  return (
    <form onSubmit={submit} className="grid gap-4">
      <DialogHeader>
        <DialogTitle>
          {MEAL_NAMES[slot]}, {shortDate(date)}
        </DialogTitle>
        <DialogDescription>
          {out
            ? `No ${name} at home. Build my list skips it.`
            : 'Pick a recipe, or just type something like “leftovers” or “sandwiches”.'}
        </DialogDescription>
      </DialogHeader>

      <div className="flex items-center justify-between gap-3 rounded-md border p-3">
        <Label htmlFor="meal-out" className="flex items-center gap-2 font-normal">
          <DoorOpen className="size-4" aria-hidden />
          Eating out or no {name} at home
        </Label>
        <Switch id="meal-out" checked={out} onCheckedChange={setOut} />
      </div>

      {out ? (
        <Field label="Note" htmlFor="meal-note" hint="Optional, like “Christmas party” or “Chick-fil-a after the game”.">
          <Input id="meal-note" value={note} onChange={(e) => setNote(e.target.value)} maxLength={150} autoFocus />
        </Field>
      ) : (
        <>
          {chosen ? (
            <div className="flex items-center justify-between rounded-md border p-3">
              <span className="font-medium">{chosen.name}</span>
              <Button type="button" variant="ghost" size="sm" onClick={() => setRecipeId(null)}>
                Change
              </Button>
            </div>
          ) : (
            <>
              <Field label={`What’s for ${name}`} htmlFor="meal-search">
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
        </>
      )}

      <DialogFooter>
        <Button type="submit" disabled={save.isPending || (!out && !recipeId && !search.trim())}>
          {save.isPending && <Spinner />}
          {out ? 'Save' : recipeId ? 'Plan this recipe' : 'Save'}
        </Button>
      </DialogFooter>
    </form>
  )
}
