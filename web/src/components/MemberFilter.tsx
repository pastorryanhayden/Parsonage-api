import { cn } from '@/lib/utils'
import type { Member } from '@/lib/types'
import { ColorDot } from '@/components/common'

/** "Everyone" or one person, as a row of chips. */
export function MemberFilter({
  members,
  value,
  onChange,
}: {
  members: Member[]
  value: number | null
  onChange: (id: number | null) => void
}) {
  const chip = (active: boolean) =>
    cn(
      'inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium transition-colors',
      active ? 'bg-primary text-primary-foreground border-primary' : 'hover:bg-accent',
    )

  return (
    <div className="flex flex-wrap gap-1.5" role="group" aria-label="Show calendar for">
      <button type="button" className={chip(value === null)} aria-pressed={value === null} onClick={() => onChange(null)}>
        Everyone
      </button>
      {members.map((m) => (
        <button
          key={m.id}
          type="button"
          className={chip(value === m.id)}
          aria-pressed={value === m.id}
          onClick={() => onChange(value === m.id ? null : m.id)}
        >
          <ColorDot color={m.color} />
          {m.name}
        </button>
      ))}
    </div>
  )
}
