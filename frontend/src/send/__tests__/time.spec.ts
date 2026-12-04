import { describe, expect, it } from 'vitest'

import {
  formatTurkeyRange,
  formatTurkeyTime,
  fromTurkeyIso,
  isPastTurkeyDay,
  toTurkeyIso,
  turkeyToday,
} from '../time'

describe('send time helpers', () => {
  it('adds the Turkey offset to a picked date-time', () => {
    expect(toTurkeyIso('2026-12-05T09:30:00')).toBe('2026-12-05T09:30:00+03:00')
    expect(toTurkeyIso('2026-12-05 09:30')).toBe('2026-12-05T09:30:00+03:00')
  })

  it('rejects text that is not a date-time', () => {
    expect(() => toTurkeyIso('tomorrow')).toThrow('Not a date-time')
  })

  it('takes the wall-clock part back out for the picker', () => {
    expect(fromTurkeyIso('2026-12-05T09:30:00+03:00')).toBe('2026-12-05T09:30:00')
    expect(fromTurkeyIso(undefined)).toBe('')
  })

  it('finds today in Turkey, not in UTC', () => {
    expect(turkeyToday(new Date('2026-12-04T22:30:00Z'))).toBe('2026-12-05')
    expect(turkeyToday(new Date('2026-12-04T20:30:00Z'))).toBe('2026-12-04')
  })

  it('marks days before today in Turkey as past', () => {
    const now = new Date('2026-12-05T10:00:00Z')

    expect(isPastTurkeyDay(new Date(2026, 11, 4), now)).toBe(true)
    expect(isPastTurkeyDay(new Date(2026, 11, 5), now)).toBe(false)
    expect(isPastTurkeyDay(new Date(2026, 11, 6), now)).toBe(false)
  })

  it('formats a moment in the given timezone', () => {
    expect(formatTurkeyTime('2026-12-05T06:00:00Z', 'Europe/Istanbul')).toContain('09:00')
  })

  it('repeats the date of a range end only when it is another day', () => {
    const tz = 'Europe/Istanbul'
    expect(formatTurkeyRange('2026-12-04T16:35:00Z', '2026-12-04T16:36:00Z', tz)).toBe(
      `${formatTurkeyTime('2026-12-04T16:35:00Z', tz)} → 19:36`,
    )
    expect(formatTurkeyRange('2026-12-04T16:35:00Z', '2026-12-05T08:00:00Z', tz)).toBe(
      `${formatTurkeyTime('2026-12-04T16:35:00Z', tz)} → ${formatTurkeyTime('2026-12-05T08:00:00Z', tz)}`,
    )
  })
})
