import { useState } from 'react'
import { Link } from 'react-router'
import { ArrowLeft, Plus, Search } from 'lucide-react'

import { useRecipes } from '@/hooks/queries'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { EmptyState, ErrorAlert, PageHeader } from '@/components/common'

export function RecipesPage() {
  const [search, setSearch] = useState('')
  const recipes = useRecipes()
  const q = search.trim().toLowerCase()
  const shown = (recipes.data ?? []).filter(
    (r) => !q || r.name.toLowerCase().includes(q) || r.tags.some((t) => t.toLowerCase().includes(q)),
  )

  return (
    <>
      <Button variant="ghost" size="sm" asChild className="-ml-2 mb-2">
        <Link to="/meals">
          <ArrowLeft />
          Meals
        </Link>
      </Button>
      <PageHeader
        title="Recipes"
        actions={
          <Button asChild>
            <Link to="/recipes/new">
              <Plus />
              Recipe
            </Link>
          </Button>
        }
      />
      <div className="relative mb-4">
        <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" />
        <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Search by name or tag" className="pl-8" aria-label="Search recipes" />
      </div>

      {recipes.isError && <ErrorAlert error={recipes.error} onRetry={() => recipes.refetch()} />}
      {recipes.isPending && <Skeleton className="h-40" />}
      {recipes.data?.length === 0 && <EmptyState>No recipes yet. Add the ones you make most.</EmptyState>}

      <div className="divide-y rounded-lg border">
        {shown.map((r) => (
          <Link key={r.id} to={`/recipes/${r.id}`} className="hover:bg-accent flex items-center justify-between gap-2 px-4 py-3">
            <span className="min-w-0">
              <span className="block truncate font-medium">{r.name}</span>
              {r.tags.length > 0 && <span className="text-muted-foreground text-xs">{r.tags.join(', ')}</span>}
            </span>
            <span className="flex shrink-0 items-center gap-2">
              {r.kind === 'quick' && <Badge variant="secondary">quick</Badge>}
              {r.servings && <span className="text-muted-foreground text-xs">serves {r.servings}</span>}
            </span>
          </Link>
        ))}
      </div>
    </>
  )
}
