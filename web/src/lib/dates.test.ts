import { describe, expect, it } from 'vitest'

import { addDays, addMonths, formatTime, monthGrid, rangeTitle, shortDate, startOfWeek, wallTime } from './dates'

describe('dates', () => {
  it('adds days across daylight saving and year ends', () => {
    expect(addDays('2026-11-01', 1)).toBe('2026-11-02')
    expect(addDays('2026-03-08', 1)).toBe('2026-03-09')
    expect(addDays('2026-12-31', 1)).toBe('2027-01-01')
    expect(addDays('2026-03-01', -1)).toBe('2026-02-28')
  })

  it('adds months without spilling into the next one', () => {
    expect(addMonths('2027-01-31', 1)).toBe('2027-02-28')
    expect(addMonths('2026-12-01', 1)).toBe('2027-01-01')
  })

  it('starts weeks and month grids on Sunday', () => {
    expect(startOfWeek('2026-12-02')).toBe('2026-11-29')
    const grid = monthGrid('2026-12-15')
    expect(grid).toHaveLength(42)
    expect(grid[0]).toBe('2026-11-29')
    expect(grid).toContain('2026-12-31')
  })

  it('reads the family clock from the API time, not the browser zone', () => {
    expect(wallTime('2026-12-05T18:30:00-06:00')).toBe('18:30')
    expect(formatTime('18:30')).toBe('6:30 PM')
    expect(formatTime('12:00')).toBe('12 PM')
    expect(formatTime('00:15')).toBe('12:15 AM')
  })

  it('formats dates and ranges', () => {
    expect(shortDate('2026-12-05')).toBe('Sat, Dec 5')
    expect(rangeTitle('2026-12-06', '2026-12-12')).toBe('Dec 6 – 12')
    expect(rangeTitle('2026-12-27', '2027-01-02')).toBe('Dec 27 – Jan 2')
  })
})
