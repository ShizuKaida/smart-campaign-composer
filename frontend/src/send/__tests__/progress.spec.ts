import { describe, expect, it } from 'vitest'

import {
  canRetry,
  finishedCount,
  isRunning,
  outcomeCounts,
  percentDone,
  shouldPoll,
  successRate,
  visibleStatuses,
} from '../progress'

describe('sending progress helpers', () => {
  it('counts messages with an end result', () => {
    expect(finishedCount({ sent: 5, failed: 1, skipped: 2, cancelled: 3, queued: 9 })).toBe(11)
    expect(finishedCount({})).toBe(0)
  })

  it('computes a whole percentage and survives an empty campaign', () => {
    expect(percentDone(1, 3)).toBe(33)
    expect(percentDone(3, 3)).toBe(100)
    expect(percentDone(0, 0)).toBe(0)
  })

  it('polls only while the campaign can still change', () => {
    expect(shouldPoll('scheduled')).toBe(true)
    expect(shouldPoll('sending')).toBe(true)
    expect(shouldPoll('completed', { sent: 3 })).toBe(false)
    expect(shouldPoll('cancelled', { sent: 1, cancelled: 2 })).toBe(false)
  })

  it('keeps polling a cancelled campaign while messages are still being settled', () => {
    expect(shouldPoll('cancelled', { sent: 1, cancelled: 2, retry_wait: 1 })).toBe(true)
    expect(isRunning('cancelled')).toBe(false)
    expect(isRunning('sending')).toBe(true)
  })

  it('offers a retry only for an approved campaign that is not cancelled', () => {
    expect(canRetry('completed', 2)).toBe(true)
    expect(canRetry('sending', 1)).toBe(true)
    expect(canRetry('completed', 0)).toBe(false)
    expect(canRetry('cancelled', 3)).toBe(false)
    expect(canRetry('content_ready', 3)).toBe(false)
  })

  it('lists the non-zero statuses in display order', () => {
    expect(visibleStatuses({ sent: 4, queued: 2, failed: 0, retry_wait: 1 })).toEqual([
      'queued',
      'retry_wait',
      'sent',
    ])
  })

  it('groups the statuses into what the marketer reads: sent, did not go, cancelled, on its way', () => {
    expect(
      outcomeCounts({ sent: 5, failed: 1, skipped: 2, cancelled: 3, queued: 1, retry_wait: 2 }),
    ).toEqual({ sent: 5, notSent: 3, cancelled: 3, pending: 3 })
    expect(outcomeCounts({})).toEqual({ sent: 0, notSent: 0, cancelled: 0, pending: 0 })
  })

  it('rates the settled messages that were sent, rounding down so a failure never shows 100', () => {
    expect(successRate({ sent: 999, failed: 1 })).toBe(99)
    expect(successRate({ sent: 3, skipped: 1, queued: 50, cancelled: 9 })).toBe(75)
    expect(successRate({ queued: 4 })).toBeNull()
  })
})
