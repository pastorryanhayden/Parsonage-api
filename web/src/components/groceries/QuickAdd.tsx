import { useState, type FormEvent } from 'react'
import { toast } from 'sonner'
import { Plus } from 'lucide-react'

import { errorMessage } from '@/lib/api'
import type { GroceryItem } from '@/lib/types'
import { useAddItem, useGroceryItemSearch } from '@/hooks/queries'
import { useDebounced } from '@/hooks/useDebounced'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Spinner } from '@/components/common'

/**
 * "paper towels" + Enter. Suggests items the family has bought before, so a
 * known item lands on its own store; a new one lands on storeId (or Either).
 */
export function QuickAdd({ listId, storeId, placeholder = 'Add an item' }: { listId: number | null; storeId?: number | null; placeholder?: string }) {
  const [text, setText] = useState('')
  const [open, setOpen] = useState(false)
  const search = useDebounced(text, 200)
  const suggestions = useGroceryItemSearch(open ? search : '')
  const add = useAddItem()

  function addItem(body: { name?: string; grocery_item_id?: number }, label: string) {
    if (!listId) return
    add.mutate(
      { listId, ...body, store_id: storeId ?? undefined },
      {
        onSuccess: (r) => {
          setText('')
          setOpen(false)
          if (r.already_on_list) toast.info(`${label} is already on the list`)
        },
        onError: (e) => toast.error(errorMessage(e)),
      },
    )
  }

  function submit(e: FormEvent) {
    e.preventDefault()
    const name = text.trim()
    if (!name) return
    const exact = suggestions.data?.find((s) => s.name.toLowerCase() === name.toLowerCase())
    if (exact) addItem({ grocery_item_id: exact.id }, exact.name)
    else addItem({ name }, name)
  }

  const shown: GroceryItem[] = open && text.trim() ? (suggestions.data ?? []).slice(0, 6) : []

  return (
    <form onSubmit={submit} className="relative">
      <div className="flex gap-2">
        <Input
          value={text}
          onChange={(e) => {
            setText(e.target.value)
            setOpen(true)
          }}
          onBlur={() => setTimeout(() => setOpen(false), 150)}
          placeholder={placeholder}
          aria-label={placeholder}
          disabled={!listId}
          autoComplete="off"
        />
        <Button type="submit" disabled={!text.trim() || add.isPending || !listId}>
          {add.isPending ? <Spinner /> : <Plus />}
          Add
        </Button>
      </div>
      {shown.length > 0 && (
        <ul className="bg-popover absolute inset-x-0 top-full z-20 mt-1 overflow-hidden rounded-md border shadow-md" role="listbox" aria-label="Suggestions">
          {shown.map((item) => (
            <li key={item.id}>
              <button
                type="button"
                role="option"
                aria-selected={false}
                className="hover:bg-accent w-full px-3 py-2 text-left text-sm"
                onMouseDown={(e) => e.preventDefault()}
                onClick={() => addItem({ grocery_item_id: item.id }, item.name)}
              >
                {item.name}
              </button>
            </li>
          ))}
        </ul>
      )}
    </form>
  )
}
