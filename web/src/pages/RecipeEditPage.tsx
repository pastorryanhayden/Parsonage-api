import { useEffect, useState, type FormEvent } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { toast } from 'sonner'
import { ArrowLeft, Plus, Trash2, X } from 'lucide-react'

import { ApiError, errorMessage } from '@/lib/api'
import type { Recipe } from '@/lib/types'
import { useDeleteRecipe, useRecipe, useSaveRecipe, type RecipeInput } from '@/hooks/queries'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import { ErrorAlert, Field, FullPageSpinner, PageHeader, Spinner } from '@/components/common'

interface Row {
  key: number
  name: string
  qty: string
  unit: string
  note: string
}

let rowKey = 0
const blankRow = (): Row => ({ key: ++rowKey, name: '', qty: '', unit: '', note: '' })

export function recipeToForm(recipe: Recipe | undefined) {
  return {
    name: recipe?.name ?? '',
    quick: recipe?.kind === 'quick',
    servings: recipe?.servings ? String(recipe.servings) : '',
    sourceUrl: recipe?.source_url ?? '',
    notes: recipe?.notes ?? '',
    tags: (recipe?.tags ?? []).join(', '),
    rows: [
      ...(recipe?.ingredients ?? []).map((i) => ({
        key: ++rowKey,
        name: i.grocery_item.name,
        qty: i.qty === null ? '' : String(Number(i.qty)),
        unit: i.unit ?? '',
        note: i.note ?? '',
      })),
      blankRow(),
    ],
  }
}

export type RecipeForm = ReturnType<typeof recipeToForm>

export function formToInput(form: RecipeForm): RecipeInput {
  return {
    name: form.name.trim(),
    kind: form.quick ? 'quick' : 'full',
    servings: form.servings ? Number(form.servings) : null,
    source_url: form.sourceUrl.trim() || null,
    notes: form.notes.trim() || null,
    tags: form.tags
      .split(',')
      .map((t) => t.trim())
      .filter(Boolean),
    ingredients: form.rows
      .filter((r) => r.name.trim())
      .map((r) => ({
        name: r.name.trim(),
        qty: r.qty.trim() ? Number(r.qty) : null,
        unit: r.unit.trim() || null,
        note: r.note.trim() || null,
      })),
  }
}

export function RecipeEditPage() {
  const { id } = useParams()
  const recipeId = id ? Number(id) : null
  const recipe = useRecipe(recipeId)

  if (recipeId && recipe.isPending) return <FullPageSpinner />
  if (recipeId && recipe.isError) return <ErrorAlert error={recipe.error} onRetry={() => recipe.refetch()} />

  return <RecipeEditor key={recipeId ?? 'new'} recipe={recipe.data} />
}

function RecipeEditor({ recipe }: { recipe?: Recipe }) {
  const navigate = useNavigate()
  const save = useSaveRecipe()
  const remove = useDeleteRecipe()
  const [form, setForm] = useState<RecipeForm>(() => recipeToForm(recipe))
  const error = save.error instanceof ApiError ? save.error : null

  // Keep one empty row at the end to type the next ingredient into.
  useEffect(() => {
    const last = form.rows[form.rows.length - 1]
    if (!last || last.name.trim()) setForm((f) => ({ ...f, rows: [...f.rows, blankRow()] }))
  }, [form.rows])

  const setRow = (key: number, patch: Partial<Row>) =>
    setForm((f) => ({ ...f, rows: f.rows.map((r) => (r.key === key ? { ...r, ...patch } : r)) }))

  function submit(e: FormEvent) {
    e.preventDefault()
    save.mutate(
      { id: recipe?.id, ...formToInput(form) },
      {
        onSuccess: (saved) => {
          toast.success(`${saved.name} saved`)
          navigate('/recipes')
        },
      },
    )
  }

  function destroy() {
    if (!recipe || !confirm(`Delete ${recipe.name}? Nights planned with it stay on the calendar as plain text.`)) return
    remove.mutate(recipe.id, {
      onSuccess: () => {
        toast.success(`${recipe.name} deleted`)
        navigate('/recipes')
      },
      onError: (e) => toast.error(errorMessage(e)),
    })
  }

  return (
    <form onSubmit={submit}>
      <Button variant="ghost" size="sm" asChild className="-ml-2 mb-2">
        <Link to="/recipes">
          <ArrowLeft />
          Recipes
        </Link>
      </Button>
      <PageHeader
        title={recipe ? recipe.name : 'New recipe'}
        actions={
          <>
            {recipe && (
              <Button type="button" variant="ghost" className="text-destructive" onClick={destroy}>
                <Trash2 />
                Delete
              </Button>
            )}
            <Button type="submit" disabled={save.isPending || !form.name.trim()}>
              {save.isPending && <Spinner />}
              Save
            </Button>
          </>
        }
      />

      <Card>
        <CardContent className="grid gap-4">
          <div className="grid gap-4 sm:grid-cols-[1fr_8rem]">
            <Field label="Name" htmlFor="recipe-name" error={error?.field('name')}>
              <Input id="recipe-name" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required />
            </Field>
            <Field label="Serves" htmlFor="recipe-servings" error={error?.field('servings')}>
              <Input id="recipe-servings" type="number" min={1} max={100} value={form.servings} onChange={(e) => setForm({ ...form, servings: e.target.value })} />
            </Field>
          </div>
          <label className="flex items-center gap-2 text-sm">
            <Switch checked={form.quick} onCheckedChange={(quick) => setForm({ ...form, quick })} />
            Quick meal (takeout or nothing to cook, like Chick-fil-A)
          </label>

          {(
            <fieldset className="grid gap-2">
              <legend className="mb-1 text-sm font-medium">Ingredients</legend>
              <div className="text-muted-foreground hidden grid-cols-[1fr_4.5rem_5.5rem_1fr_2.25rem] gap-2 text-xs sm:grid">
                <span>Item</span>
                <span>Qty</span>
                <span>Unit</span>
                <span>Note</span>
              </div>
              {form.rows.map((row, i) => (
                <div key={row.key} className="grid grid-cols-[1fr_4.5rem_5.5rem_2.25rem] gap-2 sm:grid-cols-[1fr_4.5rem_5.5rem_1fr_2.25rem]">
                  <Input aria-label={`Ingredient ${i + 1}`} value={row.name} onChange={(e) => setRow(row.key, { name: e.target.value })} placeholder="shredded cheese" />
                  <Input aria-label={`Quantity ${i + 1}`} inputMode="decimal" value={row.qty} onChange={(e) => setRow(row.key, { qty: e.target.value })} />
                  <Input aria-label={`Unit ${i + 1}`} value={row.unit} onChange={(e) => setRow(row.key, { unit: e.target.value })} placeholder="cups" />
                  <Input aria-label={`Note ${i + 1}`} className="col-span-3 sm:col-span-1 sm:row-start-auto" value={row.note} onChange={(e) => setRow(row.key, { note: e.target.value })} placeholder="optional" />
                  <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label={`Remove ingredient ${i + 1}`}
                    className="col-start-4 row-start-1 sm:col-start-auto sm:row-start-auto"
                    disabled={!row.name && i === form.rows.length - 1}
                    onClick={() => setForm((f) => ({ ...f, rows: f.rows.filter((r) => r.key !== row.key) }))}
                  >
                    <X />
                  </Button>
                </div>
              ))}
              <p className="text-muted-foreground flex items-center gap-1 text-xs">
                <Plus className="size-3" />A new item is learned once: pick its store the first time it shows up on a run.
              </p>
            </fieldset>
          )}

          <Field label="Tags" htmlFor="recipe-tags" hint="Comma separated, like crockpot, Sunday.">
            <Input id="recipe-tags" value={form.tags} onChange={(e) => setForm({ ...form, tags: e.target.value })} />
          </Field>
          <Field label="Link" htmlFor="recipe-url" error={error?.field('source_url')}>
            <Input id="recipe-url" type="url" value={form.sourceUrl} onChange={(e) => setForm({ ...form, sourceUrl: e.target.value })} placeholder="https://" />
          </Field>
          <Field label="Notes and steps" htmlFor="recipe-notes">
            <Textarea id="recipe-notes" rows={6} value={form.notes} onChange={(e) => setForm({ ...form, notes: e.target.value })} />
          </Field>
          {error && Object.keys(error.errors).length === 0 && <p className="text-destructive text-sm">{error.message}</p>}
        </CardContent>
      </Card>
    </form>
  )
}
