import { Trash2 } from 'lucide-react'
import { Link } from 'react-router'

import { cn } from '@/lib/utils'
import type { ListItem } from '@/lib/types'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'

export function amount(item: Pick<ListItem, 'qty' | 'unit'>): string | null {
  if (item.qty === null || item.qty === '') return item.unit
  const n = Number(item.qty)
  const qty = Number.isInteger(n) ? String(n) : String(Math.round(n * 100) / 100)
  return item.unit ? `${qty} ${item.unit}` : qty
}

/** A list row with a checkbox: ticked means it's in the cart. */
export function ItemRow({
  item,
  onToggle,
  onRemove,
  showList,
  children,
}: {
  item: ListItem
  onToggle: (inCart: boolean) => void
  onRemove?: () => void
  showList?: boolean
  children?: React.ReactNode
}) {
  const inCart = item.status === 'in_cart'
  const qty = amount(item)
  const id = `item-${item.id}`

  return (
    <div className="flex items-center gap-3 px-3 py-2">
      <Checkbox id={id} checked={inCart} onCheckedChange={(v) => onToggle(v === true)} className="size-5" />
      <div className="min-w-0 flex-1">
        <label htmlFor={id} className="block cursor-pointer">
          <span className={cn('block truncate', inCart && 'text-muted-foreground line-through')}>
            {item.grocery_item.name}
            {qty && <span className="text-muted-foreground"> · {qty}</span>}
          </span>
          {(item.note || (showList && item.list_name && item.list_name !== 'Groceries')) && (
            <span className="text-muted-foreground block truncate text-xs">
              {[showList && item.list_name !== 'Groceries' ? item.list_name : null, item.note].filter(Boolean).join(' · ')}
            </span>
          )}
        </label>
        {item.recipes && item.recipes.length > 0 && (
          <span className="text-muted-foreground block text-xs">
            For{' '}
            {item.recipes.map((recipe, i) => (
              <span key={recipe.id}>
                {i > 0 && ', '}
                <Link to={`/recipes/${recipe.id}`} className="text-foreground underline underline-offset-2">
                  {recipe.name}
                </Link>
                {recipe.note && ` (${recipe.note})`}
              </span>
            ))}
          </span>
        )}
      </div>
      {children}
      {onRemove && (
        <Button variant="ghost" size="icon-sm" aria-label={`Remove ${item.grocery_item.name}`} onClick={onRemove}>
          <Trash2 className="text-muted-foreground" />
        </Button>
      )}
    </div>
  )
}
