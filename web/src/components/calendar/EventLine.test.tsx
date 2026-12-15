import { describe, expect, it } from 'vitest'
import { render, screen } from '@testing-library/react'

import type { Occurrence } from '@/lib/types'
import { EventLine } from './EventLine'

const base: Occurrence = {
  id: '958:2026-12-16',
  event_id: 958,
  title: 'Noah: Renflexus',
  display_title: 'Renflexus',
  who: 'Noah',
  all_day: true,
  date: '2026-12-16',
  starts_at: null,
  ends_at: null,
  end_date: '2026-12-16',
  location: null,
  notes: null,
  kind: 'event',
  repeats: false,
  member_ids: [4],
  colors: ['#2563EB'],
  calendar: null,
  read_only: false,
}

describe('EventLine', () => {
  it('shows the title without the name, and the name on hover', () => {
    render(<EventLine occurrence={base} />)
    const row = screen.getByRole('button', { name: 'Noah: Renflexus' })
    expect(row).toHaveTextContent(/^Renflexus$/)
    expect(row).toHaveAttribute('title', 'Noah: Renflexus')
  })

  it('reads plainly for the whole family and for older servers', () => {
    render(<EventLine occurrence={{ ...base, title: 'Cantata', display_title: undefined, who: null, member_ids: [] }} />)
    const row = screen.getByRole('button', { name: 'Cantata' })
    expect(row).toHaveAttribute('title', 'Cantata')
  })
})
