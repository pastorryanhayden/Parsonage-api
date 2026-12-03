import { describe, expect, it } from 'vitest'

import { buildRule, choiceFor, describeRule } from './rrule'

describe('repeat rules', () => {
  it('builds rules anchored on the first day', () => {
    // 2026-12-08 is a Tuesday.
    expect(buildRule('weekly', '2026-12-08')).toBe('FREQ=WEEKLY;BYDAY=TU')
    expect(buildRule('biweekly', '2026-12-08')).toBe('FREQ=WEEKLY;INTERVAL=2;BYDAY=TU')
    expect(buildRule('monthly', '2026-12-08')).toBe('FREQ=MONTHLY;BYMONTHDAY=8')
    expect(buildRule('none', '2026-12-08')).toBeNull()
    expect(buildRule('custom', '2026-12-08', 'FREQ=DAILY;COUNT=3')).toBe('FREQ=DAILY;COUNT=3')
  })

  it('recognizes the simple choices and keeps anything else as custom', () => {
    expect(choiceFor(null)).toBe('none')
    expect(choiceFor('FREQ=WEEKLY;BYDAY=TU')).toBe('weekly')
    expect(choiceFor('FREQ=WEEKLY;INTERVAL=2;BYDAY=TU')).toBe('biweekly')
    expect(choiceFor('FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR')).toBe('weekdays')
    expect(choiceFor('FREQ=YEARLY')).toBe('yearly')
    expect(choiceFor('FREQ=WEEKLY;BYDAY=TU,TH')).toBe('custom')
    expect(choiceFor('FREQ=WEEKLY;BYDAY=TU;UNTIL=20270225')).toBe('custom')
  })

  it('says rules in plain words', () => {
    expect(describeRule('FREQ=WEEKLY;BYDAY=TU,TH')).toBe('Every week on Tuesday and Thursday')
    expect(describeRule('FREQ=MONTHLY;BYMONTHDAY=1')).toBe('Every month on the 1st')
    expect(describeRule('FREQ=WEEKLY;BYDAY=MO;UNTIL=20261214T055959Z')).toBe('Every week on Monday, until 12/14/2026')
  })
})
